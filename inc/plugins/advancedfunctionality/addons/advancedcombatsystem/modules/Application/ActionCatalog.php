<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/EncounterService.php';
require_once __DIR__.'/AudienceService.php';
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
        $locale=AF_ACS_CheckLabels::locale();
        $audiences=$eid===null?null:new AF_ACS_AudienceService($this->repo,$this->access,$sid,$eid);
        $pin=AF_ACS_GameplayPolicy::pin($session,$encounter);
        $items=[];
        foreach ($keys as $key) {
            try {
                $action=$encounter===null?$this->globalAction((string)$key):$this->pinned($encounter,(string)$key);
                $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
                if ($audience===AF_ACS_EventAudience::Internal) continue;
                if (!$gm && ($audience===AF_ACS_EventAudience::Gm
                    || ($audience===AF_ACS_EventAudience::Personal && $entity['owner_uid']!==$uid)
                    || ($audience===AF_ACS_EventAudience::Group && (!$audiences || !$audiences->allows($audience,[$entity['control_group_id']]))))) continue;
                if (!$action->data['enabled'] || !in_array($encounter===null?'session':'encounter',$action->data['contexts'],true)
                    || $action->check->gameplayPolicyVersion!==$pin[AF_ACS_GameplayPolicy::FIELD]
                    || ($action->mode===AF_ACS_ExecutionMode::Gm && !$gm)
                    || ($action->mode===AF_ACS_ExecutionMode::Immediate && !$grant)) continue;
                $items[]=['key'=>$action->reference->key,'fingerprint'=>$action->reference->fingerprint,
                    'name'=>$action->data['name'][$locale],'description'=>$action->data['description'][$locale],
                    'category'=>$action->data['category'],'mode'=>$action->mode->value];
            } catch (DomainException|RuntimeException) {
                continue;
            }
        }
        return ['session_version'=>$session['session_version'],'items'=>$items];
    }

    private static function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{0,63}\z/D',$value)) throw new RuntimeException('ACS_ACTION_DEFINITION_INVALID');
        return $value;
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
            'record'=>$input['record']??null,'overrides'=>$overrides];
        $authorize=function (array $session) use ($sid,$tid,$uid): void {
            (new AF_ACS_EncounterService($this->repo,$this->access))->context($sid,$tid);
            if (!AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($sid,$uid),$uid)) throw new RuntimeException('ACS_GM_REQUIRED');
        };
        return $this->repo->command('session:'.$uid.':action:'.$operation,'encounter.action_definition',$request,$authorize,
            function (array $session) use ($request,$eid): array {
                $encounter=$this->repo->encounter($session['id'],$eid,true)??throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
                if ($encounter['encounter_version']!==$request['encounter_version']) throw new RuntimeException('ACS_VERSION_CONFLICT');
                $template=$request['template']===null?null:$this->globalAction($request['template']);
                if ($template!==null && (!$template->data['gm_template'] || !$template->data['enabled'] || $request['record']!==null)) {
                    throw new RuntimeException('ACS_ACTION_TEMPLATE_OVERRIDE_INVALID');
                }
                $definition=$template===null?$request['record']:array_replace($template->data,$request['overrides']);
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
