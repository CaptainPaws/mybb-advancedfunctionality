<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** One idempotent, resumable step per MyBB task invocation. Writer connection only. */
final class Operations
{
    private const LIMITS = ['attempts' => 3, 'seconds' => 10, 'bytes' => 67108864,
        'upload' => 4194304, 'pixels' => 4000000, 'entries' => 256, 'archive' => 16777216, 'ratio' => 20];

    public function __construct(private readonly object $db, private readonly array $limits = []) {}

    public function limit(string $name): int
    {
        $cap = self::LIMITS[$name] ?? throw new \DomainException('atf.unknown_limit');
        return max(1, min($cap, (int)($this->limits[$name] ?? $cap)));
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
        $this->query("UPDATE {queue} SET state='cancelled',updated_at=UNIX_TIMESTAMP()
            WHERE id={$id} AND actor={$actor} AND state='queued'{$filter}");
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

    /** Handlers stage by operation ID and progress. They must not activate public state. */
    public function tick(array $handlers, ?callable $onRead = null): ?string
    {
        $lock = hash('sha256', TABLE_PREFIX.'af_atf_operations');
        $row = $this->db->fetch_array($this->query("SELECT GET_LOCK('{$lock}',0) AS acquired"));
        if (empty($row['acquired'])) {
            return null;
        }
        try {
            $maximum = $this->limit('attempts');
            $this->query("UPDATE {queue} SET state=IF(attempts>={$maximum},'failed','queued'),
                lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP()
                WHERE state='running' AND lease_until<=UNIX_TIMESTAMP()");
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
            $deadline = microtime(true) + $this->limit('seconds');
            $code = '';
            try {
                $handler = $handlers[$job['kind']] ?? throw new \DomainException('atf.unknown_job');
                $next = $handler($job, $deadline, $this->limit('bytes'));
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
            $this->query("UPDATE {queue} SET state='{$state}',progress={$progress},attempts={$attempts},
                lease=NULL,lease_until=0,updated_at=UNIX_TIMESTAMP(),
                journal=JSON_ARRAY_APPEND(journal,'$',JSON_OBJECT('code','{$code}','step',{$progress},'state','{$state}','time',UNIX_TIMESTAMP()))
                WHERE id={$id} AND state='running' AND lease='{$lease}' AND lease_until>UNIX_TIMESTAMP()");
            if ($this->db->affected_rows() !== 1) {
                throw new \RuntimeException('atf.lease_lost');
            }
            return $job['diagnostic_id'];
        } finally {
            $this->query("SELECT RELEASE_LOCK('{$lock}')");
        }
    }
}
