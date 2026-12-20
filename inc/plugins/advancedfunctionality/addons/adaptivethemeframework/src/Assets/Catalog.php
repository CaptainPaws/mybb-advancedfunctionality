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

    public function create(string $uuid, string $slug, string $type, string $owner): int
    {
        if (in_array($type, ['font', 'woff', 'woff2', 'ttf', 'otf'], true)) {
            throw new DomainException('atf.use_editor_fonts');
        }
        $this->query('INSERT INTO '.TABLE_PREFIX."af_atf_resources
            (portable_id,slug,type,origin,owner,state,created_at,updated_at)
            VALUES ('{$this->uuid($uuid)}','{$this->key($slug)}','{$this->key($type)}',
                'custom','{$this->key($owner)}','draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
        return (int)$this->db->insert_id();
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

    public function append(int $resource, int $expected, array $passport): int
    {
        return $this->appendRevision($resource, $expected, $passport, null);
    }

    public function admitMedia(int $resource, int $expected, int $mediaId, int $actor, array $passport): int
    {
        return $this->appendRevision($resource, $expected, $passport, [$mediaId, $actor]);
    }

    public function seedLegacy(string $type, string $key, array $passport, ?array $media): int
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('security')
            || !\ATF\Application\StudioV1::allowed('assets') || !in_array($type, ['palette','background'], true)
            || ($type === 'background') !== ($media !== null)) throw new DomainException('atf.seed_denied');
        if (($passport['legacyKey'] ?? null) !== $key) throw new DomainException('atf.seed_key');
        $slug = $this->key('legacy.'.$type.'.'.$key);
        return $this->appendRevision(0, 0, $passport, $media, [$type, $slug]);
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
            if ((int)$row['resource_id'] !== $resource || $row['source_digest'] !== $digest) {
                throw new DomainException('atf.seed_conflict');
            }
            return;
        }
        $this->query("INSERT INTO {$table} (owner,kind,source_key,resource_id,source_digest)
            VALUES ('adaptivethemeframework','{$kind}','{$key}',{$resource},'{$digest}')");
    }

    private function appendRevision(int $resource, int $expected, array $passport, ?array $media, ?array $seed = null): int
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
        $validated = false;
        $revision = $this->transaction(function () use ($resource, $expected, $passport, $edges, $media, $seed, &$validated) {
            $prefix = TABLE_PREFIX;
            $revisions = $prefix.'af_atf_resource_revisions';
            if ($seed !== null) {
                [$type,$slug] = $seed;
                $previous = $this->db->fetch_array($this->query("SELECT r.id AS resource_id,r.origin,r.type,v.id,v.passport_json
                    FROM {$prefix}af_atf_resources r LEFT JOIN {$revisions} v ON v.resource_id=r.id AND v.revision_no=1
                    WHERE r.slug='{$slug}' FOR UPDATE"));
                if ($previous) {
                    $old = json_decode($previous['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
                    if ($previous['origin'] !== 'system' || $previous['type'] !== $type || ($old['sourceDigest'] ?? null) !== $passport['sourceDigest']) {
                        throw new DomainException('atf.seed_conflict');
                    }
                    $this->bindSource($type, $passport, (int)$previous['resource_id']);
                    return (int)$previous['id'];
                }
                $bytes = random_bytes(16);
                $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
                $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
                $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
                $this->query("INSERT INTO {$prefix}af_atf_resources
                    (portable_id,slug,type,origin,owner,state,created_at,updated_at)
                    VALUES ('{$uuid}','{$slug}','{$type}','system','adaptivethemeframework','draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                $resource = (int)$this->db->insert_id();
            }
            if ($seed !== null) $this->bindSource($type, $passport, $resource);
            $identity = $this->row("SELECT * FROM {$prefix}af_atf_resources WHERE id={$resource} FOR UPDATE");
            if (($identity['origin'] === 'system' && $seed === null) || in_array($identity['state'], ['quarantined', 'archived'], true)) {
                throw new DomainException('atf.protected_resource');
            }
            $last = $this->row("SELECT MAX(revision_no) AS n FROM {$revisions} WHERE resource_id={$resource}");
            if ((int)$last['n'] !== $expected) {
                throw new DomainException('atf.resource_conflict');
            }
            $status = 'draft';
            if ($media !== null) {
                [$mediaId, $actor] = $media;
                $record = $this->row("SELECT original_hash,mime,derivative FROM {$prefix}af_atf_media
                    WHERE id={$mediaId} AND actor={$actor} AND state='review' FOR UPDATE");
                require_once dirname(__DIR__).'/Infrastructure/Storage.php';
                require_once __DIR__.'/Media.php';
                [$derivative] = Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), $record);
                $passport['blob'] = array_intersect_key($derivative, array_flip(['sha256', 'bytes', 'mime']));
                $passport['media'] = $derivative;
                $status = 'validated';
            }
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
                if ((int)$row['resource_id'] === $resource || $row['status'] === 'quarantined') {
                    throw new DomainException('atf.invalid_dependency');
                }
                $required = (int)$edge['required'];
                $this->query("INSERT INTO {$prefix}af_atf_resource_dependencies
                    (resource_revision_id,target_revision_id,required,role) VALUES ({$id},{$target},{$required},'{$role}')");
            }
            $this->query("UPDATE {$prefix}af_atf_resources SET updated_at=UNIX_TIMESTAMP() WHERE id={$resource}");
            $validated = $status === 'validated';
            return $id;
        });
        if ($validated) {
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
            WHERE c.id={$collection} AND r.id={$resource} AND r.state <> 'quarantined'");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.collection_member');
        }
    }

    /** Populate the technical axis from a verified, non-public resource revision. */
    public function prepareCompatibility(int $family, int $revision, int $actor): array
    {
        if ($family < 1 || $revision < 1 || $actor < 1) throw new DomainException('atf.review_input');
        $validated = false;
        $result = $this->transaction(function () use ($family, $revision, $actor, &$validated) {
            $p = TABLE_PREFIX;
            $this->row("SELECT id FROM {$p}af_atf_families WHERE id={$family} FOR UPDATE");
            $resource = $this->row("SELECT r.type,v.passport_json,v.blob_hash,v.status
                FROM {$p}af_atf_resources r JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
                WHERE v.id={$revision} AND r.state NOT IN ('archived','quarantined') FOR UPDATE");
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
                    throw new DomainException('atf.resource_role');
            }
            if (in_array($resource['type'], ['palette', 'header'], true) && $resource['status'] === 'draft') {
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

    /** Administrative review may only change the artistic axis of a technical record. */
    public function review(int $family, int $revision, int $expected, string $decision,
        string $reason, int $actor, string $correlation, ?string $palettePatch = null): array
    {
        if (!in_array($decision, ['compatible', 'incompatible', 'unreviewed'], true)
            || $actor < 1 || !preg_match('/^[a-f0-9]{24}$/D', $correlation)) {
            throw new DomainException('atf.review_input');
        }
        return $this->transaction(function () use ($family, $revision, $expected, $decision, $reason, $actor, $correlation, $palettePatch) {
            $p = TABLE_PREFIX;
            $review = $this->row("SELECT c.artistic,c.technical,c.reason,c.edit_version,c.overrides,v.passport_json,r.type
                FROM {$p}af_atf_compatibility c JOIN {$p}af_atf_families f ON f.id=c.family_id
                JOIN {$p}af_atf_resource_revisions v ON v.id=c.resource_revision_id
                JOIN {$p}af_atf_resources r ON r.id=v.resource_id
                WHERE c.family_id={$family} AND c.resource_revision_id={$revision} FOR UPDATE");
            if ((int)$review['edit_version'] !== $expected) {
                throw new DomainException('atf.immutable_or_stale');
            }
            if ($decision === 'compatible' && ($review['technical'] !== 'valid' || !$this->eligible($revision, true))) {
                throw new DomainException('atf.invalid_technical_review');
            }
            $patch = $review['overrides'];
            if ($palettePatch !== null) {
                if ($review['type'] !== 'palette' || strlen($palettePatch) > 2048) throw new DomainException('atf.palette_patch');
                $values = json_decode($palettePatch, false, 4);
                if (!$values instanceof \stdClass) throw new DomainException('atf.palette_patch');
                require_once __DIR__.'/Compatibility.php';
                $colors = Compatibility::palette([], [$family=>(array)$values], $family);
                $patch = json_encode((object)$colors, JSON_THROW_ON_ERROR);
            }
            if ($decision === 'compatible' && $review['type'] === 'header') {
                $passport = json_decode($review['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                HeaderAppearance::project(HeaderAppearance::published(), $passport['afnRevision'] ?? '');
            }
            $encoded = $this->db->escape_string($patch);
            $label = $this->text($reason);
            $this->query("UPDATE {$p}af_atf_compatibility SET overrides='{$encoded}',artistic='{$decision}',enabled=IF('{$decision}'='compatible',1,0),reason={$label},
                actor={$actor},updated_at=UNIX_TIMESTAMP(),edit_version=edit_version+1
                WHERE family_id={$family} AND resource_revision_id={$revision} AND edit_version={$expected}");
            if ($this->db->affected_rows() !== 1) {
                throw new DomainException('atf.immutable_or_stale');
            }
            $digest = static fn(string $art, string $why, string $colors): string =>
                hash('sha256', json_encode([$family, $revision, $art, $why, $colors], JSON_THROW_ON_ERROR));
            $before = $digest($review['artistic'], $review['reason'], $review['overrides']);
            $after = $digest($decision, $reason, $patch);
            $this->query("INSERT INTO {$p}af_atf_audit_log
                (actor,action,target,revision,before_digest,after_digest,outcome,correlation_id,created_at)
                VALUES ({$actor},'compatibility.review',{$family},{$revision},'{$before}','{$after}',
                '{$decision}','{$correlation}',UNIX_TIMESTAMP())");
            return ['familyId' => $family, 'revisionId' => $revision, 'editVersion' => $expected + 1];
        });
    }

    public function reviews(int $family): array
    {
        $p = TABLE_PREFIX;
        $records = $this->query("SELECT c.*,r.type,r.slug,r.portable_id,m.source_key,
            JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.afnRevision')) AS afn_revision FROM {$p}af_atf_compatibility c
            JOIN {$p}af_atf_resource_revisions v ON v.id=c.resource_revision_id
            JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_source_map m ON m.resource_id=r.id AND m.owner='adaptivethemeframework'
                AND m.kind=r.type AND r.origin='system'
            WHERE c.family_id={$family}
            AND r.type IN ('palette','background','header') ORDER BY c.resource_revision_id LIMIT 1025");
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
                'legacyKey'=>$row['source_key'],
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
            AND r.state NOT IN ('archived','quarantined')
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

    public function pin(string $scope, int $source, int $revision, string $role): void
    {
        if (!in_array($scope, ['family', 'draft', 'build', 'package', 'backup', 'snapshot', 'lease'], true)
            || $source < 1 || !$this->eligible($revision)) {
            throw new DomainException('atf.reference_scope');
        }
        $p = TABLE_PREFIX;
        $this->query("INSERT INTO {$p}af_atf_resource_refs (scope,source_id,resource_revision_id,role)
            SELECT '{$scope}',{$source},id,'{$this->key($role)}' FROM {$p}af_atf_resource_revisions
            WHERE id={$revision} AND status='available'");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.unavailable_resource');
        }
    }

    public function retire(int $revision, string $state): void
    {
        if (!in_array($state, ['deprecated', 'archived', 'quarantined'], true)) {
            throw new DomainException('atf.invalid_transition');
        }
        $p = TABLE_PREFIX;
        $this->query("UPDATE {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            SET v.status='{$state}' WHERE v.id={$revision} AND v.status <> 'quarantined'
            AND (r.origin <> 'system' OR '{$state}'='quarantined')
            AND ('{$state}'='quarantined' OR '{$state}'='archived' OR v.status='available')");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.protected_resource');
        }
    }

    /** Read-only impact report. Never authorizes physical deletion. */
    public function impact(int $revision): array
    {
        $p = TABLE_PREFIX;
        return $this->row("SELECT r.origin,v.status,v.blob_hash,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_dependencies WHERE target_revision_id=v.id) AS dependents,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_refs WHERE resource_revision_id=v.id) AS pins,
            (SELECT COUNT(*) FROM {$p}af_atf_collection_items WHERE resource_id=r.id) AS collections,
            (SELECT COUNT(*) FROM {$p}af_atf_resource_revisions WHERE blob_hash=v.blob_hash AND id<>v.id) AS shared
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            WHERE v.id={$revision}");
    }
}
