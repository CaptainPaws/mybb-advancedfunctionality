<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Application\StudioV1;
use ATF\Infrastructure\Storage;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/Inventory.php';

final class ConfigurationRollback
{
    public static function restore(object $db, string $digest, string $expected): array
    {
        if (!StudioV1::allowed('security') || !preg_match('/^[a-f0-9]{64}$/D', $digest)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected)) throw new DomainException('atf.migration_input');
        $table = TABLE_PREFIX.'af_atf_migrations';
        $query = $db->write_query("SELECT step FROM {$table} WHERE source_digest='{$digest}' AND version=1
            AND step='M1' AND state='completed'", true);
        if (!$query || !$db->fetch_array($query)) throw new DomainException('atf.migration_order');
        $snapshot = json_decode(Storage::configured()->readPrivate($digest, 16777216), true, 64, JSON_THROW_ON_ERROR);
        if (!in_array($snapshot['version'] ?? null, [1,2], true) || ($snapshot['step'] ?? null) !== 'M1') {
            throw new DomainException('atf.migration_stale');
        }
        foreach ($snapshot['images'] ?? [] as $key=>$fields) {
            $library = $snapshot['backgrounds']['library'];
            $row = $key === 'default' ? ($library['stock'] ?? []) : ($library['records'][$key] ?? []);
            foreach ($fields as $field=>$hash) {
                $file = Inventory::imageFile($field, $row[$field] ?? '');
                if (!$file || !hash_equals($hash, hash_file('sha256', $file) ?: '')) {
                    throw new DomainException('atf.migration_snapshot_resource');
                }
            }
        }
        $config = af_atf_config_store('config');
        return $config->transaction(static function () use ($config, $snapshot, $expected, $digest): array {
            $plan = Inventory::plan();
            if ($plan['blockers'] || !hash_equals($plan['sourceDigest'], $expected)) {
                throw new DomainException('atf.migration_stale');
            }
            $restored = [];
            foreach (['presets','backgrounds'] as $kind) {
                $saved = $snapshot[$kind];
                $current = af_atf_config_library($kind);
                if ($current['migration'] !== 'ready' || $current['issues']
                    || $current['revision'] !== ($plan['revisions'][$kind] ?? null)) {
                    throw new DomainException('atf.migration_stale');
                }
                $store = af_atf_config_store($kind);
                if (array_diff_key($saved['rows'], $current['rows'])) {
                    // The shared store forbids reopening a tombstone. Preserve the current state.
                    throw new DomainException('atf.migration_restore_missing');
                }
                $policy = $saved['policy']['data'];
                // Lock the policy before touching entity rows, as af_atf_config_save does.
                $policy['mutation'] = bin2hex(random_bytes(8));
                $result = $config->update($kind, $policy, $current['revision']);
                self::confirmed($result);
                foreach ($saved['rows'] as $id=>$row) {
                    $result = $store->update($id, $row['data'], $current['rows'][$id]['revision']);
                    self::confirmed($result);
                    if ($result['status'] === 'saved') $restored[$kind] = ($restored[$kind] ?? 0) + 1;
                }
            }
            return ['snapshotDigest'=>$digest,'restored'=>$restored];
        });
    }

    private static function confirmed(array $result): void
    {
        if (($result['status'] ?? null) === 'conflict') throw new DomainException('atf.migration_stale');
        if (!in_array($result['status'] ?? null, ['saved','unchanged'], true)) {
            throw new RuntimeException('atf.migration_restore_unconfirmed');
        }
    }
}
