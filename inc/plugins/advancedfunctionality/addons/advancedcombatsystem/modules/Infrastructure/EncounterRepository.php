<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/SessionRepository.php';
require_once __DIR__.'/../Domain/SideAccent.php';
require_once __DIR__.'/DelegationPersistence.php';
require_once __DIR__.'/ObjectCommands.php';
require_once __DIR__.'/../Application/AuthorizationService.php';
require_once __DIR__.'/ClockPersistence.php';
require_once __DIR__.'/DraftPersistence.php';
require_once __DIR__.'/SealPersistence.php';
require_once __DIR__.'/RoundManagementPersistence.php';
require_once __DIR__.'/EpisodeRulesPersistence.php';
require_once __DIR__.'/StatusPersistence.php';
require_once __DIR__.'/CheckResourcePersistence.php';
require_once __DIR__.'/ReactionPersistence.php';
require_once __DIR__.'/BarrierPersistence.php';
require_once __DIR__.'/ItemPersistence.php';
require_once __DIR__.'/CustodyPersistence.php';
require_once __DIR__.'/PreparedActionPersistence.php';
require_once __DIR__.'/PreparedItemPersistence.php';
require_once __DIR__.'/AmbushStartPersistence.php';
require_once __DIR__.'/PreRoundPersistence.php';
require_once __DIR__.'/PreparedStartPersistence.php';
require_once __DIR__.'/EndConditionPersistence.php';
require_once __DIR__.'/EncounterTerminationPersistence.php';
require_once __DIR__.'/ParticipationPersistence.php';
require_once __DIR__.'/LootPersistence.php';
require_once __DIR__.'/RewardPersistence.php';
require_once __DIR__.'/AchievementPersistence.php';
require_once __DIR__.'/CorrectionPersistence.php';
require_once __DIR__.'/ArchivePersistence.php';
require_once __DIR__.'/LootAllocationPersistence.php';
require_once __DIR__.'/LootIssuePersistence.php';

/** Prepared, scoped SQL. All mutators require the existing audited command transaction. */
final class AF_ACS_EncounterRepository extends AF_ACS_SessionRepository
{
    use AF_ACS_ArchivePersistence, AF_ACS_EpisodeRulesPersistence;
    use AF_ACS_RewardPersistence, AF_ACS_AchievementPersistence, AF_ACS_CorrectionPersistence;
    use AF_ACS_LootPersistence, AF_ACS_LootAllocationPersistence, AF_ACS_LootIssuePersistence;
    use AF_ACS_EndConditionPersistence, AF_ACS_EncounterTerminationPersistence, AF_ACS_ParticipationPersistence;
    use AF_ACS_DelegationPersistence, AF_ACS_ObjectCommands;
    use AF_ACS_StatusPersistence { statusProjection as private uncachedStatusProjection; }
    use AF_ACS_ReactionPersistence, AF_ACS_BarrierPersistence;
    use AF_ACS_ClockPersistence, AF_ACS_ItemPersistence, AF_ACS_CustodyPersistence;
    use AF_ACS_DraftPersistence;
    use AF_ACS_SealPersistence, AF_ACS_PreparedActionPersistence, AF_ACS_PreparedItemPersistence;
    use AF_ACS_RoundManagementPersistence, AF_ACS_AmbushStartPersistence, AF_ACS_PreRoundPersistence, AF_ACS_PreparedStartPersistence;
    /** Request-local, read-only panel instance only; command repositories never opt in. */
    use AF_ACS_CheckResourcePersistence;

    private ?array $threadPanelReads=null;
    public function cacheThreadPanelReads(string $sid): void
    {
        if($this->threadPanelReads!==null)throw new RuntimeException('ACS_PANEL_READ_SCOPE_INVALID');
        $entities=[];$controllers=[];
        // These are the exact entity()/controllers() read shapes, acquired once for this session.
        foreach($this->sql('SELECT e.*,s.life_state,s.hp,s.hp_max,s.state_version,s.stats_json,s.layers_json,g.session_id AS group_session,g.owner_uid AS group_owner,g.kind AS group_kind,x.payload_json,x.content_hash FROM '.$this->table('entities').' e JOIN '.$this->table('entity_states').' s ON s.entity_id=e.id JOIN '.$this->table('control_groups').' g ON g.id=e.control_group_id JOIN '.$this->table('snapshots').' x ON x.id=e.template_snapshot_id AND x.session_id=e.session_id WHERE e.session_id=?',[$sid])['rows'] as $row){
            $row=$this->ids($row,['id','session_id','control_group_id','owner_uid','group_owner','group_session','template_snapshot_id','entity_version','hp','hp_max','state_version']);$entities[$row['id']]=$row;
        }
        foreach($this->sql('SELECT * FROM '.$this->table('controllers').' WHERE session_id=? AND status=? AND (valid_until IS NULL OR valid_until>?) ORDER BY id',[$sid,'active',time()])['rows'] as $row){
            $row=$this->ids($row,['id','entity_id','controller_uid','assignment_version']);$controllers[$row['entity_id']][]=$row;
        }
        $this->threadPanelReads=['sid'=>$sid,'entities'=>$entities,'controllers'=>$controllers,'selects'=>[],'statuses'=>null];
    }
    protected function sql(string $sql,array $parameters=[]): array
    {
        if($this->threadPanelReads===null)return parent::sql($sql,$parameters);
        if(!str_starts_with($sql,'SELECT ')||preg_match('/\\b(?:FOR UPDATE|LOCK IN SHARE MODE)\\b/i',$sql))throw new RuntimeException('ACS_PANEL_READ_ONLY');
        // Same bound values as Repository::statement; no cross-request or shared-user cache.
        $key=$sql.':'.json_encode(array_map(static fn($v)=>$v===null?null:(string)$v,$parameters),JSON_THROW_ON_ERROR);
        return $this->threadPanelReads['selects'][$key]??=parent::sql($sql,$parameters);
    }
    public function statusProjection(string $sid): array
    {
        if($this->threadPanelReads!==null&&$this->threadPanelReads['sid']===$sid)return $this->threadPanelReads['statuses']??=$this->uncachedStatusProjection($sid);
        return $this->uncachedStatusProjection($sid);
    }

    private function ids(array $row,array $fields): array
    {
        foreach($fields as $field)if(isset($row[$field]))$row[$field]=(string)$row[$field];return $row;
    }
    /** Compatibility hook: concrete guards live in typed status/barrier projections. */
    public function assertPreviewStorage(): void
    {
        // Migration 012 pools are verified by barrierProjection; unknown layers still fail closed.
    }
    public function encounter(string $sid,string $id,bool $lock=false): ?array
    {
        $row=$this->sql('SELECT * FROM '.$this->table('encounters').' WHERE session_id=? AND id=?'.($lock?' FOR UPDATE':''),[self::integer($sid),self::integer($id)])['rows'][0]??null;
        return $row?$this->ids($row,['id','session_id','encounter_version','next_event_sequence','round_number','config_snapshot_id','created_at']):null;
    }
    /** Called from the sheet write transaction. Lock matching encounters through the loadout change. */
    public function assertTalentLoadoutEditable(int $uid, int $sheetId): void
    {
        $rows = $this->sql('SELECT c.status,c.id FROM '.$this->table('entities').' e
            JOIN '.$this->table('participants').' p ON p.entity_id=e.id
            JOIN '.$this->table('encounters').' c ON c.id=p.encounter_id AND c.session_id=e.session_id
            JOIN '.$this->table('sessions').' s ON s.id=e.session_id
            WHERE e.owner_uid=? AND e.sheet_id=? AND p.participation=? AND s.status=?
            AND c.status IN (?,?) ORDER BY c.id FOR UPDATE',
            [$uid,$sheetId,'engaged','active','preparation','active'])['rows'];
        foreach ($rows as $row) {
            if ($row['status'] === 'active') throw new RuntimeException('ACS_TALENT_LOADOUT_LOCKED');
        }
    }

    public function encounters(string $sid,string $after='0'): array
    {
        return array_map(fn($r)=>$this->ids($r,['id','session_id','encounter_version','round_number','config_snapshot_id']),$this->sql('SELECT * FROM '.$this->table('encounters').' WHERE session_id=? AND id>? ORDER BY id LIMIT 100',[self::integer($sid),self::integer($after,zero:true)])['rows']);
    }
    public function sides(string $id,string $after='0'): array
    {
        return array_map(fn($r)=>$this->ids($r,['id','encounter_id','side_version']),$this->sql('SELECT * FROM '.$this->table('sides').' WHERE encounter_id=? AND id>? ORDER BY id LIMIT 100',[$id,self::integer($after,zero:true)])['rows']);
    }
    public function relations(string $id,string $after='0'): array
    {
        return array_map(fn($r)=>$this->ids($r,['id','encounter_id','side_a','side_b','relation_version']),$this->sql('SELECT * FROM '.$this->table('side_relationships').' WHERE encounter_id=? AND id>? ORDER BY id LIMIT 100',[$id,self::integer($after,zero:true)])['rows']);
    }
    public function sideExists(string $eid,string $side): bool
    {
        return (bool)$this->sql('SELECT id FROM '.$this->table('sides').' WHERE encounter_id=? AND id=?',[$eid,$side])['rows'];
    }
    public function participantExists(string $eid,string $entity): bool
    {
        return (bool)$this->sql('SELECT id FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=?',[$eid,$entity])['rows'];
    }
    public function allSides(string $eid): iterable
    {
        $after='0';do {$rows=$this->sides($eid,$after);foreach($rows as $row){$after=$row['id'];yield $row;}}while(count($rows)===100);
    }
    public function allRelations(string $eid): iterable
    {
        $after='0';do {$rows=$this->relations($eid,$after);foreach($rows as $row){$after=$row['id'];yield $row;}}while(count($rows)===100);
    }
    public function participants(string $id,string $after='0',int $limit=100): array
    {
        if(!in_array($limit,[100,201],true))throw new RuntimeException('ACS_QUERY_LIMIT');
        $rows=array_map(fn($r)=>$this->ids($r,['id','session_id','encounter_id','entity_id','side_id','participant_version','control_group_id','owner_uid','sheet_id','controller_uid','assignment_version']),$this->sql('SELECT p.*,e.session_id,e.name,e.kind,e.control_group_id,e.owner_uid,e.sheet_id,bs.life_state,c.controller_uid,c.assignment_version FROM '.$this->table('participants').' p JOIN '.$this->table('entities').' e ON e.id=p.entity_id JOIN '.$this->table('entity_states').' bs ON bs.entity_id=e.id LEFT JOIN '.$this->table('controllers')." c ON c.entity_id=e.id AND c.session_id=e.session_id AND c.id=(SELECT MIN(c1.id) FROM ".$this->table('controllers')." c1 WHERE c1.entity_id=e.id AND c1.session_id=e.session_id AND c1.status='active' AND (c1.valid_until IS NULL OR c1.valid_until>?)) WHERE p.encounter_id=? AND p.id>? ORDER BY p.id LIMIT ".$limit,[time(),$id,self::integer($after,zero:true)])['rows']);
        foreach($rows as &$row){$c=$this->controllers((string)$row['session_id'],$row['entity_id']);$set=$c?AF_ACS_AuthorizationService::assignment($c):($row['participation']==='despawned'?['mode'=>null,'uids'=>[]]:throw new RuntimeException('ACS_CONTROL_INVALID'));$row['controller_mode']=$set['mode'];$row['controller_uids']=$set['uids'];}unset($row);return $rows;
    }
    public function entity(string $sid,string $id): ?array
    {
        if($this->threadPanelReads!==null&&$this->threadPanelReads['sid']===$sid)return $this->threadPanelReads['entities'][$id]??null;
        $row=$this->sql('SELECT e.*,s.life_state,s.hp,s.hp_max,s.state_version,s.stats_json,s.layers_json,g.session_id AS group_session,g.owner_uid AS group_owner,g.kind AS group_kind,x.payload_json,x.content_hash FROM '.$this->table('entities').' e JOIN '.$this->table('entity_states').' s ON s.entity_id=e.id JOIN '.$this->table('control_groups').' g ON g.id=e.control_group_id JOIN '.$this->table('snapshots').' x ON x.id=e.template_snapshot_id AND x.session_id=e.session_id WHERE e.session_id=? AND e.id=?',[$sid,$id])['rows'][0]??null;
        return $row?$this->ids($row,['id','session_id','control_group_id','owner_uid','group_owner','group_session','template_snapshot_id','entity_version','hp','hp_max','state_version']):null;
    }
    public function controllers(string $sid,string $entity): array
    {
        if($this->threadPanelReads!==null&&$this->threadPanelReads['sid']===$sid)return $this->threadPanelReads['controllers'][$entity]??[];
        return array_map(fn($r)=>$this->ids($r,['id','entity_id','controller_uid','assignment_version']),$this->sql('SELECT * FROM '.$this->table('controllers').' WHERE session_id=? AND entity_id=? AND status=? AND (valid_until IS NULL OR valid_until>?) ORDER BY id',[$sid,$entity,'active',time()])['rows']);
    }
    public function controllerFor(string $sid,string $entity,string $uid,string $category='ordinary'): ?array
    {
        $e=$this->entity($sid,$entity);$s=$this->session($sid);
        return $e&&$s?AF_ACS_AuthorizationService::controller($e,$this->controllers($sid,$entity),$s,$this->roles($sid,$uid),$uid,$this->delegationRows($sid,$uid),$category,$this->controlContext($sid,$e)):null;
    }
    public function controlContext(string $sid,array $e):array
    {
        $visible=[];$effects=[];foreach($this->statusProjection($sid)['instances'] as $effect){
            if($effect['target_entity_id']!==(string)$e['id']||!isset($effect['spec']['mechanical_parameters']['control_effect']))continue;
            $enc=$this->encounter($sid,$effect['encounter_id']);if($enc&&in_array($enc['status'],['active','paused'],true)&&$this->reactionParticipant($sid,$effect['encounter_id'],(string)$e['id'])){$effects[]=$effect;$p=$this->sql('SELECT visibility_json FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=?',[$effect['encounter_id'],(string)$e['id']])['rows'][0]??null;$visible[(string)$e['id']]=$p?json_decode($p['visibility_json'],true)['scope']??null:null;}
        }
        $context=['control_effects'=>$effects,'visible_entities'=>$visible];if($e['kind']!=='summon')return $context;
        $source=$this->entity($sid,(string)$e['source_entity_id']);if(!$source)return $context;
        return $context+['entities'=>[(string)$source['id']=>$source],'controllers'=>$this->controllers($sid,(string)$source['id'])];
    }
    /** NPC plans and explicitly delegated group plans may coexist. Publication claims stay exclusive. */
    public function parallelControlPlans(string $sid,string $eid,string $turnId): bool
    {
        $turn=$this->clockTurn($sid,$turnId);
        if(!$turn || $turn['encounter_id']!==$eid)return false;
        $roster=json_decode($turn['roster_json'],true,32,JSON_THROW_ON_ERROR);
        if(empty($roster['members']))return false;
        $uid=(string)(int)($GLOBALS['mybb']->user['uid']??0);
        $authorized=false;
        foreach($roster['members'] as $member){
            $entity=$this->entity($sid,$member['entity_id']);$grant=$this->controllerFor($sid,$member['entity_id'],$uid);
            if(!$entity)return false;
            if($entity['owner_uid']===null){if(!$grant)return false;}
            else{
                if(!$this->sql('SELECT id FROM '.$this->table('delegations').' WHERE session_id=? AND owner_uid=? LIMIT 1',[$sid,$entity['owner_uid']])['rows'])return false;
            }
            if($grant)$authorized=true;
        }
        return $authorized;
    }
    public function occupied(string $id,string $except): bool
    {
        return (bool)$this->sql('SELECT p.id FROM '.$this->table('participants').' p JOIN '.$this->table('encounters')." c ON c.id=p.encounter_id WHERE p.entity_id=? AND c.id<>? AND c.status IN ('active','paused','ambush_ready','pending_resolution') AND p.participation='engaged' LIMIT 1",[$id,$except])['rows'];
    }
    public function gameplayPin(string $sid, string $eid): array
    {
        $session = $this->session($sid) ?? throw new RuntimeException('ACS_SESSION_UNAVAILABLE');
        $encounter = $this->encounter($sid, $eid) ?? throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        return AF_ACS_GameplayPolicy::pin($session, $encounter, classicPets:true);
    }

    public function canJoinCheck(string $encounter,string $entity): bool
    {
        return (bool)$this->sql('SELECT id FROM '.$this->table('participants')
            ." WHERE encounter_id=? AND entity_id=? AND participation='engaged' LIMIT 1",[$encounter,$entity])['rows'];
    }

    public function checkGroupRevision(string $sid,string $encounter,string $actor,string $group): array
    {
        $this->commandWrite();
        $row=$this->sql('SELECT p.participant_version,g.group_version FROM '.$this->table('participants')
            .' p JOIN '.$this->table('entities').' e ON e.id=p.entity_id JOIN '.$this->table('control_groups')
            ." g ON g.id=e.control_group_id AND g.session_id=e.session_id WHERE p.encounter_id=? AND p.entity_id=? AND p.participation='engaged' AND g.id=? AND e.session_id=? FOR UPDATE",
            [$encounter,$actor,$group,$sid])['rows'][0]??null;
        if (!$row) throw new RuntimeException('ACS_CHECK_GROUP_UNAVAILABLE');
        return ['group_version'=>(string)$row['group_version'],'participant_version'=>(string)$row['participant_version']];
    }

    public function assertNoncombatWindow(string $session): void
    {
        if ($this->sql('SELECT id FROM '.$this->table('encounters')
            ." WHERE session_id=? AND status IN ('active','paused','ambush_ready','pending_resolution') LIMIT 1",[$session])['rows']) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
    }

    public function configSnapshot(string $sid,string $id): ?array
    {
        return $this->sql('SELECT payload_json,content_hash FROM '.$this->table('snapshots').' WHERE session_id=? AND id=?',[$sid,$id])['rows'][0]??null;
    }
    public function masters(string $sid): array
    {
        return array_map(fn($r)=>['uid'=>(string)$r['uid'],'role'=>$r['role']],$this->sql('SELECT uid,role FROM '.$this->table('session_roles')." WHERE session_id=? AND role IN ('owner','gm') AND (expires_at IS NULL OR expires_at>?) ORDER BY uid LIMIT 201",[$sid,time()])['rows']);
    }
    /** Narrow projection of the already frozen current round. */
    public function currentRosterTurns(array $encounter): array
    {
        return array_column($this->sql('SELECT m.entity_id,t.id AS turn_id,t.turn_version,t.status,r.status AS round_status FROM '
            .$this->table('rounds').' r JOIN '.$this->table('turns').' t ON t.round_id=r.id JOIN '
            .$this->table('entity_turns').' m ON m.turn_id=t.id WHERE r.encounter_id=? AND r.round_number=?',
            [$encounter['id'],$encounter['round_number']])['rows'],null,'entity_id');
    }

    public function assertRosterPublicationSettled(string $sid): void
    {
        $this->assertNoPendingPublication($sid);
    }

    public function legacyPresencePolicy(array $encounter): array
    {
        $config=$this->configSnapshot($encounter['session_id'],$encounter['config_snapshot_id']);
        if (!$config || !hash_equals($config['content_hash'],hash('sha256',$config['payload_json']))) {
            throw new RuntimeException('ACS_SNAPSHOT_HASH_MISMATCH');
        }
        $pinned=json_decode($config['payload_json'],true,64,JSON_THROW_ON_ERROR)['config']??null;
        if ($pinned!==json_decode($encounter['config_json'],true,64,JSON_THROW_ON_ERROR)) {
            throw new RuntimeException('ACS_SNAPSHOT_INVALID');
        }
        AF_ACS_Spawn::presencePolicy($pinned['presence_policy']??[]);
        return $pinned['presence_policy'];
    }

    public function candidateSummary(string $sid,string $id): ?array
    {
        return $this->sql('SELECT id,name,kind,owner_uid FROM '.$this->table('entities')
            .' WHERE session_id=? AND id=?',[$sid,self::integer($id)])['rows'][0]??null;
    }
    public function candidatesForEncounter(string $sid,string $after,bool $recent=false): array
    {
        $cursor=self::integer($after,zero:true);
        $where=$recent ? ($cursor==='0'?'':' AND id<?') : ' AND id>?';
        $order=$recent?' DESC LIMIT 20':' ASC LIMIT 100';
        $params=$where!==''?[$sid,$cursor]:[$sid];
        return array_map(fn($row)=>$this->ids($row,['id','control_group_id']),
            $this->sql('SELECT id,name,kind,control_group_id'.($recent?',owner_uid':'').' FROM '.$this->table('entities').' WHERE session_id=?'.$where.' ORDER BY id'.$order,$params)['rows']);
    }
    public function events(string $sid,string $eid,string $after='0'): array
    {
        // Only confirmed operations, metadata only. Raw event_details/snapshots are not a viewer DTO.
        return array_map(fn($r)=>$this->ids($r,['id','event_sequence','actor_uid','created_at']),$this->sql('SELECT e.id,e.event_sequence,e.event_type,e.actor_uid,e.created_at FROM '.$this->table('events').' e JOIN '.$this->table('operations')." o ON o.operation_key=e.operation_key AND o.session_id=e.session_id AND o.encounter_id=e.encounter_id AND o.status='committed' WHERE e.session_id=? AND e.encounter_id=? AND e.id>? AND e.event_type NOT IN ('check.execute','check.sealed','check.published') ORDER BY e.id LIMIT 100",[$sid,$eid,self::integer($after,zero:true)])['rows']);
    }
    public function createEncounter(array $session,string $title,array $defaults): array
    {
        $this->commandWrite();$sid=$session['id'];
        $config=$defaults+['title'=>$title,AF_ACS_EpisodeRules::FIELD=>AF_ACS_EpisodeRules::initial()];
        $pin = AF_ACS_GameplayPolicy::pin($session, classicPets:true);
        unset($config[AF_ACS_GameplayPolicy::RUNTIME_FIELD]);
        $config = array_replace($config, array_intersect_key($pin, [AF_ACS_GameplayPolicy::FIELD=>true,AF_ACS_GameplayPolicy::RUNTIME_FIELD=>true]));
        $budget=AF_ACS_IndividualAP::fromConfiguration($config);
        if ($budget !== null) $config['character_ap_budget']=$budget;
        elseif (array_key_exists('character_ap_budget',$config)) throw new RuntimeException('ACS_AP_STATE_INVALID');
        $snapshot=$this->insertSnapshot($sid,['source_system'=>'acs','source_key'=>'encounter-defaults','contract_id'=>'ic-acs.encounter-config.v1','contract_version'=>'1'],['schema_version'=>1,'numeric_policy'=>'binary64-half_up-v1','engine_version'=>'acs-encounters-1','config'=>$config,
            'encounter_version'=>'1',AF_ACS_GameplayPolicy::FIELD=>$config[AF_ACS_GameplayPolicy::FIELD]]);
        $id=$this->sql('INSERT INTO '.$this->table('encounters').' (session_id,status,encounter_version,next_event_sequence,round_number,start_operation_id,visibility,config_snapshot_id,config_json,paused_from,created_at,completed_at) VALUES (?,?,?,?,0,NULL,?,?,?,NULL,?,NULL)',[$sid,'preparation',1,1,$defaults['visibility'],$snapshot,self::json($config),time()])['id'];
        $session['_command_result']=['encounter_id'=>$id,'encounter_version'=>'1','encounter_sequence'=>'1','snapshot_id'=>$snapshot];
        $this->sql('UPDATE '.$this->table('encounters').' SET next_event_sequence=next_event_sequence+1 WHERE id=?',[$id]);
        return $session;
    }
    public static function trimSideName(string $name): string
    {
        return preg_replace('/\A\s+|\s+\z/u','',$name)??$name;
    }

    private function changeSide(string $eid,string $op,array $request): array
    {
        // The command already holds the session and encounter locks.
        $sideId=$request['side_id'];
        $sides=$this->table('sides');
        $side=$this->sql('SELECT name,side_version,policy_json FROM '.$sides.' WHERE encounter_id=? AND id=? FOR UPDATE',[$eid,$sideId])['rows'][0]??null;
        if (!$side) throw new RuntimeException('ACS_SIDE_UNAVAILABLE');
        $result=['side_id'=>$sideId,'previous_name'=>$side['name']];

        if ($op==='side_accent') {
            $policy=json_decode($side['policy_json'],false,32);
            if (!$policy instanceof stdClass || ($policy->schema_version??null)!==1
                || (property_exists($policy,'presentation') && !$policy->presentation instanceof stdClass)) {
                throw new RuntimeException('ACS_SIDE_POLICY_INVALID');
            }
            $previous=AF_ACS_SideAccent::fromPolicy($side['policy_json']);
            $policy->presentation??=new stdClass;
            $policy->presentation->accent=$request['accent'];
            if ($this->sql('UPDATE '.$sides.' SET policy_json=?,side_version=side_version+1 WHERE encounter_id=? AND id=? AND side_version=?',
                [json_encode($policy,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION),$eid,$sideId,$request['side_version']])['affected']!==1) {
                throw new RuntimeException('ACS_VERSION_CONFLICT');
            }
            return $result+['previous_accent'=>$previous,'accent'=>$request['accent']];
        }

        if ($op==='side_rename') {
            $name=$request['name'];
            $key=mb_convert_case($name,MB_CASE_FOLD,'UTF-8');
            foreach ($this->allSides($eid) as $other) {
                if ($other['id']!==$sideId && mb_convert_case(self::trimSideName($other['name']),MB_CASE_FOLD,'UTF-8')===$key) {
                    throw new RuntimeException('ACS_SIDE_NAME_DUPLICATE');
                }
            }
            self::integer($side['side_version'],'18446744073709551614');
            $this->sql('UPDATE '.$sides.' SET name=?,side_version=side_version+1 WHERE encounter_id=? AND id=?',[$name,$eid,$sideId]);
            return $result+['name'=>$name];
        }

        if ($this->sql('SELECT id FROM '.$this->table('participants').' WHERE encounter_id=? AND side_id=? LIMIT 1 FOR UPDATE',[$eid,$sideId])['rows']) {
            throw new RuntimeException('ACS_SIDE_HAS_PARTICIPANTS');
        }
        $relations=$this->sql('DELETE FROM '.$this->table('side_relationships').' WHERE encounter_id=? AND (side_a=? OR side_b=?)',[$eid,$sideId,$sideId]);
        $this->sql('DELETE FROM '.$sides.' WHERE encounter_id=? AND id=?',[$eid,$sideId]);
        return $result+['deleted_relationships'=>$relations['affected']];
    }

    public function assertParticipantRemovalOpen(array $encounter): void
    {
        $sid=$encounter['session_id'];$eid=$encounter['id'];
        if ($encounter['status']!=='preparation' || $encounter['round_number']!=='0' || $encounter['start_operation_id']!==null
            || $this->sql('SELECT id FROM '.$this->table('rounds').' WHERE encounter_id=? LIMIT 1',[$eid])['rows']
            || $this->sql('SELECT operation_key FROM '.$this->table('operations')
                ." WHERE session_id=? AND encounter_id=? AND status='committed' AND kind IN ('encounter.round_start','encounter.ambush_start','encounter.start_intent') LIMIT 1",
                [$sid,$eid])['rows']) {
            throw new RuntimeException('ACS_ENCOUNTER_TRANSITION_BLOCKED');
        }
        $this->assertNoObligations($sid,$eid);
        if ($this->sql('SELECT id FROM '.$this->table('pre_round_commitments')
            .' WHERE session_id=? AND encounter_id=? AND applied_round_id IS NULL LIMIT 1',[$sid,$eid])['rows']
            || $this->sql('SELECT id FROM '.$this->table('prepared_actions')
                ." WHERE session_id=? AND encounter_id=? AND status='active' LIMIT 1",[$sid,$eid])['rows']) {
            throw new RuntimeException('ACS_ROUND_OBLIGATIONS_BLOCKED');
        }
    }

    private function removeParticipant(array $encounter,array $request): array
    {
        $this->assertParticipantRemovalOpen($encounter);
        $participants=$this->table('participants');
        $row=$this->sql('SELECT p.id,p.side_id,p.participant_version FROM '.$participants.' p JOIN '
            .$this->table('entities').' e ON e.id=p.entity_id AND e.session_id=?'
            .' WHERE p.encounter_id=? AND p.id=? AND p.entity_id=? FOR UPDATE',
            [$encounter['session_id'],$encounter['id'],$request['participant_id'],$request['entity_id']])['rows'][0]??null;
        if (!$row) throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');
        if ($this->sql('DELETE FROM '.$participants.' WHERE encounter_id=? AND id=? AND entity_id=? AND participant_version=?',
            [$encounter['id'],$request['participant_id'],$request['entity_id'],$request['participant_version']])['affected']!==1) {
            throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        return ['participant_id'=>(string)$row['id'],'entity_id'=>$request['entity_id'],
            'previous_side_id'=>$row['side_id']===null?null:(string)$row['side_id'],
            'previous_participant_version'=>(string)$row['participant_version']];
    }

    public function change(array $session,array $encounter,string $op,array $request): array
    {
        AF_ACS_GameplayPolicy::pin($session, $encounter, classicPets:true);
        $this->commandWrite();$id=$encounter['id'];$result=[];
        if($op==='side_create') {
            $policy=['schema_version'=>1];
            if (isset($request['accent'])) {
                $policy['presentation']=['accent'=>$request['accent']];
                $result['accent']=$request['accent'];
            }
            $result['side_id']=$this->sql('INSERT INTO '.$this->table('sides').' (encounter_id,name,side_version,policy_json) VALUES (?,?,1,?)',
                [$id,self::text($request['name'],191),self::json($policy)])['id'];
        } elseif (in_array($op,['side_rename','side_accent','side_delete'],true)) {
            $result=$this->changeSide($id,$op,$request);
        } elseif($op==='relation_set') {
            $a=$request['side_a'];$b=$request['side_b'];
            if(strlen($a)>strlen($b) || (strlen($a)===strlen($b) && strcmp($a,$b)>0))[$a,$b]=[$b,$a];
            $old=$this->sql('SELECT id,relation_version,relationship FROM '.$this->table('side_relationships').' WHERE encounter_id=? AND side_a=? AND side_b=? FOR UPDATE',[$id,$a,$b])['rows'][0]??null;
            if(isset($request['relation_version'])&&(string)($old['relation_version']??'0')!==$request['relation_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
            $result['previous_relationship']=$old['relationship']??null;$result['relationship']=$request['relationship'];$result['scope']=['session_id'=>$session['id'],'encounter_id'=>$id];$result['source']=['kind'=>'gm_decision','actor_uid'=>$request['actor_uid']];$result['previous_relation_version']=(string)($old['relation_version']??'0');
            if($old){self::integer($old['relation_version'],'18446744073709551614');$this->sql('UPDATE '.$this->table('side_relationships').' SET relationship=?,relation_version=relation_version+1 WHERE id=?',[$request['relationship'],$old['id']]);}
            else $this->sql('INSERT INTO '.$this->table('side_relationships').' (encounter_id,side_a,side_b,relationship,relation_version) VALUES (?,?,?,?,1)',[$id,$a,$b,$request['relationship']]);
            $result['relation_version']=(string)$this->sql('SELECT relation_version FROM '.$this->table('side_relationships').' WHERE encounter_id=? AND side_a=? AND side_b=?',[$id,$a,$b])['rows'][0]['relation_version'];
        } elseif($op==='participant_add') {
            $entity = $this->entity($session['id'], $request['entity_id']);
            if (str_starts_with($entity['spawn_key'] ?? '', 'pet-battle:')) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
            if($this->sql('SELECT id FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=?',[$id,$request['entity_id']])['rows'])throw new RuntimeException('ACS_PARTICIPANT_EXISTS');
            $result['participant_id']=$this->sql('INSERT INTO '.$this->table('participants').' (encounter_id,entity_id,side_id,participation,registered_sequence,participant_version,visibility_json) VALUES (?,?,?,?,?,1,?)',[$id,$request['entity_id'],$request['side_id'],'engaged',$encounter['next_event_sequence'],self::json(['schema_version'=>1,'scope'=>'gm'])])['id'];
        } elseif ($op==='participant_remove') {
            $result=$this->removeParticipant($encounter,$request);
        } elseif(in_array($op,['participant_side','side_change'],true)) {
            $row=$this->sql('SELECT participant_version,side_id,participation FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=? FOR UPDATE',[$id,$request['entity_id']])['rows'][0]??null;
            if(!$row)throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');if($op==='side_change'&&$row['participation']!=='engaged')throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');if($op==='side_change'&&(string)$row['participant_version']!==$request['participant_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');self::integer($row['participant_version'],'18446744073709551614');
            $result['previous_side_id']=$row['side_id']===null?null:(string)$row['side_id'];$result+=['entity_id'=>$request['entity_id'],'side_id'=>$request['side_id'],'previous_participant_version'=>(string)$row['participant_version'],'source'=>['kind'=>'gm_decision','actor_uid'=>$request['actor_uid']],'scope'=>['session_id'=>$session['id'],'encounter_id'=>$id],'event_identity'=>$request['event_identity']??null];
            $this->sql('UPDATE '.$this->table('participants').' SET side_id=?,participant_version=participant_version+1 WHERE encounter_id=? AND entity_id=?',[$request['side_id'],$id,$request['entity_id']]);
            $result['participant_version']=(string)$this->sql('SELECT participant_version FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=?',[$id,$request['entity_id']])['rows'][0]['participant_version'];
        } elseif(in_array($op,['partial_withdraw','rejoin_encounter'],true)) {
            $presence=$this->legacyPresencePolicy($encounter);
            $entity=$this->entity($session['id'],$request['entity_id']);$participant=$this->sql('SELECT * FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=? FOR UPDATE',[$id,$request['entity_id']])['rows'][0]??null;
            $rejoin=$op==='rejoin_encounter';
            if ($rejoin && str_starts_with($entity['spawn_key'] ?? '', 'pet-battle:')) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
            if(!$entity||!$participant||!in_array($entity['kind'],['character','pet','npc','monster','summon'],true)||$entity['life_state']!=='active'||$participant['participation']!==($rejoin?'withdrawn':'engaged'))throw new RuntimeException('ACS_PRESENCE_STATE_CONFLICT');
            if($entity['kind']==='summon'&&($this->summonProjection($session['id'],$id)[$entity['id']]['status']??null)!=='active')throw new RuntimeException('ACS_PRESENCE_STATE_CONFLICT');
            $this->assertNoObligations($session['id'],$id);
            if($this->sql('UPDATE '.$this->table('participants').' SET participation=?,participant_version=participant_version+1 WHERE id=? AND participant_version=?',[$rejoin?'engaged':'withdrawn',$participant['id'],$request['participant_version']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
            $result=['entity_id'=>$entity['id'],'participation'=>$rejoin?'engaged':'withdrawn','policy_snapshot_id'=>$encounter['config_snapshot_id'],'policy_source'=>$presence['source'],'policy_version'=>$presence['definition_version']];
        } elseif($op==='participant_visibility') {
            $row=$this->sql('SELECT participant_version,visibility_json FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=? FOR UPDATE',[$id,$request['entity_id']])['rows'][0]??null;
            if(!$row || (string)$row['participant_version']!==$request['participant_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
            $old=json_decode($row['visibility_json'],true,16,JSON_THROW_ON_ERROR);
            if($this->sql('UPDATE '.$this->table('participants').' SET visibility_json=?,participant_version=participant_version+1 WHERE encounter_id=? AND entity_id=? AND participant_version=?',[self::json(['schema_version'=>1,'scope'=>$request['visibility_scope']]),$id,$request['entity_id'],$request['participant_version']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
            $result=['entity_id'=>$request['entity_id'],'previous_visibility_scope'=>$old['scope']??null,'visibility_scope'=>$request['visibility_scope']];
        } elseif(in_array($op,['controller_assign','controller_set'],true)) {
            $rows=$this->controllers($session['id'],$request['entity_id']);
            $set=AF_ACS_AuthorizationService::assignment($rows);
            if($set['assignment_version']!==$request['_previous_assignment_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
            $enabled=true;foreach($rows as $row){$permission=json_decode($row['permissions_json'],true,16,JSON_THROW_ON_ERROR);$enabled=$enabled&&($permission['combat_operations_enabled']??false)===true;
                if($this->sql('UPDATE '.$this->table('controllers').' SET status=?,valid_until=? WHERE id=? AND assignment_version=? AND status=?',['superseded',time(),$row['id'],$set['assignment_version'],'active'])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
            }
            // Preserve the existing combat gate; assigning a controller cannot enable publication.
            $permission=['schema_version'=>1,'scope'=>'session_assignment','combat_operations_enabled'=>$enabled];
            foreach($request['uids']?:[null] as $uid)$this->sql('INSERT INTO '.$this->table('controllers').' (session_id,entity_id,controller_uid,mode,status,assignment_version,valid_from,valid_until,permissions_json) VALUES (?,?,?,?,?,CAST(? AS UNSIGNED)+1,?,NULL,?)',[$session['id'],$request['entity_id'],$uid,$request['mode'],'active',$set['assignment_version'],time(),self::json($permission)]);
            $result=['entity_id'=>$request['entity_id'],'previous_mode'=>$set['mode'],'previous_controller_uids'=>$set['uids'],'previous_assignment_version'=>$set['assignment_version'],'mode'=>$request['mode'],'controller_uids'=>$request['uids'],'assignment_version'=>$this->controllers($session['id'],$request['entity_id'])[0]['assignment_version']];
            if($op==='controller_assign')$result+=['previous_controller_uid'=>$set['uids'][0]??null,'controller_uid'=>$request['uids'][0]??null];
        }
        self::integer($encounter['encounter_version'],'18446744073709551614');self::integer($encounter['next_event_sequence'],'18446744073709551614');
        if($this->sql('UPDATE '.$this->table('encounters').' SET encounter_version=encounter_version+1,next_event_sequence=next_event_sequence+1 WHERE session_id=? AND id=? AND encounter_version=?',[$session['id'],$id,$encounter['encounter_version']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
        if ($op==='participant_add' && in_array($encounter['status'],['active','paused'],true)) $result['admission']='next_round';
        if(isset($request['_snapshot_id']))$result+=['entity_id'=>$request['entity_id'],'snapshot_id'=>$request['_snapshot_id'],'control_group_id'=>$request['_group_id']];
        $session['_command_result']=['encounter_id'=>$id,'encounter_version'=>$this->encounter($session['id'],$id)['encounter_version'],'encounter_sequence'=>$encounter['next_event_sequence']]+$result;
        return $session;
    }
    /** Snapshot input read under the existing session/encounter command lock. */
    public function rosterSources(string $sid,string $eid): array
    {
        $rows=$this->sql('SELECT p.id AS participant_id,p.entity_id,p.side_id,p.participant_version,e.name,e.kind,e.owner_uid,e.control_group_id,e.entity_version,e.template_snapshot_id,g.group_version,g.config_json AS group_config,s.life_state,s.state_version,s.layers_json,x.content_hash,c.controller_uid,c.assignment_version FROM '.$this->table('participants').' p JOIN '.$this->table('entities').' e ON e.id=p.entity_id AND e.session_id=? JOIN '.$this->table('control_groups').' g ON g.id=e.control_group_id AND g.session_id=e.session_id JOIN '.$this->table('entity_states').' s ON s.entity_id=e.id JOIN '.$this->table('snapshots').' x ON x.id=e.template_snapshot_id AND x.session_id=e.session_id JOIN '.$this->table('controllers')." c ON c.entity_id=e.id AND c.session_id=e.session_id AND c.id=(SELECT MIN(c1.id) FROM ".$this->table('controllers')." c1 WHERE c1.entity_id=e.id AND c1.session_id=e.session_id AND c1.status='active' AND (c1.valid_until IS NULL OR c1.valid_until>?)) WHERE p.encounter_id=? AND p.participation='engaged' ORDER BY e.control_group_id,e.id",[$sid,time(),$eid])['rows'];
        foreach($rows as &$row)foreach(['participant_id','entity_id','side_id','participant_version','owner_uid','control_group_id','entity_version','template_snapshot_id','group_version','state_version','controller_uid','assignment_version'] as $field)if($row[$field]!==null)$row[$field]=(string)$row[$field];unset($row);
        return $rows;
    }
    public function firstRound(string $eid): ?array
    {
        $row=$this->sql('SELECT * FROM '.$this->table('rounds').' WHERE encounter_id=? AND round_number=1',[$eid])['rows'][0]??null;
        return $row?$this->ids($row,['id','encounter_id','round_number','round_version','opened_at','closed_at']):null;
    }
    public function roundTurns(string $roundId,string $after='0'): array
    {
        return array_map(fn($r)=>$this->ids($r,['id','round_id','control_group_id','turn_version','ap_budget','ap_spent','seal_quota_spent','pre_round_ap_commitment']),$this->sql('SELECT * FROM '.$this->table('turns').' WHERE round_id=? AND id>? ORDER BY id LIMIT 100',[$roundId,self::integer($after,zero:true)])['rows']);
    }
    public function individualTurns(array $turnIds): array
    {
        if(!$turnIds)return [];
        if(count($turnIds)>100)throw new RuntimeException('ACS_QUERY_LIMIT');
        $placeholders=implode(',',array_fill(0,count($turnIds),'?'));
        return array_map(fn($r)=>$this->ids($r,['id','turn_id','entity_id','entity_turn_version','start_done','end_done','reaction_used']),$this->sql('SELECT * FROM '.$this->table('entity_turns').' WHERE turn_id IN ('.$placeholders.') ORDER BY turn_id,entity_id',$turnIds)['rows']);
    }
    public function openFirstRound(array $session,array $encounter,array $sources,string $actor,?string $startOperation=null): array
    {
        AF_ACS_GameplayPolicy::pin($session, $encounter, classicPets:true);
        $this->commandWrite();
        if(($startOperation===null?($encounter['status']!=='preparation'||$encounter['start_operation_id']!==null):($encounter['status']!=='ambush_ready'||$encounter['start_operation_id']!==$startOperation)) || $encounter['round_number']!=='0' || $this->firstRound($encounter['id']))throw new RuntimeException('ACS_FIRST_ROUND_EXISTS');
        $this->assertAmbushExecutionSupported($session['id'],$encounter['id']);
        $session=$this->openRoundProjection($session,$encounter,$sources,$actor,1,true);
        return $startOperation===null?$this->closeFirstRoundExhausted($session,$actor):$session;
    }
    private function openRoundProjection(array $session,array $encounter,array $sources,string $actor,int $number,bool $first,?int $openedAt=null): array
    {
        $this->commandWrite();
        $openedAt??=time();
        $groups=[];foreach($sources as $source)$groups[$source['control_group_id']][]=$source;
        if(!$groups)throw new RuntimeException('ACS_ROSTER_INVALID');
        $commitments=$first?$this->preRoundCommitments($session['id'],$encounter['id']):['rows'=>[],'totals'=>[]];
        foreach($commitments['rows'] as $c){$found=false;foreach($groups[$c['control_group_id']]??[] as $member)if($member['entity_id']===(string)$c['entity_id'])$found=true;if(!$found||$c['applied_round_id']!==null)throw new RuntimeException('ACS_PRE_ROUND_INTEGRITY');}
        $round=$this->sql('INSERT INTO '.$this->table('rounds').' (encounter_id,round_number,status,round_version,opened_at,closed_at) VALUES (?,?,?,1,?,NULL)',[$encounter['id'],$number,'open',$openedAt])['id'];
        $rosters=[];$entityCount=0;
        foreach($groups as $group=>$members) {
            $frozen=[];foreach($members as $member) {
                unset($member['group_config'],$member['layers_json']);$frozen[]=$member;++$entityCount;
            }
            $payload=['schema_version'=>1,'contract_id'=>'IC-ACS.round-roster.v1','clock_version'=>AF_ACS_Clock::VERSION,'numeric_policy'=>'binary64-half_up-v1',
                'round_id'=>$round,'round_number'=>$number,'control_group_id'=>(string)$group,'group_version'=>$members[0]['group_version'],
                'initial_ap'=>AF_ACS_IndividualAP::fromConfiguration(AF_ACS_GameplayPolicy::configuration($encounter))===null?3:0,'pre_round_ap_commitment'=>$commitments['totals'][(string)$group]??0,'waiting_policy'=>'next_round','members'=>$frozen];
            $payload['fingerprint']=hash('sha256',self::json($payload));$json=self::json($payload);$rosters[$group]=$json;
            $turn=$this->sql('INSERT INTO '.$this->table('turns').' (round_id,control_group_id,status,ap_budget,ap_spent,seal_quota_spent,pre_round_ap_commitment,turn_version,deadline_at,remaining_deadline_seconds,closed_by_submission,roster_json) VALUES (?,?,?,0,0,0,?,1,NULL,NULL,NULL,?)',[$round,(string)$group,'pending',$commitments['totals'][(string)$group]??0,$json])['id'];
            foreach($members as $member)$this->sql('INSERT INTO '.$this->table('entity_turns').' (turn_id,entity_id,start_done,end_done,reaction_used,entity_turn_version) VALUES (?,?,0,0,0,1)',[$turn,$member['entity_id']]);
        }
        self::integer($encounter['next_event_sequence'],'18446744073709551614');
        if($this->sql('UPDATE '.$this->table('encounters').' SET status=?,round_number=?,start_operation_id=?,encounter_version=encounter_version+1,next_event_sequence=next_event_sequence+1 WHERE session_id=? AND id=? AND encounter_version=? AND status=?', ['active',$number,$first?($encounter['start_operation_id']??'encounter:'.$encounter['id'].':first-round'):$encounter['start_operation_id'],$session['id'],$encounter['id'],$encounter['encounter_version'],$first?$encounter['status']:'active'])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
        foreach($commitments['rows'] as $commitment)if($this->sql('UPDATE '.$this->table('pre_round_commitments').' SET applied_round_id=? WHERE id=? AND applied_round_id IS NULL',[$round,$commitment['id']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
        $this->initializeRoundAP($session['id'],$encounter['id'],$round,$actor,$encounter['next_event_sequence']);
        $this->initializeDeadlines($round,$encounter,$openedAt);
        $session['_command_result']=['encounter_id'=>$encounter['id'],'encounter_version'=>$this->encounter($session['id'],$encounter['id'])['encounter_version'],
            'encounter_sequence'=>$encounter['next_event_sequence'],'round_id'=>$round,'round_number'=>(string)$number,'turn_count'=>(string)count($groups),'entity_turn_count'=>(string)$entityCount,
            'pre_round_ap_commitments'=>$commitments['totals'],'round_roster_hash'=>AF_ACS_Clock::rosterHash($rosters),'clock_version'=>AF_ACS_Clock::VERSION,'ap_refresh_boundary'=>AF_ACS_Clock::apRefresh($round)];
        return $session;
    }

}
