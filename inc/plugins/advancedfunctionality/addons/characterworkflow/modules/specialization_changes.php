<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/legacy_competencies.php';

/** Read after the caller has authorized the accepted sheet. This never edits the application. */
function af_cwf_current_specializations(int $tid, int $sheetId): ?array
{
    if (!af_is_addon_enabled('advancedthreadfields') || empty(af_charactersheets_get_accept_row($tid)['accepted'])) return null;
    require_once AF_ADDONS.'advancedthreadfields/modules/specializations.php';
    if (AF_CWF_CharacterOperationStore::ready()) {
        $approval = AF_CWF_CharacterOperationStore::latestApproval($tid,AF_CWF_CharacterOperationType::SpecializationChange);
        if ($approval !== null) {
            if (!af_is_addon_enabled('characterworkflow')) throw new RuntimeException('operation_recovery_required');
            $payload = $approval['payload'];
            if (($payload['sheet_id'] ?? null) !== $sheetId
                || ($payload['accepted_at'] ?? null) !== (int)af_charactersheets_get_accept_row($tid)['accepted_at']) {
                throw new RuntimeException('operation_recovery_required');
            }
            return AF_CWF_SpecializationChanges::selection($payload) + ['revision'=>$approval['revision']];
        }
    } elseif ($GLOBALS['db']->table_exists(AF_CWF_CharacterOperationStore::OPERATIONS)
        || $GLOBALS['db']->table_exists(AF_CWF_CharacterOperationStore::HISTORY)) {
        throw new RuntimeException('operation_recovery_required');
    }
    $raw = af_atf_spec_stored($tid);
    if ($raw === '') return null;
    return af_atf_spec_decode($raw) ?? throw new RuntimeException('operation_recovery_required');
}

final class AF_CWF_SpecializationChanges
{
    public const TYPE = AF_CWF_CharacterOperationType::SpecializationChange;
    private const CONTRACT = 'af-cwf.specialization-change.v1';

    public static function selection(array $payload): array
    {
        $record = $payload['selection'] ?? null;
        if (($payload['contract'] ?? null) !== self::CONTRACT || !is_array($record)
            || !af_kb_specialization_key($record['class'] ?? null) || !is_array($record['items'] ?? null)
            || !array_is_list($record['items'])) throw new RuntimeException('operation_recovery_required');
        foreach ($record['items'] as $item) {
            if (!is_array($item) || !af_kb_specialization_key($item['key'] ?? null)
                || !af_kb_specialization_pin_valid($item['definition_version'] ?? null)) {
                throw new RuntimeException('operation_recovery_required');
            }
        }
        return $record;
    }

    /** The caller has checked this subject through the accepted-character ACL. */
    public static function preview(array $subject, ?array $handles = null, ?array $record = null): array
    {
        $sheet = $subject['sheet'];
        $tid = (int)$sheet['tid'];
        $sheetId = (int)$sheet['id'];
        if (!af_is_addon_enabled('advancedinventory')) return ['error'=>af_atf_spec_label('unavailable')];
        $snapshot = af_cs_snapshot_read($sheet,['mechanical_projection'=>AF_ACS_MechanicalResult::VERSION]);
        $current = af_cwf_current_specializations($tid,$sheetId);
        $before = af_cs_preview_specializations_snapshot($snapshot,$current['items'] ?? []);
        $stale = !$before->jsonSerialize()['ready']
            || ($current !== null && $current['class'] !== $before->serverData()['class_key']);
        if ($stale) {
            // The owner can request a valid replacement even after a definition was withdrawn.
            $before = af_cs_preview_specializations_snapshot($snapshot,[]);
        }
        if (!$before->jsonSerialize()['ready']) return ['error'=>af_atf_spec_message($before->serverData()['diagnostics'])];
        $baseline = $before->serverData();
        $class = $baseline['class_key'];
        $catalog = af_atf_spec_catalog($class,-$tid);
        $view = ['catalog'=>$catalog,'current'=>$current,'before'=>$baseline['mechanics'],'stale_current'=>$stale];
        if ($handles === null && $record === null) return $view;
        $selection = $record['items'] ?? [];
        if ($handles !== null) {
            if (count($handles) > $catalog['limit']) return ['error'=>af_atf_spec_label('limit')];
            foreach ($handles as $handle) {
                if (!is_string($handle) || !isset($catalog['items'][$handle])) return ['error'=>af_atf_spec_label('stale')];
                $option = $catalog['items'][$handle];
                $selection[] = ['key'=>$option['key'],'definition_version'=>$option['definition_version']];
            }
        }
        if (($record['class'] ?? $class) !== $class) return ['error'=>af_atf_spec_label('stale')];
        $after = af_cs_preview_specializations_snapshot($snapshot,$selection);
        if (!$after->jsonSerialize()['ready']) return ['error'=>af_atf_spec_message($after->serverData()['diagnostics'])];
        $result = $after->serverData();
        if (array_filter($snapshot['talent_states'] ?? [],static fn(array $talent): bool => $talent['active_slot'] !== null)) {
            $candidateSnapshot = af_cs_snapshot_read($sheet,['mechanical_projection'=>AF_ACS_MechanicalResult::VERSION,
                'proposed_specializations'=>['class'=>$class,'items'=>$selection]]);
            $candidate = af_cs_preview_specializations_snapshot($candidateSnapshot,$selection);
            if (!$candidate->jsonSerialize()['ready']) return ['error'=>af_atf_spec_message($candidate->serverData()['diagnostics'])];
            $result = $candidate->serverData();
        }
        $beforePins = $baseline['specialization_versions'];
        $afterPins = $result['specialization_versions'];
        ksort($beforePins,SORT_STRING);
        ksort($afterPins,SORT_STRING);
        if (!$stale && $beforePins === $afterPins) {
            return ['error'=>af_cwf_cmp_label('selection_unchanged')];
        }
        $payload = [
            'contract'=>self::CONTRACT,'sheet_id'=>$sheetId,'accepted_at'=>$subject['accepted_at'],
            'previous_revision'=>$current['revision'] ?? 0,'previous_selection'=>$current,
            'selection'=>['class'=>$class,'items'=>$selection],
            'basis'=>af_kb_arpg_acs_fingerprint([$snapshot['identity']['sheet_fingerprint'],$baseline,$result]),
        ];
        return $view + ['payload'=>$payload,'after'=>$result['mechanics']];
    }

    public static function permit(array $payload, int $revision, string $reason): string
    {
        global $mybb;
        return hash_hmac('sha256',json_encode([self::TYPE->value,$payload,$revision,$reason],JSON_THROW_ON_ERROR),
            (string)$mybb->user['loginkey']);
    }

    public static function execute(int $tid, bool $staff, AF_CWF_CharacterOperationAction $action, int $revision,
        array $handles, string $permit, string $reason): string
    {
        global $db,$mybb;
        if (!$staff && $action !== AF_CWF_CharacterOperationAction::Submit && $action !== AF_CWF_CharacterOperationAction::Reject) {
            return 'operation_denied';
        }
        if ($staff && $action === AF_CWF_CharacterOperationAction::Submit) return 'operation_denied';
        if (!AF_CWF_CharacterOperationStore::ready() || !AF_CWF_LegacyCompetencies::subject($tid,$staff)) return 'operation_denied';
        if (!preg_match('//u',$reason) || my_strlen($reason) > 500) return 'reason_invalid';
        if (!af_atf_spec_lock($tid)) return 'operation_retry';
        AF_CWF_CharacterOperationStore::query('START TRANSACTION');
        try {
            $subject = AF_CWF_LegacyCompetencies::subject($tid,$staff,true);
            if ($subject === null) return 'operation_denied';
            $previous = AF_CWF_CharacterOperationStore::read($tid,self::TYPE,true);
            $currentRevision = $previous?->revision ?? 0;
            $pending = $previous?->state === AF_CWF_CharacterOperationState::Pending;
            if ($revision !== $currentRevision) {
                if ($currentRevision === $revision + 1 && $previous?->action === $action
                    && $action !== AF_CWF_CharacterOperationAction::Submit) return $previous->state->value;
                return 'operation_state_changed';
            }
            if ($action === AF_CWF_CharacterOperationAction::Submit) {
                if ($pending || $reason === '') return $pending ? 'operation_state_changed' : 'reason_invalid';
                $candidate = self::preview($subject,$handles);
                $payload = $candidate['payload'] ?? null;
                if ($payload === null || !hash_equals(self::permit($payload,$revision,$reason),$permit)) {
                    return 'operation_state_changed';
                }
                $state = AF_CWF_CharacterOperationState::Pending;
            } else {
                if (!$pending) return 'operation_state_changed';
                $payload = $previous->payload;
                $record = self::selection($payload);
                $state = AF_CWF_CharacterOperationState::Rejected;
                if ($action === AF_CWF_CharacterOperationAction::Approve) {
                    $candidate = self::preview($subject,null,$record);
                    if (($candidate['payload'] ?? null) !== $payload
                        || !hash_equals(self::permit($payload,$revision,''),$permit)) return 'operation_state_changed';
                    $state = AF_CWF_CharacterOperationState::Completed;
                }
            }
            AF_CWF_CharacterOperationStore::append($previous,self::TYPE,$tid,$state,$action,'manual',
                (int)$mybb->user['uid'],$payload,$reason);
            AF_CWF_CharacterOperationStore::query('COMMIT');
            $committed = true;
            return $state->value;
        } finally {
            if (empty($committed)) $db->write_query('ROLLBACK',true);
        }
    }
}
