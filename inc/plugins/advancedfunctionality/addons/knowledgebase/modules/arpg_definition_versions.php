<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

function af_kb_has_definition_history(string $type): bool
{
    return in_array($type, ['arpg_pet', 'arpg_bestiary'], true);
}

function af_kb_ensure_definition_history(): bool
{
    global $db;
    if ($db->table_exists('af_kb_definition_versions')) return true;
    return (bool)$db->write_query('CREATE TABLE IF NOT EXISTS '.TABLE_PREFIX.'af_kb_definition_versions (
        entry_type VARBINARY(64) NOT NULL,
        entry_key VARBINARY(64) NOT NULL,
        declared_version VARBINARY(191) NOT NULL,
        fingerprint VARBINARY(71) NOT NULL,
        row_json MEDIUMTEXT NOT NULL,
        row_hash CHAR(64) NOT NULL,
        retained_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (entry_type, entry_key, declared_version, fingerprint)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function af_kb_definition_matches_pin(array $row, string $type, string $key, array $pin): bool
{
    if (!af_kb_has_definition_history($type) || !af_kb_specialization_pin_valid($pin)
        || ($row['type'] ?? null) !== $type || ($row['key'] ?? null) !== $key
        || empty($row['active']) || !af_kb_entry_visible_in_context($row, 'entry', false)) return false;

    $diagnostics = [];
    $source = af_kb_arpg_acs_source($row, $diagnostics);
    return !$diagnostics
        && ($source['rules']['schema'] ?? null) === AF_KB_ARPG_RULES_SCHEMA
        && ($source['rules']['type_profile'] ?? null) === substr($type, 5)
        && ($source['rules']['version'] ?? null) === $pin['declared_version']
        && is_string($source['fingerprint'] ?? null)
        && hash_equals($pin['fingerprint'], $source['fingerprint']);
}

function af_kb_retain_definition_version(array $row): void
{
    global $db;
    $type = (string)($row['type'] ?? '');
    $key = (string)($row['key'] ?? '');
    if (!af_kb_has_definition_history($type) || !af_kb_implant_token($key)) return;

    $diagnostics = [];
    $source = af_kb_arpg_acs_source($row, $diagnostics);
    $pin = ['declared_version'=>$source['rules']['version'] ?? null,'fingerprint'=>$source['fingerprint'] ?? null];
    if ($diagnostics || !af_kb_definition_matches_pin($row, $type, $key, $pin)) return;

    $snapshot = array_intersect_key($row, array_flip([
        'id','type','key','active','data_json','meta_json','title_ru','title_en',
        'short_ru','short_en','body_ru','body_en','icon_class','icon_url','updated_at',
    ]));
    $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $fields = array_map(static fn(string $value): string => "'".$db->escape_string($value)."'", [
        $type, $key, $pin['declared_version'], $pin['fingerprint'], $json, hash('sha256', $json),
    ]);
    $sql = 'INSERT INTO '.TABLE_PREFIX.'af_kb_definition_versions
        (entry_type, entry_key, declared_version, fingerprint, row_json, row_hash, retained_at)
        VALUES ('.implode(',', $fields).','.(int)TIME_NOW.')
        ON DUPLICATE KEY UPDATE fingerprint = fingerprint';
    if (!$db->write_query($sql)) throw new RuntimeException('KB_DEFINITION_HISTORY_UNAVAILABLE');
}

function af_kb_find_definition_version(string $type, string $key, array $pin): ?array
{
    global $db;
    if (!af_kb_has_definition_history($type) || !af_kb_implant_token($key)
        || !af_kb_specialization_pin_valid($pin) || !af_kb_can_view()
        || !isset($db) || !$db->table_exists('af_kb_entries')) return null;

    $query = $db->write_query('SELECT * FROM '.TABLE_PREFIX."af_kb_entries WHERE type='"
        .$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."' LIMIT 1");
    if (!$query) return null;
    $current = $db->fetch_array($query);
    if (is_array($current)) {
        if (!af_kb_entry_visible_in_context($current, 'entry', false)) return null;
        if (af_kb_definition_matches_pin($current, $type, $key, $pin)) return $current;
    }

    if (!$db->table_exists('af_kb_definition_versions')) return null;
    $conditions = [];
    foreach (['entry_type'=>$type,'entry_key'=>$key,'declared_version'=>$pin['declared_version'],'fingerprint'=>$pin['fingerprint']] as $column => $value) {
        $conditions[] = $column."='".$db->escape_string($value)."'";
    }
    $query = $db->write_query('SELECT row_json, row_hash FROM '.TABLE_PREFIX.'af_kb_definition_versions WHERE '
        .implode(' AND ', $conditions).' LIMIT 1');
    $archived = $query ? $db->fetch_array($query) : null;
    if (!is_array($archived) || !hash_equals($archived['row_hash'], hash('sha256', $archived['row_json']))) return null;

    $row = json_decode($archived['row_json'], true);
    return is_array($row) && af_kb_definition_matches_pin($row, $type, $key, $pin) ? $row : null;
}
