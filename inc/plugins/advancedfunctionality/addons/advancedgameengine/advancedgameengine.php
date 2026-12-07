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
    require_once __DIR__.'/modules/guard_storage.php';
    require_once __DIR__.'/modules/maintenance_task.php';
    try {
        AF_AGE_MaintenanceTask::register();
    } catch (Throwable) {
        // The regular AGE lifecycle remains usable. ACP shows registration status.
    }
}

// AF persists the disabled flag before this callback.
function af_advancedgameengine_deactivate(): void
{
    require_once __DIR__.'/modules/guard_storage.php';
    require_once __DIR__.'/modules/maintenance_task.php';
    try {
        AF_AGE_MaintenanceTask::deactivate();
    } catch (Throwable) {
        // The task also checks both enabled flags on entry.
    }
}
