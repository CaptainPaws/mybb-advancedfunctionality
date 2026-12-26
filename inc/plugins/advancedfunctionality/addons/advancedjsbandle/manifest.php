<?php

return [
    'id'        => 'advancedjsbandle',
    'name'      => 'JS Bundle',
    'version'   => '1.0.4',
    'author'      => 'CaptainPaws',
    'website'     => 'https://github.com/CaptainPaws',
    'bootstrap' => 'advancedjsbandle.php',
    'frontend' => [
        'mode' => 'global',
        'directory_fallback' => false,
        'resources' => [
            'scroll-buttons.css' => ['mode' => 'global'],
            'scroll-buttons.js' => ['mode' => 'global'],
            'postcontrols-tooltips.js' => ['mode' => 'global'],
            'af_popup_detach.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php']]],
            'af_quickquote.css' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php']]],
            'af_quickquote.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php']]],
            'fimp.css' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php']]],
            'fimp.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php']]],
            'kill-threaded-mode-link.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php']]],
            'postbit-fa-icons.css' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php'], ['script' => 'private.php', 'action' => 'read']]],
            'postbit-fa-icons.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'forumdisplay.php'], ['script' => 'private.php', 'action' => 'read']]],
            'quote-avatars.css' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'newreply.php'], ['script' => 'newthread.php'], ['script' => 'editpost.php'], ['script' => 'private.php', 'action' => 'read'], ['script' => 'private.php', 'action' => 'send']]],
            'quote-avatars.js' => ['mode' => 'contextual', 'routes' => [['script' => 'showthread.php'], ['script' => 'newreply.php'], ['script' => 'newthread.php'], ['script' => 'editpost.php'], ['script' => 'private.php', 'action' => 'read'], ['script' => 'private.php', 'action' => 'send']]],
        ],
    ],
    // MyBB Theme attachments must match the contextual resource routes above.
    'theme_stylesheets' => [
        [
            'id' => 'advancedjsbandle_scroll_buttons',
            'file' => 'assets/scroll-buttons.css',
            'stylesheet_name' => 'af_advancedjsbandle_scroll_buttons.css',
            'attach' => [['file' => 'global']],
            'enabled_setting' => 'af_advancedjsbandle_enabled',
        ],
        [
            'id' => 'advancedjsbandle_af_quickquote',
            'file' => 'assets/af_quickquote.css',
            'stylesheet_name' => 'af_advancedjsbandle_af_quickquote.css',
            'attach' => [['file' => 'showthread.php'], ['file' => 'forumdisplay.php']],
            'enabled_setting' => 'af_advancedjsbandle_enabled',
        ],
        [
            'id' => 'advancedjsbandle_fimp',
            'file' => 'assets/fimp.css',
            'stylesheet_name' => 'af_advancedjsbandle_fimp.css',
            'attach' => [['file' => 'showthread.php'], ['file' => 'forumdisplay.php']],
            'enabled_setting' => 'af_advancedjsbandle_enabled',
        ],
        [
            'id' => 'advancedjsbandle_postbit_fa_icons',
            'file' => 'assets/postbit-fa-icons.css',
            'stylesheet_name' => 'af_advancedjsbandle_postbit_fa_icons.css',
            'attach' => [
                ['file' => 'showthread.php'],
                ['file' => 'forumdisplay.php'],
                ['file' => 'private.php', 'action' => 'read'],
            ],
            'enabled_setting' => 'af_advancedjsbandle_enabled',
        ],
        [
            'id' => 'advancedjsbandle_quote_avatars',
            'file' => 'assets/quote-avatars.css',
            'stylesheet_name' => 'af_advancedjsbandle_quote_avatars.css',
            'attach' => [
                ['file' => 'showthread.php'],
                ['file' => 'newreply.php'],
                ['file' => 'newthread.php'],
                ['file' => 'editpost.php'],
                ['file' => 'private.php', 'action' => 'read'],
                ['file' => 'private.php', 'action' => 'send'],
            ],
            'enabled_setting' => 'af_advancedjsbandle_enabled',
        ],
    ],

    'lang' => [
        'russian' => [
            'front' => [
                'name'        => 'JS Bundle',
                'description' => 'Подключает JS-файлы из assets аддона в headerinclude после {$stylesheets}.',
            ],
            'admin' => [
                'group'        => 'JS Bundle',
                'group_desc'   => 'Автоподключение JS из папки assets в headerinclude.',
                'enabled'      => 'Включить JS Bundle',
                'enabled_desc' => 'Если включено — аддон синхронизирует блок скриптов в шаблоне headerinclude.',
            ],
        ],
        'english' => [
            'front' => [
                'name'        => 'JS Bundle',
                'description' => 'Adds addon JavaScript assets to headerinclude after {$stylesheets}.',
            ],
            'admin' => [
                'group'        => 'JS Bundle',
                'group_desc'   => 'Automatically loads JavaScript assets in headerinclude.',
                'enabled'      => 'Enable JS Bundle',
                'enabled_desc' => 'When enabled, the addon synchronizes the scripts block in headerinclude.',
            ],
        ],
    ],
];
