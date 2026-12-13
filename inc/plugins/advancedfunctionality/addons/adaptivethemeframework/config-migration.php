<?php
if (!defined('IN_MYBB')) die('No direct access');

/** AF lifecycle migration 1. The marker is committed with both collections. */
function af_atf_config_migrate(): bool
{
    global $db;
    try {
        AF_Config_Store::installArchive($db);
        foreach (['config','presets','backgrounds'] as $kind) AF_Config_Store::install($db, 'af_atf_'.$kind);
        $config = af_atf_config_store('config');
        $marker = $config->read('migration-1', [], true);
        if ($marker['reason'] === 'not_found') {
            $legacy = [];
            $digests = [];
            foreach (af_atf_config_legacy_keys() as $name) {
                $raw = af_atf_config_legacy_value($name);
                if ($raw === null) continue;
                $backup = $config->importLegacy($name, static fn(string $value): array => []);
                if ($backup['status'] !== 'copied' || $backup['source_sha256'] !== hash('sha256', $raw)) {
                    throw new RuntimeException('ATF legacy archive could not be verified.');
                }
                $legacy[$name] = $raw;
                $digests[$name] = ['sha256'=>$backup['source_sha256'], 'archive_id'=>$backup['archive_id']];
            }
            $libraries = [];
            foreach (['presets','backgrounds'] as $kind) $libraries[$kind] = af_atf_config_legacy_library($kind, $legacy);
            $config->transaction(static function () use ($config, $libraries, $digests): void {
                foreach ($libraries as $kind => $library) {
                    $store = af_atf_config_store($kind);
                    foreach ($library['records'] as $id => $record) af_atf_config_seed_record($store, $id, $record);
                    af_atf_config_seed_record($config, $kind, array_diff_key($library, ['records'=>true]));
                }
                foreach (af_atf_config_legacy_keys() as $name) {
                    $raw = af_atf_config_legacy_value($name);
                    if (($raw === null ? null : hash('sha256', $raw)) !== ($digests[$name]['sha256'] ?? null)) {
                        throw new RuntimeException('ATF legacy values changed during migration.');
                    }
                }
                af_atf_config_seed_record($config, 'migration-1', ['legacy'=>$digests]);
            });
            $marker = $config->read('migration-1', [], true);
        }
        if ($marker['source'] !== 'current' || !isset($marker['data']['legacy'])) {
            throw new RuntimeException('ATF migration marker could not be verified.');
        }
        // Retire only values backed up and verified by this migration. A retry is safe.
        $refresh = false;
        foreach ($marker['data']['legacy'] as $name => $backup) {
            $raw = af_atf_config_legacy_value($name);
            if ($raw === null) continue;
            $archive = AF_Config_Store::legacyBackup($db, $backup['archive_id']);
            if ($archive['source'] !== 'current' || ($archive['data']['setting'] ?? null) !== $name
                || ($archive['data']['sha256'] ?? null) !== $backup['sha256']) {
                throw new RuntimeException('ATF legacy archive is unavailable.');
            }
            if (!hash_equals($backup['sha256'], hash('sha256', $raw))) throw new RuntimeException('An ATF legacy value changed after cutover.');
            $sqlName = $db->escape_string($name);
            $sqlRaw = $db->escape_string($raw);
            $exact = in_array($db->type, ['mysql','mysqli'], true) ? 'BINARY ' : '';
            if (!$db->write_query("DELETE FROM {$db->table_prefix}settings WHERE {$exact}name='{$sqlName}' AND {$exact}value='{$sqlRaw}'", 1)
                || af_atf_config_legacy_value($name) !== null) throw new RuntimeException('Could not retire ATF legacy setting.');
            $refresh = true;
        }
        $containsLegacy = static function (): bool {
            $source = @file_get_contents(AF_SETTINGS_FILE);
            if (!is_string($source)) return true;
            foreach (af_atf_config_legacy_keys() as $name) {
                if (str_contains($source, "\n\$settings['{$name}'] = ")) return true;
            }
            return false;
        };
        if ($refresh || $containsLegacy()) af_rebuild_and_reload_settings();
        if ($containsLegacy()) throw new RuntimeException('ATF legacy cache cleanup could not be verified.');
        return true;
    } catch (Throwable $error) {
        return af_adaptivethemeframework_activation_failure($error);
    }
}

function af_atf_config_legacy_value(string $name): ?string
{
    global $db;
    $quoted = $db->escape_string($name);
    $query = $db->write_query("SELECT name,value FROM {$db->table_prefix}settings WHERE name='{$quoted}' LIMIT 2", 1);
    if (!$query) throw new RuntimeException('Could not read ATF legacy setting.');
    $row = $db->fetch_array($query);
    if (!$row) return null;
    if ($row['name'] !== $name || $db->fetch_array($query)) throw new RuntimeException('Ambiguous ATF legacy settings.');
    return (string)$row['value'];
}

function af_atf_config_seed_record(AF_Config_Store $store, string $id, array $expected): void
{
    $before = $store->read($id, [], true);
    if ($before['reason'] === 'not_found') $store->create($id, $expected);
    $after = $store->read($id, [], true);
    if ($after['source'] !== 'current' || $after['data'] !== $expected) {
        throw new RuntimeException('ATF destination record could not be verified.');
    }
}
