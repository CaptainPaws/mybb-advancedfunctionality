<?php

if (!defined('IN_MYBB')) {
    exit;
}

function af_advancedgameengine_install(): void
{
    $manifest = require __DIR__.'/manifest.php';
    af_sync_addon_languages($manifest, false);
    af_load_addon_lang($manifest['id'], true, 'english');
    af_load_addon_lang($manifest['id'], true);

    require_once __DIR__.'/modules/configuration.php';
    AF_AGE_Configuration::install();
}

function af_advancedgameengine_prepare_maintenance_task(): void
{
    if (!defined('IN_ADMINCP') || !IN_ADMINCP || !function_exists('posix_geteuid') || posix_geteuid() <= 0) {
        throw new RuntimeException('MAINTENANCE_TASK_UNAVAILABLE');
    }
    require_once __DIR__.'/modules/guard_storage.php';
    $storage = new AF_AGE_GuardStorage();
    $storage->locked(static function () use ($storage): array {
        $storage->initialize();
        return [];
    });
}

function af_advancedgameengine_uninstall(): void
{
    AF_Task_Manager::requireSync('uninstall', 'advancedgameengine');
}
