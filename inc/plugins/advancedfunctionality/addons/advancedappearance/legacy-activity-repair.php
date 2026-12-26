<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once dirname(__DIR__, 2) . '/admin/owner-maintenance.php';

final class AF_AA_LegacyActivityRepair
{
    public static function render(string $url): void
    {
        global $mybb, $db;
        if (!AF_Owner_Maintenance::allowed()) {
            echo '<div class="error">Недостаточно прав для исправления legacy-назначений.</div>';
            return;
        }
        $id = $mybb->get_input('keep_id', MyBB::INPUT_INT);
        $step = $mybb->get_input('repair_step');
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        echo '<h2>Legacy-назначения Appearance</h2>';
        if (!$db->table_exists('af_aa_active')) {
            echo '<p>Legacy-таблица отсутствует.</p>';
            return;
        }
        echo '<form method="post" action="' . $esc($url) . '">'
            . '<input type="hidden" name="my_post_key" value="' . $esc($mybb->post_code) . '">'
            . '<label>ID сохраняемого назначения <input name="keep_id" type="number" min="1" required value="' . $id . '"></label> '
            . '<button name="repair_step" value="preview">Предпросмотр</button></form>';
        try {
            if ($step === '') {
                $table = AF_Owner_Maintenance::table('af_aa_active');
                echo AF_Owner_Maintenance::preview(AF_Owner_Maintenance::rows(
                    "SELECT entity_type,entity_id,target_key,COUNT(*) AS duplicates,MIN(id) AS first_id FROM {$table}
                    GROUP BY entity_type,entity_id,target_key HAVING COUNT(*)>1 ORDER BY first_id LIMIT 100"
                ));
                return;
            }
            AF_Owner_Maintenance::checkPost();
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется явное подтверждение.');
                }
                $archive = self::apply($id, $mybb->get_input('repair_fingerprint'));
                log_admin_action('af_aa_legacy_repair', $id, $archive);
                echo '<p role="status">Коллизия устранена. Архив ' . $esc($archive) . '.</p>';
                return;
            }
            if ($step !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($id, false);
            echo AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) {
                return;
            }
            echo '<p>Сохранится выбранная запись. Остальные строки той же группы будут архивированы. '
                . 'Покупки, слоты, активные назначения и предметы не меняются.</p>'
                . '<form method="post" action="' . $esc($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'keep_id' => (string)$id,
                'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $key => $value) {
                echo '<input type="hidden" name="' . $key . '" value="' . $esc($value) . '">';
            }
            echo '<label><input type="checkbox" name="confirm_repair" value="yes" required> Подтверждаю выбор</label> '
                . '<button name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            echo '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function plan(int $id, bool $lock): array
    {
        global $db;
        $table = AF_Owner_Maintenance::table('af_aa_active');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $selected = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE id={$id}{$suffix}")[0] ?? null;
        if (!$selected) {
            throw new RuntimeException('Строка не найдена.');
        }
        $type = $db->escape_string((string)$selected['entity_type']);
        $target = $db->escape_string((string)$selected['target_key']);
        $uid = (int)$selected['entity_id'];
        $where = "entity_type='{$type}' AND entity_id={$uid} AND target_key='{$target}'";
        $rows = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE {$where} ORDER BY id{$suffix}");
        if (count($rows) < 2) {
            throw new RuntimeException('У этого назначения нет коллизии.');
        }
        $itemIds = implode(',', array_unique(array_map('intval', array_column($rows, 'item_id'))));
        $blocked = [];
        $items = [];
        $assignments = [];
        $reservations = [];
        if ($selected['entity_type'] !== 'user' || !af_aa_is_user_assignable_target((string)$selected['target_key'])) {
            $blocked[] = 'Не подтверждён владелец пользовательского назначения.';
        }
        if (AF_Owner_Maintenance::hasForeignKeysTo('af_aa_active')) {
            $blocked[] = 'Есть внешняя ссылка на legacy-таблицу.';
        }
        if ($db->table_exists('af_advinv_items')) {
            $itemTable = AF_Owner_Maintenance::table('af_advinv_items');
            $items = AF_Owner_Maintenance::rows("SELECT id,uid,entity,subtype,qty FROM {$itemTable} WHERE id IN ({$itemIds}) ORDER BY id{$suffix}");
        }
        $itemById = array_column($items, null, 'id');
        foreach ($rows as $row) {
            $item = $itemById[$row['item_id']] ?? [];
            if ((int)($item['uid'] ?? 0) !== $uid || (int)($item['qty'] ?? 0) < 1 || ($item['entity'] ?? '') !== 'customization') {
                $blocked[] = 'Отсутствующий или неподтверждённый предмет ' . (int)$row['item_id'] . '.';
            }
        }
        if ($db->table_exists('af_advinv_reservations')) {
            $reservationTable = AF_Owner_Maintenance::table('af_advinv_reservations');
            $reservations = AF_Owner_Maintenance::rows("SELECT id,item_id,status FROM {$reservationTable}
                WHERE item_id IN ({$itemIds}) AND status='active' ORDER BY id{$suffix}");
            if ($reservations) {
                $blocked[] = 'Предмет участвует в действующей игровой операции.';
            }
        } elseif ($db->table_exists('af_advinv_owner_state') || $db->table_exists('af_advinv_external_operations')) {
            $blocked[] = 'Схема резервов установлена частично.';
        }
        $operations = [];
        if ($db->table_exists('af_advinv_external_operations')) {
            $operationTable = AF_Owner_Maintenance::table('af_advinv_external_operations');
            $operations = AF_Owner_Maintenance::rows("SELECT operation_key,item_id,status FROM {$operationTable}
                WHERE owner_uid={$uid} AND status='prepared' AND (item_id IS NULL OR item_id IN ({$itemIds}))
                ORDER BY operation_key{$suffix}");
            if ($operations) {
                $blocked[] = 'В Inventory есть незавершённая операция для выбранного владельца.';
            }
        }
        if ($db->table_exists(AF_AA_ASSIGNMENTS_TABLE_NAME)) {
            $assignmentTable = AF_Owner_Maintenance::table(AF_AA_ASSIGNMENTS_TABLE_NAME);
            $assignments = AF_Owner_Maintenance::rows("SELECT id,preset_id,is_enabled FROM {$assignmentTable}
                WHERE {$where} ORDER BY id{$suffix}");
        }
        $equivalent = count(array_unique(array_map(static fn(array $row): string =>
            $row['item_id'] . ':' . $row['is_enabled'], $rows))) === 1;
        return compact('id', 'rows', 'items', 'assignments', 'reservations', 'operations', 'blocked', 'equivalent');
    }

    private static function apply(int $id, string $expected): string
    {
        global $db;
        $tables = ['af_aa_active', AF_Owner_Maintenance::ARCHIVE];
        foreach (['af_advinv_items', 'af_advinv_reservations', 'af_advinv_external_operations', AF_AA_ASSIGNMENTS_TABLE_NAME] as $dependency) {
            if ($db->table_exists($dependency)) {
                $tables[] = $dependency;
            }
        }
        return AF_Owner_Maintenance::transaction($tables, static function () use ($id, $expected, $db): string {
            $plan = self::plan($id, true);
            if ($plan['blocked'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                throw new RuntimeException('План устарел или назначение заблокировано зависимостью.');
            }
            $archive = AF_Owner_Maintenance::archive('appearance_legacy_activity', $plan);
            $table = AF_Owner_Maintenance::table('af_aa_active');
            $remove = array_diff(array_map('intval', array_column($plan['rows'], 'id')), [$id]);
            AF_Owner_Maintenance::query("DELETE FROM {$table} WHERE id IN (" . implode(',', $remove) . ')');
            if ($db->affected_rows() !== count($remove)) {
                throw new RuntimeException('Удаление архивированных строк не подтверждено.');
            }
            return $archive;
        });
    }
}
