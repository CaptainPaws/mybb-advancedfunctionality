<?php
/**
 * AF Addon Manifest: Fake Online
 */

return [
    'id'       => 'fakeonline',
    'name'     => 'Фейковый онлайн',
    'tasks' => [
        'af_fakeonline' => [
            'source' => 'tasks/af_fakeonline.php',
            'title' => 'AF Fake Online',
            'description' => 'Имитирует онлайн выбранных профилей (AdvancedFunctionality addon fakeonline).',
            'minute' => '*', 'hour' => '*', 'enabled' => 1, 'logging' => 1,
            'legacy_files' => ['task_af_fakeonline'],
            'legacy_rows' => ['task_af_fakeonline', 'task_af_fakeonline.php', 'af_fakeonline.php', 'fakeonline'],
            'legacy_sha256' => [
                '479dbe7789b04060f05ee86d6440293a6667b91b54b755733b900cc138d37bf6',
                '7f77661a81e5162ff1f36f453107a2761a24a2d150ef5efa8fee4a1bec9ad62f',
            ],
            'legacy_tokens_sha256' => [
                '81ed73400f230d2609e73de2ff603da12505984fb3035a89902658162066a6fa',
                '88b3cfc4257cc0cec3df0a37bf32306dc9e747738af674c900c891f9f31d9ada',
                'bf3f970410ca1b482b277f7b3b229a9a6dc7694b6801b9b8e903404c812ca0f7',
            ],
        ],
    ],
    'version'  => '1.0.0',
    'author'   => 'CaptainPaws',
    'website'  => 'https://github.com/CaptainPaws',
    'bootstrap'=> 'fakeonline.php',

    'frontend' => ['mode' => 'contextual', 'directory_fallback' => false],

    // Админка аддона (AF router)
    'admin' => [
        'slug'       => 'fakeonline',
        'controller' => 'admin.php',
    ],

    // Языковые ключи для автогенерации ядром AF (RU/EN front/admin)
    'lang' => [
        'russian' => [
            'front' => [
                'af_fakeonline_name' => 'Фейковый онлайн',
                'af_fakeonline_description' => 'Имитирует активность выбранных профилей в списке онлайн.',
            ],
            'admin' => [
                'af_fakeonline_group' => 'Фейковый онлайн',
                'af_fakeonline_group_desc' => 'Настройки имитации онлайна и поведения фейковых профилей.',

                'af_fakeonline_enabled' => 'Включить аддон',
                'af_fakeonline_enabled_desc' => 'Если выключено — задача не обновляет фейковые сессии.',

                'af_fakeonline_profiles' => 'Профили для фейкового онлайна',
                'af_fakeonline_profiles_desc' => 'UID или usernames. Разделители: запятая, пробел, новая строка. Пример: 12, 15, Admin, NPC_One',

                'af_fakeonline_min_interval' => 'Минимальный интервал действий (сек)',
                'af_fakeonline_min_interval_desc' => 'Минимальная пауза между “переходами” по страницам, когда профиль онлайн.',

                'af_fakeonline_max_interval' => 'Максимальный интервал действий (сек)',
                'af_fakeonline_max_interval_desc' => 'Максимальная пауза между “переходами” по страницам, когда профиль онлайн.',

                'af_fakeonline_session_minutes' => 'Длительность “онлайн-сессии” (мин)',
                'af_fakeonline_session_minutes_desc' => 'Сколько минут профиль держится онлайн после появления, прежде чем “уйдёт”.',

                'af_fakeonline_spawn_chance' => 'Шанс появления онлайн (%)',
                'af_fakeonline_spawn_chance_desc' => 'Когда профиль оффлайн и наступило время — с таким шансом он “появится” онлайн.',

                'af_fakeonline_max_online' => 'Макс. фейковых онлайн одновременно',
                'af_fakeonline_max_online_desc' => 'Ограничивает количество одновременно активных фейковых профилей.',

                'af_fakeonline_skip_real' => 'Не трогать, если профиль реально онлайн',
                'af_fakeonline_skip_real_desc' => 'Если у аккаунта есть настоящая активная сессия (не AF FakeOnline), задача не создаёт/не обновляет фейковую.',

                'af_fakeonline_debug' => 'Debug-логирование задачи',
                'af_fakeonline_debug_desc' => 'Если включено — задача пишет расширенный лог в task log (если logging включён у самой задачи).',
            ],
        ],
        'english' => [
            'front' => [
                'af_fakeonline_name' => 'Fake Online',
                'af_fakeonline_description' => 'Simulates activity for selected profiles in the online list.',
            ],
            'admin' => [
                'af_fakeonline_group' => 'Fake Online',
                'af_fakeonline_group_desc' => 'Settings for simulated online activity and profiles.',
                'af_fakeonline_enabled' => 'Enable addon',
                'af_fakeonline_enabled_desc' => 'When disabled, the task leaves simulated sessions alone.',
                'af_fakeonline_profiles' => 'Profiles',
                'af_fakeonline_profiles_desc' => 'Enter user IDs or usernames separated by commas, spaces, or newlines.',
                'af_fakeonline_min_interval' => 'Minimum time between actions (seconds)',
                'af_fakeonline_min_interval_desc' => 'Shortest delay before a simulated profile changes pages.',
                'af_fakeonline_max_interval' => 'Maximum time between actions (seconds)',
                'af_fakeonline_max_interval_desc' => 'Longest delay before a simulated profile changes pages.',
                'af_fakeonline_session_minutes' => 'Session length (minutes)',
                'af_fakeonline_session_minutes_desc' => 'How long the profile stays online before leaving.',
                'af_fakeonline_spawn_chance' => 'Chance of coming online (%)',
                'af_fakeonline_spawn_chance_desc' => 'Chance that a profile starts a session when it is due.',
                'af_fakeonline_max_online' => 'Maximum simultaneous sessions',
                'af_fakeonline_max_online_desc' => 'The limit on profiles that can appear online at the same time.',
                'af_fakeonline_skip_real' => 'Skip users with a real session',
                'af_fakeonline_skip_real_desc' => 'Leave active real sessions alone.',
                'af_fakeonline_debug' => 'Debug logging',
                'af_fakeonline_debug_desc' => 'Write task details when scheduler logging is enabled.',
            ],
        ],
    ],
];
