<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/EntityDeltaPersistence.php';

/** Private SQL-only implementation details of the single combat writer. No native hooks/callbacks. */
trait AF_ACS_CombatCommitPersistence
{
    use AF_ACS_EntityDeltaPersistence;
    private function facts(array $row, bool $lock = false): array
    {
        $sid=$row['session_id'];$eid=$row['encounter_id'];$draft=$row['draft_id'];
        $suffix=$lock?' FOR UPDATE':'';
        $one=fn($name,$column,$value)=>$this->sql('SELECT * FROM '.$this->table($name).' WHERE '.$column.'=?'.$suffix,[$value])['rows'];
        $f=['session'=>$one('sessions','id',$sid),'encounter'=>$one('encounters','id',$eid),'draft'=>$one('drafts','id',$draft)];
        $f['rounds']=$this->sql('SELECT * FROM '.$this->table('rounds').' WHERE encounter_id=? ORDER BY id'.$suffix,[$eid])['rows'];
        if ($f['encounter'] && AF_ACS_IndividualAP::fromConfiguration(AF_ACS_GameplayPolicy::configuration($f['encounter'][0]))!==null) {
            $f['session_energy']=$this->sql('SELECT * FROM '.$this->table('session_energy')
                .' WHERE session_id=? AND gameplay_policy=? ORDER BY owner_sheet_id'.$suffix,[$sid,AF_ACS_GameplayPolicy::R3])['rows'];
            $f['individual_ap']=$this->sql('SELECT a.* FROM '.$this->table('individual_ap')
                .' a JOIN '.$this->table('turns').' t ON t.round_id=a.round_id WHERE t.id=? ORDER BY a.entity_id'.$suffix,[$row['turn_id']])['rows'];
        }
        $f['turns']=$this->sql('SELECT t.* FROM '.$this->table('turns').' t JOIN '.$this->table('rounds').' r ON r.id=t.round_id WHERE r.encounter_id=? ORDER BY t.id'.$suffix,[$eid])['rows'];
        $f['individuals']=$this->sql('SELECT x.* FROM '.$this->table('entity_turns').' x JOIN '.$this->table('turns').' t ON t.id=x.turn_id JOIN '.$this->table('rounds').' r ON r.id=t.round_id WHERE r.encounter_id=? ORDER BY x.id'.$suffix,[$eid])['rows'];
        foreach (['entities','control_groups','controllers','session_roles','delegations'] as $name) {
            $f[$name]=$this->sql('SELECT * FROM '.$this->table($name).' WHERE session_id=? ORDER BY id'.$suffix,[$sid])['rows'];
        }
        foreach (['entity_states','resources','cooldowns'] as $name) {
            $order=$name==='entity_states'?'entity_id':'id';
            $f[$name]=$this->sql('SELECT x.* FROM '.$this->table($name).' x JOIN '.$this->table('entities').' e ON e.id=x.entity_id WHERE e.session_id=? ORDER BY x.'.$order.$suffix,[$sid])['rows'];
        }
        foreach (['participants','sides','side_relationships'] as $name) {
            $f[$name]=$this->sql('SELECT * FROM '.$this->table($name).' WHERE encounter_id=? ORDER BY id'.$suffix,[$eid])['rows'];
        }
        $f['equipment']=$this->sql('SELECT e.*,s.content_hash,SHA2(s.payload_json,256) AS actual_hash FROM '.$this->table('equipment').' e JOIN '.$this->table('snapshots').' s ON s.id=e.item_snapshot_id WHERE e.session_id=? ORDER BY e.id'.$suffix,[$sid])['rows'];
        $f['custody']=$this->sql('SELECT * FROM '.$this->table('custody').' WHERE session_id=? ORDER BY id'.$suffix,[$sid])['rows'];
        $f['inventory_operations']=$this->sql('SELECT operation_key,status,operation_version,payload_hash,SHA2(request_json,256) AS actual_hash,SHA2(result_json,256) AS result_hash FROM '.$this->table('operations')." WHERE external_system='advancedinventory' AND ((session_id=? AND status IN ('prepared','recovery_required')) OR ((status IN ('prepared','recovery_required') OR (kind='inventory.transfer' AND status='committed')) AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.payload.item_id')) IN (SELECT CAST(inventory_item_id AS CHAR) FROM ".$this->table('equipment')." WHERE session_id=? UNION SELECT CAST(inventory_item_id AS CHAR) FROM ".$this->table('custody')." WHERE session_id=? AND status='held'))) ORDER BY operation_key".$suffix,[$sid,$sid,$sid])['rows'];
        $f['effects']=$this->statusRows($sid,$lock);$f['reactions']=$this->reactionRows($sid,$eid,$lock);$f['barriers']=$this->barrierRows($sid,$eid,$lock);
        $f['awareness']=$this->sql('SELECT * FROM '.$this->table('awareness').' WHERE encounter_id=? ORDER BY id'.$suffix,[$eid])['rows'];
        $f['awareness_attempts']=$this->sql('SELECT operation_key,result_json FROM '.$this->table('operations').' WHERE session_id=? AND encounter_id=? AND kind=? ORDER BY operation_key'.$suffix,[$sid,$eid,'awareness.check'])['rows'];
        $f['objectives']=$this->sql('SELECT * FROM '.$this->table('objectives').' WHERE encounter_id=? ORDER BY id'.$suffix,[$eid])['rows'];
        $f['contributions']=$this->sql('SELECT c.* FROM '.$this->table('contributions').' c JOIN '.$this->table('objectives').' o ON o.id=c.objective_id WHERE o.encounter_id=? ORDER BY c.id'.$suffix,[$eid])['rows'];
        $f['objects']=$this->sql('SELECT o.* FROM '.$this->table('objects').' o JOIN '.$this->table('entities').' e ON e.id=o.entity_id WHERE e.session_id=? AND o.encounter_id=? ORDER BY o.entity_id'.$suffix,[$sid,$eid])['rows'];
        $f['barrier_targets']=$this->sql('SELECT t.* FROM '.$this->table('barrier_targets').' t JOIN '.$this->table('barrier_pools').' p ON p.id=t.pool_id JOIN '.$this->table('effects').' e ON e.id=p.effect_id WHERE e.session_id=? AND e.encounter_id=? ORDER BY t.pool_id,t.entity_id'.$suffix,[$sid,$eid])['rows'];
        $f['reaction_rolls']=$this->sql('SELECT * FROM '.$this->table('rolls')." WHERE session_id=? AND sealed_action_id IS NULL AND check_kind='reaction' ORDER BY id".$suffix,[$sid])['rows'];
        $f['reaction_snapshots']=$this->sql('SELECT s.id,s.content_hash,SHA2(s.payload_json,256) AS actual_hash FROM '.$this->table('snapshots').' s JOIN '.$this->table('reactions').' r ON r.definition_snapshot_id=s.id WHERE s.session_id=? AND r.encounter_id=? ORDER BY s.id'.$suffix,[$sid,$eid])['rows'];
        $f['seals']=$this->sql('SELECT * FROM '.$this->table('sealed_actions').' WHERE draft_id=? ORDER BY action_index'.$suffix,[$draft])['rows'];
        $f['rolls']=$this->sql('SELECT x.* FROM '.$this->table('rolls').' x JOIN '.$this->table('sealed_actions').' a ON a.id=x.sealed_action_id WHERE a.draft_id=? ORDER BY x.id'.$suffix,[$draft])['rows'];
        $rules=$f['encounter'] ? AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($f['encounter'][0])) : null;
        $episodeIds=array_column($rules['sources']??[],'snapshot_id');
        $episodeScope=$episodeIds ? ' OR id IN ('.implode(',',array_fill(0,count($episodeIds),'?')).')' : '';
        $f['snapshots']=$this->sql('SELECT id,content_hash,SHA2(payload_json,256) AS actual_hash FROM '.$this->table('snapshots').' WHERE session_id=? AND (id IN (SELECT template_snapshot_id FROM '.$this->table('entities').' WHERE session_id=?) OR id IN (SELECT definition_snapshot_id FROM '.$this->table('sealed_actions').' WHERE draft_id=?) OR id IN (SELECT definition_snapshot_id FROM '.$this->table('effects').' WHERE session_id=?) OR id IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json,?)) AS UNSIGNED) FROM '.$this->table('effects').' WHERE session_id=?)'.$episodeScope.') ORDER BY id'.$suffix,[$sid,$sid,$draft,$sid,'$.instance.transfer.producer_snapshot_id',$sid,...$episodeIds])['rows'];
        $f['boundaries']=$this->sql('SELECT operation_key,kind,status,payload_hash,result_json FROM '.$this->table('operations')." WHERE session_id=? AND (kind LIKE 'clock.%' OR kind='round.turn_closed' OR status<>'committed') ORDER BY operation_key".$suffix,[$sid])['rows'];
        $f['prepared']=$this->sql('SELECT * FROM '.$this->table('prepared_actions').' WHERE session_id=? AND encounter_id=? ORDER BY id'.$suffix,[$sid,$eid])['rows'];
        $f['prepared_executions']=$this->sql('SELECT x.* FROM '.$this->table('prepared_executions').' x JOIN '.$this->table('prepared_actions').' p ON p.id=x.prepared_action_id WHERE p.session_id=? AND p.encounter_id=? ORDER BY x.id'.$suffix,[$sid,$eid])['rows'];
        $f['cover']=$this->coverDependencies($sid,$eid,$this->coverKeys,$lock);
        $f['spatial']=$this->spatialDependencies($sid,$eid,$this->spatialKeys,$lock);
        return $f;
    }

    private static function factsHash(array $facts): string
    {
        // SQL rows have stable column/order/type; no JSON size limit or lossy large-ID conversion.
        $saved=ini_get('serialize_precision');ini_set('serialize_precision','-1');
        try { return hash('sha256',serialize($facts)); }
        finally { ini_set('serialize_precision',(string)$saved); }
    }

    private static function indexed(array $rows, string $key = 'id'): array
    {
        $out=[];foreach ($rows as $row) { $out[(string)$row[$key]]=$row; }return $out;
    }

    private function authorizeFacts(array $row, array $f, array $actions, bool $lockOwners=false): array
    {
        // A group withdrawal needs a current ordinary grant for each selected body, including
        // expiration rechecks after owner participation; group ownership is not an implicit grant.
        $authorizedActions=$actions;foreach($actions as $a)if($a['ability_key']==='participation:group_withdrawal')foreach($a['targets'] as $id)if($id!==$a['actor_id'])$authorizedActions[]=array_replace($a,['actor_id'=>$id]);$actions=$authorizedActions;
        // No polymorphic access callbacks under the transaction: authenticated request identity only.
        $uid=(string)(int)($GLOBALS['mybb']->user['uid']??0);$now=time();
        if (isset($GLOBALS['mybb']->usergroup['canview']) && !$GLOBALS['mybb']->usergroup['canview']) { throw new RuntimeException('ACS_COMBAT_PERMISSION_DENIED'); }
        $session=$f['session'][0]??null;$enc=$f['encounter'][0]??null;
        $turn=self::indexed($f['turns'])[$row['turn_id']]??null;
        $round=$turn?(self::indexed($f['rounds'])[(string)$turn['round_id']]??null):null;
        if ($uid!==$row['author_uid'] || !$session || $session['status']!=='active' || (string)$session['tid']!==$row['tid']
            || !$enc || $enc['status']!=='active' || !$turn || $turn['status']!=='pending' || !$round || $round['status']!=='open'
            || (string)$round['round_number']!==(string)$enc['round_number'] || $row['active_turn_id']!==$row['turn_id']) {
            throw new RuntimeException('ACS_COMBAT_SCOPE_CONFLICT');
        }
        $roles=array_filter($f['session_roles'],static fn($r)=>(string)$r['uid']===$uid && ($r['expires_at']===null || (int)$r['expires_at']>$now));
        if (!array_intersect(array_column($roles,'role'),['owner','gm','assistant_gm','player'])) { throw new RuntimeException('ACS_COMBAT_PERMISSION_DENIED'); }
        if (in_array('participation:finish',array_column($actions,'ability_key'),true)
            && !AF_ACS_AuthorizationService::sessionGm($session,array_values($roles),$uid)
            && !$this->access->administrator()) throw new RuntimeException('ACS_PARTICIPATION_FINISH_DENIED');
        $visibleEntities=[];foreach($f['participants'] as $participant)if($participant['participation']==='engaged')$visibleEntities[(string)$participant['entity_id']]=json_decode($participant['visibility_json'],true)['scope']??null;
        $controlEffects=[];foreach($f['effects'] as $effect){$instance=json_decode($effect['payload_json'],true,64,JSON_THROW_ON_ERROR)['instance']??null;if($instance&&$instance['encounter_id']===$row['encounter_id'])$controlEffects[]=$instance;}
        $entities=self::indexed($f['entities']);
        if (AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($enc)) !== null) {
            $actors=array_unique(array_column($actions,'actor_id'));
            sort($actors,SORT_STRING);
            foreach ($actors as $id) $this->assertEpisodeCharacterOwner($entities[$id]??throw new RuntimeException('ACS_ENTITY_UNAVAILABLE'), $lockOwners);
        }
        $states=self::indexed($f['entity_states'],'entity_id');$grants=[];$roster=json_decode($turn['roster_json'],true,32,JSON_THROW_ON_ERROR);
        $fp=$roster['fingerprint']??'';unset($roster['fingerprint']);
        if (!hash_equals($fp,hash('sha256',self::json($roster)))) { throw new RuntimeException('ACS_ROSTER_INVALID'); }
        $members=array_column($roster['members']??[],'entity_id');
        $individuals=array_values(array_filter($f['individuals'],static fn($r)=>(string)$r['turn_id']===$row['turn_id']));
        if (!$members || count($individuals)!==count($members)
            || array_diff(array_map('strval',array_column($individuals,'entity_id')),$members)) { throw new RuntimeException('ACS_ROSTER_INVALID'); }
        foreach ($members as $id) {
            $e=$entities[$id]??null;
            $controllers=array_filter($f['controllers'],static fn($c)=>(string)$c['entity_id']===$id && $c['status']==='active'
                && ($c['valid_until']===null || (int)$c['valid_until']>$now));
            $c=$e?AF_ACS_AuthorizationService::controller($e,array_values($controllers),$session,array_values($roles),$uid,$f['delegations'],'ordinary',['entities'=>$entities,'controllers'=>$f['controllers'],'control_effects'=>$controlEffects,'visible_entities'=>$visibleEntities,'encounter_id'=>$row['encounter_id']]):null;
            if (!$e || (string)$e['control_group_id']!==(string)$turn['control_group_id']) {
                throw new RuntimeException('ACS_COMBAT_CONTROL_DENIED');
            }
            if (json_decode($states[$id]['layers_json'],true)!==['schema_version'=>1,'layers'=>[]]) { throw new RuntimeException('ACS_COMBAT_EFFECT_WRITER_UNSUPPORTED'); }
            $grants[$id]=$c?json_decode($c['permissions_json'],true,16,JSON_THROW_ON_ERROR):[];
        }
        foreach ($actions as $a) { if (!in_array($a['actor_id'],$members,true)
            || ($grants[$a['actor_id']]['schema_version']??null)!==1 || ($grants[$a['actor_id']]['combat_operations_enabled']??false)!==true) { throw new RuntimeException('ACS_COMBAT_CONTROL_DENIED'); } }
        foreach($actions as $action){$id=$action['actor_id'];$category=str_starts_with($action['ability_key'],'item:')?(str_starts_with($action['ability_key'],'item:consume:')?'item_consume':'equipment_change'):'ordinary';
            $controllers=array_values(array_filter($f['controllers'],static fn($c)=>(string)$c['entity_id']===$id && $c['status']==='active' && ($c['valid_until']===null || (int)$c['valid_until']>time())));
            $actionGrant=AF_ACS_AuthorizationService::controller($entities[$id],$controllers,$session,array_values($roles),$uid,$f['delegations'],$category,['entities'=>$entities,'controllers'=>$f['controllers'],'control_effects'=>$controlEffects,'visible_entities'=>$visibleEntities,'encounter_id'=>$row['encounter_id']]);if(!$actionGrant)throw new RuntimeException('ACS_COMBAT_CONTROL_DENIED');AF_ACS_Control::action($actionGrant,$action['ability_key']);
        }
        foreach ($f['snapshots'] as $s) { if (!hash_equals($s['content_hash'],$s['actual_hash'])) { throw new RuntimeException('ACS_SNAPSHOT_HASH_MISMATCH'); } }
        return $turn;
    }

    private function operation(array $row, string $key, string $kind, array $request, array $result): void
    {
        $request=['schema_version'=>1,'actor_uid'=>$row['author_uid']]+$request;
        $result=['schema_version'=>1,'session_id'=>$row['session_id'],'boundary_key'=>$key]+$result;
        $json=self::json($request);
        $this->sql('INSERT INTO '.$this->table('operations').' (operation_key,session_id,encounter_id,kind,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,?,?,?,?,?,1,?,?,?)',
            [$key,$row['session_id'],$row['encounter_id'],$kind,hash('sha256',$json),'committed',$json,self::json($result),time()]);
    }

    private function projectReactions(array $facts,AF_ACS_ResolverResult $result):array
    {
        $versions=[];$individuals=self::indexed($facts['individuals']);$rows=self::indexed($facts['reactions']);
        foreach($result->serverPlan()['reaction_updates']??[] as $id=>$update){$row=$rows[$id]??null;
            if(!$row||(int)$row['reaction_version']!==$update['before_version'])throw new RuntimeException('ACS_VERSION_CONFLICT');
            $config=json_decode($row['config_json'],true,64,JSON_THROW_ON_ERROR);$config['last_execution']=$update['execution'];
            if($this->sql('UPDATE '.$this->table('reactions').' SET config_json=?,reaction_version=? WHERE id=? AND reaction_version=? AND status=?',[self::json($config),$update['after_version'],(string)$id,$row['reaction_version'],'active'])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        foreach($result->serverPlan()['reaction_limits']??[] as $entity=>$slot){$old=$individuals[$slot['id']]??null;
            if(!$old||(string)$old['entity_id']!==(string)$entity||(int)$old['entity_turn_version']!==$slot['version'])throw new RuntimeException('ACS_REACTION_LIMIT_CONFLICT');
            if((int)$old['reaction_used']===$slot['used'])continue;
            if((int)$old['reaction_used']!==0||$slot['used']!==1)throw new RuntimeException('ACS_REACTION_LIMIT_CONFLICT');self::integer((string)$old['entity_turn_version'],'18446744073709551614');
            if($this->sql('UPDATE '.$this->table('entity_turns').' SET reaction_used=1,entity_turn_version=entity_turn_version+1 WHERE id=? AND entity_turn_version=? AND reaction_used=0',[$slot['id'],$old['entity_turn_version']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');$versions[$slot['id']]=(string)((int)$old['entity_turn_version']+1);
        }return $versions;
    }
    /** Retire competing NPC/delegated-group plans in the same terminal transaction; retain prose, payloads and quota.
     * Item reservations need their owner protocol, so such competing plans remain a hard barrier.
     */
    private function retireCompetingPlans(array $row,array $facts,array $turn): array
    {
        $entities=self::indexed($facts['entities']);$roster=json_decode($turn['roster_json'],true,32,JSON_THROW_ON_ERROR);
        foreach($roster['members'] as $member){$e=$entities[$member['entity_id']]??null;
            if(!$e)return [];
            if($e['owner_uid']!==null && !array_filter($facts['delegations'],static fn($g)=>(string)$g['owner_uid']===(string)$e['owner_uid']))return [];
        }
        $drafts=$this->sql('SELECT id,draft_version FROM '.$this->table('drafts')." WHERE encounter_id=? AND turn_id=? AND id<>? AND pid IS NULL AND status IN ('draft','sealed') ORDER BY id FOR UPDATE",[$row['encounter_id'],$row['turn_id'],$row['draft_id']])['rows'];
        $retired=[];
        foreach($drafts as $draft){
            $seals=$this->sql('SELECT id,payload_json FROM '.$this->table('sealed_actions')." WHERE draft_id=? AND status='sealed' ORDER BY id FOR UPDATE",[$draft['id']])['rows'];
            foreach($seals as $seal){$p=json_decode($seal['payload_json'],true,64,JSON_THROW_ON_ERROR);
                if(str_starts_with($p['action']['ability_key']??'','item:'))throw new RuntimeException('ACS_COMBAT_PARALLEL_ITEM_PLAN_BLOCKED');
            }
            self::integer((string)$draft['draft_version'],'18446744073709551614');
            if($this->sql('UPDATE '.$this->table('drafts')." SET status='cancelled',confirmation_hash=NULL,draft_version=draft_version+1,updated_at=? WHERE id=? AND draft_version=? AND pid IS NULL",[time(),$draft['id'],$draft['draft_version']])['affected']!==1)throw new RuntimeException('ACS_VERSION_CONFLICT');
            $this->sql('UPDATE '.$this->table('sealed_actions')." SET status='cancelled' WHERE draft_id=? AND status='sealed'",[$draft['id']]);
            $retired[]=(string)$draft['id'];
        }
        return $retired;
    }
    private function project(array $row, array $f, array $turn, AF_ACS_ResolverResult $result,array $frozen): array
    {
        $before=$result->serverInitial();$after=$result->serverState();$changes=$this->projectEntityDeltas($f,$result);
        $group=(string)$turn['control_group_id'];$ap=$before['groups'][$group]['ap']['current']-$after['groups'][$group]['ap']['current'];
        if ($ap<0 || $ap>AF_ACS_Clock::availableAP((int)$turn['ap_budget'],(int)$turn['ap_spent'],(int)$turn['pre_round_ap_commitment'])) { throw new RuntimeException('ACS_AP_STATE_INVALID'); }
        foreach ($after['groups'] as $id=>$state) { if ((string)$id!==$group && $state!==$before['groups'][$id]) { throw new RuntimeException('ACS_COMBAT_GROUP_WRITER_UNSUPPORTED'); } }
        foreach ($after['session_energy'] ?? [] as $entity=>$pool) {
            if ($pool === ($before['session_energy'][$entity] ?? null)) continue;
            $owner = self::indexed($f['entities'])[$entity] ?? throw new RuntimeException('ACS_ENERGY_UNAVAILABLE');
            if ($owner['kind'] !== 'character' || (string)$owner['sheet_id'] !== $pool['sheet_id']) throw new RuntimeException('ACS_ENERGY_UNAVAILABLE');
            $this->assertEpisodeCharacterOwner($owner,true);
        }
        $energy=$this->persistEnergyChanges($row['session_id'],$before['session_energy']??[],$after['session_energy']??[]);
        $participation=$this->persistParticipation($before['participants']??[],$after['participants']??[],$row['encounter_id']);
        $reactionVersions=$this->projectReactions($f,$result);
        $individualSpent=[];
        $boundaries=self::indexed($f['boundaries'],'operation_key');$closed=[];
        foreach ($f['individuals'] as $individual) {
            if(isset($reactionVersions[(string)$individual['id']]))$individual['entity_turn_version']=$reactionVersions[(string)$individual['id']];
            if ((string)$individual['turn_id']!==$row['turn_id']) { continue; }
            $entity=(string)$individual['entity_id'];
            if (isset($before['individual_ap'][$entity]) && $before['individual_ap'][$entity]!==($after['individual_ap'][$entity]??null)) {
                $individualSpent[$entity]=$this->spendIndividualAP((string)$turn['round_id'],$entity,$before['individual_ap'][$entity],$after['individual_ap'][$entity]);
            }
            $id=(string)$individual['id'];$start=AF_ACS_Clock::entityStart($id);$end=AF_ACS_Clock::entityEnd($id);
            if ((string)$individual['end_done']!=='0' || isset($boundaries[$end])) { throw new RuntimeException('ACS_CLOCK_BOUNDARY_STATE'); }
            $startMissing=(string)$individual['start_done']==='0';
            if ($startMissing) {
                $instances=[];foreach($f['effects'] as $effect){$payload=json_decode($effect['payload_json'],true,64,JSON_THROW_ON_ERROR);if(($payload['kind']??null)==='barrier')continue;$instances[]=$payload['instance'];}
                if(AF_ACS_Clock::hasObjectStartWork($before['objects']??[],(string)$individual['entity_id']))throw new RuntimeException('ACS_STATUS_START_REQUIRED');
                if(AF_ACS_Clock::hasSummonStartWork($before['summons']??[],(string)$individual['entity_id']))throw new RuntimeException('ACS_STATUS_START_REQUIRED');
                if(AF_ACS_Clock::hasStartWork($instances,(string)$individual['entity_id'],$row['session_id'],$row['encounter_id']))throw new RuntimeException('ACS_STATUS_START_REQUIRED');
                foreach ($f['cooldowns'] as $cd) { if ((string)$cd['entity_id']===(string)$individual['entity_id']) { throw new RuntimeException('ACS_CLOCK_DEPENDENCY_BLOCKED'); } }
                if (isset($boundaries[$start])) { throw new RuntimeException('ACS_CLOCK_BOUNDARY_STATE'); }
                $this->operation($row,$start,'clock.entity_start',['entity_turn_id'=>$id],['entity_turn_id'=>$id,'cooldowns'=>[]]);
            } elseif (($boundaries[$start]['status']??null)!=='committed') { throw new RuntimeException('ACS_CLOCK_BOUNDARY_STATE'); }
            self::integer((string)$individual['entity_turn_version'],'18446744073709551613');
            if ($this->sql('UPDATE '.$this->table('entity_turns').' SET start_done=1,end_done=1,entity_turn_version=entity_turn_version+? WHERE id=? AND entity_turn_version=?',
                [$startMissing?2:1,$id,$individual['entity_turn_version']])['affected']!==1) { throw new RuntimeException('ACS_VERSION_CONFLICT'); }
            $endTrace=$result->serverPlan()['entity_end_boundaries'][$end]??null;
            $this->operation($row,$end,'clock.entity_end',['entity_turn_id'=>$id],['entity_turn_id'=>$id]+($endTrace?['statuses'=>$endTrace]:[]));$closed[]=$id;
        }
        if (!$closed) { throw new RuntimeException('ACS_ROSTER_INVALID'); }
        foreach ($after['individual_ap']??[] as $entity=>$account) {
            if ($account!==($before['individual_ap'][$entity]??null) && !isset($individualSpent[$entity])) {
                throw new RuntimeException('ACS_AP_STATE_INVALID');
            }
        }
        self::integer((string)$turn['turn_version'],'18446744073709551614');
        if ($this->sql('UPDATE '.$this->table('turns')." SET ap_spent=ap_spent+?,status='resolved',closed_by_submission=?,deadline_at=NULL,remaining_deadline_seconds=NULL,turn_version=turn_version+1 WHERE id=? AND turn_version=? AND status='pending'",
            [$ap,$row['submission_id'],$row['turn_id'],$turn['turn_version']])['affected']!==1) { throw new RuntimeException('ACS_VERSION_CONFLICT'); }
        $this->operation($row,'turn:'.$row['turn_id'].':closed','round.turn_closed',['turn_id'=>$row['turn_id']],['turn_id'=>$row['turn_id'],'status'=>'resolved','submission_id'=>$row['submission_id']]);
        $snapshotIds=[];foreach($frozen['seals'] as $i=>$seal)$snapshotIds[$i]=$seal['payload']['definition_snapshot_id'];
        $statuses=$this->persistStatusInstances($row['session_id'],$before['status_instances']??[],$after['status_instances']??[],$snapshotIds);
        $barriers=$this->persistBarriers($row['session_id'],$row['encounter_id'],$before['barriers'],$after['barriers'],$result->serverPlan()['reaction_updates']??[]);
        $summons=$this->persistSummons($row['session_id'],$row['encounter_id'],$before['summons']??[],$after['summons']??[],$row['author_uid']);
        $retired=$this->retireCompetingPlans($row,$f,$turn);
        $retirementKey=self::indexed($f['control_groups'])[$group]['owner_uid']===null?'superseded_npc_drafts':'superseded_delegated_drafts';
        $spatial=$this->persistSpatial($row['session_id'],$row['encounter_id'],$before['spatial']??AF_ACS_Spatial::empty(),$after['spatial']??AF_ACS_Spatial::empty());
        $cover=$this->persistCover($row['session_id'],$row['encounter_id'],$before,$after);
        $objects=$this->persistObjects($row['session_id'],$row['encounter_id'],$before['objects']??[],$after['objects']??[]);
        $awareness=$this->persistAwareness($row['session_id'],$row['encounter_id'],$before['awareness']??[],$after['awareness']??[],$before['awareness_attempts']??[],$after['awareness_attempts']??[]);
        return ['participation'=>$participation,'cover'=>$cover,'spatial'=>$spatial,'awareness'=>$awareness,'objects'=>$objects,'summons'=>$summons,'entities'=>$changes,'ap_spent'=>$ap,'entity_turns_closed'=>$closed,'statuses'=>$statuses,'barriers'=>$barriers]+(isset($before['individual_ap'])?['individual_ap_spent'=>$individualSpent]:[])+(isset($before['session_energy'])?['session_energy_changes'=>$energy]:[])+($retired?[$retirementKey=>$retired]:[]);
    }
}
