<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Environment.php';
require_once __DIR__.'/StudioSchema.php';
require_once __DIR__.'/Operations.php';

/** Read-only scheduler preflight. Do not invoke a task or change an operator's schedule. */
final class QueueReadiness
{
    private const FRESH_SECONDS = 300;

    public static function inspect(object $db, ?array $missing = null): array
    {
        $issues = $warnings = [];
        $now = defined('TIME_NOW') ? TIME_NOW : time();
        if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')) {
            $issues['runtime'] = 'atf.queue_runtime';
        }
        $workerAllowed = Environment::workerAllowed();
        if (!$workerAllowed) {
            $issues['worker'] = 'atf.queue_worker';
        }
        if (($limitIssue = Operations::deploymentIssue()) !== '') $issues['limits'] = $limitIssue;
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true
            || ($missing ?? StudioSchema::missing($db))) {
            $issues['schema'] = 'atf.queue_schema';
        }
        try {
            $storage = Storage::inspect();
            if (!$storage['verified']) throw new \DomainException($storage['reason']);
            $budget = (new Operations($db))->limit('bytes');
            foreach ($storage['areas'] as $area) {
                if ($area['freeBytes'] === null || $area['freeBytes'] < $budget) {
                    $issues['storage'] = 'atf.storage_space';
                    break;
                }
            }
        } catch (\Throwable $error) {
            $issues['storage'] = $error instanceof \DomainException || $error instanceof \RuntimeException
                ? $error->getMessage() : 'atf.queue_storage';
        }
        $source = dirname(__DIR__, 2).'/tasks/af_atf_operations.php';
        $installed = MYBB_ROOT.'inc/tasks/af_atf_operations.php';
        if (!is_readable($source) || !is_file($installed) || !is_readable($installed) || is_link($installed)
            || !($hash = hash_file('sha256', $source)) || $hash !== hash_file('sha256', $installed)) {
            $issues['file'] = 'atf.queue_file';
        }
        $query = $db->write_query("SELECT tid,enabled,lastrun,nextrun,locked FROM ".TABLE_PREFIX."tasks
            WHERE file='af_atf_operations' LIMIT 2", true);
        $row = $query ? $db->fetch_array($query) : null;
        if (!$query) {
            $issues['scheduler'] = 'atf.queue_scheduler';
        } elseif (!$row) {
            $issues['registration'] = 'atf.queue_registration';
        } elseif ($db->fetch_array($query)) {
            $issues['duplicate'] = 'atf.queue_duplicate';
        } elseif ((int)$row['enabled'] !== 1) {
            $issues['disabled'] = 'atf.queue_disabled';
        }
        $enabled = $row && (int)$row['enabled'] === 1 && !isset($issues['duplicate']);
        $flag = !defined('ATF_STUDIO_WORKER_ENABLED') ? 'automatic' :
            (ATF_STUDIO_WORKER_ENABLED === true ? 'true' : (ATF_STUDIO_WORKER_ENABLED === false ? 'false' : 'invalid'));
        $read = 0;
        $heartbeat = false;
        $environment = null;
        if ($enabled && !isset($issues['file']) && !isset($issues['schema']) && $db->table_exists('af_atf_worker_health')) {
            $tid = (int)$row['tid'];
            $health = $db->write_query("SELECT checked_at,failure,runtime_json,
                CAST(UNIX_TIMESTAMP() AS SIGNED)-CAST(checked_at AS SIGNED) AS age_seconds
                FROM ".TABLE_PREFIX."af_atf_worker_health WHERE id=1 AND task_id={$tid} AND script_hash='{$hash}'", true);
            $proof = $health ? $db->fetch_array($health) : null;
            $environment = json_decode($proof['runtime_json'] ?? '', true, 8);
            $read = (int)($proof['checked_at'] ?? 0);
            $age = (int)($proof['age_seconds'] ?? -1);
            $heartbeat = $read > 0 && $age >= 0 && $age <= self::FRESH_SECONDS;
            if (!$health) {
                $issues['health'] = 'atf.queue_probe';
            } elseif ($proof && !$read) {
                $issues['task_flag'] = preg_match('/^atf\.[a-z0-9_]{1,59}$/D', $proof['failure'] ?? '')
                    ? $proof['failure'] : 'atf.queue_task_flag';
            } elseif (!$heartbeat) {
                $issues['heartbeat'] = 'atf.queue_heartbeat';
            }
        } elseif (!$db->table_exists('af_atf_worker_health')) {
            $issues['health'] = 'atf.queue_health';
        }
        $next = (int)($row['nextrun'] ?? 0);
        $locked = (int)($row['locked'] ?? 0);
        if ($enabled && ($next <= 0 || $next < $now - self::FRESH_SECONDS
            || ($locked > 0 && $locked <= $now - self::FRESH_SECONDS))) {
            // MyBB can reclaim a stale scheduler lock. Fresh proof from the writer still establishes queue access.
            $warnings['overdue'] = 'atf.queue_overdue';
        }
        return ['registered'=>(bool)$row, 'enabled'=>$enabled, 'allowed'=>$workerAllowed, 'heartbeat'=>$heartbeat,
            'flag'=>$flag, 'read'=>$read, 'environment'=>$environment, 'issues'=>$issues, 'warnings'=>$warnings,
            'taskId'=>(int)($row['tid'] ?? 0), 'last'=>(int)($row['lastrun'] ?? 0), 'next'=>$next];
    }

    public static function ensure(object $db): void
    {
        $issues = self::inspect($db)['issues'];
        if ($issues) throw new \DomainException(reset($issues));
    }
}
