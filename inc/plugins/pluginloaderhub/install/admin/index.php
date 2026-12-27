<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

if (!function_exists('pluginloaderhub_admin_allowed') || !pluginloaderhub_admin_allowed('index')) {
    http_response_code(403);
    exit($lang->access_denied);
}

require_once MYBB_ROOT.'inc/plugins/pluginloaderhub/storage.php';
require_once MYBB_ROOT.'inc/plugins/pluginloaderhub/archive.php';
require_once MYBB_ROOT.'inc/plugins/pluginloaderhub/packages.php';
require_once MYBB_ROOT.'inc/plugins/pluginloaderhub/admin.php';

PLHub_Admin::dispatch();
