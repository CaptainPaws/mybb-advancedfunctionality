<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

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
        if ($encounter !== null && self::executable(self::configuration($encounter)) !== $version) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
        return [
            self::FIELD => $version,
            'config_snapshot_id' => $encounter === null ? null : (string)$encounter['config_snapshot_id'],
            'session_version' => (string)$session['session_version'],
            'encounter_version' => $encounter === null ? null : (string)$encounter['encounter_version'],
        ];
    }

    public static function diagnostic(Throwable $error): ?string
    {
        return match ($error->getMessage()) {
            'ACS_GAMEPLAY_POLICY_UNKNOWN', 'ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE', 'ACS_GAMEPLAY_POLICY_CONFLICT' => $error->getMessage(),
            default => null,
        };
    }

    public static function assertPinned(array $stored, string $expected, ?string $configSnapshotId = null): void
    {
        if (self::executable($stored) !== $expected
            || ($configSnapshotId !== null && isset($stored['config_snapshot_id']) && $stored['config_snapshot_id'] !== $configSnapshotId)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
    }
}
