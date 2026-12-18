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
        AF_Task_Manager::requireSync('register', 'advancedgameengine', true);
    }
}
