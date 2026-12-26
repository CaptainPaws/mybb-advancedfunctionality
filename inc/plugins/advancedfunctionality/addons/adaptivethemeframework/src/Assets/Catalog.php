<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/HeaderAppearance.php';

/** Internal writer for already authorized ACP/worker operations. No HTTP or runtime entry point. */
final class Catalog
{
    public function __construct(private readonly object $db)
    {
        if (!defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) {
            throw new DomainException('atf.catalog_disabled');
        }
    }

    private function query(string $sql): mixed
    {
        $result = $this->db->write_query($sql, true);
        if ($result === false) {
            throw new \RuntimeException('atf.catalog_database');
        }
        return $result;
    }

    private function row(string $sql): array
    {
        return $this->db->fetch_array($this->query($sql)) ?: throw new DomainException('atf.missing_resource');
    }

    private function transaction(callable $operation): mixed
    {
        $this->query('START TRANSACTION');
        try {
            $result = $operation();
            $this->query('COMMIT');
            return $result;
        } catch (\Throwable $exception) {
            $this->db->write_query('ROLLBACK', true);
            throw $exception;
        }
    }

    private function text(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[^\p{Cc}]{1,191}$/uD', $value) || trim($value) === '') {
            throw new DomainException('atf.resource_text');
        }
        return "'".$this->db->escape_string($value)."'";
    }

    private function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-z][a-z0-9._-]{0,95}$/D', $value)) {
            throw new DomainException('atf.resource_key');
        }
        return $value;
    }

    private function uuid(string $value): string
    {
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value)) {
            throw new DomainException('atf.resource_uuid');
        }
        return $value;
    }

    public const TYPES = ['palette','background','header','image','svg','texture','icon','color','ornament',
        'material','frame','typography','icon-set','effect','animation','recipe','template','css','javascript'];
    public const MEDIA_TYPES = ['background','image','svg','texture','icon','ornament'];

    public function create(string $uuid, string $slug, string $type, string $owner): int
    {
        if (in_array($type, ['font', 'woff', 'woff2', 'ttf', 'otf'], true)) {
            throw new DomainException('atf.use_editor_fonts');
        }
        if (!in_array($type, self::TYPES, true)) throw new DomainException('atf.resource_role');
        $this->query('INSERT INTO '.TABLE_PREFIX."af_atf_resources
            (portable_id,slug,type,origin,owner,state,created_at,updated_at)
            VALUES ('{$this->uuid($uuid)}','{$this->key($slug)}','{$this->key($type)}',
                'custom','{$this->key($owner)}','draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
        return (int)$this->db->insert_id();
    }

    public function createWithRevision(string $uuid, string $slug, string $type, array $passport, ?array $media, ?callable $bind = null): array
    {
        $saved = $this->transaction(function () use ($uuid,$slug,$type,$passport,$media,$bind): array {
            $id = $this->create($uuid, $slug, $type, 'adaptivethemeframework');
            $revision = $this->appendRevision($id, 0, $passport, $media, null, null, true);
            if ($bind !== null) $bind($id, $revision);
            return ['resourceId'=>$id,'revisionId'=>$revision];
        });
        if ($media !== null) {
            require_once dirname(__DIR__).'/Runtime/Events.php';
            \ATF\Runtime\Events::notify('resource.validated', ['revisionId'=>$saved['revisionId']]);
        }
        return $saved;
    }

    /** Storage::archive must have verified the private bytes before metadata registration. */
    private function blob(array $blob): string
    {
        $hash = $blob['sha256'] ?? null;
        $bytes = $blob['bytes'] ?? null;
        $mime = $blob['mime'] ?? null;
        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !is_int($bytes) || $bytes < 1 || !is_string($mime)
            || !preg_match('~^[a-z0-9.-]{1,32}/[a-z0-9.+-]{1,80}$~D', $mime)) {
            throw new DomainException('atf.blob_metadata');
        }
        $table = TABLE_PREFIX.'af_atf_asset_blobs';
        $this->query("INSERT INTO {$table} (sha256,storage_key,bytes,mime,status,created_at)
            VALUES ('{$hash}','{$hash}',{$bytes},'{$mime}','private',UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE sha256=sha256");
        $row = $this->row("SELECT * FROM {$table} WHERE sha256='{$hash}' FOR UPDATE");
        if ((int)$row['bytes'] !== $bytes || $row['mime'] !== $mime || $row['status'] === 'quarantined') {
            throw new DomainException('atf.blob_conflict');
        }
        return "'{$hash}'";
    }

    /** Portable bytes and graph have been validated by the queue. Uses its enclosing transaction. */
    public function appendPortable(int $resource,int $expected,array $passport,string $type,?string $historical = null): int
    {
        if ($historical !== null && !in_array($historical,['archived','quarantined','deprecated'],true)) {
            throw new DomainException('atf.package_payload');
        }
        $derivative = $passport['media'] ?? null;
        $id = $this->appendRevision($resource,$expected,$passport,null,null,$derivative,true,$historical);
        $record = $this->revision($id);
        if ($record['type'] !== $type) throw new DomainException('atf.resource_role');
        if ($historical !== null && $derivative === null) return $id;
        if ($type === 'palette') {
            require_once __DIR__.'/Compatibility.php';
            Compatibility::palette($passport['colors'] ?? [],[],0);
        } elseif ($type === 'header') {
            require_once __DIR__.'/HeaderAppearance.php';
            HeaderAppearance::design($passport['design'] ?? []);
            if (!is_string($passport['afnRevision'] ?? null)) throw new DomainException('atf.invalid_header_snapshot');
        } elseif (in_array($type,['css','javascript'],true)) {
            $code = $passport['code'] ?? [];
            if (!is_string($code['sha256'] ?? null) || !is_int($code['bytes'] ?? null)) throw new DomainException('atf.package_extension');
            $source = \ATF\Infrastructure\Storage::configured()->readPrivate($code['sha256'],32768);
            if (strlen($source) !== $code['bytes']) throw new DomainException('atf.package_extension');
            $blob = $this->blob(['sha256'=>$code['sha256'],'bytes'=>$code['bytes'],'mime'=>'text/plain']);
            $prefix = TABLE_PREFIX.'af_atf_';
            // A catalog source is a private attachment, with no build capability or trust grant.
            $this->query("UPDATE {$prefix}resource_revisions SET blob_hash={$blob} WHERE id={$id}");
            $this->query("UPDATE {$prefix}asset_blobs SET status='validated' WHERE sha256={$blob} AND status='private'");
        } else {
            $this->verifyCatalogType($record,$passport);
        }
        $p = TABLE_PREFIX.'af_atf_';
        $this->query("UPDATE {$p}resource_revisions SET status='validated' WHERE id={$id} AND status='draft'");
        if ($derivative !== null) {
            $hash = $record['blob_hash'];
            $this->query("UPDATE {$p}asset_blobs SET status='validated' WHERE sha256='{$hash}' AND status='private'");
        }
        return $id;
    }

    public function append(int $resource, int $expected, array $passport): int
    {
        return $this->appendRevision($resource, $expected, $passport, null);
    }

    public function admitMedia(int $resource, int $expected, int $mediaId, int $actor, array $passport, ?callable $bind = null, bool $automatic = false): int
    {
        $media = [$mediaId, $actor, $automatic];
        if ($bind === null) return $this->appendRevision($resource, $expected, $passport, $media);
        $revision = $this->transaction(function () use ($resource,$expected,$media,$passport,$bind): int {
            $revision = $this->appendRevision($resource, $expected, $passport, $media, null, null, true);
            $bind($resource, $revision);
            return $revision;
        });
        require_once dirname(__DIR__).'/Runtime/Events.php';
        \ATF\Runtime\Events::notify('resource.validated', ['revisionId'=>$revision]);
        return $revision;
    }

    public function appendWithExistingMedia(int $resource, int $expected, array $passport, int $previous): int
    {
        $revision = $this->revision($previous);
        if ((int)$revision['resource_id'] !== $resource || (int)$revision['revision_no'] !== $expected
            || !$this->eligible($previous,true)) throw new DomainException('atf.unverified_derivative');
        $record = json_decode($revision['passport_json'], true, 64, JSON_THROW_ON_ERROR);
        $media = $record['media'] ?? [];
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        require_once __DIR__.'/Media.php';
        [,$bytes] = Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), [
            'mime'=>$media['mime'] ?? '', 'original_hash'=>$media['source'] ?? '',
            'derivative'=>json_encode($media, JSON_THROW_ON_ERROR),
        ]);
        if (!hash_equals((string)$revision['blob_hash'], hash('sha256',$bytes))) {
            throw new DomainException('atf.unverified_derivative');
        }
        return $this->appendRevision($resource,$expected,$passport,null,null,$media);
    }

    /** Register a reference to a verified file already shipped by ATF, without a duplicate blob. */
    public function seedPackaged(string $path, string $digest, int $snapshot): void
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('security')
            || !\ATF\Application\StudioV1::allowed('create') || $snapshot < 1) throw new DomainException('atf.seed_denied');
        require_once dirname(__DIR__).'/Families/SystemProfile.php';
        \ATF\Families\SystemProfile::verify([$path=>$digest]);
        $type = str_ends_with($path, '.svg') ? 'svg' : 'css';
        $hash = hash('sha256', 'atf-packaged:'.$path);
        $uuid = substr($hash,0,8).'-'.substr($hash,8,4).'-4'.substr($hash,13,3).'-8'.substr($hash,17,3).'-'.substr($hash,20,12);
        $slug = 'atf.packaged.'.substr($hash,0,32);
        $p = TABLE_PREFIX;
        $this->query("INSERT INTO {$p}af_atf_resources (portable_id,slug,type,origin,owner,state,created_at,updated_at)
            VALUES ('{$uuid}','{$slug}','{$type}','system','adaptivethemeframework','validated',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE id=id");
        $resource = $this->row("SELECT id,portable_id,origin,type,owner FROM {$p}af_atf_resources WHERE slug='{$slug}' FOR UPDATE");
        if ($resource['portable_id'] !== $uuid || $resource['origin'] !== 'system' || $resource['type'] !== $type
            || $resource['owner'] !== 'adaptivethemeframework') throw new DomainException('atf.seed_conflict');
        $id = (int)$resource['id'];
        $prior = $this->db->fetch_array($this->query("SELECT id,revision_no,passport_json FROM {$p}af_atf_resource_revisions
            WHERE resource_id={$id} ORDER BY revision_no DESC LIMIT 1 FOR UPDATE"));
        $revision = (int)($prior['id'] ?? 0);
        $previous = json_decode($prior['passport_json'] ?? '{}', true, 32, JSON_THROW_ON_ERROR);
        if (($previous['sha256'] ?? null) !== $digest) {
            $number = (int)($prior['revision_no'] ?? 0) + 1;
            $passport = json_encode(['schemaVersion'=>1,'portableId'=>$uuid,'slug'=>$slug,'type'=>$type,
                'name'=>basename($path),'author'=>'AdvancedFunctionality','source'=>'ATF distribution',
                'license'=>'distribution','description'=>'','tags'=>[],'dependencies'=>[],'revision'=>$number,
                'packagedPath'=>$path,'sha256'=>$digest], JSON_THROW_ON_ERROR);
            $checksum = hash('sha256', $passport);
            $json = $this->db->escape_string($passport);
            $this->query("INSERT INTO {$p}af_atf_resource_revisions
                (resource_id,revision_no,schema_version,passport_json,digest,status,created_at)
                VALUES ({$id},{$number},1,'{$json}','{$checksum}','validated',UNIX_TIMESTAMP())");
            $revision = (int)$this->db->insert_id();
        }
        $this->query("INSERT INTO {$p}af_atf_resource_refs (scope,source_id,resource_revision_id,role)
            VALUES ('snapshot',{$snapshot},{$revision},'{$type}') ON DUPLICATE KEY UPDATE source_id=source_id");
    }

    public function installBuiltInStyles(): void
    {
        if (!defined('IN_ADMINCP')) throw new DomainException('atf.seed_denied');
        require_once dirname(__DIR__).'/Components/Recipe.php';
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        $materials = \ATF\Components\Recipe::presets();
        $defaultEffect = \ATF\Components\Recipe::defaults();
        foreach ($materials as $key=>$material) {
            \ATF\Components\Recipe::validate($key, (object)$material, (object)$defaultEffect);
            $this->seedBuiltInStyle('material', $key, ucfirst($key), $material, $defaultEffect);
        }
        $names = [
            'reveal'=>'Fade in', 'fade-out'=>'Fade out', 'lift'=>'Lift on hover', 'slide'=>'Gentle slide',
            'scale'=>'Scale on hover', 'pulse'=>'Soft pulse', 'glow'=>'Glow on hover', 'shine'=>'Moving shine',
            'tint'=>'Accent tint', 'border'=>'Border highlight', 'ornament'=>'Ornament highlight',
            'sway'=>'Gentle sway', 'twinkle'=>'Soft twinkle', 'transition'=>'Visual state transition',
        ];
        $effects = ['glow','shine','tint','border','ornament'];
        foreach (\ATF\Families\VisualPolicy::EFFECTS as $key) {
            $trigger = match ($key) {
                'reveal', 'fade-out', 'slide', 'pulse', 'sway', 'twinkle' => 'visible',
                'transition' => 'state',
                default => 'hover',
            };
            $rule = ['type'=>$key, 'trigger'=>$trigger, 'state'=>'default',
                'duration'=>1200, 'delay'=>0, 'intensity'=>35, 'iterations'=>1,
                'direction'=>'normal', 'easing'=>'ease-out'];
            \ATF\Families\VisualPolicy::effect((object)$rule);
            $this->seedBuiltInStyle(in_array($key, $effects, true) ? 'effect' : 'animation', $key, $names[$key],
                $materials['matte'], $defaultEffect+['managed'=>$rule]);
        }
    }

    private function seedBuiltInStyle(string $type, string $key, string $name, array $material, array $effect): void
    {
        $slug = 'atf.builtin.'.$type.'.'.$key;
        $passport = ['schemaVersion'=>1, 'name'=>$name, 'author'=>'AdvancedFunctionality',
            'license'=>'distribution', 'source'=>'ATF distribution', 'description'=>'',
            'tags'=>[], 'dependencies'=>[], 'legacyKey'=>$key, 'material'=>$material, 'effect'=>$effect];
        $passport['sourceDigest'] = hash('sha256', json_encode($passport, JSON_THROW_ON_ERROR));
        try {
            $this->appendRevision(0, 0, $passport, null, [$type, $slug], null, false, 'validated');
        } catch (DomainException $error) {
            // A pre-existing resource occupying a bundled slug keeps its identity and content.
            if ($error->getMessage() !== 'atf.seed_conflict') throw $error;
        }
    }

    public function seedLegacy(string $type, string $key, array $passport, ?array $media, bool $inTransaction = false): int
    {
        if (!defined('IN_ADMINCP') || (!\ATF\Application\StudioV1::allowed('security') && !($type === 'palette' && $inTransaction))
            || !\ATF\Application\StudioV1::allowed('assets') || !in_array($type, ['palette','background','header'], true)
            || ($media !== null && $type !== 'background')
            || ($type === 'background' && $media === null && ($passport['migrationStatus'] ?? null) !== 'legacy-only')) throw new DomainException('atf.seed_denied');
        if (($passport['legacyKey'] ?? null) !== $key) throw new DomainException('atf.seed_key');
        $slug = $this->key('legacy.'.$type.'.'.$key);
        return $this->appendRevision(0, 0, $passport, $media, [$type, $slug], null, $inTransaction);
    }

    private function bindSource(string $kind, array $passport, int $resource): void
    {
        $key = $this->key($passport['legacyKey'] ?? null);
        $digest = $passport['sourceDigest'] ?? '';
        if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) throw new DomainException('atf.seed_digest');
        $table = TABLE_PREFIX.'af_atf_source_map';
        $where = "owner='adaptivethemeframework' AND kind='{$kind}' AND source_key='{$key}'";
        $row = $this->db->fetch_array($this->query("SELECT resource_id,source_digest FROM {$table} WHERE {$where} FOR UPDATE"));
        if ($row) {
            if ((int)$row['resource_id'] !== $resource || ($kind !== 'palette' && $row['source_digest'] !== $digest)) {
                throw new DomainException('atf.seed_conflict');
            }
            if ($row['source_digest'] !== $digest) {
                $this->query("UPDATE {$table} SET source_digest='{$digest}' WHERE {$where}");
            }
            return;
        }
        $this->query("INSERT INTO {$table} (owner,kind,source_key,resource_id,source_digest)
            VALUES ('adaptivethemeframework','{$kind}','{$key}',{$resource},'{$digest}')");
    }

    private function appendRevision(int $resource, int $expected, array $passport, ?array $media, ?array $seed = null,
        ?array $derivative = null, bool $inTransaction = false, ?string $historical = null): int
    {
        foreach (['name', 'license', 'author', 'source'] as $attribute) {
            $this->text($passport[$attribute] ?? null);
        }
        $edges = $passport['dependencies'] ?? null;
        if (($passport['schemaVersion'] ?? null) !== 1 || !is_array($edges) || !array_is_list($edges)
            || count($edges) > 256 || !is_array($passport['tags'] ?? null)
            || !is_string($passport['description'] ?? null)) {
            throw new DomainException('atf.passport');
        }
        foreach ($passport['tags'] as $tag) {
            $this->text($tag);
        }
        if (count($passport['tags']) > 32 || strlen($passport['description']) > 4096) {
            throw new DomainException('atf.passport_limit');
        }
        if (isset($passport['decoration'])) {
            require_once __DIR__.'/Decoration.php';
            if (!is_array($passport['decoration'])) throw new DomainException('atf.decoration_settings');
            $passport['decoration'] = Decoration::validate($passport['decoration']);
        }
        unset($passport['media'], $passport['blob']);
        $validated = false;
        $write = function () use ($resource, $expected, $passport, $edges, $media, $seed, $derivative, $historical, &$validated) {
            $prefix = TABLE_PREFIX;
            $revisions = $prefix.'af_atf_resource_revisions';
            if ($seed !== null) {
                [$type,$slug] = $seed;
                $previous = $this->db->fetch_array($this->query("SELECT r.id AS resource_id,r.origin,r.type,v.id,v.passport_json,v.revision_no
                    FROM {$prefix}af_atf_resources r LEFT JOIN {$revisions} v ON v.resource_id=r.id
                    WHERE r.slug='{$slug}' ORDER BY v.revision_no DESC LIMIT 1 FOR UPDATE"));
                if ($previous) {
                    $old = json_decode($previous['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
                    $unchanged = ($old['sourceDigest'] ?? null) === $passport['sourceDigest'];
                    if ($previous['origin'] !== 'system' || $previous['type'] !== $type
                        || (!$unchanged && $type !== 'palette') || empty($previous['id'])) {
                        throw new DomainException('atf.seed_conflict');
                    }
                    $resource = (int)$previous['resource_id'];
                    if ($unchanged) {
                        $this->bindSource($type, $passport, $resource);
                        return (int)$previous['id'];
                    }
                    $expected = (int)$previous['revision_no'];
                } else {
                    $bytes = random_bytes(16);
                    $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
                    $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
                    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
                    $this->query("INSERT INTO {$prefix}af_atf_resources
                        (portable_id,slug,type,origin,owner,state,created_at,updated_at)
                        VALUES ('{$uuid}','{$slug}','{$type}','system','adaptivethemeframework','draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                    $resource = (int)$this->db->insert_id();
                }
            }
            if ($seed !== null) $this->bindSource($type, $passport, $resource);
            $identity = $this->row("SELECT * FROM {$prefix}af_atf_resources WHERE id={$resource} FOR UPDATE");
            if (($identity['origin'] === 'system' && $seed === null) || in_array($identity['state'], ['quarantined','archived','deleted'], true)) {
                throw new DomainException('atf.protected_resource');
            }
            $last = $this->row("SELECT MAX(revision_no) AS n FROM {$revisions} WHERE resource_id={$resource}");
            if ((int)$last['n'] !== $expected) {
                throw new DomainException('atf.resource_conflict');
            }
            $status = $seed !== null && ($passport['migrationStatus'] ?? null) === 'legacy-only' ? 'quarantined' : 'draft';
            if ($media !== null) {
                if (!in_array($identity['type'], self::MEDIA_TYPES, true)) throw new DomainException('atf.resource_role');
                [$mediaId, $actor] = $media;
                $record = $this->db->fetch_array($this->query("SELECT original_hash,mime,derivative FROM {$prefix}af_atf_media
                    WHERE id={$mediaId} AND actor={$actor} AND state IN ('review','accepted') FOR UPDATE"));
                if (!$record) throw new DomainException('atf.media_state');
                $pendingAcceptance = !empty(json_decode($record['derivative'], true, 32, JSON_THROW_ON_ERROR)['acceptance']);
                if ($pendingAcceptance !== ($media[2] ?? false)) throw new DomainException('atf.media_state');
                require_once dirname(__DIR__).'/Infrastructure/Storage.php';
                require_once __DIR__.'/Media.php';
                [$derivative] = Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), $record);
            }
            if ($derivative !== null) {
                $isSvg = $derivative['mime'] === 'image/svg+xml';
                if (($identity['type'] === 'svg' && !$isSvg)
                    || (in_array($identity['type'], ['background','image','texture'], true) && $isSvg)) {
                    throw new DomainException('atf.media_type');
                }
                $passport['blob'] = array_intersect_key($derivative, array_flip(['sha256', 'bytes', 'mime']));
                $passport['media'] = $derivative;
                $status = 'validated';
            }
            if (isset($passport['decoration']) && (($derivative['mime'] ?? null) !== 'image/svg+xml'
                || !in_array($identity['type'],['svg','ornament','icon'],true))) {
                throw new DomainException('atf.decoration_settings');
            }
            if ($historical !== null) $status = $historical;
            $number = $expected + 1;
            $passport = ['portableId' => $identity['portable_id'], 'slug' => $identity['slug'],
                'type' => $identity['type'], 'owner' => $identity['owner'], 'revision' => $number,
                'origin' => $identity['origin'], 'status' => $status] + $passport;
            $raw = json_encode($passport, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE, 64);
            if (strlen($raw) > 262144) {
                throw new DomainException('atf.passport_limit');
            }
            $hash = hash('sha256', $raw);
            $json = $this->db->escape_string($raw);
            $blob = isset($passport['blob']) ? $this->blob($passport['blob']) : 'NULL';
            $this->query("INSERT INTO {$revisions}
                (resource_id,revision_no,schema_version,passport_json,blob_hash,digest,status,created_at)
                VALUES ({$resource},{$number},1,'{$json}',{$blob},'{$hash}','{$status}',UNIX_TIMESTAMP())");
            $id = (int)$this->db->insert_id();
            if ($media !== null) {
                $this->query("UPDATE {$prefix}af_atf_asset_blobs SET status='validated'
                    WHERE sha256={$blob} AND status='private'");
            }
            foreach ($edges as $edge) {
                $target = $edge['revisionId'] ?? null;
                $role = $this->key($edge['role'] ?? null);
                if (!is_int($target) || $target < 1 || $target >= $id || !is_bool($edge['required'] ?? null)) {
                    throw new DomainException('atf.invalid_dependency');
                }
                // Immutable edges always point to older revisions, making cycles impossible.
                $row = $this->row("SELECT resource_id,status FROM {$revisions} WHERE id={$target} FOR UPDATE");
                if ((int)$row['resource_id'] === $resource || ($historical === null && in_array($row['status'], ['quarantined','archived'], true))) {
                    throw new DomainException('atf.invalid_dependency');
                }
                $required = (int)$edge['required'];
                $this->query("INSERT INTO {$prefix}af_atf_resource_dependencies
                    (resource_revision_id,target_revision_id,required,role) VALUES ({$id},{$target},{$required},'{$role}')");
            }
            $this->query("UPDATE {$prefix}af_atf_resources SET updated_at=UNIX_TIMESTAMP() WHERE id={$resource}");
            $validated = $status === 'validated';
            return $id;
        };
        $revision = $inTransaction ? $write() : $this->transaction($write);
        if ($validated && !$inTransaction) {
            require_once dirname(__DIR__).'/Runtime/Events.php';
            \ATF\Runtime\Events::notify('resource.validated', ['revisionId'=>$revision]);
        }
        return $revision;
    }

    public function collection(string $uuid, string $name): int
    {
        $this->query('INSERT INTO '.TABLE_PREFIX."af_atf_collections (portable_id,name)
            VALUES ('{$this->uuid($uuid)}',{$this->text($name)})");
        return (int)$this->db->insert_id();
    }

    public function collect(int $collection, int $resource): void
    {
        $p = TABLE_PREFIX;
        $this->query("INSERT INTO {$p}af_atf_collection_items (collection_id,resource_id)
            SELECT c.id,r.id FROM {$p}af_atf_collections c CROSS JOIN {$p}af_atf_resources r
            WHERE c.id={$collection} AND r.id={$resource} AND r.state NOT IN ('quarantined','deleted')");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.collection_member');
        }
    }

    public function renameCollection(int $collection, string $name): void
    {
        $p = TABLE_PREFIX;
        $this->row("SELECT id FROM {$p}af_atf_collections WHERE id={$collection}");
        $this->query("UPDATE {$p}af_atf_collections SET name={$this->text($name)} WHERE id={$collection}");
    }

    public function uncollect(int $collection, int $resource): void
    {
        $p = TABLE_PREFIX;
        $this->query("DELETE FROM {$p}af_atf_collection_items WHERE collection_id={$collection} AND resource_id={$resource}");
    }

    /** Copy the exact revision or append new tags. Both paths retain a shared, verified blob. */
    public function adjustRevisions(array $selection, array $tags, ?string $slug, bool $templates, ?callable $bind = null): array
    {
        if (!$selection || count($selection) > 50 || ($slug !== null && count($selection) !== 1)
            || ($slug === null && !$tags)) throw new DomainException('atf.passport_limit');
        sort($selection, SORT_NUMERIC);
        $assigned = $this->transaction(function () use ($selection,$tags,$slug,$templates,$bind): array {
            $p = TABLE_PREFIX;
            $result = [];
            foreach ($selection as $revision) {
                $source = $this->row("SELECT v.*,r.origin,r.type,r.state,r.owner,r.id AS asset_id
                    FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
                    WHERE v.id={$revision} FOR UPDATE");
                if (in_array($source['type'], ['css','javascript'], true) || ($source['type'] === 'template' && !$templates)
                    || in_array($source['status'], ['archived','quarantined'], true)
                    || in_array($source['state'], ['archived','quarantined'], true)
                    || ($slug === null && $source['origin'] === 'system')) throw new DomainException('atf.protected_resource');
                $passport = json_decode($source['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                if (isset($passport['packagedPath']) || (isset($passport['legacyKey'])
                    && ($slug === null || $source['type'] !== 'palette'))) throw new DomainException('atf.protected_resource');
                $derivative = $passport['media'] ?? null;
                if ($source['blob_hash'] !== null && (!is_array($derivative)
                    || !hash_equals($source['blob_hash'], $derivative['sha256'] ?? '') || !$this->eligible($revision,true))) {
                    throw new DomainException('atf.unverified_derivative');
                }
                $resource = (int)$source['asset_id'];
                $expected = (int)$source['revision_no'];
                if ($slug !== null) {
                    $bytes = random_bytes(16);
                    $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
                    $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
                    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($bytes),4));
                    $resource = $this->create($uuid,$slug,$source['type'],'adaptivethemeframework');
                    $expected = 0;
                    unset($passport['legacyKey'], $passport['sourceDigest'], $passport['legacyEnabled'], $passport['migrationStatus']);
                    $passport['copiedFrom'] = ['revisionId'=>$revision,'digest'=>$source['digest']];
                } else {
                    $passport['tags'] = array_values(array_unique(array_merge($passport['tags'],$tags)));
                }
                // The append path checks CAS and keeps every old revision immutable.
                $result[$resource] = $this->appendRevision($resource,$expected,$passport,null,null,$derivative,true);
                if ($bind !== null) $bind($resource, $result[$resource]);
            }
            return $result;
        });
        return $assigned;
    }

    public function listing(string $type, string $state, string $search, string $tag, int $collection, int $before, string $sort = 'newest', ?array $compatible = null, array $types = [], string $decorRole = ''): array
    {
        $p = TABLE_PREFIX;
        $conditions = ["r.state<>'deleted'"];
        if (in_array($type, self::TYPES, true)) $conditions[] = "r.type='{$type}'";
        $types = array_intersect(self::TYPES, $types);
        if ($types) $conditions[] = "r.type IN ('".implode("','", $types)."')";
        if (in_array($state, ['draft','validated','available','deprecated','archived','quarantined'], true)) {
            $conditions[] = "(CASE WHEN r.state='archived' THEN r.state ELSE COALESCE(v.status,r.state) END)='{$state}'";
        }
        $revisionFilter = '';
        if ($compatible !== null) {
            $ids = implode(',', array_map('intval',$compatible));
            $revisionFilter = $ids !== '' ? " AND x.id IN ({$ids})" : ' AND 1=0';
            $conditions[] = "v.id IS NOT NULL AND r.state<>'archived'";
        }
        $latest = "v.revision_no=(SELECT MAX(x.revision_no) FROM {$p}af_atf_resource_revisions x WHERE x.resource_id=r.id{$revisionFilter})";
        $displayName = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.name')),
            CONVERT(r.slug USING utf8mb4)) COLLATE utf8mb4_unicode_ci";
        $order = match ($sort) {
            'oldest'=>'r.id ASC', 'name'=>"{$displayName} ASC,r.id ASC", default=>'r.id DESC',
        };
        if ($before > 0) {
            if ($sort === 'name') {
                $cursor = $this->db->fetch_array($this->query("SELECT {$displayName} AS name FROM {$p}af_atf_resources r
                    LEFT JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id AND {$latest} WHERE r.id={$before}"));
                if ($cursor) {
                    $name = $this->db->escape_string($cursor['name']);
                    $conditions[] = "({$displayName}>'{$name}' OR ({$displayName}='{$name}' AND r.id>{$before}))";
                }
            } else {
                $conditions[] = $sort === 'oldest' ? "r.id>{$before}" : "r.id<{$before}";
            }
        }
        if ($collection > 0) $conditions[] = "EXISTS (SELECT 1 FROM {$p}af_atf_collection_items i
            WHERE i.resource_id=r.id AND i.collection_id={$collection})";
        if ($search !== '') {
            $needle = $this->db->escape_string(substr($search, 0, 120));
            $conditions[] = "(LOCATE('{$needle}',r.slug)>0 OR LOCATE('{$needle}',
                JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.name')))>0)";
        }
        if ($decorRole !== '') {
            $role = $this->db->escape_string($decorRole);
            $conditions[] = "JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.decoration.role'))='{$role}'";
        }
        if ($tag !== '') {
            $value = $this->db->escape_string(json_encode(substr($tag, 0, 120), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            $conditions[] = "JSON_CONTAINS(v.passport_json,'{$value}','$.tags')";
        }
        $where = implode(' AND ', $conditions);
        $result = $this->query("SELECT r.*,v.id AS revision_id,v.revision_no,v.passport_json,IF(r.state='archived','archived',v.status) AS status
            FROM {$p}af_atf_resources r LEFT JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
            AND {$latest}
            WHERE {$where} ORDER BY {$order} LIMIT 51");
        return $this->rows($result);
    }

    public function resource(int $id): ?array
    {
        $p = TABLE_PREFIX;
        return $this->db->fetch_array($this->query("SELECT r.*,v.id AS revision_id,v.revision_no,v.passport_json,v.status
            FROM {$p}af_atf_resources r LEFT JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
            AND v.revision_no=(SELECT MAX(x.revision_no) FROM {$p}af_atf_resource_revisions x WHERE x.resource_id=r.id)
            WHERE r.id={$id} AND r.state<>'deleted'")) ?: null;
    }

    private function rows(mixed $query): array
    {
        $rows = [];
        while ($row = $this->db->fetch_array($query)) $rows[] = $row;
        return $rows;
    }

    public function history(int $resource, int $before): array
    {
        $p = TABLE_PREFIX;
        $filter = $before > 0 ? "AND v.id<{$before}" : '';
        return $this->rows($this->query("SELECT v.*,r.origin,r.slug,r.type,r.portable_id
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            WHERE v.resource_id={$resource} {$filter} ORDER BY v.id DESC LIMIT 51"));
    }

    public function revision(int $id): array
    {
        $p = TABLE_PREFIX;
        return $this->row("SELECT v.*,r.origin,r.slug,r.type,r.portable_id,r.owner,r.updated_at
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id WHERE v.id={$id}");
    }

    public function usage(int $id, int $page = 1): array
    {
        $p = TABLE_PREFIX;
        $offset = (max(1, min($page, 10000)) - 1) * 256;
        $edges = $this->rows($this->query("SELECT d.resource_revision_id,d.target_revision_id,d.role,d.required,
                s.slug AS source_slug,t.slug AS target_slug
            FROM {$p}af_atf_resource_dependencies d
            JOIN {$p}af_atf_resource_revisions sv ON sv.id=d.resource_revision_id
            JOIN {$p}af_atf_resources s ON s.id=sv.resource_id
            JOIN {$p}af_atf_resource_revisions tv ON tv.id=d.target_revision_id
            JOIN {$p}af_atf_resources t ON t.id=tv.resource_id
            WHERE d.resource_revision_id={$id} OR d.target_revision_id={$id}
            ORDER BY d.resource_revision_id,d.target_revision_id,d.role LIMIT 257 OFFSET {$offset}"));
        $refs = $this->rows($this->query("SELECT x.scope,x.source_id,x.role,
                COALESCE(f.name,bf.name) AS family
            FROM {$p}af_atf_resource_refs x
            LEFT JOIN {$p}af_atf_families f ON x.scope IN ('family','draft') AND f.id=x.source_id
            LEFT JOIN {$p}af_atf_operations o ON x.scope='build' AND o.id=x.source_id
            LEFT JOIN {$p}af_atf_family_revisions fr ON fr.id=IF(x.scope='snapshot',x.source_id,o.target)
            LEFT JOIN {$p}af_atf_families bf ON bf.id=fr.family_id
            WHERE x.resource_revision_id={$id} ORDER BY x.scope,x.source_id,x.role LIMIT 257 OFFSET {$offset}"));
        return compact('edges', 'refs');
    }

    /** Populate the technical axis from a verified, non-public resource revision. */
    public function prepareCompatibility(int $family, int $revision, int $actor): array
    {
        if ($family < 1 || $revision < 1 || $actor < 1) throw new DomainException('atf.review_input');
        $validated = false;
        $result = $this->transaction(function () use ($family, $revision, $actor, &$validated) {
            $p = TABLE_PREFIX;
            $this->row("SELECT id FROM {$p}af_atf_families WHERE id={$family} AND status IN ('draft','active') FOR UPDATE");
            $resource = $this->row("SELECT r.type,v.passport_json,v.blob_hash,v.status
                FROM {$p}af_atf_resources r JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
                WHERE v.id={$revision} AND r.state NOT IN ('archived','quarantined','deleted') FOR UPDATE");
            $passport = json_decode($resource['passport_json'], true, 64, JSON_THROW_ON_ERROR);
            require_once __DIR__.'/Compatibility.php';
            switch ($resource['type']) {
                case 'background':
                    if ($resource['blob_hash'] === null || !$this->eligible($revision, true)
                        || !in_array($passport['media']['mime'] ?? null, ['image/webp','image/png'], true)) {
                        throw new DomainException('atf.invalid_background');
                    }
                    break;
                case 'palette':
                    if ($resource['blob_hash'] !== null || !is_array($passport['colors'] ?? null)
                        || !is_array($passport['overrides'] ?? []) || !$passport['colors']) {
                        throw new DomainException('atf.invalid_palette');
                    }
                    Compatibility::palette($passport['colors'], $passport['overrides'] ?? [], $family);
                    break;
                case 'header':
                    if ($resource['blob_hash'] !== null) {
                        throw new DomainException('atf.invalid_header');
                    }
                    $published = HeaderAppearance::published();
                    $expectedRevision = $passport['afnRevision'] ?? null;
                    if (($published['source'] ?? null) !== 'current' || !is_string($expectedRevision)
                        || !is_string($published['revision'] ?? null)
                        || !hash_equals($published['revision'], $expectedRevision)) {
                        throw new DomainException('atf.invalid_header_snapshot');
                    }
                    break;
                default:
                    $this->verifyCatalogType($resource, $passport);
                    break;
            }
            if ($resource['status'] === 'draft') {
                $this->query("UPDATE {$p}af_atf_resource_revisions SET status='validated'
                    WHERE id={$revision} AND status='draft'");
                $validated = $this->db->affected_rows() === 1;
            }
            if (!$this->eligible($revision, true)) throw new DomainException('atf.invalid_technical_review');
            $this->query("INSERT INTO {$p}af_atf_compatibility
                (family_id,resource_revision_id,technical,artistic,enabled,reason,overrides,actor,updated_at)
                VALUES ({$family},{$revision},'valid','unreviewed',0,'',JSON_OBJECT(),{$actor},UNIX_TIMESTAMP())
                ON DUPLICATE KEY UPDATE resource_revision_id=resource_revision_id");
            return ['familyId' => $family, 'revisionId' => $revision, 'technical' => 'valid'];
        });
        if ($validated) {
            require_once dirname(__DIR__).'/Runtime/Events.php';
            \ATF\Runtime\Events::notify('resource.validated', ['revisionId'=>$revision]);
        }
        return $result;
    }

    private function verifyCatalogType(array $resource, array $passport): void
    {
        $type = $resource['type'];
        if (in_array($type, self::MEDIA_TYPES, true)) {
            if ($resource['blob_hash'] === null || !in_array($resource['status'], ['available','validated'], true)) {
                throw new DomainException('atf.unverified_derivative');
            }
        } elseif ($type === 'color') {
            if (!preg_match('/^#[0-9a-f]{6}$/iD', $passport['value'] ?? '')) throw new DomainException('atf.invalid_palette');
        } elseif ($type === 'frame') {
            require_once dirname(__DIR__).'/Frames/Renderer.php';
            if (!in_array($passport['visual']['role'] ?? '', \ATF\Frames\Geometry::ROLES, true)) {
                throw new DomainException('atf.frame_role');
            }
            $family = $passport['visual']['family'] ?? '';
            \ATF\Frames\Geometry::sprite($family);
            if (isset($passport['composition'])) {
                $composition = $passport['composition'];
                $role = $passport['visual']['role'];
                if (($composition['family'] ?? null) !== $family) throw new DomainException('atf.frame_identity');
                \ATF\Components\Recipe::validate('catalog',(object)($passport['material'] ?? []),(object)($passport['effect'] ?? []));
                $library = [];
                $geometry = $composition['passport'] ?? [];
                $dependencies = array_column($passport['dependencies'] ?? [],'revisionId');
                foreach (\ATF\Frames\Geometry::libraryIds($geometry) as $id) {
                    if (!in_array($id,$dependencies,true)) throw new DomainException('atf.invalid_dependency');
                    $entry = $this->revision($id);
                    if (!in_array($entry['type'],['svg','ornament','image','icon'],true)) throw new DomainException('atf.frame_symbol');
                    $part = json_decode($entry['passport_json'],true,64,JSON_THROW_ON_ERROR);
                    $library[$id] = \ATF\Frames\Geometry::libraryResource($id,$part['media'] ?? [],$part['decoration'] ?? []);
                }
                \ATF\Frames\Geometry::plans($role,$family,$geometry,(float)($composition['width'] ?? 0),(float)($composition['height'] ?? 0),$library);
            }
        } elseif ($type === 'typography') {
            require_once __DIR__.'/EditorFonts.php';
            $font = $passport['font'] ?? [];
            if (!isset($font['id'],$font['sha256'])) throw new DomainException('atf.font_missing');
            EditorFonts::reference($font['id'], $font['sha256']);
        } elseif (in_array($type, ['material','effect','animation','recipe'], true)) {
            require_once dirname(__DIR__).'/Components/Recipe.php';
            \ATF\Components\Recipe::validate('catalog', (object)($passport['material'] ?? []), (object)($passport['effect'] ?? []));
            if (in_array($type,['animation','effect'],true) && isset($passport['effect']['managed'])) {
                require_once dirname(__DIR__).'/Families/VisualPolicy.php';
                \ATF\Families\VisualPolicy::fromAsset($passport);
            }
        } elseif ($type === 'template') {
            require_once dirname(__DIR__).'/Components/Layout.php';
            \ATF\Components\Layout::slots($passport['template']['component'] ?? '', $passport['template']['slots'] ?? [],
                \ATF\Components\VisualContract::catalog());
        } elseif ($type === 'icon-set') {
            if (empty($passport['dependencies'])) throw new DomainException('atf.invalid_dependency');
        } else {
            throw new DomainException('atf.resource_role');
        }
    }

    /** Administrative review may only change the artistic axis of a technical record. */
    public function review(int $family, int $revision, int $expected, ?string $decision,
        ?string $reason, int $actor, string $correlation, ?string $palettePatch = null,
        ?bool $selectable = null, ?int $order = null): array
    {
        if (($decision !== null && !in_array($decision, ['compatible', 'incompatible', 'unreviewed'], true))
            || $actor < 1 || !preg_match('/^[a-f0-9]{24}$/D', $correlation)
            || ($order !== null && ($order < 0 || $order > 9999))) {
            throw new DomainException('atf.review_input');
        }
        require_once __DIR__.'/Compatibility.php';
        return $this->transaction(function () use ($family, $revision, $expected, $decision, $reason, $actor, $correlation, $palettePatch, $selectable, $order) {
            $p = TABLE_PREFIX;
            $review = $this->row("SELECT c.*,v.passport_json,r.type
                FROM {$p}af_atf_compatibility c JOIN {$p}af_atf_families f ON f.id=c.family_id
                JOIN {$p}af_atf_resource_revisions v ON v.id=c.resource_revision_id
                JOIN {$p}af_atf_resources r ON r.id=v.resource_id
                WHERE c.family_id={$family} AND c.resource_revision_id={$revision} AND f.status IN ('draft','active') FOR UPDATE");
            if ((int)$review['edit_version'] !== $expected) {
                throw new DomainException('atf.immutable_or_stale');
            }
            $choiceOnly = $decision === null;
            $decision ??= $review['artistic'];
            $reason ??= $review['reason'];
            if ($selectable === true && $decision !== 'compatible') throw new DomainException('atf.review_input');
            if ($decision === 'compatible' && ($review['technical'] !== 'valid' || !$this->eligible($revision, true))) {
                throw new DomainException('atf.invalid_technical_review');
            }
            $patch = $review['overrides'];
            if ($palettePatch !== null) {
                if ($review['type'] !== 'palette' || strlen($palettePatch) > 2048) throw new DomainException('atf.palette_patch');
                $values = json_decode($palettePatch, false, 4);
                if (!$values instanceof \stdClass) throw new DomainException('atf.palette_patch');
                $colors = Compatibility::palette([], [$family=>(array)$values], $family);
                $patch = json_encode((object)$colors, JSON_THROW_ON_ERROR);
            }
            if ($decision === 'compatible' && $review['type'] === 'header') {
                $passport = json_decode($review['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                HeaderAppearance::project(HeaderAppearance::published(), $passport['afnRevision'] ?? '');
            }
            $encoded = $this->db->escape_string($patch);
            $label = $this->text($reason);
            $choiceRole = in_array($review['type'], \ATF\Assets\Compatibility::ROLES, true);
            $enabled = (int)($decision === 'compatible' && ($selectable ?? (!$choiceRole || (int)$review['enabled'] === 1)));
            $order ??= (int)$review['choice_order'];
            $this->query("UPDATE {$p}af_atf_compatibility SET overrides='{$encoded}',artistic='{$decision}',enabled={$enabled},choice_order={$order},reason={$label},
                actor={$actor},updated_at=UNIX_TIMESTAMP(),edit_version=edit_version+1
                WHERE family_id={$family} AND resource_revision_id={$revision} AND edit_version={$expected}");
            if ($this->db->affected_rows() !== 1) {
                throw new DomainException('atf.immutable_or_stale');
            }
            $digest = static fn(string $art, string $why, string $colors, int $allowed, int $position): string =>
                hash('sha256', json_encode([$family, $revision, $art, $why, $colors, $allowed, $position], JSON_THROW_ON_ERROR));
            $before = $digest($review['artistic'], $review['reason'], $review['overrides'], (int)$review['enabled'], (int)$review['choice_order']);
            $after = $digest($decision, $reason, $patch, $enabled, $order);
            $action = $choiceOnly ? 'compatibility.choice' : 'compatibility.review';
            $this->query("INSERT INTO {$p}af_atf_audit_log
                (actor,action,target,revision,before_digest,after_digest,outcome,correlation_id,created_at)
                VALUES ({$actor},'{$action}',{$family},{$revision},'{$before}','{$after}',
                '{$decision}','{$correlation}',UNIX_TIMESTAMP())");
            return ['familyId' => $family, 'revisionId' => $revision, 'editVersion' => $expected + 1];
        });
    }

    public function verifyPaletteRecommendation(int $revision): void
    {
        if ($revision < 1) throw new DomainException('atf.invalid_palette');
        $row = $this->revision($revision);
        if ($row['type'] !== 'palette' || !$this->eligible($revision, true)) throw new DomainException('atf.invalid_palette');
    }

    public function legacyPaletteRevisions(): array
    {
        return $this->legacyChoiceRevisions('palette');
    }

    public function legacyChoiceRevisions(string $role): array
    {
        if (!in_array($role,['palette','background'],true)) throw new DomainException('atf.asset_type');
        $p = TABLE_PREFIX;
        $rows = $this->query("SELECT m.source_key,MAX(v.id) AS revision_id FROM {$p}af_atf_source_map m
            JOIN {$p}af_atf_resource_revisions v ON v.resource_id=m.resource_id
            WHERE m.kind='{$role}' AND m.owner='adaptivethemeframework'
            GROUP BY m.source_key");
        $revisions = [];
        while ($row = $this->db->fetch_array($rows)) {
            $revisions[$row['source_key']] = (int)$row['revision_id'];
        }
        return $revisions;
    }

    public function reviews(int $family, ?array $revisions = null): array
    {
        if ($revisions === []) return [];
        if ($revisions !== null && count($revisions) > 1024) throw new DomainException('atf.matrix_limit');
        $scope = $revisions === null ? '' : ' AND c.resource_revision_id IN ('
            .implode(',',array_map('intval',$revisions)).')';
        $p = TABLE_PREFIX;
        $records = $this->query("SELECT c.*,r.type,r.slug,r.portable_id,m.source_key, v.resource_id,
            JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.name')) AS resource_name,
            JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.colors.\"color.accent\"')) AS accent,
            JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.afnRevision')) AS afn_revision,
            JSON_EXTRACT(v.passport_json,'$.recommendedPaletteRevision') AS recommended_palette FROM {$p}af_atf_compatibility c
            JOIN {$p}af_atf_resource_revisions v ON v.id=c.resource_revision_id
            JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_source_map m ON m.resource_id=r.id AND m.owner='adaptivethemeframework'
                AND m.kind=r.type AND r.origin='system'
            WHERE c.family_id={$family}{$scope}
            ORDER BY c.resource_revision_id LIMIT 1025");
        $rows = [];
        $published = null;
        while ($row = $this->db->fetch_array($records)) {
            if (count($rows) === 1024) {
                throw new DomainException('atf.matrix_limit');
            }
            if ($row['type'] === 'header') {
                $published ??= HeaderAppearance::published();
                if (($published['source'] ?? null) !== 'current' || !is_string($row['afn_revision'])
                    || ($published['revision'] ?? null) !== $row['afn_revision']) {
                    $row['technical'] = 'stale';
                }
            }
            $rows[] = ['familyId' => $family, 'revisionId' => (int)$row['resource_revision_id'],
                'role' => $row['type'], 'slug' => $row['slug'], 'portableId' => $row['portable_id'], 'technical' => $row['technical'], 'artistic' => $row['artistic'],
                'resourceId'=>(int)$row['resource_id'], 'name'=>$row['resource_name'] ?: $row['slug'], 'accent'=>$row['accent'],
                'editVersion'=>(int)$row['edit_version'], 'order'=>(int)$row['choice_order'],
                'legacyKey'=>$row['source_key'], 'recommendedPalette'=>(int)$row['recommended_palette'],
                'palettePatch' => $row['type'] === 'palette' ? json_decode($row['overrides'], true, 4, JSON_THROW_ON_ERROR) : [],
                'enabled' => (int)$row['enabled'] === 1, 'reason' => $row['reason']];
        }
        return $rows;
    }

    /** Recheck transitive dependencies off the public path before pin/build. */
    public function eligible(int $revision, bool $includeValidated = false): bool
    {
        return $this->eligibility([$revision], $includeValidated)[$revision] ?? false;
    }

    /** Keep separate closures for different reviewed roots, even when dependencies are shared. */
    public function eligibility(array $revisions, bool $includeValidated): array
    {
        if (!$revisions) return [];
        if (count($revisions) > 1024) throw new DomainException('atf.matrix_limit');
        foreach ($revisions as $revision) {
            if (!is_int($revision) || $revision < 1) throw new DomainException('atf.invalid_dependency');
        }
        $ids = implode(',', $revisions);
        $p = TABLE_PREFIX;
        $states = $includeValidated ? "'available','validated'" : "'available'";
        $result = $this->query("WITH RECURSIVE graph(root_id,id) AS (
            SELECT id,id FROM {$p}af_atf_resource_revisions WHERE id IN ({$ids})
            UNION DISTINCT
            SELECT g.root_id,d.target_revision_id FROM graph g JOIN {$p}af_atf_resource_dependencies d
            ON d.resource_revision_id=g.id
        ) SELECT g.root_id,COUNT(*) AS total,SUM(CASE WHEN v.status IN ({$states})
            AND r.state NOT IN ('archived','quarantined','deleted')
            AND (v.blob_hash IS NULL OR b.status='validated') THEN 0 ELSE 1 END) AS invalid
            FROM graph g LEFT JOIN {$p}af_atf_resource_revisions v ON v.id=g.id
            LEFT JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_asset_blobs b ON b.sha256=v.blob_hash GROUP BY g.root_id");
        $eligible = [];
        while ($row = $this->db->fetch_array($result)) {
            $eligible[(int)$row['root_id']] = (int)$row['total'] <= 1024 && (int)$row['invalid'] === 0;
        }
        return $eligible;
    }

    public function pinHistorical(string $scope,int $source,int $revision): void
    {
        if ($source < 1 || $revision < 1 || !in_array($scope,['snapshot','backup'],true)) {
            throw new DomainException('atf.reference_scope');
        }
        $p = TABLE_PREFIX.'af_atf_';
        $this->query("INSERT INTO {$p}resource_refs (scope,source_id,resource_revision_id,role)
            SELECT '{$scope}',{$source},id,'portable-history' FROM {$p}resource_revisions WHERE id={$revision}
            ON DUPLICATE KEY UPDATE source_id={$source}");
    }

    public function pin(string $scope, int $source, int $revision, string $role, bool $includeValidated = false): void
    {
        if (!in_array($scope, ['family', 'draft', 'build', 'package', 'backup', 'snapshot', 'lease'], true)
            || $source < 1 || !$this->eligible($revision, $includeValidated)) {
            throw new DomainException('atf.reference_scope');
        }
        $p = TABLE_PREFIX;
        $states = $includeValidated ? "'available','validated'" : "'available'";
        if ($includeValidated) {
            $this->row("SELECT id FROM {$p}af_atf_resource_revisions WHERE id={$revision} AND status IN ({$states}) FOR UPDATE");
        }
        $this->query("INSERT INTO {$p}af_atf_resource_refs (scope,source_id,resource_revision_id,role)
            SELECT '{$scope}',{$source},id,'{$this->key($role)}' FROM {$p}af_atf_resource_revisions
            WHERE id={$revision} AND status IN ({$states})"
            .($includeValidated ? ' ON DUPLICATE KEY UPDATE source_id=source_id' : ''));
        if (!$includeValidated && $this->db->affected_rows() !== 1) {
            throw new DomainException('atf.unavailable_resource');
        }
    }

    /** Called inside family creation after explicit ACP confirmation of these exact defaults. */
    public function confirmCreationDefaults(int $family, int $reference, array $defaults, int $actor, bool $packaged = false): void
    {
        $p = TABLE_PREFIX;
        $ids = implode(',', array_map('intval', $defaults));
        $this->query("SELECT resource_revision_id FROM {$p}af_atf_compatibility
            WHERE family_id={$reference} AND resource_revision_id IN ({$ids}) FOR UPDATE");
        require_once __DIR__.'/Compatibility.php';
        (new Compatibility($this))->verifyDefaults($reference, $defaults, false, $packaged);
        $this->query("INSERT INTO {$p}af_atf_compatibility
            (family_id,resource_revision_id,technical,artistic,enabled,reason,overrides,actor,updated_at)
            SELECT {$family},resource_revision_id,technical,artistic,enabled,'studio.creation_defaults',
                overrides,{$actor},UNIX_TIMESTAMP() FROM {$p}af_atf_compatibility
            WHERE family_id={$reference} AND resource_revision_id IN ({$ids})");
        if ($this->db->affected_rows() !== count($defaults)) throw new DomainException('atf.invalid_default');
    }

    /** Retain exact defaults of a recoverable draft or a frozen snapshot, including closed validated inputs. */
    public function pinDefaults(int $familyRevision, array $defaults): void
    {
        $p = TABLE_PREFIX;
        foreach (['palette','background','header'] as $role) {
            $id = $defaults[$role] ?? null;
            if (!is_int($id) || $id < 1) continue;
            $this->query("INSERT INTO {$p}af_atf_resource_refs (scope,source_id,resource_revision_id,role)
                SELECT 'snapshot',{$familyRevision},id,'{$role}' FROM {$p}af_atf_resource_revisions
                WHERE id={$id} ON DUPLICATE KEY UPDATE source_id=source_id");
        }
    }

    /** Remove the logical identity from the library while retaining the immutable audit trail. */
    public function lifecycle(int $resource, int $expected, string $action): void
    {
        if ($resource < 1 || $expected < 0) throw new DomainException('atf.resource_conflict');
        $this->transaction(function () use ($resource,$expected,$action): void {
            $p = TABLE_PREFIX.'af_atf_';
            $asset = $this->row("SELECT origin,owner,state FROM {$p}resources WHERE id={$resource} FOR UPDATE");
            if ($asset['origin'] !== 'custom' || $asset['owner'] !== 'adaptivethemeframework') {
                throw new DomainException('atf.protected_resource');
            }
            $latest = $this->row("SELECT COALESCE(MAX(revision_no),0) AS version FROM {$p}resource_revisions WHERE resource_id={$resource}");
            if ((int)$latest['version'] !== $expected) throw new DomainException('atf.resource_conflict');
            $next = match (true) {
                $action === 'archive' && $asset['state'] === 'draft' => 'archived',
                $action === 'restore' && $asset['state'] === 'archived' => 'draft',
                $action === 'delete' && $asset['state'] === 'archived' => 'deleted',
                default => throw new DomainException('atf.resource_conflict'),
            };
            if ($next === 'deleted') {
                $this->query("SELECT id FROM {$p}resource_revisions WHERE resource_id={$resource} FOR UPDATE");
                $linked = $this->row("SELECT (
                    EXISTS(SELECT 1 FROM {$p}files WHERE resource_id={$resource})
                    OR EXISTS(SELECT 1 FROM {$p}collection_items WHERE resource_id={$resource})
                    OR EXISTS(SELECT 1 FROM {$p}source_map WHERE resource_id={$resource})
                    OR EXISTS(SELECT 1 FROM {$p}resource_revisions v WHERE v.resource_id={$resource} AND (
                        EXISTS(SELECT 1 FROM {$p}resource_dependencies d WHERE d.target_revision_id=v.id)
                        OR EXISTS(SELECT 1 FROM {$p}resource_refs x WHERE x.resource_revision_id=v.id)
                        OR EXISTS(SELECT 1 FROM {$p}compatibility c WHERE c.resource_revision_id=v.id)
                        OR EXISTS(SELECT 1 FROM {$p}family_revisions f
                            WHERE JSON_CONTAINS(COALESCE(JSON_EXTRACT(f.config_json,'$**.resourceRevisionId'),JSON_ARRAY()),CAST(v.id AS JSON))
                            OR JSON_EXTRACT(f.config_json,'$.defaults.palette')=v.id
                            OR JSON_EXTRACT(f.config_json,'$.defaults.background')=v.id
                            OR JSON_EXTRACT(f.config_json,'$.defaults.header')=v.id)
                    ))) AS linked");
                if ((bool)$linked['linked']) throw new DomainException('atf.library_referenced');
                $this->query("UPDATE {$p}resource_revisions SET status='archived',archived_at=UNIX_TIMESTAMP()
                    WHERE resource_id={$resource} AND status NOT IN ('archived','quarantined')");
            }
            $this->query("UPDATE {$p}resources SET state='{$next}',updated_at=UNIX_TIMESTAMP() WHERE id={$resource}");
        });
    }

    public function retire(int $revision, string $state): void
    {
        if (!in_array($state, ['deprecated', 'archived', 'quarantined'], true)) {
            throw new DomainException('atf.invalid_transition');
        }
        $p = TABLE_PREFIX;
        $this->query("UPDATE {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            SET v.archived_at=IF('{$state}'='archived' AND v.status<>'archived',UNIX_TIMESTAMP(),v.archived_at),
                v.status='{$state}' WHERE v.id={$revision} AND v.status <> 'quarantined'
            AND (r.origin <> 'system' OR '{$state}'='quarantined')
            AND ('{$state}'='quarantined' OR '{$state}'='archived' OR v.status='available')");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.protected_resource');
        }
    }

    /** Conservative impact assessment. No storage path or file operation belongs on this ACP read path. */
    public function cleanupImpact(int $revision): array
    {
        $impact = $this->impact($revision);
        require_once dirname(__DIR__).'/Packages/PortableProvider.php';
        $impact += \ATF\Packages\PortableProvider::dependencies($this->revision($revision));
        $hash = $impact['blob_hash'];
        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            return $impact + ['backups'=>0,'media'=>0,'artifacts'=>0,'historical_builds'=>0,'retained_families'=>0,'pending'=>0];
        }
        $p = TABLE_PREFIX;
        $revisionPath = '$[3]."'.$revision.'"';
        return $impact + $this->row("SELECT
            (SELECT COUNT(*) FROM {$p}af_atf_backup_blobs WHERE digest='{$hash}') AS backups,
            (SELECT COUNT(*) FROM {$p}af_atf_media WHERE original_hash='{$hash}'
                OR JSON_UNQUOTE(JSON_EXTRACT(derivative,'$.sha256'))='{$hash}') AS media,
            (SELECT COUNT(*) FROM {$p}af_atf_build_artifacts WHERE manifest_digest='{$hash}'
                OR css_digest='{$hash}') AS artifacts,
            (SELECT COUNT(*) FROM {$p}af_atf_build_artifacts a
                JOIN {$p}af_atf_build_inputs i ON i.input_digest=a.input_digest
                WHERE JSON_EXTRACT(JSON_UNQUOTE(i.payload),'{$revisionPath}') IS NOT NULL) AS historical_builds,
            (SELECT COUNT(*) FROM {$p}af_atf_family_revisions f
                WHERE JSON_CONTAINS(COALESCE(JSON_EXTRACT(f.config_json,'$**.resourceRevisionId'),JSON_ARRAY()),CAST({$revision} AS JSON))
                OR JSON_EXTRACT(f.config_json,'$.defaults.palette')={$revision}
                OR JSON_EXTRACT(f.config_json,'$.defaults.background')={$revision}
                OR JSON_EXTRACT(f.config_json,'$.defaults.header')={$revision}) AS retained_families,
            (SELECT COUNT(*) FROM {$p}af_atf_operations
                WHERE kind IN ('package_prepare_export','package_export','package_inspect','package_compare','package_install','studio_backup','library_restore_apply','backup_reindex')
                AND (state IN ('queued','running') OR lease_until>UNIX_TIMESTAMP())) AS pending");
    }

    public function assessCleanup(int $revision, string $digest): string
    {
        return $this->transaction(function () use ($revision,$digest): string {
            $this->row('SELECT id FROM '.TABLE_PREFIX."af_atf_resource_revisions WHERE id={$revision} FOR UPDATE");
            return $this->assessCleanupLocked($revision,$digest);
        });
    }

    private function assessCleanupLocked(int $revision,string $digest): string
    {
        $impact = $this->cleanupImpact($revision);
        if (!hash_equals($impact['digest'], $digest)) throw new DomainException('atf.cleanup_revision');
        if ($impact['origin'] !== 'custom' || $impact['owner'] !== 'adaptivethemeframework') return 'atf.cleanup_protected';
        if ($impact['status'] !== 'archived' || !$impact['blob_hash']) return 'atf.cleanup_not_archived';
        foreach (['dependents','pins','collections','shared','backups','media','artifacts','historical_builds','retained_families','provider_references','pending'] as $field) {
            if ((int)$impact[$field] > 0) return 'atf.cleanup_referenced';
        }
        $days = defined('ATF_STUDIO_RETENTION_DAYS') ? ATF_STUDIO_RETENTION_DAYS : null;
        if (!is_int($days) || $days < 1 || $days > intdiv(PHP_INT_MAX, 86400)) return 'atf.cleanup_retention_unset';
        if ((int)$impact['archived_at'] === 0 || time() - (int)$impact['archived_at'] < $days * 86400) {
            return 'atf.cleanup_retention';
        }
        // Older installations and external providers may still have unindexed consumers.
        return 'atf.cleanup_graph_unconfirmed';
    }

    /** Read-only impact report. Never authorizes physical deletion. */
    public function impact(int $revision): array
    {
        $p = TABLE_PREFIX;
        return $this->row("SELECT r.origin,r.owner,v.status,v.blob_hash,v.archived_at,v.digest,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_dependencies WHERE target_revision_id=v.id) AS dependents,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_refs WHERE resource_revision_id=v.id) AS pins,
            (SELECT COUNT(*) FROM {$p}af_atf_collection_items WHERE resource_id=r.id) AS collections,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_revisions WHERE blob_hash=v.blob_hash AND id<>v.id) AS shared
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            WHERE v.id={$revision}");
    }
}
