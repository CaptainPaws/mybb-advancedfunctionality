<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Infrastructure/CombatCommitWriter.php';
require_once __DIR__.'/AudienceService.php';

/** Server-only recovery commands. Never loads/calls Gateway or creates a MyBB post. */
final class AF_ACS_RecoveryService
{
    private AF_ACS_SubmissionStore $store;
    private AF_ACS_EncounterRepository $preparation;
    private AF_ACS_CombatCommitWriter $writer;
    private AF_ACS_SessionAccess $access;

    public function __construct(private object $database, ?AF_ACS_SessionAccess $access = null)
    {
        $this->access=$access??new AF_ACS_SessionAccess;
        $this->store=new AF_ACS_SubmissionStore($database);
        $this->preparation=new AF_ACS_EncounterRepository($database);
        $this->writer=new AF_ACS_CombatCommitWriter($database,$this->access);
    }

    private function context(string $id, bool $gmOnly = false): array
    {
        $this->store->assertMybbBoundary($this->database);
        $uid=$this->access->uid();
        $row=$this->store->submission($id)??throw new RuntimeException('ACS_SUBMISSION_NOT_FOUND');
        $topic=$this->access->thread($row['tid']);
        if ($row['session_id']===null) {
            $gm=$this->access->canCreate() && is_moderator((int)$topic['fid'],'caneditposts',(int)$uid);
            if (!$gm && ($gmOnly || $uid!==$row['author_uid'])) throw new RuntimeException('ACS_RECOVERY_PERMISSION_DENIED');
            return [$row,$gm,$uid];
        }
        $roles=array_column($this->preparation->roles($row['session_id'],$uid),'role');
        $gm=(bool)array_intersect($roles,['owner','gm']);
        if (!$roles || (!$gm && ($gmOnly || $uid!==$row['author_uid']))) { throw new RuntimeException('ACS_RECOVERY_PERMISSION_DENIED'); }
        return [$row,$gm,$uid];
    }

    private function projection(array $row, bool $gm, ?array $receipt): array
    {
        if ($receipt!==null && $row['turn_id']===null) $receipt=AF_ACS_AudienceService::turnlessReceipt($receipt,$row,$this->preparation,$this->access);
        elseif($receipt!==null)$receipt=(new AF_ACS_AudienceService($this->preparation,$this->access,$row['session_id'],$row['encounter_id']))->receipt($receipt);
        $post=$this->store->recoveryPost($row['submission_id']);
        $active=$row['session_id']===null || $this->preparation->session($row['session_id'])['status']==='active';
        $result=['schema_version'=>1,'submission_id'=>$row['submission_id'],'status'=>$receipt?'COMMITTED':strtoupper($row['status']),
            'last_phase'=>$row['last_phase'],'state_version'=>$row['state_version'],'pid'=>$row['pid'],
            'mechanics_confirmed'=>$receipt!==null,'receipt'=>$receipt,'post'=>$post,
            'requires_master'=>$row['status']==='recovery_required','can_resume_as_author'=>$active && $row['status']==='post_confirmed' && $post['state']==='confirmed' && $row['author_uid']===$this->access->uid(),
            'available_commands'=>[]];
        if ($row['turn_id']!==null && $receipt === null && !in_array($row['status'], ['committed', 'rejected'], true)) {
            try {
                $pin=$this->preparation->gameplayPin($row['session_id'], $row['encounter_id']);
                $frozen=json_decode($row['sealed_json'],true,64,JSON_THROW_ON_ERROR);
                AF_ACS_GameplayPolicy::assertPinned($frozen['gameplay_pin']??[],$pin[AF_ACS_GameplayPolicy::FIELD],
                    $pin['config_snapshot_id'],$pin['rules_revision']??null, classicPets:true);
            } catch (RuntimeException|JsonException $error) {
                $result['gameplay_policy_status'] = AF_ACS_GameplayPolicy::diagnostic($error) ?? 'ACS_GAMEPLAY_POLICY_UNKNOWN';
                $result['can_resume_as_author'] = false;
            }
        }
        if ($gm) {
            $result['context']=array_intersect_key($row,array_flip(['session_id','encounter_id','turn_id','draft_id','author_uid','tid','request_hash']));
            $result['context']['sealed_hash']=hash('sha256',$row['sealed_json']);
            $result['audit']=$this->store->recoveryAudit($row['submission_id']);$result['candidates']=[];
            foreach ($result['audit'] as $a) {
                $e=json_decode($a['evidence_json'],true,32,JSON_THROW_ON_ERROR);
                if (isset($e['gateway']['observed_pid'])) {
                    $pid=(string)$e['gateway']['observed_pid'];
                    $result['candidates'][$pid]=['pid'=>$pid,'identity_proven'=>false,'source'=>'native_diagnostic_observation'];
                }
            }
            $result['candidates']=array_values($result['candidates']);
            if ($row['status']==='recovery_required') {
                $result['available_commands'][]='hold';
                if (!isset($result['gameplay_policy_status']) && $active && in_array($post['state'],['confirmed','moderation_pending'],true)) { $result['available_commands'][]='resume_known_post'; }
                if ($row['pid']===null && in_array($row['last_phase'],['registered','validating'],true)) { $result['available_commands'][]='reject_unsent'; }
            }
        }
        return $result;
    }

    /** Read-only authenticated lookup. A changed/deleted committed post does not undo the receipt. */
    public function inspect(string $id): array
    {
        [$row,$gm]=$this->context($id);
        $receipt=$this->writer->receiptForRecovery($id);
        // Refresh the journal after receipt lookup, which may observe a concurrent commit.
        [$row,$gm]=$this->context($id);
        if ($row['status']==='committed' && !$receipt) { $receipt=$this->writer->receiptForRecovery($id); }
        return $this->projection($row,$gm,$receipt);
    }

    /** Receipt first; only the original authenticated author may invoke the mechanical writer. */
    public function recover(string $id, string $expectedStateVersion): array
    {
        $this->access->csrf();[$row,$gm,$uid]=$this->context($id);
        if ($receipt=$this->writer->receiptForRecovery($id)) { return $this->inspect($id); }
        if($row['session_id']!==null && $this->preparation->session($row['session_id'])['status']!=='active')return $this->inspect($id);
        if ($row['state_version']!==AF_ACS_Repository::integer($expectedStateVersion)) { throw new RuntimeException('ACS_VERSION_CONFLICT'); }
        if (in_array($row['status'],['rejected','registered','validating','recovery_required'],true)) { return $this->inspect($id); }
        $post=$this->store->recoveryPost($id);
        if ($row['status']==='moderation_pending') {
            if ($post['state']==='moderation_pending' || ($post['state']==='confirmed' && $uid!==$row['author_uid'])) { return $this->inspect($id); }
            if ($post['state']==='confirmed') {
                require_once __DIR__.'/ModerationService.php';
                return (new AF_ACS_ModerationService($this->database,$this->access))->resumeApproved($id,$expectedStateVersion);
            }
        }
        if ($row['status']!=='post_confirmed' || $post['state']!=='confirmed') {
            $this->store->recoveryQuarantine($id,$row['state_version']);return $this->inspect($id);
        }
        if ($uid!==$row['author_uid']) { return $this->inspect($id); }
        try {
            $this->writer->commit($id,$row['state_version']);
        } catch (Throwable $error) {
            // Unknown acknowledgement: never infer rollback solely from an exception.
            if ($receipt=$this->writer->receiptForRecovery($id)) { return $this->inspect($id); }
            [$current]=$this->context($id);
            if ($current['status']==='post_confirmed') { $this->store->recoveryQuarantine($id,$current['state_version']); }
        }
        return $this->inspect($id);
    }

    /** GM-only quarantine command for a stuck phase; intentionally never calls recover()/commit(). */
    public function requestReview(string $id,string $expectedStateVersion,string $reason): array
    {
        $this->access->csrf();$this->context($id,true);
        $this->store->requestRecoveryReview($id,$expectedStateVersion,$reason);
        return $this->inspect($id);
    }

    /** Manual CAS decision, with persisted owner/GM checks repeated under the journal lock. */
    public function resolve(string $id, string $expectedStateVersion, string $strategy, string $reason): array
    {
        $this->access->csrf();$this->context($id,true);
        // No pid input: unknown native identity cannot be proven by selecting a candidate.
        $this->store->resolveRecovery($id,$expectedStateVersion,$strategy,$reason);
        return $this->inspect($id);
    }
    /** Independent owner acknowledgement recovery; never resumes a combat submission by itself. */
    public function inspectInventory(string $sid,string $key): array
    {
        require_once __DIR__.'/InventoryOperationService.php';return (new AF_ACS_InventoryOperationService($this->database,$this->access))->inspect($sid,$key);
    }
    /** Explicit owner reconciliation of terminal prepared reservations; no trigger dispatch. */
    public function recoverPreparedItems(array $request):array
    {
        require_once __DIR__.'/PreparedActionService.php';
        return (new AF_ACS_PreparedActionService($this->preparation,$this->access))->cancel($request,true);
    }
    public function recoverLoot(string $sid,string $eid,string $entry,string $expectedVersion):array
    {require_once __DIR__.'/LootIssueService.php';return (new AF_ACS_LootIssueService($this->database,$this->access))->recover($sid,$eid,$entry,$expectedVersion);}
    public function recoverInventory(string $sid,string $key,string $expectedVersion): array
    {
        require_once __DIR__.'/InventoryOperationService.php';return (new AF_ACS_InventoryOperationService($this->database,$this->access))->recover($sid,$key,$expectedVersion);
    }

    public function inspectReward(string $sid,string $id):array
    {require_once __DIR__.'/RewardService.php';return (new AF_ACS_RewardService($this->database,$this->access))->inspect($sid,$id);}
    public function recoverReward(string $sid,string $id,string $expectedOperationVersion):array
    {require_once __DIR__.'/RewardService.php';return (new AF_ACS_RewardService($this->database,$this->access))->recover($sid,$id,$expectedOperationVersion);}

    public function inspectStatistics(string $sid,string $eid):array
    {require_once __DIR__.'/StatisticsService.php';return (new AF_ACS_StatisticsService($this->database,$this->access))->status($sid,$eid);}
    public function recoverStatistics(string $sid,string $eid):array
    {require_once __DIR__.'/StatisticsService.php';return (new AF_ACS_StatisticsService($this->database,$this->access))->recover($sid,$eid);}

}
