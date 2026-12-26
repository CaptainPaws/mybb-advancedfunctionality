<?php
return [
    'id' => 'advancedinventory',
    'name' => 'Advanced Inventory',
    'author' => 'CaptainPaws',
    'authorsite' => 'https://github.com/CaptainPaws',
    'description' => 'Standalone user inventory for AdvancedFunctionality.',
    'version' => '1.0.1',
    'bootstrap' => 'advancedinventory.php',
    'frontend' => [
        'mode' => 'contextual',
        'routes' => [
            ['script' => 'inventory.php'],
            ['script' => 'inventories.php'],
            ['script' => 'abilities.php'],
            // The profile inventory is rendered lazily, but its CSS/JS must be
            // present on the parent response before the fragment is fetched.
            ['script' => 'member.php', 'action' => 'profile'],
            ['script' => 'misc.php', 'action' => 'inventory'],
            ['script' => 'misc.php', 'action' => 'abilities'],
            ['script' => 'misc.php', 'action' => 'inventories'],
            ['script' => 'misc.php', 'action' => 'tab'],
            ['script' => 'misc.php', 'action' => 'entity'],
        ],
        'response_rules' => [
            ['has_inventory_component' => true],
        ],
        'directory_fallback' => false,
    ],
    'lang' => [
        'russian' => [
            'front' => [
                'af_advancedinventory_name' => 'Инвентарь',
                'af_advancedinventory_description' => 'Самостоятельный инвентарь пользователей.',
                'af_advancedinventory_title' => 'Инвентарь',
                'af_advancedinventory_tab_equipment' => 'Экипировка',
                'af_advancedinventory_tab_resources' => 'Ресурсы',
                'af_advancedinventory_tab_pets' => 'Питомцы',
                'af_advancedinventory_tab_customization' => 'Кастомизация профиля',
                'af_advancedinventory_filter_all' => 'Все',
                'af_advancedinventory_empty' => 'Инвентарь пуст.',
                'af_advancedinventory_error_disabled' => 'Инвентарь отключён',
                'af_advancedinventory_error_denied' => 'Недостаточно прав для просмотра.',
                'af_advancedinventory_error_fragment' => 'Не удалось загрузить раздел инвентаря.',
                'af_advancedinventory_error_talent_missing' => 'Сведения о таланте недоступны.',
                'af_advancedinventory_talent_view' => 'Владение талантами',
            ],
            'admin' => [
                'af_advancedinventory_group' => 'AF: Инвентарь',
                'af_advancedinventory_group_desc' => 'Настройки аддона инвентаря.',
                'af_advancedinventory_admin_title' => 'Инвентари пользователей',
            ],
        ],
        'english' => [
            'front' => [
                'af_advancedinventory_name' => 'Inventory',
                'af_advancedinventory_description' => 'Standalone user inventory.',
                'af_advancedinventory_title' => 'Inventory',
                'af_advancedinventory_tab_equipment' => 'Equipment',
                'af_advancedinventory_tab_resources' => 'Resources',
                'af_advancedinventory_tab_pets' => 'Pets',
                'af_advancedinventory_tab_customization' => 'Profile Customization',
                'af_advancedinventory_filter_all' => 'All',
                'af_advancedinventory_empty' => 'Inventory is empty.',
                'af_advancedinventory_error_disabled' => 'Inventory is disabled',
                'af_advancedinventory_error_denied' => 'Not allowed to view this inventory.',
                'af_advancedinventory_error_fragment' => 'Unable to load inventory content.',
                'af_advancedinventory_error_talent_missing' => 'Talent details are unavailable.',
                'af_advancedinventory_talent_view' => 'Owned talents',
            ],
            'admin' => [
                'af_advancedinventory_group' => 'AF: Inventory',
                'af_advancedinventory_group_desc' => 'Inventory addon settings.',
                'af_advancedinventory_admin_title' => 'User inventories',
            ],
        ],
    ],
    'admin' => [
        'slug' => 'advancedinventory',
        'title' => 'Advanced Inventory',
        'controller' => 'admin.php',
        'menu' => [
            ['title' => 'Подготовка схемы для ACS', 'do' => 'acs_schema'],
            [
                'title' => 'Inventory categories',
                'do' => 'entities',
            ],
            [
                'title' => 'Shop map',
                'do' => 'shop_map',
            ],
        ],
        'order' => 36,
    ],
];
