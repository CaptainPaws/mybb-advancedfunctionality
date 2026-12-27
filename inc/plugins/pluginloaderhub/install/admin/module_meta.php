<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

define('PLUGINLOADERHUB_ACP_VERSION', '2.1.0');

function pluginloaderhub_meta(): bool
{
    global $page;

    if (!function_exists('pluginloaderhub_admin_allowed') || !pluginloaderhub_admin_allowed('index')) {
        return false;
    }
    $page->add_menu_item('PluginLoaderHub', 'pluginloaderhub', 'index.php?module=pluginloaderhub', 70, []);
    return true;
}

function pluginloaderhub_action_handler(string $action): string
{
    global $page;
    $page->active_module = 'pluginloaderhub';
    $page->active_action = 'index';
    return 'index.php';
}

function pluginloaderhub_admin_permissions(): array
{
    global $lang;
    if (function_exists('pluginloaderhub_load_language')) {
        pluginloaderhub_load_language();
    }
    $permissions = [];
    foreach (['index', 'upload', 'preview', 'install', 'update', 'delete', 'rollback', 'settings', 'history'] as $key) {
        $label = 'plhub_permission_'.$key;
        $permissions[$key] = $lang->{$label} ?? $key;
    }
    return ['name' => 'PluginLoaderHub', 'permissions' => $permissions, 'disporder' => 70];
}
