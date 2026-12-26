<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/EpisodeRules.php';

final class AF_ACS_GameplayPolicy
{
    public const LEGACY = 'acs.gameplay.legacy.v1';
    public const R3 = 'acs.gameplay.r3.v1';
    public const FIELD = 'gameplay_policy_version';

    /** Missing means historical; an explicit null or unsupported value fails closed. */
    public static function version(array $data): string
    {
        if (!array_key_exists(self::FIELD, $data)) return self::LEGACY;
        $version = $data[self::FIELD];
        if (!in_array($version, [self::LEGACY, self::R3], true)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_UNKNOWN');
        }
        return $version;
    }

    public static function configuration(array $row): array
    {
        $config = json_decode($row['config_json'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($config)) throw new RuntimeException('ACS_GAMEPLAY_POLICY_UNKNOWN');
        return $config;
    }

    public static function executable(array $data): string
    {
        $version = self::version($data);
        if ($version !== self::LEGACY) throw new RuntimeException('ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE');
        return $version;
    }

    /** Server-only binding to the effective configuration and original state revision. */
    public static function pin(array $session, ?array $encounter = null): array
    {
        $version = self::executable(self::configuration($session));
        $config = $encounter === null ? [] : self::configuration($encounter);
        if ($encounter !== null && self::executable($config) !== $version) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
        return [
            self::FIELD => $version,
            'config_snapshot_id' => $encounter === null ? null : (string)$encounter['config_snapshot_id'],
            'session_version' => (string)$session['session_version'],
            'encounter_version' => $encounter === null ? null : (string)$encounter['encounter_version'],
        ] + (($rules = AF_ACS_EpisodeRules::fromConfiguration($config)) === null ? [] : [
            'rules_revision'=>$rules['revision'], 'session_id'=>(string)$encounter['session_id'], 'encounter_id'=>(string)$encounter['id'],
            'source_set_hash'=>hash('sha256', json_encode($rules['sources'], JSON_THROW_ON_ERROR)),
        ]);
    }

    public static function diagnostic(Throwable $error): ?string
    {
        return match ($error->getMessage()) {
            'ACS_GAMEPLAY_POLICY_UNKNOWN', 'ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE', 'ACS_GAMEPLAY_POLICY_CONFLICT', 'ACS_RULESET_CONFLICT', 'ACS_RULESET_SOURCE_UNAVAILABLE', 'ACS_RULESET_UNAVAILABLE' => $error->getMessage(),
            default => null,
        };
    }

    public static function assertPinned(array $stored, string $expected, ?string $configSnapshotId = null, ?string $rulesRevision = null): void
    {
        if (($stored['rules_revision'] ?? null) !== $rulesRevision) throw new RuntimeException('ACS_RULESET_CONFLICT');
        if (self::executable($stored) !== $expected
            || ($configSnapshotId !== null && isset($stored['config_snapshot_id']) && $stored['config_snapshot_id'] !== $configSnapshotId)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
    }
}
