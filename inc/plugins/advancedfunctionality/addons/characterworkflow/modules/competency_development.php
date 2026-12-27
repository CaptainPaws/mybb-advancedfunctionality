<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/legacy_competencies.php';

final class AF_CWF_CompetencyDevelopment
{
    public const TYPE = AF_CWF_CharacterOperationType::CompetencyDevelopment;

    /** Permanent grants are independent of the one-time starting quota. */
    public static function sources(int $tid, int $sheetId): array
    {
        if (!AF_CWF_CharacterOperationStore::ready()) return [];
        $operation = AF_CWF_CharacterOperationStore::read($tid,self::TYPE);
        if ($operation === null) return [];
        if (($operation->payload['accepted_at'] ?? null) !== (int)af_charactersheets_get_accept_row($tid)['accepted_at']) {
            throw new RuntimeException('operation_recovery_required');
        }
        $grants = self::grants($operation,$sheetId);
        $sources = [];
        foreach ($grants as $key=>$row) {
            $key = (string)$key;
            $id = 'characterworkflow:competency:'.$tid.':'.$row['revision'];
            $sources[] = new AF_ACS_CompetencySource($sheetId,
                new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::GmGrant,$id,
                    $row['definition_version'],AF_ACS_MechanicalScope::Build),
                [new AF_ACS_CompetencyContribution($key,$row['definition_version'],AF_ACS_CompetenceRank::from($row['rank']))],
                ownershipRef:$id);
        }
        return $sources;
    }

    private static function grants(AF_CWF_CharacterOperation $operation, int $sheetId): array
    {
        $payload = $operation->payload;
        if ($operation->state !== AF_CWF_CharacterOperationState::Completed || ($payload['sheet_id'] ?? null) !== $sheetId
            || ($payload['contract'] ?? null) !== 'af-cwf.competency-development.v1' || !is_array($payload['grants'] ?? null)) {
            throw new RuntimeException('operation_recovery_required');
        }
        foreach ($payload['grants'] as $key=>$row) {
            if (!preg_match(AF_KB_COMPETENCY_KEY_PATTERN,(string)$key) || !is_array($row)
                || !in_array($row['rank'] ?? null,[25,50,75,100],true)
                || !af_kb_specialization_pin_valid($row['definition_version'] ?? null)
                || !is_int($row['revision'] ?? null) || $row['revision'] < 1 || $row['revision'] > $operation->revision) {
                throw new RuntimeException('operation_recovery_required');
            }
        }
        return $payload['grants'];
    }

    public static function preview(array $subject, array $keys): array
    {
        if (!af_is_addon_enabled('advancedinventory')) throw new RuntimeException('validation_unavailable');
        $sheet = $subject['sheet'];
        $tid = (int)$sheet['tid'];
        $snapshot = af_cs_snapshot_read($sheet,['mechanical_projection'=>AF_ACS_MechanicalResult::VERSION]);
        // Permanent sources are evaluated independently of the current specialization.
        $projection = af_cs_preview_specializations_snapshot($snapshot,[]);
        if (!$projection->jsonSerialize()['ready']) throw new RuntimeException('validation_unavailable');
        $catalog = af_kb_read_competencies($keys ?: null);
        if ($catalog['error'] !== null) throw new RuntimeException('validation_unavailable');
        $properties = $projection->serverData()['mechanics']['properties'];
        $grantState = AF_CWF_CharacterOperationStore::read($tid,self::TYPE);
        $grants = $grantState === null ? [] : self::grants($grantState,(int)$sheet['id']);
        $options = [];
        foreach ($catalog['definitions'] as $key=>$definition) {
            if (!$definition['public']) continue;
            $current = max($properties['learned_rank.'.$key]['value'] ?? 0,$grants[$key]['rank'] ?? 0);
            if ($current >= 100) continue;
            $options[$key] = ['title'=>$definition['title'],'from'=>$current,'rank'=>$current + 25,
                'definition_version'=>$definition['definition_version']];
        }
        return ['options'=>$options,'revision'=>$grantState?->revision ?? 0,'sheet'=>$snapshot['identity']['sheet_fingerprint'],
            'accepted_at'=>$subject['accepted_at']];
    }

    public static function permit(array $preview, string $key, int $tid, string $reason): string
    {
        $confirmation = [$tid,$key,$preview['options'][$key],$preview['revision'],$preview['sheet'],$preview['accepted_at'],$reason];
        return hash_hmac('sha256',json_encode($confirmation,JSON_THROW_ON_ERROR),(string)$GLOBALS['mybb']->user['loginkey']);
    }

    public static function grant(int $tid, string $key, int $revision, string $permit, string $reason): string
    {
        global $db,$mybb;
        if (!preg_match(AF_KB_COMPETENCY_KEY_PATTERN,$key) || $reason === '' || !preg_match('//u',$reason)
            || my_strlen($reason) > 500) return 'reason_invalid';
        if (!AF_CWF_CharacterOperationStore::ready() || !af_is_addon_enabled('advancedinventory')
            || !AF_CWF_LegacyCompetencies::subject($tid,true)) return 'operation_denied';
        if (!af_atf_spec_lock($tid)) return 'operation_retry';
        AF_CWF_CharacterOperationStore::query('START TRANSACTION');
        try {
            $subject = AF_CWF_LegacyCompetencies::subject($tid,true,true);
            if ($subject === null) return 'operation_denied';
            $sheetId = (int)$subject['sheet']['id'];
            $previous = AF_CWF_CharacterOperationStore::read($tid,self::TYPE,true);
            $grants = $previous === null ? [] : self::grants($previous,$sheetId);
            $receipt = $previous?->payload['confirmation'] ?? '';
            if ($previous?->revision === $revision + 1 && $receipt !== '' && hash_equals($receipt,$permit)) {
                return 'development_granted';
            }
            if (($previous?->revision ?? 0) !== $revision) return 'operation_state_changed';
            $preview = self::preview($subject,[$key]);
            if (!isset($preview['options'][$key]) || !hash_equals(self::permit($preview,$key,$tid,$reason),$permit)) {
                return 'operation_state_changed';
            }
            $option = $preview['options'][$key];
            $grants[$key] = ['rank'=>$option['rank'],'definition_version'=>$option['definition_version'],'revision'=>$revision + 1];
            $payload = ['contract'=>'af-cwf.competency-development.v1','sheet_id'=>$sheetId,
                'accepted_at'=>$subject['accepted_at'],'grants'=>$grants,'granted_key'=>$key,'confirmation'=>$permit];
            AF_CWF_CharacterOperationStore::append($previous,self::TYPE,$tid,AF_CWF_CharacterOperationState::Completed,
                AF_CWF_CharacterOperationAction::Grant,'manual',(int)$mybb->user['uid'],$payload,$reason);
            AF_CWF_CharacterOperationStore::query('COMMIT');
            $committed = true;
            return 'development_granted';
        } finally {
            if (empty($committed)) $db->write_query('ROLLBACK',true);
        }
    }
}
