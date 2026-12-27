<?php

define('IN_MYBB',1);
define('THIS_SCRIPT','pets.php');
require_once __DIR__.'/global.php';

if (!function_exists('af_is_addon_enabled') || !af_is_addon_enabled('advancedpets')) {
    error('AdvancedPets is unavailable.');
}

require_once AF_ADDONS.'advancedpets/advancedpets.php';
require_once AF_ADDONS.'advancedpets/modules/Page.php';
af_pets_render_page();
