<?php
if (!defined('IN_MYBB')) die('No direct access');

function task_af_activity_statistics(array $task): void
{
    if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('fastnews')) return;

    $source = AF_ADDONS.'fastnews/fastnews.php';
    if (!is_readable($source)) return;
    require_once $source;
    af_load_addon_lang('fastnews', false);
    try {
        $count = af_activity_statistics_refresh();
        add_task_log($task, af_fastnews_lang('activity_task_updated', $count));
    } catch (Throwable $error) {
        error_log('[AF Activity Statistics] '.$error::class);
        add_task_log($task, af_fastnews_lang('activity_task_failed'));
    }
}
