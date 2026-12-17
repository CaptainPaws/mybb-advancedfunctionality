<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_fastnews_header_migrate(): bool
{
    global $db;
    try {
        AF_Config_Store::installArchive($db);
        AF_Config_Store::install($db, 'af_fastnews_config');
        $store = af_fastnews_header_store();
        $marker = $store->read('migration-1', [], true);
        if ($marker['reason'] === 'not_found') {
            $legacy = $backups = [];
            foreach (['af_fastnews_header_config', 'af_atf_header_config'] as $name) {
                $raw = af_fastnews_header_legacy_value($name);
                if ($raw === null) continue;
                $backup = $store->importLegacy($name, static fn(string $value): array => []);
                if ($backup['status'] !== 'copied' || $backup['source_sha256'] !== hash('sha256', $raw)) return false;
                $backups[$name] = ['sha256'=>$backup['source_sha256'], 'archive_id'=>$backup['archive_id']];
                $legacy[$name] = $raw;
            }
            // Match the former public reader: FastNews takes precedence even if its value is empty.
            $selected = array_key_first($legacy) ?? '';
            $snapshot = ['header'=>af_fastnews_header_validate(af_fastnews_decode_header_config($legacy[$selected] ?? '')),
                'stamp'=>bin2hex(random_bytes(16))];
            $store->transaction(static function () use ($store, $snapshot, $selected, $backups): void {
                foreach (['draft', 'published'] as $record) {
                    if ($store->create($record, $snapshot)['status'] !== 'saved') {
                        throw new RuntimeException('Не удалось подтвердить перенос конфигурации FastNews.');
                    }
                }
                foreach (['af_fastnews_header_config', 'af_atf_header_config'] as $name) {
                    $raw = af_fastnews_header_legacy_value($name);
                    if (($raw === null ? null : hash('sha256', $raw)) !== ($backups[$name]['sha256'] ?? null)) {
                        throw new RuntimeException('Исходная конфигурация FastNews изменилась во время переноса.');
                    }
                }
                if ($store->create('migration-1', ['legacy'=>$backups, 'selected'=>$selected])['status'] !== 'saved') {
                    throw new RuntimeException('Не удалось подтвердить отметку переноса FastNews.');
                }
            });
            $marker = $store->read('migration-1', [], true);
        }
        if ($marker['source'] !== 'current' || !isset($marker['data']['legacy'])) return false;

        $refresh = false;
        foreach ($marker['data']['legacy'] as $name => $backup) {
            $raw = af_fastnews_header_legacy_value($name);
            if ($raw === null) continue;
            $archive = AF_Config_Store::legacyBackup($db, $backup['archive_id']);
            if ($archive['source'] !== 'current' || ($archive['data']['setting'] ?? null) !== $name
                || ($archive['data']['sha256'] ?? null) !== $backup['sha256']
                || !hash_equals($backup['sha256'], hash('sha256', $raw))) return false;
            $sqlName = $db->escape_string($name);
            $sqlRaw = $db->escape_string($raw);
            $exact = in_array($db->type, ['mysql','mysqli'], true) ? 'BINARY ' : '';
            if (!$db->write_query("DELETE FROM {$db->table_prefix}settings WHERE {$exact}name='{$sqlName}' AND {$exact}value='{$sqlRaw}'", 1)
                || af_fastnews_header_legacy_value($name) !== null) return false;
            $refresh = true;
        }

        $containsLegacy = static function (): bool {
            $source = @file_get_contents(AF_SETTINGS_FILE);
            return !is_string($source) || str_contains($source, "\n\$settings['af_fastnews_header_config'] = ")
                || str_contains($source, "\n\$settings['af_atf_header_config'] = ");
        };
        if ($refresh || $containsLegacy()) af_rebuild_and_reload_settings();
        return !$containsLegacy();
    } catch (Throwable $error) {
        af_fastnews_header_diagnostic('migration', $error);
        return false;
    }
}

function af_fastnews_header_legacy_value(string $name): ?string
{
    global $db;
    $key = $db->escape_string($name);
    $query = $db->write_query("SELECT name,value FROM {$db->table_prefix}settings WHERE name='{$key}' LIMIT 2", 1);
    if (!$query) throw new RuntimeException('Хранилище legacy FastNews недоступно.');
    $row = $db->fetch_array($query);
    if (!$row) return null;
    if ($row['name'] !== $name || $db->fetch_array($query)) throw new RuntimeException('Неоднозначная настройка legacy FastNews.');
    return (string)$row['value'];
}
