<?php
/**
 * AF Addon Manifest: Force Refresh After Quick Reply
 * MyBB 1.8.x, PHP 8.0–8.4
 */
return [
    'id'          => 'forcerefresh',
    'name'        => 'Force Refresh (Quick Reply) — Deprecated',
    'description' => 'Устаревший режим. Настройки сохранены для отката. Перезагрузки отключены в текущей версии AF.',
    'version'     => '1.1.0',
    'author'      => 'CaptainPaws',
    'bootstrap'   => 'forcerefresh.php',

    'frontend' => [
        'mode' => 'contextual',
        'routes' => [],
        'response_rules' => [],
        'directory_fallback' => false,
    ],

    'lang' => [
        'russian' => [
            'front' => [
                'af_forcerefresh_name' => 'Force Refresh (Quick Reply) — Deprecated',
                'af_forcerefresh_description' => 'Устаревший режим. Настройки сохранены для отката.',
            ],
            'admin' => [
                'af_forcerefresh_group' => 'AF: Force Refresh',
                'af_forcerefresh_group_desc' => 'Настройки перезагрузки после быстрого ответа.',
                'af_forcerefresh_enabled' => 'Включить',
                'af_forcerefresh_enabled_desc' => 'Сохранённое значение прежней настройки для отката. Перезагрузки отключены в текущей версии AF.',
                'af_forcerefresh_delay_ms' => 'Задержка перед перезагрузкой (мс)',
                'af_forcerefresh_delay_ms_desc' => 'Например 200–600 мс. 0 = сразу.',
                'af_forcerefresh_debug' => 'Режим отладки',
                'af_forcerefresh_debug_desc' => 'Включает диагностические сообщения в консоли для сценария force refresh.',
                'af_forcerefresh_assets_blacklist' => 'Blacklist отключения ассетов',
                'af_forcerefresh_assets_blacklist_desc' => 'По одной строке: script.php или script.php?action=name. На совпавших страницах ассеты Force Refresh не подключаются.',
            ],
        ],
        'english' => [
            'front' => [
                'af_forcerefresh_name' => 'Force Refresh (Quick Reply) — Deprecated',
                'af_forcerefresh_description' => 'Deprecated. Settings are preserved for rollback.',
            ],
            'admin' => [
                'af_forcerefresh_group' => 'AF: Force Refresh',
                'af_forcerefresh_group_desc' => 'Reload settings.',
                'af_forcerefresh_enabled' => 'Enable',
                'af_forcerefresh_enabled_desc' => 'Archived setting for rollback. Reload is disabled in this version of AF.',
                'af_forcerefresh_delay_ms' => 'Reload delay (ms)',
                'af_forcerefresh_delay_ms_desc' => 'Example 200–600 ms. 0 = immediate.',
                'af_forcerefresh_debug' => 'Debug mode',
                'af_forcerefresh_debug_desc' => 'Enable console diagnostics for the force refresh flow.',
                'af_forcerefresh_assets_blacklist' => 'Assets blacklist',
                'af_forcerefresh_assets_blacklist_desc' => 'One condition per line: script.php or script.php?action=name. Force Refresh assets are disabled on matching pages.',
            ],
        ],
    ],
];
