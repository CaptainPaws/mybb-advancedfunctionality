<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

return [
    'owner' => 'pluginloaderhub',
    'version' => '2.1.0',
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
            'sha256' => '82399f74fab22fc55f3f0f23b71305a943e05552f8ec0bddbdf5a83dd43c4a58',
        ],
        'languages/russian/admin/pluginloaderhub.lang.php' => [
            'target' => '@plugin/install/languages/russian/admin/pluginloaderhub.lang.php',
            'sha256' => '12c503227b57622f0d196baaed3111271e5d541f5cb4fbc95a63f25943fab1a3',
        ],
    ],
];
