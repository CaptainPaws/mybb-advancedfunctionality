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
        $restore = $mybb->get_input('restore_archive');
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        echo '<h2>Legacy-назначения Appearance</h2>';
        if (!$db->table_exists('af_aa_active')) {
            echo '<p>Legacy-таблица отсутствует.</p>';
            return;
        }
        echo '<form method="post" action="' . $esc($url) . '">'
            . '<input type="hidden" name="my_post_key" value="' . $esc($mybb->post_code) . '">'
            . '<label>ID сохраняемого назначения <input name="keep_id" type="number" min="1" required value="' . $id . '"></label> '
            . '<button name="repair_step" value="preview">Предпросмотр</button></form>'
            . '<form method="post" action="' . $esc($url) . '"><input type="hidden" name="my_post_key" value="'
            . $esc($mybb->post_code) . '"><label>Архив исправления <input name="restore_archive" maxlength="64" required></label> '
            . '<button name="repair_step" value="preview">Предпросмотр восстановления</button></form>';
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
            if ($restore !== '') {
                $archived = AF_Owner_Maintenance::readArchive('appearance_legacy_activity', $restore)['plan'];
                $id = (int)$archived['id'];
            }
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется явное подтверждение.');
                }
                $archive = self::apply($id, $mybb->get_input('repair_fingerprint'), $restore);
                log_admin_action($restore !== '' ? 'af_aa_legacy_restore' : 'af_aa_legacy_repair', $id, $archive);
                echo '<p role="status">Операция подтверждена. Архив ' . $esc($archive) . '.</p>';
                return;
            }
            if ($step !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($id, false, $restore);
            echo AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) {
                return;
            }
            echo $restore !== ''
                ? '<p>Исходные строки будут возвращены под прежними ID. Это восстановит исходную legacy-коллизию.</p>'
                : '<p>Сохранится выбранная запись. Остальные строки той же группы будут архивированы.</p>';
            echo '<form method="post" action="' . $esc($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'keep_id' => (string)$id, 'restore_archive' => $restore,
                'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $key => $value) {
                echo '<input type="hidden" name="' . $key . '" value="' . $esc($value) . '">';
            }
            echo '<label><input type="checkbox" name="confirm_repair" value="yes" required> Подтверждаю выбор</label> '
                . '<button name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            echo '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function plan(int $id, bool $lock, string $restore): array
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
        $current = $rows;
        $before = [];
        $blocked = [];
        if ($restore !== '') {
            $before = AF_Owner_Maintenance::readArchive('appearance_legacy_activity', $restore)['plan'];
            $rows = $before['rows'];
            $retained = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['id'] === $id));
            if ($current !== $retained || !empty($before['restore'])) {
                $blocked[] = 'Сохранённое назначение изменилось после исправления.';
            }
            $oldIds = implode(',', array_map('intval', array_column($rows, 'id')));
            if (AF_Owner_Maintenance::rows("SELECT id FROM {$table} WHERE id IN ({$oldIds}) AND id<>{$id}{$suffix}")) {
                $blocked[] = 'Один из архивных ID уже занят.';
            }
        }
        if (count($rows) < 2 || count($rows) > 25) {
            throw new RuntimeException('Для управляемого исправления нужно от 2 до 25 legacy-строк.');
        }
        $itemIds = implode(',', array_unique(array_map('intval', array_column($rows, 'item_id'))));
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
            $items = AF_Owner_Maintenance::rows("SELECT * FROM {$itemTable} WHERE id IN ({$itemIds}) ORDER BY id{$suffix}");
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
        $related = [];
        foreach (['af_aa_slot_grants' => "uid={$uid}",
            'af_advinv_equipped' => "uid={$uid} AND item_id IN ({$itemIds})",
            'af_advinv_support_slots' => "uid={$uid} AND item_id IN ({$itemIds})"] as $source => $condition) {
            if ($db->table_exists($source)) {
                $sourceTable = AF_Owner_Maintenance::table($source);
                $sort = match ($source) {
                    'af_aa_slot_grants' => 'id',
                    'af_advinv_equipped' => 'equip_slot',
                    default => 'slot_code',
                };
                $related[$source] = AF_Owner_Maintenance::rows("SELECT * FROM {$sourceTable} WHERE {$condition} ORDER BY {$sort} LIMIT 26{$suffix}");
                if (count($related[$source]) > 25) {
                    $blocked[] = 'Слишком много связанных записей: ' . $source;
                }
            }
        }
        if ($restore !== '' && (!isset($before['related']) || $before['related'] !== $related
            || $before['assignments'] !== $assignments || $before['items'] !== $items)) {
            $blocked[] = 'Архив не подтверждает текущее состояние выдач, назначений, слотов или экипировки.';
        }
        $equivalent = count(array_unique(array_map(static fn(array $row): string =>
            $row['item_id'] . ':' . $row['is_enabled'], $rows))) === 1;
        return compact('id', 'rows', 'items', 'assignments', 'reservations', 'operations', 'blocked', 'equivalent', 'related', 'restore', 'current');
    }

    private static function apply(int $id, string $expected, string $restore): string
    {
        global $db;
        $tables = ['af_aa_active', AF_Owner_Maintenance::ARCHIVE];
        foreach (['af_advinv_items', 'af_advinv_reservations', 'af_advinv_external_operations',
            'af_advinv_equipped', 'af_advinv_support_slots', 'af_aa_slot_grants', AF_AA_ASSIGNMENTS_TABLE_NAME] as $dependency) {
            if ($db->table_exists($dependency)) {
                $tables[] = $dependency;
            }
        }
        $initial = self::plan($id, false, $restore);
        $uid = (int)$initial['current'][0]['entity_id'];
        $key = af_aa_personal_owner_lock_key($uid);
        if ((int)(AF_Owner_Maintenance::rows("SELECT GET_LOCK('{$key}',0) AS acquired")[0]['acquired'] ?? 0) !== 1) {
            throw new RuntimeException('Выполняется другая операция этого владельца.');
        }
        try {
            return AF_Owner_Maintenance::transaction($tables, static function () use ($id, $uid, $expected, $db, $restore): string {
                $plan = self::plan($id, true, $restore);
                if ((int)$plan['current'][0]['entity_id'] !== $uid) {
                    throw new RuntimeException('Владелец назначения изменился.');
                }
                if ($plan['blocked'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                    throw new RuntimeException('План устарел или назначение заблокировано зависимостью.');
                }
                $archive = AF_Owner_Maintenance::archive('appearance_legacy_activity', $plan);
                $table = AF_Owner_Maintenance::table('af_aa_active');
                $ids = array_map('intval', array_column($plan['rows'], 'id'));
                $others = array_values(array_filter($plan['rows'], static fn(array $row): bool => (int)$row['id'] !== $id));
                if ($restore !== '') {
                    foreach ($others as $row) {
                        $columns = array_map(static fn(string $name): string =>
                            '`' . AF_Owner_Maintenance::column($name) . '`', array_keys($row));
                        $values = array_map(static fn($value): string =>
                            $value === null ? 'NULL' : "'" . $db->escape_string((string)$value) . "'", $row);
                        AF_Owner_Maintenance::query("INSERT INTO {$table} (" . implode(',', $columns)
                            . ') VALUES (' . implode(',', $values) . ')');
                    }
                    $after = $plan['rows'];
                } else {
                    $remove = array_diff($ids, [$id]);
                    AF_Owner_Maintenance::query("DELETE FROM {$table} WHERE id IN (" . implode(',', $remove) . ')');
                    if ($db->affected_rows() !== count($remove)) {
                        throw new RuntimeException('Удаление архивированных строк не подтверждено.');
                    }
                    $after = array_values(array_filter($plan['rows'], static fn(array $row): bool => (int)$row['id'] === $id));
                }
                if (AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE id IN (" . implode(',', $ids)
                    . ') ORDER BY id FOR UPDATE') !== $after) {
                    throw new RuntimeException('Итоговое состояние назначения не подтверждено.');
                }
                return $archive;
            });
        } finally {
            AF_Owner_Maintenance::query("SELECT RELEASE_LOCK('{$key}')");
        }
    }
}
