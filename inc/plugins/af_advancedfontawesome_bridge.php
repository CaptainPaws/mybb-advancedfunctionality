<?php
/**
 * AF_AFO_BRIDGE_PLUGIN_v1
 * ACP bridge for AF Addon: AdvancedFontAwesome
 * Loads addon on ANY ACP pages (forum-management) to inject icon field + save it.
 */

if (!defined('IN_MYBB')) { die('No direct access'); }

// если AF_ADDONS не определён (в ACP так бывает), определим мягко — нам нужно лишь пройти guard в аддоне
if (!defined('AF_ADDONS')) { define('AF_ADDONS', 1); }

function af_advancedfontawesome_bridge_info()
{
    return [
        'name' => 'AF AdvancedFontAwesome Bridge',
        'description' => 'Bridge plugin to enable AdvancedFontAwesome on ACP forum-management pages.',
        'website' => '',
        'author' => 'AF',
        'authorsite' => '',
        'version' => '1.0.0',
        'compatibility' => '18*'
    ];
}

function af_advancedfontawesome_bridge_activate() {}
function af_advancedfontawesome_bridge_deactivate() {}

function af_advancedfontawesome_bridge_load_addon(): void
{
    static $loaded = false;
    if ($loaded) return;

    $file = MYBB_ROOT . 'inc/plugins/advancedfunctionality/addons/advancedfontawesome/advancedfontawesome.php';
    if (@file_exists($file)) {
        require_once $file;
        $loaded = true;
    }
}

function af_advancedfontawesome_bridge_init(): void
{
    global $plugins;

    // Важно: эти хуки должны быть зарегистрированы именно из обычного MyBB-плагина, который грузится в ACP всегда.
    $plugins->add_hook('admin_page_output_header', 'af_advancedfontawesome_bridge_admin_header');
    $plugins->add_hook('admin_forum_management_add_start', 'af_advancedfontawesome_bridge_save_add');
    $plugins->add_hook('admin_forum_management_edit_commit', 'af_advancedfontawesome_bridge_save_edit');
}

function af_advancedfontawesome_bridge_admin_header(): void
{
    global $mybb;

    af_advancedfontawesome_bridge_load_addon();

    if (!function_exists('af_afo_admin_page_output_header')) {
        return;
    }

    // фильтруем только forum-management add/edit
    $module = (string)$mybb->get_input('module');
    if ($module !== 'forum-management') return;

    $action = (string)$mybb->get_input('action');
    if ($action !== 'edit' && $action !== 'add') return;

    af_afo_admin_page_output_header();
}

function af_advancedfontawesome_bridge_save_add(): void
{
    af_advancedfontawesome_bridge_load_addon();
    if (function_exists('af_afo_admin_forum_save_add')) {
        af_afo_admin_forum_save_add();
    }
}

function af_advancedfontawesome_bridge_save_edit(): void
{
    af_advancedfontawesome_bridge_load_addon();
    if (function_exists('af_afo_admin_forum_save_edit')) {
        af_afo_admin_forum_save_edit();
    }
}