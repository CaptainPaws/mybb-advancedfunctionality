<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/production_trust.php';
require_once __DIR__.'/release_manifest.php';
require_once __DIR__.'/production_renewal.php';

final class AF_AGE_ProductionPolicy
{
    public const LIMIT = 16384;
    private const INVALID = 'RELEASE_POLICY_INVALID';
    private const SPKI = '302a300506032b6570032100';

    public static function ready(): bool
    {
        return AF_AGE_ProductionTrust::POLICY_ROOT !== null;
    }

    private static function check(bool $condition, string $code = self::INVALID): void
    {
        AF_AGE_ReleaseManifest::require($condition, $code);
    }

    private static function decode(mixed $value, int $maximum): string
    {
        $bytes = is_string($value) ? base64_decode($value, true) : false;
        self::check(is_string($bytes) && strlen($bytes) <= $maximum && base64_encode($bytes) === $value);
        return $bytes;
    }

    private static function keyId(string $raw): string
    {
        return 'ed25519-'.hash('sha256', hex2bin(self::SPKI).$raw);
    }

    public static function verify(string $envelope, int $now): array
    {
        self::check(self::ready(), 'TRUST_REFRESH_NOT_READY');
        self::check(AF_AGE_ReleaseTrust::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
        $parsed = AF_AGE_ReleaseManifest::json($envelope, self::INVALID);
        if (property_exists($parsed, 'renewal')) {
            return AF_AGE_ProductionRenewal::verify($envelope, $now);
        }
        $data = AF_AGE_ReleaseManifest::fields($parsed,
            ['policy', 'root_signature', 'signature'], self::INVALID);
        $bytes = self::decode($data['policy'], 12000);
        $rootSignature = self::decode($data['root_signature'], 64);
        $signature = self::decode($data['signature'], 64);
        $policy = self::validateSource($bytes, $rootSignature, $now);
        self::check(strlen($signature) === 64
            && sodium_crypto_sign_verify_detached($signature, $bytes, $policy['delegate']), 'TRUST_REFRESH_SIGNATURE');
        unset($policy['delegate']);
        return $policy;
    }

    public static function validateSource(string $bytes, string $rootSignature, int $now): array
    {
        self::check(self::ready(), 'TRUST_REFRESH_NOT_READY');
        self::check(AF_AGE_ReleaseTrust::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
        $root = self::decode(AF_AGE_ProductionTrust::POLICY_ROOT, 32);
        self::check(strlen($bytes) <= 12000 && strlen($root) === 32 && strlen($rootSignature) === 64
            && sodium_crypto_sign_verify_detached($rootSignature, $bytes, $root), 'TRUST_REFRESH_SIGNATURE');
        $doc = AF_AGE_ReleaseManifest::fields(AF_AGE_ReleaseManifest::json($bytes, self::INVALID),
            ['schema', 'channel', 'revision', 'issued_at', 'expires_at', 'revocations_checked_at',
                'signer_key_id', 'signer_public_key_base64', 'release_key_ids', 'revoked_key_ids',
                'minimum_engine_version', 'manifest_version', 'protocol_versions'], self::INVALID);
        $delegate = self::decode($doc['signer_public_key_base64'], 32);
        self::check(strlen($delegate) === 32 && $delegate !== $root && $doc['signer_key_id'] === self::keyId($delegate), 'TRUST_REFRESH_SIGNATURE');
        $keys = array_keys(AF_AGE_ProductionTrust::KEYS);
        sort($keys, SORT_STRING);
        self::check($doc['schema'] === 1 && $doc['channel'] === 'production'
            && $doc['manifest_version'] === 1 && $doc['protocol_versions'] === [1]
            && is_int($doc['revision']) && $doc['revision'] > AF_AGE_ProductionTrust::REVISION
            && $doc['release_key_ids'] === $keys
            && !in_array(self::keyId($root), $keys, true) && !in_array(self::keyId($delegate), $keys, true)
            && AF_AGE_ReleaseManifest::engineVersion($doc['minimum_engine_version'])
            && is_array($doc['revoked_key_ids']) && array_is_list($doc['revoked_key_ids']));
        $revoked = [];
        foreach ($doc['revoked_key_ids'] as $id) {
            self::check(AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::KEY_ID) && !isset($revoked[$id]));
            $revoked[$id] = true;
        }
        $issued = AF_AGE_ReleaseManifest::time($doc['issued_at'], self::INVALID);
        $checked = AF_AGE_ReleaseManifest::time($doc['revocations_checked_at'], self::INVALID);
        $expires = AF_AGE_ReleaseManifest::time($doc['expires_at'], self::INVALID);
        self::check($checked <= $issued && $issued <= $now && $issued < $expires
            && $expires <= $checked + AF_AGE_ProductionTrust::INSTALLED_WINDOW);
        return ['revision' => $doc['revision'], 'start' => $checked, 'expires' => $expires,
            'digest' => hash('sha256', $bytes), 'minimum' => $doc['minimum_engine_version'], 'revoked' => $revoked,
            'signer' => $doc['signer_key_id'], 'root' => self::keyId($root), 'delegate' => $delegate];
    }

    public static function after(array $next, array $prior): void
    {
        if (isset($prior['authority_revision'])) {
            foreach (['authority', 'registry'] as $level) {
                self::check(isset($next[$level.'_revision']) && $next[$level.'_revision'] >= $prior[$level.'_revision']
                    && ($next[$level.'_revision'] > $prior[$level.'_revision']
                        || hash_equals($prior[$level.'_digest'], $next[$level.'_digest'])), 'RELEASE_POLICY_ROLLBACK');
            }
            self::check($next['registry_changed'] >= $prior['registry_changed']
                && !array_diff_key($prior['revoked_delegates'], $next['revoked_delegates']), 'RELEASE_POLICY_ROLLBACK');
        }
        self::check($next['revision'] >= $prior['revision'] && $next['start'] >= $prior['start']
            && AF_AGE_ReleaseManifest::compareVersions($next['minimum'], $prior['minimum']) >= 0
            && !array_diff_key($prior['revoked'], $next['revoked'])
            && ($next['revision'] > $prior['revision'] || hash_equals($prior['digest'], $next['digest'])),
            'RELEASE_POLICY_ROLLBACK');
    }

    public static function history(array $row): array
    {
        self::check(($row['version'] ?? null) === 1 && is_int($row['revision'] ?? null)
            && is_int($row['checked'] ?? null) && AF_AGE_ReleaseManifest::engineVersion($row['minimum'] ?? null)
            && is_array($row['revoked'] ?? null) && AF_AGE_ReleaseManifest::matches($row['sha256'] ?? null, '[0-9a-f]{64}'));
        return ['revision' => $row['revision'], 'start' => $row['checked'], 'minimum' => $row['minimum'],
            'revoked' => $row['revoked'], 'digest' => $row['sha256']] + self::levels($row);
    }

    public static function row(array $policy): array
    {
        return ['version' => 1, 'revision' => $policy['revision'], 'checked' => $policy['start'],
            'minimum' => $policy['minimum'], 'revoked' => $policy['revoked'], 'sha256' => $policy['digest']] + self::levels($policy);
    }
    private static function levels(array $record): array
    {
        $fields = ['authority_revision', 'authority_digest', 'registry_revision', 'registry_digest',
            'registry_changed', 'revoked_delegates'];
        $levels = array_intersect_key($record, array_flip($fields));
        if ($levels !== []) {
            self::check(count($levels) === count($fields) && is_int($levels['authority_revision'])
                && is_int($levels['registry_revision']) && is_int($levels['registry_changed'])
                && is_array($levels['revoked_delegates'])
                && AF_AGE_ReleaseManifest::matches($levels['authority_digest'], '[0-9a-f]{64}')
                && AF_AGE_ReleaseManifest::matches($levels['registry_digest'], '[0-9a-f]{64}'));
        }
        return $levels;
    }

}
