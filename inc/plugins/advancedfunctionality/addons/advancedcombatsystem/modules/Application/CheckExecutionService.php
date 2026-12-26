<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/ActionCatalog.php';
require_once __DIR__.'/CheckPreviewService.php';
require_once __DIR__.'/../Infrastructure/RandomSource.php';

final class AF_ACS_CheckExecutionService
{
    public function __construct(private AF_ACS_EncounterRepository $repo, private AF_ACS_SessionAccess $access) {}

    public function command(string $sid, string $tid, ?string $eid, array $input): array
    {
        return $this->dispatch($sid,$tid,$eid,$input,false);
    }

    public function seal(string $sid,string $tid,?string $eid,array $input): array
    {
        return $this->dispatch($sid,$tid,$eid,$input,true);
    }

    private function dispatch(string $sid,string $tid,?string $eid,array $input,bool $seal): array
    {
        $this->access->csrf();
        $uid=$this->access->uid();
        $key=$input['operation_key']??'';
        $actionKey=$input['action_key']??'';
        if (!is_string($key) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$key)
            || !is_string($actionKey) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{0,63}\z/D',$actionKey)) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $entityId=AF_ACS_Repository::integer($input['entity_id']??null);
        $version=$input['definition_fingerprint']??null;
        if (!AF_ACS_CapabilityValidator::fingerprint($version)) throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
        $request=['schema_version'=>1,'actor_uid'=>$uid,'session_id'=>$sid,'encounter_id'=>$eid,
            'expected_version'=>AF_ACS_Repository::integer($input['expected_version']??null),
            'definition_fingerprint'=>$version,'action_key'=>$actionKey,'entity_id'=>$entityId]
            +(!empty($input['retry_event_id'])?['retry_event_id'=>AF_ACS_Repository::integer($input['retry_event_id'])]:[]);
        if ($seal) {
            if (!is_string($input['prose']??null) || trim($input['prose'])==='' || strlen($input['prose'])>65536
                || !mb_check_encoding($input['prose'],'UTF-8') || str_contains($input['prose'],"\0")) {
                throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
            }
            $this->access->draftThread($tid);
            $topic=$this->access->thread($tid);
            $request['prose']=str_replace(["\r\n","\r"],"\n",$input['prose']);
            $request['publication_fid']=(string)$topic['fid'];
        }
        $operation='session:'.$uid.($seal?':check-seal:':':check:').$key;
        $result=$this->repo->command($operation,$seal?'check.sealed':'check.execute',$request,
            function(array $session) use ($sid,$tid,$uid,$entityId): void {
                $view=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid);
                if ($view['session']['tid']!==$tid || $session['id']!==$sid
                    || (!(AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid))
                        && !$this->repo->controllerFor($sid,$entityId,$uid))) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            },
            fn(array $session)=>$this->execute($session,$request,$operation,$seal),
            $seal?null:function(array $session,string $event) use ($operation): array {
                $evidence=$session['_check_evidence'];
                $intent=$evidence['intent'];
                $session['_gameplay_event']=(new AF_ACS_GameplayEvent($event,AF_ACS_GameplayEventKind::Check,$operation,
                    $session['id'],$intent['encounter_id'],null,$intent['initiator_uid'],[$intent['entity_id']],
                    $intent['gameplay_pin'][AF_ACS_GameplayPolicy::FIELD],$intent['state_revision'],$evidence,$evidence['owner_receipts'],
                    AF_ACS_EventAudience::from($session['_command_result']['audience']),time(),
                    intentId:$intent['intent_id'],executorId:$intent['entity_id'],
                    definition:new AF_ACS_ActionDefinitionRef(...$intent['definition']),
                    audienceIds:$session['_command_result']['audience_ids'],rulesRevision:$intent['gameplay_pin']['rules_revision']??null))->record();
                return $session;
            });
        return $seal?array_intersect_key($result,['draft_id'=>true,'draft_version'=>true,'confirmation_hash'=>true,'status'=>true,'session_version'=>true])
            :$this->project($result,$uid);
    }

    public function publication(array $session,array $submission,array $retained,bool $apply): array
    {
        $uid=$this->access->uid();
        $payload=$retained['payload'];
        $context=$payload['publication_context'];
        if ($uid!==$submission['author_uid'] || $context['author_uid']!==$uid || $context['tid']!==$submission['tid']
            || $context['session_id']!==$session['id'] || $context['encounter_id']!==$submission['encounter_id']) {
            throw new RuntimeException('ACS_PUBLICATION_CONTEXT_MISMATCH');
        }
        return $this->execute($session,[
            'actor_uid'=>$uid,'encounter_id'=>$submission['encounter_id'],'entity_id'=>$payload['intent']['entity_id'],
            'action_key'=>$payload['pin']['key'],'definition_fingerprint'=>$payload['pin']['fingerprint'],
            'publication_fid'=>$context['fid'],
        ],$payload['intent']['intent_id'],false,$retained,$apply);
    }

    private function execute(array $session,array $request,string $operation,bool $seal=false,?array $retained=null,bool $apply=true): array
    {
        $sid=$session['id'];$eid=$request['encounter_id'];$uid=$request['actor_uid'];$id=$request['entity_id'];
        if ($session['status']!=='active' || ($this->repo->episodeMode($session['tid'])['mode']??null)==='normal'
            || !af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $this->repo->assertNoncombatWindow($sid);
        $encounter=$eid===null?null:($this->repo->encounter($sid,$eid,true)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE'));
        if ($encounter!==null && ($encounter['status']!=='preparation' || !$this->repo->canJoinCheck($eid,$id))) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $actionCatalog=new AF_ACS_ActionCatalog($this->repo,$this->access);
        $action=$encounter===null?$actionCatalog->globalAction($request['action_key']):$actionCatalog->pinned($encounter,$request['action_key']);
        if ($action->reference->fingerprint!==$request['definition_fingerprint']
            || !$action->data['enabled'] || !in_array($encounter===null?'session':'encounter',$action->data['contexts'],true)
            || $action->data['target']!=='self' || ($seal || $retained!==null)!==($action->mode===AF_ACS_ExecutionMode::Post)) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $gm=AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid);
        $grant=$this->repo->controllerFor($sid,$id,$uid);
        if (($action->mode===AF_ACS_ExecutionMode::Gm && !$gm) || ($action->mode!==AF_ACS_ExecutionMode::Gm && !$grant)) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $entity=$this->repo->entity($sid,$id);
        if (!$entity || $entity['kind']!=='character' || $entity['life_state']!=='active') throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        $this->repo->assertEpisodeCharacterOwner($entity,true);
        $pin=AF_ACS_GameplayPolicy::pin($session,$encounter);
        $revision=array_intersect_key($entity,['entity_version'=>true,'state_version'=>true]);
        $publicationScope=null;
        if ($seal || $retained!==null) {
            $this->access->draftThread($session['tid']);
            $topic=$this->access->thread($session['tid']);
            if ((string)$topic['fid']!==$request['publication_fid'] || $entity['owner_uid']!==$uid
                || $grant===null || isset($grant['control_overlay'])) {
                throw new RuntimeException('ACS_PUBLICATION_CONTEXT_MISMATCH');
            }
            $publicationScope=['tid'=>$session['tid'],'fid'=>(string)$topic['fid'],'sheet_id'=>$entity['sheet_id']];
            if ($retained!==null && array_intersect_key($retained['payload']['publication_context'],$publicationScope)!==$publicationScope) {
                throw new RuntimeException('ACS_PUBLICATION_CONTEXT_MISMATCH');
            }
        }
        $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
        $audienceIds=$audience===AF_ACS_EventAudience::Personal?[$entity['owner_uid']]:[];
        $subject='entity:'.$id;
        if ($audience===AF_ACS_EventAudience::Group) {
            if ($encounter===null || (!$gm && (!$grant || isset($grant['control_overlay'])))) throw new RuntimeException('ACS_CHECK_GROUP_UNAVAILABLE');
            $group=AF_ACS_Cooperation::checkGroup($entity,$action->data,$id);
            $revision+=$this->repo->checkGroupRevision($sid,$eid,$id,$group);
            $audienceIds=[$group];
            $subject='group:'.$group;
        }
        [$costs,$effects,$disclosures]=$this->resourceOperations($action,$id,$pin);
        if ($disclosures && ($encounter===null || !in_array($audience,[AF_ACS_EventAudience::Personal,AF_ACS_EventAudience::Group],true))) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        if ($disclosures && $audience===AF_ACS_EventAudience::Personal && ($grant===null || isset($grant['control_overlay']))) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $inventory=$this->inventoryPlan($action,$sid,$entity,$uid);
        $balance=$this->balancePlan($action,$entity,$uid);
        if (isset($balance['version'])) $revision['balance_owner_version']=(string)$balance['version'];
        if (isset($inventory['version'])) $revision['inventory_owner_version']=$inventory['version'];
        $context=new AF_ACS_OperationContext($uid,$id,$entity['owner_uid'],$gm,$sid,$eid,null,$pin,$revision,[],
            $grant?AF_ACS_AuthorizationService::controlProof($grant):'gm');
        $intent=new AF_ACS_Intent($operation,$gm && $action->mode===AF_ACS_ExecutionMode::Gm?AF_ACS_IntentSource::Gm:AF_ACS_IntentSource::Player,
            'noncombat.check',$action->mode,$context,$action->reference,[$id],[]);
        $resourceState=($costs || array_filter($effects))?$this->repo->checkResourceState($session,$entity):null;
        if ($resourceState!==null) {
            foreach ($effects+['success'=>[],'failure'=>[]] as $operations) {
                AF_ACS_Effects::simulate($resourceState,['actor_id'=>$id,'costs'=>$costs,'effects'=>$operations]);
            }
        }
        $configuration=AF_ACS_GameplayPolicy::configuration($encounter??$session);
        $policy=AF_ACS_CheckPolicy::fromConfiguration($configuration['check_policy']??null);
        $competence=(new AF_ACS_CheckPreviewService($this->repo,$this->access))->episodeCompetence($action->check,$entity,$encounter);
        $prepared=$policy->preview($action->check,new AF_ACS_CheckFacts($action->reference,true,$inventory['facts']),$competence,$audience,$pin,$revision);
        if ($prepared->outcome!==AF_ACS_OutcomeKind::Eligible) throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');

        $conditions=$action->data['retry']==='conditions_changed'
            ? [$competence?->learnedRank->value,$competence?->effective,$inventory['facts'],$revision['group_version']??null,$revision['participant_version']??null]
            : [];
        $attemptScope=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'session'=>$sid,'encounter'=>$eid,'subject'=>$subject,'action'=>$action->reference->record()]));
        if ($retained===null) {
            $ordinal=$this->attemptOrdinal($request,$action,$attemptScope,$gm);
            $identity=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'scope'=>$attemptScope,'conditions'=>$conditions,'ordinal'=>$ordinal]));
            $this->repo->claimCheckAttempt($session,$encounter,$uid,$identity,$operation);
            $sample=$action->check->kind===AF_ACS_CheckKind::Probabilistic?(new AF_ACS_RandomSource)->reaction():null;
        } else {
            $saved=$retained['payload']['noncombat_check'];
            $ordinal=$saved['attempt_ordinal'];
            $identity=$saved['attempt_identity'];
            $sample=$retained['tape']['check'];
            if ($saved['attempt_scope']!==$attemptScope || $retained['definition']!==$action->data
                || $retained['payload']['gameplay_pin']!==$pin || $saved['source_state']!==$revision
                || $saved['facts']!==$inventory['facts'] || $saved['policy_version']!==$policy->version
                || $saved['probability']!==$prepared->probability || $saved['audience']!==$audience->value
                || $saved['audience_ids']!==$audienceIds
                || $saved['control_proof']!==$context->controlProof || $saved['inventory_plan']!==$inventory['consume']
                || $saved['resource_hash']!==($resourceState===null?null:hash('sha256',AF_ACS_Repository::json($resourceState)))) {
                throw new RuntimeException('ACS_PUBLICATION_CONDITIONS_CHANGED');
            }
        }
        $degree=$sample===null?'success':$policy->classify($prepared,$sample['u']);
        $outcomes=array_column($action->check->degrees,'outcome','key');
        $succeeded=($outcomes[$degree]??$degree)==='success';
        if ($seal) {
            $session['_command_result']=$this->repo->persistNoncombatSeal($publicationScope,$request['prose'],$intent,$action,$operation,
                ['schema_version'=>1,'attempt_identity'=>$identity,'attempt_scope'=>$attemptScope,'attempt_ordinal'=>$ordinal,
                    'source_state'=>$revision,'facts'=>$inventory['facts'],'control_proof'=>$context->controlProof,
                    'inventory_plan'=>$inventory['consume'],'resource_hash'=>$resourceState===null?null:hash('sha256',AF_ACS_Repository::json($resourceState)),
                    'costs'=>array_map(static fn(AF_ACS_OperationCost $cost)=>$cost->record(),$action->costs),
                    'degree'=>$degree,'outcome'=>$succeeded?'succeeded':'failed','audience'=>$audience->value,'audience_ids'=>$audienceIds,
                    'policy_version'=>$policy->version,'probability'=>$prepared->probability,'consequences'=>$action->data['consequences'][$degree]??[]],$sample);
            return $session;
        }
        if ($retained!==null && ($saved['degree']!==$degree || $saved['outcome']!==($succeeded?'succeeded':'failed'))) {
            throw new RuntimeException('ACS_PUBLICATION_CONDITIONS_CHANGED');
        }
        if (!$apply) return $session;
        $eventScope=$encounter===null?[]:$this->repo->sequenceCheckEvent($session,$encounter);
        $receipts=$this->confirmBalance($balance['base'],$balance,$uid,$operation,$identity);
        $receipts=array_merge($receipts,$this->confirmInventory($inventory,$sid,$id,$uid,$operation));
        $changes=[];$applied=[];
        if ($resourceState!==null) {
            $simulation=AF_ACS_Effects::simulate($resourceState,['actor_id'=>$id,'costs'=>$costs,'effects'=>$effects[$degree]??[]]);
            $changes=$this->repo->confirmCheckResources($session,$entity,$simulation);
            $applied=$simulation->serverTrace()['events'];
        }
        if (!empty($disclosures[$degree])) {
            $changes['awareness']=$this->repo->checkDisclosure($session,$encounter,$entity,$audience,$disclosures[$degree]);
        }
        $receipts=array_merge($receipts,$this->confirmBalance($balance['effects'][$degree]??[],$balance,$uid,$operation,$identity));
        $session['_check_evidence']=['intent'=>$intent->record($operation),'definition'=>$action->data,'attempt_identity'=>$identity,'attempt_scope'=>$attemptScope,'attempt_ordinal'=>$ordinal,
            'check_policy'=>$prepared->definition->policyVersion,'sample'=>$sample,'probability'=>$prepared->probability,'degree'=>$degree,
            'outcome'=>$succeeded?AF_ACS_OutcomeKind::Succeeded->value:AF_ACS_OutcomeKind::Failed->value,'costs'=>array_map(static fn(AF_ACS_OperationCost $cost)=>$cost->record(),$action->costs),
            'consequences'=>$applied,'resource_changes'=>$changes,'owner_receipts'=>$receipts];
        $session['_command_result']=['audience'=>$audience->value,'audience_ids'=>$audienceIds,'degree'=>$degree,'succeeded'=>$succeeded]+$eventScope;
        return $session;
    }

    private function attemptOrdinal(array $request,AF_ACS_ActionDefinition $action,string $scope,bool $gm): int
    {
        if (!isset($request['retry_event_id'])) return 1;
        if ($action->data['retry']==='conditions_changed' || ($action->data['retry']==='gm_permission' && !$gm)) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $event=$this->readCheckEvent($request['session_id'],$request['retry_event_id']);
        $previous=$event['record']['result']??[];
        if (($previous['attempt_scope']??null)!==$scope || !is_int($previous['attempt_ordinal']??null)) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $next=$previous['attempt_ordinal']+1;
        if ($action->data['retry']==='definition_allows' && $next>$action->data['max_attempts']) {
            throw new RuntimeException('ACS_CHECK_ATTEMPT_ALREADY_USED');
        }
        return $next;
    }

    private function inventoryPlan(AF_ACS_ActionDefinition $action,string $sid,array $entity,string $uid): array
    {
        $requirements=array_filter($action->costs,static fn(AF_ACS_OperationCost $cost)=>$cost->owner==='advancedinventory');
        if (!$requirements) return ['facts'=>[],'consume'=>[]];
        global $db;
        if (!af_is_addon_enabled('advancedinventory') || $entity['owner_uid']!==$uid) throw new RuntimeException('ACS_CHECK_CAPABILITY');
        require_once __DIR__.'/ItemActionService.php';
        $this->repo->assertReadConnection($db);
        $this->repo->assertInventorySettled($sid);
        $owner=(int)$uid;
        $reader=AF_ACS_ItemActionService::reader($db,$owner,$sid,$entity['id'],'ordinary');
        $reader->fence($owner,$owner);
        $inventory=$reader->read($owner,$owner)->serverData();
        $reserved=[];
        foreach ($inventory['reservations'] as $reservation) {
            $id=(int)$reservation['item_id'];
            $reserved[$id]=($reserved[$id]??0)+(int)$reservation['remaining_qty'];
        }
        $available=[];
        foreach ($inventory['items'] as $item) {
            if (($item['kb_type']??null)!=='arpg_item') continue;
            $available[$item['kb_key']][]=$item;
        }
        $plan=['facts'=>[],'consume'=>[],'version'=>(string)$inventory['inventory_version']];
        foreach ($requirements as $cost) {
            $matches=$available[$cost->resource]??[];
            if (count($matches)!==1 || $cost->amount>2147483647) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            $item=$matches[0];
            $free=(int)$item['qty']-($reserved[(int)$item['id']]??0);
            if ($cost->kind===AF_ACS_CostKind::Tool) {
                if ($free<$cost->amount) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $plan['facts'][$cost->resource]=true;
            } else {
                if (($item['entity']??null)!=='equipment' || ($item['subtype']??null)!=='consumable') throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $id=(int)$item['id'];
                $count=($plan['consume'][$id]['qty']??0)+$cost->amount;
                if ($count>$free || $count>2147483647) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $plan['consume'][$id]=['item_id'=>$id,'qty'=>$count,'operation'=>'consume'];
            }
        }
        return $plan;
    }

    private function confirmInventory(array $plan,string $sid,string $actor,string $uid,string $operation): array
    {
        if (!$plan['consume']) return [];
        global $db;
        $items=new AF_ACS_ItemActionService($this->repo,$this->access);
        $adapter=AF_ACS_InventoryAdapter::forCombat($db,(int)$uid);
        $receipts=[];
        foreach ($plan['consume'] as $item) {
            $key='acs:check:'.hash('sha256',$operation.':'.$item['item_id']);
            $reserve=$items->reserve($item,$sid,$actor,$key.':reserve');
            $ref=$reserve['reservation'];
            $request=AF_ACS_ItemActionService::request('consume',$key.':consume',$sid,$actor,(int)$uid,
                ['reservation_id'=>$ref['id'],'qty'=>$item['qty'],'expected_version'=>$ref['version']]);
            $receipt=$adapter->participate('consume',$request)->serverReceipt();
            if ($receipt['status']!=='committed') throw new RuntimeException('ACS_ITEM_CONSUME_REJECTED');
            $receipts[]=$receipt;
        }
        return $receipts;
    }

    private function balancePlan(AF_ACS_ActionDefinition $action,array $entity,string $uid): array
    {
        $base=0;
        foreach ($action->costs as $cost) {
            if ($cost->kind!==AF_ACS_CostKind::Token) continue;
            if (!in_array($cost->resource,[null,'ability_tokens'],true) || $cost->amount>PHP_INT_MAX-$base) {
                throw new RuntimeException('ACS_CHECK_CAPABILITY');
            }
            $base+=$cost->amount;
        }
        $plan=['base'=>$base===0?[]:[['operation'=>'debit','amount'=>$base,'ordinal'=>'cost']],'effects'=>[]];
        foreach ($action->data['consequences'] as $degree=>$operations) {
            $refund=0;
            foreach ($operations as $index=>$effect) {
                if (!in_array($effect['kind'],['balance_debit','balance_refund'],true)) {
                    if (!empty($plan['effects'][$degree])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    continue;
                }
                $kind=$effect['kind']==='balance_debit'?'debit':'refund';
                $amount=$effect['amount']??null;
                if (!is_int($amount) || $amount<1 || isset($effect['level'])
                    || ($kind==='refund' && (($effect['key']??null)!=='check_cost' || $amount>$base-$refund))
                    || ($kind==='debit' && !in_array($effect['key']??null,[null,'ability_tokens'],true))) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                if ($kind==='refund') $refund+=$amount;
                $plan['effects'][$degree][]=['operation'=>$kind,'amount'=>$amount,'ordinal'=>$degree.':'.$index];
            }
        }
        if (!$plan['base'] && !$plan['effects']) {
            foreach (['balance.debit','balance.refund'] as $capability) {
                if (in_array($capability,$action->data['capabilities'],true)) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            }
            return $plan;
        }
        if ($entity['owner_uid']!==$uid || !af_is_addon_enabled('balance')) throw new RuntimeException('ACS_BALANCE_UNAVAILABLE');
        global $db;
        require_once __DIR__.'/../Infrastructure/Adapters/BalanceAdapter.php';
        $this->repo->assertReadConnection($db);
        $adapter=new AF_ACS_BalanceAdapter($db,$this->access);
        $state=$adapter->checkTokenBalance((int)$uid);
        foreach ($plan['effects']+['success'=>[],'failure'=>[]] as $operations) {
            $remaining=$state['balance'];
            $version=$state['version'];
            foreach (array_merge($plan['base'],$operations) as $step) {
                $amount=$step['amount'];
                if ($version===PHP_INT_MAX || ($step['operation']==='debit' ? $remaining<$amount : $remaining>PHP_INT_MAX-$amount)) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                $remaining+=$step['operation']==='debit'?-$amount:$amount;
                ++$version;
            }
        }
        return $plan+['adapter'=>$adapter,'version'=>$state['version']];
    }

    private function confirmBalance(array $steps,array &$plan,string $uid,string $operation,string $confirmation): array
    {
        $receipts=[];
        $source='acs:check:'.hash('sha256',$operation);
        foreach ($steps as $step) {
            $key=$source.':'.$step['ordinal'];
            $intent=['operation_key'=>$key,'operation'=>$step['operation'],'actor_uid'=>(int)$uid,'uid'=>(int)$uid,
                'kind'=>'ability_tokens','amount_minor'=>$step['amount'],'source_ref'=>$key,
                'expected_version'=>$plan['version'],'debit_key'=>$step['operation']==='refund'?$source.':cost':null];
            $receipt=$plan['adapter']->participateCheckTokens($intent,$confirmation);
            if (($receipt['receipt']['status']??null)!=='committed') throw new RuntimeException('ACS_BALANCE_UNAVAILABLE');
            $plan['version']=$receipt['receipt']['owner_version'];
            unset($receipt['receipt']);
            $receipts[]=$receipt;
        }
        return $receipts;
    }

    private function resourceOperations(AF_ACS_ActionDefinition $action,string $entity,array $pin): array
    {
        $r3=$pin[AF_ACS_GameplayPolicy::FIELD]===AF_ACS_GameplayPolicy::R3;
        foreach ($action->data['capabilities'] as $capability) {
            if (!in_array($capability,['acs.health','inventory.consume','inventory.tool','balance.debit','balance.refund'],true) && !($r3 && $capability==='acs.session_energy')) throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        $costs=[];
        foreach ($action->costs as $cost) {
            if (in_array($cost->kind,[AF_ACS_CostKind::Item,AF_ACS_CostKind::Tool,AF_ACS_CostKind::Token],true)) continue;
            if (!$r3 || $cost->kind!==AF_ACS_CostKind::Ep || $cost->resource!==null) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            $costs[]=['kind'=>'ep','amount'=>$cost->amount];
        }
        $effects=[];$disclosures=[];
        foreach ($action->data['consequences'] as $degree=>$operations) {
            $effects[$degree]=[];
            foreach ($operations as $operation) {
                if ($operation['kind']==='reveal') {
                    $disclosures[$degree][]=$operation;
                    continue;
                }
                if (in_array($operation['kind'],['balance_debit','balance_refund'],true)) continue;
                if (!empty($disclosures[$degree]) || !is_int($operation['amount']??null) || isset($operation['key'])
                    || !($operation['kind']==='heal' || ($r3 && $operation['kind']==='recover_ep'))) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                $effect=['kind'=>$operation['kind'],'entity_id'=>$entity,'amount'=>$operation['amount']];
                if ($operation['kind']==='recover_ep') {
                    $effect['source_ref']=array_intersect_key($action->reference->record(),['key'=>true,'version'=>true,'fingerprint'=>true]);
                }
                $effects[$degree][]=$effect;
            }
        }
        return [$costs,$effects,$disclosures];
    }

    public function history(string $sid,string $tid,string $eventId): array
    {
        $uid=$this->access->uid();
        $view=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid);
        if ($view['session']['tid']!==$tid) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        $stored=$this->readCheckEvent($sid,$eventId);
        if ($stored===null) return [];
        $record=$stored['record'];
        $operation=$stored['operation'];
        $gm=AF_ACS_AuthorizationService::sessionGm($view['session'],$this->repo->roles($sid,$uid),$uid);
        if ($gm && $record["audience"]!==AF_ACS_EventAudience::Internal->value) {
            return ['event_id'=>$eventId]+array_intersect_key($record['result'],['probability'=>true,'sample'=>true,'outcome'=>true,'degree'=>true]);
        }
        return $this->project($operation,$uid);
    }

    private function readCheckEvent(string $sid,string $eventId): ?array
    {
        $event=$this->repo->event(AF_ACS_Repository::integer($eventId));
        if (!$event || (string)$event['session_id']!==$sid || !in_array($event['event_type'],['check.execute','check.published'],true)
            || !hash_equals($event['content_hash'],hash('sha256',$event['payload_json']."\n".$event['visibility_json']))) return null;
        $record=json_decode($event['payload_json'],true,64,JSON_THROW_ON_ERROR)['gameplay_event']??null;
        if (!is_array($record) || ($record['event_id']??null)!==$eventId) return null;
        $operation=$this->repo->boundary($record['operation_key'],$sid);
        if (!$operation || $operation['event_id']!==$eventId) return null;
        return ['record'=>$record,'operation'=>$operation];
    }

    private function project(array $result,string $uid): array
    {
        $session=$this->repo->session($result['session_id']);
        $gm=$session && AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($session['id'],$uid),$uid);
        $audience=AF_ACS_EventAudience::from($result['audience']);
        $visible=$audience===AF_ACS_EventAudience::Group
            ? isset($result['encounter_id']) && (new AF_ACS_AudienceService($this->repo,$this->access,$result['session_id'],$result['encounter_id']))
                ->allows($audience,$result['audience_ids'])
            : AF_ACS_AudienceService::permits($audience->value,$result['audience_ids'],$uid,$gm);
        if (!$visible) return [];
        return array_intersect_key($result,['event_id'=>true,'degree'=>true,'succeeded'=>true]);
    }
}
