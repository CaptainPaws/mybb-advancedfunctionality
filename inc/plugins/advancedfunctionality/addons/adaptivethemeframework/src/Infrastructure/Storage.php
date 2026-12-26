<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Storage
{
    private readonly array $roots;
    private readonly ?object $db;
    private readonly int $limit;
    private ?string $uploadsKey = null;
    private bool $uploadsInitialized = false;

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
        $written = [];
        try {
            foreach ($targets as $target) {
                self::commitFile($staged,$target,hash('sha256',$bytes),0600);
                $written[] = $target;
                if (@file_get_contents($target) !== $bytes) throw new \DomainException('atf.storage_permissions');
            }
        } finally {
            foreach ($written as $target) @unlink($target);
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
        return $roots;
    }

    private static function configuration(): array
    {
        if (!defined('ATF_STORAGE_ROOTS') || !is_array(ATF_STORAGE_ROOTS)) {
            throw new \DomainException('atf.storage_roots');
        }
        if (!function_exists('fsync') || !function_exists('rename')) {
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

    public function hasPrivate(string $digest): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$digest)) return false;
        if ($this->db) {
            return (bool)$this->db->fetch_array($this->query("SELECT 1 FROM {objects} WHERE object_key='{$digest}'"));
        }
        $path = $this->roots['private'].'/'.$digest;
        return !is_link($path) && is_file($path);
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

    public function publishFont(array $face): void
    {
        require_once dirname(__DIR__).'/Assets/EditorFonts.php';
        \ATF\Assets\EditorFonts::filename($face);
        $this->promote($this->readPrivate($face['sha256'],$face['bytes']), $face['sha256'], $face['format'],
            \ATF\Assets\EditorFonts::MAX_BYTES);
    }

    private function promote(string $bytes, string $digest, string $extension, int $limit): void
    {
        if (!hash_equals(hash('sha256', $bytes), $digest)) throw new \DomainException('atf.artifact_digest');
        if ($this->db) throw new \DomainException('atf.storage_file_feature');
        $target = $this->roots['public'].'/'.$digest.'.'.$extension;
        if (!file_exists($target) && !is_link($target)) {
            $file = $this->roots['temporary'].'/'.$this->stage($bytes, $limit);
            try {
                self::commitFile($file,$target,$digest,0644);
            } finally {
                @unlink($file);
            }
        }
        if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $digest) {
            throw new \DomainException('atf.artifact_integrity');
        }
    }

    /** Flush and verify within the destination before switching the immutable filename. */
    private static function commitFile(string $source, string $target, string $digest, int $mode): void
    {
        $temporary = dirname($target).'/.atf-'.bin2hex(random_bytes(16)).'.part';
        $input = @fopen($source,'rb');
        if (!$input) throw new \DomainException('atf.storage_file');
        $created = false;
        try {
            $output = @fopen($temporary,'xb');
            if (!$output) throw new \DomainException('atf.storage_permissions');
            $created = true;
            try {
                if (!chmod($temporary,0600) || stream_copy_to_stream($input,$output) === false
                    || !@fflush($output) || !@fsync($output)) {
                    throw new \DomainException('atf.storage_permissions');
                }
            } finally {
                fclose($output);
            }
            if (@hash_file('sha256',$temporary) !== $digest) throw new \DomainException('atf.storage_digest');
            clearstatcache(true,$target);
            if (is_link($target) || (file_exists($target) && (!is_file($target) || @hash_file('sha256',$target) !== $digest))) {
                throw new \DomainException('atf.artifact_integrity');
            }
            if (!file_exists($target) && (!chmod($temporary,$mode) || !@rename($temporary,$target))) {
                throw new \DomainException('atf.artifact_promote');
            }
        } finally {
            fclose($input);
            if ($created) @unlink($temporary);
        }
    }

    private function uploadsBase(): string
    {
        global $mybb;
        $setting = trim((string)($mybb->settings['uploadspath'] ?? '')) ?: 'uploads';
        clearstatcache(true);
        $uploads = realpath(str_starts_with($setting, '/') ? $setting : rtrim(MYBB_ROOT, '/').'/'.$setting);
        if (!$uploads || $uploads === '/' || !is_dir($uploads)) {
            throw new \DomainException('atf.files_root_unavailable');
        }
        return $uploads;
    }

    private function uploadsIdentity(string $uploads): string
    {
        $stat = @stat($uploads);
        if (!$stat) throw new \DomainException('atf.files_root_unavailable');
        return hash('sha256', $uploads."\0".$stat['dev']."\0".$stat['ino']);
    }

    public function uploadsStatus(): array
    {
        try {
            $uploads = $this->uploadsBase();
            $target = $this->uploadsIdentity($uploads);
            $writable = is_writable($uploads);
        } catch (\DomainException $error) {
            return ['ready'=>false,'writable'=>false,'reason'=>$error->getMessage(),'target'=>'','path'=>''];
        }
        try {
            $directory = $this->uploadsDirectory();
            $writable = is_writable($directory);
            return ['ready'=>true,'writable'=>$writable,'reason'=>$writable ? '' : 'atf.files_read_only',
                'target'=>'','path'=>$uploads];
        } catch (\DomainException $error) {
            $reason = $error->getMessage();
            return ['ready'=>false,'writable'=>$writable,'reason'=>$reason,'path'=>$uploads,
                'target'=>in_array($reason,['atf.files_new','atf.files_root_missing'],true) && $writable ? $target : ''];
        }
    }

    /** Prepare the configured destination after the ACP operator confirms its identity. */
    public function prepareUploads(string $target): void
    {
        if ($target === '') throw new \DomainException('atf.files_target_changed');
        $this->uploadsDirectory('', true, $target);
        $this->probeUploads();
    }

    public function probeUploads(): void
    {
        $key = bin2hex(random_bytes(16));
        $bytes = random_bytes(32);
        $digest = hash('sha256',$bytes);
        $this->storeManaged('',$key,$digest,$bytes);
        try {
            $this->readManaged('',$key,$digest,32);
        } finally {
            $path = $this->managedPath('',$key);
            if (!@unlink($path)) throw new \DomainException('atf.files_storage');
        }
    }

    /** Explicit uninstall preparation. Only remove replaceable copies in this installation. */
    public function removeManagedCopies(): array
    {
        $root = $this->uploadsDirectory('',true);
        $directories = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
        $managed = new \RecursiveCallbackFilterIterator($directories, static function (\SplFileInfo $entry): bool {
            if ($entry->isLink()) return false;
            if ($entry->isDir()) {
                return preg_match('/^d-[a-f0-9]{32}$/D',$entry->getFilename()) === 1
                    && $entry->getRealPath() === $entry->getPathname() && !($entry->getPerms() & 0022);
            }
            return $entry->isFile() && preg_match('/^f-[a-f0-9]{32}\.atf$/D',$entry->getFilename()) === 1;
        });
        $files = new \RecursiveIteratorIterator($managed);
        $files->setMaxDepth(12);
        $removed = 0;
        $deadline = microtime(true) + 2;
        foreach ($files as $file) {
            if ($removed === 200 || microtime(true) >= $deadline) return ['removed'=>$removed,'more'=>true];
            if (!$file->isFile() || $file->isLink()) continue;
            $folder = substr(dirname($file->getPathname()), strlen($root)+1);
            $path = $this->uploadsDirectory($folder).'/'.$file->getFilename();
            if (!@unlink($path)) throw new \DomainException('atf.files_storage');
            ++$removed;
        }
        return ['removed'=>$removed,'more'=>false];
    }

    /** The optional target authorizes replacing an absent managed area during recovery. */
    public function uploadsDirectory(string $folder = '', bool $create = false, string $target = ''): string
    {
        $uploads = $this->uploadsBase();
        if ($target !== '' && !hash_equals($this->uploadsIdentity($uploads),$target)) {
            throw new \DomainException('atf.files_target_changed');
        }
        $parts = $folder === '' ? [] : explode('/', $folder);
        if (count($parts) > 12) throw new \DomainException('atf.files_folder');
        foreach ($parts as $part) {
            if (!preg_match('/^d-[a-f0-9]{32}$/D', $part)) throw new \DomainException('atf.files_folder');
        }
        $site = 'site-'.substr(hash('sha256', $this->fileKey($create)), 0, 32);
        $siteRoot = $uploads.'/atf-studio/'.$site;
        $this->uploadsInitialized = $this->uploadsInitialized || (bool)$this->db->fetch_array($this->query(
            "SELECT 1 FROM {objects} WHERE object_key='uploads-root-v1'"
        ));
        if (!$this->uploadsInitialized && !$create && !is_dir($siteRoot)) throw new \DomainException('atf.files_new');
        if ($this->uploadsInitialized && $target === '' && !file_exists($siteRoot) && !is_link($siteRoot)) {
            // An unmounted disk can leave the mount point writable on the system volume.
            throw new \DomainException('atf.files_root_missing');
        }
        $directory = $uploads;
        foreach (array_merge(['atf-studio',$site], $parts) as $part) {
            $directory .= '/'.$part;
            clearstatcache(true, $directory);
            if (!file_exists($directory) && !is_link($directory)) {
                if (!$create) throw new \DomainException('atf.files_missing');
                if (!@mkdir($directory, 0700) && !is_dir($directory)) {
                    throw new \DomainException(is_writable(dirname($directory)) ? 'atf.files_storage' : 'atf.files_read_only');
                }
                clearstatcache(true, $directory);
            }
            if (is_link($directory) || realpath($directory) !== $directory || !is_dir($directory)
                || ((int)@fileperms($directory) & 0022)) {
                throw new \DomainException('atf.files_unsafe_root');
            }
        }
        if ($create && !is_writable($directory)) throw new \DomainException('atf.files_read_only');
        if (!$this->uploadsInitialized && $create) {
            $this->query("INSERT INTO {objects} (object_key,payload) VALUES ('uploads-root-v1','D11')
                ON DUPLICATE KEY UPDATE object_key='uploads-root-v1'");
            $this->uploadsInitialized = true;
        }
        return $directory;
    }

    private function fileKey(bool $create = true): string
    {
        if ($this->uploadsKey !== null) return $this->uploadsKey;
        if (!$this->db || !function_exists('openssl_encrypt')) throw new \DomainException('atf.files_storage');
        $name = 'uploads-key-v1';
        $result = $this->query("SELECT HEX(payload) AS secret FROM {objects} WHERE object_key='{$name}'");
        $row = $this->db->fetch_array($result);
        if (!$row && !$create) throw new \DomainException('atf.files_new');
        if (!$row) {
            $newKey = bin2hex(random_bytes(32));
            $this->query("INSERT INTO {objects} (object_key,payload) VALUES ('{$name}',UNHEX('{$newKey}'))
                ON DUPLICATE KEY UPDATE object_key='{$name}'");
            $row = $this->db->fetch_array($this->query("SELECT HEX(payload) AS secret FROM {objects} WHERE object_key='{$name}'"));
        }
        if (!preg_match('/^[a-f0-9]{64}$/iD', $row['secret'] ?? '')) throw new \DomainException('atf.files_storage');
        return $this->uploadsKey = hex2bin($row['secret']);
    }

    public function managedPath(string $folder, string $key): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key)) throw new \DomainException('atf.files_storage');
        return $this->uploadsDirectory($folder).'/f-'.$key.'.atf';
    }

    public function storeManaged(string $folder, string $key, string $digest, string $bytes): void
    {
        if (!hash_equals($digest, hash('sha256', $bytes)) || strlen($bytes) > 4194304) {
            throw new \DomainException('atf.unverified_derivative');
        }
        $path = $this->managedPath($folder, $key);
        $secret = $this->fileKey();
        $nonce = random_bytes(12);
        $sealed = openssl_encrypt($bytes, 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $nonce, $tag, $digest);
        if ($sealed === false || strlen($tag) !== 16) throw new \DomainException('atf.files_storage');
        $envelope = $nonce.$tag.$sealed;
        $free = @disk_free_space(dirname($path));
        if ($free !== false && $free < strlen($envelope)) throw new \DomainException('atf.files_space');
        // The registry cannot point here until the complete file has been flushed.
        $file = @fopen($path, 'xb');
        if (!$file) throw new \DomainException('atf.files_storage');
        try {
            if (!chmod($path, 0600) || @fwrite($file, $envelope) !== strlen($envelope)
                || !@fflush($file) || !@fsync($file)) {
                throw new \DomainException('atf.files_storage');
            }
        } catch (\Throwable $error) {
            fclose($file);
            @unlink($path);
            throw $error;
        }
        fclose($file);
    }

    public function readManaged(string $folder, string $key, string $digest, int $size): string
    {
        $path = $this->managedPath($folder, $key);
        if (is_link($path) || !is_file($path) || $size < 1 || $size > 4194304) {
            throw new \DomainException('atf.files_missing');
        }
        $file = @file_get_contents($path, false, null, 0, $size + 29);
        if (!is_string($file)) throw new \DomainException('atf.files_missing');
        if (strlen($file) !== $size + 28) throw new \DomainException('atf.files_integrity');
        $secret = $this->fileKey();
        $bytes = openssl_decrypt(substr($file, 28), 'aes-256-gcm', $secret, OPENSSL_RAW_DATA,
            substr($file, 0, 12), substr($file, 12, 16), $digest);
        if (!is_string($bytes) || !hash_equals($digest, hash('sha256', $bytes))) {
            throw new \DomainException('atf.files_integrity');
        }
        return $bytes;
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
            $proof = $this->db->fetch_array($this->query("SELECT 1 AS object_exists FROM {objects}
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
        if (!is_file($from) || is_link($from) || hash_file('sha256', $from) !== $digest) {
            throw new \RuntimeException('atf.archive');
        }
        self::commitFile($from,$to,$digest,0600);
        @unlink($from);
    }
}
