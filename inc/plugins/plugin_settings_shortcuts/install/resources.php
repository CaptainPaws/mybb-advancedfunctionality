<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

return [
    'owner' => 'plugin_settings_shortcuts',
    'version' => '2.1.0',
    'files' => [
        'admin.js' => [
            'target' => '@plugin/admin.js',
            'sha256' => 'baaa5c1812ffa75dd934ac7a5c4ed7468c77cc1868a7f7c23db431a6b900d5ca',
        ],
        'install/languages/english/admin/plugin_settings_shortcuts.lang.php' => [
            'target' => '@plugin/install/languages/english/admin/plugin_settings_shortcuts.lang.php',
            'sha256' => '7f97b79c5aed8898678b8b31c314268170cc7476b5a2405af23fba7ccb30be45',
        ],
        'install/languages/russian/admin/plugin_settings_shortcuts.lang.php' => [
            'target' => '@plugin/install/languages/russian/admin/plugin_settings_shortcuts.lang.php',
            'sha256' => 'da1864ed305e87465ff6560b915e2c93786a4f208223c7ff823f966270a313a6',
        ],
    ],
];
