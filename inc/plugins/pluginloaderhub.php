<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

define('PLUGINLOADERHUB_VERSION', '2.2.0');

if (defined('IN_ADMINCP') && IN_ADMINCP) {
    // An inactive 1.2.0 router can still try to include this entry point itself.
    if (($GLOBALS['run_module'] ?? '') === 'pluginloaderhub' && !defined('PLUGINLOADERHUB_ACP_VERSION')) {
        http_response_code(403);
        exit('PluginLoaderHub: repair installation resources through the MyBB plugin list.');
    }
    $plugins->add_hook('admin_load', 'pluginloaderhub_install_route');
}

function pluginloaderhub_load_language(): void
{
    global $lang;
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $previous = $lang->path;
    $lang->set_path(__DIR__.'/pluginloaderhub/install/languages');
    try {
        $lang->load('pluginloaderhub', false, true);
        $loaded = true;
    } finally {
        $lang->set_path($previous);
    }
}

function pluginloaderhub_info(): array
{
    global $lang;
    if (defined('IN_ADMINCP')) {
        pluginloaderhub_load_language();
    }
    $description = $lang->plhub_description ?? 'Deploy and manage external MyBB plugin packages.';
    if (pluginloaderhub_active() && is_super_admin($GLOBALS['mybb']->user['uid'])) {
        $description .= '<br /><a href="index.php?module=config-plugins&amp;action=plhub_resources">'
            .htmlspecialchars_uni($lang->plhub_resources ?? 'PluginLoaderHub installation resources').'</a>';
    }
    return [
        'name' => 'PluginLoaderHub',
        'description' => $description,
        'author' => 'CaptainPaws',
        'authorsite' => 'https://github.com/CaptainPaws',
        'version' => PLUGINLOADERHUB_VERSION,
        'compatibility' => '18*',
        'codename' => 'pluginloaderhub',
    ];
}

function pluginloaderhub_is_installed(): bool
{
    return defined('MYBB_ADMIN_DIR') && is_file(MYBB_ADMIN_DIR.'modules/pluginloaderhub/module_meta.php');
}

function pluginloaderhub_install(): void
{
    pluginloaderhub_activate();
}

function pluginloaderhub_activate(): void
{
    require_once __DIR__.'/pluginloaderhub/install.php';
    PLHub_Install::activate();
}

function pluginloaderhub_uninstall(): void
{
    require_once __DIR__.'/pluginloaderhub/install.php';
    PLHub_Install::uninstall();
}

function pluginloaderhub_install_route(): void
{
    global $mybb, $page;
    if (!pluginloaderhub_active()) {
        return;
    }
    if ($page->active_module === 'config' && $page->active_action === 'plugins'
        && $mybb->get_input('action') === 'plhub_resources') {
        require_once __DIR__.'/pluginloaderhub/install.php';
        PLHub_Install::repair();
    }
    if ($page->active_module === 'pluginloaderhub' && !defined('PLUGINLOADERHUB_ACP_VERSION')) {
        if (is_super_admin($mybb->user['uid'])) {
            admin_redirect('index.php?module=config-plugins&action=plhub_resources');
        }
        http_response_code(403);
        exit('PluginLoaderHub: installation resources require repair.');
    }
}

function pluginloaderhub_deactivate(): void
{
    // Private package records and files are retained for a future activation.
}

function pluginloaderhub_active(): bool
{
    global $cache, $mybb;
    return defined('IN_ADMINCP') && IN_ADMINCP
        && empty($mybb->settings['no_plugins'])
        && isset($cache->read('plugins')['active']['pluginloaderhub']);
}

function pluginloaderhub_admin_allowed(string $action): bool
{
    global $mybb;
    return pluginloaderhub_active() && !empty($mybb->usergroup['cancp'])
        && (is_super_admin($mybb->user['uid'])
            || (!empty($mybb->admin['permissions']['pluginloaderhub']['index'])
                && !empty($mybb->admin['permissions']['pluginloaderhub'][$action])));
}

function pluginloaderhub_pss_routes(): array
{
    pluginloaderhub_load_language();
    return [
        ['url' => 'index.php?module=pluginloaderhub', 'label' => 'PluginLoaderHub', 'permission' => 'index'],
        ['url' => 'index.php?module=pluginloaderhub&action=settings', 'label_key' => 'plhub_settings', 'permission' => 'settings'],
    ];
}
