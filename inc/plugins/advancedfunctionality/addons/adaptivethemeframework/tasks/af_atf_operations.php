<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

function task_af_atf_operations(array $task): void
{
    global $db;
    if (!defined('IN_TASK') || defined('IN_ADMINCP') || (int)($task['enabled'] ?? 0) !== 1
        || ($task['file'] ?? '') !== 'af_atf_operations' || (int)($task['nextrun'] ?? PHP_INT_MAX) > TIME_NOW
        || !function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')
        || (defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED !== true)
        || !$db->table_exists('af_atf_operations')) {
        return;
    }
    require_once AF_ADDONS.'adaptivethemeframework/src/Infrastructure/Operations.php';
    try {
        if (!$db->table_exists('af_atf_worker_health')) throw new RuntimeException('atf.worker_setup');
        $record = static function (bool $ready) use ($db, $task): void {
            // Zero invalidates earlier proof when the task process refuses the worker flag.
            $checked = $ready ? 'UNIX_TIMESTAMP()' : '0';
            $tid = (int)($task['tid'] ?? 0);
            $hash = hash_file('sha256', __FILE__);
            if (!$tid || !$hash || !$db->write_query("INSERT INTO ".TABLE_PREFIX."af_atf_worker_health
                (id,task_id,script_hash,checked_at) VALUES (1,{$tid},'{$hash}',{$checked})
                ON DUPLICATE KEY UPDATE task_id={$tid},script_hash='{$hash}',checked_at={$checked}", true)) {
                throw new RuntimeException('atf.worker_health');
            }
        };
        if (!defined('ATF_STUDIO_WORKER_ENABLED') || ATF_STUDIO_WORKER_ENABLED !== true) {
            $record(false);
            return;
        }
        require_once AF_ADDONS.'adaptivethemeframework/adaptivethemeframework.php';
        require_once AF_ADDONS.'adaptivethemeframework/src/Infrastructure/Storage.php';
        if (!$db->table_exists('af_atf_build_artifacts')
            || !function_exists('fsync') || !function_exists('link')) throw new RuntimeException('atf.worker_setup');
        \ATF\Infrastructure\Storage::configured();
        $queue = new \ATF\Infrastructure\Operations($db, defined('ATF_STUDIO_LIMITS') ? ATF_STUDIO_LIMITS : []);
        $media = static function (array $job, float $deadline) use ($db): int {
            require_once AF_ADDONS.'adaptivethemeframework/src/Assets/Media.php';
            return \ATF\Assets\Media::configured($db)->process($job, $deadline);
        };
        $compile = static function (array $job, float $deadline, int $limit) use ($db): int {
            require_once AF_ADDONS.'adaptivethemeframework/src/Build/BuildJob.php';
            return (new \ATF\Build\BuildJob($db))->process($job, $deadline, $limit);
        };
        $id = $queue->tick([
            'studio_backup' => static function (array $job, float $deadline, int $limit) use ($db): int {
                require_once AF_ADDONS.'adaptivethemeframework/src/Packages/Backup.php';
                return \ATF\Packages\Backup::capture($db, $job, $deadline, $limit);
            },
            'compile_snapshot' => $compile,
            'compile_preview' => $compile,
            'raster' => $media,
            'svg_inspect' => $media,
            'inspect_schema' => static function (array $job) use ($db): int {
                foreach (['af_atf_families', 'af_atf_family_revisions', 'af_atf_audit_log'] as $name) {
                    if (!$db->table_exists($name)) {
                        throw new RuntimeException('atf.missing_table');
                    }
                }
                return 100;
            },
        ], static fn() => $record(true));
        if ($id !== null) {
            add_task_log($task, 'ATF '.$id);
        }
    } catch (Throwable $error) {
        add_task_log($task, 'ATF_QUEUE_ERROR');
    }
}
