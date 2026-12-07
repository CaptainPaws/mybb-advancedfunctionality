<?php

if (!defined('IN_MYBB')) {
    exit;
}

function task_af_age_security_maintenance(array $task): void
{
    global $db, $cache;

    if (!defined('IN_TASK') || !IN_TASK || ($task['file'] ?? null) !== 'af_age_security_maintenance') {
        return;
    }

    $source = MYBB_ROOT.'inc/plugins/advancedfunctionality/addons/advancedgameengine/modules/maintenance.php';
    if (!is_file($source)) {
        // Source removed outside ACP. Leave MyBB's task shim inert and disable its row.
        if (!empty($task['tid'])) {
            $db->update_query('tasks', ['enabled' => 0], 'tid='.(int)$task['tid']." AND file='af_age_security_maintenance'");
            $cache->update_tasks();
        }
        return;
    }
    if (!function_exists('af_is_addon_enabled')
        || !af_is_addon_enabled('advancedgameengine')) {
        return;
    }

    require_once $source;
    AF_AGE_Maintenance::run($task);
}
