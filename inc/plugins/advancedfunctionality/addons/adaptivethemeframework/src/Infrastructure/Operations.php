<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** One idempotent, resumable step per MyBB task invocation. Writer connection only. */
final class Operations
{
    private const LIMITS = ['attempts' => 3, 'seconds' => 10, 'bytes' => 67108864,
        'upload' => 4194304, 'pixels' => 4000000, 'entries' => 256, 'archive' => 16777216, 'ratio' => 20];

    public const SETTINGS_GROUP = 'af_atf_studio';

    public function __construct(private readonly object $db, private readonly array $limits = []) {}

    public static function registerSettings(): void
    {
        global $lang;
        $locale = explode('/', (string)($lang->language ?? ''), 2)[0];
        $manifest = require dirname(__DIR__, 2).'/manifest.php';
        $labels = $manifest['lang'][$locale]['admin'] ?? $manifest['lang']['english']['admin'];
        $hint = $labels['atf_studio_limits_hint'];
        af_ensure_settinggroup(self::SETTINGS_GROUP, $labels['atf_studio_title'], $hint);
        $order = 0;
        foreach (['attempts', 'seconds', 'bytes', 'upload', 'pixels'] as $key) {
            $cap = self::LIMITS[$key];
            af_ensure_setting(self::SETTINGS_GROUP, 'af_atf_studio_limit_'.$key, $labels['atf_studio_limit_'.$key],
                $hint.' (1–'.$cap.')', 'numeric', (string)$cap, ++$order, true);
        }
        foreach (['worker','media'] as $key) {
            $label = $labels['atf_studio_setting_'.$key];
            af_ensure_setting(self::SETTINGS_GROUP, 'af_atf_studio_'.$key, $label, $label, 'yesno', '1', ++$order, true);
        }
        // A running ACP process can still have a previous manifest in its PHP cache during an update.
        af_ensure_setting(self::SETTINGS_GROUP, 'af_atf_studio_import',
            $labels['atf_studio_setting_import'] ?? 'Studio package import',
            $labels['atf_studio_setting_import_help'] ?? 'Allow authorized administrators to upload packages for validation and import.',
            'yesno', '0', ++$order, true);
        af_ensure_setting(self::SETTINGS_GROUP, 'af_atf_studio_auto_accept_media',
            $labels['atf_studio_setting_auto_accept_media'] ?? 'Automatic media acceptance',
            $labels['atf_studio_setting_auto_accept_media_help']
                ?? 'Automatically add verified media uploaded by admins with the Studio resource and security permissions.',
            'yesno', '0', ++$order, true);
        foreach (['script_preview'=>'1','trusted_js'=>'0'] as $key=>$default) {
            $label = $labels['atf_studio_setting_'.$key] ?? $key;
            af_ensure_setting(self::SETTINGS_GROUP, 'af_atf_studio_'.$key, $label, $label,
                'yesno', $default, ++$order, true);
        }
        if (function_exists('rebuild_settings')) af_rebuild_and_reload_settings();
    }

    public static function deploymentIssue(): string
    {
        if (!defined('ATF_STUDIO_LIMITS')) return '';
        if (!is_array(ATF_STUDIO_LIMITS)) return 'atf.queue_limits';
        foreach (ATF_STUDIO_LIMITS as $key=>$value) {
            if (!isset(self::LIMITS[$key])) continue;
            if ((!is_int($value)
                && !(is_string($value) && preg_match('/^[0-9]+$/D', $value))) || (int)$value < 1) {
                return 'atf.queue_budget';
            }
        }
        return '';
    }

    private static function bounded(mixed $value, int $cap): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d+$/D', $value))) return 1;
        return max(1, min($cap, (int)$value));
    }

    public function limit(string $name): int
    {
        $cap = self::LIMITS[$name] ?? throw new \DomainException('atf.unknown_limit');
        global $mybb;
        $server = defined('ATF_STUDIO_LIMITS') && is_array(ATF_STUDIO_LIMITS) ? ATF_STUDIO_LIMITS : [];
        $setting = $mybb->settings['af_atf_studio_limit_'.$name] ?? $cap;
        return min(self::bounded($server[$name] ?? $cap, $cap), self::bounded($setting, $cap),
            self::bounded($this->limits[$name] ?? $cap, $cap));
    }

    private function query(string $sql): mixed
    {
        $result = $this->db->write_query(str_replace('{queue}', TABLE_PREFIX.'af_atf_operations', $sql), true);
        if ($result === false) {
            throw new \RuntimeException('atf.queue_database');
        }
        return $result;
    }

    public function enqueue(string $kind, int $actor, int $target, string $digest, string $request): int
    {
        if ($actor < 1 || $target < 1 || !preg_match('/^[a-z_]{1,32}$/D', $kind)
            || !preg_match('/^[0-9a-f]{64}$/D', $digest) || $request === '') {
            throw new \DomainException('atf.invalid_operation');
        }
        require_once __DIR__.'/QueueReadiness.php';
        QueueReadiness::ensure($this->db);
        $key = hash('sha256', "$kind:$actor:$target:$digest:$request");
        $diagnostic = bin2hex(random_bytes(12));
        $this->query("INSERT INTO {queue}
            (kind,actor,target,input_digest,request_key,diagnostic_id,state,journal,created_at,updated_at)
            VALUES ('{$kind}',{$actor},{$target},'{$digest}','{$key}','{$diagnostic}','queued',
                JSON_ARRAY(),UNIX_TIMESTAMP(),UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
        return (int)$this->db->insert_id();
    }

    public function cancel(int $id, int $actor, ?string $kind = null): bool
    {
        $filter = $kind === null ? '' : " AND kind='".$this->db->escape_string($kind)."'";
        $lock = hash('sha256', TABLE_PREFIX.'af_atf_operations');
        $acquired = $this->db->fetch_array($this->query("SELECT GET_LOCK('{$lock}',0) AS acquired"));
        if ((int)($acquired['acquired'] ?? 0) !== 1) {
            // A worker may be active on another job. A queued job is still safe to cancel with CAS.
            $state = "state='queued'";
        } else {
            $state = "(state='queued' OR (state='running' AND lease_until<=UNIX_TIMESTAMP()))";
        }
        try {
            $this->query("UPDATE {queue} SET state='cancelled',lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP(),
                journal=JSON_ARRAY_APPEND(journal,'$',JSON_OBJECT('code','atf.cancelled','step',progress,
                    'state','cancelled','time',UNIX_TIMESTAMP()))
                WHERE id={$id} AND actor={$actor} AND {$state}{$filter}");
            return $this->db->affected_rows() === 1;
        } finally {
            if ((int)($acquired['acquired'] ?? 0) === 1) $this->query("SELECT RELEASE_LOCK('{$lock}')");
        }
    }

    /** Reuse immutable job inputs and preserve the diagnostic ID and step history. */
    public function retry(int $id, int $actor, ?string $kind = null): bool
    {
        require_once __DIR__.'/QueueReadiness.php';
        QueueReadiness::ensure($this->db);
        $filter = $kind === null ? '' : " AND kind='".$this->db->escape_string($kind)."'";
        $this->query("UPDATE {queue} SET state='queued',attempts=0,lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP(),
            journal=JSON_ARRAY_APPEND(journal,'$',JSON_OBJECT('code','atf.retry_requested','step',progress,
                'state','queued','time',UNIX_TIMESTAMP()))
            WHERE id={$id} AND actor={$actor} AND state IN ('failed','cancelled') AND JSON_LENGTH(journal)<100{$filter}");
        return $this->db->affected_rows() === 1;
    }

    public function metrics(): array
    {
        $result = $this->query('SELECT state,COUNT(*) AS total FROM {queue} GROUP BY state');
        $counts = [];
        while ($row = $this->db->fetch_array($result)) {
            $counts[$row['state']] = (int)$row['total'];
        }
        return $counts;
    }

    public function recent(): array
    {
        $query = $this->query("SELECT id,kind,actor,target,state,attempts,progress,diagnostic_id,
            (state='running' AND lease_until<=UNIX_TIMESTAMP()) AS expired,updated_at-created_at AS duration,
            JSON_UNQUOTE(JSON_EXTRACT(journal, CONCAT('$[', GREATEST(1,JSON_LENGTH(journal))-1, '].code'))) AS reason,
            JSON_EXTRACT(journal, CONCAT('$[', GREATEST(1,JSON_LENGTH(journal))-1, '].elapsedMs')) AS elapsed_ms
            FROM {queue} ORDER BY id DESC LIMIT 30");
        $recent = [];
        while ($row = $this->db->fetch_array($query)) $recent[] = $row;
        return $recent;
    }

    /** Handlers stage by operation ID and progress. They must not activate public state. */
    public function tick(array $handlers, ?callable $onRead = null): ?string
    {
        $lock = hash('sha256', TABLE_PREFIX.'af_atf_operations');
        $row = $this->db->fetch_array($this->query("SELECT GET_LOCK('{$lock}',0) AS acquired"));
        if (!isset($row['acquired'])) throw new \RuntimeException('atf.queue_lock');
        if ((int)$row['acquired'] !== 1) {
            return null;
        }
        $completed = null;
        try {
            $maximum = $this->limit('attempts');
            $this->query("UPDATE {queue} SET journal=JSON_ARRAY_APPEND(journal,'$',JSON_OBJECT(
                    'code',IF(state='running','atf.lease_expired','atf.attempt_limit'), 'step',progress,
                    'state',IF(attempts>={$maximum},'failed','queued'),'time',UNIX_TIMESTAMP())),
                state=IF(attempts>={$maximum},'failed','queued'),lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP()
                WHERE (state='running' AND lease_until<=UNIX_TIMESTAMP()) OR (state='queued' AND attempts>={$maximum})");
            $job = $this->db->fetch_array($this->query("SELECT * FROM {queue}
                WHERE state='queued' ORDER BY updated_at,id LIMIT 1"));
            if ($onRead !== null) $onRead();
            if (!$job) {
                return null;
            }
            $id = (int)$job['id'];
            $lease = bin2hex(random_bytes(16));
            $this->query("UPDATE {queue} SET state='running',attempts=attempts+1,
                lease='{$lease}',lease_until=UNIX_TIMESTAMP()+60,updated_at=UNIX_TIMESTAMP()
                WHERE id={$id} AND state='queued'");
            if ($this->db->affected_rows() !== 1) {
                return null;
            }
            $progress = (int)$job['progress'];
            $attempts = (int)$job['attempts'] + 1;
            $started = microtime(true);
            $deadline = $started + $this->limit('seconds');
            $code = '';
            try {
                $handler = $handlers[$job['kind']] ?? throw new \DomainException('atf.unknown_job');
                $next = $handler($job, $deadline, $this->limit('bytes'));
                if ($job['kind'] === 'inspect_cleanup' && is_string($next) && preg_match('/^atf\.cleanup_[a-z_]+$/D', $next)) {
                    $code = $next;
                    $next = 100;
                }
                if (!is_int($next) || $next <= $progress || $next > 100 || microtime(true) > $deadline) {
                    throw new \RuntimeException('atf.step_failed');
                }
                $progress = $next;
                $state = $next === 100 ? 'done' : 'queued';
                $attempts = 0;
            } catch (\Throwable $error) {
                $state = $attempts >= $maximum ? 'failed' : 'queued';
                $code = preg_match('/^atf\.[a-z0-9_]{1,64}$/D', $error->getMessage())
                    ? $error->getMessage() : 'atf.worker_error';
                error_log('[ATF] '.$job['diagnostic_id'].' '.$error::class);
            }
            $elapsed = max(0, (int)round((microtime(true) - $started) * 1000));
            $this->query("UPDATE {queue} SET state='{$state}',progress={$progress},attempts={$attempts},
                lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP(),
                journal=JSON_ARRAY_APPEND(journal,'$',JSON_OBJECT('code','{$code}','step',{$progress},'state','{$state}','time',UNIX_TIMESTAMP(),'elapsedMs',{$elapsed}))
                WHERE id={$id} AND state='running' AND lease='{$lease}' AND lease_until>UNIX_TIMESTAMP()");
            if ($this->db->affected_rows() !== 1) {
                throw new \RuntimeException('atf.lease_lost');
            }
            if ($state === 'done' && in_array($job['kind'], ['compile_snapshot','compile_preview'], true)) {
                $completed = ['operationId'=>$id,'snapshotId'=>(int)$job['target'],'kind'=>$job['kind']];
            }
            return $job['diagnostic_id'];
        } finally {
            $this->query("SELECT RELEASE_LOCK('{$lock}')");
            if ($completed !== null) {
                require_once dirname(__DIR__).'/Runtime/Events.php';
                \ATF\Runtime\Events::notify('build.completed', $completed);
            }
        }
    }
}
