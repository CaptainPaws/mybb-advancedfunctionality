<?php

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Repository.php';
require_once __DIR__.'/RewardOperations.php';

final class AF_ACS_OperationStore extends AF_ACS_Repository
{
    use AF_ACS_RewardOperations;
    /** A topic and a real sheet replace the session scope, under the existing ACS writer lock. */
    public function outsideCheck(string $key,array $request,callable $execute): array
    {
        $key=self::key($key);
        $json=self::json($request);
        $hash=hash('sha256',$json);
        return $this->transactions->run(function () use ($key,$request,$execute,$json,$hash): array {
            $this->writable();
            $sheet=$this->outsideCheckSheet($request);
            $old=$this->get($key);
            if ($old) {
                if ($old['session_id']!==null || $old['kind']!==($request['publication']??false?'check.outside_seal':'check.outside') || !hash_equals($old['payload_hash'],$hash)) {
                    throw new RuntimeException('ACS_OPERATION_KEY_CONFLICT');
                }
                if ($old['status']!=='committed') throw new RuntimeException('ACS_RECOVERY_REQUIRED');
                return json_decode($old['result_json'],true,64,JSON_THROW_ON_ERROR);
            }
            $recent=$this->sql('SELECT COUNT(*) AS n FROM '.$this->table('operations').' WHERE operation_key LIKE ? AND updated_at>?',
                ['outside:'.$request['actor_uid'].':%',time()-60])['rows'][0]['n'];
            if ((int)$recent>=20) throw new RuntimeException('ACS_RATE_LIMIT');
            $result=$execute($sheet);
            $this->sql('INSERT INTO '.$this->table('operations')
                . " (operation_key,session_id,kind,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,NULL,?,?,'committed',1,?,?,?)",
                [$key,($request['publication']??false)?'check.outside_seal':'check.outside',$hash,$json,self::json($result),time()]);
            return $result;
        });
    }

    public function previewOutsideCheck(array $request,callable $preview): array
    {
        return $this->transactions->run(fn()=>$preview($this->outsideCheckSheet($request)));
    }

    public function outsideCheckSheet(array $request): array
    {
        $this->transactions->assertInternalBoundary();
        if ($this->sql('SELECT id FROM '.$this->table('sessions').' WHERE tid=? LIMIT 1',[$request['tid']])['rows']) {
            throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
        }
        $sheet=$this->sql('SELECT id,uid,tid FROM `'.$this->prefix.'af_cs_sheets` WHERE id=? FOR SHARE',[$request['sheet_id']])['rows'][0]??null;
        if (!$sheet || (!($request['gm_authorized']??false) && (string)$sheet['uid']!==$request['actor_uid'])) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        return $sheet;
    }

    public function claimOutsideAttempt(string $identity,string $operation): void
    {
        $this->transactions->assertInternalBoundary();
        $key=self::key('outside-attempt:'.$identity);
        if ($this->get($key)) throw new RuntimeException('ACS_CHECK_ATTEMPT_ALREADY_USED');
        $record=self::json(['schema_version'=>1,'operation_key'=>$operation]);
        $this->sql('INSERT INTO '.$this->table('operations')
            ." (operation_key,session_id,kind,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,NULL,'check.outside_attempt',?,'committed',1,?,?,?)",
            [$key,hash('sha256',$record),$record,$record,time()]);
    }

    /** Register/lookup only. This API never executes an external side effect. */
    public function register(string $key, string $sessionId, string $kind, array $request): array
    {
        $key = self::key($key);
        $sessionId = self::integer($sessionId);
        $kind = self::key($kind, 64);
        $json = self::json($request);
        $hash = hash('sha256', $json);
        return $this->transactions->run(function () use ($key, $sessionId, $kind, $json, $hash) {
            $this->writable();
            $this->lockSession($sessionId);
            $old = $this->get($key);
            if ($old) {
                if ($old['payload_hash'] !== $hash || (string)$old['session_id'] !== $sessionId || $old['kind'] !== $kind) { throw new RuntimeException('ACS_OPERATION_KEY_CONFLICT'); }
                return $old;
            }
            $this->sql('INSERT INTO '.$this->table('operations').' (operation_key,session_id,kind,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,?,?,?,?,?,?,?,?)', [$key, $sessionId, $kind, $hash, 'prepared', '1', $json, self::json(['schema_version' => 1]), time()]);
            return $this->get($key);
        });
    }

    public function get(string $key): ?array
    {
        $row=$this->sql('SELECT * FROM '.$this->table('operations').' WHERE operation_key=?', [self::key($key)])['rows'][0] ?? null;
        if ($row) foreach (['session_id','encounter_id','operation_version','retry_at','updated_at'] as $field) if ($row[$field]!==null) $row[$field]=(string)$row[$field];
        return $row;
    }

    /** CAS, terminal states cannot return to prepared or be applied twice. */
    public function transition(string $key, string $expectedVersion, string $status, array $result): array
    {
        $key = self::key($key);
        $version = self::integer($expectedVersion, '18446744073709551614');
        $json = self::json($result);
        return $this->transactions->run(function () use ($key, $version, $status, $json) {
            $this->writable();
            $row = $this->get($key);
            if (!$row) { throw new RuntimeException('ACS_OPERATION_NOT_FOUND'); }
            $this->lockSession((string)$row['session_id']);
            if (!in_array($row['status'], ['prepared', 'recovery_required'], true)
                || !in_array($status, ['committed', 'rejected', 'released', 'recovery_required'], true)
                || ($row['status'] === 'recovery_required' && $status === 'recovery_required')
                || $row['external_system'] !== null || $row['encounter_id'] !== null) { throw new RuntimeException('ACS_OPERATION_TRANSITION_DENIED'); }
            $updated = $this->sql('UPDATE '.$this->table('operations').' SET status=?,operation_version=operation_version+1,result_json=?,updated_at=? WHERE operation_key=? AND operation_version=?', [$status, $json, time(), $key, $version]);
            if ($updated['affected'] !== 1) { throw new RuntimeException('ACS_VERSION_CONFLICT'); }
            return $this->get($key);
        });
    }
    /** Durable intent for standalone owner transfer/grant only. No combat consume outside Writer. */
    public function inventoryRegister(string $sid,array $intent,callable $authorize): array
    {
        require_once __DIR__.'/../Domain/InventoryReceipt.php';
        $sid=self::integer($sid);$key=self::key($intent['operation_key']);$json=AF_ADVINV_OwnerProtocol::canonical($intent);$hash=hash('sha256',$json);
        return $this->transactions->run(function()use($sid,$key,$intent,$json,$hash,$authorize){
            $this->writable();$session=$this->lockSession($sid);$authorize($session);
            $old=$this->get($key);
            if ($old) {if ($old['session_id']!==$sid || $old['external_system']!=='advancedinventory' || $old['request_json']!==$json || !hash_equals($old['payload_hash'],$hash)) throw new RuntimeException('ACS_OPERATION_KEY_CONFLICT');return $old;}
            AF_ACS_GameplayPolicy::pin($session);
            if ($session['status']!=='active') throw new RuntimeException('ACS_SESSION_TRANSITION_BLOCKED');
            $this->assertNoPendingPublication($sid);
            $this->sql('INSERT INTO '.$this->table('operations').' (operation_key,session_id,kind,external_system,external_ref,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$key,$sid,'inventory.'.$intent['operation'],'advancedinventory',$key,$hash,'prepared',1,$json,self::json(['schema_version'=>1]),time()]);
            $this->inventoryAudit($session,$key,'prepared','1',$intent['actor']['uid'],['payload_hash'=>$intent['payload_hash']]);return $this->get($key);
        });
    }
    /** Only the typed loot preparer, already holding the ACS session transaction, may use this boundary. */
    public function inventoryRegisterLoot(array $session,array $intent):array
    {
        $this->transactions->assertInternalBoundary();$this->writable();
        if(($intent['operation']??null)!=='grant'||!preg_match('/\Aacs-loot-issue:([1-9][0-9]*):([1-9][0-9]*):([1-9][0-9]*)\z/D',$intent['actor']['authorization_ref']??'',$m))throw new RuntimeException('ACS_LOOT_ISSUE_INVALID');
        require_once __DIR__.'/EncounterRepository.php';$repo=new AF_ACS_EncounterRepository($this->connection);
        $facts=$repo->lootIssueFacts($session['id'],$m[1],$m[2]);
        if($facts['entry']['allocation_version']!==$m[3]||$facts['entry']['issue_operation_key']!==$intent['operation_key'])throw new RuntimeException('ACS_LOOT_ISSUE_INVALID');
        AF_ACS_LootIssue::binding($facts,$intent);
        $key=self::key($intent['operation_key']);$json=AF_ADVINV_OwnerProtocol::canonical($intent);$old=$this->get($key);
        if($old){if($old['session_id']!==$session['id']||$old['kind']!=='inventory.grant'||$old['external_system']!=='advancedinventory'||$old['request_json']!==$json)throw new RuntimeException('ACS_OPERATION_KEY_CONFLICT');return $old;}
        $this->sql('INSERT INTO '.$this->table('operations').' (operation_key,session_id,kind,external_system,external_ref,payload_hash,status,operation_version,request_json,result_json,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$key,$session['id'],'inventory.grant','advancedinventory',$key,hash('sha256',$json),'prepared',1,$json,self::json(['schema_version'=>1]),time()]);return $this->get($key);
    }
    /** Before external dispatch persist ambiguity; never reclaim this phase for blind execution. */
    public function inventoryTransition(string $key,string $expected,string $status,array $result,callable $authorize): array
    {
        return $this->transactions->run(function()use($key,$expected,$status,$result,$authorize){
            $this->writable();$row=$this->get($key)??throw new RuntimeException('ACS_OPERATION_NOT_FOUND');
            $session=$this->lockSession($row['session_id']);$authorize($session);$row=$this->get($key);
            if ($status === 'recovery_required' && ($result['phase'] ?? null) === 'owner_dispatch') {
                require_once __DIR__.'/EncounterRepository.php';
                AF_ACS_GameplayPolicy::pin($session, $row['encounter_id'] === null ? null : ((new AF_ACS_EncounterRepository($this->connection))->encounter($row['session_id'], $row['encounter_id'], true)
                    ?? throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE')));
            }
            if ($row['external_system']!=='advancedinventory' || $row['external_ref']!==$key || !hash_equals($row['payload_hash'],hash('sha256',$row['request_json']))) throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');
            if ($row['operation_version']!==self::integer($expected,'9007199254740990')) throw new RuntimeException('ACS_VERSION_CONFLICT');
            if (!in_array($row['status'],['prepared','recovery_required'],true) || !in_array($status,['committed','rejected','released','recovery_required'],true) || $status==='recovery_required'&&$row['status']!=='prepared') throw new RuntimeException('ACS_OPERATION_TRANSITION_DENIED');
            if ($status!=='recovery_required') {
                require_once __DIR__.'/../Domain/InventoryReceipt.php';
                AF_ACS_InventoryReceipt::verify(json_decode($row['request_json'],true,64,JSON_THROW_ON_ERROR),$result['owner_receipt']??[]);
                $intent=json_decode($row['request_json'],true,64,JSON_THROW_ON_ERROR);if(str_starts_with($intent['actor']['authorization_ref']??'','acs-loot-issue:')){require_once __DIR__.'/../Domain/LootIssue.php';AF_ACS_LootIssue::receipt($intent,$result['owner_receipt']);}
                if (AF_ACS_InventoryReceipt::status($result['owner_receipt'])!==$status) throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');
            }
            if ($this->sql('UPDATE '.$this->table('operations').' SET status=?,operation_version=operation_version+1,result_json=?,updated_at=? WHERE operation_key=? AND operation_version=?',[$status,self::json($result),time(),$key,$expected])['affected']!==1) throw new RuntimeException('ACS_VERSION_CONFLICT');
            $intent=json_decode($row['request_json'],true,64,JSON_THROW_ON_ERROR);if ($row['kind']!=='inventory.'.$intent['operation'] || $intent['operation_key']!==$key || AF_ADVINV_OwnerProtocol::canonical($intent['scope'])!==AF_ADVINV_OwnerProtocol::canonical(['system'=>'acs','context_key'=>$row['session_id']]) || !hash_equals($intent['payload_hash'],AF_ADVINV_OwnerProtocol::payloadHash($intent))) throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');$version=(string)((int)$expected+1);
            $this->inventoryAudit($session,$key,$status,$version,$intent['actor']['uid'],$result);return $this->get($key);
        });
    }
    private function inventoryAudit(array $session,string $key,string $status,string $version,int $uid,array $evidence): void
    {
        $eventKey='inventory:'.hash('sha256',$key.':'.$version);$seq=self::integer($session['next_sequence'],'18446744073709551614');
        $event=$this->sql('INSERT INTO '.$this->table('events').' (session_id,session_sequence,operation_key,event_type,actor_uid,engine_version,created_at) VALUES (?,?,?,?,?,?,?)',[$session['id'],$seq,$eventKey,'inventory.'.$status,$uid,'acs-inventory-recovery-1',time()])['id'];
        $payload=self::json(['schema_version'=>1,'operation_key'=>$key,'operation_version'=>$version,'status'=>$status,'evidence'=>$evidence]);$visibility=self::json(['schema_version'=>1,'scope'=>'session_management']);
        $this->sql('INSERT INTO '.$this->table('event_details').' (event_id,schema_version,numeric_policy,payload_json,visibility_json,content_hash) VALUES (?,?,?,?,?,?)',[$event,1,'binary64-half_up-v1',$payload,$visibility,hash('sha256',$payload."\n".$visibility)]);
        if ($this->sql('UPDATE '.$this->table('sessions').' SET session_version=session_version+1,next_sequence=next_sequence+1,updated_at=? WHERE id=? AND session_version=?',[time(),$session['id'],$session['session_version']])['affected']!==1) throw new RuntimeException('ACS_VERSION_CONFLICT');
    }

}
