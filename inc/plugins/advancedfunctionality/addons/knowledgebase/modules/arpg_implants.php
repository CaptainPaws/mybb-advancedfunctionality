<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

function af_kb_implant_token(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D',$value) === 1;
}

function af_kb_implant_units(mixed $value, int $minimum = 0): bool
{
    return is_int($value) && $value >= $minimum && $value <= 2147483647;
}

function af_kb_implant_labels(mixed $labels): bool
{
    return is_array($labels) && count($labels) === 2 && is_string($labels['ru'] ?? null)
        && is_string($labels['en'] ?? null) && trim($labels['ru']) !== '' && trim($labels['en']) !== ''
        && strlen($labels['ru']) <= 255 && strlen($labels['en']) <= 255;
}

function af_kb_implant_keys(mixed $keys): bool
{
    return is_array($keys) && array_is_list($keys) && count($keys) <= 64
        && count($keys) === count(array_filter($keys,'af_kb_implant_token')) && count($keys) === count(array_unique($keys));
}

function af_kb_implant_rules_valid(array $rules): bool
{
    $d = $rules['implant'] ?? null;
    if (($rules['item_kind'] ?? null) !== 'implant' || !is_array($d)
        || array_diff(array_keys($d),['schema','category','category_name','slots','size','origins','excludes','loads','procedures','competencies','trade','shop'])
        || ($d['schema'] ?? null) !== 'af-kb.implant.v1' || !af_kb_implant_token($d['category'] ?? null)
        || (array_key_exists('category_name',$d) && !af_kb_implant_labels($d['category_name']))
        || !af_kb_implant_keys($d['slots'] ?? null) || !$d['slots'] || !af_kb_implant_units($d['size'] ?? null,1)
        || !af_kb_implant_keys($d['origins'] ?? []) || !af_kb_implant_keys($d['excludes'] ?? [])
        || !is_bool($d['trade'] ?? null) || !is_bool($d['shop'] ?? null)) return false;
    $loads = $d['loads'] ?? null;
    if (!is_array($loads) || count($loads) !== 3 || !af_kb_implant_units($loads['active'] ?? null)
        || !af_kb_implant_units($loads['inactive'] ?? null) || !af_kb_implant_units($loads['damaged'] ?? null)) return false;
    $procedures = $d['procedures'] ?? [];
    if (!is_array($procedures) || array_diff(array_keys($procedures),['install','remove','activate','deactivate','damage','repair'])) return false;
    foreach ($procedures as $key) if (!af_kb_implant_token($key)) return false;
    $bonuses = $d['competencies'] ?? [];
    if (!is_array($bonuses) || !array_is_list($bonuses) || count($bonuses) > 32) return false;
    $seen = [];
    foreach ($bonuses as $row) {
        if (!is_array($row) || array_diff(array_keys($row),['key','amount','definition_version'])
            || !af_kb_implant_token($row['key'] ?? null) || !af_kb_implant_units($row['amount'] ?? null,1)
            || isset($seen[$row['key']]) || !af_kb_specialization_pin_valid($row['definition_version'] ?? null)) return false;
        $seen[$row['key']] = true;
    }
    return true;
}

function af_kb_anatomy_rules_valid(mixed $anatomy): bool
{
    if (!is_array($anatomy) || array_diff(array_keys($anatomy),['schema','base','capacity','capacity_stats','thresholds','slots','overload','critical_modifiers'])
        || ($anatomy['schema'] ?? null) !== 'af-kb.anatomy.v1'
        || (array_key_exists('base',$anatomy) && !af_kb_implant_token($anatomy['base']))
        || (array_key_exists('capacity',$anatomy) && !af_kb_implant_units($anatomy['capacity']))) return false;
    $thresholds = $anatomy['thresholds'] ?? [70,90];
    if (!is_array($thresholds) || !array_is_list($thresholds) || count($thresholds) !== 2
        || !is_int($thresholds[0]) || !is_int($thresholds[1]) || $thresholds[0] < 0
        || $thresholds[0] >= $thresholds[1] || $thresholds[1] >= 100) return false;
    $terms = $anatomy['capacity_stats'] ?? [];
    if (!is_array($terms)) return false;
    $stats = af_kb_arpg_character_stat_registry();
    foreach ($terms as $key=>$factor) {
        if (!isset($stats[$key]) || !af_kb_arpg_math_number($factor) || $factor < 0) return false;
    }
    if (array_key_exists('overload',$anatomy)) {
        $policy = $anatomy['overload'];
        if (!is_array($policy) || array_diff(array_keys($policy),['actions','maximum_percent'])
            || !af_kb_implant_keys($policy['actions'] ?? null) || !$policy['actions']
            || !af_kb_implant_units($policy['maximum_percent'] ?? null,101)) return false;
    }
    $penalties = $anatomy['critical_modifiers'] ?? [];
    if (!is_array($penalties) || !array_is_list($penalties) || count($penalties) > 32) return false;
    foreach ($penalties as $row) {
        $target = is_array($row) ? af_kb_specialization_modifier_target($row) : null;
        if ($target === null || $target['key'] === 'ep') return false;
    }
    $slots = $anatomy['slots'] ?? [];
    if (!is_array($slots) || count($slots) > 64) return false;
    foreach ($slots as $key=>$slot) {
        if (!af_kb_implant_token($key)) return false;
        if ($slot === null && isset($anatomy['base'])) continue;
        if (!is_array($slot) || array_diff(array_keys($slot),['area','name','capacity','categories'])
            || !af_kb_implant_token($slot['area'] ?? null) || !af_kb_implant_labels($slot['name'] ?? null)
            || !af_kb_implant_units($slot['capacity'] ?? null) || !af_kb_implant_keys($slot['categories'] ?? null)) return false;
    }
    return true;
}

function af_kb_anatomy_resolve(string $origin, array $rules, array $version): ?array
{
    $anatomy = $rules['anatomy'] ?? null;
    if (!af_kb_anatomy_rules_valid($anatomy)) return null;
    $pins = [$origin=>$version];
    if (isset($anatomy['base'])) {
        $baseKey = $anatomy['base'];
        if ($baseKey === $origin) return null;
        $base = af_kb_specialization_owner_definition('arpg_origin',$baseKey,false);
        $baseAnatomy = $base['rules']['anatomy'] ?? null;
        if (!af_kb_anatomy_rules_valid($baseAnatomy) || isset($baseAnatomy['base'])) return null;
        $pins[$baseKey] = $base['definition_version'];
        $anatomy['slots'] = array_filter(array_replace($baseAnatomy['slots'] ?? [],$anatomy['slots'] ?? []));
        $anatomy += $baseAnatomy;
    }
    return $anatomy + ['slots'=>[],'thresholds'=>[70,90],'pins'=>$pins];
}

function af_kb_implant_definition(array $row): ?array
{
    if (($row['type'] ?? '') !== 'arpg_item' || empty($row['active'])
        || !af_kb_entry_visible_in_context($row,'entry',false)) return null;
    $issues = [];
    $source = af_kb_arpg_acs_source($row,$issues);
    $rules = $source['rules'];
    $pin = ['declared_version'=>$rules['version'] ?? null,'fingerprint'=>$source['fingerprint']];
    if ($issues || ($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA || ($rules['type_profile'] ?? null) !== 'item'
        || !af_kb_specialization_pin_valid($pin) || !af_kb_implant_rules_valid($rules)) return null;
    return ['key'=>$row['key'],'definition_version'=>$pin,'rules'=>$rules['implant'],'entry'=>$row,
        'mechanics'=>array_intersect_key($rules,['math_modifiers'=>true,'grants'=>true,'immunities'=>true,
            'resists'=>true,'resistances'=>true])];
}

function af_kb_declares_implant(array $row): bool
{
    $data = af_kb_decode_json((string)($row['data_json'] ?? ''));
    $meta = af_kb_decode_json((string)($row['meta_json'] ?? ''));
    foreach ([$data,$data['meta']['rules'] ?? [],$meta['rules'] ?? []] as $candidate) {
        if (!is_array($candidate)) continue;
        $rules = af_kb_arpg_extract_rules_leaf($candidate);
        if (($rules['item_kind'] ?? null) === 'implant' || array_key_exists('implant',$rules)) return true;
    }
    return false;
}
