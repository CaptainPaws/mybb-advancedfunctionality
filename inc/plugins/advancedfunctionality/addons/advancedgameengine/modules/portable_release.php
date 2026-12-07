<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_trust.php';

final class AF_AGE_PortableRelease
{
    public static function open(string $root, int $uid, int $gid, bool $remember = true): array
    {
        $nodes = [];
        self::node($root, $uid, $gid, [0500, 0700], $nodes);
        $state = $root.'/state';
        if (AF_AGE_RuntimePaths::stat($state) === false && AF_AGE_RuntimePaths::missing($root, 'state')) {
            throw new RuntimeException('ENGINE_NOT_INSTALLED');
        }
        self::node($state, $uid, $gid, [0500, 0700], $nodes);

        // The updater contract reserves this name. An unknown or incomplete
        // journal blocks diagnosis until the operator reconciles it.
        if (!AF_AGE_RuntimePaths::missing($state, 'update-journal.json')) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        if (AF_AGE_RuntimePaths::stat($state.'/active-release') === false
            && AF_AGE_RuntimePaths::missing($state, 'active-release')) {
            throw new RuntimeException('ENGINE_NOT_INSTALLED');
        }
        $pointer = self::read($state.'/active-release', 256, $uid, $gid, [0400, 0600], $nodes);
        if (preg_match('/\A(dev-[0-9a-f]{40}-[1-9][0-9]*\.[1-9][0-9]*)\n?\z/D', $pointer, $parts) !== 1) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        $release = $root.'/releases/'.$parts[1];
        foreach ([$root.'/releases', $release, $release.'/bin'] as $path) {
            if (AF_AGE_RuntimePaths::stat($path) === false && AF_AGE_RuntimePaths::missing(dirname($path), basename($path))) {
                throw new RuntimeException('ENGINE_NOT_INSTALLED');
            }
            self::node($path, $uid, $gid, [0500, 0700], $nodes);
        }
        $program = $release.'/bin/af-engine';
        if (AF_AGE_RuntimePaths::stat($program) === false && AF_AGE_RuntimePaths::missing($release.'/bin', 'af-engine')) {
            throw new RuntimeException('ENGINE_NOT_INSTALLED');
        }
        $manifest = self::read($release.'/manifest.json', AF_AGE_ReleaseManifest::MAX_JSON, $uid, $gid, [0400, 0600], $nodes);
        $signature = self::read($release.'/manifest.sig', 64, $uid, $gid, [0400, 0600], $nodes);
        $binary = self::read($program, AF_AGE_ReleaseManifest::MAX_BINARY, $uid, $gid, [0500], $nodes);
        $trust = AF_AGE_ReleaseTrust::verifyInstalled($manifest, $signature, $binary, $remember);
        if ($trust['status'] !== 'VERIFIED') {
            throw new RuntimeException($trust['code']);
        }
        if ($trust['manifest']['release_id'] !== $parts[1]) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        return ['directory' => $release, 'program' => $program, 'manifest' => $trust['manifest'],
            'valid_until' => $trust['valid_until'], 'identity' => hash('sha256', serialize([$root, $nodes[$root], $nodes[$program], $manifest, $signature])), 'nodes' => $nodes, 'state' => $state];
    }

    public static function recheck(array $release): void
    {
        foreach ($release['nodes'] as $path => $identity) {
            $stat = AF_AGE_RuntimePaths::stat($path);
            if (!$stat || self::identity($stat) !== $identity || @realpath($path) !== $path) {
                throw new RuntimeException('ENGINE_NOT_TRUSTED');
            }
        }
        if (!AF_AGE_RuntimePaths::missing($release['state'], 'update-journal.json')) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
    }

    private static function node(string $path, int $uid, int $gid, array $modes, array &$nodes, bool $file = false): array
    {
        $stat = AF_AGE_RuntimePaths::stat($path);
        if (!$stat || @realpath($path) !== $path || ($stat['mode'] & 0170000) !== ($file ? 0100000 : 0040000)
            || !in_array($stat['mode'] & 07777, $modes, true) || $stat['uid'] !== $uid || $stat['gid'] !== $gid
            || ($file && $stat['nlink'] !== 1)) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        $nodes[$path] = self::identity($stat);
        return $stat;
    }

    private static function identity(array $stat): array
    {
        return AF_AGE_RuntimePaths::identity($stat) + array_intersect_key($stat, array_flip(['ctime', 'mtime', 'size', 'nlink']));
    }

    private static function read(string $path, int $limit, int $uid, int $gid, array $modes, array &$nodes): string
    {
        $stat = self::node($path, $uid, $gid, $modes, $nodes, true);
        if ($stat['size'] <= 0 || $stat['size'] > $limit || ($file = @fopen($path, 'rb')) === false) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        try {
            $before = fstat($file);
            if (!$before || self::identity($before) !== $nodes[$path]) {
                throw new RuntimeException('ENGINE_NOT_TRUSTED');
            }
            $data = stream_get_contents($file, $stat['size'] + 1);
            $after = fstat($file);
            if (!is_string($data) || strlen($data) !== $stat['size'] || !$after || self::identity($after) !== $nodes[$path]) {
                throw new RuntimeException('ENGINE_NOT_TRUSTED');
            }
            return $data;
        } finally {
            fclose($file);
        }
    }
}
