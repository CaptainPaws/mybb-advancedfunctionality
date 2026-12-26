<?php
if(!defined('IN_MYBB')){die('No direct access');}
require_once __DIR__.'/../Domain/PreparedAction.php';

/** Immutable seal payloads/rolls; only cancellation status and draft projections are mutable. */
trait AF_ACS_SealPersistence
{
    /** Use the existing Draft, Snapshot, Seal and roll tables for a noncombat publication intent. */
    public function persistNoncombatSeal(array $session,array $encounter,string $prose,AF_ACS_Intent $intent,
        AF_ACS_ActionDefinition $action,string $operation,array $check,?array $sample): array
    {
        $this->commandWrite();
        $sid=$session['id'];$eid=$encounter['id'];$context=$intent->context;
        $tape=['rng_version'=>'uniform53-v1','check'=>$sample];
        $definition=['schema_version'=>1,'definition'=>$action->data,'reference'=>$action->reference->record(),'gameplay_pin'=>$context->gameplayPin];
        $snapshot=$this->insertSnapshot($sid,['source_system'=>'acs','source_key'=>$action->reference->key,
            'contract_id'=>'ic-acs.noncombat-sealed-definition.v1','contract_version'=>'1'],$definition);
        $choice=['actor_id'=>$context->entityId,'ability_key'=>$action->reference->key,'targets'=>$intent->targets];
        $mechanics=self::json(['schema_version'=>1,'mode'=>'noncombat','actions'=>[$choice]]);
        $dependencies=self::json(['schema_version'=>1,'gameplay_pin'=>$context->gameplayPin,'state_revision'=>$context->stateRevision]);
        $payload=['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,
            'rng_version'=>'uniform53-v1','tape_hash'=>hash('sha256',self::json(['schema_version'=>1,'tape'=>$tape])),
            'history_index'=>0,'ap_cost'=>0,'action'=>$choice,'pin'=>$action->reference->record(),'gameplay_pin'=>$context->gameplayPin,
            'definition_snapshot_id'=>$snapshot,'intent'=>$intent->record($operation),'noncombat_check'=>$check];
        $encoded=self::json($payload);
        $hash=hash('sha256',$encoded);
        $confirmation=hash('sha256',self::json(['schema_version'=>1,'seal_hash'=>$hash,'prose'=>$prose]));
        $draft=$this->sql('INSERT INTO '.$this->table('drafts')
            .' (encounter_id,turn_id,author_uid,status,draft_version,mechanics_json,prose,dependency_json,confirmation_hash,pid,updated_at) VALUES (?,0,?,?,1,?,?,?,?,NULL,?)',
            [$eid,$context->uid,'noncombat_sealed',$mechanics,$prose,$dependencies,$confirmation,time()])['id'];
        $seal=$this->sql('INSERT INTO '.$this->table('sealed_actions')
            .' (draft_id,action_index,actor_entity_id,definition_snapshot_id,seal_operation_key,ap_cost,zero_ap_limit_key,status,sealed_hash,payload_json,created_at) VALUES (?,0,?,?,?,0,NULL,?,?,?,?)',
            [$draft,$context->entityId,$snapshot,$operation,'sealed',$hash,$encoded,time()])['id'];
        if ($sample!==null) {
            $this->sql('INSERT INTO '.$this->table('rolls')
                .' (session_id,sealed_action_id,causal_key,check_kind,roll_index,rng_version,value_json,created_at) VALUES (?,?,?,?,0,?,?,?)',
                [$sid,$seal,'sealed-action:'.$seal,'check','uniform53-v1',self::json(['schema_version'=>1]+$sample),time()]);
        }
        $session['_command_result']=['encounter_id'=>$eid,'draft_id'=>$draft,'draft_version'=>'1','confirmation_hash'=>$confirmation,'status'=>'sealed'];
        return $session;
    }

    public function sealRows(string $draft,bool $active=false):array
    {
        return $this->sql('SELECT * FROM '.$this->table('sealed_actions').' WHERE draft_id=?'.($active?" AND status='sealed'":'').' ORDER BY action_index',[$draft])['rows'];
    }
    public function sealTape(string $id):array
    {
        $seal=$this->sql('SELECT payload_json FROM '.$this->table('sealed_actions').' WHERE id=?',[$id])['rows'][0]??null;
        if($seal&&(($stored=json_decode($seal['payload_json'],true,64,JSON_THROW_ON_ERROR))['deferred']??$stored['no_random']??false)===true)return AF_ACS_PreparedAction::TAPE;
        $rows=$this->sql('SELECT causal_key,check_kind,roll_index,rng_version,value_json FROM '.$this->table('rolls').' WHERE sealed_action_id=? ORDER BY id',[$id])['rows'];return $this->decodeSealChecks($rows,$id);
    }
    private function decodeSealChecks(array $rows,string $id,bool $target=false):array
    {
        if(!$target&&array_filter($rows,static fn($r)=>$r['causal_key']!=='sealed-action:'.$id)){
            $groups=[];foreach($rows as $r){if(!preg_match('/\Asealed-action:'.preg_quote($id,'/').':target:([1-9][0-9]{0,19})\z/D',$r['causal_key'],$m))throw new RuntimeException('ACS_SEAL_TAPE_INVALID');$groups[$m[1]][]=$r;}
            $tapes=[];foreach($groups as $entity=>$checks)$tapes[$entity]=$this->decodeSealChecks($checks,$id,true);return ['rng_version'=>'uniform53-v1','targets'=>$tapes];
        }
        $t=['rng_version'=>'uniform53-v1'];$statuses=[];
        foreach($rows as $r){
            if(!in_array($r['check_kind'],['hit','crit','status'],true)||$r['rng_version']!==$t['rng_version'])throw new RuntimeException('ACS_SEAL_TAPE_INVALID');
            $v=json_decode($r['value_json'],true,8,JSON_THROW_ON_ERROR);if(($v['schema_version']??null)!==1)throw new RuntimeException('ACS_SEAL_TAPE_INVALID');
            $sample=['sample_n'=>$v['sample_n']??null,'u'=>$v['u']??null];
            require_once __DIR__.'/../Domain/Effects.php';
            try{AF_ACS_Effects::statusSample($sample);}catch(AF_ACS_FormulaError|DomainException $error){throw new RuntimeException('ACS_SEAL_TAPE_INVALID');}
            $index=(int)self::integer((string)$r['roll_index'],'2147483647',true);
            if($r['check_kind']==='status'){
                if(isset($statuses[$index]))throw new RuntimeException('ACS_SEAL_TAPE_INVALID');$statuses[$index]=$sample;
            }else{
                if($index!==0||isset($t[$r['check_kind']]))throw new RuntimeException('ACS_SEAL_TAPE_INVALID');$t[$r['check_kind']]=$sample;
            }
        }
        if(!isset($t['hit'],$t['crit']))throw new RuntimeException('ACS_SEAL_TAPE_INVALID');
        $tape=['rng_version'=>$t['rng_version'],'hit'=>$t['hit'],'crit'=>$t['crit']];
        if($statuses){ksort($statuses,SORT_NUMERIC);$tape['status']=$statuses;}return $tape;
    }

    public function sealPayload(array $row):array
    {
        require_once __DIR__.'/../Domain/Resolver.php';
        if(!hash_equals($row['sealed_hash'],hash('sha256',$row['payload_json'])))throw new RuntimeException('ACS_SEAL_HASH_INVALID');
        $p=json_decode($row['payload_json'],true,64,JSON_THROW_ON_ERROR);
        if(($p['schema_version']??null)!==1||($p['engine_version']??null)!==AF_ACS_Resolver::VERSION||($p['numeric_policy']??null)!==AF_ACS_Numeric::POLICY||($p['rng_version']??null)!=='uniform53-v1')throw new RuntimeException('ACS_SEAL_VERSION_UNSUPPORTED');
        if((string)$row['actor_entity_id']!==($p['action']['actor_id']??null)||(int)$row['ap_cost']!==($p['ap_cost']??null)||(int)$row['action_index']!==($p['history_index']??null))throw new RuntimeException('ACS_SEAL_HASH_INVALID');return $p;
    }
    public function retainedSealDefinition(string $sid,array $seal):array
    {
        $s=$this->sql('SELECT payload_json,content_hash FROM '.$this->table('snapshots').' WHERE session_id=? AND id=?',[$sid,$seal['definition_snapshot_id']])['rows'][0]??null;
        if(!$s||!hash_equals($s['content_hash'],hash('sha256',$s['payload_json'])))throw new RuntimeException('ACS_SEAL_PIN_CHANGED');return json_decode($s['payload_json'],true,64,JSON_THROW_ON_ERROR)['definition'];
    }
    public function verifySealDefinition(string $sid,array $row,array $payload):void
    {
        $s=$this->sql('SELECT payload_json,content_hash FROM '.$this->table('snapshots').' WHERE session_id=? AND id=?',[$sid,$row['definition_snapshot_id']])['rows'][0]??null;
        if(!$s||!hash_equals($s['content_hash'],hash('sha256',$s['payload_json']))||(string)$row['definition_snapshot_id']!==$payload['definition_snapshot_id'])throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
        $snapshot = json_decode($s['payload_json'], true, 64, JSON_THROW_ON_ERROR);
        if (($snapshot['gameplay_pin'] ?? null) !== ($payload['gameplay_pin'] ?? null)) {
            throw new RuntimeException('ACS_GAMEPLAY_POLICY_CONFLICT');
        }
        $policy = AF_ACS_GameplayPolicy::executable($payload['gameplay_pin'] ?? []);
        if (isset($payload['intent'])) {
            $intent = $payload['intent'];
            AF_ACS_GameplayPolicy::assertPinned($intent['gameplay_pin'] ?? [], $policy, rulesRevision:$payload['gameplay_pin']['rules_revision'] ?? null);
            if (($intent['schema_version'] ?? null) !== 1 || $intent['session_id'] !== $sid
                || $intent['attempt_key'] !== $row['seal_operation_key']
                || $intent['entity_id'] !== $payload['action']['actor_id']
                || ($intent['definition']['key'] ?? null) !== $payload['pin']['key']
                || ($intent['definition']['version'] ?? null) !== (string)$payload['pin']['version']
                || ($intent['definition']['fingerprint'] ?? null) !== $payload['pin']['fingerprint']
                || ($payload['cost_plan']['state'] ?? null) !== 'virtual') {
                throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
            }
        }
        $d=$snapshot['definition']??[];
        if(($d['definition_version']['fingerprint']??null)!==$payload['pin']['fingerprint']||($d['definition_version']['declared_version']??null)!==$payload['pin']['version'])throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
    }
    public function turnSealedActions(string $turn):array
    {return $this->sql('SELECT a.actor_entity_id,a.payload_json FROM '.$this->table('sealed_actions').' a JOIN '.$this->table('drafts').' d ON d.id=a.draft_id WHERE d.turn_id=?',[$turn])['rows'];}
    public function sealQuota(string $turn):int
    {
        $n=$this->sql('SELECT COALESCE(SUM(a.ap_cost),0) AS n FROM '.$this->table('sealed_actions').' a JOIN '.$this->table('drafts').' d ON d.id=a.draft_id WHERE d.turn_id=?',[$turn])['rows'][0]['n'];return (int)self::integer((string)$n,'2147483647',true);
    }
    public function individualSealQuota(string $turn): array
    {
        $rows=$this->sql('SELECT a.actor_entity_id,SUM(a.ap_cost) AS ap_cost FROM '.$this->table('sealed_actions')
            .' a JOIN '.$this->table('drafts').' d ON d.id=a.draft_id WHERE d.turn_id=? GROUP BY a.actor_entity_id',[$turn])['rows'];
        return array_column($rows,'ap_cost','actor_entity_id');
    }

    /** All mutations are enclosed in the existing ACS transaction/lock, without combat events. */
    public function sealCommand(array $request,callable $authorize,callable $apply):array
    {
        $json=self::json($request);$hash=hash('sha256',$json);$key='seal:'.$request['author_uid'].':'.self::key($request['operation_key'],96);
        return $this->transactions->run(function()use($request,$authorize,$apply,$json,$hash,$key){
            $this->writable();$this->lockSession($request['session_id']);$draft=$this->draft($request['draft_id'],$request['author_uid']);
            if(!$draft||$draft['session_id']!==$request['session_id'])throw new RuntimeException('ACS_DRAFT_UNAVAILABLE');
            $authorize($draft);
            $old=$this->sql('SELECT kind,payload_hash,status,result_json FROM '.$this->table('operations').' WHERE operation_key=? FOR UPDATE',[$key])['rows'][0]??null;
            if($old){if($old['kind']!=='seal.'.$request['op']||!hash_equals($hash,$old['payload_hash']))throw new RuntimeException('ACS_OPERATION_KEY_CONFLICT');if($old['status']!=='committed')throw new RuntimeException('ACS_RECOVERY_REQUIRED');return json_decode($old['result_json'],true,64,JSON_THROW_ON_ERROR);}
            if((int)$this->sql('SELECT COUNT(*) AS n FROM '.$this->table('operations').' WHERE operation_key LIKE ? AND updated_at>?',['seal:'.$request['author_uid'].':%',time()-60])['rows'][0]['n']>=60)throw new RuntimeException('ACS_RATE_LIMIT');
            if($draft['draft_version']!==$request['expected_draft_version'])throw new RuntimeException('ACS_DRAFT_VERSION_CONFLICT');
            if(!in_array($draft['status'],['draft','sealed'],true)||$draft['pid']!==null)throw new RuntimeException('ACS_DRAFT_READ_ONLY');
            $this->sealWriting=true;
            try{$result=$apply($draft,$key);}finally{$this->sealWriting=false;}
            $this->sql('INSERT INTO '.$this->table('operations').' (operation_key,session_id,encounter_id,kind,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,?,?,?,?,?,1,?,?,?)',[$key,$request['session_id'],$draft['encounter_id'],'seal.'.$request['op'],$hash,'committed',$json,self::json($result),time()]);
            return $result;
        });
    }
    private bool $sealWriting=false;
    public function sealItemSnapshot(array $draft,array $definition): string
    {
        if (!$this->sealWriting) throw new RuntimeException('ACS_COMMAND_REQUIRED');
        return $this->insertSnapshot($draft['session_id'],['source_system'=>'advancedinventory','source_key'=>(string)$definition['item_action']['item_id'],'contract_id'=>'ic-acs.item-action.v1','contract_version'=>'1'],['schema_version'=>1,'numeric_policy'=>AF_ACS_Numeric::POLICY,'engine_version'=>'acs-items-1','definition'=>$definition]);
    }
    public function appendSeal(array $draft,array $action,array $definition,array $pin,int $cost,string $key,int $historyIndex,array $tape,AF_ACS_Intent $intent,array $costPlan):string
    {
        if(!$this->sealWriting)throw new RuntimeException('ACS_COMMAND_REQUIRED');
        $gameplayPin = $this->gameplayPin($draft['session_id'], $draft['encounter_id']);
        $snapshot=$this->insertSnapshot($draft['session_id'],['source_system'=>'knowledgebase','source_key'=>$action['ability_key'],'contract_id'=>'ic-acs.sealed-definition.v1','contract_version'=>'1'],['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,'definition'=>$definition,'gameplay_pin'=>$gameplayPin]);
        $intentRecord = $intent->record($key.':action:'.$historyIndex);
        // Seal.action holds the canonical targets and parameters. Keep the revision independent of private input payloads.
        unset($intentRecord['targets'], $intentRecord['parameters'], $intentRecord['state_revision']['prepared_items']);
        $payload=['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,'rng_version'=>'uniform53-v1','tape_hash'=>hash('sha256',self::json(['schema_version'=>1,'tape'=>$tape])),'history_index'=>$historyIndex,'ap_cost'=>$cost,'action'=>$action,'pin'=>$pin,'definition_snapshot_id'=>$snapshot,'gameplay_pin'=>$gameplayPin,
            'intent'=>$intentRecord, 'cost_plan'=>$costPlan];if($tape===AF_ACS_PreparedAction::TAPE)$payload[str_starts_with($action['ability_key'],'participation:')?'no_random':'deferred']=true;$json=self::json($payload);
        $id=$this->sql('INSERT INTO '.$this->table('sealed_actions').' (draft_id,action_index,actor_entity_id,definition_snapshot_id,seal_operation_key,ap_cost,zero_ap_limit_key,status,sealed_hash,payload_json,created_at) VALUES (?,?,?,?,?,?,NULL,?,?,?,?)',[$draft['id'],$historyIndex,$action['actor_id'],$snapshot,$key.':action:'.$historyIndex,$cost,'sealed',hash('sha256',$json),$json,time()])['id'];
        if($tape===AF_ACS_PreparedAction::TAPE)return $id;
        $tapes=isset($tape['targets'])?$tape['targets']:[''=>$tape];
        foreach($tapes as $target=>$t){$checks=[['hit',0,$t['hit']],['crit',0,$t['crit']]];foreach($t['status']??[] as $index=>$sample)$checks[]=['status',$index,$sample];
            foreach($checks as [$kind,$index,$sample])$this->sql('INSERT INTO '.$this->table('rolls').' (session_id,sealed_action_id,causal_key,check_kind,roll_index,rng_version,value_json,created_at) VALUES (?,?,?,?,?,?,?,?)',[$draft['session_id'],$id,'sealed-action:'.$id.($target!==''?':target:'.$target:''),$kind,$index,$t['rng_version'],self::json(['schema_version'=>1]+$sample),time()]);}
        return $id;
    }
    public function cancelSeal(string $id):void
    {
        if(!$this->sealWriting)throw new RuntimeException('ACS_COMMAND_REQUIRED');
        if($this->sql('UPDATE '.$this->table('sealed_actions')." SET status='cancelled' WHERE id=? AND status='sealed'",[$id])['affected']!==1)throw new RuntimeException('ACS_DRAFT_VERSION_CONFLICT');
    }
    public function projectSeal(array $draft,array $actions,array $hashes,?string $confirmation):array
    {
        if(!$this->sealWriting)throw new RuntimeException('ACS_COMMAND_REQUIRED');self::integer($draft['draft_version'],'18446744073709551614');
        $dep=json_decode($draft['dependency_json'],true,32,JSON_THROW_ON_ERROR);$dep['seal']=$hashes;
        $active=count($this->sealRows($draft['id'],true));$status=$active>0&&$active===count($actions)?'sealed':'draft';
        if($this->sql('UPDATE '.$this->table('drafts').' SET mechanics_json=?,dependency_json=?,status=?,confirmation_hash=?,draft_version=draft_version+1,updated_at=? WHERE id=? AND draft_version=?',[self::json(['schema_version'=>1,'actions'=>$actions]),self::json($dep),$status,$confirmation,time(),$draft['id'],$draft['draft_version']])['affected']!==1)throw new RuntimeException('ACS_DRAFT_VERSION_CONFLICT');
        return $this->draft($draft['id'],$draft['author_uid']);
    }
}
