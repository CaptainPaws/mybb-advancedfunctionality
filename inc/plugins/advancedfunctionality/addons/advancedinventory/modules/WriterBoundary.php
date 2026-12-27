<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/OwnerProtocol.php';

/** Shared owner lock for the existing writers. Authorization remains at their entry points. */
final class AF_ADVINV_WriterBoundary
{
    private static array $transactions = [];
    private mysqli $link;
    private string $prefix;

    public function __construct(private object $database)
    {
        $this->link = $database instanceof mysqli ? $database : $database->write_link;
        $this->prefix = (string)TABLE_PREFIX;
        if (!preg_match('/\A[A-Za-z0-9_]{0,30}\z/D', $this->prefix)) throw new RuntimeException('INV_INVALID_PREFIX');
    }

    /** No schema means legacy mode, not permission to create a reservation. Partial schema fails closed. */
    public static function enabled(object $database): bool
    {
        $tables = ['af_advinv_owner_state','af_advinv_external_operations','af_advinv_reservations'];
        $link=$database instanceof mysqli?$database:($database->write_link??null);
        $n=0;
        if ($link instanceof mysqli) {
            foreach ($tables as $table) {
                $stmt=$link->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                if (!$stmt) throw new RuntimeException('INV_SCHEMA_UNAVAILABLE');
                try { $name=TABLE_PREFIX.$table;$stmt->bind_param('s',$name);if (!$stmt->execute()) throw new RuntimeException('INV_SCHEMA_UNAVAILABLE');$n+=(int)$stmt->get_result()->fetch_row()[0]; }
                finally { $stmt->close(); }
            }
        } else {
            foreach ($tables as $table) if ($database->table_exists($table)) $n++;
        }
        if ($n !== 0 && $n !== 3) throw new RuntimeException('INV_SCHEMA_NOT_READY');
        return $n === 3;
    }

    public function run(array $owners, callable $work): mixed
    {
        $owners = array_values(array_unique($owners)); sort($owners, SORT_NUMERIC);
        foreach ($owners as $uid) if (!is_int($uid) || $uid < 1) throw new InvalidArgumentException('INV_INVALID_OWNER');
        $id = spl_object_id($this->link);
        if (isset(self::$transactions[$id])) {
            if (array_diff($owners, self::$transactions[$id])) throw new RuntimeException('INV_LOCK_ORDER');
            return $work($this);
        }
        if (isset($this->database->read_link) && $this->database->read_link !== $this->link) throw new RuntimeException('INV_AUTHORITATIVE_READ_REQUIRED');
        if ($this->link->character_set_name() !== 'utf8mb4' || (int)$this->rows('SELECT @@autocommit AS a')[0]['a'] !== 1) throw new RuntimeException('INV_AMBIENT_TRANSACTION');
        try { $this->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'); }
        catch (Throwable $e) { throw new RuntimeException('INV_AMBIENT_TRANSACTION'); }
        (new AF_ADVINV_OwnerProtocol($this->link))->assertStorage();
        $locks = [];
        $started = $committing = false;
        try {
            $name = $this->rows('SELECT DATABASE() AS n')[0]['n'];
            foreach ($owners as $uid) {
                // Same advisory namespace used by Shop/Appearance. Always before SQL locks.
                $key = 'af_aa_owner_'.sha1($name.':'.$this->prefix.':'.$uid);
                if ((int)$this->rows('SELECT GET_LOCK(?,10) AS n',[$key])[0]['n'] !== 1) throw new RuntimeException('INV_OWNER_BUSY');
                $locks[] = $key;
            }
            if (!$this->link->begin_transaction()) throw new RuntimeException('INV_BEGIN_FAILED');
            $started = true;
            foreach ($owners as $uid) {
                $this->query('INSERT INTO '.$this->table('owner_state').' (uid,inventory_version) VALUES (?,1) ON DUPLICATE KEY UPDATE uid=uid',[$uid]);
                $this->rows('SELECT uid FROM '.$this->table('owner_state').' WHERE uid=? FOR UPDATE',[$uid]);
            }
            self::$transactions[$id] = $owners;
            $result = $work($this);
            $committing = true;
            if (!$this->link->commit()) throw new RuntimeException('INV_WRITE_OUTCOME_UNKNOWN');
            return $result;
        } catch (Throwable $e) {
            if ($committing) throw new RuntimeException('INV_WRITE_OUTCOME_UNKNOWN');
            if ($started && !$this->link->rollback()) throw new RuntimeException('INV_WRITE_OUTCOME_UNKNOWN');
            throw $e;
        } finally {
            unset(self::$transactions[$id]);
            foreach (array_reverse($locks) as $key) $this->query('SELECT RELEASE_LOCK(?)',[$key]);
        }
    }

    public static function assertOwnedTransaction(mysqli $connection, int $owner): void
    {
        if (!in_array($owner,self::$transactions[spl_object_id($connection)] ?? [],true)) {
            throw new RuntimeException('INV_WRITER_BOUNDARY_REQUIRED');
        }
    }

    /** Same InnoDB owner row as standalone writers. The parent owns COMMIT and releases the row locks. */
    public function participateGrant(int $uid,callable $work): mixed
    {
        if (!class_exists('AF_ACS_TransactionManager',false)) throw new RuntimeException('INV_WRITER_BOUNDARY_REQUIRED');
        AF_ACS_TransactionManager::assertOwnedConnection($this->link);
        $id=spl_object_id($this->link);
        if ($uid<1 || isset(self::$transactions[$id])) throw new RuntimeException('INV_WRITER_BOUNDARY_REQUIRED');
        $this->query('INSERT INTO '.$this->table('owner_state').' (uid,inventory_version) VALUES (?,1) ON DUPLICATE KEY UPDATE uid=uid',[$uid]);
        $this->rows('SELECT uid FROM '.$this->table('owner_state').' WHERE uid=? FOR UPDATE',[$uid]);
        self::$transactions[$id]=[$uid];
        try { return $work($this); }
        finally { unset(self::$transactions[$id]); }
    }

    public function item(int $uid, int $itemId): array
    {
        $row = $this->rows('SELECT * FROM '.$this->table('items').' WHERE id=? AND uid=? FOR UPDATE',[$itemId,$uid])[0] ?? null;
        if (!$row) throw new RuntimeException('INV_ITEM_NOT_OWNED');
        if ((int)$row['qty'] <= 0) throw new RuntimeException('INV_INVENTORY_INTEGRITY');
        return $row;
    }
    public function free(int $itemId): void
    {
        require_once __DIR__.'/Implants.php';
        af_advinv_assert_implant_detached($itemId);
        if ($this->rows('SELECT id FROM '.$this->table('reservations')." WHERE item_id=? AND status='active' ORDER BY id FOR UPDATE",[$itemId])) {
            throw new RuntimeException('INV_ITEM_RESERVED: предмет зарезервирован; сначала освободите резерв');
        }
    }
    public function touch(int $uid): void
    {
        if ($this->query('UPDATE '.$this->table('owner_state').' SET inventory_version=inventory_version+1 WHERE uid=? AND inventory_version BETWEEN 1 AND 9007199254740990',[$uid]) !== 1) throw new RuntimeException('INV_VERSION_EXHAUSTED');
    }

    /** Choose from the authoritative loadout under the same owner lock as the write. */
    public function equip(int $uid, int $itemId, string $slot, int $replaceItemId): array
    {
        if ($uid < 1 || $itemId < 1) throw new RuntimeException('INV_ITEM_NOT_OWNED');
        $guarded = self::enabled($this->database);
        $work = function () use ($uid, $itemId, $slot, $replaceItemId, $guarded): array {
            $item = $this->item($uid,$itemId);
            $allowed = af_inv_candidate_slots_for_item($item);
            if (!$allowed || af_inv_is_consumable_item($item) || ($slot !== '' && !in_array($slot,$allowed,true))) {
                throw new RuntimeException('INV_INVALID_SLOT');
            }
            $occupants = [];
            foreach ($this->rows('SELECT e.equip_slot,e.item_id,i.kb_type,i.meta_json FROM '.$this->table('equipped')
                .' e LEFT JOIN '.$this->table('items').' i ON i.id=e.item_id AND i.uid=e.uid WHERE e.uid=? FOR UPDATE',[$uid]) as $row) {
                $physical = $row['equip_slot'];
                $occupants[$physical][$physical] = (int)$row['item_id'];
                $position = af_inv_legacy_accessory_position($physical,$row);
                $occupants[$position][$physical] = (int)$row['item_id'];
            }
            if ($slot === '') {
                $freeSlot = '';
                foreach ($allowed as $candidate) {
                    $bound = $occupants[$candidate] ?? [];
                    if (count($bound) === 1 && in_array($itemId,$bound,true)) {
                        return ['ok'=>true,'slot'=>array_key_first($bound)];
                    }
                    if (!$bound && $freeSlot === '') $freeSlot = $candidate;
                }
                $slot = $freeSlot !== '' ? $freeSlot : $allowed[0];
            }
            $current = $occupants[$slot] ?? [];
            if (count($current) > 1) {
                return ['ok'=>false,'error'=>'Слот занят несколькими старыми привязками. Снимите нужный предмет в Inventory.'];
            }
            $oldSlot = array_key_first($current);
            $oldId = $oldSlot === null ? 0 : $current[$oldSlot];
            if ($oldId === $itemId) return ['ok'=>true,'slot'=>$oldSlot];
            if ($replaceItemId !== $oldId) {
                return ['ok'=>false,'error'=>$replaceItemId > 0
                    ? 'Содержимое слота изменилось. Обновите список экипировки.'
                    : 'Выбранная позиция занята. Подтвердите замену.',
                    'replacement'=>$replaceItemId === 0 && $oldId > 0
                        ? ['slot'=>$slot,'label'=>af_inv_equipment_slots()[$slot], 'item_id'=>$oldId] : null];
            }

            if ($guarded) {
                if ($oldSlot !== null && $oldSlot !== $slot) $this->unbind($uid,$oldSlot,$oldId,false);
                $this->bind($uid,$itemId,$slot,false);
            } else {
                if ($oldId > 0) $this->item($uid,$oldId);
                $table = $this->table('equipped');
                $this->query('DELETE FROM '.$table.' WHERE uid=? AND (item_id=? OR equip_slot=?)',[$uid,$itemId,$oldSlot ?? $slot]);
                $this->query('INSERT INTO '.$table.' (uid,equip_slot,item_id,updated_at) VALUES (?,?,?,?)',[$uid,$slot,$itemId,time()]);
            }
            return ['ok'=>true,'slot'=>$slot];
        };
        if ($guarded) return $this->run([$uid],$work);

        // Sites without the reservation schema still need an atomic slot check.
        $name = $this->rows('SELECT DATABASE() AS n')[0]['n'];
        $key = 'af_aa_owner_'.sha1($name.':'.$this->prefix.':'.$uid);
        if ((int)$this->rows('SELECT GET_LOCK(?,10) AS n',[$key])[0]['n'] !== 1) throw new RuntimeException('INV_OWNER_BUSY');
        try {
            if (!$this->link->begin_transaction()) throw new RuntimeException('INV_BEGIN_FAILED');
            try {
                $result = $work();
                if (!$this->link->commit()) throw new RuntimeException('INV_WRITE_OUTCOME_UNKNOWN');
                return $result;
            } catch (Throwable $error) {
                $this->link->rollback();
                throw $error;
            }
        } finally {
            $this->query('SELECT RELEASE_LOCK(?)',[$key]);
        }
    }

    public function bind(int $uid, int $itemId, string $slot, bool $support): void
    {
        $this->run([$uid], function () use ($uid,$itemId,$slot,$support) {
            $table = $support ? 'support_slots' : 'equipped'; $column = $support ? 'slot_code' : 'equip_slot';
            $old = $this->rows('SELECT item_id FROM '.$this->table($table).' WHERE uid=? AND '.$column.'=?',[$uid,$slot]);
            $ids = array_unique([$itemId,...array_map(static fn($r)=>(int)$r['item_id'],$old)]); sort($ids,SORT_NUMERIC);
            foreach ($ids as $id) { $row=$this->item($uid,$id); $this->free($id); if ($id===$itemId) $item=$row; }
            if ($support) {
                $configs=af_inv_support_slots();
                if (!af_inv_is_consumable_item($item) || !isset($configs[$slot])) throw new RuntimeException('INV_INVALID_SLOT');
            } elseif (!in_array($slot,af_inv_candidate_slots_for_item($item),true)) throw new RuntimeException('INV_INVALID_SLOT');
            $this->query('DELETE FROM '.$this->table($table).' WHERE uid=? AND item_id=?',[$uid,$itemId]);
            if ($support) $this->query('INSERT INTO '.$this->table($table).' (uid,slot_code,item_id,sortorder,created_at,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_id=VALUES(item_id),sortorder=VALUES(sortorder),updated_at=VALUES(updated_at)',[$uid,$slot,$itemId,(int)($configs[$slot]['sortorder']??0),time(),time()]);
            else $this->query('INSERT INTO '.$this->table($table).' (uid,equip_slot,item_id,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE item_id=VALUES(item_id),updated_at=VALUES(updated_at)',[$uid,$slot,$itemId,time()]);
            $this->touch($uid);
        });
    }
    public function unbind(int $uid, string $slot, int $itemId, bool $support): void
    {
        $this->run([$uid], function () use ($uid,$slot,$itemId,$support) {
            $table=$support?'support_slots':'equipped'; $column=$support?'slot_code':'equip_slot';
            $where=$slot!==''?$column.'=?':'item_id=?'; $value=$slot!==''?$slot:$itemId;
            $params = [$uid,$value];
            if ($slot !== '' && $itemId > 0 && !$support) {
                $where .= ' AND item_id=?';
                $params[] = $itemId;
            }
            $rows=$this->rows('SELECT item_id FROM '.$this->table($table).' WHERE uid=? AND '.$where.' ORDER BY item_id',$params);
            foreach ($rows as $row) { $this->item($uid,(int)$row['item_id']); $this->free((int)$row['item_id']); }
            if ($this->query('DELETE FROM '.$this->table($table).' WHERE uid=? AND '.$where,$params)) $this->touch($uid);
        });
    }
    public function delete(int $uid, array $ids): array
    {
        sort($ids,SORT_NUMERIC);
        return $this->run([$uid],function () use ($uid,$ids) {
            $items=[];
            foreach (array_unique($ids) as $id) { $item=$this->item($uid,$id); $this->free($id); $items[]=$item; }
            // Appearance cleanup has independent callbacks; do not silently join it to this tx.
            foreach ($items as $item) if (!empty(af_advinv_resolve_appearance_item($item)['is_visual_item'])) throw new RuntimeException('INV_APPEARANCE_DELETE_REQUIRES_PROTOCOL');
            foreach ($items as $item) $this->assertTalentMutation($uid,$item);
            foreach ($items as $item) {
                foreach (['equipped','support_slots'] as $table) $this->query('DELETE FROM '.$this->table($table).' WHERE uid=? AND item_id=?',[$uid,$item['id']]);
                $this->query('DELETE FROM '.$this->table('items').' WHERE uid=? AND id=?',[$uid,$item['id']]);
            }
            if ($items) $this->touch($uid);
            return array_map(static fn($r)=>(int)$r['id'],$items);
        });
    }
    public function decrement(int $uid, int $id, int $qty): bool
    {
        if ($qty < 1) return false;
        return $this->run([$uid],function () use ($uid,$id,$qty) {
            $item=$this->item($uid,$id); $this->free($id);
            if ($qty>(int)$item['qty']) return false;
            if ($qty===(int)$item['qty']) $this->delete($uid,[$id]);
            else {
                $this->assertTalentMutation($uid,$item);
                $this->query('UPDATE '.$this->table('items').' SET qty=qty-?,updated_at=? WHERE id=? AND uid=?',[$qty,time(),$id,$uid]);
                $this->touch($uid);
            }
            return true;
        });
    }
    public function update(int $uid, int $id, int $qty, string $entity, string $slot): void
    {
        if ($qty<1) throw new RuntimeException('INV_INVALID_QUANTITY');
        $this->run([$uid],function () use ($uid,$id,$qty,$entity,$slot) {
            $item = $this->item($uid,$id);
            $this->free($id);
            $this->assertTalentMutation($uid,$item);
            if ($item['subtype'] === 'implant' && ($qty !== 1 || ($entity !== '' && $entity !== 'resources')
                || ($slot !== '' && $slot !== 'resources'))) throw new RuntimeException('INV_IMPLANT_UNAVAILABLE');
            $sql='UPDATE '.$this->table('items').' SET qty=?,updated_at=?';$params=[$qty,time()];
            if ($entity!=='') { $sql.=',entity=?';$params[]=$entity; }
            if ($slot!=='') { $sql.=',slot=?';$params[]=$slot; }
            $this->query($sql.' WHERE uid=? AND id=?',[...$params,$uid,$id]);$this->touch($uid);
        });
    }
    private function assertTalentMutation(int $uid, array $item): void
    {
        if (($item['kb_type'] ?? null) !== 'arpg_talent') return;
        require_once __DIR__.'/TalentRanks.php';
        af_advinv_assert_talent_mutation($uid,$item);
    }

    public function held(int $uid): void
    {
        if (!in_array($uid,self::$transactions[spl_object_id($this->link)]??[],true)) throw new RuntimeException('INV_WRITER_BOUNDARY_REQUIRED');
    }
    public function loadout(int $uid, string|array $slot, callable $work): mixed
    {
        return $this->run([$uid],function () use ($uid,$slot,$work) {
            $ids=[];foreach ((array)$slot as $code) {
                foreach ($this->rows('SELECT item_id FROM '.$this->table('equipped').' WHERE uid=? AND equip_slot=?',[$uid,$code]) as $row) $ids[]=(int)$row['item_id'];
            }
            $ids=array_unique($ids);sort($ids,SORT_NUMERIC);
            foreach ($ids as $id) { $this->item($uid,$id);$this->free($id); }
            $result=$work();$this->touch($uid);return $result;
        });
    }
    public function sell(int $uid, int $itemId, int $qty): array
    {
        if ($qty<1) throw new RuntimeException('INV_INVALID_QUANTITY');
        return $this->run([$uid],function () use ($uid,$itemId,$qty) {
            global $mybb;
            // Read-only early denial under owner guard, before any external Balance effect.
            if ($this->rows('SELECT id FROM '.$this->table('reservations')." WHERE item_id=? AND status='active'",[$itemId])) throw new RuntimeException('INV_ITEM_RESERVED: предмет зарезервирован');
            if (!defined('AF_BALANCE_TABLE') || !function_exists('af_balance_get') || !function_exists('af_shop_add_balance')) throw new RuntimeException('INV_BALANCE_UNAVAILABLE');
            $tables=[AF_BALANCE_TABLE];
            if (!empty($mybb->settings['af_balance_tx_enable'])) $tables[]=AF_BALANCE_TX_TABLE;
            foreach ($tables as $table) {
                $engine=$this->rows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$this->prefix.$table])[0]['ENGINE']??null;
                if ($engine!=='InnoDB') throw new RuntimeException('INV_BALANCE_NOT_TRANSACTIONAL');
            }
            af_balance_get($uid);
            $this->rows('SELECT uid FROM `'.$this->prefix.AF_BALANCE_TABLE.'` WHERE uid=? FOR UPDATE',[$uid]);
            $item=$this->item($uid,$itemId);$this->free($itemId);
            if ($qty>(int)$item['qty']) throw new RuntimeException('INV_QUANTITY_EXCEEDED');
            if ($item['subtype'] === 'implant' && !af_advinv_implant_trade_allowed($item)) {
                throw new RuntimeException('INV_IMPLANT_TRADE_DENIED');
            }
            $sale=af_advinv_item_sale_profile($item,$qty);
            if (empty($sale['can_sell']) || !in_array($sale['currency'],['credits','ability_tokens'],true)) throw new RuntimeException('INV_SELL_PRICE_UNAVAILABLE');
            $binding=$this->rows('SELECT equip_slot FROM '.$this->table('equipped').' WHERE uid=? AND item_id=?',[$uid,$itemId]);
            if ($qty<(int)$item['qty'] && $binding) throw new RuntimeException('INV_EQUIPPED_PARTIAL_SALE');
            $before=af_shop_get_balance($uid,$sale['currency']);
            $this->decrement($uid,$itemId,$qty);
            af_shop_add_balance($uid,$sale['currency'],$sale['sell_total_minor'],'inventory_sell',['item_id'=>$itemId,'qty'=>$qty]);
            if (af_shop_get_balance($uid,$sale['currency'])!==$before+$sale['sell_total_minor']) throw new RuntimeException('INV_BALANCE_WRITE_FAILED');
            return ['ok'=>true,'sold_qty'=>$qty,'sold_minor'=>$sale['sell_total_minor'],'sold_major'=>$sale['sell_total_major'],'item_qty_left'=>(int)$item['qty']-$qty,'currency'=>$sale['currency'],'currency_symbol'=>$sale['currency_symbol']];
        });
    }
    public function insertId(): int { return $this->link->insert_id; }
    public function table(string $name): string { return '`'.$this->prefix.'af_advinv_'.$name.'`'; }
    public function rows(string $sql, array $params=[]): array { return $this->statement($sql,$params)['rows']; }
    public function query(string $sql, array $params=[]): int { return $this->statement($sql,$params)['affected']; }
    private function statement(string $sql, array $params): array
    {
        $stmt=$this->link->prepare($sql);if (!$stmt) throw new RuntimeException('INV_DATABASE_ERROR');
        try {
            if ($params) { $values=array_map(static fn($v)=>$v===null?null:(string)$v,$params); if (!$stmt->bind_param(str_repeat('s',count($values)),...$values)) throw new RuntimeException('INV_DATABASE_ERROR'); }
            if (!$stmt->execute()) throw new RuntimeException('INV_DATABASE_ERROR');
            $result=$stmt->get_result();return ['rows'=>$result?$result->fetch_all(MYSQLI_ASSOC):[],'affected'=>$stmt->affected_rows];
        } finally { $stmt->close(); }
    }
}

function af_advinv_reservation_writers_enabled(): bool
{
    global $db; return is_object($db) && AF_ADVINV_WriterBoundary::enabled($db);
}
function af_advinv_writer(): AF_ADVINV_WriterBoundary
{
    global $db; return new AF_ADVINV_WriterBoundary($db);
}
function af_advinv_writer_http(callable $work): mixed
{
    try { return $work(); }
    catch (Throwable $e) { af_advancedinventory_json(['ok'=>false,'error'=>$e instanceof mysqli_sql_exception?'INV_DATABASE_ERROR':$e->getMessage()],409); }
}
function af_advinv_maintenance_gate(): void
{
    if (af_advinv_reservation_writers_enabled()) throw new RuntimeException('INV_MAINTENANCE_REQUIRES_OFFLINE_PROTOCOL');
}
