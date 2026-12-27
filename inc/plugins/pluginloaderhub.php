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
    if (!defined('IN_ADMINCP') || !is_file(MYBB_ADMIN_DIR.'modules/pluginloaderhub/module_meta.php')
        || !is_file(MYBB_ADMIN_DIR.'modules/pluginloaderhub/index.php')) {
        throw new RuntimeException('PLH_ACP_FILES_REQUIRED');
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
