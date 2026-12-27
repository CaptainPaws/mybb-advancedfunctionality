<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

return [
    'owner' => 'plugin_settings_shortcuts',
    'version' => '2.1.1',
    'files' => [
        'settings-index.php' => [
            'target' => '@plugin/settings-index.php',
            'sha256' => 'a9bf0874d1ea0d0daca2aa6a71cd9c2ef0fa3e5c13ca24c02bfdc7f8c36d49be',
        ],
        'admin.js' => [
            'target' => '@plugin/admin.js',
            'sha256' => 'af2c2f0efe05749a780366b57a09886845741ee33125036e30df15ad74fad32e',
        ],
        'install/languages/english/admin/plugin_settings_shortcuts.lang.php' => [
            'target' => '@plugin/install/languages/english/admin/plugin_settings_shortcuts.lang.php',
            'sha256' => '903ab41a4dfafabd747f54f0861ee99a790bae6fc6046998277a81dc9846e9b1',
        ],
        'install/languages/russian/admin/plugin_settings_shortcuts.lang.php' => [
            'target' => '@plugin/install/languages/russian/admin/plugin_settings_shortcuts.lang.php',
            'sha256' => 'a82727711f34f8f7210311bf49f49fa3213f23289603ff6cb7abaaf723aaf53a',
        ],
    ],
];
