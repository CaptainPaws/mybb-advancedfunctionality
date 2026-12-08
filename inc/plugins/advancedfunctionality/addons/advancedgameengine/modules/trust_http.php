<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_TrustHttp
{
    private const HOST = 'raw.githubusercontent.com';
    private const URL = 'https://raw.githubusercontent.com/CaptainPaws/mybb-advancedfunctionality/afe-trust-metadata/production-policy.json';

    public static function fetch(): array
    {
        return self::requestUrl(self::URL, self::HOST, hrtime(true) + 20_000_000_000,
            AF_AGE_ProductionPolicy::LIMIT);
    }

    // Internal transport. Only the fixed-source adapters may supply a URL.
    public static function requestUrl(string $url, string $host, int $deadline, int $maximum, $sink = null,
        bool $redirect = false, ?int &$bodyBudget = null): array
    {
        if (!in_array($host, ['raw.githubusercontent.com', 'api.github.com', 'github.com',
            'release-assets.githubusercontent.com', 'objects.githubusercontent.com'], true)
            || !str_starts_with($url, 'https://'.$host.'/') || preg_match('/[\x00-\x20\x7f\\\\#]/', $url)) {
            return ['code' => 'TRUST_HTTP_DNS_SECURITY'];
        }
        $configuration = self::configuration();
        if (!isset($configuration['options'])) {
            return $configuration;
        }
        $https = $configuration['options'];
        $records = @dns_get_record($host.'.', DNS_A);
        if (hrtime(true) >= $deadline) {
            return ['code' => 'TRUST_HTTP_TIMEOUT'];
        }
        if (!is_array($records)) {
            return ['code' => 'TRUST_HTTP_DNS'];
        }
        if (count($records) > 16) {
            return ['code' => 'TRUST_HTTP_DNS_SECURITY'];
        }
        $addresses = [];
        foreach ($records as $record) {
            if (($record['type'] ?? null) !== 'A') {
                continue;
            }
            $ip = $record['ip'] ?? null;
            if (!is_string($ip)
                || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false
                || (int)explode('.', $ip, 2)[0] >= 224) {
                return ['code' => 'TRUST_HTTP_DNS_SECURITY'];
            }
            $addresses[$ip] = true;
        }
        if ($addresses === []) {
            return ['code' => 'TRUST_HTTP_NO_ADDRESS'];
        }

        $result = ['code' => 'TRUST_HTTP_TIMEOUT'];
        foreach (array_keys($addresses) as $ip) {
            $remaining = (int)floor(($deadline - hrtime(true)) / 1_000_000);
            if ($remaining < 1) {
                $result['code'] = 'TRUST_HTTP_TIMEOUT';
                break;
            }
            if ($sink !== null && (!ftruncate($sink, 0) || !rewind($sink))) {
                return ['code' => 'INSTALL_IO'];
            }
            $result = self::request($url, $host, $ip, $https, $remaining, $maximum, $sink, $redirect, $bodyBudget);
            if (!in_array($result['code'], ['TRUST_HTTP_CONNECT', 'TRUST_HTTP_TIMEOUT'], true)) {
                break;
            }
        }
        return $result;
    }

    public static function configuration(): array
    {
        if (!extension_loaded('curl')) {
            return ['code' => 'TRUST_HTTP_CURL_MISSING'];
        }
        foreach (['curl_init', 'curl_setopt_array', 'curl_exec', 'curl_errno', 'curl_getinfo', 'curl_version'] as $function) {
            if (!function_exists($function)) {
                return ['code' => 'TRUST_HTTP_FUNCTION', 'component' => $function];
            }
        }
        foreach (['dns_get_record', 'filter_var'] as $function) {
            if (!function_exists($function)) {
                return ['code' => 'TRUST_HTTP_FUNCTION', 'component' => $function];
            }
        }
        foreach (['FILTER_FLAG_GLOBAL_RANGE', 'DNS_A', 'CURLOPT_RESOLVE'] as $constant) {
            if (!defined($constant)) {
                return ['code' => 'TRUST_HTTP_CONSTANT', 'component' => $constant];
            }
        }

        $version = curl_version();
        if (!in_array('https', $version['protocols'] ?? [], true)) {
            return ['code' => 'TRUST_HTTP_LIBCURL'];
        }
        if (defined('CURLOPT_PROTOCOLS_STR') && ($version['version_number'] ?? 0) >= 0x075500) {
            $https = [CURLOPT_PROTOCOLS_STR => 'HTTPS'];
        } elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $https = [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS];
        } else {
            return ['code' => defined('CURLOPT_PROTOCOLS_STR') ? 'TRUST_HTTP_LIBCURL' : 'TRUST_HTTP_CONSTANT',
                'component' => 'CURLOPT_PROTOCOLS_STR / CURLOPT_PROTOCOLS + CURLPROTO_HTTPS'];
        }

        return ['options' => $https];
    }

    private static function request(string $url, string $host, string $ip, array $https, int $remaining,
        int $maximum, $sink, bool $redirect, ?int &$bodyBudget): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            return ['code' => 'TRUST_HTTP_LIBCURL'];
        }
        $body = '';
        $headers = 0;
        $size = 0;
        $status = 0;
        $location = null;
        $limit = null;
        if (!@curl_setopt_array($handle, $https + [
            CURLOPT_RESOLVE => [$host.':443:'.$ip],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROXY => '',
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => min(5000, $remaining),
            CURLOPT_TIMEOUT_MS => $remaining,
            CURLOPT_HTTPHEADER => ['User-Agent: AdvancedGameEngine', 'Cache-Control: no-cache',
                $sink === null ? 'Accept: application/json' : 'Accept: application/octet-stream'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers, &$limit, &$location, &$status, &$rateLimited, $redirect): int {
                $headers += strlen($line);
                if ($headers > 8192) {
                    $limit = 'TRUST_HTTP_HEADERS';
                    return 0;
                }
                if (preg_match('/\AHTTP\/\S+ ([0-9]{3})/', $line, $parts)) {
                    $status = (int)$parts[1];
                    $location = null;
                } elseif (preg_match('/\Ax-ratelimit-remaining:\s*0\s*\z/i', $line)) {
                    $rateLimited = true;
                } elseif ($redirect && stripos($line, 'Location:') === 0) {
                    if ($location !== null) {
                        $limit = 'TRUST_HTTP_STATUS';
                        return 0;
                    }
                    $location = trim(substr($line, 9));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$limit, &$size, &$status, &$bodyBudget, $maximum, $sink): int {
                $length = strlen($chunk);
                $size += $length;
                if ($bodyBudget !== null) {
                    $bodyBudget -= $length;
                }
                if (($bodyBudget !== null && $bodyBudget < 0) || $size > ($status === 200 ? $maximum : 8192)) {
                    $limit = 'TRUST_HTTP_BODY';
                    return 0;
                }
                if ($status === 200) {
                    if ($sink === null) {
                        $body .= $chunk;
                    } elseif (fwrite($sink, $chunk) !== $length) {
                        $limit = 'INSTALL_IO';
                        return 0;
                    }
                }
                return $length;
            },
        ])) {
            return ['code' => 'TRUST_HTTP_LIBCURL', 'errno' => curl_errno($handle)];
        }

        $success = curl_exec($handle) === true;
        $errno = curl_errno($handle);
        $http = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        // libcurl stable CURLcode values. TLS and HTTP failures are terminal.
        $code = $limit ?? match (true) {
            in_array($errno, [35, 51, 58, 59, 60, 66, 77, 82, 83, 90, 91, 98], true) => 'TRUST_HTTP_TLS',
            $http === 403 => 'TRUST_HTTP_403',
            $http === 404 => 'TRUST_HTTP_404',
            $http === 429 => 'INSTALL_RATE_LIMIT',
            $redirect && $success && in_array($http, [301, 302, 303, 307, 308], true) && $location !== null => 'INSTALL_REDIRECT',
            $http !== 0 && $http !== 200 => 'TRUST_HTTP_STATUS',
            $success && $http === 200 && $size > 0 => 'TRUST_REFRESH_OK',
            $success && $http === 200 => 'TRUST_HTTP_CONTENT',
            $errno === 28 => 'TRUST_HTTP_TIMEOUT',
            in_array($errno, [7, 18, 52, 55, 56], true) => 'TRUST_HTTP_CONNECT',
            !$success => 'TRUST_HTTP_TRANSFER',
            default => 'TRUST_HTTP_STATUS',
        };
        $result = compact('code', 'errno', 'http') + ['rate_limited' => $rateLimited];
        if ($code === 'INSTALL_REDIRECT') {
            $result['location'] = $location;
        }
        if ($code === 'TRUST_REFRESH_OK') {
            $result['body'] = $body;
            $result['size'] = $size;
        }
        return $result;
    }
}
