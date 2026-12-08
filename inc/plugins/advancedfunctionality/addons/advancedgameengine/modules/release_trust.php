<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_manifest.php';
require_once __DIR__.'/production_policy.php';
require_once __DIR__.'/release_payload.php';
require_once __DIR__.'/release_elf.php';
require_once __DIR__.'/guard_storage.php';
require_once __DIR__.'/security_evidence.php';

final class AF_AGE_ReleaseTrust
{
    private const ENVIRONMENT = 'AF_AGE_DEV_RELEASE_KEYRING';
    private const SPKI_PREFIX = '302a300506032b6570032100';

    public static function sodiumAvailable(): bool
    {
        static $available = null;
        if ($available !== null) {
            return $available;
        }
        // RFC 8032 §7.1, test 1. Verify the operation under the current SAPI.
        $key = hex2bin('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a');
        $signature = hex2bin('e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e06522490155'
            .'5fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b');
        try {
            return $available = function_exists('sodium_crypto_sign_verify_detached')
                && sodium_crypto_sign_verify_detached($signature, '', $key)
                && !sodium_crypto_sign_verify_detached($signature, "\0", $key)
                && !sodium_crypto_sign_verify_detached(($signature[0] ^ "\x01").substr($signature, 1), '', $key);
        } catch (Throwable) {
            return $available = false;
        }
    }

    public static function backendStatus(): string
    {
        if (!self::sodiumAvailable()) {
            return 'RELEASE_SODIUM_REQUIRED';
        }
        return 'RELEASE_NOT_CHECKED';
    }

    private static function configuredPolicy(): string|false
    {
        $policy = function_exists('getenv') ? getenv(self::ENVIRONMENT, true) : false;
        return $policy === '' ? false : $policy;
    }

    // Consumers pass bounded bytes. Verification authorizes no runtime operation.
    public static function verify(array $package, string $channel = 'production'): array
    {
        return self::verifyCandidate(function () use ($package): array {
            self::check(count($package) === 3 && is_string($package['manifest.json'] ?? null)
                && is_string($package['manifest.sig'] ?? null) && is_string($package['payload.tar.gz'] ?? null)
                && strlen($package['payload.tar.gz']) <= AF_AGE_ReleaseManifest::MAX_PAYLOAD, 'RELEASE_PACKAGE_INVALID');
            return [$package['manifest.json'], $package['manifest.sig'],
                static fn (array $manifest): string => AF_AGE_ReleasePayload::binary($package['payload.tar.gz'], $manifest)];
        }, $channel, false, true);
    }

    public static function verifyInstalled(string $manifest, string $signature, string $binary, bool $remember = true, string $channel = 'production', bool $installation = false): array
    {
        return self::verifyCandidate(static fn (): array => [$manifest, $signature, static function (array $document) use ($binary): string {
            $file = $document['files'][0];
            self::check(strlen($binary) === $file['size']
                && hash_equals($file['sha256'], hash('sha256', $binary)), 'RELEASE_BINARY_MISMATCH');
            return $binary;
        }], $channel, !$installation, $remember);
    }

    private static function verifyCandidate(callable $receive, string $channel, bool $installed, bool $remember): array
    {
        $signatureVerified = false;
        try {
            self::check(self::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
            $now = time();
            self::check(in_array($channel, ['dev', 'production'], true), 'RELEASE_CHANNEL_MISMATCH');
            $production = $channel === 'production';
            $policy = $production ? self::productionPolicy($now, $installed) : self::policy($now);
            self::checkPolicyHistory($policy, $production, $remember);
            [$bytes, $signature, $binaryFor] = $receive();
            self::check(strlen($signature) === 64, 'RELEASE_PACKAGE_INVALID');
            $manifest = AF_AGE_ReleaseManifest::parse($bytes, $channel);
            $keyId = $manifest['key_id'];
            self::check(!isset($policy['revoked'][$keyId]), 'RELEASE_KEY_REVOKED');
            $key = $policy['keys'][$keyId] ?? null;
            self::check($key !== null, 'RELEASE_KEY_UNKNOWN');
            $issued = AF_AGE_ReleaseManifest::time($manifest['issued_at']);
            self::check($issued <= $now && ($production || $now <= $issued + AF_AGE_ReleaseManifest::OFFLINE), 'RELEASE_ARTIFACT_STALE');
            self::check($key['start'] <= $issued && $now <= $key['end'], 'RELEASE_KEY_EXPIRED');
            self::check(AF_AGE_ReleaseManifest::compareVersions($manifest['engine_version'], $policy['minimum']) >= 0,
                'RELEASE_VERSION_TOO_OLD');
            self::check(sodium_crypto_sign_verify_detached($signature, $bytes, $key['raw']), 'RELEASE_SIGNATURE_INVALID');

            $signatureVerified = true;
            $binary = $binaryFor($manifest);
            AF_AGE_ReleaseElf::verify($binary, $manifest['abi']);
            $until = min($policy['end'], $key['end'], $production ? PHP_INT_MAX : $issued + AF_AGE_ReleaseManifest::OFFLINE);
            self::check(time() >= $now && time() <= $until, 'RELEASE_ARTIFACT_STALE');
            self::checkPolicyHistory($policy, $production, $remember);

            return ['status' => 'VERIFIED', 'code' => 'RELEASE_VERIFIED', 'manifest' => $manifest, 'binary' => $binary,
                'valid_until' => $until, 'policy_sha256' => $policy['digest'], 'installed_abi' => 'NOT_VERIFIED'];
        } catch (RuntimeException $error) {
            $code = $error->getMessage();
            return ['status' => 'BLOCKED', 'code' => in_array($code, self::ERRORS, true) ? $code : 'RELEASE_UNAVAILABLE',
                'signature_verified' => $signatureVerified];
        } catch (Throwable) {
            return ['status' => 'BLOCKED', 'code' => 'RELEASE_UNAVAILABLE'];
        }
    }

    public static function isErrorCode(string $code): bool
    {
        return $code === 'RELEASE_UNAVAILABLE' || in_array($code, self::ERRORS, true);
    }

    private const ERRORS = [
        'RELEASE_SODIUM_REQUIRED', 'RELEASE_ZLIB_REQUIRED', 'RELEASE_POLICY_MISSING', 'RELEASE_POLICY_INVALID',
        'RELEASE_POLICY_STALE', 'RELEASE_POLICY_ROLLBACK', 'RELEASE_KEY_REVOKED', 'RELEASE_KEY_UNKNOWN',
        'RELEASE_KEY_EXPIRED', 'RELEASE_ARTIFACT_STALE', 'TRUST_REFRESH_SIGNATURE', 'TRUST_REFRESH_NOT_READY', 'RELEASE_VERSION_TOO_OLD', 'RELEASE_SIGNATURE_INVALID',
        'RELEASE_PACKAGE_INVALID', 'RELEASE_MANIFEST_INVALID', 'RELEASE_CHANNEL_MISMATCH', 'RELEASE_INCOMPATIBLE', 'RELEASE_PAYLOAD_MISMATCH',
        'RELEASE_ARCHIVE_INVALID', 'RELEASE_BINARY_MISMATCH', 'RELEASE_ELF_INCOMPATIBLE', 'RELEASE_ACTIVE_FILES_MISSING',
    ];

    private static function policy(int $now): array
    {
        $bytes = self::configuredPolicy();
        self::check($bytes !== false, 'RELEASE_POLICY_MISSING');
        $invalid = 'RELEASE_POLICY_INVALID';
        $json = AF_AGE_ReleaseManifest::json($bytes, $invalid);
        $data = AF_AGE_ReleaseManifest::fields($json, ['keyring_version', 'channel', 'issued_at',
            'expires_at', 'minimum_engine_version', 'revoked_key_ids', 'keys'], $invalid);
        self::check($data['keyring_version'] === 1 && $data['channel'] === 'dev'
            && AF_AGE_ReleaseManifest::engineVersion($data['minimum_engine_version'])
            && is_array($data['revoked_key_ids']) && is_array($data['keys']), $invalid);
        $start = AF_AGE_ReleaseManifest::time($data['issued_at'], $invalid);
        $end = AF_AGE_ReleaseManifest::time($data['expires_at'], $invalid);
        self::check($start <= $now && $now <= $end && $end <= $start + AF_AGE_ReleaseManifest::OFFLINE, 'RELEASE_POLICY_STALE');

        $revoked = [];
        foreach ($data['revoked_key_ids'] as $id) {
            self::check(AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::KEY_ID) && !isset($revoked[$id]), $invalid);
            $revoked[$id] = true;
        }

        $keys = [];
        $hostingIssuer = AF_AGE_SecurityEvidence::issuer();
        foreach ($data['keys'] as $entry) {
            $key = AF_AGE_ReleaseManifest::fields($entry, ['key_id', 'public_key_base64', 'not_before', 'not_after'], $invalid);
            $id = $key['key_id'];
            self::check(AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::KEY_ID) && !isset($keys[$id])
                && !isset(AF_AGE_ProductionTrust::KEYS[$id]) && !in_array($id, AF_AGE_ProductionTrust::REVOKED, true)
                && is_string($key['public_key_base64']), $invalid);
            $raw = base64_decode($key['public_key_base64'], true);
            self::check(is_string($raw) && strlen($raw) === 32 && base64_encode($raw) === $key['public_key_base64']
                && $id === 'ed25519-'.hash('sha256', hex2bin(self::SPKI_PREFIX).$raw)
                && hash('sha256', $raw) !== $hostingIssuer, $invalid);
            $keyStart = AF_AGE_ReleaseManifest::time($key['not_before'], $invalid);
            $keyEnd = AF_AGE_ReleaseManifest::time($key['not_after'], $invalid);
            self::check($keyStart <= $keyEnd, $invalid);
            $keys[$id] = ['raw' => $raw, 'start' => $keyStart, 'end' => $keyEnd];
        }
        return ['start' => $start, 'end' => $end, 'digest' => hash('sha256', $bytes),
            'minimum' => $data['minimum_engine_version'], 'keys' => $keys, 'revoked' => $revoked];
    }

    public static function productionStatus(bool $installed = true): string
    {
        try {
            self::checkPolicyHistory(self::productionPolicy(time(), $installed), true, false);
            return 'RELEASE_PRODUCTION_POLICY_CURRENT';
        } catch (Throwable $error) {
            return self::isErrorCode($error->getMessage()) ? $error->getMessage() : 'RELEASE_UNAVAILABLE';
        }
    }

    public static function bundledProductionPolicy(): array
    {
        $invalid = 'RELEASE_POLICY_INVALID';
        $start = AF_AGE_ReleaseManifest::time(AF_AGE_ProductionTrust::REVOCATIONS_CHECKED_AT, $invalid);
        self::check(AF_AGE_ProductionTrust::REVISION > 0 && AF_AGE_ReleaseManifest::engineVersion(AF_AGE_ProductionTrust::MINIMUM), $invalid);
        $revoked = [];
        foreach (AF_AGE_ProductionTrust::REVOKED as $id) {
            self::check(AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::KEY_ID) && !isset($revoked[$id]), $invalid);
            $revoked[$id] = true;
        }
        $keys = [];
        foreach (AF_AGE_ProductionTrust::KEYS as $id => $entry) {
            $raw = base64_decode($entry['public_key_base64'], true);
            self::check(is_string($raw) && strlen($raw) === 32 && base64_encode($raw) === $entry['public_key_base64']
                && $id === 'ed25519-'.hash('sha256', hex2bin(self::SPKI_PREFIX).$raw)
                && hash('sha256', $raw) !== AF_AGE_SecurityEvidence::issuer(), $invalid);
            $keyStart = AF_AGE_ReleaseManifest::time($entry['not_before'], $invalid);
            $keyEnd = $entry['not_after'] === null ? PHP_INT_MAX : AF_AGE_ReleaseManifest::time($entry['not_after'], $invalid);
            self::check($keyStart <= $keyEnd, $invalid);
            $keys[$id] = ['raw' => $raw, 'start' => $keyStart, 'end' => $keyEnd];
        }
        self::check($keys !== [], $invalid);
        $digest = hash('sha256', serialize([AF_AGE_ProductionTrust::REVISION, $start, AF_AGE_ProductionTrust::MINIMUM,
            AF_AGE_ProductionTrust::INSTALL_WINDOW, AF_AGE_ProductionTrust::INSTALLED_WINDOW,
            AF_AGE_ProductionTrust::KEYS, AF_AGE_ProductionTrust::REVOKED]));
        return ['revision' => AF_AGE_ProductionTrust::REVISION, 'start' => $start,
            'digest' => $digest, 'minimum' => AF_AGE_ProductionTrust::MINIMUM, 'keys' => $keys, 'revoked' => $revoked];
    }

    public static function currentProductionPolicy(AF_AGE_GuardStorage $storage, int $now): array
    {
        $bundled = self::bundledProductionPolicy();
        $row = $storage->readProductionPolicy();
        if ($row === null) {
            return $bundled + ['source' => 'bundled', 'expires' => PHP_INT_MAX];
        }
        $prior = AF_AGE_ProductionPolicy::history($row);
        if (!array_key_exists('envelope', $row)) {
            AF_AGE_ProductionPolicy::after($bundled, $prior);
            return $bundled + ['source' => 'bundled', 'expires' => PHP_INT_MAX];
        }
        self::check(is_string($row['envelope']), 'RELEASE_POLICY_INVALID');
        $signed = AF_AGE_ProductionPolicy::verify($row['envelope'], $now);
        self::check(AF_AGE_ProductionPolicy::row($signed) === AF_AGE_ProductionPolicy::row($prior), 'RELEASE_POLICY_INVALID');
        AF_AGE_ProductionPolicy::after($signed, $bundled);
        return $signed + ['keys' => $bundled['keys'], 'source' => 'signed'];
    }

    private static function productionPolicy(int $now, bool $installed): array
    {
        $policy = self::currentProductionPolicy(new AF_AGE_GuardStorage(), $now);
        $policy['end'] = min($policy['expires'], $policy['start']
            + ($installed ? AF_AGE_ProductionTrust::INSTALLED_WINDOW : AF_AGE_ProductionTrust::INSTALL_WINDOW));
        self::check($policy['start'] <= $now && $now <= $policy['end'], 'RELEASE_POLICY_STALE');
        return $policy;
    }

    private static function checkPolicyHistory(array $policy, bool $production, bool $remember): void
    {
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function () use ($storage, $policy, $production, $remember): array {
            if ($production) {
                $row = $storage->readProductionPolicy();
                if ($row !== null) {
                    AF_AGE_ProductionPolicy::after($policy, AF_AGE_ProductionPolicy::history($row));
                }
                if ($remember && ($row['revision'] ?? null) !== $policy['revision']) {
                    $storage->initialize();
                    $storage->saveProductionPolicy(AF_AGE_ProductionPolicy::row($policy));
                }
                return [];
            }
            $prior = $storage->readReleasePolicy();
            if ($prior !== null) {
                self::check(($prior['version'] ?? null) === 1 && is_int($prior['issued'] ?? null)
                    && AF_AGE_ReleaseManifest::matches($prior['sha256'] ?? null, '[0-9a-f]{64}'), 'RELEASE_POLICY_INVALID');
                self::check($policy['start'] > $prior['issued']
                    || ($policy['start'] === $prior['issued'] && hash_equals($prior['sha256'], $policy['digest'])), 'RELEASE_POLICY_ROLLBACK');
                if ($policy['start'] === $prior['issued']) {
                    return [];
                }
            } elseif ($remember) {
                $storage->initialize();
            }
            if ($remember) {
                $storage->saveReleasePolicy(['version' => 1, 'issued' => $policy['start'], 'sha256' => $policy['digest']]);
            }
            return [];
        });
    }

    private static function check(bool $condition, string $code): void
    {
        AF_AGE_ReleaseManifest::require($condition, $code);
    }
}
