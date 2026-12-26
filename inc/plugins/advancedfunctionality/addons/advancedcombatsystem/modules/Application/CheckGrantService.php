<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Infrastructure/Adapters/CheckGrantAccess.php';

final class AF_ACS_CheckGrantService
{
    public function __construct(private AF_ACS_EncounterRepository $repo,private AF_ACS_SessionAccess $access) {}

    public function plan(AF_ACS_ActionDefinition $action,?array $encounter,string $owner): array
    {
        $plan=[];
        foreach ($action->data['consequences'] as $degree=>$operations) {
            foreach ($operations as $index=>$effect) {
                if ($effect['kind']!=='inventory_grant') {
                    if (isset($plan[$degree]) && !in_array($effect['kind'],['balance_debit','balance_refund'],true)) {
                        throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    }
                    continue;
                }
                if ($owner!==$this->access->uid() || !af_is_addon_enabled('advancedinventory') || !af_is_addon_enabled('knowledgebase')
                    || ($encounter!==null && empty($this->repo->pinnedAction($encounter,$action->reference->key)['template']))
                    || !is_string($effect['key']??null) || !is_int($effect['amount']??null) || $effect['amount']>2147483647) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
                global $db;
                $this->repo->assertReadConnection($db);
                $row=$this->repo->lootIssueRawItem($effect['key']);
                $profile=af_kb_get_normalized_item_profile($row,'inventory');
                if ((int)($row['active']??0)!==1 || empty($profile['supported']) || !empty($profile['skip'])
                    || !in_array($profile['item_kind']??null,['consumable','ammo'],true)) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $meta=(string)$row['meta_json'];$hash=hash('sha256',$meta);
                $normalized=['qty'=>$effect['amount'],'definition_ref'=>['type'=>'arpg_item','key'=>$effect['key'],
                    'version'=>'sha256:'.$hash,'hash'=>$hash],'snapshot_json'=>$meta,'entity'=>'equipment','subtype'=>$profile['item_kind']];
                (new AF_ADVINV_OwnerProtocol($db))->checkGrantDefinition($normalized);
                $plan[$degree][$index]=$normalized;
            }
        }
        return $plan;
    }

    public function confirm(array $entries,string $owner,string $scope,string $intent,string $attempt,string $degree): array
    {
        global $db;
        $receipts=[];
        foreach ($entries as $index=>$normalized) {
            $source='check:'.hash('sha256',$intent.':'.$attempt.':'.$degree.':'.$index);
            $request=['schema_version'=>1,'operation'=>'grant','operation_key'=>'acs:grant:'.$source,
                'actor'=>['uid'=>(int)$owner,'authorization_ref'=>'acs-check-grant:'.$source],
                'scope'=>['system'=>'acs','context_key'=>$scope],
                'payload'=>['recipient_uid'=>(int)$owner,'normalized_item'=>$normalized,'provenance'=>['system'=>'acs','source_key'=>$source]]];
            $request['payload_hash']=AF_ADVINV_OwnerProtocol::payloadHash($request);
            $protocol=new AF_ADVINV_OwnerProtocol($db,new AF_ACS_CheckGrantAccess($this->access,$request));
            $receipt=$protocol->participateGrant($request)->serverReceipt();
            if (($receipt['status']??null)!=='committed') throw new RuntimeException('ACS_CHECK_GRANT_REJECTED');
            $receipts[]=$receipt;
        }
        return $receipts;
    }
}
