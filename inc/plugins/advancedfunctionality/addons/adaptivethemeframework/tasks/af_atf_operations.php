<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

function task_af_atf_operations(array $task): void
{
    global $db;
    if (!defined('IN_TASK') || defined('IN_ADMINCP') || (int)($task['enabled'] ?? 0) !== 1
        || ($task['file'] ?? '') !== 'af_atf_operations' || (int)($task['nextrun'] ?? PHP_INT_MAX) > TIME_NOW
        || !function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')) {
        return;
    }
    $record = static function (string $failure = '') use ($db, $task): void {
        $checked = $failure === '' ? 'UNIX_TIMESTAMP()' : '0';
        $tid = (int)($task['tid'] ?? 0);
        $hash = hash_file('sha256', __FILE__);
        $code = $db->escape_string($failure);
        if (!$tid || !$hash || !$db->write_query("INSERT INTO ".TABLE_PREFIX."af_atf_worker_health
            (id,task_id,script_hash,checked_at,failure) VALUES (1,{$tid},'{$hash}',{$checked},'{$code}')
            ON DUPLICATE KEY UPDATE task_id={$tid},script_hash='{$hash}',checked_at={$checked},failure='{$code}'", true)) {
            throw new RuntimeException('atf.worker_health');
        }
    };
    if (!defined('ATF_STUDIO_WORKER_ENABLED') || ATF_STUDIO_WORKER_ENABLED !== true) {
        // A disabled deployment can still have an enabled MyBB schedule.
        // Invalidate proof without filling the task log on every minute tick.
        try {
            if ($db->table_exists('af_atf_worker_health')) $record('atf.worker_flag');
        } catch (Throwable $error) {
            // The upgrade may not yet have added the failure column.
        }
        return;
    }
    try {
        $addon = AF_ADDONS.'adaptivethemeframework/';
        require_once $addon.'adaptivethemeframework.php';
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) {
            throw new RuntimeException('atf.worker_schema');
        }
        if (defined('ATF_STUDIO_LIMITS') && !is_array(ATF_STUDIO_LIMITS)) {
            throw new RuntimeException('atf.worker_limits');
        }
        require_once $addon.'src/Infrastructure/StudioSchema.php';
        require_once $addon.'src/Infrastructure/Storage.php';
        require_once $addon.'src/Infrastructure/Operations.php';
        if (\ATF\Infrastructure\StudioSchema::missing($db)) {
            throw new RuntimeException('atf.worker_schema');
        }
        \ATF\Infrastructure\Storage::configured();
        $queue = new \ATF\Infrastructure\Operations($db);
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
        ], $record);
        if ($id !== null) {
            add_task_log($task, 'ATF '.$id);
        }
    } catch (Throwable $error) {
        $diagnostic = bin2hex(random_bytes(12));
        $code = preg_match('/^atf\.[a-z0-9_]{1,59}$/D', $error->getMessage())
            ? $error->getMessage() : 'atf.worker_error';
        try {
            if ($db->table_exists('af_atf_worker_health')) $record($code);
        } catch (Throwable $healthError) {
            error_log('[ATF] '.$diagnostic.' worker_health');
        }
        add_task_log($task, 'ATF '.$diagnostic.' '.$code);
    }
}
