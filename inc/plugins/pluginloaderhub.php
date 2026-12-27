<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function pluginloaderhub_info(): array
{
    global $lang;
    if (defined('IN_ADMINCP')) {
        $lang->load('pluginloaderhub', false, true);
    }
    return [
        'name' => 'PluginLoaderHub',
        'description' => $lang->plhub_description ?? 'Deploy and manage external MyBB plugin packages.',
        'author' => 'CaptainPaws',
        'authorsite' => 'https://github.com/CaptainPaws',
        'version' => '2.0',
        'compatibility' => '18*',
        'codename' => 'pluginloaderhub',
    ];
}

function pluginloaderhub_activate(): void
{
    global $lang;
    $entry = defined('MYBB_ADMIN_DIR') ? MYBB_ADMIN_DIR.'modules/pluginloaderhub/index.php' : '';
    $source = $entry !== '' && is_readable($entry) ? file_get_contents($entry, false, null, 0, 4096) : false;
    if (!defined('IN_ADMINCP') || !is_string($source) || !str_contains($source, 'PLHub_Admin::dispatch()')
        || !function_exists('pluginloaderhub_admin_permissions')) {
        $lang->load('pluginloaderhub', false, true);
        flash_message($lang->plhub_ACP_FILES_REQUIRED ?? 'Deploy the PluginLoaderHub 2.0 ACP module before activation.', 'error');
        admin_redirect('index.php?module=config-plugins');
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
    return [
        ['url' => 'index.php?module=pluginloaderhub', 'label' => 'PluginLoaderHub', 'permission' => 'index'],
        ['url' => 'index.php?module=pluginloaderhub&action=settings', 'label_key' => 'plhub_settings', 'permission' => 'settings'],
    ];
}
