<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

const AF_KB_COMPETENCY_TYPE = 'arpg_competency';
const AF_KB_COMPETENCY_KEY_PATTERN = '/\A[a-z0-9][a-z0-9_-]{1,63}\z/D';

function af_kb_competency_label(string $key): string
{
    global $lang;
    $name = 'af_kb_cmp_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    // The same manifest supplies MyBB's installed languages and the pre-activation fallback.
    static $languages;
    $languages ??= (require __DIR__.'/../manifest.php')['lang'];
    $locale = af_kb_is_ru() ? 'russian' : 'english';
    return $languages[$locale]['front'][$name] ?? $name;
}

/** Version 1 carries identity and optional KB visibility, without executable rules or a mutable rank table. */
function af_kb_competency_rules_error(array $rules): ?string
{
    if (($rules['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA || ($rules['type_profile'] ?? null) !== 'competency'
        || !is_string($rules['version'] ?? null) || !preg_match('/\A1\.(?:0|[1-9][0-9]{0,5})\z/D', $rules['version'])) {
        return 'competency_version_unsupported';
    }
    if (array_diff(array_keys($rules), ['schema','type_profile','version','visibility'])) return 'competency_rules_invalid';
    if (array_key_exists('visibility', $rules)) {
        $flags = $rules['visibility'];
        if (!is_array($flags) || array_diff(array_keys($flags), ['catalog','search','internal'])
            || array_filter($flags, static fn($flag) => !is_bool($flag))) return 'competency_rules_invalid';
    }
    return null;
}

/** Used by the existing KB editor. An empty rules payload gets the default for a new definition. */
function af_kb_validate_competency_payload(array $payload, array &$errors): array
{
    $defaults = af_kb_arpg_envelope_defaults(AF_KB_COMPETENCY_TYPE);
    if ($payload) {
        if (array_diff(array_keys($payload), array_keys($defaults))
            || (isset($payload['schema']) && $payload['schema'] !== AF_KB_ARPG_META_SCHEMA)
            || (isset($payload['mechanic']) && $payload['mechanic'] !== 'arpg')
            || (array_key_exists('rules', $payload) && !is_array($payload['rules']))) {
            $errors[] = af_kb_competency_label('competency_rules_invalid');
            return $payload;
        }
    }
    $payload = array_replace_recursive($defaults, $payload);
    if (($error = af_kb_competency_rules_error($payload['rules'])) !== null) $errors[] = af_kb_competency_label($error);
    return $payload;
}

/** Primary category and all its ancestors must be active. Invalid trees fail closed. */
function af_kb_competency_category_active(int $id, array $categories): bool
{
    $seen = [];
    if ($id <= 0) return false;
    while ($id > 0) {
        if (isset($seen[$id]) || empty($categories[$id]['active'])) return false;
        $seen[$id] = true;
        $id = (int)$categories[$id]['parent_id'];
    }
    return $id === 0;
}

/**
 * Read canonical, current pins for exact references, or the active catalog when keys are omitted.
 * The default presentation policy is public even when the current user can edit KB.
 */
function af_kb_read_competencies(?array $keys = null, bool $editor = false): array
{
    global $db;
    if (!af_kb_can_view() || !function_exists('af_is_addon_enabled') || !af_is_addon_enabled(AF_KB_ID)
        || !is_object($db) || !$db->table_exists('af_kb_types') || !$db->table_exists('af_kb_entries') || !$db->table_exists('af_kb_entry_categories')) {
        return ['definitions'=>[], 'diagnostics'=>[], 'error'=>'competency_catalog_unavailable'];
    }
    $type = af_kb_find_type_row(AF_KB_COMPETENCY_TYPE);
    if (empty($type['active']) || af_kb_get_type_mechanic_key($type) !== 'arpg') {
        return ['definitions'=>[], 'diagnostics'=>[], 'error'=>'competency_catalog_unavailable'];
    }
    $canEdit = $editor && af_kb_can_edit();
    $diagnostics = $definitions = [];
    $where = "e.type='".AF_KB_COMPETENCY_TYPE."'";
    if ($keys !== null) {
        $valid = [];
        foreach ($keys as $key) {
            if (!is_string($key) || !preg_match(AF_KB_COMPETENCY_KEY_PATTERN, $key)) {
                $diagnostics[] = ['code'=>'competency_key_invalid'];
                continue;
            }
            $valid[$key] = "'".$db->escape_string($key)."'";
        }
        if (!$valid) return ['definitions'=>[], 'diagnostics'=>$diagnostics, 'error'=>null];
        $where .= ' AND e.`key` IN ('.implode(',', $valid).')';
    } else {
        $valid = [];
        $where .= ' AND e.active=1';
    }
    $categories = af_kb_cat_get_flat(AF_KB_COMPETENCY_TYPE);
    $prefix = TABLE_PREFIX;
    $query = $db->query("SELECT e.*, c.cat_id AS competency_cat_id FROM {$prefix}af_kb_entries e
        LEFT JOIN {$prefix}af_kb_entry_categories c ON c.entry_id=e.id AND c.is_primary=1
        WHERE {$where} ORDER BY e.sortorder, e.`key`");
    $seen = $rejected = [];
    while ($row = $db->fetch_array($query)) {
        $key = (string)$row['key'];
        if (($keys !== null && !isset($valid[$key])) || !preg_match(AF_KB_COMPETENCY_KEY_PATTERN, $key)) continue;
        if (isset($seen[$key])) {
            unset($definitions[$key]);
            $rejected[$key] = 'competency_category_invalid';
            continue;
        }
        $seen[$key] = true;
        $categoryId = (int)$row['competency_cat_id'];
        if (empty($row['active']) || (!$canEdit && !af_kb_catalog_type_is_public($type))
            || !af_kb_competency_category_active($categoryId, $categories)) {
            $rejected[$key] = 'competency_definition_unavailable';
            continue;
        }
        $issues = [];
        $source = af_kb_arpg_acs_source($row, $issues);
        $reason = af_kb_competency_rules_error($source['rules']);
        if ($issues || $reason !== null) {
            $rejected[$key] = $issues ? 'competency_definition_invalid' : $reason;
            continue;
        }
        $visibility = $source['rules']['visibility'] ?? [];
        $public = af_kb_catalog_type_is_public($type) && empty($visibility['internal']) && ($visibility['catalog'] ?? true);
        if (!$canEdit && !$public) {
            $rejected[$key] = 'competency_definition_unavailable';
            continue;
        }
        $title = af_kb_pick_text($row, 'title');
        $description = af_kb_pick_text($row, 'short');
        if ($description === '') $description = af_kb_pick_text($row, 'body');
        if (trim($title) === '' || trim(strip_tags($description)) === '') {
            $rejected[$key] = 'competency_definition_invalid';
            continue;
        }
        $category = $categories[$categoryId];
        $definitions[$key] = [
            'key'=>$key, 'title'=>$title, 'description'=>$description, 'category'=>af_kb_pick_text($category, 'title'),
            'category_key'=>$category['key'], 'category_order'=>(int)$category['sortorder'], 'sortorder'=>(int)$row['sortorder'],
            'ui'=>af_kb_get_entry_ui($row), 'public'=>$public,
            'definition_version'=>['declared_version'=>$source['rules']['version'],
                'fingerprint'=>af_kb_arpg_acs_fingerprint(['type'=>AF_KB_COMPETENCY_TYPE, 'key'=>$key, 'rules'=>$source['fingerprint']])],
        ];
    }
    foreach ($valid as $key => $_) {
        if (!isset($definitions[$key])) $diagnostics[] = ['key'=>(string)$key, 'code'=>$rejected[$key] ?? 'competency_definition_unknown'];
    }
    uasort($definitions, static fn(array $a, array $b): int => [$a['category_order'], $a['category_key'], $a['sortorder'], $a['key']]
        <=> [$b['category_order'], $b['category_key'], $b['sortorder'], $b['key']]);
    return ['definitions'=>$definitions, 'diagnostics'=>$diagnostics, 'error'=>null];
}
