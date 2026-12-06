<?php

if (!defined('IN_MYBB')) {
    exit;
}

return [
    'id' => 'advancedgameengine',
    'name' => 'AdvancedGameEngine',
    'version' => '0.1.0',
    'author' => 'CaptainPaws',
    'website' => 'https://github.com/CaptainPaws/mybb-advancedfunctionality',
    'bootstrap' => 'advancedgameengine.php',
    'admin' => [
        'slug' => 'advancedgameengine',
        'title' => 'AdvancedGameEngine',
        'controller' => 'admin.php',
    ],
    'frontend' => ['mode' => 'contextual', 'routes' => [], 'directory_fallback' => false],
    'lang' => [
        'russian' => ['front' => [
            'af_advancedgameengine_name' => 'AdvancedGameEngine',
            'af_advancedgameengine_description' => 'Административный интерфейс и диагностика окружения для AFE.',
        ]],
        'english' => ['front' => [
            'af_advancedgameengine_name' => 'AdvancedGameEngine',
            'af_advancedgameengine_description' => 'Administration and environment diagnostics for AFE.',
        ]],
    ],
];
