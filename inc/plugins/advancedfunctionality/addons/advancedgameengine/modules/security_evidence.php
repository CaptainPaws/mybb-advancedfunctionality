<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_SecurityEvidence
{
    private const KEY = 'AF_AGE_HOSTING_PUBLIC_KEY';
    private const STATEMENT = 'AF_AGE_HOSTING_ATTESTATION';
    private const DOMAIN = "AFE hosting attestation v1\n";

    public static function challenge(array $record, array $candidate): ?string
    {
        if (empty($candidate['prepared']) || $candidate['profile'] !== AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
            return null;
        }
        return hash('sha256', serialize([$record['instance'], $record['prepared'], $candidate['fingerprint']]));
    }

    private static function publicKey(): ?string
    {
        $encoded = function_exists('getenv') ? getenv(self::KEY, true) : false;
        $key = is_string($encoded) && strlen($encoded) === 44 ? base64_decode($encoded, true) : false;
        return is_string($key) && strlen($key) === 32 ? $key : null;
    }

    public static function issuer(): ?string
    {
        $key = self::publicKey();
        return $key === null ? null : hash('sha256', $key);
    }

    public static function localBoundary(array $record, array $candidate): array
    {
        // Only deployment-controlled process configuration is an authority;
        // server variables, HTTP headers and ACP input cannot populate it.
        $raw = function_exists('getenv') ? getenv('AF_AGE_PRIVATE_BOUNDARY', true) : false;
        if (!is_string($raw) || $raw === '') {
            return ['status' => 'UNKNOWN'];
        }
        if (strlen($raw) > 4096) {
            return ['status' => 'NOT_VERIFIED'];
        }
        $claim = json_decode($raw, true, 8);
        $fields = ['version', 'binding', 'scope', 'reference', 'issued', 'expires', 'layers', 'change_control'];
        if (!is_array($claim) || count($claim) !== count($fields) || array_diff($fields, array_keys($claim))
            || !in_array($claim['layers'], AF_AGE_AdmissionPolicy::LAYERS, true) || $claim['change_control'] !== 'confirmed'
            || !self::validClaim($claim, self::challenge($record, $candidate))) {
            return ['status' => 'NOT_VERIFIED'];
        }
        return ['status' => 'PASS', 'source' => 'local_boundary', 'reference' => $claim['reference'],
            'issued' => $claim['issued'], 'expires' => $claim['expires'], 'layers' => $claim['layers'],
            'digest' => hash('sha256', $raw)];
    }

    public static function hosting(array $record, array $candidate): array
    {
        $challenge = self::challenge($record, $candidate);
        $raw = function_exists('getenv') ? getenv(self::STATEMENT, true) : false;
        $key = self::publicKey();
        if ($challenge === null || $key === null || $raw === false || $raw === ''
            || !function_exists('sodium_crypto_sign_verify_detached')) {
            return ['status' => 'UNKNOWN'];
        }
        if (strlen($raw) > 4096 || substr_count($raw, '.') !== 1) {
            return ['status' => 'NOT_VERIFIED'];
        }
        [$encoded, $signature] = explode('.', $raw, 2);
        $payload = base64_decode($encoded, true);
        $signature = base64_decode($signature, true);
        if ($payload === false || $signature === false || strlen($signature) !== 64
            || !sodium_crypto_sign_verify_detached($signature, self::DOMAIN.$payload, $key)) {
            return ['status' => 'NOT_VERIFIED'];
        }

        $claim = json_decode($payload, true, 8);
        if (!self::validClaim($claim, $challenge)) {
            return ['status' => 'NOT_VERIFIED'];
        }
        return ['status' => 'PASS', 'source' => 'signed_hosting', 'issuer' => hash('sha256', $key),
            'reference' => $claim['reference'], 'issued' => $claim['issued'], 'expires' => $claim['expires']];
    }

    private static function validClaim(mixed $claim, ?string $challenge): bool
    {
        $now = time();
        return $challenge !== null && is_array($claim) && ($claim['version'] ?? null) === 1
            && ($claim['binding'] ?? null) === $challenge
            && is_array($claim['scope'] ?? null) && array_is_list($claim['scope'])
            && !array_diff(AF_AGE_RuntimeProtection::SCOPES, array_filter($claim['scope'], 'is_string'))
            && count($claim['scope']) === count(AF_AGE_RuntimeProtection::SCOPES)
            && is_string($claim['reference'] ?? null) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._#-]{0,79}\z/D', $claim['reference']) === 1
            && is_int($claim['issued'] ?? null) && is_int($claim['expires'] ?? null)
            && $claim['issued'] > 0 && $claim['issued'] <= $now && $claim['expires'] > $now
            && $claim['expires'] <= $claim['issued'] + AF_AGE_RuntimeProtection::EVIDENCE_TTL;
    }

    public static function inventory(array $state): array
    {
        $candidate = $state['candidate'];
        $context = $state['placement']['context'];
        $record = $state['record'] ?? [];
        $guard = $state['guard']['record'] ?? [];
        $profile = $candidate['profile'] ?? null;
        $private = $profile === AF_AGE_RuntimePaths::PRIVATE_RUNTIME;
        $probe = $record['results'][$profile] ?? [];
        $proof = $record['protection'] ?? [];
        $bound = !empty($candidate['prepared']);
        $freshWrite = AF_AGE_RuntimeProtection::probeValid($probe, $candidate);
        $initialWrite = !$private && $bound && is_int($record['prepared']['write_checked'] ?? null);
        $external = $private ? AF_AGE_RuntimeProtection::privateEvidenceCurrent($record, $candidate)
            : ($guard['instance'] ?? null) === ($context['instance'] ?? null)
                && AF_AGE_SecurityGuard::evidenceReusable($guard, $context['instance'] ?? '');
        $details = [
            'environment' => ['local_environment', !empty($context['af']), $context['document'] ?? null, null, time()],
            'directory' => ['filesystem_metadata', $bound, $candidate['canonical'] ?? null, null, time()],
            'write' => ['filesystem_probe', $freshWrite || $initialWrite, null,
                $freshWrite ? $probe['checked'] + AF_AGE_RuntimeProtection::TTL : null,
                $freshWrite ? $probe['checked'] : ($initialWrite ? $record['prepared']['write_checked'] : null)],
            'external' => [$private ? ($proof['source'] ?? 'external_attestation') : ($guard['evidence']['source'] ?? 'external_attestation'),
                $external, null, $external ? ($private ? ($proof['expires'] ?? null) : $guard['evidence_until']) : null,
                $private ? ($proof['verified'] ?? null) : ($guard['evidence_since'] ?? null)],
        ];
        if (!$private) {
            $details['http'] = ['http_observation', $state['guard']['status'] === 'VERIFIED', null, $guard['expires'] ?? null, $guard['maintenance_checked'] ?? $guard['verified'] ?? null];
        }

        $result = [];
        foreach ($details as $condition => [$source, $confirmed, $scope, $until, $obtained]) {
            $result[$condition] = ['source' => $source, 'condition' => $condition,
                'status' => $confirmed ? 'PASS' : 'NOT_VERIFIED', 'scope' => $scope, 'profile' => $profile,
                'instance' => $context['instance'] ?? null, 'path' => $candidate['canonical'] ?? null,
                'context' => $candidate['fingerprint'] ?? null, 'until' => $until, 'obtained' => $obtained,
                'limitation' => $condition === 'environment' || $condition === 'directory' ? 'LOCAL_ONLY' : 'BOUND_SCOPE'];
        }
        return $result;
    }
}
