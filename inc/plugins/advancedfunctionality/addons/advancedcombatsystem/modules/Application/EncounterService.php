<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/SessionService.php';
require_once __DIR__.'/../Domain/Clock.php';
require_once __DIR__.'/../Infrastructure/EncounterRepository.php';

/** GM preparation and first-round roster. No combat action or turn-closing endpoints. */
final class AF_ACS_EncounterService
{
    public function __construct(private AF_ACS_EncounterRepository $repository,private AF_ACS_SessionAccess $access) {}
    private function authorize(string $sid,bool $write=false,?string $tid=null): array
    {
        $view=(new AF_ACS_SessionService($this->repository,$this->access))->view($sid);$session=$view['session'];
        $roles=array_column($this->repository->roles($sid,$this->access->uid()),'role');
        if(!$this->access->administrator() && !(in_array('gm',$roles,true) || (in_array('owner',$roles,true) && $session['owner_uid']===$this->access->uid())))throw new RuntimeException('ACS_GM_REQUIRED');
        if($tid!==null && $session['tid']!==$tid)throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        if (($this->repository->episodeMode($session['tid'])['mode'] ?? null) === 'normal') {
            throw new RuntimeException('ACS_EPISODE_NORMAL');
        }
        if($write && $session['status']!=='active')throw new RuntimeException('ACS_SESSION_TRANSITION_BLOCKED');
        return $session;
    }
    public function episodeRules(): AF_ACS_EpisodeRulesService
    {
        require_once __DIR__.'/EpisodeRulesService.php';
        return new AF_ACS_EpisodeRulesService($this->repository,$this->access);
    }

    public function actionCatalog(): AF_ACS_ActionCatalog
    {
        require_once __DIR__.'/ActionCatalog.php';
        return new AF_ACS_ActionCatalog($this->repository,$this->access);
    }
    public function checkExecution(): AF_ACS_CheckExecutionService
    {
        require_once __DIR__.'/CheckExecutionService.php';
        return new AF_ACS_CheckExecutionService($this->repository,$this->access);
    }
    public function loot(): AF_ACS_LootService
    {require_once __DIR__.'/LootService.php';return new AF_ACS_LootService($this->repository,$this->access);}
    public function cover():AF_ACS_CoverService
    {require_once __DIR__.'/CoverService.php';return new AF_ACS_CoverService($this->repository,$this->access);}
    public function spatial(): AF_ACS_SpatialService
    {require_once __DIR__.'/SpatialService.php';return new AF_ACS_SpatialService($this->repository,$this->access);}
    public function awareness(): AF_ACS_AwarenessService
    {require_once __DIR__.'/AwarenessService.php';return new AF_ACS_AwarenessService($this->repository,$this->access);}
    public function environment(): AF_ACS_EnvironmentService
    {
        require_once __DIR__.'/EnvironmentService.php';return new AF_ACS_EnvironmentService($this->repository,$this->access);
    }
    public function delegations(): AF_ACS_DelegationService
    {
        require_once __DIR__.'/DelegationService.php';return new AF_ACS_DelegationService($this->repository,$this->access);
    }
    public function rounds(?callable $now=null): AF_ACS_RoundManagementService
    {
        require_once __DIR__.'/RoundManagementService.php';return new AF_ACS_RoundManagementService($this->repository,$this->access,$now);
    }
    public function reactions():AF_ACS_ReactionService
    {
        require_once __DIR__.'/ReactionService.php';return new AF_ACS_ReactionService($this->repository,$this->access);
    }
    public function clock(): AF_ACS_ClockService
    {
        require_once __DIR__.'/ClockService.php';return new AF_ACS_ClockService($this->repository,$this->access);
    }
    public function context(string $sid,string $tid): array {return $this->authorize($sid,tid:$tid);}
    public function list(string $sid,string $after='0',?string $tid=null): array
    {
        $this->authorize($sid,tid:$tid);$rows=$this->repository->encounters($sid,$after);
        return ['items'=>$rows,'next_after'=>count($rows)===100?(string)end($rows)['id']:null];
    }
    public function view(string $sid,string $eid,?string $tid=null,string $after='0',string $sideAfter='0',string $relationAfter='0'): array
    {
        $session=$this->authorize($sid,tid:$tid);$encounter=$this->repository->encounter($sid,$eid);
        if(!$encounter)throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        return ['session'=>$session,'encounter'=>$encounter,'sides'=>$this->repository->sides($eid,$sideAfter),'relationships'=>$this->repository->relations($eid,$relationAfter),
            'participants'=>$this->repository->participants($eid,$after),'controllers'=>$this->repository->masters($sid)];
    }
    /** Read-only availability hints. Commands repeat every precondition under their locks. */
    public function activeRosterControls(array $view): array
    {
        $enc=$view['encounter'];$sid=$view['session']['id'];$eid=$enc['id'];
        $session=$this->authorize($sid,tid:$view['session']['tid']);
        $turns=$this->repository->currentRosterTurns($enc);
        $sessionBlock=$session['status']==='active'?null:'ACS_SESSION_TRANSITION_BLOCKED';
        $publication=$sessionBlock??self::rosterBlock(fn()=>$this->repository->assertRosterPublicationSettled($sid));
        $config=json_decode($enc['config_json'],true,64,JSON_THROW_ON_ERROR);
        $usesParticipation=isset($config['participation_policy']);
        $policy=null;
        $presence=$sessionBlock??self::rosterBlock(function () use ($enc,$usesParticipation,&$policy) {
            if ($usesParticipation) $policy=$this->repository->participationPolicy($enc);
            else $this->repository->legacyPresencePolicy($enc);
        });
        $gm=AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid());
        $obligations=$publication??self::rosterBlock(fn()=>$this->repository->assertNoObligations($sid,$eid));
        $turnBlocks=[];$controls=[];$summons=null;
        foreach ($view['participants'] as $person) {
            $id=$person['entity_id'];$turn=$turns[$id]??null;
            $state=$person['participation'];$life=$person['life_state'];
            $eligible=$life==='active' && in_array($person['kind'],['character','pet','npc','monster','summon'],true);
            $skip=$publication;
            if ($skip===null) {
                $skip=match (true) {
                    $turn===null=>'ACS_ROSTER_NO_TURN',
                    $turn['round_status']!=='open' || $turn['status']!=='pending'=>'ACS_ROSTER_TURN_CLOSED',
                    $enc['status']!=='active'=>'ACS_ROSTER_PAUSED',
                    default=>null,
                };
                if ($skip===null && $obligations==='ACS_ROUND_OBLIGATIONS_BLOCKED') {
                    // A blocker belonging to another turn need not prevent this group's pass.
                    $key=$turn['turn_id'];
                    if (!array_key_exists($key,$turnBlocks)) {
                        $turnBlocks[$key]=self::rosterBlock(fn()=>$this->repository->assertNoObligations($sid,$eid,(string)$key));
                    }
                    $skip=$turnBlocks[$key];
                } elseif ($skip===null) {
                    $skip=$obligations;
                }
            }
            $withdraw=$publication??($usesParticipation?'ACS_PARTICIPATION_PAID_ACTION_REQUIRED':$presence);
            $rejoin=$publication??($gm?$presence:'ACS_GM_REQUIRED');
            $withdraw??=($eligible && $state==='engaged'?null:'ACS_PRESENCE_STATE_CONFLICT');
            $rejoin??=($eligible && in_array($state,$policy['rejoin_from']??['withdrawn'],true)?null:'ACS_PARTICIPATION_STATE_CONFLICT');
            if (($withdraw===null || $rejoin===null) && $person['kind']==='summon') {
                $summons??=$this->repository->summonProjection($sid,$eid);
                if (($summons[$id]['status']??null)!=='active') {
                    $withdraw??='ACS_PRESENCE_STATE_CONFLICT';
                    $rejoin??='ACS_PRESENCE_STATE_CONFLICT';
                }
            }
            if ($rejoin===null && $usesParticipation) {
                $rejoin=self::rosterBlock(fn()=>$this->repository->assertRejoinLocation($enc,$policy,$id));
            }
            $withdraw??=$obligations;
            $rejoin??=$obligations;
            $controls[$id]=['turn'=>$turn,'skip'=>$skip,'withdraw'=>$withdraw,'rejoin'=>$rejoin];
        }
        $reinforcementBlock=$enc['status']==='paused'?$obligations:$publication;
        return ['members'=>$controls,'reinforcement'=>$reinforcementBlock,
            'side_change'=>$sessionBlock];
    }

    private static function rosterBlock(callable $check): ?string
    {
        try {
            $check();
            return null;
        } catch (DomainException|RuntimeException $error) {
            $code=$error->getMessage();
            if (!preg_match('/\AACS_[A-Z0-9_]{1,90}\z/D',$code)) throw $error;
            return $code;
        }
    }

    public static function sideManagementOpen(array $encounter): bool
    {
        return $encounter['status']==='preparation' && $encounter['round_number']==='0'
            && $encounter['start_operation_id']===null;
    }

    public static function sideAccentOpen(array $encounter): bool
    {
        return self::sideManagementOpen($encounter) || in_array($encounter['status'],['active','paused'],true);
    }

    public function participantRemovalAvailable(string $sid,string $eid): bool
    {
        $session=$this->authorize($sid);
        if ($session['status']!=='active'
            || !AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid())) return false;
        $encounter=$this->repository->encounter($sid,$eid);
        if (!$encounter) return false;
        try {
            $this->repository->assertParticipantRemovalOpen($encounter);
            return true;
        } catch (RuntimeException $error) {
            if (in_array($error->getMessage(),['ACS_ENCOUNTER_TRANSITION_BLOCKED','ACS_ROUND_OBLIGATIONS_BLOCKED',
                'ACS_OBLIGATIONS_SCHEMA_UNVERIFIED','ACS_CLOCK_DEPENDENCY_BLOCKED'],true)) return false;
            throw $error;
        }
    }

    public function lifecycleOverview(string $sid,string $eid,string $tid): array
    {
        $this->authorize($sid,tid:$tid);
        $encounter=$this->repository->encounter($sid,$eid)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        $round=$this->repository->currentRound($encounter);
        $publication=$this->rosterBlock(fn()=>$this->repository->assertRosterPublicationSettled($sid));
        if ($publication!==null && $publication!=='ACS_PUBLICATION_UNRESOLVED') throw new RuntimeException($publication);
        return ['encounter_version'=>$encounter['encounter_version'],'round_open'=>($round['status']??null)==='open',
            'pending_turns'=>$round===null?null:$this->repository->pendingTurnCount($round['id']),
            'publication_blocked'=>$publication!==null];
    }

    public function terminationAvailability(string $sid,string $eid,string $tid): ?string
    {
        $session=$this->authorize($sid,tid:$tid);
        if (!AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid())) {
            return 'ACS_GM_REQUIRED';
        }
        $encounter=$this->repository->encounter($sid,$eid)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        return self::rosterBlock(fn()=>$this->repository->assertTerminationAvailable($session,$encounter));
    }

    public function resolution(string $sid,string $eid):array
    {
        $sid=AF_ACS_Repository::integer($sid);$eid=AF_ACS_Repository::integer($eid);$session=$this->authorize($sid);
        if(!AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid()))throw new RuntimeException('ACS_GM_REQUIRED');
        $encounter=$this->repository->encounter($sid,$eid)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        return ['session_id'=>$sid,'encounter_id'=>$eid,'expected_version'=>$session['session_version'],'encounter_version'=>$encounter['encounter_version'],'status'=>$encounter['status'],'pending'=>$this->repository->pendingResolution($sid,$eid),'confirmed'=>$this->repository->confirmedOutcome($sid,$eid),
            'termination'=>$encounter['status']==='terminated'?($this->repository->terminationReceipt($sid,$eid)['result']??throw new RuntimeException('ACS_END_RECEIPT_INVALID')):null];
    }
    public function events(string $sid,string $eid,string $after='0'): array
    {
        $this->authorize($sid);if(!$this->repository->encounter($sid,$eid))throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        return $this->repository->events($sid,$eid,$after);
    }
    public function controlOverlays(string $sid,string $eid):array
    {
        $this->authorize($sid);if(!$this->repository->encounter($sid,$eid))throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');$out=[];
        foreach($this->repository->statusProjection($sid)['instances'] as $row)if($row['status']==='active'&&$row['encounter_id']===$eid&&isset($row['spec']['mechanical_parameters']['control_effect'])){
            AF_ACS_Control::overlay([$row],$row['target_entity_id'],$eid);$out[]=['effect_id'=>$row['id'],'entity_id'=>$row['target_entity_id'],'controller_uid'=>$row['control_overlay']['controller_uid'],'remaining_duration'=>$row['remaining_duration'],'unit'=>$row['duration_unit'],'version'=>$row['version']];
        }return $out;
    }
    public function candidates(string $sid,string $after='0',bool $recent=false): array
    {
        $this->authorize($sid);return $this->repository->candidatesForEncounter($sid,$after,$recent);
    }
    public function assignmentCandidate(string $sid,string $eid,string $id): ?array
    {
        $this->authorize($sid);
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id) || !$this->repository->encounter($sid,$eid)) return null;
        try {
            $id=AF_ACS_Repository::integer($id);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($this->repository->participantExists($eid,$id) || $this->repository->occupied($id,$eid)) return null;
        return $this->repository->candidateSummary($sid,$id);
    }

    private static function text(mixed $value,int $limit): string
    {
        if(!is_string($value) || trim($value)==='' || mb_strlen($value)>$limit || !mb_check_encoding($value,'UTF-8') || str_contains($value,"\0"))throw new RuntimeException('ACS_INVALID_TEXT');return trim($value);
    }
    private function side(string $eid,string $id): void
    {
        if(!$this->repository->sideExists($eid,$id))throw new RuntimeException('ACS_SIDE_UNAVAILABLE');
    }
    /** Validates stored versions/hashes only, never re-snapshots live CS/KB definitions. */
    private function entity(string $sid,string $id,string $eid,bool $checkController=true,?string &$phase=null): array
    {
        $phase='participant_entity';
        $entity=$this->repository->entity($sid,$id);
        if(!$entity || !in_array($entity['kind'],['character','pet','npc','monster','summon'],true) || $entity['group_session']!==$sid || $this->repository->occupied($id,$eid))throw new RuntimeException('ACS_ENTITY_UNAVAILABLE');
        if($entity['kind']==='summon'&&($this->repository->summonProjection($sid,$eid)[$id]['status']??null)!=='active')throw new RuntimeException('ACS_ENTITY_UNAVAILABLE');
        $owned=in_array($entity['kind'],['character','pet'],true);
        if($owned && ($entity['owner_uid']===null || $entity['group_owner']!==$entity['owner_uid'] || $entity['group_kind']!=='player'))throw new RuntimeException('ACS_CONTROL_INVALID');
        if(!$owned && $entity['kind']!=='summon' && ($entity['owner_uid']!==null || $entity['group_owner']!==null || $entity['group_kind']!=='independent'))throw new RuntimeException('ACS_CONTROL_INVALID');
        $phase='participant_controller';
        $controllers=$this->repository->controllers($sid,$id);
        $set=AF_ACS_AuthorizationService::assignment($controllers);
        if($owned && ($set['mode']!=='exclusive' || $set['uids']!==[$entity['owner_uid']]))throw new RuntimeException('ACS_CONTROL_INVALID');
        if($checkController) {
            if(!$set['uids'] && $set['mode']!=='gm_pool')throw new RuntimeException('ACS_CONTROL_INVALID');
            $session=$this->repository->session($sid);
            foreach($set['uids'] as $controller){
                $this->access->user($controller);$this->access->thread($session['tid'],$controller);
                $roles=$this->repository->roles($sid,$controller);
                $playing=(bool)array_intersect(array_column($roles,'role'),AF_ACS_SessionService::PLAYING_ROLES);
                if ($entity['kind']==='character' && !$playing) {
                    $phase='participant_owner_role';
                    throw new RuntimeException('ACS_CHARACTER_OWNER_ROLE_REQUIRED');
                }
                if (($owned || $entity['kind']==='summon') ? !$playing : !AF_ACS_AuthorizationService::sessionGm($session,$roles,$controller)) {
                    throw new RuntimeException('ACS_CONTROL_INVALID');
                }
            }
        }
        $phase='participant_snapshot';
        if(!hash_equals($entity['content_hash'],hash('sha256',$entity['payload_json'])))throw new RuntimeException('ACS_SNAPSHOT_HASH_MISMATCH');
        $snapshot=AF_ACS_Repository::registrationView(json_decode($entity['payload_json'],true,64,JSON_THROW_ON_ERROR));
        if(($snapshot['schema_version']??null)!==1 || ($snapshot['contract_id']??null)!=='IC-ACS.entity-registration.v1'
            || ($snapshot['numeric_policy']??null)!=='binary64-half_up-v1' || ($snapshot['engine_version']??null)!=='acs-registration-1'
            || empty($snapshot['source_snapshot']['ready']) || ($snapshot['equipment_policy']??null)!=='already_included_do_not_reapply')throw new RuntimeException('ACS_SNAPSHOT_INVALID');
        $source=$snapshot['source_snapshot'];
        if($owned && (string)($source['identity']['owner_uid']??'')!==$entity['owner_uid'])throw new RuntimeException('ACS_CONTROL_INVALID');
        if($entity['kind']==='character' && (string)($source['identity']['sheet_id']??'')!==(string)$entity['sheet_id'])throw new RuntimeException('ACS_CONTROL_INVALID');
        if(!af_is_addon_enabled('knowledgebase'))throw new RuntimeException('ACS_DEPENDENCY_UNAVAILABLE');
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        require_once __DIR__.'/../Infrastructure/Adapters/CapabilityValidator.php';
        $issues=[];AF_ACS_CapabilityValidator::stats((array)($source['characteristics']??[]),$issues);AF_ACS_CapabilityValidator::resistances((array)($source['resistances']??[]),$issues);
        if($issues || array_filter($source['diagnostics']??[],static fn($i)=>($i['severity']??'error')==='error'))throw new RuntimeException('ACS_SNAPSHOT_INVALID');
        AF_ACS_Repository::integer($entity['hp'],'9007199254740991',true);AF_ACS_Repository::integer($entity['hp_max'],'9007199254740991',true);
        if((float)$entity['hp']>(float)$entity['hp_max'])throw new RuntimeException('ACS_HP_RANGE');
        $entity['_controller']=$controllers[0];return $entity;
    }
    public function readiness(string $sid,string $eid,bool $forNext=false,bool $ambushStart=false): array
    {
        $session=$this->authorize($sid);$encounter=$this->repository->encounter($sid,$eid);
        if(!$encounter)throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        $issues=[];
        if($session['status']!=='active' || $encounter['status']!==($forNext?'active':($ambushStart?'ambush_ready':'preparation')))$issues[]=['code'=>'preparation_required'];
        $config=$this->repository->configSnapshot($sid,$encounter['config_snapshot_id']);
        try {
            if(!$config || !hash_equals($config['content_hash'],hash('sha256',$config['payload_json'])))throw new RuntimeException('Invalid config');
            $pinned=json_decode($config['payload_json'],true,32,JSON_THROW_ON_ERROR);
            $current=json_decode($encounter['config_json'],true,32,JSON_THROW_ON_ERROR);
            $comparison=$current;
            if(isset($current['spatial'])){
                // Stage 8.3.1 stored an independently pinned spatial extension beside the base config.
                // Validate that immutable pin before accepting the old base-only snapshot, without writes.
                $this->repository->spatialProjection($sid,$eid);
                if(!array_key_exists('spatial',$pinned['config']??[]))unset($comparison['spatial'],$comparison['spatial_snapshot_id']);
            }
            if(($pinned['schema_version']??null)!==1 || ($pinned['config']??null)!==$comparison
                || ($current['schema_version']??null)!==1 || ($current['defaults_version']??null)!=='acs-preparation-1' || ($current['visibility']??null)!==$encounter['visibility']
                || $encounter['visibility']!=='hidden')throw new RuntimeException('Invalid config');
        } catch(Throwable $error) {$issues[]=['code'=>'config_snapshot_invalid'];}
        $sides=[];foreach($this->repository->allSides($eid) as $side)$sides[$side['id']]=true;
        $used=[];$groups=[];$count=0;$after='0';
        do {
            $participants=$this->repository->participants($eid,$after);
            foreach($participants as $participant) {
                $after=$participant['id'];if($participant['participation']!=='engaged')continue;++$count;
                try {
                    if(!isset($sides[$participant['side_id']??'']))throw new RuntimeException('ACS_SIDE_UNAVAILABLE');
                    $used[$participant['side_id']]=true;$entity=$this->entity($sid,$participant['entity_id'],$eid);
                    // Independent monsters never share a future turn group.
                    if(in_array($entity['kind'],['npc','monster'],true) && isset($groups[$entity['control_group_id']]))throw new RuntimeException('ACS_CONTROL_INVALID');
                    $groups[$entity['control_group_id']]=true;
                } catch(Throwable $error) {$issues[]=['code'=>self::code($error),'entity_id'=>$participant['entity_id']];}
            }
        } while(count($participants)===100);
        if(!$count)$issues[]=['code'=>'participants_missing'];
        $relations=[];foreach($this->repository->allRelations($eid) as $row)$relations[$row['side_a'].':'.$row['side_b']]=$row['relationship'];
        $ids=array_keys($used);
        for($i=0;$i<count($ids);++$i)for($j=$i+1;$j<count($ids);++$j) {
            $a=(string)$ids[$i];$b=(string)$ids[$j];if(strlen($a)>strlen($b)||(strlen($a)===strlen($b)&&strcmp($a,$b)>0))[$a,$b]=[$b,$a];
            if(!in_array($relations[$a.':'.$b]??null,['allied','neutral','hostile'],true))$issues[]=['code'=>'side_relationship_missing','side_a'=>$a,'side_b'=>$b];
        }
        $issues=array_merge($issues,$this->rosterIssues($this->repository->rosterSources($sid,$eid),$sid));
        return ['preparation_ready'=>!$issues,'can_start'=>!$issues,'diagnostics'=>array_slice($issues,0,100),
            'blocked_capabilities'=>$issues?[['capability'=>'round_roster','status'=>'BLOCKED','stage'=>'ACS-2.3.1','reason'=>'Исправьте причины блокировки подготовки.']]:[],
            'encounter_version'=>$encounter['encounter_version'],'session_version'=>$session['session_version']];
    }
    /** Read-only dependency gate: no silently skipped AP modifiers, ticks or upkeep. */
    private function rosterIssues(array $sources,string $sid): array
    {
        $issues=[];$seen=[];
        if(!$sources)$issues[]=['code'=>'participants_missing'];
        foreach($sources as $source) {
            if(isset($seen[$source['entity_id']]))$issues[]=['code'=>'ACS_CONTROL_INVALID','entity_id'=>$source['entity_id']];
            $seen[$source['entity_id']]=true;
            try{foreach($this->repository->allCooldowns($sid,$source['entity_id']) as $cooldown)$this->repository->cooldownSource($sid,$cooldown);}
            catch(Throwable $error){$issues[]=['code'=>'cooldown_source_unavailable','entity_id'=>$source['entity_id']];}
            try {
                $group=json_decode($source['group_config'],true,32,JSON_THROW_ON_ERROR);
                $layers=json_decode($source['layers_json'],true,32,JSON_THROW_ON_ERROR);
                if($group!==['schema_version'=>1] || $layers!==['schema_version'=>1,'layers'=>[]])throw new RuntimeException('Unsupported boundary state');
            } catch(Throwable $error) {$issues[]=['code'=>'round_boundary_contract_unavailable','entity_id'=>$source['entity_id']];}
        }
        return $issues;
    }
    /** Materialized rows only; this never opens a round or consumes a boundary. */
    public function roundView(string $sid,string $eid,string $after='0'): array
    {
        $this->authorize($sid);if(!$this->repository->encounter($sid,$eid))throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        $encounter=$this->repository->encounter($sid,$eid);$round=$this->repository->currentRound($encounter);if(!$round)return ['round'=>null,'turns'=>[],'next_after'=>null];
        $turns=$this->repository->roundTurns($round['id'],$after);
        $individuals=[];foreach($this->repository->individualTurns(array_column($turns,'id')) as $row) {
            $row['start_boundary']=AF_ACS_Clock::entityStart($row['id']);$row['end_boundary']=AF_ACS_Clock::entityEnd($row['id']);
            $individuals[$row['turn_id']][$row['entity_id']]=$row;
        }
        foreach($turns as &$turn) {
            if(!AF_ACS_TurnState::tryFrom($turn['status']))throw new RuntimeException('ACS_TURN_STATE_INVALID');
            $roster=json_decode($turn['roster_json'],true,32,JSON_THROW_ON_ERROR);
            $fingerprint=$roster['fingerprint']??null;unset($roster['fingerprint']);
            if(($roster['schema_version']??null)!==1 || ($roster['contract_id']??null)!=='IC-ACS.round-roster.v1'
                || ($roster['clock_version']??null)!==AF_ACS_Clock::VERSION || ($roster['numeric_policy']??null)!=='binary64-half_up-v1'
                || ($roster['round_id']??null)!==$round['id'] || ($roster['control_group_id']??null)!==$turn['control_group_id']
                || !is_string($fingerprint) || !hash_equals($fingerprint,hash('sha256',AF_ACS_Repository::json($roster))))throw new RuntimeException('ACS_ROSTER_INVALID');
            $turn['roster']=$roster;$turn['roster_fingerprint']=$fingerprint;$turn['individual_turns']=$individuals[$turn['id']]??[];unset($turn['roster_json']);
            if(count($turn['individual_turns'])!==count($roster['members']))throw new RuntimeException('ACS_ROSTER_INVALID');
            foreach($roster['members'] as $member)if(!isset($turn['individual_turns'][$member['entity_id']]))throw new RuntimeException('ACS_ROSTER_INVALID');
        }unset($turn);
        return ['round'=>$round,'turns'=>$turns,'ap_refresh_boundary'=>AF_ACS_Clock::apRefresh($round['id']),'next_after'=>count($turns)===100?(string)end($turns)['id']:null];
    }
    private static function code(Throwable $error): string
    {
        return in_array($error->getMessage(),['ACS_SIDE_UNAVAILABLE','ACS_ENTITY_UNAVAILABLE','ACS_CHARACTER_OWNER_ROLE_REQUIRED','ACS_CONTROL_INVALID','ACS_SNAPSHOT_HASH_MISMATCH','ACS_SNAPSHOT_INVALID','ACS_DEPENDENCY_UNAVAILABLE','ACS_HP_RANGE'],true)?$error->getMessage():'participant_validation_failed';
    }
    public function command(string $op,array $input,?string &$phase=null): array
    {
        $outcomeCommand=in_array($op,['outcome_confirm','outcome_continue'],true);
        $lifecycleCommand=$outcomeCommand || $op==='terminate';
        $phase=$lifecycleCommand?'lifecycle_input':'participant_input';
        $this->access->csrf();$sid=AF_ACS_Repository::integer($input['session_id']??null);
        if(!in_array($op,['create','side_create','side_rename','side_accent','side_delete','relation_set','participant_add','participant_remove','participant_side','participant_visibility','controller_assign','controller_set','round_start','partial_withdraw','rejoin_encounter','side_change','end_conditions_set','outcome_confirm','outcome_continue','terminate','participation_set','release'],true))throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
        $key=(string)($input['operation_key']??'');if(!preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$key))throw new RuntimeException('ACS_OPERATION_KEY_REQUIRED');
        $request=['schema_version'=>1,'session_id'=>$sid,'actor_uid'=>$this->access->uid(),'expected_version'=>AF_ACS_Repository::integer($input['expected_version']??null),'reason'=>self::text($input['reason']??null,1000)];
        if(isset($input['tid']) && $input['tid']!=='')$request['tid']=AF_ACS_Repository::integer($input['tid'],'4294967295');
        $presence=null;if($op==='create'&&!empty($input['presence_template'])){
            require_once __DIR__.'/../Infrastructure/Adapters/KnowledgeBaseAdapter.php';
            $this->authorize($sid,true);$request['presence_template']=(string)$input['presence_template'];
            $presence=(new AF_ACS_KnowledgeBaseAdapter)->readDefinition('arpg_mechanics',$request['presence_template'],(int)$this->access->uid());AF_ACS_Spawn::presencePolicy($presence);
        }
        if($op==='create') {
            $request['name']=self::text($input['name']??null,191);
            if (isset($input['character_ap_budget']) && $input['character_ap_budget']!=='') {
                $request['character_ap_budget']=(int)AF_ACS_Repository::integer($input['character_ap_budget'],'2147483647',true);
            }
        }
        else {
            $request['encounter_id']=AF_ACS_Repository::integer($input['encounter_id']??null);
            $request['encounter_version']=AF_ACS_Repository::integer($input['encounter_version']??null,'18446744073709551614');
            foreach(match($op){'relation_set'=>['side_a','side_b'],'side_rename','side_accent','side_delete'=>['side_id'],'participant_add','participant_side','side_change'=>['entity_id','side_id'],'controller_assign'=>['entity_id','uid'],'participant_remove'=>['entity_id','participant_id'],'controller_set','participant_visibility','partial_withdraw','rejoin_encounter','release'=>['entity_id'],default=>[]} as $field)$request[$field]=AF_ACS_Repository::integer($input[$field]??null,$field==='uid'?'4294967295':'18446744073709551615');
            if ($op==='side_create') {
                $request['name']=self::text($input['name']??null,191);
                // Legacy submissions omit accent and keep their original idempotency payload.
                if (array_key_exists('side_accent',$input)) $request['accent']=AF_ACS_SideAccent::requireValid($input['side_accent']);
            }
            if ($op==='side_accent') {
                if (($input['acs_confirm']??null)!=='1') throw new RuntimeException('ACS_UI_CONFIRMATION_REQUIRED');
                $request['accent']=AF_ACS_SideAccent::requireValid($input['side_accent']??null);
                $request['side_version']=AF_ACS_Repository::integer($input['side_version']??null,'18446744073709551614');
            }
            if ($op==='side_rename') {
                $name=$input['name']??null;
                if (!is_string($name) || !mb_check_encoding($name,'UTF-8') || preg_match('/\p{Cc}/u',$name)) {
                    throw new RuntimeException('ACS_INVALID_TEXT');
                }
                $request['name']=self::text(AF_ACS_EncounterRepository::trimSideName($name),191);
            }
            if($op==='relation_set'){$relation=(string)($input['relationship']??'');if(!in_array($relation,['allied','neutral','hostile'],true)||$request['side_a']===$request['side_b'])throw new RuntimeException('ACS_RELATION_INVALID');$request['relationship']=$relation;}
        }
        if ($op==='terminate') {
            if (($input['acs_confirm']??null)!=='1') throw new RuntimeException('ACS_UI_CONFIRMATION_REQUIRED');
            if (!is_string($input['termination_reason']??null) || !isset(AF_ACS_EncounterRepository::TERMINATION_REASONS[$input['termination_reason']])) {
                throw new RuntimeException('ACS_TERMINATION_REASON_INVALID');
            }
            $request['termination_reason']=$input['termination_reason'];
        }
        if($op==='participation_set')$request['participation_policy']=AF_ACS_Participation::policy($input['participation_policy']??null);
        if($op==='end_conditions_set')$request['end_conditions']=AF_ACS_EndCondition::policy($input['end_conditions']??null);
        if(in_array($op,['outcome_confirm','outcome_continue'],true)){
            foreach(['winner','winner_side_id'] as $field)if(array_key_exists($field,$input))throw new RuntimeException('ACS_END_OUTCOME_DENIED');
            $request['resolution_id']=AF_ACS_Repository::integer($input['resolution_id']??null);
            if($op==='outcome_confirm')$request['outcome']=(string)($input['outcome']??'');
        }
        if($op==='side_change'){$request['participant_version']=AF_ACS_Repository::integer($input['participant_version']??null,'18446744073709551614');$request['event_identity']='session:'.$request['actor_uid'].':'.$key;}
        if($op==='relation_set'&&isset($input['relation_version'])&&$input['relation_version']!=='')$request['relation_version']=AF_ACS_Repository::integer($input['relation_version'],'18446744073709551614',true);
        if ($op==='participant_remove' && ($input['acs_confirm']??null)!=='1') throw new RuntimeException('ACS_UI_CONFIRMATION_REQUIRED');
        if(in_array($op,['participant_remove','partial_withdraw','rejoin_encounter','release'],true))$request['participant_version']=AF_ACS_Repository::integer($input['participant_version']??null,'18446744073709551614');
        if($op==='participant_visibility'){
            $request['visibility_scope']=(string)($input['visibility_scope']??'');$request['participant_version']=AF_ACS_Repository::integer($input['participant_version']??null,'18446744073709551614');
            if(!in_array($request['visibility_scope'],['gm','participants'],true))throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');
        }
        if($op==='controller_set') {
            $request['assignment_version']=AF_ACS_Repository::integer($input['assignment_version']??null,'18446744073709551614');
            $request['mode']=(string)($input['mode']??'');$uids=$input['uids']??[];
            if(is_string($uids))$uids=trim($uids)===''?[]:explode(',',trim($uids));
            if(!in_array($request['mode'],['exclusive','shared','gm_pool'],true)||!is_array($uids)||!array_is_list($uids)||count($uids)>100)throw new RuntimeException('ACS_CONTROL_INVALID');
            $request['uids']=array_map(static fn($u)=>AF_ACS_Repository::integer(is_string($u)?trim($u):$u,'4294967295'),$uids);
            if(count(array_unique($request['uids']))!==count($request['uids']) || $request['mode']==='exclusive' && count($uids)>1 || $request['mode']==='gm_pool' && $uids)throw new RuntimeException('ACS_CONTROL_INVALID');
            sort($request['uids'],SORT_STRING);
        }
        $confirmed=($input['acs_confirm']??null)==='1';
        $phase=$lifecycleCommand?'lifecycle_transaction':'participant_session';
        $transactionPhase=null;
        if ($lifecycleCommand) $transactionPhase=&$phase;
        return $this->repository->command('session:'.$request['actor_uid'].':'.$key,'encounter.'.$op,$request,
            function($session)use($sid,$request,$op){$this->authorize($sid,true,$request['tid']??null);if(in_array($op,['side_rename','side_accent','side_delete','participant_remove','end_conditions_set','outcome_confirm','outcome_continue','terminate','participation_set','release','rejoin_encounter'],true)&&!AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid()))throw new RuntimeException('ACS_GM_REQUIRED');},
            function($session)use($sid,$request,$op,$presence,$confirmed,$lifecycleCommand,&$phase) {
                $phase=$lifecycleCommand?'lifecycle_encounter':'participant_encounter';
                if($op==='create')return $this->repository->createEncounter($session,$request['name'],['schema_version'=>1,'defaults_version'=>'acs-preparation-1','visibility'=>'hidden']+($presence?['presence_policy'=>$presence]:[])+array_intersect_key($request,['character_ap_budget'=>true]));
                $encounter=$this->repository->encounter($sid,$request['encounter_id'],true);
                if(!$encounter)throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
                if ($op==='terminate') {
                    if ($encounter['encounter_version']!==$request['encounter_version']) throw new RuntimeException('ACS_VERSION_CONFLICT');
                    $phase='lifecycle_termination';
                    return $this->repository->terminateEncounter($session,$encounter,$request);
                }
                if(in_array($op,['end_conditions_set','outcome_confirm','outcome_continue'],true)){
                    if($encounter['encounter_version']!==$request['encounter_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
                    if($op==='end_conditions_set')return $this->repository->configureEndConditions($session,$encounter,$request['end_conditions']);
                    $phase='lifecycle_outcome_decision';
                    $session['_end_actor']=$request['actor_uid'];return $this->repository->decideEndConditions($session,$encounter,$op,$request);
                }
                $participationConfigured=isset(json_decode($encounter['config_json'],true)['participation_policy']);
                if($op==='participation_set'||$op==='release'||$op==='rejoin_encounter'&&$participationConfigured){
                    if($encounter['encounter_version']!==$request['encounter_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
                    if($op==='participation_set')return $this->repository->configureParticipation($session,$encounter,$request['participation_policy']);
                    if(!in_array($encounter['status'],['active','paused'],true))throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
                    return $this->repository->returnParticipation($session,$encounter,$op,$request);
                }
                if($op==='partial_withdraw'&&$participationConfigured)throw new RuntimeException('ACS_PARTICIPATION_PAID_ACTION_REQUIRED');
                if ((in_array($op,['side_rename','side_delete'],true) && !self::sideManagementOpen($encounter))
                    || ($op==='side_accent' && !self::sideAccentOpen($encounter))) {
                    throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
                }
                $live=in_array($encounter['status'],['active','paused'],true);
                if ($op==='participant_add' && $live && !$confirmed) {
                    throw new RuntimeException('ACS_UI_CONFIRMATION_REQUIRED');
                }
                if($op==='round_start' && ($encounter['status']!=='preparation' || $this->repository->firstRound($encounter['id'])))throw new RuntimeException('ACS_FIRST_ROUND_EXISTS');
                if($encounter['status']!=='preparation' && !($live && in_array($op,['participant_add','controller_set','participant_visibility','partial_withdraw','rejoin_encounter','side_change','relation_set','side_accent'],true)))throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
                if($encounter['encounter_version']!==$request['encounter_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
                if ($op==='participant_add' && $encounter['status']==='paused') {
                    $phase='participant_obligations';
                    $this->repository->assertNoObligations($sid,$encounter['id']);
                }
                if($op==='round_start') {
                    $ready=$this->readiness($sid,$encounter['id']);
                    if(!$ready['can_start'])throw new RuntimeException('ACS_ROSTER_BLOCKED');
                    return $this->repository->openFirstRound($session,$encounter,$this->repository->rosterSources($sid,$encounter['id']),$request['actor_uid']);
                }
                if(in_array($op,['participant_add','participant_side'],true)){
                    $phase='participant_side';
                    $this->side($encounter['id'],$request['side_id']);
                    $entity=$this->entity($sid,$request['entity_id'],$encounter['id'],phase:$phase);
                    $phase='participant_persist';
                }
                if($op==='side_change'){if(!in_array($encounter['status'],['active','paused'],true))throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');$this->side($encounter['id'],$request['side_id']);if(!$this->repository->participantExists($encounter['id'],$request['entity_id']))throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');}
                if($op==='relation_set'&&$encounter['status']!=='preparation'&&!isset($request['relation_version']))throw new RuntimeException('ACS_VERSION_CONFLICT');
                if($op==='relation_set'){$this->side($encounter['id'],$request['side_a']);$this->side($encounter['id'],$request['side_b']);}
                $change=$request;
                if(isset($entity)){$change['_snapshot_id']=$entity['template_snapshot_id'];$change['_group_id']=$entity['control_group_id'];}
                if(in_array($op,['controller_assign','controller_set'],true)) {
                    $entity=$this->entity($sid,$request['entity_id'],$encounter['id'],false);
                    if($entity['owner_uid']!==null || !in_array($entity['kind'],['npc','monster'],true) || !$this->repository->participantExists($encounter['id'],$entity['id']))throw new RuntimeException('ACS_CONTROL_INVALID');
                    // Assignment management is distinct from permission to act. It is NPC-only,
                    // requires a persisted session GM, and never grants a critical/admin bypass.
                    if(!AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$request['actor_uid']),$request['actor_uid']))throw new RuntimeException('ACS_GM_REQUIRED');
                    $change['mode']=$op==='controller_assign'?'exclusive':$request['mode'];
                    $change['uids']=$op==='controller_assign'?[$request['uid']]:$request['uids'];
                    foreach($change['uids'] as $uid){
                        if(!AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$uid),$uid))throw new RuntimeException('ACS_CONTROL_INVALID');
                        $this->access->user($uid);$this->access->thread($session['tid'],$uid);
                    }
                    $old=AF_ACS_Repository::integer($entity['_controller']['assignment_version'],'18446744073709551614');
                    if($op==='controller_set' && $request['assignment_version']!==$old)throw new RuntimeException('ACS_VERSION_CONFLICT');
                    $change['_previous_assignment_version']=$old;
                }
                if ($op === 'participant_add' && isset($entity) && in_array($entity['kind'], ['character','npc','monster'], true)) {
                    $rules = AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($encounter));
                    if ($rules !== null && !isset($rules['sources'][$entity['id']])
                        && AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($sid,$this->access->uid()),$this->access->uid())) {
                        [$stored,$proposed] = $this->episodeRules()->externalSource($encounter,$entity,true);
                        if (AF_ACS_EpisodeRules::mechanics($stored['registration']) !== AF_ACS_EpisodeRules::mechanics($proposed)) {
                            $this->repository->assertNoObligations($sid,$encounter['id'],allowOpenDrafts:true);
                            $pin = $this->repository->pinAdmittedSource($encounter,$entity['id'],$proposed);
                            $change['_snapshot_id'] = $pin['source_snapshot_id'];
                        }
                    }
                }
                return $this->repository->change($session,$encounter,$op,$change);
            },($outcomeCommand || in_array($op,['terminate','partial_withdraw'],true)) ? function ($session,$event) use ($outcomeCommand) {
                $session = $this->repository->settlePetsAtEncounterEvent($session,$event);
                return $outcomeCommand ? $this->repository->recordEndDecision($session,$event) : $session;
            } : null,
            phase:$transactionPhase);
    }
}
