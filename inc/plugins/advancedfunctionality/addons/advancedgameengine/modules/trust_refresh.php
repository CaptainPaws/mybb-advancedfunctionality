<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_trust.php';
require_once __DIR__.'/trust_http.php';

final class AF_AGE_TrustRefresh
{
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
            unset($attempt['http'], $attempt['errno'], $attempt['component']);
            $storage->saveTrustRefresh($attempt);
            $network = null;
            try {
                if ($offline === null) {
                    $network = AF_AGE_TrustHttp::fetch();
                    $attempt += array_intersect_key($network, array_flip(['http', 'errno', 'component']));
                }
                if ($network !== null && $network['code'] !== 'TRUST_REFRESH_OK') {
                    throw new RuntimeException($network['code']);
                }
                $envelope = $offline ?? $network['body'];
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
                    ], true) ? $error->getMessage() : 'RELEASE_UNAVAILABLE';
                if ($network !== null) {
                    if ($network['code'] !== 'TRUST_REFRESH_OK') {
                        $code = $network['code'];
                    } elseif ($code === 'RELEASE_POLICY_INVALID') {
                        $code = 'TRUST_HTTP_CONTENT';
                    }
                }
            }
            $attempt['code'] = $code;
            $storage->saveTrustRefresh($attempt);
            return ['code' => $code];
        })['code'];
    }
}
