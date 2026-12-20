<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Storage.php';
require_once __DIR__.'/StudioSchema.php';

/** Read-only scheduler preflight. Do not invoke a task or change an operator's schedule. */
final class QueueReadiness
{
    public static function inspect(object $db, ?array $missing = null): array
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
            || ($missing ?? StudioSchema::missing($db))) {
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
        $enabled = $row && (int)$row['enabled'] === 1 && !isset($issues['duplicate']);
        $flag = !defined('ATF_STUDIO_WORKER_ENABLED') ? 'не задан' :
            (ATF_STUDIO_WORKER_ENABLED === true ? 'true' : (ATF_STUDIO_WORKER_ENABLED === false ? 'false' : 'неверный тип'));
        $read = 0;
        if ($enabled && !isset($issues['file']) && $db->table_exists('af_atf_worker_health')) {
            $tid = (int)$row['tid'];
            $health = $db->write_query("SELECT checked_at,UNIX_TIMESTAMP()-checked_at AS age_seconds
                FROM ".TABLE_PREFIX."af_atf_worker_health WHERE id=1 AND task_id={$tid} AND script_hash='{$hash}'", true);
            $proof = $health ? $db->fetch_array($health) : null;
            $read = (int)($proof['checked_at'] ?? 0);
            if ($proof && !$read) {
                $issues['task_flag'] = 'В процессе MyBB Tasks ATF_STUDIO_WORKER_ENABLED отсутствует или не равен true. Сверьте общую конфигурацию с ACP и дождитесь следующего запуска.';
            } elseif (!$proof || (int)$proof['age_seconds'] < 0 || (int)$proof['age_seconds'] > 300) {
                $issues['heartbeat'] = 'Нет свежего подтверждения чтения очереди. Дождитесь штатного запуска и обновите страницу. Если отметка не появилась, проверьте журнал MyBB Tasks, версию PHP, флаги и права хранилища именно процесса задачи.';
            }
        } elseif (!$db->table_exists('af_atf_worker_health')) {
            $issues['health'] = 'Обновите схему Studio для проверки состояния обработчика.';
        }
        return ['enabled'=>$enabled, 'flag'=>$flag, 'read'=>$read, 'issues'=>$issues, 'last'=>(int)($row['lastrun'] ?? 0), 'next'=>(int)($row['nextrun'] ?? 0)];
    }

    public static function ensure(object $db): void
    {
        $issues = self::inspect($db)['issues'];
        if ($issues) throw new \DomainException('atf.queue_'.array_key_first($issues));
    }
}
