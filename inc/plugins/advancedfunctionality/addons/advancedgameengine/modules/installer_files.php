<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_InstallerFiles
{
    public function __construct(private readonly int $uid, private readonly int $gid)
    {
    }

    public function directory(string $path, bool $create = false, bool $exclusive = false): array
    {
        if ($create && ($exclusive || AF_AGE_RuntimePaths::missing(dirname($path), basename($path)))) {
            $this->directory(dirname($path));
            AF_AGE_ReleaseManifest::require(@mkdir($path, 0700), 'INSTALL_IO');
        }
        return $this->node($path, 0040000, [0700]);
    }

    public function missing(string $path): bool
    {
        return AF_AGE_RuntimePaths::stat($path) === false
            && AF_AGE_RuntimePaths::missing(dirname($path), basename($path));
    }

    public function node(string $path, int $type, array $modes, array $links = [1]): array
    {
        $stat = AF_AGE_RuntimePaths::stat($path);
        AF_AGE_ReleaseManifest::require($stat !== false && @realpath($path) === $path
            && ($stat['mode'] & 0170000) === $type && in_array($stat['mode'] & 07777, $modes, true)
            && $stat['uid'] === $this->uid && $stat['gid'] === $this->gid
            && ($type !== 0100000 || in_array($stat['nlink'], $links, true)), 'INSTALL_PATH');
        return $stat;
    }

    public function open(string $path, bool $existing = false)
    {
        $this->directory(dirname($path));
        $before = $existing ? $this->node($path, 0100000, [0600]) : null;
        $oldMask = umask(0077);
        try {
            $file = @fopen($path, $existing ? 'r+b' : 'x+b');
        } finally {
            umask($oldMask);
        }
        AF_AGE_ReleaseManifest::require(is_resource($file), 'INSTALL_IO');
        try {
            $descriptor = fstat($file);
            $after = $this->node($path, 0100000, [0600]);
            AF_AGE_ReleaseManifest::require(is_array($descriptor)
                && AF_AGE_RuntimePaths::identity($descriptor) === AF_AGE_RuntimePaths::identity($after)
                && ($before === null || AF_AGE_RuntimePaths::identity($before) === AF_AGE_RuntimePaths::identity($after)),
                'INSTALL_PATH');
            return $file;
        } catch (Throwable $error) {
            fclose($file);
            throw $error;
        }
    }

    public function read(string $path, int $max, array $modes = [0600], array $links = [1]): string
    {
        $this->directory(dirname($path));
        $before = $this->node($path, 0100000, $modes, $links);
        AF_AGE_ReleaseManifest::require($before['size'] > 0 && $before['size'] <= $max, 'INSTALL_IO');
        $file = @fopen($path, 'rb');
        AF_AGE_ReleaseManifest::require(is_resource($file), 'INSTALL_IO');
        try {
            AF_AGE_ReleaseManifest::require(self::sameFile(fstat($file), $before), 'INSTALL_PATH');
            $data = stream_get_contents($file, $before['size'] + 1);
            AF_AGE_ReleaseManifest::require(is_string($data) && strlen($data) === $before['size']
                && self::sameFile(fstat($file), $before) && self::sameFile(AF_AGE_RuntimePaths::stat($path), $before),
                'INSTALL_PATH');
            return $data;
        } finally {
            fclose($file);
        }
    }

    private static function sameFile(array|false $found, array $expected): bool
    {
        return is_array($found) && AF_AGE_RuntimePaths::identity($found) === AF_AGE_RuntimePaths::identity($expected)
            && $found['size'] === $expected['size'] && $found['ctime'] === $expected['ctime']
            && $found['mtime'] === $expected['mtime'] && $found['nlink'] === $expected['nlink'];
    }

    public static function sync($file): void
    {
        AF_AGE_ReleaseManifest::require(fflush($file) && fsync($file), 'INSTALL_IO');
    }

    public function write(string $path, string $bytes, int $mode = 0600): void
    {
        if ($this->missing($path)) {
            $file = $this->open($path);
            try {
                AF_AGE_ReleaseManifest::require(fwrite($file, $bytes) === strlen($bytes), 'INSTALL_IO');
                self::sync($file);
            } finally {
                fclose($file);
            }
        } else {
            AF_AGE_ReleaseManifest::require(hash_equals($bytes, $this->read($path, strlen($bytes), [0600, $mode])),
                'INSTALL_RECOVERY');
        }
        if ($mode !== 0600) {
            $this->node($path, 0100000, [0600, $mode]);
            AF_AGE_ReleaseManifest::require(@chmod($path, $mode), 'INSTALL_IO');
            $this->node($path, 0100000, [$mode]);
        }
    }

    public function clean(string $stage): void
    {
        $this->directory($stage);
        foreach (array_keys(AF_AGE_InstallerSource::LIMITS + ['pointer' => 256]) as $name) {
            $path = $stage.'/'.$name;
            if (!$this->missing($path)) {
                $this->node($path, 0100000, [0600]);
                AF_AGE_ReleaseManifest::require(@unlink($path), 'INSTALL_IO');
            }
        }
        AF_AGE_ReleaseManifest::require(@rmdir($stage), 'INSTALL_RECOVERY');
    }
}
