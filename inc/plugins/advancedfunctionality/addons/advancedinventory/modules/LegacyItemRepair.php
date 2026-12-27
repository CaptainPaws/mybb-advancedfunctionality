<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once dirname(__DIR__, 3) . '/admin/owner-maintenance.php';
require_once __DIR__ . '/LegacyEvidence.php';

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
        $html .= AF_ADVINV_LegacyEvidence::render($url);
        if ($step === 'evidence' || $mybb->get_input('shop_link_step') !== '') {
            return $html;
        }
        $restore = $mybb->get_input('restore_archive');
        $html .= '<h2>Восстановление подтипа</h2><form method="post" action="' . $esc($url)
            . '"><input type="hidden" name="my_post_key" value="' . $esc($mybb->post_code)
            . '"><label>Архив исправления <input name="restore_archive" maxlength="64" required></label> '
            . '<button name="repair_step" value="preview">Предпросмотр восстановления</button></form>';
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
            if ($restore !== '') {
                $recovery = AF_Owner_Maintenance::readArchive('inventory_legacy_item', $restore)['plan'];
                if (empty($recovery['after']) || !empty($recovery['restore'])) {
                    throw new RuntimeException('В архиве отсутствует подтверждённое итоговое состояние исправления.');
                }
                $id = (int)$recovery['item']['id'];
            }
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется подтверждение плана.');
                }
                $archive = self::apply($id, $mybb->get_input('repair_fingerprint'), $restore);
                log_admin_action('af_advinv_subtype_repair', $id, $archive);
                return $html . '<p role="status">Подтип исправлен. Архив ' . $esc($archive) . '.</p>';
            }
            if ($step !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($id, false, $restore);
            $html .= AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) {
                return $html;
            }
            $html .= '<form method="post" action="' . $esc($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'item_id' => (string)$id,
                'restore_archive' => $restore, 'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $key => $value) {
                $html .= '<input type="hidden" name="' . $key . '" value="' . $esc($value) . '">';
            }
            return $html . '<label><input type="checkbox" name="confirm_repair" value="yes" required> Подтверждаю план</label> '
                . '<button name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            return $html . '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function plan(int $id, bool $lock, string $restore = ''): array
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
            'af_advinv_equipped' => ["uid={$uid} AND item_id={$id}", 'equip_slot'],
            'af_advinv_support_slots' => ["uid={$uid} AND item_id={$id}", 'slot_code'],
            'af_advinv_reservations' => ["item_id={$id} AND status='active'", 'id'],
            'af_advinv_external_operations' => ["owner_uid={$uid} AND status='prepared' AND (item_id IS NULL OR item_id={$id})", 'operation_key'],
            'af_aa_active' => ["entity_type='user' AND entity_id={$uid} AND item_id={$id}", 'id'],
        ] as $source => [$where, $sort]) {
            if ($db->table_exists($source)) {
                $references[$source] = AF_Owner_Maintenance::rows("SELECT {$sort} FROM "
                    . AF_Owner_Maintenance::table($source) . " WHERE {$where} ORDER BY {$sort} LIMIT 25{$suffix}");
                if ($references[$source]) {
                    $blocked[] = 'Затронуто назначение, экипировка, резерв или открытая операция: ' . $source;
                }
            }
        }
        $guarded = af_advinv_reservation_writers_enabled();
        $version = self::version($uid, $guarded, $suffix);
        if ($restore !== '') {
            $archive = AF_Owner_Maintenance::readArchive('inventory_legacy_item', $restore)['plan'];
            $to = (string)$archive['item']['subtype'];
            // Legacy mapping is irrelevant for a reversal, but every active dependency still blocks.
            $blocked = array_values(array_filter($blocked, static fn(string $reason): bool =>
                $reason !== 'Не доказано соответствие старого подтипа и источника оформления.'));
            if (($archive['after'] ?? null) !== $item || ($archive['after_version'] ?? null) !== $version
                || $archive['guarded'] !== $guarded || !empty($archive['restore'])) {
                $blocked[] = 'Предмет или версия владельца изменились после исправления.';
            }
        }
        return compact('item', 'to', 'references', 'blocked', 'guarded', 'version', 'restore');
    }

    private static function version(int $uid, bool $guarded, string $suffix): ?int
    {
        if (!$guarded) {
            return null;
        }
        $state = AF_Owner_Maintenance::table('af_advinv_owner_state');
        return (int)(AF_Owner_Maintenance::rows("SELECT inventory_version FROM {$state} WHERE uid={$uid}{$suffix}")[0]['inventory_version'] ?? 1);
    }

    private static function apply(int $id, string $expected, string $restore): string
    {
        global $db;
        $initial = self::plan($id, false, $restore);
        $apply = static function (?AF_ADVINV_WriterBoundary $writer = null) use ($db, $id, $expected, $restore, $initial): string {
            $plan = self::plan($id, true, $restore);
            if ($plan['blocked'] || (int)$plan['item']['uid'] !== (int)$initial['item']['uid'] || $plan['guarded'] !== ($writer !== null)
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

            $table = AF_Owner_Maintenance::table(AF_ADVINV_TABLE_ITEMS);
            $subtype = $db->escape_string($plan['to']);
            AF_Owner_Maintenance::query("UPDATE {$table} SET subtype='{$subtype}',updated_at=" . TIME_NOW
                . " WHERE id={$id} AND uid={$uid}");
            if ($db->affected_rows() !== 1) {
                throw new RuntimeException('Запись подтипа не подтверждена.');
            }
            $after = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE id={$id} AND uid={$uid} FOR UPDATE")[0] ?? [];
            $expectedRow = array_replace($plan['item'], ['subtype' => $plan['to'],
                'updated_at' => is_string($plan['item']['updated_at']) ? (string)TIME_NOW : TIME_NOW]);
            if ($after !== $expectedRow) {
                throw new RuntimeException('Итоговое состояние предмета не подтверждено.');
            }
            $writer?->touch($uid);
            return AF_Owner_Maintenance::archive('inventory_legacy_item', $plan + [
                'after' => $after, 'after_version' => self::version($uid, $writer !== null, ' FOR UPDATE'),
            ]);
        };

        if ($initial['guarded']) {
            return af_advinv_writer()->run([(int)$initial['item']['uid']], $apply);
        }

        $tables = [AF_ADVINV_TABLE_ITEMS, AF_Owner_Maintenance::ARCHIVE];
        foreach (['af_advinv_support_slots', 'af_advinv_equipped', 'af_advinv_reservations', 'af_advinv_external_operations', 'af_aa_active'] as $dependency) {
            if ($db->table_exists($dependency)) {
                $tables[] = $dependency;
            }
        }
        return AF_Owner_Maintenance::transaction($tables, $apply);
    }
}
