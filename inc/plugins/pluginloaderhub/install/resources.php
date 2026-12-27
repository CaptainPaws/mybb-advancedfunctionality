<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

return [
    'owner' => 'pluginloaderhub',
    'version' => '2.1.1',
    'files' => [
        'admin/index.php' => [
            'target' => '@acp/modules/pluginloaderhub/index.php',
            'sha256' => 'ec991c4005c3b9f426c9d73cf83358e859cf63aa6812f70c03c30f1915e2c737',
        ],
        'admin/module_meta.php' => [
            'target' => '@acp/modules/pluginloaderhub/module_meta.php',
            'sha256' => '0a483a2b074bbb41f50afe1990c60d9182af73e4a2d60757b8123d6befc8e2f7',
        ],
        'languages/english/admin/pluginloaderhub.lang.php' => [
            'target' => '@plugin/install/languages/english/admin/pluginloaderhub.lang.php',
            'sha256' => 'b997d4ca0997e2d09bc421050d390d5af019abc5f46ba8188a5ed0f2c2683e37',
        ],
        'languages/russian/admin/pluginloaderhub.lang.php' => [
            'target' => '@plugin/install/languages/russian/admin/pluginloaderhub.lang.php',
            'sha256' => '47e027b8dc364eb01fd9315ceec049d1010b2453cd5830d810ac22f381a77732',
        ],
    ],
];
