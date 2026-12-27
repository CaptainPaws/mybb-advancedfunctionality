<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once AF_ADMIN.'addon-lifecycle.php';
require_once __DIR__.'/adaptivethemeframework.php';

final class AF_ATF_Admin_Template_Storage
{
    public static function render(): void
    {
        // Keep the installed ACP link as a read-only entry into the shared plan.
        $operation = AF_Admin::isAddonEnabled(AF_ADAPTIVETHEMEFRAMEWORK_ID) ? 'upgrade' : 'enable';
        $pending = AF_Admin_Environment::read()['data']['pending'][AF_ADAPTIVETHEMEFRAMEWORK_ID]['action'] ?? null;
        AF_Admin_Lifecycle::confirmation(AF_ADAPTIVETHEMEFRAMEWORK_ID, $pending ?? $operation);
    }
}
