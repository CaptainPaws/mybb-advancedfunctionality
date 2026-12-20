<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

function task_af_atf_operations(array $task): void
{
    global $db;
    if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')
        || !defined('ATF_STUDIO_WORKER_ENABLED') || ATF_STUDIO_WORKER_ENABLED !== true
        || (defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED !== true)
        || !$db->table_exists('af_atf_operations')) {
        return;
    }
    require_once AF_ADDONS.'adaptivethemeframework/src/Infrastructure/Operations.php';
    try {
        require_once AF_ADDONS.'adaptivethemeframework/adaptivethemeframework.php';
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
        ]);
        if ($id !== null) {
            add_task_log($task, 'ATF '.$id);
        }
    } catch (Throwable $error) {
        add_task_log($task, 'ATF_QUEUE_ERROR');
    }
}
