<?php
return [
    'id'          => 'advancedrules',
    'name'        => 'Advanced Rules',
    'version'     => '2.0.0',
    'author'      => 'CaptainPaws',
    'authorsite'  => 'https://github.com/CaptainPaws',
    'description' => 'Правила форума и FAQ с редакциями. Управление: Админка → Расширенный функционал → Правила.',
    // Файл bootstrap относительно каталога аддона:
    'bootstrap'   => 'advancedrules.php',
    'frontend' => [
        'mode' => 'contextual',
        'routes' => [
            ['script' => 'misc.php', 'action' => 'advancedrules'],
        ],
        'directory_fallback' => false,
    ],
    'assets' => ['front' => ['js' => ['assets/document.js']]],
    'theme_stylesheets' => [[
        'id' => 'document',
        'file' => 'assets/document.css',
        'stylesheet_name' => 'advancedrules_document.css',
        'attach' => [['file' => 'misc.php', 'action' => 'advancedrules']],
        'enabled_setting' => 'af_advancedrules_enabled',
    ]],
    // Описываем, что есть внутренняя админ-страница (для левого меню AF)
    'admin' => [
        'slug'  => 'advancedrules',
        'title' => 'Advanced Rules',
        // контроллер админки (относительно каталога аддона)
        'controller' => 'admin.php',
    ],
    // Языковые строки для автогенерации ядром AF (опционально)
    'lang' => [
        'russian' => [
            'front' => [
                'af_advancedrules_name'        => 'Advanced Rules',
                'af_advancedrules_description' => 'Правила форума и FAQ.',
            ],
            'admin' => [
                'af_advancedrules_group'       => 'AF: Правила',
                'af_advancedrules_group_desc'  => 'Настройки внутреннего аддона «Правила».',
                'af_advancedrules_enabled'     => 'Включить правила и FAQ',
                'af_advancedrules_enabled_desc'=> 'Да/Нет',
                'af_advancedrules_nav_text'    => 'Название ссылки в меню',
                'af_advancedrules_nav_text_desc'=> 'Текст пункта меню (по умолчанию «Правила»).',
                'af_advancedrules_nav_where'   => 'CSS-селектор контейнера меню',
                'af_advancedrules_nav_where_desc'=> 'По умолчанию ul.menu.top_links',
            ],
        ],
        'english' => [
            'front' => [
                'af_advancedrules_name'        => 'Advanced Rules',
                'af_advancedrules_description' => 'Forum rules and FAQ.',
            ],
            'admin' => [
                'af_advancedrules_group'        => 'AF: Rules',
                'af_advancedrules_group_desc'   => 'Settings for internal addon "Rules".',
                'af_advancedrules_enabled'      => 'Enable rules and FAQ',
                'af_advancedrules_enabled_desc' => 'Yes/No',
                'af_advancedrules_nav_text'     => 'Menu link text',
                'af_advancedrules_nav_text_desc'=> 'Defaults to "Rules".',
                'af_advancedrules_nav_where'    => 'Menu container CSS selector',
                'af_advancedrules_nav_where_desc'=> 'Defaults to ul.menu.top_links',
            ],
        ],
    ],
];
