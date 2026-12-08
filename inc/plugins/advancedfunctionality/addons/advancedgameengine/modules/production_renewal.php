<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_ProductionRenewal
{
    private const INVALID = 'RELEASE_POLICY_INVALID';

    private static function check(bool $condition, string $code = self::INVALID): void
    {
        AF_AGE_ReleaseManifest::require($condition, $code);
    }

    private static function document(string $bytes, array $fields): array
    {
        return AF_AGE_ReleaseManifest::fields(AF_AGE_ReleaseManifest::json($bytes, self::INVALID), $fields, self::INVALID);
    }

    private static function decode(mixed $value, int $max): string
    {
        $bytes = is_string($value) ? base64_decode($value, true) : false;
        self::check(is_string($bytes) && strlen($bytes) <= $max && base64_encode($bytes) === $value);
        return $bytes;
    }

    private static function keyId(string $raw): string
    {
        return 'ed25519-'.hash('sha256', hex2bin('302a300506032b6570032100').$raw);
    }

    private static function signCheck(string $bytes, string $signature, string $key): void
    {
        self::check(strlen($signature) === 64 && strlen($key) === 32
            && sodium_crypto_sign_verify_detached($signature, $bytes, $key), 'TRUST_REFRESH_SIGNATURE');
    }

    private static function ids(mixed $ids): array
    {
        self::check(is_array($ids) && array_is_list($ids));
        $result = [];
        foreach ($ids as $id) {
            self::check(AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::KEY_ID) && !isset($result[$id]));
            $result[$id] = true;
        }
        return $result;
    }

    public static function source(string $authorization, string $authSignature, string $registry, string $registrySignature, int $now): array
    {
        self::check(strlen($authorization) <= 4096 && strlen($registry) <= 4096);
        self::check(AF_AGE_ReleaseTrust::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
        $root = self::decode(AF_AGE_ProductionTrust::POLICY_ROOT, 32);
        self::signCheck($authorization, $authSignature, $root);
        self::signCheck($registry, $registrySignature, $root);
        $auth = self::document($authorization, ['kind', 'schema', 'channel', 'revision', 'issued_at', 'expires_at',
            'delegate_key_id', 'delegate_public_key_base64', 'release_key_ids', 'minimum_engine_version',
            'install_window', 'installed_window', 'manifest_version', 'protocol_versions']);
        $delegate = self::decode($auth['delegate_public_key_base64'], 32);
        $keys = array_keys(AF_AGE_ProductionTrust::KEYS);
        sort($keys, SORT_STRING);
        $issued = AF_AGE_ReleaseManifest::time($auth['issued_at']);
        $expires = AF_AGE_ReleaseManifest::time($auth['expires_at']);
        self::check($auth['kind'] === 'afe-root-authorization' && $auth['schema'] === 2
            && $auth['channel'] === 'production' && is_int($auth['revision']) && $auth['revision'] > 0
            && $issued <= $now && $issued < $expires
            && strlen($delegate) === 32 && $delegate !== $root && $auth['delegate_key_id'] === self::keyId($delegate)
            && ($auth['revision'] !== 1 || $auth['delegate_public_key_base64'] === AF_AGE_ProductionTrust::INITIAL_POLICY_DELEGATE)
            && !in_array(self::keyId($delegate), $keys, true) && !in_array(self::keyId($root), $keys, true)
            && $auth['release_key_ids'] === $keys && AF_AGE_ReleaseManifest::engineVersion($auth['minimum_engine_version'])
            && $auth['install_window'] === AF_AGE_ProductionTrust::INSTALL_WINDOW
            && $auth['installed_window'] === AF_AGE_ProductionTrust::INSTALLED_WINDOW
            && $auth['manifest_version'] === 1 && $auth['protocol_versions'] === [1]);

        $record = self::document($registry, ['kind', 'schema', 'channel', 'revision', 'changed_at', 'authorization_sha256',
            'revoked_key_ids', 'revoked_delegate_ids', 'minimum_engine_version']);
        $authHash = hash('sha256', $authorization);
        $changed = AF_AGE_ReleaseManifest::time($record['changed_at']);
        $revoked = self::ids($record['revoked_key_ids']);
        $revokedDelegates = self::ids($record['revoked_delegate_ids']);
        self::check($record['kind'] === 'afe-revocation-registry' && $record['schema'] === 2
            && $record['channel'] === 'production' && is_int($record['revision']) && $record['revision'] > 0
            && $record['authorization_sha256'] === $authHash && $changed >= $issued && $changed <= $now
            && !isset($revokedDelegates[$auth['delegate_key_id']])
            && AF_AGE_ReleaseManifest::engineVersion($record['minimum_engine_version'])
            && AF_AGE_ReleaseManifest::compareVersions($record['minimum_engine_version'], $auth['minimum_engine_version']) >= 0);
        return ['authority_revision' => $auth['revision'], 'authority_digest' => $authHash, 'authority_expires' => $expires,
            'registry_revision' => $record['revision'], 'registry_digest' => hash('sha256', $registry), 'registry_changed' => $changed,
            'revoked' => $revoked, 'revoked_delegates' => $revokedDelegates, 'minimum' => $record['minimum_engine_version'],
            'signer' => $auth['delegate_key_id'], 'delegate' => $delegate];
    }

    public static function verify(string $envelope, int $now): array
    {
        $data = self::document($envelope, ['authorization', 'authorization_signature', 'registry', 'registry_signature',
            'renewal', 'renewal_signature']);
        $policy = self::source(self::decode($data['authorization'], 4096), self::decode($data['authorization_signature'], 64),
            self::decode($data['registry'], 4096), self::decode($data['registry_signature'], 64), $now);
        $bytes = self::decode($data['renewal'], 2048);
        self::signCheck($bytes, self::decode($data['renewal_signature'], 64), $policy['delegate']);
        unset($policy['delegate']);
        $renewal = self::document($bytes, ['kind', 'schema', 'channel', 'revision', 'checked_at', 'expires_at',
            'authorization_revision', 'authorization_sha256', 'registry_revision', 'registry_sha256', 'signer_key_id', 'source_commit']);
        $checked = AF_AGE_ReleaseManifest::time($renewal['checked_at']);
        $expires = AF_AGE_ReleaseManifest::time($renewal['expires_at']);
        self::check($renewal['kind'] === 'afe-delegated-renewal' && $renewal['schema'] === 2 && $renewal['channel'] === 'production'
            && $renewal['revision'] === $checked && $policy['registry_changed'] <= $checked && $checked <= $now
            && $expires === min($policy['authority_expires'], $checked + AF_AGE_ProductionTrust::INSTALLED_WINDOW) && $expires > $checked
            && $renewal['authorization_revision'] === $policy['authority_revision']
            && $renewal['authorization_sha256'] === $policy['authority_digest']
            && $renewal['registry_revision'] === $policy['registry_revision']
            && $renewal['registry_sha256'] === $policy['registry_digest']
            && $renewal['signer_key_id'] === $policy['signer']
            && AF_AGE_ReleaseManifest::matches($renewal['source_commit'], '[0-9a-f]{40}'));
        return $policy + ['revision' => $checked, 'start' => $checked, 'expires' => $expires, 'digest' => hash('sha256', $bytes)];
    }
}
