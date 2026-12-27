<?php
if(!defined('IN_MYBB')){die('No direct access');}
require_once __DIR__.'/BuilderService.php';
require_once __DIR__.'/../Infrastructure/RandomSource.php';
require_once __DIR__.'/../Domain/OperationCost.php';

/** Preparation only: immutable attempts/tape and quota, never a combat commit. */
final class AF_ACS_SealService
{
    public function __construct(private AF_ACS_EncounterRepository $repo,private AF_ACS_SessionAccess $access,private ?AF_ACS_RandomSource $random=null){}
    private function draft(string $id):array
    {
        (new AF_ACS_DraftService($this->repo,$this->access))->restore($id);
        return $this->repo->draft($id,$this->access->uid())??throw new RuntimeException('ACS_DRAFT_UNAVAILABLE');
    }
    private function scope(array $draft):array
    {
        return (new AF_ACS_BuilderService($this->repo,$this->access))->context($draft['session_id'],$draft['encounter_id'],$draft['turn_id']);
    }
    private function prepare(array $draft,array $actions):array
    {
        $scope=$this->scope($draft);
        if(!(($scope['encounter_status']==='active'&&$scope['turn']['status']==='pending')||(($scope['mode']??null)==='pre_round'&&$scope['encounter_status']==='preparation')))throw new RuntimeException('ACS_SEAL_TURN_UNAVAILABLE');
        $pin = $this->repo->gameplayPin($draft['session_id'], $draft['encounter_id']);
        $dependencies = json_decode($draft['dependency_json'], true, 64, JSON_THROW_ON_ERROR);
        if (($dependencies['gameplay_pin']['rules_revision'] ?? null) !== ($pin['rules_revision'] ?? null)) {
            throw new RuntimeException('ACS_RULESET_CONFLICT');
        }
        return (new AF_ACS_BuilderService($this->repo,$this->access))->prepare(['session_id'=>$draft['session_id'],'encounter_id'=>$draft['encounter_id'],'turn_id'=>$draft['turn_id'],'scope_token'=>$scope['scope_token'],'actions'=>$actions,'scenario'=>'hit'],$draft['id']);
    }
    private function actions(array $draft):array{return json_decode($draft['mechanics_json'],true,32,JSON_THROW_ON_ERROR)['actions'];}
    public function status(string $id):array{return $this->view($this->draft(AF_ACS_Repository::integer($id)));}
    private function view(array $draft):array
    {
        $audience=new AF_ACS_AudienceService($this->repo,$this->access,$draft['session_id'],$draft['encounter_id']);
        $all=$this->repo->sealRows($draft['id']);$history=[];$active=[];$actions=[];$tape=[];
        foreach($all as $row){$payload=$this->repo->sealPayload($row);$t=$this->repo->sealTape((string)$row['id']);
            if(!hash_equals($payload['tape_hash']??'',hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'tape'=>$t]))))throw new RuntimeException('ACS_SEAL_TAPE_INVALID');
            $known=true;foreach($payload['action']['targets'] as $target)if($audience->knowledge(str_starts_with($payload['action']['ability_key'],'object:')?'object':'entity',$target,$payload['action']['actor_id'])['level']!=='identified')$known=false;
            if($known)$history[]=['id'=>(string)$row['id'],'history_index'=>(int)$row['action_index'],'status'=>$row['status'],'ap_cost'=>(int)$row['ap_cost'],'action'=>$payload['action'],'rolls'=>$t];
            if($row['status']==='sealed'){$active[]=$row;$actions[]=$payload['action'];$tape[]=$t;}
        }
        $result=['schema_version'=>1,'draft_id'=>$draft['id'],'draft_version'=>$draft['draft_version'],'active_count'=>count($active),'history'=>$history,'quota_used'=>$draft['turn_id']==='0'?$this->repo->preRoundQuota($draft):$this->repo->sealQuota($draft['turn_id']),'quota_budget'=>null,'summary'=>null,'confirmed'=>false,'confirmation_hash'=>null,'confirmable'=>false,'changed'=>false,'blocked'=>false,'publication_enabled'=>false,'persistent_combat_state'=>false];
        try{$scope=$this->scope($draft);$result['quota_budget']=$scope['turn']['ap'];$allActions=$this->actions($draft);$result['friendly_fire']=$allActions?$this->prepare($draft,$allActions)['friendly_fire']:AF_ACS_Control::friendlyFire([],[]);$result['friendly_fire']['acknowledged']=!$result['friendly_fire']['required']||(json_decode($draft['dependency_json'],true)['seal']['friendly_fire_confirmation']??null)===$result['friendly_fire']['confirmation_hash'];if(!$active)return $result;
            if(array_slice($this->actions($draft),0,count($actions))!==$actions)throw new RuntimeException('ACS_SEAL_IMMUTABLE');
            $p=$this->prepare($draft,$actions);$dependencies=[];
            foreach($active as $i=>$row){$payload=$this->repo->sealPayload($row);$a=$payload['action'];
                $pin=$p['context']['abilities'][$a['actor_id']][$a['ability_key']]['source_ref']??null;
                if($pin!==$payload['pin'])throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
                $this->repo->verifySealDefinition($draft['session_id'],$row,$payload);
                $owner=AF_ACS_SessionEnergy::poolOwner($p['context']['state'],$a['actor_id']);
                AF_ACS_OperationCost::assertEnergyBinding($payload['cost_plan']??[],$p['context']['state']['session_energy'][$owner]??null);
                $v=$p['prepared'][$i][2];unset($v['session_version'],$v['encounter_version']);ksort($v);$dependencies[]=$v;
            }
            $ordered=$p['ordered'];foreach($ordered as &$a)unset($a['scenario']);unset($a);
            $p['context']=$this->repo->reactionContext($p['context'],$active);
            $resolved=AF_ACS_Resolver::resolve($p['context'],$ordered,$tape,'seal');
            if($this->prepare($draft,$actions)['prepared']!==$p['prepared'])throw new RuntimeException('ACS_SEAL_SUMMARY_CHANGED');
            $latest=$this->repo->draft($draft['id'],$draft['author_uid']);if(!$latest||$latest['draft_version']!==$draft['draft_version'])throw new RuntimeException('ACS_DRAFT_VERSION_CONFLICT');
            $rows=[];
            foreach($resolved->serverPlan()['actions'] as $i=>$step)$rows[]=['sealed_action_id'=>(string)$active[$i]['id'],'actor_id'=>$step['actor_id'],'target_id'=>$step['targets'][0],'ability_key'=>$actions[$i]['ability_key'],'outcome'=>$step['scenario'],'rolls'=>$step['rolls'],'probabilities'=>$step['probabilities'],'costs'=>$step['costs'],'damage'=>$step['allocation']['integer_budget']]+AF_ACS_Resolver::targetSummary($step)+(isset($step['status_evaluations'])?['status_evaluation_hash'=>hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'evaluations'=>$step['status_evaluations']]))]:[]);
            $entities=[];foreach($resolved->serverState()['entities'] as $id=>$e)$entities[]=['entity_id'=>(string)$id,'hp'=>$e['hp'],'max_hp'=>$e['max_hp'],'life_state'=>$e['life_state']];
            $summary=['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,'rng_version'=>'uniform53-v1','label'=>'Запечатанные серверные результаты — ещё не опубликованы','actions'=>$rows,'virtual_entities'=>$entities,'virtual_groups'=>$resolved->serverState()['groups']];
            $summary=array_replace($summary,AF_ACS_BuilderService::visibleState($resolved->serverState(),$p['scope']));
            $dependencyHash=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'dependencies'=>$dependencies]));
            if(isset($resolved->serverPlan()['entity_end_boundaries']))$summary['status_end_hash']=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'boundaries'=>$resolved->serverPlan()['entity_end_boundaries']]));
            if(($spatialHash=AF_ACS_Spatial::summary($resolved->serverInitial()['spatial']??AF_ACS_Spatial::empty(),$resolved->serverState()['spatial']??AF_ACS_Spatial::empty()))!==null)$summary['spatial_hash']=$spatialHash;
        if(($coverHash=AF_ACS_Cover::summary($resolved->serverInitial(),$resolved->serverState()))!==null)$summary['cover_hash']=$coverHash;
        $summary['awareness_hash']=hash('sha256',serialize([$resolved->serverState()['awareness'],$resolved->serverState()['awareness_attempts']]));
            if(!empty($resolved->serverState()['objectives']))$summary['objective_state_hash']=hash('sha256',serialize($resolved->serverState()['objectives']));
        if(!empty(AF_ACS_Cover::legacyObjects($resolved->serverState()['objects'])))$summary['object_state_hash']=hash('sha256',serialize(AF_ACS_Cover::legacyObjects($resolved->serverState()['objects'])));
            if(!empty($resolved->serverState()['summons']))$summary['summon_state_hash']=hash('sha256',serialize($resolved->serverState()['summons']));
            if(array_filter($resolved->serverState()['status_instances']??[],static fn($r)=>isset($r['spec']['upkeep'])||isset($r['grant'])||isset($r['transfer'])))$summary['sustained_state_hash']=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'instances'=>$resolved->serverState()['status_instances']]));
            if(AF_ACS_EffectResponses::has($resolved->serverInitial()))$summary['effect_response_state_hash']=hash('sha256',serialize([$resolved->serverState()['status_instances'],array_map(static fn($e)=>$e['resources'],$resolved->serverState()['entities'])]));
        if(($reactionHash=AF_ACS_Resolver::reactionHash($resolved,$p['context']))!==null)$summary['reaction_hash']=$reactionHash;
            // Preserve the same summary field order as CombatCommitWriter.
            if (isset($resolved->serverPlan()['item_state'])) $summary['item_state_hash']=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'items'=>$resolved->serverPlan()['item_state']]));
            if(($controlHash=AF_ACS_Control::stateHash($resolved->serverState()['status_instances']??[]))!==null)$summary['control_effects_hash']=$controlHash;
            $summary['friendly_fire_hash']=$p['friendly_fire']['confirmation_hash'];
            $mechanical=$summary;unset($mechanical['label']);
            $simulationHash=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'actions'=>$actions,'tape'=>$tape,'summary'=>$mechanical]));
            $confirmation=hash('sha256','acs-confirm-v1'."\n".$dependencyHash."\n".$simulationHash);
            $old=json_decode($draft['dependency_json'],true,32,JSON_THROW_ON_ERROR)['seal']??[];
            $publicSummary=$summary;if(!$p['scope']['can_manage'])foreach(array_keys($publicSummary) as $field)if(str_ends_with($field,'_hash'))unset($publicSummary[$field]);$result['summary']=$publicSummary;$result['dependency_hash']=$dependencyHash;$result['simulation_hash']=$simulationHash;$result['confirmation_hash']=$confirmation;
            $result['changed']=isset($old['simulation_hash'])&&($old['simulation_hash']!==$simulationHash||($old['dependency_hash']??null)!==$dependencyHash);
            $result['confirmable']=count($actions)===count($this->actions($draft));$result['confirmed']=$result['confirmable']&&$draft['confirmation_hash']!==null&&hash_equals($draft['confirmation_hash'],$confirmation)&&(!$p['friendly_fire']['required']||($old['friendly_fire_confirmation']??null)===$p['friendly_fire']['confirmation_hash']);
        }catch(Throwable $e){$result['blocked']=true;$result['reason']=AF_ACS_BuilderService::message($e);if($code=AF_ACS_GameplayPolicy::diagnostic($e))$result['code']=$code;if(str_starts_with($e->getMessage(),'ACS_BEHAVIOR_'))$result['behavior']=['status'=>$e->getMessage()==='ACS_BEHAVIOR_UNSUPPORTED'?'UNSUPPORTED':'BLOCKED','code'=>$e->getMessage()];}
        return $result;
    }
    public function command(string $op,array $input):array
    {
        $this->access->csrf();
        if(!in_array($op,['seal','cancel_tail','confirm','prepare_reactions'],true)||array_diff(array_keys($input),['draft_id','expected_draft_version','operation_key','confirmation_hash','friendly_fire_confirmation']))throw new RuntimeException('ACS_SEAL_INPUT_INVALID');
        $draft=$this->draft(AF_ACS_Repository::integer($input['draft_id']??null));
        $key=$input['operation_key']??null;if(!is_string($key)||!preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$key))throw new RuntimeException('ACS_OPERATION_KEY_REQUIRED');
        $request=['schema_version'=>1,'op'=>$op,'author_uid'=>$this->access->uid(),'session_id'=>$draft['session_id'],'draft_id'=>$draft['id'],'expected_draft_version'=>AF_ACS_Repository::integer($input['expected_draft_version']??null,'18446744073709551614'),'operation_key'=>$key];
        if(isset($input['friendly_fire_confirmation'])&&$input['friendly_fire_confirmation']!==''){$ff=$input['friendly_fire_confirmation'];if(!is_string($ff)||!preg_match('/\A[a-f0-9]{64}\z/D',$ff))throw new RuntimeException('ACS_SEAL_INPUT_INVALID');$request['friendly_fire_confirmation']=$ff;}
        if($op==='cancel_tail')$request['reason']='author_cancel_tail';
        if($op==='confirm'){$h=$input['confirmation_hash']??null;if(!is_string($h)||!preg_match('/\A[a-f0-9]{64}\z/D',$h))throw new RuntimeException('ACS_SEAL_INPUT_INVALID');$request['confirmation_hash']=$h;}
        return $this->repo->sealCommand($request,function($d)use($op){
            $this->draft($d['id']);$s=$this->scope($d);if(!(($s['encounter_status']==='active'&&$s['turn']['status']==='pending')||(($s['mode']??null)==='pre_round'&&$s['encounter_status']==='preparation')))throw new RuntimeException('ACS_SEAL_TURN_UNAVAILABLE');
            if($op!=='cancel_tail') {
                foreach($this->actions($d) as $a)if(isset($a['parameters']['prepared_items'])){global $db;$uid=(int)$this->access->uid();$owner=(int)$this->repo->entity($d['session_id'],$a['actor_id'])['owner_uid'];if($owner!==$uid)throw new RuntimeException('INV_SPENDING_NOT_AUTHORIZED');AF_ACS_ItemActionService::reader($db,$uid,$d['session_id'],$a['actor_id'],'ordinary')->fence($owner,$uid);}
                foreach($this->actions($d) as $a)if(AF_ACS_ItemActionService::isItem($a['ability_key'])){global $db;$uid=(int)$this->access->uid();$owner=(int)$this->repo->entity($d['session_id'],$a['actor_id'])['owner_uid'];$category=$owner===$uid?'ordinary':(str_starts_with($a['ability_key'],'item:consume:')?'item_consume':'equipment_change');AF_ACS_ItemActionService::reader($db,$uid,$d['session_id'],$a['actor_id'],$category)->fence($owner,$uid);}
                $this->prepare($d,$this->actions($d));
            }
        },function($d,$operation)use($op,$request){
            $actions=$this->actions($d);$ffAck=null;if(in_array($op,['seal','confirm'],true)){
                $ff=$this->prepare($d,$actions)['friendly_fire'];$oldAck=json_decode($d['dependency_json'],true)['seal']['friendly_fire_confirmation']??null;
                $ffAck=$request['friendly_fire_confirmation']??$oldAck;if($ff['required']&&$ffAck!==$ff['confirmation_hash'])throw new RuntimeException('ACS_FRIENDLY_FIRE_CONFIRMATION_REQUIRED');
            }
            $actions=$this->actions($d);$active=$this->repo->sealRows($d['id'],true);
            if($op==='seal'){
                if(count($actions)<=count($active))throw new RuntimeException('ACS_SEAL_NOTHING_TO_APPEND');
                $p=$this->prepare($d,$actions);
                foreach($active as $i=>$row){$old=$this->repo->sealPayload($row);if(($actions[$i]??null)!==$old['action'])throw new RuntimeException('ACS_SEAL_IMMUTABLE');$a=$old['action'];if($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['source_ref']!==$old['pin'])throw new RuntimeException('ACS_SEAL_PIN_CHANGED');$this->repo->verifySealDefinition($d['session_id'],$row,$old);}
                AF_ACS_EffectResponses::requests($p['context'],array_map(static fn($i,$a)=>['id'=>'preflight-'.$i,'action'=>$a],array_keys($actions),$actions));
                $energy=$p['context']['state']['session_energy']??null;
                $energyAtAction=[];
                if ($energy!==null) {
                    foreach ($actions as $position=>$action) {
                        $actor=$action['actor_id'];
                        $plan=$p['action_costs'][$position]??($p['context']['action_abilities'][$position]
                            ??$p['context']['abilities'][$actor][$action['ability_key']])['costs'];
                        $owner=AF_ACS_SessionEnergy::poolOwner($p['context']['state'],$actor);
                        $energyAtAction[$position]=$owner===null?null:$energy[$owner];
                        $energyPlan=AF_ACS_OperationCost::plan($plan,[],$energyAtAction[$position],true);
                        if (isset($energyPlan['energy'])) $energy[$owner]['current']=$energyPlan['energy']['remaining'];
                        if (isset($active[$position])
                            && ($this->repo->sealPayload($active[$position])['cost_plan']['energy']??null)!==($energyPlan['energy']??null)) {
                            throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
                        }
                    }
                }
                $used=$d['turn_id']==='0'?$this->repo->preRoundQuota($d):$this->repo->sealQuota($d['turn_id']);$cost=0;$costs=[];
                foreach(array_slice($actions,count($active)) as $offset=>$a){$c=$p['action_costs'][count($active)+$offset]??($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['costs']??null);
                    $ap=is_array($c)?array_values(array_filter($c,static fn($cost)=>$cost['kind']==='ap')):[];if(count($ap)!==1||(!AF_ACS_ObjectInteraction::isAction($a['ability_key'])&&!isset($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['prepared_action'])&&!isset($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['granted_use'])&&count(array_filter($c,static fn($entry)=>$energy===null || !in_array($entry['kind'],['resource','ep'],true)
                        || ($entry['kind']==='resource' && ($entry['resource']??null)!=='ep')))!==1)||!is_int($ap[0]['amount'])||($ap[0]['amount']<0||$ap[0]['amount']===0&&$a['ability_key']!=='participation:surrender'
                        && !(isset($p['context']['state']['individual_ap']) && (str_starts_with($a['ability_key'],'item:consume:')
                            || ($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['permanent_pet_action']['operation']??null)==='recall'))))throw new RuntimeException('ACS_SEAL_ZERO_AP_UNSUPPORTED');$cost+=$ap[0]['amount'];$costs[]=$ap[0]['amount'];}
                foreach(array_slice($actions,count($active)) as $a)if($a['ability_key']==='participation:surrender'){
                    foreach($this->repo->turnSealedActions($d['turn_id']) as $past)if((string)$past['actor_entity_id']===$a['actor_id']&&(json_decode($past['payload_json'],true)['action']['ability_key']??null)==='participation:surrender')throw new RuntimeException('ACS_SURRENDER_SEAL_LIMIT');
                }
                $individual=$p['context']['state']['individual_ap']??null;
                if ($individual===null) {
                    if($used+$cost>$p['scope']['turn']['ap'])throw new RuntimeException('ACS_SEAL_QUOTA_EXHAUSTED');
                } else {
                    $quota=$d['turn_id']==='0'?[$actions[0]['actor_id']=>$used]:$this->repo->individualSealQuota($d['turn_id']);
                    $state = $p['context']['state'];
                    foreach ($quota as $executor=>$spent) {
                        $payer = AF_ACS_IndividualAP::payer($state,(string)$executor);
                        if ($payer !== null && $payer !== (string)$executor) {
                            $quota[$payer] = (int)($quota[$payer]??0) + (int)$spent;
                            unset($quota[$executor]);
                        }
                    }
                    if ($d['turn_id']==='0' && isset($individual[$actions[0]['actor_id']])) {
                        // The pre-round ledger already includes published seals. Compare the seal quota against the full cap.
                        $individual[$actions[0]['actor_id']]['ap']['current']=$individual[$actions[0]['actor_id']]['ap']['maximum'];
                    }
                    foreach(array_slice($actions,count($active)) as $index=>$a) {
                        $payer=AF_ACS_IndividualAP::payer($state,$a['actor_id']) ?? $a['actor_id'];
                        $quota[$payer]=(int)($quota[$payer]??0)+$costs[$index];
                        if ($quota[$payer]>($individual[$payer]['ap']['current']??0)) throw new RuntimeException('ACS_SEAL_QUOTA_EXHAUSTED');
                    }
                }
                $history=$this->repo->sealRows($d['id']);if(count($history)+count($actions)-count($active)>200)throw new RuntimeException('ACS_SEAL_HISTORY_LIMIT');$next=$history?(int)end($history)['action_index']+1:0;
                $query=new AF_ACS_QueryService($this->repo,$this->access);$definitions=[];$statusIndexes=[];
                $encounter=$this->repo->encounter($d['session_id'],$d['encounter_id']);
                foreach(array_slice($actions,count($active)) as $a){
                    $position=count($active)+count($definitions);$definitions[]=$p['definitions'][$position]??$query->sealDefinition($d['session_id'],$a['actor_id'],$a['ability_key'],$encounter);
                    $indexes=[];foreach($a['targets'] as $target)$indexes[$target]=(AF_ACS_ObjectInteraction::isAction($a['ability_key'])||str_starts_with($a['ability_key'],'spatial:')||str_starts_with($a['ability_key'],'cover:')||str_starts_with($a['ability_key'],'participation:')||isset($p['context']['abilities'][$a['actor_id']][$a['ability_key']]['spatial_effect']))?[]:AF_ACS_Resolver::statusRollIndexes($p['context'],$a['actor_id'],$target,$p['context']['abilities'][$a['actor_id']][$a['ability_key']]);$statusIndexes[]=count($a['targets'])===1?array_values($indexes)[0]:$indexes;
                }
                $items=new AF_ACS_ItemActionService($this->repo,$this->access);$protected=[];
                foreach ($definitions as $i=>&$definition) if (isset($definition['item_action'])) {
                    $spec=&$definition['item_action'];$a=$actions[count($active)+$i];
                    $itemKey='acs:item:reserve:'.$d['id'].':'.($next+$i);
                    if ($spec['operation']!=='consume' && isset($spec['outgoing_item_id'])) {
                        $old=$spec['outgoing_reservation']??$protected[$a['actor_id']]??null;
                        if (!$old) $old=$items->reserve(['item_id'=>$spec['outgoing_item_id']],$d['session_id'],$a['actor_id'],$itemKey.':old');
                        $spec['outgoing_reservation']=$old;$protected[$a['actor_id']]=$old;
                    }
                    $spec['reservation']=$items->reserve($spec,$d['session_id'],$a['actor_id'],$itemKey);
                    $spec['snapshot_id']=$this->repo->sealItemSnapshot($d,$definition);
                    unset($spec);
                }unset($definition);
                foreach($definitions as $i=>&$definition)if(($definition['object_interaction']['tool']['mode']??null)==='consumes'){$tool=&$definition['object_interaction']['tool'];$tool['reservation']=$items->reserve($tool,$d['session_id'],$actions[count($active)+$i]['actor_id'],'acs:tool:reserve:'.$d['id'].':'.($next+$i));unset($tool);}unset($definition);
                foreach($definitions as $i=>&$definition)if(!empty($definition['prepared_items']))$definition['prepared_items']=(new AF_ACS_PreparedItemService($this->repo,$this->access))->reserve($d,$actions[count($active)+$i],$definition['prepared_items'],'acs:prepared:reserve:'.$d['id'].':'.($next+$i));unset($definition);
                // Everything above is deterministic preflight. Once drawn, all tape/quota persists even if simulation is blocked.
                foreach(array_slice($actions,count($active)) as $i=>$a){
                    $ability=$p['context']['abilities'][$a['actor_id']][$a['ability_key']];
                    $position = count($active)+$i;
                    $costPlan = AF_ACS_OperationCost::plan($p['action_costs'][$position] ?? ($p['context']['action_abilities'][$position]??$ability)['costs'], $definitions[$i], $energyAtAction[$position]??null, $energy!==null);
                    $this->repo->appendSeal($d,$a,$definitions[$i],$ability['source_ref'],$costs[$i],$operation,$next+$i,(isset($ability['prepared_action'])||($ability['no_random']??false))?AF_ACS_PreparedAction::TAPE:($this->random??new AF_ACS_RandomSource)->action($statusIndexes[$i]),$p['intents'][$position],$costPlan);
                }
            }elseif($op==='cancel_tail'){
                if(!$active)throw new RuntimeException('ACS_SEAL_NOTHING_TO_CANCEL');$last=end($active);$this->repo->cancelSeal((string)$last['id']);(new AF_ACS_PreparedItemService($this->repo,$this->access))->cancelSeal($d,$last);
                (new AF_ACS_ItemActionService($this->repo,$this->access))->cancel($d,$last,count($active)===1);(new AF_ACS_ObjectInteractionService($this->repo,$this->access))->cancel($d,$last);array_splice($actions,count($active)-1,1);
                $d['mechanics_json']=AF_ACS_Repository::json(['schema_version'=>1,'actions'=>$actions]);
            }
            if($op==='prepare_reactions')$p=$this->prepare($d,$actions);
            if(in_array($op,['seal','prepare_reactions'],true)){$this->repo->prepareReactionRolls($d,$p['context'],$this->random??new AF_ACS_RandomSource);}
            $view=$this->view($d);$confirmation=null;
            if($op==='confirm'){
                if($view['blocked']||!$view['confirmable']||$view['confirmation_hash']===null||!hash_equals($view['confirmation_hash'],$request['confirmation_hash']))throw new RuntimeException('ACS_SEAL_SUMMARY_CHANGED');
                $confirmation=$view['confirmation_hash'];
            }
            $hashes=array_intersect_key($view,array_flip(['dependency_hash','simulation_hash']));
            if($ffAck!==null)$hashes['friendly_fire_confirmation']=$ffAck;
            $saved=$this->repo->projectSeal($d,$actions,$hashes,$confirmation);
            $view['draft_version']=$saved['draft_version'];$view['confirmed']=$confirmation!==null;
            return $view;
        });
    }
}
