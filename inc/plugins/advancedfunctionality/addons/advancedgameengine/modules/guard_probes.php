<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_GuardProbes
{
    private const BODY_LIMIT = 4096;

    public static function targets(array $route, string $id): array
    {
        $names = AF_AGE_GuardMarkers::paths($id);
        $runtime = $route['protected'];
        return [
            'control' => $route['control'].$names['control'],
            'root' => $runtime,
            'slash' => $runtime.'/',
            'flat' => $runtime.$names['flat'],
            'json' => $runtime.$names['json'],
            'binary' => $runtime.$names['binary'],
        ];
    }

    private static function globalIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }
        $binary = inet_pton($ip);
        // Only conventional global IPv6 unicast. Exclude IPv4-mapped, NAT64,
        // Teredo and 6to4 addresses rather than relying on textual prefixes.
        if ($binary === false) {
            return false;
        }
        if (strlen($binary) === 4) {
            $first = ord($binary[0]);
            $second = ord($binary[1]);
            return $first > 0 && $first < 224 && !in_array($first, [10, 127], true)
                && !($first === 100 && $second >= 64 && $second <= 127)
                && !($first === 169 && $second === 254)
                && !($first === 172 && $second >= 16 && $second <= 31)
                && !($first === 192 && $second === 168);
        }
        return (
            (ord($binary[0]) & 0xe0) === 0x20
            && substr($binary, 0, 2) !== "\x20\x02"
            && substr($binary, 0, 4) !== "\x20\x01\x00\x00"
        );
    }

    public static function run(array $route, string $primary, string $id): array
    {
        // Only the primary site from MyBB configuration can reach this transport.
        if ($route['control'] !== $primary || $route['protected'] !== $primary.AF_AGE_SecurityGuard::RUNTIME_URL
            || $route['role'] !== 'primary' || !str_starts_with($primary, 'https://')) {
            return ['error' => 'PROBE_DESTINATION'];
        }
        if (!extension_loaded('curl') || !function_exists('curl_init')
            || !function_exists('dns_get_record') || !defined('FILTER_FLAG_GLOBAL_RANGE')
            || !defined('CURLOPT_PROTOCOLS_STR')) {
            return ['error' => 'PROBE_UNAVAILABLE'];
        }

        $host = parse_url($primary, PHP_URL_HOST);
        if (!is_string($host) || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}\z/D', $host) !== 1) {
            return ['error' => 'PROBE_DESTINATION'];
        }
        $records = @dns_get_record($host.'.', DNS_A | DNS_AAAA);
        if (!is_array($records) || count($records) > 32) {
            return ['error' => 'PROBE_DNS'];
        }
        $addresses = [];
        foreach ($records as $answer) {
            $ip = $answer['ip'] ?? $answer['ipv6'] ?? null;
            if ($ip === null) {
                continue;
            }
            if (!self::globalIp($ip)) {
                return ['error' => 'PROBE_DESTINATION'];
            }
            $addresses[$ip] = true;
        }
        $results = [];
        if (!$addresses) {
            return ['error' => 'PROBE_DNS'];
        }

        // One verification request set, one explicitly pinned public destination,
        // fresh handles with no proxy, cookie, credential or redirect inheritance.
        $ip = array_key_first($addresses);
        $port = parse_url($primary, PHP_URL_PORT) ?? 443;
        if ($port !== 443) {
            return ['error' => 'PROBE_DESTINATION'];
        }
        foreach (self::targets($route, $id) as $key => $url) {
            $results[$key] = self::fetch($url.'?afe_guard='.$id, $host, $ip, $key, $id);
        }
        return $results;
    }

    private static function fetch(string $url, string $host, string $ip, string $key, string $id): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            return ['status' => 'PROBE_UNAVAILABLE', 'http' => 0];
        }
        $body = '';
        $bytes = 0;
        $headerBytes = 0;
        $cached = false;
        $oversize = false;
        $pin = str_contains($ip, ':') ? '['.$ip.']' : $ip;
        $options = [
            CURLOPT_RESOLVE => [$host.':443:'.$pin],
            CURLOPT_PROTOCOLS_STR => 'HTTPS',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROXY => '',
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => 1200,
            CURLOPT_TIMEOUT_MS => 2400,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ['Cache-Control: no-cache, no-store', 'Pragma: no-cache'],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headerBytes, &$cached, &$oversize): int {
                $headerBytes += strlen($line);
                if ($headerBytes > 8192) {
                    $oversize = true;
                    return 0;
                }
                if (preg_match('/\A(?:age:\s*[1-9]|(?:x-cache|cf-cache-status):[^\r\n]*\bHIT\b)/i', $line)) {
                    $cached = true;
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes, &$body, &$oversize): int {
                $bytes += strlen($chunk);
                if ($bytes > self::BODY_LIMIT) {
                    $oversize = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        try {
            if (!curl_setopt_array($handle, $options)) {
                return ['status' => 'PROBE_UNAVAILABLE', 'http' => 0];
            }
            $ok = curl_exec($handle);
            $http = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $actual = curl_getinfo($handle, CURLINFO_PRIMARY_IP);
            $error = curl_errno($handle);
        } finally {
            unset($handle);
        }

        $status = match (true) {
            $actual !== '' && (!self::globalIp($actual) || inet_pton($actual) !== inet_pton($ip)) => 'PROBE_DESTINATION',
            $key !== 'control' && str_contains($body, 'AFE-GUARD-'.$id.'-') => 'MARKER_EXPOSED',
            $key !== 'control' && preg_match('~<title>\s*Index of|<h1>\s*Index of~i', $body) === 1 => 'LISTING_EXPOSED',
            $key !== 'control' && $http >= 200 && $http < 300 => 'CONTENT_EXPOSED',
            $cached => 'CACHE_UNCONFIRMED',
            $oversize => 'RESPONSE_LIMIT',
            $error === 28 => 'PROBE_TIMEOUT',
            in_array($error, [35, 51, 58, 59, 60, 77, 83, 90, 91], true) => 'PROBE_TLS',
            $ok === false => 'NO_RESPONSE',
            $http >= 300 && $http < 400 => 'REDIRECT_UNCONFIRMED',
            $key === 'control' => $http === 200 && $body === AF_AGE_GuardMarkers::bytes($id, 'control')
                ? 'CONTROL_MATCH' : 'WRONG_VHOST',
            in_array($http, [403, 404], true) => 'DENIAL_OBSERVED',
            default => 'UNEXPECTED_RESPONSE',
        };
        return ['status' => $status, 'http' => $http];
    }

    public static function confirms(array $results): bool
    {
        if (($results['control']['status'] ?? null) !== 'CONTROL_MATCH') {
            return false;
        }
        foreach (['root', 'slash', 'flat', 'json', 'binary'] as $key) {
            if (($results[$key]['status'] ?? null) !== 'DENIAL_OBSERVED') {
                return false;
            }
        }
        return true;
    }
}
