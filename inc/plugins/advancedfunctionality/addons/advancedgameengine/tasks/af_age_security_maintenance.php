<?php

if (!defined('IN_MYBB')) {
    exit;
}

function task_af_age_security_maintenance(array $task): void
{
    if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('advancedgameengine')) return;

    if (!defined('IN_TASK') || !IN_TASK || ($task['file'] ?? null) !== 'af_age_security_maintenance') {
        return;
    }

    $source = MYBB_ROOT.'inc/plugins/advancedfunctionality/addons/advancedgameengine/modules/maintenance.php';
    if (!is_readable($source)) return;
    require_once $source;
    AF_AGE_Maintenance::run($task);
}
