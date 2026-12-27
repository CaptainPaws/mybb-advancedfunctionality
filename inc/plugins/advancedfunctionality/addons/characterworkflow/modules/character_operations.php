<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

enum AF_CWF_CharacterOperationType: string
{
    case SpecializationChange = 'acs.specialization.change';
    case CompetencyDevelopment = 'acs.competency.development';
    case LegacyCompetencies = 'acs.starting_competencies.legacy_grant';
}

enum AF_CWF_CharacterOperationAction: string
{
    case Submit = 'submit';
    case Grant = 'grant';
    case Approve = 'approve';
    case Reject = 'reject';
    case Correct = 'acs.starting_competencies.correction';
    case Conflict = 'conflict';
}

enum AF_CWF_CharacterOperationState: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Conflict = 'conflict';
}

final class AF_CWF_CharacterOperation
{
    public const VERSION = 1;

    public function __construct(
        public readonly AF_CWF_CharacterOperationType $type,
        public readonly int $tid,
        public readonly int $revision,
        public readonly AF_CWF_CharacterOperationState $state,
        public readonly string $mode,
        public readonly int $initiator,
        public readonly array $payload,
        public readonly string $diagnostic,
        public readonly AF_CWF_CharacterOperationAction $action,
    ) {}
}

/** CharacterWorkflow is the only writer. The operation row points to the current immutable event. */
final class AF_CWF_CharacterOperationStore
{
    public const OPERATIONS = 'af_cwf_operations';
    public const HISTORY = 'af_cwf_operation_history';

    public static function ready(): bool
    {
        global $db;
        static $ready;
        if ($ready !== null) return $ready;
        if (!is_object($db) || !in_array($db->type, ['mysql','mysqli','pdo_mysql'], true)) return $ready = false;
        $operations = "'".$db->escape_string(TABLE_PREFIX.self::OPERATIONS)."'";
        $history = "'".$db->escape_string(TABLE_PREFIX.self::HISTORY)."'";
        $query = $db->write_query("SELECT COUNT(*) AS total FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ({$operations},{$history})", true);
        return $ready = $query && (int)$db->fetch_field($query, 'total') === 2;
    }

    public static function query(string $sql): mixed
    {
        global $db;
        $result = $db->write_query($sql, true);
        if (!$result) throw new RuntimeException('operation_storage_failure');
        return $result;
    }

    public static function literal(string $value): string
    {
        return "'".$GLOBALS['db']->escape_string($value)."'";
    }

    public static function read(int $tid, AF_CWF_CharacterOperationType $type, bool $locked = false): ?AF_CWF_CharacterOperation
    {
        global $db;
        $operations = TABLE_PREFIX.self::OPERATIONS;
        $history = TABLE_PREFIX.self::HISTORY;
        $key = self::literal($type->value);
        $row = $db->fetch_array(self::query("SELECT o.*, h.state AS event_state,h.action,h.payload,h.diagnostic,
              (SELECT MAX(newest.revision) FROM `{$history}` newest
               WHERE newest.tid=o.tid AND newest.operation_type=o.operation_type) AS latest_revision,
              EXISTS(SELECT 1 FROM `{$history}` first_event WHERE first_event.tid=o.tid
                AND first_event.operation_type=o.operation_type AND first_event.revision=1) AS has_origin
            FROM `{$operations}` o LEFT JOIN `{$history}` h
              ON h.tid=o.tid AND h.operation_type=o.operation_type AND h.revision=o.revision
            WHERE o.tid={$tid} AND o.operation_type={$key}".($locked ? ' FOR UPDATE' : '')));
        if (!$row) return null;
        $state = AF_CWF_CharacterOperationState::tryFrom($row['state']);
        $action = AF_CWF_CharacterOperationAction::tryFrom((string)$row['action']);
        $payload = json_decode((string)$row['payload'], true);
        $validEvent = match ($state) {
            AF_CWF_CharacterOperationState::Pending => $action === AF_CWF_CharacterOperationAction::Submit && $row['mode'] === 'manual',
            AF_CWF_CharacterOperationState::Completed => match ($action) {
                AF_CWF_CharacterOperationAction::Grant => $type === AF_CWF_CharacterOperationType::CompetencyDevelopment && $row['mode'] === 'manual',
                AF_CWF_CharacterOperationAction::Submit => $row['mode'] === 'auto',
                AF_CWF_CharacterOperationAction::Approve => $row['mode'] === 'manual',
                AF_CWF_CharacterOperationAction::Correct => (int)$row['revision'] > 1,
                default => false,
            },
            AF_CWF_CharacterOperationState::Rejected => $action === AF_CWF_CharacterOperationAction::Reject,
            AF_CWF_CharacterOperationState::Conflict => $action === AF_CWF_CharacterOperationAction::Conflict,
            default => false,
        };
        if ((int)$row['contract_version'] !== AF_CWF_CharacterOperation::VERSION || !$validEvent
            || $row['event_state'] !== $state->value || !is_array($payload)
            || empty($row['has_origin']) || (int)$row['revision'] < 1 || (int)$row['revision'] !== (int)$row['latest_revision']
            || (int)$row['initiator_uid'] < 1 || !in_array($row['mode'], ['manual','auto'], true)) {
            throw new RuntimeException('operation_recovery_required');
        }

        return new AF_CWF_CharacterOperation($type,$tid,(int)$row['revision'],$state,$row['mode'],
            (int)$row['initiator_uid'],$payload,(string)$row['diagnostic'],$action);
    }

    /** The caller holds the SPEC-02 lock and an open transaction on MyBB's writer. */
    public static function append(?AF_CWF_CharacterOperation $previous, AF_CWF_CharacterOperationType $type, int $tid,
        AF_CWF_CharacterOperationState $state, AF_CWF_CharacterOperationAction $action, string $mode, int $actor,
        array $payload, string $reason = '', string $diagnostic = ''): int
    {
        global $db;
        $operations = TABLE_PREFIX.self::OPERATIONS;
        $history = TABLE_PREFIX.self::HISTORY;
        $key = self::literal($type->value);
        $expected = $previous?->revision ?? 0;
        $revision = $expected + 1;
        $time = TIME_NOW;
        $initiator = in_array($action,[AF_CWF_CharacterOperationAction::Submit,AF_CWF_CharacterOperationAction::Grant],true) ? $actor : $previous->initiator;
        $version = AF_CWF_CharacterOperation::VERSION;
        $modeSql = self::literal($mode);
        $stateSql = self::literal($state->value);
        if (!$previous) {
            self::query("INSERT INTO `{$operations}`
                (tid,operation_type,contract_version,state,mode,initiator_uid,revision,updated_at)
                VALUES ({$tid},{$key},{$version},{$stateSql},{$modeSql},{$initiator},{$revision},{$time})");
        } else {
            self::query("UPDATE `{$operations}` SET revision={$revision}, state={$stateSql}, mode={$modeSql},
                initiator_uid={$initiator}, updated_at={$time}
                WHERE tid={$tid} AND operation_type={$key} AND revision={$expected}");
            if ((int)$db->affected_rows() !== 1) throw new RuntimeException('operation_state_changed');
        }

        $fields = implode(',', [
            $tid, $key, $revision, self::literal($action->value), $stateSql, $actor,
            self::literal($reason), self::literal($diagnostic), self::literal(json_encode($payload,JSON_THROW_ON_ERROR)), $time,
        ]);
        self::query("INSERT INTO `{$history}`
            (tid,operation_type,revision,action,state,actor_uid,reason,diagnostic,payload,dateline) VALUES ({$fields})");
        return $revision;
    }

    /** The latest approved revision remains effective while subsequent requests are reviewed. */
    public static function latestApproval(int $tid, AF_CWF_CharacterOperationType $type): ?array
    {
        global $db;
        $table = TABLE_PREFIX.self::HISTORY;
        $key = self::literal($type->value);
        $row = $db->fetch_array(self::query("SELECT revision,payload FROM `{$table}`
            WHERE tid={$tid} AND operation_type={$key} AND state='completed' AND action='approve'
            ORDER BY revision DESC LIMIT 1"));
        if (!$row) return null;
        $payload = json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);
        if (!is_array($payload)) throw new RuntimeException('operation_recovery_required');
        return ['revision'=>(int)$row['revision'],'payload'=>$payload];
    }

    /** Reviewers can retrieve only a bounded window of the selected operation's history. */
    public static function history(int $tid, AF_CWF_CharacterOperationType $type, int $before): array
    {
        global $db;
        $table = TABLE_PREFIX.self::HISTORY;
        $key = self::literal($type->value);
        $cursor = $before > 0 ? ' AND revision<'.$before : '';
        $query = self::query("SELECT revision,action,state,actor_uid,reason,diagnostic,payload,dateline FROM `{$table}`
            WHERE tid={$tid} AND operation_type={$key}{$cursor} ORDER BY revision DESC LIMIT 26");
        $rows = [];
        while ($row = $db->fetch_array($query)) $rows[] = $row;
        return $rows;
    }
}
