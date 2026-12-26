<?php

return [
    'id'        => 'headerwelcomeavatar',
    'name'      => 'Header Welcome Avatar',
    'version'   => '1.0.0',
    'author'      => 'CaptainPaws',
    'authorsite'  => '',
    'bootstrap' => 'headerwelcomeavatar.php',

    'frontend' => [
        'mode' => 'global',
    ],

    // Языковые ключи (AF ядро сгенерит RU/EN front+admin)
    'lang' => [
        'russian' => [
            'front' => [
                'af_headerwelcomeavatar_name'        => 'Аватар в приветствии',
                'af_headerwelcomeavatar_description' => 'Серверная вставка аватара и перестройка welcome-блока в хедере (без JS-гадания).',
            ],
            'admin' => [
                'af_headerwelcomeavatar_group'       => 'Аватар в приветствии',
                'af_headerwelcomeavatar_group_desc'  => 'Настройки аддона: аватар и кнопки в блоке приветствия.',
                'af_headerwelcomeavatar_enabled'      => 'Включить аддон',
                'af_headerwelcomeavatar_enabled_desc' => 'Если выключено — ничего не меняем в выводе.',
                'af_headerwelcomeavatar_inline_css'      => 'Встраивать CSS inline',
                'af_headerwelcomeavatar_inline_css_desc' => 'Рекомендуется: не зависит от доступности файлов assets по вебу.',
                'af_headerwelcomeavatar_load_js'      => 'Подключать JS',
                'af_headerwelcomeavatar_load_js_desc' => 'По умолчанию не нужно. Включай только если добавишь логику в JS.',
                'af_headerwelcomeavatar_inline_js'      => 'Встраивать JS inline',
                'af_headerwelcomeavatar_inline_js_desc' => 'Если JS включён: inline безопаснее, чем внешний файл.',
            ],
        ],
        'english' => [
            'front' => [
                'af_headerwelcomeavatar_name'        => 'Welcome avatar',
                'af_headerwelcomeavatar_description' => 'Renders the avatar and welcome block on the server.',
            ],
            'admin' => [
                'af_headerwelcomeavatar_group'       => 'Welcome avatar',
                'af_headerwelcomeavatar_group_desc'  => 'Configure the avatar and buttons in the welcome block.',
                'af_headerwelcomeavatar_enabled'      => 'Enable addon',
                'af_headerwelcomeavatar_enabled_desc' => 'When disabled, the addon leaves the welcome block unchanged.',
                'af_headerwelcomeavatar_inline_css'      => 'Inline CSS',
                'af_headerwelcomeavatar_inline_css_desc' => 'Recommended when assets cannot be served directly.',
                'af_headerwelcomeavatar_load_js'      => 'Load JavaScript',
                'af_headerwelcomeavatar_load_js_desc' => 'Leave disabled unless JavaScript is needed.',
                'af_headerwelcomeavatar_inline_js'      => 'Inline JavaScript',
                'af_headerwelcomeavatar_inline_js_desc' => 'When JavaScript is enabled, embed it instead of loading a separate file.',
            ],
        ],
    ],
];
