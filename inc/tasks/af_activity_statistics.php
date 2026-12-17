<?php
if (!defined('IN_MYBB')) die('No direct access');

function task_af_activity_statistics(array $task): void
{
    global $mybb;
    if (!defined('AF_ADDONS') || empty($mybb->settings['af_fastnews_enabled'])) return;
    require_once AF_ADDONS.'fastnews/fastnews.php';
    af_load_addon_lang('fastnews', false);
    try {
        $count = af_activity_statistics_refresh();
        add_task_log($task, af_fastnews_lang('activity_task_updated', $count));
    } catch (Throwable $error) {
        error_log('[AF Activity Statistics] '.$error::class);
        add_task_log($task, af_fastnews_lang('activity_task_failed'));
    }
}
