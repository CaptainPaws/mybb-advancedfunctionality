<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_trust.php';

final class AF_AGE_PortableRelease
{
    public static function open(string $root, int $uid, int $gid, bool $remember = true, string $channel = 'production', ?array &$checks = null): array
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
        $checks['pointer'] = 'PASS';
        if (strlen(rtrim($pointer, "\n")) > 255
            || preg_match('~\A('.AF_AGE_ReleaseManifest::releaseIdPattern($channel).')\n?\z~D', $pointer, $parts) !== 1) {
            $other = $channel === 'production' ? 'dev' : 'production';
            if (preg_match('~\A'.AF_AGE_ReleaseManifest::releaseIdPattern($other).'\n?\z~D', $pointer) === 1) {
                throw new RuntimeException('RELEASE_CHANNEL_MISMATCH');
            }
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        return self::verifyDirectory($root, $parts[1], $uid, $gid, $nodes, $remember, $channel, $checks);
    }

    public static function verifyDirectory(string $root, string $id, int $uid, int $gid, array $nodes = [],
        bool $remember = true, string $channel = 'production', ?array &$checks = null, bool $installation = false): array
    {
        AF_AGE_ReleaseManifest::require(strlen($id) <= 255
            && AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::releaseIdPattern($channel)), 'ENGINE_NOT_TRUSTED');
        self::node($root, $uid, $gid, [0500, 0700], $nodes);
        $state = $root.'/state';
        $release = $root.'/releases/'.$id;
        foreach ([$root.'/releases', $release, $release.'/bin'] as $path) {
            if (AF_AGE_RuntimePaths::stat($path) === false && AF_AGE_RuntimePaths::missing(dirname($path), basename($path))) {
                throw new RuntimeException('RELEASE_ACTIVE_FILES_MISSING');
            }
            self::node($path, $uid, $gid, [0500, 0700], $nodes);
        }
        $program = $release.'/bin/af-engine';
        if (AF_AGE_RuntimePaths::stat($program) === false && AF_AGE_RuntimePaths::missing($release.'/bin', 'af-engine')) {
            throw new RuntimeException('RELEASE_ACTIVE_FILES_MISSING');
        }
        foreach ([$release.'/manifest.json', $release.'/manifest.sig'] as $file) {
            if (AF_AGE_RuntimePaths::stat($file) === false && AF_AGE_RuntimePaths::missing($release, basename($file))) {
                throw new RuntimeException('RELEASE_ACTIVE_FILES_MISSING');
            }
        }
        $manifest = self::read($release.'/manifest.json', AF_AGE_ReleaseManifest::MAX_JSON, $uid, $gid, [0400, 0600], $nodes);
        $signature = self::read($release.'/manifest.sig', 64, $uid, $gid, [0400, 0600], $nodes);
        $binary = self::read($program, AF_AGE_ReleaseManifest::MAX_BINARY, $uid, $gid, [0500], $nodes);
        $checks['files'] = 'PASS';
        $trust = AF_AGE_ReleaseTrust::verifyInstalled($manifest, $signature, $binary, $remember, $channel, $installation);
        if ($trust['status'] === 'VERIFIED' || !empty($trust['signature_verified'])) {
            $checks['signature'] = 'PASS';
        } elseif ($trust['code'] === 'RELEASE_SIGNATURE_INVALID') {
            $checks['signature'] = 'ERROR';
        }
        if (in_array($trust['code'], ['RELEASE_BINARY_MISMATCH', 'RELEASE_ELF_INCOMPATIBLE'], true)) {
            $checks['binary'] = 'ERROR';
        }
        if ($trust['status'] !== 'VERIFIED') {
            throw new RuntimeException($trust['code']);
        }
        $checks['binary'] = 'PASS';
        if ($trust['manifest']['release_id'] !== $id) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        return ['directory' => $release, 'program' => $program, 'manifest' => $trust['manifest'],
            'valid_until' => $trust['valid_until'], 'identity' => hash('sha256', serialize([$root, $nodes[$root], $nodes[$program], $manifest, $signature])), 'nodes' => $nodes, 'state' => $state];
    }

    public static function inventory(array $candidate, bool $verify): array
    {
        $checks = array_fill_keys(['runtime', 'releases', 'pointer', 'files', 'signature', 'binary'], 'NOT_VERIFIED');
        $ids = [];
        $limited = false;
        $code = 'ENGINE_NOT_INSTALLED';
        if (empty($candidate['prepared'])) {
            return compact('checks', 'ids', 'limited', 'code');
        }
        $root = $candidate['path'];
        $uid = $candidate['owner']['uid'];
        $gid = $candidate['owner']['gid'];
        $nodes = [];
        try {
            self::node($root, $uid, $gid, [0500, 0700], $nodes);
            $checks['runtime'] = 'PASS';
            $directory = $root.'/releases';
            if (!AF_AGE_RuntimePaths::missing($root, 'releases')) {
                self::node($directory, $uid, $gid, [0500, 0700], $nodes);
                $checks['releases'] = 'PASS';
                $entries = @opendir($directory);
                if ($entries === false) {
                    throw new RuntimeException('ENGINE_NOT_TRUSTED');
                }
                try {
                    for ($i = 0; ($entry = readdir($entries)) !== false; ++$i) {
                        if ($i >= 256) {
                            $limited = true;
                            break;
                        }
                        if (strlen($entry) <= 255 && preg_match('~\A(?:production|dev)-[0-9a-f]{40}-[1-9][0-9]*\.[1-9][0-9]*\z~D', $entry)
                            && self::discoverable($directory.'/'.$entry, $uid, $gid)) {
                            $ids[] = $entry;
                        }
                    }
                } finally {
                    closedir($entries);
                }
                self::recheckNodes($nodes);
                sort($ids, SORT_STRING);
            } else {
                $checks['releases'] = 'RELEASE_ABSENT';
            }
            $state = $root.'/state';
            if (!AF_AGE_RuntimePaths::missing($root, 'state')) {
                self::node($state, $uid, $gid, [0500, 0700], $nodes);
                $checks['pointer'] = AF_AGE_RuntimePaths::missing($state, 'active-release') ? 'RELEASE_ABSENT' : 'RELEASE_PRESENT';
            } else {
                $checks['pointer'] = 'RELEASE_ABSENT';
            }
            if ($checks['pointer'] === 'RELEASE_ABSENT' && ($ids || $limited)) {
                $code = 'RELEASE_STAGED';
            } elseif ($checks['pointer'] === 'RELEASE_PRESENT') {
                $code = 'SECURITY_ADMISSION_DENIED';
                if ($verify) {
                    $storage = new AF_AGE_GuardStorage();
                    $storage->locked(static function () use ($storage, $root, $uid, $gid, &$checks): array {
                        $admission = AF_AGE_SecurityGuard::admission();
                        if ($storage->installationBlocksLaunch() || $storage->managementPending()
                            || !$admission['launch'] || $admission['path'] !== $root) {
                            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
                        }
                        return self::open($root, $uid, $gid, false, 'production', $checks);
                    });
                    $code = 'RELEASE_VERIFIED';
                }
            }
        } catch (Throwable $error) {
            $code = AF_AGE_ReleaseTrust::isErrorCode($error->getMessage()) || in_array($error->getMessage(),
                ['ENGINE_NOT_TRUSTED', 'SECURITY_ADMISSION_DENIED', 'ENGINE_NOT_INSTALLED'], true)
                ? $error->getMessage() : 'RELEASE_UNAVAILABLE';
            if ($code === 'RELEASE_ACTIVE_FILES_MISSING') {
                $checks['files'] = 'RELEASE_ABSENT';
            }
        }
        return compact('checks', 'ids', 'limited', 'code');
    }

    private static function discoverable(string $path, int $uid, int $gid): bool
    {
        $stat = AF_AGE_RuntimePaths::stat($path);
        return $stat !== false && ($stat['mode'] & 0170000) === 0040000 && $stat['uid'] === $uid && $stat['gid'] === $gid;
    }

    public static function recheck(array $release): void
    {
        self::recheckNodes($release['nodes']);
        if (!AF_AGE_RuntimePaths::missing($release['state'], 'update-journal.json')) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
    }

    private static function recheckNodes(array $nodes): void
    {
        foreach ($nodes as $path => $identity) {
            $stat = AF_AGE_RuntimePaths::stat($path);
            if (!$stat || self::identity($stat) !== $identity || @realpath($path) !== $path) {
                throw new RuntimeException('ENGINE_NOT_TRUSTED');
            }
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
