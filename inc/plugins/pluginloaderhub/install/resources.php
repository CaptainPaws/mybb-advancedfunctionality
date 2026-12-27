<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

return [
    'owner' => 'pluginloaderhub',
    'version' => '2.2.0',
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
            'sha256' => '7ca153e43e4ef2c6dcdf3de91f4d2256b36b37c503efcf110a68cd5f74e1fa4d',
        ],
        'languages/russian/admin/pluginloaderhub.lang.php' => [
            'target' => '@plugin/install/languages/russian/admin/pluginloaderhub.lang.php',
            'sha256' => 'bb4aebe0ba4c5d044be77ea7da169fc60a1be4357bb82182476cdbef0177985e',
        ],
    ],
];
