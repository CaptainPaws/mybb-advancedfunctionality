<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
if (!defined('AF_ADDONS')) { die('AdvancedFunctionality core required'); }

define('AF_ADVINV_ID', 'advancedinventory');
define('AF_ADVINV_BASE', AF_ADDONS . AF_ADVINV_ID . '/');
define('AF_ADVINV_TPL_DIR', AF_ADVINV_BASE . 'templates/');
define('AF_ADVINV_ASSET_DIR', AF_ADVINV_BASE . 'assets/');
define('AF_ADVINV_DEBUG_LOG', AF_CACHE . 'advancedinventory_debug.log');
define('AF_ADVINV_ALIAS_MARKER', "define('AF_ADVANCEDINVENTORY_PAGE_ALIAS', 1);");
define('AF_ADVINV_INVENTORIES_ALIAS_MARKER', "define('AF_ADVANCEDINVENTORIES_PAGE_ALIAS', 1);");
define('AF_ADVINV_ABILITIES_ALIAS_MARKER', "define('AF_ADVANCEDABILITIES_PAGE_ALIAS', 1);");
define('AF_ADVINV_TABLE_ITEMS', 'af_advinv_items');
define('AF_ADVINV_TABLE_SHOP_MAP', 'af_advinv_shop_map');
define('AF_ADVINV_TABLE_ENTITIES', 'af_advinv_entities');
define('AF_ADVINV_TABLE_ENTITY_FILTERS', 'af_advinv_entity_filters');

require_once __DIR__.'/modules/WriterBoundary.php';

af_advancedinventory_init();

function af_advancedinventory_init(): void
{
    global $plugins;
    $plugins->add_hook('global_start', 'af_advancedinventory_register_routes', 10);
    $plugins->add_hook('misc_start', 'af_advancedinventory_misc_router', 10);
}


function af_advinv_run_customization_subtype_migration(): void
{
    try {
        if (af_advinv_reservation_writers_enabled()) return;
    } catch (RuntimeException $error) {
        // A partial owner deployment still blocks writers, while ACP can resume setup.
        if ($error->getMessage() !== 'INV_SCHEMA_NOT_READY') throw $error;
        return;
    }
    global $db;

    static $done = false;
    if ($done || !is_object($db)) {
        return;
    }
    $done = true;

    if (!$db->table_exists(AF_ADVINV_TABLE_ITEMS)) {
        return;
    }

    $cacheTitle = 'af_advinv_customization_subtypes_v2';
    $cacheValue = (string)$db->fetch_field($db->simple_select('datacache', 'cache', "title='" . $db->escape_string($cacheTitle) . "'", ['limit' => 1]), 'cache');
    if ($cacheValue === '1') {
        return;
    }

    af_advinv_entity_filters_upgrade_schema();
    af_advinv_normalize_customization_items_in_db();

    $exists = (int)$db->fetch_field($db->simple_select('datacache', 'COUNT(*) AS c', "title='" . $db->escape_string($cacheTitle) . "'", ['limit' => 1]), 'c');
    if ($exists > 0) {
        $db->update_query('datacache', ['cache' => '1'], "title='" . $db->escape_string($cacheTitle) . "'");
    } else {
        $db->insert_query('datacache', ['title' => $cacheTitle, 'cache' => '1']);
    }
}

function af_advancedinventory_register_routes(): void
{
}

function af_advancedinventory_install(): void
{
    af_advinv_maintenance_gate();
    global $db;
    af_advancedinventory_setup_settings(false);

    af_advancedinventory_ensure_inventory_storage();
    af_advancedinventory_upgrade_schema();

    if (!$db->table_exists('af_advinv_equipped')) {
        require_once __DIR__.'/modules/OwnerSchema.php';
        $db->write_query(AF_ADVINV_OwnerSchema::baseStatements(TABLE_PREFIX)['equipped']);
    }

    require_once __DIR__.'/modules/Implants.php';
    af_advinv_implants_install();
    af_advancedinventory_templates_install_or_update();
    af_advancedinventory_write_schema_markdown();
    if (!af_advancedinventory_alias_sync()) {
        af_advancedinventory_alias_sync_notice_on_failure();
    }

    if (function_exists('rebuild_settings')) { rebuild_settings(); }
}

function af_advancedinventory_activate(): void
{
    require_once __DIR__.'/modules/ActivationPreflight.php';
    $blocker = af_advinv_activation_blocker();
    if ($blocker !== null) throw new RuntimeException($blocker);

    af_advancedinventory_setup_settings(true);
    require_once __DIR__.'/modules/Implants.php';
    af_advinv_implants_install();
    af_advancedinventory_templates_install_or_update();
    if (!af_advancedinventory_alias_sync()) {
        af_advancedinventory_alias_sync_notice_on_failure();
    }
}

function af_advancedinventory_setup_settings(bool $preserveExisting): void
{
    global $lang;
    if (function_exists('af_load_addon_lang')) {
        af_load_addon_lang('advancedinventory');
    }

    $gid = af_advancedinventory_ensure_setting_group(
        $lang->af_advancedinventory_group ?? 'AF: Inventory',
        $lang->af_advancedinventory_group_desc ?? 'Inventory addon settings.'
    );
    af_advancedinventory_ensure_setting('af_advancedinventory_enabled', 'Enable inventory', 'Yes/No', 'yesno', '0', 1, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_view_groups', 'View groups', 'CSV group IDs that may view other inventories', 'text', '2', 2, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_perpage', 'Items per page', 'Per-page limit', 'numeric', '24', 3, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_default_tab', 'Default tab', 'Default tab for inventory page', 'text', 'equipment', 4, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_manage_groups', 'Manage groups', 'CSV group IDs that may open inventories.php and manage inventories', 'text', '3,4,6', 5, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_debug_enabled', 'Enable debug logging', 'Write Advanced Inventory debug events to file', 'yesno', '0', 6, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_debug_max_kb', 'Debug log max size (KB)', 'Rotate debug log when size exceeds this limit. Set 0 to disable rotation.', 'numeric', '512', 7, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_support_slots_json', 'Support slots JSON', 'JSON list of support slot configs: slot_code, title_ru/title_en, sortorder.', 'textarea', '[{"slot_code":"support_1","title_ru":"Быстрый слот 1","title_en":"Support slot 1","sortorder":10},{"slot_code":"support_2","title_ru":"Быстрый слот 2","title_en":"Support slot 2","sortorder":20},{"slot_code":"support_3","title_ru":"Быстрый слот 3","title_en":"Support slot 3","sortorder":30},{"slot_code":"support_4","title_ru":"Быстрый слот 4","title_en":"Support slot 4","sortorder":40}]', 8, $gid, $preserveExisting);
    af_advancedinventory_ensure_setting('af_advancedinventory_assets_blacklist', 'Assets blacklist', 'Disable Advanced Inventory JS/CSS on these scripts. One page per line, for example: index.php\nforumdisplay.php\nusercp.php', 'textarea', 'index.php', 9, $gid, $preserveExisting);
}

function af_advancedinventory_write_schema_markdown(): void
{
    global $db;

    if (!defined('AF_CACHE')) {
        return;
    }

    $prefix = (string)TABLE_PREFIX;
    $schemaPath = AF_CACHE . 'advancedinventory_schema.md';
    $allTables = af_advancedinventory_schema_all_tables();

    $requiredTables = [
        $prefix . 'af_advinv_items',
        $prefix . 'af_advinv_equipped',
        $prefix . 'af_advinv_support_slots',
        $prefix . 'af_advinv_entities',
        $prefix . 'af_advinv_entity_filters',
        $prefix . 'af_advinv_shop_map',
        $prefix . 'af_shop_orders',
    ];

    foreach ($allTables as $tableName) {
        if ($tableName === $prefix . 'af_shop' || $tableName === $prefix . 'af_shop_shops') {
            $requiredTables[] = $tableName;
        }
        if (strpos($tableName, $prefix . 'af_shop_') === 0) {
            $requiredTables[] = $tableName;
        }
        if (strpos($tableName, $prefix . 'af_kb_') === 0) {
            $requiredTables[] = $tableName;
        }
        if (
            strpos($tableName, $prefix . 'af_') === 0
            && (
                strpos($tableName, 'inventory') !== false
                || strpos($tableName, 'legacy') !== false
            )
        ) {
            $requiredTables[] = $tableName;
        }
    }

    $requiredTables = array_values(array_unique($requiredTables));
    sort($requiredTables);

    $lines = [];
    $lines[] = '# Advanced Inventory / Shop DB schema';
    $lines[] = '';
    $lines[] = '- generated_at: ' . date('c');
    $lines[] = '- table_prefix: `' . $prefix . '`';
    $lines[] = '';

    foreach ($requiredTables as $tableName) {
        $plainName = substr($tableName, strlen($prefix));
        $exists = $db->table_exists($plainName);

        $lines[] = '## Таблица: `' . $tableName . '`';
        $lines[] = '';

        if (!$exists) {
            $lines[] = '_Не найдена в текущей БД._';
            $lines[] = '';
            continue;
        }

        $lines[] = '| name | type | null | default | key |';
        $lines[] = '|---|---|---|---|---|';

        $safeTable = str_replace('`', '``', $tableName);
        $res = $db->query("SHOW COLUMNS FROM `{$safeTable}`");
        while ($col = $db->fetch_array($res)) {
            $field = (string)($col['Field'] ?? '');
            $type = (string)($col['Type'] ?? '');
            $nullable = (string)($col['Null'] ?? '');
            $default = array_key_exists('Default', $col) && $col['Default'] !== null ? (string)$col['Default'] : 'NULL';
            $key = (string)($col['Key'] ?? '');
            $lines[] = '| `' . $field . '` | `' . $type . '` | `' . $nullable . '` | `' . str_replace('|', '\\|', $default) . '` | `' . $key . '` |';
        }

        $lines[] = '';
    }

    @file_put_contents($schemaPath, implode("\n", $lines) . "\n");
    af_advinv_debug_log('schema_markdown_written', [
        'path' => $schemaPath,
        'tables' => $requiredTables,
    ]);
}

function af_advancedinventory_schema_all_tables(): array
{
    global $db;

    $tables = [];
    $res = $db->query("SHOW TABLES");
    while ($row = $db->fetch_array($res)) {
        $name = (string)reset($row);
        if ($name !== '') {
            $tables[] = $name;
        }
    }
    return $tables;
}

function af_advancedinventory_deactivate(): void
{
    foreach (af_advancedinventory_alias_definitions() as $alias) {
        if (af_advancedinventory_alias_is_ours($alias['target'], $alias['marker'])) {
            @unlink($alias['target']);
        }
    }
}

function af_advancedinventory_uninstall(): void
{
    af_advinv_maintenance_gate();
    global $db;
    $gid = (int)$db->fetch_field($db->simple_select('settinggroups', 'gid', "name='af_advancedinventory'", ['limit' => 1]), 'gid');
    if ($gid > 0) {
        $db->delete_query('settings', 'gid=' . $gid);
        $db->delete_query('settinggroups', 'gid=' . $gid);
    }
    $db->delete_query('templates', "title LIKE 'advancedinventory_%'");
    if ($db->table_exists('af_advinv_support_slots')) { $db->drop_table('af_advinv_support_slots'); }
    if ($db->table_exists(AF_ADVINV_TABLE_SHOP_MAP)) {
        $db->drop_table(AF_ADVINV_TABLE_SHOP_MAP);
    }
    if ($db->table_exists(AF_ADVINV_TABLE_ENTITY_FILTERS)) {
        $db->drop_table(AF_ADVINV_TABLE_ENTITY_FILTERS);
    }
    if ($db->table_exists(AF_ADVINV_TABLE_ENTITIES)) {
        $db->drop_table(AF_ADVINV_TABLE_ENTITIES);
    }

    foreach (af_advancedinventory_alias_definitions() as $alias) {
        if (af_advancedinventory_alias_is_ours($alias['target'], $alias['marker'])) {
            @unlink($alias['target']);
        }
    }
    if (function_exists('rebuild_settings')) { rebuild_settings(); }
}

function af_advancedinventory_is_installed(): bool
{
    global $db;
    return $db->table_exists(AF_ADVINV_TABLE_ITEMS);
}

function af_advancedinventory_normalize_script_name(string $raw): string
{
    $raw = trim(str_replace('\\', '/', $raw));
    if ($raw === '') {
        return '';
    }

    $path = parse_url($raw, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        $path = $raw;
    }

    $script = strtolower((string)basename($path));
    if ($script === '' || $script === '.' || $script === '/') {
        return '';
    }

    if (strpos($script, '.php') === false) {
        $script .= '.php';
    }

    return $script;
}

function af_advancedinventory_current_script_name(): string
{
    if (defined('THIS_SCRIPT')) {
        $script = af_advancedinventory_normalize_script_name((string)THIS_SCRIPT);
        if ($script !== '') {
            return $script;
        }
    }

    foreach (['SCRIPT_NAME', 'PHP_SELF'] as $key) {
        $script = af_advancedinventory_normalize_script_name((string)($_SERVER[$key] ?? ''));
        if ($script !== '') {
            return $script;
        }
    }

    return '';
}

function af_advancedinventory_is_inventory_ui_context(string $action = ''): bool
{
    global $mybb;

    $script = af_advancedinventory_current_script_name();
    if ($script === 'inventory.php' || $script === 'inventories.php' || $script === 'abilities.php') {
        return true;
    }

    if ($script !== 'misc.php') {
        return false;
    }

    $currentAction = $action !== '' ? $action : (string)$mybb->get_input('action');
    return in_array($currentAction, ['inventory', 'abilities', 'inventories', 'tab', 'entity'], true);
}

function af_advancedinventory_assets_blacklist(): array
{
    global $mybb;

    static $blacklist = null;
    if (is_array($blacklist)) {
        return $blacklist;
    }

    $blacklist = [];
    $raw = str_replace(["\r\n", "\r"], "\n", (string)($mybb->settings['af_advancedinventory_assets_blacklist'] ?? ''));
    foreach (explode("\n", $raw) as $line) {
        $script = af_advancedinventory_normalize_script_name($line);
        if ($script !== '') {
            $blacklist[$script] = $script;
        }
    }

    return $blacklist;
}

function af_advancedinventory_assets_are_blacklisted(?string $script = null): bool
{
    $script = $script === null ? af_advancedinventory_current_script_name() : af_advancedinventory_normalize_script_name($script);
    if ($script === '') {
        return false;
    }

    $blacklist = af_advancedinventory_assets_blacklist();
    return isset($blacklist[$script]);
}

function af_advancedinventory_should_inject_assets(bool $embedded = false, string $action = ''): bool
{
    $facts = $embedded ? ['has_inventory_component' => true] : [];
    if (function_exists('af_frontend_asset_allowed')
        && !af_frontend_asset_allowed(AF_ADVINV_ID, $embedded ? 'component_runtime' : 'page_runtime', null, $facts)) {
        return false;
    }

    if (af_advancedinventory_assets_are_blacklisted()) {
        return false;
    }

    if ($embedded) {
        return true;
    }

    return af_advancedinventory_is_inventory_ui_context($action);
}

function af_advancedinventory_append_runtime_assets(string &$headerinclude, bool $withScript = true): void
{
    global $mybb;

    if (!af_advancedinventory_should_inject_assets(false)) {
        return;
    }

    $assetBase = rtrim((string)($mybb->settings['bburl'] ?? ''), '/') . '/inc/plugins/advancedfunctionality/addons/advancedinventory/assets/';
    $cssFile = AF_ADVINV_ASSET_DIR . 'advancedinventory.css';
    $vCss = @is_file($cssFile) ? (string)@filemtime($cssFile) : '1';
    $headerinclude .= '<link rel="stylesheet" href="' . htmlspecialchars_uni($assetBase . 'advancedinventory.css?v=' . rawurlencode($vCss)) . '">';

    if (!$withScript) {
        return;
    }

    $jsFile = AF_ADVINV_ASSET_DIR . 'advancedinventory.js';
    $vJs = @is_file($jsFile) ? (string)@filemtime($jsFile) : '1';
    $headerinclude .= '<script src="' . htmlspecialchars_uni($assetBase . 'advancedinventory.js?v=' . rawurlencode($vJs)) . '" defer></script>';
}

function af_advancedinventory_append_embedded_assets(string &$headerinclude, bool $withScript = true): void
{
    global $mybb;

    if (!af_advancedinventory_should_inject_assets(true)) {
        return;
    }

    $assetBase = rtrim((string)($mybb->settings['bburl'] ?? ''), '/') . '/inc/plugins/advancedfunctionality/addons/advancedinventory/assets/';
    $cssFile = AF_ADVINV_ASSET_DIR . 'advancedinventory.css';
    $vCss = @is_file($cssFile) ? (string)@filemtime($cssFile) : '1';
    $headerinclude .= '<link rel="stylesheet" href="' . htmlspecialchars_uni($assetBase . 'advancedinventory.css?v=' . rawurlencode($vCss)) . '">';

    if (!$withScript) {
        return;
    }

    $jsFile = AF_ADVINV_ASSET_DIR . 'advancedinventory.js';
    $vJs = @is_file($jsFile) ? (string)@filemtime($jsFile) : '1';
    $headerinclude .= '<script src="' . htmlspecialchars_uni($assetBase . 'advancedinventory.js?v=' . rawurlencode($vJs)) . '" defer></script>';
}

function af_advancedinventory_alias_target_path(): string
{
    return MYBB_ROOT . 'inventory.php';
}

function af_advancedinventory_alias_definitions(): array
{
    return [
        [
            'target' => af_advancedinventory_alias_target_path(),
            'asset' => AF_ADVINV_ASSET_DIR . 'inventory.php',
            'marker' => AF_ADVINV_ALIAS_MARKER,
        ],
        [
            'target' => MYBB_ROOT . 'inventories.php',
            'asset' => AF_ADVINV_ASSET_DIR . 'inventories.php',
            'marker' => AF_ADVINV_INVENTORIES_ALIAS_MARKER,
        ],
        [
            'target' => MYBB_ROOT . 'abilities.php',
            'asset' => AF_ADVINV_ASSET_DIR . 'abilities.php',
            'marker' => AF_ADVINV_ABILITIES_ALIAS_MARKER,
        ],
    ];
}

function af_advancedinventory_alias_is_ours(string $path, string $marker = AF_ADVINV_ALIAS_MARKER): bool
{
    if (!is_file($path) || !is_readable($path)) { return false; }
    return strpos((string)file_get_contents($path), $marker) !== false;
}

function af_advancedinventory_alias_sync(): bool
{
    $ok = true;
    foreach (af_advancedinventory_alias_definitions() as $alias) {
        if (!is_file($alias['asset']) || !is_readable($alias['asset'])) { $ok = false; continue; }
        if (is_file($alias['target']) && !af_advancedinventory_alias_is_ours($alias['target'], $alias['marker'])) { $ok = false; continue; }
        $ok = (bool)@copy($alias['asset'], $alias['target']) && $ok;
    }
    return $ok;
}

function af_advancedinventory_alias_sync_notice_on_failure(): void
{
    $target = af_advancedinventory_alias_target_path();
    if (!is_file($target) || af_advancedinventory_alias_is_ours($target)) { return; }
    if (defined('IN_ADMINCP') && function_exists('flash_message')) {
        flash_message('Advanced Inventory: inventory.php already exists and is not managed by AF, alias was not installed.', 'error');
    }
}

function af_advancedinventory_alias_available(): bool
{
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'inventory.php') {
        return true;
    }
    return af_advancedinventory_alias_is_ours(af_advancedinventory_alias_target_path(), AF_ADVINV_ALIAS_MARKER);
}

function af_advancedinventory_url(string $action = 'inventory', array $params = [], bool $html = false): string
{
    $useAlias = af_advancedinventory_alias_available();
    $script = $useAlias ? 'inventory.php' : 'misc.php';
    if (!$useAlias || ($action !== '' && $action !== 'inventory' && $action !== 'view')) {
        $params = array_merge(['action' => $action], $params);
    }
    $url = $script;
    if ($params) {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $url .= '?' . ($html ? str_replace('&', '&amp;', $query) : $query);
    }
    return $url;
}

function af_advancedinventory_misc_router(): void
{
    global $mybb;
    $action = (string)$mybb->get_input('action');
    if (!in_array($action, ['inventory', 'abilities', 'inventories', 'tab', 'entity', 'equipment_fragment', 'api_list', 'api_move', 'api_equip', 'api_unequip', 'api_appearance_apply', 'api_appearance_unapply', 'api_update', 'api_delete', 'api_bulk_delete', 'api_sell', 'api_bind_support_slot', 'api_unbind_support_slot', 'api_support_slots_state'], true)) {
        return;
    }
    if (!af_advancedinventory_alias_available()) {
        af_advancedinventory_dispatch($action === '' ? 'inventory' : $action);
        return;
    }
    $params = $_GET;
    unset($params['action']);
    header('Location: ' . af_advancedinventory_url($action, $params));
    exit;
}

function af_advancedinventory_render_inventory_page(): void
{
    global $mybb;
    $action = (string)$mybb->get_input('action');
    if ($action === '' || $action === 'view' || $action === 'inventory') {
        $action = 'inventory';
    }
    af_advancedinventory_dispatch($action);
}

function af_advancedinventory_render_inventories_page(): void
{
    af_advancedinventory_dispatch('inventories');
}

function af_advancedinventory_render_abilities_page(): void
{
    af_advancedinventory_dispatch('abilities');
}

function af_advancedinventory_dispatch(string $action): void
{
    switch ($action) {
        case 'inventory': af_advancedinventory_render_inventory(); return;
        case 'abilities': af_advancedinventory_render_abilities(); return;
        case 'inventories': af_advancedinventory_render_inventories(); return;
        case 'tab':
        case 'entity': af_advancedinventory_render_tab(); return;
        case 'equipment_fragment': af_advancedinventory_render_equipment_fragment(); return;
        case 'api_list': af_advancedinventory_api_list(); return;
        case 'api_equip': af_advancedinventory_api_equip(); return;
        case 'api_unequip': af_advancedinventory_api_unequip(); return;
        case 'api_appearance_apply': af_advancedinventory_api_appearance_apply(); return;
        case 'api_appearance_unapply': af_advancedinventory_api_appearance_unapply(); return;
        case 'api_update': af_advancedinventory_api_update(); return;
        case 'api_delete': af_advancedinventory_api_delete(); return;
        case 'api_bulk_delete': af_advancedinventory_api_bulk_delete(); return;
        case 'api_sell': af_advancedinventory_api_sell(); return;
        case 'api_bind_support_slot': af_advancedinventory_api_bind_support_slot(); return;
        case 'api_unbind_support_slot': af_advancedinventory_api_unbind_support_slot(); return;
        case 'api_support_slots_state': af_advancedinventory_api_support_slots_state(); return;
        case 'api_move': af_advancedinventory_json(['ok' => false, 'error' => 'not_implemented'], 501); return;
    }
    error_no_permission();
}

/** CharacterSheets Arsenal: the existing equipment entity view without Inventory's page shell or top-level tabs. */
function af_advancedinventory_render_equipment_fragment(): void
{
    global $mybb;
    $ownerUid = (int)$mybb->get_input('uid');
    $sheetMode = (string)$mybb->get_input('mode');
    echo af_advancedinventory_build_equipment_fragment($ownerUid, $sheetMode);
    exit;
}

function af_advancedinventory_build_equipment_fragment(int $ownerUid, string $sheetMode = ''): string
{
    global $mybb;
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if ($ownerUid <= 0) $ownerUid = $viewerUid;
    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1 || !af_inv_user_can_view($viewerUid, $ownerUid)) return '';
    $sheetMode = af_advinv_resolve_owner_sheet_mode($ownerUid, $sheetMode);
    $entityUrl = af_advancedinventory_url('entity', ['uid' => $ownerUid, 'mode' => $sheetMode], false);
    $firstUrl = af_advancedinventory_url('entity', ['uid' => $ownerUid, 'entity' => 'equipment', 'sub' => 'all', 'ajax' => 1, 'mode' => $sheetMode], false);
    $content = af_advinv_render_entity_tab('equipment', $ownerUid, 'all', 1, true, '', $sheetMode);
    return '<div class="af-inv-page af-aa-context af-aa-context--inventory af-cs-arsenal" data-owner="' . $ownerUid . '" data-default-tab="equipment" data-entity-base="' . htmlspecialchars_uni($entityUrl) . '" data-first-url="' . htmlspecialchars_uni($firstUrl) . '">'
        . '<div class="af-inv-tab-content"><div id="af-inv-panel">' . $content . '</div></div></div>';
}

/** Container for owner-authorized entity panels used by standalone pages and profile fragments. */
function af_advancedinventory_wrap_entity_panel(string $content,int $ownerUid,string $entity,string $sub,int $page,string $search,string $mode): string
{
    global $lang;
    if ($content==='') return '';
    $base=af_advancedinventory_url('entity',['uid'=>$ownerUid,'mode'=>$mode]);
    $first=af_advancedinventory_url('entity',['uid'=>$ownerUid,'entity'=>$entity,'sub'=>$sub,'page'=>$page,'search'=>$search,'mode'=>$mode,'ajax'=>1]);
    return '<div class="af-inv-page af-aa-context af-aa-context--inventory" data-owner="'.$ownerUid
        .'" data-default-tab="'.htmlspecialchars_uni($entity).'" data-entity-base="'.htmlspecialchars_uni($base)
        .'" data-first-url="'.htmlspecialchars_uni($first).'" data-fragment-error="'
        .htmlspecialchars_uni((string)($lang->af_advancedinventory_error_fragment ?? 'Unable to load inventory content.'))
        .'"><div class="af-inv-tab-content"><div class="af-inv-panel" data-af-inv-panel>'.$content.'</div></div></div>';
}

function af_advancedinventory_render_abilities(): void
{
    global $mybb, $headerinclude, $templates, $lang, $db;

    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        error((string)($lang->af_advancedinventory_error_disabled ?? 'Inventory is disabled'));
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    $ownerUid = (int)$mybb->get_input('uid');
    if ($ownerUid <= 0) {
        $ownerUid = $viewerUid;
    }
    if (!af_inv_user_can_view($viewerUid, $ownerUid)) {
        error_no_permission();
    }

    $user = $db->fetch_array($db->simple_select('users', 'uid,username,avatar', 'uid=' . $ownerUid, ['limit' => 1]));
    if (!$user) {
        error_no_permission();
    }

    $tabs = af_advancedinventory_tabs();
    if (!isset($tabs['abilities'])) {
        error('Abilities entity is not configured.');
    }

    af_advancedinventory_append_runtime_assets($headerinclude, true);

    $af_abilities_content = af_advancedinventory_build_abilities_fragment($ownerUid);
    eval('$page = "' . $templates->get('advancedinventory_abilities_page') . '";');
    af_advancedinventory_mark_page_surface($page);
    output_page($page);
    exit;
}

/** ATF-TS-11.1-D: mark the rendered inventory page shell; DB-first template rows stay untouched. */
function af_advancedinventory_mark_page_surface(string &$page): void
{
    if (strpos($page, 'data-af-apui-surface="inventory"') === false
        || strpos($page, 'data-atf-component="atf.inventory.page"') !== false) {
        return;
    }
    $surface = function_exists('af_atf_surface_attributes') ? af_atf_surface_attributes('atf.inventory.page') : '';
    if ($surface === '') {
        return;
    }
    $page = preg_replace('~<div\b([^>]*\baf-apui-surface-page\b[^>]*)>~', '<div$1' . $surface . '>', $page, 1);
}

function af_advancedinventory_render_inventory(): void
{
    global $mybb, $headerinclude, $templates, $lang, $db;
    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        error((string)($lang->af_advancedinventory_error_disabled ?? 'Inventory is disabled'));
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    $ownerUid = (int)$mybb->get_input('uid');
    if ($ownerUid <= 0) {
        $ownerUid = $viewerUid;
    }
    if (!af_inv_user_can_view($viewerUid, $ownerUid)) {
        error_no_permission();
    }

    $user = $db->fetch_array($db->simple_select('users', 'uid,username,avatar', 'uid=' . $ownerUid, ['limit' => 1]));
    if (!$user) {
        error_no_permission();
    }

    $tabs = af_advancedinventory_tabs();
    if (!$tabs) {
        error('Inventory entities are not configured.');
    }

    $defaultTab = (string)($mybb->settings['af_advancedinventory_default_tab'] ?? '');
    if (!isset($tabs[$defaultTab])) {
        $defaultTab = (string)array_key_first($tabs);
    }

    af_advancedinventory_append_runtime_assets($headerinclude, true);

    $af_inv_content = af_advancedinventory_build_inventory_fragment($ownerUid);
    eval('$page = "' . $templates->get('advancedinventory_inventory_page') . '";');
    af_advancedinventory_mark_page_surface($page);
    output_page($page);
    exit;
}

function af_advancedinventory_build_inventory_fragment(int $ownerUid): string
{
    global $mybb, $headerinclude, $templates, $lang, $db;

    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        return '';
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if ($ownerUid <= 0) {
        $ownerUid = $viewerUid;
    }
    if ($ownerUid <= 0 || !af_inv_user_can_view($viewerUid, $ownerUid)) {
        return '';
    }

    $user = $db->fetch_array($db->simple_select('users', 'uid,username,avatar', 'uid=' . $ownerUid, ['limit' => 1]));
    if (!$user) {
        return '';
    }

    $tabs = af_advancedinventory_tabs();
    if (!$tabs) {
        return '';
    }

    $defaultTab = (string)($mybb->settings['af_advancedinventory_default_tab'] ?? '');
    if (!isset($tabs[$defaultTab])) {
        $defaultTab = (string)array_key_first($tabs);
    }

    af_advancedinventory_append_embedded_assets($headerinclude, true);

    $tabLinks = '';
    foreach ($tabs as $code => $title) {
        $active = $code === $defaultTab ? 'is-active' : '';
        $tabLinks .= '<button type="button" class="af-inv-tab ' . $active . '" data-entity="' . htmlspecialchars_uni($code) . '">' . htmlspecialchars_uni($title) . '</button>';
    }

    $firstPanelUrl = af_advancedinventory_url('entity', ['uid' => $ownerUid, 'entity' => $defaultTab, 'sub' => 'all', 'ajax' => 1], false);
    $entityUrlBase = af_advancedinventory_url('entity', ['uid' => $ownerUid], false);
    $firstPanelHtml = af_advinv_render_entity_tab($defaultTab, $ownerUid, 'all', 1, true);
    $wallet = af_advinv_wallet_payload($ownerUid);
    $walletBalances = (array)($wallet['balances'] ?? []);

    $walletCredits = (array)($walletBalances['credits'] ?? []);
    $walletCreditsLabel = htmlspecialchars_uni((string)($walletCredits['label'] ?? 'Credits'));
    $walletCreditsMajor = htmlspecialchars_uni((string)($walletCredits['balance_major'] ?? '0'));
    $walletCreditsSymbol = htmlspecialchars_uni((string)($walletCredits['currency_symbol'] ?? '₡'));

    $walletAbility = (array)($walletBalances['ability_tokens'] ?? []);
    $walletAbilityLabel = htmlspecialchars_uni((string)($walletAbility['label'] ?? 'Ability Tokens'));
    $walletAbilityMajor = htmlspecialchars_uni((string)($walletAbility['balance_major'] ?? '0'));
    $walletAbilitySymbol = htmlspecialchars_uni((string)($walletAbility['currency_symbol'] ?? '♦'));

    eval('$inventory_inner = "' . $templates->get('advancedinventory_inventory_inner') . '";');

    return $inventory_inner;
}

/**
 * Public profile provider for AdvancedProfileUI and other presentation layers.
 *
 * Keeping state classification here prevents consumers from treating a disabled
 * addon or a privacy denial as an empty inventory. The HTML itself still comes
 * from the same fragment builder used by inventory.php.
 *
 * @return array{status:string,html:string}
 */
function af_inventory_render_profile_inventory(int $ownerUid): array
{
    global $mybb;

    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        return ['status' => 'unavailable', 'html' => ''];
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if ($ownerUid <= 0 || !af_inv_user_can_view($viewerUid, $ownerUid)) {
        return ['status' => 'forbidden', 'html' => ''];
    }

    $html = af_advancedinventory_build_inventory_fragment($ownerUid);
    return ['status' => $html === '' ? 'empty' : 'ok', 'html' => $html];
}

function af_advancedinventory_build_abilities_fragment(int $ownerUid): string
{
    global $mybb, $headerinclude, $templates, $db;

    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        return '';
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if ($ownerUid <= 0) {
        $ownerUid = $viewerUid;
    }
    if ($ownerUid <= 0 || !af_inv_user_can_view($viewerUid, $ownerUid)) {
        return '';
    }

    $user = $db->fetch_array($db->simple_select('users', 'uid,username,avatar', 'uid=' . $ownerUid, ['limit' => 1]));
    if (!$user) {
        return '';
    }

    af_advancedinventory_append_embedded_assets($headerinclude, true);

    $firstPanelUrl = af_advancedinventory_url('entity', ['uid' => $ownerUid, 'entity' => 'abilities', 'sub' => 'all', 'ajax' => 1], false);
    $entityUrlBase = af_advancedinventory_url('entity', ['uid' => $ownerUid], false);
    $firstPanelHtml = af_advinv_render_entity_tab('abilities', $ownerUid, 'all', 1, true);

    eval('$abilities_inner = "' . $templates->get('advancedinventory_abilities_inner') . '";');
    return $abilities_inner;
}

function af_advancedinventory_ensure_inventory_storage(): void
{
    af_advinv_maintenance_gate();
    global $db;

    if (!$db->table_exists('af_inventory_items')) {
        return;
    }

    if (!$db->field_exists('inv_id', 'af_inventory_items')) {
        return;
    }

    if (!$db->table_exists('af_shop_inventory_legacy')) {
        $db->write_query("RENAME TABLE " . TABLE_PREFIX . "af_inventory_items TO " . TABLE_PREFIX . "af_shop_inventory_legacy");
    }
}

function af_advancedinventory_upgrade_schema(): void
{
    af_advinv_maintenance_gate();
    global $db;

    af_advinv_debug_log('schema_check_start', ['table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS]);

    if (!$db->table_exists(AF_ADVINV_TABLE_ITEMS)) {
        require_once __DIR__.'/modules/OwnerSchema.php';
        $db->write_query(AF_ADVINV_OwnerSchema::baseStatements(TABLE_PREFIX)['items']);
        af_advinv_debug_log('schema_upgrade_done', ['added_cols' => ['__table_created__'], 'added_keys' => ['uid_entity', 'uid_entity_subtype', 'uid_slot', 'uid_slot_subtype', 'uid_kb']]);
        af_advancedinventory_log_schema_columns();
    } else {
        $columns = af_advancedinventory_fetch_table_columns();
        af_advinv_debug_log('schema_columns', ['table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS, 'cols' => array_values($columns)]);

        $columnSql = [
            'uid' => "ADD COLUMN uid INT UNSIGNED NOT NULL",
            'entity' => "ADD COLUMN entity VARCHAR(32) NOT NULL DEFAULT 'equipment'",
            'slot' => "ADD COLUMN slot VARCHAR(32) NOT NULL DEFAULT 'stash'",
            'subtype' => "ADD COLUMN subtype VARCHAR(32) NOT NULL DEFAULT ''",
            'kb_type' => "ADD COLUMN kb_type VARCHAR(32) NOT NULL DEFAULT ''",
            'kb_key' => "ADD COLUMN kb_key VARCHAR(64) NOT NULL DEFAULT ''",
            'title' => "ADD COLUMN title VARCHAR(255) NOT NULL DEFAULT ''",
            'icon' => "ADD COLUMN icon VARCHAR(255) NOT NULL DEFAULT ''",
            'qty' => "ADD COLUMN qty INT NOT NULL DEFAULT 1",
            'meta_json' => "ADD COLUMN meta_json MEDIUMTEXT NULL",
            'created_at' => "ADD COLUMN created_at INT UNSIGNED NOT NULL DEFAULT 0",
            'updated_at' => "ADD COLUMN updated_at INT UNSIGNED NOT NULL DEFAULT 0",
        ];

        $addedCols = [];
        foreach ($columnSql as $name => $alterSql) {
            if (in_array($name, $columns, true)) {
                continue;
            }
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " " . $alterSql);
            $addedCols[] = $name;
        }

        if (in_array('entity', $columns, true)) {
            $validSql = af_advinv_entities_sql_list();
            $db->write_query("UPDATE " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " SET entity = CASE
                WHEN slot IN ({$validSql}) THEN slot
                ELSE 'equipment'
            END
            WHERE entity = '' OR entity IS NULL OR entity NOT IN ({$validSql})");
        }

        $indexes = [];
        $indexQuery = $db->write_query("SHOW INDEX FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS);
        while ($row = $db->fetch_array($indexQuery)) {
            $indexes[(string)($row['Key_name'] ?? '')] = true;
        }

        $addedKeys = [];
        $indexSql = [
            'uid_entity' => 'ADD KEY uid_entity (uid, entity)',
            'uid_entity_subtype' => 'ADD KEY uid_entity_subtype (uid, entity, subtype)',
            'uid_slot' => 'ADD KEY uid_slot (uid, slot)',
            'uid_slot_subtype' => 'ADD KEY uid_slot_subtype (uid, slot, subtype)',
            'uid_kb' => 'ADD KEY uid_kb (uid, kb_type, kb_key)',
        ];
        foreach ($indexSql as $name => $alterSql) {
            if (isset($indexes[$name])) {
                continue;
            }
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " " . $alterSql);
            $addedKeys[] = $name;
        }

        af_advinv_debug_log('schema_upgrade_done', ['added_cols' => $addedCols, 'added_keys' => $addedKeys]);
        af_advancedinventory_log_schema_columns();
    }

    if (!$db->table_exists('af_advinv_support_slots')) {
        require_once __DIR__.'/modules/OwnerSchema.php';
        $db->write_query(AF_ADVINV_OwnerSchema::baseStatements(TABLE_PREFIX)['support_slots']);
    }

    af_advinv_entities_upgrade_schema();
    af_advinv_entity_filters_upgrade_schema();
    af_advinv_shop_map_upgrade_schema();
}


function af_advinv_customization_filter_definitions(): array
{
    return [
        ['code' => 'packs', 'title_ru' => 'Паки', 'title_en' => 'Packs', 'sortorder' => 10],
        ['code' => 'profile', 'title_ru' => 'Профиль', 'title_en' => 'Profile', 'sortorder' => 20],
        ['code' => 'postbit', 'title_ru' => 'Постбит', 'title_en' => 'Postbit', 'sortorder' => 30],
        ['code' => 'thread', 'title_ru' => 'Тема', 'title_en' => 'Thread', 'sortorder' => 40],
        ['code' => 'sheet', 'title_ru' => 'Лист персонажа', 'title_en' => 'Character sheet', 'sortorder' => 50],
        ['code' => 'achievements', 'title_ru' => 'Ачивки', 'title_en' => 'Achievements', 'sortorder' => 60],
        ['code' => 'application', 'title_ru' => 'Анкеты', 'title_en' => 'Application', 'sortorder' => 70],
        ['code' => 'inventory', 'title_ru' => 'Инвентарь', 'title_en' => 'Inventory', 'sortorder' => 80],
        ['code' => 'other', 'title_ru' => 'Разное', 'title_en' => 'Other', 'sortorder' => 90],
    ];
}

function af_advinv_customization_legacy_subtype_map(): array
{
    return [
        'tread' => 'thread',
        'achivments' => 'achievements',
        'inventore' => 'inventory',
    ];
}

function af_advinv_normalize_customization_subtype(string $subtype): string
{
    $subtype = mb_strtolower(trim($subtype));
    if ($subtype === '') {
        return '';
    }

    $legacyMap = af_advinv_customization_legacy_subtype_map();
    if (isset($legacyMap[$subtype])) {
        return $legacyMap[$subtype];
    }

    $allowed = [];
    foreach (af_advinv_customization_filter_definitions() as $definition) {
        $allowed[(string)$definition['code']] = true;
    }
    if (isset($allowed[$subtype])) {
        return $subtype;
    }

    $rawSubtype = str_replace('__', ':', $subtype);
    if ($rawSubtype === 'apui_theme_pack') {
        return 'packs';
    }

    $directMap = [
        'apui_profile_pack' => 'profile',
        'apui_postbit_pack' => 'postbit',
        'apui_thread_pack' => 'thread',
        'apui_sheet_pack' => 'sheet',
        'apui_application_pack' => 'application',
        'apui_inventory_pack' => 'inventory',
        'apui_achievements_pack' => 'achievements',
    ];
    if (isset($directMap[$rawSubtype])) {
        return $directMap[$rawSubtype];
    }

    if (strpos($rawSubtype, 'apui_fragment_pack:') === 0) {
        $fragmentKey = substr($rawSubtype, strlen('apui_fragment_pack:'));
        if (strpos($fragmentKey, 'profile_') === 0) {
            return 'profile';
        }
        if (strpos($fragmentKey, 'postbit_') === 0) {
            return 'postbit';
        }
        if (strpos($fragmentKey, 'thread_') === 0) {
            return 'thread';
        }
        return 'other';
    }

    return 'other';
}

function af_advinv_normalize_subtype_for_entity(string $entity, string $subtype): string
{
    $subtype = trim($subtype);
    if ($subtype === '' || $subtype === 'all') {
        return $subtype;
    }

    if ($entity === 'customization') {
        return af_advinv_normalize_customization_subtype($subtype);
    }

    return $subtype;
}

function af_advinv_virtual_all_filter_definition(): array
{
    return [
        'code' => 'all',
        'title' => 'Все',
        'title_ru' => 'Все',
        'title_en' => 'All',
        'sortorder' => 0,
        'virtual' => true,
        'match' => [],
    ];
}

function af_advinv_normalize_sheet_mode(string $mode): string
{
    $mode = strtolower(trim($mode));
    if (in_array($mode, ['arpg', 'action_rpg', 'action-rpg'], true)) {
        return 'arpg';
    }
    return $mode === 'dnd' ? 'dnd' : '';
}

function af_advinv_resolve_owner_sheet_mode(int $ownerUid, string $sheetMode = ''): string
{
    global $db;

    $sheetMode = af_advinv_normalize_sheet_mode($sheetMode);
    if ($sheetMode !== '') {
        return $sheetMode;
    }
    if ($ownerUid <= 0 || !defined('AF_CS_SHEETS_TABLE') || !is_object($db) || !$db->table_exists(AF_CS_SHEETS_TABLE)) {
        return 'dnd';
    }

    $sheet = [];
    if (function_exists('af_characterworkflow_resolve_active_application')) {
        $application = af_characterworkflow_resolve_active_application($ownerUid);
        $tid = (int)($application['tid'] ?? 0);
        if ($tid > 0) {
            if (function_exists('af_charactersheets_get_sheet_by_tid')) {
                $sheet = af_charactersheets_get_sheet_by_tid($tid);
            } else {
                $sheet = (array)$db->fetch_array($db->simple_select(AF_CS_SHEETS_TABLE, '*', 'tid=' . $tid, ['limit' => 1]));
            }
        }
    }

    if (!$sheet) {
        $sheet = (array)$db->fetch_array($db->simple_select(
            AF_CS_SHEETS_TABLE,
            '*',
            'uid=' . $ownerUid,
            ['order_by' => 'updated_at', 'order_dir' => 'DESC', 'limit' => 1]
        ));
    }

    if (!$sheet) {
        return 'dnd';
    }
    if (function_exists('af_charactersheets_resolve_sheet_mode')) {
        return af_charactersheets_resolve_sheet_mode($sheet);
    }

    $decode = static function (string $json): array {
        $value = json_decode($json, true);
        return is_array($value) ? $value : [];
    };
    $base = $decode((string)($sheet['base_json'] ?? ''));
    $build = $decode((string)($sheet['build_json'] ?? ''));
    foreach ([
        $base['sheet_mode'] ?? '',
        $base['mechanic'] ?? '',
        $base['mechanic_key'] ?? '',
        $build['sheet_mode'] ?? '',
        $build['mechanic'] ?? '',
    ] as $candidate) {
        $candidate = strtolower(trim((string)$candidate));
        if (in_array($candidate, ['arpg', 'action_rpg', 'action-rpg'], true)) {
            return 'arpg';
        }
        if ($candidate === 'dnd') {
            return 'dnd';
        }
    }

    return 'dnd';
}

function af_advinv_arpg_hidden_inventory_subtypes(string $entity): array
{
    if ($entity === 'equipment') {
        return ['ammo', 'ammunition', 'augmentations', 'augmentation', 'cyberware', 'talent', 'talents', 'arpg_talent'];
    }
    if ($entity === 'abilities') {
        return ['talent', 'talents', 'arpg_talent'];
    }
    return [];
}

function af_advinv_get_ui_subfilters(string $entity, int $ownerUid = 0, string $sheetMode = ''): array
{
    $entity = af_advancedinventory_normalize_entity($entity);
    $filters = [af_advinv_virtual_all_filter_definition()];
    if (in_array($entity, ['equipment', 'abilities'], true)) {
        $sheetMode = af_advinv_normalize_sheet_mode($sheetMode);
        if ($sheetMode === '') {
            $sheetMode = af_advinv_resolve_owner_sheet_mode($ownerUid);
        }
        if ($sheetMode === 'arpg') {
            $hiddenCodes = af_advinv_arpg_hidden_inventory_subtypes($entity);
            $filtersForMode = array_values(array_filter(
                af_advinv_get_entity_filters($entity),
                static fn(array $row): bool => !in_array(strtolower(trim((string)($row['code'] ?? ''))), $hiddenCodes, true)
            ));
            foreach ($filtersForMode as $row) {
                $filters[] = $row;
            }
            return $filters;
        }
    }

    foreach (af_advinv_get_entity_filters($entity) as $row) {
        $filters[] = $row;
    }

    return $filters;
}

/** Explicit display of owned talents uses the installed filter and no equipment controls. */
function af_advinv_talent_view(string $entity,string $subtype): bool
{
    if ($entity!=='abilities' || $subtype!=='talent') return false;
    foreach (af_advinv_get_entity_filters('abilities') as $filter) {
        if (($filter['code']??null)==='talent') return true;
    }
    return false;
}

function af_advinv_resolve_active_subfilter(string $entity, string $subtype, int $ownerUid = 0, string $sheetMode = ''): string
{
    $entity = af_advancedinventory_normalize_entity($entity);
    $normalized = af_advinv_normalize_subtype_for_entity($entity, $subtype);
    if ($normalized === '' || $normalized === 'all') {
        return 'all';
    }

    foreach (af_advinv_get_ui_subfilters($entity, $ownerUid, $sheetMode) as $filter) {
        if ((string)($filter['code'] ?? '') === $normalized) {
            return $normalized;
        }
    }

    return 'all';
}

function af_advinv_customization_migrated_subtype(array $row): string
{
    $meta = af_advinv_decode_meta_json((string)($row['meta_json'] ?? ''));
    $targetKey = '';
    if (is_array($meta['appearance'] ?? null)) {
        $targetKey = (string)($meta['appearance']['target_key'] ?? '');
    }
    $rawSubtype = $targetKey !== '' ? $targetKey : (string)($row['subtype'] ?? '');
    $normalizedSubtype = af_advinv_normalize_customization_subtype($rawSubtype);
    if ($normalizedSubtype === '') {
        $normalizedSubtype = 'other';
    }

    return $normalizedSubtype;
}

function af_advinv_normalize_customization_items_in_db(): void
{
    af_advinv_maintenance_gate();
    global $db;

    if (!$db->table_exists(AF_ADVINV_TABLE_ITEMS)) {
        return;
    }

    $q = $db->simple_select(AF_ADVINV_TABLE_ITEMS, 'id, subtype, meta_json', "entity='customization'");
    while ($row = $db->fetch_array($q)) {
        $itemId = (int)($row['id'] ?? 0);
        if ($itemId <= 0) {
            continue;
        }

        $normalizedSubtype = af_advinv_customization_migrated_subtype($row);
        if ($normalizedSubtype !== (string)($row['subtype'] ?? '')) {
            $db->update_query(AF_ADVINV_TABLE_ITEMS, [
                'subtype' => $db->escape_string(substr($normalizedSubtype, 0, 32)),
                'updated_at' => TIME_NOW,
            ], 'id=' . $itemId);
        }
    }
}

function af_advinv_default_entities(): array
{
    return [
        ['entity' => 'equipment', 'title_ru' => 'Экипировка', 'title_en' => 'Equipment', 'enabled' => 1, 'sortorder' => 10, 'renderer' => 'generic', 'settings_json' => '{}'],
        ['entity' => 'resources', 'title_ru' => 'Ресурсы', 'title_en' => 'Resources', 'enabled' => 1, 'sortorder' => 20, 'renderer' => 'generic', 'settings_json' => '{}'],
        ['entity' => 'pets', 'title_ru' => 'Питомцы', 'title_en' => 'Pets', 'enabled' => 1, 'sortorder' => 30, 'renderer' => 'generic', 'settings_json' => '{}'],
        ['entity' => 'customization', 'title_ru' => 'Кастомизация профиля', 'title_en' => 'Customization', 'enabled' => 1, 'sortorder' => 40, 'renderer' => 'generic', 'settings_json' => '{}'],
        ['entity' => 'abilities', 'title_ru' => 'Способности', 'title_en' => 'Abilities', 'enabled' => 1, 'sortorder' => 50, 'renderer' => 'abilities', 'settings_json' => '{}'],
    ];
}

function af_advinv_default_entity_filters(): array
{
    $filters = [
        ['entity' => 'equipment', 'code' => 'weapon', 'title_ru' => 'Оружие', 'title_en' => 'Weapon', 'sortorder' => 10, 'match_json' => '{"kind":["weapon"],"type":["weapon"],"tags":["weapon"]}'],
        ['entity' => 'equipment', 'code' => 'armor', 'title_ru' => 'Броня', 'title_en' => 'Armor', 'sortorder' => 20, 'match_json' => '{"kind":["armor"],"type":["armor"],"tags":["armor"]}'],
        ['entity' => 'equipment', 'code' => 'ammo', 'title_ru' => 'Боеприпасы', 'title_en' => 'Ammo', 'sortorder' => 30, 'match_json' => '{"kind":["ammo"],"type":["ammo"],"tags":["ammo"]}'],
        ['entity' => 'equipment', 'code' => 'augmentations', 'title_ru' => 'Аугментации', 'title_en' => 'Augmentations', 'sortorder' => 40, 'match_json' => '{"kind":["augmentations","augmentation","cyberware"],"type":["augmentations"],"tags":["augmentations","augmentation","cyberware"]}'],
        ['entity' => 'equipment', 'code' => 'consumable', 'title_ru' => 'Расходники', 'title_en' => 'Consumable', 'sortorder' => 50, 'match_json' => '{"kind":["consumable"],"type":["consumable"],"tags":["consumable"]}'],
        ['entity' => 'resources', 'code' => 'loot', 'title_ru' => 'Добыча', 'title_en' => 'Loot', 'sortorder' => 10, 'match_json' => '{"tags":["loot"],"kind":["loot"],"type":["loot"]}'],
        ['entity' => 'resources', 'code' => 'chests', 'title_ru' => 'Сундуки', 'title_en' => 'Chests', 'sortorder' => 20, 'match_json' => '{"tags":["chest","chests"],"kind":["chest"],"type":["chest"]}'],
        ['entity' => 'resources', 'code' => 'stones', 'title_ru' => 'Камни', 'title_en' => 'Stones', 'sortorder' => 30, 'match_json' => '{"tags":["stone","stones"],"kind":["stone"],"type":["stone"]}'],
        ['entity' => 'pets', 'code' => 'eggs', 'title_ru' => 'Яйца', 'title_en' => 'Eggs', 'sortorder' => 10, 'match_json' => '{"tags":["egg","eggs"],"kind":["egg"],"type":["egg"]}'],
        ['entity' => 'pets', 'code' => 'pets', 'title_ru' => 'Питомцы', 'title_en' => 'Pets', 'sortorder' => 20, 'match_json' => '{"tags":["pet","pets"],"kind":["pet"],"type":["pet"]}'],
        ['entity' => 'abilities', 'code' => 'spell', 'title_ru' => 'Заклинания', 'title_en' => 'Spells', 'sortorder' => 10, 'match_json' => '{"type":["spell"],"tags":["spell"]}'],
        ['entity' => 'abilities', 'code' => 'ritual', 'title_ru' => 'Ритуалы', 'title_en' => 'Rituals', 'sortorder' => 20, 'match_json' => '{"type":["ritual"],"tags":["ritual"]}'],
        ['entity' => 'abilities', 'code' => 'talent', 'title_ru' => 'Таланты', 'title_en' => 'Talents', 'sortorder' => 30, 'match_json' => '{"kb_type":["arpg_talent"]}'],
    ];

    foreach (af_advinv_customization_filter_definitions() as $definition) {
        $filters[] = [
            'entity' => 'customization',
            'code' => (string)$definition['code'],
            'title_ru' => (string)$definition['title_ru'],
            'title_en' => (string)$definition['title_en'],
            'sortorder' => (int)$definition['sortorder'],
            'match_json' => '',
        ];
    }

    return $filters;
}

function af_advinv_entities_upgrade_schema(): void
{
    global $db;

    if (!$db->table_exists(AF_ADVINV_TABLE_ENTITIES)) {
        $db->write_query("CREATE TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES . " (
            entity VARCHAR(32) NOT NULL,
            title_ru VARCHAR(255) NOT NULL DEFAULT '',
            title_en VARCHAR(255) NOT NULL DEFAULT '',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            sortorder INT NOT NULL DEFAULT 0,
            renderer VARCHAR(32) NOT NULL DEFAULT 'generic',
            settings_json MEDIUMTEXT NULL,
            updated_at INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (entity),
            KEY enabled_sort (enabled, sortorder)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
        $columns = [];
        $q = $db->write_query("SHOW COLUMNS FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES);
        while ($row = $db->fetch_array($q)) {
            $name = trim((string)($row['Field'] ?? ''));
            if ($name !== '') {
                $columns[$name] = true;
            }
        }

        $columnSql = [
            'entity' => "ADD COLUMN entity VARCHAR(32) NOT NULL",
            'title_ru' => "ADD COLUMN title_ru VARCHAR(255) NOT NULL DEFAULT ''",
            'title_en' => "ADD COLUMN title_en VARCHAR(255) NOT NULL DEFAULT ''",
            'enabled' => "ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1",
            'sortorder' => "ADD COLUMN sortorder INT NOT NULL DEFAULT 0",
            'renderer' => "ADD COLUMN renderer VARCHAR(32) NOT NULL DEFAULT 'generic'",
            'settings_json' => "ADD COLUMN settings_json MEDIUMTEXT NULL",
            'updated_at' => "ADD COLUMN updated_at INT UNSIGNED NOT NULL DEFAULT 0",
        ];
        foreach ($columnSql as $name => $sql) {
            if (!isset($columns[$name])) {
                $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES . " " . $sql);
            }
        }

        $indexes = [];
        $idxQ = $db->write_query("SHOW INDEX FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES);
        while ($idx = $db->fetch_array($idxQ)) {
            $indexes[(string)($idx['Key_name'] ?? '')] = true;
        }
        if (!isset($indexes['PRIMARY']) && isset($columns['entity'])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES . " ADD PRIMARY KEY (entity)");
        }
        if (!isset($indexes['enabled_sort'])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITIES . " ADD KEY enabled_sort (enabled, sortorder)");
        }
    }

    foreach (af_advinv_default_entities() as $entityRow) {
        $entity = (string)$entityRow['entity'];
        $exists = (int)$db->fetch_field($db->simple_select(AF_ADVINV_TABLE_ENTITIES, 'COUNT(*) AS c', "entity='" . $db->escape_string($entity) . "'", ['limit' => 1]), 'c');
        if ($exists > 0) {
            continue;
        }
        $db->insert_query(AF_ADVINV_TABLE_ENTITIES, [
            'entity' => $db->escape_string($entity),
            'title_ru' => $db->escape_string((string)$entityRow['title_ru']),
            'title_en' => $db->escape_string((string)$entityRow['title_en']),
            'enabled' => (int)$entityRow['enabled'],
            'sortorder' => (int)$entityRow['sortorder'],
            'renderer' => $db->escape_string((string)$entityRow['renderer']),
            'settings_json' => $db->escape_string((string)$entityRow['settings_json']),
            'updated_at' => TIME_NOW,
        ]);
    }
}

function af_advinv_entity_filters_upgrade_schema(): void
{
    global $db;

    if (!$db->table_exists(AF_ADVINV_TABLE_ENTITY_FILTERS)) {
        $db->write_query("CREATE TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS . " (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity VARCHAR(32) NOT NULL,
            code VARCHAR(32) NOT NULL,
            title_ru VARCHAR(255) NOT NULL DEFAULT '',
            title_en VARCHAR(255) NOT NULL DEFAULT '',
            sortorder INT NOT NULL DEFAULT 0,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            match_json MEDIUMTEXT NULL,
            updated_at INT UNSIGNED NOT NULL DEFAULT 0,
            KEY entity_sort (entity, sortorder),
            KEY enabled_sort (entity, enabled, sortorder),
            UNIQUE KEY entity_code (entity, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
        $columns = [];
        $q = $db->write_query("SHOW COLUMNS FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS);
        while ($row = $db->fetch_array($q)) {
            $name = trim((string)($row['Field'] ?? ''));
            if ($name !== '') {
                $columns[$name] = true;
            }
        }

        $columnSql = [
            'id' => "ADD COLUMN id INT UNSIGNED NOT NULL AUTO_INCREMENT",
            'entity' => "ADD COLUMN entity VARCHAR(32) NOT NULL",
            'code' => "ADD COLUMN code VARCHAR(32) NOT NULL",
            'title_ru' => "ADD COLUMN title_ru VARCHAR(255) NOT NULL DEFAULT ''",
            'title_en' => "ADD COLUMN title_en VARCHAR(255) NOT NULL DEFAULT ''",
            'sortorder' => "ADD COLUMN sortorder INT NOT NULL DEFAULT 0",
            'enabled' => "ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1",
            'match_json' => "ADD COLUMN match_json MEDIUMTEXT NULL",
            'updated_at' => "ADD COLUMN updated_at INT UNSIGNED NOT NULL DEFAULT 0",
        ];
        foreach ($columnSql as $name => $sql) {
            if (!isset($columns[$name])) {
                $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS . " " . $sql);
            }
        }

        $indexes = [];
        $idxQ = $db->write_query("SHOW INDEX FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS);
        while ($idx = $db->fetch_array($idxQ)) {
            $indexes[(string)($idx['Key_name'] ?? '')] = true;
        }
        if (!isset($indexes['entity_sort'])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS . " ADD KEY entity_sort (entity, sortorder)");
        }
        if (!isset($indexes['enabled_sort'])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS . " ADD KEY enabled_sort (entity, enabled, sortorder)");
        }
        if (!isset($indexes['entity_code'])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_ENTITY_FILTERS . " ADD UNIQUE KEY entity_code (entity, code)");
        }
    }

    af_advinv_normalize_legacy_customization_filter_codes();

    foreach (af_advinv_default_entity_filters() as $row) {
        $entityRaw = (string)$row['entity'];
        $codeRaw = (string)$row['code'];
        $entity = $db->escape_string($entityRaw);
        $code = $db->escape_string($codeRaw);
        $payload = [
            'title_ru' => $db->escape_string((string)$row['title_ru']),
            'title_en' => $db->escape_string((string)$row['title_en']),
            'sortorder' => (int)$row['sortorder'],
            'enabled' => 1,
            'match_json' => $db->escape_string((string)$row['match_json']),
            'updated_at' => TIME_NOW,
        ];
        $exists = (int)$db->fetch_field($db->simple_select(AF_ADVINV_TABLE_ENTITY_FILTERS, 'COUNT(*) AS c', "entity='{$entity}' AND code='{$code}'", ['limit' => 1]), 'c');
        // Defaults are seeds, not authoritative configuration. Never overwrite
        // an administrator's enabled/title/order/matcher choices on ensure.
        if ($exists > 0) continue;
        $db->insert_query(AF_ADVINV_TABLE_ENTITY_FILTERS, array_merge([
            'entity' => $entity,
            'code' => $code,
        ], $payload));
    }

}

function af_advinv_normalize_legacy_customization_filter_codes(): void
{
    global $db;

    if (!$db->table_exists(AF_ADVINV_TABLE_ENTITY_FILTERS)) {
        return;
    }

    foreach (af_advinv_customization_legacy_subtype_map() as $legacyCode => $canonicalCode) {
        $legacyCodeSql = $db->escape_string($legacyCode);
        $canonicalCodeSql = $db->escape_string($canonicalCode);
        $legacyCount = (int)$db->fetch_field($db->simple_select(AF_ADVINV_TABLE_ENTITY_FILTERS, 'COUNT(*) AS c', "entity='customization' AND code='" . $legacyCodeSql . "'", ['limit' => 1]), 'c');
        if ($legacyCount <= 0) {
            continue;
        }

        $canonicalCount = (int)$db->fetch_field($db->simple_select(AF_ADVINV_TABLE_ENTITY_FILTERS, 'COUNT(*) AS c', "entity='customization' AND code='" . $canonicalCodeSql . "'", ['limit' => 1]), 'c');
        if ($canonicalCount > 0) {
            // Both filters can contain administrator configuration. Leave the
            // collision for owner review; the activation preflight reports it.
            continue;
        }

        $db->update_query(AF_ADVINV_TABLE_ENTITY_FILTERS, [
            'code' => $canonicalCodeSql,
            'updated_at' => TIME_NOW,
        ], "entity='customization' AND code='" . $legacyCodeSql . "'");
    }
}

function af_advinv_shop_map_upgrade_schema(): void
{
    global $db;

    if (!$db->table_exists(AF_ADVINV_TABLE_SHOP_MAP)) {
        $db->write_query("CREATE TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            shop_code VARCHAR(32) NOT NULL,
            shop_cat_id INT UNSIGNED NOT NULL DEFAULT 0,
            inventory_entity VARCHAR(32) NOT NULL,
            default_subtype VARCHAR(32) NULL,
            mode VARCHAR(16) NOT NULL DEFAULT 'mixed',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            sortorder INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at INT UNSIGNED NOT NULL DEFAULT 0,
            KEY shop_cat_enabled (shop_code, shop_cat_id, enabled, sortorder),
            KEY enabled_sort (enabled, sortorder)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return;
    }

    $columns = [];
    $q = $db->write_query("SHOW COLUMNS FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP);
    while ($row = $db->fetch_array($q)) {
        $col = trim((string)($row['Field'] ?? ''));
        if ($col !== '') {
            $columns[$col] = true;
        }
    }

    $columnSql = [
        'shop_code' => "ADD COLUMN shop_code VARCHAR(32) NOT NULL DEFAULT ''",
        'shop_cat_id' => "ADD COLUMN shop_cat_id INT UNSIGNED NOT NULL DEFAULT 0",
        'inventory_entity' => "ADD COLUMN inventory_entity VARCHAR(32) NOT NULL DEFAULT 'resources'",
        'default_subtype' => "ADD COLUMN default_subtype VARCHAR(32) NULL",
        'mode' => "ADD COLUMN mode VARCHAR(16) NOT NULL DEFAULT 'mixed'",
        'enabled' => "ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1",
        'sortorder' => "ADD COLUMN sortorder INT UNSIGNED NOT NULL DEFAULT 0",
        'updated_at' => "ADD COLUMN updated_at INT UNSIGNED NOT NULL DEFAULT 0",
    ];

    foreach ($columnSql as $col => $sql) {
        if (!isset($columns[$col])) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " " . $sql);
        }
    }

    $indexes = [];
    $idxQ = $db->write_query("SHOW INDEX FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP);
    while ($idx = $db->fetch_array($idxQ)) {
        $indexes[(string)($idx['Key_name'] ?? '')] = true;
    }

    if (!isset($indexes['shop_cat_enabled'])) {
        $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " ADD KEY shop_cat_enabled (shop_code, shop_cat_id, enabled, sortorder)");
    }
    if (!isset($indexes['enabled_sort'])) {
        $db->write_query("ALTER TABLE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " ADD KEY enabled_sort (enabled, sortorder)");
    }

    // Legacy migration: map old shop_id/cat_id/entity to new shop_code/shop_cat_id/inventory_entity.
    if (isset($columns['shop_id']) && isset($columns['shop_code']) && $db->table_exists('af_shop')) {
        $db->write_query("UPDATE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " m
            INNER JOIN " . TABLE_PREFIX . "af_shop s ON(s.shop_id=m.shop_id)
            SET m.shop_code=s.code
            WHERE m.shop_code=''");
    }
    if (isset($columns['cat_id']) && isset($columns['shop_cat_id'])) {
        $db->write_query("UPDATE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " SET shop_cat_id=cat_id WHERE shop_cat_id=0");
    }
    if (isset($columns['entity']) && isset($columns['inventory_entity'])) {
        $db->write_query("UPDATE " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . " SET inventory_entity=entity WHERE inventory_entity='' OR inventory_entity='resources'");
    }
}

function af_advinv_shop_map_resolve(string $shopCode, int $shopCatId): array
{
    global $db;

    $shopCode = trim((string)$shopCode);
    if ($shopCode === '' || !$db->table_exists(AF_ADVINV_TABLE_SHOP_MAP)) {
        return [];
    }

    $shopCodeSql = $db->escape_string($shopCode);
    $shopCatId = max(0, (int)$shopCatId);

    $query = $db->query("SELECT id, inventory_entity, default_subtype, shop_cat_id, mode
        FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_SHOP_MAP . "
        WHERE shop_code='{$shopCodeSql}'
          AND enabled=1
          AND (shop_cat_id={$shopCatId} OR shop_cat_id=0)
        ORDER BY sortorder ASC, id ASC");

    while ($row = $db->fetch_array($query)) {
        $entity = af_advancedinventory_normalize_entity((string)($row['inventory_entity'] ?? ''));
        if (!af_advinv_entity_exists($entity)) {
            continue;
        }

        return [
            'id' => (int)$row['id'],
            'entity' => $entity,
            'default_subtype' => trim((string)($row['default_subtype'] ?? '')),
            'cat_id' => (int)($row['shop_cat_id'] ?? 0),
            'mode' => trim((string)($row['mode'] ?? 'mixed')),
        ];
    }

    return [];
}

function af_advancedinventory_fetch_table_columns(): array
{
    global $db;
    $cols = [];
    $q = $db->write_query("SHOW COLUMNS FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS);
    while ($row = $db->fetch_array($q)) {
        $col = trim((string)($row['Field'] ?? ''));
        if ($col !== '') {
            $cols[] = $col;
        }
    }
    return $cols;
}

function af_advancedinventory_log_schema_columns(): void
{
    af_advinv_debug_log('schema_columns', [
        'table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS,
        'cols' => af_advancedinventory_fetch_table_columns(),
    ]);
}

function af_advancedinventory_render_tab(): void
{
    global $mybb, $headerinclude, $templates, $lang;

    if ((int)($mybb->settings['af_advancedinventory_enabled'] ?? 1) !== 1) {
        error((string)($lang->af_advancedinventory_error_disabled ?? 'Inventory is disabled'));
    }

    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    $ownerUid = (int)$mybb->get_input('uid');
    if ($ownerUid <= 0) {
        $ownerUid = $viewerUid;
    }

    if (!af_inv_user_can_view($viewerUid, $ownerUid)) {
        error_no_permission();
    }

    $tabs = af_advancedinventory_tabs();
    $tab = (string)$mybb->get_input('entity');
    if ($tab === '') {
        $tab = (string)$mybb->get_input('tab');
    }
    if (!isset($tabs[$tab])) {
        $tab = (string)array_key_first($tabs);
    }
    if ($tab === '') {
        error_no_permission();
    }

    $requestedMode = af_advinv_normalize_sheet_mode((string)$mybb->get_input('mode'));
    $sheetMode = in_array($tab, ['equipment', 'abilities'], true)
        ? af_advinv_resolve_owner_sheet_mode($ownerUid, $requestedMode)
        : '';
    $requestedSub=(string)$mybb->get_input('sub');
    $sub=af_advinv_talent_view($tab,$requestedSub)?'talent':af_advinv_resolve_active_subfilter($tab,$requestedSub,$ownerUid,$sheetMode);
    $pageNum = max(1, (int)$mybb->get_input('page'));
    $search = trim((string)$mybb->get_input('search'));
    $fragment = (int)$mybb->get_input('ajax') === 1 || (int)$mybb->get_input('fragment') === 1;

    $af_inv_frame_content = af_advinv_render_entity_tab($tab, $ownerUid, $sub, $pageNum, true, $search, $sheetMode);
    if ($fragment) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        echo $af_inv_frame_content;
        exit;
    }

    $af_inv_frame_content=af_advancedinventory_wrap_entity_panel($af_inv_frame_content,$ownerUid,$tab,$sub,$pageNum,$search,$sheetMode);
    af_advancedinventory_append_runtime_assets($headerinclude, true);

    $af_inv_frame_title = htmlspecialchars_uni((string)($tabs[$tab] ?? $tab));
    $tpl = $templates->get('advancedinventory_entity_frame', 1, 0);
    if (trim($tpl) === '') {
        $page = '<!DOCTYPE html><html><head><title>' . $af_inv_frame_title . '</title>' . $headerinclude . '</head><body class="af-inv-iframe-body" data-af-layout="content-only">' . $af_inv_frame_content . '</body></html>';
    } else {
        eval('$page = "' . $tpl . '";');
    }

    output_page($page);
    exit;
}

function af_advancedinventory_render_inventories(): void
{
    global $db, $mybb, $headerinclude, $header, $footer;
    if (!af_advancedinventory_user_can_manage()) {
        error_no_permission();
    }
    $page = max(1, (int)$mybb->get_input('page'));
    $perPage = 20;
    $username = trim((string)$mybb->get_input('username'));
    $entity = trim((string)$mybb->get_input('entity'));
    if ($entity === '') {
        $entity = trim((string)$mybb->get_input('slot'));
    }
    $state = trim((string)$mybb->get_input('state'));
    $where = ['u.uid>0'];
    if ($username !== '') {
        $like = $db->escape_string_like($username);
        $where[] = "u.username LIKE '%{$like}%'";
    }
    if ($entity !== '') {
        $where[] = "EXISTS(SELECT 1 FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " i2 WHERE i2.uid=u.uid AND i2.entity='" . $db->escape_string(af_advancedinventory_normalize_entity($entity)) . "')";
    }
    if ($state === 'empty') {
        $where[] = 'COALESCE(inv.total_rows,0)=0';
    } elseif ($state === 'nonempty') {
        $where[] = 'COALESCE(inv.total_rows,0)>0';
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)$db->fetch_field($db->query("SELECT COUNT(*) AS c FROM " . TABLE_PREFIX . "users u LEFT JOIN (SELECT uid, COUNT(*) total_rows, COALESCE(SUM(qty),0) total_qty, MAX(updated_at) updated_at FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " GROUP BY uid) inv ON(inv.uid=u.uid) WHERE {$whereSql}"), 'c');
    $offset = ($page - 1) * $perPage;
    $q = $db->query("SELECT u.uid,u.username,COALESCE(inv.total_rows,0) total_rows,COALESCE(inv.total_qty,0) total_qty,COALESCE(inv.updated_at,0) updated_at FROM " . TABLE_PREFIX . "users u LEFT JOIN (SELECT uid, COUNT(*) total_rows, COALESCE(SUM(qty),0) total_qty, MAX(updated_at) updated_at FROM " . TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS . " GROUP BY uid) inv ON(inv.uid=u.uid) WHERE {$whereSql} ORDER BY inv.updated_at DESC, u.username ASC LIMIT {$offset},{$perPage}");
    $rows = '';
    while ($row = $db->fetch_array($q)) {
        $invUrl = af_advancedinventory_url('inventory', ['uid' => (int)$row['uid']], true);
        $rows .= '<tr><td>' . htmlspecialchars_uni((string)$row['username']) . '</td><td><a href="' . $invUrl . '">Открыть инвентарь</a></td><td>' . (int)$row['total_rows'] . '</td><td>' . (int)$row['total_qty'] . '</td><td>' . ((int)$row['updated_at'] > 0 ? my_date('relative', (int)$row['updated_at']) : '-') . '</td></tr>';
    }
    $pages = max(1, (int)ceil($total / $perPage));
    $pager = '';
    for ($i = 1; $i <= $pages; $i++) {
        $url = 'inventories.php?page=' . $i . '&username=' . rawurlencode($username) . '&entity=' . rawurlencode($entity) . '&state=' . rawurlencode($state);
        $pager .= '<a class="af-page' . ($i === $page ? ' is-active' : '') . '" href="' . htmlspecialchars_uni($url) . '">' . $i . '</a> ';
    }
    af_advancedinventory_append_runtime_assets($headerinclude, false);
    $entityOptions = '<option value="">Все entity</option>';
    foreach (af_advancedinventory_tabs(false) as $entitySlug => $entityTitle) {
        $selected = $entity === $entitySlug ? ' selected' : '';
        $entityOptions .= '<option value="' . htmlspecialchars_uni($entitySlug) . '"' . $selected . '>' . htmlspecialchars_uni($entitySlug) . '</option>';
    }
    $html = '<!DOCTYPE html><html><head><title>Инвентари пользователей</title>' . $headerinclude . '</head><body>' . $header;
    $html .= '<div class="pun atf-page-shell"><div class="af-box"><h1>Все инвентари пользователей</h1><form method="get" action="inventories.php"><input type="text" name="username" placeholder="username" value="' . htmlspecialchars_uni($username) . '"> <select name="entity">' . $entityOptions . '</select> <select name="state"><option value="">Все</option><option value="empty"' . ($state === 'empty' ? ' selected' : '') . '>Пустые</option><option value="nonempty"' . ($state === 'nonempty' ? ' selected' : '') . '>Непустые</option></select> <button type="submit">Фильтр</button></form>';
    $html .= '<table class="tborder"><thead><tr><th>User</th><th>Инвентарь</th><th>Rows</th><th>Sum qty</th><th>Updated</th></tr></thead><tbody>' . $rows . '</tbody></table><div>' . $pager . '</div></div>';
    $html .= '</div>' . $footer . '</body></html>';
    output_page($html);
    exit;
}

function af_advancedinventory_require_post(): void
{
    global $mybb;

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'POST') {
        af_advancedinventory_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
    }

    $postKey = trim((string)$mybb->get_input('my_post_key'));
    if ($postKey === '') {
        $postKey = trim((string)$mybb->get_input('post_key'));
    }

    if ($postKey === '' || !verify_post_check($postKey, true)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'invalid_post_key'], 403);
    }
}

function af_advancedinventory_api_equip(): void
{
    global $mybb;
    af_advancedinventory_require_post();
    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $result = af_advinv_writer_http(fn()=>af_advinv_writer()->equip(
        $ownerUid, (int)$mybb->get_input('item_id'), trim((string)$mybb->get_input('equip_slot')),
        (int)$mybb->get_input('replace_item_id')
    ));
    af_advancedinventory_json($result, $result['ok'] ? 200 : 409);
}

function af_advancedinventory_api_unequip(): void
{
    global $mybb, $db;
    af_advancedinventory_require_post();
    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $slot = trim((string)$mybb->get_input('equip_slot'));
    $itemId = (int)$mybb->get_input('item_id');
    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer_http(fn()=>af_advinv_writer()->unbind($ownerUid,$slot,$itemId,false));
        af_advancedinventory_json(['ok'=>true]);
    }
    af_advinv_unbind_legacy_slot($ownerUid,$slot,$itemId,false);
    af_advancedinventory_json(['ok' => true]);
}


function af_advinv_clear_legacy_active_appearance(int $uid, string $targetKey): void
{
    if (function_exists('af_aa_clear_legacy_user_activity')) {
        af_aa_clear_legacy_user_activity($uid, af_advancedinventory_normalize_appearance_target($targetKey));
    }
}

function af_advancedinventory_api_appearance_apply(): void
{
    global $mybb;

    af_advancedinventory_require_post();

    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403);
    }

    if (!af_is_addon_enabled('advancedappearance') || !function_exists('af_aa_upsert_user_assignment')
        || !function_exists('af_aa_inventory_assignment_storage_ready') || !af_aa_inventory_assignment_storage_ready()) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_unavailable'], 409);
    }

    $itemId = (int)$mybb->get_input('item_id');
    if ($itemId <= 0) {
        $itemId = (int)$mybb->get_input('inv_id');
    }

    $item = af_inv_get_item_for_owner($ownerUid, $itemId);
    if (!$item) {
        af_advancedinventory_json(['ok' => false, 'error' => 'item_not_found'], 404);
    }

    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    if (empty($appearanceInfo['is_visual_item'])) {
        af_advancedinventory_json(['ok' => false, 'error' => 'item_not_appearance'], 422);
    }

    $targetKey = af_advancedinventory_normalize_appearance_target((string)($appearanceInfo['target_key'] ?? ''));
    $presetId = (int)($appearanceInfo['preset_id'] ?? 0);

    if ($targetKey === '') {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_target_missing'], 422);
    }

    if ($presetId <= 0) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_preset_missing'], 422);
    }

    // Жёсткая защита: через inventory разрешаем только user-scoped назначения.
    if (!function_exists('af_aa_is_user_assignable_target') || !af_aa_is_user_assignable_target($targetKey)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_target_not_user_assignable'], 422);
    }

    try {
        af_aa_assert_legacy_user_activity_unambiguous($ownerUid, [$targetKey]);
    } catch (RuntimeException) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_legacy_review_required'], 409);
    }
    af_aa_upsert_user_assignment($ownerUid, $targetKey, $presetId);

    af_advinv_clear_legacy_active_appearance($ownerUid, $targetKey);

    $activeState = af_advinv_active_appearance_map($ownerUid);
    af_advancedinventory_json([
        'ok' => true,
        'target_key' => $targetKey,
        'item_id' => (int)$item['id'],
        'preset_id' => $presetId,
        'active_customization' => (array)($activeState[$targetKey] ?? []),
        'item' => af_advinv_build_appearance_response_item($item, $activeState),
    ]);
}

function af_advancedinventory_api_appearance_unapply(): void
{
    global $mybb;

    af_advancedinventory_require_post();

    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403);
    }

    if (!af_is_addon_enabled('advancedappearance') || !function_exists('af_aa_delete_user_assignment')
        || !function_exists('af_aa_inventory_assignment_storage_ready') || !af_aa_inventory_assignment_storage_ready()) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_unavailable'], 409);
    }

    $targetKey = af_advancedinventory_normalize_appearance_target((string)$mybb->get_input('target_key'));
    if ($targetKey === '') {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_target_missing'], 422);
    }

    try {
        af_aa_assert_legacy_user_activity_unambiguous($ownerUid, [$targetKey]);
    } catch (RuntimeException) {
        af_advancedinventory_json(['ok' => false, 'error' => 'appearance_legacy_review_required'], 409);
    }
    af_aa_delete_user_assignment($ownerUid, $targetKey);
    af_advinv_clear_legacy_active_appearance($ownerUid, $targetKey);

    $activeState = af_advinv_active_appearance_map($ownerUid);
    af_advancedinventory_json([
        'ok' => true,
        'target_key' => $targetKey,
        'active_customization' => (array)($activeState[$targetKey] ?? []),
    ]);
}

function af_advancedinventory_api_support_slots_state(): void
{
    global $mybb;
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    $ownerUid = (int)$mybb->get_input('uid');
    if ($ownerUid <= 0) { $ownerUid = $viewerUid; }
    if (!af_inv_user_can_view($viewerUid, $ownerUid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }

    $slotConfigs = af_inv_support_slots();
    $bindings = af_inv_support_bindings($ownerUid);
    $itemsById = [];
    foreach (af_inv_get_items($ownerUid, ['entity' => 'equipment', 'page' => 1, 'per_page' => 500])['items'] ?? [] as $item) {
        $itemsById[(int)($item['id'] ?? 0)] = $item;
    }

    $slots = [];
    foreach ($slotConfigs as $slotCode => $config) {
        $binding = (array)($bindings[$slotCode] ?? []);
        $item = [];
        if ($binding) {
            $item = (array)($itemsById[(int)($binding['item_id'] ?? 0)] ?? af_inv_get_item_for_owner($ownerUid, (int)($binding['item_id'] ?? 0)));
        }
        if ($item && !af_inv_is_consumable_item($item)) {
            $item = [];
        }
        $slots[] = [
            'slot_code' => $slotCode,
            'title' => (string)($config['title'] ?? $slotCode),
            'legacy_slot' => (string)($config['legacy_slot'] ?? ''),
            'sortorder' => (int)($config['sortorder'] ?? 0),
            'item_id' => (int)($binding['item_id'] ?? 0),
            'item_title' => (string)($item['title'] ?? $item['appearance_title'] ?? ''),
            'qty_bound' => (int)($item['qty'] ?? 0),
            'is_empty' => empty($binding),
        ];
    }

    af_advancedinventory_json(['ok' => true, 'slots' => $slots]);
}

function af_advancedinventory_api_bind_support_slot(): void
{
    global $mybb, $db;
    af_advancedinventory_require_post();
    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $item = af_inv_get_item_for_owner($ownerUid, (int)$mybb->get_input('item_id'));
    if (!$item) { af_advancedinventory_json(['ok' => false, 'error' => 'item_not_found'], 404); }
    if (!af_inv_is_consumable_item($item)) { af_advancedinventory_json(['ok' => false, 'error' => 'item_not_consumable'], 422); }
    $slotCode = af_inv_map_legacy_support_slot((string)$mybb->get_input('slot_code'));
    $slotConfigs = af_inv_support_slots();
    if ($slotCode === '' || !isset($slotConfigs[$slotCode])) { af_advancedinventory_json(['ok' => false, 'error' => 'slot_invalid'], 422); }
    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer_http(fn()=>af_advinv_writer()->bind($ownerUid,(int)$item['id'],$slotCode,true));
        af_advancedinventory_json(['ok'=>true,'slot_code'=>$slotCode]);
    }
    af_advinv_bind_legacy_support_slot($ownerUid, (int)$item['id'], $slotCode, (int)($slotConfigs[$slotCode]['sortorder'] ?? 0));
    af_advancedinventory_json(['ok' => true, 'slot_code' => $slotCode]);
}

/** Owner storage for installations without the reservations schema. Callers authorize the actor. */
function af_advinv_bind_legacy_support_slot(int $ownerUid, int $itemId, string $slotCode, int $sortOrder): void
{
    if (af_advinv_reservation_writers_enabled()) throw new RuntimeException('INV_SCHEMA_REQUIRES_WRITER');
    global $db;
    $db->delete_query('af_advinv_support_slots', 'uid=' . $ownerUid . ' AND item_id=' . $itemId);
    $exists = (int)$db->fetch_field($db->simple_select('af_advinv_support_slots', 'COUNT(*) c', "uid={$ownerUid} AND slot_code='" . $db->escape_string($slotCode) . "'"), 'c');
    $row = ['item_id' => $itemId, 'sortorder' => $sortOrder, 'updated_at' => TIME_NOW];
    if ($exists > 0) {
        $db->update_query('af_advinv_support_slots', $row, "uid={$ownerUid} AND slot_code='" . $db->escape_string($slotCode) . "'");
    } else {
        $row['uid'] = $ownerUid; $row['slot_code'] = $db->escape_string($slotCode); $row['created_at'] = TIME_NOW;
        $db->insert_query('af_advinv_support_slots', $row);
    }
}

function af_advinv_unbind_legacy_slot(int $ownerUid, string $slot, int $itemId, bool $support): void
{
    if (af_advinv_reservation_writers_enabled()) throw new RuntimeException('INV_SCHEMA_REQUIRES_WRITER');
    global $db;
    $table = $support ? 'af_advinv_support_slots' : 'af_advinv_equipped';
    $column = $support ? 'slot_code' : 'equip_slot';
    $where = "uid={$ownerUid} AND ";
    if ($slot === '') {
        $where .= "item_id={$itemId}";
    } else {
        $where .= $column . "='" . $db->escape_string($slot) . "'";
        if (!$support && $itemId > 0) {
            $where .= " AND item_id={$itemId}";
        }
    }
    $db->delete_query($table, $where);
}

function af_advancedinventory_api_unbind_support_slot(): void
{
    global $mybb, $db;
    af_advancedinventory_require_post();
    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $slotCode = af_inv_map_legacy_support_slot((string)$mybb->get_input('slot_code'));
    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer_http(fn()=>af_advinv_writer()->unbind($ownerUid,$slotCode,(int)$mybb->get_input('item_id'),true));
        af_advancedinventory_json(['ok'=>true]);
    }
    af_advinv_unbind_legacy_slot($ownerUid,$slotCode,(int)$mybb->get_input('item_id'),true);
    af_advancedinventory_json(['ok' => true]);
}

function af_advancedinventory_api_update(): void
{
    global $mybb, $db;
    af_advancedinventory_require_post();
    if (!af_advancedinventory_user_can_manage()) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $uid = (int)$mybb->get_input('uid');
    $itemId = (int)$mybb->get_input('item_id');
    $qty = max(1, (int)$mybb->get_input('qty'));
    $rawEntity = trim((string)$mybb->get_input('entity'));
    $entity = af_advancedinventory_normalize_entity($rawEntity);
    $slot = trim((string)$mybb->get_input('slot'));
    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer_http(fn()=>af_advinv_writer()->update($uid,$itemId,$qty,$rawEntity!==''?$entity:'',$slot));
        af_advancedinventory_json(['ok'=>true]);
    }
    require_once __DIR__.'/modules/TalentRanks.php';
    af_advinv_writer_http(fn()=>af_advinv_assert_talent_mutation($uid,af_inv_get_item_for_owner($uid,$itemId) ?: []));
    $item = af_inv_get_item_for_owner($uid,$itemId);
    if (($item['subtype'] ?? null) === 'implant') {
        af_advancedinventory_json(['ok'=>false,'error'=>'INV_IMPLANT_OWNER_REQUIRED'],409);
    }
    $row = ['qty' => $qty, 'updated_at' => TIME_NOW];
    if ($rawEntity !== '') {
        $row['entity'] = $db->escape_string($entity);
    }
    if ($slot !== '') { $row['slot'] = $db->escape_string(substr($slot, 0, 32)); }
    $db->update_query(AF_ADVINV_TABLE_ITEMS, $row, 'id=' . $itemId . ' AND uid=' . $uid);
    af_advancedinventory_json(['ok' => true]);
}

function af_advancedinventory_api_delete(): void
{
    global $mybb;
    af_advancedinventory_require_post();
    $uid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $uid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }
    $itemId = (int)$mybb->get_input('item_id');
    if ($itemId <= 0) { af_advancedinventory_json(['ok' => false, 'error' => 'item_id_invalid'], 422); }
    $item = af_inv_get_item_for_owner($uid, $itemId);
    if (!$item) { af_advancedinventory_json(['ok' => false, 'error' => 'item_not_found'], 404); }
    af_advinv_writer_http(fn()=>af_advinv_delete_owner_item_slot($uid, $item));
    af_advancedinventory_json(['ok' => true, 'deleted_ids' => [$itemId]]);
}

function af_advancedinventory_api_bulk_delete(): void
{
    global $mybb, $db;

    af_advancedinventory_require_post();

    $uid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $uid)) { af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403); }

    $rawIds = (array)($mybb->input['item_ids'] ?? []);
    if (!$rawIds) {
        $singleId = trim((string)$mybb->get_input('item_ids'));
        if ($singleId !== '') {
            $rawIds = explode(',', $singleId);
        }
    }

    $itemIds = [];
    foreach ($rawIds as $rawId) {
        $id = (int)$rawId;
        if ($id > 0) {
            $itemIds[$id] = $id;
        }
    }
    $itemIds = array_values($itemIds);
    if (!$itemIds) {
        af_advancedinventory_json(['ok' => false, 'error' => 'item_ids_empty'], 422);
    }

    $idsSql = implode(',', array_map('intval', $itemIds));
    $q = $db->simple_select(AF_ADVINV_TABLE_ITEMS, '*', 'uid=' . $uid . ' AND id IN(' . $idsSql . ')');
    $items = [];
    while ($row = $db->fetch_array($q)) {
        $items[] = $row;
    }

    $foundIds = [];
    foreach ($items as $row) {
        $id = (int)($row['id'] ?? 0);
        if ($id > 0) {
            $foundIds[$id] = $id;
        }
    }
    $foundIds = array_values($foundIds);
    if (!$foundIds) {
        af_advancedinventory_json(['ok' => false, 'error' => 'items_not_found'], 404);
    }

    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer_http(fn()=>af_advinv_writer()->delete($uid,$foundIds));
    } else {
        foreach ($items as $item) af_advinv_delete_owner_item_slot($uid,$item);
    }

    $missingIds = array_values(array_diff($itemIds, $foundIds));

    af_advancedinventory_json([
        'ok' => true,
        'deleted_count' => count($foundIds),
        'deleted_ids' => $foundIds,
        'missing_ids' => $missingIds,
    ]);
}

function af_advinv_delete_owner_item_slot(int $ownerUid, array $item): void
{
    global $db;

    $ownerUid = (int)$ownerUid;
    $itemId = (int)($item['id'] ?? 0);
    if ($ownerUid <= 0 || $itemId <= 0) {
        return;
    }

    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_writer()->delete($ownerUid,[$itemId]);
        return;
    }
    if (($item['kb_type'] ?? null) === 'arpg_talent') {
        require_once __DIR__.'/modules/TalentRanks.php';
        af_advinv_assert_talent_mutation($ownerUid,$item);
    }
    if (($item['subtype'] ?? '') === 'implant') {
        require_once __DIR__.'/modules/Implants.php';
        af_advinv_assert_implant_detached($itemId);
    }
    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    if (!empty($appearanceInfo['is_visual_item'])) {
        $targetKey = af_advancedinventory_normalize_appearance_target((string)($appearanceInfo['target_key'] ?? ''));
        $presetId = (int)($appearanceInfo['preset_id'] ?? 0);
        $activeAppearanceMap = af_advinv_active_appearance_map($ownerUid);
        $activeTarget = $targetKey !== '' ? (array)($activeAppearanceMap[$targetKey] ?? []) : [];
        $matchesActive = ($targetKey !== '' && (((int)($activeTarget['preset_id'] ?? 0) > 0 && (int)($activeTarget['preset_id'] ?? 0) === $presetId) || ((int)($activeTarget['item_id'] ?? 0) === $itemId)));
        if ($matchesActive) {
            if (!af_is_addon_enabled('advancedappearance') || !function_exists('af_aa_delete_user_assignment')
                || !function_exists('af_aa_inventory_assignment_storage_ready') || !af_aa_inventory_assignment_storage_ready()) {
                throw new RuntimeException('INV_APPEARANCE_UNAVAILABLE');
            }
            af_aa_delete_user_assignment($ownerUid, $targetKey);
            af_advinv_clear_legacy_active_appearance($ownerUid, $targetKey);
        }
    }

    $db->delete_query('af_advinv_support_slots', 'uid=' . $ownerUid . ' AND item_id=' . $itemId);
    $db->delete_query('af_advinv_equipped', 'uid=' . $ownerUid . ' AND item_id=' . $itemId);
    $db->delete_query(AF_ADVINV_TABLE_ITEMS, 'id=' . $itemId . ' AND uid=' . $ownerUid);
}


function af_advinv_require_shop_runtime(): void
{
    if (function_exists('af_shop_get_balance') && function_exists('af_shop_add_balance') && function_exists('af_advancedshop_currency_symbol')) {
        return;
    }

    $shopBootstrap = AF_ADDONS . 'advancedshop/advancedshop.php';
    if (is_file($shopBootstrap)) {
        require_once $shopBootstrap;
    }
}

function af_advinv_wallet_payload(int $uid): array
{
    global $mybb;

    af_advinv_require_shop_runtime();

    $currency = trim((string)($mybb->settings['af_advancedshop_currency_slug'] ?? 'credits'));
    if ($currency === '') {
        $currency = 'credits';
    }
    if (function_exists('af_advancedshop_normalize_currency_slug')) {
        $currency = af_advancedshop_normalize_currency_slug($currency);
    }

    $currencies = ['credits', 'ability_tokens'];
    if (function_exists('af_advancedshop_supported_currencies')) {
        $currencies = array_keys((array)af_advancedshop_supported_currencies());
    }
    if (!in_array('credits', $currencies, true)) {
        array_unshift($currencies, 'credits');
    }
    if (!in_array('ability_tokens', $currencies, true)) {
        $currencies[] = 'ability_tokens';
    }

    $balances = [];
    foreach ($currencies as $currencySlug) {
        $slug = function_exists('af_advancedshop_normalize_currency_slug')
            ? af_advancedshop_normalize_currency_slug((string)$currencySlug)
            : trim((string)$currencySlug);
        if ($slug === '') {
            continue;
        }
        $balanceMinor = function_exists('af_shop_get_balance') ? (int)af_shop_get_balance($uid, $slug) : 0;
        $balanceMajor = function_exists('af_advancedshop_money_format')
            ? af_advancedshop_money_format($balanceMinor)
            : number_format($balanceMinor / 100, 2, '.', '');
        $balances[$slug] = [
            'currency' => $slug,
            'label' => function_exists('af_advancedshop_currency_label') ? af_advancedshop_currency_label($slug) : ucfirst(str_replace('_', ' ', $slug)),
            'currency_symbol' => function_exists('af_advancedshop_currency_symbol') ? af_advancedshop_currency_symbol($slug) : $slug,
            'balance_minor' => $balanceMinor,
            'balance_major' => $balanceMajor,
        ];
    }

    $primary = (array)($balances[$currency] ?? []);
    if (!$primary && $balances) {
        $primary = (array)reset($balances);
    }

    return [
        'uid' => $uid,
        'currency' => (string)($primary['currency'] ?? $currency),
        'currency_symbol' => (string)($primary['currency_symbol'] ?? $currency),
        'balance_minor' => (int)($primary['balance_minor'] ?? 0),
        'balance_major' => (string)($primary['balance_major'] ?? '0'),
        'balances' => $balances,
    ];
}

function af_advinv_item_shop_price_minor(array $item): int
{
    global $db;

    $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
    $priceMinor = max(0, (int)($meta['shop']['price_each'] ?? 0));
    if ($priceMinor > 0) {
        return $priceMinor;
    }

    af_advinv_require_shop_runtime();

    if (!$db->table_exists('af_shop_slots')) {
        return 0;
    }

    $kbType = trim((string)($item['kb_type'] ?? ''));
    $kbKey = trim((string)($item['kb_key'] ?? ''));
    $itemId = (int)($item['id'] ?? 0);

    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    $sourceType = trim((string)($appearanceInfo['source_type'] ?? ($item['source_type'] ?? 'kb')));
    if ($sourceType === 'appearance' || !empty($appearanceInfo['is_visual_item'])) {
        $presetId = (int)($appearanceInfo['preset_id'] ?? 0);
        if ($presetId <= 0 && strpos($kbKey, 'appearance:') === 0) {
            $presetId = (int)substr($kbKey, strlen('appearance:'));
        }
        if ($presetId > 0) {
            $query = $db->query("SELECT price FROM " . TABLE_PREFIX . "af_shop_slots WHERE source_type='appearance' AND source_ref_id=" . $presetId . " AND enabled=1 ORDER BY price ASC, slot_id ASC LIMIT 1");
            $row = $db->fetch_array($query);
            return max(0, (int)($row['price'] ?? 0));
        }
        return 0;
    }

    $where = [];
    $kbId = (int)($item['kb_id'] ?? 0);
    if ($kbId > 0) {
        $where[] = 'kb_id=' . $kbId;
    }
    if ($kbType !== '' && $kbKey !== '') {
        $where[] = "(kb_type='" . $db->escape_string($kbType) . "' AND kb_key='" . $db->escape_string($kbKey) . "')";
    }
    if (!$where) {
        return 0;
    }

    $query = $db->query("SELECT price FROM " . TABLE_PREFIX . "af_shop_slots WHERE enabled=1 AND (" . implode(' OR ', $where) . ") ORDER BY price ASC, slot_id ASC LIMIT 1");
    $row = $db->fetch_array($query);
    return max(0, (int)($row['price'] ?? 0));
}

function af_advinv_item_sale_profile(array $item, ?int $qtyOverride = null): array
{
    global $mybb;

    af_advinv_require_shop_runtime();

    $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
    $currency = trim((string)($meta['shop']['currency'] ?? ($mybb->settings['af_advancedshop_currency_slug'] ?? 'credits')));
    if ($currency === '') {
        $currency = 'credits';
    }

    $unitPriceMinor = af_advinv_item_shop_price_minor($item);
    $itemQty = max(1, (int)($item['qty'] ?? 1));
    $saleQty = $qtyOverride === null ? $itemQty : max(1, min($itemQty, (int)$qtyOverride));
    $sellUnitMinor = (int)floor($unitPriceMinor * 0.8);
    $sellTotalMinor = $sellUnitMinor * $saleQty;

    $format = function ($minor) {
        return function_exists('af_advancedshop_money_format')
            ? af_advancedshop_money_format((int)$minor)
            : number_format(((int)$minor) / 100, 2, '.', '');
    };

    return [
        'currency' => $currency,
        'currency_symbol' => function_exists('af_advancedshop_currency_symbol') ? af_advancedshop_currency_symbol($currency) : $currency,
        'item_qty' => $itemQty,
        'qty' => $saleQty,
        'price_each_minor' => $unitPriceMinor,
        'price_each_major' => $format($unitPriceMinor),
        'price_total_minor' => $unitPriceMinor * $saleQty,
        'price_total_major' => $format($unitPriceMinor * $saleQty),
        'sell_each_minor' => $sellUnitMinor,
        'sell_each_major' => $format($sellUnitMinor),
        'sell_total_minor' => $sellTotalMinor,
        'sell_total_major' => $format($sellTotalMinor),
        'can_sell' => $sellUnitMinor > 0,
    ];
}

function af_advancedinventory_api_sell(): void
{
    global $mybb, $db;

    af_advancedinventory_require_post();

    $ownerUid = (int)$mybb->get_input('uid');
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    if (!af_inv_can_manage_owner($viewerUid, $ownerUid)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403);
    }

    $itemId = (int)$mybb->get_input('item_id');
    $item = af_inv_get_item_for_owner($ownerUid, $itemId);
    if (!$item) {
        af_advancedinventory_json(['ok' => false, 'error' => 'item_not_found'], 404);
    }

    $itemQty = max(1, (int)($item['qty'] ?? 1));
    $sellQtyRaw = isset($mybb->input['qty']) ? trim((string)$mybb->input['qty']) : '';
    $sellQty = $sellQtyRaw === '' ? 1 : (int)$mybb->get_input('qty');
    if ($sellQty < 1) {
        af_advancedinventory_json(['ok' => false, 'error' => 'invalid_qty'], 422);
    }
    if ($sellQty > $itemQty) {
        af_advancedinventory_json(['ok' => false, 'error' => 'qty_exceeds_item'], 422);
    }

    if (af_advinv_reservation_writers_enabled()) {
        af_advinv_require_shop_runtime();
        af_advancedshop_require_balance_runtime();
        $result=af_advinv_writer_http(fn()=>af_advinv_writer()->sell($ownerUid,$itemId,$sellQty));
        $result['wallet']=af_advinv_wallet_payload($ownerUid);
        af_advancedinventory_json($result);
    }

    require_once __DIR__.'/modules/TalentRanks.php';
    af_advinv_writer_http(fn()=>af_advinv_assert_talent_mutation($ownerUid,$item));
    if (($item['subtype'] ?? null) === 'implant') {
        af_advancedinventory_json(['ok'=>false,'error'=>'INV_IMPLANT_OWNER_REQUIRED'],409);
    }
    $sale = af_advinv_item_sale_profile($item, $sellQty);
    if (empty($sale['can_sell'])) {
        af_advancedinventory_json(['ok' => false, 'error' => 'sell_price_unavailable'], 422);
    }

    $sellMinor = max(0, (int)($sale['sell_total_minor'] ?? 0));
    if ($sellMinor <= 0) {
        af_advancedinventory_json(['ok' => false, 'error' => 'sell_price_invalid'], 422);
    }

    $equipped = af_inv_get_equipped($ownerUid);
    $equippedSlot = af_inv_find_equipped_slot_by_item($equipped, $itemId);
    if ($equippedSlot !== '' && $sellQty < $itemQty) {
        $slotCandidates = af_inv_candidate_slots_for_item($item);
        $isConsumableSlot = strpos($equippedSlot, 'support_') === 0 || strpos($equippedSlot, 'consumable_') === 0;
        $isConsumableItem = af_inv_is_consumable_item($item);
        if (!$isConsumableSlot || !$isConsumableItem) {
            af_advancedinventory_json(['ok' => false, 'error' => 'equipped_partial_sale_forbidden'], 422);
        }
    }

    $itemQtyLeft = max(0, $itemQty - $sellQty);

    $db->write_query('START TRANSACTION');
    try {
        if ($itemQtyLeft > 0) {
            $db->update_query(AF_ADVINV_TABLE_ITEMS, ['qty' => $itemQtyLeft, 'updated_at' => TIME_NOW], 'id=' . $itemId . ' AND uid=' . $ownerUid);
        } else {
            af_advinv_delete_owner_item_slot($ownerUid, $item);
        }

        if (function_exists('af_shop_add_balance')) {
            af_shop_add_balance($ownerUid, (string)$sale['currency'], $sellMinor, 'inventory_sell', [
                'item_id' => $itemId,
                'kb_key' => (string)($item['kb_key'] ?? ''),
                'title' => (string)($item['appearance_title'] ?? ($item['title'] ?? '')),
                'qty' => $sellQty,
                'source' => 'advancedinventory',
            ]);
        }

        $db->write_query('COMMIT');
    } catch (Throwable $e) {
        $db->write_query('ROLLBACK');
        af_advancedinventory_json(['ok' => false, 'error' => $e->getMessage()], 500);
    }

    $wallet = af_advinv_wallet_payload($ownerUid);
    af_advancedinventory_json([
        'ok' => true,
        'sold_qty' => $sellQty,
        'sold_minor' => $sellMinor,
        'sold_major' => (string)($sale['sell_total_major'] ?? '0'),
        'item_qty_left' => $itemQtyLeft,
        'currency' => (string)$sale['currency'],
        'currency_symbol' => (string)$sale['currency_symbol'],
        'wallet' => $wallet,
        'message' => 'Предмет продан, баланс пополнен.',
    ]);
}

function af_advancedinventory_api_list(): void
{
    global $mybb;
    $viewerUid = (int)($mybb->user['uid'] ?? 0);
    $ownerUid = (int)$mybb->get_input('uid');
    if ($ownerUid <= 0) { $ownerUid = $viewerUid; }
    if (!af_inv_user_can_view($viewerUid, $ownerUid)) {
        af_advancedinventory_json(['ok' => false, 'error' => 'forbidden'], 403);
    }
    $entity = (string)$mybb->get_input('entity');
    if ($entity === '') {
        $entity = (string)$mybb->get_input('slot');
    }
    $normalizedEntity = af_advancedinventory_normalize_entity($entity);
    $sheetMode = in_array($normalizedEntity, ['equipment', 'abilities'], true)
        ? af_advinv_resolve_owner_sheet_mode($ownerUid)
        : '';
    af_advancedinventory_json(['ok' => true, 'data' => af_inv_get_items($ownerUid, [
        'entity' => $entity,
        'subtype' => (string)$mybb->get_input('subtype'),
        'search' => (string)$mybb->get_input('search'),
        'page' => (int)$mybb->get_input('page'),
        'sheet_mode' => $sheetMode,
        'arpg_ui_only' => $sheetMode === 'arpg' && (bool)af_advinv_arpg_hidden_inventory_subtypes($normalizedEntity),
    ])]);
}

function af_advinv_debug_enabled(): bool
{
    global $mybb;

    return (int)($mybb->settings['af_advancedinventory_debug_enabled'] ?? 0) === 1;
}

function af_advinv_debug_max_kb(): int
{
    global $mybb;

    $maxKb = (int)($mybb->settings['af_advancedinventory_debug_max_kb'] ?? 512);
    return max(0, $maxKb);
}

function af_advinv_debug_write(string $content, int $flags = 0): bool
{
    return @file_put_contents(AF_ADVINV_DEBUG_LOG, $content, $flags) !== false;
}

function af_advinv_debug_clear(): array
{
    $bytesBefore = (is_file(AF_ADVINV_DEBUG_LOG) && is_readable(AF_ADVINV_DEBUG_LOG)) ? (int)@filesize(AF_ADVINV_DEBUG_LOG) : 0;
    $ok = af_advinv_debug_write('', LOCK_EX);
    $bytesAfter = (is_file(AF_ADVINV_DEBUG_LOG) && is_readable(AF_ADVINV_DEBUG_LOG)) ? (int)@filesize(AF_ADVINV_DEBUG_LOG) : 0;

    if ($ok && $bytesAfter !== 0) {
        $ok = false;
    }

    return [
        'ok' => $ok,
        'path' => AF_ADVINV_DEBUG_LOG,
        'bytes_before' => $bytesBefore,
        'bytes_after' => $bytesAfter,
        'error' => $ok ? '' : 'failed_to_truncate',
    ];
}

function af_advinv_debug_rotate_if_needed(): void
{
    $maxBytes = af_advinv_debug_max_kb() * 1024;
    if ($maxBytes <= 0 || !is_file(AF_ADVINV_DEBUG_LOG)) {
        return;
    }

    $size = @filesize(AF_ADVINV_DEBUG_LOG);
    if ($size === false || (int)$size <= $maxBytes) {
        return;
    }

    $rotated = AF_ADVINV_DEBUG_LOG . '.1';
    @unlink($rotated);
    if (!@rename(AF_ADVINV_DEBUG_LOG, $rotated)) {
        af_advinv_debug_write('');
    }
}

function af_advinv_debug_log(string $tag, array $data = [], string $channel = 'ADVINV'): void
{
    if (!af_advinv_debug_enabled()) {
        return;
    }

    af_advinv_debug_rotate_if_needed();

    $normalizedChannel = strtoupper(trim($channel));
    if ($normalizedChannel === '') {
        $normalizedChannel = 'ADVINV';
    }

    $line = '[AF-' . $normalizedChannel . '][' . date('c') . '][' . $tag . '] ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    @error_log($line);
    af_advinv_debug_write($line . "\n", FILE_APPEND);
}

function af_advinv_kb_table_sql(): string
{
    if (function_exists('af_advancedshop_kb_table')) {
        return af_advancedshop_kb_table();
    }
    return TABLE_PREFIX . 'af_kb_entries';
}

function af_advinv_kb_cols(): array
{
    if (function_exists('af_advancedshop_kb_cols')) {
        return af_advancedshop_kb_cols();
    }
    return [
        'id' => 'id',
        'type' => '`type`',
        'key' => '`key`',
        'title_ru' => 'title_ru',
        'title_en' => 'title_en',
        'title' => '',
        'meta_json' => 'meta_json',
    ];
}

function af_advinv_kb_extract_icon(?string $metaJson): string
{
    if (!is_string($metaJson) || trim($metaJson) === '') {
        return '';
    }
    $meta = @json_decode($metaJson, true);
    if (!is_array($meta)) {
        return '';
    }
    return trim((string)($meta['ui']['icon_url'] ?? $meta['icon_url'] ?? ''));
}

function af_advinv_decode_meta_json($value): array
{
    if (is_array($value)) {
        return $value;
    }
    if (!is_string($value) || trim($value) === '') {
        return [];
    }
    $decoded = @json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
}

function af_advinv_resolve_appearance_item(array $item): array
{
    $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
    $appearance = is_array($meta['appearance'] ?? null) ? (array)$meta['appearance'] : [];
    $kbKey = trim((string)($item['kb_key'] ?? ''));
    $isAppearance = trim((string)($item['source_type'] ?? '')) === 'appearance'
        || strpos($kbKey, 'appearance:') === 0
        || !empty($appearance)
        || !empty($appearance['preset_id'])
        || !empty($appearance['target_key']);

    $presetId = 0;
    if (strpos($kbKey, 'appearance:') === 0) {
        $presetId = (int)substr($kbKey, strlen('appearance:'));
    }
    if ($presetId <= 0) {
        $presetId = (int)($appearance['preset_id'] ?? 0);
    }

    return [
        'source_type' => $isAppearance ? 'appearance' : trim((string)($item['source_type'] ?? 'kb')),
        'is_visual_item' => $isAppearance,
        'kb_key' => $kbKey,
        'preset_id' => $presetId,
        'target_key' => trim((string)($appearance['target_key'] ?? '')),
        'appearance_meta' => $appearance,
    ];
}

function af_advancedinventory_normalize_appearance_target(string $targetKey): string
{
    $targetKey = function_exists('af_aa_normalize_target_key')
        ? af_aa_normalize_target_key($targetKey)
        : mb_strtolower(trim($targetKey));

    if ($targetKey === '') {
        return '';
    }

    if (function_exists('af_aa_is_supported_target') && !af_aa_is_supported_target($targetKey, ['purchasable' => true])) {
        return '';
    }

    return $targetKey;
}

function af_advinv_active_appearance_map(int $uid): array
{
    global $db;

    $map = [];
    if ($uid <= 0) {
        return $map;
    }

    if (!$db->table_exists(AF_AA_ASSIGNMENTS_TABLE_NAME)) {
        return $map;
    }

    $q = $db->simple_select(
        AF_AA_ASSIGNMENTS_TABLE_NAME,
        '*',
        "entity_type='user' AND entity_id='" . (int)$uid . "' AND is_enabled='1'"
    );

    while ($row = $db->fetch_array($q)) {
        $targetKey = af_aa_normalize_target_key((string)($row['target_key'] ?? ''));
        if ($targetKey === '') {
            continue;
        }

        if (function_exists('af_aa_is_user_assignable_target') && !af_aa_is_user_assignable_target($targetKey)) {
            continue;
        }

        $map[$targetKey] = $row;
    }

    return $map;
}

function af_advinv_build_appearance_response_item(array $item, array $activeState = []): array
{
    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    $targetKey = trim((string)($appearanceInfo['target_key'] ?? ''));
    $presetId = (int)($appearanceInfo['preset_id'] ?? 0);
    $activeTarget = $targetKey !== '' ? (array)($activeState[$targetKey] ?? []) : [];
    $isActive = false;

    if ($presetId > 0 && (int)($activeTarget['preset_id'] ?? 0) === $presetId) {
        $isActive = true;
    } elseif ((int)($activeTarget['item_id'] ?? 0) === (int)($item['id'] ?? 0)) {
        $isActive = true;
    }

    return [
        'id' => (int)($item['id'] ?? 0),
        'target_key' => $targetKey,
        'preset_id' => $presetId,
        'is_active' => $isActive ? 1 : 0,
    ];
}

function af_advinv_enrich_items_from_kb(array $items): array
{
    global $db, $lang;

    if (!$items) {
        return $items;
    }

    $kbMap = [];

    $kbTableSql = trim((string)af_advinv_kb_table_sql());
    $kbTablePlain = $kbTableSql;
    if ($kbTablePlain !== '' && defined('TABLE_PREFIX') && TABLE_PREFIX !== '' && strpos($kbTablePlain, TABLE_PREFIX) === 0) {
        $kbTablePlain = substr($kbTablePlain, strlen(TABLE_PREFIX));
    }
    $kbTableExists = ($kbTablePlain !== '' && $db->table_exists($kbTablePlain));

    if ($kbTableExists) {
        $keys = [];
        foreach ($items as $item) {
            $title = trim((string)($item['title'] ?? ''));
            $icon = trim((string)($item['icon'] ?? ''));
            $kbKey = trim((string)($item['kb_key'] ?? ''));
            $isAbility = af_advinv_is_ability_like_kb_type((string)($item['kb_type'] ?? ''));
            if ($kbKey === '' || (!$isAbility && $title !== '' && $icon !== '')) {
                continue;
            }

            $kbType = trim((string)($item['kb_type'] ?? ''));
            $keys[$kbType . '||' . $kbKey] = [
                'kb_type' => $kbType,
                'kb_key'  => $kbKey,
            ];
        }

        if ($keys) {
            $kbCols = af_advinv_kb_cols();
            $keyExpr = $kbCols['key'] ?? '`key`';
            $typeExpr = $kbCols['type'] ?? '`type`';
            $titleRuExpr = $kbCols['title_ru'] ?: "''";
            $titleEnExpr = $kbCols['title_en'] ?: "''";
            $titleExpr = $kbCols['title'] ?: "''";
            $metaExpr = $kbCols['meta_json'] ?: "''";

            $whereOr = [];
            foreach ($keys as $pair) {
                $whereOr[] = '('
                    . $typeExpr . "='" . $db->escape_string($pair['kb_type']) . "' AND "
                    . $keyExpr . "='" . $db->escape_string($pair['kb_key']) . "'"
                    . ')';
            }

            if ($whereOr) {
                $textColumns=[];
                foreach (['short_ru','short_en','body_ru','body_en'] as $column) {
                    $textColumns[]=($db->field_exists($column,$kbTablePlain)?$column:"''").' AS '.$column;
                }
                $active=$db->field_exists('active',$kbTablePlain)?' AND active=1':'';
                $q = $db->query(
                    "SELECT "
                    . $typeExpr . " AS kb_type, "
                    . $keyExpr . " AS kb_key, "
                    . $titleRuExpr . " AS title_ru, "
                    . $titleEnExpr . " AS title_en, "
                    . $titleExpr . " AS title_plain, "
                    . $metaExpr . " AS meta_json, ".implode(", ",$textColumns)."
                    FROM " . $kbTableSql . "
                    WHERE (" . implode(' OR ', $whereOr).")".$active
                );

                while ($row = $db->fetch_array($q)) {
                    $t = trim((string)($row['title_ru'] ?? ''));
                    if ($t === '') {
                        $t = trim((string)($row['title_en'] ?? ''));
                    }
                    if ($t === '') {
                        $t = trim((string)($row['title_plain'] ?? ''));
                    }

                    $kbType = trim((string)($row['kb_type'] ?? ''));
                    $kbKey = trim((string)($row['kb_key'] ?? ''));

                    $kbMap[$kbType . '||' . $kbKey] = [
                        'short'=>function_exists('af_kb_pick_text')?af_kb_pick_text($row,'short'):'',
                        'body'=>function_exists('af_kb_pick_text')?af_kb_pick_text($row,'body'):'',
                        'title' => $t,
                        'icon'  => af_advinv_kb_extract_icon((string)($row['meta_json'] ?? '')),
                        'meta' => af_advinv_decode_meta_json((string)($row['meta_json'] ?? '')),
                    ];
                }
            }
        }
    }

    $appearanceActiveMap = [];

    foreach ($items as &$item) {
        $kbType = trim((string)($item['kb_type'] ?? ''));
        $kbKey = trim((string)($item['kb_key'] ?? ''));
        $mapKey = $kbType . '||' . $kbKey;
        $fromKb = $kbMap[$mapKey] ?? null;

        if ($fromKb) {
            if (trim((string)($item['title'] ?? '')) === '') {
                $item['title'] = $fromKb['title'] !== '' ? $fromKb['title'] : $kbKey;
            }
            if (trim((string)($item['icon'] ?? '')) === '' && $fromKb['icon'] !== '') {
                $item['icon'] = $fromKb['icon'];
            }
            if (af_advinv_is_ability_like_kb_type($kbType)) {
                $meta=$fromKb['meta'];
                $meta['kb_type']=$kbType;
                $meta['short']??=$fromKb['short'];
                $meta['description']??=$fromKb['body'];
                $item=array_merge($item,af_advinv_extract_ability_fields($meta));
            }
        } elseif ($kbKey !== '' && trim((string)($item['title'] ?? '')) === '') {
            $item['title'] = $kbKey;
        }
        if (!$fromKb && $kbType==='arpg_talent') {
            $item['ability_description']=(string)($lang->af_advancedinventory_error_talent_missing ?? 'Talent details are unavailable.');
        }

        $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
        $item['meta'] = $meta;

        $appearanceInfo = af_advinv_resolve_appearance_item($item);
        $appearanceMeta = is_array($appearanceInfo['appearance_meta'] ?? null)
            ? (array)$appearanceInfo['appearance_meta']
            : [];

        $resolvedKbKey = trim((string)($appearanceInfo['kb_key'] ?? $kbKey));
        $sourceType = trim((string)($appearanceInfo['source_type'] ?? ($item['source_type'] ?? '')));
        $targetKey = trim((string)($item['appearance_target'] ?? ($appearanceInfo['target_key'] ?? ($appearanceMeta['target_key'] ?? ''))));
        $presetId = (int)($item['appearance_preset_id'] ?? ($appearanceInfo['preset_id'] ?? ($appearanceMeta['preset_id'] ?? 0)));

        $isVisual = !empty($item['is_visual_item'])
            || !empty($appearanceInfo['is_visual_item'])
            || $sourceType === 'appearance'
            || strpos($resolvedKbKey, 'appearance:') === 0
            || !empty($appearanceMeta);

        $previewImage = trim((string)($appearanceMeta['preview_image'] ?? ($item['appearance_preview_image'] ?? ($item['icon'] ?? ''))));
        $appearanceTitle = trim((string)($appearanceMeta['title'] ?? ($item['appearance_title'] ?? ($item['title'] ?? ''))));
        $appearanceSlug = trim((string)($appearanceMeta['slug'] ?? ($item['appearance_slug'] ?? '')));

        $item['is_visual_item'] = $isVisual ? 1 : 0;
        $item['source_type'] = $isVisual ? 'appearance' : ($sourceType !== '' ? $sourceType : 'kb');
        $item['appearance_target'] = $targetKey;
        $item['appearance_preset_id'] = $presetId;
        $item['appearance_preview_image'] = $previewImage;
        $item['preview_image'] = $previewImage;
        $item['appearance_title'] = $appearanceTitle;
        $item['appearance_slug'] = $appearanceSlug;
        $item['appearance_meta'] = $appearanceMeta;
        $item['appearance_is_active'] = 0;
        $item['kb_key'] = $resolvedKbKey !== '' ? $resolvedKbKey : $kbKey;

        if ($previewImage !== '') {
            $item['icon'] = $previewImage;
        }
        if ($appearanceTitle !== '') {
            $item['title'] = $appearanceTitle;
        }

        if ($isVisual) {
            $uid = (int)($item['uid'] ?? 0);
            if ($uid > 0) {
                if (!isset($appearanceActiveMap[$uid])) {
                    $appearanceActiveMap[$uid] = af_advinv_active_appearance_map($uid);
                }
                $activeTarget = (array)($appearanceActiveMap[$uid][$targetKey] ?? []);
                $item['appearance_is_active'] = (((int)($activeTarget['preset_id'] ?? 0) > 0 && (int)($activeTarget['preset_id'] ?? 0) === (int)($item['appearance_preset_id'] ?? 0)) || ((int)($activeTarget['item_id'] ?? 0) === (int)($item['id'] ?? 0))) ? 1 : 0;
            }
        }
    }
    unset($item);

    return $items;
}

function af_advinv_is_spell_kb_type(string $kbType): bool
{
    $kbType = mb_strtolower(trim($kbType));
    return in_array($kbType, ['spell', 'ritual'], true);
}

function af_advinv_is_ability_like_kb_type(string $kbType): bool
{
    $kbType = mb_strtolower(trim($kbType));
    return in_array($kbType, ['spell', 'ritual', 'arpg_ability', 'arpg_talent'], true);
}

function af_advinv_format_structured_value($value, int $depth = 0): string
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        return $value ? 'Да' : 'Нет';
    }
    if (is_scalar($value)) {
        return trim((string)$value);
    }
    if (is_object($value)) {
        $value = (array)$value;
    }
    if (!is_array($value)) {
        return '';
    }
    if ($depth >= 3) {
        $json = @json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '';
    }

    $isAssoc = array_keys($value) !== range(0, count($value) - 1);
    $parts = [];
    foreach ($value as $k => $v) {
        $formatted = af_advinv_format_structured_value($v, $depth + 1);
        if ($formatted === '') {
            continue;
        }
        if ($isAssoc) {
            $key = trim((string)$k);
            $parts[] = $key !== '' ? ($key . ': ' . $formatted) : $formatted;
        } else {
            $parts[] = $formatted;
        }
    }

    return implode($isAssoc ? '; ' : ', ', $parts);
}

function af_advinv_extract_ability_fields(array $meta): array
{
    $short = trim((string)($meta['short'] ?? $meta['description_short'] ?? $meta['summary'] ?? ''));
    $description = trim((string)($meta['description'] ?? $meta['full_description'] ?? ''));
    $effects = [];
    $requirements = [];
    $normalizedAbility = [];
    if (function_exists('af_kb_get_normalized_ability_profile')) {
        $normalizedAbility = af_kb_get_normalized_ability_profile([
            'type' => (string)($meta['kb_type'] ?? 'spell'),
            'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ], 'inventory');
    }

    $cost = af_advinv_format_structured_value($meta['cost'] ?? ($normalizedAbility['cost'] ?? '') ?? $meta['rules']['spell']['cost'] ?? $meta['rules']['ritual']['cost'] ?? '');
    $price = af_advinv_format_structured_value($meta['price'] ?? $meta['shop']['price'] ?? '');
    $cooldown = af_advinv_format_structured_value($meta['cooldown'] ?? ($normalizedAbility['cooldown'] ?? '') ?? $meta['rules']['spell']['cooldown'] ?? $meta['rules']['ritual']['cooldown'] ?? '');
    $resource = af_advinv_format_structured_value($meta['resource'] ?? ($normalizedAbility['resource'] ?? '') ?? $meta['rules']['spell']['resource'] ?? $meta['rules']['ritual']['resource'] ?? '');
    $rank = af_advinv_format_structured_value($meta['rank'] ?? $meta['tier'] ?? ($normalizedAbility['rank'] ?? '') ?? $meta['rules']['spell']['rank'] ?? $meta['rules']['ritual']['rank'] ?? '');
    $school = af_advinv_format_structured_value($meta['school'] ?? ($normalizedAbility['school'] ?? '') ?? $meta['rules']['spell']['school'] ?? $meta['rules']['ritual']['school'] ?? '');
    $tradition = af_advinv_format_structured_value($meta['tradition'] ?? ($normalizedAbility['tradition'] ?? '') ?? $meta['rules']['spell']['tradition'] ?? $meta['rules']['ritual']['tradition'] ?? '');

    foreach ((array)($meta['effects'] ?? ($normalizedAbility['effects'] ?? []) ?? $meta['rules']['effects'] ?? []) as $effect) {
        if (is_array($effect)) {
            $line = trim((string)($effect['text'] ?? $effect['label'] ?? ''));
            if ($line !== '') {
                $effects[] = $line;
            }
        } else {
            $line = trim((string)$effect);
            if ($line !== '') {
                $effects[] = $line;
            }
        }
    }
    foreach ((array)($meta['requirements'] ?? ($normalizedAbility['requirements'] ?? []) ?? $meta['rules']['requirements'] ?? []) as $req) {
        if (is_array($req)) {
            $line = trim((string)($req['text'] ?? $req['label'] ?? ''));
            if ($line !== '') {
                $requirements[] = $line;
            }
        } else {
            $line = trim((string)$req);
            if ($line !== '') {
                $requirements[] = $line;
            }
        }
    }

    return [
        'ability_short' => $short,
        'ability_description' => $description,
        'ability_summary' => $short !== '' ? $short : $description,
        'ability_effects' => array_values(array_unique($effects)),
        'ability_requirements' => array_values(array_unique($requirements)),
        'ability_cost' => $cost,
        'ability_price' => $price,
        'ability_cooldown' => $cooldown,
        'ability_resource' => $resource,
        'ability_rank' => $rank,
        'ability_school' => $school,
        'ability_tradition' => $tradition,
    ];
}

function af_advinv_get_user_ability_items(int $uid, int $perPage = 500): array
{
    $uid = (int)$uid;
    if ($uid <= 0) {
        return [];
    }

    return (array)(af_inv_get_items($uid, [
        'entity' => 'abilities',
        'subtype' => 'all',
        'page' => 1,
        'per_page' => max(1, $perPage),
        'enrich' => true,
    ])['items'] ?? []);
}

function af_advinv_render_abilities_cards_for_uid(int $uid, int $perPage = 500): string
{
    return af_advinv_render_abilities_cards(af_advinv_get_user_ability_items($uid, $perPage));
}

function af_advinv_export_charactersheet_abilities_state(int $uid): array
{
    $uid = (int)$uid;
    if ($uid <= 0) {
        return ['items' => [], 'selected_item_id' => 0];
    }

    $items = af_advinv_get_user_ability_items($uid, 500);
    $selectedItemId = !empty($items) ? (int)($items[0]['id'] ?? 0) : 0;

    return [
        'items' => $items,
        'selected_item_id' => $selectedItemId,
    ];
}

function af_advinv_classify_equipment_from_kb_meta(array $kbMeta, string $kbType = 'item'): string
{
    $resolveUniqueSubtype = static function (array $itemNode): string {
        $role = mb_strtolower(trim((string)($itemNode['unique_role'] ?? $itemNode['unique_base_kind'] ?? '')));
        if ($role === '') {
            return '';
        }
        if (in_array($role, ['augmentation', 'cyberware', 'augmentations'], true)) {
            return 'augmentations';
        }
        if (in_array($role, ['weapon', 'armor', 'ammo', 'consumable', 'gear', 'artifact'], true)) {
            return $role;
        }
        return '';
    };

    $normalizeKind = static function (string $raw): string {
        $kind = mb_strtolower(trim($raw));
        if ($kind === 'augmentation' || $kind === 'cyberware') {
            return 'augmentations';
        }
        if (in_array($kind, ['weapon', 'armor', 'ammo', 'consumable', 'augmentations', 'gear', 'artifact'], true)) {
            return $kind;
        }
        return '';
    };

    $rulesRoot = is_array($kbMeta['rules'] ?? null) ? (array)$kbMeta['rules'] : [];
    $rulesItem = is_array($rulesRoot['item'] ?? null) ? (array)$rulesRoot['item'] : [];
    $nestedArpgRules = is_array($rulesRoot['rules'] ?? null) ? (array)$rulesRoot['rules'] : [];
    $arpgKind = $normalizeKind((string)($rulesRoot['item_kind'] ?? ''));
    if ($arpgKind === '') {
        $arpgKind = $normalizeKind((string)($nestedArpgRules['item_kind'] ?? ''));
    }
    if ($arpgKind !== '') {
        return $arpgKind;
    }
    if (function_exists('af_kb_get_normalized_item_profile')) {
        $normalized = af_kb_get_normalized_item_profile([
            'type' => $kbType,
            'meta_json' => json_encode($kbMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'item_kind' => (string)($kbMeta['item_kind'] ?? ''),
        ], 'inventory');
        $kindNormalized = $normalizeKind((string)($normalized['item_kind'] ?? ''));
        if ($kindNormalized !== '') {
            return $kindNormalized;
        }
    }
    $kindFromUniqueRole = $resolveUniqueSubtype($rulesItem);
    if ($kindFromUniqueRole !== '') {
        return $kindFromUniqueRole;
    }

    $kindFromRules = $normalizeKind((string)($rulesItem['item_kind'] ?? ''));
    if ($kindFromRules !== '') {
        return $kindFromRules;
    }

    $typeFromRules = $normalizeKind((string)($rulesItem['item_type'] ?? ''));
    if ($typeFromRules !== '') {
        return $typeFromRules;
    }

    foreach (is_array($rulesItem['tags'] ?? null) ? $rulesItem['tags'] : [] as $tag) {
        $kindFromTag = $normalizeKind((string)$tag);
        if ($kindFromTag !== '') {
            return $kindFromTag;
        }
    }

    $kind = $normalizeKind((string)($kbMeta['item_kind'] ?? ''));
    if ($kind !== '') {
        return $kind;
    }

    $type = $normalizeKind((string)($kbMeta['item_type'] ?? ''));
    if ($type !== '') {
        return $type;
    }

    foreach (is_array($kbMeta['tags'] ?? null) ? $kbMeta['tags'] : [] as $tag) {
        $kindFromTag = $normalizeKind((string)$tag);
        if ($kindFromTag !== '') {
            return $kindFromTag;
        }
    }

    return '';
}

function af_advinv_match_subtype_by_entity_filters(string $entity, array $kbMeta): string
{
    $filters = af_advinv_get_entity_filters($entity);
    if (!$filters) {
        return '';
    }

    foreach ($filters as $filter) {
        $match = (array)($filter['match'] ?? []);
        if (!$match) {
            continue;
        }
        if (af_advinv_match_filter_rule($match, $kbMeta)) {
            return (string)($filter['code'] ?? '');
        }
    }

    return '';
}

function af_advinv_match_filter_rule(array $rule, array $kbMeta): bool
{
    $fields = [
        'kind' => af_advinv_collect_meta_values($kbMeta, ['rules.item_kind', 'rules.rules.item_kind', 'rules.item.item_kind', 'rules.item.kind', 'item_kind', 'kind']),
        'type' => af_advinv_collect_meta_values($kbMeta, ['rules.item.item_type', 'rules.item.type', 'item_type', 'type']),
        'tags' => af_advinv_collect_meta_values($kbMeta, ['rules.item.tags', 'tags']),
        'kb_type' => af_advinv_collect_meta_values($kbMeta, ['kb_type', 'type']),
        'subtype' => af_advinv_collect_meta_values($kbMeta, ['subtype', 'rules.subtype']),
    ];

    foreach (['kind', 'type', 'tags', 'kb_type', 'subtype'] as $field) {
        if (!array_key_exists($field, $rule)) {
            continue;
        }

        $needles = is_array($rule[$field]) ? $rule[$field] : [$rule[$field]];
        $needlesNorm = [];
        foreach ($needles as $needle) {
            $needleNorm = mb_strtolower(trim((string)$needle));
            if ($needleNorm !== '') {
                $needlesNorm[$needleNorm] = true;
            }
        }
        if (!$needlesNorm) {
            continue;
        }

        $values = $fields[$field] ?? [];
        $matched = false;
        foreach ($values as $val) {
            if (isset($needlesNorm[$val])) {
                $matched = true;
                break;
            }
        }

        if (!$matched) {
            return false;
        }
    }

    return true;
}

function af_advinv_collect_meta_values(array $meta, array $paths): array
{
    $out = [];
    foreach ($paths as $path) {
        $cursor = $meta;
        $ok = true;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                $ok = false;
                break;
            }
            $cursor = $cursor[$segment];
        }
        if (!$ok) {
            continue;
        }

        $vals = is_array($cursor) ? $cursor : [$cursor];
        foreach ($vals as $value) {
            $norm = mb_strtolower(trim((string)$value));
            if ($norm !== '') {
                $out[$norm] = true;
            }
        }
    }
    return array_keys($out);
}

/** Preflight the owner storage before an external grant can charge a player. */
function af_advinv_assert_grant_storage_ready(): void
{
    global $db;
    if (!af_is_addon_enabled(AF_ADVINV_ID) || !af_advancedinventory_is_installed()) {
        throw new RuntimeException('INV_SCHEMA_NOT_READY');
    }
    if (af_advinv_reservation_writers_enabled()) {
        (new AF_ADVINV_OwnerProtocol($db))->assertStorage();
        return;
    }
    foreach (['id', 'uid', 'entity', 'slot', 'subtype', 'kb_type', 'kb_key', 'title', 'icon', 'qty', 'meta_json', 'created_at', 'updated_at'] as $field) {
        if (!$db->field_exists($field, AF_ADVINV_TABLE_ITEMS)) {
            throw new RuntimeException('INV_SCHEMA_NOT_READY');
        }
    }
}

function af_inv_add_item(int $uid, array $item): int
{
    if (!af_advinv_reservation_writers_enabled()) return af_advinv_add_item_locked($uid,$item);
    if (isset($item['qty']) && (!is_int($item['qty']) || $item['qty']<1 || $item['qty']>2147483647)) throw new RuntimeException('INV_INVALID_QUANTITY');
    return af_advinv_writer()->run([$uid],function ($writer) use ($uid,$item) {
        $id=af_advinv_add_item_locked($uid,$item);if ($id>0) $writer->touch($uid);return $id;
    });
}

/** Internal implementation; an installed owner schema requires the shared boundary. */
function af_advinv_add_item_locked(int $uid, array $item): int
{
    if (af_advinv_reservation_writers_enabled()) af_advinv_writer()->held($uid);
    global $db;
    $uid = max(0, $uid);
    if ($uid <= 0) { return 0; }
    $now = TIME_NOW;
    $entity = af_advancedinventory_normalize_entity((string)($item['entity'] ?? ($item['slot'] ?? 'equipment')));
    $slot = substr(trim((string)($item['slot'] ?? $entity)), 0, 32);
    $subtype = substr(trim((string)($item['subtype'] ?? '')), 0, 32);
    $subtype = substr(af_advinv_normalize_subtype_for_entity($entity, $subtype), 0, 32);
    $kbType = substr(trim((string)($item['kb_type'] ?? '')), 0, 32);
    $kbKey = substr(trim((string)($item['kb_key'] ?? '')), 0, 64);
    $title = substr(trim((string)($item['title'] ?? '')), 0, 255);
    $icon = substr(trim((string)($item['icon'] ?? '')), 0, 255);
    $qty = max(1, (int)($item['qty'] ?? 1));
    $metaJson = is_string($item['meta_json'] ?? null) ? (string)$item['meta_json'] : json_encode((array)($item['meta'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $meta = @json_decode((string)$metaJson, true);
    $meta = is_array($meta) ? $meta : [];
    // Make identity fields available to the same declarative matcher as KB
    // metadata, without requiring them to be duplicated inside meta_json.
    $meta['kb_type'] = $kbType;
    if ($subtype !== '') $meta['subtype'] = $subtype;

    $equipmentKinds = ['weapon', 'armor', 'ammo', 'augmentations', 'consumable'];
    if (af_advinv_is_ability_like_kb_type($kbType)) {
        $entity = 'abilities';
        $slot = 'abilities';
        if (mb_strtolower(trim($kbType)) === 'arpg_talent') $subtype = 'talent';
    }
    if ($slot === '') {
        $slot = $entity;
    }
    if ($entity === 'resources' && in_array($subtype, $equipmentKinds, true)) {
        $entity = 'equipment';
        $slot = 'equipment';
    }

    if ($entity === 'equipment') {
        if ($subtype === '' || $subtype === 'misc') {
            $fromMeta = af_advinv_classify_equipment_from_kb_meta($meta, $kbType);
            if ($fromMeta !== '' && in_array($fromMeta, $equipmentKinds, true)) {
                $subtype = $fromMeta;
            }
        }

        if ($subtype === '') {
            $kbKeyNormalized = mb_strtolower($kbKey);
            if (strpos($kbKeyNormalized, 'gun') === 0) {
                $subtype = 'weapon';
            }
        }
    }

    if ($subtype === '' || $subtype === 'misc') {
        $mappedSubtype = af_advinv_match_subtype_by_entity_filters($entity, $meta);
        if ($mappedSubtype !== '') {
            $subtype = $mappedSubtype;
        }
    }

    $metaHash = md5((string)$metaJson);

    $columns = af_advancedinventory_fetch_table_columns();
    $hasTitleColumn = in_array('title', $columns, true);
    $hasIconColumn = in_array('icon', $columns, true);

    af_advinv_debug_log('af_inv_add_item_start', [
        'uid' => $uid,
        'entity' => $entity,
        'slot' => $slot,
        'subtype' => $subtype,
        'kb_type' => $kbType,
        'kb_key' => $kbKey,
        'qty' => $qty,
        'table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS,
    ]);

    af_advinv_debug_log('af_inv_add_item_input', [
        'uid' => $uid,
        'entity' => $entity,
        'slot' => $slot,
        'subtype' => $subtype,
        'kb_type' => $kbType,
        'kb_key' => $kbKey,
        'title' => $title,
        'qty' => $qty,
    ]);

    $where = "uid={$uid} AND entity='" . $db->escape_string($entity) . "' AND subtype='" . $db->escape_string($subtype) . "' AND kb_type='" . $db->escape_string($kbType) . "' AND kb_key='" . $db->escape_string($kbKey) . "' AND MD5(COALESCE(meta_json,''))='" . $db->escape_string($metaHash) . "'";
    if (af_advinv_reservation_writers_enabled()) {
        foreach (['entity'=>$entity,'subtype'=>$subtype,'kb_type'=>$kbType,'kb_key'=>$kbKey] as $field=>$value) $where .= ' AND BINARY '.$field."=BINARY '".$db->escape_string($value)."'";
        $where .= " AND BINARY COALESCE(meta_json,'')=BINARY '".$db->escape_string((string)$metaJson)."' AND NOT EXISTS (SELECT 1 FROM ".TABLE_PREFIX."af_advinv_reservations r WHERE r.item_id=".TABLE_PREFIX.AF_ADVINV_TABLE_ITEMS.".id AND r.status='active')";
    }
    $row = $subtype === 'implant' ? null : $db->fetch_array($db->simple_select(AF_ADVINV_TABLE_ITEMS, 'id,qty', $where, ['limit' => 1,'order_by'=>'id','order_dir'=>'ASC']));
    if ($row) {
        $id = (int)$row['id'];
        $newQty = (int)$row['qty'] + $qty;
        if ($newQty>2147483647) throw new RuntimeException('INV_QUANTITY_OVERFLOW');
        $updatePayload = ['qty' => $newQty, 'updated_at' => $now];
        if ($hasTitleColumn) {
            $updatePayload['title'] = $db->escape_string($title);
        }
        if ($hasIconColumn) {
            $updatePayload['icon'] = $db->escape_string($icon);
        }

        af_advinv_debug_log('checkout_db_op', [
            'stage' => 'af_inv_add_item_update',
            'op' => 'update_query',
            'table' => AF_ADVINV_TABLE_ITEMS,
            'fields' => array_keys($updatePayload),
            'uid' => $uid,
            'item_payload' => $item,
        ]);

        if ($db->update_query(AF_ADVINV_TABLE_ITEMS, $updatePayload, 'id=' . $id) === false) throw new RuntimeException('INV_DATABASE_ERROR');
        af_advinv_debug_log('af_inv_add_item_merged', ['uid' => $uid, 'id' => $id, 'old_qty' => (int)$row['qty'], 'new_qty' => $newQty]);
        return $id;
    }

    $insertPayload = [
        'uid' => $uid,
        'entity' => $db->escape_string($entity),
        'slot' => $db->escape_string($slot),
        'subtype' => $db->escape_string($subtype),
        'kb_type' => $db->escape_string($kbType),
        'kb_key' => $db->escape_string($kbKey),
        'qty' => $qty,
        'meta_json' => $db->escape_string((string)$metaJson),
        'created_at' => $now,
        'updated_at' => $now,
    ];
    if ($hasTitleColumn) {
        $insertPayload['title'] = $db->escape_string($title);
    }
    if ($hasIconColumn) {
        $insertPayload['icon'] = $db->escape_string($icon);
    }

    af_advinv_debug_log('checkout_db_op', [
        'stage' => 'af_inv_add_item_insert',
        'op' => 'insert_query',
        'table' => AF_ADVINV_TABLE_ITEMS,
        'fields' => array_keys($insertPayload),
        'uid' => $uid,
        'item_payload' => $item,
    ]);

    $newId = (int)$db->insert_query(AF_ADVINV_TABLE_ITEMS, $insertPayload);
    if ($newId<=0) throw new RuntimeException('INV_DATABASE_ERROR');
    af_advinv_debug_log('af_inv_add_item_inserted', ['uid' => $uid, 'id' => $newId]);
    return $newId;
}

function af_inv_remove_item(int $uid, int $itemId, int $qty = 1): bool
{
    global $db;
    if ($qty<1) return false;
    if (af_advinv_reservation_writers_enabled()) return af_advinv_writer()->decrement($uid,$itemId,$qty);
    $row = $db->fetch_array($db->simple_select(AF_ADVINV_TABLE_ITEMS, 'id,qty,kb_type,kb_key,subtype', 'id=' . (int)$itemId . ' AND uid=' . (int)$uid, ['limit' => 1]));
    if (!$row) { return false; }
    if ($qty>(int)$row['qty']) return false;
    if (($row['subtype'] ?? null) === 'implant') throw new RuntimeException('INV_IMPLANT_OWNER_REQUIRED');
    if (($row['kb_type'] ?? null) === 'arpg_talent') {
        require_once __DIR__.'/modules/TalentRanks.php';
        af_advinv_assert_talent_mutation($uid,$row);
    }
    $left = (int)$row['qty'] - $qty;
    if ($left <= 0) {
        $db->delete_query(AF_ADVINV_TABLE_ITEMS, 'id=' . (int)$row['id'] . ' AND uid=' . (int)$uid);
        return true;
    }
    $db->update_query(AF_ADVINV_TABLE_ITEMS, ['qty' => $left, 'updated_at' => TIME_NOW], 'id=' . (int)$row['id'] . ' AND uid=' . (int)$uid);
    return true;
}

function af_inv_get_items(int $uid, array $filters = []): array
{
    global $db, $mybb;
    $page = max(1, (int)($filters['page'] ?? 1));
    $perPage = max(1, (int)($filters['perPage'] ?? ($mybb->settings['af_advancedinventory_perpage'] ?? 24)));
    if (!empty($filters['_snapshot_current'])) {
        // Internal owner read: stable key order and current reads, also inside ACS registration tx.
        $where='uid='.(int)$uid;$offset=($page-1)*$perPage;
        $total=(int)$db->fetch_field($db->write_query('SELECT COUNT(*) AS c FROM '.TABLE_PREFIX.AF_ADVINV_TABLE_ITEMS.' WHERE '.$where.' LOCK IN SHARE MODE'),'c');
        $query=$db->write_query('SELECT * FROM '.TABLE_PREFIX.AF_ADVINV_TABLE_ITEMS.' WHERE '.$where.' ORDER BY id ASC LIMIT '.$offset.','.$perPage.' LOCK IN SHARE MODE');
        $items=[];while ($row=$db->fetch_array($query)) $items[]=$row;
        return ['items'=>$items,'total'=>$total,'page'=>$page,'perPage'=>$perPage];
    }
    $where = ['uid=' . (int)$uid];
    $entityFilter = (string)($filters['entity'] ?? '');
    if ($entityFilter !== '') {
        $entityFilter = af_advancedinventory_normalize_entity($entityFilter);
        $where[] = "entity='" . $db->escape_string($entityFilter) . "'";
    }
    $sheetMode = strtolower(trim((string)($filters['sheet_mode'] ?? '')));
    if ($sheetMode === '' && !empty($filters['arpg_ui_only'])) {
        $sheetMode = af_advinv_resolve_owner_sheet_mode($uid);
    }
    $activeSubtype = af_advinv_resolve_active_subfilter($entityFilter, (string)($filters['subtype'] ?? 'all'), $uid, $sheetMode);
    if (!empty($filters['_owned_talent_view']) && $entityFilter==='abilities') {
        $where[]="subtype='talent' AND kb_type='arpg_talent'";
    } elseif ($activeSubtype !== 'all') {
        $where[] = "subtype='" . $db->escape_string($activeSubtype) . "'";
    } elseif ($entityFilter !== '' && !empty($filters['arpg_ui_only']) && $sheetMode === 'arpg') {
        $hiddenSubtypes = af_advinv_arpg_hidden_inventory_subtypes($entityFilter);
        $excludedSubtypes = array_map([$db, 'escape_string'], $hiddenSubtypes);
        if ($excludedSubtypes) {
            $where[] = "subtype NOT IN ('" . implode("','", $excludedSubtypes) . "')";
        }
    }
    if (($filters['search'] ?? '') !== '') {
        $like = $db->escape_string_like((string)$filters['search']);
        $where[] = "(title LIKE '%{$like}%' OR kb_key LIKE '%{$like}%')";
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)$db->fetch_field($db->simple_select(AF_ADVINV_TABLE_ITEMS, 'COUNT(*) AS c', $whereSql), 'c');
    $offset = ($page - 1) * $perPage;
    $items = [];
    $q = $db->simple_select(AF_ADVINV_TABLE_ITEMS, '*', $whereSql, ['order_by' => 'updated_at', 'order_dir' => 'DESC', 'limit' => $perPage, 'start' => $offset]);
    while ($row = $db->fetch_array($q)) { $items[] = $row; }

    $enrich = (bool)($filters['enrich'] ?? false);
    if ($enrich) {
        $items = af_advinv_enrich_items_from_kb($items);
    }

    af_advinv_debug_log('af_inv_get_items', [
        'uid' => (int)$uid,
        'filters' => $filters,
        'where' => $whereSql,
        'table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS,
        'total' => $total,
        'rows' => count($items),
        'enrich' => $enrich ? 1 : 0,
    ]);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'perPage' => $perPage];
}

function af_inv_user_can_view(int $viewerUid, int $ownerUid): bool
{
    global $mybb;
    if ($ownerUid <= 0) { return false; }
    if ($viewerUid === $ownerUid && $ownerUid > 0) { return true; }
    if (af_advancedinventory_user_is_staff()) { return true; }
    $allowed = af_advancedinventory_parse_groups_csv((string)($mybb->settings['af_advancedinventory_view_groups'] ?? ''));
    return $viewerUid > 0 && (bool)array_intersect($allowed, af_advancedinventory_user_group_ids());
}

function af_advancedinventory_user_is_staff(): bool
{
    return af_advancedinventory_user_can_manage();
}

function af_advancedinventory_parse_groups_csv(string $csv): array
{
    $groups = [];
    foreach (explode(',', $csv) as $part) {
        $id = (int)trim((string)$part);
        if ($id > 0) {
            $groups[$id] = $id;
        }
    }

    return array_values($groups);
}

function af_advancedinventory_user_group_ids(): array
{
    global $mybb;

    $groups = [];
    $usergroup = (int)($mybb->user['usergroup'] ?? 0);
    if ($usergroup > 0) {
        $groups[$usergroup] = $usergroup;
    }

    $additionalGroups = af_advancedinventory_parse_groups_csv((string)($mybb->user['additionalgroups'] ?? ''));
    foreach ($additionalGroups as $gid) {
        $groups[(int)$gid] = (int)$gid;
    }

    return array_values($groups);
}

function af_advancedinventory_user_can_manage(): bool
{
    global $mybb;
    $allowed = af_advancedinventory_parse_groups_csv((string)($mybb->settings['af_advancedinventory_manage_groups'] ?? '3,4,6'));
    return (bool)array_intersect($allowed, af_advancedinventory_user_group_ids());
}

function af_inv_can_manage_owner(int $viewerUid, int $ownerUid): bool
{
    if ($viewerUid > 0 && $viewerUid === $ownerUid) { return true; }
    return af_advancedinventory_user_can_manage();
}

function af_inv_legacy_support_slot_map(): array
{
    return [
        'consumable_1' => 'support_1',
        'consumable_2' => 'support_2',
    ];
}

function af_inv_default_support_slots(): array
{
    return [
        'support_1' => ['title_ru' => 'Быстрый слот 1', 'title_en' => 'Support slot 1', 'sortorder' => 10],
        'support_2' => ['title_ru' => 'Быстрый слот 2', 'title_en' => 'Support slot 2', 'sortorder' => 20],
        'support_3' => ['title_ru' => 'Быстрый слот 3', 'title_en' => 'Support slot 3', 'sortorder' => 30],
        'support_4' => ['title_ru' => 'Быстрый слот 4', 'title_en' => 'Support slot 4', 'sortorder' => 40],
    ];
}

function af_inv_support_slots(): array
{
    global $mybb;

    $raw = (string)($mybb->settings['af_advancedinventory_support_slots_json'] ?? '');
    $decoded = af_advancedinventory_decode_assoc($raw);
    if (!is_array($decoded) || array_values($decoded) !== $decoded) {
        $decoded = [];
    }

    $slots = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $slotCode = trim((string)($row['slot_code'] ?? $row['code'] ?? ''));
        if ($slotCode === '') {
            continue;
        }
        $titleRu = trim((string)($row['title_ru'] ?? $row['title'] ?? ''));
        $titleEn = trim((string)($row['title_en'] ?? $row['title'] ?? ''));
        $title = $titleRu !== '' ? $titleRu : ($titleEn !== '' ? $titleEn : $slotCode);
        $slots[$slotCode] = [
            'slot_code' => $slotCode,
            'title' => $title,
            'title_ru' => $titleRu,
            'title_en' => $titleEn,
            'sortorder' => (int)($row['sortorder'] ?? $row['sort_order'] ?? 0),
        ];
    }

    foreach (af_inv_default_support_slots() as $slotCode => $config) {
        if (!isset($slots[$slotCode])) {
            $titleRu = (string)($config['title_ru'] ?? $slotCode);
            $titleEn = (string)($config['title_en'] ?? $slotCode);
            $slots[$slotCode] = [
                'slot_code' => $slotCode,
                'title' => $titleRu !== '' ? $titleRu : $titleEn,
                'title_ru' => $titleRu,
                'title_en' => $titleEn,
                'sortorder' => (int)($config['sortorder'] ?? 0),
            ];
        }
    }

    foreach (af_inv_legacy_support_slot_map() as $legacyCode => $slotCode) {
        if (!isset($slots[$slotCode])) {
            $slots[$slotCode] = [
                'slot_code' => $slotCode,
                'title' => 'Быстрый слот ' . preg_replace('~^support_~', '', $slotCode),
                'title_ru' => 'Быстрый слот ' . preg_replace('~^support_~', '', $slotCode),
                'title_en' => 'Support slot ' . preg_replace('~^support_~', '', $slotCode),
                'sortorder' => (int)preg_replace('~\D+~', '', $slotCode) * 10,
            ];
        }
        $slots[$slotCode]['legacy_slot'] = $legacyCode;
    }

    uasort($slots, static function (array $a, array $b): int {
        $sort = ((int)($a['sortorder'] ?? 0)) <=> ((int)($b['sortorder'] ?? 0));
        return $sort !== 0 ? $sort : strcmp((string)$a['slot_code'], (string)$b['slot_code']);
    });

    return $slots;
}

function af_inv_support_slot_labels(): array
{
    $labels = [];
    foreach (af_inv_support_slots() as $slotCode => $slot) {
        $labels[$slotCode] = (string)($slot['title'] ?? $slotCode);
    }
    return $labels;
}

function af_inv_support_bindings(int $uid): array
{
    global $db;
    $out = [];
    if ($uid <= 0 || !$db->table_exists('af_advinv_support_slots')) {
        return $out;
    }
    $q = $db->simple_select('af_advinv_support_slots', '*', 'uid=' . (int)$uid, ['order_by' => 'sortorder ASC, slot_code ASC']);
    while ($row = $db->fetch_array($q)) {
        $out[(string)$row['slot_code']] = $row;
    }
    return $out;
}

function af_inv_find_support_slot_by_item(array $bindings, int $itemId): string
{
    foreach ($bindings as $slotCode => $row) {
        if ((int)($row['item_id'] ?? 0) === $itemId) {
            return (string)$slotCode;
        }
    }
    return '';
}

function af_inv_is_consumable_item(array $item): bool
{
    return trim((string)($item['subtype'] ?? '')) === 'consumable';
}

function af_inv_map_legacy_support_slot(string $slot): string
{
    $slot = trim($slot);
    $map = af_inv_legacy_support_slot_map();
    return $map[$slot] ?? $slot;
}

function af_inv_equipment_slots(): array
{
    return [
        'head' => 'Голова',
        'body' => 'Тело',
        'hands' => 'Руки',
        'legs' => 'Ноги',
        'feet' => 'Ступни',
        'back' => 'Спина',
        'belt' => 'Пояс',
        'weapon_mainhand' => 'Основная рука',
        'weapon_offhand' => 'Вторая рука',
        'weapon_twohand' => 'Двуручное',
        'weapon_melee' => 'Ближний бой',
        'weapon_ranged' => 'Дальний бой',
        'ammo' => 'Боеприпасы',
        'gear' => 'Снаряжение',
        'ring_1' => 'Кольцо I',
        'ring_2' => 'Кольцо II',
        'amulet' => 'Амулет',
        'accessory_1' => 'Аксессуар 1',
        'accessory_2' => 'Аксессуар 2',
        'artifact' => 'Артефакт',
    ] + af_inv_support_slot_labels();
}

function af_inv_get_equipped(int $uid): array
{
    global $db;
    $out = [];
    if (!$db->table_exists('af_advinv_equipped')) { return $out; }
    $q = $db->simple_select('af_advinv_equipped', '*', 'uid=' . $uid);
    while ($row = $db->fetch_array($q)) {
        $out[(string)$row['equip_slot']] = $row;
    }
    return $out;
}

function af_inv_get_item_for_owner(int $ownerUid, int $itemId): array
{
    global $db;

    $ownerUid = (int)$ownerUid;
    $itemId = (int)$itemId;
    if ($ownerUid <= 0 || $itemId <= 0) {
        return [];
    }

    $row = (array)$db->fetch_array(
        $db->simple_select(
            AF_ADVINV_TABLE_ITEMS,
            '*',
            'id=' . $itemId . ' AND uid=' . $ownerUid,
            ['limit' => 1]
        )
    );

    if (!$row) {
        return [];
    }

    $items = af_advinv_enrich_items_from_kb([$row]);
    return (array)($items[0] ?? $row);
}

function af_inv_find_equipped_slot_by_item(array $equipped, int $itemId): string
{
    $itemId = (int)$itemId;
    if ($itemId <= 0) {
        return '';
    }

    foreach ($equipped as $slotCode => $row) {
        if ((int)($row['item_id'] ?? 0) === $itemId) {
            return (string)$slotCode;
        }
    }

    return '';
}

/** Read authored ARPG subtype, never the inventory category or display name. */
function af_inv_arpg_accessory_kind(array $item): ?string
{
    if (($item['kb_type'] ?? '') !== 'arpg_item') return null;
    $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
    $rules = $meta['rules']['rules'] ?? $meta['rules'] ?? [];
    $kind = $rules['item_kind'] ?? $rules['item']['item_kind'] ?? null;
    if ($kind !== 'accessory') return null;
    $subtype = $rules['subtype'] ?? $rules['item']['subtype'] ?? null;
    return in_array($subtype, ['ring','amulet'], true) ? $subtype : 'other';
}

/** Compatibility for reading retained bindings only. New writes use candidate slots. */
function af_inv_equipped_slot_allowed(array $item, string $slot): bool
{
    $kind = af_inv_arpg_accessory_kind($item);
    return in_array($slot, af_inv_candidate_slots_for_item($item), true)
        || (in_array($kind, ['ring','amulet'], true) && in_array($slot, ['accessory_1','accessory_2'], true));
}

function af_inv_legacy_accessory_position(string $slot, array $item): string
{
    if (!in_array($slot, ['accessory_1','accessory_2'], true)) return $slot;
    return match (af_inv_arpg_accessory_kind($item)) {
        'ring' => $slot === 'accessory_1' ? 'ring_1' : 'ring_2',
        'amulet' => 'amulet',
        default => $slot,
    };
}

function af_inv_candidate_slots_for_item(array $item): array
{
    if (($item['subtype'] ?? null) === 'implant') return [];
    $entity = af_advancedinventory_normalize_entity((string)($item['entity'] ?? ''));
    if ($entity !== 'equipment') {
        return [];
    }

    $accessory = af_inv_arpg_accessory_kind($item);
    if ($accessory === 'ring') return ['ring_1', 'ring_2'];
    if ($accessory === 'amulet') return ['amulet'];

    $knownSlots = af_inv_equipment_slots();
    $meta = af_advinv_decode_meta_json((string)($item['meta_json'] ?? ''));
    $rulesItem = is_array($meta['rules']['item'] ?? null) ? (array)$meta['rules']['item'] : [];
    $result = [];

    $allowArpgAccessorySlots = $accessory === 'other' || ($item['kb_type'] ?? '') !== 'arpg_item';
    $pushSlot = static function (string $rawSlot) use (&$result, $knownSlots, $allowArpgAccessorySlots): void {
        $slot = mb_strtolower(trim($rawSlot));
        if ($slot === '') {
            return;
        }

        if ($slot === 'accessory') {
            if (isset($knownSlots['accessory_1'])) {
                $result['accessory_1'] = 'accessory_1';
            }
            if (isset($knownSlots['accessory_2'])) {
                $result['accessory_2'] = 'accessory_2';
            }
            return;
        }

        $aliases = [
            'mainhand'      => 'weapon_mainhand',
            'main_hand'     => 'weapon_mainhand',
            'weapon'        => 'weapon_mainhand',
            'offhand'       => 'weapon_offhand',
            'off_hand'      => 'weapon_offhand',
            'ammo'          => 'ammo',
            'body'          => 'body',
            'head'          => 'head',
            'hands'         => 'hands',
            'legs'          => 'legs',
            'feet'          => 'feet',
            'artifact'      => 'artifact',
            'accessory_1'   => 'accessory_1',
            'accessory_2'   => 'accessory_2',
            'consumable'    => 'support_1',
            'consumable_1'  => 'support_1',
            'consumable_2'  => 'support_2',
        ];

        $slot = $aliases[$slot] ?? $slot;
        if (!isset($knownSlots[$slot]) || (!$allowArpgAccessorySlots && in_array($slot, ['ring_1','ring_2','amulet'], true))) {
            return;
        }

        $result[$slot] = $slot;
    };

    $paths = [
        'rules.item.equip.slot',
        'rules.item.equip.slots',
        'rules.item.slot',
        'equip.slot',
        'equip.slots',
        'slot',
    ];

    if ($accessory === 'other') $paths[] = 'rules.equip_slot';
    foreach ($paths as $path) {
        $cursor = $meta;
        $ok = true;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                $ok = false;
                break;
            }
            $cursor = $cursor[$segment];
        }

        if (!$ok) {
            continue;
        }

        if (is_array($cursor)) {
            foreach ($cursor as $slotValue) {
                $pushSlot((string)$slotValue);
            }
        } else {
            $pushSlot((string)$cursor);
        }
    }

    if (!$result && mb_strtolower(trim((string)($rulesItem['item_kind'] ?? ''))) === 'unique') {
        $uniqueRole = mb_strtolower(trim((string)($rulesItem['unique_role'] ?? $rulesItem['unique_base_kind'] ?? '')));
        if ($uniqueRole !== '') {
            $pushSlot((string)($rulesItem['equip']['slot'] ?? ''));
            foreach ((array)($rulesItem['equip']['slots'] ?? []) as $slotValue) {
                $pushSlot((string)$slotValue);
            }
            if (!$result) {
                $roleFallback = [
                    'weapon' => ['weapon_mainhand', 'weapon_offhand'],
                    'armor' => ['body', 'head', 'hands', 'legs', 'feet', 'back', 'belt'],
                    'artifact' => ['artifact'],
                    'gear' => ['gear', 'accessory'],
                    'accessory' => ['accessory_1', 'accessory_2'],
                    'ammo' => ['ammo'],
                    'consumable' => ['support_1', 'support_2', 'support_3', 'support_4'],
                ];
                foreach ((array)($roleFallback[$uniqueRole] ?? []) as $slotValue) {
                    $pushSlot((string)$slotValue);
                }
            }
        }
    }

    if ($result || $accessory === 'other') {
        return array_values($result);
    }

    $subtype = mb_strtolower(trim((string)($item['subtype'] ?? '')));
    if ($subtype === '') {
        $subtype = af_advinv_classify_equipment_from_kb_meta($meta, (string)($item['kb_type'] ?? 'item'));
    }

    switch ($subtype) {
        case 'weapon':
            $pushSlot('weapon_mainhand');
            $pushSlot('weapon_offhand');
            break;

        case 'armor':
            $pushSlot('body');
            break;

        case 'gear':
            $pushSlot('gear');
            $pushSlot('accessory_1');
            $pushSlot('accessory_2');
            break;

        case 'ammo':
            $pushSlot('ammo');
            break;

        case 'consumable':
            foreach (array_keys(af_inv_support_slots()) as $supportSlotCode) {
                $pushSlot($supportSlotCode);
            }
            break;

        case 'augmentations':
            $pushSlot('artifact');
            break;
    }

    return array_values($result);
}

function af_advinv_export_charactersheet_equipment_state(int $uid): array
{
    $items = [];
    $equipped = [];
    $groups = [
        'armor' => ['title' => 'Броня и экипировка', 'slots' => []],
        'weapon' => ['title' => 'Оружие', 'slots' => []],
        'support' => ['title' => 'Быстрые слоты', 'slots' => []],
    ];

    if ($uid <= 0) {
        return ['items' => [], 'equipped' => [], 'groups' => $groups];
    }

    $allowedSubtypes = ['weapon', 'armor', 'ammo', 'consumable', 'gear', 'artifact'];
    $allItems = (array)(af_inv_get_items($uid, ['entity' => 'equipment', 'page' => 1, 'per_page' => 500, 'enrich' => true])['items'] ?? []);
    $equippedRows = af_inv_get_equipped($uid);
    $supportBindings = af_inv_support_bindings($uid);
    $slotLabels = af_inv_equipment_slots();

    foreach ($allItems as $item) {
        if (!is_array($item)) {
            continue;
        }

        $subtype = trim((string)($item['subtype'] ?? ''));
        if ($subtype === '') {
            $subtype = af_advinv_classify_equipment_from_kb_meta(
                af_advinv_decode_meta_json((string)($item['meta_json'] ?? '')),
                (string)($item['kb_type'] ?? 'item')
            );
        }
        if (!in_array($subtype, $allowedSubtypes, true)) {
            continue;
        }

        $itemId = (int)($item['id'] ?? 0);
        $equippedSlot = af_inv_find_equipped_slot_by_item($equippedRows, $itemId);
        if ($equippedSlot === '' && $subtype === 'consumable') {
            $equippedSlot = af_inv_find_support_slot_by_item($supportBindings, $itemId);
        }

        $candidateSlots = af_inv_candidate_slots_for_item($item);
        $items[] = [
            'id' => $itemId,
            'subtype' => $subtype,
            'title' => (string)($item['appearance_title'] ?? $item['title'] ?? $item['kb_key'] ?? 'Предмет'),
            'description' => (string)($item['description'] ?? ''),
            'short_description' => (string)($item['short_description'] ?? ''),
            'qty' => max(1, (int)($item['qty'] ?? 1)),
            'icon' => (string)($item['appearance_preview_image'] ?? $item['icon'] ?? ''),
            'kb_type' => (string)($item['kb_type'] ?? 'item'),
            'kb_key' => (string)($item['kb_key'] ?? ''),
            'candidate_slots' => array_values($candidateSlots),
            'equipped_slot' => $equippedSlot,
            'equipped_slot_label' => (string)($slotLabels[$equippedSlot] ?? $equippedSlot),
            'meta_json' => (string)($item['meta_json'] ?? ''),
        ];
    }

    foreach ($equippedRows as $slotCode => $row) {
        $item = af_inv_get_item_for_owner($uid, (int)($row['item_id'] ?? 0));
        if (!$item) {
            continue;
        }
        $subtype = trim((string)($item['subtype'] ?? ''));
        if ($subtype === '') {
            $subtype = af_advinv_classify_equipment_from_kb_meta(
                af_advinv_decode_meta_json((string)($item['meta_json'] ?? '')),
                (string)($item['kb_type'] ?? 'item')
            );
        }
        if (!in_array($subtype, ['weapon', 'armor', 'ammo', 'gear', 'artifact'], true)) {
            continue;
        }

        $groupKey = in_array($subtype, ['gear', 'artifact'], true) ? 'support' : $subtype;
        $equipped[$slotCode] = [
            'slot' => (string)$slotCode,
            'slot_label' => (string)($slotLabels[$slotCode] ?? $slotCode),
            'group' => $groupKey,
            'title' => (string)($item['appearance_title'] ?? $item['title'] ?? $item['kb_key'] ?? 'Предмет'),
            'description' => (string)($item['short_description'] ?? $item['description'] ?? ''),
            'icon' => (string)($item['appearance_preview_image'] ?? $item['icon'] ?? ''),
            'item_id' => (int)($item['id'] ?? 0),
            'kb_type' => (string)($item['kb_type'] ?? 'item'),
            'kb_key' => (string)($item['kb_key'] ?? ''),
            'subtype' => $subtype,
            'display_slot' => af_inv_legacy_accessory_position((string)$slotCode, $item),
        ];
    }

    foreach ($supportBindings as $slotCode => $binding) {
        $item = af_inv_get_item_for_owner($uid, (int)($binding['item_id'] ?? 0));
        if (!$item || !af_inv_is_consumable_item($item)) {
            continue;
        }
        $equipped[$slotCode] = [
            'slot' => (string)$slotCode,
            'slot_label' => (string)($slotLabels[$slotCode] ?? $slotCode),
            'group' => 'support',
            'title' => (string)($item['appearance_title'] ?? $item['title'] ?? $item['kb_key'] ?? 'Предмет'),
            'description' => (string)($item['short_description'] ?? $item['description'] ?? ''),
            'icon' => (string)($item['appearance_preview_image'] ?? $item['icon'] ?? ''),
            'item_id' => (int)($item['id'] ?? 0),
            'kb_type' => (string)($item['kb_type'] ?? 'item'),
            'kb_key' => (string)($item['kb_key'] ?? ''),
            'subtype' => 'consumable',
        ];
    }

    $armorSlots = ['head', 'body', 'back', 'hands', 'legs', 'feet', 'belt', 'artifact', 'ring_1', 'ring_2', 'amulet', 'accessory_1', 'accessory_2', 'gear'];
    $weaponSlots = ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged', 'ammo'];
    foreach ($equipped as $slotCode => $slotItem) {
        $slotCode = (string)$slotCode;
        $groupKey = 'support';
        if (in_array($slotCode, $armorSlots, true)) {
            $groupKey = 'armor';
        } elseif (in_array($slotCode, $weaponSlots, true)) {
            $groupKey = 'weapon';
        }
        $slotItem['group'] = $groupKey;
        $groups[$groupKey]['slots'][$slotCode] = $slotItem;
    }

    return ['items' => $items, 'equipped' => $equipped, 'groups' => $groups];
}

function af_advinv_export_charactersheet_augmentations_inventory(int $uid): array
{
    if ($uid <= 0) {
        return [];
    }

    $out = [];
    $allItems = (array)(af_inv_get_items($uid, ['entity' => 'equipment', 'page' => 1, 'per_page' => 500, 'enrich' => true])['items'] ?? []);
    foreach ($allItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $subtype = trim((string)($item['subtype'] ?? ''));
        if ($subtype === '') {
            $subtype = af_advinv_classify_equipment_from_kb_meta(
                af_advinv_decode_meta_json((string)($item['meta_json'] ?? '')),
                (string)($item['kb_type'] ?? 'item')
            );
        }
        if ($subtype !== 'augmentations') {
            continue;
        }
        $out[] = $item;
    }

    return $out;
}

function af_advancedinventory_normalize_entity(string $entity): string
{
    $entity = trim($entity);
    if ($entity !== '' && af_advinv_entity_exists($entity)) {
        return $entity;
    }

    $tabs = af_advancedinventory_tabs(false);
    if ($tabs) {
        return (string)array_key_first($tabs);
    }

    return $entity;
}

function af_advinv_entities_sql_list(): string
{
    global $db;
    $values = [];
    foreach (array_keys(af_advancedinventory_tabs(false)) as $entity) {
        $values[] = "'" . $db->escape_string((string)$entity) . "'";
    }
    if (!$values) {
        return "''";
    }
    return implode(', ', $values);
}

function af_advinv_entity_exists(string $entity): bool
{
    global $db;
    static $all = null;

    if ($all === null) {
        $all = [];
        if ($db->table_exists(AF_ADVINV_TABLE_ENTITIES)) {
            $q = $db->simple_select(AF_ADVINV_TABLE_ENTITIES, 'entity');
            while ($row = $db->fetch_array($q)) {
                $slug = trim((string)($row['entity'] ?? ''));
                if ($slug !== '') {
                    $all[$slug] = true;
                }
            }
        }
    }

    return isset($all[$entity]);
}

function af_advinv_get_entities(bool $enabledOnly = true): array
{
    global $db, $mybb;
    static $cache = [];

    $cacheKey = $enabledOnly ? 'enabled' : 'all';
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $entities = [];
    if ($db->table_exists(AF_ADVINV_TABLE_ENTITIES)) {
        $where = $enabledOnly ? 'enabled=1' : '';
        $q = $db->simple_select(AF_ADVINV_TABLE_ENTITIES, '*', $where, ['order_by' => 'sortorder,entity', 'order_dir' => 'ASC']);
        while ($row = $db->fetch_array($q)) {
            $slug = trim((string)($row['entity'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $titleRu = trim((string)($row['title_ru'] ?? ''));
            $titleEn = trim((string)($row['title_en'] ?? ''));
            $entities[$slug] = [
                'entity' => $slug,
                'title' => $titleRu !== '' ? $titleRu : ($titleEn !== '' ? $titleEn : $slug),
                'title_ru' => $titleRu,
                'title_en' => $titleEn,
                'renderer' => trim((string)($row['renderer'] ?? 'generic')),
                'settings_json' => (string)($row['settings_json'] ?? ''),
                'enabled' => (int)($row['enabled'] ?? 0),
            ];
        }
    }

    $cache[$cacheKey] = $entities;
    return $entities;
}

function af_advinv_get_entity_by_slug(string $entity): array
{
    $all = af_advinv_get_entities(false);
    return (array)($all[$entity] ?? []);
}

function af_advinv_get_entity_filters(string $entity): array
{
    global $db;
    static $cache = [];

    if (isset($cache[$entity])) {
        return $cache[$entity];
    }

    $filters = [];
    $seenCodes = [];
    if ($db->table_exists(AF_ADVINV_TABLE_ENTITY_FILTERS)) {
        $q = $db->simple_select(
            AF_ADVINV_TABLE_ENTITY_FILTERS,
            'id,code,title_ru,title_en,sortorder,enabled,match_json',
            "entity='" . $db->escape_string($entity) . "' AND enabled=1",
            ['order_by' => 'sortorder,id', 'order_dir' => 'ASC']
        );
        while ($row = $db->fetch_array($q)) {
            $code = trim((string)($row['code'] ?? ''));
            $code = $entity === 'customization' ? af_advinv_normalize_customization_subtype($code) : $code;
            if ($code === '' || $code === 'all' || isset($seenCodes[$code])) {
                continue;
            }
            $seenCodes[$code] = true;
            $titleRu = trim((string)($row['title_ru'] ?? ''));
            $titleEn = trim((string)($row['title_en'] ?? ''));
            $filters[] = [
                'code' => $code,
                'title' => $titleRu !== '' ? $titleRu : ($titleEn !== '' ? $titleEn : $code),
                'title_ru' => $titleRu,
                'title_en' => $titleEn,
                'sortorder' => (int)($row['sortorder'] ?? 0),
                'match' => af_advancedinventory_decode_assoc((string)($row['match_json'] ?? '')),
            ];
        }
    }

    $cache[$entity] = $filters;
    return $filters;
}

function af_advinv_render_entity_tab(string $entity, int $ownerUid, string $sub, int $page, bool $ajax, string $search = '', string $sheetMode = ''): string
{
    return af_advinv_render_entity_generic($entity, $ownerUid, $sub, $page, $ajax, $search, $sheetMode);
}

function af_advinv_render_entity_generic(string $entity, int $ownerUid, string $sub, int $page, bool $ajax, string $search = '', string $sheetMode = ''): string
{
    global $mybb, $lang;
    $entity = af_advancedinventory_normalize_entity($entity);
    if ($sheetMode === '' && in_array($entity, ['equipment', 'abilities'], true)) {
        $sheetMode = af_advinv_resolve_owner_sheet_mode($ownerUid);
    }
    $talentView=af_advinv_talent_view($entity,$sub);
    if (!$talentView) $sub=af_advinv_resolve_active_subfilter($entity,$sub,$ownerUid,$sheetMode);
    $arpgRestrictedUi = strtolower(trim($sheetMode)) === 'arpg'
        && (bool)af_advinv_arpg_hidden_inventory_subtypes($entity);

    $filters = [
        'entity' => $entity,
        'subtype' => $sub,
        'page' => max(1, $page),
        'search' => $search,
        'sheet_mode' => $sheetMode,
        'arpg_ui_only' => $arpgRestrictedUi,
        '_owned_talent_view'=>$talentView,
    ];

    $data = af_inv_get_items($ownerUid, array_merge($filters, ['enrich' => true]));
    $items = (array)($data['items'] ?? []);
    $canManage = !$talentView && af_advancedinventory_user_can_manage();
    $canEditOwner = !$talentView && af_inv_can_manage_owner((int)($mybb->user['uid'] ?? 0), $ownerUid);
    $equipped = $entity === 'equipment' ? af_inv_get_equipped($ownerUid) : [];
    $wallet = af_advinv_wallet_payload($ownerUid);

    $filterButtons = af_advinv_render_subfilter_links(
        $entity,
        $ownerUid,
        $sub,
        af_advancedinventory_subfilters($entity, $ownerUid, $sheetMode),
        $sheetMode
    );

    if ($entity==='abilities' && $sheetMode==='arpg' && af_advinv_talent_view($entity,'talent')) {
        $url=af_advancedinventory_url('entity',['uid'=>$ownerUid,'entity'=>$entity,'sub'=>'talent','mode'=>$sheetMode,'ajax'=>1]);
        $filterButtons.='<a class="af-inv-subfilter'.($talentView?' is-active':'').'" href="'.htmlspecialchars_uni($url).'">'
            .htmlspecialchars_uni((string)($lang->af_advancedinventory_talent_view ?? 'Owned talents')).'</a>';
    }

    $selectedItemId = !empty($items) ? (int)($items[0]['id'] ?? 0) : 0;
    $hiddenPostKey = htmlspecialchars_uni((string)$mybb->post_code);
    $apiBase = af_advancedinventory_url('', [], false);

    $html = '';
    $html .= '<div class="af-inv-entity-page" data-entity="' . htmlspecialchars_uni($entity) . '">';
    $html .= '<input type="hidden" name="my_post_key" value="' . $hiddenPostKey . '">';
    $html .= '<div class="af-inv-subfilters">' . $filterButtons . '</div>';
    $html .= '<div class="af-inv-api"'
        . ' data-api-base="' . htmlspecialchars_uni($apiBase) . '"'
        . ' data-owner="' . (int)$ownerUid . '"'
        . ' data-can-manage="' . ($canManage ? '1' : '0') . '"'
        . ' data-can-edit="' . ($canEditOwner ? '1' : '0') . '"'
        . ' data-wallet-balance="' . htmlspecialchars_uni((string)($wallet['balance_major'] ?? '0')) . '"'
        . ' data-wallet-symbol="' . htmlspecialchars_uni((string)($wallet['currency_symbol'] ?? '₡')) . '"></div>';
    $html .= af_advinv_render_workspace($entity, $items, $selectedItemId, $canManage, $canEditOwner, $equipped, $data, $ownerUid, $sub, $search);
    $html .= '</div>';

    return $html;
}

function af_advinv_render_workspace(string $entity, array $items, int $selectedItemId, bool $canManage, bool $canEditOwner, array $equipped, array $data = [], int $ownerUid = 0, string $sub = 'all', string $search = ''): string
{
    if ($entity === 'abilities') {
        return af_advinv_render_abilities_workspace($entity, $items, $data, $ownerUid, $sub, $search, $canManage, $canEditOwner, $equipped);
    }

    require_once __DIR__.'/modules/Implants.php';
    $items = af_advinv_mark_implant_cards($items,$ownerUid);
    $html = '<div class="af-inv-workspace" data-entity="' . htmlspecialchars_uni($entity) . '">';
    $html .= '<div class="af-inv-slots-pane">';
    if ($canManage) {
        $html .= '<div class="af-inv-bulk-toolbar" data-af-bulk-toolbar>'
            . '<label class="af-inv-bulk-toggle"><input type="checkbox" data-af-bulk-select-all> Выбрать все</label>'
            . '<button type="button" class="af-inv-action" data-action="bulk_delete" data-af-bulk-delete-btn disabled="disabled">Удалить выбранные</button>'
            . '<span class="af-inv-bulk-count" data-af-bulk-count>Выбрано: 0</span>'
            . '</div>';
    }
    $html .= af_advinv_render_slot_grid($items, $selectedItemId, $equipped, $canManage);
    $html .= '</div>';
    $html .= '<div class="af-inv-preview-pane">';
    $html .= af_advinv_render_preview_stack($items, $selectedItemId, $canManage, $canEditOwner, $equipped);
    $html .= '</div>';
    $html .= '</div>';
    return $html;
}

function af_advinv_render_abilities_workspace(string $entity, array $items, array $data, int $ownerUid, string $sub, string $search, bool $canManage, bool $canEditOwner, array $equipped): string
{
    $page = max(1, (int)($data['page'] ?? 1));
    $perPage = max(1, (int)($data['perPage'] ?? 24));
    $total = max(0, (int)($data['total'] ?? 0));
    $pages = max(1, (int)ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }

    $selectedItemId = !empty($items) ? (int)($items[0]['id'] ?? 0) : 0;

    $html = '<div class="af-inv-abilities" data-entity="' . htmlspecialchars_uni($entity) . '">';
    $html .= '<form class="af-inv-abilities__search" method="get" action="' . htmlspecialchars_uni(af_advancedinventory_url('entity', [], false)) . '" data-af-inv-search-form="1">';
    $html .= '<input type="hidden" name="action" value="entity">';
    $html .= '<input type="hidden" name="uid" value="' . (int)$ownerUid . '">';
    $html .= '<input type="hidden" name="entity" value="' . htmlspecialchars_uni($entity) . '">';
    $html .= '<input type="hidden" name="sub" value="' . htmlspecialchars_uni($sub) . '">';
    $html .= '<input type="text" name="search" value="' . htmlspecialchars_uni($search) . '" placeholder="Поиск способности…">';
    $html .= '<button type="submit" class="af-inv-action">Найти</button>';
    $html .= '</form>';
    $html .= '<div class="af-inv-workspace af-inv-workspace--abilities" data-entity="abilities">';
    $html .= '<div class="af-inv-slots-pane af-inv-abilities-list-pane">';
    $html .= af_advinv_render_abilities_list($items, $selectedItemId);
    $html .= '</div>';
    $html .= '<div class="af-inv-preview-pane af-inv-abilities-preview-pane">';
    $html .= af_advinv_render_abilities_preview_stack($items, $selectedItemId, $canManage, $canEditOwner, $equipped);
    $html .= '</div>';
    $html .= '</div>';
    $html .= af_advinv_render_abilities_pagination($ownerUid, $entity, $sub, $search, $page, $pages, $total);
    $html .= '</div>';

    return $html;
}

function af_advinv_render_slot_grid(array $items, int $selectedItemId, array $equipped, bool $canManage): string
{
    if (!$items) {
        return '<div class="af-inv-empty">В этом разделе пока пусто.</div>';
    }

    $equippedByItem = [];
    foreach ($equipped as $slotCode => $row) {
        $itemId = (int)($row['item_id'] ?? 0);
        if ($itemId > 0) {
            $equippedByItem[$itemId] = (string)$slotCode;
        }
    }

    $activeMapByUid = [];
    $html = '<div class="af-inv-slot-grid">';

    foreach ($items as $item) {
        $itemId = (int)($item['id'] ?? 0);
        $kbKey = trim((string)($item['kb_key'] ?? ''));

        $appearanceInfo = af_advinv_resolve_appearance_item($item);
        $appearanceMeta = is_array($appearanceInfo['appearance_meta'] ?? null)
            ? (array)$appearanceInfo['appearance_meta']
            : [];

        $isVisual = !empty($item['is_visual_item'])
            || !empty($appearanceInfo['is_visual_item'])
            || trim((string)($appearanceInfo['source_type'] ?? '')) === 'appearance'
            || strpos($kbKey, 'appearance:') === 0
            || !empty($appearanceMeta);

        $appearanceTarget = trim((string)($item['appearance_target'] ?? ($appearanceInfo['target_key'] ?? ($appearanceMeta['target_key'] ?? ''))));

        $isActive = !empty($item['appearance_is_active']);
        if ($isVisual && !$isActive && $appearanceTarget !== '') {
            $uid = (int)($item['uid'] ?? 0);
            if ($uid > 0) {
                if (!isset($activeMapByUid[$uid])) {
                    $activeMapByUid[$uid] = af_advinv_active_appearance_map($uid);
                }
                $activeTarget = (array)($activeMapByUid[$uid][$appearanceTarget] ?? []);
                $isActive = ((int)($activeTarget['item_id'] ?? 0) === $itemId);
            }
        }

        $title = trim((string)($item['appearance_title'] ?? ($appearanceMeta['title'] ?? ($item['title'] ?? 'Предмет'))));
        if ($title === '') {
            $title = $kbKey !== '' ? $kbKey : 'Предмет';
        }

        $icon = trim((string)($item['appearance_preview_image'] ?? ($appearanceMeta['preview_image'] ?? ($item['icon'] ?? ''))));
        $qty = max(1, (int)($item['qty'] ?? 1));
        $equippedSlot = (string)($equippedByItem[$itemId] ?? '');
        $isSelected = $selectedItemId > 0 && $selectedItemId === $itemId;

        $classes = ['af-inv-slot'];
        if ($isSelected) {
            $classes[] = 'is-selected';
        }
        if ($isVisual) {
            $classes[] = 'is-appearance';
        }
        if ($isActive) {
            $classes[] = 'is-active';
        }
        if ($equippedSlot !== '') {
            $classes[] = 'is-equipped';
        }

        $iconHtml = $icon !== ''
            ? '<img src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($title) . '" loading="lazy">'
            : '<span class="af-inv-slot__placeholder">?</span>';

        $badgeHtml = $qty > 1 ? '<span class="af-inv-slot__badge">' . $qty . '</span>' : '';
        $stateMark = '';
        if ($equippedSlot !== '') {
            $stateMark = '<span class="af-inv-slot__state">E</span>';
        } elseif ($isActive) {
            $stateMark = '<span class="af-inv-slot__state">A</span>';
        }

        $checkbox = '';
        if ($canManage) {
            $checkbox = '<label class="af-inv-slot__bulk"><input type="checkbox" data-af-bulk-item value="' . $itemId . '" aria-label="Выбрать слот ' . htmlspecialchars_uni($title) . '"></label>';
        }

        $html .= '<button type="button" class="' . htmlspecialchars_uni(implode(' ', $classes)) . '"'
            . ' data-item-select="' . $itemId . '"'
            . ' data-item-id="' . $itemId . '"'
            . ' aria-label="' . htmlspecialchars_uni($title) . '">'
            . '<span class="af-inv-slot__icon">' . $iconHtml . '</span>'
            . $badgeHtml
            . $stateMark
            . $checkbox
            . '</button>';
    }

    $html .= '</div>';
    return $html;
}

function af_advinv_render_preview_stack(array $items, int $selectedItemId, bool $canManage, bool $canEditOwner, array $equipped): string
{
    if (!$items) {
        return '<div class="af-inv-preview-card is-active"><div class="af-inv-empty">Выбери раздел с предметами или купи что-нибудь в магазине.</div></div>';
    }

    $html = '';
    foreach ($items as $index => $item) {
        $itemId = (int)($item['id'] ?? 0);
        $active = ($selectedItemId > 0 ? $selectedItemId === $itemId : $index === 0);
        $html .= af_advinv_render_preview_card($item, $active, $canManage, $canEditOwner, $equipped);
    }

    return $html;
}

function af_advinv_render_preview_card(array $item, bool $active, bool $canManage, bool $canEditOwner, array $equipped): string
{
    global $mybb;

    $itemId = (int)($item['id'] ?? 0);
    $itemOwnerUid = (int)($item['uid'] ?? 0);
    $kbKey = trim((string)($item['kb_key'] ?? ''));

    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    $appearanceMeta = is_array($appearanceInfo['appearance_meta'] ?? null)
        ? (array)$appearanceInfo['appearance_meta']
        : [];

    $isVisual = !empty($item['is_visual_item'])
        || !empty($appearanceInfo['is_visual_item'])
        || trim((string)($appearanceInfo['source_type'] ?? '')) === 'appearance'
        || strpos($kbKey, 'appearance:') === 0
        || !empty($appearanceMeta);

    $appearanceTarget = trim((string)($item['appearance_target'] ?? ($appearanceInfo['target_key'] ?? ($appearanceMeta['target_key'] ?? ''))));
    $appearanceSlug = trim((string)($item['appearance_slug'] ?? ($appearanceMeta['slug'] ?? '')));
    $appearancePresetId = (int)($item['appearance_preset_id'] ?? ($appearanceInfo['preset_id'] ?? ($appearanceMeta['preset_id'] ?? 0)));
    $isThreadAppearance = ($appearanceTarget === 'apui_thread_pack');

    $title = trim((string)($item['appearance_title'] ?? ($appearanceMeta['title'] ?? ($item['title'] ?? 'Предмет'))));
    if ($title === '') {
        $title = $kbKey !== '' ? $kbKey : 'Предмет';
    }

    $icon = trim((string)($item['appearance_preview_image'] ?? ($appearanceMeta['preview_image'] ?? ($item['icon'] ?? ''))));
    $qty = max(1, (int)($item['qty'] ?? 1));
    $subtype = trim((string)($item['subtype'] ?? ''));

    $isActiveAppearance = !empty($item['appearance_is_active']);
    if ($isVisual && !$isActiveAppearance && $appearanceTarget !== '') {
        $uid = (int)($item['uid'] ?? 0);
        if ($uid > 0) {
            $activeMap = af_advinv_active_appearance_map($uid);
            $activeTarget = (array)($activeMap[$appearanceTarget] ?? []);
            $isActiveAppearance = (((int)($activeTarget['preset_id'] ?? 0) > 0 && (int)($activeTarget['preset_id'] ?? 0) === $appearancePresetId) || ((int)($activeTarget['item_id'] ?? 0) === $itemId));
        }
    }

    $sale = af_advinv_item_sale_profile($item);

    $slotCandidates = af_inv_candidate_slots_for_item($item);
    $equippedSlot = af_inv_find_equipped_slot_by_item($equipped, $itemId);
    $slotLabels = af_inv_equipment_slots();

    $classes = ['af-inv-preview-card'];
    if ($active) {
        $classes[] = 'is-active';
    }

    $metaRows = [];
    if ($subtype !== '') {
        $metaRows[] = ['Тип', $subtype];
    }
    if ($kbKey !== '') {
        $metaRows[] = ['Ключ', $kbKey];
    }
    if ($isVisual && $appearancePresetId > 0) {
        $metaRows[] = ['Preset', '#' . $appearancePresetId];
    }
    if ($isThreadAppearance) {
        $metaRows[] = ['Применение', 'Выбор доступен только при создании темы или редактировании первого поста'];
    }
    if ($isVisual && $appearanceSlug !== '') {
        $metaRows[] = ['Slug', $appearanceSlug];
    }
    if ($isVisual && $appearanceTarget !== '') {
        $metaRows[] = ['Target', $appearanceTarget];
    }
    if ($equippedSlot !== '') {
        $metaRows[] = ['Надето', (string)($slotLabels[$equippedSlot] ?? $equippedSlot)];
    } elseif ($slotCandidates) {
        $defaultSlot = (string)$slotCandidates[0];
        $metaRows[] = ['Слот', (string)($slotLabels[$defaultSlot] ?? $defaultSlot)];
    }
    if (!empty($sale['price_each_minor'])) {
        $metaRows[] = ['Цена магазина / шт.', (string)$sale['price_each_major'] . ' ' . (string)$sale['currency_symbol']];
        $metaRows[] = ['Продажа / шт. (80%)', (string)$sale['sell_each_major'] . ' ' . (string)$sale['currency_symbol']];
        if ($qty > 1) {
            $metaRows[] = ['Продажа за весь стак', (string)$sale['sell_total_major'] . ' ' . (string)$sale['currency_symbol']];
        }
    }

    $statusHtml = '';
    if ($isVisual) {
        $statusHtml = '<div class="af-inv-preview-status ' . ($isActiveAppearance ? 'is-active' : 'is-inactive') . '">'
            . ($isActiveAppearance ? 'Пресет активен' : 'Пресет не активен')
            . '</div>';
    } elseif ($equippedSlot !== '') {
        $statusHtml = '<div class="af-inv-preview-status is-active">' . (af_inv_is_consumable_item($item) ? 'Назначен в быстрый слот' : 'Предмет надет') . '</div>';
    } elseif ($slotCandidates) {
        $statusHtml = '<div class="af-inv-preview-status is-inactive">' . (af_inv_is_consumable_item($item) ? 'Предмет готов к быстрому слоту' : 'Предмет готов к экипировке') . '</div>';
    }

    if (isset($item['implant_state'])) {
        $statusHtml .= '<div class="af-inv-card-status">'
            .htmlspecialchars_uni(af_advinv_implant_label($item['implant_state'])).'</div>';
    }
    $actions = af_advinv_render_item_action_controls($item, $canManage, $canEditOwner, $equipped);

    $iconHtml = $icon !== ''
        ? '<img src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($title) . '" loading="lazy">'
        : '<div class="af-inv-card__placeholder">?</div>';

    $metaHtml = '';
    if ($metaRows) {
        $metaHtml .= '<dl class="af-inv-preview-meta">';
        foreach ($metaRows as $row) {
            $metaHtml .= '<dt>' . htmlspecialchars_uni((string)$row[0]) . '</dt><dd>' . htmlspecialchars_uni((string)$row[1]) . '</dd>';
        }
        $metaHtml .= '</dl>';
    }

    return '<section class="' . htmlspecialchars_uni(implode(' ', $classes)) . '" data-preview-item="' . $itemId . '"' . ($active ? '' : ' hidden="hidden"') . '>'
        . '<div class="af-inv-preview-media">' . $iconHtml . '</div>'
        . '<div class="af-inv-preview-body">'
        . '<h3 class="af-inv-preview-title">' . htmlspecialchars_uni($title) . '</h3>'
        . '<div class="af-inv-preview-qty">Количество: x' . $qty . '</div>'
        . $statusHtml
        . $metaHtml
        . '<div class="af-inv-card-actions af-inv-preview-actions">' . $actions . '</div>'
        . '</div>'
        . '</section>';
}

function af_advinv_render_item_action_controls(array $item, bool $canManage, bool $canEditOwner, array $equipped): string
{
    global $mybb;

    if (isset($item['implant_state']) && $item['implant_state'] !== 'detached') return '';
    $itemId = (int)($item['id'] ?? 0);
    $itemOwnerUid = (int)($item['uid'] ?? 0);
    $qty = max(1, (int)($item['qty'] ?? 1));
    $sale = af_advinv_item_sale_profile($item);

    $appearanceInfo = af_advinv_resolve_appearance_item($item);
    $appearanceMeta = is_array($appearanceInfo['appearance_meta'] ?? null)
        ? (array)$appearanceInfo['appearance_meta']
        : [];
    $kbKey = trim((string)($item['kb_key'] ?? ''));
    $isVisual = !empty($item['is_visual_item'])
        || !empty($appearanceInfo['is_visual_item'])
        || trim((string)($appearanceInfo['source_type'] ?? '')) === 'appearance'
        || strpos($kbKey, 'appearance:') === 0
        || !empty($appearanceMeta);

    $appearanceTarget = trim((string)($item['appearance_target'] ?? ($appearanceInfo['target_key'] ?? ($appearanceMeta['target_key'] ?? ''))));
    $appearancePresetId = (int)($item['appearance_preset_id'] ?? ($appearanceInfo['preset_id'] ?? ($appearanceMeta['preset_id'] ?? 0)));
    $isThreadAppearance = ($appearanceTarget === 'apui_thread_pack');
    $isActiveAppearance = !empty($item['appearance_is_active']);
    if ($isVisual && !$isActiveAppearance && $appearanceTarget !== '') {
        $uid = (int)($item['uid'] ?? 0);
        if ($uid > 0) {
            $activeMap = af_advinv_active_appearance_map($uid);
            $activeTarget = (array)($activeMap[$appearanceTarget] ?? []);
            $isActiveAppearance = (((int)($activeTarget['preset_id'] ?? 0) > 0 && (int)($activeTarget['preset_id'] ?? 0) === $appearancePresetId) || ((int)($activeTarget['item_id'] ?? 0) === $itemId));
        }
    }

    $slotCandidates = af_inv_candidate_slots_for_item($item);
    $equippedSlot = af_inv_find_equipped_slot_by_item($equipped, $itemId);
    $actions = '';

    if ($canEditOwner) {
        if ($isVisual) {
            if ($isThreadAppearance) {
                $actions .= '<div class="af-inv-card-status is-inactive">Пресет темы выбирается только в форме создания темы или при редактировании первого поста.</div>';
            } else {
                $actions .= '<button type="button" class="af-inv-action" data-af-appearance-apply-btn data-item-id="' . $itemId . '"' . ($isActiveAppearance ? ' disabled="disabled"' : '') . '>Активировать</button>';
                $actions .= '<form method="post" action="' . htmlspecialchars_uni(af_advancedinventory_url('api_appearance_unapply')) . '" class="af-inv-inline-form" data-af-appearance-unapply-form>'
                    . '<input type="hidden" name="uid" value="' . $itemOwnerUid . '">'
                    . '<input type="hidden" name="target_key" value="' . htmlspecialchars_uni($appearanceTarget) . '">'
                    . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '">'
                    . '<button type="submit" class="af-inv-action" data-af-appearance-unapply-btn data-target-key="' . htmlspecialchars_uni($appearanceTarget) . '"' . (!$isActiveAppearance ? ' disabled="disabled"' : '') . '>Снять</button>'
                    . '</form>';
            }
        } else {
            if ($equippedSlot !== '') {
                if (af_inv_is_consumable_item($item)) {
                    $actions .= '<button type="button" class="af-inv-action" data-action="unbind_support_slot" data-item-id="' . $itemId . '" data-slot-code="' . htmlspecialchars_uni($equippedSlot) . '">Убрать из быстрого слота</button>';
                } else {
                    $actions .= '<button type="button" class="af-inv-action" data-action="unequip" data-item-id="' . $itemId . '" data-equip-slot="' . htmlspecialchars_uni($equippedSlot) . '">Снять</button>';
                }
            } elseif ($slotCandidates) {
                $defaultSlot = (string)$slotCandidates[0];
                if (af_inv_is_consumable_item($item)) {
                    $actions .= '<button type="button" class="af-inv-action" data-action="bind_support_slot" data-item-id="' . $itemId . '" data-slot-code="' . htmlspecialchars_uni($defaultSlot) . '">В быстрый слот</button>';
                } else {
                    $actions .= '<button type="button" class="af-inv-action" data-action="equip" data-item-id="' . $itemId . '">Надеть</button>';
                }
            }
        }

        $actions .= '<button type="button" class="af-inv-action" data-action="sell" data-item-id="' . $itemId . '"' . (empty($sale['can_sell']) ? ' disabled="disabled"' : '') . '>Продать</button>';
    }

    if ($canManage || $canEditOwner) {
        $qtyInputValue = $canManage ? $qty : 1;
        $actions .= '<label class="af-inv-qty-wrap">Qty <input type="number" min="1" max="' . $qty . '" class="af-inv-qty" value="' . $qtyInputValue . '" data-max-qty="' . $qty . '"></label>';
    }

    if ($canManage) {
        $actions .= '<button type="button" class="af-inv-action" data-action="update" data-item-id="' . $itemId . '">Сохранить</button>';
        $actions .= '<button type="button" class="af-inv-action" data-action="delete" data-item-id="' . $itemId . '">Удалить</button>';
    }

    return $actions;
}

function af_advancedinventory_decode_assoc(string $json): array
{
    $decoded = @json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function af_advancedinventory_tabs(bool $enabledOnly = true): array
{
    $tabs = [];
    foreach (af_advinv_get_entities($enabledOnly) as $slug => $row) {
        $tabs[$slug] = (string)($row['title'] ?? $slug);
    }
    return $tabs;
}

function af_advancedinventory_subfilters(string $tab, int $ownerUid = 0, string $sheetMode = ''): array
{
    $filters = [];
    foreach (af_advinv_get_ui_subfilters($tab, $ownerUid, $sheetMode) as $row) {
        $filters[(string)$row['code']] = (string)$row['title'];
    }
    return $filters;
}

function af_advinv_render_tab_cards(array $items, bool $canManage, bool $allowEquipActions, array $equipped = []): string
{
    global $mybb;

    $rows = '';
    $slotLabels = af_inv_equipment_slots();

    foreach ($items as $item) {
        $itemId = (int)($item['id'] ?? 0);
        $itemOwnerUid = (int)($item['uid'] ?? 0);
        $qty = max(1, (int)($item['qty'] ?? 1));
        $title = trim((string)($item['appearance_title'] ?? ($item['title'] ?? '')));
        if ($title === '') {
            $title = trim((string)($item['kb_key'] ?? 'Предмет'));
        }

        $subtype = trim((string)($item['subtype'] ?? ''));
        $kbKey = trim((string)($item['kb_key'] ?? ''));
        $icon = trim((string)($item['appearance_preview_image'] ?? ($item['icon'] ?? '')));
        $iconHtml = $icon !== ''
            ? '<img src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($title) . '" loading="lazy">'
            : '<div class="af-inv-card__placeholder">?</div>';

        $isVisualItem = !empty($item['is_visual_item']);
        $cardClasses = ['af-inv-card'];
        $actions = '';
        $statusHtml = '';

        if ($isVisualItem) {
            $cardClasses[] = 'af-inv-card--appearance';

            $appearanceTarget = trim((string)($item['appearance_target'] ?? ''));
            $presetId = (int)($item['appearance_preset_id'] ?? 0);
            $presetSlug = trim((string)($item['appearance_slug'] ?? ''));
            $isActive = !empty($item['appearance_is_active']);

            $metaParts = [];
            if ($presetId > 0) {
                $metaParts[] = 'preset #' . $presetId;
            }
            if ($presetSlug !== '') {
                $metaParts[] = 'slug: ' . $presetSlug;
            }
            if ($appearanceTarget !== '') {
                $metaParts[] = 'target: ' . $appearanceTarget;
            }

            $statusHtml = '<div class="af-inv-card-status ' . ($isActive ? 'is-active' : 'is-inactive') . '">'
                . ($isActive ? 'Активен' : 'Не активен')
                . '</div>';

            if ($appearanceTarget === 'apui_thread_pack') {
                $statusHtml = '<div class="af-inv-card-status is-inactive">Пресет темы выбирается в newthread.php / editpost.php.</div>';
            } else {
                $actions .= '<button type="button" class="af-inv-action" data-af-appearance-apply-btn data-item-id="' . $itemId . '"' . ($isActive ? ' disabled="disabled"' : '') . '>Активировать</button>';
                $actions .= '<form method="post" action="' . htmlspecialchars_uni(af_advancedinventory_url('api_appearance_unapply')) . '" class="af-inv-inline-form" data-af-appearance-unapply-form>'
                    . '<input type="hidden" name="uid" value="' . $itemOwnerUid . '">'
                    . '<input type="hidden" name="target_key" value="' . htmlspecialchars_uni($appearanceTarget) . '">'
                    . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '">'
                    . '<button type="submit" class="af-inv-action" data-af-appearance-unapply-btn data-target-key="' . htmlspecialchars_uni($appearanceTarget) . '"' . (!$isActive ? ' disabled="disabled"' : '') . '>Снять</button>'
                    . '</form>';
            }
            $sale = af_advinv_item_sale_profile($item, 1);
            $actions .= '<button type="button" class="af-inv-action" data-action="sell" data-item-id="' . $itemId . '"' . (empty($sale['can_sell']) ? ' disabled="disabled"' : '') . '>Продать</button>';

            if ($canManage) {
                $actions .= '<button type="button" class="af-inv-action" data-action="delete" data-item-id="' . $itemId . '">Удалить</button>';
            }

            $rows .= '<article class="' . htmlspecialchars_uni(implode(' ', $cardClasses)) . '" data-item-id="' . $itemId . '" data-is-visual-item="1" data-appearance-target="' . htmlspecialchars_uni($appearanceTarget) . '" data-appearance-active="' . ($isActive ? '1' : '0') . '">'
                . '<div class="af-inv-card__media">' . $iconHtml . '</div>'
                . '<div class="af-inv-card-title">' . htmlspecialchars_uni($title) . '</div>'
                . '<div class="af-inv-card-meta">' . htmlspecialchars_uni(implode(' / ', $metaParts)) . '</div>'
                . '<div class="af-inv-card-qty">x' . $qty . '</div>'
                . $statusHtml
                . '<div class="af-inv-card-actions">' . $actions . '</div>'
                . '</article>';

            continue;
        }

        if ($allowEquipActions) {
            $slotCandidates = af_inv_candidate_slots_for_item($item);
            $equippedSlot = af_inv_find_equipped_slot_by_item($equipped, $itemId);

            if ($equippedSlot !== '') {
                $cardClasses[] = 'is-equipped';
                $slotLabel = (string)($slotLabels[$equippedSlot] ?? $equippedSlot);
                $statusHtml = '<div class="af-inv-card-status is-active">' . (af_inv_is_consumable_item($item) ? 'Быстрый слот: ' : 'Надето: ') . htmlspecialchars_uni($slotLabel) . '</div>';
                $actions .= af_inv_is_consumable_item($item)
                    ? '<button type="button" class="af-inv-action" data-action="unbind_support_slot" data-item-id="' . $itemId . '" data-slot-code="' . htmlspecialchars_uni($equippedSlot) . '">Убрать из быстрого слота</button>'
                    : '<button type="button" class="af-inv-action" data-action="unequip" data-item-id="' . $itemId . '" data-equip-slot="' . htmlspecialchars_uni($equippedSlot) . '">Снять</button>';
            } elseif ($slotCandidates) {
                $defaultSlot = (string)$slotCandidates[0];
                $slotLabel = (string)($slotLabels[$defaultSlot] ?? $defaultSlot);
                $statusHtml = '<div class="af-inv-card-status is-inactive">' . (af_inv_is_consumable_item($item) ? 'Быстрый слот: ' : 'Слот: ') . htmlspecialchars_uni($slotLabel) . '</div>';
                $actions .= af_inv_is_consumable_item($item)
                    ? '<button type="button" class="af-inv-action" data-action="bind_support_slot" data-item-id="' . $itemId . '" data-slot-code="' . htmlspecialchars_uni($defaultSlot) . '">В быстрый слот</button>'
                    : '<button type="button" class="af-inv-action" data-action="equip" data-item-id="' . $itemId . '">Надеть</button>';
            }
        }

        if ($canManage) {
            $actions .= '<button type="button" class="af-inv-action" data-action="delete" data-item-id="' . $itemId . '">Удалить</button>';
            $actions .= '<label class="af-inv-qty-wrap">Qty <input type="number" min="1" class="af-inv-qty" value="' . $qty . '"></label>';
            $actions .= '<button type="button" class="af-inv-action" data-action="update" data-item-id="' . $itemId . '">Сохранить</button>';
        }

        $metaParts = [];
        if ($subtype !== '') {
            $metaParts[] = $subtype;
        }
        if ($kbKey !== '') {
            $metaParts[] = $kbKey;
        }

        $rows .= '<article class="' . htmlspecialchars_uni(implode(' ', $cardClasses)) . '" data-item-id="' . $itemId . '">'
            . '<div class="af-inv-card__media">' . $iconHtml . '</div>'
            . '<div class="af-inv-card-title">' . htmlspecialchars_uni($title) . '</div>'
            . '<div class="af-inv-card-meta">' . htmlspecialchars_uni(implode(' / ', $metaParts)) . '</div>'
            . '<div class="af-inv-card-qty">x' . $qty . '</div>'
            . $statusHtml
            . '<div class="af-inv-card-actions">' . $actions . '</div>'
            . '</article>';
    }

    if ($rows === '') {
        $rows = '<div class="af-inv-empty">В этом разделе пока пусто.</div>';
    }

    return $rows;
}

function af_advinv_render_subfilter_links(string $tab, int $ownerUid, string $sub, array $subfilters, string $sheetMode = ''): string
{
    $current = $sub === '' ? 'all' : $sub;
    $sheetMode = af_advinv_normalize_sheet_mode($sheetMode);
    $filterButtons = '';
    foreach ($subfilters as $code => $title) {
        $isActive = ($code === $current) ? 'is-active' : '';
        $params = ['uid' => $ownerUid, 'entity' => $tab, 'sub' => $code, 'ajax' => 1];
        if ($sheetMode !== '') {
            $params['mode'] = $sheetMode;
        }
        $url = af_advancedinventory_url('entity', $params, true);
        $filterButtons .= '<a class="af-inv-subfilter ' . $isActive . '" href="' . $url . '">' . htmlspecialchars_uni($title) . '</a>';
    }
    return $filterButtons;
}

function af_advinv_render_abilities_list(array $items, int $selectedItemId): string
{
    if (!$items) {
        return '<div class="af-inv-empty af-inv-empty--abilities">Способностей пока нет.<span>Купите способность в магазине или измените фильтр поиска.</span></div>';
    }

    $rows = '<div class="af-inv-abilities-list">';
    foreach ($items as $item) {
        $itemId = (int)($item['id'] ?? 0);
        $isSelected = $selectedItemId > 0 && $selectedItemId === $itemId;
        $title = trim((string)($item['title'] ?? ''));
        if ($title === '') {
            $title = trim((string)($item['kb_key'] ?? 'Способность'));
        }
        $icon = trim((string)($item['appearance_preview_image'] ?? ($item['icon'] ?? '')));
        $summary = trim((string)($item['ability_summary'] ?? ($item['ability_short'] ?? $item['ability_description'] ?? '')));
        $subtype = trim((string)($item['subtype'] ?? ''));
        $qty = max(1, (int)($item['qty'] ?? 1));
        $rank = af_advinv_format_structured_value($item['ability_rank'] ?? '');
        $tradition = af_advinv_format_structured_value($item['ability_tradition'] ?? '');
        $school = af_advinv_format_structured_value($item['ability_school'] ?? '');
        $tags = array_values(array_filter([$subtype, $rank !== '' ? ('Ранг ' . $rank) : '', $tradition, $school], static function ($v) {
            return trim((string)$v) !== '';
        }));

        $rows .= '<button type="button" class="af-inv-ability-list-item' . ($isSelected ? ' is-selected' : '') . '" data-item-select="' . $itemId . '" data-item-id="' . $itemId . '" aria-pressed="' . ($isSelected ? 'true' : 'false') . '">';
        $rows .= '<div class="af-inv-ability-list-item__head">';
        $rows .= $icon !== ''
            ? '<img class="af-inv-ability-list-item__icon" src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($title) . '" loading="lazy">'
            : '<span class="af-inv-ability-list-item__icon is-empty">✦</span>';
        $rows .= '<div class="af-inv-ability-list-item__title-wrap"><strong>' . htmlspecialchars_uni($title) . '</strong>'
            . ($subtype !== '' ? '<div class="af-inv-ability-list-item__subtype">' . htmlspecialchars_uni($subtype) . '</div>' : '')
            . '</div>';
        if ($qty > 1) {
            $rows .= '<span class="af-inv-ability-list-item__qty">x' . $qty . '</span>';
        }
        $rows .= '</div>';
        if ($tags) {
            $rows .= '<div class="af-inv-ability-list-item__tags">';
            foreach ($tags as $tag) {
                $rows .= '<span>' . htmlspecialchars_uni((string)$tag) . '</span>';
            }
            $rows .= '</div>';
        }
        if ($summary !== '') {
            $rows .= '<div class="af-inv-ability-list-item__summary">' . htmlspecialchars_uni($summary) . '</div>';
        }
        $rows .= '</button>';
    }
    $rows .= '</div>';
    return $rows;
}

function af_advinv_render_abilities_cards(array $items): string
{
    $selectedItemId = !empty($items) ? (int)($items[0]['id'] ?? 0) : 0;
    return af_advinv_render_abilities_list($items, $selectedItemId);
}

function af_advinv_render_abilities_preview_stack(array $items, int $selectedItemId, bool $canManage = false, bool $canEditOwner = false, array $equipped = []): string
{
    if (!$items) {
        return '<div class="af-inv-preview-card is-active"><div class="af-inv-empty">Выберите способность слева.</div></div>';
    }

    $html = '';
    foreach ($items as $index => $item) {
        $itemId = (int)($item['id'] ?? 0);
        $active = ($selectedItemId > 0 ? $selectedItemId === $itemId : $index === 0);
        $title = trim((string)($item['title'] ?? ''));
        if ($title === '') {
            $title = trim((string)($item['kb_key'] ?? 'Способность'));
        }

        $icon = trim((string)($item['appearance_preview_image'] ?? ($item['icon'] ?? '')));
        $summary = trim((string)($item['ability_summary'] ?? ($item['ability_short'] ?? '')));
        $description = trim((string)($item['ability_description'] ?? ''));
        $subtype = trim((string)($item['subtype'] ?? ''));
        $cost = af_advinv_format_structured_value($item['ability_cost'] ?? '');
        $price = af_advinv_format_structured_value($item['ability_price'] ?? '');
        $cooldown = af_advinv_format_structured_value($item['ability_cooldown'] ?? '');
        $resource = af_advinv_format_structured_value($item['ability_resource'] ?? '');
        $rank = af_advinv_format_structured_value($item['ability_rank'] ?? '');
        $school = af_advinv_format_structured_value($item['ability_school'] ?? '');
        $tradition = af_advinv_format_structured_value($item['ability_tradition'] ?? '');

        $effects = array_values(array_filter(array_map(static function ($line) {
            return trim((string)$line);
        }, (array)($item['ability_effects'] ?? [])), static function ($line) {
            return $line !== '';
        }));
        $requirements = array_values(array_filter(array_map(static function ($line) {
            return trim((string)$line);
        }, (array)($item['ability_requirements'] ?? [])), static function ($line) {
            return $line !== '';
        }));

        $iconHtml = $icon !== ''
            ? '<img src="' . htmlspecialchars_uni($icon) . '" alt="' . htmlspecialchars_uni($title) . '" loading="lazy">'
            : '<div class="af-inv-card__placeholder">✦</div>';

        $metaRows = [];
        if ($subtype !== '') { $metaRows[] = ['Тип', $subtype]; }
        if ($cost !== '') { $metaRows[] = ['Стоимость', $cost]; }
        if ($resource !== '') { $metaRows[] = ['Ресурс', $resource]; }
        if ($cooldown !== '') { $metaRows[] = ['Перезарядка', $cooldown]; }
        if ($price !== '') { $metaRows[] = ['Цена', $price]; }
        if ($rank !== '') { $metaRows[] = ['Ранг', $rank]; }
        if ($school !== '') { $metaRows[] = ['Школа', $school]; }
        if ($tradition !== '') { $metaRows[] = ['Традиция', $tradition]; }

        $metaHtml = '';
        if ($metaRows) {
            $metaHtml .= '<dl class="af-inv-preview-meta">';
            foreach ($metaRows as $row) {
                $metaHtml .= '<dt>' . htmlspecialchars_uni((string)$row[0]) . '</dt><dd>' . htmlspecialchars_uni((string)$row[1]) . '</dd>';
            }
            $metaHtml .= '</dl>';
        }

        $effectsHtml = '';
        if ($effects) {
            $effectsHtml .= '<div class="af-inv-ability-preview__section"><h4>Эффекты</h4><ul>';
            foreach ($effects as $line) {
                $effectsHtml .= '<li>' . htmlspecialchars_uni($line) . '</li>';
            }
            $effectsHtml .= '</ul></div>';
        }

        $requirementsHtml = '';
        if ($requirements) {
            $requirementsHtml .= '<div class="af-inv-ability-preview__section"><h4>Ограничения и требования</h4><ul>';
            foreach ($requirements as $line) {
                $requirementsHtml .= '<li>' . htmlspecialchars_uni($line) . '</li>';
            }
            $requirementsHtml .= '</ul></div>';
        }

        $descriptionHtml = '';
        if ($summary !== '') {
            $descriptionHtml .= '<p class="af-inv-ability-preview__summary">' . htmlspecialchars_uni($summary) . '</p>';
        }
        if ($description !== '' && $description !== $summary) {
            $descriptionHtml .= '<div class="af-inv-ability-preview__description">' . nl2br(htmlspecialchars_uni($description)) . '</div>';
        }

        $actions = '';
        if ($canManage) {
            $actions = af_advinv_render_item_action_controls($item, $canManage, $canEditOwner, $equipped);
        }

        $actionsHtml = '<div class="af-inv-card-actions af-inv-preview-actions af-inv-ability-preview__actions" data-ability-actions="1">'
            . $actions
            . '<button type="button" class="af-inv-action" disabled="disabled">Бросок (скоро)</button>'
            . '<button type="button" class="af-inv-action" disabled="disabled">Расширенное действие (скоро)</button>'
            . '</div>';

        $html .= '<section class="af-inv-preview-card af-inv-ability-preview' . ($active ? ' is-active' : '') . '" data-preview-item="' . $itemId . '"' . ($active ? '' : ' hidden="hidden"') . '>'
            . '<div class="af-inv-preview-media">' . $iconHtml . '</div>'
            . '<div class="af-inv-preview-body">'
            . '<h3 class="af-inv-preview-title">' . htmlspecialchars_uni($title) . '</h3>'
            . $descriptionHtml
            . $metaHtml
            . $requirementsHtml
            . $effectsHtml
            . $actionsHtml
            . '</div>'
            . '</section>';
    }

    return $html;
}

function af_advinv_render_abilities_pagination(int $uid, string $entity, string $sub, string $search, int $page, int $pages, int $total): string
{
    if ($pages <= 1) {
        return '<div class="af-inv-abilities__pager-note">Найдено: ' . (int)$total . '</div>';
    }
    $html = '<div class="af-inv-abilities__pager">';
    for ($i = 1; $i <= $pages; $i++) {
        $active = $i === $page ? ' is-active' : '';
        $url = af_advancedinventory_url('entity', [
            'uid' => $uid,
            'entity' => $entity,
            'sub' => $sub,
            'search' => $search,
            'page' => $i,
            'ajax' => 1,
        ], true);
        $html .= '<a class="af-inv-subfilter' . $active . '" href="' . $url . '">' . $i . '</a>';
    }
    $html .= '</div>';
    return $html;
}

function af_advancedinventory_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function af_advancedinventory_templates_install_or_update(): void
{
    global $db;
    foreach (glob(AF_ADVINV_TPL_DIR . '*.html') ?: [] as $file) {
        $name = basename($file, '.html');
        $template = (string)file_get_contents($file);
        $row = ['title' => $db->escape_string($name), 'template' => $db->escape_string($template), 'sid' => -2, 'version' => '', 'dateline' => TIME_NOW];
        $tid = (int)$db->fetch_field($db->simple_select('templates', 'tid', "sid=-2 AND title='" . $db->escape_string($name) . "'", ['limit' => 1]), 'tid');
        if ($tid > 0) { $db->update_query('templates', $row, 'tid=' . $tid); } else { $db->insert_query('templates', $row); }
    }
}

function af_advancedinventory_ensure_setting_group(string $title, string $desc): int
{
    global $db;
    $gid = (int)$db->fetch_field($db->simple_select('settinggroups', 'gid', "name='af_advancedinventory'", ['limit' => 1]), 'gid');
    if ($gid > 0) { return $gid; }
    $disp = (int)$db->fetch_field($db->simple_select('settinggroups', 'MAX(disporder) AS m'), 'm') + 1;
    $db->insert_query('settinggroups', ['name' => 'af_advancedinventory', 'title' => $db->escape_string($title), 'description' => $db->escape_string($desc), 'disporder' => $disp, 'isdefault' => 0]);
    return (int)$db->insert_id();
}

function af_advancedinventory_ensure_setting(string $name, string $title, string $desc, string $code, string $value, int $order, int $gid, bool $preserveExisting = false): void
{
    global $db;
    $sid = (int)$db->fetch_field($db->simple_select('settings', 'sid', "name='" . $db->escape_string($name) . "'", ['limit' => 1]), 'sid');
    if ($sid > 0 && $preserveExisting) return;
    $row = ['name' => $db->escape_string($name), 'title' => $db->escape_string($title), 'description' => $db->escape_string($desc), 'optionscode' => $db->escape_string($code), 'value' => $db->escape_string($value), 'disporder' => $order, 'gid' => $gid, 'isdefault' => 0];
    if ($sid > 0) { $db->update_query('settings', $row, 'sid=' . $sid); } else { $db->insert_query('settings', $row); }
}

function af_advancedinventory_migrate_from_shop(): void
{
    af_advinv_maintenance_gate();
    global $db;
    if (!$db->table_exists(AF_ADVINV_TABLE_ITEMS)) { return; }
    $done = (string)$db->fetch_field($db->simple_select('datacache', 'cache', "title='af_advancedinventory_migrated'", ['limit' => 1]), 'cache');
    if ($done === '1') { return; }

    $migrated = 0;
    $sourceDetected = false;
    $kbCols = af_advinv_kb_cols();
    $kbIdExpr = $kbCols['id'] ?? 'id';
    $kbTypeExpr = $kbCols['type'] ?? "''";
    $kbKeyExpr = $kbCols['key'] ?? "''";
    $kbTitleRuExpr = $kbCols['title_ru'] ?: "''";
    $kbTitleEnExpr = $kbCols['title_en'] ?: "''";
    $kbTitleExpr = $kbCols['title'] ?: "''";
    $kbMetaExpr = $kbCols['meta_json'] ?: "''";

    af_advinv_debug_log('migration_start', [
        'new_table' => TABLE_PREFIX . AF_ADVINV_TABLE_ITEMS,
        'has_legacy_table' => $db->table_exists('af_shop_inventory_legacy') ? 1 : 0,
        'has_orders_table' => $db->table_exists('af_shop_orders') ? 1 : 0,
    ]);

    if ($db->table_exists('af_shop_inventory_legacy')) {
        $sourceDetected = true;
        $q = $db->query("SELECT l.uid, l.item_kind, l.slot_code, l.kb_id, l.qty, l.created_at, l.updated_at, "
            . $kbTypeExpr . " AS kb_type, "
            . $kbKeyExpr . " AS kb_key, "
            . $kbTitleRuExpr . " AS title_ru, "
            . $kbTitleEnExpr . " AS title_en, "
            . $kbTitleExpr . " AS title_plain, "
            . $kbMetaExpr . " AS meta_json "
            . "FROM " . TABLE_PREFIX . "af_shop_inventory_legacy l "
            . "LEFT JOIN " . af_advinv_kb_table_sql() . " e ON(e." . $kbIdExpr . "=l.kb_id)");
        while ($row = $db->fetch_array($q)) {
            $title = trim((string)($row['title_ru'] ?? ''));
            if ($title === '') { $title = trim((string)($row['title_en'] ?? '')); }
            if ($title === '') { $title = trim((string)($row['title_plain'] ?? '')); }
            $payload = [
                'entity' => (string)($row['slot_code'] ?? 'equipment'),
                'slot' => (string)($row['slot_code'] ?? 'equipment'),
                'subtype' => (string)($row['item_kind'] ?? ''),
                'kb_type' => (string)($row['kb_type'] ?? 'item'),
                'kb_key' => (string)($row['kb_key'] ?? ''),
                'title' => $title,
                'icon' => af_advinv_kb_extract_icon((string)($row['meta_json'] ?? '')),
                'qty' => (int)($row['qty'] ?? 1),
                'meta_json' => '',
            ];
            $newId = af_inv_add_item((int)$row['uid'], $payload);
            if ($newId > 0) {
                $migrated++;
            }
        }
        af_advinv_debug_log('migration_source_legacy', ['migrated_rows' => $migrated]);
    }

    if ($db->table_exists('af_shop_orders')) {
        $sourceDetected = true;
        $before = $migrated;
        $qOrders = $db->simple_select('af_shop_orders', 'order_id,uid, items_json', "status IN ('paid','completed','issued')", ['order_by' => 'order_id ASC']);
        while ($order = $db->fetch_array($qOrders)) {
            $uid = (int)($order['uid'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $items = json_decode((string)($order['items_json'] ?? ''), true);
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $newId = af_inv_add_item($uid, [
                    'entity' => (string)($item['entity'] ?? ($item['slot'] ?? 'equipment')),
                    'slot' => (string)($item['slot'] ?? ($item['entity'] ?? 'equipment')),
                    'subtype' => (string)($item['subtype'] ?? ''),
                    'kb_type' => (string)($item['kb_type'] ?? 'item'),
                    'kb_key' => (string)($item['kb_key'] ?? ''),
                    'title' => (string)($item['title'] ?? ''),
                    'icon' => (string)($item['icon'] ?? ''),
                    'qty' => max(1, (int)($item['qty'] ?? 1)),
                    'meta_json' => is_string($item['meta_json'] ?? null) ? (string)$item['meta_json'] : '',
                ]);
                if ($newId > 0) {
                    $migrated++;
                }
            }
        }
        af_advinv_debug_log('migration_source_orders', ['migrated_rows' => $migrated - $before]);
    }

    if (!$sourceDetected) {
        af_advinv_debug_log('migration_skipped_no_source', []);
        return;
    }

    if ($migrated <= 0) {
        af_advinv_debug_log('migration_skipped_no_rows', []);
        return;
    }

    $exists = (int)$db->fetch_field($db->simple_select('datacache', 'COUNT(*) AS c', "title='af_advancedinventory_migrated'"), 'c');
    if ($exists > 0) {
        $db->update_query('datacache', ['cache' => '1'], "title='af_advancedinventory_migrated'");
    } else {
        $db->insert_query('datacache', ['title' => 'af_advancedinventory_migrated', 'cache' => '1']);
    }
    af_advinv_debug_log('migration_done', ['migrated_total' => $migrated]);
}
