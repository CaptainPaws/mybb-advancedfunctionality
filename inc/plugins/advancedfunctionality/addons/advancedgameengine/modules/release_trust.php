<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/release_manifest.php';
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
        return self::configuredPolicy() === false ? 'RELEASE_POLICY_MISSING' : 'RELEASE_NOT_CHECKED';
    }

    private static function configuredPolicy(): string|false
    {
        $policy = function_exists('getenv') ? getenv(self::ENVIRONMENT, true) : false;
        return $policy === '' ? false : $policy;
    }

    // Consumers pass bounded bytes. Verification authorizes no runtime operation.
    public static function verify(array $package): array
    {
        return self::verifyCandidate(function () use ($package): array {
            self::check(count($package) === 3 && is_string($package['manifest.json'] ?? null)
                && is_string($package['manifest.sig'] ?? null) && is_string($package['payload.tar.gz'] ?? null)
                && strlen($package['payload.tar.gz']) <= AF_AGE_ReleaseManifest::MAX_PAYLOAD, 'RELEASE_PACKAGE_INVALID');
            return [$package['manifest.json'], $package['manifest.sig'],
                static fn (array $manifest): string => AF_AGE_ReleasePayload::binary($package['payload.tar.gz'], $manifest)];
        });
    }

    public static function verifyInstalled(string $manifest, string $signature, string $binary, bool $remember = true): array
    {
        return self::verifyCandidate(static fn (): array => [$manifest, $signature, static function (array $document) use ($binary): string {
            $file = $document['files'][0];
            self::check(strlen($binary) === $file['size']
                && hash_equals($file['sha256'], hash('sha256', $binary)), 'RELEASE_BINARY_MISMATCH');
            return $binary;
        }], $remember);
    }

    private static function verifyCandidate(callable $receive, bool $remember = true): array
    {
        try {
            self::check(self::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
            $now = time();
            $policy = self::policy($now);
            self::checkPolicyHistory($policy, $remember);
            [$bytes, $signature, $binaryFor] = $receive();
            self::check(strlen($signature) === 64, 'RELEASE_PACKAGE_INVALID');
            $manifest = AF_AGE_ReleaseManifest::parse($bytes);
            $keyId = $manifest['key_id'];
            self::check(!isset($policy['revoked'][$keyId]), 'RELEASE_KEY_REVOKED');
            $key = $policy['keys'][$keyId] ?? null;
            self::check($key !== null, 'RELEASE_KEY_UNKNOWN');
            $issued = AF_AGE_ReleaseManifest::time($manifest['issued_at']);
            self::check($issued <= $now && $now <= $issued + AF_AGE_ReleaseManifest::OFFLINE, 'RELEASE_ARTIFACT_STALE');
            self::check($key['start'] <= $issued && $now <= $key['end'], 'RELEASE_KEY_EXPIRED');
            self::check(AF_AGE_ReleaseManifest::compareVersions($manifest['engine_version'], $policy['minimum']) >= 0,
                'RELEASE_VERSION_TOO_OLD');
            self::check(sodium_crypto_sign_verify_detached($signature, $bytes, $key['raw']), 'RELEASE_SIGNATURE_INVALID');

            $binary = $binaryFor($manifest);
            AF_AGE_ReleaseElf::verify($binary, $manifest['abi']);
            $until = min($policy['end'], $key['end'], $issued + AF_AGE_ReleaseManifest::OFFLINE);
            self::check(time() >= $now && time() <= $until, 'RELEASE_ARTIFACT_STALE');
            self::checkPolicyHistory($policy, $remember);

            return ['status' => 'VERIFIED', 'code' => 'RELEASE_VERIFIED', 'manifest' => $manifest, 'binary' => $binary,
                'valid_until' => $until, 'policy_sha256' => $policy['digest'], 'installed_abi' => 'NOT_VERIFIED'];
        } catch (RuntimeException $error) {
            $code = $error->getMessage();
            return ['status' => 'BLOCKED', 'code' => in_array($code, self::ERRORS, true) ? $code : 'RELEASE_UNAVAILABLE'];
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
        'RELEASE_KEY_EXPIRED', 'RELEASE_ARTIFACT_STALE', 'RELEASE_VERSION_TOO_OLD', 'RELEASE_SIGNATURE_INVALID',
        'RELEASE_PACKAGE_INVALID', 'RELEASE_MANIFEST_INVALID', 'RELEASE_INCOMPATIBLE', 'RELEASE_PAYLOAD_MISMATCH',
        'RELEASE_ARCHIVE_INVALID', 'RELEASE_BINARY_MISMATCH', 'RELEASE_ELF_INCOMPATIBLE',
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

    private static function checkPolicyHistory(array $policy, bool $remember): void
    {
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function () use ($storage, $policy, $remember): array {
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
