<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_MaintenanceTask
{
    public const FILE = 'af_age_security_maintenance';

    public static function task(): ?array
    {
        global $db;

        $query = $db->simple_select('tasks', 'tid,enabled,nextrun,lastrun', "file='".self::FILE."'", ['limit' => 2]);
        $first = $db->fetch_array($query);
        if ($first && $db->fetch_array($query)) {
            throw new RuntimeException('MAINTENANCE_TASK_CONFLICT');
        }
        return $first ?: null;
    }

    private static function shim(): string
    {
        return MYBB_ROOT.'inc/tasks/'.self::FILE.'.php';
    }

    public static function shimCurrent(): bool
    {
        $path = self::shim();
        $source = dirname(__DIR__).'/tasks/'.self::FILE.'.php';
        return is_file($path) && !is_link($path) && @filesize($path) === @filesize($source)
            && ($hash = @hash_file('sha256', $source)) !== false && @hash_file('sha256', $path) === $hash;
    }

    public static function register(): void
    {
        global $db, $cache, $lang;

        if (!defined('IN_ADMINCP') || !IN_ADMINCP || !function_exists('posix_geteuid') || posix_geteuid() <= 0) {
            throw new RuntimeException('MAINTENANCE_TASK_UNAVAILABLE');
        }
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function () use ($storage, $db, $cache, $lang): array {
            $task = self::task();
            if (!self::shimCurrent()) {
                $path = self::shim();
                $source = dirname(__DIR__).'/tasks/'.self::FILE.'.php';
                if (is_link($path) || file_exists($path) || !is_dir(dirname($path)) || is_link(dirname($path))) {
                    throw new RuntimeException('MAINTENANCE_TASK_CONFLICT');
                }
                $bytes = @file_get_contents($source, false, null, 0, 4096);
                $file = is_string($bytes) && $bytes !== '' && strlen($bytes) < 4096 ? @fopen($path, 'xb') : false;
                if (!$file) {
                    throw new RuntimeException('MAINTENANCE_TASK_UNAVAILABLE');
                }
                try {
                    if (fwrite($file, $bytes) !== strlen($bytes) || !fflush($file)) {
                        throw new RuntimeException('MAINTENANCE_TASK_UNAVAILABLE');
                    }
                } finally {
                    fclose($file);
                }
                clearstatcache(true, $path);
                if (!self::shimCurrent()) {
                    throw new RuntimeException('MAINTENANCE_TASK_UNAVAILABLE');
                }
            }
            if ($task === null) {
                $storage->initialize();
                require_once MYBB_ROOT.'inc/functions_task.php';
                $entry = [
                    'title' => $db->escape_string($lang->af_advancedgameengine_maintenance_task_title),
                    'description' => $db->escape_string($lang->af_advancedgameengine_maintenance_task_description),
                    'file' => self::FILE, 'minute' => '17', 'hour' => '*', 'day' => '*', 'month' => '*',
                    'weekday' => '*', 'enabled' => 1, 'logging' => 1,
                ];
                $entry['nextrun'] = fetch_next_run($entry);
                $db->insert_query('tasks', $entry);
                $cache->update_tasks();
            }
            return [];
        });
    }

    public static function deactivate(): void
    {
        global $db, $cache;

        (new AF_AGE_GuardStorage())->locked(static function () use ($db, $cache): array {
            $task = self::task();
            if ($task !== null && self::shimCurrent()) {
                // The stable, inert shim remains available for reactivation.
                $db->delete_query('tasks', 'tid='.(int)$task['tid']." AND file='".self::FILE."'");
                $cache->update_tasks();
            }
            return [];
        });
    }
}
