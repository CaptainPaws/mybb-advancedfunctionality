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
        $deadline = hrtime(true) + 20_000_000_000;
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

        $records = @dns_get_record(self::HOST.'.', DNS_A);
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
            $result = self::request($ip, $https, $remaining);
            if (!in_array($result['code'], ['TRUST_HTTP_CONNECT', 'TRUST_HTTP_TIMEOUT'], true)) {
                break;
            }
        }
        return $result;
    }

    private static function request(string $ip, array $https, int $remaining): array
    {
        $handle = curl_init(self::URL);
        if ($handle === false) {
            return ['code' => 'TRUST_HTTP_LIBCURL'];
        }
        $body = '';
        $headers = 0;
        $limit = null;
        if (!@curl_setopt_array($handle, $https + [
            CURLOPT_RESOLVE => [self::HOST.':443:'.$ip],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROXY => '',
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => min(5000, $remaining),
            CURLOPT_TIMEOUT_MS => $remaining,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Cache-Control: no-cache'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers, &$limit): int {
                $headers += strlen($line);
                if ($headers > 8192) {
                    $limit = 'TRUST_HTTP_HEADERS';
                    return 0;
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$limit): int {
                if (strlen($body) + strlen($chunk) > AF_AGE_ProductionPolicy::LIMIT) {
                    $limit = 'TRUST_HTTP_BODY';
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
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
            $http !== 0 && $http !== 200 => 'TRUST_HTTP_STATUS',
            $success && $http === 200 && $body !== '' => 'TRUST_REFRESH_OK',
            $success && $http === 200 => 'TRUST_HTTP_CONTENT',
            $errno === 28 => 'TRUST_HTTP_TIMEOUT',
            in_array($errno, [7, 18, 52, 55, 56], true) => 'TRUST_HTTP_CONNECT',
            !$success => 'TRUST_HTTP_TRANSFER',
            default => 'TRUST_HTTP_STATUS',
        };
        $result = compact('code', 'errno', 'http');
        if ($code === 'TRUST_REFRESH_OK') {
            $result['body'] = $body;
        }
        return $result;
    }
}
