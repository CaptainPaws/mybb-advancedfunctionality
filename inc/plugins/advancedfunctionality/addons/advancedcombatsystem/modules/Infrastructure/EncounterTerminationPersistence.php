<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Terminal management event with no combat outcome, payout or clock execution. */
trait AF_ACS_EncounterTerminationPersistence
{
    public const TERMINATION_REASONS = [
        'test_finished'=>'Тестовый бой завершён досрочно',
        'roleplay_stopped'=>'Игроки прекратили отыгрыш',
        'event_cancelled'=>'Событие отменено',
        'gm_decision'=>'Решение мастера без определения победителя',
    ];

    public function assertTerminationAvailable(array $session,array $encounter): void
    {
        if ($session['status']!=='active' || !in_array($encounter['status'],['active','paused'],true)) {
            throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
        }
        $sid=$session['id'];$eid=$encounter['id'];
        $this->assertNoPendingPublication($sid);
        if ($this->sql('SELECT id FROM '.$this->table('encounter_resolutions')
            ." WHERE session_id=? AND encounter_id=? AND status IN ('pending','confirmed') LIMIT 1",[$sid,$eid])['rows']) {
            throw new RuntimeException('ACS_TERMINATION_RESOLUTION_EXISTS');
        }
        if ($this->sql('SELECT operation_key FROM '.$this->table('operations')
            ." WHERE session_id=? AND status NOT IN ('committed','rejected','released') LIMIT 1",[$sid])['rows']) {
            throw new RuntimeException('ACS_TERMINATION_RECOVERY_REQUIRED');
        }
        if ($this->sql('SELECT id FROM '.$this->table('prepared_actions')
            ." WHERE session_id=? AND encounter_id=? AND (status='active' OR cost_state='recovery_required') LIMIT 1",[$sid,$eid])['rows']
            || $this->sql('SELECT x.id FROM '.$this->table('prepared_executions').' x JOIN '.$this->table('prepared_actions')
                ." p ON p.id=x.prepared_action_id WHERE p.session_id=? AND p.encounter_id=? AND x.status='armed' LIMIT 1",[$sid,$eid])['rows']
            || $this->sql('SELECT id FROM '.$this->table('pre_round_commitments')
                .' WHERE session_id=? AND encounter_id=? AND applied_round_id IS NULL LIMIT 1',[$sid,$eid])['rows']) {
            throw new RuntimeException('ACS_TERMINATION_PREPARATIONS_PENDING');
        }
        $this->assertNoObligations($sid,$eid);
    }

    public function terminateEncounter(array $session,array $encounter,array $request): array
    {
        $this->commandWrite();
        $this->assertTerminationAvailable($session,$encounter);
        self::integer($encounter['encounter_version'],'18446744073709551614');
        self::integer($encounter['next_event_sequence'],'18446744073709551614');
        $time=time();
        if ($this->sql('UPDATE '.$this->table('encounters')
            ." SET status='terminated',completed_at=?,paused_from=NULL,encounter_version=encounter_version+1,next_event_sequence=next_event_sequence+1"
            .' WHERE session_id=? AND id=? AND status=? AND encounter_version=?',
            [$time,$session['id'],$encounter['id'],$encounter['status'],$request['encounter_version']])['affected']!==1) {
            throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        $updated=$this->encounter($session['id'],$encounter['id']);
        $session['_command_result']=[
            'encounter_id'=>$encounter['id'],'encounter_sequence'=>$encounter['next_event_sequence'],
            'encounter_version'=>$updated['encounter_version'],
            'status'=>'terminated','previous_status'=>$encounter['status'],'round_number'=>$encounter['round_number'],
            'terminated_at'=>$time,'reason_code'=>$request['termination_reason'],'winner_side_id'=>null,
        ];
        if (AF_ACS_GameplayPolicy::version(AF_ACS_GameplayPolicy::configuration($encounter))===AF_ACS_GameplayPolicy::R3) {
            $session['_command_result']['cleanup']=['statuses'=>$this->expireCombatStatuses($session,$updated),
                'barriers'=>$this->expireCombatBarriers($session,$updated)];
        }
        return $session;
    }

    public function terminationReceipt(string $sid,string $eid): ?array
    {
        return $this->rewardCommandReceipt($sid,$eid,'encounter.terminate','$.status','terminated');
    }
}
