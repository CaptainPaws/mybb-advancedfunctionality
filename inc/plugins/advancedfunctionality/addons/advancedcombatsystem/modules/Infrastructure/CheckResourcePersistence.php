<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/EntityDeltaPersistence.php';

/** Local effects use the existing ACS transaction and resource projector. */
trait AF_ACS_CheckResourcePersistence
{
    use AF_ACS_EntityDeltaPersistence;

    public function checkResourceState(array $session,array $entity): array
    {
        $this->commandWrite();
        if (json_decode($entity['layers_json'],true,32,JSON_THROW_ON_ERROR)!==['schema_version'=>1,'layers'=>[]]) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        $id=$entity['id'];$group=$entity['control_group_id'];
        $resources=$this->statusResources($id,$entity);
        $state=['schema_version'=>1,'groups'=>[$group=>['ap'=>['current'=>0,'maximum'=>0],'version'=>1]],'barriers'=>[],
            'next_barrier_order'=>1,'entities'=>[$id=>['hp'=>(int)self::integer($entity['hp'],'9007199254740991',true),
                'max_hp'=>(int)self::integer($entity['hp_max'],'9007199254740991',true),'life_state'=>$entity['life_state'],
                'recovery_blocked'=>false,'group_id'=>$group,'resources'=>$resources['values'],
                'source_ref'=>['key'=>'entity-'.$id,'version'=>'registration-1','fingerprint'=>'sha256:'.$entity['content_hash']],
                'version'=>(int)self::integer($entity['state_version'],'9007199254740991')]]];
        if (AF_ACS_GameplayPolicy::version(AF_ACS_GameplayPolicy::configuration($session))===AF_ACS_GameplayPolicy::R3) {
            $energy=$this->characterEnergy($session['id'],$entity);
            $state['session_energy']=$energy===null?[]:[$id=>$energy];
        }
        return $state;
    }

    public function confirmCheckResources(array $session,array $entity,AF_ACS_EffectsResult $result): array
    {
        $this->commandWrite();
        $before=$result->serverDependencies();
        $after=$result->serverState();
        $facts=['entity_states'=>[['entity_id'=>$entity['id'],'state_version'=>$entity['state_version']]],
            'resources'=>array_values($this->statusResources($entity['id'],$entity)['rows'])];
        return ['entities'=>$this->projectEntityStateDeltas($facts,$before,$after),
            'energy'=>$this->persistEnergyChanges($session['id'],$before['session_energy']??[],$after['session_energy']??[])];
    }
}
