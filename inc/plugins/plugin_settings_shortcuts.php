<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function plugin_settings_shortcuts_load_language(): void
{
    global $lang;
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $previous = $lang->path;
    $lang->set_path(__DIR__.'/plugin_settings_shortcuts/install/languages');
    try {
        $lang->load('plugin_settings_shortcuts', false, true);
        $loaded = true;
    } finally {
        $lang->set_path($previous);
    }
}

function plugin_settings_shortcuts_info(): array
{
    global $lang;
    if (defined('IN_ADMINCP')) {
        plugin_settings_shortcuts_load_language();
    }
    $description = $lang->pss_description ?? 'Add shortcuts to settings in the MyBB plugin list.';
    if (plugin_settings_shortcuts_active() && is_super_admin($GLOBALS['mybb']->user['uid'])) {
        $description .= '<br /><a href="index.php?module=config-plugins&amp;action=pss_resources">'
            .htmlspecialchars_uni($lang->pss_resources ?? 'Plugin Settings Shortcuts resources').'</a>';
    }
    return [
        'name' => 'Plugin Settings Shortcuts',
        'description' => $description,
        'author' => 'CaptainPaws',
        'authorsite' => 'https://github.com/CaptainPaws',
        'version' => '2.1.1',
        'compatibility' => '18*',
        'codename' => 'plugin_settings_shortcuts',
    ];
}

function plugin_settings_shortcuts_is_installed(): bool
{
    return true;
}

function plugin_settings_shortcuts_resources_valid(): bool
{
    $source = __DIR__.'/plugin_settings_shortcuts/';
    $file = $source.'install/resources.php';
    $manifest = is_readable($file) ? require $file : null;
    if (($manifest['owner'] ?? null) !== 'plugin_settings_shortcuts' || $manifest['version'] !== '2.1.1') {
        return false;
    }
    foreach ($manifest['files'] as $path => $resource) {
        if (!is_readable($source.$path) || hash_file('sha256', $source.$path) !== $resource['sha256']) {
            return false;
        }
    }
    return true;
}

function plugin_settings_shortcuts_activate(): void
{
    if (!plugin_settings_shortcuts_resources_valid()) {
        plugin_settings_shortcuts_load_language();
        flash_message(htmlspecialchars_uni($GLOBALS['lang']->pss_resources_error
            ?? 'Restore the complete Plugin Settings Shortcuts package in inc/plugins/.'), 'error');
        admin_redirect('index.php?module=config-plugins');
    }
}

if (defined('IN_ADMINCP') && IN_ADMINCP) {
    $plugins->add_hook('admin_page_output_footer', 'plugin_settings_shortcuts_footer');
    $plugins->add_hook('admin_load', 'plugin_settings_shortcuts_manual');
}

function plugin_settings_shortcuts_active(): bool
{
    global $cache, $mybb;
    return defined('IN_ADMINCP') && IN_ADMINCP && empty($mybb->settings['no_plugins'])
        && isset($cache->read('plugins')['active']['plugin_settings_shortcuts']);
}

/** Plugins can register descriptors before the native list is rendered. */
function plugin_settings_shortcuts_register_routes(string $id, array $routes): void
{
    if (preg_match('/\A[a-z0-9_]+\z/D', $id)) {
        $GLOBALS['pss_declared_routes'][$id] = $routes;
    }
}

function plugin_settings_shortcuts_groups(): array
{
    global $db;
    static $groups = null;
    if ($groups !== null) {
        return $groups;
    }
    $groups = [];
    $query = $db->simple_select('settinggroups', 'gid,name,title', '', ['order_by' => 'disporder']);
    while ($group = $db->fetch_array($query)) {
        $groups[strtolower($group['name'])][] = $group;
    }
    return $groups;
}

function plugin_settings_shortcuts_label(array $descriptor): string
{
    global $lang;
    $languageKey = $descriptor['label_key'] ?? '';
    $translated = is_string($languageKey) && preg_match('/\A[a-z0-9_]+\z/D', $languageKey) ? ($lang->{$languageKey} ?? null) : null;
    $fallback = $lang->pss_settings ?? 'Settings';
    $label = $translated ?? $descriptor['label'] ?? $fallback;
    return is_string($label) ? $label : $fallback;
}

/** Validate a descriptor and resolve its current URL and ACP permission. */
function plugin_settings_shortcuts_route(array $descriptor, bool $checkPermission = true): ?array
{
    global $mybb, $cache;
    if (isset($descriptor['group'])) {
        $name = $descriptor['group'];
        if (!is_string($name) || !preg_match('/\A[a-z0-9_-]+\z/iD', $name)) {
            return null;
        }
        $rows = plugin_settings_shortcuts_groups()[strtolower($name)] ?? [];
        if (count($rows) !== 1 || ($checkPermission
            && !check_admin_permissions(['module' => 'config', 'action' => 'settings'], false))) {
            return null;
        }
        return [
            'url' => 'index.php?module=config-settings&action=change&gid='.(int)$rows[0]['gid'],
            'label' => $descriptor['label'] ?? $rows[0]['title'],
        ];
    }

    $url = $descriptor['url'] ?? null;
    if (!is_string($url)
        || !preg_match('~\Aindex\.php\?module=([a-z0-9_]+)(?:[-/]([a-z0-9_]+))?((?:&[a-z_]+=[a-z0-9_-]+)*)\z~iD', $url, $match)) {
        return null;
    }
    $module = strtolower($match[1]);
    $section = strtolower($match[2] === '' ? 'home' : $match[2]);
    $params = [];
    if ($match[3] !== '') {
        foreach (explode('&', substr($match[3], 1)) as $param) {
            [$key, $value] = explode('=', $param, 2);
            if (!in_array($key, ['action', 'af_view'], true) || isset($params[$key])) {
                return null;
            }
            $params[$key] = $value;
        }
    }
    if (isset($params['af_view']) && $module !== 'advancedfunctionality') {
        return null;
    }
    if (isset($params['action']) && preg_match('/\A(?:activate|deactivate|delete|remove|uninstall|install|execute|recover|discard|save|rebuild|update)(?:_|\z)/iD', $params['action'])) {
        return null;
    }

    if ($module === 'pluginloaderhub' && $section === 'home') {
        $acl = ($params['action'] ?? '') === 'settings' ? 'settings' : 'index';
        $allowed = (!$checkPermission || (function_exists('pluginloaderhub_admin_allowed') && pluginloaderhub_admin_allowed($acl)))
            && in_array($params['action'] ?? '', ['', 'index', 'settings'], true);
    } elseif ($module === 'advancedfunctionality' && $section === 'home') {
        $allowed = !isset($params['action']) && (!$checkPermission
            || (isset($cache->read('plugins')['active']['advancedfunctionality'])
                && is_file(MYBB_ADMIN_DIR.'modules/advancedfunctionality/module_meta.php')
                && check_admin_permissions(['module' => 'advancedfunctionality', 'action' => 'index'], false)));
    } elseif ($module === 'config' && $section === 'plugins' && ($params['action'] ?? '') === 'pss_routes') {
        $allowed = !$checkPermission || is_super_admin($mybb->user['uid']);
    } else {
        $metaPath = MYBB_ADMIN_DIR.'modules/'.$module.'/module_meta.php';
        if ($section === 'home' || !is_file($metaPath)) {
            return null;
        }
        require_once $metaPath;
        $permissions = $module.'_admin_permissions';
        $actions = function_exists($permissions) ? ($permissions()['permissions'] ?? []) : [];
        $allowed = isset($actions[$section]) && (!$checkPermission
            || check_admin_permissions(['module' => $module, 'action' => $section], false));
    }
    return $allowed ? ['url' => $url, 'label' => plugin_settings_shortcuts_label($descriptor)] : null;
}

function plugin_settings_shortcuts_links(array $ids, array $metadata = [], ?array &$diagnostics = null): array
{
    global $cache, $lang;
    if (!plugin_settings_shortcuts_active()) {
        return [];
    }
    plugin_settings_shortcuts_load_language();
    $manual = $cache->read('plugin_settings_shortcuts_routes')['routes'] ?? [];
    $registered = $GLOBALS['pss_declared_routes'] ?? [];
    $known = [
        'advancedfunctionality' => [['url' => 'index.php?module=advancedfunctionality', 'label_key' => 'pss_af']],
        'plugin_settings_shortcuts' => [['url' => 'index.php?module=config-plugins&action=pss_routes', 'label_key' => 'pss_routes']],
    ];
    if (function_exists('pluginloaderhub_active') && pluginloaderhub_active()) {
        $known['pluginloaderhub'] = pluginloaderhub_pss_routes();
    }
    $indexSource = __DIR__.'/plugin_settings_shortcuts/settings-index.php';
    if (is_readable($indexSource)) {
        require_once $indexSource;
    }
    $identities = [];
    foreach ($ids as $id) {
        if (is_string($id)) {
            $identities[strtolower($id)] = strtolower($id);
        }
    }
    $settingsAllowed = check_admin_permissions(['module' => 'config', 'action' => 'settings'], false);
    $result = [];
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_]+\z/D', $id)) {
            continue;
        }
        $key = strtolower($id);
        if ($key === 'pluginlibrary') {
            continue;
        }
        $declared = $metadata[$id]['pss_routes'] ?? $registered[$key] ?? [];
        if (is_array($declared) && $declared) {
            $descriptors = $declared;
        } elseif (!empty($manual[$key])) {
            $descriptors = $manual[$key];
        } else {
            $descriptors = [];
            if ($settingsAllowed && function_exists('pss_settings_matches')) {
                [$descriptors, $candidates] = pss_settings_matches($key, (string)($metadata[$id]['name'] ?? ''), $identities);
                if ($diagnostics !== null && $candidates) {
                    $diagnostics[$id] = $candidates;
                }
            }
            $descriptors = array_merge($descriptors, $known[$key] ?? []);
        }
        $links = [];
        foreach (array_slice($descriptors, 0, 20) as $descriptor) {
            if (!is_array($descriptor)) {
                continue;
            }
            $link = plugin_settings_shortcuts_route($descriptor);
            if ($link !== null && is_string($link['label'])) {
                $links[$link['url']] = $link;
            }
        }
        $result[$id] = array_values($links);
    }
    return $result;
}

function plugin_settings_shortcuts_footer(): void
{
    global $mybb, $lang, $a_plugins, $i_plugins, $page;
    if (!plugin_settings_shortcuts_active() || $page->active_module !== 'config' || $page->active_action !== 'plugins'
        || $mybb->get_input('action') !== '' || $mybb->get_input('module') !== 'config-plugins') {
        return;
    }
    $metadata = array_column(array_merge($a_plugins ?? [], $i_plugins ?? []), null, 'codename');
    $diagnostics = [];
    $links = plugin_settings_shortcuts_links(array_keys($metadata), $metadata, $diagnostics);
    $config = [
        'diagnostics' => $diagnostics,
        'ambiguous' => $lang->pss_ambiguous ?? 'Settings ownership could not be confirmed.',
        'library' => $lang->pss_library ?? 'Library available',
        'links' => $links, 'settings' => $lang->pss_settings ?? 'Settings',
        'groups' => $lang->pss_groups ?? '{1} settings links',
        'tables' => [
            ['title' => trim(strip_tags($lang->active_plugin)), 'ids' => array_column($a_plugins ?? [], 'codename')],
            ['title' => trim(strip_tags($lang->inactive_plugin)), 'ids' => array_column($i_plugins ?? [], 'codename')],
            ['title' => trim(strip_tags($lang->plugins)), 'ids' => []],
        ],
        'routeLabel' => $lang->pss_routes ?? 'Manage settings shortcuts',
        'routeEditor' => is_super_admin($mybb->user['uid']) ? 'index.php?module=config-plugins&action=pss_routes' : '',
    ];
    echo '<script type="application/json" id="pss-config">'
        .json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)
        .'</script><script src="../inc/plugins/plugin_settings_shortcuts/admin.js?v=2.1.1" defer></script>';
}

function plugin_settings_shortcuts_manual(): void
{
    global $mybb, $page, $lang, $cache;
    $action = $mybb->get_input('action');
    if ($page->active_module !== 'config' || $page->active_action !== 'plugins'
        || !in_array($action, ['pss_routes', 'pss_resources'], true) || !plugin_settings_shortcuts_active()) {
        return;
    }
    if (!is_super_admin($mybb->user['uid'])) {
        http_response_code(403);
        exit($lang->access_denied);
    }
    plugin_settings_shortcuts_load_language();
    if ($action === 'pss_resources') {
        $page->output_header($lang->pss_resources ?? 'Plugin Settings Shortcuts resources');
        if (plugin_settings_shortcuts_resources_valid()) {
            echo '<p>'.htmlspecialchars_uni($lang->pss_resources_ok).'</p>';
        } else {
            $page->output_error(htmlspecialchars_uni($lang->pss_resources_error
                ?? 'Restore the complete Plugin Settings Shortcuts package in inc/plugins/.'));
        }
        $page->output_footer();
        return;
    }
    if (!isset($lang->pss_routes)) {
        flash_message('Restore the Plugin Settings Shortcuts language resources in inc/plugins/.', 'error');
        admin_redirect('index.php?module=config-plugins');
    }
    $url = 'index.php?module=config-plugins&action=pss_routes';
    $routes = $cache->read('plugin_settings_shortcuts_routes')['routes'] ?? [];
    $revision = hash('sha256', serialize($routes));
    $text = json_encode((object)$routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $error = '';
    if ($mybb->request_method === 'post') {
        verify_post_check($mybb->get_input('my_post_key'));
        $text = $mybb->get_input('routes');
        try {
            if (!hash_equals($revision, $mybb->get_input('revision'))) {
                throw new InvalidArgumentException($lang->pss_stale);
            }
            $new = plugin_settings_shortcuts_parse_routes($text);
            $cache->update('plugin_settings_shortcuts_routes', ['routes' => $new]);
            flash_message(htmlspecialchars_uni($lang->pss_saved), 'success');
            admin_redirect($url);
        } catch (JsonException | InvalidArgumentException $exception) {
            $error = $exception instanceof JsonException ? $lang->pss_invalid : $exception->getMessage();
        }
    }
    $page->add_breadcrumb_item($lang->plugins, 'index.php?module=config-plugins');
    $page->add_breadcrumb_item($lang->pss_routes, $url);
    $page->output_header($lang->pss_routes);
    if ($error !== '') {
        $page->output_error(htmlspecialchars_uni($error));
    }
    $form = new Form(htmlspecialchars_uni($url), 'post');
    echo $form->generate_hidden_field('revision', $revision);
    $container = new FormContainer($lang->pss_routes);
    $container->output_row($lang->pss_routes, $lang->pss_routes_help,
        $form->generate_text_area('routes', $text, ['id' => 'pss_routes', 'rows' => 16, 'style' => 'width: 98%']), 'pss_routes');
    $container->end();
    $form->output_submit_wrapper([$form->generate_submit_button($lang->pss_save)]);
    $form->end();
    $page->output_footer();
}

function plugin_settings_shortcuts_parse_routes(string $text): array
{
    global $lang;
    if (strlen($text) > 32768 || !str_starts_with(ltrim($text), '{')) {
        throw new InvalidArgumentException($lang->pss_invalid);
    }
    $routes = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($routes) || count($routes) > 100) {
        throw new InvalidArgumentException($lang->pss_invalid);
    }
    foreach ($routes as $id => $descriptors) {
        if (!is_string($id) || !preg_match('/\A[a-z0-9_]+\z/D', $id) || !is_array($descriptors)
            || !array_is_list($descriptors) || count($descriptors) > 20) {
            throw new InvalidArgumentException($lang->pss_invalid);
        }
        foreach ($descriptors as $descriptor) {
            if (!is_array($descriptor) || array_diff(array_keys($descriptor), ['group', 'url', 'label'])
                || isset($descriptor['group']) === isset($descriptor['url'])
                || (isset($descriptor['label']) && (!is_string($descriptor['label']) || strlen($descriptor['label']) > 150))
                || plugin_settings_shortcuts_route($descriptor, false) === null) {
                throw new InvalidArgumentException($lang->pss_invalid);
            }
        }
    }
    return $routes;
}
