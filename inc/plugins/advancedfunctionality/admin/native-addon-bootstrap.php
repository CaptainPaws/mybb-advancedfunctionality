<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

/** Bind only the add-on required by the resolved ACP route. */
function af_native_acp_bootstrap(array $active): void
{
    global $mybb, $page;

    if ($page->active_module === 'config' && $page->active_action === 'plugins'
        && $mybb->get_input('action') === '') {
        af_retire_afo_legacy_bridge($active);
    }

    if ($page->active_module !== 'forum' || $page->active_action !== 'management'
        || !in_array($mybb->get_input('action'), ['add', 'edit'], true)) {
        return;
    }

    $id = 'advancedfontawesome';
    if (!af_is_addon_enabled($id)) {
        return;
    }
    $bootstrap = af_get_addon_bootstrap_path($id);
    if ($bootstrap !== null && is_readable($bootstrap)) {
        require_once $bootstrap;
        af_advancedfontawesome_native_acp_init();
    }
}

/** Retire only the shipped/generated bridge (or a stale entry for a missing file). */
function af_retire_afo_legacy_bridge(array $active): void
{
    global $cache, $lang;

    $id = 'af_advancedfontawesome_bridge';
    if (!isset($active[$id])) {
        return;
    }
    $file = MYBB_ROOT.'inc/plugins/'.$id.'.php';
    if (is_link($file) || file_exists($file)) {
        $body = !is_link($file) && is_file($file) && is_readable($file) && filesize($file) < 8192
            ? file_get_contents($file) : false;
        if ($body === false || hash('sha256', rtrim(str_replace("\r\n", "\n", $body), "\n"))
            !== 'a19bdfe770051db35e12461f1fd91da16b38b45c20316ad8f94c58a61e2d444c') {
            $lang->load('advancedfunctionality', false, true);
            flash_message($lang->af_afo_bridge_modified
                ?? 'AF_AFO_BRIDGE_MODIFIED: Review and deactivate the legacy bridge in the MyBB plugin list.', 'error');
            return;
        }
    }

    $state = $cache->read('plugins');
    unset($state['active'][$id]);
    $cache->update('plugins', $state);
}
