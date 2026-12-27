<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'balance/modules/RewardCredit.php';

final class AF_AdvancedShop_DevelopmentTokenAuthority implements AF_BALANCE_TokenAuthority
{
    public function authorizeToken(array $intent): array
    {
        global $mybb;
        $uid = (int)($mybb->user['uid'] ?? 0);
        if ($intent['uid'] !== $uid || $intent['actor_uid'] !== $uid || !af_advancedshop_can_buy()
            || !preg_match('/\Ashop:development:([1-9][0-9]*):(0|[1-9][0-9]*)\z/D',$intent['operation_key'],$match)
            || $intent['source_ref'] !== 'order:'.$match[1].':line:'.$match[2] || $intent['operation'] !== 'debit') return [];
        $order = af_advinv_writer()->rows('SELECT items_json,status FROM `'.TABLE_PREFIX.'af_shop_orders`
            WHERE order_id=? AND uid=?',[$match[1],$uid])[0] ?? null;
        if (($order['status'] ?? null) !== 'paid') return [];
        $line = json_decode($order['items_json'],true,64,JSON_THROW_ON_ERROR)[(int)$match[2]] ?? [];
        if (($line['kb_type'] ?? null) !== 'arpg_competency' || ($line['currency'] ?? null) !== 'ability_tokens'
            || ($line['qty'] ?? null) !== 1 || ($line['price_each'] ?? null) !== $intent['amount_minor']
            || ($line['development']['price'] ?? null) !== $intent['amount_minor']) return [];
        return $intent + ['authority_ref'=>'advancedshop:competency',
            'confirmation_ref'=>hash('sha256',json_encode($line,JSON_THROW_ON_ERROR))];
    }
}

function af_advancedshop_competency_quote(int $uid, array $items, bool $locked = false): array
{
    global $db;
    if (!$items) return ['subject'=>null,'offers'=>[]];
    if (!af_is_addon_enabled('characterworkflow') || !af_is_addon_enabled('charactersheets')
        || !af_is_addon_enabled('advancedinventory') || !af_advinv_reservation_writers_enabled()) {
        throw new RuntimeException('development_unavailable');
    }
    af_charactersheets_require_modules(['specializations','combat_snapshot']);
    require_once AF_ADDONS.'characterworkflow/modules/competency_development.php';
    if (!AF_CWF_LegacyCompetencies::enabled() || !AF_CWF_CharacterOperationStore::ready()) {
        throw new RuntimeException('development_unavailable');
    }
    $tid = (int)(af_characterworkflow_resolve_active_application($uid)['tid'] ?? 0);
    if ($tid < 1 || ($locked && !af_atf_spec_lock($tid))) throw new RuntimeException('development_unavailable');
    $subject = AF_CWF_LegacyCompetencies::subject($tid,false,$locked);
    if (!$subject || (int)$subject['sheet']['uid'] !== $uid) throw new RuntimeException('development_unavailable');
    $keys = array_column($items,'kb_key');
    if (count($keys) !== count(array_unique($keys))) throw new RuntimeException('operation_state_changed');
    $permanent = AF_CWF_CompetencyDevelopment::preview($subject,$keys);
    $effective = AF_CWF_CompetencyDevelopment::preview($subject,$keys,true);
    $offers = [];
    foreach ($items as $index=>$item) {
        $key = $item['kb_key'];
        $slotId = $item['slot_id'];
        $rank = af_advancedshop_json_decode_assoc($item['slot_meta_json'])['competency_rank'] ?? null;
        $option = $permanent['options'][$key] ?? [];
        $query = $db->write_query('SELECT s.price,s.meta_json,s.stock,s.enabled,s.currency,s.kb_type,s.kb_key,c.enabled AS category_enabled
            FROM '.TABLE_PREFIX.'af_shop_slots s JOIN '.TABLE_PREFIX.'af_shop_categories c ON c.cat_id=s.cat_id AND c.shop_id=s.shop_id
            WHERE s.slot_id='.(int)$slotId.($locked ? ' FOR UPDATE' : ''),true);
        $slot = $query ? $db->fetch_array($query) : null;
        if (!$slot || empty($slot['enabled']) || empty($slot['category_enabled']) || (int)$slot['stock'] === 0
            || $slot['kb_type'] !== 'arpg_competency' || $slot['kb_key'] !== $key
            || $slot['currency'] !== 'ability_tokens' || $item['currency'] !== 'ability_tokens' || $item['qty'] !== 1
            || $slot['meta_json'] !== $item['slot_meta_json'] || (int)$slot['price'] !== $item['price_each'] || $item['price_each'] <= 0
            || !is_int($rank) || $rank !== ($option['rank'] ?? null) || $rank !== ($effective['options'][$key]['rank'] ?? null)) {
            throw new RuntimeException('operation_state_changed');
        }
        $offers[$index] = ['slot_id'=>$slotId,'key'=>$key,'rank'=>$rank,'from'=>$option['from'],
            'definition_version'=>$option['definition_version'],'sheet_id'=>(int)$subject['sheet']['id'],'tid'=>$tid,
            'price'=>$item['price_each'],'character_revision'=>$permanent['revision'],'sheet_fingerprint'=>$permanent['sheet'],
            'accepted_at'=>$subject['accepted_at']];
    }
    return ['subject'=>$subject,'offers'=>$offers];
}

function af_advancedshop_competency_cart_permit(string $checkoutKey, array $offers): string
{
    ksort($offers,SORT_NUMERIC);
    return hash_hmac('sha256',json_encode([$checkoutKey,$offers],JSON_THROW_ON_ERROR),
        (string)$GLOBALS['mybb']->user['loginkey']);
}

function af_advancedshop_deliver_competency(int $uid, int $orderId, int $index, array $subject, array $offer): void
{
    global $db;
    $balance = new AF_BALANCE_RewardCredit($db->write_link,tokenAuthority:new AF_AdvancedShop_DevelopmentTokenAuthority());
    $state = $balance->tokenBalanceForShop($uid);
    $intent = ['operation_key'=>'shop:development:'.$orderId.':'.$index,'operation'=>'debit','actor_uid'=>$uid,'uid'=>$uid,
        'kind'=>'ability_tokens','amount_minor'=>$offer['price'],'source_ref'=>'order:'.$orderId.':line:'.$index,
        'expected_version'=>$state['version'],'debit_key'=>null];
    $receipt = $balance->participateShopDebit($intent);
    AF_CWF_CompetencyDevelopment::acceptPurchase($subject,$offer,$receipt);
    $slot = (int)$offer['slot_id'];
    if (!$db->write_query('UPDATE '.TABLE_PREFIX.'af_shop_slots SET stock=stock-1 WHERE slot_id='.$slot.' AND stock>0',true)) {
        throw new RuntimeException('operation_state_changed');
    }
}
