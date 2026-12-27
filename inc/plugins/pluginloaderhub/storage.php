<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

final class PLHub_Storage
{
    public readonly string $root;
    public readonly string $forum;
    public readonly string $admin;

    public function __construct()
    {
        global $mybb;
        $configured = $mybb->config['pluginloaderhub']['storage'] ?? '';
        $forum = realpath(MYBB_ROOT);
        $admin = realpath(MYBB_ADMIN_DIR);
        $documentRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        if (!is_string($configured) || !str_starts_with($configured, '/') || !$forum || !$admin || $admin !== rtrim(MYBB_ADMIN_DIR, '/') || !$documentRoot) {
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        $root = rtrim($configured, '/');
        if ($root === '' || realpath($root) !== $root || !is_dir($root) || !is_writable($root)
            || (fileperms($root) & 0077) !== 0) {
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        foreach ([$forum, $admin, $documentRoot] as $public) {
            if (self::within($root, $public) || self::within($public, $root)) {
                throw new RuntimeException('STORAGE_PUBLIC');
            }
        }
        $this->root = $root;
        $this->forum = $forum;
        $this->admin = $admin;
    }

    public static function within(string $path, string $parent): bool
    {
        return $path === $parent || str_starts_with($path, rtrim($parent, '/').'/');
    }

    public static function id(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function checkId(string $id): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            throw new RuntimeException('INVALID_ID');
        }
        return $id;
    }

    public static function file(string $path): bool
    {
        clearstatcache(true, $path);
        if (!file_exists($path) && !is_link($path)) {
            return false;
        }
        $stat = lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) {
            throw new RuntimeException('UNSAFE_FILE');
        }
        return true;
    }

    public static function mkdir(string $directory, int $mode): void
    {
        clearstatcache(true, $directory);
        if (is_dir($directory) && !is_link($directory)) {
            return;
        }
        if (file_exists($directory) || is_link($directory) || !mkdir($directory, $mode)) {
            throw new RuntimeException('DIRECTORY_WRITE');
        }
    }

    public function path(string $relative): string
    {
        self::relative($relative);
        $path = $this->root.'/'.$relative;
        self::parents($this->root, dirname($path));
        return $path;
    }

    public static function relative(string $path): string
    {
        if (strlen($path) > 320 || !preg_match('~\A[A-Za-z0-9_][A-Za-z0-9_.+@ ()-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.+@ ()-]*)*\z~D', $path)) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        $segments = explode('/', $path);
        if (count($segments) > 16) {
            throw new RuntimeException('PATH_DEPTH');
        }
        foreach ($segments as $segment) {
            if (strlen($segment) > 120 || rtrim($segment, '. ') !== $segment
                || preg_match('/\A(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i', $segment)) {
                throw new RuntimeException('UNSAFE_PATH');
            }
        }
        return $path;
    }

    /** Verify each ancestor, including when part of the path has yet to be created. */
    public static function parents(string $root, string $directory, ?int $create = null): bool
    {
        if (!self::within($directory, $root) || realpath($root) !== $root) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        $relative = substr($directory, strlen($root) + 1);
        $current = $nearest = $root;
        if ($relative !== '') {
            foreach (explode('/', $relative) as $segment) {
                $current .= '/'.$segment;
                clearstatcache(true, $current);
                if (is_link($current)) {
                    throw new RuntimeException('UNSAFE_PATH');
                }
                if (file_exists($current)) {
                    if (!is_dir($current) || realpath($current) !== $current) {
                        throw new RuntimeException('UNSAFE_PATH');
                    }
                    $nearest = $current;
                } elseif ($create !== null) {
                    self::mkdir($current, $create);
                    $nearest = $current;
                }
            }
        }
        return is_writable($nearest);
    }

    public static function digest(string $path): ?string
    {
        if (!self::file($path)) {
            return null;
        }
        $digest = hash_file('sha256', $path);
        if ($digest === false) {
            throw new RuntimeException('FILE_READ');
        }
        return $digest;
    }

    public static function replace(string $directory, string $target, $source, string $digest, int $bytes, int $mode): void
    {
        $temporaryDevice = stat($directory);
        $destinationDevice = stat(dirname($target));
        if ($temporaryDevice === false || $destinationDevice === false
            || $temporaryDevice['dev'] !== $destinationDevice['dev']) {
            throw new RuntimeException('ATOMIC_STORAGE_REQUIRED');
        }
        $temp = $directory.'/plhub-'.self::id().'.tmp';
        $output = fopen($temp, 'xb');
        if ($output === false) {
            throw new RuntimeException('FILE_WRITE');
        }
        try {
            if (!chmod($temp, 0600) || stream_copy_to_stream($source, $output, $bytes + 1) !== $bytes
                || !fflush($output) || !fsync($output) || self::digest($temp) !== $digest
                || !chmod($temp, $mode) || !rename($temp, $target)) {
                throw new RuntimeException('FILE_WRITE');
            }
        } finally {
            fclose($output);
            if (file_exists($temp) && !unlink($temp)) {
                throw new RuntimeException('CLEANUP_FAILED');
            }
        }
    }

    public static function copy(string $source, string $target, string $digest, int $mode, ?string $temporary = null): void
    {
        $bytes = filesize($source);
        $input = fopen($source, 'rb');
        if ($input === false) {
            throw new RuntimeException('FILE_READ');
        }
        try {
            if ($bytes === false) {
                throw new RuntimeException('FILE_READ');
            }
            self::replace($temporary ?? dirname($target), $target, $input, $digest, $bytes, $mode);
        } finally {
            fclose($input);
        }
    }

    public function json(string $relative, array $data): void
    {
        $path = $this->path($relative);
        self::file($path);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $input = fopen('php://memory', 'w+b');
        try {
            if (fwrite($input, $json) !== strlen($json) || !rewind($input)) {
                throw new RuntimeException('FILE_WRITE');
            }
            self::replace(dirname($path), $path, $input, hash('sha256', $json), strlen($json), 0600);
        } finally {
            fclose($input);
        }
    }

    public function read(string $relative): ?array
    {
        $path = $this->path($relative);
        if (!self::file($path)) {
            return null;
        }
        $body = file_get_contents($path);
        if ($body === false) {
            throw new RuntimeException('FILE_READ');
        }
        $record = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($record) || ($record['schema'] ?? null) !== 2) {
            throw new RuntimeException('UNKNOWN_SCHEMA');
        }
        return $record;
    }

    public function locked(callable $operation): mixed
    {
        $path = $this->path('registry.lock');
        self::file($path);
        $handle = fopen($path, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('STORAGE_LOCK');
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('STORAGE_BUSY');
            }
            foreach (['incoming', 'staging', 'backups', 'manifests', 'journal', 'tmp'] as $folder) {
                self::mkdir($this->path($folder), 0700);
            }
            foreach (['manifests', 'journal', 'tmp'] as $folder) {
                foreach (glob($this->path($folder).'/plhub-*.tmp') ?: [] as $file) {
                    if (preg_match('/\Aplhub-[a-f0-9]{32}\.tmp\z/D', basename($file))
                        && (!self::file($file) || !unlink($file))) {
                        throw new RuntimeException('CLEANUP_FAILED');
                    }
                }
            }
            return $operation();
        } finally {
            fclose($handle);
        }
    }

    public function space(string $path, int $required): void
    {
        $free = disk_free_space($path);
        if ($free === false || $free < $required + 16777216) {
            throw new RuntimeException('DISK_SPACE');
        }
    }

    public function removeTree(string $relative): void
    {
        $path = $this->path($relative);
        if (!is_dir($path) || realpath($path) !== $path) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $ok = $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            if (!$ok) {
                throw new RuntimeException('CLEANUP_FAILED');
            }
        }
        if (!rmdir($path)) {
            throw new RuntimeException('CLEANUP_FAILED');
        }
    }
}
