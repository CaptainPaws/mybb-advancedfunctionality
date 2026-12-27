<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/EpisodeRules.php';

final class AF_ACS_GameplayPolicy
{
    public const LEGACY = 'acs.gameplay.legacy.v1';
    public const R3 = 'acs.gameplay.r3.v1';
    public const FIELD = 'gameplay_policy_version';
    public const RUNTIME_FIELD = 'gameplay_runtime';
    public const CLASSIC_PETS = 'acs.gameplay.r3.classic-pets.v1';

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

    public static function classicPetsAvailable(): bool
    {
        require_once __DIR__.'/../Bootstrap/PublicationTestGate.php';
        return AF_ACS_PublicationTestGate::allowed();
    }

    public static function executable(array $data, bool $classicPets = false): string
    {
        $version = self::version($data);
        $runtime = $data[self::RUNTIME_FIELD] ?? null;
        if ($version === self::LEGACY && !array_key_exists(self::RUNTIME_FIELD,$data)) return $version;
        if (!$classicPets || $version !== self::R3 || $runtime !== self::CLASSIC_PETS || !self::classicPetsAvailable()) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE');
        }
        return $version;
    }

    /** Server-only binding to the effective configuration and original state revision. */
    public static function pin(array $session, ?array $encounter = null, bool $classicPets = false): array
    {
        $sessionConfig = self::configuration($session);
        $version = self::executable($sessionConfig, $classicPets);
        $config = $encounter === null ? [] : self::configuration($encounter);
        $runtime = $sessionConfig[self::RUNTIME_FIELD] ?? null;
        if ($encounter !== null && (self::executable($config, $classicPets) !== $version
            || ($config[self::RUNTIME_FIELD] ?? null) !== $runtime)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
        return [
            self::FIELD => $version,
            'config_snapshot_id' => $encounter === null ? null : (string)$encounter['config_snapshot_id'],
            'session_version' => (string)$session['session_version'],
            'encounter_version' => $encounter === null ? null : (string)$encounter['encounter_version'],
        ] + ($runtime === null ? [] : [self::RUNTIME_FIELD=>$runtime])
          + (($rules = AF_ACS_EpisodeRules::fromConfiguration($config)) === null ? [] : [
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

    public static function assertPinned(array $stored, string $expected, ?string $configSnapshotId = null, ?string $rulesRevision = null, bool $classicPets = false): void
    {
        if (($stored['rules_revision'] ?? null) !== $rulesRevision) throw new RuntimeException('ACS_RULESET_CONFLICT');
        if (self::executable($stored, $classicPets) !== $expected
            || ($expected === self::R3 && $configSnapshotId !== null && !isset($stored['config_snapshot_id']))
            || ($configSnapshotId !== null && isset($stored['config_snapshot_id']) && $stored['config_snapshot_id'] !== $configSnapshotId)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
    }
}
