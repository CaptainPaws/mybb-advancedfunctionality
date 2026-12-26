<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once dirname(__DIR__, 3) . '/admin/owner-maintenance.php';

final class AF_ADVINV_LegacyFilterRepair
{
    public static function render(string $url): string
    {
        global $mybb;
        if (!AF_Owner_Maintenance::allowed()) {
            return '<div class="error">Недостаточно прав для исправления фильтров.</div>';
        }

        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $code = $mybb->get_input('legacy_code');
        $choice = $mybb->get_input('filter_choice');
        $step = $mybb->get_input('repair_step');
        $html = '<h2>Legacy-фильтры Inventory</h2>';
        try {
            require_once __DIR__ . '/ActivationPreflight.php';
            $html .= '<p>Состояние включения: ' . $esc(af_advinv_activation_blocker() ?? 'READY') . '.</p>';
        } catch (Throwable $error) {
            $html .= '<p>Схема требует сверки в разделе подготовки Inventory.</p>';
        }
        $html .= '<form method="post" action="' . $esc($url) . '">'
            . '<input type="hidden" name="my_post_key" value="' . $esc($mybb->post_code) . '">'
            . '<label>Старый код <select name="legacy_code">';
        foreach (af_advinv_customization_legacy_subtype_map() as $legacy => $canonical) {
            $html .= '<option value="' . $esc($legacy) . '"' . ($code === $legacy ? ' selected' : '') . '>'
                . $esc($legacy . ' → ' . $canonical) . '</option>';
        }
        $html .= '</select></label> <label>Сохранить настройки <select name="filter_choice">'
            . '<option value="canonical">Канонической записи</option><option value="legacy"'
            . ($choice === 'legacy' ? ' selected' : '') . '>Старой записи</option></select></label> '
            . '<button type="submit" name="repair_step" value="preview">Предпросмотр</button></form>';
        if ($step === '') {
            return $html;
        }

        try {
            AF_Owner_Maintenance::checkPost();
            if ($step === 'apply') {
                if ($mybb->get_input('confirm_repair') !== 'yes') {
                    throw new RuntimeException('Требуется подтверждение плана.');
                }
                $archive = self::apply($code, $choice, $mybb->get_input('repair_fingerprint'));
                log_admin_action('af_advinv_filter_repair', $code, $archive);
                return $html . '<p role="status">Фильтр обновлён. Архив ' . $esc($archive) . '.</p>';
            }
            if ($step !== 'preview') {
                throw new RuntimeException('Неизвестная операция.');
            }
            $plan = self::plan($code, $choice, false);
            $html .= AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked']) {
                return $html;
            }
            $html .= '<p>Исходные строки архивируются. При совпадении кодов сохраняется канонический ID. '
                . 'Операция не меняет предметы, экипировку, выдачи Shop и резервы.</p>'
                . '<form method="post" action="' . $esc($url) . '">';
            foreach (['my_post_key' => $mybb->post_code, 'legacy_code' => $code, 'filter_choice' => $choice,
                'repair_fingerprint' => AF_Owner_Maintenance::fingerprint($plan)] as $key => $value) {
                $html .= '<input type="hidden" name="' . $key . '" value="' . $esc($value) . '">';
            }
            return $html . '<label><input type="checkbox" name="confirm_repair" value="yes" required> Подтверждаю план</label> '
                . '<button type="submit" name="repair_step" value="apply">Применить</button></form>';
        } catch (Throwable $error) {
            return $html . '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function plan(string $code, string $choice, bool $lock): array
    {
        global $db;
        $canonical = af_advinv_customization_legacy_subtype_map()[$code] ?? null;
        if (!$canonical || !in_array($choice, ['legacy', 'canonical'], true)) {
            throw new RuntimeException('Недействительный выбор фильтра.');
        }
        $table = AF_Owner_Maintenance::table(AF_ADVINV_TABLE_ENTITY_FILTERS);
        $rows = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE entity='customization'
            AND code IN ('" . $db->escape_string($code) . "','" . $db->escape_string($canonical) . "') ORDER BY id"
            . ($lock ? ' FOR UPDATE' : ''));
        $byCode = array_column($rows, null, 'code');
        if (count($byCode) !== count($rows) || !isset($byCode[$code])) {
            throw new RuntimeException('Коллизия не найдена или схема ключей неоднозначна.');
        }
        $from = $byCode[$code];
        $to = $byCode[$canonical] ?? null;
        $fields = ['title_ru', 'title_en', 'enabled', 'sortorder', 'match_json'];
        $semantics = static fn(array $row): array => array_intersect_key($row, array_flip($fields));
        $blocked = AF_Owner_Maintenance::hasForeignKeysTo(AF_ADVINV_TABLE_ENTITY_FILTERS);
        return ['from' => $from, 'to' => $to, 'canonical' => $canonical, 'choice' => $choice, 'blocked' => $blocked,
            'classification' => $blocked ? 'external_database_reference' : (!$to ? 'rename' :
                ($semantics($from) === $semantics($to) ? 'equivalent' : 'explicit_choice_required'))];
    }

    private static function apply(string $code, string $choice, string $expected): string
    {
        global $db;
        return AF_Owner_Maintenance::transaction([AF_ADVINV_TABLE_ENTITY_FILTERS, AF_Owner_Maintenance::ARCHIVE],
            static function () use ($code, $choice, $expected, $db): string {
                $plan = self::plan($code, $choice, true);
                if ($plan['blocked'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
                    throw new RuntimeException('План изменился или обнаружена внешняя ссылка.');
                }
                $archive = AF_Owner_Maintenance::archive('inventory_legacy_filter', $plan);
                $sourceId = (int)$plan['from']['id'];
                $table = AF_Owner_Maintenance::table(AF_ADVINV_TABLE_ENTITY_FILTERS);
                if (!$plan['to']) {
                    AF_Owner_Maintenance::query("UPDATE {$table} SET code='" . $db->escape_string($plan['canonical'])
                        . "',updated_at=" . TIME_NOW . " WHERE id={$sourceId}");
                    return $archive;
                }
                if ($choice === 'legacy') {
                    $targetId = (int)$plan['to']['id'];
                    $set = [];
                    foreach (['title_ru', 'title_en', 'enabled', 'sortorder', 'match_json'] as $field) {
                        $value = $plan['from'][$field];
                        $set[] = $field . '=' . ($value === null ? 'NULL' : "'" . $db->escape_string((string)$value) . "'");
                    }
                    AF_Owner_Maintenance::query("UPDATE {$table} SET " . implode(',', $set)
                        . ',updated_at=' . TIME_NOW . " WHERE id={$targetId}");
                }
                AF_Owner_Maintenance::query("DELETE FROM {$table} WHERE id={$sourceId}");
                if ($db->affected_rows() !== 1) {
                    throw new RuntimeException('Удаление архивированной строки не подтверждено.');
                }
                return $archive;
            }
        );
    }
}
