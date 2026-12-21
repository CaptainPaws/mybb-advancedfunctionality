<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

const AF_KB_SPECIALIZATION_TYPE = 'arpg_specialization';

function af_kb_specialization_label(string $key): string
{
    global $lang;
    $name = 'af_kb_spec_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    static $languages;
    $languages ??= (require __DIR__.'/../manifest.php')['lang'];
    return $languages[af_kb_is_ru() ? 'russian' : 'english']['front'][$name] ?? $name;
}

function af_kb_specialization_key(mixed $key): bool
{
    return is_string($key) && preg_match(AF_KB_KEY_PATTERN, $key) === 1;
}

function af_kb_specialization_pin_valid(mixed $version): bool
{
    return is_array($version) && !array_diff(array_keys($version), ['declared_version','fingerprint'])
        && is_string($version['declared_version'] ?? null) && $version['declared_version'] !== ''
        && is_string($version['fingerprint'] ?? null) && preg_match('/\Asha256:[a-f0-9]{64}\z/D', $version['fingerprint']) === 1;
}

function af_kb_specialization_same_pin(array $expected, array $current): bool
{
    return ($expected['declared_version'] ?? null) === ($current['declared_version'] ?? null)
        && ($expected['fingerprint'] ?? null) === ($current['fingerprint'] ?? null);
}

/** Configured archetype limits use JSON integers. A missing limit keeps legacy archetypes unconfigured. */
function af_kb_specialization_limit_valid(mixed $limit): bool
{
    return is_int($limit) && $limit >= 0;
}

/** Rank rows and granted effects use the same owner pin format as their source definitions. */
function af_kb_specialization_reference_fields(): array
{
    return ['competencies'=>'arpg_competency', 'abilities'=>'arpg_ability', 'talent_access'=>'arpg_talent'];
}

/** V1 accepts only the explicit KB modifier stage and units used by the projection below. */
function af_kb_specialization_modifier_target(array $row): ?array
{
    if (af_kb_arpg_math_modifier_errors($row)) return null;
    $stat = af_kb_arpg_storage_stat_key($row['stat_key']);
    $definition = af_kb_arpg_character_stat_registry(true)[$stat] ?? null;
    if ($definition === null) return null;
    $category = in_array($stat, ['hp','ep'], true) ? 'maximum' : 'combat';
    $key = $definition['acs_key'] ?? $stat;
    $baseUnit = $stat === 'ep' ? 'ep' : 'stat_points';
    $unit = match ($row['operation']) {
        'add_relative_percent'=>'percent', 'multiply'=>'factor', default=>$baseUnit,
    };
    if ($row['phase'] !== 'stat' || $row['unit'] !== $unit) return null;
    require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/Numeric.php';
    try {
        foreach (['value','priority','min_value','max_value'] as $field) {
            if (isset($row[$field])) AF_ACS_Numeric::number($row[$field]);
        }
    } catch (DomainException $error) {
        return null;
    }
    if ($stat === 'ep') {
        foreach (['min_value','max_value'] as $bound) {
            if (isset($row[$bound]) && floor((float)$row[$bound]) !== (float)$row[$bound]) return null;
        }
    }
    return ['category'=>$category, 'key'=>$key, 'unit'=>$baseUnit, 'phase'=>'stat'];
}

function af_kb_specialization_rules_diagnostics(array $rules, bool $pinned): array
{
    $issues = [];
    $add = static function (string $code, string $path) use (&$issues): void {
        $issues[] = ['code'=>$code, 'path'=>$path];
    };
    if (($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA || ($rules['type_profile'] ?? null) !== 'specialization'
        || !is_string($rules['version'] ?? null) || !preg_match('/\A1\.(?:0|[1-9][0-9]{0,5})\z/D', $rules['version'])) {
        $add('version_unsupported', 'rules.version');
    }
    if (array_diff(array_keys($rules), ['schema','type_profile','version','visibility','classes','incompatible_with','requirements',
        'competencies','abilities','talent_access','math_modifiers'])) $add('rules_invalid', 'rules');

    if (array_key_exists('visibility', $rules) && (!is_array($rules['visibility'])
        || array_diff(array_keys($rules['visibility']), ['catalog','search','internal'])
        || array_filter($rules['visibility'], static fn($flag) => !is_bool($flag)))) {
        $add('rules_invalid', 'rules.visibility');
    }
    foreach (['classes','incompatible_with'] as $field) {
        $keys = array_key_exists($field, $rules) ? $rules[$field] : [];
        $seen = [];
        if (!is_array($keys) || !array_is_list($keys) || ($field === 'classes' && !$keys)) {
            $add('keys_invalid', 'rules.'.$field);
            continue;
        }
        foreach ($keys as $idx => $key) {
            if (!af_kb_specialization_key($key) || isset($seen[$key])) $add('keys_invalid', 'rules.'.$field.'.'.$idx);
            else $seen[$key] = true;
        }
    }
    $requirements = array_key_exists('requirements', $rules) ? $rules['requirements'] : [];
    if (!is_array($requirements) || array_diff(array_keys($requirements), ['minimum_level','learned_ranks'])) {
        $add('requirements_invalid', 'rules.requirements');
        $requirements = [];
    }
    if (array_key_exists('minimum_level', $requirements) && (!is_int($requirements['minimum_level']) || $requirements['minimum_level'] < 1)) {
        $add('requirements_invalid', 'rules.requirements.minimum_level');
    }

    $references = array_intersect_key($rules, af_kb_specialization_reference_fields());
    if (array_key_exists('learned_ranks', $requirements)) $references['requirements.learned_ranks'] = $requirements['learned_ranks'];
    foreach ($references as $field => $items) {
        if (!is_array($items) || !array_is_list($items)) {
            $add('reference_invalid', 'rules.'.$field);
            continue;
        }
        $ranked = in_array($field, ['competencies','requirements.learned_ranks'], true);
        $allowed = $ranked ? ['key','definition_version','rank'] : ['key','definition_version'];
        $seen = [];
        foreach ($items as $idx => $row) {
            $path = 'rules.'.$field.'.'.$idx;
            if (!is_array($row) || array_diff(array_keys($row), $allowed) || !af_kb_specialization_key($row['key'] ?? null)
                || (($pinned || array_key_exists('definition_version', $row)) && !af_kb_specialization_pin_valid($row['definition_version'] ?? null))
                || isset($seen[$row['key']])) {
                $add('reference_invalid', $path);
                continue;
            }
            $seen[$row['key']] = true;
            if ($ranked) {
                require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/CompetenceRank.php';
                $rank = is_int($row['rank'] ?? null) ? AF_ACS_CompetenceRank::tryFrom($row['rank']) : null;
                if ($rank === null || $rank === AF_ACS_CompetenceRank::Unlearned) $add('rank_invalid', $path.'.rank');
            }
        }
    }

    $modifiers = array_key_exists('math_modifiers', $rules) ? $rules['math_modifiers'] : [];
    if (!is_array($modifiers) || !array_is_list($modifiers)) {
        $add('modifier_invalid', 'rules.math_modifiers');
    } else foreach ($modifiers as $idx => $row) {
        if (!is_array($row) || af_kb_specialization_modifier_target($row) === null) {
            $add('modifier_invalid', 'rules.math_modifiers.'.$idx);
        }
    }
    return $issues;
}

function af_kb_specialization_payload(array $payload, array &$errors): array
{
    $defaults = af_kb_arpg_envelope_defaults(AF_KB_SPECIALIZATION_TYPE);
    if (array_diff(array_keys($payload), array_keys($defaults))
        || (array_key_exists('schema', $payload) && $payload['schema'] !== AF_KB_ARPG_META_SCHEMA)
        || (array_key_exists('mechanic', $payload) && $payload['mechanic'] !== 'arpg')
        || (array_key_exists('rules', $payload) && !is_array($payload['rules']))) {
        $errors[] = af_kb_specialization_label('rules_invalid');
        return $payload;
    }
    $payload += $defaults;
    $payload['rules'] += $defaults['rules'];
    foreach (af_kb_specialization_rules_diagnostics($payload['rules'], false) as $issue) {
        $errors[] = af_kb_specialization_label($issue['code']).' ('.$issue['path'].')';
    }
    return $payload;
}

/** Owner-issued active definition. Editors may inspect hidden entries; activity is always required. */
function af_kb_specialization_owner_definition(string $type, string $key, bool $editor): ?array
{
    global $db;
    if (!is_object($db) || !$db->table_exists('af_kb_types')) return null;
    $typeRow = af_kb_find_type_row($type);
    if (empty($typeRow['active']) || af_kb_get_type_mechanic_key($typeRow) !== 'arpg') return null;
    $row = af_kb_arpg_acs_lookup($type, $key);
    if (!$row || ($row['key'] ?? null) !== $key || ($row['type'] ?? null) !== $type) return null;
    return af_kb_specialization_owner_row($typeRow, $row, $editor);
}

function af_kb_specialization_owner_row(array $typeRow, array $row, bool $editor): ?array
{
    if (empty($row['active'])) return null;
    $type = $row['type'];
    $canEdit = $editor && af_kb_can_edit();
    // Other definition types retain the established KB visibility checks.
    if ($type !== AF_KB_SPECIALIZATION_TYPE && !af_kb_http_entry_visible($row, 'entry', $canEdit, $typeRow)) return null;
    $issues = [];
    $source = af_kb_arpg_acs_source($row, $issues);
    $rules = $source['rules'];
    $kind = af_kb_arpg_type_definition($type)['entity_kind'] ?? null;
    $version = ['declared_version'=>$rules['version'] ?? null, 'fingerprint'=>$source['fingerprint']];
    if ($issues || !af_kb_specialization_pin_valid($version) || ($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA
        || ($rules['type_profile'] ?? null) !== $kind) return null;
    if ($type === AF_KB_SPECIALIZATION_TYPE) {
        $visibility = $rules['visibility'] ?? [];
        if (!$canEdit && (!af_kb_catalog_type_is_public($typeRow) || !is_array($visibility)
            || !empty($visibility['internal']) || ($visibility['catalog'] ?? true) !== true)) return null;
        // Keep a readable unsupported version for all-or-nothing selection diagnostics.
        $version['fingerprint'] = af_kb_arpg_acs_fingerprint(['type'=>$type,'key'=>$row['key'],'rules'=>$version['fingerprint']]);
    }
    return ['entry'=>$row, 'rules'=>$rules, 'definition_version'=>$version];
}

/** The generic ACP list and class discovery both filter the canonical data_json envelope. */
function af_kb_specialization_class_predicate(string $classKey): string
{
    global $db;
    $safeClass = $db->escape_string($classKey);
    return "JSON_CONTAINS(CASE WHEN JSON_VALID(data_json) THEN data_json ELSE '{}' END,
        JSON_QUOTE('{$safeClass}'), '$.rules.classes')";
}

/** Resolve the current pins once for all references in the selected definitions. */
function af_kb_specialization_targets(array $keys, bool $editor): array
{
    $targets = [];
    if (!empty($keys['arpg_competency'])) {
        $targets['arpg_competency'] = af_kb_read_competencies(array_values($keys['arpg_competency']), $editor)['definitions'];
    }
    foreach (['arpg_ability','arpg_talent'] as $type) {
        foreach ($keys[$type] ?? [] as $key) {
            $definition = af_kb_specialization_owner_definition($type, $key, $editor);
            if ($definition === null) continue;
            if ($type === 'arpg_ability') {
                if (!$editor && !af_kb_ability_catalog_public_row($definition['entry'])) continue;
                $profile = af_kb_arpg_normalize_entry($definition['entry']);
                if (!$profile['supported'] || empty($profile['normalized']['ability_profile'])) continue;
                $definition['ability_profile'] = $profile['normalized']['ability_profile'];
            }
            $targets[$type][$key] = $definition;
        }
    }
    return $targets;
}

/** Shared reference buckets for KB save and the server choice validator. */
function af_kb_specialization_reference_groups(array $rules): array
{
    $groups = [];
    foreach (af_kb_specialization_reference_fields() as $field => $type) {
        $groups[$field] = ['type'=>$type,'rows'=>$rules[$field] ?? []];
    }
    $groups['requirements.learned_ranks'] = ['type'=>'arpg_competency','rows'=>$rules['requirements']['learned_ranks'] ?? []];
    return $groups;
}

function af_kb_specialization_collect_targets(array $rules, array &$keys): void
{
    foreach (af_kb_specialization_reference_groups($rules) as $group) {
        foreach ($group['rows'] as $row) $keys[$group['type']][$row['key']] = $row['key'];
    }
}

/** Only a KB editor can author pins. Explicit stale pins are never silently replaced. */
function af_kb_specialization_prepare_save(string $key, array $rules, bool $active, array &$errors): array
{
    if (in_array($key, $rules['incompatible_with'] ?? [], true)) $errors[] = af_kb_specialization_label('incompatible');
    if ($active) {
        foreach ($rules['classes'] as $class) {
            if (af_kb_specialization_owner_definition('arpg_archetype', $class, true) === null) {
                $errors[] = af_kb_specialization_label('class_unavailable').' ('.$class.')';
            }
        }
    }
    foreach ($rules['incompatible_with'] ?? [] as $other) {
        $row = af_kb_arpg_acs_lookup(AF_KB_SPECIALIZATION_TYPE, $other);
        if ($active && ($row['key'] ?? null) !== $other) $errors[] = af_kb_specialization_label('selection_unavailable').' ('.$other.')';
    }
    $keys = [];
    af_kb_specialization_collect_targets($rules, $keys);
    $targets = af_kb_specialization_targets($keys, true);
    foreach (af_kb_specialization_reference_groups($rules) as $field => $group) {
        $rows = $group['rows'];
        foreach ($rows as $idx => &$row) {
            $current = $targets[$group['type']][$row['key']]['definition_version'] ?? null;
            $pin = $row['definition_version'] ?? null;
            if (!$active && $pin !== null) continue;
            if ($current === null) $errors[] = af_kb_specialization_label('reference_unavailable').' ('.$field.'.'.$idx.')';
            elseif ($pin === null) $row['definition_version'] = $current;
            elseif (!af_kb_specialization_same_pin($pin, $current)) $errors[] = af_kb_specialization_label('reference_stale').' ('.$field.'.'.$idx.')';
        }
        unset($row);
        if ($field === 'requirements.learned_ranks') {
            if ($rows) $rules['requirements']['learned_ranks'] = $rows;
        } elseif ($rows || isset($rules[$field])) $rules[$field] = $rows;
    }
    return $rules;
}

/** Discovery for future forms. The validator still checks eligibility and pins on each submission. */
function af_kb_read_specializations(string $classKey): array
{
    global $db;
    if (!function_exists('af_is_addon_enabled') || !af_is_addon_enabled(AF_KB_ID) || !af_kb_can_view() || !af_kb_specialization_key($classKey)
        || af_kb_specialization_owner_definition('arpg_archetype', $classKey, false) === null) return [];
    $type = af_kb_find_type_row(AF_KB_SPECIALIZATION_TYPE);
    if (!af_kb_catalog_type_is_public($type) || af_kb_get_type_mechanic_key($type) !== 'arpg') return [];
    $where = "type='".AF_KB_SPECIALIZATION_TYPE."' AND active=1 AND ".af_kb_specialization_class_predicate($classKey);
    $query = $db->simple_select('af_kb_entries', '*', $where, ['order_by'=>'sortorder, `key`']);
    $result = [];
    while ($row = $db->fetch_array($query)) {
        if ($row['type'] !== AF_KB_SPECIALIZATION_TYPE || !af_kb_specialization_key($row['key'])) continue;
        $definition = af_kb_specialization_owner_row($type, $row, false);
        if ($definition === null || af_kb_specialization_rules_diagnostics($definition['rules'], true)
            || !in_array($classKey, $definition['rules']['classes'], true)) continue;
        $entry = $definition['entry'];
        $result[] = ['key'=>$entry['key'], 'title'=>af_kb_pick_text($entry, 'title'),
            'description'=>trim(strip_tags(af_kb_pick_text($entry, 'short') ?: af_kb_pick_text($entry, 'body'))),
            'icon'=>af_kb_get_entry_ui($entry), 'definition_version'=>$definition['definition_version']];
    }
    return $result;
}
