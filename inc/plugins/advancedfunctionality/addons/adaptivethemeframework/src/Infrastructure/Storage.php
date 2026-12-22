<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Storage
{
    private readonly array $roots;
    private readonly ?object $db;
    private readonly int $limit;

    public function __construct(string|object $webroot, string $private = '', string $temporary = '', string $public = '')
    {
        if (is_object($webroot)) {
            if (!self::usesDatabase()) throw new \DomainException('atf.storage_disabled');
            $this->db = $webroot;
            $this->roots = [];
            $this->limit = self::databaseLimit($webroot);
            return;
        }
        self::requireVerified();
        $this->db = null;
        $this->roots = self::validate($webroot,$private,$temporary,$public);
        $this->limit = 67108864;
    }

    private const TABLE = 'af_atf_storage_objects';

    public static function usesDatabase(): bool
    {
        // Preserve established roots and explicit administrative shutdowns.
        return !defined('ATF_STORAGE_ROOTS') && (!defined('ATF_STORAGE_VERIFIED') || ATF_STORAGE_VERIFIED === true);
    }

    public static function install(object $db): bool
    {
        if (!self::usesDatabase()) return true;
        if (!$db->table_exists(self::TABLE)) {
            $db->write_query('CREATE TABLE IF NOT EXISTS '.TABLE_PREFIX.self::TABLE.'
                (object_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                 payload LONGBLOB NOT NULL) ENGINE=InnoDB', true);
        }
        if (!$db->table_exists(self::TABLE)) return false;
        self::probe();
        return true;
    }

    private static function databaseLimit(object $db): int
    {
        if (!$db->table_exists(self::TABLE)) throw new \DomainException('atf.storage_database_schema');
        $table = $db->escape_string(TABLE_PREFIX.self::TABLE);
        $result = $db->write_query("SELECT @@max_allowed_packet AS packet, t.ENGINE AS engine, c.DATA_TYPE AS payload_type
            FROM information_schema.TABLES t JOIN information_schema.COLUMNS c
            ON c.TABLE_SCHEMA=t.TABLE_SCHEMA AND c.TABLE_NAME=t.TABLE_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME='{$table}' AND c.COLUMN_NAME='payload'", true);
        $row = $result ? $db->fetch_array($result) : null;
        if (strtolower($row['engine'] ?? '') !== 'innodb' || ($row['payload_type'] ?? '') !== 'longblob') {
            throw new \DomainException('atf.storage_database_schema');
        }
        $limit = min(67108864, intdiv(max(0,(int)$row['packet'] - 4096), 2));
        if ($limit < 524288) throw new \DomainException('atf.storage_database_packet');
        return $limit;
    }

    private function query(string $sql, string $reason = 'atf.storage_database_io'): mixed
    {
        $result = $this->db->write_query(str_replace('{objects}', TABLE_PREFIX.self::TABLE, $sql), true);
        if ($result === false) throw new \DomainException($reason);
        return $result;
    }

    /** The probe uses temporary keys and verifies both read and write in this process. */
    public static function probe(): void
    {
        $storage = self::configured();
        $bytes = random_bytes(32);
        $key = $storage->stage($bytes, 32);
        if ($storage->db) {
            try {
                $row = $storage->db->fetch_array($storage->query("SELECT payload FROM {objects} WHERE object_key='{$key}'"));
                if (!hash_equals($bytes, (string)($row['payload'] ?? ''))) throw new \DomainException('atf.storage_database_io');
                $storage->query("INSERT INTO {objects} (object_key,payload) VALUES ('probe','ATF-D10')
                    ON DUPLICATE KEY UPDATE payload='ATF-D10'");
            } finally {
                $storage->query("DELETE FROM {objects} WHERE object_key='{$key}'");
            }
            return;
        }
        $staged = $storage->roots['temporary'].'/'.$key;
        $targets = [$storage->roots['private'].'/probe-'.$key, $storage->roots['public'].'/probe-'.$key];
        $linked = [];
        try {
            foreach ($targets as $target) {
                if (!@link($staged,$target)) throw new \DomainException('atf.storage_functions');
                $linked[] = $target;
                if (@file_get_contents($target) !== $bytes) throw new \DomainException('atf.storage_permissions');
            }
        } finally {
            foreach ($linked as $target) @unlink($target);
            @unlink($staged);
        }
    }

    private static function requireVerified(): void
    {
        if (!defined('ATF_STORAGE_VERIFIED') || ATF_STORAGE_VERIFIED !== true) {
            throw new \RuntimeException('atf.storage_disabled');
        }
    }

    private static function validate(string $webroot, string $private, string $temporary, string $public): array
    {
        $roots = [];
        $forum = realpath(MYBB_ROOT);
        if (!$forum || !str_starts_with($forum.'/', $webroot.'/')) {
            throw new \DomainException('atf.storage_webroot');
        }
        foreach (compact('webroot', 'private', 'temporary', 'public') as $key => $path) {
            if (!str_starts_with($path, '/') || $path === '/' || realpath($path) !== $path || !is_dir($path)) {
                throw new \DomainException('atf.invalid_root');
            }
            foreach ($roots as $other => $root) {
                if ($other === 'webroot' && $key === 'public' && str_starts_with($path, $root.'/')) {
                    continue;
                }
                if (str_starts_with($path.'/', $root.'/') || str_starts_with($root.'/', $path.'/')) {
                    throw new \DomainException('atf.overlap');
                }
            }
            if ($key !== 'webroot' && (!is_writable($path) || (fileperms($path) & 0002))) {
                throw new \DomainException('atf.storage_permissions');
            }
            $roots[$key] = $path;
        }
        $temporaryDevice = @stat($temporary)['dev'] ?? null;
        if ($temporaryDevice === null || $temporaryDevice !== (@stat($private)['dev'] ?? null)
            || $temporaryDevice !== (@stat($public)['dev'] ?? null)) {
            throw new \DomainException('atf.cross_device');
        }
        return $roots;
    }

    private static function configuration(): array
    {
        if (!defined('ATF_STORAGE_ROOTS') || !is_array(ATF_STORAGE_ROOTS)) {
            throw new \DomainException('atf.storage_roots');
        }
        if (!function_exists('fsync') || !function_exists('link')) {
            throw new \DomainException('atf.storage_functions');
        }
        $paths = [];
        foreach (['webroot', 'private', 'temporary', 'public'] as $key) {
            if (!is_string(ATF_STORAGE_ROOTS[$key] ?? null)) {
                throw new \DomainException('atf.invalid_root');
            }
            $paths[] = ATF_STORAGE_ROOTS[$key];
        }
        return $paths;
    }

    public static function configured(): self
    {
        static $storage;
        if ($storage instanceof self) return $storage;
        if (self::usesDatabase()) {
            global $db;
            return $storage = new self($db);
        }
        self::requireVerified();
        return $storage = new self(...self::configuration());
    }

    public function maximumBytes(): int
    {
        return $this->limit;
    }

    /** Existing deployment roots remain necessary for public publication and pathname-only tools. */
    public function temporaryDirectory(): string
    {
        return $this->roots['temporary'] ?? throw new \DomainException('atf.storage_file_feature');
    }

    public static function inspect(): array
    {
        $mode = self::usesDatabase() ? 'database' : 'filesystem';
        try {
            $storage = self::configured();
            if ($storage->db) {
                $proof = $storage->db->fetch_array($storage->query("SELECT payload FROM {objects} WHERE object_key='probe'"));
                if (($proof['payload'] ?? '') !== 'ATF-D10') throw new \DomainException('atf.storage_database_probe');
            }
            $areas = [];
            foreach (array_diff_key($storage->roots, ['webroot'=>true]) as $area=>$path) {
                $total = @disk_total_space($path);
                $free = @disk_free_space($path);
                $areas[$area] = ['totalBytes'=>$total ?: null, 'freeBytes'=>$free === false ? null : $free];
            }
            return ['backend'=>$mode, 'verified'=>true, 'limit'=>$storage->limit, 'reason'=>'', 'areas'=>$areas];
        } catch (\DomainException | \RuntimeException $error) {
            return ['backend'=>$mode, 'verified'=>false, 'limit'=>0, 'reason'=>$error->getMessage(), 'areas'=>[]];
        }
    }

    public function readPrivate(string $digest, int $limit): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest) || $limit < 1 || $limit > 67108864) {
            throw new \DomainException('atf.storage_key');
        }
        if ($this->db) {
            $row = $this->db->fetch_array($this->query("SELECT payload FROM {objects} WHERE object_key='{$digest}'
                AND OCTET_LENGTH(payload)<={$limit}"));
            if (!$row) throw new \DomainException('atf.storage_file');
            if (!hash_equals($digest,hash('sha256',$row['payload']))) throw new \DomainException('atf.storage_digest');
            return $row['payload'];
        }
        $path = $this->roots['private'].'/'.$digest;
        if (!is_file($path) || is_link($path) || filesize($path) > $limit) {
            throw new \DomainException('atf.storage_file');
        }
        $bytes = file_get_contents($path, false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) > $limit || hash('sha256', $bytes) !== $digest) {
            throw new \DomainException('atf.storage_digest');
        }
        return $bytes;
    }

    public function stage(string $bytes, int $limit): string
    {
        if ($bytes === '' || strlen($bytes) > min(67108864, $limit)) {
            throw new \DomainException('atf.size');
        }
        $key = bin2hex(random_bytes(16));
        if ($this->db) {
            if (strlen($bytes) > $this->limit) throw new \DomainException('atf.storage_database_packet');
            $hex = bin2hex($bytes);
            $this->query("INSERT INTO {objects} (object_key,payload) VALUES ('{$key}',UNHEX('{$hex}'))");
            return $key;
        }
        $path = $this->roots['temporary'].'/'.$key;
        $stream = fopen($path, 'xb');
        if (!$stream) {
            throw new \RuntimeException('atf.stage');
        }
        try {
            if (!chmod($path, 0600) || fwrite($stream, $bytes) !== strlen($bytes) || !fflush($stream)
                || !fsync($stream)) {
                throw new \RuntimeException('atf.write');
            }
        } catch (\Throwable $error) {
            fclose($stream);
            @unlink($path);
            throw $error;
        }
        fclose($stream);
        return $key;
    }

    /** Only the verified compiler stylesheet may cross the storage boundary. */
    public function publishCss(string $css, string $digest): void
    {
        $this->promote($css, $digest, 'css', 1048576);
    }

    public function publishDerivative(array $media): string
    {
        require_once dirname(__DIR__).'/Assets/Media.php';
        $ext = match ($media['mime'] ?? null) {
            'image/png'=>'png', 'image/webp'=>'webp', 'image/svg+xml'=>'svg',
            default=>throw new \DomainException('atf.media_type'),
        };
        if (!is_string($media['source'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $media['source'])) {
            throw new \DomainException('atf.media_source');
        }
        [, $bytes] = \ATF\Assets\Media::verifiedDerivative($this, [
            'mime'=>$media['mime'], 'original_hash'=>$media['source'],
            'derivative'=>json_encode($media, JSON_THROW_ON_ERROR),
        ]);
        $this->promote($bytes, $media['sha256'], $ext, 4194304);
        return $media['sha256'].'.'.$ext;
    }

    private function promote(string $bytes, string $digest, string $extension, int $limit): void
    {
        if (!hash_equals(hash('sha256', $bytes), $digest)) throw new \DomainException('atf.artifact_digest');
        if ($this->db) throw new \DomainException('atf.storage_file_feature');
        $target = $this->roots['public'].'/'.$digest.'.'.$extension;
        if (!file_exists($target)) {
            $file = $this->roots['temporary'].'/'.$this->stage($bytes, $limit);
            try {
                if (!chmod($file, 0644) || (!@link($file, $target) && !file_exists($target))) {
                    throw new \RuntimeException('atf.artifact_promote');
                }
            } finally {
                @unlink($file);
            }
        }
        if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $digest) {
            throw new \DomainException('atf.artifact_integrity');
        }
    }

    /** Private originals only. Public promotion requires the later build verifier. */
    public function archive(string $key, string $digest): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw new \DomainException('atf.storage_key');
        }
        if ($this->db) {
            $this->query("INSERT INTO {objects} (object_key,payload)
                SELECT '{$digest}',payload FROM {objects} WHERE object_key='{$key}' AND SHA2(payload,256)='{$digest}'
                ON DUPLICATE KEY UPDATE object_key='{$digest}'");
            $proof = $this->db->fetch_array($this->query("SELECT 1 AS stored FROM {objects}
                WHERE object_key='{$digest}' AND SHA2(payload,256)='{$digest}'"));
            if (!$proof) throw new \DomainException('atf.storage_digest');
            $this->query("DELETE FROM {objects} WHERE object_key='{$key}' AND SHA2(payload,256)='{$digest}'");
            return;
        }
        $from = $this->roots['temporary'].'/'.$key;
        $to = $this->roots['private'].'/'.$digest;
        if (is_file($to) && !is_link($to) && hash_file('sha256', $to) === $digest) {
            if (is_file($from) && !is_link($from) && hash_file('sha256', $from) === $digest) @unlink($from);
            return;
        }
        if (!is_file($from) || is_link($from) || hash_file('sha256', $from) !== $digest || (!@link($from, $to) && (is_link($to) || !is_file($to) || hash_file('sha256', $to) !== $digest))) {
            throw new \RuntimeException('atf.archive');
        }
        @unlink($from);
    }
}
