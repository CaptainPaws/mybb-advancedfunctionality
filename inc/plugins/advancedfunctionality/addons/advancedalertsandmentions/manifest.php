<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

return [
    'id'          => 'advancedalertsandmentions',
    'type'        => 'addon',
    'xmlhttp_actions' => ['af_aam_api'],
    'name'        => 'Advanced Alerts and Mentions',
    'description' => 'Система уведомлений и @упоминаний пользователей, интегрированная в AdvancedFunctionality.',
    'tasks' => [
        'af_aam_cleanup' => [
            'source' => 'tasks/task_af_aam_cleanup.php',
            'title' => 'AF AAM: Inactive users cleanup',
            'description' => 'Удаление уведомлений неактивных пользователей',
            'minute' => '0', 'hour' => '3', 'enabled' => 1, 'logging' => 1,
            'legacy_sha256' => [
                'ca4e92c0773b816caf38101001a364650b8752ef0357971cf32021691f226976',
                'cdefe871a60a16b0f5dd7ca8e1c9df1450d104f9aad9f5be77ff85621287e1ba',
            ],
            'legacy_tokens_sha256' => [
                '4fd504a31e786c6ed520771b3f90a3c33ac0defca8d816e6b06603395bc9f94e',
                '8603f829f245679f0bc8f875f48e0dc428971e029fc0671fda1948dd633cdfb5',
            ],
        ],
    ],
    'version'     => '1.1.4',
    'compatibility' => '18*',
    'author'   => 'CaptainPaws',
    'website'     => 'https://github.com/CaptainPaws',
    'bootstrap'   => 'advancedalertsandmentions.php',


    'menu_provider' => [
        'callback' => 'af_advancedalertsandmentions_menu_provider',
        'items' => [
            ['key'=>'advanced_alerts','label'=>'Уведомления','icon'=>'fa-solid fa-bell','type'=>'modal','default_container'=>'secondary','default_sortorder'=>20,'visibility'=>'af_advancedalertsandmentions_menu_visible','action'=>['url'=>'misc.php?action=af_aam_list','trigger_selector'=>'#af_aam_header_link','modal_selector'=>'#af_aam_modal','owner_template'=>'af_aam_header_icon'],'badge_provider'=>'af_advancedalertsandmentions_menu_badge'],
        ],
    ],

    'theme_stylesheets' => [
        ['id'=>'assets__notifications-modal','file'=>'assets/notifications-modal.css','attach'=>[['file'=>'global']],'enabled_setting'=>'af_aam_enabled','disable_theme_integration'=>true,'exclude_autodiscovery'=>true],
    ],

    'frontend' => [
        'mode' => 'global',
    ],

    // админ-интеграция в роутер AF
    'admin' => [
        // slug используется в левом меню AF
        'slug'       => 'advancedalertsandmentions',
        'title'      => 'Advanced Alerts & Mentions',
        'controller' => 'admin.php', // класс AF_Admin_AdvancedAlertsAndMentions
    ],

    // языковые ключи, AF-ядро сгенерит RU/EN файлы
    'lang' => [
        'russian' => [
            'front' => [
                'af_aam_name'               => 'Уведомления и упоминания',
                'af_aam_description'        => 'Система уведомлений и @упоминаний пользователей.',
                'af_aam_link_alerts'        => 'Уведомления',
                'af_aam_ucp_nav_list'       => 'Список уведомлений',
                'af_aam_ucp_nav_preferences'=> 'Настройки уведомлений',
                'af_aam_no_alerts'          => 'Новых уведомлений нет.',
                'af_aam_mark_all'           => 'Отметить все как прочитанные',
                'af_aam_mark_read'          => 'Прочитано',
                'af_aam_mark_unread'        => 'Не прочитано',
                'af_aam_modal_display_alerts' => 'Открыть список уведомлений',
                'af_aam_mention_button'     => 'Упомянуть',
                'af_aam_alert_type_rep'     => 'Изменение репутации',
                'af_aam_alert_type_pm'      => 'Новое личное сообщение',
                'af_aam_alert_type_reply'   => 'Ответ в вашей теме',
                'af_aam_alert_type_quote'   => 'Вас процитировали',
                'af_aam_alert_type_subscribed' => 'Ответ в подписанной теме',
                'af_aam_alert_type_mention' => 'Вас упомянули',
                'af_aam_text_unknown_user'  => 'Кто-то',
                'af_aam_text_rep'           => '{1} изменил(а) вашу репутацию ({2})',
                'af_aam_text_pm'            => 'Новое ЛС от {1}: {2}',
                'af_aam_text_reply'         => '{1} ответил(а) в вашей теме "{2}"',
                'af_aam_text_subscribed'    => '{1} ответил(а) в подписанной теме "{2}"',
                'af_aam_text_quote'         => '{1} процитировал(а) вас в "{2}"',
                'af_aam_text_mention'       => '{1} упомянул(а) вас в "{2}"',
                'af_aam_text_subscribed_forum' => '{1} создал(а) новую тему: {2}',

                'af_aam_delete' => 'Удалить',

                // очистка/тосты (фронт)
                'af_aam_autoclean_days' => 'Автоочистка уведомлений (дней)',
                'af_aam_autoclean_days_desc' => 'Если больше 0 — при создании новых уведомлений будут автоматически удаляться уведомления старше указанного количества дней.',
                'af_aam_clear_all_button'  => 'Очистить все уведомления',
                'af_aam_clear_all_confirm' => 'Очистить все уведомления безвозвратно?',
                'af_aam_cleared_all'       => 'Все уведомления удалены.',
                'af_aam_toast_limit' => 'Максимум всплывающих уведомлений',
                'af_aam_toast_limit_desc' => '0 — отключить всплывающие тосты. Иначе показывать не более указанного количества подряд.',

                // пользовательские настройки уведомлений (НОВЫЕ)
                'af_aam_prefs_title'       => 'Настройки уведомлений',
                'af_aam_prefs_save'        => 'Сохранить',
                'af_aam_prefs_saved'       => 'Настройки сохранены.',
                'af_aam_prefs_save_error'  => 'Не удалось сохранить настройки. Попробуйте ещё раз.',
                'af_aam_prefs_enable'      => 'Включить',
                'af_aam_prefs_disable'     => 'Отключить',
                'af_aam_prefs_enabled'     => 'Включено',
                'af_aam_prefs_disabled'    => 'Отключено',
            ],
            'admin' => [
                'af_aam_group'             => 'AF: Уведомления и упоминания',
                'af_aam_group_desc'        => 'Настройки системы уведомлений и @упоминаний.',
                'af_aam_enabled'           => 'Включить Advanced Alerts and Mentions',
                'af_aam_enabled_desc'      => 'Если выключено, система уведомлений не будет работать.',
                'af_aam_per_page'          => 'Уведомлений на странице',
                'af_aam_per_page_desc'     => 'Сколько уведомлений показывать на странице списка.',
                'af_aam_dropdown_limit'    => 'Уведомлений в выпадающем списке',
                'af_aam_dropdown_limit_desc' => 'Сколько последних уведомлений показывать в выпадающем списке в шапке.',
                'af_aam_autorefresh'       => 'Автообновление уведомлений (секунды)',
                'af_aam_autorefresh_desc'  => '0 — не обновлять автоматически.',
                'af_aam_sound'             => 'Звук при новом уведомлении',
                'af_aam_sound_desc'        => 'Воспроизводить ли звук при появлении нового уведомления.',
                'af_aam_max_alerts_per_user' => 'Максимум уведомлений на пользователя',
                'af_aam_max_alerts_per_user_desc' => '0 — не ограничивать. Если больше 0, при превышении лимита самые старые уведомления будут удалены.',
                'af_aam_inactive_days'     => 'Срок неактивности (дни)',
                'af_aam_inactive_days_desc'=> '0 — не очищать. Если больше 0, уведомления неактивных пользователей (lastactive < cutoff) будут удалены автоматически.',

                // ACP-настройки очистки/тостов (НОВЫЕ — для админки)
                'af_aam_autoclean_days' => 'Автоочистка уведомлений (дней)',
                'af_aam_autoclean_days_desc' => 'Если больше 0 — при создании новых уведомлений будут автоматически удаляться уведомления старше указанного количества дней.',
                'af_aam_toast_limit' => 'Максимум всплывающих уведомлений',
                'af_aam_toast_limit_desc' => '0 — отключить всплывающие тосты. Иначе показывать не более указанного количества подряд.',

                'af_aam_admin_title'       => 'Типы уведомлений',
                'af_aam_admin_code'        => 'Код',
                'af_aam_admin_title_col'   => 'Название',
                'af_aam_admin_can_disable' => 'Пользователь может отключить',
                'af_aam_admin_default_user_enabled' => 'Включено у новых пользователей',
                'af_aam_admin_enabled'     => 'Включено',
                'af_aam_admin_actions'     => 'Действия',
                'af_aam_admin_cleanup_button' => 'Очистить уведомления неактивных пользователей',
                'af_aam_admin_cleanup_done'    => 'Удалено уведомлений: {1}. Пользователей затронуто: {2}.',
                'af_aam_admin_cleanup_disabled'=> 'Очистка по неактивности отключена в настройках.',
                'af_aam_admin_empty'       => 'Типы уведомлений ещё не настроены.',
                'af_aam_admin_add'         => 'Добавить тип',
                'af_aam_admin_add_button'  => 'Создать тип уведомления',
                'af_aam_admin_title_placeholder' => 'Название уведомления',
                'af_aam_admin_delete'      => 'Удалить',
                'af_aam_admin_confirm_delete' => 'Удалить пользовательский тип? Уведомления этого типа больше не будут отображаться.',
                'af_aam_admin_save_types'  => 'Сохранить настройки типов',
                'af_aam_admin_msg_saved'   => 'Тип уведомления сохранён.',
                'af_aam_admin_msg_deleted' => 'Тип уведомления удалён.',
            ],
        ],
        'english' => [
            'front' => [
                'af_aam_name'               => 'Alerts and Mentions',
                'af_aam_description'        => 'Notification and @mention system for users.',
                'af_aam_link_alerts'        => 'Alerts',
                'af_aam_ucp_nav_list'       => 'Alerts list',
                'af_aam_ucp_nav_preferences'=> 'Alert preferences',
                'af_aam_no_alerts'          => 'No new alerts.',
                'af_aam_mark_all'           => 'Mark all as read',
                'af_aam_mark_read'          => 'Mark read',
                'af_aam_mark_unread'        => 'Mark unread',
                'af_aam_modal_display_alerts' => 'View all alerts',
                'af_aam_mention_button'     => 'Mention',
                'af_aam_alert_type_rep'     => 'Reputation change',
                'af_aam_alert_type_pm'      => 'New private message',
                'af_aam_alert_type_reply'   => 'Reply in your thread',
                'af_aam_alert_type_quote'   => 'You were quoted',
                'af_aam_alert_type_subscribed' => 'Reply in subscribed thread',
                'af_aam_alert_type_mention' => 'You were mentioned',
                'af_aam_text_unknown_user'  => 'Someone',
                'af_aam_text_rep'           => '{1} changed your reputation ({2})',
                'af_aam_text_pm'            => 'New private message from {1}: {2}',
                'af_aam_text_reply'         => '{1} replied in your thread "{2}"',
                'af_aam_text_subscribed'    => '{1} replied in subscribed thread "{2}"',
                'af_aam_text_quote'         => '{1} quoted you in "{2}"',
                'af_aam_text_mention'       => '{1} mentioned you in "{2}"',
                'af_aam_text_subscribed_forum' => '{1} created a new thread: {2}',

                'af_aam_delete' => 'Delete',

                // cleanup/toasts (front)
                'af_aam_autoclean_days' => 'Auto-clearing notifications (days)',
                'af_aam_autoclean_days_desc' => 'If greater than 0, when creating new notifications, notifications older than the specified number of days will be automatically deleted.',
                'af_aam_clear_all_button'  => 'Clear all notifications',
                'af_aam_clear_all_confirm' => 'Clear all notifications permanently?',
                'af_aam_cleared_all'       => 'All notifications have been deleted.',
                'af_aam_toast_limit' => 'Maximum pop-up notifications',
                'af_aam_toast_limit_desc' => '0-disable pop-up toasts. Otherwise, show no more than the specified number in a row.',

                // user notification preferences (NEW)
                'af_aam_prefs_title'       => 'Notification settings',
                'af_aam_prefs_save'        => 'Save',
                'af_aam_prefs_saved'       => 'Settings saved.',
                'af_aam_prefs_save_error'  => 'Could not save settings. Please try again.',
                'af_aam_prefs_enable'      => 'Enable',
                'af_aam_prefs_disable'     => 'Disable',
                'af_aam_prefs_enabled'     => 'Enabled',
                'af_aam_prefs_disabled'    => 'Disabled',
            ],
            'admin' => [
                'af_aam_group'             => 'AF: Alerts and Mentions',
                'af_aam_group_desc'        => 'Settings for the alerts and @mentions system.',
                'af_aam_enabled'           => 'Enable Advanced Alerts and Mentions',
                'af_aam_enabled_desc'      => 'If disabled, the notification system will not run.',
                'af_aam_per_page'          => 'Alerts per page',
                'af_aam_per_page_desc'     => 'How many alerts to show per page in the list.',
                'af_aam_dropdown_limit'    => 'Alerts in dropdown',
                'af_aam_dropdown_limit_desc' => 'How many latest alerts to show in the header dropdown.',
                'af_aam_autorefresh'       => 'Auto refresh alerts (seconds)',
                'af_aam_autorefresh_desc'  => '0 = no auto refresh.',
                'af_aam_sound'             => 'Play sound on new alert',
                'af_aam_sound_desc'        => 'Whether to play a sound when a new alert arrives.',
                'af_aam_max_alerts_per_user' => 'Maximum alerts per user',
                'af_aam_max_alerts_per_user_desc' => '0 = unlimited. If greater than 0, oldest alerts will be removed when the limit is exceeded.',
                'af_aam_inactive_days'     => 'Inactivity threshold (days)',
                'af_aam_inactive_days_desc'=> '0 = do not clean. If greater than 0, alerts of inactive users (lastactive < cutoff) will be removed automatically.',

                // ACP cleanup/toasts settings (NEW)
                'af_aam_autoclean_days' => 'Auto-clearing notifications (days)',
                'af_aam_autoclean_days_desc' => 'If greater than 0, when creating new notifications, notifications older than the specified number of days will be automatically deleted.',
                'af_aam_toast_limit' => 'Maximum pop-up notifications',
                'af_aam_toast_limit_desc' => '0 = disable pop-up toasts. Otherwise, show no more than the specified number in a row.',

                'af_aam_admin_title'       => 'Alert types',
                'af_aam_admin_code'        => 'Code',
                'af_aam_admin_title_col'   => 'Title',
                'af_aam_admin_can_disable' => 'User can disable',
                'af_aam_admin_default_user_enabled' => 'Enabled by default for users',
                'af_aam_admin_enabled'     => 'Enabled',
                'af_aam_admin_actions'     => 'Actions',
                'af_aam_admin_cleanup_button' => 'Clear alerts of inactive users',
                'af_aam_admin_cleanup_done'    => 'Alerts removed: {1}. Users affected: {2}.',
                'af_aam_admin_cleanup_disabled'=> 'Inactivity cleanup is disabled in settings.',
                'af_aam_admin_empty'       => 'No alert types configured yet.',
                'af_aam_admin_add'         => 'Add alert type',
                'af_aam_admin_add_button'  => 'Create alert type',
                'af_aam_admin_title_placeholder' => 'Alert title',
                'af_aam_admin_delete'      => 'Delete',
                'af_aam_admin_confirm_delete' => 'Delete this custom alert type? Alerts of this code will no longer display.',
                'af_aam_admin_save_types'  => 'Save alert type settings',
                'af_aam_admin_msg_saved'   => 'Alert type saved.',
                'af_aam_admin_msg_deleted' => 'Alert type deleted.',
            ],
        ],
    ],
];
