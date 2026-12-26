<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

final class AF_ACS_CheckTargets
{
    public function __construct(private AF_ACS_EncounterRepository $repo,private AF_ACS_SessionAccess $access) {}

    public function choices(array $session,?array $encounter,array $actor,string $type,bool $gm): array
    {
        if ($type==='self') return [['id'=>$actor['id'],'name'=>$actor['name'],'version'=>$actor['state_version']]];
        if ($encounter===null || $encounter['status']!=='preparation') return [];
        $sid=$session['id'];$eid=$encounter['id'];
        $targets=[];
        if ($type==='object') {
            if (!$gm) return [];
            foreach ($this->repo->objectProjection($sid,$eid) as $id=>$object) {
                if (in_array($object['status'],['expired','destroyed'],true)) continue;
                $entity=$this->repo->entity($sid,(string)$id);
                if ($entity) $targets[]=['id'=>(string)$id,'name'=>$entity['name'],'version'=>(string)$object['object_version']];
            }
            return $targets;
        }
        $audience=new AF_ACS_AudienceService($this->repo,$this->access,$sid,$eid);
        foreach ($this->repo->participants($eid,'0',201) as $entry) {
            if ($entry['participation']!=='engaged' || $entry['life_state']==='dead'
                || (!$gm && $entry['owner_uid']!==$this->access->uid())
                || !$audience->canTarget($entry['entity_id'],$actor['id'])) continue;
            $entity=$this->repo->entity($sid,$entry['entity_id']);
            if ($entity) $targets[]=['id'=>$entity['id'],'name'=>$audience->name($entity['id'],$entity['name']),
                'version'=>$entry['participant_version'].':'.$entity['entity_version'].':'.$entity['state_version']];
        }
        return $targets;
    }

    public function select(array $session,?array $encounter,array $actor,string $type,bool $gm,?string $id,?string $version): array
    {
        if ($type==='self') {
            if ($id!==null && $id!==$actor['id']) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            return ['id'=>$actor['id'],'entity'=>$actor,'revision'=>$actor['state_version']];
        }
        foreach ($this->choices($session,$encounter,$actor,$type,$gm) as $target) {
            if ($target['id']!==$id || $target['version']!==$version) continue;
            if ($type==='object') {
                return ['id'=>$id,'object'=>$this->repo->objectProjection($session['id'],$encounter['id'])[$id],
                    'revision'=>$target['version']];
            }
            $entity=$this->repo->entity($session['id'],$id)??throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            if ($entity['kind']==='character') $this->repo->assertEpisodeCharacterOwner($entity);
            return ['id'=>$id,'entity'=>$entity,'revision'=>$target['version']];
        }
        throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
    }
}
