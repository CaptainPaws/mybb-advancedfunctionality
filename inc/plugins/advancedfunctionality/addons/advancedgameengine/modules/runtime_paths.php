<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_RuntimePaths
{
    public const VERSION = 1;
    public const PRIVATE_RUNTIME = 'PRIVATE_RUNTIME';
    public const EMBEDDED_RUNTIME = 'EMBEDDED_RUNTIME';
    public const EMBEDDED_URL = '/inc/plugins/advancedfunctionality/engine';

    public static function embedded(): string
    {
        return AF_BASE.'engine';
    }

    public static function stat(string $path): array|false
    {
        clearstatcache(true, $path);
        return @lstat($path);
    }

    public static function identity(array $stat): array
    {
        return array_intersect_key($stat, array_flip(['dev', 'ino', 'mode', 'uid', 'gid']));
    }

    public static function missing(string $directory, string $name): bool
    {
        $handle = @opendir($directory);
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

    private static function within(string $path, string $base): bool
    {
        return $path === $base || str_starts_with($path, rtrim($base, '/').'/');
    }

    private static function allowed(string $path, string $restriction): bool
    {
        if ($restriction === '') {
            return true;
        }
        foreach (explode(PATH_SEPARATOR, $restriction) as $base) {
            // Relative entries depend on CWD and cannot establish a stable scope.
            if (self::absolute($base) && self::within($path, rtrim($base, '/') ?: '/')) {
                return true;
            }
        }
        return false;
    }

    private static function absolute(string $path): bool
    {
        return strlen($path) <= 4096 && str_starts_with($path, '/')
            && !preg_match('~[\x00-\x1f\x7f]|//|/(?:\.|\.\.)(?:/|$)~', $path);
    }

    private static function directory(string $path, int $uid, int $gid, string $restriction): ?array
    {
        if (!self::absolute($path) || !self::allowed($path, $restriction)) {
            return null;
        }

        $owned = true;
        $anchors = [];
        for ($depth = 0; $depth < 48; ++$depth) {
            if (!self::allowed($path, $restriction)) {
                // PHP cannot verify the remainder of the ancestor chain.
                return null;
            }
            $stat = self::stat($path);
            if (!$stat || ($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0022) !== 0
                || @realpath($path) !== $path
                || ($owned ? ($uid !== $stat['uid'] || $gid !== $stat['gid'])
                    : !in_array($stat['uid'], [0, $uid], true))) {
                return null;
            }
            $anchors[$path] = self::identity($stat);
            if ($path === '/') {
                return $anchors;
            }
            $owned = false;
            $path = dirname($path);
        }
        return null;
    }

    private static function candidate(
        string $profile, string $path, int $uid, int $gid, string $restriction, array $context, ?array $binding
    ): array {
        $candidate = self::unavailable($profile, $path, 'PLACEMENT_SCOPE');
        $parent = dirname($path);
        if (!self::allowed($path, $restriction) || !self::allowed($parent, $restriction)) {
            $candidate['reason'] = 'PLACEMENT_OPEN_BASEDIR';
            return $candidate;
        }
        $anchors = self::directory($parent, $uid, $gid, $restriction);
        if ($anchors === null) {
            $candidate['reason'] = 'PLACEMENT_OWNER_OR_PATH';
            return $candidate;
        }
        $candidate['parent_identity'] = $anchors[$parent];
        $stat = self::stat($path);
        if ($stat !== false) {
            $candidate['exists'] = true;
            $candidate['presence'] = 'PRESENT';
            $candidate['reason'] = 'PLACEMENT_EXISTING_UNVERIFIED';
            $runtime = self::directory($path, $uid, $gid, $restriction);
            if ($runtime === null || ($profile === self::PRIVATE_RUNTIME && ($stat['mode'] & 0077) !== 0)) {
                $candidate['reason'] = 'PLACEMENT_OWNER_OR_PATH';
                return $candidate;
            }
            $anchors = $runtime;
            $candidate['canonical'] = $path;
        } elseif (!self::missing($parent, basename($path))) {
            $candidate['reason'] = 'PLACEMENT_OWNER_OR_PATH';
            return $candidate;
        }
        if ($stat === false) {
            $candidate['presence'] = 'MISSING';
        }
        $directory = $stat ? $path : $parent;
        $candidate['owner'] = ['uid' => $uid, 'gid' => $gid];
        $candidate['readable'] = @is_readable($directory);
        $candidate['writable'] = @is_writable($directory);
        $candidate['traversable'] = @is_executable($directory);
        $free = function_exists('disk_free_space') ? @disk_free_space($directory) : false;
        $candidate['free'] = $free === false ? null : $free;
        $candidate['prepared'] = $stat && ($stat['mode'] & 07777) === 0700
            && ($binding['profile'] ?? null) === $profile && ($binding['path'] ?? null) === $path
            && ($binding['root'] ?? null) === $context['root'] && ($binding['instance'] ?? null) === $context['instance']
            && ($binding['identity'] ?? null) === self::identity($stat);
        if ($stat && $profile === self::PRIVATE_RUNTIME && !$candidate['prepared']) {
            return $candidate;
        }
        $candidate['parent'] = $directory;
        if (!$candidate['readable'] || !$candidate['writable'] || !$candidate['traversable']) {
            $candidate['reason'] = 'PLACEMENT_ACCESS';
            return $candidate;
        }
        if ($candidate['free'] !== null && $candidate['free'] <= 0) {
            $candidate['reason'] = 'PLACEMENT_SPACE';
            return $candidate;
        }
        $candidate['available'] = true;
        $candidate['reason'] = 'PLACEMENT_PROTECTION_PENDING';
        $candidate['fingerprint'] = hash('sha256', serialize([self::VERSION, $context, $profile, $path, $anchors]));
        return $candidate;
    }

    private static function unavailable(string $profile, ?string $path, string $reason): array
    {
        return ['profile' => $profile, 'path' => $path, 'canonical' => null, 'exists' => false,
            'available' => false, 'presence' => 'UNKNOWN', 'reason' => $reason, 'outside_document_root' => null];
    }

    public static function discover(?string $instance, ?array $binding = null): array
    {
        $embedded = self::unavailable(self::EMBEDDED_RUNTIME, self::embedded(), 'PLACEMENT_SCOPE');
        $private = self::unavailable(self::PRIVATE_RUNTIME, null, 'PLACEMENT_SCOPE');
        $status = 'BLOCKED';
        $reason = 'PLACEMENT_POSIX_REQUIRED';
        $context = [];
        $needs = ['posix_geteuid', 'posix_getegid', 'posix_getpwuid', 'ini_get', 'realpath',
            'lstat', 'clearstatcache', 'opendir', 'readdir', 'closedir', 'is_readable', 'is_writable', 'is_executable'];
        $machine = function_exists('php_uname') ? strtolower(php_uname('m')) : null;
        if (PHP_OS_FAMILY !== 'Linux' || PHP_INT_SIZE !== 8 || ($machine !== null && !in_array($machine, ['x86_64', 'amd64'], true))) {
            $status = 'INCOMPATIBLE';
            $reason = 'PLACEMENT_PLATFORM';
        } elseif ($machine !== null && $instance !== null && preg_match('/\A[0-9a-f]{32}\z/D', $instance)
            && extension_loaded('posix') && !array_filter($needs, static fn ($function) => !function_exists($function))) {
            $uid = posix_geteuid();
            $reason = $uid === 0 ? 'PLACEMENT_ROOT' : 'PLACEMENT_OWNER_OR_PATH';
            $gid = posix_getegid();
            if ($uid > 0 && $gid >= 0) {
                $root = rtrim(MYBB_ROOT, '/');
                $af = rtrim(AF_BASE, '/');
                $restriction = (string)ini_get('open_basedir');
                $hint = PHP_SAPI === 'cli'
                    ? (class_exists(AF_AGE_Cron::class, false) ? AF_AGE_Cron::documentRoot() : null)
                    : ($_SERVER['DOCUMENT_ROOT'] ?? null);
                $document = is_string($hint) && self::absolute($hint) && self::allowed($hint, $restriction)
                    ? (@realpath($hint) ?: null) : null;
                $account = @posix_getpwuid($uid);
                $home = is_array($account) && ($account['uid'] ?? null) === $uid && is_string($account['dir'] ?? null)
                    ? rtrim($account['dir'], '/') : null;
                $site = $af === $root.'/inc/plugins/advancedfunctionality'
                    && self::directory($root, $uid, $gid, $restriction) !== null;
                $context = ['instance' => $instance, 'root' => $site ? $root : null,
                    'af' => $site && self::directory($af, $uid, $gid, $restriction) !== null ? $af : null,
                    'uid' => $uid, 'gid' => $gid, 'document' => $document, 'home' => $home,
                    'subdirectory' => $document !== null && $root !== $document && self::within($root, $document),
                    'restriction' => hash('sha256', $restriction)];
                if ($site) {
                    global $mybb;
                    $context['site'] = hash('sha256', (string)($mybb->settings['bburl'] ?? ''));
                    $embedded = self::candidate(self::EMBEDDED_RUNTIME, self::embedded(), $uid, $gid, $restriction, $context, $binding);
                    // Use only a dedicated child of the account home. The home
                    // must contain the detected public root as a strict descendant.
                    if ($home !== null && self::absolute($home) && $home !== '/' && $document !== null
                        && $home !== $document && self::within($document, $home) && self::within($root, $document)
                        && !array_filter(['/tmp', '/var/tmp', '/dev/shm', '/run', '/proc', '/sys', '/dev'],
                            static fn ($shared) => self::within($home, $shared))) {
                        $private = self::candidate(self::PRIVATE_RUNTIME, $home.'/.afe-'.$instance, $uid, $gid, $restriction, $context, $binding);
                        $private['outside_document_root'] = true;
                    }
                }
                $embedded['outside_document_root'] = $document === null ? null : !self::within($embedded['path'], $document);
            }
        }
        // Any existing candidate pins the situation, including one the code
        // cannot claim. Never move or silently fall back from an observed tree.
        $candidate = $embedded['presence'] !== 'MISSING' ? $embedded
            : ($private['exists'] || $private['available'] ? $private : $embedded);
        if ($private['exists'] && $embedded['exists']) {
            $candidate = null;
            $reason = 'PLACEMENT_COLLISION';
        }
        $recommended = ($candidate['available'] ?? false) ? $candidate : null;
        if ($binding !== null) {
            $selected = match ($binding['profile'] ?? null) {
                self::PRIVATE_RUNTIME => $private,
                self::EMBEDDED_RUNTIME => $embedded,
                default => [],
            };
            if (($selected['prepared'] ?? false) && $candidate !== null && $candidate['profile'] === $selected['profile']) {
                $candidate = $selected;
            } else {
                $candidate = null;
                $recommended = null;
                $reason = 'PROTECTION_BINDING_CHANGED';
            }
        }
        if ($candidate !== null && $context !== []) {
            $reason = $candidate['reason'];
        }
        if ($recommended !== null) {
            $status = $recommended['profile'] === self::PRIVATE_RUNTIME ? 'NOT_VERIFIED' : 'MANUAL_CONFIGURATION_REQUIRED';
        }
        return ['status' => $status, 'reason' => $reason, 'context' => $context,
            'candidates' => [self::PRIVATE_RUNTIME => $private, self::EMBEDDED_RUNTIME => $embedded],
            'effective' => $candidate, 'recommended' => $recommended, 'saved_path' => null];
    }
}
