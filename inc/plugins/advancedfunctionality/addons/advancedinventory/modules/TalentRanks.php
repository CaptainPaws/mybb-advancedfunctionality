<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/WriterBoundary.php';

/** Inventory receipts supply ranks. An unambiguous legacy ownership row proves rank one. */
function af_advinv_talent_ranks(int $uid, array $itemIdsByKey): array
{
    global $db;
    $result = $ids = [];
    foreach ($itemIdsByKey as $key=>$itemIds) {
        $idsForKey = array_values(array_unique(array_map('intval',$itemIds)));
        $result[$key] = count($idsForKey) === 1 && $idsForKey[0] > 0 ? 1 : 0;
        if ($result[$key] === 1) $ids[$idsForKey[0]] = $key;
    }
    if (!$ids || !af_advinv_reservation_writers_enabled()) return $result;
    $writer = af_advinv_writer();
    $prefixes = [];
    foreach ($ids as $id=>$key) $prefixes[] = ['item:'.$id.':','item:'.$id.':~'];
    $predicate = implode(' OR ',array_fill(0,count($prefixes),'source_key BETWEEN ? AND ?'));
    $rows = $writer->rows('SELECT source_key,recipient_uid,operation_key,result_json,result_hash,payload_hash FROM '
        .$writer->table('grant_sources')." WHERE source_system='talent_rank' AND (".$predicate.')',
        array_merge(...$prefixes));
    $proven = [];
    foreach ($rows as $row) {
        if (!preg_match('/\Aitem:([1-9][0-9]*):([1-9][0-9]*)\z/D',$row['source_key'],$matches)) continue;
        $id = (int)$matches[1];
        $rank = (int)$matches[2];
        $key = $ids[$id];
        $receipt = json_decode($row['result_json'],true);
        if (!is_array($receipt) || ($receipt['item_id'] ?? null) !== $id || ($receipt['rank'] ?? null) !== $rank
            || ($receipt['talent_key'] ?? null) !== (string)$key || ($receipt['status'] ?? null) !== 'committed'
            || ($receipt['operation_key'] ?? null) !== $row['operation_key'] || ($receipt['payload_hash'] ?? null) !== $row['payload_hash']
            || (int)$row['recipient_uid'] !== $uid || ($receipt['result_hash'] ?? null) !== $row['result_hash']
            || !hash_equals($row['result_hash'],hash('sha256',AF_ADVINV_OwnerProtocol::canonical(array_diff_key($receipt,['result_hash'=>true]))))) {
            $result[$key] = 0;
            continue;
        }
        $proven[$key][$rank] = true;
    }
    foreach ($proven as $key=>$ranks) {
        if (!$result[$key]) continue;
        while (isset($ranks[$result[$key]+1])) $result[$key]++;
        if ($result[$key] !== max(array_keys($ranks))) $result[$key] = 0;
    }
    return $result;
}

/** The paid line determines the rank. A rank change never increments item quantity. */
function af_advinv_deliver_talent_rank(int $uid, int $orderId, int $line, array $item, array $debit): array
{
    global $db,$mybb;
    require_once __DIR__.'/PropertyOperations.php';
    $writer = af_advinv_writer();
    $writer->held($uid);
    $operation = 'shop:talent:'.$orderId.':'.$line;
    $order = $writer->rows('SELECT items_json,status FROM `'.TABLE_PREFIX.'af_shop_orders` WHERE order_id=? AND uid=? FOR UPDATE',
        [$orderId,$uid])[0] ?? null;
    $stored = $order ? (json_decode($order['items_json'],true,64,JSON_THROW_ON_ERROR)[$line] ?? null) : null;
    if (($order['status'] ?? null) !== 'paid' || (int)($mybb->user['uid'] ?? 0) !== $uid || !af_advancedshop_can_buy()
        || !is_array($stored) || AF_ADVINV_OwnerProtocol::canonical($stored) !== AF_ADVINV_OwnerProtocol::canonical($item)
        || ($item['kb_type'] ?? null) !== 'arpg_talent' || ($item['qty'] ?? null) !== 1
        || ($debit['status'] ?? null) !== 'committed' || ($debit['operation'] ?? null) !== 'debit'
        || ($debit['operation_key'] ?? null) !== 'shop:development:'.$orderId.':'.$line
        || ($debit['uid'] ?? null) !== $uid || ($debit['amount_minor'] ?? null) !== $item['price_each']) {
        throw new RuntimeException('INV_SHOP_LINE_CONFLICT');
    }
    $property = new AF_ADVINV_PropertyOperations($db->write_link,new AF_ADVINV_MybbOwnerAccess());
    $property->sourcesReady();
    $prior = $writer->rows('SELECT result_json FROM '.$writer->table('grant_sources').' WHERE operation_key=?',[$operation])[0] ?? null;
    if ($prior) {
        $receipt = json_decode($prior['result_json'],true,64,JSON_THROW_ON_ERROR);
        if (($receipt['balance_hash'] ?? null) !== $debit['result_hash']
            || !hash_equals($receipt['result_hash'],hash('sha256',AF_ADVINV_OwnerProtocol::canonical(array_diff_key($receipt,['result_hash'=>true]))))) {
            throw new RuntimeException('INV_RECEIPT_INTEGRITY');
        }
        return $receipt;
    }
    $offer = $item['development'];
    $rank = $offer['rank'];
    $key = $item['kb_key'];
    if (!is_int($rank) || $rank < 1 || $rank > 32 || $offer['from'] !== $rank - 1) throw new RuntimeException('INV_SHOP_LINE_CONFLICT');
    $existing = $writer->rows('SELECT id FROM '.$writer->table('items')." WHERE uid=? AND entity='abilities' AND subtype='talent'
        AND kb_type='arpg_talent' AND kb_key=? AND qty>0 ORDER BY id LIMIT 2 FOR UPDATE",[$uid,$key]);
    $ids = array_column($existing,'id');
    if ($rank === 1 && !$ids && $offer['item_id'] === 0) {
        $id = af_advancedshop_grant_inventory_item_locked($uid,$item,$orderId,$line);
    } elseif (count($ids) === 1 && (int)$ids[0] === $offer['item_id']
        && af_advinv_talent_ranks($uid,[$key=>$ids])[$key] === $rank - 1) {
        $id = (int)$ids[0];
    } else {
        throw new RuntimeException('INV_SHOP_LINE_CONFLICT');
    }
    if ($id < 1) throw new RuntimeException('INV_SHOP_LINE_CONFLICT');
    $payloadHash = hash('sha256',AF_ADVINV_OwnerProtocol::canonical([$uid,$orderId,$line,$item]));
    $receipt = ['schema_version'=>1,'operation_key'=>$operation,'status'=>'committed','item_id'=>$id,'rank'=>$rank,'talent_key'=>$key,
        'definition_version'=>$offer['definition_version'],'order_id'=>$orderId,'line'=>$line,'balance_hash'=>$debit['result_hash'],
        'payload_hash'=>$payloadHash];
    $receipt['result_hash'] = hash('sha256',AF_ADVINV_OwnerProtocol::canonical($receipt));
    $property->saveSource('talent_rank','item:'.$id.':'.$rank,$uid,$operation,$payloadHash,$receipt);
    $writer->touch($uid);
    return $receipt;
}

/** Inventory cannot turn a loadout change into an item mutation during combat. */
function af_advinv_assert_talent_mutation(int $uid, array $item): void
{
    global $db;
    if (($item['kb_type'] ?? null) !== 'arpg_talent'
        || (!$db->table_exists('af_acs_encounters') && !af_is_addon_enabled('advancedcombatsystem'))
        || !$db->table_exists('af_cs_sheets')) return;
    require_once AF_ADDONS.'advancedcombatsystem/advancedcombatsystem.php';
    $sheets = $db->write_query('SELECT id,build_json FROM '.TABLE_PREFIX.'af_cs_sheets WHERE uid='.$uid.' ORDER BY id FOR UPDATE',true);
    if (!$sheets) throw new RuntimeException('INV_TALENT_LOADOUT_UNAVAILABLE');
    while ($sheet = $db->fetch_array($sheets)) {
        $build = json_decode((string)$sheet['build_json'],true);
        if (!in_array($item['kb_key'],(array)($build['talents']['slots'] ?? []),true)) continue;
        try {
            af_advancedcombatsystem_assert_talent_loadout_editable($uid,(int)$sheet['id']);
        } catch (RuntimeException $error) {
            throw new RuntimeException('INV_TALENT_LOADOUT_LOCKED',0,$error);
        }
    }
}
