<?php
if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}

/** Read-only reconciliation. A candidate selected by the administrator is not proof of delivery. */
final class AF_ADVINV_LegacyEvidence
{
    public static function render(string $url): string
    {
        global $mybb;
        $html = self::renderCorrection($url);
        $html .= '<h2>Сверка исторических выдач</h2><form method="post" action="'
            . AF_Owner_Maintenance::esc($url) . '"><input type="hidden" name="my_post_key" value="'
            . AF_Owner_Maintenance::esc($mybb->post_code) . '">'
            . '<label>UID <input type="number" min="1" name="evidence_uid" required></label> '
            . '<label>Заказ Shop <input type="number" min="1" name="evidence_order"></label> '
            . '<label>Сравнить с заказом <input type="number" min="1" name="compare_order"></label> '
            . '<label>Предмет Inventory <input type="number" min="1" name="evidence_item"></label> '
            . '<button name="repair_step" value="evidence">Сверить</button></form>';
        if ($mybb->get_input('repair_step') !== 'evidence') {
            return $html;
        }
        try {
            AF_Owner_Maintenance::checkPost();
            $uid = $mybb->get_input('evidence_uid', MyBB::INPUT_INT);
            if ($uid <= 0) {
                throw new RuntimeException('Укажите владельца выдачи.');
            }
            $orderId = $mybb->get_input('evidence_order', MyBB::INPUT_INT);
            $otherOrder = $mybb->get_input('compare_order', MyBB::INPUT_INT);
            $itemId = $mybb->get_input('evidence_item', MyBB::INPUT_INT);
            return $html . AF_Owner_Maintenance::preview(self::inspect($uid, $orderId, $otherOrder, $itemId));
        } catch (Throwable $error) {
            return $html . '<div class="error">' . AF_Owner_Maintenance::esc($error->getMessage()) . '</div>';
        }
    }

    private static function renderCorrection(string $url): string
    {
        require_once __DIR__.'/ShopLinkRepair.php';
        return AF_ADVINV_ShopLinkRepair::render($url);
    }

    private static function inspect(int $uid, int $orderId, int $otherOrder, int $itemId): array
    {
        global $db;
        $report = ['uid' => $uid, 'sources' => [], 'orders' => [], 'dependencies' => [], 'decision' => []];
        foreach (['af_inventory_items', 'af_shop_inventory_legacy'] as $source) {
            if ($db->table_exists($source) && $db->field_exists('inv_id', $source)) {
                $report['sources'][$source] = self::read($source, "uid={$uid}", 'inv_id DESC', 25);
            }
        }
        $item = $itemId > 0 ? self::read(AF_ADVINV_TABLE_ITEMS, "uid={$uid} AND id={$itemId}", 'id', 1) : [];
        $report['inventory_item'] = $item;
        $report['quantity_evidence'] = $item ? [
            'current_stack_qty' => (int)$item[0]['qty'],
            'historical_consumption' => 'NOT_ESTABLISHED_FROM_CURRENT_QUANTITY',
        ] : [];
        foreach (array_unique([$orderId, $otherOrder]) as $number) {
            if ($number < 1) {
                continue;
            }
            $order = self::read('af_shop_orders', "uid={$uid} AND order_id={$number}", 'order_id', 1)[0] ?? [];
            if (!$order) {
                $report['decision'][] = "Заказ {$number} у указанного владельца не найден.";
                continue;
            }
            $entry = ['order' => $order, 'lines' => [], 'balance' => []];
            if ($db->table_exists('af_balance_tx')) {
                $entry['balance'] = self::read('af_balance_tx', "uid={$uid}
                    AND reason IN ('shop_purchase','shop_refund')
                    AND ((ref_type='order' AND ref_id={$number})
                        OR IF(JSON_VALID(meta_json),JSON_UNQUOTE(JSON_EXTRACT(meta_json,'$.order_id')),NULL)='{$number}')",
                    'id', 25);
            }
            $lines = json_decode((string)$order['items_json'], true);
            if (!is_array($lines)) {
                $report['decision'][] = "Заказ {$number}: состав заказа не читается.";
                $report['orders'][$number] = $entry;
                continue;
            }
            foreach (array_slice($lines, 0, 25, true) as $line => $payload) {
                if (!is_int($line) || $line < 0 || !is_array($payload)) {
                    continue;
                }
                $receipt = self::read('af_advinv_grant_sources',
                    "source_system='shop' AND source_key='order:{$number}:line:{$line}'", 'source_key', 1)[0] ?? [];
                $slot = self::read('af_aa_slot_grants', "source_key LIKE 'shop:{$number}:{$line}:%'", 'id', 1)[0] ?? [];
                if ($slot && (int)$slot['uid'] !== $uid) {
                    $slot = ['status' => 'OWNER_CONFLICT'];
                }
                $state = self::receiptState($receipt, $payload, $uid, $number, $line, $itemId);
                $entry['lines'][$line] = ['state' => $state, 'receipt' => $receipt, 'slot_grant' => $slot];
            }
            $entry['truncated_lines'] = max(0, count($lines) - 25);
            $links = [];
            foreach (array_keys($entry['lines']) as $line) {
                $mapping = AF_ADVINV_ShopLinkRepair::read($uid, $number, $line);
                if ($mapping === []) continue;
                if (($mapping['state'] ?? '') === 'corrected'
                    && ($mapping['receipt_hash'] ?? '') !== ($entry['lines'][$line]['receipt']['result_hash'] ?? null)) {
                    $mapping['state'] = 'RECEIPT_CHANGED';
                }
                $links[$line] = $mapping;
            }
            $entry['confirmed_reconciliation'] = $links;
            $report['orders'][$number] = $entry;
        }

        if ($item) {
            $report['dependencies'] = [
                'equipped' => self::read('af_advinv_equipped', "uid={$uid} AND item_id={$itemId}", 'item_id', 25),
                'support_slots' => self::read('af_advinv_support_slots', "uid={$uid} AND item_id={$itemId}", 'item_id', 25),
                'reservations' => self::read('af_advinv_reservations', "owner_uid={$uid} AND item_id={$itemId}", 'id', 25),
                'owner_operations' => self::read('af_advinv_external_operations',
                    "owner_uid={$uid} AND item_id={$itemId}", 'operation_key', 25),
                'prepared_operations' => self::read('af_advinv_external_operations',
                    "owner_uid={$uid} AND status='prepared' AND (item_id IS NULL OR item_id={$itemId})", 'operation_key', 25),
                'legacy_appearance' => self::read('af_aa_active', "entity_type='user' AND entity_id={$uid} AND item_id={$itemId}", 'id', 25),
            ];
        }
        $report['dependencies']['assignments'] = self::read('af_aa_assignments', "entity_type='user' AND entity_id={$uid}", 'id', 25);
        $report['dependencies']['slot_grants'] = self::read('af_aa_slot_grants', "uid={$uid}", 'id', 25);
        if (count($report['orders']) > 1) {
            $report['decision'][] = 'Разные ID заказа — самостоятельные записи истории. Сохраняются обе; совпадающий предмет может быть общим стеком.';
        }
        $report['decision'][] = 'Если квитанция отсутствует, сверить исходный заказ, старую выдачу и журнал списания. '
            . 'Отсутствие квитанции не доказывает отсутствие покупки. Повторная выдача недоступна.';
        $report['decision'][] = 'При несовпадении владельца, квитанции или выбранной связки сохраняются все записи. '
            . 'Указание ID предмета само по себе не создаёт связь.';
        return $report;
    }

    public static function receiptState(array $receipt, array $line, int $uid, int $order, int $number, int $item): string
    {
        if (!$receipt) {
            return 'OWNER_REVIEW_REQUIRED';
        }
        if ((int)$receipt['recipient_uid'] !== $uid) {
            return 'OWNER_CONFLICT';
        }
        $result = json_decode((string)$receipt['result_json'], true);
        if (!is_array($result)) return 'RECEIPT_CONFLICT';
        $key = "shop:delivery:{$order}:{$number}";
        $payload = ['uid' => $uid, 'order_id' => $order, 'line' => $number, 'item' => $line];
        $hash = (string)($result['result_hash'] ?? '');
        unset($result['result_hash']);
        if (($result['operation_key'] ?? '') !== $key || $receipt['operation_key'] !== $key
            || ($result['status'] ?? '') !== 'committed'
            || ($result['schema_version'] ?? null) !== 1
            || !is_int($result['item_id'] ?? null) || $result['item_id'] < 1
            || !is_int($result['qty'] ?? null) || $result['qty'] < 1
            || ($result['order_id'] ?? null) !== $order || ($result['line'] ?? null) !== $number
            || ($result['payload_hash'] ?? '') !== $receipt['payload_hash']
            || !hash_equals((string)$receipt['payload_hash'], hash('sha256', AF_ADVINV_OwnerProtocol::canonical($payload)))
            || !hash_equals((string)$receipt['result_hash'], $hash)
            || !hash_equals($hash, hash('sha256', AF_ADVINV_OwnerProtocol::canonical($result)))) {
            return 'RECEIPT_CONFLICT';
        }
        return $item > 0 && (int)$result['item_id'] !== $item ? 'CANDIDATE_MISMATCH' : 'CONFIRMED_DELIVERY';
    }

    private static function read(string $table, string $where, string $sort, int $limit): array
    {
        global $db;
        if (!$db->table_exists($table)) {
            return [];
        }
        $name = AF_Owner_Maintenance::table($table);
        return AF_Owner_Maintenance::rows("SELECT * FROM {$name} WHERE {$where} ORDER BY {$sort} LIMIT {$limit}");
    }
}
