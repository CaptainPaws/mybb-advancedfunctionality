<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

function task_af_atf_operations(array $task): void
{
    global $db, $mybb;
    $taskManager = $mybb->get_input('action') === 'run'
        && $mybb->get_input('tid', MyBB::INPUT_INT) === (int)($task['tid'] ?? 0);
    $migration = $mybb->request_method === 'post' && $mybb->get_input('studio_action') === 'migration.run_queue';
    $manual = defined('IN_ADMINCP') && ($taskManager || $migration)
        && $mybb->get_input('my_post_key') !== '' && verify_post_check($mybb->get_input('my_post_key'), true)
        && check_admin_permissions(['module'=>'tools', 'action'=>'tasks'], false);
    $scheduled = defined('IN_TASK') && !defined('IN_ADMINCP') && (int)($task['nextrun'] ?? PHP_INT_MAX) <= TIME_NOW;
    if ((!$scheduled && !$manual) || (int)($task['enabled'] ?? 0) !== 1
        || ($task['file'] ?? '') !== 'af_atf_operations'
        || !function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')) {
        return;
    }
    if ($manual) {
        require_once AF_ADDONS.'adaptivethemeframework/src/Application/StudioV1.php';
        if (!\ATF\Application\StudioV1::allowed('security')) return;
    }
    require_once AF_ADDONS.'adaptivethemeframework/src/Infrastructure/Environment.php';
    $record = static function (string $failure = '') use ($db, $task, $manual): void {
        $checked = $failure === '' ? 'UNIX_TIMESTAMP()' : '0';
        $tid = (int)($task['tid'] ?? 0);
        $hash = hash_file('sha256', __FILE__);
        $code = $db->escape_string($failure);
        $environment = \ATF\Infrastructure\Environment::inspect();
        $environment['trigger'] = $manual ? 'acp' : 'scheduler';
        $runtime = $db->escape_string(json_encode($environment, JSON_THROW_ON_ERROR));
        if (!$tid || !$hash || !$db->write_query("INSERT INTO ".TABLE_PREFIX."af_atf_worker_health
            (id,task_id,script_hash,checked_at,failure,runtime_json) VALUES (1,{$tid},'{$hash}',{$checked},'{$code}','{$runtime}')
            ON DUPLICATE KEY UPDATE task_id={$tid},script_hash='{$hash}',checked_at={$checked},failure='{$code}',runtime_json='{$runtime}'", true)) {
            throw new RuntimeException('atf.worker_health');
        }
    };
    if (!\ATF\Infrastructure\Environment::workerAllowed()) {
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
        if (PHP_VERSION_ID < 80100 || !extension_loaded('mysqli')) throw new RuntimeException('atf.worker_php');
        require_once $addon.'src/Infrastructure/StudioSchema.php';
        require_once $addon.'src/Infrastructure/Storage.php';
        require_once $addon.'src/Infrastructure/Operations.php';
        if (($issue = \ATF\Infrastructure\Operations::deploymentIssue()) !== '') throw new RuntimeException($issue);
        if (\ATF\Infrastructure\StudioSchema::missing($db)) {
            throw new RuntimeException('atf.worker_schema');
        }
        $storage = \ATF\Infrastructure\Storage::inspect();
        if (!$storage['verified']) throw new RuntimeException($storage['reason']);
        // The ACP probe establishes storage; the task also proves access with its own PHP user.
        if (\ATF\Infrastructure\Storage::usesDatabase()) {
            \ATF\Infrastructure\Storage::probe();
        }
        $queue = new \ATF\Infrastructure\Operations($db);
        $media = static function (array $job, float $deadline) use ($db): int {
            require_once AF_ADDONS.'adaptivethemeframework/src/Assets/Media.php';
            return \ATF\Assets\Media::configured($db)->process($job, $deadline);
        };
        $compile = static function (array $job, float $deadline, int $limit) use ($db): int {
            require_once AF_ADDONS.'adaptivethemeframework/src/Build/BuildJob.php';
            return (new \ATF\Build\BuildJob($db))->process($job, $deadline, $limit);
        };
        $package = static function (array $job, float $deadline, int $limit) use ($db): int {
            require_once AF_ADDONS.'adaptivethemeframework/src/Packages/PackageJobs.php';
            return \ATF\Packages\PackageJobs::process($db,$job,$deadline,$limit);
        };
        $id = $queue->tick([
            'package_prepare_export' => $package,
            'package_export' => $package,
            'package_inspect' => $package,
            'package_compare' => $package,
            'package_install' => $package,
            'library_restore_plan' => $package,
            'library_restore_apply' => $package,
            'backup_reindex' => $package,
            'studio_backup' => static function (array $job, float $deadline, int $limit) use ($db): int {
                require_once AF_ADDONS.'adaptivethemeframework/src/Packages/Backup.php';
                return \ATF\Packages\Backup::capture($db, $job, $deadline, $limit);
            },
            'compile_snapshot' => $compile,
            'compile_preview' => $compile,
            'raster' => $media,
            'svg_inspect' => $media,
            'cleanup_public' => static function (array $job, float $deadline) use ($db): int {
                require_once AF_ADDONS.'adaptivethemeframework/src/Runtime/PublicAssets.php';
                return \ATF\Runtime\PublicAssets::cleanup($db,$deadline);
            },
            'inspect_cleanup' => static function (array $job) use ($db): string {
                require_once AF_ADDONS.'adaptivethemeframework/src/Assets/Catalog.php';
                return (new \ATF\Assets\Catalog($db))->assessCleanup((int)$job['target'], $job['input_digest']);
            },
            'inspect_build' => static function (array $job, float $deadline, int $limit) use ($db): int {
                require_once AF_ADDONS.'adaptivethemeframework/src/Build/ArtifactVerifier.php';
                $id = (int)$job['target'];
                $p = TABLE_PREFIX.'af_atf_';
                $result = $db->write_query("SELECT a.*,o.kind,r.revision_no,f.portable_id FROM {$p}build_artifacts a
                    JOIN {$p}operations o ON o.id=a.operation_id AND o.state='done' AND o.input_digest=a.input_digest
                        AND o.target=a.snapshot_id AND o.kind IN ('compile_snapshot','compile_preview')
                    JOIN {$p}family_revisions r ON r.id=a.snapshot_id
                    JOIN {$p}families f ON f.id=r.family_id WHERE a.operation_id={$id}", true);
                $build = $result ? $db->fetch_array($result) : null;
                if (!$build || !hash_equals($job['input_digest'], $build['build_hash'])) {
                    throw new DomainException('atf.artifact_identity');
                }
                $storage = \ATF\Infrastructure\Storage::configured();
                $verifier = new \ATF\Build\ArtifactVerifier($storage);
                $verified = $verifier->verify($build, $limit);
                $verifier->verifyResources($verified, $limit, $deadline);
                return 100;
            },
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
