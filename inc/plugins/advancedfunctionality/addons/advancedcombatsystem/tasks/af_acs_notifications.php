<?php
if(!defined('IN_MYBB')){die('No direct access');}
function task_af_acs_notifications($task):void
{
    if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('advancedcombatsystem')) return;

    global $db;
    try{
        if (!af_task_runtime_available('advancedalertsandmentions')) return;
        require_once MYBB_ROOT.'inc/plugins/advancedfunctionality/addons/advancedalertsandmentions/advancedalertsandmentions.php';
        $source = AF_ADDONS.'advancedcombatsystem/modules/Application/NotificationService.php';
        if (!is_readable($source)) return;
        require_once $source;
        $r=(new AF_ACS_NotificationService($db))->run();
        add_task_log($task,'ACS alerts: bounded batch completed; sessions='.$r['sessions'].'; pending='.$r['pending'].'. No mechanical action executed.');
    }catch(Throwable){add_task_log($task,'ACS alerts: delivery unavailable; retained keys remain pending. No combat rollback or new publication.');}
}
