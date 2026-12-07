<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/environment_requirements.php';

final class AF_AGE_Diagnostics
{
    // Request metadata can suggest a layer but cannot establish publication coverage.
    public static function webServerHint(array $server): ?string
    {
        $software = $server['SERVER_SOFTWARE'] ?? '';
        $software = is_string($software) ? substr($software, 0, 256) : '';
        $apache = function_exists('apache_get_version') || preg_match('/\bapache\b/i', $software) === 1;
        $nginx = preg_match('/\bnginx\b/i', $software) === 1;
        return match (true) {
            $apache && $nginx => 'combined',
            $apache => 'apache',
            $nginx => 'nginx',
            preg_match('/\b(?:litespeed|openlitespeed|caddy|iis|lighttpd)\b/i', $software) === 1 => 'other_verified',
            default => null,
        };
    }

    public static function collect(array $paths, array $checks, array $state, bool $activeCrypto = false): array
    {
        global $mybb;

        $machine = function_exists('php_uname') ? php_uname('m') : null;
        $bits = PHP_INT_SIZE * 8;
        $platformStatus = match (true) {
            PHP_OS_FAMILY !== 'Linux' || $bits !== 64 => 'BLOCKED',
            $machine === null => 'UNKNOWN',
            in_array(strtolower($machine), ['x86_64', 'amd64'], true) => 'PASS',
            default => 'BLOCKED',
        };
        $version = isset($mybb->version) ? (string)$mybb->version : null;
        $php = [
            self::row('MYBB_VERSION', $version, $version === null ? 'UNKNOWN' : 'PASS', 'observed'),
            self::row('PHP_VERSION', PHP_VERSION, PHP_VERSION_ID >= 80500 ? 'PASS' : 'WARNING',
                PHP_VERSION_ID >= 80500 ? 'observed' : 'env_php_version'),
            self::row('PHP_SAPI', PHP_SAPI, 'PASS', 'sapi'),
            self::row('PLATFORM', implode(' / ', array_filter([PHP_OS_FAMILY, $machine, $bits])), $platformStatus,
                'platform', $platformStatus === 'PASS' ? null : 'use_target'),
            self::row('TARGET_PROFILE', 'linux-x86_64-gnu / x86_64-unknown-linux-gnu / Ubuntu 22.04 / GLIBC 2.35', 'NOT_APPLICABLE', 'target'),
            self::row('GLIBC_ABI', null, 'NOT_VERIFIED', 'abi'),
            self::row('INSTANCE_ID', $state['instance_id'], $state['instance_id'] === null ? 'BLOCKED' : 'PASS',
                'identity', $state['instance_id'] === null ? 'check_identity' : null),
        ];

        $extensions = [];
        $process = [];
        foreach (AF_AGE_EnvironmentRequirements::COMPONENTS as $name => [$operation, $functions]) {
            $applicable = $name !== 'mysqli' || ($GLOBALS['db']->type ?? null) === 'mysqli';
            if (!in_array($name, ['php', 'process', 'files', 'dns'], true)) {
                $extensions[] = self::row('EXT_'.strtoupper($name), $name,
                    !$applicable ? 'NOT_APPLICABLE' : (extension_loaded($name) ? 'PASS' : 'WARNING'),
                    'extension');
            }
            foreach ($functions as $function) {
                if ($name === 'process') {
                    $process[] = self::functionRow($function, true);
                } elseif ($applicable) {
                    $extensions[] = self::functionRow($function);
                }
            }
        }
        $crypto = self::row('ED25519_OPERATION', null, 'NOT_VERIFIED', 'ed25519');
        if ($activeCrypto) {
            if (!extension_loaded('sodium') || self::functionRow('sodium_crypto_sign_verify_detached')['status'] !== 'PASS') {
                $crypto = self::row('ED25519_OPERATION', null, 'BLOCKED', 'env_crypto_unavailable');
            } else {
                require_once __DIR__.'/release_trust.php';
                $ok = AF_AGE_ReleaseTrust::sodiumAvailable();
                $crypto = self::row('ED25519_OPERATION', null, $ok ? 'PASS' : 'ERROR',
                    $ok ? 'env_crypto_pass' : 'env_crypto_failed');
            }
        }
        $extensions[] = $crypto;

        $process[] = self::row('PROCESS_EXECUTION', null, 'NOT_VERIFIED', 'process');

        $guard = $state['guard'] ?? 'NOT_VERIFIED';
        $admitted = $guard === 'VERIFIED';
        return [
            'platform' => $php,
            'extensions' => $extensions,
            'identity' => self::ownership($checks),
            'filesystem' => self::filesystem($paths, $checks),
            'process' => $process,
            'service' => [
                self::row('USER_SYSTEMD', null, 'NOT_VERIFIED', 'service'),
                self::row('SYSTEM_SYSTEMD', null, 'NOT_VERIFIED', 'service'),
                self::row('LINGER', null, 'NOT_VERIFIED', 'service'),
            ],
            'security' => [
                self::row('HTTP_GUARD', $guard, $admitted ? 'PASS' : ($guard === 'BLOCKED' ? 'BLOCKED' : 'NOT_VERIFIED'),
                    'guard_current', $admitted ? null : 'complete_guard'),
                self::row('ENGINE_ADMISSION', null, $admitted ? 'PASS' : 'BLOCKED',
                    $admitted ? 'guard_only' : 'admission', $admitted ? null : 'complete_guard'),
            ],
            'database' => self::database(),
        ];
    }

    private static function row(
        string $code,
        string|int|bool|null $value,
        string $status,
        string $detail,
        ?string $recommendation = null,
    ): array {
        return compact('code', 'value', 'status', 'detail', 'recommendation');
    }

    private static function functionRow(string $function, bool $required = false): array
    {
        $ini = function_exists('ini_get') ? ini_get('disable_functions') : false;
        $disabled = is_string($ini)
            && in_array($function, array_map('trim', explode(',', strtolower($ini))), true);
        $available = function_exists($function) && !$disabled;
        return self::row('FN_'.strtoupper($function), $function,
            $available ? 'PASS' : ($required ? 'BLOCKED' : 'WARNING'),
            $available ? 'function_available' : ($disabled ? 'function_disabled' : 'function_missing'),
            $required && !$available ? 'check_functions' : null);
    }

    private static function accountName(array|false $account): ?string
    {
        $name = $account['name'] ?? null;
        return is_string($name) && preg_match('/\A[^\x00-\x1f\x7f]{1,128}\z/D', $name) === 1 ? $name : null;
    }

    private static function ownership(array $checks): array
    {
        $posix = extension_loaded('posix');
        $uid = $posix && function_exists('posix_geteuid') ? posix_geteuid() : null;
        $gid = $posix && function_exists('posix_getegid') ? posix_getegid() : null;
        $user = $uid !== null && function_exists('posix_getpwuid') ? self::accountName(@posix_getpwuid($uid)) : null;
        $group = $gid !== null && function_exists('posix_getgrgid') ? self::accountName(@posix_getgrgid($gid)) : null;

        $rows = [
            self::row('PHP_EUID', $uid, $uid === 0 ? 'BLOCKED' : ($uid === null ? 'UNKNOWN' : 'PASS'),
                'effective_id', $uid === 0 ? 'check_owners' : null),
            self::row('PHP_EGID', $gid, $gid === null ? 'UNKNOWN' : 'PASS', 'effective_id'),
            self::row('PHP_USER', $user, $user === null ? 'UNKNOWN' : 'PASS', 'account'),
            self::row('PHP_GROUP', $group, $group === null ? 'UNKNOWN' : 'PASS', 'account'),
        ];
        foreach (['mybb_root', 'af_root', 'runtime_root'] as $key) {
            $path = $checks[$key];
            $status = match ($path['kind']) {
                'PRESENT' => 'PASS',
                'MISSING' => 'NOT_APPLICABLE',
                'UNSAFE' => 'BLOCKED',
                default => 'UNKNOWN',
            };
            $value = $path['uid'] === null ? null : 'UID '.$path['uid'].' / GID '.$path['gid'];
            $rows[] = self::row(strtoupper($key).'_OWNER', $value, $status, 'owner',
                $status === 'BLOCKED' ? 'check_paths' : null);
        }

        $expected = array_filter([$checks['mybb_root'], $checks['af_root'], $checks['runtime_root']],
            static fn (array $check): bool => $check['kind'] !== 'MISSING');
        $status = 'PASS';
        foreach ($expected as $path) {
            if ($uid === 0 || ($uid !== null && $path['uid'] !== null && $uid !== $path['uid'])
                || ($gid !== null && $path['gid'] !== null && $gid !== $path['gid'])) {
                $status = 'BLOCKED';
                break;
            }
            if ($uid === null || $gid === null || $path['uid'] === null || $path['gid'] === null) {
                $status = 'UNKNOWN';
            }
        }
        $rows[] = self::row('OWNER_MODEL', null, $status, 'owner_model', $status === 'PASS' ? null : 'check_owners');
        return $rows;
    }

    private static function filesystem(array $paths, array $checks): array
    {
        $rows = [];
        foreach ($paths as $key => $path) {
            $kind = $checks[$key]['kind'];
            $status = match ($kind) {
                'PRESENT' => 'PASS',
                'MISSING' => 'NOT_APPLICABLE',
                'UNSAFE' => 'BLOCKED',
                default => 'UNKNOWN',
            };
            $rows[] = self::row(strtoupper($key), $path, $status, 'path_'.strtolower($kind),
                in_array($status, ['BLOCKED', 'UNKNOWN'], true) ? 'check_paths' : null);
            if ($kind !== 'PRESENT') {
                continue;
            }
            $readable = function_exists('is_readable') ? @is_readable($path) : null;
            $writable = function_exists('is_writable') ? @is_writable($path) : null;
            $rows[] = self::row(strtoupper($key).'_READ', $readable, $readable === null ? 'UNKNOWN' : ($readable ? 'PASS' : 'BLOCKED'),
                'readable', $readable ? null : 'check_paths');
            $rows[] = self::row(strtoupper($key).'_WRITE', $writable, 'NOT_VERIFIED', 'writable');
        }
        $free = $checks['af_root']['kind'] === 'PRESENT' && function_exists('disk_free_space') ? @disk_free_space($paths['af_root']) : false;
        $rows[] = self::row('AF_DISK_FREE', $free === false ? null : number_format($free, 0, '.', ' '),
            $free === false ? 'UNKNOWN' : 'PASS', 'disk');
        $openBasedir = function_exists('ini_get') ? ini_get('open_basedir') : false;
        $restricted = is_string($openBasedir) ? $openBasedir !== '' : null;
        $rows[] = self::row('OPEN_BASEDIR', $restricted,
            $restricted === null ? 'UNKNOWN' : ($restricted ? 'WARNING' : 'PASS'), 'open_basedir');
        $rows[] = self::row('MOUNT_EXECUTION', null, 'NOT_VERIFIED', 'mount');
        $rows[] = self::row('SAFE_WRITE', null, 'NOT_VERIFIED', 'safe_write');
        return $rows;
    }

    private static function database(): array
    {
        global $db;

        $driver = $db->type ?? null;
        $type = match ($driver) {
            'mysqli', 'mysql' => 'MySQL / MariaDB',
            'pgsql' => 'PostgreSQL',
            'sqlite' => 'SQLite',
            default => null,
        };
        $info = null;
        $link = $db->read_link ?? null;
        if ($driver === 'mysqli' && $link instanceof mysqli && function_exists('mysqli_get_server_info')) {
            try {
                // Read connection handshake metadata. No query, connect, ping or reconnect.
                $info = @mysqli_get_server_info($link);
            } catch (Throwable) {
                // A closed or unavailable handle does not establish a connection.
            }
        }
        if (is_string($info) && stripos($info, 'MariaDB') !== false) {
            $type = 'MariaDB';
            $info = preg_replace('/\A5\.5\.5-/', '', $info);
        }
        $version = is_string($info) && preg_match('/\A[0-9]{1,4}(?:\.[0-9]{1,4}){1,3}/', $info, $matches)
            ? $matches[0] : null;
        return [
            self::row('DB_TYPE', $type, $type === null ? 'UNKNOWN' : 'PASS', 'db_type'),
            self::row('DB_DRIVER', $type === null ? null : $driver, $type === null ? 'UNKNOWN' : 'PASS', 'db_driver'),
            self::row('DB_VERSION', $version, $version === null ? 'UNKNOWN' : 'PASS', 'db_version'),
            self::row('DB_CONNECTION', is_string($info) ? true : null, is_string($info) ? 'PASS' : 'UNKNOWN', 'db_connection'),
        ];
    }
}
