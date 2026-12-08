<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_trust.php';

final class AF_AGE_TrustRefresh
{
    private const HOST = 'raw.githubusercontent.com';
    private const URL = 'https://raw.githubusercontent.com/CaptainPaws/mybb-advancedfunctionality/afe-trust-metadata/production-policy.json';
    private const INTERVAL = 86400;
    private const RETRY = 21600;

    public static function update(AF_AGE_GuardStorage $storage, bool $manual = false, ?string $offline = null): string
    {
        if (!AF_AGE_ProductionPolicy::ready()) {
            return 'TRUST_REFRESH_NOT_READY';
        }
        return $storage->locked(static function () use ($storage, $manual, $offline): array {
            $now = time();
            $attempt = $storage->readTrustRefresh() ?? [];
            if ($offline === null && (!$manual && ($attempt['next'] ?? 0) > $now
                || $manual && ($attempt['last'] ?? 0) > $now - 60)) {
                return ['code' => 'TRUST_REFRESH_WAIT'];
            }

            $storage->initialize();
            $attempt['last'] = $now;
            $attempt['next'] = $now + self::RETRY;
            $attempt['code'] = 'TRUST_REFRESH_INTERRUPTED';
            $storage->saveTrustRefresh($attempt);
            try {
                $envelope = $offline ?? self::fetch();
                $policy = AF_AGE_ProductionPolicy::verify($envelope, time());
                AF_AGE_ReleaseManifest::require(time() <= $policy['expires'], 'RELEASE_POLICY_STALE');
                AF_AGE_ProductionPolicy::after($policy, AF_AGE_ReleaseTrust::bundledProductionPolicy());
                $prior = $storage->readProductionPolicy();
                if ($prior !== null) {
                    AF_AGE_ProductionPolicy::after($policy, AF_AGE_ProductionPolicy::history($prior));
                }
                // History and the signed payload share one atomic database row.
                $storage->saveProductionPolicy(AF_AGE_ProductionPolicy::row($policy) + ['envelope' => $envelope]);
                $attempt['success'] = time();
                $attempt['next'] = time() + self::INTERVAL;
                $code = 'TRUST_REFRESH_OK';
            } catch (Throwable $error) {
                $code = in_array($error->getMessage(), ['RELEASE_POLICY_INVALID', 'RELEASE_POLICY_STALE',
                    'RELEASE_POLICY_ROLLBACK', 'RELEASE_SODIUM_REQUIRED', 'TRUST_REFRESH_SIGNATURE',
                    'TRUST_REFRESH_NETWORK'], true) ? $error->getMessage() : 'RELEASE_UNAVAILABLE';
            }
            $attempt['code'] = $code;
            $storage->saveTrustRefresh($attempt);
            return ['code' => $code];
        })['code'];
    }

    private static function fetch(): string
    {
        $error = 'TRUST_REFRESH_NETWORK';
        AF_AGE_ReleaseManifest::require(function_exists('curl_init') && function_exists('dns_get_record')
            && defined('FILTER_FLAG_GLOBAL_RANGE') && defined('CURLOPT_PROTOCOLS_STR'), $error);
        $records = @dns_get_record(self::HOST.'.', DNS_A);
        AF_AGE_ReleaseManifest::require(is_array($records) && count($records) <= 16, $error);
        $addresses = array_column($records, 'ip');
        AF_AGE_ReleaseManifest::require($addresses !== [], $error);
        foreach ($addresses as $ip) {
            AF_AGE_ReleaseManifest::require(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false, $error);
        }
        $handle = curl_init(self::URL);
        AF_AGE_ReleaseManifest::require($handle !== false, $error);
        $body = '';
        $headers = 0;
        AF_AGE_ReleaseManifest::require(curl_setopt_array($handle, [
            CURLOPT_RESOLVE => [self::HOST.':443:'.$addresses[0]],
            CURLOPT_PROTOCOLS_STR => 'HTTPS',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROXY => '',
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => 1800,
            CURLOPT_TIMEOUT_MS => 4500,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Cache-Control: no-cache'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $headers += strlen($line);
                return $headers <= 8192 ? strlen($line) : 0;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > AF_AGE_ProductionPolicy::LIMIT) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]) && curl_exec($handle) === true && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200, $error);
        return $body;
    }
}
