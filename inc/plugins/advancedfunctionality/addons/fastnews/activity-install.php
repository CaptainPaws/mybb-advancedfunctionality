<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_fastnews_activity_install(): void
{
    global $db, $cache;
    af_load_addon_lang('fastnews', true);
    foreach (['game', 'non_game'] as $index => $scope) {
        af_ensure_setting('af_fastnews', 'af_fastnews_activity_'.$scope.'_forums',
            af_fastnews_lang('activity_'.$scope.'_forums'), af_fastnews_lang('activity_'.$scope.'_forums_hint'),
            'text', '', 20 + $index, true);
    }

    $existing = $db->simple_select('tasks', 'tid', "file='af_activity_statistics'", ['limit'=>1]);
    if (!$existing || $db->fetch_array($existing) || !is_file(MYBB_ROOT.'inc/tasks/af_activity_statistics.php')) return;
    require_once MYBB_ROOT.'inc/functions_task.php';
    $task = [
        'title'=>$db->escape_string(af_fastnews_lang('activity_task_title')),
        'description'=>$db->escape_string(af_fastnews_lang('activity_task_description')),
        'file'=>'af_activity_statistics',
        'minute'=>'0,15,30,45', 'hour'=>'*', 'day'=>'*', 'month'=>'*', 'weekday'=>'*',
        'enabled'=>1, 'logging'=>1, 'locked'=>0, 'lastrun'=>0,
    ];
    $task['nextrun'] = fetch_next_run($task);
    $db->insert_query('tasks', $task);
    $cache->update_tasks();
}
