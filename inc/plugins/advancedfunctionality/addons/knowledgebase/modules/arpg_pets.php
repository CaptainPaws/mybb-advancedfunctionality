<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

function af_kb_pet_bestiary(array $reference, bool $publish = false): ?array
{
    if (!af_kb_implant_token($reference['key'] ?? null)) return null;
    $pin = $reference['definition_version'] ?? null;
    if (!$publish && !af_kb_specialization_pin_valid($pin)) return null;
    $row = $publish ? af_kb_arpg_acs_lookup('arpg_bestiary', $reference['key'])
        : af_kb_find_definition_version('arpg_bestiary',$reference['key'],$pin);
    if (!$row || empty($row['active']) || !af_kb_entry_visible_in_context($row, 'entry', false)) return null;
    $definition = af_kb_arpg_normalize_entry($row);
    $rules = $definition['normalized']['definition'] ?? [];
    $stats = $definition['normalized']['combat_stats'] ?? [];
    if (!$definition['supported'] || !is_numeric($stats['hp'] ?? null) || $stats['hp'] <= 0
        || $stats['hp'] > 2147483647 || floor((float)$stats['hp']) !== (float)$stats['hp']) return null;
    foreach (['modifiers','math_modifiers','equipment','base_stats','permanent_modifiers','resources'] as $field) {
        if (!empty($rules[$field])) return null;
    }
    $actual = array_intersect_key($definition['definition_version'], array_flip(['declared_version','fingerprint']));
    if (!af_kb_specialization_pin_valid($actual)) return null;
    if (!$publish && !af_kb_specialization_same_pin($pin,$actual)) return null;
    return $definition;
}

function af_kb_pet_rules_error(array $rules, bool $checkBestiary = true): ?string
{
    if (!is_string($rules['version'] ?? null) || !preg_match('/^1\.[0-9]+$/D', $rules['version'])) return 'pet_definition_version_unsupported';

    $rarity = $rules['rarity'] ?? null;
    if (!is_string($rarity) || !af_kb_implant_token($rarity)
        || !is_bool($rules['combat_allowed'] ?? null) || !is_bool($rules['transfer_allowed'] ?? false)
        || !af_kb_implant_keys($rules['sources'] ?? null)
        || empty($rules['sources'])) return 'pet_definition_invalid';
    foreach (['acquisition','progression','expedition'] as $field) {
        if (!isset($rules[$field])) continue;
        $value = $rules[$field];
        if (!is_array($value) || ($value && array_is_list($value)) || count($value) > 64) return 'pet_definition_invalid';
        foreach ($value as $key => $parameter) {
            if (!af_kb_implant_token($key) || !is_scalar($parameter)
                || (is_float($parameter) && !is_finite($parameter))) return 'pet_definition_invalid';
        }
    }
    if (!$rules['combat_allowed'] && !af_kb_implant_units($rules['max_hp'] ?? null)) return 'pet_max_hp_invalid';
    if ($rules['combat_allowed'] || !empty($rules['bestiary'])) {
        $reference = $rules['bestiary'] ?? null;
        if (!is_array($reference) || !af_kb_implant_token($reference['key'] ?? null)
            || !af_kb_specialization_pin_valid($reference['definition_version'] ?? null)
            || ($checkBestiary && af_kb_pet_bestiary($reference) === null)) return 'pet_bestiary_unavailable';
    }
    return null;
}

/** Server-side catalog projection; use the same KB publication checks as other ARPG consumers. */
function af_kb_pet_definition(string $key, ?array $exactVersion = null): ?array
{
    $row = $exactVersion === null ? af_kb_arpg_acs_lookup('arpg_pet', $key)
        : af_kb_find_definition_version('arpg_pet', $key, $exactVersion);
    if (!$row || empty($row['active']) || !af_kb_entry_visible_in_context($row, 'entry', false)) return null;
    $issues = [];
    $source = af_kb_arpg_acs_source($row, $issues);
    $rules = $source['rules'];
    if ($issues || ($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA
        || ($rules['type_profile'] ?? null) !== 'pet' || af_kb_pet_rules_error($rules, false) !== null) return null;
    $bestiary = !empty($rules['bestiary']) ? af_kb_pet_bestiary($rules['bestiary']) : null;
    $pin = ['declared_version' => $rules['version'], 'fingerprint' => $source['fingerprint']];
    return [
        'key' => $row['key'],
        'definition_version' => $pin,
        'title' => af_kb_pick_text($row, 'title') ?: $row['key'],
        'icon_url' => af_kb_sanitize_url((string)($row['icon_url'] ?? '')),
        'rules' => $rules,
        'bestiary' => $bestiary,
        'max_hp' => $rules['combat_allowed'] ? ($bestiary ? (int)$bestiary['normalized']['combat_stats']['hp'] : null) : $rules['max_hp'],
    ];
}

function af_kb_pet_treat_rules_valid(array $rules): bool
{
    $treat = $rules['pet_treat'] ?? null;
    return ($rules['item_kind'] ?? null) === 'consumable' && is_array($treat)
        && !array_diff(array_keys($treat), ['schema','recovery_seconds','species'])
        && ($treat['schema'] ?? null) === 'af-kb.pet-treat.v1'
        && af_kb_implant_units($treat['recovery_seconds'] ?? null, 1)
        && af_kb_implant_keys($treat['species'] ?? []);
}

function af_kb_pet_treat(string $key): ?array
{
    $row = af_kb_arpg_acs_lookup('arpg_item', $key);
    if (!$row || empty($row['active']) || !af_kb_entry_visible_in_context($row, 'entry', false)) return null;
    $issues = [];
    $source = af_kb_arpg_acs_source($row, $issues);
    $rules = $source['rules'];
    $pin = ['declared_version'=>$rules['version'] ?? null,'fingerprint'=>$source['fingerprint']];
    if ($issues || ($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA || !af_kb_specialization_pin_valid($pin)
        || !af_kb_pet_treat_rules_valid($rules)) return null;
    return $rules['pet_treat'] + ['definition_version'=>$pin];
}
