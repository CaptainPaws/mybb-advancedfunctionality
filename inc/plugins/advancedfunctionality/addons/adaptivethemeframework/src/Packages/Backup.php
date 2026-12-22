<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Infrastructure\Storage;
use ATF\Infrastructure\Operations;
use ATF\Build\Compiler;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/Environment.php';
require_once dirname(__DIR__).'/Infrastructure/Operations.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';
require_once dirname(__DIR__).'/Build/Compiler.php';

/** Private same-installation backup. Files remain content-addressed and pinned separately. */
final class Backup
{
    private const TABLES = [
        'families'=>['id,portable_id,slug,origin,name,active_revision_id,status','id'],
        'family_revisions'=>['id,family_id,revision_no,schema_version,config_json,digest,parent_revision_id,state,edit_version','id'],
        'resources'=>['id,portable_id,slug,type,origin,owner,state','id'],
        'resource_revisions'=>['id,resource_id,revision_no,schema_version,passport_json,blob_hash,digest,status','id'],
        'resource_dependencies'=>['resource_revision_id,target_revision_id,required,role','resource_revision_id,target_revision_id,role'],
        'compatibility'=>['family_id,resource_revision_id,edit_version,technical,artistic,enabled,reason,overrides','family_id,resource_revision_id'],
        'collections'=>['id,portable_id,name','id'],
        'collection_items'=>['collection_id,resource_id','collection_id,resource_id'],
    ];

    /** Portable summaries omit local primary keys, actors and active publication pointers. */
    public static function portableSettings(object $db,array $families,bool $all): object
    {
        $p = TABLE_PREFIX.'af_atf_';
        $history = [];
        $ids = [];
        foreach ($families as $family) $ids[(int)$family->internalId] = $family->config()->portableId;
        if ($ids) {
            $list = implode(',',array_keys($ids));
            $query = PortableGraph::query($db,"SELECT family_id,package_id,digest,manifest
                FROM {$p}family_imports WHERE family_id IN ({$list}) ORDER BY family_id");
            while ($row = $db->fetch_array($query)) {
                $manifest = json_decode($row['manifest'],true,64,JSON_THROW_ON_ERROR);
                $history[] = ['family'=>$ids[(int)$row['family_id']],'package'=>$row['package_id'],'sha256'=>$row['digest']]
                    + array_intersect_key($manifest,array_flip(['type','name','version','author','license']));
            }
        }
        $settings = new \stdClass();
        if ($all) {
            foreach (['presets','backgrounds'] as $kind) {
                $source = af_atf_config_library($kind);
                if ($source['issues']) throw new DomainException('atf.backup_library');
                $settings->$kind = $source['library'];
            }
        }
        return (object)['version'=>1,'libraries'=>$settings,'imports'=>$history,
            'legacyFileDigests'=>self::legacyFiles($settings->backgrounds ?? [])];
    }

    private static function legacyFiles(array $library): array
    {
        require_once __DIR__.'/LibraryRestore.php';
        $files = [];
        foreach ([...array_values($library['records'] ?? []), $library['stock'] ?? []] as $record) {
            try {
                $files += LibraryRestore::assets($record);
            } catch (DomainException $error) {
                // Capture keeps the library entry. Restore and impact analysis treat its files as unresolved.
            }
        }
        return $files;
    }

    public static function stored(object $db,int $id): array
    {
        $p = TABLE_PREFIX.'af_atf_';
        $query = PortableGraph::query($db,"SELECT b.digest FROM {$p}backups b JOIN {$p}operations o
            ON o.id=b.operation_id AND o.kind='studio_backup' AND o.state='done' WHERE b.operation_id={$id}");
        $row = $db->fetch_array($query);
        if (!$row) throw new DomainException('atf.backup_missing');
        $raw = Storage::configured()->readPrivate($row['digest'],16777216);
        $data = json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if (($data['format'] ?? '') !== 'atf-studio-backup' || ($data['version'] ?? 0) !== 1) {
            throw new DomainException('atf.backup_format');
        }
        return $data;
    }

    public static function reindex(object $db,int $id,int $operation,float $deadline): void
    {
        $data = self::stored($db,$id);
        $p = TABLE_PREFIX.'af_atf_';
        af_atf_config_store('config')->transaction(static function () use ($db,$data,$p,$id,$operation,$deadline): void {
            $catalog = new \ATF\Assets\Catalog($db);
            $hashes = $pins = [];
            $unresolved = 0;
            foreach ($data['resource_revisions'] as $item) {
                if (microtime(true)>= $deadline) throw new DomainException('atf.backup_deadline');
                $revision = (int)$item['id'];
                foreach ([$item['blob_hash'],json_decode($item['passport_json'],true,64,JSON_THROW_ON_ERROR)['media']['source'] ?? null] as $hash) {
                    if (is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)) $hashes[$hash] = true;
                }
                try {
                    $row = $catalog->revision($revision);
                    if (!hash_equals($item['digest'],$row['digest'])) throw new DomainException('atf.backup_digest');
                    $catalog->pinHistorical('backup',$id,$revision);
                    $pins[$revision] = true;
                } catch (DomainException $error) {
                    $unresolved++;
                }
            }
            foreach ($data['legacyFileDigests'] ?? [] as $hash) {
                if (is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)) $hashes[$hash] = true;
            }
            foreach (array_chunk(array_keys($hashes),100) as $batch) {
                $values = implode(',',array_map(static fn(string $hash): string => "({$id},'{$hash}')",$batch));
                PortableGraph::query($db,"INSERT INTO {$p}backup_blobs (operation_id,digest) VALUES {$values}
                    ON DUPLICATE KEY UPDATE digest=digest");
            }
            PackageJobs::result($db,$operation,null,['backup'=>$id,'pins'=>count($pins),'digests'=>count($hashes),
                'unresolved'=>$unresolved,'legacyKnown'=>isset($data['legacyFileDigests'])]);
        });
    }

    public static function enqueue(object $db, int $actor): int
    {
        if (!\ATF\Infrastructure\Environment::workerAllowed()) {
            throw new DomainException('atf.worker_disabled');
        }
        $digest = hash('sha256', random_bytes(32));
        return (new Operations($db))->enqueue('studio_backup', $actor, $actor, $digest, 'private-v1');
    }

    public static function capture(object $db, array $job, float $deadline, int $limit): int
    {
        $storage = Storage::configured();
        $query = static fn(string $sql) => $db->write_query($sql, true) ?: throw new RuntimeException('atf.backup_store');
        $p = TABLE_PREFIX.'af_atf_';
        $op = (int)$job['id'];
        $actor = (int)$job['actor'];
        $existing = $db->fetch_array($query("SELECT digest FROM {$p}backups WHERE operation_id={$op}"));
        if ($existing) {
            $storage->readPrivate($existing['digest'], $limit);
            return 100;
        }
        $query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            $data = ['format'=>'atf-studio-backup','version'=>1];
            $budget = min(8388608, intdiv($limit, 6));
            $blobs = [];
            foreach (self::TABLES as $name=>[$columns,$order]) {
                $data[$name] = [];
                $rows = $query("SELECT {$columns} FROM {$p}{$name} ORDER BY {$order} LIMIT 4097");
                while ($row = $db->fetch_array($rows)) {
                    $budget -= strlen(json_encode($row, JSON_THROW_ON_ERROR)) + 256;
                    if ($budget < 0 || count($data[$name]) >= 4096 || microtime(true) > $deadline) {
                        throw new DomainException('atf.backup_budget');
                    }
                    if (isset($row['blob_hash'])) $blobs[$row['blob_hash']] = true;
                    if ($name === 'resource_revisions' && isset($row['blob_hash'])) {
                        $passport = json_decode($row['passport_json'],true,64,JSON_THROW_ON_ERROR);
                        if (is_string($passport['media']['source'] ?? null)) $blobs[$passport['media']['source']] = true;
                    } elseif ($name === 'family_revisions') {
                        $config = json_decode($row['config_json'],true,64,JSON_THROW_ON_ERROR);
                        foreach ($config['extensions']['javascript'] ?? [] as $module) {
                            if (!is_string($module['digest'] ?? null)) throw new DomainException('atf.backup_format');
                            $blobs[$module['digest']] = true;
                        }
                    }
                    $data[$name][] = $row;
                }
            }
            foreach (['presets','backgrounds'] as $kind) {
                $state = af_atf_config_library($kind);
                if ($state['issues'] || $state['migration'] !== 'ready') throw new DomainException('atf.backup_library');
                $data['libraries'][$kind] = $state['library'];
            }
            $data['legacyFileDigests'] = self::legacyFiles($data['libraries']['backgrounds']);
            foreach ($blobs as $digest=>$_) {
                if (microtime(true) > $deadline) throw new DomainException('atf.backup_deadline');
                $storage->readPrivate($digest, min($limit, 4194304));
            }
            $bytes = Compiler::canonicalJson($data);
            $digest = hash('sha256', $bytes);
            $storage->archive($storage->stage($bytes, min(16777216,$limit)), $digest);
            $query("INSERT INTO {$p}backups (operation_id,digest,actor,created_at)
                VALUES ({$op},'{$digest}',{$actor},UNIX_TIMESTAMP())");
            foreach ($data['resource_revisions'] as $revision) {
                $revisionId = (int)$revision['id'];
                $query("INSERT INTO {$p}resource_refs (scope,source_id,resource_revision_id,role)
                    SELECT 'backup',{$op},id,'backup' FROM {$p}resource_revisions WHERE id={$revisionId}
                    ON DUPLICATE KEY UPDATE source_id={$op}");
            }
            foreach (array_chunk(array_keys($blobs), 100) as $chunk) {
                $values = implode(',', array_map(static fn($hash) => "({$op},'{$hash}')", $chunk));
                $query("INSERT INTO {$p}backup_blobs (operation_id,digest) VALUES {$values}");
            }
            $query('COMMIT');
            return 100;
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK', true);
            throw $error;
        }
    }

    public static function draft(object $db, string $digest, string $slug, int $revision): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) throw new DomainException('atf.backup_digest');
        $p = TABLE_PREFIX.'af_atf_';
        $result = $db->write_query("SELECT b.operation_id FROM {$p}backups b JOIN {$p}operations o
            ON b.operation_id=o.id AND o.kind='studio_backup' AND o.state='done' WHERE b.digest='{$digest}' LIMIT 1", true);
        if (!$result || !$db->fetch_array($result)) throw new DomainException('atf.backup_missing');
        $data = json_decode(Storage::configured()->readPrivate($digest, 16777216), true, 64, JSON_THROW_ON_ERROR);
        if ($data['format'] !== 'atf-studio-backup' || $data['version'] !== 1) throw new DomainException('atf.backup_format');
        foreach ($data['families'] as $family) {
            if ($family['slug'] !== $slug || $family['origin'] !== 'custom') continue;
            foreach ($data['family_revisions'] as $row) {
                if ($row['family_id'] === $family['id'] && (int)$row['revision_no'] === $revision && $row['state'] === 'draft') {
                    return $row;
                }
            }
        }
        throw new DomainException('atf.backup_draft');
    }
}
