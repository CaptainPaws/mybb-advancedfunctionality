<?php
/**
 * AF Addon manifest: AdvancedMenu
 */

return [
    'id'        => 'advancedmenu',
    'name'      => 'AdvancedMenu',
    'version'   => '1.0.5',
    'author'      => 'CaptainPaws',
    'authorsite'  => 'https://github.com/CaptainPaws',
    'bootstrap' => 'advancedmenu.php',

    'frontend' => [
        'mode' => 'global',
    ],

    'admin' => [
        'slug'       => 'advancedmenu',
        'name'       => 'AdvancedMenu',
        'controller' => 'admin.php',
        'icon'       => 'fa fa-bars',
    ],

    /**
     * AF core синхронизирует/генерирует языки по этим ключам.
     * (Если твой генератор использует только ключи — ему всё равно, значения проигнорируются.)
     */
    'lang' => [
        'russian' => [
            'front' => [
                'af_advancedmenu_name'        => 'Advanced Menu',
                'af_advancedmenu_description' => 'Конструктор верхнего и пользовательского меню (без правки шаблонов).',
            ],
            'admin' => [
                'af_advancedmenu_group'       => 'Advanced Menu',
                'af_advancedmenu_group_desc'  => 'Управление пунктами меню и режимами встраивания.',
            ],
        ],
        'english' => [
            'front' => [
                'af_advancedmenu_name'        => 'Advanced Menu',
                'af_advancedmenu_description' => 'Configure the top and user menus without editing templates.',
            ],
            'admin' => [
                'af_advancedmenu_group'       => 'Advanced Menu',
                'af_advancedmenu_group_desc'  => 'Manage menu entries and placement modes.',
            ],
        ],
    ],
];
