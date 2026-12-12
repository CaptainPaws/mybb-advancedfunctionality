<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_ATF_Admin_Library_Storage
{
    public const BACKGROUNDS = 'af_atf_background_library';
    public const PRESETS = 'af_atf_preset_library';

    public static function rows(string $name): array
    {
        global $db;
        // Select on the writer connection. A read replica can lag immediately after saving.
        $query = $db->write_query("SELECT sid,value FROM {$db->table_prefix}settings WHERE name='".$db->escape_string($name)."' ORDER BY sid", 1);
        if (!$query) throw new RuntimeException('Не удалось прочитать реестр из БД.');
        $rows = [];
        while ($row = $db->fetch_array($query)) $rows[] = $row;
        return $rows;
    }

    public static function jsonStatus(string $name, string $raw): string
    {
        if ($raw === '') return 'Не инициализирован';
        try {
            $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            return 'Ошибка JSON: '.$error->getMessage();
        }
        // Earlier serializers encoded an empty records map as [].
        if (!$data instanceof stdClass
            || (!($data->records ?? null) instanceof stdClass && ($data->records ?? null) !== [])
            || !is_string($data->default ?? null)) return 'Неизвестная структура реестра';
        $validIds = $name === self::PRESETS ? af_atf_style_presets() : [];
        foreach ($data->records as $id => $record) {
            $id = (string)$id;
            $knownId = $name === self::BACKGROUNDS ? af_atf_background_id($id)
                : (isset($validIds[$id]) || preg_match('/^custom-[a-f0-9]{12}$/D', $id));
            if (!$knownId || !$record instanceof stdClass) return 'Неизвестная структура записи';
            if ($name === self::BACKGROUNDS && (!is_string($record->image ?? null) || !af_atf_background_path($record->image)
                || !is_string($record->label ?? null) || trim($record->label) === '' || strlen($record->label) > 180)) {
                return 'Неизвестная структура фонового изображения';
            }
        }
        if ($name === self::BACKGROUNDS && property_exists($data, 'stock')) {
            if (!$data->stock instanceof stdClass && $data->stock !== []) return 'Неизвестная структура штатного фона';
            if ($data->stock instanceof stdClass && (!is_string($data->stock->image ?? null)
                || ($data->stock->image !== '' && !af_atf_background_path($data->stock->image))
                || !is_array($data->stock->effects ?? null) && !($data->stock->effects ?? null) instanceof stdClass)) {
                return 'Неизвестная структура штатного фона';
            }
        }
        return 'OK';
    }

    public static function readError(string $name, array $rows): string
    {
        if (count($rows) !== 1) return !$rows ? 'Запись настройки отсутствует в БД.' : 'В БД обнаружены дубликаты настройки. Запись заблокирована.';
        $raw = (string)$rows[0]['value'];
        $status = self::jsonStatus($name, $raw);
        return $raw === '' || $status === 'OK' ? '' : $status.'. Исходные данные сохранены.';
    }

    public static function diskValue(string $name, string $source): ?string
    {
        // Match only the specified assignment in the format emitted by MyBB rebuild_settings().
        $prefix = preg_quote("\$settings['".$name."'] = ", '~');
        if (!preg_match('~^'.$prefix.'"((?:[^"\\\\]++|\\\\.)*)";$~ms', $source, $match)) return null;
        return strtr($match[1], ['\\\\'=>'\\', '\\"'=>'"', '\\$'=>'$']);
    }

    public static function write(string $name, array $row, string $expected, AF_ATF_Admin_Save_Trace $trace): array
    {
        global $db, $mybb;
        $raw = (string)$row['value'];
        $trace->add('JSON', ['до, байт'=>strlen($raw), 'ожидается, байт'=>strlen($expected), 'SHA-256'=>hash('sha256', $expected)]);
        if (strlen($expected) > 63000 || self::jsonStatus($name, $expected) !== 'OK') {
            return ['error'=>'Не удалось подготовить JSON либо превышен предел 63000 байт.', 'observed'=>$raw, 'cache'=>false];
        }

        $sqlError = false;
        $sqlCode = null;
        if ($expected !== $raw) {
            $where = 'sid='.(int)$row['sid']." AND name='".$db->escape_string($name)."' AND value='".$db->escape_string($raw)."'";
            try {
                $value = $db->escape_string($expected);
                $sqlError = !$db->write_query("UPDATE {$db->table_prefix}settings SET value='{$value}' WHERE {$where}", 1);
                if ($sqlError) $sqlCode = $db->error_number();
            } catch (Throwable $error) {
                $sqlError = true;
                $sqlCode = $error->getCode();
            }
        }
        try {
            $rows = self::rows($name);
            $observed = count($rows) === 1 ? (string)$rows[0]['value'] : null;
        } catch (Throwable) {
            $observed = null;
        }
        $trace->add('Контрольное чтение БД', [
            'ошибка SQL'=>$sqlError, 'код SQL'=>$sqlCode, 'после, байт'=>$observed === null ? null : strlen($observed),
            'SHA-256'=>$observed === null ? null : hash('sha256', $observed), 'совпадает'=>$observed === $expected,
        ]);
        if ($observed !== $expected) {
            $reason = $observed === null ? 'Не удалось подтвердить запись контрольным чтением БД.'
                : ($sqlError ? 'База данных отклонила запись.' : 'Контрольное чтение БД вернуло другое значение. Проверьте диагностику.');
            return ['error'=>$reason, 'observed'=>$observed, 'cache'=>false];
        }

        $cache = false;
        try {
            $writable = is_file(AF_SETTINGS_FILE) && is_writable(AF_SETTINGS_FILE);
            if ($writable) af_rebuild_and_reload_settings();
            clearstatcache(true, AF_SETTINGS_FILE);
            $source = @file_get_contents(AF_SETTINGS_FILE);
            $onDisk = is_string($source) && self::diskValue($name, $source) === $expected;
            $runtime = ($mybb->settings[$name] ?? null) === $expected;
            $cache = $onDisk && $runtime;
            $trace->add('Кеш настроек', ['пересборка вызвана'=>$writable, 'файл совпадает'=>$onDisk, 'рантайм совпадает'=>$runtime]);
        } catch (Throwable) {
            $trace->add('Кеш настроек', 'Ошибка пересборки или чтения');
        }
        return ['error'=>'', 'observed'=>$observed, 'cache'=>$cache];
    }
}

final class AF_ATF_Admin_Save_Trace
{
    private array $report = [];

    public function __construct(string $type, bool $new)
    {
        global $mybb;
        if ($mybb->request_method === 'post' && $mybb->get_input('atf_trace') === '1') {
            $this->report = [
                'Операция'=>bin2hex(random_bytes(8)), 'Тип'=>$type, 'Режим'=>$new ? 'Создание' : 'Редактирование',
                'Время UTC'=>gmdate('c'), 'Версия ATF'=>AF_ADAPTIVETHEMEFRAMEWORK_VERSION, 'Этапы'=>[],
            ];
        }
    }

    public function add(string $stage, mixed $result): void
    {
        if ($this->report) $this->report['Этапы'][$stage] = $result;
    }

    public function output(string $status): bool
    {
        if (!$this->report) return false;
        $this->report['Итог'] = $status;
        echo '<details class="af-acp-panel" data-atf-save-report open><summary>Отчёт операции сохранения</summary><pre>'
            .af_atf_header_escape(json_encode($this->report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))
            .'</pre><button type="button" data-atf-copy-report>Копировать отчёт</button></details>';
        return true;
    }

    public static function control(): string
    {
        global $mybb;
        return '<label><input type="checkbox" name="atf_trace" value="1"'
            .($mybb->get_input('atf_trace') === '1' ? ' checked' : '').'> Диагностика этой операции</label>';
    }
}
