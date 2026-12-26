<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Domain/SessionEnergy.php';

trait AF_ACS_SessionEnergyPersistence
{
    protected function initializeSessionEnergy(array $session, array $registration, string $snapshot): array
    {
        $policy=AF_ACS_GameplayPolicy::version(AF_ACS_GameplayPolicy::configuration($session));
        if ($policy!==AF_ACS_GameplayPolicy::R3 || $registration['kind']!=='character') return [];
        $sheet=self::integer($registration['sheet_id']);
        $existing=$this->sessionEnergy($session['id'],$sheet,$policy,true);
        if ($existing!==null) return ['energy_status'=>'ready','energy'=>$existing];
        $source=AF_ACS_SessionEnergy::maximum($registration['snapshot']['source_snapshot']);
        if ($source['status']!=='ready') return ['energy_status'=>$source['status']];

        // Registration owns the session lock. This insert is part of the existing registration operation.
        $maximum=$source['maximum'];
        $this->sql('INSERT INTO '.$this->table('session_energy')
            .' (session_id,owner_sheet_id,gameplay_policy,source_snapshot_id,current_ep,maximum_ep,pool_version) VALUES (?,?,?,?,?,?,1)',
            [$session['id'],$sheet,$policy,$snapshot,$maximum,$maximum]);
        return ['energy_status'=>'ready','energy'=>$this->sessionEnergy($session['id'],$sheet,$policy,true)];
    }

    public function characterEnergy(string $session, array $entity): ?array
    {
        if ($entity['kind']!=='character' || $entity['sheet_id']===null) return null;
        $sheet=self::integer((string)$entity['sheet_id']);
        $energy=$this->sessionEnergy($session,$sheet,AF_ACS_GameplayPolicy::R3);
        return $energy===null?null:['sheet_id'=>$sheet]+$energy;
    }

    protected function assertEnergyEquipmentOwners(string $sid,string $actor): void
    {
        $owners=[];
        foreach ($this->itemEquipment($sid,$actor) as $row) {
            if ($row['status']!=='active') continue;
            if (!hash_equals($row['content_hash'],hash('sha256',$row['payload_json']))) throw new RuntimeException('ACS_ENERGY_LOADOUT_UNAVAILABLE');
            $payload=json_decode($row['payload_json'],true,64,JSON_THROW_ON_ERROR);
            $owners[(string)$row['inventory_item_id']]=$payload['item']['owner_uid']??$payload['owner_uid']??throw new RuntimeException('ACS_ENERGY_LOADOUT_UNAVAILABLE');
        }
        foreach ($this->custodyRows($sid) as $row) if ($row['status']==='held' && (string)$row['active_user_entity_id']===$actor) {
            $payload=AF_ACS_Custody::payload($row);
            $owners[(string)$row['inventory_item_id']]=$payload['owner_uid'];
        }
        $this->assertCurrentEquipmentOwners($owners,true);
    }

    /** A custody transition changes only the contribution of its proven item. */
    public function changeCustodyEnergy(array $session,string $actor,array $registration,array $item,bool $using): array
    {
        $this->commandWrite();
        $entity=$this->entity($session['id'],$actor)??throw new RuntimeException('ACS_ENTITY_UNAVAILABLE');
        $energy=$this->characterEnergy($session['id'],$entity);
        if ($energy===null) return [];
        if (!array_key_exists('energy_modifiers',$item) || !af_is_addon_enabled('charactersheets')) {
            throw new RuntimeException('ACS_ENERGY_CUSTODY_UNAVAILABLE');
        }
        require_once AF_ADDONS.'charactersheets/modules/calculator.php';
        $source=$this->configSnapshot($session['id'],$energy['source_snapshot_id']);
        if (!$source || !hash_equals($source['content_hash'],hash('sha256',$source['payload_json']))) {
            throw new RuntimeException('ACS_ENERGY_SOURCE_UNAVAILABLE');
        }
        $payload=json_decode($source['payload_json'],true,64,JSON_THROW_ON_ERROR);
        $calculation=$payload['energy']??$payload['source_snapshot']['energy']??null;
        if (!is_array($calculation) || ($calculation['ep_max']??null)!==$energy['maximum']
            || !is_array($calculation['modifiers']??null)
            || ($registration['source_snapshot']['energy']['contract_version']??null)!==($calculation['contract_version']??null)) {
            throw new RuntimeException('ACS_ENERGY_SOURCE_UNAVAILABLE');
        }
        $modifiers=[];
        foreach ($calculation['modifiers'] as $modifier) {
            if ($modifier['kind']==='equipment' && $modifier['id']==='inventory:'.$item['item_id']) continue;
            if ($using && $modifier['kind']==='equipment' && $modifier['slot']===$item['slot']) {
                throw new RuntimeException('ACS_ENERGY_LOADOUT_UNAVAILABLE');
            }
            $modifiers[]=$modifier;
        }
        if ($using) array_push($modifiers,...$item['energy_modifiers']);
        $maximum=af_charactersheets_finalize_max_ep($calculation,$modifiers);
        if ($modifiers===$calculation['modifiers'] && $maximum===$energy['maximum']) return [];
        $calculation=array_replace($calculation,['ep_max'=>$maximum,'modifiers'=>$modifiers]);
        $next=array_replace($energy,['maximum'=>$maximum,'current'=>min($energy['current'],$maximum),
            'version'=>$energy['version']+1,'calculation'=>$calculation]);
        return $this->persistEnergyChanges($session['id'],[$actor=>$energy],[$actor=>$next]);
    }

    protected function persistEnergyChanges(string $session, array $before, array $after): array
    {
        if (array_keys($before)!==array_keys($after)) throw new RuntimeException('ACS_RESOURCE_STATE_CONFLICT');
        $changes=[];
        foreach ($after as $entity=>$balance) {
            $old=$before[$entity];
            if ($balance===$old) continue;
            if ($old['sheet_id']!==$balance['sheet_id'] || $balance['version']<=$old['version']
                || $old['source_snapshot_id']!==$balance['source_snapshot_id']
                || (!isset($balance['calculation']) && $old['maximum']!==$balance['maximum'])
                || $balance['current']<0 || $balance['current']>$balance['maximum']) {
                throw new RuntimeException('ACS_RESOURCE_STATE_CONFLICT');
            }
            if (isset($balance['calculation'])) {
                $balance['source_snapshot_id']=$this->insertSnapshot($session,[
                    'source_system'=>'acs','source_key'=>'energy:'.$old['sheet_id'],
                    'contract_id'=>'ic-acs.effective-energy.v1','contract_version'=>'1',
                ],['schema_version'=>1,'previous_snapshot_id'=>$old['source_snapshot_id'],'energy'=>$balance['calculation'],
                    'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY]);
            }
            if ($this->sql('UPDATE '.$this->table('session_energy')
                .' SET current_ep=?,maximum_ep=?,pool_version=?,source_snapshot_id=? WHERE session_id=? AND owner_sheet_id=? AND gameplay_policy=? AND pool_version=? AND current_ep=? AND maximum_ep=? AND source_snapshot_id=?',
                [$balance['current'],$balance['maximum'],$balance['version'],$balance['source_snapshot_id'],$session,$old['sheet_id'],AF_ACS_GameplayPolicy::R3,$old['version'],
                    $old['current'],$old['maximum'],$old['source_snapshot_id']])['affected']!==1) throw new RuntimeException('ACS_VERSION_CONFLICT');
            $changes[]=['entity_id'=>(string)$entity,'before'=>$old,'after'=>$balance];
        }
        return $changes;
    }

    public function sessionEnergy(string $session, string $sheet, string $policy, bool $lock=false): ?array
    {
        if ($policy!==AF_ACS_GameplayPolicy::R3) return null;
        $row=$this->sql('SELECT current_ep,maximum_ep,pool_version,source_snapshot_id FROM '.$this->table('session_energy')
            .' WHERE session_id=? AND owner_sheet_id=? AND gameplay_policy=?'.($lock?' FOR UPDATE':''),
            [$session,$sheet,$policy])['rows'][0]??null;
        if (!$row) return null;
        $current=(int)self::integer((string)$row['current_ep'],'9007199254740991',true);
        $maximum=(int)self::integer((string)$row['maximum_ep'],'9007199254740991',true);
        if ($current>$maximum) throw new RuntimeException('ACS_RESOURCE_STATE_CONFLICT');
        return ['current'=>$current,'maximum'=>$maximum,'version'=>(int)self::integer((string)$row['pool_version'],'9007199254740991'),
            'source_snapshot_id'=>self::integer((string)$row['source_snapshot_id'])];
    }
}
