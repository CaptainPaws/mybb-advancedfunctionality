<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_AdmissionPolicy
{
    public const VERSION = 1;
    public const PERSISTENT_VERSION = 1;
    public const PERSISTENT_SOURCE = 'persistent_configuration';
    public const LAYERS = ['apache', 'nginx', 'combined', 'other_verified'];

    public static function privateProfile(mixed $source): ?string
    {
        return match ($source) {
            'local_boundary' => 'PRIVATE_BOUNDARY',
            self::PERSISTENT_SOURCE => 'PERSISTENT_PRIVATE_BOUNDARY',
            'configuration' => 'ADMINISTRATOR_ATTESTATION',
            'hoster', 'signed_hosting' => 'HOSTING_ATTESTATION',
            default => null,
        };
    }

    public static function describe(array $state, array $candidate, ?array $placement): array
    {
        $private = ($candidate['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME;
        $proof = $private ? ($placement['protection'] ?? []) : ($state['record']['evidence'] ?? []);
        $source = is_string($proof['source'] ?? null) ? $proof['source'] : null;
        $profile = $private ? self::privateProfile($source) : ($proof !== [] ? 'HTTP_PROTECTION' : null);
        return $state + ['policy_version' => self::VERSION, 'evidence_profile' => $profile, 'evidence_source' => $source];
    }

    public static function recordChange(array &$record, string $event, ?string $source): void
    {
        $history = $record['admission_history'] ?? [];
        $previous = $record['protection'] ?? [];
        if ($history === [] && is_int($previous['verified'] ?? null) && self::privateProfile($previous['source'] ?? null) !== null) {
            $history[] = ['time' => $previous['verified'], 'event' => 'accepted', 'source' => $previous['source'],
                'profile' => self::privateProfile($previous['source'])];
        }
        $history[] = ['time' => time(), 'event' => $event, 'source' => $source, 'profile' => self::privateProfile($source)];
        $record['admission_history'] = array_slice($history, -5);
    }
}
