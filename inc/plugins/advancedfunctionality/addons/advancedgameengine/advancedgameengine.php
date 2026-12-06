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

// AF persists the addon flag before this callback. AGE has no running work to release.
function af_advancedgameengine_deactivate(): void
{
}
