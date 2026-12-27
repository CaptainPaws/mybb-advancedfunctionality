<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/EntityDeltaPersistence.php';

/** Local effects use the existing ACS transaction and resource projector. */
trait AF_ACS_CheckResourcePersistence
{
    use AF_ACS_EntityDeltaPersistence;

    public function checkResourceState(array $session,array $entities,?array $object=null,bool $withStatuses=false): array
    {
        $this->commandWrite();
        $state=['schema_version'=>1,'groups'=>[],'barriers'=>[],'next_barrier_order'=>1,'entities'=>[]];
        $r3=AF_ACS_GameplayPolicy::version(AF_ACS_GameplayPolicy::configuration($session))===AF_ACS_GameplayPolicy::R3;
        if ($r3) $state['session_energy']=[];
        foreach ($entities as $id=>$entity) {
            if (json_decode($entity['layers_json'],true,32,JSON_THROW_ON_ERROR)!==['schema_version'=>1,'layers'=>[]]) {
                throw new RuntimeException('ACS_CHECK_CAPABILITY');
            }
            $id=(string)$id;$group=$entity['control_group_id'];
            $resources=$this->statusResources($id,$entity);
            $state['groups'][$group]=['ap'=>['current'=>0,'maximum'=>0],'version'=>1];
            $state['entities'][$id]=['hp'=>(int)self::integer($entity['hp'],'9007199254740991',true),
                'max_hp'=>(int)self::integer($entity['hp_max'],'9007199254740991',true),'life_state'=>$entity['life_state'],
                'recovery_blocked'=>false,'group_id'=>$group,'resources'=>$resources['values'],
                'source_ref'=>['key'=>'entity-'.$id,'version'=>'registration-1','fingerprint'=>'sha256:'.$entity['content_hash']],
                'version'=>(int)self::integer($entity['state_version'],'9007199254740991')];
            if ($r3 && ($energy=$this->characterEnergy($session['id'],$entity))!==null) {
                $this->assertEnergyEquipmentOwners($session['id'],$id);
                $state['session_energy'][$id]=$energy;
            }
        }
        if ($object!==null) $state['objects']=[$object['entity_id']=>$object];
        if ($withStatuses) {
            $statuses=$this->statusProjection($session['id']);
            $state['status_instances']=$statuses['instances'];
            $state['next_status_order']=$statuses['next_order'];
        }
        return $state;
    }

    public function confirmCheckResources(array $session,?array $encounter,array $entities,AF_ACS_EffectsResult $result,array $statuses=[]): array
    {
        $this->commandWrite();
        $before=$result->serverDependencies();
        $after=$result->serverState();
        $facts=['entity_states'=>[],'resources'=>[]];
        foreach ($entities as $entity) {
            $facts['entity_states'][]=['entity_id'=>$entity['id'],'state_version'=>$entity['state_version']];
            array_push($facts['resources'],...array_values($this->statusResources($entity['id'],$entity)['rows']));
        }
        $changes=['entities'=>$this->projectEntityStateDeltas($facts,$before,$after),
            'energy'=>$this->persistEnergyChanges($session['id'],$before['session_energy']??[],$after['session_energy']??[])];
        if (!empty($before['objects'])) {
            if ($encounter===null) throw new RuntimeException('ACS_OBJECT_UNAVAILABLE');
            $changes['objects']=$this->persistObjects($session['id'],$encounter['id'],$before['objects'],$after['objects']);
        }
        if ($statuses) {
            $snapshots=[];
            foreach ($statuses as $index=>$entry) {
                $ref=$entry['operation']['effect_definition_ref']??$entry['definition_ref'];
                $snapshots[$index]=$this->insertSnapshot($session['id'],['source_system'=>'knowledgebase','source_key'=>$ref['key'],
                    'contract_id'=>'ic-acs.check-status.v1','contract_version'=>'1'],
                    ['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,'definition'=>$entry['dto']]);
            }
            $changes['statuses']=$this->persistStatusInstances($session['id'],$before['status_instances'],$after['status_instances'],$snapshots);
        }
        return $changes;
    }

}
