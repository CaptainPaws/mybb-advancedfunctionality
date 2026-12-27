<?php

define('AF_ACHRON_ROUTE_OWNER', 'advancedchronology');
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'episodechecker.php');
require_once __DIR__.'/global.php';
if (!function_exists('af_advancedchronology_page')) {
    error_no_permission();
}
af_advancedchronology_page('episodechecker');
