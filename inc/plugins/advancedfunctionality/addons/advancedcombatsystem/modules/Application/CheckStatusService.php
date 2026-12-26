<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Infrastructure/Adapters/KnowledgeBaseAdapter.php';

final class AF_ACS_CheckStatusService
{
    public function __construct(private AF_ACS_EncounterRepository $repo) {}

    public function plan(array $session,?array $encounter,array $actor,AF_ACS_ActionDefinition $action,array $pin): array
    {
        $plan=[];$registration=null;$existing=null;
        foreach ($action->data['consequences'] as $degree=>$effects) {
            foreach ($effects as $index=>$effect) {
                if ($effect['kind']!=='status') continue;
                if ($encounter===null || $action->data['target']!=='self' || !is_string($effect['key']??null)
                    || isset($effect['amount'])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $registration??=$this->repo->episodeRegistration($actor,$encounter)['registration'];
                $dto=$registration['pinned_abilities'][$effect['key']]??null;
                $profile=$dto['data']['ability_profile']['effects']??[];
                if (!$dto || count($profile)!==1 || !empty($dto['data']['definition']['costs'])
                    || !empty($dto['data']['definition']['form_requirement'])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $definition=AF_ACS_KnowledgeBaseAdapter::statusEffect($dto,reset($profile));
                $spec=$definition['instance'];unset($definition['instance']);
                if ($definition['polarity']!=='positive' || $definition['trigger']!=='on_cast'
                    || $spec['scope']!=='session' || !empty($spec['upkeep']) || !empty($spec['periodic'])
                    || array_diff(array_keys($spec['mechanical_parameters']),['blocks_ordinary_actions'])) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                $status=AF_ACS_Effects::status($definition,['source'=>$actor['id'],'target'=>$actor['id'],'relationship'=>'self',
                    'immunities'=>$registration['source_snapshot']['data']['definition']['immunities']??[],
                    'cast_success'=>true,'hit_success'=>false,'hp_loss'=>0],null,'seal')->serverData();
                if (!$status['supported'] || !$status['success'] || !empty($status['roll_used'])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                if ($pin[AF_ACS_GameplayPolicy::FIELD]===AF_ACS_GameplayPolicy::R3 && $spec['repeat_rule']!=='independent') {
                    $existing??=$this->repo->statusProjection($session['id'])['instances'];
                    foreach ($existing as $instance) if ($instance['status']==='active' && $instance['target_entity_id']===$actor['id']
                        && $instance['spec']['effect_key']===$spec['effect_key']) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    foreach ($plan[$degree]??[] as $previous) if ($previous['operation']['spec']['effect_key']===$spec['effect_key']) {
                        throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    }
                }
                $plan[$degree][$index]=['dto'=>$dto,'operation'=>['kind'=>'status_apply','session_id'=>$session['id'],
                    'encounter_id'=>$encounter['id'],'source'=>$actor['id'],'target'=>$actor['id'],'spec'=>$spec,
                    'effect_definition_ref'=>$definition['effect_definition_ref'],'status_definition_ref'=>$definition['status_definition_ref'],
                    'action_index'=>$index]];
            }
        }
        return $plan;
    }
}
