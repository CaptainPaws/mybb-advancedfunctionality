<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/EncounterService.php';
require_once __DIR__.'/AudienceService.php';
require_once __DIR__.'/CheckTargets.php';
require_once __DIR__.'/../Presentation/CheckLabels.php';
require_once __DIR__.'/../Domain/ActionDefinition.php';
require_once __DIR__.'/../Infrastructure/Adapters/KnowledgeBaseAdapter.php';

/** Definition acquisition and GM authoring. Execution uses the matching immutable reference. */
final class AF_ACS_ActionCatalog
{
    public function __construct(private AF_ACS_EncounterRepository $repo, private AF_ACS_SessionAccess $access) {}

    public function globalAction(string $key): AF_ACS_ActionDefinition
    {
        $dto=(new AF_ACS_KnowledgeBaseAdapter)->readDefinition('arpg_mechanics',$key,(int)$this->access->uid());
        $rules=$dto['data']['definition']??[];
        $entry=$rules['entries'][0]??[];
        if (empty($dto['ready']) || ($rules['service_kind']??null)!==AF_ACS_ActionDefinition::TYPE
            || count($rules['entries']??[])!==1 || ($entry['key']??null)!==$key
            || ($entry['version']??null)!==($entry['action']['version']??null)
            || ($entry['action']['key']??null)!==$key) {
            throw new RuntimeException('ACS_ACTION_DEFINITION_UNAVAILABLE');
        }
        return new AF_ACS_ActionDefinition($entry['action'],$dto['definition_version']['fingerprint']);
    }

    public function pinned(array $encounter, string $key): AF_ACS_ActionDefinition
    {
        $pin=$this->repo->pinnedAction($encounter,$key);
        return new AF_ACS_ActionDefinition($pin['definition'],$pin['fingerprint']);
    }

    public function choices(string $sid,string $tid,?string $eid,string $actor,?string $globalKey=null): array
    {
        $actor=AF_ACS_Repository::integer($actor);
        $uid=$this->access->uid();
        $view=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid);
        $session=$view['session'];
        $gm=AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid);
        $grant=$this->repo->controllerFor($sid,$actor,$uid);
        $entity=$this->repo->entity($sid,$actor);
        if ($session['tid']!==$tid || !$entity || $entity['kind']!=='character' || (!$grant && !$gm)) {
            throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        }
        $this->repo->assertEpisodeCharacterOwner($entity);
        $encounter=$eid===null?null:$this->repo->encounter($sid,$eid);
        if ($eid!==null && (!$encounter || !$this->repo->canJoinCheck($eid,$actor))) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
        $config=AF_ACS_GameplayPolicy::configuration($encounter??$session);
        $keys=$eid===null?($globalKey===null?[]:[self::key($globalKey)]):array_keys($config[AF_ACS_EpisodeRules::FIELD]['actions']??[]);
        if ($eid!==null && $globalKey!==null) $keys=array_values(array_intersect($keys,[self::key($globalKey)]));
        $locale=AF_ACS_CheckLabels::locale();
        $audiences=$eid===null?null:new AF_ACS_AudienceService($this->repo,$this->access,$sid,$eid);
        $pin=AF_ACS_GameplayPolicy::pin($session,$encounter);
        $items=[];
        foreach ($keys as $key) {
            try {
                $action=$encounter===null?$this->globalAction((string)$key):$this->pinned($encounter,(string)$key);
                $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
                if ($audience===AF_ACS_EventAudience::Internal) continue;
                if ($audience===AF_ACS_EventAudience::Group && (($action->data['group_actor']??null)!==$actor
                    || (!$gm && (!$grant || isset($grant['control_overlay']))))) continue;
                if (!$gm && ($audience===AF_ACS_EventAudience::Gm
                    || ($audience===AF_ACS_EventAudience::Personal && $entity['owner_uid']!==$uid)
                    || ($audience===AF_ACS_EventAudience::Group && (!$audiences || !$audiences->allows($audience,[$entity['control_group_id']]))))) continue;
                if (!$action->data['enabled'] || !in_array($encounter===null?'session':'encounter',$action->data['contexts'],true)
                    || $action->check->gameplayPolicyVersion!==$pin[AF_ACS_GameplayPolicy::FIELD]
                    || ($action->mode===AF_ACS_ExecutionMode::Gm && !$gm)
                    || ($action->mode!==AF_ACS_ExecutionMode::Gm && !$grant)) continue;
                $items[]=['key'=>$action->reference->key,'fingerprint'=>$action->reference->fingerprint,
                    'name'=>$action->data['name'][$locale],'description'=>$action->data['description'][$locale],
                    'category'=>$action->data['category'],'target_kind'=>$action->data['target'],'mode'=>$action->mode->value];
            } catch (DomainException|RuntimeException) {
                continue;
            }
        }
        return ['session_version'=>$session['session_version'],'items'=>$items];
    }

    public function preview(string $sid,string $tid,?string $eid,string $actor,string $key,?string $targetId=null,?string $targetVersion=null, ?string $implantItem=null, ?string $implantSlot=null): array
    {
        $visible=$this->choices($sid,$tid,$eid,$actor,$key);
        $selected=$visible['items'][0]??null;
        if ($selected===null) throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        $uid=$this->access->uid();
        $session=$this->repo->session($sid);
        $encounter=$eid===null?null:$this->repo->encounter($sid,$eid);
        $action=$encounter===null?$this->globalAction($key):$this->pinned($encounter,$key);
        if ($selected['fingerprint']!==$action->reference->fingerprint || $session['session_version']!==$visible['session_version']) {
            throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
        }
        $entity=$this->repo->entity($sid,$actor);
        $roles=$this->repo->roles($sid,$uid);
        $gm=AF_ACS_AuthorizationService::sessionGm($session,$roles,$uid);
        $grant=$this->repo->controllerFor($sid,$actor,$uid);
        $pin=AF_ACS_GameplayPolicy::pin($session,$encounter);
        $context=new AF_ACS_OperationContext($uid,$actor,$entity['owner_uid'],$gm,$sid,$eid,null,$pin,
            array_intersect_key($entity,['entity_version'=>true,'state_version'=>true]),$gm?['noncombat.check.diagnose']:[],
            $grant?AF_ACS_AuthorizationService::controlProof($grant):'gm');
        $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
        $ids=match ($audience) {
            AF_ACS_EventAudience::Group=>[$entity['control_group_id']],
            AF_ACS_EventAudience::Personal=>[$entity['owner_uid']],
            default=>[],
        };
        $targetKind=$action->data['target'];
        $targets=(new AF_ACS_CheckTargets($this->repo,$this->access))->choices($session,$encounter,$entity,$targetKind,$gm);
        $target=$targetKind==='self'?$actor:null;
        foreach ($targets as $option) {
            if ($option['id']===$targetId && $option['version']===$targetVersion) $target=$targetId;
        }
        if ($target===null) return ['view'=>null,'can_execute'=>false,'costs'=>[],'targets'=>$targets];
        $intent=new AF_ACS_Intent('preview:'.$actor,AF_ACS_IntentSource::Builder,'noncombat.check',$action->mode,
            $context,$action->reference,[$target],[]);
        require_once __DIR__.'/CheckPreviewService.php';
        require_once __DIR__.'/CheckOwnerCosts.php';
        require_once __DIR__.'/ImplantProcedures.php';
        try {
            $this->repo->assertNoncombatWindow($sid);
            $implants = (new AF_ACS_ImplantProcedures($this->repo))->plan($action,$entity,$uid,false,
                $implantItem === null ? null : (int)AF_ACS_Repository::integer($implantItem,'4294967295'),$implantSlot);
            $costs=(new AF_ACS_CheckOwnerCosts($this->repo,$this->access))->inventoryPlan($action,$sid,$entity,$uid,false);
        } catch (AF_ACS_ImplantSelection $selection) {
            return ['view'=>null,'can_execute'=>false,'costs'=>[],'targets'=>[],'implant_options'=>$selection->options,
                'implant_label'=>AF_ACS_CheckLabels::text(isset($selection->options['items']) ? 'implant_choose_item' : 'implant_choose_slot')];
        } catch (RuntimeException|DomainException) {
            return ['view'=>['title'=>$selected['name'],'available'=>false,'reason'=>AF_ACS_CheckLabels::text('unavailable')],
                'can_execute'=>false,'costs'=>[],'targets'=>$targetKind==='self'?[]:$targets];
        }
        $result=(new AF_ACS_CheckPreviewService($this->repo,$this->access))->episode(
            $intent,$action->check,new AF_ACS_CheckFacts($action->reference,true,$costs['facts']),$action->data['name'],$audience,$ids,$gm);
        // Never pass the evaluator's server result or the intent through HTTP.
        if ($result['view']===null) return ['view'=>null,'can_execute'=>false,'costs'=>[]];
        $ready=($result['view']['available']??false) && $session['status']==='active'
            && ($encounter===null || $encounter['status']==='preparation');
        $implantPreview = [];
        if ($implants) {
            $changes = [];
            foreach ($implants as $degree=>$plan) {
                $item = af_kb_arpg_acs_lookup('arpg_item',$plan['key']);
                $changes[$degree] = ['title'=>$item ? af_kb_pick_text($item,'title') : '',
                    'position'=>$plan['position_labels'][AF_ACS_CheckLabels::locale()] ?? $plan['position'],
                    'position_capacity'=>$plan['position_capacity'],'position_used'=>$plan['position_used'],
                    'before'=>$plan['load_before'],'after'=>$plan['load_after'],'capacity'=>$plan['capacity'],
                    'warning'=>$plan['overload'] ? AF_ACS_CheckLabels::text('implant_overload') : ''];
            }
            $implantPreview = ['implant_changes'=>array_values($changes),'implant_confirmation'=>AF_ACS_ImplantProcedures::fingerprint($implants)];
        }
        return $implantPreview + ['view'=>$result['view'],'definition'=>$selected,'session_version'=>$visible['session_version'],
            'costs'=>array_map(static fn(AF_ACS_OperationCost $cost)=>[
                'label'=>AF_ACS_CheckLabels::text('cost_'.$cost->kind->value),'amount'=>$cost->amount,
            ],$action->costs),'target'=>$target,'targets'=>$targetKind==='self'?[]:$targets,
            'can_execute'=>$ready && $action->mode!==AF_ACS_ExecutionMode::Post,
            'can_seal'=>$ready && $action->mode===AF_ACS_ExecutionMode::Post && $entity['owner_uid']===$uid
                && $grant!==null && !isset($grant['control_overlay'])];
    }

    private static function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{0,63}\z/D',$value)) throw new RuntimeException('ACS_ACTION_DEFINITION_INVALID');
        return $value;
    }

    public function previewTemplate(string $sid,string $eid,string $tid,string $key,string $template,array $overrides): array
    {
        $this->access->csrf();
        $session=(new AF_ACS_SessionService($this->repo,$this->access))->view($sid)['session'];
        $encounter=$this->repo->encounter($sid,$eid)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
        $uid=$this->access->uid();
        if ($session['tid']!==$tid || $encounter['status']!=='preparation'
            || !AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid)) {
            throw new RuntimeException('ACS_GM_REQUIRED');
        }
        $source=$this->globalAction(self::key($template));
        $key=self::key($key);
        $definition=$this->templateDefinition($source,$key,$overrides);
        $locale=AF_ACS_CheckLabels::locale();
        return ['key'=>$key,'template'=>$template,'fingerprint'=>$source->reference->fingerprint,'overrides'=>$overrides,
            'name'=>$definition['name'][$locale],'description'=>$definition['description'][$locale],
            'session_version'=>$session['session_version'],'encounter_version'=>$encounter['encounter_version']];
    }

    private function templateDefinition(AF_ACS_ActionDefinition $template,string $key,array $overrides): array
    {
        if (!$template->data['gm_template'] || !$template->data['enabled']
            || array_diff(array_keys($overrides),['name','description','icon','enabled','group_actor'])) {
            throw new RuntimeException('ACS_ACTION_TEMPLATE_OVERRIDE_INVALID');
        }
        $data=array_replace($template->data,$overrides,['key'=>$key,'gm_template'=>false,'contexts'=>['encounter']]);
        return (new AF_ACS_ActionDefinition($data,$template->reference->fingerprint))->data;
    }

    public function createLocal(string $sid, string $eid, string $tid, array $input): array
    {
        $this->access->csrf();
        $operation=$input['operation_key']??'';
        if (!is_string($operation) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$operation)) throw new RuntimeException('ACS_OPERATION_KEY_REQUIRED');
        $uid=$this->access->uid();
        $overrides=$input['overrides']??[];
        if (!is_array($overrides) || array_diff(array_keys($overrides),['name','description','icon','enabled','group_actor'])) {
            throw new RuntimeException('ACS_ACTION_TEMPLATE_OVERRIDE_INVALID');
        }
        $request=['schema_version'=>1,'session_id'=>$sid,'encounter_id'=>$eid,'actor_uid'=>$uid,
            'expected_version'=>AF_ACS_Repository::integer($input['expected_version']??null),
            'encounter_version'=>AF_ACS_Repository::integer($input['encounter_version']??null),
            'key'=>self::key($input['key']??null),
            'template'=>isset($input['template'])?self::key($input['template']):null,
            'template_fingerprint'=>$input['template_fingerprint']??null,
            'template_confirmed'=>($input['template_confirmed']??false)===true,
            'record'=>$input['record']??null,'overrides'=>$overrides];
        if ($request['template']===null) unset($request['template_fingerprint'],$request['template_confirmed']);
        $authorize=function (array $session) use ($sid,$tid,$uid): void {
            (new AF_ACS_EncounterService($this->repo,$this->access))->context($sid,$tid);
            if (!AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid)) throw new RuntimeException('ACS_GM_REQUIRED');
        };
        return $this->repo->command('session:'.$uid.':action:'.$operation,'encounter.action_definition',$request,$authorize,
            function (array $session) use ($request,$eid): array {
                $encounter=$this->repo->encounter($session['id'],$eid,true)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
                if ($encounter['encounter_version']!==$request['encounter_version']) throw new RuntimeException('ACS_VERSION_CONFLICT');
                $template=$request['template']===null?null:$this->globalAction($request['template']);
                if ($template!==null && (!$request['template_confirmed'] || $request['template_fingerprint']!==$template->reference->fingerprint
                    || $request['record']!==null)) {
                    throw new RuntimeException('ACS_ACTION_TEMPLATE_OVERRIDE_INVALID');
                }
                $definition=$template===null?$request['record']:$this->templateDefinition($template,$request['key'],$request['overrides']);
                if (!is_array($definition)) throw new RuntimeException('ACS_ACTION_DEFINITION_INVALID');
                $definition=array_replace($definition,['key'=>$request['key'],'gm_template'=>false,'contexts'=>['encounter']]);
                if ($template===null && ($definition['check']['requirements']??[])!==[]) throw new RuntimeException('ACS_ACTION_LOCAL_REQUIREMENT_UNAVAILABLE');
                $previous=$this->repo->pinnedAction($encounter,$request['key'],allowMissing:true);
                $definition['version']=(string)(1+(int)($previous['definition']['version']??0));
                $fingerprint='sha256:'.hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'definition'=>$definition]));
                $action=new AF_ACS_ActionDefinition($definition,$fingerprint);
                if ($action->check->audience===AF_ACS_EventAudience::Group) {
                    $member=AF_ACS_Repository::integer($definition['group_actor']??null);
                    if (!$this->repo->canJoinCheck($eid,$member)) throw new RuntimeException('ACS_CHECK_GROUP_UNAVAILABLE');
                }
                return $this->repo->pinActionDefinition($session,$encounter,$action->data,$fingerprint,$request['actor_uid'],$template?->reference);
            });
    }
}
