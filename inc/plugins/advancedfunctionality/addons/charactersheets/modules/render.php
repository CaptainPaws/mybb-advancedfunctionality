<?php
if (!defined('IN_MYBB')) {
    die('No direct access');
}
require_once __DIR__ . '/arpg_stats.php';

function af_charactersheets_normalize_sheet_mode(string $mode): string
{
    $normalized = strtolower(trim($mode));
    if ($normalized === '') {
        return '';
    }
    if (in_array($normalized, ['arpg', 'action_rpg', 'action-rpg'], true)) {
        return 'arpg';
    }
    if ($normalized === 'dnd') {
        return 'dnd';
    }
    return '';
}

function af_charactersheets_get_render_path_override(): string
{
    global $mybb;

    $raw = strtolower(trim((string)($mybb->settings['af_charactersheets_render_path_mode'] ?? 'auto')));
    if (!in_array($raw, ['auto', 'dnd', 'arpg'], true)) {
        return 'auto';
    }

    return $raw;
}

function af_charactersheets_resolve_sheet_mode(array $sheet, array $atf_index = []): string
{
    $base = af_charactersheets_json_decode((string)($sheet['base_json'] ?? ''));
    $build = af_charactersheets_json_decode((string)($sheet['build_json'] ?? ''));

    $modeCandidates = [
        (string)($base['sheet_mode'] ?? ''),
        (string)($base['mechanic'] ?? ''),
        (string)($base['mechanic_key'] ?? ''),
        (string)($build['sheet_mode'] ?? ''),
        (string)($build['mechanic'] ?? ''),
        af_charactersheets_pick_field_value($atf_index, ['sheet_mode', 'character_sheet_mode', 'mechanic', 'character_mechanic'], false),
    ];

    foreach ($modeCandidates as $candidate) {
        $candidate = af_charactersheets_normalize_sheet_mode((string)$candidate);
        if ($candidate === '') {
            continue;
        }
        if ($candidate === 'arpg') {
            return 'arpg';
        }
        if ($candidate === 'dnd') {
            return 'dnd';
        }
    }

    return 'dnd';
}

function af_charactersheets_resolve_render_path(array $sheet, array $sheet_view, array $atf_index = []): string
{
    $override = af_charactersheets_get_render_path_override();
    if ($override === 'dnd' || $override === 'arpg') {
        return $override;
    }

    $sheet_mode = af_charactersheets_resolve_sheet_mode($sheet, $atf_index);
    if ($sheet_mode === 'arpg') {
        return 'arpg';
    }

    return af_charactersheets_detect_render_profile($sheet_view);
}

function af_charactersheets_character_source_is_arpg(array $character_source): bool
{
    $payload = (array)($character_source['payload'] ?? []);
    $profile = (array)($payload['profile'] ?? []);
    $stats = (array)($payload['stats'] ?? []);
    $abilities = (array)($payload['abilities'] ?? []);
    $meta = (array)($payload['meta'] ?? []);

    $typeProfile = strtolower(trim((string)($meta['type_profile'] ?? $meta['mechanic_profile'] ?? '')));
    if ($typeProfile !== '' && strpos($typeProfile, 'arpg') !== false) {
        return true;
    }

    foreach (['character_element', 'character_faction', 'character_class', 'character_race'] as $field) {
        if (trim((string)($profile[$field] ?? '')) !== '') {
            return true;
        }
    }

    foreach (['character_attack_power', 'character_defense', 'character_elemental_mastery'] as $field) {
        if (isset($stats[$field]) && $stats[$field] !== '') {
            return true;
        }
    }

    return !empty($abilities);
}

function af_charactersheets_resolve_arpg_stat_value(string $key, array $sheet_view)
{
    $key = strtolower(trim($key));
    if ($key === '') {
        return null;
    }

    $path_map = [
        'hp' => 'mechanics.hp_total',
        'atk' => 'mechanics.damage_bonus',
        'attack' => 'mechanics.damage_bonus',
        'def' => 'mechanics.ac_total',
        'defense' => 'mechanics.ac_total',
        'crit_rate' => 'character_computed_state.fixed_bonuses.crit_rate',
        'crit_dmg' => 'character_computed_state.fixed_bonuses.crit_dmg',
        'crit_damage' => 'character_computed_state.fixed_bonuses.crit_dmg',
        'bonus_damage' => 'mechanics.damage_total',
        'mastery' => 'character_computed_state.resources.mastery',
        'regen' => 'character_computed_state.resources.regen',
        'speed' => 'mechanics.speed_total',
        'humanity' => 'mechanics.humanity_total',
    ];

    $path = $path_map[$key] ?? ('character_computed_state.resources.' . $key);
    $value = af_charactersheets_deep_get($sheet_view, $path, null);
    if ($value !== null) {
        return $value;
    }

    return af_charactersheets_deep_get($sheet_view, 'mechanics.' . $key, null);
}

function af_charactersheets_deep_get(array $source, string $path, $fallback = null)
{
    if ($path === '') {
        return $fallback;
    }

    $cursor = $source;
    foreach (explode('.', $path) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            return $fallback;
        }
        $cursor = $cursor[$part];
    }

    return $cursor;
}

function af_charactersheets_extract_character_contract_payload(array $entry): array
{
    if (function_exists('af_kb_extract_character_contract')) {
        $extracted = af_kb_extract_character_contract($entry);
        if (is_array($extracted)) {
            return [
                'profile' => (array)($extracted['profile'] ?? []),
                'stats' => (array)($extracted['stats'] ?? []),
                'abilities' => (array)($extracted['abilities'] ?? []),
                'meta' => (array)($extracted['meta'] ?? []),
            ];
        }
    }

    $rules = [];
    if (!empty($entry['data_json'])) {
        $rules = af_charactersheets_json_decode((string)$entry['data_json']);
    }
    if (!is_array($rules) || empty($rules)) {
        $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
        $rules = (array)($meta['rules'] ?? []);
    }

    return [
        'profile' => (array)($rules['character_profile'] ?? []),
        'stats' => (array)($rules['character_stats'] ?? []),
        'abilities' => (array)($rules['character_abilities'] ?? []),
        'meta' => (array)($rules['character_meta'] ?? []),
    ];
}

function af_charactersheets_resolve_character_kb_entry(int $tid, int $uid, array $accept_row = []): array
{
    global $db;

    $empty = [
        'entry' => [],
        'payload' => ['profile' => [], 'stats' => [], 'abilities' => [], 'meta' => []],
        'source' => 'none',
    ];

    if ($tid <= 0 || !is_object($db) || !$db->table_exists('af_kb_entries')) {
        return $empty;
    }

    $normalize = static function (array $entry, string $source): array {
        return [
            'entry' => $entry,
            'payload' => af_charactersheets_extract_character_contract_payload($entry),
            'source' => $source,
        ];
    };

    if (function_exists('af_cwf_has_linked_kb_character')) {
        $linked = af_cwf_has_linked_kb_character($tid, $accept_row);
        if (!empty($linked['ok']) && !empty($linked['entry'])) {
            return $normalize((array)$linked['entry'], (string)$linked['source']);
        }
    }

    $oc_key = 'oc-' . $tid;
    $oc_entry = af_charactersheets_kb_get_entry('character', $oc_key);
    if (!empty($oc_entry['id'])) {
        return $normalize((array)$oc_entry, 'character.key:oc-tid');
    }

    $q = $db->simple_select(
        'af_kb_entries',
        '*',
        "type='character' AND active=1",
        ['order_by' => 'updated_at', 'order_dir' => 'DESC', 'limit' => 200]
    );

    while ($row = $db->fetch_array($q)) {
        if (!is_array($row)) {
            continue;
        }
        $payload = af_charactersheets_extract_character_contract_payload($row);
        $meta = (array)($payload['meta'] ?? []);
        $source_tid = (int)($meta['source_tid'] ?? 0);
        if ($source_tid > 0 && $source_tid === $tid) {
            return [
                'entry' => $row,
                'payload' => $payload,
                'source' => 'character_meta.source_tid',
            ];
        }
    }

    return $empty;
}

function af_charactersheets_resolve_arpg_primary_stat_specs(array $sheet_view): array
{
    $paths = [
        $sheet_view['ctx']['aggregate']['mechanic_profile']['primary_stats'] ?? null,
        $sheet_view['ctx']['aggregate']['ui']['primary_stats'] ?? null,
        $sheet_view['ctx']['aggregate']['arpg']['primary_stats'] ?? null,
    ];

    foreach ($paths as $stats) {
        if (is_array($stats) && $stats) {
            return $stats;
        }
    }

    return [
        ['key' => 'hp', 'label' => 'HP'],
        ['key' => 'atk', 'label' => 'ATK'],
        ['key' => 'def', 'label' => 'DEF'],
        ['key' => 'crit_rate', 'label' => 'Crit Rate'],
        ['key' => 'crit_dmg', 'label' => 'Crit DMG'],
        ['key' => 'bonus_damage', 'label' => 'Bonus DMG'],
        ['key' => 'mastery', 'label' => 'Mastery'],
        ['key' => 'regen', 'label' => 'Regen'],
    ];
}

function af_charactersheets_collect_arpg_primary_stats(array $sheet_view): array
{
    $result = [];
    foreach (af_charactersheets_resolve_arpg_primary_stat_specs($sheet_view) as $spec) {
        $key = '';
        $label = '';
        $path = '';

        if (is_string($spec)) {
            $key = strtolower(trim($spec));
            $label = strtoupper($key);
        } elseif (is_array($spec)) {
            $key = strtolower(trim((string)($spec['key'] ?? $spec['stat'] ?? $spec['id'] ?? '')));
            $label = trim((string)($spec['label'] ?? $spec['title'] ?? strtoupper($key)));
            $path = trim((string)($spec['path'] ?? $spec['value_path'] ?? ''));
        }

        if ($key === '') {
            continue;
        }

        $value = $path !== '' ? af_charactersheets_deep_get($sheet_view, $path, null) : null;
        if ($value === null) {
            $value = af_charactersheets_resolve_arpg_stat_value($key, $sheet_view);
        }
        if ($value === null || $value === '') {
            continue;
        }

        if (is_array($value)) {
            $value = af_charactersheets_json_encode($value);
        }

        $result[] = [
            'key' => $key,
            'label' => $label !== '' ? $label : strtoupper($key),
            'value' => (string)$value,
        ];
    }

    return $result;
}

function af_charactersheets_arpg_format_kb_item(string $kb_type, string $kb_key, int $qty = 1): array
{
    $entry = af_charactersheets_kb_get_entry($kb_type, $kb_key);
    $label = trim(af_charactersheets_kb_pick_text($entry, 'title'));
    if ($label === '') {
        $label = $kb_key !== '' ? $kb_key : '—';
    }

    return [
        'type' => $kb_type !== '' ? $kb_type : 'item',
        'key' => $kb_key,
        'label' => $label,
        'qty' => max(1, $qty),
    ];
}

function af_charactersheets_arpg_live_equipment_state(int $uid): array
{
    if ($uid <= 0 || !function_exists('af_advinv_export_charactersheet_equipment_state')) {
        return ['items' => [], 'equipped' => [], 'groups' => []];
    }
    return (array)af_advinv_export_charactersheet_equipment_state($uid);
}

function af_charactersheets_arpg_collect_equipment_items(array $build, int $uid = 0): array
{
    $result = [];
    foreach ((array)(af_charactersheets_arpg_live_equipment_state($uid)['equipped'] ?? []) as $slot_code => $slot_item) {
        if (!is_array($slot_item)) {
            continue;
        }
        $kb_type = af_charactersheets_get_inventory_item_type($slot_item);
        $kb_key = af_charactersheets_get_inventory_item_key($slot_item);
        if ($kb_type === '' || $kb_key === '') {
            continue;
        }
        $item = af_charactersheets_arpg_format_kb_item($kb_type, $kb_key, 1);
        $item['slot'] = (string)$slot_code;
        $result[] = $item;
    }
    return $result;
}

function af_charactersheets_arpg_collect_equipment_rule_sources(array $build, int $uid = 0, ?array &$epSources = null): array
{
    $sources = [];
    $equipped = (array)(af_charactersheets_arpg_live_equipment_state($uid)['equipped'] ?? []);
    $activeWeapon = (string)($build['equipment']['active_weapon_slot'] ?? '');
    if (!str_starts_with($activeWeapon,'weapon_') || empty($equipped[$activeWeapon])) {
        $activeWeapon = '';
        foreach ($equipped as $slot => $item) {
            if (($item['subtype'] ?? '') === 'weapon' || str_starts_with($slot,'weapon_')) {
                $activeWeapon = $slot;
                break;
            }
        }
    }
    foreach ($equipped as $slotCode => $slotItem) {
        if (!is_array($slotItem)) {
            continue;
        }
        $type = af_charactersheets_get_inventory_item_type($slotItem);
        $key = af_charactersheets_get_inventory_item_key($slotItem);
        if ($type === '' || $key === '') {
            continue;
        }
        $isWeapon = (string)($slotItem['subtype'] ?? '') === 'weapon' || strpos((string)$slotCode, 'weapon_') === 0;
        // ARPG has one weapon. Legacy Inventory slot codes remain storage details,
        // but never turn into five simultaneously active weapon sources.
        if ($isWeapon && $slotCode !== $activeWeapon) continue;
        $entry = af_charactersheets_kb_get_entry($type, $key);
        if ($epSources !== null && $type === 'arpg_item' && ($slotItem['subtype'] ?? '') !== 'consumable' && (int)($slotItem['item_id'] ?? 0) > 0) {
            $source = af_charactersheets_ep_source($entry, 'inventory:' . (int)$slotItem['item_id'], 'equipment', (string)$slotCode);
            if ($source !== null) $epSources[] = $source;
        }
        $rules = af_charactersheets_arpg_extract_entry_rules($entry);
        if ($rules) {
            $rules['_equipment_slot'] = (string)$slotCode;
            $sources[] = $rules;
        }
    }
    return $sources;
}

/** Live Inventory is the ownership ledger; the sheet stores only active slots. */
function af_charactersheets_arpg_talent_state(array $build, int $uid): array
{
    global $db;
    $owned = [];
    if ($uid > 0 && $db->table_exists('af_advinv_items')) {
        $q = $db->simple_select('af_advinv_items', 'id,kb_key,qty', "uid={$uid} AND entity='abilities' AND subtype='talent' AND kb_type='arpg_talent' AND qty>0");
        while ($row = $db->fetch_array($q)) {
            $key = trim((string)$row['kb_key']);
            if ($key !== '') {
                $owned[$key] ??= ['item_id'=>(int)$row['id'],'qty'=>(int)$row['qty'],'item_ids'=>[]];
                $owned[$key]['item_ids'][] = (int)$row['id'];
            }
        }
    }
    $slots = [];
    foreach ((array)af_charactersheets_deep_get($build, 'talents.slots', []) as $slot => $key) {
        $slot = trim((string)$slot); $key = trim((string)$key);
        if ($slot !== '' && $key !== '' && isset($owned[$key])) $slots[$slot] = $key;
    }
    if ($owned) {
        require_once AF_ADDONS.'advancedinventory/modules/TalentRanks.php';
        $ranks = af_advinv_talent_ranks($uid,array_map(static fn(array $row): array=>$row['item_ids'],$owned));
        foreach ($owned as $key=>&$item) $item['rank'] = $ranks[$key];
        unset($item);
    }
    return ['owned' => $owned, 'slots' => $slots];
}

function af_charactersheets_arpg_talent_catalog(): array
{
    global $db;
    if (!$db->table_exists('af_kb_entries')) return [];
    $rows = [];
    $q = $db->simple_select('af_kb_entries', '*', "type='arpg_talent' AND active=1", ['order_by' => 'sortorder,id', 'order_dir' => 'ASC']);
    while ($entry = $db->fetch_array($q)) {
        $key = trim((string)($entry['key'] ?? ''));
        if ($key === '') continue;
        if (function_exists('af_kb_entry_visible_in_context') && !af_kb_entry_visible_in_context($entry,'entry',false)) continue;
        if (isset($rows[$key])) {
            $rows[$key] = [];
            continue;
        }
        $rules = af_charactersheets_arpg_extract_entry_rules($entry);
        $rows[$key] = ['key' => $key, 'entry' => $entry, 'rules' => $rules];
    }
    return array_filter($rows);
}

function af_cs_talent_requirements(array $state, array $catalog, array $facts = []): AF_CS_TalentRequirements
{
    require_once __DIR__.'/talent_requirements.php';
    $rules = array_column($catalog,'rules','key');
    $owned = array_map(static fn(array $item): int => $item['rank'],$state['owned']);
    return new AF_CS_TalentRequirements($rules,$owned,$state['slots'],af_cs_talent_build_facts($facts,array_intersect_key($rules,$owned)));
}

function af_charactersheets_arpg_collect_talent_rule_sources(array $build, int $uid, ?array &$epSources = null, array $facts = []): array
{
    $state = af_charactersheets_arpg_talent_state($build, $uid);
    $sources = [];
    if (!$state['slots']) return [];
    $catalog = af_charactersheets_arpg_talent_catalog();
    $requirements = af_cs_talent_requirements($state,$catalog,$facts);
    foreach ($state['slots'] as $key) {
        if ($requirements->reason($key) !== null) continue;
        $entry = $catalog[$key]['entry'];
        if ($epSources !== null) {
            $source = af_charactersheets_ep_source($entry, 'talent:' . $key, 'talent');
            if ($source !== null) $epSources[] = $source;
        }
        $rules = af_charactersheets_arpg_extract_entry_rules($entry);
        if ($rules) $sources[] = $rules;
    }
    return $sources;
}

function af_charactersheets_arpg_collect_abilities(array $build, array $sheet_view): array
{
    $result = [];

    foreach ((array)($build['abilities']['owned'] ?? []) as $ability_item) {
        if (!is_array($ability_item)) {
            continue;
        }
        $kb_type = af_charactersheets_get_inventory_item_type($ability_item);
        $kb_key = af_charactersheets_get_inventory_item_key($ability_item);
        if ($kb_type === '' || $kb_key === '') {
            continue;
        }
        $result[] = af_charactersheets_arpg_format_kb_item($kb_type, $kb_key, 1);
    }

    foreach ((array)($sheet_view['character_computed_state']['passive_abilities'] ?? []) as $passive) {
        if (!is_array($passive)) {
            continue;
        }
        $label = trim((string)($passive['key'] ?? $passive['kind'] ?? ''));
        if ($label === '') {
            continue;
        }
        $result[] = [
            'type' => 'passive',
            'key' => $label,
            'label' => $label,
            'qty' => 1,
        ];
    }

    return $result;
}

function af_charactersheets_arpg_collect_character_contract_abilities(array $abilities): array
{
    $result = [];
    foreach ($abilities as $ability) {
        if (!is_array($ability)) {
            continue;
        }
        $title = trim((string)($ability['title'] ?? $ability['ability_name'] ?? ''));
        if ($title === '') {
            continue;
        }
        $meta = [];
        foreach (af_charactersheets_arpg_build_ability_labels($ability) as $label) {
            $labelName = trim((string)($label['label'] ?? ''));
            $labelValue = trim((string)($label['value'] ?? ''));
            if ($labelValue !== '') $meta[] = ($labelName !== '' ? $labelName . ': ' : '') . $labelValue;
        }
        $description = trim(strip_tags((string)($ability['description'] ?? $ability['ability_description'] ?? $ability['desc'] ?? '')));
        $result[] = [
            'type' => '',
            'key' => trim((string)($ability['ability_kb_key'] ?? $title)),
            'label' => $title,
            'qty' => 1,
            'meta' => implode(' • ', $meta),
            'desc' => $description,
            'description' => $description,
        ];
        if (count($result) >= 8) {
            break;
        }
    }
    return $result;
}

function af_charactersheets_arpg_build_ability_labels(array $ability): array
{
    $resolveLabel = static function (string $dict, string $rawValue): string {
        $value = trim($rawValue);
        if ($value === '') {
            return '';
        }

        if (function_exists('af_kb_arpg_inline_label')) {
            $ru = trim((string)af_kb_arpg_inline_label($dict, $value, true));
            if ($ru !== '' && $ru !== $value) {
                return $ru;
            }
            $en = trim((string)af_kb_arpg_inline_label($dict, $value, false));
            if ($en !== '') {
                return $en;
            }
        }

        return $value;
    };

    $labels = [];
    $fieldMap = [
        'Тип' => ['type', 'ability_type'],
        'Подтип' => ['subtype', 'ability_subtype'],
        'Слот' => ['slot', 'ability_slot'],
        'Тип урона' => ['damage_type', 'ability_damage_type'],
        'Цель' => ['target', 'targeting', 'ability_targeting'],
        'Дальность' => ['range'],
        'Схема расчёта' => ['formula_profile'],
    ];
    foreach ($fieldMap as $label => $keys) {
        foreach ($keys as $key) {
            $value = trim((string)($ability[$key] ?? ''));
            if ($value === '' || $value === '0') {
                continue;
            }
            $dict = $key === 'target' ? 'targeting' : $key;
            if ($dict === 'ability_type') {
                $dict = 'type';
            } elseif ($dict === 'ability_subtype') {
                $dict = 'subtype';
            } elseif ($dict === 'ability_slot') {
                $dict = 'slot';
            } elseif ($dict === 'ability_damage_type') {
                $dict = 'damage_type';
            } elseif ($dict === 'ability_targeting') {
                $dict = 'targeting';
            }
            $labels[] = [
                'label' => $label,
                'value' => $resolveLabel($dict, $value),
            ];
            break;
        }
    }
    $cooldown = trim((string)($ability['cooldown_value'] ?? ''));
    if ($cooldown !== '') {
        $labels[] = ['label' => 'Кулдаун', 'value' => $cooldown . ' ходов персонажа'];
    }
    $cost = trim((string)($ability['cost_value'] ?? ''));
    if ($cost !== '') {
        $resource = $resolveLabel('resource', (string)($ability['cost_resource'] ?? ''));
        $labels[] = ['label' => 'Стоимость', 'value' => $cost . ($resource !== '' ? ' · ' . $resource : '')];
    }
    return $labels;
}

function af_charactersheets_arpg_build_effect_lines(array $ability): array
{
    $effects = is_array($ability['effects'] ?? null) ? (array)$ability['effects'] : [];
    $lines = [];
    foreach ($effects as $effect) {
        if (!is_array($effect)) continue;
        $type = trim((string)($effect['effect_type'] ?? $effect['kind'] ?? ''));
        if ($type === '') continue;
        $label = function_exists('af_kb_get_arpg_mechanics_option_label')
            ? af_kb_get_arpg_mechanics_option_label('ability_effect_type', $type, true) : $type;
        $parts = [];
        $value = array_key_exists('value', $effect) && is_scalar($effect['value']) ? trim((string)$effect['value']) : '';
        if ($value !== '') $parts[] = $value . ($type === 'shield' ? ' прочности' : '');
        foreach ([['status_key', 'status_def'], ['resource_key', 'ability_resource'], ['damage_type', 'ability_damage_type'], ['target', 'ability_targeting'], ['operation', 'ability_effect_operation'], ['formula_profile', 'formula_profile']] as $spec) {
            $raw = trim((string)($effect[$spec[0]] ?? ''));
            if ($raw === '') continue;
            $parts[] = function_exists('af_kb_get_arpg_mechanics_option_label') ? af_kb_get_arpg_mechanics_option_label($spec[1], $raw, true) : $raw;
        }
        $statKey = trim((string)($effect['stat_key'] ?? ''));
        if ($statKey !== '') $parts[] = function_exists('af_kb_arpg_character_stat_label') ? af_kb_arpg_character_stat_label($statKey) : (function_exists('af_kb_character_stat_label') ? af_kb_character_stat_label($statKey, true) : $statKey);
        $element = trim((string)($effect['element'] ?? ''));
        if ($element !== '') $parts[] = function_exists('af_kb_character_profile_resolved_value') ? af_kb_character_profile_resolved_value('character_element', $element, true) : $element;
        $duration = trim((string)($effect['duration_value'] ?? ''));
        if ($duration !== '') {
            $parts[] = $duration . ' ходов цели';
        }
        if (trim((string)($effect['notes'] ?? '')) !== '') $parts[] = trim((string)$effect['notes']);
        $lines[] = $label . ($parts ? ': ' . implode(' · ', $parts) : '');
    }
    if (!$lines) {
        foreach (['damage' => 'Урон', 'heal' => 'Лечение', 'shield' => 'Щит'] as $key => $label) {
            $value = trim((string)($ability[$key . '_value'] ?? ''));
            if ($value !== '' && (!is_numeric($value) || (float)$value != 0.0)) $lines[] = $label . ': ' . $value;
        }
    }
    return $lines;
}

function af_charactersheets_arpg_read_numeric_stat(array $character_stats, array $sheet_view, string $statKey, array $paths = []): float
{
    $raw = $character_stats[$statKey] ?? null;
    if ($raw !== null && $raw !== '') {
        if (is_numeric($raw)) {
            return (float)$raw;
        }
        $normalized = str_replace([',', ' '], ['.', ''], trim((string)$raw));
        if (is_numeric($normalized)) {
            return (float)$normalized;
        }
    }

    foreach ($paths as $path) {
        $value = af_charactersheets_deep_get($sheet_view, (string)$path, null);
        if ($value === null || $value === '') {
            continue;
        }
        if (is_numeric($value)) {
            return (float)$value;
        }
        $normalized = str_replace([',', ' '], ['.', ''], trim((string)$value));
        if (is_numeric($normalized)) {
            return (float)$normalized;
        }
    }

    return 0.0;
}

function af_charactersheets_arpg_parse_scalar_value($raw): float
{
    if ($raw === null || $raw === '') {
        return 0.0;
    }
    if (is_numeric($raw)) {
        return (float)$raw;
    }
    $normalized = preg_replace('/[^0-9,\.\-]/', '', (string)$raw);
    if (!is_string($normalized) || $normalized === '' || $normalized === '-' || $normalized === '.' || $normalized === ',') {
        return 0.0;
    }
    $normalized = str_replace(',', '.', $normalized);
    return is_numeric($normalized) ? (float)$normalized : 0.0;
}

function af_charactersheets_arpg_pick_first_ability_scalar(array $ability, array $keys): float
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $ability)) {
            continue;
        }
        $value = af_charactersheets_arpg_parse_scalar_value($ability[$key]);
        if ($value != 0.0) {
            return $value;
        }
    }
    return 0.0;
}

function af_charactersheets_arpg_resolve_ability_scaling_stat(array $ability, array $statMap): float
{
    $damageType = strtolower(trim((string)($ability['damage_type'] ?? $ability['ability_damage_type'] ?? '')));
    $formulaProfile = strtolower(trim((string)($ability['formula_profile'] ?? '')));
    if ($damageType === 'anemo' || $damageType === 'geo' || $damageType === 'dendro' || strpos($formulaProfile, 'mastery') !== false) {
        return (float)($statMap['em'] ?? 0.0);
    }
    if ($damageType === 'physical') {
        return (float)($statMap['atk'] ?? 0.0);
    }
    return (float)($statMap['atk'] ?? 0.0);
}

function af_charactersheets_arpg_build_formula_profile_applied(array $ability, array $character_stats, array $sheet_view): array
{
    $profileKey = trim((string)($ability['formula_profile'] ?? ''));
    if ($profileKey === '') {
        return [];
    }

    $entry = [];
    if (function_exists('af_kb_get_arpg_mechanics_options')) {
        foreach ((array)af_kb_get_arpg_mechanics_options('formula_profile') as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (trim((string)($row['key'] ?? '')) === $profileKey) {
                $entry = $row;
                break;
            }
        }
    }

    $calcFamily = trim((string)($entry['calc_family'] ?? $entry['group'] ?? 'utility'));
    $durationSupported = (int)($entry['duration_supported'] ?? 0) === 1;
    $durationValue = trim((string)($ability['duration_value'] ?? $ability['duration'] ?? ''));

    $statMap = [
        'hp' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_hp', ['mechanics.hp_total']),
        'atk' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_attack_power', ['mechanics.damage_bonus']),
        'def' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_defense', ['mechanics.ac_total']),
        'em' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_elemental_mastery', ['character_computed_state.resources.mastery']),
        'damage_bonus' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_element_damage_bonus', ['character_computed_state.resources.element_damage_bonus']),
        'crit_dmg' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_crit_damage', ['character_computed_state.fixed_bonuses.crit_dmg', 'character_computed_state.resources.crit_dmg']),
        'healing_bonus' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_healing_bonus', ['character_computed_state.resources.healing_bonus']),
        'shield_bonus' => af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_shield_strength', ['character_computed_state.resources.shield_strength', 'mechanics.shield_bonus']),
    ];

    $damageValue = af_charactersheets_arpg_pick_first_ability_scalar($ability, ['damage_value', 'value']);
    $healValue = af_charactersheets_arpg_pick_first_ability_scalar($ability, ['heal_value', 'value']);
    $shieldValue = af_charactersheets_arpg_pick_first_ability_scalar($ability, ['shield_value', 'value']);
    $genericValue = af_charactersheets_arpg_pick_first_ability_scalar($ability, ['value', 'damage_value', 'heal_value', 'shield_value']);
    $scaleStat = af_charactersheets_arpg_resolve_ability_scaling_stat($ability, $statMap);
    $duration = af_charactersheets_arpg_parse_scalar_value($durationValue);
    $lines = [];

    if (strpos($profileKey, 'damage_') === 0 || $calcFamily === 'damage') {
        $base = 0.0;
        if ($profileKey === 'damage_percent') {
            $base = $scaleStat * ($damageValue / 100);
        } elseif ($profileKey === 'damage_hybrid_flat') {
            $base = $damageValue + ($scaleStat * 0.35);
        } elseif ($profileKey === 'damage_hybrid_percent') {
            $base = ($scaleStat * ($damageValue / 100)) + ((float)$statMap['em'] * 0.25);
        } else {
            $base = $damageValue + ($scaleStat * 0.2);
        }
        $withBonus = $base * (1 + ((float)$statMap['damage_bonus'] / 100));
        $lines[] = 'Эффект: Урон ' . af_charactersheets_arpg_format_value(max(0, round($withBonus)));
        if ((float)$statMap['crit_dmg'] > 0) {
            $critHit = $withBonus * (1 + ((float)$statMap['crit_dmg'] / 100));
            $lines[] = 'Крит. урон: ' . af_charactersheets_arpg_format_value(max(0, round($critHit)));
        }
    } elseif (strpos($profileKey, 'shield_') === 0 || $calcFamily === 'shield') {
        $baseStat = (float)$statMap['hp'] > 0 ? (float)$statMap['hp'] : ((float)$statMap['def'] > 0 ? (float)$statMap['def'] : (float)$statMap['atk']);
        $base = $profileKey === 'shield_percent'
            ? ($baseStat * ($shieldValue / 100))
            : ($shieldValue + ($baseStat * 0.4));
        $total = $base * (1 + ((float)$statMap['shield_bonus'] / 100));
        $lines[] = 'Эффект: Прочность щита ' . af_charactersheets_arpg_format_value(max(0, round($total)));
    } elseif (strpos($profileKey, 'heal_') === 0 || $calcFamily === 'heal') {
        $baseStat = (float)$statMap['atk'] > 0 ? (float)$statMap['atk'] : (float)$statMap['hp'];
        $base = $profileKey === 'heal_percent'
            ? ($baseStat * ($healValue / 100))
            : ($healValue + ($baseStat * 0.25));
        $total = $base * (1 + ((float)$statMap['healing_bonus'] / 100));
        $lines[] = 'Эффект: Лечение ' . af_charactersheets_arpg_format_value(max(0, round($total)));
    } elseif ($profileKey === 'buff_percent') {
        $lines[] = 'Эффект: Бафф +' . af_charactersheets_arpg_format_value($genericValue, '%');
    } elseif ($profileKey === 'buff_flat') {
        $lines[] = 'Эффект: Бафф +' . af_charactersheets_arpg_format_value($genericValue);
    } elseif ($profileKey === 'debuff_percent') {
        $lines[] = 'Эффект: Дебафф −' . af_charactersheets_arpg_format_value($genericValue, '%');
    } elseif ($profileKey === 'debuff_flat') {
        $lines[] = 'Эффект: Дебафф −' . af_charactersheets_arpg_format_value($genericValue);
    } elseif ($profileKey === 'control_fixed') {
        $controlDuration = $duration > 0 ? $duration : $genericValue;
        $lines[] = 'Эффект: Контроль ' . af_charactersheets_arpg_format_value(max(0, $controlDuration), ' сек.');
    } elseif ($profileKey === 'mobility_fixed') {
        $lines[] = 'Эффект: Мобильность +' . af_charactersheets_arpg_format_value($genericValue, '%');
    } elseif ($profileKey === 'utility_fixed') {
        $lines[] = 'Эффект: Утилитарный эффект ' . af_charactersheets_arpg_format_value($genericValue);
    } elseif ($profileKey === 'passive_percent') {
        $lines[] = 'Эффект: Пассивный бонус +' . af_charactersheets_arpg_format_value($genericValue, '%');
    } elseif ($profileKey === 'passive_flat') {
        $lines[] = 'Эффект: Пассивный бонус +' . af_charactersheets_arpg_format_value($genericValue);
    } elseif ($profileKey === 'passive_conditional') {
        $desc = trim((string)($ability['description'] ?? $ability['ability_description'] ?? ''));
        $lines[] = 'Эффект: Условная пассивка' . ($desc !== '' ? ' — ' . $desc : '');
    } else {
        $title = trim((string)($entry['title'] ?? 'Эффект'));
        $lines[] = 'Эффект: ' . ($title !== '' ? $title : 'Специальное действие');
    }

    if ($durationSupported && $durationValue !== '') {
        $lines[] = 'Длительность: ' . $durationValue;
    }

    return $lines;
}

function af_charactersheets_arpg_normalize_ability_card(array $ability, array $character_stats = [], array $sheet_view = [], array $fallback = []): array
{
    $title = trim((string)($ability['title'] ?? $ability['ability_name'] ?? $ability['name'] ?? $fallback['title'] ?? ''));
    $description = trim(strip_tags((string)($ability['description'] ?? $ability['ability_description'] ?? $ability['desc'] ?? $ability['ability_desc'] ?? $fallback['description'] ?? '')));
    $icon = trim((string)($ability['icon'] ?? $ability['icon_url'] ?? $ability['image'] ?? $fallback['icon'] ?? ''));
    $labels = af_charactersheets_arpg_build_ability_labels($ability);
    if (!$labels && is_array($fallback['labels'] ?? null)) {
        $labels = (array)$fallback['labels'];
    }

    $hasStructuredEffects = false;
    foreach ((array)($ability['effects'] ?? []) as $effect) {
        if (is_array($effect) && trim((string)($effect['effect_type'] ?? $effect['kind'] ?? '')) !== '') {
            $hasStructuredEffects = true;
            break;
        }
    }
    // The profile evaluator consumes legacy top-level values. Structured
    // effects are the source of truth and must not be duplicated by it.
    $appliedProfile = $hasStructuredEffects ? [] : af_charactersheets_arpg_build_formula_profile_applied($ability, $character_stats, $sheet_view);

    return [
        'title' => $title !== '' ? $title : '—',
        'description' => $description,
        'desc' => $description,
        'icon' => $icon,
        'labels' => $labels,
        'applied_profile' => $appliedProfile,
        'effects' => af_charactersheets_arpg_build_effect_lines($ability),
    ];
}

function af_charactersheets_build_arpg_cards_html(array $items, string $empty_label): string
{
    if (!$items) {
        return '<div class="af-cs-muted">' . htmlspecialchars_uni($empty_label) . '</div>';
    }

    $html = '';
    foreach ($items as $item) {
        $title = htmlspecialchars_uni((string)($item['label'] ?? '—'));
        $meta = [];
        if (!empty($item['slot'])) {
            $meta[] = 'slot: ' . (string)$item['slot'];
        }
        if (!empty($item['type'])) {
            $meta[] = (string)$item['type'];
        }
        $qty = (int)($item['qty'] ?? 1);
        if ($qty > 1) {
            $meta[] = 'x' . $qty;
        }
        if (!empty($item['meta'])) {
            $meta[] = (string)$item['meta'];
        }
        $description = trim((string)($item['desc'] ?? ''));

        $html .= '<article class="af-cs-arpg-card">'
            . '<h3>' . $title . '</h3>'
            . '<div class="af-cs-muted">' . htmlspecialchars_uni(implode(' • ', $meta)) . '</div>'
            . ($description !== '' ? '<p class="af-cs-muted">' . htmlspecialchars_uni($description) . '</p>' : '')
            . '</article>';
    }

    return $html;
}

function af_charactersheets_arpg_format_value($value, string $suffix = ''): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    if (is_numeric($value)) {
        $number = (float)$value;
        if (floor($number) === $number) {
            return number_format((int)$number, 0, '.', ' ') . $suffix;
        }
        return number_format($number, 1, '.', ' ') . $suffix;
    }
    return trim((string)$value) !== '' ? (string)$value : '—';
}

function af_charactersheets_arpg_pick_stat(array $sheet_view, array $paths, string $fallback = '—'): string
{
    foreach ($paths as $path) {
        $value = af_charactersheets_deep_get($sheet_view, $path, null);
        if ($value !== null && $value !== '') {
            return af_charactersheets_arpg_format_value($value);
        }
    }
    return $fallback;
}

function af_charactersheets_arpg_is_dice_notation(string $value): bool
{
    $normalized = strtolower(trim($value));
    if ($normalized === '') {
        return false;
    }

    return (bool)preg_match('/^\d+d\d+(?:\s*[+\-]\s*\d+)?$/', $normalized);
}

function af_charactersheets_arpg_stat_from_sources(
    array $character_stats,
    string $character_stat_key,
    array $sheet_view,
    array $sheet_paths = [],
    bool $allow_dice = false
): string {
    $kbValue = $character_stats[$character_stat_key] ?? null;
    if ($kbValue !== null && $kbValue !== '') {
        $formatted = af_charactersheets_arpg_format_value($kbValue);
        if ($allow_dice || !af_charactersheets_arpg_is_dice_notation($formatted)) {
            return $formatted;
        }
    }

    foreach ($sheet_paths as $path) {
        $value = af_charactersheets_deep_get($sheet_view, (string)$path, null);
        if ($value === null || $value === '') {
            continue;
        }
        $formatted = af_charactersheets_arpg_format_value($value);
        if (!$allow_dice && af_charactersheets_arpg_is_dice_notation($formatted)) {
            continue;
        }
        return $formatted;
    }

    return '—';
}

function af_charactersheets_arpg_debug_trace_enabled(): bool
{
    global $mybb;

    return isset($mybb) && (string)$mybb->get_input('afcs_trace') === '1';
}

function af_charactersheets_arpg_payload_is_canonical(array $character_source): bool
{
    $payload = (array)($character_source['payload'] ?? []);
    $meta = (array)($payload['meta'] ?? []);

    // KB/ATF character.contract.v1 declares its mode in character_meta.mechanic.
    // An Accuracy-only payload must not depend on unrelated legacy stat keys.
    if (($meta['mechanic'] ?? '') === 'arpg') {
        return true;
    }

    $schemaCandidates = [
        (string)($meta['schema'] ?? ''),
        (string)($meta['rules_schema'] ?? ''),
        (string)($meta['type_profile'] ?? ''),
        (string)($meta['mechanic_profile'] ?? ''),
    ];

    foreach ($schemaCandidates as $candidate) {
        $candidate = strtolower(trim($candidate));
        if ($candidate === '') {
            continue;
        }
        if (strpos($candidate, 'af_kb.arpg') !== false || strpos($candidate, 'arpg') !== false) {
            return true;
        }
    }

    $stats = (array)($payload['stats'] ?? []);
    foreach ([
        'character_attack_power',
        'character_defense',
        'character_elemental_mastery',
        'character_element_damage_bonus',
        'character_shield_strength',
    ] as $canonicalKey) {
        if (array_key_exists($canonicalKey, $stats)) {
            return true;
        }
    }

    return false;
}

function af_charactersheets_arpg_pick_element_label(array $atf_index, array $sheet_view): string
{
    $element = trim((string)af_charactersheets_pick_field_value($atf_index, ['character_element', 'element', 'affinity']));
    if ($element !== '') {
        $entry = af_charactersheets_kb_get_entry('arpg_element', $element);
        $title = trim(af_charactersheets_kb_pick_text($entry, 'title'));
        return $title !== '' ? $title : $element;
    }

    $fromCtx = trim((string)af_charactersheets_deep_get($sheet_view, 'ctx.aggregate.arpg.element', ''));
    if ($fromCtx !== '') {
        return $fromCtx;
    }

    return 'Стихия не выбрана';
}

function af_charactersheets_arpg_extract_entry_rules(array $entry): array
{
    if (!$entry) {
        return [];
    }

    $raw = [];
    $data = af_charactersheets_json_decode((string)($entry['data_json'] ?? ''));
    if (is_array($data) && $data) {
        $raw = $data;
    } else {
        $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
        if (is_array($meta['rules'] ?? null)) {
            $raw = (array)$meta['rules'];
        }
    }

    if (function_exists('af_kb_extract_rules_for_consumer')) {
        $extract = af_kb_extract_rules_for_consumer($entry, 'charactersheets');
        if (!empty($extract['supported']) && is_array($extract['rules'] ?? null)) {
            $raw = array_replace($raw, (array)$extract['rules']);
        }
    }

    if (function_exists('af_kb_arpg_extract_rules_leaf')) {
        $raw = af_kb_arpg_extract_rules_leaf((array)$raw);
    } elseif (is_array($raw['rules'] ?? null)) {
        $raw = (array)$raw['rules'];
    }

    return is_array($raw) ? $raw : [];
}

function af_charactersheets_arpg_resolve_kb_entry_flexible(string $type, string $rawValue): array
{
    global $db;

    $rawValue = trim($rawValue);
    if ($type === '' || $rawValue === '') {
        return ['entry' => [], 'resolved_key' => '', 'resolved_by' => 'empty'];
    }

    $direct = af_charactersheets_kb_get_entry($type, $rawValue);
    if (!empty($direct['id'])) {
        return ['entry' => $direct, 'resolved_key' => (string)($direct['key'] ?? $rawValue), 'resolved_by' => 'direct.key'];
    }

    if (ctype_digit($rawValue) && is_object($db) && $db->table_exists('af_kb_entries')) {
        $byId = $db->fetch_array($db->simple_select(
            'af_kb_entries',
            '*',
            'id=' . (int)$rawValue . " AND type='" . $db->escape_string($type) . "' AND active=1",
            ['limit' => 1]
        ));
        if (is_array($byId) && !empty($byId['id'])) {
            return ['entry' => $byId, 'resolved_key' => (string)($byId['key'] ?? ''), 'resolved_by' => 'direct.id'];
        }
    }

    $normalizedRaw = function_exists('my_strtolower') ? my_strtolower($rawValue) : strtolower($rawValue);
    foreach (af_charactersheets_get_kb_entries_by_type($type) as $entry) {
        $entryKey = trim((string)($entry['key'] ?? ''));
        $entryTitle = trim(af_charactersheets_kb_pick_text($entry, 'title'));
        $entryKeyNorm = function_exists('my_strtolower') ? my_strtolower($entryKey) : strtolower($entryKey);
        $entryTitleNorm = function_exists('my_strtolower') ? my_strtolower($entryTitle) : strtolower($entryTitle);
        if ($entryKeyNorm === $normalizedRaw || $entryTitleNorm === $normalizedRaw) {
            return ['entry' => $entry, 'resolved_key' => $entryKey, 'resolved_by' => $entryKeyNorm === $normalizedRaw ? 'scan.key' : 'scan.title'];
        }
    }

    return ['entry' => [], 'resolved_key' => '', 'resolved_by' => 'not_found'];
}

function af_charactersheets_arpg_resolve_stat_definition(string $type, string $key, bool $linked): array
{
    global $db;
    if (!$linked || !function_exists('af_kb_arpg_acs_source')) {
        $selection = af_charactersheets_arpg_resolve_kb_entry_flexible($type,$key);
        return $selection + ['rules'=>af_charactersheets_arpg_extract_entry_rules($selection['entry'])];
    }
    $missing = ['entry'=>[],'resolved_key'=>'','resolved_by'=>'not_found','rules'=>[]];
    $where = af_charactersheets_arpg_definition_where($type,$key);
    if ($where === null) return $missing;
    $row = $db->fetch_array($db->simple_select('af_kb_entries','*',$where,['limit'=>1]));
    if (!$row || empty($row['active']) || !af_kb_entry_visible_in_context($row,'entry',af_kb_can_edit())) return $missing;
    $issues = [];
    $source = af_kb_arpg_acs_source($row,$issues);
    if ($issues || ($source['rules']['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA) return $missing;
    return ['entry'=>$row,'resolved_key'=>(string)$row['key'],'resolved_by'=>'direct.key','rules'=>$source['rules']];
}

function af_charactersheets_arpg_merge_rule_collections(array $initial, array $ruleSources): array
{
    $merged = $initial;
    foreach ($ruleSources as $rules) {
        if (!is_array($rules)) {
            continue;
        }
        foreach (['resistances', 'weaknesses', 'resources'] as $bucket) {
            foreach ((array)($rules[$bucket] ?? []) as $key => $value) {
                if (is_int($key)) {
                    $key = trim((string)$value);
                    $value = 1;
                }
                $key = trim((string)$key);
                if ($key !== '') {
                    $merged[$bucket][$key] = (float)($merged[$bucket][$key] ?? 0) + (float)$value;
                }
            }
        }
        foreach (['immunities', 'abilities', 'skills', 'proficiencies'] as $bucket) {
            foreach ((array)($rules[$bucket] ?? []) as $value) {
                $key = is_array($value) ? trim((string)($value['key'] ?? $value['id'] ?? '')) : trim((string)$value);
                if ($key !== '') {
                    $merged[$bucket][$key] = $value;
                }
            }
        }
        foreach ((array)($rules['grants'] ?? []) as $grant) {
            if (is_array($grant)) {
                $merged['grants'][] = $grant;
            }
        }
    }
    return $merged;
}

/** Public mechanics API for future loot/reward resolvers. */
function af_charactersheets_arpg_final_luck(array $characterStats): float
{
    return (float)($characterStats['character_luck'] ?? 0);
}

function af_charactersheets_arpg_resolve_profile_option(array $atf_index, string $field, string $rawValue): array
{
    $rawValue = trim($rawValue);
    if ($rawValue === '') {
        return ['raw' => '', 'label' => '', 'icon_url' => ''];
    }

    $kbTypeMap = [
        'character_race' => 'arpg_origin',
        'character_origin' => 'arpg_origin',
        'character_origin_variant' => 'arpg_origin_variant',
        'character_class' => 'arpg_archetype',
        'character_archetype' => 'arpg_archetype',
        'character_faction' => 'arpg_faction',
        'character_element' => 'arpg_element',
    ];
    $mechanicsMap = [
        'character_gen' => 'character_gender',
    ];

    $label = '';
    $iconUrl = '';

    if (function_exists('af_kb_character_profile_resolved_value')) {
        $resolved = trim((string)af_kb_character_profile_resolved_value($field, $rawValue, true));
        if ($resolved !== '') {
            $label = $resolved;
        }
    }

    $kbType = (string)($kbTypeMap[$field] ?? '');
    if ($kbType !== '') {
        $resolvedEntry = af_charactersheets_kb_resolve_entry($kbType, $rawValue);
        $entry = (array)($resolvedEntry['entry'] ?? []);

        if ($label === '') {
            $title = trim((string)($resolvedEntry['title'] ?? ''));
            if ($title === '') {
                $title = trim(af_charactersheets_kb_pick_text($entry, 'title'));
            }
            if ($title !== '') {
                $label = $title;
            }
        }

        if ($field === 'character_element') {
            $iconUrl = trim((string)($entry['icon_url'] ?? ''));
            if ($iconUrl === '' && function_exists('af_kb_get_entry_summary')) {
                $summary = (array)af_kb_get_entry_summary($kbType, $rawValue);
                $iconUrl = trim((string)($summary['icon_url'] ?? ''));
            }
        }
    }

    $mechanicsSet = (string)($mechanicsMap[$field] ?? '');
    if ($label === '' && $mechanicsSet !== '' && function_exists('af_kb_get_arpg_mechanics_option_label')) {
        $mechanicLabel = trim((string)af_kb_get_arpg_mechanics_option_label($mechanicsSet, $rawValue, true));
        if ($mechanicLabel !== '') {
            $label = $mechanicLabel;
        }
    }

    if ($label === '') {
        $fieldMeta = (array)($atf_index[$field] ?? []);
        $optionsRaw = trim((string)($fieldMeta['options'] ?? ''));
        if ($optionsRaw !== '') {
            if (function_exists('af_kb_resolve_atf_select_label')) {
                $resolvedLabel = trim((string)af_kb_resolve_atf_select_label($optionsRaw, $rawValue));
                if ($resolvedLabel !== '') {
                    $label = $resolvedLabel;
                }
            } elseif (function_exists('af_atf_parse_options')) {
                $parsed = (array)af_atf_parse_options($optionsRaw);
                $candidate = trim((string)($parsed[$rawValue] ?? ''));
                if ($candidate !== '') {
                    $label = $candidate;
                }
            }
        }
    }

    if ($label === '') {
        $label = $rawValue;
    }

    return [
        'raw' => $rawValue,
        'label' => $label,
        'icon_url' => $iconUrl,
    ];
}

function af_charactersheets_arpg_collect_weapon_data(array $build, int $uid = 0): array
{
    $slots = (array)(af_charactersheets_arpg_live_equipment_state($uid)['equipped'] ?? []);
    $weapon_slots = ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged'];
    $variants = [];
    $active = [];

    foreach ($weapon_slots as $slot_code) {
        $slot_item = (array)($slots[$slot_code] ?? []);
        $kb_type = af_charactersheets_get_inventory_item_type($slot_item);
        $kb_key = af_charactersheets_get_inventory_item_key($slot_item);
        if ($kb_type === '' || $kb_key === '') {
            continue;
        }

        $entry = af_charactersheets_kb_get_entry($kb_type, $kb_key);
        $title = trim(af_charactersheets_kb_pick_text($entry, 'title'));
        if ($title === '') {
            $title = $kb_key;
        }

        $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
        $rules = (array)($meta['rules'] ?? []);
        $weapon = (array)($rules['weapon'] ?? []);
        $ui = (array)($rules['ui'] ?? []);

        $variant = [
            'slot' => $slot_code,
            'title' => $title,
            'level' => (string)($weapon['level'] ?? $rules['level'] ?? ''),
            'base_attack' => af_charactersheets_arpg_format_value($weapon['base_attack'] ?? $weapon['attack'] ?? $rules['attack'] ?? null),
            'attack_percent' => af_charactersheets_arpg_format_value($weapon['damage_bonus'] ?? $rules['damage_bonus'] ?? null, '%'),
            'image' => trim((string)($ui['image'] ?? $ui['icon'] ?? '')),
            'type' => $kb_type,
            'key' => $kb_key,
        ];
        $variants[] = $variant;

        if (!$active) {
            $active = $variant;
        }
    }

    if (!$active && $variants) {
        $active = $variants[0];
    }

    return ['active' => $active, 'variants' => $variants];
}

function af_charactersheets_arpg_collect_artifacts_data(array $build, int $uid = 0): array
{
    $slots = (array)(af_charactersheets_arpg_live_equipment_state($uid)['equipped'] ?? []);
    $result = [];

    $appendArtifact = static function (array $item, string $source) use (&$result): void {
        $kb_type = af_charactersheets_get_inventory_item_type($item);
        $kb_key = af_charactersheets_get_inventory_item_key($item);
        if ($kb_type === '' || $kb_key === '') {
            return;
        }

        $entry = af_charactersheets_kb_get_entry($kb_type, $kb_key);
        if (!$entry) {
            return;
        }

        $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
        $rules = (array)($meta['rules'] ?? []);
        $itemRules = (array)($rules['item'] ?? []);
        $kind = strtolower(trim((string)($itemRules['item_kind'] ?? $itemRules['kind'] ?? '')));
        if ($kind !== 'artifact') {
            return;
        }

        $title = trim(af_charactersheets_kb_pick_text($entry, 'title'));
        if ($title === '') {
            $title = $kb_key;
        }

        $result[] = [
            'title' => $title,
            'level' => (string)($itemRules['level'] ?? $rules['level'] ?? ''),
            'main' => af_charactersheets_arpg_format_value($itemRules['main_stat'] ?? $rules['main_stat'] ?? ''),
            'sub' => af_charactersheets_arpg_format_value($itemRules['sub_stat'] ?? $rules['sub_stat'] ?? ''),
            'source' => $source,
        ];
    };

    foreach ($slots as $slotCode => $slotItem) {
        if (!is_array($slotItem)) {
            continue;
        }
        $appendArtifact($slotItem, 'slot:' . $slotCode);
    }
    return $result;
}

function af_charactersheets_build_arpg_view_model(array $sheet, array $sheet_view, array $atf_index, array $build = [], array $character_source = [], int $uid = 0, bool $includeAbilities = true, bool $includeInventoryCards = true): array
{
    global $mybb;

    if (!$build && !empty($sheet['build_json'])) {
        $build = af_charactersheets_normalize_build(
            af_charactersheets_json_decode((string)($sheet['build_json'] ?? ''))
        );
    }

    $mechanics = (array)($sheet_view['mechanics'] ?? []);
    $resources = (array)($sheet_view['character_computed_state']['resources'] ?? []);
    $resistances = (array)($sheet_view['character_computed_state']['resistances'] ?? []);
    $equipment_items = $includeAbilities && $includeInventoryCards ? af_charactersheets_arpg_collect_equipment_items($build, $uid) : [];
    $abilities_items = [];
    $character_profile = (array)(($character_source['payload'] ?? [])['profile'] ?? []);
    $has_kb_character = !empty(($character_source['entry'] ?? [])['id']);
    $character_stats = af_charactersheets_arpg_payload_is_canonical($character_source)
        ? (array)(($character_source['payload'] ?? [])['stats'] ?? [])
        : [];
    $character_abilities = (array)(($character_source['payload'] ?? [])['abilities'] ?? []);
    if ($includeAbilities && $includeInventoryCards && $has_kb_character) {
        $abilities_items = af_charactersheets_arpg_collect_character_contract_abilities($character_abilities);
    } elseif ($includeAbilities && $includeInventoryCards) {
        $abilities_items = af_charactersheets_arpg_collect_abilities($build, $sheet_view);
    }

    $identityParts = [];
    foreach ([
        (string)($character_profile['character_identity'] ?? $character_profile['character_origin'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_identity', 'identity', 'origin']))),
        (string)($character_profile['character_class'] ?? ''),
        (string)($character_profile['character_faction'] ?? ''),
        (string)($character_profile['character_path'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_path', 'path']))),
    ] as $part) {
        $part = trim((string)$part);
        if ($part !== '') {
            $identityParts[] = htmlspecialchars_uni($part);
        }
    }

    $rank = trim((string)($character_profile['character_rank'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['rank', 'character_rank']))));
    $path = trim((string)($character_profile['character_path'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['path', 'character_path']))));
    $level = (int)($sheet_view['level'] ?? 1);
    $sourceRules = [];
    if ($has_kb_character && function_exists('af_kb_arpg_acs_source')) {
        $sourceIssues = [];
        $sourceRules = af_kb_arpg_acs_source($character_source['entry'],$sourceIssues)['rules'];
        if ($sourceIssues) $sourceRules = [];
    }
    $statProfile = is_array($sourceRules['character_profile'] ?? null) ? $sourceRules['character_profile'] : [];
    if ($has_kb_character && !function_exists('af_kb_arpg_acs_source')) $statProfile = $character_profile;
    [$rawOrigin,$rawOriginVariant,$rawArchetype] = $has_kb_character ? array_map(
        static fn($value) => is_string($value) ? $value : '',
        [
            af_charactersheets_arpg_profile_choice($statProfile,'character_origin','character_race'),
            af_charactersheets_arpg_profile_choice($statProfile,'character_origin_variant'),
            af_charactersheets_arpg_profile_choice($statProfile,'character_archetype','character_class'),
        ]
    ) : [
        af_charactersheets_pick_field_value($atf_index, ['character_origin','character_race','race']),
        af_charactersheets_pick_field_value($atf_index, ['character_origin_variant','origin_variant']),
        af_charactersheets_pick_field_value($atf_index, ['character_archetype','character_class','archetype','class']),
    ];

    $originResolved = af_charactersheets_arpg_resolve_stat_definition('arpg_origin', $rawOrigin, $has_kb_character);
    $originRules = $originResolved['rules'];
    $originVariantResolved = af_charactersheets_arpg_resolve_stat_definition('arpg_origin_variant', $rawOriginVariant, $has_kb_character);
    $originVariantRules = $originVariantResolved['rules'];
    if ($rawOriginVariant !== '' && function_exists('af_kb_get_origin_parent_for_variant')) {
        $variantParent = af_kb_get_origin_parent_for_variant((string)($originVariantResolved['resolved_key'] ?? ''), true);
        if ((string)(($variantParent['origin'] ?? [])['key'] ?? '') !== (string)($originResolved['resolved_key'] ?? '')) {
            $originVariantResolved = ['entry' => [], 'resolved_key' => '', 'resolved_by' => 'parent_mismatch'];
            $originVariantRules = [];
        }
    }
    $archetypeResolved = af_charactersheets_arpg_resolve_stat_definition('arpg_archetype', $rawArchetype, $has_kb_character);
    $archetypeRules = $archetypeResolved['rules'];
    $epSources = [];
    foreach (['origin' => $originResolved, 'archetype' => $archetypeResolved, 'origin_variant' => $originVariantResolved] as $kind => $resolved) {
        if ($resolved['resolved_key'] === '') continue;
        $source = af_charactersheets_ep_source($resolved['entry'], $kind . ':' . $resolved['resolved_key'], $kind);
        if ($source !== null) $epSources[] = $source;
    }
    $equipmentRuleSources = af_charactersheets_arpg_collect_equipment_rule_sources($build, $uid, $epSources);
    $talentFacts = ['race'=>$originResolved['resolved_key'],'class'=>$archetypeResolved['resolved_key'],'level'=>$level,
        'tid'=>(int)($sheet['tid'] ?? 0),'sheet_id'=>(int)($sheet['id'] ?? 0)];
    $talentRuleSources = af_charactersheets_arpg_collect_talent_rule_sources($build, $uid, $epSources, $talentFacts);
    $energy = af_charactersheets_calculate_max_ep($epSources, $sourceRules);
    $manualStats = (array)($sourceRules['character_stats'] ?? []);
    if (function_exists('af_kb_build_arpg_character_stats_from_sources')) {
        $projection = af_charactersheets_arpg_base_projection(
            ['character_level'=>$level], $manualStats, $originRules, $originVariantRules, $archetypeRules
        );
        $computedKbStats = $projection['computed'];
        $character_stats = $projection['stats'];
    } else {
        $computedKbStats = af_charactersheets_arpg_build_stats_from_kb($originRules, $archetypeRules, $level, $originVariantRules);
        $character_stats = af_charactersheets_arpg_merge_runtime_stats($character_stats, $computedKbStats);
    }

    $baseStats = $character_stats;
    $character_stats = af_charactersheets_arpg_apply_equipment_rules($character_stats, $equipmentRuleSources);
    $equippedStats = $character_stats;
    $character_stats = af_charactersheets_arpg_apply_equipment_rules($character_stats, $talentRuleSources);
    // A modifier alone cannot stand in for a missing base source in ACS.
    if (isset($projection)) {
        foreach (['character_accuracy','character_status_resist'] as $field) {
            if (!array_key_exists($field,$baseStats)) unset($character_stats[$field]);
        }
    }
    if ($has_kb_character && af_is_addon_enabled('advancedcombatsystem') && af_is_addon_enabled('characterworkflow')) {
        require_once __DIR__.'/talent_requirements.php';
        require_once __DIR__.'/development_modifiers.php';
        $developmentFacts = af_cs_talent_build_facts($talentFacts,[],true);
        $typedTalents = array_values(array_filter($epSources,static fn(array $source): bool => $source['kind'] === 'talent'));
        $development = af_cs_apply_development_modifiers($character_stats,$typedTalents,$developmentFacts['specialization_inputs'] ?? []);
        $character_stats = $development['stats'];
        $specializationEnergy = af_cs_specialization_ep_sources($developmentFacts['specialization_inputs'] ?? []);
        if ($specializationEnergy) $energy = af_charactersheets_calculate_max_ep([...$epSources,...$specializationEnergy],$sourceRules);
    }
    $statSources = [];
    if (function_exists('af_kb_build_arpg_character_stats_from_sources')) {
        $profile = ['character_level'=>$level];
        foreach ([
            'Происхождение'=>[$originRules, [], []],
            'Разновидность'=>[[], $originVariantRules, []],
            'Архетип'=>[[], [], $archetypeRules],
        ] as $label=>$definitions) {
            $contribution = af_kb_build_arpg_character_stats_from_sources($profile, [], ...$definitions);
            $sourceDefinition = $definitions[0]+$definitions[1]+$definitions[2];
            foreach ($contribution as $field=>$value) {
                $explicitStatus = $field==='character_status_resist'
                    && (isset($sourceDefinition['status_resistance_base']) || isset($sourceDefinition['status_resist_base']));
                if ($value != 0 || $field==='character_accuracy' || $explicitStatus) $statSources[$field][] = $label;
            }
        }
        foreach ($character_stats as $field=>$value) {
            if ($field === 'character_accuracy' && is_numeric($manualStats[$field] ?? null)) {
                $statSources[$field] = ['Корректировка персонажа в KB'];
            } elseif (($computedKbStats[$field] ?? null) !== ($baseStats[$field] ?? null)) {
                $statSources[$field][] = 'Корректировка персонажа в KB';
            }
            if (($equippedStats[$field] ?? null) !== ($baseStats[$field] ?? null)) $statSources[$field][] = 'Экипировка';
            if ($value !== ($equippedStats[$field] ?? null)) $statSources[$field][] = 'Таланты';
        }
    }
    $ruleCollections = af_charactersheets_arpg_merge_rule_collections(
        ['resources' => $resources],
        array_map(static fn($rules) => array_diff_key($rules, ['resistances'=>true,'resists'=>true]),
            array_merge([$originRules, $originVariantRules, $archetypeRules], $equipmentRuleSources, $talentRuleSources))
    );
    $resources = (array)($ruleCollections['resources'] ?? []);
    $resistanceRows = $resistanceIssues = [];
    if (function_exists('af_kb_arpg_character_resistances')) {
        $resistanceSources = [
            ['id'=>'Персонаж в KB','rules'=>$sourceRules],
            ['id'=>'Происхождение','rules'=>$originRules],
            ['id'=>'Разновидность','rules'=>$originVariantRules],
            ['id'=>'Архетип','rules'=>$archetypeRules],
        ];
        foreach ($equipmentRuleSources as $itemRules) $resistanceSources[] = ['id'=>'Экипировка','rules'=>$itemRules];
        foreach ($talentRuleSources as $talentRules) $resistanceSources[] = ['id'=>'Таланты','rules'=>$talentRules];
        $resistanceRows = af_kb_arpg_character_resistances($resistanceSources,$resistanceIssues);
        $resistances = array_map(static fn($row) => $row['value'], $resistanceRows);
    }
    $ruleCollections['resistances'] = $resistances;

    $chips = [];
    $chips[] = '<span class="af-cs-arpg-chip">Lv. ' . htmlspecialchars_uni((string)$level) . '</span>';
    if ($rank !== '') {
        $chips[] = '<span class="af-cs-arpg-chip">Rank: ' . htmlspecialchars_uni($rank) . '</span>';
    }
    if ($path !== '') {
        $chips[] = '<span class="af-cs-arpg-chip">Path: ' . htmlspecialchars_uni($path) . '</span>';
    }

    $primary_stats = af_charactersheets_collect_arpg_primary_stats($sheet_view);
    $rawElement = trim((string)($character_profile['character_element'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_element', 'element']))));
    $resolvedElement = af_charactersheets_arpg_resolve_profile_option($atf_index, 'character_element', $rawElement);
    $element = trim((string)($resolvedElement['label'] ?? ''));
    if ($element === '') {
        $element = af_charactersheets_arpg_pick_element_label($atf_index, $sheet_view);
    }
    $wallet_raw = (int)($sheet_view['credits'] ?? 0);
    $ability_tokens_raw = (int)($sheet_view['ability_tokens'] ?? 0);
    $wallet_display = function_exists('af_balance_format_credits') ? af_balance_format_credits($wallet_raw) : number_format($wallet_raw / 100, 2, '.', ' ');
    $ability_tokens_display = function_exists('af_balance_format_ability_tokens') ? af_balance_format_ability_tokens($ability_tokens_raw) : number_format($ability_tokens_raw / 100, 2, '.', ' ');
    $ability_symbol = (string)($mybb->settings['af_balance_ability_tokens_symbol'] ?? '♦');
    $weapon = $includeAbilities && $includeInventoryCards ? af_charactersheets_arpg_collect_weapon_data($build, $uid) : [];
    $artifacts = $includeAbilities && $includeInventoryCards ? af_charactersheets_arpg_collect_artifacts_data($build, $uid) : [];
    $activeAbilities = [];
    if ($includeAbilities && $has_kb_character) {
        foreach ($character_abilities as $ability) {
            if (!is_array($ability)) {
                continue;
            }
            $abilityType = trim((string)($ability['ability_type'] ?? $ability['type'] ?? 'active'));
            if ($abilityType === 'passive') {
                continue;
            }
            $card = af_charactersheets_arpg_normalize_ability_card($ability, $character_stats, $sheet_view);
            if ($card['title'] === '—') {
                continue;
            }
            $activeAbilities[] = $card;
        }
    } elseif ($includeAbilities) {
        foreach ((array)($build['abilities']['owned'] ?? []) as $abilityItem) {
            if (!is_array($abilityItem)) {
                continue;
            }
            $kb_type = af_charactersheets_get_inventory_item_type($abilityItem);
            $kb_key = af_charactersheets_get_inventory_item_key($abilityItem);
            if ($kb_type === '' || $kb_key === '') {
                continue;
            }
            $entry = af_charactersheets_kb_get_entry($kb_type, $kb_key);
            $title = trim(af_charactersheets_kb_pick_text($entry, 'title'));
            if ($title === '') {
                $title = $kb_key;
            }
            $description = trim(strip_tags(af_charactersheets_kb_pick_text($entry, 'description')));
            $activeAbilities[] = af_charactersheets_arpg_normalize_ability_card($entry, $character_stats, $sheet_view, [
                'title' => $title,
                'description' => $description,
                'icon' => trim((string)($entry['icon_url'] ?? '')),
            ]);
        }
    }
    $passiveAbilities = [];
    $passiveSources = $includeAbilities ? (array)($sheet_view['character_computed_state']['passive_abilities'] ?? []) : [];
    foreach ($passiveSources as $passive) {
        $title = trim((string)($passive['key'] ?? $passive['kind'] ?? ''));
        if ($title === '') {
            continue;
        }
        $passiveAbilities[] = [
            'title' => $title,
            'description' => 'Пассивная способность из вычисленного состояния персонажа',
        ];
    }
    if ($includeAbilities && $has_kb_character) {
        $passiveAbilities = [];
        foreach ($character_abilities as $ability) {
            if (!is_array($ability)) {
                continue;
            }
            $abilityType = trim((string)($ability['ability_type'] ?? $ability['type'] ?? ''));
            if ($abilityType !== 'passive') {
                continue;
            }
            $card = af_charactersheets_arpg_normalize_ability_card($ability, $character_stats, $sheet_view);
            if ($card['title'] === '—') {
                continue;
            }
            $passiveAbilities[] = $card;
        }
    }

    $elementSlug = function_exists('my_strtolower') ? my_strtolower($element) : strtolower($element);
    $stats_panel = [
        ['label' => 'Здоровье', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_hp', $sheet_view, ['mechanics.hp_total'])],
        ['label' => 'Защита', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_defense', $sheet_view, ['mechanics.ac_total'])],
        ['label' => 'Сила атаки', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_attack_power', $sheet_view, ['mechanics.damage_bonus'])],
        ['label' => 'Точность', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_accuracy', [])],
        ['label' => 'Скорость', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_speed', $sheet_view, ['mechanics.speed_total'])],
        ['label' => 'Шанс крита', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_crit_rate', $sheet_view, ['character_computed_state.fixed_bonuses.crit_rate'])],
        ['label' => 'Крит. урон', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_crit_damage', $sheet_view, ['character_computed_state.fixed_bonuses.crit_dmg', 'character_computed_state.resources.crit_dmg'])],
        ['label' => 'Мастерство стихий', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_elemental_mastery', $sheet_view, ['character_computed_state.resources.mastery'])],
        ['label' => 'Бонус стихийного урона', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_element_damage_bonus', $sheet_view, [
            'character_computed_state.resources.bonus_' . $elementSlug . '_damage',
            'character_computed_state.resources.element_damage_bonus',
        ])],
        ['label' => 'Бонус лечения', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_healing_bonus', $sheet_view, ['character_computed_state.resources.healing_bonus'])],
        ['label' => 'Бонус щита', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_shield_strength', $sheet_view, ['character_computed_state.resources.shield_strength', 'mechanics.shield_bonus'])],
        ['label' => 'Шанс наложения статуса', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_status_hit', $sheet_view, ['character_computed_state.resources.status_hit'])],
        ['label' => 'Сопротивление статусам', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_status_resist', [], [])],
        ['label' => 'Удача', 'value' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_luck', $sheet_view, ['character_computed_state.resources.luck'])],
    ];

    if (function_exists('af_kb_arpg_character_stat_registry')) {
        $fieldsByLabel = array_column(af_kb_arpg_character_stat_registry(),'vm_field','label');
        foreach ($stats_panel as &$row) {
            $field = $fieldsByLabel[$row['label']] ?? null;
            $row['sources'] = $statSources[$field ?? ''] ?? ($field && array_key_exists($field,$baseStats) ? ['Расчёт по KB'] : []);
        }
        unset($row);
    }
    array_splice($stats_panel, 1, 0, [af_charactersheets_arpg_energy_stat_row($energy)]);
    foreach ($resistanceRows as $element=>$row) {
        $stats_panel[] = ['element'=>$element, 'label'=>af_kb_arpg_primary_elements()[$element]['ru'],
            'value'=>$resistanceIssues ? '—' : $row['value'],
            'sources'=>$resistanceIssues ? ['Проверьте определения RES в KB'] : array_values(array_unique(array_map(
                static fn($entry) => $entry['source']==='kb:character-res-baseline-v1' ? 'Базовое значение KB' : $entry['source'],
                $row['provenance']
            )))];
    }

    $arpgStatsTrace = [
        'origin_raw' => $rawOrigin,
        'archetype_raw' => $rawArchetype,
        'origin_resolved_key' => (string)($originResolved['resolved_key'] ?? ''),
        'origin_resolved_by' => (string)($originResolved['resolved_by'] ?? ''),
        'archetype_resolved_key' => (string)($archetypeResolved['resolved_key'] ?? ''),
        'archetype_resolved_by' => (string)($archetypeResolved['resolved_by'] ?? ''),
        'origin_rules' => $originRules,
        'archetype_rules' => $archetypeRules,
        'computed_kb_stats' => $computedKbStats,
        'equipment_rules' => $equipmentRuleSources,
        'render_character_stats' => $character_stats,
        'render_stats_panel' => $stats_panel,
    ];
    if (af_charactersheets_arpg_debug_trace_enabled() && function_exists('af_charactersheets_log')) {
        af_charactersheets_log('arpg_stats_runtime_trace', $arpgStatsTrace);
    }

    return [
        'mode' => 'arpg',
        'render_profile' => 'arpg',
        'sheet_id' => (int)($sheet['id'] ?? 0),
        'talent_facts' => $talentFacts,
        'uid' => (int)($sheet['uid'] ?? 0),
        'level' => $level,
        'exp_label' => (string)($sheet_view['level_exp_label'] ?? ''),
        'combat' => [
            'hp_total' => (int)af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_hp', ['mechanics.hp_total']),
            'def_total' => (int)af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_defense', ['mechanics.ac_total']),
            'accuracy_total' => isset($character_stats['character_accuracy']) ? (float)$character_stats['character_accuracy'] : null,
            'speed_total' => (int)af_charactersheets_arpg_read_numeric_stat($character_stats, $sheet_view, 'character_speed', ['mechanics.speed_total']),
            'damage_total' => af_charactersheets_arpg_stat_from_sources($character_stats, 'character_attack_power', $sheet_view, ['mechanics.damage_bonus']),
            'humanity_total' => (float)($mechanics['humanity_total'] ?? 0),
        ],
        'resources' => $resources,
        'resistances' => $resistances,
        'rule_collections' => $ruleCollections,
        'abilities' => $abilities_items,
        'equipment' => $equipment_items,
        'atf' => [
            'race' => (string)($character_profile['character_race'] ?? $character_profile['character_origin'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_race', 'race']))),
            'class' => (string)($character_profile['character_class'] ?? $character_profile['character_archetype'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_class', 'character_archetype', 'class']))),
            'theme' => (string)($character_profile['character_faction'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_theme', 'character_themes', 'theme']))),
        ],
        'atf_profile' => [
            'character_app' => (string)($character_profile['character_app'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_app', 'character_about', 'character_bio', 'character_description', 'app']))),
            'character_prototype' => (string)($character_profile['character_prototype'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_prototype', 'prototype']))),
            'character_nicknames' => (string)($character_profile['character_nicknames'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_nicknames', 'character_nickname', 'nickname']))),
            'character_age' => (string)($character_profile['character_age'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_age', 'age']))),
            'character_origin' => (string)($character_profile['character_origin'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_origin']))),
            'character_origin_variant' => (string)($character_profile['character_origin_variant'] ?? ($has_kb_character ? '' : af_charactersheets_pick_field_value($atf_index, ['character_origin_variant', 'origin_variant']))),
        ],
        'arpg_sources' => [
            'origin' => [
                'raw' => $rawOrigin,
                'resolved_key' => (string)($originResolved['resolved_key'] ?? ''),
                'resolved_by' => (string)($originResolved['resolved_by'] ?? ''),
                'kb_type' => 'arpg_origin',
            ],
            'origin_variant' => [
                'raw' => $rawOriginVariant,
                'resolved_key' => (string)($originVariantResolved['resolved_key'] ?? ''),
                'resolved_by' => (string)($originVariantResolved['resolved_by'] ?? ''),
                'kb_type' => 'arpg_origin_variant',
            ],
            'archetype' => [
                'raw' => $rawArchetype,
                'resolved_key' => (string)($archetypeResolved['resolved_key'] ?? ''),
                'resolved_by' => (string)($archetypeResolved['resolved_by'] ?? ''),
                'kb_type' => 'arpg_archetype',
            ],
        ],
        'energy' => $energy,
        'arpg_stats_trace' => $arpgStatsTrace,
        'header_identity_html' => $identityParts ? implode(' • ', $identityParts) : 'ARPG profile',
        'header_progress_html' => implode('', $chips),
        'element' => $element,
        'element_icon_url' => (string)($resolvedElement['icon_url'] ?? ''),
        'wallet' => [
            'credits' => $wallet_display,
            'ability_tokens' => $ability_tokens_display,
            'ability_symbol' => $ability_symbol,
        ],
        'stats_panel' => $stats_panel,
        'weapon' => $weapon,
        'artifacts' => $artifacts,
        'abilities_groups' => [
            'active' => $activeAbilities,
            'passive' => $passiveAbilities,
        ],
        'primary_stats' => $primary_stats,
        'blocks' => [
            'primary_stats_html' => af_charactersheets_build_arpg_cards_html($primary_stats, 'Нет боевых параметров'),
            'equipment_html' => af_charactersheets_build_arpg_cards_html($equipment_items, 'Оружие и экипировка не назначены'),
            'abilities_html' => af_charactersheets_build_arpg_cards_html($abilities_items, 'Способности не назначены'),
        ],
        'build' => $build,
        'atf_index' => $atf_index,
        'character_source' => $character_source,
    ];
}

/** Project the calculator result into the existing stat help without exposing source identifiers. */
function af_charactersheets_arpg_energy_stat_row(array $energy): array
{
    $value = $energy['ep_max'] ?? null;
    $available = (is_int($value) || is_float($value)) && is_finite((float)$value) && $value >= 0;
    $sources = [];
    if (!$available) {
        $sources[] = ($energy['status'] ?? '') === 'blocked'
            ? 'Максимум не удалось рассчитать. Проверьте настройки энергии в Knowledge Base.'
            : 'Максимум энергии пока не настроен.';
    }
    $labels = [
        'origin' => 'Происхождение',
        'archetype' => 'Архетип',
        'origin_variant' => 'Разновидность происхождения',
        'equipment' => 'Надетый предмет',
        'talent' => 'Активный талант',
    ];
    foreach ($energy['base'] ?? [] as $kind => $source) {
        $amount = $source['value'] ?? null;
        if (isset($labels[$kind]) && is_numeric($amount) && is_finite((float)$amount) && $amount >= 0) {
            $sources[] = $labels[$kind] . ' (базовая EP) — ' . $amount;
        }
    }
    $formulaValue = $energy['formula']['value'] ?? null;
    if ((is_int($formulaValue) || is_float($formulaValue)) && is_finite((float)$formulaValue)) {
        $sources[] = 'Результат формулы — ' . $formulaValue;
    }
    foreach ($energy['modifiers'] ?? [] as $source) {
        $label = $labels[$source['kind'] ?? ''] ?? null;
        $definition = $source['definition'] ?? [];
        $amount = $definition['value'] ?? null;
        $operation = $definition['operation'] ?? null;
        if ($label === null || (!is_int($amount) && !is_float($amount)) || !is_finite((float)$amount)
            || !in_array($operation, ['add_flat', 'add_relative_percent'], true)) {
            continue;
        }
        $unit = $operation === 'add_relative_percent' ? '%' : ' EP';
        $sources[] = $label . ' — ' . ($amount >= 0 ? '+' : '') . $amount . $unit
            . (!empty($definition['condition_ref']) ? ' при выполнении условия' : '');
    }

    return ['label' => 'Энергия (EP)', 'value' => $available ? $value : '—', 'sources' => $sources];
}

function af_charactersheets_arpg_render_stats_panel_html(array $stats): string
{
    global $templates;

    $sheet_arpg_stats_panel_html = $sheet_arpg_resistances_html = '';
    $sheet_arpg_resistance_count = 0;
    foreach ($stats as $row) {
        $label = htmlspecialchars_uni((string)($row['label'] ?? '—'));
        $value = htmlspecialchars_uni((string)($row['value'] ?? '—'));
        $help = '';
        if (!empty($row['sources'])) {
            $sources = array_map('htmlspecialchars_uni', $row['sources']);
            $help = ' <span class="af-cs-arpg-stat-help"><button type="button" class="af-cs-arpg-stat-help__button"'
                . ' aria-label="Источники расчёта: '.$label.'" aria-expanded="false" data-afcs-stat-help>'
                . '<span aria-hidden="true">?</span></button>'
                . '<span class="af-cs-arpg-stat-help__popup" hidden>'.implode('<br>', $sources).'</span></span>';
        }

        $rowHtml = '<div class="af-cs-arpg-stat-row"><span class="af-cs-arpg-stat-label">'.$label.$help
            .'</span><strong class="af-cs-arpg-stat-value">'.$value.'</strong></div>';
        if (isset($row['element'])) {
            $sheet_arpg_resistances_html .= $rowHtml;
            ++$sheet_arpg_resistance_count;
        } else {
            $sheet_arpg_stats_panel_html .= $rowHtml;
        }
    }
    if ($sheet_arpg_stats_panel_html === '') {
        $sheet_arpg_stats_panel_html = '<div class="af-cs-muted">Нет характеристик</div>';
    }
    // Both the full page and the main-tab fragment use this template.
    $sheet_arpg_resistance_block_html = '';
    if ($sheet_arpg_resistance_count > 0) {
        $sheet_arpg_resistance_block_html = '<details class="af-cs-arpg-resistances">'
            . '<summary>Стихийные сопротивления · '.$sheet_arpg_resistance_count.'</summary>'
            . '<div class="af-cs-arpg-stats-grid">'.$sheet_arpg_resistances_html.'</div></details>';
    }
    eval("\$html = \"" . $templates->get('charactersheet_arpg_stats_panel') . "\";");
    return $html;
}

function af_charactersheets_arpg_render_weapon_html(array $weapon): string
{
    $active = (array)($weapon['active'] ?? []);
    if (!$active) {
        return '<div class="af-cs-muted">Оружие не экипировано</div>';
    }

    $image = trim((string)($active['image'] ?? ''));
    $title = htmlspecialchars_uni((string)($active['title'] ?? '—'));
    $level = trim((string)($active['level'] ?? ''));
    $baseAttack = htmlspecialchars_uni((string)($active['base_attack'] ?? '—'));
    $attackPercent = htmlspecialchars_uni((string)($active['attack_percent'] ?? '—'));
    $variants = (array)($weapon['variants'] ?? []);
    $variantsHtml = '';
    foreach ($variants as $variant) {
        $variantsHtml .= '<span class="af-cs-chip">' . htmlspecialchars_uni((string)($variant['title'] ?? '—')) . '</span>';
    }

    return '<article class="af-cs-arpg-weapon-card">'
        . ($image !== '' ? '<div class="af-cs-arpg-weapon-card__image"><img src="' . htmlspecialchars_uni($image) . '" alt="' . $title . '" loading="lazy" /></div>' : '')
        . '<div class="af-cs-arpg-weapon-card__content">'
        . '<h3>' . $title . ($level !== '' ? '<span class="af-cs-chip">Ур. ' . htmlspecialchars_uni($level) . '</span>' : '') . '</h3>'
        . '<div class="af-cs-arpg-weapon-card__meta">Базовая атака: <strong>' . $baseAttack . '</strong></div>'
        . '<div class="af-cs-arpg-weapon-card__meta">Сила атаки: <strong>' . $attackPercent . '</strong></div>'
        . '<div class="af-cs-arpg-weapon-card__variants"><span class="af-cs-muted">Смена оружия:</span>' . $variantsHtml . '</div>'
        . '</div>'
        . '</article>';
}

function af_charactersheets_arpg_render_artifacts_html(array $artifacts): string
{
    if (!$artifacts) {
        return '<div class="af-cs-muted">Артефакты не надеты</div>';
    }
    $cards = '';
    foreach ($artifacts as $artifact) {
        $cards .= '<article class="af-cs-arpg-artifact-card">'
            . '<h4>' . htmlspecialchars_uni((string)($artifact['title'] ?? '—')) . '</h4>'
            . '<div class="af-cs-muted">' . htmlspecialchars_uni((string)($artifact['source'] ?? '')) . '</div>'
            . '<div>Осн. атрибут: <strong>' . htmlspecialchars_uni((string)($artifact['main'] ?? '—')) . '</strong></div>'
            . '<div>Доп. атрибут: <strong>' . htmlspecialchars_uni((string)($artifact['sub'] ?? '—')) . '</strong></div>'
            . '</article>';
    }
    return '<div class="af-cs-arpg-artifacts-grid">' . $cards . '</div>';
}

function af_charactersheets_arpg_render_abilities_group_html(array $items, string $emptyLabel): string
{
    if (!$items) {
        return '<div class="af-cs-muted">' . htmlspecialchars_uni($emptyLabel) . '</div>';
    }

    $html = '';
    foreach ($items as $item) {
        $icon = trim((string)($item['icon'] ?? $item['icon_url'] ?? $item['image'] ?? ''));
        $labels = is_array($item['labels'] ?? null) ? (array)$item['labels'] : [];
        $labelsHtml = '';
        foreach ($labels as $label) {
            if (!is_array($label)) {
                continue;
            }
            $labelName = trim((string)($label['label'] ?? ''));
            $labelValue = trim((string)($label['value'] ?? ''));
            if ($labelValue === '') {
                continue;
            }
            $labelsHtml .= '<span class="af-cs-chip">'
                . ($labelName !== '' ? htmlspecialchars_uni($labelName) . ': ' : '')
                . htmlspecialchars_uni($labelValue)
                . '</span>';
        }
        $description = trim((string)($item['description'] ?? $item['desc'] ?? ''));
        $appliedProfile = is_array($item['applied_profile'] ?? null) ? (array)$item['applied_profile'] : [];
        $effectLines = is_array($item['effects'] ?? null) ? (array)$item['effects'] : [];
        $appliedHtml = '';
        if (!empty($appliedProfile)) {
            $rows = '';
            foreach ($appliedProfile as $line) {
                $line = trim((string)$line);
                if ($line === '') {
                    continue;
                }
                $rows .= '<div class="af-cs-muted">' . htmlspecialchars_uni($line) . '</div>';
            }
            if ($rows !== '') {
                $appliedHtml = '<div class="af-cs-arpg-ability-card__applied">' . $rows . '</div>';
            }
        }
        $technicalHtml = ($labelsHtml !== '' ? '<div class="af-cs-arpg-ability-card__chips">' . $labelsHtml . '</div>' : '') . $appliedHtml;
        if ($effectLines) {
            $technicalHtml .= '<div class="af-cs-arpg-ability-card__effects"><strong>Эффекты</strong><div>'
                . implode('</div><div>', array_map('htmlspecialchars_uni', $effectLines)) . '</div></div>';
        }
        $html .= '<article class="af-cs-arpg-ability-card">'
            . '<div class="af-cs-arpg-ability-card__head">'
            . ($icon !== '' ? '<div class="af-cs-arpg-ability-card__icon"><img src="' . htmlspecialchars_uni($icon) . '" alt="" loading="lazy" /></div>' : '')
            . '<div class="af-cs-arpg-ability-card__summary">'
            . '<h4>' . htmlspecialchars_uni((string)($item['title'] ?? '—')) . '</h4>'
            . '</div></div>'
            . ($description !== '' ? '<p class="af-cs-arpg-ability-card__description">' . htmlspecialchars_uni($description) . '</p>' : '')
            . ($technicalHtml !== '' ? '<details class="af-ability-meta"><summary>Параметры способности</summary><div class="af-cs-arpg-ability-card__technical">' . $technicalHtml . '</div></details>' : '')
            . '</article>';
    }
    return $html;
}

function af_charactersheets_arpg_render_main_info_html(array $sheet_arpg_vm): string
{
    $atfIndex = (array)($sheet_arpg_vm['atf_index'] ?? []);
    $atfProfile = (array)($sheet_arpg_vm['atf_profile'] ?? []);
    $profile = (array)(($sheet_arpg_vm['character_source']['payload'] ?? [])['profile'] ?? []);
    $resolveOption = static function (string $field, string $value, string $fallback = '') use ($atfIndex): array {
        $resolved = af_charactersheets_arpg_resolve_profile_option($atfIndex, $field, $value);
        $label = trim((string)($resolved['label'] ?? ''));
        if ($label === '') {
            $label = $fallback !== '' ? $fallback : '—';
        }
        $iconUrl = trim((string)($resolved['icon_url'] ?? ''));
        $iconHtml = $iconUrl !== ''
            ? '<img class="af-cs-kb-icon-img" src="' . htmlspecialchars_uni($iconUrl) . '" alt="" loading="lazy" />'
            : '';
        return [
            'value' => $label,
            'html' => '<span class="af-cs-chip">' . $iconHtml . htmlspecialchars_uni($label) . '</span>',
        ];
    };
    $rows = [];
    foreach ([
        'Прототип' => 'character_prototype',
        'Прозвища' => 'character_nicknames',
        'Возраст' => 'character_age',
        'Происхождение' => 'character_origin',
        'Разновидность' => 'character_origin_variant',
        'Архетип' => 'character_class',
        'Фракция' => 'character_faction',
        'Стихия' => 'character_element',
        'Пол' => 'character_gen',
    ] as $label => $field) {
        $value = trim((string)($atfProfile[$field] ?? $profile[$field] ?? ''));
        if ($value === '') {
            continue;
        }
        if (in_array($field, ['character_origin', 'character_origin_variant', 'character_race', 'character_class', 'character_archetype', 'character_faction', 'character_element', 'character_gen'], true)) {
            $resolved = $resolveOption($field, $value, $value);
            $rows[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">' . htmlspecialchars_uni($label) . '</div><div class="af-cs-info-value">' . (string)$resolved['html'] . '</div></div>';
            continue;
        }
        $rows[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">' . htmlspecialchars_uni($label) . '</div><div class="af-cs-info-value">' . htmlspecialchars_uni($value) . '</div></div>';
    }

    if (!$rows) {
        return '<section class="af-cs-arpg-panel"><h2>Информация о персонаже</h2><div class="af-cs-muted">Нет данных</div></section>';
    }
    $splitIndex = (int)ceil(count($rows) / 2);
    $left = array_slice($rows, 0, $splitIndex);
    $right = array_slice($rows, $splitIndex);

    return '<section class="af-cs-arpg-panel"><h2>Информация о персонаже</h2><div class="af-cs-info-table af-cs-info-table--two-col">'
        . '<div class="af-cs-info-col">' . implode('', $left) . '</div>'
        . '<div class="af-cs-info-col">' . implode('', $right) . '</div>'
        . '</div></section>';
}

function af_charactersheets_arpg_render_description_html(array $sheet_arpg_vm): string
{
    $atfProfile = (array)($sheet_arpg_vm['atf_profile'] ?? []);
    $profile = (array)(($sheet_arpg_vm['character_source']['payload'] ?? [])['profile'] ?? []);
    $app = trim((string)($atfProfile['character_app'] ?? ''));
    if ($app === '') {
        $app = trim((string)($profile['character_app'] ?? ''));
    }
    $aboutHtml = $app !== '' ? nl2br(htmlspecialchars_uni($app)) : '<span class="af-cs-muted">Нет описания</span>';

    return '<section class="af-cs-arpg-panel"><h2>Описание персонажа</h2><div class="af-cs-arpg-main-about"><div>' . $aboutHtml . '</div></div></section>';
}

function af_charactersheets_arpg_render_talent_tree_html(array $sheet_arpg_vm, bool $canEdit): string
{
    $wallet = (array)($sheet_arpg_vm['wallet'] ?? []);
    $build = (array)($sheet_arpg_vm['build'] ?? []);
    $state = af_charactersheets_arpg_talent_state($build, (int)($sheet_arpg_vm['uid'] ?? 0));
    $catalog = af_charactersheets_arpg_talent_catalog();
    $branches = $tiers = [];
    foreach ($catalog as $key => $node) {
        $branch = trim((string)($node['rules']['tree'] ?? '')) ?: 'custom';
        $tier = max(1, (int)($node['rules']['tier'] ?? 1));
        $branches[$branch][] = $key;
        $tiers[$tier][] = $key;
    }
    ksort($tiers, SORT_NUMERIC);
    $branchNames = array_keys($branches);
    $branchCount = max(1, count($branchNames));
    $tierNames = array_keys($tiers);
    $tierCount = max(1, count($tierNames));
    $positions = [];
    $tierIndex = 0;
    foreach ($tiers as $tier => $keys) {
        $byBranch = [];
        foreach ($keys as $key) {
            $branch = trim((string)($catalog[$key]['rules']['tree'] ?? '')) ?: 'custom';
            $byBranch[$branch][] = $key;
        }
        foreach ($byBranch as $branch => $branchKeys) {
            $branchIndex = (int)array_search($branch, $branchNames, true);
            $baseX = 500;
            if ($branchCount > 1) $baseX = 115 + (770 * ($branchIndex / ($branchCount - 1)));
            $nodeCount = count($branchKeys);
            foreach ($branchKeys as $nodeIndex => $key) {
                $offset = $nodeCount > 1 ? (($nodeIndex - (($nodeCount - 1) / 2)) * 92) : 0;
                $positions[$key] = ['x' => max(58, min(942, $baseX + $offset)), 'y' => 110 + (155 * $tierIndex)];
            }
        }
        $tierIndex++;
    }
    $canvasHeight = max(360, 205 + (155 * max(1, $tierCount - 1)));
    $requirements = af_cs_talent_requirements($state,$catalog,$sheet_arpg_vm['talent_facts'] ?? []);
    $activeKeys = array_values(array_filter($state['slots'],static fn(string $key): bool => $requirements->reason($key) === null));
    $offers = [];
    if ($canEdit && af_is_addon_enabled('advancedshop') && function_exists('af_advancedshop_talent_offers')) {
        $nextRanks = [];
        foreach ($catalog as $key=>$node) {
            $current = $state['owned'][$key]['rank'] ?? 0;
            if ((isset($state['owned'][$key]) && $current === 0) || !function_exists('af_kb_talent_max_rank')
                || $current >= af_kb_talent_max_rank($node['rules'])) continue;
            $nextRanks[$key] = $current + 1;
        }
        $offers = af_advancedshop_talent_offers($nextRanks);
    }

    $html = '<section class="af-cs-arpg-talent-board"><div class="af-cs-arpg-talent-toolbar">'
        . '<div><span class="af-cs-arpg-talent-kicker">ПУТЬ РАЗВИТИЯ</span><h3>Древо талантов</h3></div>'
        . '<div class="af-cs-arpg-talent-currency"><small>Очки способностей</small><strong>' . htmlspecialchars_uni((string)($wallet['ability_tokens'] ?? '0')) . ' <span>' . htmlspecialchars_uni((string)($wallet['ability_symbol'] ?? '♦')) . '</span></strong></div>'
        . '</div><div class="af-cs-arpg-talent-legend" aria-label="Обозначения">'
        . '<span><i class="is-active"></i>Активен</span><span><i class="is-available"></i>Доступен</span><span><i class="is-owned"></i>Получен</span><span><i class="is-locked"></i>Заблокирован</span></div>'
        . '<div class="af-cs-arpg-talent-scroll"><div class="af-cs-arpg-talent-tree" style="--af-tree-height:' . $canvasHeight . 'px" data-afcs-arpg-talent-tree="1" data-afcs-arpg-can-edit="' . ($canEdit ? '1' : '0') . '">'
        . '<div class="af-cs-arpg-tree-atmosphere" aria-hidden="true"></div>';

    foreach ($branchNames as $branchIndex => $branch) {
        $x = $branchCount > 1 ? 11.5 + (77 * ($branchIndex / ($branchCount - 1))) : 50;
        $html .= '<div class="af-cs-arpg-branch-label" style="left:' . $x . '%"><span>' . htmlspecialchars_uni($branch) . '</span></div>';
    }
    foreach ($tiers as $tier => $keys) {
        $firstKey = reset($keys); $y = (float)($positions[$firstKey]['y'] ?? 110);
        $html .= '<div class="af-cs-arpg-tier-line" style="top:' . $y . 'px"><span>УРОВЕНЬ ' . (int)$tier . '</span></div>';
    }

    $html .= '<svg class="af-cs-arpg-talent-connections" viewBox="0 0 1000 ' . $canvasHeight . '" preserveAspectRatio="none" aria-hidden="true">';

    foreach ($catalog as $key => $node) foreach (af_charactersheets_arpg_talent_prerequisite_keys($node['rules']) as $parentKey) {
        if (!isset($positions[$parentKey], $positions[$key])) continue;
        $edgeState = in_array($parentKey, $activeKeys, true) && in_array($key, $activeKeys, true) ? 'is-active' : (in_array($parentKey, $activeKeys, true) ? 'is-open' : 'is-locked');
        $from = $positions[$parentKey]; $to = $positions[$key];
        $middleY = ((float)$from['y'] + (float)$to['y']) / 2;
        $path = 'M ' . (float)$from['x'] . ' ' . (float)$from['y'] . ' C ' . (float)$from['x'] . ' ' . $middleY . ', ' . (float)$to['x'] . ' ' . $middleY . ', ' . (float)$to['x'] . ' ' . (float)$to['y'];
        $html .= '<path class="af-cs-arpg-talent-edge ' . $edgeState . '" d="' . $path . '"></path>';
    }
    $html .= '</svg>';

    foreach ($catalog as $id => $node) {
        $rules = $node['rules']; $entry = $node['entry'];
        $isOwned = isset($state['owned'][$id]);
        $allowedSlots = af_cs_talent_slots($rules);
        $assignedSlot = array_search((string)$id,$state['slots'],true);
        $isAssigned = $assignedSlot !== false;
        $free = array_diff($allowedSlots,array_keys($state['slots']));
        $slot = $isAssigned ? (string)$assignedSlot : (reset($free) ?: ($allowedSlots[0] ?? ''));
        $isActive = in_array((string)$id,$activeKeys,true);
        $prereqs = af_charactersheets_arpg_talent_prerequisite_keys($rules);
        $available = $isOwned && !$isAssigned && $slot !== '' && $requirements->reason((string)$id,false) === null;
        $replaced = (string)($state['slots'][$slot] ?? '');
        $replacedTitle = isset($catalog[$replaced])
            ? af_charactersheets_kb_pick_text($catalog[$replaced]['entry'],'title') : '';
        $prompt = af_cs_talent_label($isAssigned ? 'remove_confirm' : ($replaced !== '' ? 'replace_confirm' : 'equip_confirm'));
        $prompt = strtr($prompt,['{slot}'=>$slot,'{old}'=>$replacedTitle,'{new}'=>af_charactersheets_kb_pick_text($entry,'title')]);
        $isRoot = !$prereqs;
        $title = trim(af_charactersheets_kb_pick_text($entry, 'title')) ?: $id;
        $description = trim(strip_tags(af_charactersheets_kb_pick_text($entry, 'description')));
        $initial = function_exists('mb_substr') ? mb_substr($title, 0, 1) : substr($title, 0, 1);
        $position = $positions[$id] ?? ['x' => 500, 'y' => 110];
        $progress = function_exists('af_kb_talent_max_rank') ? af_kb_talent_max_rank($rules) : 1;
        $ownedRank = $state['owned'][$id]['rank'] ?? 0;
        $progressText = $progress > 1 ? ' · '.$ownedRank.'/'.$progress : '';
        $stateLabel = $isActive ? 'Активен' : ($isAssigned ? af_cs_talent_label('suspended') :
            ($available ? 'Доступен' : ($isOwned ? 'Получен' : 'Заблокирован')));
        $html .= '<button type="button" class="af-cs-arpg-talent-node' . ($isOwned ? ' is-owned' : ' is-locked') . ($available ? ' is-available' : '') . ($isActive ? ' is-active' : '') . ($isRoot ? ' is-root' : '') . '"'
            . ' style="left:' . ((float)$position['x'] / 10) . '%;top:' . (float)$position['y'] . 'px;"'
            . ' data-afcs-arpg-talent-node="1"'
            . ' data-afcs-arpg-talent-id="' . htmlspecialchars_uni($id) . '"'
            . ' data-afcs-arpg-talent-slot="' . htmlspecialchars_uni($slot) . '" data-afcs-arpg-talent-active="' . ($isAssigned ? '1' : '0') . '"'
            . ' data-afcs-talent-kb-url="' . htmlspecialchars_uni(function_exists('af_kb_url') ? af_kb_url(['type'=>'arpg_talent','key'=>(string)$id]) : '') . '"'
            . ' data-afcs-talent-shop-url="' . htmlspecialchars_uni($offers[$id]['url'] ?? '') . '"'
            . ' data-afcs-talent-shop-price="' . htmlspecialchars_uni(isset($offers[$id]) ? af_cs_talent_label('next_price').' '.$offers[$id]['price'] : '') . '"'
            . ' data-afcs-talent-change-label="' . htmlspecialchars_uni(af_cs_talent_label($isAssigned ? 'remove' : 'assign')) . '"'
            . ' data-afcs-talent-reason-text="' . htmlspecialchars_uni($isAssigned && !$isActive ? af_cs_talent_label($requirements->reason((string)$id) ?? 'requirement') : '') . '"'
            . ' data-afcs-arpg-talent-replaces="' . htmlspecialchars_uni($replaced) . '"'
            . ' data-afcs-arpg-talent-confirm="' . htmlspecialchars_uni($prompt) . '"'
            . ' title="' . htmlspecialchars_uni($description) . '" aria-label="' . htmlspecialchars_uni($title . '. ' . $stateLabel) . '">'
            . '<span class="af-cs-arpg-talent-orbit" aria-hidden="true"></span><span class="af-cs-arpg-talent-glyph">' . htmlspecialchars_uni($isRoot ? '◆' : $initial) . '</span>'
            . '<span class="af-cs-arpg-talent-name">' . htmlspecialchars_uni($title) . '</span><small>' . htmlspecialchars_uni($stateLabel.$progressText) . ' · ' . htmlspecialchars_uni($slot) . '</small>'
            . '</button>';
    }

    if (!$catalog) $html .= '<div class="af-cs-arpg-tree-empty">Таланты ещё не добавлены в базу знаний.</div>';
    $html .= '</div></div>';
    if ($catalog && function_exists('af_kb_url')) {
        $html .= '<div data-afcs-talent-details hidden><a class="af-kb-chip atf-button" data-afcs-talent-kb'
            .' data-kb-type="arpg_talent">'.htmlspecialchars_uni(af_cs_talent_label('details')).'</a> '
            .'<a class="atf-button atf-button--secondary" data-afcs-talent-shop hidden></a> '
            .'<button type="button" class="atf-button" data-afcs-talent-change hidden></button>'
            .'<p data-afcs-talent-reason hidden></p></div>';
    }
    $storedSlots = (array)($build['talents']['slots'] ?? []);
    if ($canEdit && $storedSlots) {
        $html .= '<button type="button" class="atf-button" data-afcs-talent-reset="'.af_cs_talent_slot_revision($storedSlots).'"'
            .' data-afcs-talent-confirm="'.htmlspecialchars_uni(af_cs_talent_label('reset_confirm')).'">'
            .htmlspecialchars_uni(af_cs_talent_label('reset_slots')).'</button>';
    }
    $html .= '<p class="af-cs-arpg-talent-help">Выберите узел, чтобы прочитать описание или изменить активный талант. Связи показывают необходимые предыдущие таланты.</p></section>';
    return $html;
}

function af_charactersheets_arpg_render_item_detail(array $entry, array $rules): string
{
    $html = af_charactersheets_kb_get_block_html($entry, 'description')
        . af_charactersheets_kb_get_block_html($entry, 'bonuses')
        . af_charactersheets_kb_get_block_html($entry, 'effects');
    $detailRules = [];
    foreach (['base_stats', 'modifiers', 'effects', 'passive_effects', 'weapon', 'artifact'] as $key) {
        if (!empty($rules[$key])) {
            $detailRules[$key] = $rules[$key];
        }
    }
    if ($detailRules) {
        $json = af_charactersheets_json_encode($detailRules);
        $html .= function_exists('af_kb_render_tech_details')
            ? af_kb_render_tech_details('Характеристики и эффекты', $json)
            : '<details><summary>Характеристики и эффекты</summary><pre>' . htmlspecialchars_uni($json) . '</pre></details>';
    }
    return $html;
}

/** Resolve the canonical inventory action and apply AdvancedInventory privacy. */
function af_charactersheets_arsenal_action_html(int $uid): string
{
    global $mybb;

    if ($uid <= 0 || (int)($mybb->settings['af_advancedinventory_enabled'] ?? 0) !== 1) {
        return '';
    }
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (function_exists('af_inv_user_can_view') && !af_inv_user_can_view($viewerUid, $uid)) {
        return '';
    }

    return '<a class="af-cs-btn af-cs-btn--ghost" href="#" data-afcs-tab-link="arsenal">Открыть арсенал</a>';
}

function af_charactersheets_build_arpg_equipment_html(array $build, bool $can_edit, int $uid = 0): string
{
    $state = af_charactersheets_arpg_live_equipment_state($uid);
    $renderCard = static function (array $item, string $slotLabel): string {
        $itemId = (int)($item['id'] ?? $item['item_id'] ?? 0);
        $title = htmlspecialchars_uni((string)($item['title'] ?? 'Предмет'));
        $icon = htmlspecialchars_uni((string)($item['icon'] ?? ''));
        $entry = af_charactersheets_kb_get_entry((string)($item['kb_type'] ?? ''), (string)($item['kb_key'] ?? ''));
        $rules = af_charactersheets_arpg_extract_entry_rules($entry);
        $rarity = trim((string)($rules['rarity'] ?? ($rules['item']['rarity'] ?? '')));
        $subtype = trim((string)($rules['subtype'] ?? $rules['item_kind'] ?? ($item['subtype'] ?? '')));
        $stats = [];
        foreach (array_merge((array)($rules['base_stats'] ?? []), (array)($rules['modifiers'] ?? [])) as $stat) {
            if (!is_array($stat)) continue;
            $key = trim((string)($stat['stat_key'] ?? $stat['key'] ?? ''));
            $value = $stat['value'] ?? null;
            if ($key !== '' && is_numeric($value)) $stats[] = $key . ' ' . ((float)$value >= 0 ? '+' : '') . $value;
            if (count($stats) >= 2) break;
        }
        foreach ((array)($rules['math_modifiers'] ?? []) as $modifier) {
            if (!is_array($modifier) || ($modifier['stat_key'] ?? null) !== 'ep' || !is_numeric($modifier['value'] ?? null)) continue;
            $value = $modifier['value'];
            $stats[] = ((float)$value >= 0 ? '+' : '') . $value . (($modifier['unit'] ?? null) === 'percent' ? '% EP' : ' EP');
        }
        $detail = af_charactersheets_arpg_render_item_detail($entry, $rules);
        return '<article class="af-cs-arpg-equip-card is-equipped" data-afcs-equipment-card="1" data-afcs-equipment-item-id="' . $itemId . '">'
            . '<div class="af-cs-arpg-equip-card__inner">'
            . '<div class="af-cs-arpg-equip-card__face af-cs-arpg-equip-card__face--front">'
            . ($icon !== '' ? '<img src="' . $icon . '" alt="' . $title . '" loading="lazy" />' : '<div class="af-cs-arpg-equip-card__empty"></div>')
            . '<h4>' . $title . '</h4>'
            . '<div class="af-cs-arpg-equip-card__chips"><span>' . htmlspecialchars_uni($slotLabel) . '</span>' . ($rarity !== '' ? '<span>' . htmlspecialchars_uni($rarity) . '</span>' : '')
            . implode('', array_map(static function ($stat): string { return '<span>' . htmlspecialchars_uni($stat) . '</span>'; }, $stats)) . '</div>'
            . '</div>'
            . '<div class="af-cs-arpg-equip-card__face af-cs-arpg-equip-card__face--back">'
            . '<h4>' . $title . '</h4>'
            . '<div class="af-cs-arpg-equip-card__meta"><span>' . htmlspecialchars_uni($subtype) . '</span><span>' . htmlspecialchars_uni($slotLabel) . '</span>' . ($rarity !== '' ? '<span>' . htmlspecialchars_uni($rarity) . '</span>' : '') . '</div>'
            . '<div class="af-cs-arpg-equip-card__desc">' . $detail . '</div>'
            . '</div>'
            . '</div>'
            . '<button type="button" class="af-cs-btn af-cs-btn--ghost af-cs-arpg-equip-card__info" data-afcs-arpg-flip="1">Инфо</button>'
            . '</article>';
    };

    $labels = function_exists('af_inv_equipment_slots') ? af_inv_equipment_slots() : [];
    $slots = ['head','body','hands','legs','feet','back','belt',
        'weapon_mainhand','weapon_offhand','weapon_twohand','weapon_melee','weapon_ranged',
        'ring_1','ring_2','amulet','artifact'];
    $equipped = (array)($state['equipped'] ?? []);
    $display = [];
    $legacy = [];
    foreach ($equipped as $slotCode => $item) {
        if (!is_array($item) || empty($item['item_id']) || str_starts_with($slotCode,'support_')) continue;
        $position = $item['display_slot'] ?? $slotCode;
        if ($position === $slotCode) {
            $display[$slotCode] = $item;
        } else {
            $legacy[$position][$slotCode] = $item;
        }
    }
    foreach ($legacy as $position => $items) {
        if (count($items) === 1 && empty($display[$position])) {
            $display[$position] = reset($items);
        } else {
            $display += $items;
        }
    }
    $cards = '';
    // Keep filled compatibility slots visible. Empty technical slots are omitted.
    foreach (array_unique(array_merge($slots,array_keys($display))) as $slotCode) {
        $label = $labels[$slotCode] ?? $slotCode;
        $cards .= isset($display[$slotCode]) ? $renderCard($display[$slotCode],$label)
            : '<article class="af-cs-arpg-equip-empty"><strong>' . htmlspecialchars_uni($label) . '</strong> · Пусто</article>';
    }

    return '<div class="af-cs-arpg-equipment" data-afcs-arpg-equipment-root="1" data-afcs-equipment-can-edit="0">'
        . '<section class="af-cs-arpg-panel"><div class="af-cs-arpg-equip-head"><h2>Оружие и экипировка</h2>'
        . af_charactersheets_arsenal_action_html($uid)
        . '</div><div class="af-cs-arpg-equip-grid">' . $cards . '</div></section></div>';
}

function af_charactersheets_detect_render_profile(array $sheet_view): string
{
    $candidates = [
        (string)($sheet_view['ctx']['aggregate']['mechanic_profile']['render_path'] ?? ''),
        (string)($sheet_view['ctx']['aggregate']['render_path'] ?? ''),
        (string)($sheet_view['ctx']['aggregate']['mechanics_profile'] ?? ''),
        (string)($sheet_view['ctx']['aggregate']['type_profile'] ?? ''),
        (string)($sheet_view['ctx']['aggregate']['mechanic'] ?? ''),
        (string)($sheet_view['ctx']['sources']['class']['rules']['type_profile'] ?? ''),
    ];

    foreach ($candidates as $candidate) {
        $normalized = strtolower(trim($candidate));
        if ($normalized === '') {
            continue;
        }
        if (strpos($normalized, 'arpg') !== false) {
            return 'arpg';
        }
        if (strpos($normalized, 'dnd') !== false || strpos($normalized, 'tabletop') !== false) {
            return 'dnd';
        }
    }

    return 'dnd';
}

function af_charactersheets_build_sheet_inner_html(string $slug, string $only_tab = '', bool $wrap_surface = true, ?array &$surface_context = null): string
{
    global $db, $templates, $headerinclude, $mybb;

    if (function_exists('af_front_ensure_header_bits')) {
        af_front_ensure_header_bits();
    }

    // Tab requests reuse the sheet's already-loaded runtime and must stay lean.
    if ($only_tab === '' && (int)($mybb->settings['af_advancedinventory_enabled'] ?? 0) === 1 && function_exists('af_advancedinventory_append_embedded_assets')) {
        af_advancedinventory_append_embedded_assets($headerinclude, true);
    }

    $accept_row = af_charactersheets_get_accept_row_by_slug($slug);
    if (empty($accept_row)) {
        return '';
    }

    $tid = (int)($accept_row['tid'] ?? 0);
    $uid = (int)($accept_row['uid'] ?? 0);

    $thread = [];
    if ($tid > 0) {
        $thread = $db->fetch_array($db->simple_select(
            'threads',
            'tid,fid,uid,username,subject',
            'tid=' . $tid,
            ['limit' => 1]
        ));
        if (!is_array($thread)) {
            $thread = [];
        }
    }

    if ($uid > 0 && (int)($thread['uid'] ?? 0) !== $uid) {
        $thread['uid'] = $uid;
    } elseif ((int)($thread['uid'] ?? 0) > 0 && $uid <= 0) {
        $uid = (int)$thread['uid'];
    } else {
        $thread['uid'] = (int)($thread['uid'] ?? 0);
    }

    $user = [];
    if ($uid > 0) {
        $user = $db->fetch_array($db->simple_select('users', 'uid,username', 'uid=' . $uid, ['limit' => 1]));
        if (!is_array($user)) {
            $user = [];
        }
    }

    $thread_url = function_exists('get_thread_link') ? get_thread_link($tid) : ('showthread.php?tid=' . $tid);

    $atf_fields = af_charactersheets_get_atf_fields($tid);
    $atf_index = af_charactersheets_index_fields($atf_fields);

    $sheet = af_charactersheets_resolve_existing_sheet_for_thread($tid, $uid, $accept_row);
    if (strcasecmp((string)($sheet['slug'] ?? ''), $slug) !== 0 || ($uid > 0 && (int)($sheet['uid'] ?? 0) !== $uid)) {
        $sheet = [];
    }
    if (empty($sheet)) {
        return '<div class="af-cs-page"><div class="af-cs-muted">Лист не найден. Запись анкеты помечена для восстановления: откройте тему анкеты и повторно создайте лист.</div></div>';
    }

    // Arsenal is an AdvancedInventory fragment. Resolve its approved sheet owner
    // and return before loading thread fields, KB character data, or sheet math.
    $normalizedOnlyTab = preg_replace('/^arpg-/', '', trim($only_tab));
    if ($normalizedOnlyTab === 'arsenal') {
        return function_exists('af_advancedinventory_build_equipment_fragment')
            ? (string)af_advancedinventory_build_equipment_fragment(
                (int)($sheet['uid'] ?? 0),
                af_charactersheets_resolve_sheet_mode($sheet)
            )
            : '<div class="af-cs-muted">Арсенал недоступен.</div>';
    }

    // Talent tree and loadout fragments need the saved build plus permissions,
    // not the full sheet view model, character profile, or ATF field index.
    $lazyTab = preg_replace('/^arpg-/', '', trim($only_tab));
    if (in_array($lazyTab, ['talents', 'equipment'], true) && strpos($only_tab, 'arpg-') === 0) {
        global $mybb;
        $build = af_charactersheets_normalize_build(af_charactersheets_json_decode((string)($sheet['build_json'] ?? '')));
        $ownerUid = (int)($sheet['uid'] ?? 0);
        $viewer = (array)($mybb->user ?? []);
        $canEdit = af_charactersheets_user_can_edit_sheet($sheet, $viewer);
        if (!$canEdit) {
            $fid = 0;
            $tid = (int)($accept_row['tid'] ?? 0);
            if ($tid > 0) {
                $threadRow = $db->fetch_array($db->simple_select('threads', 'fid', 'tid=' . $tid, ['limit' => 1]));
                $fid = (int)($threadRow['fid'] ?? 0);
            }
            $canEdit = af_charactersheets_user_is_admin_or_moderator($viewer, $fid);
        }

        if ($lazyTab === 'equipment') {
            return af_charactersheets_build_arpg_equipment_html($build, $canEdit, $ownerUid);
        }

        $balance = function_exists('af_balance_get') ? af_balance_get($ownerUid) : ['ability_tokens' => 0];
        $tokens = (int)($balance['ability_tokens'] ?? 0);
        $minimalVm = [
            'uid' => $ownerUid,
            'build' => $build,
            'wallet' => [
                'ability_tokens' => function_exists('af_balance_format_ability_tokens')
                    ? af_balance_format_ability_tokens($tokens)
                    : number_format($tokens / 100, 2, '.', ' '),
                'ability_symbol' => (string)($mybb->settings['af_balance_ability_tokens_symbol'] ?? '♦'),
            ],
        ];
        return af_charactersheets_arpg_render_talent_tree_html($minimalVm, $canEdit);
    }

    $GLOBALS['af_charactersheets_has_frontend_component'] = true;

    $character_source = af_charactersheets_resolve_character_kb_entry($tid, $uid, $accept_row);
    $character_profile = (array)(($character_source['payload'] ?? [])['profile'] ?? []);
    $character_stats = (array)(($character_source['payload'] ?? [])['stats'] ?? []);
    // Character source and ATF index are approved profile data, and the key
    // goes through the same KB registry used by postbit.
    $element_value = trim((string)($character_profile['character_element'] ?? ''));
    if ($element_value === '') {
        $element_value = af_charactersheets_pick_field_value($atf_index, ['character_element', 'element']);
    }
    $sheet_element_theme_key = function_exists('af_elementtheme_resolve_surface_key')
        ? htmlspecialchars_uni(af_elementtheme_resolve_surface_key($uid, 'sheet', $element_value, $tid))
        : '';
    if (function_exists('af_elementtheme_mark_surface')) af_elementtheme_mark_surface('sheet', $sheet_element_theme_key);
    $surface_context = ['element_key' => $sheet_element_theme_key, 'surface' => 'sheet'];

    $character_name_en = trim((string)($character_profile['character_name'] ?? ''));
    if ($character_name_en === '') {
        $character_name_en = af_charactersheets_pick_field_value($atf_index, ['character_name_en', 'character_name', 'char_name', 'name']);
    }
    if ($character_name_en === '') {
        $character_name_en = (string)($thread['subject'] ?? '');
    }
    if ($character_name_en === '') {
        $character_name_en = $user['username'] ?? 'Лист персонажа';
    }

    $character_name_ru = trim((string)($character_profile['character_name_ru'] ?? ''));
    if ($character_name_ru === '') {
        $character_name_ru = af_charactersheets_pick_field_value($atf_index, ['character_name_ru']);
    }
    $character_nicknames = trim((string)($character_profile['character_nicknames'] ?? ''));
    if ($character_nicknames === '') {
        $character_nicknames = af_charactersheets_pick_field_value($atf_index, ['character_nicknames', 'character_nickname', 'nickname']);
    }

    $sheet_view = af_charactersheets_compute_sheet_view($sheet);
    $sheet_mode = af_charactersheets_resolve_sheet_mode($sheet, $atf_index);
    $sheet_render_profile = af_charactersheets_resolve_render_path($sheet, $sheet_view, $atf_index);
    if (($sheet_mode !== 'arpg' || $sheet_render_profile !== 'arpg') && af_charactersheets_character_source_is_arpg($character_source)) {
        $sheet_mode = 'arpg';
        $sheet_render_profile = 'arpg';
    }

    $build = af_charactersheets_normalize_build(
        af_charactersheets_json_decode((string)($sheet['build_json'] ?? ''))
    );

    $can_edit_sheet = af_charactersheets_user_can_edit_sheet($sheet, $mybb->user ?? []);
    $can_manage_sheet = af_cs_can_manage_sheet((int)($mybb->user['uid'] ?? 0), (int)($sheet['uid'] ?? 0));
    $fid_for_mod = (int)($thread['fid'] ?? 0);
    $can_staff_reset = af_charactersheets_user_can_staff_reset($mybb->user ?? [], $fid_for_mod);
    $is_staff = af_cs_is_staff($mybb->user ?? [], $fid_for_mod);

    $attributes_locked = !empty($build['attributes_locked']);
    $can_edit_attributes = ($can_edit_sheet && !$attributes_locked) || $is_staff;
    $can_award_exp = af_charactersheets_user_can_award_exp($mybb->user ?? [], $fid_for_mod);
    $can_view_ledger = af_charactersheets_user_can_view_ledger($sheet, $mybb->user ?? [], $fid_for_mod);

    $sheet_owner_uid_for_loadout = (int)($sheet['uid'] ?? 0);
    $can_edit_loadout = $can_edit_sheet || af_charactersheets_user_is_admin_or_moderator($mybb->user ?? [], $fid_for_mod);

    $startingCompetencies = '';
    if ($sheet_render_profile === 'arpg' && ($only_tab === '' || in_array($only_tab, ['arpg-main','main'], true))
        && (int)($mybb->user['uid'] ?? 0) === (int)$sheet['uid']
        && function_exists('af_is_addon_enabled') && af_is_addon_enabled('advancedthreadfields')
        && af_is_addon_enabled('advancedcombatsystem')) {
        af_charactersheets_require_modules(['starting_competencies']);
        $startingCompetencies = af_cs_starting_competencies_html($sheet);
        if (function_exists('af_cwf_specialization_change_url') && af_cwf_is_enabled()
            && !empty(af_charactersheets_get_accept_row((int)$sheet['tid'])['accepted'])) {
            $startingCompetencies .= '<p><a class="atf-button" href="'
                .htmlspecialchars_uni(af_cwf_specialization_change_url((int)$sheet['tid'])).'">'
                .htmlspecialchars_uni(af_cwf_cmp_label('specialization_change')).'</a></p>';
        }
    }

    if ($sheet_render_profile === 'arpg' && ($only_tab === '' || in_array($only_tab,['arpg-main','main'],true))
        && (int)($mybb->user['uid'] ?? 0) === (int)$sheet['uid'] && af_is_addon_enabled('advancedinventory')
        && af_is_addon_enabled('advancedcombatsystem') && !empty($accept_row['accepted'])) {
        require_once __DIR__.'/implants.php';
        $startingCompetencies .= af_cs_cybernetic_panel($sheet,$character_source['payload']['profile'] ?? []);
    }

    if ($only_tab !== '') {
        $tab = preg_replace('/^arpg-/', '', trim($only_tab));
        if ($tab === 'talents' && $sheet_render_profile === 'arpg') {
            $vm = af_charactersheets_build_arpg_view_model($sheet, $sheet_view, $atf_index, $build, $character_source, $sheet_owner_uid_for_loadout, false);
            return af_charactersheets_arpg_render_talent_tree_html($vm, $can_edit_loadout);
        }
        if ($tab === 'main' && $sheet_render_profile === 'arpg') {
            $vm = af_charactersheets_build_arpg_view_model($sheet, $sheet_view, $atf_index, $build, $character_source, $sheet_owner_uid_for_loadout, false);
            return af_charactersheets_arpg_render_stats_panel_html((array)($vm['stats_panel'] ?? []))
                . af_charactersheets_arpg_render_description_html($vm) . $startingCompetencies;
        }
        if ($tab === 'abilities' && $sheet_render_profile === 'arpg') {
            // The abilities panel only renders the ability groups. Skip the
            // separate inventory card collections while retaining the same
            // sheet/equipment-derived stats used to resolve ability effects.
            $vm = af_charactersheets_build_arpg_view_model($sheet, $sheet_view, $atf_index, $build, $character_source, $sheet_owner_uid_for_loadout, true, false);
            return '<section class="af-cs-arpg-panel"><h2>Активные способности</h2><div class="af-cs-arpg-ability-grid">'
                . af_charactersheets_arpg_render_abilities_group_html((array)($vm['abilities_groups']['active'] ?? []), 'Активные способности не назначены')
                . '</div></section><section class="af-cs-arpg-panel"><h2>Пассивные способности</h2><div class="af-cs-arpg-ability-grid">'
                . af_charactersheets_arpg_render_abilities_group_html((array)($vm['abilities_groups']['passive'] ?? []), 'Пассивные способности не назначены')
                . '</div></section>';
        }
        if ($tab === 'equipment' && $sheet_render_profile === 'arpg') {
            return af_charactersheets_build_arpg_equipment_html($build, $can_edit_loadout, $sheet_owner_uid_for_loadout);
        }
        if ($tab === 'skills') {
            $locked = !empty($build['locked_skills']);
            return '<div data-afcs-block="skills">' . af_charactersheets_build_skills_html($sheet_view, $can_manage_sheet && (!$locked || $is_staff), $can_view_ledger, $can_staff_reset, $locked) . '</div>';
        }
        if ($tab === 'application') return '<section class="af-cs-section">' . af_charactersheets_build_application_content_html($tid, (int)($thread['fid'] ?? 0)) . '</section>';
        if ($tab === 'knowledge') return '<div data-afcs-block="knowledge">' . af_charactersheets_build_knowledge_html($sheet_view, $can_edit_sheet, $can_view_ledger, $is_staff) . '</div>';
        if ($tab === 'abilities') return '<div data-afcs-block="abilities">' . af_charactersheets_build_abilities_html((int)($sheet['uid'] ?? 0)) . '</div>';
        if ($tab === 'augments') return '<div data-afcs-block="augmentations">' . af_charactersheets_build_augments_html($build, $can_edit_loadout, $sheet_view, $sheet_owner_uid_for_loadout) . '</div>';
        if ($tab === 'equipment') return '<div data-afcs-block="equipment">' . af_charactersheets_build_equipment_html($build, $can_edit_loadout, $sheet_owner_uid_for_loadout) . '</div>';
        return '<div class="af-cs-muted">Раздел не найден.</div>';
    }

    $sheet_title = htmlspecialchars_uni($character_name_en);
    $sheet_subtitle = htmlspecialchars_uni((string)($user['username'] ?? ''));

    $can_delete_sheet = af_charactersheets_user_can_delete_sheet($sheet, $mybb->user ?? []);
    $delete_redirect = $thread_url !== '' ? $thread_url : af_charactersheets_url(['action' => 'list']);
    $sheet_header_actions_html = af_charactersheets_build_header_actions_html(
        $can_delete_sheet,
        $delete_redirect
    );

    $sheet_info_table_html = af_charactersheets_build_info_table_html($atf_index, $sheet_view, $character_source);
    $sheet_attributes_html = af_charactersheets_build_attributes_html($sheet_view, $can_edit_attributes, $can_view_ledger, $can_staff_reset, $attributes_locked);
    $sheet_bonus_html = af_charactersheets_build_bonus_html($atf_index, $sheet_view);
    $sheet_application_html = '';

    $skills_locked = !empty($build['locked_skills']);
    $can_manage_skills = $can_manage_sheet && (!$skills_locked || $is_staff);
    $sheet_skills_html = '';

    $sheet_knowledge_html = '';
    $sheet_abilities_html = '';

    $sheet_augments_html = '';
    $sheet_equipment_html = '';

    $sheet_mechanics_html = af_charactersheets_build_mechanics_html($sheet_view);
    $sheet_mechanics_title = htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mechanics_title', 'Механика'));

    $sheet_progress_html = af_charactersheets_build_progress_html($sheet_view, $sheet, $can_award_exp, $can_view_ledger);

    $sheet_portrait_url = trim((string)($character_profile['character_pic'] ?? ''));
    if ($sheet_portrait_url === '') {
        $sheet_portrait_url = af_charactersheets_get_portrait_url($atf_index);
    }
    $sheet_level_value = (int)($sheet_view['level'] ?? 1);
    $sheet_level_percent = (int)($sheet_view['level_percent'] ?? 0);
    $sheet_level_exp_label = htmlspecialchars_uni((string)($sheet_view['level_exp_label'] ?? ''));
    $sheet_name_ru = htmlspecialchars_uni($character_name_ru !== '' ? $character_name_ru : '—');
    $sheet_nicknames = htmlspecialchars_uni($character_nicknames !== '' ? $character_nicknames : '—');
    $sheet_id = (int)($sheet['id'] ?? 0);
    $sheet_post_key = htmlspecialchars_uni($mybb->post_code);
    // The sheet row is the authority for ownership. Do not infer the profile
    // target from the thread author or Character source metadata.
    $sheet_owner_uid = (int)($sheet['uid'] ?? 0);
    $sheet_profile_chip_html = af_charactersheets_build_owner_profile_chip($sheet_owner_uid);
    $bonus_items_json = htmlspecialchars_uni(af_charactersheets_json_encode((array)($sheet_view['bonus_items'] ?? [])));
    $sheet_tab_url = htmlspecialchars_uni(af_charactersheets_url(['action' => 'tab', 'slug' => $slug, 'ajax' => 1]));
    $sheet_arsenal_url = function_exists('af_advancedinventory_url')
        ? htmlspecialchars_uni(af_advancedinventory_url('equipment_fragment', ['uid' => $sheet_owner_uid, 'mode' => $sheet_mode], false))
        : '';

    $sheet_mode_attr = htmlspecialchars_uni($sheet_mode);
    $sheet_render_profile_attr = htmlspecialchars_uni($sheet_render_profile);

    $is_arpg_sheet = ($sheet_render_profile === 'arpg');
    $sheet_render_override_mode = htmlspecialchars_uni(af_charactersheets_get_render_path_override());

    $sheet_arpg_race = '—';
    $sheet_arpg_class = '—';
    $sheet_arpg_theme = '—';
    $sheet_arpg_hp = '0';
    $sheet_arpg_def = '0';
    $sheet_arpg_speed = '0';
    $sheet_arpg_damage = '—';
    $sheet_arpg_humanity = '0';
    $sheet_arpg_header_identity_html = '';
    $sheet_arpg_header_progress_html = '';
    $sheet_arpg_element = 'Стихия не выбрана';
    $sheet_arpg_element_icon_html = '<span class="af-cs-arpg-element-icon af-cs-arpg-element-icon--fallback">?</span>';
    $sheet_arpg_wallet_credits = '0';
    $sheet_arpg_wallet_tokens = '0';
    $sheet_arpg_wallet_symbol = '♦';
    $sheet_arpg_main_info_html = '<div class="af-cs-arpg-placeholder">Базовая информация персонажа будет выведена здесь.</div>';
    $sheet_arpg_description_block_html = '<section class="af-cs-arpg-panel"><h2>Описание персонажа</h2><div class="af-cs-muted">Нет описания</div></section>';
    $sheet_arpg_identity_block_html = '';
    $sheet_arpg_stats_block_html = '';

    if ($is_arpg_sheet) {
        $sheet_arpg_vm = af_charactersheets_build_arpg_view_model($sheet, $sheet_view, $atf_index, $build, $character_source, $sheet_owner_uid_for_loadout, false);
        $sheet_arpg_combat = (array)($sheet_arpg_vm['combat'] ?? []);
        $sheet_arpg_race = htmlspecialchars_uni((string)($sheet_arpg_vm['atf']['race'] ?? '—'));
        $sheet_arpg_class = htmlspecialchars_uni((string)($sheet_arpg_vm['atf']['class'] ?? '—'));
        $sheet_arpg_theme = htmlspecialchars_uni((string)($sheet_arpg_vm['atf']['theme'] ?? '—'));
        $sheet_arpg_hp = htmlspecialchars_uni((string)($sheet_arpg_combat['hp_total'] ?? ($character_stats['character_hp'] ?? 0)));
        $sheet_arpg_def = htmlspecialchars_uni((string)($sheet_arpg_combat['def_total'] ?? ($character_stats['character_defense'] ?? 0)));
        $sheet_arpg_speed = htmlspecialchars_uni((string)($sheet_arpg_combat['speed_total'] ?? 0));
        $sheet_arpg_damage = htmlspecialchars_uni((string)($sheet_arpg_combat['damage_total'] ?? '—'));
        $sheet_arpg_humanity = htmlspecialchars_uni((string)($sheet_arpg_combat['humanity_total'] ?? 0));
        $sheet_arpg_header_identity_html = (string)($sheet_arpg_vm['header_identity_html'] ?? '');
        $sheet_arpg_header_progress_html = (string)($sheet_arpg_vm['header_progress_html'] ?? '');
        $sheet_arpg_element = htmlspecialchars_uni((string)($sheet_arpg_vm['element'] ?? $sheet_arpg_element));
        $elementIconUrl = trim((string)($sheet_arpg_vm['element_icon_url'] ?? ''));
        if ($elementIconUrl !== '') {
            $sheet_arpg_element_icon_html = '<img class="af-cs-arpg-element-icon" src="' . htmlspecialchars_uni($elementIconUrl) . '" alt="' . $sheet_arpg_element . '" loading="lazy" />';
        } elseif ($sheet_arpg_element !== '') {
            $sheet_arpg_element_icon_html = '<span class="af-cs-arpg-element-icon af-cs-arpg-element-icon--fallback" title="' . $sheet_arpg_element . '">' . htmlspecialchars_uni(my_substr($sheet_arpg_element, 0, 1)) . '</span>';
        }
        $sheet_arpg_wallet_credits = htmlspecialchars_uni((string)($sheet_arpg_vm['wallet']['credits'] ?? $sheet_arpg_wallet_credits));
        $sheet_arpg_wallet_tokens = htmlspecialchars_uni((string)($sheet_arpg_vm['wallet']['ability_tokens'] ?? $sheet_arpg_wallet_tokens));
        $sheet_arpg_wallet_symbol = htmlspecialchars_uni((string)($sheet_arpg_vm['wallet']['ability_symbol'] ?? $sheet_arpg_wallet_symbol));
        $sheet_arpg_stats_block_html = af_charactersheets_arpg_render_stats_panel_html((array)($sheet_arpg_vm['stats_panel'] ?? []));
        $sheet_arpg_main_info_html = af_charactersheets_arpg_render_main_info_html($sheet_arpg_vm);
        $sheet_arpg_description_block_html = af_charactersheets_arpg_render_description_html($sheet_arpg_vm) . $startingCompetencies;
        eval("\$sheet_arpg_identity_block_html = \"" . $templates->get('charactersheet_arpg_identity') . "\";");
    }

    $headerinclude .= "\n" . AF_CS_ASSET_MARK . "\n";
    af_charactersheets_ensure_assets_in_headerinclude();
    if (function_exists('af_assets_inject_headerinclude')) {
        af_assets_inject_headerinclude([]);
    }

    $tpl_name = $is_arpg_sheet ? 'charactersheet_inner_arpg' : 'charactersheet_inner';
    $tplInner = $templates->get($tpl_name);
    eval("\$sheet_inner = \"" . $tplInner . "\";");

    if (!str_contains($sheet_inner, 'data-element-surface=')) {
        $sheet_inner = preg_replace('/(<div\\b[^>]*\\bclass="[^"]*\\baf-cs-page\\b[^"]*")/', '$1 data-element-surface="sheet"', $sheet_inner, 1) ?? $sheet_inner;
    }
    $sheet_inner = af_charactersheets_canonicalize_assets_html($sheet_inner);
    if (function_exists('af_aa_surface_fragment')) $sheet_inner=af_aa_surface_fragment($sheet_inner,$sheet_owner_uid,'sheet');
    if ($wrap_surface) {
        $attributes = ' data-element="' . $sheet_element_theme_key . '" data-element-surface="sheet" data-af-element-effect-host="sheet"';
        $sheet_inner = '<div class="af-aa-context af-aa-context--sheet af-apui-surface-body atf-active"' . $attributes . '>' . $sheet_inner . '</div>';
    }
    return $sheet_inner;
}

function af_charactersheets_render_sheet_page(string $slug): void
{
    global $templates, $mybb, $headerinclude, $htmloption, $theme;

    if (function_exists('af_front_ensure_header_bits')) {
        af_front_ensure_header_bits();
    }

    $surface_context = [];
    $sheet_inner = af_charactersheets_build_sheet_inner_html($slug, '', false, $surface_context);
    $sheet_surface_attributes = ' data-element="' . htmlspecialchars_uni((string)($surface_context['element_key'] ?? '')) . '" data-element-surface="sheet" data-af-element-effect-host="sheet"';
    if ($sheet_inner === '') {
        error_no_permission();
        exit;
    }

    $isEmbed = (string)$mybb->get_input('embed') === '1';
    $isAjax = (string)$mybb->get_input('ajax') === '1';
    $surface = strtolower(trim((string)$mybb->get_input('af_apui_surface')));
    $isSheetSurfaceRequest = ($surface === 'sheet');
    $sheet_page_shell_class = (!$isEmbed && !$isAjax && !$isSheetSurfaceRequest)
        ? 'pun atf-page-shell ' : '';

    // ajax/fragments only for partial in-page rendering (profile tabs, inline loads).
    // iframe modal route from postbit must be content-only (no forum chrome),
    // but still keep {$headerinclude} so theme/plugin assets are available.
    if ($isAjax && !$isEmbed && !$isSheetSurfaceRequest) {
        $page = '<div class="af-aa-context af-aa-context--sheet af-apui-surface-body atf-active"' . $sheet_surface_attributes . '>' . $sheet_inner . '</div>';
    } elseif ($isEmbed) {
        $tplModal = $templates->get('charactersheet_modal');
        eval("\$page = \"" . $tplModal . "\";");
    } else {
        $tplFull = $templates->get('charactersheet_fullpage');
        eval("\$page = \"" . $tplFull . "\";");
    }

    $page = af_charactersheets_canonicalize_assets_html($page);
    // ATF-TS-11.1-D: mark the rendered character sheet surface; DB-first template rows stay untouched.
    if (strpos($page, 'af-cs-page') !== false
        && strpos($page, 'data-atf-component="atf.charactersheet.page"') === false) {
        $csSurface = function_exists('af_atf_surface_attributes') ? af_atf_surface_attributes('atf.charactersheet.page') : '';
        if ($csSurface !== '') {
            $page = preg_replace('~<div\b([^>]*\baf-cs-page\b[^>]*)>~', '<div$1' . $csSurface . '>', $page, 1);
        }
    }
    output_page($page);
    exit;
}

/* -------------------- HELPERS -------------------- */

function af_charactersheets_build_attributes_html(array $view, bool $can_edit, bool $can_view_pool, bool $can_staff_reset = false, bool $attributes_locked = false): string
{
    $rows = [];
    $labels = (array)($view['labels'] ?? []);
    foreach ($labels as $key => $label) {
        $base = (float)($view['base'][$key] ?? 0);
        $allocated = (float)($view['allocated'][$key] ?? 0);
        $bonus = (float)($view['bonus'][$key] ?? 0);
        $final = (float)($view['final'][$key] ?? 0);

        $input = $can_edit
            ? '<input type="number" min="0" step="1" value="' . htmlspecialchars_uni((string)$allocated)
                . '" data-afcs-attr-input="' . htmlspecialchars_uni($key) . '" class="af-cs-attr-input" />'
            : '<span class="af-cs-attr-readonly">' . htmlspecialchars_uni((string)$allocated) . '</span>';

        $rows[] = '<div class="af-cs-attr-card">'
            . '<div class="af-cs-attr-card__head">'
            . '<div class="af-cs-attr-label">' . htmlspecialchars_uni($label) . '</div>'
            . '<div class="af-cs-attr-final">' . htmlspecialchars_uni((string)$final) . '</div>'
            . '</div>'
            . '<div class="af-cs-attr-card__meta">'
            . '<div class="af-cs-attr-card__stat"><span>Авто (ур.)</span><strong>' . htmlspecialchars_uni((string)$base) . '</strong></div>'
            . '<div class="af-cs-attr-card__stat"><span>Бонус</span><strong>' . htmlspecialchars_uni((string)$bonus) . '</strong></div>'
            . '<div class="af-cs-attr-card__stat"><span>Распределено</span>' . $input . '</div>'
            . '</div>'
            . '</div>';
    }

    $attributes_rows_html = implode('', $rows);
    $attributes_pool_max = (int)($view['pool_max'] ?? 0);
    $attributes_pool_remaining = (int)($view['remaining'] ?? 0);
    $attributes_pool_spent = (int)($view['spent'] ?? 0);
    $attributes_pool_html = '';
    if ($can_view_pool) {
        $attributes_pool_html = '<div class="af-cs-attr-pool">'
            . '<div>Пул: <strong>' . htmlspecialchars_uni((string)$attributes_pool_max) . '</strong></div>'
            . '<div>Распределено: <strong data-afcs-pool-spent>' . htmlspecialchars_uni((string)$attributes_pool_spent) . '</strong></div>'
            . '<div>Осталось: <strong data-afcs-pool-remaining>' . htmlspecialchars_uni((string)$attributes_pool_remaining) . '</strong></div>'
            . '</div>';
    }

    $error_items = [];
    foreach ((array)($view['errors'] ?? []) as $error) {
        $error_items[] = '<div class="af-cs-warning">' . htmlspecialchars_uni((string)$error) . '</div>';
    }
    $attributes_errors_html = implode('', $error_items);

    $choice_items = [];
    foreach ((array)($view['choice_details'] ?? []) as $choice) {
        $choice_key = (string)($choice['choice_key'] ?? '');
        $label = (string)($choice['label'] ?? '');
        $pick = max(1, (int)($choice['pick'] ?? 1));
        if ($choice_key === '') {
            continue;
        }
        $chosen_values = $view['choices'][$choice_key] ?? ($choice['chosen'] ?? []);
        if (is_string($chosen_values)) {
            $chosen_values = array_filter(array_map('trim', explode(',', $chosen_values)));
        }
        if (!is_array($chosen_values)) {
            $chosen_values = [$chosen_values];
        }
        $chosen_values = array_values(array_unique(array_filter($chosen_values, 'is_string')));

        $selects = [];
        for ($i = 0; $i < $pick; $i++) {
            $select_options = '<option value="">—</option>';
            foreach ($labels as $key => $attrLabel) {
                $selected = (($chosen_values[$i] ?? '') === $key) ? ' selected' : '';
                $select_options .= '<option value="' . htmlspecialchars_uni($key) . '"' . $selected . '>'
                    . htmlspecialchars_uni($attrLabel) . '</option>';
            }
            $selects[] = '<select data-afcs-choice-key="' . htmlspecialchars_uni($choice_key) . '" data-afcs-choice-index="' . $i . '">' . $select_options . '</select>';
        }
        $choice_items[] = '<div class="af-cs-choice-row">'
            . '<label>' . htmlspecialchars_uni($label) . ($pick > 1 ? ' (выбрать ' . $pick . ')' : '') . '</label>'
            . '<div class="af-cs-choice-row__selects">' . implode('', $selects) . '</div>'
            . '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-choice-save="' . htmlspecialchars_uni($choice_key) . '">Применить</button>'
            . '</div>';
    }
    $attributes_choice_html = ($can_edit && $choice_items)
        ? '<div class="af-cs-choices">' . implode('', $choice_items) . '</div>'
        : '';
    $attributes_actions_html = $can_edit
        ? '<button type="button" class="af-cs-btn" data-afcs-save-attributes="1">Сохранить распределение</button>'
        : '<div class="af-cs-muted">' . ($attributes_locked ? 'Распределение зафиксировано.' : 'Редактирование недоступно.') . '</div>';

    if ($can_staff_reset) {
        $attributes_actions_html .= '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-reset-attributes="1">Сброс</button>';
    }

    $attributes_can_edit = $can_edit ? 1 : 0;
    $attributes_gear_html = $can_edit
        ? '<button type="button" class="af-cs-attrs__gear" data-afcs-attrs-toggle aria-label="Редактировать распределение" title="Редактировать распределение"><i class="fa-solid fa-gear" aria-hidden="true"></i></button>'
        : '';

    global $templates;
    $tpl = $templates->get('charactersheet_attributes');
    eval("\$out = \"" . $tpl . "\";");
    return $out;

}

function af_charactersheets_build_progress_html(array $view, array $sheet, bool $can_award, bool $can_view_ledger): string
{
    $sheet_id = (int)($sheet['id'] ?? 0);
    $level = (int)($view['level'] ?? 1);
    $exp = (float)($view['exp'] ?? 0);
    $next = (float)($view['next_req'] ?? 0);
    $percent = (int)($view['level_percent'] ?? 0);
    $exp_label = htmlspecialchars_uni((string)($view['level_exp_label'] ?? ''));
    $profile_chip_html = af_charactersheets_build_owner_profile_chip((int)($sheet['uid'] ?? 0));

    $skill_points_free = (int)($view['skill_pool_remaining'] ?? 0);

    $points_html = '';
    if ($can_view_ledger) {
        $points_html = '<div>Свободные очки навыков: <strong>' . htmlspecialchars_uni((string)$skill_points_free) . '</strong></div>';
        $bonus_sources = (array)($view['bonus_sources'] ?? []);
        if ($bonus_sources) {
            $points_html .= '<div class="af-cs-muted">Источник бонусов: '
                . htmlspecialchars_uni(implode(', ', $bonus_sources))
                . '</div>';
        }
    }
    $ledger_toggle_html = '';
    $ledger_block_html = '';
    $manual_award_html = '';
    $manual_award_toggle_html = '';

    global $templates;
    $tpl = $templates->get('charactersheet_progress');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_build_owner_profile_chip(int $owner_uid): string
{
    if ($owner_uid <= 0) {
        return '';
    }

    $profile_url = '/member.php?action=profile&amp;uid=' . $owner_uid;

    return '<a class="af-cs-chip af-cs-profile-chip" href="' . $profile_url . '">Профиль</a>';
}

function af_charactersheets_build_stats_html(array $index): string
{
    return '';
}

function af_charactersheets_render_stat_bar(string $label, string $value, int $percent): string
{
    $percent = max(0, min(100, $percent));
    return '<div class="af-cs-stat">'
        . '<div class="af-cs-stat__label">' . htmlspecialchars_uni($label) . '</div>'
        . '<div class="af-cs-stat__value">' . htmlspecialchars_uni($value) . '</div>'
        . '<div class="af-cs-progress" role="progressbar" aria-valuenow="' . $percent . '" aria-valuemin="0" aria-valuemax="100">'
        . '<span style="width:' . $percent . '%"></span>'
        . '</div>'
        . '</div>';
}

function af_charactersheets_render_stat_value(string $label, string $value): string
{
    return '<div class="af-cs-stat">'
        . '<div class="af-cs-stat__label">' . htmlspecialchars_uni($label) . '</div>'
        . '<div class="af-cs-stat__value">' . htmlspecialchars_uni($value) . '</div>'
        . '</div>';
}

function af_cs_kb_skill_meta(string $skillKey): array
{
    static $cache = [];

    $skillKey = trim($skillKey);
    if ($skillKey === '') {
        return [
            'attribute' => '',
            'rank_max' => 5,
            'title_ru' => '',
            'title_en' => '',
        ];
    }

    if (isset($cache[$skillKey])) {
        return $cache[$skillKey];
    }

    $meta = [
        'attribute' => '',
        'rank_max' => 5,
        'title_ru' => '',
        'title_en' => '',
    ];

    $entry = af_charactersheets_kb_get_entry('skill', $skillKey);
    if (empty($entry)) {
        $entry = af_charactersheets_kb_get_entry('skills', $skillKey);
    }
    if (empty($entry)) {
        return $cache[$skillKey] = $meta;
    }

    $meta['title_ru'] = trim((string)($entry['title_ru'] ?? ''));
    $meta['title_en'] = trim((string)($entry['title_en'] ?? ''));

    $rules = cs_kb_get_data_rules($entry);
    $skill = is_array($rules['skill'] ?? null) ? $rules['skill'] : [];

    $attribute = strtolower(trim((string)($skill['attribute'] ?? '')));
    if ($attribute === '') {
        $attribute = strtolower(trim((string)($skill['key_stat'] ?? '')));
    }
    $allowed = af_charactersheets_default_attributes();
    if ($attribute !== '' && array_key_exists($attribute, $allowed)) {
        $meta['attribute'] = $attribute;
    }

    $rankMax = (int)($skill['rank_max'] ?? $rules['rank_max'] ?? 0);
    if ($rankMax > 0) {
        $meta['rank_max'] = $rankMax;
    }

    return $cache[$skillKey] = $meta;
}

function af_charactersheets_build_skills_html(array $view, bool $can_manage, bool $can_view_pool, bool $can_staff_reset = false, bool $skills_locked = false): string
{
    $skills = (array)($view['skills'] ?? []);
    $active_grouped = [];
    $catalog_grouped = [];
    $fixed_sources = [
        'race' => 'раса',
        'race_variant' => 'вариант расы',
        'class' => 'класс',
        'theme' => 'тема',
        'race_choice' => 'выбор расы',
        'race_variant_choice' => 'выбор варианта расы',
        'class_choice' => 'выбор класса',
        'theme_choice' => 'выбор темы',
    ];
    $rank_names = [];
    $rank_config = af_charactersheets_skill_rank_config();
    foreach ($rank_config as $rank => $row) {
        $rank = (int)$rank;
        $title = af_charactersheets_is_ru()
            ? trim((string)($row['title_ru'] ?? ''))
            : trim((string)($row['title_en'] ?? ''));
        if ($title === '') {
            $title = trim((string)($row['title_ru'] ?? $row['title_en'] ?? ''));
        }
        $rank_names[$rank] = $title !== '' ? $title : ('Ранг ' . $rank);
    }

    foreach ($skills as $skill) {
        $category_raw = trim((string)($skill['category'] ?? ''));
        $category = $category_raw !== '' ? $category_raw : 'skills';
        if (!empty($skill['is_active'])) {
            if (!isset($active_grouped[$category])) {
                $active_grouped[$category] = [];
            }
            $active_grouped[$category][] = $skill;
        }

        $skill_rank = max(0, (int)($skill['skill_rank'] ?? 0));
        $rank_max = max(1, (int)($skill['rank_max'] ?? 1));
        if ($skill_rank < $rank_max) {
            if (!isset($catalog_grouped[$category])) {
                $catalog_grouped[$category] = [];
            }
            $catalog_grouped[$category][] = $skill;
        }
    }

    $available_skill_points = max(0, (int)($view['skill_pool_remaining'] ?? 0));

    $build_rank_chip = static function (int $rank, int $rank_max, array $rank_names): string {
        $rank_name = (string)($rank_names[$rank] ?? ('Ранг ' . $rank));
        $rank_class = 'af-cs-rank-chip--rank-' . max(0, $rank);
        return '<span class="af-cs-rank-chip ' . htmlspecialchars_uni($rank_class) . '">' . htmlspecialchars_uni($rank_name) . ' (' . $rank . '/' . $rank_max . ')</span>';
    };

    $build_attr_label = static function (string $attr_label): string {
        $attr_label = trim($attr_label);
        if ($attr_label === '') {
            return '';
        }
        return '<span>(' . htmlspecialchars_uni($attr_label) . ')</span>';
    };

    $skill_attribute_labels = [
        'str' => 'Сила',
        'dex' => 'Ловкость',
        'con' => 'Телосложение',
        'int' => 'Интеллект',
        'wis' => 'Мудрость',
        'cha' => 'Харизма',
    ];
    $sheet_attributes = (array)($view['final'] ?? []);
    $is_debug_user = !empty($GLOBALS['mybb']->usergroup['cancp'])
        || !empty($GLOBALS['mybb']->usergroup['issupermod'])
        || !empty($GLOBALS['mybb']->usergroup['canmodcp']);

    $items = [];
    $catalog_items = [];

    foreach ($active_grouped as $category => $rows) {
        if (strtolower($category) !== 'general') {
            $items[] = '<div class="af-cs-skill-category">' . htmlspecialchars_uni($category) . '</div>';
        }

        foreach ($rows as $skill) {
            $skill_key = (string)($skill['skill_key'] ?? '');
            $title = (string)($skill['title'] ?? $skill_key);
            $attribute = strtolower(trim((string)($skill['attribute'] ?? $skill['attr_key'] ?? $skill['key_stat'] ?? '')));
            $attr_label = trim((string)($skill['attribute_label'] ?? $skill['attr_label'] ?? ($skill_attribute_labels[$attribute] ?? '')));
            $skill_rank = max(0, (int)($skill['skill_rank'] ?? 0));
            $rank_max = max(1, (int)($skill['rank_max'] ?? 5));
            $source = (string)($skill['source'] ?? 'manual');
            $notes = (string)($skill['notes'] ?? '');
            $rank_bonus = af_charactersheets_skill_rank_bonus_for_rank($skill_rank);
            $sheet_attr_value = (float)($sheet_attributes[$attribute] ?? 0);
            $total_value = (float)($skill['total'] ?? ($rank_bonus + $sheet_attr_value));
            $total_label = af_charactersheets_format_signed($total_value);
            $source_chip = '';
            if (isset($fixed_sources[$source])) {
                $source_chip = '<span class="af-cs-rank-chip is-source">Получено: ' . htmlspecialchars_uni($fixed_sources[$source]) . '</span>';
            }

            $controls = '';
            if ($can_manage && $skill_key !== '') {
                $can_increase = $skill_rank < $rank_max;
                if ($can_increase) {
                    $next_rank = $skill_rank + 1;
                    $next_rank_cost = af_charactersheets_skill_rank_cost_for_target($next_rank);
                    $buy_disabled = $available_skill_points >= $next_rank_cost ? '' : ' disabled';
                    $action_label = $skill_rank > 0 ? 'Улучшить' : 'Купить';
                    $action_btn = '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-skill-buy="1" data-skill-key="' . htmlspecialchars_uni($skill_key) . '"' . $buy_disabled . '>' . $action_label . '</button>';
                } else {
                    $action_btn = '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" disabled>Макс</button>';
                }

                $reset_btn = '';
                if ($can_staff_reset && $skill_rank > 0) {
                    $reset_btn = '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-skill-unbuy="1" data-skill-key="' . htmlspecialchars_uni($skill_key) . '">Сброс</button>';
                }
                $controls = '<div class="af-cs-skill-controls-inline">' . $action_btn . $reset_btn . '</div>';
            }

            $debug_attribute = $is_debug_user ? '<!-- afcs skill ' . htmlspecialchars_uni($skill_key) . ' attribute=' . htmlspecialchars_uni($attribute !== '' ? $attribute : '—') . ' -->' : '';
            $items[] = '<div class="af-cs-skill-item" data-attribute="' . htmlspecialchars_uni($attribute) . '">'
                . '<div class="af-cs-skill-left">'
                . '<div class="af-cs-skill-name">' . htmlspecialchars_uni($title) . $build_attr_label($attr_label) . '</div>'
                . ($notes !== '' ? '<div class="af-cs-muted">' . htmlspecialchars_uni($notes) . '</div>' : '')
                . $debug_attribute
                . '<div class="af-cs-skill-meta">' . $build_rank_chip($skill_rank, $rank_max, $rank_names) . $source_chip . '</div>'
                . '</div>'
                . '<div class="af-cs-skill-right">'
                . '<div class="af-cs-skill-total">' . htmlspecialchars_uni($total_label) . '</div>'
                . $controls
                . '</div>'
                . '</div>';
        }
    }

    foreach ($catalog_grouped as $category => $rows) {
        if (strtolower($category) !== 'general') {
            $catalog_items[] = '<div class="af-cs-skill-category">' . htmlspecialchars_uni($category) . '</div>';
        }

        foreach ($rows as $skill) {
            $skill_key = (string)($skill['skill_key'] ?? '');
            if ($skill_key === '') {
                continue;
            }
            $title = (string)($skill['title'] ?? $skill_key);
            $attribute = strtolower(trim((string)($skill['attribute'] ?? $skill['attr_key'] ?? $skill['key_stat'] ?? '')));
            $attr_label = trim((string)($skill['attribute_label'] ?? $skill['attr_label'] ?? ($skill_attribute_labels[$attribute] ?? '')));
            $skill_rank = max(0, (int)($skill['skill_rank'] ?? 0));
            $rank_max = max(1, (int)($skill['rank_max'] ?? 5));
            $source = (string)($skill['source'] ?? 'manual');
            $notes = (string)($skill['notes'] ?? '');

            $source_chip = '';
            if (isset($fixed_sources[$source])) {
                $source_chip = '<span class="af-cs-rank-chip is-source">Получено: ' . htmlspecialchars_uni($fixed_sources[$source]) . '</span>';
            }

            $next_rank = $skill_rank + 1;
            $next_rank_cost = af_charactersheets_skill_rank_cost_for_target($next_rank);
            $buy_disabled = $available_skill_points >= $next_rank_cost ? '' : ' disabled';
            $action_label = $skill_rank > 0 ? 'Улучшить' : 'Купить';
            $catalog_action_btn = '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-skill-buy="1" data-skill-key="' . htmlspecialchars_uni($skill_key) . '"' . $buy_disabled . '>' . $action_label . '</button>';

            $catalog_debug_attribute = $is_debug_user ? '<!-- afcs skill ' . htmlspecialchars_uni($skill_key) . ' attribute=' . htmlspecialchars_uni($attribute !== '' ? $attribute : '—') . ' -->' : '';
            $catalog_items[] = '<div class="af-cs-skill-catalog-item" data-attribute="' . htmlspecialchars_uni($attribute) . '">'
                . '<div class="af-cs-skill-catalog-item__main">'
                . '<div class="af-cs-skill-name">' . htmlspecialchars_uni($title) . $build_attr_label($attr_label) . '</div>'
                . ($notes !== '' ? '<div class="af-cs-muted">' . htmlspecialchars_uni($notes) . '</div>' : '')
                . $catalog_debug_attribute
                . '<div class="af-cs-skill-meta">'
                . $build_rank_chip($skill_rank, $rank_max, $rank_names)
                . $source_chip
                . '</div>'
                . '</div>'
                . '<div class="af-cs-skill-catalog-item__action">' . $catalog_action_btn . '</div>'
                . '</div>';
        }
    }

    if (!$items) {
        $items[] = '<div class="af-cs-muted">Навыков пока нет.</div>';
    }

    if ($is_debug_user && !empty($view['debug_skills_attributes']) && is_array($view['debug_skills_attributes'])) {
        foreach ((array)$view['debug_skills_attributes'] as $dbgKey => $dbgStat) {
            $items[] = '<!-- afcs skill: ' . htmlspecialchars_uni((string)$dbgKey) . ' attribute=' . htmlspecialchars_uni((string)$dbgStat) . ' -->';
        }
    }

    $skills_html = implode('', $items);
    $catalog_html = '';
    if ($can_manage) {
        $catalog_html = '<div class="af-cs-skill-catalog" data-afcs-skill-catalog-panel hidden>'
            . '<div class="af-cs-skill-catalog__head">'
            . '<strong>Каталог навыков</strong>'
            . '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-skill-catalog-close="1">Закрыть</button>'
            . '</div>'
            . '<div class="af-cs-skill-catalog__list">'
            . ($catalog_items ? implode('', $catalog_items) : '<div class="af-cs-muted">Навыки для покупки не найдены.</div>')
            . '</div>'
            . '</div>';
    }

    $skill_pool_html = '';
    if ($can_view_pool) {
        $buy_disabled = $available_skill_points > 0 ? '' : ' disabled';
        $skill_pool_html = '<div class="af-cs-skill-pool">'
            . '<div>Пул навыков: <strong>' . htmlspecialchars_uni((string)($view['skill_pool_total'] ?? 0)) . '</strong></div>'
            . '<div>Потрачено: <strong>' . htmlspecialchars_uni((string)($view['skill_pool_spent'] ?? 0)) . '</strong></div>'
            . '<div>Доступно: <strong>' . htmlspecialchars_uni((string)($view['skill_pool_remaining'] ?? 0)) . '</strong></div>'
            . ($can_manage ? '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-skill-catalog-open="1"' . $buy_disabled . '>Купить навык</button>' : '')
            . ($can_staff_reset ? '<button type="button" class="af-cs-skill-btn af-cs-skill-btn--wide" data-afcs-reset-skills="1">Сброс</button>' : '')
            . '</div>';
    }

    $choice_html = '';
    $skill_pick_choice_items = [];
    $skill_choice_source_labels = [
        'race' => 'раса',
        'race_variant' => 'вариант расы',
        'class' => 'класс',
        'theme' => 'тема',
    ];
    foreach ((array)($view['skill_pick_choice_details'] ?? []) as $choice) {
        $choice_key = (string)($choice['choice_key'] ?? '');
        if ($choice_key === '') {
            continue;
        }
        $pick = max(1, (int)($choice['pick'] ?? 1));
        $source = (string)($choice['source'] ?? '');
        $source_label = (string)($skill_choice_source_labels[$source] ?? $source);
        $id_label = (string)($choice['id'] ?? '');
        $label = 'Выбор навыка' . ($id_label !== '' ? (' (' . $id_label . ')') : '');
        if ($source_label !== '') {
            $label .= ' · ' . $source_label;
        }

        $selected = array_values(array_unique(array_filter((array)($choice['selected'] ?? []))));
        $options = (array)($choice['options'] ?? []);
        $selects = [];
        for ($i = 0; $i < $pick; $i++) {
            $current = (string)($selected[$i] ?? '');
            $option_html = '<option value="">— выбрать навык —</option>';
            foreach ($options as $option_key => $option_title) {
                $is_used = in_array((string)$option_key, $selected, true) && $current !== (string)$option_key;
                $selected_attr = $current === (string)$option_key ? ' selected' : '';
                $disabled_attr = $is_used ? ' disabled' : '';
                $option_html .= '<option value="' . htmlspecialchars_uni((string)$option_key) . '"' . $selected_attr . $disabled_attr . '>' . htmlspecialchars_uni((string)$option_title) . '</option>';
            }
            $selects[] = '<select data-afcs-choice-key="' . htmlspecialchars_uni($choice_key) . '" data-afcs-choice-index="' . $i . '">' . $option_html . '</select>';
        }

        $status = 'Не выбрано';
        if ($selected) {
            $labels = [];
            foreach ($selected as $selected_key) {
                $labels[] = (string)($options[$selected_key] ?? $selected_key);
            }
            $status = 'Выбрано: ' . implode(', ', $labels);
        }

        $grant_mode = (string)($choice['grant_mode'] ?? 'rank');
        $grant_hint = $grant_mode === 'points'
            ? 'Бонус: +' . max(0, (int)($choice['points_value'] ?? 0)) . ' очк. навыков за выбор'
            : 'Бонус: ранг ' . max(1, (int)($choice['rank_value'] ?? 1)) . ' за выбор';

        $apply_btn = $can_manage
            ? '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-choice-save="' . htmlspecialchars_uni($choice_key) . '">Применить выбор</button>'
            : '';

        $skill_pick_choice_items[] = '<div class="af-cs-choice-row">'
            . '<div><strong>' . htmlspecialchars_uni($label) . '</strong><div class="af-cs-muted">Выбрать: ' . $pick . '. ' . htmlspecialchars_uni($grant_hint) . '</div><div class="af-cs-muted">' . htmlspecialchars_uni($status) . '</div></div>'
            . '<div class="af-cs-choice-row__selects">' . implode('', $selects) . '</div>'
            . $apply_btn
            . '</div>';
    }
    if ($skill_pick_choice_items) {
        $choice_html = '<div class="af-cs-skill-pool"><div><strong>Бесплатные выборы</strong></div><div class="af-cs-choices">' . implode('', $skill_pick_choice_items) . '</div></div>';
    }

    global $templates;
    $tpl = $templates->get('charactersheet_skills');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_build_knowledge_html(array $view, bool $can_edit, bool $can_view_pool, bool $can_manage_selected = false): string
{
    global $mybb;

    $knowledge_entries = af_charactersheets_get_kb_entries_by_type('knowledge');
    $language_entries = af_charactersheets_get_kb_entries_by_type('language');

    $knowledge_selected = array_values(array_unique(array_filter((array)($view['knowledge']['selected'] ?? []))));
    $knowledge_bonus = array_values(array_unique(array_filter((array)($view['knowledge']['bonus'] ?? []))));
    $knowledge_remaining = max(0, (int)($view['knowledge']['remaining'] ?? 0));
    $knowledge_total = max(0, (int)($view['knowledge']['total_choices'] ?? 0));
    $knowledge_selected_count = count($knowledge_selected);
    $knowledge_bonus_count = count($knowledge_bonus);

    $language_selected = array_values(array_unique(array_filter((array)($view['languages']['selected'] ?? []))));
    $language_bonus = array_values(array_unique(array_filter((array)($view['languages']['bonus'] ?? []))));
    $language_remaining = max(0, (int)($view['languages']['remaining'] ?? 0));
    $language_total = max(0, (int)($view['languages']['total_choices'] ?? 0));
    $language_selected_count = count($language_selected);
    $language_bonus_count = count($language_bonus);

    $source_labels = [
        'race' => 'Раса',
        'race_variant' => 'Вариант расы',
        'class' => 'Класс',
        'theme' => 'Тема',
        'other' => 'Прочее',
    ];

    $sum_grant_slots = static function (array $grants, string $resource): int {
        $sum = 0;
        foreach ($grants as $grant) {
            if (!is_array($grant)) {
                continue;
            }
            $type = strtolower(trim((string)($grant['type'] ?? $grant['op'] ?? '')));
            if ($type !== 'resource' && $type !== 'resource_slot' && $type !== 'slot') {
                continue;
            }
            $name = strtolower(trim((string)($grant['resource'] ?? $grant['name'] ?? $grant['target'] ?? '')));
            if ($name !== strtolower($resource)) {
                continue;
            }
            $sum += (int)($grant['amount'] ?? $grant['value'] ?? 0);
        }
        return $sum;
    };

    $source_rules = [
        'race' => cs_kb_rules_normalize((array)($view['ctx']['sources']['race']['rules'] ?? [])),
        'race_variant' => cs_kb_rules_normalize((array)($view['ctx']['sources']['race_variant']['rules'] ?? [])),
        'class' => cs_kb_rules_normalize((array)($view['ctx']['sources']['class']['rules'] ?? [])),
        'theme' => cs_kb_rules_normalize((array)($view['ctx']['sources']['theme']['rules'] ?? [])),
    ];

    $knowledge_source_breakdown = [];
    $language_source_breakdown = [];
    foreach ($source_rules as $source_key => $rules) {
        $knowledge_source_breakdown[$source_key] = (int)($rules['fixed']['knowledge_slots'] ?? 0)
            + (int)($rules['fixed_bonuses']['knowledge_slots'] ?? 0)
            + $sum_grant_slots((array)($rules['grants'] ?? []), 'knowledge_slots');
        $language_source_breakdown[$source_key] = (int)($rules['fixed']['language_slots'] ?? 0)
            + (int)($rules['fixed_bonuses']['language_slots'] ?? 0)
            + $sum_grant_slots((array)($rules['grants'] ?? []), 'language_slots');
    }

    $int_value = (float)($view['final']['int'] ?? 0);
    $knowledge_base_choices = (int)($mybb->settings['af_charactersheets_knowledge_base_choices'] ?? 0);
    $knowledge_per_int = (float)($mybb->settings['af_charactersheets_knowledge_per_int'] ?? 0);
    $knowledge_from_int = (int)floor($int_value * $knowledge_per_int);

    $knowledge_sources = [
        'Базовые слоты' => $knowledge_base_choices,
        'INT модификатор' => $knowledge_from_int,
        $source_labels['race'] => (int)$knowledge_source_breakdown['race'],
        $source_labels['race_variant'] => (int)$knowledge_source_breakdown['race_variant'],
        $source_labels['class'] => (int)$knowledge_source_breakdown['class'],
        $source_labels['theme'] => (int)$knowledge_source_breakdown['theme'],
    ];
    $knowledge_known_sum = array_sum($knowledge_sources);
    if ($knowledge_total > $knowledge_known_sum) {
        $knowledge_sources[$source_labels['other']] = $knowledge_total - $knowledge_known_sum;
    }

    $language_sources = [
        $source_labels['race'] => (int)$language_source_breakdown['race'],
        $source_labels['race_variant'] => (int)$language_source_breakdown['race_variant'],
        $source_labels['class'] => (int)$language_source_breakdown['class'],
        $source_labels['theme'] => (int)$language_source_breakdown['theme'],
    ];
    $language_known_sum = array_sum($language_sources);
    if ($language_total > $language_known_sum) {
        $language_sources[$source_labels['other']] = $language_total - $language_known_sum;
    }

    $render_source_chips = static function (array $sources): string {
        $chips = [];
        foreach ($sources as $label => $value) {
            if ((int)$value === 0) {
                continue;
            }
            $chips[] = '<span class="af-cs-knowledge-source-chip"><em>' . htmlspecialchars_uni((string)$label) . '</em><strong>+' . htmlspecialchars_uni((string)(int)$value) . '</strong></span>';
        }
        if (!$chips) {
            return '<span class="af-cs-muted">Нет бонусных источников.</span>';
        }
        return implode('', $chips);
    };

    $knowledge_options = '<option value="">— выбрать знание —</option>';
    foreach ($knowledge_entries as $entry) {
        $key = (string)($entry['key'] ?? '');
        if ($key === '') {
            continue;
        }
        $title = af_charactersheets_kb_pick_text($entry, 'title');
        $knowledge_options .= '<option value="' . htmlspecialchars_uni($key) . '">' . htmlspecialchars_uni($title !== '' ? $title : $key) . '</option>';
    }

    $language_options = '<option value="">— выбрать язык —</option>';
    foreach ($language_entries as $entry) {
        $key = (string)($entry['key'] ?? '');
        if ($key === '') {
            continue;
        }
        $title = af_charactersheets_kb_pick_text($entry, 'title');
        $language_options .= '<option value="' . htmlspecialchars_uni($key) . '">' . htmlspecialchars_uni($title !== '' ? $title : $key) . '</option>';
    }

    $render_item = static function (string $kind, string $key, bool $is_bonus, bool $can_edit, bool $can_manage_selected): string {
        $entry = af_charactersheets_kb_get_entry($kind, $key);
        $label = af_charactersheets_kb_pick_text($entry, 'title');
        $desc = af_charactersheets_kb_pick_text($entry, 'short');
        if ($desc === '') {
            $desc = af_charactersheets_kb_pick_text($entry, 'description');
        }

        $status = $is_bonus
            ? '<em class="af-cs-knowledge-tag af-cs-knowledge-tag--bonus">Авто</em>'
            : '<em class="af-cs-knowledge-tag af-cs-knowledge-tag--manual">' . ($can_manage_selected ? 'Выбор' : 'Выбор зафиксирован') . '</em>';

        $remove = '';
        if (!$is_bonus && $can_edit && $can_manage_selected) {
            $remove = '<button type="button" class="af-cs-knowledge-remove" data-afcs-knowledge-remove="1" data-afcs-knowledge-type="' . htmlspecialchars_uni($kind) . '" data-afcs-knowledge-key="' . htmlspecialchars_uni($key) . '" title="Убрать">×</button>';
        }

        return '<article class="af-cs-knowledge-card' . ($is_bonus ? ' is-bonus' : '') . '">'
            . '<div class="af-cs-knowledge-card__head">'
            . '<strong class="af-cs-knowledge-title">' . htmlspecialchars_uni($label !== '' ? $label : $key) . '</strong>'
            . $status
            . $remove
            . '</div>'
            . ($desc !== '' ? '<div class="af-cs-knowledge-desc">' . htmlspecialchars_uni($desc) . '</div>' : '')
            . '</article>';
    };

    $knowledge_selected_items = [];
    foreach ($knowledge_selected as $key) {
        $knowledge_selected_items[] = $render_item('knowledge', (string)$key, false, $can_edit, $can_manage_selected);
    }
    if (!$knowledge_selected_items) {
        $knowledge_selected_items[] = '<div class="af-cs-knowledge-empty"><strong>Пока пусто</strong><span>Выбранные вручную знания появятся здесь.</span></div>';
    }

    $knowledge_bonus_items = [];
    foreach ($knowledge_bonus as $key) {
        $knowledge_bonus_items[] = $render_item('knowledge', (string)$key, true, false, false);
    }
    if (!$knowledge_bonus_items) {
        $knowledge_bonus_items[] = '<div class="af-cs-knowledge-empty"><strong>Нет автодобавлений</strong><span>Бонусные знания от расы, класса или темы пока отсутствуют.</span></div>';
    }

    $language_selected_items = [];
    foreach ($language_selected as $key) {
        $language_selected_items[] = $render_item('language', (string)$key, false, $can_edit, $can_manage_selected);
    }
    if (!$language_selected_items) {
        $language_selected_items[] = '<div class="af-cs-knowledge-empty"><strong>Пока пусто</strong><span>Выбранные вручную языки появятся здесь.</span></div>';
    }

    $language_bonus_items = [];
    foreach ($language_bonus as $key) {
        $language_bonus_items[] = $render_item('language', (string)$key, true, false, false);
    }
    if (!$language_bonus_items) {
        $language_bonus_items[] = '<div class="af-cs-knowledge-empty"><strong>Нет автодобавлений</strong><span>Бонусные языки от источников пока не выданы.</span></div>';
    }

    $knowledge_selected_items_html = implode('', $knowledge_selected_items);
    $knowledge_bonus_items_html = implode('', $knowledge_bonus_items);
    $language_selected_items_html = implode('', $language_selected_items);
    $language_bonus_items_html = implode('', $language_bonus_items);

    $knowledge_form = '';
    $language_form = '';
    if ($can_edit) {
        $knowledge_form = '<div class="af-cs-knowledge-form">'
            . '<select class="af-cs-knowledge-select" data-afcs-knowledge-select="knowledge" aria-label="Выбор знания">' . $knowledge_options . '</select>'
            . '<button type="button" class="af-cs-btn af-cs-btn--ghost af-cs-knowledge-add-btn" data-afcs-knowledge-add="1" data-afcs-knowledge-type="knowledge">Добавить</button>'
            . '</div>';
        if (!$can_manage_selected && $knowledge_selected_count > 0) {
            $knowledge_form .= '<div class="af-cs-muted">Выбранные знания зафиксированы и недоступны для удаления.</div>';
        }
        $language_form = '<div class="af-cs-knowledge-form">'
            . '<select class="af-cs-knowledge-select" data-afcs-knowledge-select="language" aria-label="Выбор языка">' . $language_options . '</select>'
            . '<button type="button" class="af-cs-btn af-cs-btn--ghost af-cs-knowledge-add-btn" data-afcs-knowledge-add="1" data-afcs-knowledge-type="language">Добавить</button>'
            . '</div>';
        if (!$can_manage_selected && $language_selected_count > 0) {
            $language_form .= '<div class="af-cs-muted">Выбранные языки зафиксированы и недоступны для удаления.</div>';
        }
    }

    $knowledge_overview_html = '';
    if ($can_view_pool) {
        $knowledge_overview_html = '<div class="af-cs-knowledge-overview-grid">'
            . '<section class="af-cs-knowledge-overview-card">'
            . '<h4>Слоты знаний</h4>'
            . '<div class="af-cs-knowledge-counters">'
            . '<div><span>Всего</span><strong>' . htmlspecialchars_uni((string)$knowledge_total) . '</strong></div>'
            . '<div><span>Занято вручную</span><strong>' . htmlspecialchars_uni((string)$knowledge_selected_count) . '</strong></div>'
            . '<div><span>Свободно</span><strong>' . htmlspecialchars_uni((string)$knowledge_remaining) . '</strong></div>'
            . '<div><span>Авто/бонус</span><strong>' . htmlspecialchars_uni((string)$knowledge_bonus_count) . '</strong></div>'
            . '</div>'
            . '<div class="af-cs-knowledge-sources">' . $render_source_chips($knowledge_sources) . '</div>'
            . '</section>'
            . '<section class="af-cs-knowledge-overview-card">'
            . '<h4>Слоты языков</h4>'
            . '<div class="af-cs-knowledge-counters">'
            . '<div><span>Всего</span><strong>' . htmlspecialchars_uni((string)$language_total) . '</strong></div>'
            . '<div><span>Занято вручную</span><strong>' . htmlspecialchars_uni((string)$language_selected_count) . '</strong></div>'
            . '<div><span>Свободно</span><strong>' . htmlspecialchars_uni((string)$language_remaining) . '</strong></div>'
            . '<div><span>Авто/бонус</span><strong>' . htmlspecialchars_uni((string)$language_bonus_count) . '</strong></div>'
            . '</div>'
            . '<div class="af-cs-knowledge-sources">' . $render_source_chips($language_sources) . '</div>'
            . '</section>'
            . '</div>';
    }

    $knowledge_pool_html = '';
    $language_pool_html = '';

    global $templates;
    $tpl = $templates->get('charactersheet_knowledge');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_render_kb_icon(array $entry, string $fallbackLabel = ''): string
{
    $icon_url = (string)($entry['icon_url'] ?? '');
    $icon_class = (string)($entry['icon_class'] ?? '');
    if (function_exists('af_kb_build_icon_html')) {
        $html = af_kb_build_icon_html($icon_url, $icon_class);
        if ($html !== '') {
            return $html;
        }
    } else {
        $url = trim($icon_url);
        if ($url !== '') {
            return '<img class="af-cs-kb-icon-img" src="' . htmlspecialchars_uni($url) . '" alt="" loading="lazy" />';
        }
        if ($icon_class !== '') {
            return '<i class="' . htmlspecialchars_uni($icon_class) . '"></i>';
        }
    }

    $label = trim($fallbackLabel);
    if ($label !== '') {
        $letter = function_exists('mb_substr') ? mb_substr($label, 0, 1) : substr($label, 0, 1);
    } else {
        $letter = '?';
    }
    return '<span class="af-cs-kb-icon-placeholder">' . htmlspecialchars_uni($letter) . '</span>';
}

function af_charactersheets_render_slot_icon(array $slot_config): string
{
    $icon = trim((string)($slot_config['icon'] ?? ''));
    if ($icon === '') {
        return '<span class="af-cs-slot-icon af-cs-slot-icon--empty"></span>';
    }
    if (preg_match('#^https?://#i', $icon) || strpos($icon, '/') !== false) {
        return '<span class="af-cs-slot-icon"><img src="' . htmlspecialchars_uni($icon) . '" alt="" loading="lazy" /></span>';
    }
    return '<span class="af-cs-slot-icon"><i class="' . htmlspecialchars_uni($icon) . '"></i></span>';
}

function af_charactersheets_build_abilities_html(int $ownerUid): string
{
    $abilities_html = '<div class="af-cs-abilities-empty">Способности пока не куплены.</div>';

    if ($ownerUid > 0 && function_exists('af_advinv_export_charactersheet_abilities_state')) {
        $state = af_advinv_export_charactersheet_abilities_state($ownerUid);
        $items = [];
        if (isset($state['items']) && is_array($state['items'])) {
            $items = (array)$state['items'];
        } elseif (is_array($state) && array_values($state) === $state) {
            $items = $state;
        }
        $selected_item_id = (int)($state['selected_item_id'] ?? 0);
        if ($selected_item_id <= 0) {
            $selected_item_id = !empty($items) ? (int)($items[0]['id'] ?? 0) : 0;
        }

        if (!empty($items) && function_exists('af_advinv_render_abilities_list') && function_exists('af_advinv_render_abilities_preview_stack')) {
            $list_html = af_advinv_render_abilities_list($items, $selected_item_id);
            $preview_html = af_advinv_render_abilities_preview_stack($items, $selected_item_id);

            $abilities_html = '<div class="af-cs-abilities-workspace" data-afcs-abilities-root="1">'
                . '<div class="af-cs-abilities-list-pane">' . $list_html . '</div>'
                . '<div class="af-cs-abilities-preview-pane">' . $preview_html . '</div>'
                . '</div>';
        }
    }

    global $templates;
    $tpl = $templates->get('charactersheet_abilities');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_build_feats_html(array $index): string
{
    $feats_html = '<div class="af-cs-feat-item">'
        . '<div class="af-cs-feat-title">Способностей пока нет</div>'
        . '<div class="af-cs-feat-meta">Заглушка магазина</div>'
        . '</div>';

    global $templates;
    $tpl = $templates->get('charactersheet_feats');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_render_kb_chip(string $type, string $key, string $fallbackLabel = ''): string
{
    $key = trim($key);
    if ($key === '') {
        return '';
    }

    $entry = af_charactersheets_kb_get_entry($type, $key);
    if (empty($entry) && $type === 'race_variant') {
        $entry = af_charactersheets_kb_get_entry('racevariant', $key);
    }
    $label = af_charactersheets_kb_pick_text($entry, 'title');
    if ($label === '') {
        $label = $fallbackLabel;
    }
    if ($label === '') {
        $label = $key;
    }

    $url = 'misc.php?action=kb&type=' . rawurlencode($type) . '&key=' . rawurlencode($key);

    return '<a class="af-cs-chip af-cs-chip--link" href="' . htmlspecialchars_uni($url)
        . '" target="_blank" rel="noopener">' . htmlspecialchars_uni($label) . '</a>';
}

function af_charactersheets_build_header_actions_html(
    bool $can_delete,
    string $delete_redirect
): string
{
    $public_actions_html = af_charactersheets_build_public_header_actions_html();
    $moderator_actions_html = af_charactersheets_build_moderator_header_actions_html($can_delete, $delete_redirect);

    $items = [];
    if ($public_actions_html !== '') {
        $items[] = $public_actions_html;
    }
    if ($moderator_actions_html !== '') {
        $items[] = $moderator_actions_html;
    }

    if (empty($items)) {
        return '';
    }

    return implode('', $items);
}

function af_charactersheets_build_public_header_actions_html(): string
{
    return '';
}

function af_charactersheets_build_moderator_header_actions_html(bool $can_delete, string $delete_redirect): string
{
    if (!$can_delete) {
        return '';
    }

    return '<button type="button" class="af-cs-btn af-cs-btn--compact af-cs-btn--danger" data-afcs-delete-sheet'
        . ' data-afcs-delete-redirect="' . htmlspecialchars_uni($delete_redirect) . '" title="Удалить"'
        . ' aria-label="Удалить"><i class="fa-solid fa-xmark"></i></button>';
}

function af_charactersheets_build_kb_cards_html(array $fields): string
{
    $mapped = af_charactersheets_kb_mapping();
    $cards = [];
    $index = af_charactersheets_index_fields($fields);

    foreach ($mapped as $fieldName => $data) {
        $kbType = (string)$data['type'];
        $label = (string)$data['label'];
        $field = $index[$fieldName] ?? [];

        $key = (string)($field['value'] ?? '');
        $entry = $key !== '' ? af_charactersheets_kb_get_entry($kbType, $key) : [];
        $title = af_charactersheets_kb_pick_text($entry, 'title');
        if ($title === '') {
            $title = (string)($field['value_label'] ?? '');
        }
        if ($title === '') {
            $title = $label;
        }

        $blockKey = $kbType === 'themes' ? 'knowledges' : 'characteristics';
        $body_html = af_charactersheets_kb_get_block_html($entry, $blockKey);

        $cards[] = '<div class="af-cs-kb-card">'
            . '<div class="af-cs-kb-title">' . htmlspecialchars_uni($title) . '</div>'
            . ($body_html !== '' ? '<div class="af-cs-kb-body">' . $body_html . '</div>' : '')
            . '</div>';
    }

    $rct_cards_html = implode('', $cards);

    global $templates;
    $tpl = $templates->get('charactersheet_rct_cards');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_resolve_effect_kb_entry(string $op, string $key): array
{
    $op = trim($op);
    $key = trim($key);
    if ($op === '' || $key === '') {
        return [];
    }

    $types = [$op, 'effect', 'condition'];
    foreach ($types as $type) {
        $entry = af_charactersheets_kb_get_entry($type, $key);
        if (!empty($entry)) {
            return $entry;
        }
    }

    return [];
}

function af_charactersheets_grant_pick_text(array $grant, string $field): string
{
    $isRu = af_charactersheets_is_ru();
    $localizedField = $field . ($isRu ? '_ru' : '_en');
    $raw = trim((string)($grant[$localizedField] ?? ''));
    if ($raw !== '') {
        return $raw;
    }

    return '';
}

function af_charactersheets_format_grant_value(array $grant): string
{
    $value = trim((string)($grant['value'] ?? ''));
    if ($value === '') {
        return '';
    }

    $unit = trim((string)($grant['unit'] ?? ''));

    return $unit !== '' ? ($value . ' ' . $unit) : $value;
}

function af_charactersheets_build_effects_chip_html(array $sheet_view): string
{
    $grants = (array)($sheet_view['ctx']['aggregate']['grants'] ?? []);
    if (!$grants) {
        return '<span class="af-cs-muted">—</span>';
    }

    $chips = [];
    foreach ($grants as $grant) {
        if (!is_array($grant)) {
            continue;
        }

        $op = trim((string)($grant['op'] ?? ''));
        if (!in_array($op, ['sense', 'resistance'], true)) {
            continue;
        }

        $key = trim((string)($grant['key'] ?? ''));
        if ($key === '') {
            continue;
        }

        $entry = af_charactersheets_resolve_effect_kb_entry($op, $key);
        $title = af_charactersheets_grant_pick_text($grant, 'title');
        if ($title === '') {
            $title = af_charactersheets_kb_pick_text($entry, 'title');
        }
        if ($title === '') {
            $title = $key;
        }

        $label = $title;
        $formattedValue = af_charactersheets_format_grant_value($grant);
        if ($formattedValue !== '') {
            $label .= ': ' . $formattedValue;
        }

        $hint = af_charactersheets_grant_pick_text($grant, 'desc');
        if ($hint === '') {
            $hint = af_charactersheets_kb_pick_text($entry, 'short');
        }
        if ($hint === '') {
            $hint = af_charactersheets_kb_pick_text($entry, 'description');
        }
        $chipAttrs = '';
        if ($hint !== '') {
            $tooltip = trim(strip_tags($hint));
            if ($tooltip !== '') {
                $chipAttrs = ' title="' . htmlspecialchars_uni($tooltip) . '"';
            }
        }

        $chips[] = '<span class="af-cs-chip"' . $chipAttrs . '>' . htmlspecialchars_uni($label) . '</span>';
    }

    if (!$chips) {
        return '<span class="af-cs-muted">—</span>';
    }

    return implode('', $chips);
}

function af_charactersheets_build_info_table_html(array $index, array $sheet_view = [], array $character_source = []): string
{
    global $mybb;

    $character_profile = (array)(($character_source['payload'] ?? [])['profile'] ?? []);
    $age = af_charactersheets_pick_field_value($index, ['character_age', 'age']);
    $gender = trim((string)($character_profile['character_gen'] ?? ''));
    if ($gender === '') {
        $gender = af_charactersheets_pick_field_value($index, ['character_gen', 'character_gender', 'gender']);
    }
    $race_key = trim((string)($character_profile['character_race'] ?? ''));
    if ($race_key === '') {
        $race_key = af_charactersheets_pick_field_value($index, ['character_race', 'race'], false);
    }
    $race_variant_key = af_charactersheets_pick_field_value($index, ['character_race_variant', 'race_variant', 'racevariant'], false);
    $class_key = trim((string)($character_profile['character_class'] ?? $character_profile['character_archetype'] ?? ''));
    if ($class_key === '') {
        $class_key = af_charactersheets_pick_field_value($index, ['character_class', 'character_archetype', 'class'], false);
    }
    $theme_key = af_charactersheets_pick_field_value($index, ['character_themes', 'character_theme', 'theme'], false);
    $race_label = $race_key !== '' ? $race_key : af_charactersheets_pick_field_value($index, ['character_race', 'race'], true);
    $race_variant_label = af_charactersheets_pick_field_value($index, ['character_race_variant', 'race_variant', 'racevariant'], true);
    $class_label = $class_key !== '' ? $class_key : af_charactersheets_pick_field_value($index, ['character_class', 'character_archetype', 'class'], true);
    $theme_label = af_charactersheets_pick_field_value($index, ['character_themes', 'character_theme', 'theme'], true);

    $items = [];
    $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Возраст</div><div class="af-cs-info-value">' . htmlspecialchars_uni($age !== '' ? $age : '—') . '</div></div>';
    $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Пол</div><div class="af-cs-info-value">' . htmlspecialchars_uni($gender !== '' ? $gender : '—') . '</div></div>';

    $chip_html = '';
    $chip_html .= af_charactersheets_render_kb_chip('race', $race_key, $race_label);
    $chip_html .= af_charactersheets_render_kb_chip('race_variant', $race_variant_key, $race_variant_label);
    $chip_html .= af_charactersheets_render_kb_chip('class', $class_key, $class_label);
    $chip_html .= af_charactersheets_render_kb_chip('themes', $theme_key, $theme_label);
    if ($chip_html === '') {
        $chip_html = '<span class="af-cs-muted">—</span>';
    }
    $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Основа</div><div class="af-cs-info-value">' . $chip_html . '</div></div>';
    $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Эффекты</div><div class="af-cs-info-value">' . af_charactersheets_build_effects_chip_html($sheet_view) . '</div></div>';
    $wallet_raw = (int)($sheet_view['credits'] ?? 0);
    $wallet = function_exists('af_balance_format_credits') ? af_balance_format_credits($wallet_raw) : number_format($wallet_raw / 100, 2, '.', ' ');
    $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Кошелёк</div><div class="af-cs-info-value" data-afcs-wallet-value>' . htmlspecialchars_uni($wallet) . ' ¢</div></div>';

    if (!empty($mybb->settings['af_balance_ability_tokens_show_sheet'])) {
        $ability_raw = (int)($sheet_view['ability_tokens'] ?? 0);
        $ability_wallet = function_exists('af_balance_format_ability_tokens') ? af_balance_format_ability_tokens($ability_raw) : number_format($ability_raw / 100, 2, '.', ' ');
        $ability_symbol = htmlspecialchars_uni((string)($mybb->settings['af_balance_ability_tokens_symbol'] ?? '♦'));
        $items[] = '<div class="af-cs-info-row"><div class="af-cs-info-label">Ability Tokens</div><div class="af-cs-info-value">' . htmlspecialchars_uni($ability_wallet) . ' ' . $ability_symbol . '</div></div>';
    }

    return '<div class="af-cs-info-table">' . implode('', $items) . '</div>';
}

function af_charactersheets_build_bonus_html(array $index, array $sheet_view = []): string
{
    global $mybb;

    $mapping = af_charactersheets_kb_mapping();
    $columns = [];
    $bonus_from_entry = static function (array $entry): string {
        if (empty($entry)) {
            return '';
        }

        $html = trim((string)af_charactersheets_kb_get_block_html($entry, 'bonuses'));
        if ($html === '') {
            return '';
        }

        if (strpos($html, 'af-cs-muted') !== false) {
            return '';
        }

        return $html;
    };

    $ctx_sources = (array)($sheet_view['ctx']['sources'] ?? []);
    $resolve_source = static function (
        string $type,
        array $index,
        array $ctx_sources,
        array $fallback_keys,
        string $default_title = ''
    ) use ($bonus_from_entry): array {
        $resolved = [
            'key' => '',
            'key_source' => '',
            'title' => $default_title,
            'entry' => [],
            'bonus_html' => '',
        ];

        $field_name = 'character_' . $type;
        $field = (array)($index[$field_name] ?? []);
        $key = trim((string)af_charactersheets_pick_field_value($index, $fallback_keys, false));
        if ($key !== '') {
            $resolved['key_source'] = 'index';
        }
        if ($key === '') {
            $key = trim((string)($ctx_sources[$type]['key'] ?? ''));
            if ($key !== '') {
                $resolved['key_source'] = 'ctx.sources';
            }
        }
        $resolved['key'] = $key;

        if ($key !== '') {
            $entry_resolved = af_charactersheets_kb_resolve_entry($type, $key);
            $entry = (array)($entry_resolved['entry'] ?? []);
            if (empty($entry) && $type === 'race_variant') {
                $entry_resolved = af_charactersheets_kb_resolve_entry('racevariant', $key);
                $entry = (array)($entry_resolved['entry'] ?? []);
            }
            $resolved['entry'] = $entry;
        }

        $title = af_charactersheets_kb_pick_text((array)$resolved['entry'], 'title');
        if ($title === '') {
            $title = trim((string)af_charactersheets_pick_field_value($index, $fallback_keys, true));
        }
        if ($title === '') {
            $title = trim((string)($field['value_label'] ?? ''));
        }
        if ($title === '') {
            $title = $default_title;
        }
        $resolved['title'] = $title;

        $bonus_html = '';
        if ($key !== '') {
            $bonus_html = trim((string)af_cs_render_kb_bonuses_text($type, $key, af_charactersheets_is_ru()));
        }
        if ($bonus_html === '') {
            $bonus_html = $bonus_from_entry((array)$resolved['entry']);
        }
        $resolved['bonus_html'] = $bonus_html;

        return $resolved;
    };

    $race_resolved = $resolve_source('race', $index, $ctx_sources, ['character_race', 'race'], 'Раса');
    $race_variant_resolved = $resolve_source('race_variant', $index, $ctx_sources, ['character_race_variant', 'race_variant', 'racevariant'], '');

    $resolve_race_variant_via_relation = static function (array $race_resolved): array {
        $fallback = [
            'key' => '',
            'key_source' => '',
            'title' => '',
            'entry' => [],
            'bonus_html' => '',
        ];

        $race_key = trim((string)($race_resolved['key'] ?? ''));
        if ($race_key === '' || !function_exists('af_kb_get_race_variants')) {
            return $fallback;
        }

        $variants = af_kb_get_race_variants($race_key, true);
        if (!is_array($variants) || empty($variants[0]['variant']) || !is_array($variants[0]['variant'])) {
            return $fallback;
        }

        $entry = (array)$variants[0]['variant'];
        $key = trim((string)($entry['key'] ?? ''));
        if ($key === '') {
            return $fallback;
        }

        $bonus_html = trim((string)af_cs_render_kb_bonuses_text('race_variant', $key, af_charactersheets_is_ru()));
        if ($bonus_html === '' && function_exists('af_charactersheets_kb_get_block_html')) {
            $bonus_html = trim((string)af_charactersheets_kb_get_block_html($entry, 'bonuses'));
            if (strpos($bonus_html, 'af-cs-muted') !== false) {
                $bonus_html = '';
            }
        }

        return [
            'key' => $key,
            'key_source' => 'kb.relation:race_has_variant',
            'title' => af_charactersheets_kb_pick_text($entry, 'title'),
            'entry' => $entry,
            'bonus_html' => $bonus_html,
        ];
    };

    if (
        trim((string)($race_variant_resolved['key'] ?? '')) === ''
        || empty($race_variant_resolved['entry'])
    ) {
        $race_variant_from_relation = $resolve_race_variant_via_relation($race_resolved);
        if (trim((string)($race_variant_from_relation['key'] ?? '')) !== '') {
            $race_variant_resolved = $race_variant_from_relation;
        }
    }

    $race_title = $race_resolved['title'];
    $race_variant_title = $race_variant_resolved['title'];

    $race_text_html = (string)($race_resolved['bonus_html'] ?? '');
    if ($race_text_html === '') {
        $race_text_html = '<div class="af-cs-muted">Нет данных</div>';
    }

    $race_variant_text_html = (string)($race_variant_resolved['bonus_html'] ?? '');

    $race_card_title = 'Раса: ' . ($race_title !== '' ? $race_title : '—');
    if ($race_variant_title !== '') {
        $race_card_title .= ' (подраса: ' . $race_variant_title . ')';
    }

    $race_package_sections = '<div class="af-cs-bonus-race-package__section"><div class="af-cs-bonus-race-package__subtitle">Бонусы расы</div><div class="af-cs-bonus-body">' . $race_text_html . '</div></div>';
    if ($race_variant_text_html !== '') {
        $race_package_sections .= '<div class="af-cs-bonus-race-package__section"><div class="af-cs-bonus-race-package__subtitle">Бонусы разновидности</div><div class="af-cs-bonus-body">' . $race_variant_text_html . '</div></div>';
    }
    $race_debug_comment = '<!-- af-cs-race-debug '
        . 'race_key=' . htmlspecialchars_uni((string)($race_resolved['key'] ?? ''))
        . ' race_key_source=' . htmlspecialchars_uni((string)($race_resolved['key_source'] ?? ''))
        . ' race_entry_id=' . (int)(((array)($race_resolved['entry'] ?? []))['id'] ?? 0)
        . ' race_bonus_len=' . strlen(trim(strip_tags((string)$race_text_html)))
        . ' race_variant_key=' . htmlspecialchars_uni((string)($race_variant_resolved['key'] ?? ''))
        . ' race_variant_key_source=' . htmlspecialchars_uni((string)($race_variant_resolved['key_source'] ?? ''))
        . ' race_variant_entry_id=' . (int)(((array)($race_variant_resolved['entry'] ?? []))['id'] ?? 0)
        . ' race_variant_bonus_len=' . strlen(trim(strip_tags((string)$race_variant_text_html)))
        . ' -->';
    $columns[] = '<div class="af-cs-bonus-card af-cs-bonus-card--race"><div class="af-cs-bonus-title">' . htmlspecialchars_uni($race_card_title) . '</div>' . $race_package_sections . $race_debug_comment . '</div>';

    foreach ($mapping as $fieldName => $data) {
        if ($fieldName === 'character_race' || $fieldName === 'character_race_variant') {
            continue;
        }
        $field = $index[$fieldName] ?? [];
        $key = (string)($field['value'] ?? '');

        if ((string)($data['type'] ?? '') === 'themes' && $key === '') {
            $key = af_charactersheets_pick_field_value($index, ['character_themes', 'character_theme', 'theme'], false);
        }

        $entry = $key !== '' ? af_charactersheets_kb_get_entry((string)$data['type'], $key) : [];
        $title = af_charactersheets_kb_pick_text($entry, 'title');
        if ($title === '') {
            $title = (string)$data['label'];
        }

        $text_html = $bonus_from_entry($entry);

        if ((string)($data['type'] ?? '') === 'themes' && function_exists('af_cs_is_staff') && af_cs_is_staff((array)($mybb->user ?? []))) {
            $theme_entry_id = (int)($entry['id'] ?? 0);
            $theme_block_found = 0;
            $theme_bonus_len = 0;

            if ($theme_entry_id > 0) {
                global $db;
                if (is_object($db) && $db->table_exists('af_kb_blocks')) {
                    $where = "entry_id={$theme_entry_id} AND block_key='bonuses'";
                    if (!function_exists('af_kb_can_edit') || !af_kb_can_edit()) {
                        $where .= ' AND active=1';
                    }
                    $block = $db->fetch_array($db->simple_select('af_kb_blocks', 'content_ru,content_en', $where, ['limit' => 1]));
                    if (is_array($block) && !empty($block)) {
                        $theme_block_found = 1;
                        $theme_bonus_len = strlen(trim((string)($block[af_charactersheets_is_ru() ? 'content_ru' : 'content_en'] ?? '')));
                    }
                }
            }

            af_charactersheets_log('bonus theme diagnostics', [
                'theme_key' => $key,
                'theme_entry_found' => $theme_entry_id > 0 ? 1 : 0,
                'theme_entry_id' => $theme_entry_id,
                'theme_bonuses_block_found' => $theme_block_found,
                'theme_bonuses_content_len' => $theme_bonus_len,
            ]);
        }

        if ($text_html === '') {
            $text_html = '<div class="af-cs-muted">Нет данных</div>';
        }

        $cardClass = 'af-cs-bonus-card';
        if ((string)($data['type'] ?? '') === 'class') {
            $cardClass .= ' af-cs-bonus-card--class';
        } elseif ((string)($data['type'] ?? '') === 'themes') {
            $cardClass .= ' af-cs-bonus-card--theme';
        }

        $columns[] = '<div class="' . $cardClass . '">'
            . '<div class="af-cs-bonus-title">' . htmlspecialchars_uni($title) . '</div>'
            . '<div class="af-cs-bonus-body">' . $text_html . '</div>'
            . '</div>';
    }

    if (!$columns) {
        return '';
    }

    return '<div class="af-cs-bonus-grid">' . implode('', $columns) . '</div>';
}

function af_charactersheets_lang(?string $key = null, string $fallback = ''): string
{
    static $loaded = false;

    if (!$loaded) {
        $loaded = true;
        if (function_exists('af_charactersheets_load_lang')) {
            af_charactersheets_load_lang();
        }
    }

    // Если вызвали без ключа — просто возвращаем fallback (или пустую строку)
    if ($key === null || $key === '') {
        return $fallback;
    }

    global $lang;

    $value = '';
    if (is_object($lang) && isset($lang->$key)) {
        $value = (string)$lang->$key;
    }

    return $value !== '' ? $value : $fallback;
}


function af_charactersheets_build_mechanics_html(array $view): string
{
    global $mybb;

    $debug_enabled = false;
    if (function_exists('af_cs_is_staff')) {
        $debug_enabled = af_cs_is_staff((array)($mybb->user ?? []));
    }
    $debug_enabled = $debug_enabled && (int)($mybb->get_input('af_cs_debug') ?? 0) === 1;

    $mechanics = (array)($view['mechanics'] ?? []);
    $ac_total = (int)($mechanics['ac_total'] ?? 0);
    $hp_total = (int)($mechanics['hp_total'] ?? 0);
    $speed_total = (int)($mechanics['speed_total'] ?? 0);
    $saves = (array)($mechanics['saves'] ?? []);
    $reflex = (int)($saves['reflex'] ?? 0);
    $will = (int)($saves['will'] ?? 0);
    $fortitude = (int)($saves['fortitude'] ?? 0);
    $perception = (int)($saves['perception'] ?? 0);

    $debug = (array)($view['debug'] ?? []);
    $debug_lines = [];
    foreach (['race', 'race_variant', 'class', 'theme'] as $src) {
        $entry = (array)($debug[$src] ?? []);
        $key = (string)($entry['key'] ?? '-');
        $schema = (string)($entry['schema'] ?? '');
        if ($schema !== 'af_kb.rules.v1') {
            $debug_lines[] = $src . '_key=' . $key . ' schema=' . ($schema !== '' ? $schema : '-') . ' ' . $src . ' schema invalid / empty rules';
            continue;
        }

        $rules = (array)($entry['rules'] ?? []);
        $line = $src . '_key=' . $key
            . ' schema=' . $schema
            . ' hp_base=' . (int)($rules['hp_base'] ?? 0)
            . ' speed=' . (int)($rules['speed'] ?? 0)
            . ' fixed_hp=' . (int)($rules['fixed_bonuses']['hp'] ?? 0);

        foreach ((array)($rules['choices'] ?? []) as $choice) {
            if (!is_array($choice)) {
                continue;
            }
            $choice_type = (string)($choice['type'] ?? '');
            if ($choice_type === 'stat_bonus' && (string)($choice['mode'] ?? 'add') === 'add') {
                $pick = max(0, (int)($choice['pick'] ?? 0));
                $value = max(0, (int)($choice['value'] ?? 1));
                $line .= ' | stat_bonus[id=' . (string)($choice['id'] ?? '-') . ' pick=' . $pick . ' value=' . $value . '] => bonus_attr_points=' . ($pick * $value);
            }
            if ($choice_type === 'skill_pick_choice' && (string)($choice['grant_mode'] ?? '') === 'skill_points') {
                $pick = max(0, (int)($choice['pick'] ?? 0));
                $points_value = max(0, (int)($choice['points_value'] ?? 0));
                $line .= ' | skill_pick_choice[id=' . (string)($choice['id'] ?? '-') . ' pick=' . $pick . ' points_value=' . $points_value . ' grant_mode=skill_points] => bonus_skill_points=' . ($pick * $points_value);
            }
        }

        $debug_lines[] = $line;
    }

    $hp_base_breakdown = (array)($debug['hp_base_breakdown'] ?? []);
    $fixed_hp_breakdown = (array)($debug['fixed_hp_breakdown'] ?? []);
    $debug_lines[] = 'HP BREAKDOWN: race.hp_base=' . (int)($hp_base_breakdown['race'] ?? 0)
        . ' class.hp_base=' . (int)($hp_base_breakdown['class'] ?? 0)
        . ' theme.hp_base=' . (int)($hp_base_breakdown['theme'] ?? 0)
        . ' race.fixed_bonuses.hp=' . (int)($fixed_hp_breakdown['race'] ?? 0)
        . ' class.fixed_bonuses.hp=' . (int)($fixed_hp_breakdown['class'] ?? 0)
        . ' theme.fixed_bonuses.hp=' . (int)($fixed_hp_breakdown['theme'] ?? 0)
        . ' hp_from_items=' . (int)($debug['hp_from_items'] ?? 0)
        . ' hp_from_con=' . (int)($debug['hp_from_con'] ?? 0)
        . ' hp_total=' . (int)($debug['hp_total'] ?? 0);

    $debug_lines[] = 'TOTAL: hp_base_total=' . (int)($debug['hp_base_total'] ?? 0)
        . ' hp_from_sources=' . (int)($debug['hp_from_sources'] ?? 0)
        . ' hp_from_items=' . (int)($debug['hp_from_items'] ?? 0)
        . ' hp_from_con=' . (int)($debug['hp_from_con'] ?? 0)
        . ' fixed_hp_total=' . (int)($debug['fixed_hp_total'] ?? 0)
        . ' speed_total=' . (int)($debug['speed_total'] ?? 0)
        . ' bonus_attribute_points=' . (int)($debug['bonus_attribute_points'] ?? 0)
        . ' bonus_skill_points=' . (int)($debug['bonus_skill_points'] ?? 0);

    foreach ((array)($debug['rules_trace'] ?? []) as $trace) {
        if (!is_array($trace)) {
            continue;
        }
        $debug_lines[] = 'TRACE source=' . (string)($trace['source'] ?? '-')
            . ' kind=' . (string)($trace['kind'] ?? '-')
            . ' payload=' . json_encode((array)($trace['payload'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $debug_comment = "
<!-- AF_CS_DEBUG
"
        . implode("
", $debug_lines)
        . "
-->";

    $damage_total = (string)($mechanics['damage_total'] ?? '1d4');

    $cards = [];
    $cards[] = '<div class="af-cs-mech-card">'
        . '<div class="af-cs-staticon"><i class="fa-solid fa-shield-halved af-cs-staticon__icon" aria-hidden="true"></i><div class="af-cs-staticon__content"><div class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_ac', 'Класс брони')) . '</div><span class="af-cs-staticon__value">' . htmlspecialchars_uni((string)$ac_total) . '</span></div></div>'
        . '</div>';
    $cards[] = '<div class="af-cs-mech-card">'
        . '<div class="af-cs-staticon"><i class="fa-solid fa-heart af-cs-staticon__icon" aria-hidden="true"></i><div class="af-cs-staticon__content"><div class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_hp', 'Здоровье')) . '</div><span class="af-cs-staticon__value">' . htmlspecialchars_uni((string)$hp_total) . '</span></div></div>'
        . '</div>';
    $cards[] = '<div class="af-cs-mech-card">'
        . '<div class="af-cs-staticon"><i class="fa-solid fa-gun af-cs-staticon__icon" aria-hidden="true"></i><div class="af-cs-staticon__content"><div class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_damage', 'Урон')) . '</div><span class="af-cs-staticon__value">' . htmlspecialchars_uni($damage_total) . '</span></div></div>'
        . '</div>';
    $cards[] = '<div class="af-cs-mech-card">'
        . '<div class="af-cs-staticon"><i class="fa-solid fa-person-running af-cs-staticon__icon" aria-hidden="true"></i><div class="af-cs-staticon__content"><div class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_speed', 'Скорость')) . '</div><span class="af-cs-staticon__value">' . htmlspecialchars_uni((string)$speed_total) . '</span></div></div>'
        . '</div>';

    $cards[] = '<div class="af-cs-save-card"><i class="fa-solid fa-heart-pulse af-cs-save-card__icon" aria-hidden="true"></i><div class="af-cs-save-card__content"><span class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_fortitude', 'Стойкость / Fortitude')) . '</span><strong>' . htmlspecialchars_uni(sprintf('%+d', $fortitude)) . '</strong></div></div>';
    $cards[] = '<div class="af-cs-save-card"><i class="fa-solid fa-bolt af-cs-save-card__icon" aria-hidden="true"></i><div class="af-cs-save-card__content"><span class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_reflex', 'Рефлекс / Reflex')) . '</span><strong>' . htmlspecialchars_uni(sprintf('%+d', $reflex)) . '</strong></div></div>';
    $cards[] = '<div class="af-cs-save-card"><i class="fa-solid fa-brain af-cs-save-card__icon" aria-hidden="true"></i><div class="af-cs-save-card__content"><span class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_will', 'Воля / Will')) . '</span><strong>' . htmlspecialchars_uni(sprintf('%+d', $will)) . '</strong></div></div>';
    $cards[] = '<div class="af-cs-save-card"><i class="fa-solid fa-eye af-cs-save-card__icon" aria-hidden="true"></i><div class="af-cs-save-card__content"><span class="af-cs-mech-title">' . htmlspecialchars_uni(af_charactersheets_lang('af_charactersheets_mech_perception', 'Восприятие / Perception')) . '</span><strong>' . htmlspecialchars_uni(sprintf('%+d', $perception)) . '</strong></div></div>';

    $debug_line = '<!-- AF_CS_DEBUG mechanics: race=' . htmlspecialchars_uni((string)($debug['race']['key'] ?? ''))
        . ' schema=' . htmlspecialchars_uni((string)($debug['race']['schema'] ?? ''))
        . ' hp_base=' . (int)($debug['hp_base_total'] ?? 0)
        . ' hp_from_sources=' . (int)($debug['hp_from_sources'] ?? 0)
        . ' hp_from_items=' . (int)($debug['hp_from_items'] ?? 0)
        . ' hp_from_con=' . (int)($debug['hp_from_con'] ?? 0)
        . ' AC=' . $ac_total
        . ' speed=' . $speed_total
        . ' -->';

    $debug_panel = '';
    if ($debug_enabled) {
        $debug_json = htmlspecialchars_uni(json_encode($debug, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '{}');
        $debug_panel = '<details class="af-cs-debug-rules"><summary>Debug applied rules</summary><pre>' . $debug_json . '</pre></details>';
    }

    return '<div class="af-cs-mechanics-grid">' . implode('', $cards) . '</div>' . $debug_panel . ($debug_enabled ? ($debug_comment . $debug_line) : '');
}

function af_charactersheets_pick_inventory_category(array $entry): string
{
    if (empty($entry)) {
        return 'tools';
    }

    $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
    $category = (string)($meta['inventory_category'] ?? '');
    if ($category !== '') {
        return $category;
    }

    $blocks = af_charactersheets_kb_get_blocks($entry);
    foreach ($blocks as $block) {
        $data = af_charactersheets_json_decode((string)($block['data_json'] ?? ''));
        $category = (string)($data['inventory_category'] ?? '');
        if ($category !== '') {
            return $category;
        }
    }

    return 'tools';
}

function af_charactersheets_pick_augmentation_slots(array $entry): array
{
    if (empty($entry)) {
        return [];
    }

    $slots = [];
    $meta = af_charactersheets_json_decode((string)($entry['meta_json'] ?? ''));
    if (!empty($meta['augmentation_slots']) && is_array($meta['augmentation_slots'])) {
        foreach ($meta['augmentation_slots'] as $slot) {
            if ($slot === '') {
                continue;
            }
            $slots[] = (string)$slot;
        }
    }
    if (!empty($meta['slot'])) {
        $slots[] = (string)$meta['slot'];
    }
    if (!empty($meta['slots']) && is_array($meta['slots'])) {
        foreach ($meta['slots'] as $slot) {
            if ($slot === '') {
                continue;
            }
            $slots[] = (string)$slot;
        }
    }

    $blocks = af_charactersheets_kb_get_blocks($entry);
    foreach ($blocks as $block) {
        $data = af_charactersheets_json_decode((string)($block['data_json'] ?? ''));
        if (!empty($data['augmentation_slots']) && is_array($data['augmentation_slots'])) {
            foreach ($data['augmentation_slots'] as $slot) {
                if ($slot === '') {
                    continue;
                }
                $slots[] = (string)$slot;
            }
        }
        if (!empty($data['slot'])) {
            $slots[] = (string)$data['slot'];
        }
        if (!empty($data['slots']) && is_array($data['slots'])) {
            foreach ($data['slots'] as $slot) {
                if ($slot === '') {
                    continue;
                }
                $slots[] = (string)$slot;
            }
        }
    }

    $data_root = af_charactersheets_json_decode((string)($entry['data_json'] ?? ''));
    if (is_array($data_root)) {
        $item = (array)($data_root['item'] ?? []);
        $augmentation = (array)($item['augmentation'] ?? []);
        $cyberware = (array)($item['cyberware'] ?? []);
        foreach ([
            (string)($augmentation['slot'] ?? ''),
            (string)($cyberware['slot'] ?? ''),
        ] as $slot) {
            $slot = trim($slot);
            if ($slot !== '') {
                $slots[] = $slot;
            }
        }
    }

    $legacy_map = function_exists('af_charactersheets_legacy_augmentation_slot_map')
        ? af_charactersheets_legacy_augmentation_slot_map()
        : [];
    $canonical_keys = function_exists('af_charactersheets_kb_canonical_augmentation_slot_keys')
        ? array_fill_keys(af_charactersheets_kb_canonical_augmentation_slot_keys(), true)
        : [];
    $normalized_slots = [];
    foreach ($slots as $slot) {
        $slot = trim((string)$slot);
        if ($slot === '') {
            continue;
        }
        $slot = (string)($legacy_map[$slot] ?? $slot);
        if ($canonical_keys && !isset($canonical_keys[$slot])) {
            continue;
        }
        $normalized_slots[] = $slot;
    }

    $slots = array_values(array_unique($normalized_slots));
    return $slots;
}

function af_charactersheets_build_augments_html(array $build, bool $can_edit, array $view = [], int $uid = 0): string
{
    $augmentations = (array)($build['augmentations'] ?? []);
    $slots = (array)($augmentations['slots'] ?? []);
    $owned = (array)($augmentations['owned'] ?? []);

    $slot_configs = af_charactersheets_get_augmentation_slots();
    $slot_cards = [];
    foreach ($slot_configs as $slot => $config) {
        $slot_title = (string)($config['title'] ?? $slot);
        $current = $slots[$slot] ?? null;
        $slot_items = af_charactersheets_normalize_slot_items($current);
        $equipped_count = count($slot_items);
        $is_empty = $equipped_count <= 0;

        $first_item = $slot_items[0] ?? [];
        $first_type = (string)($first_item['type'] ?? $first_item['kb_type'] ?? '');
        $first_key = (string)($first_item['key'] ?? $first_item['kb_key'] ?? '');
        $first_entry = ($first_type !== '' && $first_key !== '') ? af_charactersheets_kb_get_entry($first_type, $first_key) : [];
        $first_title = af_charactersheets_kb_pick_text($first_entry, 'title');
        if ($first_title === '') {
            $first_title = $first_key;
        }
        $first_desc = af_charactersheets_kb_pick_text($first_entry, 'short');
        if ($first_desc === '') {
            $first_desc = af_charactersheets_kb_pick_text($first_entry, 'description');
        }
        $first_humanity = $first_entry ? af_charactersheets_extract_humanity_cost_from_entry($first_entry) : 0.0;

        $line_items = [];
        foreach ($slot_items as $slot_item) {
            if (!is_array($slot_item)) {
                continue;
            }
            $item_type = (string)($slot_item['type'] ?? $slot_item['kb_type'] ?? '');
            $item_key = (string)($slot_item['key'] ?? $slot_item['kb_key'] ?? '');
            if ($item_type === '' || $item_key === '') {
                continue;
            }
            $entry = af_charactersheets_kb_get_entry($item_type, $item_key);
            $title = af_charactersheets_kb_pick_text($entry, 'title');
            $item_title = $title !== '' ? $title : $item_key;
            $line_items[] = $item_title;
        }
        $slot_items_label = $line_items ? implode(' • ', $line_items) : '';
        $slot_stats = $first_entry ? trim(preg_replace('/\s+/', ' ', strip_tags(af_charactersheets_kb_get_block_html($first_entry, 'bonuses')))) : '';
        $slot_dot_classes = 'af-cs-slot af-cs-slot--augmentation af-cs-augmentation-slot-card' . ($is_empty ? ' af-cs-slot--empty' : '');

        $dot_attrs = ' data-afcs-augmentation-slot-dot="1"'
            . ' data-afcs-augmentation-slot="' . htmlspecialchars_uni($slot) . '"'
            . ' data-afcs-augmentation-popover-title="' . htmlspecialchars_uni($is_empty ? $slot_title : $first_title) . '"'
            . ' data-afcs-augmentation-popover-slot="' . htmlspecialchars_uni($slot_title) . '"'
            . ' data-afcs-augmentation-popover-desc="' . htmlspecialchars_uni($is_empty ? 'Слот пуст.' : $first_desc) . '"'
            . ' data-afcs-augmentation-popover-stats="' . htmlspecialchars_uni($slot_stats) . '"'
            . ' data-afcs-augmentation-popover-humanity="' . htmlspecialchars_uni($first_humanity > 0 ? ('−' . (string)$first_humanity) : '') . '"'
            . ' data-afcs-augmentation-popover-items="' . htmlspecialchars_uni($slot_items_label) . '"'
            . ' data-afcs-augmentation-popover-key="' . htmlspecialchars_uni($first_key) . '"';

        $slot_cards[] = '<button type="button" class="' . $slot_dot_classes . '"' . $dot_attrs . '>'
            . '<div class="af-cs-slot-header">'
            . '<span class="af-cs-slot-icon">' . (!$is_empty ? af_charactersheets_render_kb_icon($first_entry, $first_title) : af_charactersheets_render_slot_icon($config)) . '</span>'
            . '<span class="af-cs-slot-label">' . htmlspecialchars_uni($slot_title) . '</span>'
            . '</div>'
            . '<div class="af-cs-slot-title">' . htmlspecialchars_uni($is_empty ? 'Слот пуст' : $first_title) . ($equipped_count > 1 ? ' <span class="af-cs-slot-count">+' . ($equipped_count - 1) . '</span>' : '') . '</div>'
            . (!$is_empty && $first_desc !== '' ? '<div class="af-cs-slot-note">' . htmlspecialchars_uni($first_desc) . '</div>' : '')
            . '</button>';
    }

    $available_cards = [];
    if ($can_edit) {
        $inventory_items = $uid > 0 && function_exists('af_advinv_export_charactersheet_augmentations_inventory')
            ? af_advinv_export_charactersheet_augmentations_inventory($uid)
            : (array)((array)($build['inventory'] ?? [])['items'] ?? []);
        $available_map = [];
        foreach ($inventory_items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = af_charactersheets_get_inventory_item_type($item);
            $key = af_charactersheets_get_inventory_item_key($item);
            if ($type === '' || $key === '') {
                continue;
            }
            $entry = af_charactersheets_kb_get_entry($type, $key);
            $category = af_charactersheets_pick_inventory_category($entry);
            if ($category !== 'augmentations') {
                continue;
            }
            $qty = (int)($item['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $stack_key = $type . ':' . $key;
            $available_map[$stack_key] = [
                'type' => $type,
                'key' => $key,
                'qty' => $qty,
            ];
        }

        foreach ($owned as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string)($item['type'] ?? $item['kb_type'] ?? '');
            $key = (string)($item['key'] ?? $item['kb_key'] ?? '');
            if ($type === '' || $key === '') {
                continue;
            }
            $stack_key = $type . ':' . $key;
            if (!isset($available_map[$stack_key])) {
                $available_map[$stack_key] = [
                    'type' => $type,
                    'key' => $key,
                    'qty' => 1,
                ];
            }
        }

        foreach ($available_map as $item) {
            $type = (string)($item['type'] ?? '');
            $key = (string)($item['key'] ?? '');
            if ($type === '' || $key === '') {
                continue;
            }
            $entry = af_charactersheets_kb_get_entry($type, $key);
            $title = af_charactersheets_kb_pick_text($entry, 'title');
            $desc = af_charactersheets_kb_pick_text($entry, 'short');
            if ($desc === '') {
                $desc = af_charactersheets_kb_pick_text($entry, 'description');
            }
            $bonus_html = af_charactersheets_kb_get_block_html($entry, 'bonuses');
            $bonus_text = trim(preg_replace('/\s+/', ' ', strip_tags($bonus_html)));
            $allowed_slots = af_charactersheets_pick_augmentation_slots($entry);
            $slot_options = $allowed_slots ?: array_keys($slot_configs);
            $humanity_cost = af_charactersheets_extract_humanity_cost_from_entry($entry);

            $slot_select = '';
            $equip_btn = '';
            $slot_default_attr = '';
            if (count($slot_options) > 1) {
                $options = '<option value="">— слот —</option>';
                foreach ($slot_configs as $slot => $slotConfig) {
                    if ($allowed_slots && !in_array($slot, $allowed_slots, true)) {
                        continue;
                    }
                    $options .= '<option value="' . htmlspecialchars_uni($slot) . '">' . htmlspecialchars_uni((string)($slotConfig['title'] ?? $slot)) . '</option>';
                }
                $slot_select = '<select data-afcs-augmentation-slot-select="1">' . $options . '</select>';
            } elseif (count($slot_options) === 1) {
                $slot_default_attr = ' data-afcs-augmentation-slot-default="' . htmlspecialchars_uni((string)$slot_options[0]) . '"';
            }

            $equip_btn = '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-augmentation-equip="1"'
                . ' data-afcs-augmentation-type="' . htmlspecialchars_uni($type) . '"'
                . ' data-afcs-augmentation-key="' . htmlspecialchars_uni($key) . '"'
                . $slot_default_attr . '>Надеть</button>';

            $default_slot = count($slot_options) === 1 ? (string)$slot_options[0] : '';
            $available_cards[] = '<div class="af-cs-augment-card af-cs-augment-card--available" data-afcs-augmentation-card="1"'
                . ' data-afcs-augmentation-type="' . htmlspecialchars_uni($type) . '"'
                . ' data-afcs-augmentation-key="' . htmlspecialchars_uni($key) . '"'
                . ' data-afcs-augmentation-slot-default="' . htmlspecialchars_uni($default_slot) . '"'
                . ' data-afcs-augmentation-popover-title="' . htmlspecialchars_uni($title !== '' ? $title : $key) . '"'
                . ' data-afcs-augmentation-popover-desc="' . htmlspecialchars_uni($desc) . '"'
                . ' data-afcs-augmentation-popover-slot="' . htmlspecialchars_uni(implode(', ', array_map(function ($slotCode) use ($slot_configs) {
                    return (string)($slot_configs[$slotCode]['title'] ?? $slotCode);
                }, $slot_options))) . '"'
                . ' data-afcs-augmentation-popover-stats="' . htmlspecialchars_uni($bonus_text) . '"'
                . ' data-afcs-augmentation-popover-humanity="' . htmlspecialchars_uni($humanity_cost > 0 ? ('−' . (string)$humanity_cost) : '') . '">'
                . '<div class="af-cs-augment-card__icon">' . af_charactersheets_render_kb_icon($entry, $title) . '</div>'
                . '<div class="af-cs-augment-card__body">'
                . '<div class="af-cs-augment-card__title">' . htmlspecialchars_uni($title !== '' ? $title : $key) . '</div>'
                . ($desc !== '' ? '<div class="af-cs-augment-card__desc">' . htmlspecialchars_uni($desc) . '</div>' : '')
                . ($humanity_cost > 0 ? '<div class="af-cs-augment-card__humanity">Стоимость человечности: ' . htmlspecialchars_uni((string)$humanity_cost) . '</div>' : '')
                . ($bonus_html !== '' ? '<div class="af-cs-augment-card__effects">' . $bonus_html . '</div>' : '')
                . '<div class="af-cs-augment-card__actions">' . $slot_select . $equip_btn . '</div>'
                . '</div>'
                . '</div>';
        }

        if (!$available_cards) {
            $available_cards[] = '<div class="af-cs-muted">Аугментации не куплены.</div>';
        }
    }

    $humanity_total = (float)($view['mechanics']['humanity_total'] ?? 0);
    $humanity_base = (float)($view['mechanics']['humanity_breakdown']['base'] ?? 100);
    if ($humanity_base <= 0.0) {
        $humanity_base = 100.0;
    }
    $humanity_percent = max(0, min(100, ($humanity_total / $humanity_base) * 100));
    $humanity_html = '<div class="af-cs-augmentation-humanity-block">'
        . '<div class="af-cs-augmentation-humanity">'
        . '<span>Человечность</span>'
        . '<strong>' . htmlspecialchars_uni(rtrim(rtrim(number_format($humanity_total, 2, '.', ''), '0'), '.')) . '%</strong>'
        . '</div>'
        . '<div class="af-cs-progress__bar"><span style="width:' . htmlspecialchars_uni(number_format((float)$humanity_percent, 2, '.', '')) . '%"></span></div>'
        . '</div>';

    $augment_edit_gear = $can_edit
        ? '<button type="button" class="af-cs-attrs__gear af-cs-augmentations__gear" data-afcs-augments-edit-toggle="1" aria-label="Редактировать аугментации" title="Редактировать аугментации"><i class="fa-solid fa-gear" aria-hidden="true"></i></button>'
        : '';

    $augmentations_html = '<div class="af-cs-augmentations-ui af-cs-augmentations-rpg' . ($can_edit ? ' af-cs-augmentations-ui--can-edit' : ' af-cs-augmentations-ui--public') . '" data-afcs-augmentation-root="1" data-afcs-augmentation-can-edit="' . ($can_edit ? '1' : '0') . '">'
        . '<div class="af-cs-augmentations-top-row top-row">'
        . '<div class="af-cs-augmentations-column af-cs-augmentations-slots-block slots-block">'
        . '<div class="af-cs-panel-title af-cs-panel-title--with-actions"><span>Слоты аугментаций</span>' . $augment_edit_gear . '</div>'
        . $humanity_html
        . '<div class="af-cs-slot-grid af-cs-augmentation-slot-grid">' . implode('', $slot_cards) . '</div>'
        . '<div class="af-cs-augment-popover" data-afcs-augmentation-popover hidden></div>'
        . '</div>'
        . '<div class="af-cs-augmentations-column af-cs-augmentations-preview-column preview-block">'
        . '<div class="af-cs-panel-title">Превью</div>'
        . '<div class="af-cs-augment-preview" data-afcs-augmentation-preview>'
        . '<div class="af-cs-augment-preview__title">Выберите слот</div>'
        . '<div class="af-cs-augment-preview__desc">Нажмите на слот или аугментацию, чтобы увидеть данные.</div>'
        . '</div>'
        . '</div>'
        . '</div>';

    if ($can_edit) {
        $augmentations_html .= '<div class="af-cs-augmentations-edit-section" data-afcs-augmentation-edit-section="1" hidden>'
            . '<div class="af-cs-augmentations-available-row available-row">'
            . '<div class="af-cs-augmentations-column af-cs-augmentations-column--full af-cs-augmentations-available-block available-block">'
            . '<div class="af-cs-panel-title">Доступные аугментации</div>'
            . '<div class="af-cs-augmentations-list">' . implode('', $available_cards) . '</div>'
            . '</div>'
            . '</div>'
            . '<div class="af-cs-augmentations-edit-actions actions-row">'
            . '<button type="button" class="af-cs-btn" data-afcs-augmentation-edit-save="1">Сохранить</button>'
            . '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-augmentation-edit-cancel="1">Отменить</button>'
            . '</div>'
            . '</div>'
            . '</div>';
    }

    $augmentations_html .= '</div>';

    global $templates;
    $tpl = $templates->get('charactersheet_augmentations');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_build_equipment_html(array $build, bool $can_edit, int $uid = 0): string
{
    $state = $uid > 0 && function_exists('af_advinv_export_charactersheet_equipment_state')
        ? af_advinv_export_charactersheet_equipment_state($uid)
        : ['items' => [], 'groups' => [], 'equipped' => []];

    $slot_labels = af_inv_equipment_slots();
    $active_weapon_slot = (string)((array)($build['equipment'] ?? [])['active_weapon_slot'] ?? '');
    $weapon_slots = ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged'];
    $slot_order = [
        'head', 'body', 'back', 'hands', 'legs', 'feet', 'belt', 'artifact', 'accessory_1', 'accessory_2',
        'weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged',
        'ammo', 'gear',
        'support_1', 'support_2', 'support_3', 'support_4',
    ];

    $all_slots = [];
    foreach (array_keys((array)$slot_labels) as $slot_code) {
        $all_slots[$slot_code] = true;
    }
    foreach (array_keys((array)($state['equipped'] ?? [])) as $slot_code) {
        $all_slots[(string)$slot_code] = true;
    }
    $all_slots = array_values(array_unique(array_merge($slot_order, array_keys($all_slots))));

    $equipped_map = (array)($state['equipped'] ?? []);
    if ($active_weapon_slot === '' || empty((array)($equipped_map[$active_weapon_slot] ?? []))) {
        foreach ($weapon_slots as $weapon_slot_code) {
            if (!empty((array)($equipped_map[$weapon_slot_code] ?? []))) {
                $active_weapon_slot = $weapon_slot_code;
                break;
            }
        }
    }

    $normalizeFallbackDesc = static function (string $value): string {
        $normalized = trim($value);
        if ($normalized === '') {
            return '';
        }

        $normalizedLower = mb_strtolower($normalized);
        if (in_array($normalizedLower, ['нет данных', 'no data', 'n/a'], true)) {
            return '';
        }

        return $normalized;
    };

    $resolveEquipmentDesc = static function (array $entry, array $item = []) use ($normalizeFallbackDesc): string {
        $desc = trim((string)af_charactersheets_kb_pick_text($entry, 'short'));
        if ($desc === '') {
            $desc = trim((string)($entry['short'] ?? ''));
        }
        if ($desc === '') {
            $desc = trim((string)af_charactersheets_kb_pick_text($entry, 'description'));
        }
        if ($desc === '') {
            $body = trim((string)af_charactersheets_kb_pick_text($entry, 'body'));
            if ($body === '') {
                $body = trim((string)($entry['body'] ?? ''));
            }
            if ($body !== '') {
                $desc = trim((string)mb_substr(strip_tags($body), 0, 140));
            }
        }

        if ($desc !== '') {
            return $desc;
        }

        $itemShort = $normalizeFallbackDesc((string)($item['short_description'] ?? ''));
        if ($itemShort !== '') {
            return $itemShort;
        }

        return $normalizeFallbackDesc((string)($item['description'] ?? ''));
    };

    $preview_slots_map = [];
    foreach ($all_slots as $slot_code) {
        $slot_code = (string)$slot_code;
        $slot_item = (array)($equipped_map[$slot_code] ?? []);
        $slot_label = (string)($slot_item['slot_label'] ?? ($slot_labels[$slot_code] ?? $slot_code));
        $item_title = (string)($slot_item['title'] ?? 'Пусто');
        $item_id = (int)($slot_item['item_id'] ?? 0);
        $icon = trim((string)($slot_item['icon'] ?? ''));
        $icon_html = $icon !== ''
            ? '<img src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($item_title) . '" loading="lazy">'
            : '<span class="af-cs-slot-icon af-cs-slot-icon--empty"></span>';
        $entry = ($slot_item && !empty($slot_item['kb_key']))
            ? af_charactersheets_kb_get_entry((string)($slot_item['kb_type'] ?? ''), (string)($slot_item['kb_key'] ?? ''))
            : [];
        $bonus_html = $entry ? af_charactersheets_kb_get_block_html($entry, 'bonuses') : '';
        $item_desc = $resolveEquipmentDesc($entry, $slot_item);
        $is_weapon_slot = in_array($slot_code, $weapon_slots, true);
        $is_active_weapon = $is_weapon_slot && $item_id > 0 && $slot_code === $active_weapon_slot;

        $slot_markup = '<button type="button" class="af-cs-slot af-cs-slot--equipment' . ($item_id > 0 ? ' is-filled' : '') . ($is_active_weapon ? ' is-active-weapon' : '') . '"'
            . ' data-afcs-equipment-slot-dot="1"'
            . ' data-afcs-equipment-slot="' . htmlspecialchars_uni($slot_code) . '"'
            . ' data-afcs-equipment-slot-label="' . htmlspecialchars_uni($slot_label) . '"'
            . ' data-afcs-equipment-preview-item-id="' . $item_id . '"'
            . ($item_id > 0 ? ' data-afcs-equipment-preview-trigger="' . $item_id . '"' : '')
            . ' data-afcs-equipment-popover-kind="equipped"'
            . ' data-afcs-equipment-popover-title="' . htmlspecialchars_uni($item_title) . '"'
            . ' data-afcs-equipment-popover-desc="' . htmlspecialchars_uni($item_desc) . '"'
            . ' data-afcs-equipment-popover-slot="' . htmlspecialchars_uni($slot_label) . '"'
            . ' data-afcs-equipment-popover-stats="' . htmlspecialchars_uni(strip_tags($bonus_html)) . '"'
            . ' data-afcs-equipment-popover-icon="' . htmlspecialchars_uni($icon) . '"'
            . ($is_weapon_slot ? ' data-afcs-equipment-popover-can-set-active="1"' : '')
            . ($is_active_weapon ? ' data-afcs-equipment-popover-is-active-weapon="1"' : '')
            . '>'
            . '<span class="af-cs-slot__icon">' . $icon_html . '</span>'
            . '<span class="af-cs-slot__label">' . htmlspecialchars_uni($slot_label) . '</span>'
            . '<span class="af-cs-slot__item">' . htmlspecialchars_uni($item_id > 0 ? $item_title : 'Пусто') . '</span>'
            . ($is_active_weapon ? '<span class="af-cs-slot__state-badge">Активное оружие</span>' : '')
            . '</button>';

        $preview_slots_map[$slot_code] = $slot_markup;
    }

    $available_cards = [];
    if ($can_edit) {
        foreach ((array)($state['items'] ?? []) as $index => $item) {
            $itemId = (int)($item['id'] ?? 0);
            $title = (string)($item['title'] ?? 'Предмет');
            $entry = af_charactersheets_kb_get_entry((string)($item['kb_type'] ?? ''), (string)($item['kb_key'] ?? ''));
            $desc = $resolveEquipmentDesc($entry, $item);
            $bonus_html = $entry ? af_charactersheets_kb_get_block_html($entry, 'bonuses') : '';
            $candidate_slots = (array)($item['candidate_slots'] ?? []);
            $subtype = trim((string)($item['subtype'] ?? ''));
            if ($subtype === '' && function_exists('af_advinv_classify_equipment_from_kb_meta')) {
                $subtype = af_advinv_classify_equipment_from_kb_meta(
                    af_advinv_decode_meta_json((string)($item['meta_json'] ?? '')),
                    (string)($item['kb_type'] ?? 'item')
                );
            }
            if ($subtype === 'artifact') {
                $subtype = 'gear';
            }
            if (!in_array($subtype, ['armor', 'weapon', 'ammo', 'consumable', 'gear'], true)) {
                $subtype = 'gear';
            }
            if ($subtype === 'consumable') {
                $candidate_slots = ['support_1', 'support_2', 'support_3', 'support_4'];
            }
            $candidate_slots = array_values(array_unique(array_filter(array_map('strval', $candidate_slots))));
            $default_slot = (string)($candidate_slots[0] ?? '');
            $is_equipped = ((string)($item['equipped_slot'] ?? '') !== '');

            $available_cards[] = '<div class="af-cs-augment-card af-cs-equipment-item-card' . ($index === 0 ? ' is-active' : '') . ($is_equipped ? ' is-equipped' : '') . '"'
                . ' data-afcs-equipment-card="1"'
                . ' data-afcs-equipment-item-id="' . $itemId . '"'
                . ' data-afcs-equipment-filter-kind="' . htmlspecialchars_uni($subtype) . '"'
                . ' data-afcs-equipment-default-slot="' . htmlspecialchars_uni($default_slot) . '"'
                . ' data-afcs-equipment-candidate-slots="' . htmlspecialchars_uni(implode(',', $candidate_slots)) . '">'
                . '<div class="af-cs-augment-card__icon">' . af_charactersheets_render_kb_icon($entry, $title) . '</div>'
                . '<div class="af-cs-augment-card__body">'
                . '<div class="af-cs-augment-card__title">' . htmlspecialchars_uni($title) . '</div>'
                . ($desc !== '' ? '<div class="af-cs-augment-card__desc">' . htmlspecialchars_uni($desc) . '</div>' : '')
                . '<div class="af-cs-inventory-row"><span>Количество</span><strong>' . max(1, (int)($item['qty'] ?? 1)) . '</strong></div>'
                . '<div class="af-cs-sr-only" data-afcs-equipment-card-meta="1"'
                    . ' data-afcs-equipment-popover-kind="inventory"'
                    . ' data-afcs-equipment-popover-title="' . htmlspecialchars_uni($title) . '"'
                    . ' data-afcs-equipment-popover-desc="' . htmlspecialchars_uni($desc) . '"'
                    . ' data-afcs-equipment-popover-slot="' . htmlspecialchars_uni(implode(', ', array_map(function ($code) use ($slot_labels) { return (string)($slot_labels[$code] ?? $code); }, $candidate_slots))) . '"'
                    . ' data-afcs-equipment-popover-stats="' . htmlspecialchars_uni(strip_tags($bonus_html)) . '"'
                    . ' data-afcs-equipment-popover-icon="' . htmlspecialchars_uni((string)($item['icon'] ?? '')) . '"'
                    . ' data-afcs-equipment-default-slot="' . htmlspecialchars_uni($default_slot) . '"'
                    . ($is_equipped ? ' data-afcs-equipment-popover-equipped-slot="' . htmlspecialchars_uni((string)($item['equipped_slot'] ?? '')) . '"' : '')
                    . '></div>'
                . '</div>'
                . '</div>';
        }

        if (!$available_cards) {
            $available_cards[] = '<div class="af-cs-muted">Подходящая экипировка не найдена.</div>';
        }
    }

    $group_slots = [
        'armor' => ['head', 'body', 'back', 'hands', 'legs', 'feet'],
        'weapon' => ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged', 'ammo'],
        'support' => ['support_1', 'support_2', 'support_3', 'support_4'],
        'accessories' => ['ring_1', 'ring_2', 'amulet', 'accessory_1', 'accessory_2', 'belt', 'artifact'],
        'other' => ['gear'],
    ];
    $group_titles = [
        'armor' => 'Броня',
        'weapon' => 'Оружие',
        'support' => 'Быстрые слоты',
        'accessories' => 'Аксессуары',
        'other' => 'Прочее',
    ];

    $slots_grouped_html = [];
    foreach ($group_slots as $group_key => $group_slot_codes) {
        $group_cards = [];
        foreach ($group_slot_codes as $slot_code) {
            if (isset($preview_slots_map[$slot_code])) {
                $group_cards[] = $preview_slots_map[$slot_code];
            }
        }
        if (!$group_cards) {
            continue;
        }
        $slots_grouped_html[] = '<section class="af-cs-equipment-slots-group" data-afcs-equipment-group="' . htmlspecialchars_uni($group_key) . '">'
            . '<h4 class="af-cs-panel-title af-cs-panel-title--small">' . htmlspecialchars_uni((string)($group_titles[$group_key] ?? $group_key)) . '</h4>'
            . '<div class="af-cs-equipment-slot-grid">' . implode('', $group_cards) . '</div>'
            . '</section>';
    }

    $gear_btn = $can_edit
        ? '<button type="button" class="af-cs-attrs__gear af-cs-equipment__gear" data-afcs-equipment-edit-toggle="1" aria-label="Редактировать экипировку" title="Редактировать экипировку"><i class="fa-solid fa-gear" aria-hidden="true"></i></button>'
        : '';
    $inventory_action = af_charactersheets_arsenal_action_html($uid);

    $info_preview_html = '<div class="af-cs-augment-preview af-cs-equipment-info-preview" data-afcs-equipment-info-preview="1">'
        . '<div class="af-cs-augment-preview__title">Выберите слот</div>'
        . '<div class="af-cs-augment-preview__desc">Наведите или нажмите на слот экипировки, чтобы увидеть детали.</div>'
        . '</div>';

    $equipment_html = '<div class="af-cs-augmentations-ui af-cs-equipment-ui af-cs-equipment-ui--public" data-afcs-equipment-root="1" data-afcs-equipment-mode="public" data-afcs-equipment-can-edit="' . ($can_edit ? '1' : '0') . '">'
        . '<div class="af-cs-augmentations-top-row af-cs-equipment-top-row">'
            . '<div class="af-cs-augmentations-column af-cs-equipment-slots-column">'
                . '<div class="af-cs-panel-title af-cs-panel-title--with-actions"><span>Надетая экипировка</span><span class="af-cs-panel-actions">' . $inventory_action . $gear_btn . '</span></div>'
                . '<div class="af-cs-equipment-preview" data-afcs-equipment-preview-root="1">' . implode('', $slots_grouped_html) . '</div>'
            . '</div>'
            . '<div class="af-cs-augmentations-column af-cs-augmentations-preview-column">'
                . '<div class="af-cs-panel-title">Превью</div>'
                . $info_preview_html
            . '</div>'
        . '</div>'
        . ($can_edit
            ? ('<div class="af-cs-equipment-edit-section" data-afcs-equipment-edit-section="1" hidden>'
                . '<div class="af-cs-augmentations-column af-cs-augmentations-column--full af-cs-equipment-available-block">'
                    . '<div class="af-cs-panel-title">Доступные предметы</div>'
                    . '<div class="af-cs-equipment-filters">'
                        . '<button type="button" class="af-cs-tab-btn is-active" data-afcs-equipment-filter="all">Все</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="armor">Броня</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="weapon">Оружие</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="ammo">Боеприпасы</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="consumable">Расходники</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="gear">Снаряжение / аксессуары</button>'
                    . '</div>'
                    . '<div class="af-cs-augmentations-list af-cs-equipment-cards-grid" data-afcs-equipment-cards-grid="1">' . implode('', $available_cards) . '</div>'
                . '</div>'
                . '<div class="af-cs-equipment-edit-actions">'
                    . '<button type="button" class="af-cs-btn" data-afcs-equipment-edit-save="1">Сохранить</button>'
                    . '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-edit-cancel="1">Отменить</button>'
                . '</div>'
            . '</div>')
            : '')
        . '<div class="af-cs-equip-popover" data-afcs-equipment-popover="1" hidden></div>'
        . '</div>';

    global $templates;
    $tpl = $templates->get('charactersheet_equipment');
    eval("\$out = \"" . $tpl . "\";");
    return $out;
}

function af_charactersheets_render_catalog_page(): void
{
    global $db, $templates, $header, $headerinclude, $footer;

    $rows = [];
    if ($db->table_exists(AF_CS_TABLE)) {
        $q = $db->simple_select(AF_CS_TABLE, 'tid,uid,sheet_slug', 'sheet_created=1', ['order_by' => 'tid', 'order_dir' => 'DESC']);
        while ($row = $db->fetch_array($q)) {
            if (!empty($row['sheet_slug'])) {
                $rows[] = $row;
            }
        }
    }

    $tids = array_map(static function ($row) {
        return (int)($row['tid'] ?? 0);
    }, $rows);
    $atf_map = af_charactersheets_get_atf_fields_map($tids);

    $cards = [];
    foreach ($rows as $row) {
        $tid = (int)($row['tid'] ?? 0);
        $slug = (string)($row['sheet_slug'] ?? '');

        $sheet = af_charactersheets_resolve_existing_sheet_for_thread($tid, (int)$row['uid'], $row);
        if (empty($sheet['id']) || strcasecmp((string)$sheet['slug'], $slug) !== 0 || (int)$sheet['uid'] !== (int)$row['uid']) {
            continue;
        }

        $fields = $atf_map[$tid] ?? [];
        $index = af_charactersheets_index_fields($fields);

        $name_en = af_charactersheets_pick_field_value($index, ['character_name_en', 'character_name', 'char_name', 'name']);
        $name_ru = af_charactersheets_pick_field_value($index, ['character_name_ru']);
        $race = af_charactersheets_pick_field_value($index, ['character_race', 'race']);
        $class = af_charactersheets_pick_field_value($index, ['character_class', 'character_archetype', 'class']);
        $theme = af_charactersheets_pick_field_value($index, ['character_themes', 'character_theme', 'theme']);
        $portrait = af_charactersheets_get_portrait_url($index);

        $sheet_url = af_charactersheets_url(['slug' => $slug]);
        $sheet_url = htmlspecialchars_uni($sheet_url);
        $card_name_en = htmlspecialchars_uni($name_en !== '' ? $name_en : $slug);
        $card_name_ru = htmlspecialchars_uni($name_ru);
        $card_race_label = htmlspecialchars_uni($race);
        $card_class_label = htmlspecialchars_uni($class);
        $card_theme_label = htmlspecialchars_uni($theme);
        $card_race_chip = $race !== '' ? '<span class="af-cs-chip">' . htmlspecialchars_uni($race) . '</span>' : '';
        $card_class_chip = $class !== '' ? '<span class="af-cs-chip">' . htmlspecialchars_uni($class) . '</span>' : '';
        $card_theme_chip = $theme !== '' ? '<span class="af-cs-chip">' . htmlspecialchars_uni($theme) . '</span>' : '';
        $card_portrait = htmlspecialchars_uni($portrait);

        $tpl = $templates->get('charactersheets_catalog_card');
        eval("\$card_html = \"" . $tpl . "\";");
        $cards[] = $card_html;
    }

    $cards_html = implode('', $cards);
    if ($cards_html === '') {
        $cards_html = '<div class="af-cs-muted">Листы персонажей пока не созданы.</div>';
    }

    $GLOBALS['af_charactersheets_has_frontend_component'] = true;
    $headerinclude .= "\n" . AF_CS_ASSET_MARK . "\n";
    af_charactersheets_ensure_assets_in_headerinclude();
    if (function_exists('af_assets_inject_headerinclude')) {
        af_assets_inject_headerinclude([]);
    }

    $page_title = 'Каталог листов персонажей';
    $tpl = $templates->get('charactersheets_catalog');
    eval("\$page = \"" . $tpl . "\";");
    output_page($page);
    exit;
}
