<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Infrastructure/Adapters/KnowledgeBaseAdapter.php';

final class AF_ACS_CheckStatusService
{
    public function __construct(private AF_ACS_EncounterRepository $repo) {}

    public function plan(array $session,?array $encounter,array $actor,AF_ACS_ActionDefinition $action,array $pin): array
    {
        $plan=[];$registration=null;
        $r3=AF_ACS_GameplayPolicy::version($pin)===AF_ACS_GameplayPolicy::R3;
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
                $component=reset($profile);
                if ($r3 && in_array($component['parameters']['effect_type']??null,['cleanse','dispel'],true)) {
                    $removal=AF_ACS_KnowledgeBaseAdapter::removalEffect($dto,$component);
                    if ($removal['trigger']!=='on_cast' || $removal['policy']['chance']!==100) {
                        throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    }
                    $plan[$degree][$index]=['dto'=>$dto,'definition_ref'=>$removal['effect_definition_ref'],
                        'operation'=>['kind'=>'status_remove','session_id'=>$session['id'],'encounter_id'=>$encounter['id'],
                            'target'=>$actor['id'],'policy'=>$removal['policy']]];
                    continue;
                }
                $definition=AF_ACS_KnowledgeBaseAdapter::statusEffect($dto,$component);
                $spec=$definition['instance'];unset($definition['instance']);
                if ($definition['polarity']!=='positive' || $definition['trigger']!=='on_cast'
                    || $spec['scope']!=='session' || !empty($spec['upkeep']) || (!$r3 && !empty($spec['periodic']))
                    || array_diff(array_keys($spec['mechanical_parameters']),$r3?['blocks_ordinary_actions','competition']:['blocks_ordinary_actions'])) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                $status=AF_ACS_Effects::status($definition,['source'=>$actor['id'],'target'=>$actor['id'],'relationship'=>'self',
                    'immunities'=>$registration['source_snapshot']['data']['definition']['immunities']??[],
                    'cast_success'=>true,'hit_success'=>false,'hp_loss'=>0],null,'seal')->serverData();
                if (!$status['supported'] || !$status['success'] || !empty($status['roll_used'])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $plan[$degree][$index]=['dto'=>$dto,'operation'=>['kind'=>'status_apply','session_id'=>$session['id'],
                    'encounter_id'=>$encounter['id'],'source'=>$actor['id'],'target'=>$actor['id'],'spec'=>$spec,
                    'effect_definition_ref'=>$definition['effect_definition_ref'],'status_definition_ref'=>$definition['status_definition_ref'],
                    'action_index'=>$index]+($r3?[AF_ACS_GameplayPolicy::FIELD=>AF_ACS_GameplayPolicy::R3]:[])];
            }
        }
        return $plan;
    }
}
