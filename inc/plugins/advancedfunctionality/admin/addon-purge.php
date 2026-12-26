<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once __DIR__ . '/owner-maintenance.php';

/** The explicit, disabled-owner ACP action. It is never called by addon lifecycle callbacks. */
final class AF_Admin_Addon_Purge
{
    private const BATCH = 25;
    private const TARGETS = [
        'advancedappearance' => ['af_aa_presets', ['id'], 'Пресеты без назначений и внешних источников'],
        'advancedfontawesome' => ['forums', ['fid'], 'Настроенные иконки форумов'],
        'advancedgallery' => ['af_gallery_albums', ['id'], 'Альбомы пустого медиакаталога'],
        'advancedprofilefields' => ['af_apf_values', ['uid', 'field_key'], 'Системные значения APF'],
        'advancedprofileui' => ['af_apui_template_backups', ['id'], 'Подтверждённые архивы восстановленных шаблонов'],
        'fakeonline' => ['af_fakeonline_state', ['uid'], 'Состояние синтетических сессий'],
    ];

    public static function render(string $owner): void
    {
        global $mybb;
        if (!AF_Owner_Maintenance::allowed('owner_purge')) {
            echo '<div class="error">Недостаточно прав для Purge.</div>';
            return;
        }
        if (!isset(self::TARGETS[$owner])) {
            echo '<div class="error">Purge для этого владельца не объявлен.</div>';
            return;
        }
        $url = 'index.php?module=advancedfunctionality&af_view=owner_purge&addon=' . rawurlencode($owner);
        $escape = [AF_Owner_Maintenance::class, 'esc'];
        echo '<h2>Purge · ' . $escape($owner) . '</h2>';
        try {
            $archive = $mybb->get_input('archive_id');
            if ($archive !== '') {
                echo AF_Owner_Maintenance::preview(AF_Owner_Maintenance::readArchive('purge_' . $owner, $archive));
                return;
            }
            $backup = trim($mybb->get_input('backup_reference'));
            if ($mybb->get_input('purge_step') === 'apply') {
                AF_Owner_Maintenance::checkPost();
                if ($mybb->get_input('confirm_purge') !== 'yes' || $mybb->get_input('purge_owner') !== $owner
                    || $backup === '' || strlen($backup) > 160) {
                    throw new RuntimeException('Требуются точное имя аддона и подтверждение пригодной резервной копии.');
                }
                $receipt = AF_Owner_Maintenance::lifecycle($owner, static fn(): string =>
                    self::apply($owner, $backup, $mybb->get_input('plan_fingerprint')));
                log_admin_action('af_owner_purge', $owner, $receipt);
                if ($owner === 'advancedfontawesome' && is_object($GLOBALS['cache'] ?? null)) {
                    $GLOBALS['cache']->update_forums();
                }
                echo '<p role="status">Подтверждено удаление показанной партии. <a href="' . $escape($url . '&archive_id=' . $receipt) . '">Закрытый архив</a>.</p>';
            }
            $plan = self::plan($owner, false);
            echo '<p>' . $escape(self::TARGETS[$owner][2]) . '. В категории ' . (int)$plan['total'] .
                ' записей. Размер показанной партии ' . count($plan['rows']) . '.</p>';
            echo AF_Owner_Maintenance::preview(['keys' => $plan['ids'], 'blocked' => $plan['blocked']]);
            if ($plan['blocked'] || !$plan['rows']) {
                return;
            }

            echo '<p>Перед удалением эта партия записывается в закрытый архив. Связанные файлы, чужие записи '
                . 'и история платежей не меняются. Для следующей партии потребуется новый предпросмотр.</p>'
                . '<form method="post" action="' . $escape($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'plan_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $name => $value) {
                echo '<input type="hidden" name="' . $name . '" value="' . $escape($value) . '">';
            }
            echo '<p><label>Идентификатор проверенной копии <input name="backup_reference" maxlength="160" required></label></p>'
                . '<p><label>Введите ID аддона <input name="purge_owner" required></label></p>'
                . '<label><input type="checkbox" name="confirm_purge" value="yes" required> '
                . 'Подтверждаю пригодность копии и необратимость удаления показанной партии</label> '
                . '<button type="submit" name="purge_step" value="apply">Удалить данные партии</button></form>';
        } catch (Throwable $error) {
            echo '<div class="error">' . $escape($error->getMessage()) . '</div>';
        }
    }

    private static function rules(string $owner): array
    {
        return match ($owner) {
            'advancedappearance' => [
                'addons' => ['advancedshop', 'advancedinventory', 'advancedprofileui'],
                'tables' => ['af_aa_active', 'af_aa_assignments', 'af_aa_slot_grants'],
                'sources' => [
                    'af_shop_orders' => "items_json LIKE '%appearance%'",
                    'af_shop_slots' => "source_type IN ('appearance','appearance_slot')",
                    'af_advinv_items' => "entity='customization'",
                ],
            ],
            'advancedgallery' => [
                'addons' => ['advancedappearance', 'advancedprofilefields', 'advancedcharacters', 'advancededitor'],
                'tables' => ['af_gallery_media', 'af_gallery_external_media', 'af_gallery_album_media', 'af_gallery_cleanup_jobs'],
            ],
            'advancedprofilefields' => ['addons' => ['advancedappearance', 'advancedprofileui', 'adaptivethemeframework', 'advancedmessenger']],
            'advancedprofileui' => ['addons' => ['adaptivethemeframework'], 'lock' => ['templates']],
            'fakeonline' => ['sources' => [
                'tasks' => "file IN ('af_fakeonline','task_af_fakeonline') AND locked<>0",
                'sessions' => "useragent LIKE '%AF FakeOnline/%'",
            ]],
            default => [],
        };
    }

    private static function plan(string $owner, bool $lock): array
    {
        global $db;
        [$name, $keys] = self::TARGETS[$owner];
        $scope = self::rules($owner);
        $suffix = $lock ? ' FOR UPDATE' : '';
        $blocked = [];
        $addons = array_merge([$owner], $scope['addons'] ?? []);
        $settingNames = implode(',', array_map(static fn(string $id): string => "'af_{$id}_enabled'", $addons));
        $settings = AF_Owner_Maintenance::rows('SELECT sid,name,value FROM ' . AF_Owner_Maintenance::table('settings')
            . " WHERE name IN ({$settingNames}) ORDER BY sid{$suffix}");
        foreach ($settings as $setting) {
            if ((string)$setting['value'] !== '0') {
                $blocked[] = 'Активен владелец или потребитель: ' . $setting['name'];
            }
        }

        $sources = ($scope['sources'] ?? []) + array_fill_keys($scope['tables'] ?? [], '1=1');
        $dependencies = [];
        foreach ($sources as $table => $where) {
            if (!$db->table_exists($table)) {
                $dependencies[$table] = 'absent';
                continue;
            }
            $qualified = AF_Owner_Maintenance::table($table);
            $references = AF_Owner_Maintenance::rows("SELECT 1 FROM {$qualified} WHERE {$where} LIMIT 1{$suffix}");
            $dependencies[$table] = (bool)$references;
            if ($references) {
                $blocked[] = 'Сохранённые ссылки или операции: ' . $table;
            }
        }
        $rows = [];
        $ids = [];
        $total = 0;
        $exists = $db->table_exists($name) && ($name !== 'forums' || $db->field_exists('af_fa_icon', 'forums'));
        if ($exists) {
            $table = AF_Owner_Maintenance::table($name);
            $where = $name === 'forums' ? "af_fa_icon IS NOT NULL AND af_fa_icon<>''" : '1=1';
            $fields = $name === 'forums' ? 'fid,af_fa_icon' : '*';
            $total = (int)(AF_Owner_Maintenance::rows("SELECT COUNT(*) AS n FROM {$table} WHERE {$where}")[0]['n'] ?? 0);
            $rows = AF_Owner_Maintenance::rows("SELECT {$fields} FROM {$table} WHERE {$where} ORDER BY "
                . implode(',', $keys) . ' LIMIT ' . self::BATCH . $suffix);
            $ids = array_map(static fn(array $row): array => array_intersect_key($row, array_flip($keys)), $rows);
            if ($name !== 'forums' && AF_Owner_Maintenance::hasForeignKeysTo($name)) {
                $blocked[] = 'Таблица используется внешним ключом: ' . $name;
            }
            if ($owner === 'advancedprofileui' && $rows) {
                $templates = AF_Owner_Maintenance::table('templates');
                $restore = [];
                foreach ($rows as $row) {
                    $tid = (int)$row['template_tid'];
                    $live = AF_Owner_Maintenance::rows("SELECT tid,sid,title,template,dateline FROM {$templates}
                        WHERE tid={$tid}{$suffix}")[0] ?? [];
                    $matches = $live && $live['sid'] === $row['sid'] && $live['title'] === $row['title']
                        && $live['template'] === $row['original_template']
                        && (int)$live['dateline'] === (int)$row['original_dateline']
                        && hash_equals((string)$row['checksum'], sha1((string)$row['original_template']));
                    $restore[$tid] = $matches;
                    if (!$matches) {
                        $blocked[] = 'Восстановление шаблона не подтверждено: ' . $tid;
                    }
                }
                $dependencies['template_restores'] = $restore;
            }
        }
        return compact('owner', 'name', 'keys', 'total', 'rows', 'ids', 'settings', 'dependencies', 'blocked');
    }

    private static function apply(string $owner, string $backup, string $expected): string
    {
        global $db;
        [$name] = self::TARGETS[$owner];
        $scope = self::rules($owner);
        $tables = array_merge([$name, 'settings', AF_Owner_Maintenance::ARCHIVE], $scope['lock'] ?? [],
            $scope['tables'] ?? [], array_keys($scope['sources'] ?? []));
        $tables = array_values(array_filter($tables, static fn(string $table): bool => $db->table_exists($table)));
        return AF_Owner_Maintenance::transaction($tables, static function () use ($owner, $backup, $expected, $db): string {
            $plan = self::plan($owner, true);
            if ($plan['blocked'] || !$plan['rows'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                throw new RuntimeException('Данные или зависимости изменились. Требуется новый предпросмотр.');
            }
            $receipt = AF_Owner_Maintenance::archive('purge_' . $owner, $plan + ['backup_reference' => $backup]);
            $table = AF_Owner_Maintenance::table($plan['name']);
            foreach ($plan['ids'] as $identity) {
                $comparisons = [];
                foreach ($identity as $column => $value) {
                    $comparisons[] = $column . "='" . $db->escape_string((string)$value) . "'";
                }
                $where = implode(' AND ', $comparisons);
                $sql = $plan['name'] === 'forums'
                    ? "UPDATE {$table} SET af_fa_icon='' WHERE {$where}" : "DELETE FROM {$table} WHERE {$where}";
                AF_Owner_Maintenance::query($sql);
                if ($db->affected_rows() !== 1) {
                    throw new RuntimeException('Партия не подтверждена. Операция отменена.');
                }
            }
            return $receipt;
        });
    }

    public static function supports(string $owner): bool
    {
        return isset(self::TARGETS[$owner]);
    }
}
