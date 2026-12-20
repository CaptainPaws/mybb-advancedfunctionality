<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Audit
{
    /** Best effort at the ACP boundary. Family and compatibility saves already audit atomically. */
    public static function record(object $db, int $actor, string $action, int $target, int $revision,
        string $outcome, string $id): void
    {
        if ($actor < 1 || !preg_match('/^[a-z_]+\.[a-z_]+$/D', $action)
            || !in_array($outcome, ['saved','failed','denied','conflict'], true)
            || !preg_match('/^[a-f0-9]{24}$/D', $id)) return;
        $target = max(0, $target);
        $revision = max(0, $revision);
        $table = TABLE_PREFIX.'af_atf_audit_log';
        try {
            if (!$db->table_exists('af_atf_audit_log')) throw new \RuntimeException();
            if (!$db->write_query("INSERT INTO {$table}
                (actor,action,target,revision,outcome,correlation_id,created_at)
                VALUES ({$actor},'{$action}',{$target},{$revision},'{$outcome}','{$id}',UNIX_TIMESTAMP())", true)) {
                throw new \RuntimeException();
            }
        } catch (\Throwable $error) {
            error_log("[ATF] {$id} audit_unavailable {$actor} {$action} {$target} {$revision} {$outcome}");
        }
    }
}
