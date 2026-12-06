<?php

if (!defined('IN_MYBB')) {
    exit;
}

function af_advancedgameengine_install(): void
{
    require_once __DIR__.'/configuration.php';
    AF_AGE_Configuration::install();
}

// AF persists the addon flag before this callback. AGE has no running work to release.
function af_advancedgameengine_deactivate(): void
{
}
