<?php
declare(strict_types=1);

namespace ATF\Assets;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/Media.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class ManagedFiles
{
    private readonly string $table;
    private readonly Storage $storage;
    private readonly Catalog $catalog;

    public function __construct(private readonly object $db)
    {
        $this->table = TABLE_PREFIX.'af_atf_files';
        $this->storage = Storage::configured();
        $this->catalog = new Catalog($db);
    }

    private function query(string $sql): mixed
    {
        $result = $this->db->write_query($sql, true);
        if ($result === false) throw new DomainException('atf.files_database');
        return $result;
    }

    private function row(string $sql): array
    {
        return $this->db->fetch_array($this->query($sql)) ?: [];
    }

    private function text(string $name): string
    {
        return "'".$this->db->escape_string($name)."'";
    }

    public function locked(callable $request): mixed
    {
        $lock = 'atf.files.'.substr(hash('sha256', TABLE_PREFIX), 0, 24);
        if ((int)($this->row("SELECT GET_LOCK('{$lock}',3) AS acquired")['acquired'] ?? 0) !== 1) {
            throw new DomainException('atf.files_busy');
        }
        try {
            return $request();
        } finally {
            $this->db->write_query("SELECT RELEASE_LOCK('{$lock}')", true);
        }
    }

    public function entry(int $id): array
    {
        return $this->row("SELECT * FROM {$this->table} WHERE id={$id}");
    }

    public function folder(int $id): string
    {
        $parts = [];
        while ($id !== 0) {
            $entry = $this->entry($id);
            if (($entry['kind'] ?? '') !== 'folder' || count($parts) === 12) {
                throw new DomainException('atf.files_folder');
            }
            $parts[] = 'd-'.$entry['file_key'];
            $id = (int)$entry['parent_id'];
        }
        return implode('/', array_reverse($parts));
    }

    public function folders(): array
    {
        $result = $this->query("SELECT id,parent_id,name FROM {$this->table} WHERE kind='folder' ORDER BY name,id");
        $rows = [];
        while ($row = $this->db->fetch_array($result)) $rows[(int)$row['parent_id']][] = $row;
        return $rows;
    }

    public function listing(int $folder, string $search, string $sort, int $page): array
    {
        $sort = match ($sort) {
            'size'=>'b.bytes DESC,f.name', 'type'=>'b.mime,f.name', 'recent'=>'f.id DESC',
            default=>'f.name,f.id',
        };
        $term = $this->text('%'.strtr(substr($search, 0, 120), ['!'=>'!!','%'=>'!%','_'=>'!_']).'%');
        $p = TABLE_PREFIX;
        $offset = (max(1,min(10000,$page))-1)*50;
        $result = $this->query("SELECT f.*,b.bytes,b.mime,v.blob_hash,m.state AS media_state,o.state AS operation_state
            FROM {$this->table} f
            LEFT JOIN {$p}af_atf_resource_revisions v ON v.id=f.revision_id
            LEFT JOIN {$p}af_atf_asset_blobs b ON b.sha256=v.blob_hash
            LEFT JOIN {$p}af_atf_media m ON m.id=f.media_id
            LEFT JOIN {$p}af_atf_operations o ON o.id=(SELECT MAX(last_job.id) FROM {$p}af_atf_operations last_job
                WHERE last_job.kind IN ('raster','svg_inspect') AND last_job.target=m.id AND last_job.actor=m.actor)
            WHERE f.parent_id={$folder} AND f.name LIKE {$term} ESCAPE '!' ORDER BY (f.kind='folder') DESC,{$sort}
            LIMIT 51 OFFSET {$offset}");
        $rows = [];
        while ($row = $this->db->fetch_array($result)) $rows[] = $row;
        return $rows;
    }

    private function name(string $name, bool $file): string
    {
        $name = trim($name);
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\p{M} _().-]{0,119}$/uD', $name)
            || str_contains($name, '..') || str_ends_with($name, '.')
            || ($file && !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                ['jpg','jpeg','png','webp','avif','svg'], true))) {
            throw new DomainException('atf.files_name');
        }
        return $name;
    }

    private function unusedName(int $folder, string $name, int $except = 0): void
    {
        $escaped = $this->text($name);
        if ($this->row("SELECT id FROM {$this->table} WHERE parent_id={$folder} AND name={$escaped} AND id<>{$except}")) {
            throw new DomainException('atf.files_exists');
        }
    }

    private function insert(int $folder, string $kind, string $name, string $key, int $actor, int $media = 0,
        int $resource = 0, int $revision = 0): int
    {
        $name = $this->text($name);
        $this->query("INSERT INTO {$this->table} (parent_id,kind,name,file_key,actor,media_id,resource_id,revision_id)
            VALUES ({$folder},'{$kind}',{$name},'{$key}',{$actor},{$media},{$resource},{$revision})");
        return (int)$this->db->insert_id();
    }

    public function createFolder(int $parent, string $name, int $actor): int
    {
        $name = $this->name($name, false);
        $this->unusedName($parent, $name);
        $folder = $this->folder($parent);
        $key = bin2hex(random_bytes(16));
        $this->storage->uploadsDirectory(ltrim($folder.'/d-'.$key,'/'), true);
        return $this->insert($parent, 'folder', $name, $key, $actor);
    }

    public function queue(int $folder, array $upload, int $actor, int $replacement): int
    {
        $name = $this->name((string)$upload['name'], true);
        $this->storage->uploadsDirectory($this->folder($folder), true);
        if ($replacement) {
            $entry = $this->entry($replacement);
            $resource = $this->catalog->resource((int)($entry['resource_id'] ?? 0));
            if (!$resource || (int)$entry['parent_id'] !== $folder || (int)$entry['media_id'] !== 0) {
                throw new DomainException('atf.files_pending');
            }
            $expected = (int)$resource['revision_no'];
        } else {
            $this->unusedName($folder, $name);
        }
        $job = Media::configured($this->db)->submit($upload);
        $media = (int)$job['mediaId'];
        if ($replacement) {
            $this->query("UPDATE {$this->table} SET media_id={$media},actor={$actor},expected_version={$expected}
                WHERE id={$replacement}");
            return $replacement;
        }
        return $this->insert($folder,'file',$name,bin2hex(random_bytes(16)),$actor,$media);
    }

    public function admit(array $entry, int $actor, string $author, string $license): void
    {
        $id = (int)$entry['id'];
        $media = (int)$entry['media_id'];
        if ($media === 0 && (int)$entry['resource_id'] > 0) return;
        if ($media < 1 || (int)$entry['actor'] !== $actor) throw new DomainException('atf.files_pending');
        [$facts,$bytes] = Media::configured($this->db)->inspect($media, $actor);
        $folder = $this->folder((int)$entry['parent_id']);
        $key = bin2hex(random_bytes(16));
        $resource = (int)$entry['resource_id'];
        $this->storage->uploadsDirectory($folder, true);
        $this->storage->storeManaged($folder, $key, $facts['sha256'], $bytes);
        // The catalog transaction commits the new revision and changes the physical pointer together.
        // Failed or uncertain commits leave an unregistered file for reconciliation.
        $bind = function (int $resource, int $revision) use ($id,$media,$key): void {
            $this->query("UPDATE {$this->table} SET file_key='{$key}',resource_id={$resource},revision_id={$revision},
                media_id=0,expected_version=0 WHERE id={$id} AND media_id={$media}");
            if ($this->db->affected_rows() !== 1) throw new DomainException('atf.files_pending');
        };
        if ($resource) {
            $current = $this->catalog->resource($resource);
            if (!$current) throw new DomainException('atf.missing_resource');
            $passport = json_decode($current['passport_json'], true, 64, JSON_THROW_ON_ERROR);
            $this->catalog->admitMedia($resource,(int)$entry['expected_version'],$media,$actor,$passport,$bind);
        } else {
            $slug = 'file-'.$entry['file_key'];
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split($entry['file_key'],4));
            $type = $facts['mime'] === 'image/svg+xml' ? 'svg' : 'image';
            $passport = ['schemaVersion'=>1,'name'=>$entry['name'],'author'=>$author,'license'=>$license,
                'source'=>$entry['name'],'description'=>'','tags'=>[],'dependencies'=>[]];
            $this->catalog->createWithRevision($uuid,$slug,$type,$passport,[$media,$actor],$bind);
        }
        if ($resource) $this->removeOld($folder, $entry['file_key']);
    }

    public function cancel(array $entry, int $actor): void
    {
        $id = (int)$entry['id'];
        if ((int)$entry['actor'] !== $actor || !(int)$entry['media_id']) throw new DomainException('atf.files_pending');
        if ((int)$entry['resource_id']) {
            $this->query("UPDATE {$this->table} SET media_id=0,expected_version=0 WHERE id={$id}");
        } else {
            $this->query("DELETE FROM {$this->table} WHERE id={$id}");
        }
    }

    public function info(array $entry): array
    {
        if (!(int)($entry['revision_id'] ?? 0)) throw new DomainException('atf.files_pending');
        $revision = $this->catalog->revision((int)$entry['revision_id']);
        if (!in_array($revision['status'] ?? '', ['validated','available','deprecated'], true)) {
            throw new DomainException('atf.protected_resource');
        }
        $passport = json_decode($revision['passport_json'], true, 64, JSON_THROW_ON_ERROR);
        $facts = $passport['media'] ?? [];
        if (!is_array($facts) || !in_array($facts['mime'] ?? '', ['image/png','image/webp','image/svg+xml'], true)
            || !is_int($facts['bytes'] ?? null) || !is_string($facts['sha256'] ?? null)
            || !hash_equals($revision['blob_hash'] ?? '', $facts['sha256'])) {
            throw new DomainException('atf.unverified_derivative');
        }
        return $facts;
    }

    public function preview(array $entry, array $facts, ?DomainException &$physicalIssue = null): string
    {
        $folder = $this->folder((int)$entry['parent_id']);
        try {
            return $this->storage->readManaged($folder,$entry['file_key'],$facts['sha256'],$facts['bytes']);
        } catch (DomainException $error) {
            $physicalIssue = $error;
            return $this->storage->readPrivate($facts['sha256'],4194304);
        }
    }

    public function hasOriginal(array $facts): bool
    {
        return is_string($facts['source'] ?? null) && $this->storage->hasPrivate($facts['source']);
    }

    private function removeOld(string $folder, string $key): void
    {
        try {
            $path = $this->storage->managedPath($folder,$key);
            if (!is_link($path) && is_file($path)) @unlink($path);
        } catch (DomainException) {
            // The old file is now unregistered. Reconciliation can remove it later.
        }
    }

    public function rename(array $entry, string $name): void
    {
        $name = $this->name($name, $entry['kind'] === 'file');
        if ($entry['kind'] === 'file' && strtolower(pathinfo($name, PATHINFO_EXTENSION))
            !== strtolower(pathinfo($entry['name'], PATHINFO_EXTENSION))) throw new DomainException('atf.files_name');
        $id = (int)$entry['id'];
        $this->unusedName((int)$entry['parent_id'],$name,$id);
        $this->query("UPDATE {$this->table} SET name=".$this->text($name)." WHERE id={$id}");
    }

    public function transfer(array $entry, int $target, int $actor, bool $copy): void
    {
        $id = (int)$entry['id'];
        $parent = (int)$entry['parent_id'];
        if ($entry['kind'] !== 'file') throw new DomainException('atf.files_selection');
        if (!$copy && $parent === $target) return;
        if ((int)$entry['media_id']) throw new DomainException('atf.files_pending');
        $this->unusedName($target,$entry['name']);
        $facts = $this->info($entry);
        $folder = $this->folder($target);
        $key = bin2hex(random_bytes(16));
        $this->storage->uploadsDirectory($folder, true);
        $this->storage->storeManaged($folder,$key,$facts['sha256'],$this->preview($entry,$facts));
        if ($copy) {
            $this->catalog->adjustRevisions([(int)$entry['revision_id']],[],'file-'.$key,false,
                fn(int $res,int $rev): int => $this->insert($target,'file',$entry['name'],$key,$actor,0,$res,$rev));
        } else {
            $this->query("UPDATE {$this->table} SET parent_id={$target},file_key='{$key}' WHERE id={$id}");
            $this->removeOld($this->folder($parent),$entry['file_key']);
        }
    }

    public function used(int $resource): bool
    {
        $p = TABLE_PREFIX;
        return (bool)$this->row("SELECT r.id FROM {$p}af_atf_resource_revisions r WHERE r.resource_id={$resource} AND (
            EXISTS(SELECT 1 FROM {$p}af_atf_resource_refs x WHERE x.resource_revision_id=r.id) OR
            EXISTS(SELECT 1 FROM {$p}af_atf_resource_dependencies d WHERE d.target_revision_id=r.id) OR
            EXISTS(SELECT 1 FROM {$p}af_atf_collection_items c WHERE c.resource_id=r.resource_id) OR
            EXISTS(SELECT 1 FROM {$p}af_atf_compatibility c WHERE c.resource_revision_id=r.id)) LIMIT 1");
    }

    public function delete(array $entry): void
    {
        $id = (int)$entry['id'];
        if ($entry['kind'] === 'folder') {
            if ($this->row("SELECT id FROM {$this->table} WHERE parent_id={$id} LIMIT 1")) {
                throw new DomainException('atf.files_used');
            }
            $dir = $this->storage->uploadsDirectory($this->folder($id),true);
            if (!@rmdir($dir)) throw new DomainException('atf.files_used');
            $this->query("DELETE FROM {$this->table} WHERE id={$id}");
            return;
        }
        if ((int)$entry['media_id']) throw new DomainException('atf.files_pending');
        if ($this->used((int)$entry['resource_id'])) throw new DomainException('atf.files_used');
        $folder = $this->folder((int)$entry['parent_id']);
        // Delete the replaceable physical copy. Catalog history, backlinks and public blobs survive.
        $this->query("DELETE FROM {$this->table} WHERE id={$id}");
        $this->removeOld($folder,$entry['file_key']);
    }

    public function present(array $entry): bool
    {
        try {
            $path = $this->storage->managedPath($this->folder((int)$entry['parent_id']),$entry['file_key']);
            return !is_link($path) && is_file($path);
        } catch (DomainException) {
            return false;
        }
    }

    public function recover(array $entry): void
    {
        $facts = $this->info($entry);
        $folder = $this->folder((int)$entry['parent_id']);
        try {
            $this->storage->readManaged($folder,$entry['file_key'],$facts['sha256'],$facts['bytes']);
            return;
        } catch (DomainException $error) {
            if (!in_array($error->getMessage(), ['atf.files_missing','atf.files_integrity'],true)) throw $error;
        }
        $id = (int)$entry['id'];
        $key = bin2hex(random_bytes(16));
        $this->storage->uploadsDirectory($folder,true);
        $bytes = $this->storage->readPrivate($facts['sha256'],4194304);
        $this->storage->storeManaged($folder,$key,$facts['sha256'],$bytes);
        $this->query("UPDATE {$this->table} SET file_key='{$key}' WHERE id={$id}");
        $this->removeOld($folder,$entry['file_key']);
    }

    public function reconcile(int $parent, bool $clean): array
    {
        $directory = $this->storage->uploadsDirectory($this->folder($parent));
        $registered = $this->query("SELECT file_key,kind FROM {$this->table} WHERE parent_id={$parent}");
        $keys = [];
        while ($entry = $this->db->fetch_array($registered)) $keys[$entry['file_key']] = $entry['kind'];
        $unknown = [];
        $removed = 0;
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $file) {
            $name = $file->getFilename();
            $managed = preg_match('/^(?:f-([a-f0-9]{32})\.atf|d-([a-f0-9]{32}))$/D',$name,$match) === 1;
            if ($managed && !$file->isLink()) {
                $key = $match[1] ?: $match[2];
                $kind = $match[1] ? 'file' : 'folder';
                if (($keys[$key] ?? '') === $kind
                    && ($kind === 'folder' ? $file->isDir() : $file->isFile())) continue;
                if ($clean && $file->getMTime() < time()-86400
                    && ($kind === 'file' ? ($file->isFile() && @unlink($file->getPathname()))
                        : ($file->isDir() && @rmdir($file->getPathname())))) {
                    if (++$removed >= 50) break;
                    continue;
                }
            }
            $unknown[] = $name;
            if (count($unknown) === 50 || $removed === 50) break;
        }
        return ['unknown'=>$unknown, 'removed'=>$removed];
    }
}
