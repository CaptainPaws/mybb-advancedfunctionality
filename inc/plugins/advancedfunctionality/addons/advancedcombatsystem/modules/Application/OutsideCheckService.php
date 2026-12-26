<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/ActionCatalog.php';
require_once __DIR__.'/CheckPreviewService.php';
require_once __DIR__.'/../Infrastructure/OperationStore.php';
require_once __DIR__.'/../Infrastructure/RandomSource.php';

final class AF_ACS_OutsideCheckService
{
    public function __construct(private AF_ACS_OperationStore $operations,private AF_ACS_EncounterRepository $repo,
        private AF_ACS_SessionAccess $access) {}

    public function execute(array $input): array
    {
        $this->access->csrf();
        $uid=$this->access->uid();
        $tid=AF_ACS_Repository::integer($input['tid']??null,'4294967295');
        $sheet=AF_ACS_Repository::integer($input['sheet_id']??null,'9007199254740991');
        $thread=$this->access->thread($tid);
        $this->access->draftThread($tid);
        $fid=(int)$thread['fid'];
        if (!function_exists('af_atf_acs_forum_enabled') || !af_atf_acs_forum_enabled($fid)
            || (int)$thread['visible']!==1 || $this->repo->hasTopicSession($tid)) throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
        $actionKey=$input['action_key']??'';
        $nonce=$input['operation_key']??'';
        if (!is_string($nonce) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$nonce)
            || !is_string($actionKey) || !preg_match('/\A[a-z0-9][a-z0-9_.-]{0,63}\z/D',$actionKey)
            || !AF_ACS_CapabilityValidator::fingerprint($input['definition_fingerprint']??null)) {
            throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
        }
        $gm=$this->access->canCreate() && is_moderator($fid,'caneditposts',(int)$uid);
        $operation='outside:'.$uid.':check:'.$nonce;
        $request=['schema_version'=>1,'tid'=>$tid,'sheet_id'=>$sheet,'actor_uid'=>$uid,'gm_authorized'=>$gm,
            'action_key'=>$actionKey,'definition_fingerprint'=>$input['definition_fingerprint']];
        if (!empty($input['retry_operation_key'])) {
            $retry=$input['retry_operation_key'];
            if (!is_string($retry) || !preg_match('/\Aoutside:[1-9][0-9]*:check:[a-z0-9][a-z0-9_.-]{15,95}\z/D',$retry)) {
                throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            }
            $request['retry_operation_key']=$retry;
        }
        if (!af_is_addon_enabled('charactersheets') || !af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        $result=$this->operations->outsideCheck($operation,$request,
            fn(array $owner)=>$this->resolve($operation,$request,$owner));
        $event=$result['gameplay_event'];
        if (!AF_ACS_AudienceService::permits($event['audience'],$event['audience_ids'],$uid,$gm)) return [];
        return ['operation_key'=>$operation,'degree'=>$event['result']['degree'],'outcome'=>$event['result']['outcome']];
    }

    private function resolve(string $operation,array $request,array $owner): array
    {
        $action=(new AF_ACS_ActionCatalog($this->repo,$this->access))->globalAction($request['action_key']);
        $uid=$request['actor_uid'];
        $gm=$request['gm_authorized'];
        $sheet=$request['sheet_id'];
        if ($action->reference->fingerprint!==$request['definition_fingerprint'] || !$action->data['enabled']
            || !in_array('outside',$action->data['contexts'],true) || $action->data['target']!=='self'
            || $action->data['category']==='combat' || $action->mode===AF_ACS_ExecutionMode::Post
            || ($action->mode===AF_ACS_ExecutionMode::Gm ? !$gm : (string)$owner['uid']!==$uid)
            || $action->costs || $action->data['capabilities'] || array_filter($action->data['consequences'])) {
            throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        }
        $audience=$action->check->audience??AF_ACS_EventAudience::Personal;
        if ($audience===AF_ACS_EventAudience::Group) throw new RuntimeException('ACS_CHECK_GROUP_UNAVAILABLE');
        $facts=new AF_ACS_CheckFacts($action->reference,true);
        $prepared=(new AF_ACS_CheckPreviewService($this->repo,$this->access))->outsideResult((int)$sheet,$action->check,$facts,$audience);
        if ($prepared->outcome!==AF_ACS_OutcomeKind::Eligible) throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
        $scope=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'tid'=>$request['tid'],'sheet'=>$sheet,'definition'=>$action->reference->record()]));
        $ordinal=1;
        if (isset($request['retry_operation_key'])) {
            if ($action->data['retry']==='conditions_changed' || ($action->data['retry']==='gm_permission' && !$gm)) {
                throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            }
            $old=$this->operations->get($request['retry_operation_key']);
            if (!$old || $old['kind']!=='check.outside' || $old['status']!=='committed'
                || !hash_equals($old['payload_hash'],hash('sha256',$old['request_json']))) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            $stored=json_decode($old['result_json'],true,64,JSON_THROW_ON_ERROR)['gameplay_event']['result'];
            if ($stored['attempt_scope']!==$scope) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            $ordinal=$stored['attempt_ordinal']+1;
            if ($action->data['retry']==='definition_allows' && $ordinal>$action->data['max_attempts']) {
                throw new RuntimeException('ACS_CHECK_ATTEMPT_ALREADY_USED');
            }
        }
        $conditions=$action->data['retry']==='conditions_changed'?[$prepared->learnedRank,$prepared->effectiveValue]:[];
        $identity=hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'scope'=>$scope,'ordinal'=>$ordinal,'conditions'=>$conditions]));
        $this->operations->claimOutsideAttempt($identity,$operation);
        $sample=$action->check->kind===AF_ACS_CheckKind::Probabilistic?(new AF_ACS_RandomSource)->reaction():null;
        $degree=$sample===null?'success':(new AF_ACS_CheckPolicy)->classify($prepared,$sample['u']);
        $success=(array_column($action->check->degrees,'outcome','key')[$degree]??$degree)==='success';
        $context=new AF_ACS_OperationContext($uid,$sheet,(string)$owner['uid'],$gm,null,null,$request['tid'],$prepared->gameplayPin,[],[],'authoritative_sheet');
        $intent=new AF_ACS_Intent($operation,$action->mode===AF_ACS_ExecutionMode::Gm?AF_ACS_IntentSource::Gm:AF_ACS_IntentSource::Player,
            'noncombat.check',$action->mode,$context,$action->reference,[$sheet],[]);
        $result=['intent'=>$intent->record($operation),'degree'=>$degree,'outcome'=>$success?'succeeded':'failed','sample'=>$sample,
            'attempt_scope'=>$scope,'attempt_ordinal'=>$ordinal,'attempt_identity'=>$identity];
        $event=new AF_ACS_GameplayEvent($operation,AF_ACS_GameplayEventKind::Check,$operation,null,null,$request['tid'],$uid,[],
            $prepared->definition->gameplayPolicyVersion,[],$result,[],$audience,time(),intentId:$operation,
            definition:$action->reference,audienceIds:$audience===AF_ACS_EventAudience::Personal?[(string)$owner['uid']]:[]);
        return ['schema_version'=>1,'gameplay_event'=>$event->record()];
    }
}
