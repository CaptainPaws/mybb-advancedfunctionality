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
