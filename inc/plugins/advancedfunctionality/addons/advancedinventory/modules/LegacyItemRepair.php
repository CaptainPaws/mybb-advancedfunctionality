<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once dirname(__DIR__, 3) . '/admin/owner-maintenance.php';

final class AF_ADVINV_LegacyItemRepair
{
    public static function render(string $url): string
    {
        global $db, $mybb;
        if (!AF_Owner_Maintenance::allowed()) {
            return '<div class="error">Недостаточно прав для исправления подтипа.</div>';
        }
        $id = $mybb->get_input('item_id', MyBB::INPUT_INT);
        $step = $mybb->get_input('repair_step');
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $html = '<h2>Legacy-подтип предмета Inventory</h2><p>Исправляется только известный прежний код. '
            . 'Отдельные источники старых выдач сверяются по истории Shop перед импортом.</p>'
            . '<form method="post" action="' . $esc($url) . '">'
            . '<input type="hidden" name="my_post_key" value="' . $esc($mybb->post_code) . '">'
            . '<label>ID предмета <input name="item_id" type="number" min="1" required value="' . $id . '"></label> '
            . '<button name="repair_step" value="preview">Предпросмотр</button></form>';
        try {
            if ($step === '') {
                $sources = [];
                foreach (['af_inventory_items', 'af_shop_inventory_legacy', 'af_shop_orders'] as $table) {
                    if (!$db->table_exists($table)) {
                        continue;
                    }
                    $where = $table === 'af_shop_orders'
                        ? "status IN ('paid','completed','issued')" : '1=1';
                    if ($table === 'af_shop_orders' && $db->field_exists('checkout_key', $table)) {
                        $where .= " AND (checkout_key IS NULL OR checkout_key='')";
                    }
                    $sources[$table] = (int)(AF_Owner_Maintenance::rows('SELECT COUNT(*) AS n FROM '
                        . AF_Owner_Maintenance::table($table) . " WHERE {$where}")[0]['n'] ?? 0);
                }
                return $html . AF_Owner_Maintenance::preview(['legacy_sources_to_review' => $sources]);
            }
            AF_Owner_Maintenance::checkPost();
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется подтверждение плана.');
                }
                $archive = self::apply($id, $mybb->get_input('repair_fingerprint'));
                log_admin_action('af_advinv_subtype_repair', $id, $archive);
                return $html . '<p role="status">Подтип исправлен. Архив ' . $esc($archive) . '.</p>';
            }
            if ($step !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($id, false);
            $html .= AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) {
                return $html;
            }
            $html .= '<form method="post" action="' . $esc($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'item_id' => (string)$id,
                'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $key => $value) {
                $html .= '<input type="hidden" name="' . $key . '" value="' . $esc($value) . '">';
            }
            return $html . '<label><input type="checkbox" name="confirm_repair" value="yes" required> Подтверждаю план</label> '
                . '<button name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            return $html . '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function plan(int $id, bool $lock): array
    {
        global $db;
        $table = AF_Owner_Maintenance::table(AF_ADVINV_TABLE_ITEMS);
        $suffix = $lock ? ' FOR UPDATE' : '';
        $item = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE id={$id} AND entity='customization'{$suffix}")[0] ?? null;
        if (!$item) {
            throw new RuntimeException('Предмет кастомизации не найден.');
        }
        $from = (string)$item['subtype'];
        $to = af_advinv_customization_legacy_subtype_map()[$from] ?? null;
        $blocked = [];
        if (!$to || $to !== af_advinv_customization_migrated_subtype($item)) {
            $blocked[] = 'Не доказано соответствие старого подтипа и источника оформления.';
        }
        $uid = (int)$item['uid'];
        $references = [];
        foreach ([
            'af_advinv_equipped' => "uid={$uid} AND item_id={$id}",
            'af_advinv_support_slots' => "uid={$uid} AND item_id={$id}",
            'af_advinv_reservations' => "item_id={$id} AND status='active'",
            'af_advinv_external_operations' => "owner_uid={$uid} AND status='prepared' AND (item_id IS NULL OR item_id={$id})",
        ] as $source => $where) {
            if ($db->table_exists($source)) {
                $references[$source] = (bool)AF_Owner_Maintenance::rows('SELECT 1 FROM '
                    . AF_Owner_Maintenance::table($source) . " WHERE {$where} LIMIT 1{$suffix}");
                if ($references[$source]) {
                    $blocked[] = 'Затронута экипировка, резерв или открытая операция: ' . $source;
                }
            }
        }
        $guarded = af_advinv_reservation_writers_enabled();
        return compact('item', 'to', 'references', 'blocked', 'guarded');
    }

    private static function apply(int $id, string $expected): string
    {
        global $db;
        $initial = self::plan($id, false);
        $apply = static function (?AF_ADVINV_WriterBoundary $writer = null) use ($db, $id, $expected): string {
            $plan = self::plan($id, true);
            if ($plan['blocked'] || $plan['guarded'] !== ($writer !== null)
                || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                throw new RuntimeException('План устарел или предмет участвует в защищённой операции.');
            }
            $uid = (int)$plan['item']['uid'];
            if ($writer !== null) {
                $writer->held($uid);
                $archiveTable = AF_Owner_Maintenance::table(AF_Owner_Maintenance::ARCHIVE);
                AF_Owner_Maintenance::query("SELECT 1 FROM {$archiveTable} LIMIT 0 FOR UPDATE");
                $engines = AF_Owner_Maintenance::rows("SELECT ENGINE FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$archiveTable}'");
                if (($engines[0]['ENGINE'] ?? '') !== 'InnoDB') {
                    throw new RuntimeException('Архив не поддерживает транзакцию Inventory.');
                }
            }

            $archive = AF_Owner_Maintenance::archive('inventory_legacy_item', $plan);
            $table = AF_Owner_Maintenance::table(AF_ADVINV_TABLE_ITEMS);
            $subtype = $db->escape_string($plan['to']);
            AF_Owner_Maintenance::query("UPDATE {$table} SET subtype='{$subtype}',updated_at=" . TIME_NOW
                . " WHERE id={$id} AND uid={$uid}");
            if ($db->affected_rows() !== 1) {
                throw new RuntimeException('Запись подтипа не подтверждена.');
            }
            $writer?->touch($uid);
            return $archive;
        };

        if ($initial['guarded']) {
            return af_advinv_writer()->run([(int)$initial['item']['uid']], $apply);
        }

        $tables = [AF_ADVINV_TABLE_ITEMS, AF_Owner_Maintenance::ARCHIVE];
        foreach (['af_advinv_support_slots', 'af_advinv_equipped', 'af_advinv_reservations', 'af_advinv_external_operations'] as $dependency) {
            if ($db->table_exists($dependency)) {
                $tables[] = $dependency;
            }
        }
        return AF_Owner_Maintenance::transaction($tables, $apply);
    }
}
