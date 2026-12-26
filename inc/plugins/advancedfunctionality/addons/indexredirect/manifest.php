<?php

return [
    'id'          => 'indexredirect',
    'name'        => 'Редирект главной (index.php → /)',
    'description' => 'Делает редирект только при прямом заходе на /index.php. Не трогает остальные ссылки.',
    'version'     => '1.0.0',
    'author'      => 'CaptainPaws',
    'authorsite'  => 'https://github.com/CaptainPaws',

    // bootstrap-файл аддона
    'bootstrap'   => 'indexredirect.php',

    // языки (ядро AF подхватит и сгенерит RU/EN при синхронизации)
    'lang' => [
        'russian' => [
            'front' => [
                'af_indexredirect_name'        => 'Редирект главной (index.php → /)',
                'af_indexredirect_description' => 'Редиректит только прямой URL /index.php на корень сайта.',
            ],
            'admin' => [
                'af_indexredirect_group'        => 'Редирект главной (index.php → /)',
                'af_indexredirect_group_desc'   => 'Настройки аддона редиректа главной страницы.',
                'af_indexredirect_enabled'      => 'Включить редирект /index.php → /',
                'af_indexredirect_enabled_desc' => 'Если включено — прямой запрос /index.php будет перенаправлен на /.',
            ],
        ],
        'english' => [
            'front' => [
                'af_indexredirect_name'        => 'Homepage redirect (index.php → /)',
                'af_indexredirect_description' => 'Redirects direct requests for the forum index.php to the forum root.',
            ],
            'admin' => [
                'af_indexredirect_group'        => 'Homepage redirect (index.php → /)',
                'af_indexredirect_group_desc'   => 'Configure the forum homepage redirect.',
                'af_indexredirect_enabled'      => 'Enable the index.php → / redirect',
                'af_indexredirect_enabled_desc' => 'When enabled, direct requests for the forum index.php redirect to the forum root.',
            ],
        ],
    ],

    // НЕТ 'admin' — чтобы AF не добавлял пункт в боковое меню и не ждал контроллер
];
