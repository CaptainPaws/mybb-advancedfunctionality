<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_atf_admin_library_diagnostics(): void
{
    global $db;
    $report = ['Версия ATF'=>AF_ADAPTIVETHEMEFRAMEWORK_VERSION, 'Версия схемы'=>1,
        'Кеш'=>'Снимки записей в пределах запроса, чтение с записывающего подключения'];
    foreach (['presets'=>'Цветовые пресеты', 'backgrounds'=>'Фоновые изображения'] as $kind => $label) {
        $state = af_atf_config_library($kind);
        $report[$label] = [
            'Миграция'=>$state['migration'],
            'Записей в хранилище'=>count($state['rows']),
            'Доступно в реестре'=>count($state['library']['records']),
            'Ревизия'=>$state['revision'],
            'Повреждённые или недоступные записи'=>$state['issues'],
        ];
    }
    try {
        $marker = af_atf_config_store('config')->read('migration-1', []);
        $report['Архивы legacy'] = array_column($marker['data']['legacy'] ?? [], 'archive_id');
        $report['Назначений форумам'] = null;
        if ($db->field_exists('af_atf_card_image', 'forums')) {
            $result = $db->simple_select('forums', 'COUNT(*) AS total', "type='f' AND af_atf_card_image<>''");
            $report['Назначений форумам'] = (int)$db->fetch_field($result, 'total');
        }
    } catch (Throwable) {
        $report['Состояние БД'] = 'Часть метаданных недоступна';
    }

    echo '<details class="af-acp-panel" data-atf-diagnostics open><summary>Схема, миграция и реестры ATF</summary><pre>'
        .af_atf_header_escape(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))
        .'</pre><button type="button" data-atf-copy-report>Копировать диагностику</button></details>'
        .'<details class="af-acp-panel" data-atf-last-report hidden><summary>Последняя операция в этой вкладке браузера</summary><pre></pre>'
        .'<button type="button" data-atf-copy-report>Копировать отчёт</button></details>';
}
