<?php

if (!defined('IN_MYBB')) {
    die('This file cannot be accessed directly.');
}

function task_af_kb_reservation_cleanup($task): void
{
    if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('knowledgebase')) return;
    $source = MYBB_ROOT . 'inc/plugins/advancedfunctionality/addons/knowledgebase/knowledgebase.php';
    if (!is_readable($source)) return;
    require_once $source;

    $released = af_kb_cleanup_expired_reservations(TIME_NOW);
    add_task_log($task, 'Released ' . $released . ' expired Character reservation(s).');
}
