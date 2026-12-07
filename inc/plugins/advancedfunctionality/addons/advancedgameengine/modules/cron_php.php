<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_CronPhp
{
    private const PHP_NAME = '/\Aphp(?:-cli|[0-9]+(?:\.[0-9]+)?(?:-cli)?)?\z/D';

    public static function identity(string $path): ?array
    {
        if (strlen($path) > 1024 || !str_starts_with($path, '/') || preg_match('/[%\x00-\x1f\x7f]/', $path)
            || !preg_match(self::PHP_NAME, basename($path))) {
            return null;
        }
        clearstatcache(true);
        $canonical = @realpath($path);
        if ($canonical === false || strlen($canonical) > 1024 || preg_match('/[%\x00-\x1f\x7f]/', $canonical)
            || !preg_match(self::PHP_NAME, basename($canonical))) {
            return null;
        }

        $leaf = AF_AGE_RuntimePaths::stat($canonical);
        if (!$leaf || ($leaf['mode'] & 0170000) !== 0100000 || $leaf['uid'] !== 0
            || ($leaf['mode'] & 06022) !== 0 || !is_executable($canonical)) {
            return null;
        }
        $directory = dirname($canonical);
        for ($depth = 0; $depth < 32; ++$depth) {
            $stat = AF_AGE_RuntimePaths::stat($directory);
            if (!$stat || ($stat['mode'] & 0170000) !== 0040000 || $stat['uid'] !== 0 || ($stat['mode'] & 0022) !== 0) {
                return null;
            }
            if ($directory === '/') {
                return ['path' => $canonical, 'stat' => AF_AGE_RuntimePaths::identity($leaf)
                    + array_intersect_key($leaf, array_flip(['mtime', 'ctime', 'size']))];
            }
            $directory = dirname($directory);
        }
        return null;
    }

    public static function discover(?string $requested, ?string $observed, array $snapshot): array
    {
        if (!function_exists('proc_open') || !function_exists('proc_get_status')
            || !function_exists('proc_terminate') || !function_exists('proc_close')
            || !function_exists('stream_set_blocking') || !function_exists('hrtime') || !function_exists('usleep')) {
            throw new RuntimeException('AGE_CRON_PROBE_DISABLED');
        }

        $path = function_exists('getenv') ? getenv('PATH', true) : false;
        $directories = is_string($path) && strlen($path) <= 2048 ? array_slice(explode(PATH_SEPARATOR, $path), 0, 6) : [];
        $candidates = $requested === null ? [$observed, PHP_BINDIR.'/php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, PHP_BINDIR.'/php'] : [$requested];
        if ($requested === null) {
            foreach ($directories as $directory) {
                if (str_starts_with($directory, '/')) {
                    $candidates[] = rtrim($directory, '/').'/php';
                }
            }
        }
        $checked = [];
        $started = false;
        $launchDenied = false;
        foreach ($candidates as $candidate) {
            $identity = is_string($candidate) ? self::identity($candidate) : null;
            if ($identity === null || isset($checked[$identity['path']])) {
                continue;
            }
            if (count($checked) >= 4) {
                break;
            }
            $checked[$identity['path']] = true;
            if (@file_get_contents($identity['path'], false, null, 0, 4) !== "\x7fELF") {
                continue;
            }
            $result = self::probe($identity['path'], $snapshot);
            $started = $started || $result !== null;
            $launchDenied = $launchDenied || $result === null;
            if ($result === true && self::identity($candidate) === $identity) {
                return ['candidate' => $candidate, 'identity' => $identity, 'checked' => time()];
            }
        }
        throw new RuntimeException(match (true) {
            !$started && $launchDenied => 'AGE_CRON_PROBE_DISABLED',
            !$started => 'AGE_CRON_PHP_UNTRUSTED',
            default => 'AGE_CRON_PHP_UNCONFIRMED',
        });
    }

    private static function probe(string $path, array $snapshot): ?bool
    {
        // The subprocess receives no inherited environment, site data or user-supplied code.
        $code = <<<'CODE'
echo json_encode([
    PHP_SAPI, PHP_VERSION_ID,
    function_exists("posix_geteuid") ? posix_geteuid() : -1,
    function_exists("posix_getegid") ? posix_getegid() : -1,
    extension_loaded("mysqli"), extension_loaded("posix"),
    function_exists("curl_init") && function_exists("dns_get_record")
        && defined("CURLOPT_PROTOCOLS_STR") && defined("FILTER_FLAG_GLOBAL_RANGE"),
    function_exists("sodium_crypto_sign_verify_detached"),
    hash("sha256", (string) ini_get("open_basedir")),
]);
CODE;
        $process = @proc_open([$path, '-d', 'auto_prepend_file=', '-d', 'auto_append_file=', '-d', 'display_errors=0',
            '-d', 'log_errors=0', '-r', $code],
            [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $pipes, '/', []);
        if (!is_resource($process)) {
            return null;
        }

        $output = '';
        $exit = -1;
        $deadline = hrtime(true) + 1_000_000_000;
        try {
            if (!stream_set_blocking($pipes[1], false)) {
                return false;
            }
            do {
                $chunk = fread($pipes[1], 1025 - strlen($output));
                if ($chunk === false || strlen($output .= $chunk) > 1024) {
                    break;
                }
                $status = proc_get_status($process);
                if (!$status['running'] && feof($pipes[1])) {
                    $exit = $status['exitcode'];
                    break;
                }
                usleep(10_000);
            } while (hrtime(true) < $deadline);
        } finally {
            if ($exit < 0) {
                @proc_terminate($process, 9);
            }
            fclose($pipes[1]);
            proc_close($process);
        }

        $result = $exit === 0 ? json_decode($output, true, 4) : null;
        return is_array($result) && ($result[0] ?? null) === 'cli' && is_int($result[1] ?? null) && $result[1] >= 80500
            && ($result[2] ?? null) === $snapshot['context']['uid'] && ($result[3] ?? null) === $snapshot['context']['gid']
            && ($result[4] ?? null) === true && ($result[5] ?? null) === true
            && ($snapshot['profile'] !== AF_AGE_RuntimePaths::EMBEDDED_RUNTIME || ($result[6] ?? null) === true)
            && ($snapshot['issuer'] === null || ($result[7] ?? null) === true)
            && ($result[8] ?? null) === $snapshot['context']['restriction'];
    }
}
