<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/cron_php.php';

final class AF_AGE_Cron
{
    public const SCHEDULE = '17 * * * *';
    private const VERIFICATION_TTL = 7 * 86400;
    public const ERRORS = ['AGE_CRON_ACCOUNT_MISMATCH', 'AGE_CRON_CONTEXT_MISMATCH', 'AGE_CRON_TASK_CHANGED',
        'AGE_CRON_UNAVAILABLE', 'GUARD_BUSY'];
    private static ?string $documentRoot = null;
    private static ?int $taskId = null;
    private static bool $completed = false;

    public static function documentRoot(): ?string
    {
        return self::$documentRoot;
    }

    public static function authorized(int $tid): bool
    {
        return PHP_SAPI === 'cli' && self::$taskId === $tid;
    }

    public static function completed(): void
    {
        self::$completed = true;
    }

    private static function snapshot(array $placement, array $record): ?array
    {
        $context = $placement['context'];
        $candidate = $placement['effective'];
        if (empty($candidate['prepared']) || empty($candidate['available']) || !is_string($context['document'] ?? null)) {
            return null;
        }
        return [
            'context' => $context,
            'fingerprint' => $candidate['fingerprint'],
            'binding' => hash('sha256', serialize($record['prepared'])),
            'issuer' => AF_AGE_SecurityEvidence::issuer(),
        ];
    }

    private static function currentSnapshot(AF_AGE_GuardStorage $storage, string $instance): ?array
    {
        $record = AF_AGE_RuntimePlacement::record($storage, $instance) ?? [];
        return self::snapshot(AF_AGE_RuntimePaths::discover($instance, $record['prepared'] ?? null), $record);
    }

    public static function configure(string $instance, ?string $requested): void
    {
        $storage = new AF_AGE_GuardStorage();
        $task = AF_AGE_MaintenanceTask::task();
        if ((int)($task['enabled'] ?? 0) !== 1 || !AF_AGE_MaintenanceTask::shimCurrent()) {
            throw new RuntimeException('AGE_CRON_TASK_CHANGED');
        }
        $tid = (int)$task['tid'];
        $record = AF_AGE_RuntimePlacement::record($storage, $instance) ?? [];
        $snapshot = self::snapshot(AF_AGE_RuntimePaths::discover($instance, $record['prepared'] ?? null), $record);
        if ($snapshot === null) {
            throw new RuntimeException('AGE_CRON_CONTEXT_MISMATCH');
        }
        if (self::account($snapshot['context']['uid']) === null) {
            throw new RuntimeException('AGE_CRON_SITE_ACCOUNT_UNKNOWN');
        }
        $entry = $storage->readMaintenance() ?? [];
        $observed = ($entry['instance'] ?? null) === $instance && ($entry['cli']['tid'] ?? null) === $tid
            ? ($entry['cli']['binary'] ?? null) : null;
        // Probe outside the Guard lock. Recheck the installation before saving anything.
        $verified = AF_AGE_CronPhp::discover($requested, $observed, $snapshot + ['profile' => $record['prepared']['profile']]);
        if (self::command($tid, $verified['identity']['path']) === null) {
            throw new RuntimeException('AGE_CRON_UNAVAILABLE');
        }

        $storage->locked(static function () use ($storage, $instance, $tid, $snapshot, $verified): array {
            $task = AF_AGE_MaintenanceTask::task();
            if ((int)($task['tid'] ?? 0) !== $tid || (int)($task['enabled'] ?? 0) !== 1 || !AF_AGE_MaintenanceTask::shimCurrent()) {
                throw new RuntimeException('AGE_CRON_TASK_CHANGED');
            }
            if (self::currentSnapshot($storage, $instance) !== $snapshot
                || AF_AGE_CronPhp::identity($verified['candidate']) !== $verified['identity']) {
                throw new RuntimeException('AGE_CRON_CONTEXT_MISMATCH');
            }
            $entry = $storage->readMaintenance() ?? [];
            if (($entry['instance'] ?? null) !== $instance) {
                $entry = ['instance' => $instance];
            }
            if (($entry['cron']['tid'] ?? null) !== $tid || ($entry['cron']['snapshot'] ?? null) !== $snapshot) {
                unset($entry['cli']);
                $entry['cron'] = ['tid' => $tid, 'snapshot' => $snapshot, 'configured' => time()];
            }
            $entry['cron']['php'] = $verified;
            $storage->saveMaintenance($entry);
            return [];
        });
    }

    public static function setup(?string $instance, int $tid, array $config): array
    {
        if ($instance === null) {
            return ['error' => 'AGE_CRON_CONTEXT_MISMATCH'];
        }
        try {
            $snapshot = self::currentSnapshot(new AF_AGE_GuardStorage(), $instance);
            if ($snapshot === null) {
                return ['error' => 'AGE_CRON_CONTEXT_MISMATCH'];
            }
            $account = self::account($snapshot['context']['uid']);
            if ($account === null) {
                return ['error' => 'AGE_CRON_SITE_ACCOUNT_UNKNOWN'];
            }
            if (($config['tid'] ?? null) !== $tid || ($config['snapshot'] ?? null) !== $snapshot) {
                return ['error' => 'cron_setup_required', 'account' => $account];
            }
            $php = $config['php'] ?? [];
            $candidate = $php['candidate'] ?? null;
            $checked = $php['checked'] ?? null;
            if (!is_string($candidate) || !is_int($checked) || $checked > time() || $checked <= time() - self::VERIFICATION_TTL
                || ($identity = AF_AGE_CronPhp::identity($candidate)) === null || $identity !== ($php['identity'] ?? null)) {
                return ['error' => 'cron_setup_required', 'account' => $account];
            }
            $command = self::command($tid, $identity['path']);
            return $command === null ? ['error' => 'AGE_CRON_UNAVAILABLE', 'account' => $account]
                : ['command' => $command, 'account' => $account, 'php_path' => $identity['path']];
        } catch (Throwable) {
            return ['error' => 'AGE_CRON_UNAVAILABLE'];
        }
    }

    private static function account(int $uid): ?string
    {
        $account = $uid > 0 && function_exists('posix_getpwuid') ? @posix_getpwuid($uid) : null;
        return is_array($account) && ($account['uid'] ?? null) === $uid && is_string($account['name'] ?? null)
            && preg_match('/\A[A-Za-z0-9_.-]+\z/D', $account['name']) ? $account['name'] : null;
    }

    public static function dispatch(int $tid): string
    {
        if (PHP_SAPI !== 'cli' || !defined('IN_TASK') || !IN_TASK || !function_exists('af_is_addon_enabled')
            || !AF_AGE_State::afActive()
            || !af_is_addon_enabled('advancedgameengine') || ($instance = AF_AGE_Configuration::instanceId()) === null) {
            throw new RuntimeException('AGE_CRON_UNAVAILABLE');
        }
        $storage = new AF_AGE_GuardStorage();
        $outcome = $storage->locked(static function () use ($storage, $instance, $tid): array {
            $task = AF_AGE_MaintenanceTask::task();
            if ((int)($task['tid'] ?? 0) !== $tid || (int)($task['enabled'] ?? 0) !== 1 || !AF_AGE_MaintenanceTask::shimCurrent()) {
                throw new RuntimeException('AGE_CRON_TASK_CHANGED');
            }
            $entry = $storage->readMaintenance() ?? [];
            $snapshot = $entry['cron']['snapshot'] ?? [];
            if (($entry['instance'] ?? null) !== $instance || ($entry['cron']['tid'] ?? null) !== $tid
                || !is_string($snapshot['context']['document'] ?? null)) {
                throw new RuntimeException('AGE_CRON_CONTEXT_MISMATCH');
            }
            if ($snapshot['context']['uid'] !== posix_geteuid() || $snapshot['context']['gid'] !== posix_getegid()) {
                throw new RuntimeException('AGE_CRON_ACCOUNT_MISMATCH');
            }
            self::$documentRoot = $snapshot['context']['document'];
            try {
                $record = AF_AGE_RuntimePlacement::record($storage, $instance) ?? [];
                $placement = AF_AGE_RuntimePaths::discover($instance, $record['prepared'] ?? null);
                if (self::snapshot($placement, $record) !== $snapshot) {
                    throw new RuntimeException('AGE_CRON_CONTEXT_MISMATCH');
                }
                self::$taskId = $tid;
                self::$completed = false;

                // An explicit task preserves MyBB's native lock and schedule updates.
                if (!run_task($tid)) {
                    return ['status' => 'AGE_CRON_SKIPPED'];
                }
                if (!self::$completed) {
                    throw new RuntimeException('AGE_CRON_UNAVAILABLE');
                }
                return ['status' => 'AGE_CRON_OBSERVED'];
            } finally {
                self::$documentRoot = null;
                self::$taskId = null;
            }
        });
        return $outcome['status'];
    }

    public static function observation(array $prior, int $tid, int $now): array
    {
        $last = ($prior['tid'] ?? null) === $tid ? ($prior['last'] ?? 0) : 0;
        $gap = $now - $last;
        $count = $gap < 45 * 60 ? ($prior['count'] ?? 1)
            : ($gap <= 90 * 60 ? min(3, ($prior['count'] ?? 1) + 1) : 1);
        return ['tid' => $tid, 'last' => $gap < 45 * 60 ? $last : $now, 'seen' => $now, 'count' => $count,
            'binary' => @realpath(PHP_BINARY) ?: null];
    }

    private static function command(int $tid, string $binary): ?string
    {
        $root = realpath(MYBB_ROOT);
        $task = $root === false ? false : realpath($root.'/task.php');
        $adapter = realpath(dirname(__DIR__).'/cli/security_maintenance.php');
        if ($root === false || $task !== $root.'/task.php' || !is_file($task) || $adapter === false
            || !str_starts_with($adapter, $root.'/') || $tid <= 0) {
            return null;
        }
        // Cron treats percent specially even inside shell quotes.
        if (!str_starts_with($binary, '/') || preg_match('/[%\x00-\x1f\x7f]/', $binary.$adapter)) {
            return null;
        }
        // Quote each path independently. Apostrophes cannot escape the command.
        $quote = static fn (string $path): string => "'".str_replace("'", "'\\''", $path)."'";
        return $quote($binary).' '.$quote($adapter).' '.$tid;
    }
}
