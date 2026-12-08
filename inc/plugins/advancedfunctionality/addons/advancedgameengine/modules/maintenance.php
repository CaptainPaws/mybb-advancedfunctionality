<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/security_guard.php';
require_once __DIR__.'/guard_workflow.php';
require_once __DIR__.'/maintenance_task.php';
require_once __DIR__.'/cron.php';

final class AF_AGE_MaintenanceActor
{
    private function __construct(private readonly string $instance)
    {
    }

    public static function fromTask(array $task, string $instance): ?self
    {
        if (!defined('IN_TASK') || !IN_TASK || !function_exists('posix_geteuid') || posix_geteuid() <= 0
            || (PHP_SAPI === 'cli' && !AF_AGE_Cron::authorized((int)($task['tid'] ?? 0)))
            || ($task['file'] ?? null) !== AF_AGE_MaintenanceTask::FILE
            || (int)($GLOBALS['task']['tid'] ?? 0) !== (int)($task['tid'] ?? 0)
            || !AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')
            || !AF_AGE_MaintenanceTask::shimCurrent()) {
            return null;
        }
        $registered = AF_AGE_MaintenanceTask::task();
        return (int)($registered['enabled'] ?? 0) === 1 && (int)$registered['tid'] === (int)$task['tid']
            ? new self($instance) : null;
    }

    public function permits(string $instance): bool
    {
        return $instance === $this->instance && AF_AGE_Configuration::instanceId() === $instance
            && AF_AGE_State::afActive() && af_is_addon_enabled('advancedgameengine');
    }
}

final class AF_AGE_Maintenance
{
    public const LEAD = 4 * 3600;
    private const OVERDUE = 3 * 3600;
    private const RETRY_LIMIT = 3;

    public static function run(array $task): void
    {
        try {
            $instance = AF_AGE_Configuration::instanceId();
            $actor = $instance === null ? null : AF_AGE_MaintenanceActor::fromTask($task, $instance);
            if ($actor === null) {
                return;
            }
            $storage = new AF_AGE_GuardStorage();
            $storage->locked(static function () use ($storage, $instance, $actor, $task): array {
                if (!$actor->permits($instance)) {
                    return [];
                }

                try {
                    require_once __DIR__.'/trust_refresh.php';
                    AF_AGE_TrustRefresh::update($storage);
                } catch (Throwable) {
                    // Availability of the remote trust source does not determine Guard maintenance.
                }

                $prior = $storage->readMaintenance() ?? [];
                if (($prior['instance'] ?? null) !== $instance) {
                    $prior = [];
                }
                $now = time();
                $entry = $prior + ['version' => 1, 'instance' => $instance, 'source' => 'mybb_task',
                    'last_success' => null, 'retry_at' => 0, 'attempts' => 0];
                $entry['source'] = PHP_SAPI === 'cli' ? 'cli' : 'mybb_task';
                $entry['last_run'] = $now;
                $entry['tid'] = (int)$task['tid'];
                $entry['next_run'] = (int)(AF_AGE_MaintenanceTask::task()['nextrun'] ?? 0);
                $entry['result'] = 'IN_PROGRESS';
                $storage->saveMaintenance($entry);
                try {
                    $state = AF_AGE_GuardWorkflow::inspect($instance, 0);
                    if (AF_AGE_RuntimeProtection::observePersistentBoundary($state, $storage)) {
                        $state = AF_AGE_GuardWorkflow::inspect($instance, 0);
                    }
                    $result = self::outcome($instance, $actor, $state, $entry);
                    $after = AF_AGE_GuardWorkflow::inspect($instance, 0);
                } catch (Throwable) {
                    $result = 'TEMPORARY';
                    $after = ['admission' => ['status' => 'BLOCKED', 'reason' => 'STORAGE_OR_CONTEXT']];
                }
                $entry['result'] = $result;
                $entry['reason'] = $after['admission']['reason'];
                $entry['admission'] = $after['admission']['status'];
                $entry['profile'] = $after['candidate']['profile'] ?? null;
                $entry['deadlines'] = self::deadlines($after);
                $entry['manual'] = !in_array($result, ['CURRENT', 'LOCAL_RENEWED', 'HTTP_RENEWED', 'TEMPORARY', 'COOLDOWN', 'WAITING'], true);
                if ($result === 'LOCAL_RENEWED' || $result === 'HTTP_RENEWED' || $result === 'HTTP_PARTIAL') {
                    $entry['last_success'] = $now;
                }
                if ($result === 'TEMPORARY') {
                    $entry['attempts'] = ($entry['attempts'] ?? 0) + 1;
                    $entry['retry_at'] = $now + ($entry['attempts'] >= self::RETRY_LIMIT ? 6 : 1) * 3600;
                    if ($entry['attempts'] >= self::RETRY_LIMIT) {
                        $entry['attempts'] = 0; // New retry window after the cooldown.
                        $entry['manual'] = true;
                    }
                } elseif ($result !== 'COOLDOWN') {
                    $entry['attempts'] = 0;
                    $entry['retry_at'] = 0;
                }
                $entry['notice'] = self::notice($entry);
                if ($entry['source'] === 'cli') {
                    $entry['cli'] = AF_AGE_Cron::observation($prior['cli'] ?? [], $entry['tid'], $now);
                }
                $storage->saveMaintenance($entry);
                if ($entry['source'] === 'cli') {
                    AF_AGE_Cron::completed();
                }
                if ($entry['notice'] !== null && ($prior['notice'] ?? null) !== $entry['notice']
                    && (int)($task['logging'] ?? 0) === 1 && function_exists('add_task_log')) {
                    add_task_log($task, 'AGE_SECURITY_MAINTENANCE: '.$entry['notice']);
                }
                return $entry;
            });
            if ($actor->permits($instance)) {
                require_once __DIR__.'/updater.php';
                AF_AGE_Updater::check($storage, $instance);
            }
        } catch (Throwable) {
            // A busy advisory lock is retried by MyBB. Storage failure cannot grant admission.
        }
    }

    private static function outcome(string $instance, AF_AGE_MaintenanceActor $actor, array $state, array $entry): string
    {
        if (in_array($state['step'], ['recover_protection', 'recover_write', 'recover_http'], true)) {
            return 'RECOVERY';
        }
        if (empty($state['candidate']['prepared'])) {
            return empty($state['candidate']['exists']) && empty($state['record']['prepared']) ? 'WAITING' : 'CONTEXT';
        }
        if ($state['admission']['reason'] === 'HTTP_EXPOSURE') {
            return 'EXPOSURE';
        }
        if ($state['admission']['reason'] === 'PERSISTENT_BOUNDARY_CHANGED') {
            return 'CONTEXT';
        }
        if ($entry['retry_at'] > time()) {
            return 'COOLDOWN';
        }
        try {
            $result = AF_AGE_GuardWorkflow::recheck($instance, $actor);
            return match ($result) {
                'verified' => 'CURRENT',
                'private_evidence', 'write_prepared' => 'EXTERNAL',
                'routes', 'refresh_http' => 'MANUAL_ROUTES',
                'LOCAL_RENEWED', 'HTTP_RENEWED', 'HTTP_PARTIAL', 'CURRENT', 'TEMPORARY',
                'EXPOSURE', 'RECOVERY', 'MANUAL_ROUTES', 'EXTERNAL' => $result,
                default => 'CONTEXT',
            };
        } catch (Throwable) {
            return 'TEMPORARY';
        }
    }

    // Structured source inventory. A future provider must independently attest
    // scope and freshness; observing local metadata never creates external proof.
    public static function deadlines(array $state): array
    {
        $profile = $state['candidate']['profile'] ?? null;
        $private = $profile === AF_AGE_RuntimePaths::PRIVATE_RUNTIME;
        $local = $state['record']['results'][$profile]['checked'] ?? null;
        $guard = $state['guard']['record'] ?? [];
        return ['local' => is_int($local) ? $local + AF_AGE_RuntimeProtection::TTL : null,
            'http' => $private ? null : ($guard['expires'] ?? null),
            'external' => $private ? ($state['record']['protection']['expires'] ?? null) : ($guard['evidence_until'] ?? null),
            'source' => $private ? ($state['record']['protection']['source'] ?? null) : ($guard['evidence']['source'] ?? null)];
    }

    private static function notice(array $entry): ?string
    {
        if ($entry['manual']) {
            return $entry['result'];
        }
        if (is_int($entry['deadlines']['external']) && $entry['deadlines']['external'] > time()
            && $entry['deadlines']['external'] <= time() + 3 * 86400) {
            return 'EXTERNAL_DUE';
        }
        return $entry['admission'] === 'BLOCKED' && $entry['result'] !== 'WAITING' ? 'ADMISSION_CLOSED' : null;
    }

    public static function summary(?string $instance): array
    {
        try {
            $task = AF_AGE_MaintenanceTask::task();
            if ($task === null || (int)$task['enabled'] !== 1 || !AF_AGE_MaintenanceTask::shimCurrent()) {
                return ['status' => $task !== null && (int)$task['enabled'] !== 1 ? 'PAUSED' : 'UNREGISTERED'];
            }
            $record = (new AF_AGE_GuardStorage())->readMaintenance();
            $record = ($record['instance'] ?? null) === $instance ? $record : null;
            $tid = (int)$task['tid'];
            $cron = $record['cron'] ?? [];
            $cli = ($record['cli']['tid'] ?? null) === $tid ? $record['cli'] : [];
            $record = ($record['tid'] ?? null) === $tid ? $record : null;
            $last = (int)($record['last_run'] ?? 0);
            $next = (int)$task['nextrun'];
            $late = $last > 0 ? time() - $last > self::OVERDUE : $next > 0 && time() - $next > self::OVERDUE;
            $status = $late ? 'OVERDUE' : ($last === 0 ? 'PENDING' : 'ACTIVE');
            return compact('status', 'record', 'next', 'cron', 'cli', 'tid');
        } catch (Throwable) {
            return ['status' => 'UNAVAILABLE'];
        }
    }
}
