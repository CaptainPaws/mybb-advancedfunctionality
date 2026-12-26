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
            'definition_fingerprint'=>$version,'action_key'=>$actionKey,'entity_id'=>$entityId];
        $operation='session:'.$uid.':check:'.$key;
        $result=$this->repo->command($operation,'check.execute',$request,
            function(array $session) use ($sid,$tid,$uid,$entityId): void {
                $view=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid);
                if ($view['session']['tid']!==$tid || $session['id']!==$sid
                    || (!(AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid))
                        && !$this->repo->controllerFor($sid,$entityId,$uid))) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            },
            fn(array $session)=>$this->execute($session,$request,$operation),
            function(array $session,string $event) use ($operation): array {
                $evidence=$session['_check_evidence'];
                $intent=$evidence['intent'];
                $session['_gameplay_event']=(new AF_ACS_GameplayEvent($event,AF_ACS_GameplayEventKind::Check,$operation,
                    $session['id'],$intent['encounter_id'],null,$intent['initiator_uid'],[$intent['entity_id']],
                    $intent['gameplay_pin'][AF_ACS_GameplayPolicy::FIELD],$intent['state_revision'],$evidence,[],
                    AF_ACS_EventAudience::from($session['_command_result']['audience']),time(),
                    intentId:$intent['intent_id'],executorId:$intent['entity_id'],
                    definition:new AF_ACS_ActionDefinitionRef(...$intent['definition']),
                    audienceIds:$session['_command_result']['audience_ids'],rulesRevision:$intent['gameplay_pin']['rules_revision']??null))->record();
                return $session;
            });
        return $this->project($result,$uid);
    }

    private function execute(array $session,array $request,string $operation): array
    {
        $sid=$session['id'];$eid=$request['encounter_id'];$uid=$request['actor_uid'];$id=$request['entity_id'];
        if ($session['status']!=='active' || ($this->repo->episodeMode($session['tid'])['mode']??null)==='normal'
            || !af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $this->repo->assertNoncombatWindow($sid);
        $encounter=$eid===null?null:($this->repo->encounter($sid,$eid,true)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE'));
        if ($encounter!==null && ($encounter['status']!=='preparation' || !$this->repo->participantExists($eid,$id))) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $actionCatalog=new AF_ACS_ActionCatalog($this->repo,$this->access);
        $action=$encounter===null?$actionCatalog->globalAction($request['action_key']):$actionCatalog->pinned($encounter,$request['action_key']);
        if ($action->reference->fingerprint!==$request['definition_fingerprint']
            || !$action->data['enabled'] || !in_array($encounter===null?'session':'encounter',$action->data['contexts'],true)
            || $action->data['target']!=='self' || $action->mode===AF_ACS_ExecutionMode::Post) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $gm=AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid);
        $grant=$this->repo->controllerFor($sid,$id,$uid);
        if (($action->mode===AF_ACS_ExecutionMode::Gm && !$gm) || ($action->mode===AF_ACS_ExecutionMode::Immediate && !$grant)) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $entity=$this->repo->entity($sid,$id);
        if (!$entity || $entity['kind']!=='character' || $entity['life_state']!=='active') throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        $this->repo->assertEpisodeCharacterOwner($entity,true);
        $pin=AF_ACS_GameplayPolicy::pin($session,$encounter);
        $revision=array_intersect_key($entity,['entity_version'=>true,'state_version'=>true]);
        $eventScope=$encounter===null?[]:$this->repo->sequenceCheckEvent($session,$encounter);
        $context=new AF_ACS_OperationContext($uid,$id,$entity['owner_uid'],$gm,$sid,$eid,null,$pin,$revision,[],
            $grant?AF_ACS_AuthorizationService::controlProof($grant):'gm');
        $intent=new AF_ACS_Intent($operation,$gm && $action->mode===AF_ACS_ExecutionMode::Gm?AF_ACS_IntentSource::Gm:AF_ACS_IntentSource::Player,
            'noncombat.check',$action->mode,$context,$action->reference,[$id],[]);
        $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
        $audienceIds=$audience===AF_ACS_EventAudience::Personal?[$entity['owner_uid']]:[];
        $subject='entity:'.$id;
        if ($audience===AF_ACS_EventAudience::Group) {
            if ($encounter===null || (!$gm && (!$grant || isset($grant['control_overlay'])))) throw new RuntimeException('ACS_CHECK_GROUP_UNAVAILABLE');
            $group=AF_ACS_Cooperation::checkGroup($entity,$action->data,$id);
            $audienceIds=[$group];
            $subject='group:'.$group;
        }
        [$costs,$effects]=$this->resourceOperations($action,$id,$pin);
        $resourceState=($costs || array_filter($effects))?$this->repo->checkResourceState($session,$entity):null;
        if ($resourceState!==null) {
            foreach ($effects+['success'=>[],'failure'=>[]] as $operations) {
                AF_ACS_Effects::simulate($resourceState,['actor_id'=>$id,'costs'=>$costs,'effects'=>$operations]);
            }
        }
        $configuration=AF_ACS_GameplayPolicy::configuration($encounter??$session);
        $policy=AF_ACS_CheckPolicy::fromConfiguration($configuration['check_policy']??null);
        $competence=(new AF_ACS_CheckPreviewService($this->repo,$this->access))->episodeCompetence($action->check,$entity,$encounter);
        $prepared=$policy->preview($action->check,new AF_ACS_CheckFacts($action->reference,true),$competence,$audience,$pin,$revision);
        if ($prepared->outcome!==AF_ACS_OutcomeKind::Eligible) throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');

        $conditions=$action->data['retry']==='conditions_changed'
            ? [$entity['state_version'],$competence?->learnedRank->value,$competence?->effective,$pin['rules_revision']??null]
            : [];
        $identity=hash('sha256',AF_ACS_Repository::json([$sid,$eid,$subject,$action->reference->record(),$conditions]));
        $this->repo->claimCheckAttempt($session,$encounter,$uid,$identity,$operation);
        $sample=$action->check->kind===AF_ACS_CheckKind::Probabilistic?(new AF_ACS_RandomSource)->reaction():null;
        $degree=$sample===null?'success':$policy->classify($prepared,$sample['u']);
        $outcomes=array_column($action->check->degrees,'outcome','key');
        $succeeded=($outcomes[$degree]??$degree)==='success';
        $changes=[];$applied=[];
        if ($resourceState!==null) {
            $simulation=AF_ACS_Effects::simulate($resourceState,['actor_id'=>$id,'costs'=>$costs,'effects'=>$effects[$degree]??[]]);
            $changes=$this->repo->confirmCheckResources($session,$entity,$simulation);
            $applied=$simulation->serverTrace()['events'];
        }
        $session['_check_evidence']=['intent'=>$intent->record($operation),'definition'=>$action->data,'attempt_identity'=>$identity,
            'check_policy'=>$prepared->definition->policyVersion,'sample'=>$sample,'probability'=>$prepared->probability,'degree'=>$degree,
            'outcome'=>$succeeded?AF_ACS_OutcomeKind::Succeeded->value:AF_ACS_OutcomeKind::Failed->value,'costs'=>array_map(static fn(AF_ACS_OperationCost $cost)=>$cost->record(),$action->costs),
            'consequences'=>$applied,'resource_changes'=>$changes];
        $session['_command_result']=['audience'=>$audience->value,'audience_ids'=>$audienceIds,'degree'=>$degree,'succeeded'=>$succeeded]+$eventScope;
        return $session;
    }

    private function resourceOperations(AF_ACS_ActionDefinition $action,string $entity,array $pin): array
    {
        $r3=$pin[AF_ACS_GameplayPolicy::FIELD]===AF_ACS_GameplayPolicy::R3;
        foreach ($action->data['capabilities'] as $capability) {
            if ($capability!=='acs.health' && !($r3 && $capability==='acs.session_energy')) throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        $costs=[];
        foreach ($action->costs as $cost) {
            if ($cost->kind===AF_ACS_CostKind::Token) throw new RuntimeException('ACS_BALANCE_DEBIT_UNAVAILABLE');
            if (!$r3 || $cost->kind!==AF_ACS_CostKind::Ep || $cost->resource!==null) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            $costs[]=['kind'=>'ep','amount'=>$cost->amount];
        }
        $effects=[];
        foreach ($action->data['consequences'] as $degree=>$operations) {
            $effects[$degree]=[];
            foreach ($operations as $operation) {
                if (in_array($operation['kind'],['balance_debit','balance_refund'],true)) throw new RuntimeException('ACS_BALANCE_DEBIT_UNAVAILABLE');
                if (!is_int($operation['amount']??null) || isset($operation['key'])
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
        return [$costs,$effects];
    }

    public function history(string $sid,string $tid,string $eventId): array
    {
        $uid=$this->access->uid();
        $view=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid);
        if ($view['session']['tid']!==$tid) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        $event=$this->repo->event(AF_ACS_Repository::integer($eventId));
        if (!$event || (string)$event['session_id']!==$sid || $event['event_type']!=='check.execute'
            || !hash_equals($event['content_hash'],hash('sha256',$event['payload_json']."\n".$event['visibility_json']))) return [];
        $record=json_decode($event['payload_json'],true,64,JSON_THROW_ON_ERROR)['gameplay_event']??null;
        if (!is_array($record) || ($record['event_id']??null)!==$eventId) return [];
        $operation=$this->repo->boundary($record['operation_key'],$sid);
        if (!$operation || $operation['event_id']!==$eventId) return [];
        $gm=AF_ACS_AuthorizationService::sessionGm($view['session'],$this->repo->roles($sid,$uid),$uid);
        if ($gm && $record["audience"]!==AF_ACS_EventAudience::Internal->value) {
            return ['event_id'=>$eventId]+array_intersect_key($record['result'],['probability'=>true,'sample'=>true,'outcome'=>true,'degree'=>true]);
        }
        return $this->project($operation,$uid);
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
