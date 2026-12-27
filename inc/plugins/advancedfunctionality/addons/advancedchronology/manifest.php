<?php

$dictionary = require __DIR__.'/language.php';
$language = [];
foreach (['english', 'russian'] as $index => $locale) {
    $labels = [];
    foreach ($dictionary as $key => $translation) {
        $labels['af_achron_'.$key] = $translation[$index];
    }
    $language[$locale] = ['front' => $labels, 'admin' => $labels];
}
$routes = [['script' => 'chronology.php'], ['script' => 'episodechecker.php']];

return [
    'id' => 'advancedchronology',
    'name' => 'AdvancedChronology',
    'version' => '1.1.0',
    'author' => 'CaptainPaws',
    'authorsite' => 'https://github.com/CaptainPaws',
    'description' => 'In-world episode chronology, turn tracking, and Episode Checker.',
    'bootstrap' => 'advancedchronology.php',
    'post_sync' => [
        'chronology' => ['scope' => 'tid', 'operations' => ['reply', 'edit', 'visibility'],
            'read' => 'af_achron_post_sync_read', 'available' => 'af_achron_post_sync_available'],
    ],
    'admin' => ['slug' => 'advancedchronology', 'title' => 'AdvancedChronology', 'controller' => 'admin.php'],
    'frontend' => [
        'mode' => 'contextual',
        'routes' => $routes,
        'directory_fallback' => false,
        'resources' => [
            'surface_css' => [
                'mode' => 'contextual',
                'routes' => $routes,
                'response_rules' => [['has_achron_panel' => true]],
                'directory_fallback' => false,
            ],
        ],
    ],
    'theme_stylesheets' => [[
        'id' => 'episode_presentation',
        'file' => 'assets/episodes.css',
        'stylesheet_name' => 'af_achron_episodes.css',
        'attach' => [['file' => 'chronology.php'], ['file' => 'episodechecker.php'], ['file' => 'showthread.php']],
        'conditional' => true,
    ]],
    'lang' => $language,
];
