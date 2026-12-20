<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Application\StudioV1;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/Library.php';
require_once __DIR__.'/Preferences.php';
require_once __DIR__.'/SystemSeeds.php';

/** Resume the last committed cursor. Each writer must tolerate replay after an uncertain commit. */
final class Journal
{
    public const STEPS = ['migration.snapshot'=>'M1','migration.seed'=>'M2',
        'migration.library'=>'M3','migration.preferences'=>'M4'];

    public static function advance(object $db, string $action, string $digest, int $actor): array
    {
        $step = self::STEPS[$action] ?? throw new DomainException('atf.migration_step');
        if ($actor < 1 || !preg_match('/^[0-9a-f]{64}$/D', $digest) || !StudioV1::allowed('security')
            || ($step === 'M2' && !StudioV1::allowed('create')) || ($step === 'M3' && !StudioV1::allowed('assets'))) {
            throw new DomainException('atf.migration_permission');
        }
        $table = TABLE_PREFIX.'af_atf_migrations';
        $lock = hash('sha256', $table);
        $query = static fn(string $sql) => $db->write_query($sql, true) ?: throw new RuntimeException('atf.migration_journal');
        $result = $db->fetch_array($query("SELECT GET_LOCK('{$lock}',0) AS acquired"));
        if ((int)($result['acquired'] ?? 0) !== 1) throw new DomainException('atf.migration_busy');
        try {
            $where = "source_digest='{$digest}' AND version=1";
            $records = $query("SELECT step,state,position_id FROM {$table} WHERE {$where}");
            $steps = [];
            while ($row = $db->fetch_array($records)) $steps[$row['step']] = $row;
            foreach (self::STEPS as $required) {
                if ($required === $step) break;
                if (($steps[$required]['state'] ?? null) !== 'completed') throw new DomainException('atf.migration_order');
            }
            $cursor = (int)($steps[$step]['position_id'] ?? 0);
            $completed = ($steps[$step]['state'] ?? null) === 'completed';
            if ($completed && $step === 'M1') {
                try {
                    \ATF\Infrastructure\Storage::configured()->readPrivate($digest, 16777216);
                } catch (DomainException $error) {
                    // A missing archive can be rebuilt under the original digest. Never replace corrupt bytes.
                    if ($error->getMessage() !== 'atf.storage_file') throw $error;
                    $completed = false;
                }
            }
            if ($completed) {
                return compact('step','cursor') + ['state'=>'completed','reused'=>true];
            }
            $attempt = bin2hex(random_bytes(12));
            $events = TABLE_PREFIX.'af_atf_migration_events';
            $record = static function (string $state, int $position, string $code) use (
                $query, $events, $digest, $step, $attempt, $actor
            ): void {
                $query("INSERT INTO {$events}
                    (source_digest,version,step,attempt,state,position_id,diagnostic,actor,created_at)
                    VALUES ('{$digest}',1,'{$step}','{$attempt}','{$state}',{$position},'{$code}',{$actor},UNIX_TIMESTAMP())");
            };
            $record('started', $cursor, isset($steps[$step]) ? 'resume' : 'initial');
            $query("INSERT INTO {$table} (source_digest,version,step,state,position_id,actor,updated_at)
                VALUES ('{$digest}',1,'{$step}','running',0,{$actor},UNIX_TIMESTAMP())
                ON DUPLICATE KEY UPDATE state='running',actor={$actor},updated_at=UNIX_TIMESTAMP()");
            try {
                if ($step === 'M4') {
                    \ATF\Infrastructure\Storage::configured()->readPrivate($digest, 16777216);
                    $current = Inventory::plan();
                    if ($current['blockers'] || !hash_equals($digest, $current['sourceDigest'])) {
                        throw new DomainException('atf.migration_stale');
                    }
                }
                $data = match ($step) {
                    'M1'=>Inventory::plan($digest),
                    'M2'=>SystemSeeds::register($db, $digest, $actor),
                    'M3'=>Library::step($db, $digest, $cursor, $actor),
                    'M4'=>Preferences::batch($db, $cursor, $digest),
                };
                $cursor = (int)($data['cursor'] ?? 0);
                $state = ($data['done'] ?? true) ? 'completed' : 'running';
                if (!empty($data['pendingFamilies'])) $state = 'awaiting_mapping';
                $record('processed', $cursor, $state);
                $query("UPDATE {$table} SET state='{$state}',position_id={$cursor},updated_at=UNIX_TIMESTAMP()
                    WHERE {$where} AND step='{$step}'");
                return ['step'=>$step, 'journalState'=>$state] + $data;
            } catch (\Throwable $error) {
                $state = $error instanceof DomainException ? 'failed' : 'recovery_required';
                $db->write_query("UPDATE {$table} SET state='{$state}',updated_at=UNIX_TIMESTAMP()
                    WHERE {$where} AND step='{$step}' AND state='running'", true);
                $code = $error instanceof DomainException && preg_match('/^atf\.[a-z0-9_]{1,60}$/D', $error->getMessage())
                    ? $error->getMessage() : 'atf.migration_uncertain';
                $record($state, (int)($steps[$step]['position_id'] ?? 0), $code);
                throw $error;
            }
        } finally {
            $db->write_query("SELECT RELEASE_LOCK('{$lock}')", true);
        }
    }
}
