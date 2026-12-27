<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/WriterBoundary.php';

function af_advinv_implants_install(): void
{
    global $db;
    $table = TABLE_PREFIX.'af_advinv_implants';
    if (!$db->write_query("CREATE TABLE IF NOT EXISTS `{$table}` (
        item_id INT UNSIGNED NOT NULL,
        uid INT UNSIGNED NOT NULL,
        sheet_id INT UNSIGNED NOT NULL,
        slot_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        active TINYINT UNSIGNED NOT NULL,
        functional TINYINT UNSIGNED NOT NULL,
        definition_json TEXT NOT NULL,
        PRIMARY KEY (item_id),
        KEY owner_sheet (uid,sheet_id,item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",true)) throw new RuntimeException('INV_IMPLANT_SCHEMA_NOT_READY');
}

function af_advinv_implant_storage_ready(): bool
{
    global $db;
    static $ready;
    return $ready ??= $db->table_exists('af_advinv_implants');
}

/** Owner data for an already-authorized sheet. Detached and incompatible definitions cannot contribute. */
function af_advinv_installed_implants(int $uid, int $sheetId, bool $locked = false): array
{
    if (!af_advinv_implant_storage_ready()) return [];
    $writer = af_advinv_writer();
    if ($locked) $writer->held($uid);
    if (!af_is_addon_enabled('knowledgebase')) return [];
    $rows = $writer->rows('SELECT i.*, t.kb_key,t.kb_type,t.subtype,t.qty,t.uid AS item_owner FROM '.$writer->table('implants').' i
        LEFT JOIN '.$writer->table('items').' t ON t.id=i.item_id
        WHERE i.uid=? AND i.sheet_id=? ORDER BY i.item_id'.($locked ? ' FOR UPDATE' : ''),[$uid,$sheetId]);
    if (!$rows) return [];
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    $keys = array_values(array_unique(array_filter(array_column($rows,'kb_key'),'af_kb_implant_token')));
    $catalog = [];
    if ($keys) {
        $where = implode(',',array_fill(0,count($keys),'?'));
        foreach ($writer->rows('SELECT * FROM `'.TABLE_PREFIX.'af_kb_entries` WHERE type=? AND `key` IN ('.$where.')',
            ['arpg_item',...$keys]) as $entry) {
            $key = $entry['key'];
            $catalog[$key] = array_key_exists($key,$catalog) ? null : af_kb_implant_definition($entry);
        }
    }
    $installed = [];
    foreach ($rows as $row) {
        $id = (int)$row['item_id'];
        $definition = $catalog[$row['kb_key']] ?? null;
        $pin = json_decode($row['definition_json'],true);
        $valid = $definition && $pin === $definition['definition_version'] && (int)$row['item_owner'] === $uid
            && $row['kb_type'] === 'arpg_item' && $row['subtype'] === 'implant' && (int)$row['qty'] === 1;
        $installed[$id] = ['id'=>$id,'key'=>$row['kb_key'],'slot'=>$row['slot_key'],'active'=>(int)$row['active'] === 1,
            'functional'=>(int)$row['functional'] === 1,'definition'=>$valid ? array_diff_key($definition,['entry'=>true]) : null,
            'pin'=>$pin,'title'=>$valid ? af_kb_pick_text($definition['entry'],'title') : null];
    }
    return $installed;
}

function af_advinv_assert_implant_detached(int $itemId): void
{
    if (!af_advinv_implant_storage_ready()) return;
    $writer = af_advinv_writer();
    if ($writer->rows('SELECT item_id FROM '.$writer->table('implants').' WHERE item_id=? FOR UPDATE',[$itemId])) {
        throw new RuntimeException('INV_IMPLANT_INSTALLED');
    }
}

/** Apply only from the ACS check transaction after a confirmed consequence. */
function af_advinv_apply_implant_procedure(int $uid, int $sheetId, array $plan, string $operation): array
{
    global $db;
    require_once __DIR__.'/PropertyOperations.php';
    return af_advinv_writer()->participateGrant($uid,static function ($writer) use ($uid,$sheetId,$plan,$operation,$db): array {
        $owner = new AF_ADVINV_PropertyOperations($db->write_link,new AF_ADVINV_MybbOwnerAccess());
        $owner->sourcesReady();
        $engine = $writer->rows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
            [TABLE_PREFIX.'af_advinv_implants'])[0]['ENGINE'] ?? null;
        if ($engine !== 'InnoDB') throw new RuntimeException('INV_IMPLANT_SCHEMA_NOT_READY');
        $intentHash = hash('sha256',AF_ADVINV_OwnerProtocol::canonical([$uid,$sheetId,$plan]));
        $prior = $writer->rows('SELECT payload_hash,result_json,result_hash FROM '.$writer->table('grant_sources')
            .' WHERE operation_key=? FOR UPDATE',[$operation])[0] ?? null;
        if ($prior) {
            $receipt = json_decode($prior['result_json'],true,32,JSON_THROW_ON_ERROR);
            if (!hash_equals($prior['payload_hash'],$intentHash) || ($receipt['result_hash'] ?? null) !== $prior['result_hash']
                || !hash_equals($prior['result_hash'],hash('sha256',AF_ADVINV_OwnerProtocol::canonical(array_diff_key($receipt,['result_hash'=>true]))))) {
                throw new RuntimeException('INV_RECEIPT_INTEGRITY');
            }
            return $receipt;
        }
        $id = $plan['item_id'];
        $item = $writer->item($uid,$id);
        if ($item['kb_type'] !== 'arpg_item' || $item['subtype'] !== 'implant' || $item['kb_key'] !== $plan['key'] || (int)$item['qty'] !== 1) {
            throw new RuntimeException('INV_IMPLANT_UNAVAILABLE');
        }
        $table = $writer->table('implants');
        $row = $writer->rows('SELECT * FROM '.$table.' WHERE item_id=? FOR UPDATE',[$id])[0] ?? null;
        $previous = $row ? ['slot'=>$row['slot_key'],'active'=>(int)$row['active'] === 1,'functional'=>(int)$row['functional'] === 1] : null;
        if ($previous !== $plan['before'] || ($row && ((int)$row['uid'] !== $uid || (int)$row['sheet_id'] !== $sheetId
            || json_decode($row['definition_json'],true,32,JSON_THROW_ON_ERROR) !== $plan['pin']))) {
            throw new RuntimeException('INV_IMPLANT_CHANGED');
        }
        $after = $plan['after'];
        if (!$row) {
            $writer->free($id);
            $writer->query('INSERT INTO '.$table.' (item_id,uid,sheet_id,slot_key,active,functional,definition_json)
                VALUES (?,?,?,?,?,?,?)',[$id,$uid,$sheetId,$after['slot'],(int)$after['active'],(int)$after['functional'],
                json_encode($plan['pin'],JSON_THROW_ON_ERROR)]);
        } elseif ($after === null) {
            $writer->query('DELETE FROM '.$table.' WHERE item_id=?',[$id]);
        } else {
            $writer->query('UPDATE '.$table.' SET active=?,functional=? WHERE item_id=?',
                [(int)$after['active'],(int)$after['functional'],$id]);
        }
        $writer->touch($uid);
        $receipt = ['schema_version'=>1,'operation_key'=>$operation,'status'=>'committed','item_id'=>$id,'sheet_id'=>$sheetId,
            'definition_version'=>$plan['pin'],'before'=>$previous,'after'=>$after,'payload_hash'=>$intentHash];
        $receipt['result_hash'] = hash('sha256',AF_ADVINV_OwnerProtocol::canonical($receipt));
        $owner->saveSource('implant',$operation,$uid,$operation,$intentHash,$receipt);
        return $receipt;
    });
}

function af_advinv_implant_trade_allowed(array $item): bool
{
    if ((int)$item['qty'] !== 1 || !af_is_addon_enabled('knowledgebase')) return false;
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    $entry = af_kb_arpg_acs_lookup('arpg_item',(string)$item['kb_key']);
    $definition = $entry ? af_kb_implant_definition($entry) : null;
    return ($definition['rules']['trade'] ?? false) === true;
}

/** Add status to Inventory's existing authorized card batch. */
function af_advinv_mark_implant_cards(array $items, int $uid): array
{
    $ids = [];
    foreach ($items as $item) {
        if (($item['subtype'] ?? null) === 'implant') $ids[] = (int)$item['id'];
    }
    if (!$ids) return $items;
    $states = [];
    if (af_advinv_implant_storage_ready()) {
        $writer = af_advinv_writer();
        $keys = implode(',',array_fill(0,count($ids),'?'));
        foreach ($writer->rows('SELECT item_id,active,functional FROM '.$writer->table('implants')
            ." WHERE uid=? AND item_id IN ({$keys})",[$uid,...$ids]) as $row) {
            $states[(int)$row['item_id']] = !(int)$row['functional'] ? 'damaged' : ((int)$row['active'] ? 'active' : 'inactive');
        }
    }
    foreach ($items as &$item) {
        if (($item['subtype'] ?? null) === 'implant') $item['implant_state'] = $states[(int)$item['id']] ?? 'detached';
    }
    unset($item);
    return $items;
}

function af_advinv_implant_label(string $state): string
{
    global $lang;
    static $labels;
    $labels ??= (require __DIR__.'/../manifest.php')['lang'];
    $locale = ($lang->language ?? '') === 'russian' ? 'russian' : 'english';
    return $labels[$locale]['front']['af_advinv_implant_'.$state];
}
