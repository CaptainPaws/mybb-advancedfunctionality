<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_GuardMarkers
{
    public static function stat(string $path): array|false
    {
        clearstatcache(true, $path);
        return @lstat($path);
    }

    public static function paths(string $id): array
    {
        if (preg_match('/\A[0-9a-f]{32}\z/D', $id) !== 1) {
            throw new RuntimeException('STORAGE_INVALID');
        }
        $name = 'age-guard-'.$id;
        return [
            'control' => '/'.$name.'.txt',
            'flat' => '/'.$name.'.txt',
            'json' => '/'.$name.'/static.json',
            'binary' => '/'.$name.'/asset.bin',
        ];
    }

    public static function bytes(string $id, string $key): string
    {
        return 'AFE-GUARD-'.$id.'-'.$key."\n";
    }

    private static function directory(string $path, int $uid, ?int $gid): array
    {
        $stat = self::stat($path);
        if (!$stat || ($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0022)
            || @realpath($path) !== $path
            || ($gid === null ? !in_array($stat['uid'], [0, $uid], true)
                : ($uid !== $stat['uid'] || $gid !== $stat['gid']))) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        return self::identity($stat);
    }

    public static function context(): array
    {
        foreach (['posix_geteuid', 'posix_getegid', 'lstat', 'realpath', 'clearstatcache'] as $function) {
            if (!function_exists($function)) {
                throw new RuntimeException('OWNER_UNVERIFIED');
            }
        }
        $root = rtrim(MYBB_ROOT, '/');
        $af = rtrim(AF_BASE, '/');
        $uid = posix_geteuid();
        $gid = posix_getegid();
        if ($uid <= 0 || !str_starts_with($root, '/') || $af !== $root.'/inc/plugins/advancedfunctionality') {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $anchors = [];
        for ($path = $af; ; $path = dirname($path)) {
            $anchors[$path] = self::directory($path, $uid, in_array($path, [$af, $root], true) ? $gid : null);
            if ($path === '/') {
                break;
            }
        }
        $runtime = AF_AGE_RuntimePaths::embedded();
        $runtimeStat = self::stat($runtime);
        if ($runtimeStat === false && !self::absent($af, basename($runtime))) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        return ['root' => $root, 'runtime' => $runtime, 'uid' => $uid, 'gid' => $gid, 'anchors' => $anchors,
            'runtime_stat' => $runtimeStat ? self::directory($runtime, $uid, $gid) : null];
    }

    private static function absent(string $parent, string $name): bool
    {
        $handle = @opendir($parent);
        if ($handle === false) {
            return false;
        }
        try {
            for ($i = 0; $i < 256; ++$i) {
                $entry = readdir($handle);
                if ($entry === false) {
                    return true;
                }
                if ($entry === $name) {
                    return false;
                }
            }
            return false;
        } finally {
            closedir($handle);
        }
    }

    private static function identity(array $stat): array
    {
        return array_intersect_key($stat, array_flip(['dev', 'ino', 'mode', 'uid', 'gid']));
    }

    private static function plan(array $record): array
    {
        $paths = self::paths($record['id']);
        $root = $record['context']['root'];
        $runtime = $record['context']['runtime'];
        $nested = dirname($paths['json']);
        return [
            'runtime' => [$runtime, true],
            'nested' => [$runtime.$nested, true],
            'control' => [$root.$paths['control'], false],
            'flat' => [$runtime.$paths['flat'], false],
            'json' => [$runtime.$paths['json'], false],
            'binary' => [$runtime.$paths['binary'], false],
        ];
    }

    public static function create(array &$record, AF_AGE_GuardStorage $storage): void
    {
        $context = $record['context'];
        foreach (self::plan($record) as $key => [$path, $dir]) {
            if ($key === 'runtime' && $context['runtime_stat'] !== null) {
                continue;
            }
            self::checkParents($record, dirname($path));
            $record['objects'][$key] = null;
            $storage->save($record); // Journal intent before changing the filesystem.
            if ($dir) {
                if (!@mkdir($path, 0755)) {
                    throw new RuntimeException('MARKER_CREATE_FAILED');
                }
                $record['objects'][$key] = self::directory($path, $context['uid'], $context['gid']);
                $storage->save($record);
                continue;
            }
            $file = @fopen($path, 'xb');
            if (!$file) {
                throw new RuntimeException('MARKER_CREATE_FAILED');
            }
            try {
                $stat = fstat($file);
                if (!$stat || ($stat['mode'] & 0170000) !== 0100000 || ($stat['mode'] & 0133)
                    || $stat['nlink'] !== 1 || $stat['uid'] !== $context['uid'] || $stat['gid'] !== $context['gid']) {
                    throw new RuntimeException('MARKER_CREATE_FAILED');
                }
                $record['objects'][$key] = self::identity($stat);
                $storage->save($record);
                $bytes = self::bytes($record['id'], $key);
                if (fwrite($file, $bytes) !== strlen($bytes) || !fflush($file)) {
                    throw new RuntimeException('MARKER_CREATE_FAILED');
                }
            } finally {
                fclose($file);
            }
        }
    }

    private static function checkParents(array $record, string $parent): void
    {
        $context = $record['context'];
        $current = self::context();
        if ($current['root'] !== $context['root'] || $current['runtime'] !== $context['runtime']
            || $current['uid'] !== $context['uid'] || $current['gid'] !== $context['gid']
            || $current['anchors'] !== $context['anchors']) {
            throw new RuntimeException('UNSAFE_PATH');
        }
        $known = $context['anchors'];
        $known[$context['runtime']] = $record['objects']['runtime'] ?? $context['runtime_stat'];
        $known[self::plan($record)['nested'][0]] = $record['objects']['nested'] ?? null;
        $stat = self::stat($parent);
        if (!$stat || !isset($known[$parent]) || $known[$parent] !== self::identity($stat)
            || @realpath($parent) !== $parent) {
            throw new RuntimeException('UNSAFE_PATH');
        }
    }

    public static function assertIntact(array $record): void
    {
        foreach (self::plan($record) as $key => [$path, $dir]) {
            if ($dir) {
                self::checkParents($record, $path);
                continue;
            }
            self::checkParents($record, dirname($path));
            $stat = self::stat($path);
            if (!$stat || $stat['nlink'] !== 1 || ($record['objects'][$key] ?? null) !== self::identity($stat)) {
                throw new RuntimeException('MARKERS_CHANGED');
            }
            $file = @fopen($path, 'rb');
            if (!$file) {
                throw new RuntimeException('MARKERS_CHANGED');
            }
            try {
                $openStat = fstat($file);
                if (!$openStat || self::identity($openStat) !== self::identity($stat)
                    || fread($file, 128) !== self::bytes($record['id'], $key)) {
                    throw new RuntimeException('MARKERS_CHANGED');
                }
            } finally {
                fclose($file);
            }
        }
    }

    public static function cleanup(array &$record, AF_AGE_GuardStorage $storage): bool
    {
        foreach (array_reverse(self::plan($record), true) as $key => [$path, $dir]) {
            if (!array_key_exists($key, $record['objects'])) {
                continue;
            }
            try {
                self::checkParents($record, dirname($path));
            } catch (RuntimeException) {
                return false;
            }
            $stat = self::stat($path);
            if ($stat) {
                if ($record['objects'][$key] !== self::identity($stat)
                    || (!$dir && $stat['nlink'] !== 1)
                    || !($dir ? @rmdir($path) : @unlink($path))) {
                    return false;
                }
            }
            if (self::stat($path) || (!$stat && !self::absent(dirname($path), basename($path)))) {
                return false;
            }
            unset($record['objects'][$key]);
            $storage->save($record);
        }
        return true;
    }
}
