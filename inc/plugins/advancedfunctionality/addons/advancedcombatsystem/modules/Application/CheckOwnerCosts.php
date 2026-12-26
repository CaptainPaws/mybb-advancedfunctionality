<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

/** Shared preflight and application of Inventory and Balance check obligations. */
final class AF_ACS_CheckOwnerCosts
{
    public function __construct(private AF_ACS_EncounterRepository $repo,private AF_ACS_SessionAccess $access) {}

    public function inventoryPlan(AF_ACS_ActionDefinition $action,?string $sid,array $entity,string $uid,bool $fence=true): array
    {
        $requirements=array_filter($action->costs,static fn(AF_ACS_OperationCost $cost)=>$cost->owner==='advancedinventory');
        if (!$requirements) return ['facts'=>[],'consume'=>[]];
        global $db;
        if (!af_is_addon_enabled('advancedinventory') || $entity['owner_uid']!==$uid) throw new RuntimeException('ACS_CHECK_CAPABILITY');
        require_once __DIR__.'/ItemActionService.php';
        $this->repo->assertReadConnection($db);
        $owner=(int)$uid;
        if ($sid===null) {
            $reader=new AF_ADVINV_InventoryRead($db);
            if ($fence) $reader->fenceForAcsRegistration($owner,$owner);
        } else {
            $this->repo->assertInventorySettled($sid);
            $reader=AF_ACS_ItemActionService::reader($db,$owner,$sid,$entity['id'],'ordinary');
            foreach ($requirements as $requirement) {
                if ($requirement->kind===AF_ACS_CostKind::Tool) continue;
                $link=$db instanceof mysqli?$db:$db->write_link;
                (new AF_ACS_CombatInventoryAccess($link,$owner))->verifySelection($owner,$sid,$entity['id']);
                break;
            }
            if ($fence) $reader->fence($owner,$owner);
        }
        $inventory=$reader->read($owner,$owner)->serverData();
        $reserved=[];
        foreach ($inventory['reservations'] as $reservation) {
            $id=(int)$reservation['item_id'];
            $reserved[$id]=($reserved[$id]??0)+(int)$reservation['remaining_qty'];
        }
        $available=[];
        foreach ($inventory['items'] as $item) {
            if (($item['kb_type']??null)!=='arpg_item') continue;
            $available[$item['kb_key']][]=$item;
        }
        $plan=['facts'=>[],'consume'=>[],'version'=>(string)$inventory['inventory_version']];
        foreach ($requirements as $cost) {
            $matches=$available[$cost->resource]??[];
            if (count($matches)!==1 || $cost->amount>2147483647) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            $item=$matches[0];
            $free=(int)$item['qty']-($reserved[(int)$item['id']]??0);
            if ($cost->kind===AF_ACS_CostKind::Tool) {
                if ($free<$cost->amount) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $plan['facts'][$cost->resource]=true;
            } else {
                if (($item['entity']??null)!=='equipment' || ($item['subtype']??null)!=='consumable') throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $id=(int)$item['id'];
                $count=($plan['consume'][$id]['qty']??0)+$cost->amount;
                if ($count>$free || $count>2147483647) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $plan['consume'][$id]=['item_id'=>$id,'qty'=>$count,'operation'=>'consume'];
            }
        }
        return $plan;
    }

    public function confirmInventory(array $plan,?string $sid,string $actor,string $uid,string $operation): array
    {
        if (!$plan['consume']) return [];
        global $db;
        if ($sid===null) {
            $owner=new AF_ADVINV_OwnerProtocol($db);
            $version=(int)$plan['version'];
            $scope=['system'=>'inventory','context_key'=>'owner:'.$uid];
            $receipts=[];
            foreach ($plan['consume'] as $item) {
                $key='inventory:acs:check:'.hash('sha256',$operation.':'.$item['item_id']);
                $reserve=$this->personalInventoryCommand('reserve',$key.':reserve',$uid,$scope,
                    ['owner_uid'=>(int)$uid,'item_id'=>$item['item_id'],'qty'=>$item['qty'],
                        'session_id'=>$scope['context_key'],'expected_inventory_version'=>$version]);
                $receipt=$owner->participate('reserve',$reserve)->serverReceipt();
                if (($receipt['status']??null)!=='prepared') throw new RuntimeException('ACS_ITEM_RESERVATION_REJECTED');
                $reservation=$receipt['reservation'];
                $consume=$this->personalInventoryCommand('consume',$key.':consume',$uid,$scope,
                    ['reservation_id'=>$reservation['id'],'qty'=>$item['qty'],'expected_version'=>$reservation['version']]);
                $receipt=$owner->participate('consume',$consume)->serverReceipt();
                if (($receipt['status']??null)!=='committed') throw new RuntimeException('ACS_ITEM_CONSUME_REJECTED');
                $version=$receipt['inventory_versions'][0]['after'];
                $receipts[]=$receipt;
            }
            return $receipts;
        }
        $items=new AF_ACS_ItemActionService($this->repo,$this->access);
        $adapter=AF_ACS_InventoryAdapter::forCombat($db,(int)$uid);
        $receipts=[];
        foreach ($plan['consume'] as $item) {
            $key='acs:check:'.hash('sha256',$operation.':'.$item['item_id']);
            $reserve=$items->reserve($item,$sid,$actor,$key.':reserve');
            $ref=$reserve['reservation'];
            $request=AF_ACS_ItemActionService::request('consume',$key.':consume',$sid,$actor,(int)$uid,
                ['reservation_id'=>$ref['id'],'qty'=>$item['qty'],'expected_version'=>$ref['version']]);
            $receipt=$adapter->participate('consume',$request)->serverReceipt();
            if ($receipt['status']!=='committed') throw new RuntimeException('ACS_ITEM_CONSUME_REJECTED');
            $receipts[]=$receipt;
        }
        return $receipts;
    }

    public function balancePlan(AF_ACS_ActionDefinition $action,array $entity,string $uid): array
    {
        $base=0;
        foreach ($action->costs as $cost) {
            if ($cost->kind!==AF_ACS_CostKind::Token) continue;
            if (!in_array($cost->resource,[null,'ability_tokens'],true) || $cost->amount>PHP_INT_MAX-$base) {
                throw new RuntimeException('ACS_CHECK_CAPABILITY');
            }
            $base+=$cost->amount;
        }
        $plan=['base'=>$base===0?[]:[['operation'=>'debit','amount'=>$base,'ordinal'=>'cost']],'effects'=>[]];
        foreach ($action->data['consequences'] as $degree=>$operations) {
            $refund=0;
            foreach ($operations as $index=>$effect) {
                if (!in_array($effect['kind'],['balance_debit','balance_refund'],true)) {
                    if (!empty($plan['effects'][$degree])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                    continue;
                }
                $kind=$effect['kind']==='balance_debit'?'debit':'refund';
                $amount=$effect['amount']??null;
                if (!is_int($amount) || $amount<1 || isset($effect['level'])
                    || ($kind==='refund' && (($effect['key']??null)!=='check_cost' || $amount>$base-$refund))
                    || ($kind==='debit' && !in_array($effect['key']??null,[null,'ability_tokens'],true))) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                if ($kind==='refund') $refund+=$amount;
                $plan['effects'][$degree][]=['operation'=>$kind,'amount'=>$amount,'ordinal'=>$degree.':'.$index];
            }
        }
        if (!$plan['base'] && !$plan['effects']) {
            foreach (['balance.debit','balance.refund'] as $capability) {
                if (in_array($capability,$action->data['capabilities'],true)) throw new RuntimeException('ACS_CHECK_CAPABILITY');
            }
            return $plan;
        }
        if ($entity['owner_uid']!==$uid || !af_is_addon_enabled('balance')) throw new RuntimeException('ACS_BALANCE_UNAVAILABLE');
        global $db;
        require_once __DIR__.'/../Infrastructure/Adapters/BalanceAdapter.php';
        $this->repo->assertReadConnection($db);
        $adapter=new AF_ACS_BalanceAdapter($db,$this->access);
        $state=$adapter->checkTokenBalance((int)$uid);
        foreach ($plan['effects']+['success'=>[],'failure'=>[]] as $operations) {
            $remaining=$state['balance'];
            $version=$state['version'];
            foreach (array_merge($plan['base'],$operations) as $step) {
                $amount=$step['amount'];
                if ($version===PHP_INT_MAX || ($step['operation']==='debit' ? $remaining<$amount : $remaining>PHP_INT_MAX-$amount)) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
                $remaining+=$step['operation']==='debit'?-$amount:$amount;
                ++$version;
            }
        }
        return $plan+['adapter'=>$adapter,'version'=>$state['version']];
    }

    public function confirmBalance(array $steps,array &$plan,string $uid,string $operation,string $confirmation): array
    {
        $receipts=[];
        $source='acs:check:'.hash('sha256',$operation);
        foreach ($steps as $step) {
            $key=$source.':'.$step['ordinal'];
            $intent=['operation_key'=>$key,'operation'=>$step['operation'],'actor_uid'=>(int)$uid,'uid'=>(int)$uid,
                'kind'=>'ability_tokens','amount_minor'=>$step['amount'],'source_ref'=>$key,
                'expected_version'=>$plan['version'],'debit_key'=>$step['operation']==='refund'?$source.':cost':null];
            $receipt=$plan['adapter']->participateCheckTokens($intent,$confirmation);
            if (($receipt['receipt']['status']??null)!=='committed') throw new RuntimeException('ACS_BALANCE_UNAVAILABLE');
            $plan['version']=$receipt['receipt']['owner_version'];
            unset($receipt['receipt']);
            $receipts[]=$receipt;
        }
        return $receipts;
    }

    private function personalInventoryCommand(string $operation,string $key,string $uid,array $scope,array $payload): array
    {
        $request=['schema_version'=>1,'operation'=>$operation,'operation_key'=>$key,
            'actor'=>['uid'=>(int)$uid,'authorization_ref'=>'inventory-owner-v1'],'scope'=>$scope,'payload'=>$payload];
        return $request+['payload_hash'=>AF_ADVINV_OwnerProtocol::payloadHash($request)];
    }
}
