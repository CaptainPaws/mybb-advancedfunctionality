<?php
if (!defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

/** Correct a reconciliation association when the immutable Shop delivery identifies another item. */
final class AF_ADVINV_ShopLinkRepair
{
    private const OWNER = 'inventory_shop_link';

    private static function key(int $uid, int $order, int $line): string
    {
        return 'inv-shop-link-'.$uid.'-'.$order.'-'.$line;
    }

    private static function store(): AF_Config_Store
    {
        return new AF_Config_Store($GLOBALS['db'], AF_Owner_Maintenance::ARCHIVE, 1, static fn(array $row): array => $row);
    }

    public static function read(int $uid, int $order, int $line): array
    {
        if (!AF_Owner_Maintenance::allowed()) return [];
        $record = self::store()->read(self::key($uid, $order, $line), [], true);
        return $record['source'] === 'current' ? $record['data'] : [];
    }

    public static function render(string $url): string
    {
        global $mybb;
        if (!AF_Owner_Maintenance::allowed()) return '';
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $uid = $mybb->get_input('link_uid', MyBB::INPUT_INT);
        $order = $mybb->get_input('link_order', MyBB::INPUT_INT);
        $line = $mybb->get_input('link_line', MyBB::INPUT_INT);
        $candidate = $mybb->get_input('link_candidate', MyBB::INPUT_INT);
        $mode = $mybb->get_input('link_mode') === 'restore' ? 'restore' : 'correct';
        $step = $mybb->get_input('shop_link_step');

        $form = '<form method="post" action="'.$esc($url).'"><input type="hidden" name="my_post_key" value="'
            .$esc($mybb->post_code).'">';
        $html = '<h2>Историческая связь заказа и выдачи</h2><p>Исправление фиксирует проверенный ID предмета '
            .'для сверки. Количество, квитанция, закреплённые снимки и записи заказов сохраняются.</p>'.$form
            .'<p><label>UID <input type="number" name="link_uid" min="1" value="'.$uid.'" required></label> '
            .'<label>Заказ <input type="number" name="link_order" min="1" value="'.$order.'" required></label> '
            .'<label>Строка заказа с нуля <input type="number" name="link_line" min="0" value="'.$line.'" required></label> '
            .'<label>ID ошибочно сопоставленного предмета <input type="number" name="link_candidate" min="1" value="'.$candidate.'" required></label></p>'
            .'<p><button name="link_mode" value="correct">Проверить исправление</button> '
            .'<button name="link_mode" value="restore">Проверить отмену исправления</button></p>'
            .'<input type="hidden" name="shop_link_step" value="preview"></form>';
        if ($step === '') return $html;
        try {
            AF_Owner_Maintenance::checkPost();
            if ($uid < 1 || $order < 1 || $line < 0 || $candidate < 1
                || !af_advinv_reservation_writers_enabled()) {
                throw new RuntimeException('Требуются точные идентификаторы и готовый транзакционный writer Inventory.');
            }
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_shop_link') !== 'yes') throw new RuntimeException('Подтвердите план.');
                $ref = self::apply($uid, $order, $line, $candidate, $mode, $mybb->get_input('link_fingerprint'));
                log_admin_action('af_advinv_shop_reconciliation', $order, $line, $ref);
                return $html.'<p role="status">Сверка сохранена. Архив '.$esc($ref).'.</p>';
            }
            if ($step !== 'preview') throw new RuntimeException('Неизвестная операция.');
            $plan = self::plan($uid, $order, $line, $candidate, $mode, false);
            $html .= AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) return $html;
            $html .= $form;
            foreach (['link_uid'=>$uid, 'link_order'=>$order, 'link_line'=>$line, 'link_candidate'=>$candidate,
                'link_mode'=>$mode, 'link_fingerprint'=>AF_Owner_Maintenance::fingerprint($plan)] as $name=>$value) {
                $html .= '<input type="hidden" name="'.$name.'" value="'.$esc((string)$value).'">';
            }
            return $html.'<p><label><input type="checkbox" name="confirm_shop_link" value="yes" required> '
                .'Подтверждаю изменение записи сверки</label> '
                .'<button name="shop_link_step" value="apply">Применить</button></p></form>';
        } catch (Throwable $error) {
            return $html.'<div class="error">'.$esc($error->getMessage()).'</div>';
        }
    }

    private static function plan(int $uid, int $order, int $line, int $candidate, string $mode, bool $lock): array
    {
        global $db;
        $writer = af_advinv_writer();
        $orders = AF_Owner_Maintenance::table('af_shop_orders');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $orderRow = $writer->rows("SELECT uid,status,items_json FROM `{$orders}` WHERE order_id=?{$suffix}", [$order])[0] ?? [];
        if ((int)($orderRow['uid'] ?? 0) !== $uid || $orderRow['status'] !== 'paid') {
            throw new RuntimeException('Оплаченный заказ указанного владельца недоступен.');
        }
        $lines = json_decode($orderRow['items_json'], true, 32, JSON_THROW_ON_ERROR);
        $payload = $lines[$line] ?? null;
        if (!is_array($payload) || ($payload['source_type'] ?? '') === 'appearance_slot') {
            throw new RuntimeException('Строка заказа не является выдачей Inventory.');
        }
        $receipt = $writer->rows('SELECT * FROM '.$writer->table('grant_sources')
            ." WHERE source_system='shop' AND source_key=?{$suffix}", ["order:{$order}:line:{$line}"])[0] ?? [];
        $state = AF_ADVINV_LegacyEvidence::receiptState($receipt, $payload, $uid, $order, $line, $candidate);
        if ($state !== 'CANDIDATE_MISMATCH') throw new RuntimeException('Связь для исправления не доказана: '.$state);
        $result = json_decode($receipt['result_json'], true, 32, JSON_THROW_ON_ERROR);
        $target = $result['item_id'];
        $items = $writer->rows('SELECT * FROM '.$writer->table('items')." WHERE id IN (?,?) ORDER BY id{$suffix}", [$candidate, $target]);
        $byId = array_column($items, null, 'id');
        $blocked = [];
        if ($mode === 'correct' && (int)($byId[$candidate]['uid'] ?? 0) !== $uid) {
            $blocked[] = 'Указанный кандидат не подтверждён у этого владельца.';
        }
        if (isset($byId[$target]) && (int)$byId[$target]['uid'] !== $uid) {
            $blocked[] = 'Текущий предмет из квитанции принадлежит другому владельцу.';
        }
        $dependencies = [];
        foreach ([
            'equipped' => '1=1', 'support_slots' => '1=1', 'reservations' => "status='active'",
            'external_operations' => "status='prepared'",
        ] as $table=>$predicate) {
            $where = $table === 'external_operations'
                ? '(item_id IN (?,?) OR (owner_uid=? AND item_id IS NULL))' : 'item_id IN (?,?)';
            $args = $table === 'external_operations' ? [$candidate, $target, $uid] : [$candidate, $target];
            $dependencies[$table] = $writer->rows('SELECT item_id FROM '.$writer->table($table)
                ." WHERE {$where} AND {$predicate} ORDER BY item_id LIMIT 25{$suffix}", $args);
        }
        if ($db->table_exists('af_aa_active')) {
            $table = AF_Owner_Maintenance::table('af_aa_active');
            $dependencies['appearance'] = $writer->rows("SELECT id,item_id FROM `{$table}`
                WHERE item_id IN (?,?) ORDER BY id LIMIT 25{$suffix}", [$candidate, $target]);
        }
        if ($dependencies['reservations'] || $dependencies['external_operations']) {
            $blocked[] = 'Активный резерв или незавершённая операция владельца.';
        }
        $key = self::key($uid, $order, $line);
        $record = self::store()->read($key, [], true);
        if ($record['source'] !== 'current' && $record['reason'] !== 'not_found') {
            throw new RuntimeException('Журнал сверки недоступен.');
        }
        $previous = $record['data'];
        if ($mode === 'restore' && (($previous['state'] ?? '') !== 'corrected'
            || $previous['candidate'] !== $candidate || $previous['receipt_hash'] !== $receipt['result_hash'])) {
            $blocked[] = 'Подтверждённая запись для отмены отсутствует.';
        }
        if ($mode === 'correct' && ($previous['state'] ?? '') === 'corrected') {
            $blocked[] = 'Запись сверки уже подтверждена.';
        }
        return [
            'key'=>$key, 'uid'=>$uid, 'order'=>$order, 'line'=>$line, 'mode'=>$mode,
            'candidate'=>$candidate, 'receipt_item'=>$target, 'receipt_qty'=>$result['qty'],
            'receipt_hash'=>$receipt['result_hash'], 'payload_hash'=>$receipt['payload_hash'],
            'items'=>$items, 'dependencies'=>$dependencies, 'previous'=>$previous,
            'revision'=>$record['revision'], 'blocked'=>$blocked,
        ];
    }

    private static function apply(int $uid, int $order, int $line, int $candidate, string $mode, string $expected): string
    {
        return AF_Owner_Maintenance::lifecycle('advancedinventory', static function () use ($uid, $order, $line, $candidate, $mode, $expected): string {
            return af_advinv_writer()->run([$uid], static function () use ($uid, $order, $line, $candidate, $mode, $expected): string {
                // The registry and archive are part of the same owner transaction.
                $archive = AF_Owner_Maintenance::table(AF_Owner_Maintenance::ARCHIVE);
                AF_Owner_Maintenance::query("SELECT 1 FROM {$archive} LIMIT 0 FOR UPDATE");
                $metadata = AF_Owner_Maintenance::rows("SELECT ENGINE FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$archive}'");
                if (($metadata[0]['ENGINE'] ?? '') !== 'InnoDB') throw new RuntimeException('INV_RECONCILIATION_ARCHIVE_UNAVAILABLE');
                $plan = self::plan($uid, $order, $line, $candidate, $mode, true);
                $previous = $plan['previous'];
                if (($previous['applied_fingerprint'] ?? '') === $expected && $expected !== '') return $previous['archive'];
                if ($plan['blocked'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                    throw new RuntimeException('План устарел. Повторите диагностику источников.');
                }
                $archiveId = AF_Owner_Maintenance::archive(self::OWNER, $plan);
                $value = [
                    'state'=>$mode === 'correct' ? 'corrected' : 'withdrawn',
                    'uid'=>$uid, 'order'=>$order, 'line'=>$line, 'candidate'=>$candidate,
                    'receipt_item'=>$plan['receipt_item'], 'receipt_hash'=>$plan['receipt_hash'],
                    'applied_fingerprint'=>$expected, 'archive'=>$archiveId,
                ];
                $store = self::store();
                $result = $plan['revision'] === null ? $store->create($plan['key'], $value)
                    : $store->update($plan['key'], $value, $plan['revision']);
                if ($result['status'] !== 'saved' || $store->read($plan['key'], [], true)['data'] !== $value) {
                    throw new RuntimeException('INV_RECONCILIATION_WRITE_NOT_CONFIRMED');
                }
                return $archiveId;
            });
        });
    }
}
