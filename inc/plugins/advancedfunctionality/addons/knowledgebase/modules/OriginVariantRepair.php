<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once dirname(__DIR__, 3) . '/admin/owner-maintenance.php';

/** Correct one persisted percent modifier through the KB owner, without changing historical projections. */
final class AF_KB_OriginVariantRepair
{
    public static function render(string $url): void
    {
        global $mybb;
        if (!AF_Owner_Maintenance::allowed() || !af_kb_can_edit()) {
            echo '<div class="error">Недостаточно прав для изменения механических определений.</div>';
            return;
        }

        $id = $mybb->get_input('entry_id', MyBB::INPUT_INT);
        $index = $mybb->get_input('modifier_index', MyBB::INPUT_INT);
        $input = trim($mybb->get_input('flat_value'));
        $mode = $mybb->get_input('repair_step');
        $escape = [AF_Owner_Maintenance::class, 'esc'];
        echo '<h3>Origin Variant · сохранённые percent-модификаторы</h3>';
        echo '<p>Укажите ID определения, индекс модификатора с нуля и явно выбранное числовое значение flat.</p>';
        echo '<form method="post" action="' . $escape($url) . '">'
            . '<input type="hidden" name="my_post_key" value="' . $escape($mybb->post_code) . '">'
            . '<label>ID <input type="number" name="entry_id" min="1" required value="' . $id . '"></label> '
            . '<label>Индекс <input type="number" name="modifier_index" min="0" required value="' . $index . '"></label> '
            . '<label>Значение flat <input type="number" step="any" name="flat_value" required value="' . $escape($input) . '"></label> '
            . '<button type="submit" name="repair_step" value="preview">Предпросмотр</button></form>';

        if ($id < 1) {
            self::listLegacy();
            return;
        }
        try {
            if ($mode === '') {
                self::showDefinition($id);
                return;
            }
            AF_Owner_Maintenance::checkPost();
            if (!is_numeric($input) || !is_finite((float)$input)) {
                throw new RuntimeException('Требуется конечное числовое значение flat.');
            }
            $value = (float)$input;
            if ($mode === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется подтверждение выбранной корректировки.');
                }
                $archive = self::apply($id, $index, $value, $mybb->get_input('repair_fingerprint'));
                log_admin_action('af_kb_origin_variant', $id, $archive);
                echo '<p role="status">Корректировка подтверждена. Архив ' . $escape($archive) . '.</p>';
                return;
            }
            if ($mode !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($id, $index, $value, false);
            echo AF_Owner_Maintenance::preview(['key' => $plan['entry']['key'], 'before' => $plan['before'],
                'after' => $plan['after'], 'relationships' => $plan['relations'], 'character_sources' => $plan['characters']]);
            echo '<p>Будет изменено текущее определение KB. Исходные байты попадут в закрытый архив. '
                . 'Анкеты, снимки и закреплённые ревизии ACS не переписываются.</p>';
            echo '<form method="post" action="' . $escape($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'entry_id' => $id, 'modifier_index' => $index,
                'flat_value' => $input, 'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $name => $field) {
                echo '<input type="hidden" name="' . $name . '" value="' . $escape((string)$field) . '">';
            }
            echo '<label><input type="checkbox" name="confirm_repair" value="yes" required> '
                . 'Подтверждаю выбранное значение flat</label> '
                . '<button type="submit" name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            echo '<div class="error">' . $escape($error->getMessage()) . '</div>';
        }
    }

    private static function listLegacy(): void
    {
        $table = AF_Owner_Maintenance::table('af_kb_entries');
        $entries = AF_Owner_Maintenance::rows("SELECT id,type,\`key\`,meta_json,data_json FROM {$table}
            WHERE type='arpg_origin_variant' AND (meta_json LIKE '%percent%' OR data_json LIKE '%percent%') ORDER BY id LIMIT 100");
        foreach ($entries as $entry) {
            $legacy = af_kb_origin_variant_legacy_modifiers((array)af_kb_decode_json(af_kb_get_entry_data_json_for_editor($entry)));
            if ($legacy) {
                echo AF_Owner_Maintenance::preview(['id' => $entry['id'], 'key' => $entry['key'], 'percent' => $legacy]);
            }
        }
    }

    private static function showDefinition(int $id): void
    {
        $entry = self::entry($id, '');
        echo AF_Owner_Maintenance::preview(['id' => $id, 'key' => $entry['key'],
            'percent' => af_kb_origin_variant_legacy_modifiers((array)af_kb_decode_json(af_kb_get_entry_data_json_for_editor($entry)))]);
    }

    private static function entry(int $id, string $lock): array
    {
        $table = AF_Owner_Maintenance::table('af_kb_entries');
        $entry = AF_Owner_Maintenance::rows("SELECT * FROM {$table}
            WHERE type='arpg_origin_variant' AND id={$id}{$lock}")[0] ?? null;
        if (!$entry) {
            throw new RuntimeException('Разновидность происхождения не найдена.');
        }
        return $entry;
    }

    /** Work only with a proven canonical shape. Differing legacy projections are kept for review. */
    private static function modifiers(object $envelope): array
    {
        if (($envelope->schema ?? '') !== AF_KB_ARPG_META_SCHEMA
            || !is_array($envelope->rules->modifiers ?? null)) {
            throw new RuntimeException('Структура механических данных требует отдельной сверки.');
        }
        return $envelope->rules->modifiers;
    }

    private static function modifierFingerprint(array $modifiers): string
    {
        return AF_Owner_Maintenance::fingerprint(af_kb_arpg_acs_canonical($modifiers));
    }

    private static function plan(int $id, int $index, float $value, bool $lock): array
    {
        global $db;
        $suffix = $lock ? ' FOR UPDATE' : '';
        $entry = self::entry($id, $suffix);
        $issues = [];
        af_kb_arpg_acs_source($entry, $issues);
        if ($issues) {
            throw new RuntimeException('Канонический источник определения не подтверждён.');
        }
        $meta = json_decode($entry['meta_json'], false, 64, JSON_THROW_ON_ERROR);
        $data = json_decode($entry['data_json'], false, 64, JSON_THROW_ON_ERROR);
        if (!isset($meta->rules) || !is_object($meta->rules) || !is_object($data)) {
            throw new RuntimeException('Источники Meta JSON и rules требуют сверки.');
        }
        $modifiers = self::modifiers($meta->rules);
        $before = $modifiers[$index] ?? null;
        if (!is_object($before) || ($before->mode ?? '') !== 'percent'
            || self::modifierFingerprint(self::modifiers($data)) !== self::modifierFingerprint($modifiers)) {
            throw new RuntimeException('Выбранный percent отсутствует или проекции не совпадают.');
        }
        $after = clone $before;
        $after->mode = 'flat';
        $after->value = $value;
        if (af_kb_arpg_validate_origin_variant_modifier((array)$after)) {
            throw new RuntimeException('Выбранный модификатор не соответствует канону.');
        }
        $blocks = AF_Owner_Maintenance::table('af_kb_blocks');
        $blockRows = AF_Owner_Maintenance::rows("SELECT * FROM {$blocks}
            WHERE entry_id={$id} AND block_key='data' ORDER BY id{$suffix}");
        if (count($blockRows) > 1) {
            throw new RuntimeException('Найдены неоднозначные резервные проекции data.');
        }
        foreach ($blockRows as $row) {
            $blockData = json_decode($row['data_json'], false, 64, JSON_THROW_ON_ERROR);
            if (!is_object($blockData)
                || self::modifierFingerprint(self::modifiers($blockData)) !== self::modifierFingerprint($modifiers)) {
                throw new RuntimeException('Резервная проекция data отличается от определения.');
            }
        }
        $key = $db->escape_string($entry['key']);
        $relationsTable = AF_Owner_Maintenance::table('af_kb_relations');
        $relations = AF_Owner_Maintenance::rows("SELECT id,from_type,from_key,rel_type,to_type,to_key
            FROM {$relationsTable} WHERE (from_type='arpg_origin_variant' AND from_key='{$key}')
            OR (to_type='arpg_origin_variant' AND to_key='{$key}') ORDER BY id{$suffix}");
        $entriesTable = AF_Owner_Maintenance::table('af_kb_entries');
        $source = $db->escape_string(json_encode($entry['key'], JSON_THROW_ON_ERROR));
        $characters = AF_Owner_Maintenance::rows("SELECT id,\`key\` FROM {$entriesTable} WHERE type='character'
            AND (LOCATE('{$source}',meta_json)>0 OR LOCATE('{$source}',data_json)>0) ORDER BY id{$suffix}");
        return compact('entry', 'index', 'before', 'after', 'blockRows', 'relations', 'characters');
    }

    private static function updateProjection(object $envelope, array $plan): string
    {
        $envelope->rules->modifiers[$plan['index']] = $plan['after'];
        return json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function apply(int $id, int $index, float $value, string $fingerprint): string
    {
        global $db, $mybb;
        return AF_Owner_Maintenance::transaction(
            ['af_kb_entries', 'af_kb_blocks', 'af_kb_log', 'af_kb_relations', AF_Owner_Maintenance::ARCHIVE],
            static function () use ($id, $index, $value, $fingerprint, $db, $mybb): string {
                $plan = self::plan($id, $index, $value, true);
                if (!hash_equals(AF_Owner_Maintenance::fingerprint($plan), $fingerprint)) {
                    throw new RuntimeException('Определение или зависимости изменились после предпросмотра.');
                }
                $archive = AF_Owner_Maintenance::archive('knowledgebase_origin_variant', $plan);
                $meta = json_decode($plan['entry']['meta_json'], false, 64, JSON_THROW_ON_ERROR);
                $data = json_decode($plan['entry']['data_json'], false, 64, JSON_THROW_ON_ERROR);
                $meta->rules->rules->modifiers[$index] = $plan['after'];
                $metaJson = $db->escape_string(json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
                $dataJson = $db->escape_string(self::updateProjection($data, $plan));
                $entries = AF_Owner_Maintenance::table('af_kb_entries');
                AF_Owner_Maintenance::query("UPDATE {$entries} SET meta_json='{$metaJson}',data_json='{$dataJson}',updated_at="
                    . TIME_NOW . " WHERE id={$id}");
                foreach ($plan['blockRows'] as $row) {
                    $block = AF_Owner_Maintenance::table('af_kb_blocks');
                    $projection = $db->escape_string(self::updateProjection(json_decode($row['data_json'], false, 64, JSON_THROW_ON_ERROR), $plan));
                    AF_Owner_Maintenance::query("UPDATE {$block} SET data_json='{$projection}' WHERE id=" . (int)$row['id']);
                }
                $key = $db->escape_string($plan['entry']['key']);
                $log = AF_Owner_Maintenance::table('af_kb_log');
                $diff = $db->escape_string(json_encode(['archive_id' => $archive, 'fingerprint' => $fingerprint], JSON_THROW_ON_ERROR));
                AF_Owner_Maintenance::query("INSERT INTO {$log} (uid,action,type,\`key\`,diff_json,dateline) VALUES ("
                    . (int)$mybb->user['uid'] . ",'variant_percent_repair','arpg_origin_variant','{$key}','{$diff}'," . TIME_NOW . ')');
                return $archive;
            }
        );
    }
}
