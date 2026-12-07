<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_EnvironmentRequirements
{
    // Required for the named operation only. OpenSSL is informational.
    public const COMPONENTS = [
        'php' => ['version', []],
        'sodium' => ['release', ['sodium_crypto_sign_verify_detached']],
        'openssl' => ['optional', ['openssl_verify']],
        'posix' => ['placement', ['posix_geteuid', 'posix_getegid', 'posix_getpwuid']],
        'mysqli' => ['database', ['mysqli_get_server_info']],
        'curl' => ['http', ['curl_init']],
        'zlib' => ['package', ['gzopen', 'inflate_init', 'inflate_add', 'inflate_get_status', 'inflate_get_read_len']],
        'json' => ['release', ['json_decode']],
        'hash' => ['release', ['hash_file', 'hash', 'hash_equals']],
        'process' => ['process', ['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close',
            'stream_select', 'stream_set_blocking', 'fread', 'fwrite', 'fclose', 'feof', 'hrtime', 'usleep', 'ignore_user_abort']],
        'files' => ['placement', ['fopen', 'lstat', 'realpath', 'rename']],
        'dns' => ['http', ['dns_get_record']],
    ];

    public static function component(string $code): ?string
    {
        if ($code === 'PHP_VERSION') {
            return 'php';
        }
        if ($code === 'ED25519_OPERATION') {
            return 'sodium';
        }
        foreach (self::COMPONENTS as $name => [, $functions]) {
            if ($code === 'EXT_'.strtoupper($name) || (str_starts_with($code, 'FN_')
                && in_array(strtolower(substr($code, 3)), $functions, true))) {
                return $name;
            }
        }
        return null;
    }

    public static function issues(array $groups, bool $installation): array
    {
        $issues = [];
        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                $component = self::component($row['code']);
                if ($component === null || !in_array($row['status'], ['WARNING', 'BLOCKED', 'ERROR'], true)) {
                    continue;
                }
                if ($row['code'] === 'ED25519_OPERATION' && $row['detail'] !== 'env_crypto_failed') {
                    continue; // The missing extension and function already explain unavailability.
                }
                if ($installation && !in_array(self::COMPONENTS[$component][0], ['release', 'process', 'placement', 'version'], true)) {
                    continue;
                }
                $issues[$component][] = $row;
            }
        }
        return $issues;
    }
}
