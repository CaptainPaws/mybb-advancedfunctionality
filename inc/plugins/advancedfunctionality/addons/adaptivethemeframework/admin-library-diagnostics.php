<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_atf_admin_library_diagnostics(): void
{
    global $mybb, $db;
    $storage = AF_ATF_Admin_Library_Storage::class;
    $source = @file_get_contents(AF_SETTINGS_FILE);
    $runtime = $mybb->settings;
    $policy = af_atf_style_policy();
    $menu = af_is_addon_enabled('advancedmenu') && af_adaptivethemeframework_presentation_is_active();
    $menuBackgrounds = $menu && count($policy['backgrounds']) > 1 ? $policy['backgrounds'] : [];
    $menuAccents = $menu ? $policy['accents'] : [];
    $digest = static fn(mixed $value): ?string => is_string($value) ? hash('sha256', $value) : null;
    $modelDigest = static fn(array $value): string => hash('sha256', json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
    $type = 'Не определён';
    foreach ($db->show_fields_from('settings') as $field) {
        if (($field['Field'] ?? $field['name'] ?? null) === 'value') {
            $type = (string)($field['Type'] ?? $field['type'] ?? $type);
            break;
        }
    }
    $owner = @fileowner(AF_SETTINGS_FILE);
    $report = [
        'Версия ATF'=>AF_ADAPTIVETHEMEFRAMEWORK_VERSION,
        'Кеш настроек'=>[
            'Файл'=>'inc/settings.php',
            'Читается'=>is_string($source),
            'Доступен для записи'=>is_writable(AF_SETTINGS_FILE),
            'UID владельца'=>$owner === false ? null : $owner,
            'Права'=>is_file(AF_SETTINGS_FILE) ? substr(sprintf('%o', (int)fileperms(AF_SETTINGS_FILE)), -4) : null,
            'Изменён UTC'=>is_file(AF_SETTINGS_FILE) ? gmdate('c', (int)filemtime(AF_SETTINGS_FILE)) : null,
            'OPcache'=>function_exists('opcache_is_script_cached') ? opcache_is_script_cached(AF_SETTINGS_FILE) : 'Недоступно',
        ],
        'Схема'=>[
            'Драйвер'=>get_class($db), 'settings.value'=>$type,
            'Таблица владения шаблонами'=>$db->table_exists(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME),
            'Хранилище пользовательских предпочтений'=>af_adaptivethemeframework_preferences_available(),
            'Поле изображений форумов'=>$db->field_exists('af_atf_card_image', 'forums'),
            'AdvancedMenu доступен'=>$menu,
        ],
    ];
    foreach ([$storage::BACKGROUNDS, $storage::PRESETS] as $name) {
        try {
            $rows = $storage::rows($name);
        } catch (Throwable) {
            $report[$name] = ['БД'=>'Ошибка чтения'];
            continue;
        }
        $row = count($rows) === 1 ? $rows[0] : null;
        $raw = $row ? (string)$row['value'] : null;
        $disk = is_string($source) ? $storage::diskValue($name, $source) : null;
        $requestValue = $runtime[$name] ?? null;
        $valid = $raw !== null && $storage::jsonStatus($name, $raw) === 'OK';
        $stored = $valid ? json_decode($raw, true) : [];
        $isBackground = $name === $storage::BACKGROUNDS;
        $build = $isBackground ? 'af_atf_background_library' : 'af_atf_preset_library';
        $runtimeLibrary = $build($runtime);
        $adminLibrary = $raw !== null && ($raw === '' || $valid) ? $build([$name=>$raw] + $runtime) : null;
        $available = $isBackground ? $menuBackgrounds : $menuAccents;
        $summary = [
            'Строк в БД'=>count($rows), 'SID'=>$row ? (int)$row['sid'] : null,
            'Байт в БД'=>$raw === null ? null : strlen($raw),
            'Декодирование'=>$raw === null ? 'Недоступно' : $storage::jsonStatus($name, $raw),
            'Статус инициализации'=>$raw === '' ? 'Пустая настройка, используется исходная конфигурация'
                : ($valid ? 'Реестр инициализирован' : 'Требуется проверка записи'),
            'Совпадение БД и файла'=>$raw !== null && $raw === $disk,
            'Совпадение БД и текущего запроса'=>$raw !== null && $raw === $requestValue,
            'Записей в БД'=>$valid ? count($stored['records']) : null,
            'Записей в рантайме'=>count($runtimeLibrary['records']),
            'Записей в ACP'=>$adminLibrary === null ? null : count($adminLibrary['records']),
            'Записей в AdvancedMenu'=>count($available),
            'SHA-256'=>[
                'БД'=>$digest($raw), 'файл'=>$digest($disk), 'запрос'=>$digest($requestValue),
                'рантайм-реестр'=>$modelDigest($runtimeLibrary),
                'реестр ACP'=>$adminLibrary === null ? null : $modelDigest($adminLibrary),
                'модель AdvancedMenu'=>$modelDigest($available),
            ],
        ];
        if ($isBackground) {
            $paths = array_column($stored['records'] ?? [], 'image');
            $stock = $stored['stock'] ?? [];
            $summary['Штатный фон сохранён'] = (bool)$stock;
            $summary['Файл штатного фона доступен'] = !empty($stock['image']) ? (bool)af_atf_background_file($stock['image']) : null;
            $summary['Файлы зарегистрированных изображений'] = ['доступно'=>count(array_filter($paths, 'af_atf_background_file')), 'всего'=>count($paths)];
            $summary['Публичные токены SHA-256'] = $modelDigest(array_map(
                static fn(array $image): string => af_atf_background_tokens($image['effects'], $image['image']),
                $policy['images']
            ));
        } else {
            $custom = array_filter(array_keys($stored['records'] ?? []), static fn(string $id): bool => str_starts_with($id, 'custom-'));
            $summary['Пользовательских пресетов'] = count($custom);
            $summary['Изменённых встроенных'] = count($stored['records'] ?? []) - count($custom);
            $summary['Публичные токены SHA-256'] = $modelDigest(array_map('af_atf_style_tokens', $policy['presets']));
        }
        $report[$name] = $summary;
    }

    echo '<details class="af-acp-panel" data-atf-diagnostics open><summary>БД, кеш и публичные модели</summary><pre>'
        .af_atf_header_escape(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))
        .'</pre><button type="button" data-atf-copy-report>Копировать диагностику</button></details>'
        .'<details class="af-acp-panel" data-atf-last-report hidden><summary>Последняя операция в этой вкладке браузера</summary><pre></pre>'
        .'<button type="button" data-atf-copy-report>Копировать отчёт</button></details>';
}
