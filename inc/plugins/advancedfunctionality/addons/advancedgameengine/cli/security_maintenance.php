<?php

// Only the local command-line interpreter can enter this adapter.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (($argc ?? 0) !== 2 || !preg_match('/\A[1-9][0-9]{0,9}\z/D', $argv[1]) || (int)$argv[1] > 4294967295) {
    fwrite(STDERR, "AGE_CRON_USAGE\n");
    exit(2);
}

if (PHP_VERSION_ID < 80500 || !extension_loaded('mysqli') || !extension_loaded('posix')
    || !function_exists('posix_geteuid') || !function_exists('posix_getegid')) {
    fwrite(STDERR, "AGE_CRON_PHP_REQUIREMENTS\n");
    exit(2);
}
if (posix_geteuid() <= 0) {
    fwrite(STDERR, "AGE_CRON_ACCOUNT_MISMATCH\n");
    exit(2);
}

define('IN_MYBB', 1);
define('NO_ONLINE', 1);
define('IN_TASK', 1);
define('THIS_SCRIPT', 'task.php');

require_once dirname(__DIR__, 6).'/inc/init.php';
require_once MYBB_ROOT.'inc/functions_task.php';
require_once dirname(__DIR__).'/modules/maintenance.php';

$lang->set_language($mybb->settings['bblanguage']);
$lang->load('global');
$lang->load('messages');

try {
    $status = AF_AGE_Cron::dispatch((int)$argv[1]);
    if (function_exists('posix_isatty') && posix_isatty(STDOUT)) {
        fwrite(STDOUT, $status."\n");
    }
    exit(0);
} catch (Throwable $error) {
    $code = $error->getMessage();
    fwrite(STDERR, (in_array($code, AF_AGE_Cron::ERRORS, true) ? $code : 'AGE_CRON_UNAVAILABLE')."\n");
    exit(1);
}
