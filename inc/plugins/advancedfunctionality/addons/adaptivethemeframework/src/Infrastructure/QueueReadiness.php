<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Storage.php';

/** Read-only scheduler preflight. Do not invoke a task or change an operator's schedule. */
final class QueueReadiness
{
    public static function inspect(object $db): array
    {
        $issues = [];
        if (!function_exists('af_task_runtime_available') || !af_task_runtime_available('adaptivethemeframework')) {
            $issues['runtime'] = 'Проверьте активность AF и ATF и доступность bootstrap.';
        }
        if (!defined('ATF_STUDIO_WORKER_ENABLED') || ATF_STUDIO_WORKER_ENABLED !== true) {
            $issues['worker'] = 'Обработчик выключен. После проверки лимитов D-08 задайте ATF_STUDIO_WORKER_ENABLED=true для ACP и MyBB Tasks.';
        }
        if (defined('ATF_STUDIO_LIMITS') && !is_array(ATF_STUDIO_LIMITS)) {
            $issues['limits'] = 'Исправьте ATF_STUDIO_LIMITS. Ожидается массив лимитов.';
        }
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true
            || !$db->table_exists('af_atf_operations') || !$db->table_exists('af_atf_build_artifacts')) {
            $issues['schema'] = 'Проверьте ATF_STUDIO_SCHEMA_ENABLED и обновите схему Studio.';
        }
        try {
            Storage::configured();
            if (!function_exists('fsync') || !function_exists('link')) throw new \RuntimeException();
        } catch (\Throwable $error) {
            $issues['storage'] = 'Проверьте ATF_STORAGE_VERIFIED, ATF_STORAGE_ROOTS, права, единый раздел, link и fsync по D-05.';
        }
        $source = dirname(__DIR__, 2).'/tasks/af_atf_operations.php';
        $installed = MYBB_ROOT.'inc/tasks/af_atf_operations.php';
        if (!is_readable($source) || !is_file($installed) || !is_readable($installed) || is_link($installed)
            || !($hash = hash_file('sha256', $source)) || $hash !== hash_file('sha256', $installed)) {
            $issues['file'] = 'Файл inc/tasks/af_atf_operations.php отсутствует или отличается. Выполните обновление задачи через Studio.';
        }
        $query = $db->write_query("SELECT tid,enabled,lastrun,nextrun,locked FROM ".TABLE_PREFIX."tasks
            WHERE file='af_atf_operations' LIMIT 2", true);
        $row = $query ? $db->fetch_array($query) : null;
        if (!$query) {
            $issues['scheduler'] = 'Не удалось прочитать таблицу задач MyBB. Проверьте доступ к БД.';
        } elseif (!$row) {
            $issues['registration'] = 'Задача не зарегистрирована. Обновите схему Studio и задачу MyBB.';
        } elseif ($db->fetch_array($query)) {
            $issues['duplicate'] = 'Обнаружены дубликаты af_atf_operations. Сверьте записи в диспетчере задач MyBB.';
        } elseif ((int)$row['enabled'] !== 1) {
            $issues['disabled'] = 'Задача отключена. В диспетчере задач MyBB включите ATF Theme Studio (af_atf_operations).';
        } elseif ((int)$row['nextrun'] <= 0 || (int)$row['nextrun'] < time() - 300
            || ((int)$row['locked'] > 0 && (int)$row['locked'] < time() - 300)) {
            $issues['overdue'] = 'Запуск просрочен или блокировка устарела. Проверьте расписание, вызовы планировщика MyBB и журнал задач.';
        }
        return ['issues'=>$issues, 'last'=>(int)($row['lastrun'] ?? 0), 'next'=>(int)($row['nextrun'] ?? 0)];
    }

    public static function ensure(object $db): void
    {
        $issues = self::inspect($db)['issues'];
        if ($issues) throw new \DomainException('atf.queue_'.array_key_first($issues));
    }
}
