<?php
/**
 * AF Addon: AdvancedGallery
 * MyBB 1.8.38–1.8.39, PHP 8.0–8.4
 */

if (!defined('IN_MYBB')) { die('No direct access'); }
if (!defined('AF_ADDONS')) { die('AdvancedFunctionality core required'); }

define('AF_AG_ID', 'advancedgallery');
define('AF_AG_VER', '1.3.0');
define('AF_AG_BASE', AF_ADDONS . AF_AG_ID . '/');
define('AF_AG_ASSETS', AF_AG_BASE . 'assets/');
define('AF_AG_TPL_FILE', AF_AG_BASE . 'templates/advancedgallery.html');
define('AF_AG_ALIAS_SIGNATURE', 'AF_PAGE_ALIAS: advancedgallery');
define('AF_AG_MARK_DONE', '<!--af_advancedgallery_done-->');
define('AF_AG_ASSETS_BLACKLIST_DEFAULT', "index.php\nusercp.php\nuserlist.php\nsearch.php\nmisc.php\nkb.php\nforumdisplay.php\ncharactersheets.php\nshop.php");

require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/media_api.php';
require_once __DIR__ . '/maintenance.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/avatar.php';

/* -------------------- INFO -------------------- */

function af_advancedgallery_info(): array
{
    return [
        'name'          => 'AdvancedGallery',
        'description'   => 'Галерея изображений с загрузкой и модерацией.',
        'version'       => AF_AG_VER,
        'author'        => 'AdvancedFunctionality',
        'authorsite'    => '',
    ];
}

/* -------------------- LANG -------------------- */
function af_advancedgallery_load_lang(bool $admin = false): void
{
    global $lang;

    if (!is_object($lang)) {
        if (class_exists('MyLanguage')) {
            $lang = new MyLanguage();
        } else {
            return;
        }
    }

    // ВАЖНО: MyBB сам добавляет ".lang.php", поэтому передаём имя БЕЗ расширения
    $base = 'advancedfunctionality_' . AF_AG_ID;

    // Подстраховка: если язык для аддона ещё не сгенерен AF-ядром — попробуем синкануть
    // и повторить загрузку, но без фатала.
    $langFolder = !empty($lang->language) ? (string)$lang->language : 'russian';
    $expectedFile = MYBB_ROOT . 'inc/languages/' . $langFolder . '/' . $base . '.lang.php';

    if (!is_file($expectedFile) && function_exists('af_sync_addon_languages')) {
        // AF core: подтянет языки аддонов из manifest.php
        // (если он у тебя именно так работает — как мы и договаривались)
        try {
            af_sync_addon_languages();
        } catch (Throwable $e) {
            // молча: не валим фронт из-за языка
        }
    }

    // Если файла всё ещё нет — просто выходим, чтобы не ловить фатал
    if (!is_file($expectedFile)) {
        return;
    }

    if ($admin) {
        $lang->load($base, true, true);
    } else {
        $lang->load($base);
    }
}


/* -------------------- SETTINGS HELPERS -------------------- */

function af_ag_setting_name(string $key): string
{
    return 'af_' . AF_AG_ID . '_' . $key;
}

function af_ag_get_setting(string $key, $default = null)
{
    global $mybb;
    $name = af_ag_setting_name($key);
    return $mybb->settings[$name] ?? $default;
}

function af_ag_parse_assets_blacklist(string $raw): array
{
    $out = [];
    $lines = preg_split('~\R~', $raw);
    if (!is_array($lines)) {
        return $out;
    }

    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }

        $script = '';
        $action = null;

        $qPos = strpos($line, '?');
        if ($qPos === false) {
            $script = strtolower($line);
        } else {
            $script = strtolower(trim(substr($line, 0, $qPos)));
            $query = trim(substr($line, $qPos + 1));
            if ($query !== '') {
                $parts = explode('&', $query);
                foreach ($parts as $part) {
                    $part = trim((string)$part);
                    if ($part === '') {
                        continue;
                    }

                    $eqPos = strpos($part, '=');
                    if ($eqPos === false) {
                        continue;
                    }

                    $k = strtolower(trim(substr($part, 0, $eqPos)));
                    $v = trim(substr($part, $eqPos + 1));
                    if ($k === 'action') {
                        $action = strtolower($v);
                        break;
                    }
                }
            }
        }

        if ($script === '') {
            continue;
        }

        $script = strtolower(basename(str_replace('\\', '/', $script)));
        if ($script === '') {
            continue;
        }

        $out[] = ['script' => $script, 'action' => $action];
    }

    return $out;
}

function af_gallery_assets_disabled_for_current_page(): bool
{
    global $mybb;

    $script = defined('THIS_SCRIPT') ? strtolower((string)THIS_SCRIPT) : '';
    if ($script !== '') {
        $script = strtolower(basename(str_replace('\\', '/', $script)));
    }
    if ($script === '') {
        return false;
    }

    $action = strtolower((string)($mybb->input['action'] ?? ''));
    $lines = [AF_AG_ASSETS_BLACKLIST_DEFAULT];

    $customRaw = trim((string)($mybb->settings['af_gallery_assets_blacklist'] ?? ''));
    if ($customRaw !== '') {
        $lines[] = $customRaw;
    }

    $conditions = af_ag_parse_assets_blacklist(implode("\n", $lines));
    foreach ($conditions as $cond) {
        $condScript = strtolower((string)($cond['script'] ?? ''));
        if ($condScript === '' || $condScript !== $script) {
            continue;
        }

        $condAction = $cond['action'] ?? null;
        if ($condAction === null || $condAction === '') {
            return true;
        }

        if ($action === strtolower((string)$condAction)) {
            return true;
        }
    }

    return false;
}

function af_ag_ensure_group(string $name, string $title, string $desc): int
{
    global $db;
    $q = $db->simple_select('settinggroups', 'gid', "name='".$db->escape_string($name)."'", ['limit' => 1]);
    $gid = (int)$db->fetch_field($q, 'gid');
    if ($gid) {
        return $gid;
    }

    $max = $db->fetch_field($db->simple_select('settinggroups', 'MAX(disporder) AS m'), 'm');
    $disp = (int)$max + 1;

    $db->insert_query('settinggroups', [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'disporder'   => $disp,
        'isdefault'   => 0,
    ]);

    return (int)$db->insert_id();
}

function af_ag_ensure_setting(int $gid, string $name, string $title, string $desc, string $type, string $value, int $order): void
{
    global $db;
    $q = $db->simple_select('settings', 'sid', "name='".$db->escape_string($name)."'", ['limit' => 1]);
    $sid = (int)$db->fetch_field($q, 'sid');

    $row = [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'optionscode' => $db->escape_string($type),
        'value'       => $db->escape_string($value),
        'disporder'   => $order,
        'gid'         => $gid,
    ];

    if ($sid) {
        unset($row['value']); // Refresh metadata without resetting the administrator's value.
        $db->update_query('settings', $row, "sid={$sid}");
    } else {
        $db->insert_query('settings', $row);
    }
}

/* -------------------- INSTALL / UNINSTALL -------------------- */
function af_advancedgallery_install(): bool
{
    global $db, $lang, $mybb;

    if (function_exists('af_sync_addon_languages')) {
        af_sync_addon_languages(require __DIR__.'/manifest.php');
    }
    af_advancedgallery_load_lang(true);

    if (!$db->table_exists('af_gallery_media')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_gallery_media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uid_owner INT NOT NULL,
  type ENUM('local','remote') NOT NULL DEFAULT 'local',
  status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved',
  created_at INT NOT NULL,
  updated_at INT NOT NULL,
  title VARCHAR(120) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  tags VARCHAR(255) NOT NULL DEFAULT '',
  views INT NOT NULL DEFAULT 0,
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  storage_path VARCHAR(255) NOT NULL DEFAULT '',
  mime VARCHAR(80) NOT NULL DEFAULT '',
  ext VARCHAR(10) NOT NULL DEFAULT '',
  filesize INT NOT NULL DEFAULT 0,
  width INT NOT NULL DEFAULT 0,
  height INT NOT NULL DEFAULT 0,
  thumb_path VARCHAR(255) NOT NULL DEFAULT '',
  preview_path VARCHAR(255) NOT NULL DEFAULT '',
  remote_url VARCHAR(500) NOT NULL DEFAULT '',
  provider VARCHAR(50) NOT NULL DEFAULT '',
  embed_html MEDIUMTEXT NOT NULL,
  KEY uid_owner (uid_owner),
  KEY status (status),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

        $sql = str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql);
        $db->write_query($sql);
    }

    if (!$db->table_exists('af_gallery_logs')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_gallery_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uid_actor INT NOT NULL,
  uid_owner INT NOT NULL DEFAULT 0,
  media_id INT NOT NULL DEFAULT 0,
  action VARCHAR(50) NOT NULL,
  details TEXT NOT NULL,
  created_at INT NOT NULL,
  KEY uid_actor (uid_actor),
  KEY media_id (media_id),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

        $sql = str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql);
        $db->write_query($sql);
    }

    if (!$db->table_exists('af_gallery_albums')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_gallery_albums (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uid_owner INT NOT NULL,
  visibility ENUM('public','registered','groups','private') NOT NULL DEFAULT 'public',
  allowed_groups VARCHAR(255) NOT NULL DEFAULT '',
  title VARCHAR(120) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  cover_media_id INT NOT NULL DEFAULT 0,
  sort_mode ENUM('manual','date_desc','date_asc') NOT NULL DEFAULT 'date_desc',
  created_at INT NOT NULL,
  updated_at INT NOT NULL,
  KEY uid_owner (uid_owner),
  KEY visibility (visibility),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

        $sql = str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql);
        $db->write_query($sql);

        // --- default album schema (adds is_default) ---
        ag_ensure_default_album_schema();
    }

    if (!$db->table_exists('af_gallery_album_media')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_gallery_album_media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  album_id INT NOT NULL,
  media_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at INT NOT NULL,
  UNIQUE KEY album_media (album_id, media_id),
  KEY album_id (album_id),
  KEY media_id (media_id),
  KEY sort_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

        $sql = str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql);
        $db->write_query($sql);
    }

    $gid = af_ag_ensure_group(
        'af_advancedgallery',
        $lang->af_advancedgallery_group ?? 'AF: Галерея',
        $lang->af_advancedgallery_group_desc ?? 'Настройки аддона AdvancedGallery.'
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_enabled',
        $lang->af_advancedgallery_enabled ?? 'Включить галерею',
        $lang->af_advancedgallery_enabled_desc ?? 'Да/Нет',
        'yesno',
        '1',
        1
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_items_per_page',
        $lang->af_advancedgallery_items_per_page ?? 'Элементов на страницу',
        $lang->af_advancedgallery_items_per_page_desc ?? 'Сколько карточек выводить на странице.',
        'numeric',
        '24',
        2
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_upload_max_mb',
        $lang->af_advancedgallery_upload_max_mb ?? 'Максимальный размер одного локального файла (МБ)',
        $lang->af_advancedgallery_upload_max_mb_desc ?? 'Максимальный размер одного локального файла. Действует также для администраторов и модераторов.',
        'numeric',
        '10',
        3
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_allowed_ext',
        $lang->af_advancedgallery_allowed_ext ?? 'Разрешённые расширения',
        $lang->af_advancedgallery_allowed_ext_desc ?? 'Список через запятую.',
        'text',
        'jpg,jpeg,png,gif,webp',
        4
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_thumb_w',
        $lang->af_advancedgallery_thumb_w ?? 'Ширина превью',
        $lang->af_advancedgallery_thumb_w_desc ?? 'Ширина превью в пикселях.',
        'numeric',
        '320',
        5
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_thumb_h',
        $lang->af_advancedgallery_thumb_h ?? 'Высота превью',
        $lang->af_advancedgallery_thumb_h_desc ?? 'Высота превью в пикселях.',
        'numeric',
        '320',
        6
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_can_upload_groups',
        $lang->af_advancedgallery_can_upload_groups ?? 'Группы с правом загрузки',
        $lang->af_advancedgallery_can_upload_groups_desc ?? 'ID групп MyBB, разделённые запятыми. Укажите числовые ID, а не названия групп.',
        'text',
        '4',
        7
    );

    // FIX: тут раньше было 6 аргументов и "desc" попадал в title.
    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_can_moderate_groups',
        $lang->af_advancedgallery_can_moderate_groups ?? 'Группы с правом модерации',
        $lang->af_advancedgallery_can_moderate_groups_desc ?? 'ID групп MyBB, разделённые запятыми. Укажите числовые ID, а не названия групп.',
        'text',
        '4',
        8
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_autoapprove_groups',
        $lang->af_advancedgallery_autoapprove_groups ?? 'Группы автопринятия',
        $lang->af_advancedgallery_autoapprove_groups_desc ?? 'ID групп MyBB, разделённые запятыми. Укажите числовые ID, а не названия групп.',
        'text',
        '4',
        9
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_max_albums',
        $lang->af_advancedgallery_max_albums ?? 'Макс. альбомов на пользователя',
        $lang->af_advancedgallery_max_albums_desc ?? 'Макс. альбомов на пользователя (0 = без лимита).',
        'numeric',
        '20',
        10
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_max_media_per_album',
        $lang->af_advancedgallery_max_media_per_album ?? 'Макс. медиа в одном альбоме',
        $lang->af_advancedgallery_max_media_per_album_desc ?? 'Макс. медиа в одном альбоме (0 = без лимита).',
        'numeric',
        '200',
        11
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_album_visibility_default',
        $lang->af_advancedgallery_album_visibility_default ?? 'Видимость альбома по умолчанию',
        $lang->af_advancedgallery_album_visibility_default_desc ?? 'Видимость альбома по умолчанию.',
        "select\npublic=public\nregistered=registered\nprivate=private",
        'public',
        12
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_remote_enabled',
        $lang->af_advancedgallery_remote_enabled ?? 'Разрешить remote media (вставку по URL)',
        $lang->af_advancedgallery_remote_enabled_desc ?? 'Да/Нет',
        'yesno',
        '1',
        13
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_remote_whitelist_domains',
        $lang->af_advancedgallery_remote_whitelist_domains ?? 'Разрешённые домены',
        $lang->af_advancedgallery_remote_whitelist_domains_desc ?? 'Разрешённые домены (по одному в строке). Пусто = встроенный whitelist.',
        'textarea',
        '',
        14
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_remote_allow_oembed',
        $lang->af_advancedgallery_remote_allow_oembed ?? 'Разрешить oEmbed (карточки предпросмотра)',
        $lang->af_advancedgallery_remote_allow_oembed_desc ?? 'По умолчанию выключено.',
        'yesno',
        '0',
        15
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_remote_cache_preview',
        $lang->af_advancedgallery_remote_cache_preview ?? 'Кешировать preview/thumbnail для remote',
        $lang->af_advancedgallery_remote_cache_preview_desc ?? 'Кешировать preview/thumbnail для remote (если возможно безопасно).',
        'yesno',
        '1',
        16
    );

    af_ag_ensure_setting(
        $gid,
        'af_advancedgallery_remote_max_url_len',
        $lang->af_advancedgallery_remote_max_url_len ?? 'Макс. длина URL',
        $lang->af_advancedgallery_remote_max_url_len_desc ?? 'Максимальная длина URL.',
        'numeric',
        '500',
        17
    );

    af_ag_ensure_setting(
        $gid,
        'af_gallery_assets_blacklist',
        $lang->af_gallery_assets_blacklist ?? 'Assets blacklist (страницы без JS/CSS)',
        $lang->af_gallery_assets_blacklist_desc ?? 'По одной строке: script.php или script.php?action=name. На совпавших страницах AdvancedGallery JS/CSS не подключаются.',
        'textarea',
        AF_AG_ASSETS_BLACKLIST_DEFAULT,
        18
    );

    $uploadRoot = af_ag_resolve_upload_path();
    $galleryDir = $uploadRoot . '/af_gallery';
    if (!is_dir($galleryDir)) {
        @mkdir($galleryDir, 0755, true);
    }
    $indexFile = $galleryDir . '/index.html';
    if (!is_file($indexFile)) {
        @file_put_contents($indexFile, '<!doctype html><title>Forbidden</title>');
    }

    ag_ensure_default_album_schema();
    ag_ensure_system_album_schema();
    ag_ensure_cleanup_schema();
    ag_ensure_storage_setting();
    ag_ensure_provider_schema();
    ag_ensure_provider_settings();

    af_ag_sync_alias(true);
    af_ag_templates_install_or_update();
    if (function_exists('af_rebuild_and_reload_settings')) af_rebuild_and_reload_settings();
    elseif (function_exists('rebuild_settings')) rebuild_settings();

    return true;
}

function af_advancedgallery_uninstall(): bool
{
    global $db;

    af_require_empty_addon_storage(AF_AG_ID, [
        'af_gallery_media', 'af_gallery_album_media', 'af_gallery_albums', 'af_gallery_logs',
        'af_gallery_external_media', 'af_gallery_provider_secrets', 'af_gallery_audits', 'af_gallery_cleanup_jobs',
    ]);

    foreach (['af_gallery_external_media','af_gallery_provider_secrets','af_gallery_audits','af_gallery_cleanup_jobs'] as $table) {
        if ($db->table_exists($table)) $db->drop_table($table);
    }
    $db->delete_query('settings', "name IN ('af_advancedgallery_imgbb_enabled','af_advancedgallery_imgbb_max_mb','af_advancedgallery_imgbb_groups','af_advancedgallery_imgbb_allow_url','af_advancedgallery_imgbb_default')");
    if ($db->table_exists('af_gallery_media')) {
        $db->drop_table('af_gallery_media');
    }
    if ($db->table_exists('af_gallery_logs')) {
        $db->drop_table('af_gallery_logs');
    }
    if ($db->table_exists('af_gallery_album_media')) {
        $db->drop_table('af_gallery_album_media');
    }
    if ($db->table_exists('af_gallery_albums')) {
        $db->drop_table('af_gallery_albums');
    }

    $db->delete_query('settings', "name IN (
        'af_advancedgallery_enabled',
        'af_advancedgallery_items_per_page',
        'af_advancedgallery_upload_max_mb',
        'af_advancedgallery_max_storage_mb',
        'af_advancedgallery_storage_exempt_staff',
        'af_advancedgallery_storage_mount_path',
        'af_advancedgallery_storage_mount_device',
        'af_advancedgallery_allowed_ext',
        'af_advancedgallery_thumb_w',
        'af_advancedgallery_thumb_h',
        'af_advancedgallery_can_upload_groups',
        'af_advancedgallery_can_moderate_groups',
        'af_advancedgallery_autoapprove_groups',
        'af_advancedgallery_max_albums',
        'af_advancedgallery_max_media_per_album',
        'af_advancedgallery_album_visibility_default',
        'af_advancedgallery_remote_enabled',
        'af_advancedgallery_remote_whitelist_domains',
        'af_advancedgallery_remote_allow_oembed',
        'af_advancedgallery_remote_cache_preview',
        'af_advancedgallery_remote_max_url_len',
        'af_gallery_assets_blacklist'
    )");
    $db->delete_query('settinggroups', "name IN ('af_advancedgallery','af_advancedgallery_external')");

    $db->delete_query('templates', "title IN (
        'advancedgallery_page',
        'advancedgallery_index',
        'advancedgallery_tile',
        'advancedgallery_view',
        'advancedgallery_upload',
        'advancedgallery_remote_add',
        'advancedgallery_albums',
        'advancedgallery_album_tile',
        'advancedgallery_album_view',
        'advancedgallery_album_form',
        'advancedgallery_picker_modal'
    )");

    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
    if (function_exists('af_rebuild_and_reload_settings')) {
        af_rebuild_and_reload_settings();
    }

    af_ag_sync_alias(false);

    return true;
}

function af_advancedgallery_activate(): bool
{
    // Install is additive and preserves values; also restores any missing settings.
    return af_advancedgallery_install();
}

function af_advancedgallery_upgrade(): bool
{
    return af_advancedgallery_activate();
}

function af_advancedgallery_deactivate(): bool
{
    af_ag_sync_alias(false);
    return true;
}

/* -------------------- RUNTIME -------------------- */

function af_advancedgallery_init(): void
{
    global $plugins;

    $plugins->add_hook('usercp_start','ag_character_avatar_validate_submission',4);
    $plugins->add_hook('usercp_do_avatar_start','ag_avatar_validate_submission');
    // AF invokes the canonical owner callback before collection/bundling. No second late rewrite.
}

function af_advancedgallery_pre_output(string &$page = ''): void
{
    global $mybb;

    if (!empty($GLOBALS['af_disable_pre_output']) || !ag_is_frontend()) {
        return;
    }

    if (empty($mybb->settings['af_advancedgallery_enabled'])) {
        return;
    }

    // Remove collector/legacy source tags first; this owner decides whether the response has a UI host.
    $page = (string)preg_replace(
        '~<link\b[^>]*href=("|\')[^"\']*?/inc/plugins/advancedfunctionality/addons/advancedgallery/assets/[^"\']+\.css(?:\?[^"\']*)?\1[^>]*>\s*~i',
        '',
        $page
    );
    $page = str_replace(AF_AG_MARK_DONE, '', $page);
    $page = (string)preg_replace(
        '~<script\b[^>]*src=("|\')[^"\']*?/inc/plugins/advancedfunctionality/addons/advancedgallery/assets/[^"\']+\.js(?:\?[^"\']*)?\1[^>]*>\s*</script>\s*~i',
        '',
        $page
    );

    // Нормализация/дедуп должны работать даже если маркер уже есть,
    // потому что "вторая волна" может прилетать отдельно.
    // Поэтому marker-check делаем ПОСЛЕ чистки/дедупа.

    // Где подключаем assets:
    // - на странице галереи
    // - на страницах с редактором (кнопка галереи + модалка)
    $script = defined('THIS_SCRIPT') ? (string)THIS_SCRIPT : '';
    $wantScripts = false;
    $hasPicker = function_exists('af_advancededitor_response_facts')
        ? !empty(af_advancededitor_response_facts($page)['has_supported_editor'])
        : (bool)preg_match('~<textarea\b(?=[^>]*\bname=["\']message["\'])[^>]*>~i', $page);

    if ($script !== 'gallery.php' && $hasPicker && !str_contains($page, 'data-aa-gallery-picker') && !str_contains($page, 'data-atf-avatar-editor')) return;

    $hasPicker = $hasPicker || str_contains($page, 'data-aa-gallery-picker') || str_contains($page, 'data-atf-avatar-editor');
    if ($script === 'gallery.php' && stripos($page, '<html') !== false) {
        $wantScripts = true;
    } elseif ($hasPicker) {
        $wantScripts = true;
    }

    if (!$wantScripts) {
        return;
    }
    if (function_exists('af_frontend_asset_allowed')
        && !af_frontend_asset_allowed(AF_AG_ID, 'pre_output', null, ['has_gallery_picker' => $hasPicker])) return;

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    if ($bburl === '') {
        return;
    }

    $assetsBase = $bburl . '/inc/plugins/advancedfunctionality/addons/' . AF_AG_ID . '/assets';

    // ---------------------------------------------------------------------
    // 1) Сохраняем версию владельца assets: старый runtime не должен кешироваться навсегда
    // ---------------------------------------------------------------------

    // ---------------------------------------------------------------------
    // 2) Дедуп: оставляем только ПЕРВОЕ подключение advancedgallery.css и .js
    //    (после нормализации они становятся одинаковыми, так что это стабильно)
    // ---------------------------------------------------------------------
    $seenCss = 0;
    $page = preg_replace_callback(
        '~<link\b[^>]*href=(["\'])([^"\']*advancedgallery\.css[^"\']*)\1[^>]*\/?>\s*~iu',
        function ($m) use (&$seenCss) {
            $seenCss++;
            return ($seenCss === 1) ? $m[0] : '';
        },
        $page
    );

    $seenJs = 0;
    $page = preg_replace_callback(
        '~<script\b[^>]*src=(["\'])([^"\']*advancedgallery\.js[^"\']*)\1[^>]*>\s*</script>\s*~iu',
        function ($m) use (&$seenJs) {
            $seenJs++;
            return ($seenJs === 1) ? $m[0] : '';
        },
        $page
    );

    // Если маркер уже стоит — после нормализации/дедупа больше ничего не вставляем.
    if (strpos($page, AF_AG_MARK_DONE) !== false) {
        return;
    }

    // Проверяем: есть ли уже линк/скрипт (после дедупа они могут быть, даже без marker)
    $hasCss = (bool)preg_match('~<link\b[^>]*\bhref=(["\'])[^"\']*advancedgallery\.css(?:\?[^"\']*)?\1~iu', $page);
    $hasJs  = (bool)preg_match('~<script\b[^>]*\bsrc=(["\'])[^"\']*advancedgallery\.js(?:\?[^"\']*)?\1~iu', $page);

    // ---------------------------------------------------------------------
    // 3) Единственный комплект с версией исходного файла для обновления кеша
    // ---------------------------------------------------------------------
    if (!$hasCss || !$hasJs) {
        $cssTag = '<link rel="stylesheet" type="text/css" href="'.$assetsBase.'/advancedgallery.css?v='.substr(hash_file('sha256',AF_AG_ASSETS.'advancedgallery.css'),0,16).'" />';
        $jsTag  = '<script src="'.$assetsBase.'/advancedgallery.js?v='.substr(hash_file('sha256',AF_AG_ASSETS.'advancedgallery.js'),0,16).'"></script>';

        // Конфиг нужен и для gallery.php, и для кнопки/модалки в редакторе
        $cfg = [
            'pickerUrl' => $bburl . '/gallery.php?action=picker',
            'dataUrl'   => $bburl . '/gallery.php?action=picker_data',
            'purposes' => array_values(array_filter(array_keys(ag_system_album_purposes()),static fn($key)=>!str_starts_with($key,'provider_'))),
        ];

        $cfgTag = '<script>window.AF_GalleryPickerConfig='
            .json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            .';</script>';

        $inject = '';
        if (!$hasCss) {
            $inject .= $cssTag;
        }
        // cfg можно вставлять всегда вместе с js — но чтобы не дублировать, вставим только если js отсутствовал
        if (!$hasJs) {
            $inject .= $cfgTag . $jsTag;
        }

        $inject .= AF_AG_MARK_DONE;

        if (stripos($page, '</head>') !== false) {
            $page = str_ireplace('</head>', $inject.'</head>', $page);
        } elseif (stripos($page, '</body>') !== false) {
            $page = str_ireplace('</body>', $inject.'</body>', $page);
        } else {
            $page .= $inject;
        }

        // Финальный дедуп сохраняет content revision в URL.

        $seenCss2 = 0;
        $page = preg_replace_callback(
            '~<link\b[^>]*href=(["\'])([^"\']*advancedgallery\.css[^"\']*)\1[^>]*\/?>\s*~iu',
            function ($m) use (&$seenCss2) {
                $seenCss2++;
                return ($seenCss2 === 1) ? $m[0] : '';
            },
            $page
        );

        $seenJs2 = 0;
        $page = preg_replace_callback(
            '~<script\b[^>]*src=(["\'])([^"\']*advancedgallery\.js[^"\']*)\1[^>]*>\s*</script>\s*~iu',
            function ($m) use (&$seenJs2) {
                $seenJs2++;
                return ($seenJs2 === 1) ? $m[0] : '';
            },
            $page
        );
    }
}

/* -------------------- ALIAS -------------------- */

function af_ag_sync_alias(bool $install): void
{
    $src = AF_AG_ASSETS . 'gallery.php';
    $dst = MYBB_ROOT . 'gallery.php';

    if (is_link($dst) || ($install && !is_file($src))) {
        return;
    }

    if ($install) {
        if (is_file($dst)) {
            $existing = @file_get_contents($dst);
            if ($existing === false || strpos($existing, AF_AG_ALIAS_SIGNATURE) === false) {
                return;
            }
        }
        @copy($src, $dst);
        return;
    }

    if (is_file($dst)) {
        $existing = @file_get_contents($dst);
        if ($existing !== false && strpos($existing, AF_AG_ALIAS_SIGNATURE) !== false) {
            @unlink($dst);
        }
    }
}

/* -------------------- TEMPLATE IMPORT -------------------- */

function af_ag_templates_install_or_update(): void
{
    global $db;

    if (!is_file(AF_AG_TPL_FILE)) {
        return;
    }

    $raw = @file_get_contents(AF_AG_TPL_FILE);
    if ($raw === false || $raw === '') {
        return;
    }

    $parts = preg_split('~<!--\s*TEMPLATE:\s*([a-zA-Z0-9_\-]+)\s*-->~', $raw, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts) || count($parts) < 3) {
        return;
    }

    $seeds = [];

    for ($i = 1; $i < count($parts); $i += 2) {
        $name = trim((string)$parts[$i]);
        $tpl  = (string)$parts[$i + 1];

        if ($name === '' || $tpl === '') {
            continue;
        }

        $title = $db->escape_string($name);
        $existing = $db->simple_select('templates', 'tid', "title='{$title}' AND sid='-1'", ['limit' => 1]);
        $tid = (int)$db->fetch_field($existing, 'tid');

        $row = [
            'title'    => $title,
            'template' => $db->escape_string($tpl),
            'sid'      => -1,
            'version'  => '1839',
            'dateline' => TIME_NOW,
        ];

        if ($tid) {
            $db->update_query('templates', $row, "tid='{$tid}'");
        } else {
            $db->insert_query('templates', $row);
        }

        $seeds[$name] = $tpl;
    }

    af_ag_resync_per_set_templates($seeds);
}

/**
 * Checksum-guarded resync of per-set gallery template copies (sid>0).
 * A copy is refreshed only when its exact bytes match a known historical seed
 * checksum; customized copies are never overwritten and are reported instead.
 */
function af_ag_resync_per_set_templates(array $seeds): array
{
    global $db;

    $known = af_ag_known_template_checksums();
    $conflicts = [];
    $now = defined('TIME_NOW') ? TIME_NOW : time();

    foreach ($seeds as $name => $content) {
        $seedChecksum = hash('sha256', (string)$content);
        $title = $db->escape_string((string)$name);
        $query = $db->simple_select('templates', 'tid,sid,template', "title='{$title}' AND sid>0");
        while ($row = $db->fetch_array($query)) {
            $checksum = hash('sha256', (string)$row['template']);
            if (hash_equals($seedChecksum, $checksum)) {
                continue;
            }
            if (in_array($checksum, $known[$name] ?? [], true)) {
                $db->update_query('templates', [
                    'template' => $db->escape_string((string)$content),
                    'dateline' => $now,
                ], "tid='" . (int)$row['tid'] . "'");
                continue;
            }
            $conflicts[] = [
                'template' => (string)$name,
                'sid' => (int)$row['sid'],
                'checksum' => $checksum,
            ];
        }
    }

    if ($conflicts !== []) {
        error_log('[advancedgallery] per-set template resync left customized copies untouched: ' . json_encode($conflicts));
    }

    return $conflicts;
}

/** Known historical gallery seed checksums (sha256), raw and trimmed variants. */
function af_ag_known_template_checksums(): array
{
    return [
        'advancedgallery_page' => [
            'b8f6db071fba7b5daad23539660350167f6db42e9a441b92c03d6ec957d1a15f',
            '984d9323c746ade44ac1f16b01e72e60baa3cb536ba21fe1cb76dc6d2f668a7b',
            'ef55faf063391302069700a3b541e5ddb6889db9235f610a03d0332ab55b240e',
            '884d49b00a76ba7c6a7dd9a39e5a228c430f8bc238c205591b5668b4db49abb6',
        ],
        'advancedgallery_index' => [
            '22d88bc91233f6de03097d7232af0fe5546047280125d56f770bae4be7087dd0',
            'ae9663e2c005f97cf34f11f4635206026b23abecff5261a1d7182ff54da97297',
            '71082c56d2caa557eb56d5195ceb2b3252c4751a71c2316b73b9e392a0c32fc0',
            '4a335750016f941a4d4e855d06b41bd543fa01d8264662b94a3fcaf4dda7a3aa',
            'cf91af2af609bd35f06ff8c6117623c30ea56d2ff6ad6e803d658188cfb9ff75',
            'ad031bd50c78e2ebe614910609a31ef82c28797dc707f56df6d5705b538f1c4e',
            '71e5be8a59b4c66b8f48fa7c527f42bcd1a44e6a5fc0c37a3c5f93b95cecc1a5',
            '04e8644ee95dec8f1b6e2cbe12d70cebd286ff77b7028bad0f4d9ea0ac3f8834',
            '11080e1b7baa2881145451ea0f64baebfcf6fd63f33614841537ea5f428d3bbc',
            '794001bc5b396a6462c91fbcfb996ab43e683739d9ce0320337f08653a4e0208',
        ],
        'advancedgallery_tile' => [
            'ca2d5b31d3dd52e6a398aecdd774a8896aea48a805ef15130e4e2d5fe515fd8b',
            'd7279c402a11cf6f6e91ac34f39288e1e8b03c3a2bc422893bcb24c3bdd1d2d7',
            'a21396dfe8208fdc28c0a1fab60481a34152ec3a068ca2df53cd9b6591234c28',
            'b95afe750bda1886cadcada8c86ce7249aa334b55f60b1bf95a71fe6bb972f26',
            'adae89e42632e367330074261cf79800e0b38f86e7544144844385417203d5c3',
            '286fc9f6fe8819b2787bf0ac2aa56c588f82444094cfca3a9cd40da5638f5b46',
        ],
        'advancedgallery_view' => [
            'c5d05babff6faafc1203d8e6ea592c11122b2b982bf4148b7aabb2688330b675',
            '72e419f88fc99f9633eb05cf89e5b9d2dfde4df88c141226447dc70f147d3175',
            '805c7d6eda3e4f7fcbfbd8de9a09df58e55efd20d4c2e449a5470e7adf0f20e3',
            'b49054569623e6f3ee583feaa76f4739d736e0d345a50f7f45b6b67ce057d885',
            '8aeeb68c404ef7258dba67a7291310b2edbea850f724107670cce6d619ae4485',
            '79a9008a22bc8ba5534e8e3b7ae27b1b121dea08e163e949094e479579bdb446',
            '69a577b726d6ddfb0a9d5e714019ee149fa038f01c1d4f82f4fa8df4b997d4c2',
            'd9b1546e4eebbd51322b6641b3e78f574e2c6e045049bf9305b8e951bb9406f9',
            'e91745df22e9c41ffd580f438042cecfae397fbfe0d0f5cb2b9546ac409fa935',
            '2ff427577da1263735dc3feff73db0b14f4474fffd6c6527da6f726899444fd8',
        ],
        'advancedgallery_remote_add' => [
            'e353438d80817a4f070e5ee347dd5b4bf4e36984bd27a9e64146250ef9111e8f',
            'af6de79c69214cfdd867c38430a880b04888b9a02557e71ed32e70e383ac86d8',
            '44ae2e72126b49255bcd499b7f7ddd9ca47f589cd4d736344026ce93f2b08449',
            '8d5f46203106df099b4d0b6ced95b69a06cc2951999aa332216ee803b1633d35',
        ],
        'advancedgallery_picker_modal' => [
            '21f77909e1fbd592091d4eb73b419bdd4cfdbd9d90a2ebccdc78eeb7edc00e78',
            '2d90e8c63fdb115e0f137464053f4a99e5089e2323a8789a3c86d15415102c3c',
            '035c5c2354577b6ad1fcd1a0225fba6569cc2a8b0c1ac25cadae3fe6d6ad4a8a',
            '4a40c96195fa0443246ad52d7475cfcdb5232fc045991620abe9d8e39f940f96',
            'fc9ff27004f47f531ffe73f2a98c66ce4686343e890b6cbf838df735df05fc4f',
            '0395ac2cd98624b40880f36dff0df005f6be64cfc0a065f2b35538a4b37db357',
            'c26cf5d49ea0d16ac4d72505e6b9016c50b1cf6851334491372fe59acf616bcb',
            '6e8316192d1f75abda7063c44d57e5108d4599b1dba3da2b3a405fb23f92fa11',
            'd5e62ba7c52a802ef1db5f9eb1151311dc1130d5034090a95d7fac303ed9f4ad',
            '27568b378837e3e1990905f7f4f21a8b0de557c3041dfe3946d42fb7d5a153be',
            '569442b9a41abdb1813f2cf21e630bfcaf1c362d4fb2b10d15874024ca34ac23',
            '305eb9941011871ff294df47261cb1c5b3e3ca717c0d9140d911af1df30375bf',
        ],
        'advancedgallery_upload' => [
            '50466f2a2ef01079084aedff59c803fa1137b029747ef67af8c1a1cc7f3da693',
            '19bebc8990d32384e8c0943b6b95372eed7ba14af5b7d9d3079333ed7ef4cc37',
            'deb3df85433bde3230aff2462e36038bc58a24e084853f7cda34fc82cdc4f4a6',
            '8b9f9d67c424418dbba336bb9f819074710fe2530677808f0196fb340e4138e3',
            '8ab4f17b16c3d8a9da176bd5afbab2e1173286357ecdb9fb165018e8ef7a9374',
            '9f7cb3d8b4c47edc37da303e821a2d5f211b538d5b11952ca6dd03853ffab2c6',
            '6af18c61f45871289b693aa68418922235db47430b2c144d752aa62181d7deff',
            'af32e2cd8ca7f84fb61b9c2e0093d7e235b4758d729d24e867cc1dd0e8d8f5d5',
            '0e31964f588114be71862045a65618b50bb5945685da8febfa1378c8ca6e00d9',
        ],
        'advancedgallery_albums' => [
            'f104b8a00d937d681e034954a5e200ab2f0a4fc4501da552269e25cb4efedef9',
            '746b7b30696cf6ecae805a75fc501e039de74783f22ee72a20d172409122a7c9',
        ],
        'advancedgallery_album_tile' => [
            '1c0c22d05ff454e8c3ddcc57cfdc12a853c61c855b5de8c58b79bceebbe469e1',
            '7a744b38c1a4807011fda4269b6ac7c0a8e769608d52fb9dfd250be5d24bd6b3',
            'a90230c001f6cc1e60968ae001349924ec64d8fc168968839444cf6b05c7a5de',
            '043a5f3daea2de290ee0c95b594fde7f374009c0c36c7299f6f8ca77f648a518',
            '8fcc650fbb73d9979dd9b6ee62820c1a80e5784661d8d47e195bf11f6bd5a902',
            '6c67b1358a4476f068ae9b5d61dace679e8df1579a0196420b9f60f415b6fc7b',
        ],
        'advancedgallery_album_view' => [
            '4980df170a395b58026039f0439c9f2851064f665763372ec6076ace6a5ff38c',
            'd37d9302fc6b0612f9543087bb3e79e3a22993c1c7ce0005dafce2c78f32f401',
            '8383cd3eb68cb022e89146cbfd08105bf98f102d1864d137b1928b47456d5c21',
            'e5e49f7825a427b102ab0acb1ecd5bd6c00da0be886e80f01f008c9d999fc55e',
        ],
        'advancedgallery_album_form' => [
            'ff33d5f10cfbbd863a50a99bda6eacd15ca04c0d766f6b8f5a2d6fb12c45760d',
            '027b0d02710f07241e69a5b5872cbc3d6e026d95916deba39e5cb6bd2f4145db',
        ],
    ];
}

/* -------------------- RENDER / ROUTES -------------------- */
function af_advancedgallery_render_gallery(): void
{
    global $mybb, $db, $templates, $theme, $header, $headerinclude, $footer, $lang, $page;

    af_advancedgallery_load_lang(false);

    if (empty($mybb->settings['af_advancedgallery_enabled'])) {
        error_no_permission();
    }

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    $assetsBase = $bburl . '/inc/plugins/advancedfunctionality/addons/' . AF_AG_ID . '/assets';

    //$headerinclude .= "\n" . '<link rel="stylesheet" type="text/css" href="'.$assetsBase.'/advancedgallery.css" />';
    //$headerinclude .= "\n" . '<script src="'.$assetsBase.'/advancedgallery.js"></script>';


    $action = $mybb->get_input('action');
    $ag_page_title = $lang->af_advancedgallery_name ?? 'Галерея';

    switch ($action) {
        case 'albumsalbums':
            $ag_content = ag_render_albums();
            break;

        case 'albums':
            $ag_content = ag_render_albums();
            break;

        case 'album':
            $ag_content = ag_render_album_view();
            break;

        case 'album_create':
            $ag_content = ag_render_album_form('create', null);
            break;

        case 'album_create_do':
            ag_handle_album_create_do();
            return;

        case 'album_edit':
            $ag_content = ag_render_album_form('edit', null);
            break;

        case 'album_edit_do':
            ag_handle_album_edit_do();
            return;

        case 'album_delete':
            ag_handle_album_delete();
            return;

        case 'album_add_media':
            ag_handle_album_add_media();
            return;

        case 'album_remove_media':
            ag_handle_album_remove_media();
            return;

        case 'album_sort_do':
            ag_handle_album_sort_do();
            return;

        case 'view':
            $ag_content = ag_render_view();
            break;

        case 'upload':
            $ag_content = ag_render_upload();
            break;

        case 'upload_do':
            ag_handle_upload();
            return;

        case 'remote_add':
            $ag_content = ag_render_remote_add();
            break;

        case 'remote_add_do':
            ag_handle_remote_add_do();
            return;

        case 'picker':
            ag_render_picker_modal();
            return;

        case 'avatar_original':
            ag_handle_avatar_original();
            return;

        case 'picker_select':
            ag_handle_picker_select();
            return;

        case 'storage_usage':
            header('Cache-Control: private, no-store');
            if ((int)$mybb->user['uid'] <= 0) error_no_permission();
            ag_json_response(['ok'=>true, 'storage'=>ag_storage_usage((int)$mybb->user['uid'])]);
            return;

        case 'picker_data':
            ag_handle_picker_data();
            return;

        case 'delete':
            ag_handle_delete();
            return;

        case 'approve':
            ag_handle_approve();
            return;

        // NEW: массовые действия
        case 'bulk_do':
            ag_handle_bulk_do();
            return;

        case 'mine':
            $ag_content = ag_render_index(true);
            break;

        default:
            $ag_content = ag_render_home_albums();
            break;
    }

    $ag_content = ag_storage_widget().$ag_content;
    eval('$page = "' . $templates->get('advancedgallery_page') . '";');
    output_page($page);
}

/* -------------------- ROUTE HELPERS -------------------- */
function ag_render_index(bool $mine): string
{
    global $db, $mybb, $templates, $lang;

    $perPage = (int)($mybb->settings['af_advancedgallery_items_per_page'] ?? 24);
    if ($perPage < 1) {
        $perPage = 24;
    }

    $pageNum = max(1, $mybb->get_input('page', MyBB::INPUT_INT));
    $offset = ($pageNum - 1) * $perPage;

    $where = "status='approved'";
    if ($mine) {
        $uid = (int)$mybb->user['uid'];
        $where = "uid_owner='{$uid}'";
    }

    if (!$mine && !ag_can_moderate() && ag_system_album_schema_available()) {
        $viewer = (int)($mybb->user['uid'] ?? 0);
        $where .= " AND (uid_owner='{$viewer}' OR id NOT IN (SELECT am.media_id FROM ".TABLE_PREFIX."af_gallery_album_media am INNER JOIN ".TABLE_PREFIX."af_gallery_albums a ON a.id=am.album_id WHERE a.system_key IS NOT NULL))";
    }

    $where .= ag_source_filter_sql();
    $ag_source_filter = ag_source_filter();
    $total = (int)$db->fetch_field($db->simple_select('af_gallery_media', 'COUNT(*) AS cnt', $where), 'cnt');
    $query = $db->simple_select('af_gallery_media', '*', $where, [
        'order_by' => 'created_at',
        'order_dir' => 'DESC',
        'limit' => $perPage,
        'limit_start' => $offset,
    ]);

    $tiles = '';
    while ($media = $db->fetch_array($query)) {
        $tiles .= ag_render_tile($media);
    }

    if ($tiles === '') {
        $tiles = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_empty ?? 'Нет изображений.').'</div>';
    }

    $baseUrl = 'gallery.php' . ($mine ? '?action=mine' : '');
    $source = (string)$mybb->get_input('source');
    if (isset(ag_source_labels()[$source])) $baseUrl .= (strpos($baseUrl,'?')===false?'?':'&').'source='.rawurlencode($source);
    $pagination = multipage($total, $perPage, $pageNum, $baseUrl);

    // toolbar links
    $ag_upload_url = 'gallery.php?action=upload';
    $ag_mine_url = 'gallery.php?action=mine';
    $ag_albums_url = 'gallery.php?action=albums';
    $ag_albums_label = htmlspecialchars_uni($lang->af_advancedgallery_my_albums ?? 'Мои альбомы');

    // ВАЖНО: отдельную кнопку "Добавить по ссылке" убираем.
    // Вся логика remote теперь живёт в "Загрузить" (вкладка remote).
    $ag_remote_button = '';

    $ag_tiles = $tiles;
    $ag_pagination = $pagination;

    eval('$output = "' . $templates->get('advancedgallery_index') . '";');
    return $output;
}

function ag_render_home_albums(): string
{
    $ag_source_filter = '';
    global $db, $mybb, $templates, $lang, $ag_page_title;

    $ag_page_title = $lang->af_advancedgallery_name ?? 'Галерея';

    $uidViewer = (int)($mybb->user['uid'] ?? 0);
    $isMod = ag_can_moderate();

    // Общие/системные (uid_owner=0) больше не используем
    $base = "a.uid_owner<>0";

    if ($isMod) {
        $where = $base;
    } else {
        $whereParts = [];

        // свои альбомы видны всегда
        if ($uidViewer > 0) {
            $whereParts[] = "a.uid_owner='{$uidViewer}'";
        }

        // публичные
        $whereParts[] = "a.visibility='public'";

        // для зарегистрированных
        if ($uidViewer > 0) {
            $whereParts[] = "a.visibility='registered'";
        }

        $where = $base . " AND (" . implode(' OR ', array_unique($whereParts)) . ")";
    }

    // Resolve owners in the list query, including deleted users via LEFT JOIN.
    $query = $db->write_query('SELECT a.*, u.uid AS owner_uid, u.username AS owner_username'
        .' FROM '.TABLE_PREFIX.'af_gallery_albums a'
        .' LEFT JOIN '.TABLE_PREFIX.'users u ON u.uid=a.uid_owner'
        .' WHERE '.$where.' ORDER BY a.updated_at DESC');

    $tiles = '';
    while ($album = $db->fetch_array($query)) {
        if (!$isMod && (string)$album['visibility'] === 'groups') {
            if (!ag_can_view_album($album)) {
                continue;
            }
        }
        if (!$isMod && !ag_can_view_album($album)) {
            continue;
        }

        $tiles .= ag_render_album_tile($album);
    }

    if ($tiles === '') {
        $tiles = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Альбомов пока нет.').'</div>';
    }

    // toolbar links
    $ag_upload_url = 'gallery.php?action=upload';
    $ag_mine_url = 'gallery.php?action=mine';
    $ag_albums_url = 'gallery.php?action=albums';
    $ag_albums_label = htmlspecialchars_uni($lang->af_advancedgallery_my_albums ?? 'Мои альбомы');

    // remote кнопки отдельно нет
    $ag_remote_button = '';

    $ag_tiles = $tiles;
    $ag_pagination = '';

    eval('$output = "' . $templates->get('advancedgallery_index') . '";');
    return $output;
}

function ag_render_albums(): string
{
    global $db, $mybb, $templates, $lang, $ag_page_title;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    $ag_page_title = $lang->af_advancedgallery_my_albums ?? 'Мои альбомы';

    $uid = (int)$mybb->user['uid'];
    $query = $db->write_query('SELECT a.*, u.uid AS owner_uid, u.username AS owner_username'
        .' FROM '.TABLE_PREFIX.'af_gallery_albums a'
        .' LEFT JOIN '.TABLE_PREFIX.'users u ON u.uid=a.uid_owner'
        ." WHERE a.uid_owner='{$uid}' ORDER BY a.created_at DESC");

    $tiles = '';
    while ($album = $db->fetch_array($query)) {
        $tiles .= ag_render_album_tile($album);
    }

    if ($tiles === '') {
        $tiles = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Альбомов пока нет.').'</div>';
    }

    $ag_create_album_url = 'gallery.php?action=album_create';
    $ag_tiles = $tiles;

    eval('$output = "' . $templates->get('advancedgallery_albums') . '";');
    return $output;
}

function ag_render_album_tile(array $album): string
{
    global $templates, $lang;

    $coverUrl = ag_album_cover_url($album);
    $title = htmlspecialchars_uni(ag_album_ui_title($album));
    $mediaCount = ag_album_media_count((int)$album['id']);

    $ag_album_url = 'gallery.php?action=album&id='.(int)$album['id'];
    $ag_album_cover_url = $coverUrl;
    $ag_album_title = $title;
    $ag_album_count = (int)$mediaCount;
    $ag_album_author_label = htmlspecialchars_uni($lang->af_advancedgallery_album_author ?? 'Автор');
    $ownerName = htmlspecialchars_uni((string)($album['owner_username'] ?? ''));
    $ownerUid = (int)($album['owner_uid'] ?? 0);
    $ag_album_owner = $ownerUid > 0 && $ownerName !== ''
        ? build_profile_link($ownerName, $ownerUid)
        : htmlspecialchars_uni($lang->af_advancedgallery_album_deleted_owner ?? 'Удалённый пользователь');

    eval('$output = "' . $templates->get('advancedgallery_album_tile') . '";');
    return $output;
}

function ag_render_album_view(): string
{
    global $db, $mybb, $templates, $lang, $ag_page_title;

    $albumId = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($albumId <= 0) {
        error('Invalid album ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album) {
        error('Album not found.');
    }

    if (!ag_can_view_album($album)) {
        error_no_permission();
    }

    $isOwner = (int)$album['uid_owner'] === (int)$mybb->user['uid'];
    $canManage = ag_can_manage_album($album);

    $uiTitle = ag_album_ui_title($album);
    $ag_page_title = ($lang->af_advancedgallery_albums ?? 'Альбомы') . ' - ' . htmlspecialchars_uni($uiTitle);

    $sortInput = $mybb->get_input('sort');
    $validSorts = ['manual', 'date_desc', 'date_asc'];
    $sortMode = in_array($sortInput, $validSorts, true) ? $sortInput : (string)$album['sort_mode'];
    if (!in_array($sortMode, $validSorts, true)) {
        $sortMode = 'date_desc';
    }

    $mediaWhere = "am.album_id='{$albumId}'";
    if (!$isOwner && !ag_can_moderate()) {
        $mediaWhere .= " AND m.status='approved'";
    }

    $mediaWhere .= ag_source_filter_sql('m');
    $ag_source_filter = ag_source_filter();
    $orderBy = "m.created_at DESC";
    if ($sortMode === 'date_asc') {
        $orderBy = "m.created_at ASC";
    } elseif ($sortMode === 'manual') {
        $orderBy = "am.sort_order ASC, am.created_at ASC";
    }

    $prefix = TABLE_PREFIX;
    $sql = "SELECT m.* FROM {$prefix}af_gallery_album_media am"
        ." INNER JOIN {$prefix}af_gallery_media m ON m.id=am.media_id"
        ." WHERE {$mediaWhere} ORDER BY {$orderBy}";
    $query = $db->write_query($sql);

    // BULK UI: показываем на альбоме, если владелец или модератор
    $bulkMode = ($canManage || ag_can_moderate());

    $tiles = '';
    while ($media = $db->fetch_array($query)) {
        $tiles .= ag_render_tile($media, $albumId, $bulkMode);
    }

    if ($tiles === '') {
        $tiles = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Альбом пуст.').'</div>';
    }

    $breadcrumbs = [
        '<a href="gallery.php">'.htmlspecialchars_uni($lang->af_advancedgallery_name ?? 'Галерея').'</a>',
        '<a href="gallery.php?action=albums">'.htmlspecialchars_uni($lang->af_advancedgallery_albums ?? 'Альбомы').'</a>',
        htmlspecialchars_uni($uiTitle),
    ];
    $ag_breadcrumbs = implode('<span class="ag-breadcrumbs__sep" aria-hidden="true">›</span>', $breadcrumbs);

    $ag_album_title = htmlspecialchars_uni($uiTitle);
    $ag_album_desc = nl2br(htmlspecialchars_uni((string)$album['description']));

    // bulk toolbar + form wrapper
    if ($bulkMode) {
        $albumsOptions = '';
        if ($isOwner) {
            // 0 => default (UX), но move-handler конвертит 0 в дефолт
            $albumsOptions .= '<option value="0">'.htmlspecialchars_uni($lang->af_advancedgallery_album_default ?? 'По умолчанию').'</option>';

            $qA = $db->simple_select('af_gallery_albums', 'id,title', "uid_owner='".(int)$mybb->user['uid']."'", [
                'order_by' => 'created_at',
                'order_dir' => 'DESC',
            ]);
            while ($a = $db->fetch_array($qA)) {
                $albumsOptions .= '<option value="'.(int)$a['id'].'">'.htmlspecialchars_uni((string)$a['title']).'</option>';
            }
        }

        // ВАЖНО: bulkBar — БЕЗ <form>. Форму делает $ag_album_tiles ниже.
        $bulkBar =
            '<div class="ag-bulk-bar">'
            .'<select name="bulk_action" class="ag-bulk-action">'
                .'<option value="move">'.htmlspecialchars_uni($lang->af_advancedgallery_bulk_move ?? 'Перенести').'</option>'
                .'<option value="delete">'.htmlspecialchars_uni($lang->af_advancedgallery_bulk_delete ?? 'Удалить').'</option>'
                .(ag_can_moderate() ? '<option value="approve">'.htmlspecialchars_uni($lang->af_advancedgallery_bulk_approve ?? 'Одобрить').'</option>' : '')
            .'</select>';

        if ($isOwner) {
            $bulkBar .=
                '<select name="target_album_id" class="ag-bulk-target">'
                .$albumsOptions
                .'</select>';
        }

        $bulkBar .=
            '<button type="submit" class="button">'.htmlspecialchars_uni($lang->af_advancedgallery_bulk_apply ?? 'Применить').'</button>'
            .'</div>';

        // ВОТ ТУТ — то самое место: ОДНА форма оборачивает и панель, и сетку.
        $ag_album_tiles =
            '<form action="gallery.php?action=bulk_do" method="post">'
            .'<input type="hidden" name="my_post_key" value="'.$mybb->post_code.'" />'
            .'<input type="hidden" name="from_album_id" value="'.$albumId.'" />'
            .$bulkBar
            .'<div class="ag-grid">'.$tiles.'</div>'
            .'</form>';
    } else {
        $ag_album_tiles = '<div class="ag-grid">'.$tiles.'</div>';
    }

    $ag_album_actions = '';
    if ($canManage) {
        $ag_album_actions .= '<a class="button" href="gallery.php?action=upload&album_id='.$albumId.'">'
            .htmlspecialchars_uni($lang->af_advancedgallery_upload ?? 'Загрузить')
            .'</a>';

        $ag_album_actions .= '<a class="button" href="gallery.php?action=album_edit&id='.$albumId.'">'
            .htmlspecialchars_uni($lang->af_advancedgallery_edit_album ?? 'Edit album')
            .'</a>';

        $ag_album_actions .= '<form action="gallery.php?action=album_delete&id='.$albumId.'" method="post" class="ag-inline-form">'
            .'<input type="hidden" name="my_post_key" value="'.$mybb->post_code.'" />'
            .'<button type="submit" class="button">'.htmlspecialchars_uni($lang->af_advancedgallery_delete_album ?? 'Delete album').'</button>'
            .'</form>';
    }

    $ag_album_sort_select = ag_render_album_sort_filter($albumId, $sortMode);

    eval('$output = "' . $templates->get('advancedgallery_album_view') . '";');
    return $output;
}

function ag_render_album_sort_select(string $current): string
{
    global $lang;

    $labels = [
        'manual' => $lang->af_advancedgallery_album_sort_manual ?? 'Manual',
        'date_desc' => $lang->af_advancedgallery_album_sort_date_desc ?? 'Newest first',
        'date_asc' => $lang->af_advancedgallery_album_sort_date_asc ?? 'Oldest first',
    ];
    $options = '';
    foreach ($labels as $value => $label) {
        $selected = $current === $value ? ' selected="selected"' : '';
        $options .= '<option value="'.$value.'"'.$selected.'>'.htmlspecialchars_uni($label).'</option>';
    }

    return $options;
}

function ag_render_album_sort_filter(int $albumId, string $current): string
{
    global $lang, $mybb;

    $options = ag_render_album_sort_select($current);
    $label = htmlspecialchars_uni($lang->af_advancedgallery_album_sort_mode ?? 'Sort mode');

    return '<form action="gallery.php" method="get" class="ag-album-sort-form">'
        .'<input type="hidden" name="action" value="album" />'
        .'<input type="hidden" name="id" value="'.(int)$albumId.'" />'
        .'<input type="hidden" name="source" value="'.htmlspecialchars_uni((string)$mybb->get_input('source')).'" />'
        .'<label for="ag_album_sort">'.$label.'</label>'
        .'<select name="sort" id="ag_album_sort" onchange="this.form.submit()">'
        .$options
        .'</select>'
        .'</form>';
}

function ag_render_album_form(string $mode, ?array $album): string
{
    global $mybb, $templates, $lang, $ag_page_title;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    if ($mode === 'edit') {
        $albumId = $mybb->get_input('id', MyBB::INPUT_INT);
        if ($albumId <= 0) {
            error('Invalid album ID.');
        }
        $album = ag_get_album($albumId);
        if (!$album) {
            error('Album not found.');
        }
        if (!ag_can_manage_album($album)) {
            error_no_permission();
        }
    }

    $isEdit = $mode === 'edit' && $album;
    $ag_page_title = $isEdit
        ? ($lang->af_advancedgallery_edit_album ?? 'Редактировать альбом')
        : ($lang->af_advancedgallery_create_album ?? 'Создать альбом');

    $visibilityDefault = (string)af_ag_get_setting('album_visibility_default', 'public');
    $visibility = $isEdit ? (string)$album['visibility'] : $visibilityDefault;
    if (!in_array($visibility, ['public', 'registered', 'groups', 'private'], true)) {
        $visibility = 'public';
    }

    $ag_form_action = $isEdit
        ? 'gallery.php?action=album_edit_do&id='.(int)$album['id']
        : 'gallery.php?action=album_create_do';
    $ag_form_title = htmlspecialchars_uni($isEdit ? (string)$album['title'] : '');
    $ag_form_desc = htmlspecialchars_uni($isEdit ? (string)$album['description'] : '');
    $ag_form_visibility = ag_is_system_album((array)$album)
        ? '<option value="private" selected>Private</option>'
        : ag_render_album_visibility_select($visibility);
    $ag_form_allowed_groups = htmlspecialchars_uni($isEdit ? (string)$album['allowed_groups'] : '');
    $ag_form_sort_mode = ag_render_album_sort_select($isEdit ? (string)$album['sort_mode'] : 'date_desc');
    $ag_form_cover_media_id = (int)($isEdit ? $album['cover_media_id'] : 0);
    $ag_form_submit_label = $isEdit
        ? ($lang->af_advancedgallery_edit_album ?? 'Редактировать альбом')
        : ($lang->af_advancedgallery_create_album ?? 'Создать альбом');
    $ag_form_my_post_key = $mybb->post_code;

    eval('$output = "' . $templates->get('advancedgallery_album_form') . '";');
    return $output;
}

function ag_render_album_visibility_select(string $current): string
{
    global $lang;

    $labels = [
        'public' => $lang->af_advancedgallery_album_visibility_public ?? 'Public',
        'registered' => $lang->af_advancedgallery_album_visibility_registered ?? 'Registered',
        'groups' => $lang->af_advancedgallery_album_visibility_groups ?? 'Groups',
        'private' => $lang->af_advancedgallery_album_visibility_private ?? 'Private',
    ];
    $options = '';
    foreach ($labels as $value => $label) {
        $selected = $current === $value ? ' selected="selected"' : '';
        $options .= '<option value="'.$value.'"'.$selected.'>'.htmlspecialchars_uni($label).'</option>';
    }
    return $options;
}

function ag_handle_album_create_do(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $uid = (int)$mybb->user['uid'];
    ag_enforce_album_limits($uid);

    $title = trim((string)$mybb->get_input('title'));
    $description = trim((string)$mybb->get_input('description'));
    $visibility = (string)$mybb->get_input('visibility');
    $allowedGroups = (string)$mybb->get_input('allowed_groups');
    $sortMode = (string)$mybb->get_input('sort_mode');
    $coverMediaId = $mybb->get_input('cover_media_id', MyBB::INPUT_INT);

    if (!in_array($visibility, ['public', 'registered', 'groups', 'private'], true)) {
        $visibility = 'public';
    }
    if (!in_array($sortMode, ['manual', 'date_desc', 'date_asc'], true)) {
        $sortMode = 'date_desc';
    }

    $insert = [
        'uid_owner' => $uid,
        'visibility' => $db->escape_string($visibility),
        'allowed_groups' => $db->escape_string($visibility === 'groups' ? $allowedGroups : ''),
        'title' => $db->escape_string($title),
        'description' => $db->escape_string($description),
        'cover_media_id' => (int)$coverMediaId,
        'sort_mode' => $db->escape_string($sortMode),
        'created_at' => TIME_NOW,
        'updated_at' => TIME_NOW,
    ];

    $db->insert_query('af_gallery_albums', $insert);
    $albumId = (int)$db->insert_id();

    redirect('gallery.php?action=album&id='.$albumId, $lang->af_advancedgallery_album_saved ?? 'Album saved.');
}

function ag_handle_album_edit_do(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    $albumId = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($albumId <= 0) {
        error('Invalid album ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album) {
        error('Album not found.');
    }
    if (!ag_can_manage_album($album)) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $title = trim((string)$mybb->get_input('title'));
    $description = trim((string)$mybb->get_input('description'));
    $visibility = (string)$mybb->get_input('visibility');
    $allowedGroups = (string)$mybb->get_input('allowed_groups');
    $sortMode = (string)$mybb->get_input('sort_mode');
    $coverMediaId = $mybb->get_input('cover_media_id', MyBB::INPUT_INT);

    if (!in_array($visibility, ['public', 'registered', 'groups', 'private'], true)) {
        $visibility = 'public';
    }
    if (!in_array($sortMode, ['manual', 'date_desc', 'date_asc'], true)) {
        $sortMode = 'date_desc';
    }

    if (ag_is_system_album($album)) {
        $visibility = 'private';
        $allowedGroups = '';
    }

    $db->update_query('af_gallery_albums', [
        'visibility' => $db->escape_string($visibility),
        'allowed_groups' => $db->escape_string($visibility === 'groups' ? $allowedGroups : ''),
        'title' => $db->escape_string($title),
        'description' => $db->escape_string($description),
        'cover_media_id' => (int)$coverMediaId,
        'sort_mode' => $db->escape_string($sortMode),
        'updated_at' => TIME_NOW,
    ], "id='{$albumId}'");

    redirect('gallery.php?action=album&id='.$albumId, $lang->af_advancedgallery_album_saved ?? 'Album saved.');
}

function ag_handle_album_delete(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    $albumId = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($albumId <= 0) {
        error('Invalid album ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album) {
        error('Album not found.');
    }
    if (!ag_can_manage_album($album)) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    if (ag_is_system_album($album)) error('System albums cannot be deleted.');

    $db->delete_query('af_gallery_album_media', "album_id='{$albumId}'");
    $db->delete_query('af_gallery_albums', "id='{$albumId}'");

    redirect('gallery.php?action=albums', $lang->af_advancedgallery_album_deleted ?? 'Album deleted.');
}

function ag_handle_album_add_media(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $albumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    $mediaId = $mybb->get_input('media_id', MyBB::INPUT_INT);
    if ($albumId <= 0 || $mediaId <= 0) {
        error('Invalid album or media ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album || !ag_can_manage_album($album)) {
        error_no_permission();
    }

    $media = $db->fetch_array($db->simple_select('af_gallery_media', '*', "id='{$mediaId}'", ['limit' => 1]));
    if (!$media) {
        error('Media not found.');
    }
    if (!ag_can_moderate() && (int)$media['uid_owner'] !== (int)$mybb->user['uid']) {
        error_no_permission();
    }

    if (!ag_provider_album_accepts($album,$media)) error('В этот служебный альбом можно помещать только свои изображения соответствующего хостинга.');
    ag_enforce_media_limits($albumId);

    // MOVE semantics: медиа может быть только в одном альбоме владельца
    $uid = (int)$mybb->user['uid'];

    // найдём все альбомы владельца, где это медиа сейчас лежит
    $oldAlbumIds = [];
    $qOld = $db->simple_select('af_gallery_album_media', 'album_id', "media_id='{$mediaId}'");
    while ($r = $db->fetch_array($qOld)) {
        $oldAlbumIds[] = (int)$r['album_id'];
    }
    $oldAlbumIds = array_values(array_unique(array_filter($oldAlbumIds)));

    // удаляем связи, но только в альбомах пользователя (безопасно)
    $userAlbumIds = [];
    $qA = $db->simple_select('af_gallery_albums', 'id', "uid_owner='{$uid}'");
    while ($a = $db->fetch_array($qA)) {
        $userAlbumIds[] = (int)$a['id'];
    }
    $userAlbumIds = array_values(array_unique(array_filter($userAlbumIds)));

    if (!empty($userAlbumIds)) {
        $in = implode(',', array_map('intval', $userAlbumIds));
        $db->delete_query('af_gallery_album_media', "media_id='{$mediaId}' AND album_id IN ({$in})");

        // обновим updated_at старых альбомов, где раньше лежало
        if (!empty($oldAlbumIds)) {
            $inOld = implode(',', array_map('intval', $oldAlbumIds));
            $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id IN ({$inOld})");
        }
    }

    $exists = $db->simple_select('af_gallery_album_media', 'id', "album_id='{$albumId}' AND media_id='{$mediaId}'", ['limit' => 1]);
    if (!$db->fetch_field($exists, 'id')) {
        $db->insert_query('af_gallery_album_media', [
            'album_id' => $albumId,
            'media_id' => $mediaId,
            'sort_order' => 0,
            'created_at' => TIME_NOW,
        ]);
        $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$albumId}'");
    }

    redirect('gallery.php?action=view&id='.$mediaId, $lang->af_advancedgallery_added_to_album ?? 'Added to album.');
}

function ag_handle_album_remove_media(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $albumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    $mediaId = $mybb->get_input('media_id', MyBB::INPUT_INT);
    if ($albumId <= 0 || $mediaId <= 0) {
        error('Invalid album or media ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album || !ag_can_manage_album($album)) {
        error_no_permission();
    }

    $db->delete_query('af_gallery_album_media', "album_id='{$albumId}' AND media_id='{$mediaId}'");
    $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$albumId}'");

    redirect('gallery.php?action=album&id='.$albumId, $lang->af_advancedgallery_removed_from_album ?? 'Removed from album.');
}

function ag_handle_album_sort_do(): void
{
    global $db, $mybb;

    if ((int)$mybb->user['uid'] <= 0 || !ag_can_manage_albums()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $albumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    if ($albumId <= 0) {
        error('Invalid album ID.');
    }

    $album = ag_get_album($albumId);
    if (!$album || !ag_can_manage_album($album)) {
        error_no_permission();
    }

    $mediaIds = $mybb->get_input('media_id', MyBB::INPUT_ARRAY);
    if (!is_array($mediaIds) || $mediaIds === []) {
        error('No media to sort.');
    }

    $order = 1;
    foreach ($mediaIds as $mediaId) {
        $mediaId = (int)$mediaId;
        if ($mediaId <= 0) {
            continue;
        }
        $db->update_query('af_gallery_album_media', [
            'sort_order' => $order,
        ], "album_id='{$albumId}' AND media_id='{$mediaId}'");
        $order++;
    }

    $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$albumId}'");
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

function ag_render_tile(array $media, int $contextAlbumId = 0, bool $bulkMode = false): string
{
    global $mybb, $templates;

    $ag_source_badge = ag_source_badge($media);
    $title = htmlspecialchars_uni((string)$media['title']);
    $thumbUrl = ag_media_thumb_url($media);

    $user = get_user((int)$media['uid_owner']);
    $authorName = htmlspecialchars_uni($user['username'] ?? '');
    $ag_author = $authorName !== '' ? build_profile_link($authorName, (int)$media['uid_owner']) : '';

    $viewUrl = 'gallery.php?action=view&id='.(int)$media['id'];
    if ($contextAlbumId > 0) {
        $viewUrl .= '&album_id='.(int)$contextAlbumId;
    }
    $ag_view_url = $viewUrl;

    $ag_thumb_url = htmlspecialchars_uni($thumbUrl);
    $ag_title = $title;

    // bulk checkbox (только если включён bulkMode и есть право: владелец или модератор)
    $ag_bulk_checkbox = '';
    if ($bulkMode) {
        $canSelect = ag_can_moderate() || ((int)$media['uid_owner'] === (int)$mybb->user['uid']);
        if ($canSelect) {
            $ag_bulk_checkbox =
                '<label class="ag-bulk-check">'
                .'<input type="checkbox" name="media_ids[]" value="'.(int)$media['id'].'" />'
                .'<span class="ag-bulk-check-ui" aria-hidden="true"></span>'
                .'</label>';
        }
    }

    $ag_status_badge = '';
    if ($media['status'] === 'pending' && (ag_can_moderate() || (int)$media['uid_owner'] === (int)$mybb->user['uid'])) {
        $ag_status_badge = '<span class="ag-badge ag-badge-pending">Pending</span>';
    }

    eval('$output = "' . $templates->get('advancedgallery_tile') . '";');
    return $output;
}

function ag_render_view(): string
{
    global $db, $mybb, $templates, $lang;

    $id = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($id <= 0) {
        error('Invalid media ID.');
    }

    $media = $db->fetch_array($db->simple_select('af_gallery_media', '*', "id='{$id}'", ['limit' => 1]));
    if (!$media) {
        error('Media not found.');
    }

    if (!ag_can_browse_media($media)) error_no_permission();

    if ($media['status'] !== 'approved') {
        $isOwner = (int)$media['uid_owner'] === (int)$mybb->user['uid'];
        if (!$isOwner && !ag_can_moderate()) {
            error_no_permission();
        }
    }

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    $imageUrl = '';
    if ($media['type'] === 'local') {
        $imageRel = $media['preview_path'] ?: $media['storage_path'];
        $imageUrl = $bburl . '/' . ltrim((string)$imageRel, '/');
    } elseif ($media['type'] === 'remote') {
        $imageUrl = (string)$media['remote_url'];
    }

    $user = get_user((int)$media['uid_owner']);
    $authorName = htmlspecialchars_uni($user['username'] ?? '');
    $ag_author = $authorName !== '' ? build_profile_link($authorName, (int)$media['uid_owner']) : '';

    $created = my_date($mybb->settings['dateformat'] ?? 'Y-m-d', (int)$media['created_at']);
    $ag_created = htmlspecialchars_uni($created);

    $descRaw = (string)$media['description'];
    if (!class_exists('postParser')) {
        require_once MYBB_ROOT . 'inc/class_parser.php';
    }
    $parser = new postParser;
    $parser_options = [
        'allow_html'        => 0,
        'allow_mycode'      => 1,
        'allow_smilies'     => 1,
        'allow_imgcode'     => 1,
        'allow_videocode'   => 0,
        'filter_badwords'   => 1,
        'nl2br'             => 1,
    ];
    $ag_description = $parser->parse_message($descRaw, $parser_options);

    $ag_title = htmlspecialchars_uni((string)$media['title']);
    $originalUrl = $media['type']==='local' ? $bburl.'/'.ltrim((string)$media['storage_path'],'/') : (string)$media['remote_url'];
    $ag_original_url = htmlspecialchars_uni($originalUrl);
    $ag_source_notice = $media['type']==='local' ? '' : '<p class="ag-meta">Файл хранится на внешнем сайте. В Gallery сохранена запись и ссылка.</p>';
    $ag_source_badge = ag_source_badge($media);
    $ag_bbcode = htmlspecialchars_uni(ag_media_bbcode($media, $originalUrl));

    // ВАЖНО: не оборачиваем навигацией тут — это делает шаблон
    $ag_media_html = ag_render_media_view($media, $imageUrl);

    // ---- approve/delete UI ----
    $ag_approve_form = '';
    if ($media['status'] === 'pending' && ag_can_moderate()) {
        $ag_approve_form = '<form action="gallery.php?action=approve&id='.(int)$media['id'].'" method="post" class="ag-inline-form">'
            .'<input type="hidden" name="my_post_key" value="'.$mybb->post_code.'" />'
            .'<button type="submit" class="button">Approve</button>'
            .'</form>';
    }

    $ag_delete_form = '';
    if (ag_can_delete_media($media)) {
        $ag_delete_form = '<form action="gallery.php?action=delete&id='.(int)$media['id'].'" method="post" class="ag-inline-form">'
            .'<input type="hidden" name="my_post_key" value="'.$mybb->post_code.'" />'
            .'<button type="submit" class="button">Удалить из Gallery</button>'
            .'</form>';
    }

    // ---- add to album (только свои) ----
    $ag_add_to_album_form = '';
    if ((int)$media['uid_owner'] === (int)$mybb->user['uid'] && ag_can_manage_albums()) {
        $albumsQuery = $db->simple_select('af_gallery_albums', 'id,title', "uid_owner='".(int)$mybb->user['uid']."'", [
            'order_by' => 'created_at',
            'order_dir' => 'DESC',
        ]);
        $options = '';
        while ($album = $db->fetch_array($albumsQuery)) {
            $options .= '<option value="'.(int)$album['id'].'">'.htmlspecialchars_uni((string)$album['title']).'</option>';
        }

        if ($options === '') {
            $ag_add_to_album_form = '<div class="ag-add-to-album">'
                .'<div class="ag-add-to-album-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Нет альбомов.').'</div>'
                .'<a class="button" href="gallery.php?action=album_create">'.htmlspecialchars_uni($lang->af_advancedgallery_create_album ?? 'Создать альбом').'</a>'
                .'</div>';
        } else {
            $ag_add_to_album_form = '<form action="gallery.php?action=album_add_media" method="post" class="ag-add-to-album">'
                .'<input type="hidden" name="my_post_key" value="'.$mybb->post_code.'" />'
                .'<input type="hidden" name="media_id" value="'.(int)$media['id'].'" />'
                .'<label for="ag_album_select">'.htmlspecialchars_uni($lang->af_advancedgallery_albums ?? 'Альбомы').'</label>'
                .'<select name="album_id" id="ag_album_select">'.$options.'</select>'
                .'<button type="submit" class="button">'.htmlspecialchars_uni($lang->af_advancedgallery_added_to_album ?? 'Добавить в альбом').'</button>'
                .'</form>';
        }
    }

    // ---- NAV / PAGINATION ON VIEW ----
    $viewerUid = (int)$mybb->user['uid'];
    $canSeeUnapproved = (ag_can_moderate() || $viewerUid === (int)$media['uid_owner']);

    $contextAlbumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    $ag_view_context_album_id = (int)$contextAlbumId;

    $ag_prev_url = '';
    $ag_next_url = '';
    $ag_back_url = '';

    // breadcrumbs
    $ag_breadcrumbs = '';
    $curTitle = $ag_title !== '' ? $ag_title : ('#'.(int)$media['id']);

    if ($contextAlbumId > 0) {
        $album = ag_get_album($contextAlbumId);
        $albumTitle = $album ? htmlspecialchars_uni(ag_album_ui_title($album)) : ('#'.$contextAlbumId);

        $ag_breadcrumbs = implode('<span class="ag-breadcrumbs__sep" aria-hidden="true">›</span>', [
            '<a href="gallery.php">'.htmlspecialchars_uni($lang->af_advancedgallery_name ?? 'Галерея').'</a>',
            '<a href="gallery.php?action=albums">'.htmlspecialchars_uni($lang->af_advancedgallery_albums ?? 'Альбомы').'</a>',
            '<a href="gallery.php?action=album&id='.$contextAlbumId.'">'.$albumTitle.'</a>',
            htmlspecialchars_uni($curTitle),
        ]);
    } else {
        $ag_breadcrumbs = implode('<span class="ag-breadcrumbs__sep" aria-hidden="true">›</span>', [
            '<a href="gallery.php">'.htmlspecialchars_uni($lang->af_advancedgallery_name ?? 'Галерея').'</a>',
            htmlspecialchars_uni($curTitle),
        ]);
    }

    $ag_related_tiles = '';
    $ag_related_pagination = '';

    if ($contextAlbumId > 0) {
        $ag_back_url = 'gallery.php?action=album&id='.$contextAlbumId;

        $prefix = TABLE_PREFIX;
        $extraStatus = $canSeeUnapproved ? '' : " AND m.status='approved'";

        // prev = более новый (created_at > текущего)
        $sqlPrev = "SELECT m.id FROM {$prefix}af_gallery_album_media am
            INNER JOIN {$prefix}af_gallery_media m ON m.id=am.media_id
            WHERE am.album_id='{$contextAlbumId}'{$extraStatus} AND m.created_at > ".(int)$media['created_at']."
            ORDER BY m.created_at ASC
            LIMIT 1";
        $prevId = (int)$db->fetch_field($db->write_query($sqlPrev), 'id');

        // next = более старый (created_at < текущего)
        $sqlNext = "SELECT m.id FROM {$prefix}af_gallery_album_media am
            INNER JOIN {$prefix}af_gallery_media m ON m.id=am.media_id
            WHERE am.album_id='{$contextAlbumId}'{$extraStatus} AND m.created_at < ".(int)$media['created_at']."
            ORDER BY m.created_at DESC
            LIMIT 1";
        $nextId = (int)$db->fetch_field($db->write_query($sqlNext), 'id');

        if ($prevId > 0) {
            $ag_prev_url = 'gallery.php?action=view&id='.$prevId.'&album_id='.$contextAlbumId;
        }
        if ($nextId > 0) {
            $ag_next_url = 'gallery.php?action=view&id='.$nextId.'&album_id='.$contextAlbumId;
        }

        // related thumbnails + pagination
        $perPage = (int)($mybb->settings['af_advancedgallery_items_per_page'] ?? 24);
        if ($perPage < 1) $perPage = 24;

        $relPage = max(1, $mybb->get_input('page', MyBB::INPUT_INT));
        $offset = ($relPage - 1) * $perPage;

        $sqlCnt = "SELECT COUNT(*) AS cnt FROM {$prefix}af_gallery_album_media am
            INNER JOIN {$prefix}af_gallery_media m ON m.id=am.media_id
            WHERE am.album_id='{$contextAlbumId}'{$extraStatus}";
        $total = (int)$db->fetch_field($db->write_query($sqlCnt), 'cnt');

        $sqlList = "SELECT m.* FROM {$prefix}af_gallery_album_media am
            INNER JOIN {$prefix}af_gallery_media m ON m.id=am.media_id
            WHERE am.album_id='{$contextAlbumId}'{$extraStatus}
            ORDER BY m.created_at DESC
            LIMIT {$offset}, {$perPage}";
        $q = $db->write_query($sqlList);

        $tiles = '';
        while ($row = $db->fetch_array($q)) {
            $tiles .= ag_render_tile($row, $contextAlbumId, false);
        }
        if ($tiles === '') {
            $tiles = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Альбом пуст.').'</div>';
        }

        $baseUrl = 'gallery.php?action=view&id='.(int)$id.'&album_id='.$contextAlbumId;
        $ag_related_pagination = multipage($total, $perPage, $relPage, $baseUrl);
        $ag_related_tiles = '<div class="ag-grid">'.$tiles.'</div>';
    } else {
        $ag_back_url = 'gallery.php';

        $extraStatus = $canSeeUnapproved ? '' : " AND status='approved'";

        $sqlPrev = "SELECT id FROM ".TABLE_PREFIX."af_gallery_media
            WHERE 1=1{$extraStatus} AND created_at > ".(int)$media['created_at']."
            ORDER BY created_at ASC
            LIMIT 1";
        $prevId = (int)$db->fetch_field($db->write_query($sqlPrev), 'id');

        $sqlNext = "SELECT id FROM ".TABLE_PREFIX."af_gallery_media
            WHERE 1=1{$extraStatus} AND created_at < ".(int)$media['created_at']."
            ORDER BY created_at DESC
            LIMIT 1";
        $nextId = (int)$db->fetch_field($db->write_query($sqlNext), 'id');

        if ($prevId > 0) {
            $ag_prev_url = 'gallery.php?action=view&id='.$prevId;
        }
        if ($nextId > 0) {
            $ag_next_url = 'gallery.php?action=view&id='.$nextId;
        }
    }

    // КНОПКИ СТРЕЛОК — строим по URL
    $ag_prev_btn = $ag_prev_url !== ''
        ? '<a class="ag-nav-btn ag-nav-prev" href="'.$ag_prev_url.'" title="Предыдущее">‹</a>'
        : '';
    $ag_next_btn = $ag_next_url !== ''
        ? '<a class="ag-nav-btn ag-nav-next" href="'.$ag_next_url.'" title="Следующее">›</a>'
        : '';
    $ag_nav_pair = $ag_prev_btn . $ag_next_btn;

    // ДОП. НАВИГАЦИЯ ПОД МЕДИА (как на скрине)
    $ag_nav_under = '';
    if ($ag_nav_pair !== '') {
        $ag_nav_under =
            '<div class="ag-view-under-nav">'.
              '<div class="ag-view-under-navgroup">'.$ag_nav_pair.'</div>'.
            '</div>';
    }

    eval('$output = "' . $templates->get('advancedgallery_view') . '";');
    return $output;
}

function ag_render_upload(): string
{
    global $mybb, $templates;

    if (!ag_can_upload()) {
        error_no_permission();
    }

    $uid = (int)$mybb->user['uid'];
    ag_get_default_album_id($uid, true); // гарантируем дефолтный альбом

    $ag_provider_controls = ag_provider_upload_controls();
    $ag_upload_do_url = 'gallery.php?action=upload_do';
    $ag_remote_do_url = 'gallery.php?action=remote_add_do';
    $ag_my_post_key = $mybb->post_code;

    // ВАЖНО: если пользователь пришёл из альбома — подставляем его в селект
    $preferredAlbumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    $ag_upload_album_field = ag_build_upload_album_field($uid, (int)$preferredAlbumId);

    $tab = (string)$mybb->get_input('tab');
    $tab = in_array($tab, ['local', 'remote'], true) ? $tab : 'local';

    $ag_upload_tab_local_active  = ($tab === 'local')  ? ' ag-tab-active' : '';
    $ag_upload_tab_remote_active = ($tab === 'remote') ? ' ag-tab-active' : '';

    $ag_remote_enabled = ag_remote_enabled() ? '1' : '0';

    eval('$output = "' . $templates->get('advancedgallery_upload') . '";');
    return $output;
}

function ag_render_remote_add(): string
{
    // unified UI: просто открываем тот же шаблон, но с вкладкой remote
    // (без редиректа, чтобы не плодить прыжки)
    global $mybb;
    $mybb->input['tab'] = 'remote';
    return ag_render_upload();
}

function ag_handle_local_upload(): void
{
    global $db, $mybb;

    if (!ag_can_upload()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $purpose = ag_request_appearance_purpose();
    if ($purpose !== '' && !ag_system_album_schema_available()) ag_upload_error('Activate/upgrade AdvancedGallery first.');

    if (empty($_FILES['ag_file'])) {
        ag_upload_error('No file uploaded.');
    }

    $file = $_FILES['ag_file'];
    if (!empty($file['error'])) {
        ag_upload_error('Upload failed.');
    }

    $maxMb = (int)($mybb->settings['af_advancedgallery_upload_max_mb'] ?? 10);
    if ($maxMb < 1) { $maxMb = 10; }
    $maxBytes = $maxMb * 1024 * 1024;
    if ((int)$file['size'] > $maxBytes) {
        ag_upload_error('Максимальный размер одного локального файла: '.$maxMb.' МБ.');
    }

    $allowedExts = array_filter(array_map('trim', explode(',', (string)($mybb->settings['af_advancedgallery_allowed_ext'] ?? ''))));
    $allowedExts = array_map('strtolower', $allowedExts);

    $originalName = (string)$file['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $allowedExts, true)) {
        ag_upload_error('File extension not allowed.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if ($mime === '' || !in_array($mime, $allowedMimes, true)) {
        ag_upload_error('Invalid file type.');
    }

    $sizeInfo = @getimagesize($file['tmp_name']);
    if (!$sizeInfo) {
        ag_upload_error('Invalid image file.');
    }

    ag_lock_owner_upload((int)$mybb->user['uid']);
    ag_enforce_storage_limit((int)$mybb->user['uid'], (int)$file['size']);
    $albumId = ag_prepare_upload_album((int)$mybb->user['uid'], $purpose);
    if ($albumId > 0) ag_enforce_media_limits($albumId);

    $uploadRoot = af_ag_resolve_upload_path();
    $uid = (int)$mybb->user['uid'];

    $subdir = $uploadRoot . '/af_gallery/' . $uid . '/' . date('Y') . '/' . date('m');
    if (!is_dir($subdir)) {
        @mkdir($subdir, 0755, true);
    }

    $hash = bin2hex(random_bytes(16));
    $filename = $hash . '.' . $ext;
    $destPath = $subdir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        ag_upload_error('Failed to save file.');
    }

    $thumbW = (int)($mybb->settings['af_advancedgallery_thumb_w'] ?? 320);
    $thumbH = (int)($mybb->settings['af_advancedgallery_thumb_h'] ?? 320);
    if ($thumbW < 1) { $thumbW = 320; }
    if ($thumbH < 1) { $thumbH = 320; }

    $thumbName = $hash . '_thumb.' . $ext;
    $thumbPath = $subdir . '/' . $thumbName;
    $thumbPath = ag_make_thumb($destPath, $thumbPath, $thumbW, $thumbH);

    $storageRel = af_ag_relpath($destPath);
    $thumbRel = af_ag_relpath($thumbPath);

    $title = $mybb->get_input('ag_title');
    $description = $mybb->get_input('ag_description');

    $status = ag_is_autoapprove() ? 'approved' : 'pending';

    $insert = [
        'uid_owner'     => $uid,
        'type'          => 'local',
        'status'        => $status,
        'created_at'    => TIME_NOW,
        'updated_at'    => TIME_NOW,
        'title'         => $db->escape_string($title),
        'description'   => $db->escape_string($description),
        'tags'          => '',
        'views'         => 0,
        'original_name' => $db->escape_string($originalName),
        'storage_path'  => $db->escape_string($storageRel),
        'mime'          => $db->escape_string($mime),
        'ext'           => $db->escape_string($ext),
        'filesize'      => (int)$file['size'],
        'width'         => (int)$sizeInfo[0],
        'height'        => (int)$sizeInfo[1],
        'thumb_path'    => $db->escape_string($thumbRel),
        'preview_path'  => $db->escape_string($storageRel),
        'remote_url'    => '',
        'provider'      => '',
        'embed_html'    => '',
    ];

    if ($purpose !== '' && !in_array($purpose,['account_avatar','character_avatar'],true)) $insert['appearance_retained'] = 1;

    $db->insert_query('af_gallery_media', $insert);
    $newId = (int)$db->insert_id();

    if ($purpose !== '') $albumId = ag_get_or_create_system_album($uid, $purpose);

    if ($albumId > 0) {
        $exists = $db->simple_select('af_gallery_album_media', 'id', "album_id='{$albumId}' AND media_id='{$newId}'", ['limit' => 1]);
        if (!$db->fetch_field($exists, 'id')) {
            $db->insert_query('af_gallery_album_media', [
                'album_id'   => $albumId,
                'media_id'   => $newId,
                'sort_order' => 0,
                'created_at' => TIME_NOW,
            ]);
            $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$albumId}'");

            // Автообложка для дефолтного альбома, если пустая
            ag_album_autoset_cover_if_empty($albumId, $newId);
        }
    }

    // ====== Ответ ======
    if (ag_is_ajax_request()) {
        $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
        $fullUrl = $bburl . '/' . ltrim((string)$storageRel, '/');
        $thumbUrl = $bburl . '/' . ltrim((string)$thumbRel, '/');

        ag_json_response([
            'ok' => true,
            'storage' => ag_storage_usage($uid),
            'id' => $newId,
            'media_id' => $newId,
            'album_id' => $albumId,
            'status' => $status,
            'title' => (string)$title,
            'thumb' => $thumbUrl,
            'url_full' => $fullUrl,
            'bbcode' => '[img]'.$fullUrl.'[/img]',
        ]);
    }

    redirect('gallery.php?action=view&id='.$newId, 'Uploaded successfully.');
}

function ag_handle_remote_add_do(): void
{
    global $db, $mybb, $lang;

    if (!ag_can_upload() || !ag_remote_enabled()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    if (ag_request_appearance_purpose() !== '') error('Appearance requires a local image upload.');

    $urlRaw = (string)$mybb->get_input('ag_remote_url');
    $url = ag_remote_normalize_url($urlRaw);
    if ($url === '') {
        error($lang->af_advancedgallery_remote_invalid_url ?? 'Invalid URL.');
    }

    $parts = @parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($host === '' || !ag_remote_is_domain_allowed($host)) {
        error($lang->af_advancedgallery_remote_domain_denied ?? 'Domain not allowed.');
    }

    $resolved = ag_remote_resolve_url($url);
    if (!$resolved) {
        error($lang->af_advancedgallery_remote_invalid_url ?? 'Invalid URL.');
    }

    $title = (string)$mybb->get_input('ag_title');
    $description = (string)$mybb->get_input('ag_description');
    $albumIdInput = $mybb->get_input('album_id', MyBB::INPUT_INT);

    $status = ag_is_autoapprove() ? 'approved' : 'pending';

    $thumbPath = '';
    if (!empty($resolved['thumb_url']) && preg_match('~^https?://~i', (string)$resolved['thumb_url'])) {
        $thumbPath = (string)$resolved['thumb_url'];
    }

    $uid = (int)$mybb->user['uid'];

    $insert = [
        'uid_owner'     => $uid,
        'type'          => 'remote',
        'status'        => $status,
        'created_at'    => TIME_NOW,
        'updated_at'    => TIME_NOW,
        'title'         => $db->escape_string($title),
        'description'   => $db->escape_string($description),
        'tags'          => '',
        'views'         => 0,
        'original_name' => '',
        'storage_path'  => '',
        'mime'          => '',
        'ext'           => $db->escape_string((string)($resolved['ext'] ?? '')),
        'filesize'      => 0,
        'width'         => 0,
        'height'        => 0,
        'thumb_path'    => $db->escape_string($thumbPath),
        'preview_path'  => '',
        'remote_url'    => $db->escape_string($url),
        'provider'      => $db->escape_string((string)$resolved['provider']),
        'embed_html'    => $db->escape_string((string)$resolved['embed_html']),
    ];

    $db->insert_query('af_gallery_media', $insert);
    $newId = (int)$db->insert_id();

    // ====== Привязка к альбому (БЕЗ "общего") ======
    $albumId = 0;

    if ($albumIdInput <= 0) {
        $albumId = ag_get_default_album_id($uid, true);
    } else {
        $album = ag_get_album($albumIdInput);

        // разрешаем только свой альбом
        if ($album && (int)$album['uid_owner'] === $uid && !str_starts_with((string)($album['system_key'] ?? ''),'provider_')) {
            $albumId = $albumIdInput;
        }

        if ($albumId <= 0) {
            $albumId = ag_get_default_album_id($uid, true);
        }
    }

    if ($albumId > 0) {
        ag_enforce_media_limits($albumId);

        $exists = $db->simple_select('af_gallery_album_media', 'id', "album_id='{$albumId}' AND media_id='{$newId}'", ['limit' => 1]);
        if (!$db->fetch_field($exists, 'id')) {
            $db->insert_query('af_gallery_album_media', [
                'album_id'   => $albumId,
                'media_id'   => $newId,
                'sort_order' => 0,
                'created_at' => TIME_NOW,
            ]);
            $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$albumId}'");

            // Автообложка для дефолтного альбома, если пустая
            ag_album_autoset_cover_if_empty($albumId, $newId);
        }
    }

    if (ag_is_ajax_request()) {
        ag_json_response([
            'ok' => true,
            'id' => $newId,
            'status' => $status,
            'title' => (string)$title,
            'provider' => (string)$resolved['provider'],
            'source_label' => 'URL',
            'thumb' => (string)$thumbPath,
            'url_full' => (string)$url,
            'bbcode' => ag_media_is_direct_image(['type'=>'remote','provider'=>(string)$resolved['provider'],'remote_url'=>$url])
                ? '[img]'.$url.'[/img]'
                : '[url='.$url.']'.$url.'[/url]',
        ]);
    }

    redirect('gallery.php?action=view&id='.$newId, $lang->af_advancedgallery_remote_added ?? 'Media added.');
}

function ag_render_picker_modal(): void
{
    global $db, $mybb, $templates, $lang;

    $purpose = ag_request_appearance_purpose();
    if ((int)$mybb->user['uid'] <= 0 || (in_array($purpose,['account_avatar','character_avatar'],true) ? !ag_avatar_available($purpose) : !ag_can_upload())) {
        error_no_permission();
    }

    $uid = (int)$mybb->user['uid'];
    $defaultId = ag_get_default_album_id($uid, $purpose === '');
    $ag_picker_initial_album = ag_picker_initial_album($uid, $purpose);
    $ag_picker_purpose = htmlspecialchars_uni($purpose);
    $ag_picker_purpose_field = $purpose === '' ? '' : '<input type="hidden" name="purpose" value="'.$ag_picker_purpose.'" />';

    // ---- кнопки альбомов (фильтр) ----
    $albumsHtml = '<button type="button" class="ag-picker-album" data-album-id="-1">Все мои изображения</button>';
    $initialAlbumPurpose = in_array($purpose,['account_avatar','character_avatar'],true) ? 'appearance_avatars' : $purpose;
    $avatarGroupLabel='Аватары аккаунта и оформления';
    foreach (ag_external_avatar_providers() as $providerId=>$provider) if (ag_get_system_album($uid,'provider_'.$providerId)) $avatarGroupLabel.=' · '.$provider->label();
    if ($ag_picker_initial_album === -3) $albumsHtml .= '<button type="button" class="ag-picker-album" data-album-id="-3">'.htmlspecialchars_uni($avatarGroupLabel).'</button>';
    elseif ($initialAlbumPurpose !== '' && $ag_picker_initial_album !== -1) $albumsHtml .= '<button type="button" class="ag-picker-album" data-album-id="'.$ag_picker_initial_album.'">'.htmlspecialchars_uni(ag_system_album_purposes()[$initialAlbumPurpose]).'</button>';

    // Default как album_id=0 (виртуальный, но обработчик picker_data переведёт в реальный defaultId)
    $albumsHtml .= '<button type="button" class="ag-picker-album" data-album-id="0">'
        .htmlspecialchars_uni($lang->af_advancedgallery_album_default ?? 'По умолчанию')
        .'</button>';

    $albumsQuery = $db->simple_select('af_gallery_albums', 'id,title', "uid_owner='{$uid}'", [
        'order_by' => 'created_at',
        'order_dir' => 'DESC',
    ]);
    while ($album = $db->fetch_array($albumsQuery)) {
        $aid = (int)$album['id'];
        if ($aid <= 0 || ($initialAlbumPurpose !== '' && $aid === $ag_picker_initial_album)) continue;

        $albumsHtml .= '<button type="button" class="ag-picker-album" data-album-id="'
            .$aid.'">'
            .htmlspecialchars_uni((string)$album['title'])
            .'</button>';
    }

    if ($albumsHtml === '') {
        $albumsHtml = '<div class="ag-empty">'.htmlspecialchars_uni($lang->af_advancedgallery_album_empty ?? 'Нет содержимого.').'</div>';
    }

    // ---- блок загрузки прямо в модалке ----
    $ag_picker_provider_controls = ag_provider_upload_controls();
    $ag_picker_source_filter = ag_source_filter(true);
    $ag_picker_upload_do_url = 'gallery.php?action=upload_do';
    $ag_picker_remote_do_url = 'gallery.php?action=remote_add_do';
    $ag_picker_my_post_key = $mybb->post_code;
    $preferredAlbumId = $mybb->get_input('album_id', MyBB::INPUT_INT);
    $ag_picker_album_field = $purpose === '' ? ag_build_upload_album_field($uid, (int)$preferredAlbumId) : '<p>Новое изображение сохранится в альбом оформления.</p>';
    if (in_array($purpose, ['account_avatar','character_avatar'], true)) $ag_picker_album_field = '<p>Новое изображение сохранится в альбом «'.htmlspecialchars_uni(ag_system_album_purposes()[$purpose]).'».</p>';
    $ag_picker_upload_hidden = ag_can_upload() ? '' : 'hidden';
    $ag_picker_remote_enabled = $purpose === '' && ag_remote_enabled() ? '1' : '0';

    $ag_picker_albums = $albumsHtml;

    eval('$output = "' . $templates->get('advancedgallery_picker_modal') . '";');
    header('Content-Type: text/html; charset=UTF-8');
    echo $output;
    exit;
}

function ag_handle_picker_data(): void
{
    global $db, $mybb;

    $purpose = ag_request_appearance_purpose();
    if ((int)$mybb->user['uid'] <= 0 || (in_array($purpose,['account_avatar','character_avatar'],true) ? !ag_avatar_available($purpose) : !ag_can_upload())) {
        error_no_permission();
    }

    $page = max(1, $mybb->get_input('page', MyBB::INPUT_INT));
    $perPage = (int)($mybb->settings['af_advancedgallery_items_per_page'] ?? 24);
    if ($perPage < 1) { $perPage = 24; }
    $offset = ($page - 1) * $perPage;

    $uid = (int)$mybb->user['uid'];
    $where = "m.uid_owner='{$uid}'".ag_source_filter_sql('m');

    if ($purpose !== '') $where .= " AND m.status='approved' AND (m.type='local' OR (m.type='remote' AND m.provider IN (".ag_external_provider_sql(in_array($purpose,['account_avatar','character_avatar'],true))."))) AND m.mime IN ('image/jpeg','image/png','image/gif','image/webp')";

    if (in_array($purpose,['account_avatar','character_avatar'],true)) {
        $mimes=ag_avatar_allowed_mimes($purpose);
        $where .= $mimes ? " AND m.mime IN ('".implode("','",array_map([$db,'escape_string'],$mimes))."')" : ' AND 1=0';
    }

    $q = trim((string)$mybb->get_input('q'));
    if ($q !== '') {
        $qEsc = $db->escape_string('%'.$q.'%');
        $where .= " AND m.title LIKE '{$qEsc}'";
    }

    $type = (string)$mybb->get_input('type');
    if (in_array($type, ['local', 'remote'], true)) {
        $where .= " AND m.type='".$db->escape_string($type)."'";
    }

    $albumId = ($purpose !== '' && !isset($_GET['album_id']) && !isset($_POST['album_id']))
        ? ag_picker_initial_album($uid, $purpose) : $mybb->get_input('album_id', MyBB::INPUT_INT);
    $join = '';

    // Virtual avatar group: EXISTS avoids duplicate media belonging to both albums.
    if ($albumId === -3) {
        $ids = in_array($purpose, ['account_avatar','character_avatar'], true) ? ag_avatar_picker_album_ids($uid) : [];
        $where .= $ids ? " AND EXISTS (SELECT 1 FROM ".TABLE_PREFIX."af_gallery_album_media avatar_am WHERE avatar_am.media_id=m.id AND avatar_am.album_id IN (".implode(',', $ids)."))" : ' AND 1=0';
    }

    // album_id = 0 => default album
    if ($albumId === 0) {
        $albumId = ag_get_default_album_id($uid, $purpose === '');
    }

    if ($albumId === -2 || ($albumId === 0 && $purpose !== '')) $where .= ' AND 1=0';
    if ($albumId > 0) {
        $album = ag_get_album($albumId);
        if (!$album || (int)$album['uid_owner'] !== $uid) error_no_permission();
        if ($album && (int)$album['uid_owner'] === $uid) {
            $join = " INNER JOIN ".TABLE_PREFIX."af_gallery_album_media am ON am.media_id=m.id";
            $where .= " AND am.album_id='{$albumId}'";
        }
    }

    if ($mybb->get_input('images_only')==='1') {
        $where .= " AND (m.type='local' OR (m.type='remote' AND (m.provider IN (".ag_external_provider_sql().") OR (m.provider IN ('direct','imgur','giphy','discord') AND SUBSTRING_INDEX(SUBSTRING_INDEX(m.remote_url,'?',1),'#',1) REGEXP '[.](jpe?g|png|gif|webp)$'))))";
    }

    $sql = "SELECT m.* FROM ".TABLE_PREFIX."af_gallery_media m{$join} WHERE {$where}"
        ." ORDER BY m.created_at DESC";
    $query = $db->write_query($sql . " LIMIT {$offset}, {$perPage}");

    $items = [];
    while ($row = $db->fetch_array($query)) {
        if ($mybb->get_input('images_only')==='1' && !ag_media_is_direct_image($row)) continue;
        $thumb = ag_media_thumb_url($row);
        $fullUrl = $row['type'] === 'remote'
            ? (string)$row['remote_url']
            : (rtrim((string)($mybb->settings['bburl'] ?? ''), '/').'/'.ltrim((string)$row['storage_path'], '/'));
        if ($purpose !== '') {
            $fullUrl = ag_resolve_media_url((int)$row['id'], 'full');
            $thumb = ag_resolve_media_url((int)$row['id'], 'thumb');
            if ($fullUrl === '') continue;
        }
        $items[] = [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'thumb' => (string)$thumb,
            'url_full' => (string)$fullUrl,
            'type' => (string)$row['type'],
            'provider' => (string)$row['provider'],
            'created_at' => (int)$row['created_at'],
            'media_id' => (int)$row['id'],
            'source_label' => ag_source_labels()[ag_media_source($row)] ?? 'URL',
            'is_image' => ag_media_is_direct_image($row),
        ];
    }

    header('Content-Type: application/json');
    echo json_encode($items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function ag_handle_delete(): void
{
    global $db, $mybb;

    $id = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($id <= 0) {
        error('Invalid media ID.');
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $media = $db->fetch_array($db->simple_select('af_gallery_media', '*', "id='{$id}'", ['limit' => 1]));
    if (!$media) {
        error('Media not found.');
    }

    if (!ag_can_delete_media($media)) {
        error_no_permission();
    }

    if (!ag_delete_unretained_media($id)) error('Это изображение сохранено для оформления и не может быть удалено.');

    if (ag_is_ajax_request()) ag_json_response(['ok'=>true, 'message'=>$media['type']==='remote'?'Запись удалена из Gallery. Удаление с внешнего хостинга не выполнялось.':'Файл удалён.', 'storage'=>ag_storage_usage((int)$mybb->user['uid'])]);
    redirect('gallery.php', $media['type']==='remote'?'Запись удалена из Gallery; удаление на внешнем хостинге не выполнялось.':'Deleted.');
}

function ag_handle_approve(): void
{
    global $db, $mybb;

    if (!ag_can_moderate()) {
        error_no_permission();
    }

    $id = $mybb->get_input('id', MyBB::INPUT_INT);
    if ($id <= 0) {
        error('Invalid media ID.');
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $db->update_query('af_gallery_media', [
        'status' => 'approved',
        'updated_at' => TIME_NOW,
    ], "id='{$id}'");

    redirect('gallery.php?action=view&id='.$id, 'Approved.');
}

function ag_handle_bulk_do(): void
{
    global $db, $mybb, $lang;

    if ((int)$mybb->user['uid'] <= 0) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $bulkAction = trim((string)$mybb->get_input('bulk_action'));
    if (!in_array($bulkAction, ['delete', 'approve', 'move'], true)) {
        error('Invalid bulk action.');
    }

    $ids = $mybb->get_input('media_ids', MyBB::INPUT_ARRAY);
    if (!is_array($ids) || $ids === []) {
        // поддержка варианта media_id[]
        $ids = $mybb->get_input('media_id', MyBB::INPUT_ARRAY);
    }
    if (!is_array($ids) || $ids === []) {
        error('No media selected.');
    }

    $mediaIds = [];
    foreach ($ids as $v) {
        $i = (int)$v;
        if ($i > 0) {
            $mediaIds[$i] = true;
        }
    }
    $mediaIds = array_keys($mediaIds);

    // защита от “выделить всё на свете”
    if (count($mediaIds) > 500) {
        error('Too many items selected.');
    }

    $uid = (int)$mybb->user['uid'];
    $isMod = ag_can_moderate();

    // MOVE: валидируем целевой альбом
    $targetAlbumId = 0;
    if ($bulkAction === 'move') {
        $targetAlbumIdInput = $mybb->get_input('target_album_id', MyBB::INPUT_INT);
        if ($targetAlbumIdInput <= 0) {
            // 0 => default
            $targetAlbumId = ag_get_default_album_id($uid, true);
        } else {
            $album = ag_get_album($targetAlbumIdInput);
            if (!$album || (int)$album['uid_owner'] !== $uid) {
                error($lang->af_advancedgallery_no_permission ?? 'No permission.');
            }
            $targetAlbumId = $targetAlbumIdInput;
        }

        ag_enforce_media_limits($targetAlbumId);
        $targetAlbum = ag_get_album($targetAlbumId);
    }

    $affected = 0;

    foreach ($mediaIds as $mid) {
        $media = $db->fetch_array($db->simple_select('af_gallery_media', '*', "id='{$mid}'", ['limit' => 1]));
        if (!$media) {
            continue;
        }

        $isOwner = (int)$media['uid_owner'] === $uid;

        if ($bulkAction === 'approve') {
            if (!$isMod) {
                continue;
            }
            $db->update_query('af_gallery_media', [
                'status'     => 'approved',
                'updated_at' => TIME_NOW,
            ], "id='{$mid}'");
            $affected++;
            continue;
        }

        if ($bulkAction === 'delete') {
            if (!$isMod && !$isOwner) {
                continue;
            }

            if (ag_delete_unretained_media($mid)) $affected++;
            continue;
        }

        if ($bulkAction === 'move') {
            if (!$targetAlbum || !ag_provider_album_accepts($targetAlbum,$media)) continue;
            // перемещать разрешаем только владельцу (или модеру, но это спорно — оставляю строго)
            if (!$isOwner) {
                continue;
            }

            // удалим связь этого медиа с альбомами владельца и привяжем к target
            // (чтобы “перемещение” было именно переносом, а не “добавлением ещё”)
            $userAlbumIds = [];
            $q = $db->simple_select('af_gallery_albums', 'id', "uid_owner='{$uid}'");
            while ($a = $db->fetch_array($q)) {
                $aid = (int)$a['id'];
                if ($aid > 0) $userAlbumIds[] = $aid;
            }
            if (!empty($userAlbumIds)) {
                $in = implode(',', array_map('intval', $userAlbumIds));
                $db->delete_query('af_gallery_album_media', "media_id='{$mid}' AND album_id IN ({$in})");
            }

            // лимит целевого альбома
            ag_enforce_media_limits($targetAlbumId);

            $exists = $db->simple_select('af_gallery_album_media', 'id', "album_id='{$targetAlbumId}' AND media_id='{$mid}'", ['limit' => 1]);
            if (!$db->fetch_field($exists, 'id')) {
                $db->insert_query('af_gallery_album_media', [
                    'album_id'   => $targetAlbumId,
                    'media_id'   => $mid,
                    'sort_order' => 0,
                    'created_at' => TIME_NOW,
                ]);
            }

            $db->update_query('af_gallery_albums', ['updated_at' => TIME_NOW], "id='{$targetAlbumId}'");

            // автообложка дефолтного альбома (если переносим туда и он пустой)
            ag_album_autoset_cover_if_empty($targetAlbumId, $mid);

            $affected++;
            continue;
        }
    }

    if (ag_is_ajax_request()) {
        ag_json_response(['ok' => true, 'affected' => $affected, 'storage'=>ag_storage_usage($uid)]);
    }

    // fallback — назад
    $back = (string)($_SERVER['HTTP_REFERER'] ?? 'gallery.php');
    if ($back === '') $back = 'gallery.php';
    redirect($back, 'Done.');
}

/* -------------------- ALBUM HELPERS -------------------- */
function ag_album_field_exists(string $table, string $field): bool
{
    global $db;

    // MyBB DB-layer обычно имеет field_exists
    if (method_exists($db, 'field_exists')) {
        return (bool)$db->field_exists($field, $table);
    }

    // fallback
    $t = TABLE_PREFIX . $table;
    $field = strtolower($field);
    $q = $db->write_query("SHOW COLUMNS FROM {$t}");
    while ($row = $db->fetch_array($q)) {
        if (strtolower((string)($row['Field'] ?? '')) === $field) {
            return true;
        }
    }
    return false;
}

function ag_ensure_default_album_schema(): void
{
    global $db;

    if (!$db->table_exists('af_gallery_albums')) {
        return;
    }

    if (!ag_album_field_exists('af_gallery_albums', 'is_default')) {
        $t = TABLE_PREFIX . 'af_gallery_albums';
        $db->write_query("ALTER TABLE {$t} ADD COLUMN is_default TINYINT(1) NOT NULL DEFAULT 0");
        // индекс для быстрых выборок default-альбома
        $db->write_query("ALTER TABLE {$t} ADD KEY uid_default (uid_owner, is_default)");
    }
}

function ag_set_default_album(int $uid, int $albumId): void
{
    global $db;

    if ($uid <= 0 || $albumId <= 0) {
        return;
    }

    ag_ensure_default_album_schema();

    $target = ag_get_album($albumId);
    if (!$target || ag_is_system_album($target) || (int)$target['uid_owner'] !== $uid) return;

    // Сначала снимаем default со всех альбомов пользователя, затем ставим на выбранный
    $db->update_query('af_gallery_albums', ['is_default' => 0], "uid_owner='{$uid}'");
    $db->update_query('af_gallery_albums', ['is_default' => 1], "id='{$albumId}' AND uid_owner='{$uid}'");
}

/**
 * Возвращает ID default-альбома пользователя.
 * - если есть is_default=1 -> возвращаем его
 * - если альбомы есть, но default не назначен -> назначаем самый свежий
 * - если альбомов нет -> создаём приватный альбом с title=username и делаем default
 */
function ag_get_default_album_id(int $uid, bool $createIfMissing = true): int
{
    global $db;

    if ($uid <= 0) {
        return 0;
    }

    ag_ensure_default_album_schema();
    $ordinary = ag_system_album_schema_available() ? " AND system_key IS NULL" : "";

    $row = $db->fetch_array(
        $db->simple_select('af_gallery_albums', 'id', "uid_owner='{$uid}' AND is_default='1'".$ordinary, ['limit' => 1])
    );
    $id = (int)($row['id'] ?? 0);
    if ($id > 0) {
        return $id;
    }

    // Если альбомы уже есть — назначаем самый свежий default'ом
    $row = $db->fetch_array(
        $db->simple_select('af_gallery_albums', 'id', "uid_owner='{$uid}'".$ordinary, [
            'order_by' => 'created_at',
            'order_dir' => 'DESC',
            'limit' => 1
        ])
    );
    $candidate = (int)($row['id'] ?? 0);
    if ($candidate > 0) {
        ag_set_default_album($uid, $candidate);
        return $candidate;
    }

    if (!$createIfMissing) {
        return 0;
    }

    // Альбомов нет — создаём приватный дефолтный
    $user = get_user($uid);
    $title = trim((string)($user['username'] ?? ''));
    if ($title === '') {
        $title = 'User '.$uid;
    }

    $insert = [
        'uid_owner'      => $uid,
        'visibility'     => 'private',
        'allowed_groups' => '',
        'title'          => $db->escape_string($title),
        'description'    => '',
        'cover_media_id' => 0,
        'sort_mode'      => 'date_desc',
        'created_at'     => TIME_NOW,
        'updated_at'     => TIME_NOW,
        'is_default'     => 1,
    ];

    $db->insert_query('af_gallery_albums', $insert);
    $newId = (int)$db->insert_id();

    // На всякий случай подчистим: оставим default только один
    ag_set_default_album($uid, $newId);

    return $newId;
}

function ag_is_ajax_request(): bool
{
    global $mybb;

    $ajax = $mybb->get_input('ajax', MyBB::INPUT_INT);
    if ($ajax === 1) {
        return true;
    }

    if (defined('IN_AJAX') && IN_AJAX) {
        return true;
    }

    $hdr = (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    if (strtolower($hdr) === 'xmlhttprequest') {
        return true;
    }

    return false;
}

function ag_json_response(array $payload, int $statusCode = 200): void
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}


function ag_get_album(int $id): ?array
{
    global $db;
    $row = $db->fetch_array($db->simple_select('af_gallery_albums', '*', "id='{$id}'", ['limit' => 1]));
    return $row ?: null;
}

function ag_is_common_album(array $albumRow): bool
{
    return (int)($albumRow['uid_owner'] ?? -1) === 0 && (string)($albumRow['title'] ?? '') === '__COMMON__';
}

function ag_album_ui_title(array $albumRow): string
{
    global $lang;

    if (ag_is_common_album($albumRow)) {
        // лаконично, и смысл понятен: общий “свалочный” альбом
        return (string)($lang->af_advancedgallery_common_album ?? 'Общий');
    }

    return (string)($albumRow['title'] ?? '');
}


function ag_get_common_album_id(): int
{
    global $db, $lang;

    // общий альбом: uid_owner=0
    $row = $db->fetch_array($db->simple_select('af_gallery_albums', 'id', "uid_owner='0' AND title='__COMMON__'", ['limit' => 1]));
    $id = (int)($row['id'] ?? 0);
    if ($id > 0) {
        return $id;
    }

    // создаём лениво (не в install), чтобы не ломать существующие базы
    $db->insert_query('af_gallery_albums', [
        'uid_owner'      => 0,
        'visibility'     => 'public',
        'allowed_groups' => '',
        'title'          => '__COMMON__',
        'description'    => $db->escape_string($lang->af_advancedgallery_common_album_desc ?? 'Сюда попадают загрузки пользователей без личных альбомов.'),
        'cover_media_id' => 0,
        'sort_mode'      => 'date_desc',
        'created_at'     => TIME_NOW,
        'updated_at'     => TIME_NOW,
    ]);

    return (int)$db->insert_id();
}

function ag_user_has_any_album(int $uid): bool
{
    global $db;
    if ($uid <= 0) return false;

    $cnt = (int)$db->fetch_field(
        $db->simple_select('af_gallery_albums', 'COUNT(*) AS cnt', "uid_owner='{$uid}'"),
        'cnt'
    );
    return $cnt > 0;
}

function ag_build_upload_album_field(int $uid, int $preferredAlbumId = 0): string
{
    global $db, $lang;

    if ($uid <= 0) {
        return '';
    }

    // Гарантируем дефолтный альбом
    $defaultId = ag_get_default_album_id($uid, true);

    // Если пришёл preferredAlbumId — используем его, но только если он реально принадлежит юзеру
    $selectedId = 0; // 0 = default (UX)
    if ($preferredAlbumId > 0) {
        $album = ag_get_album($preferredAlbumId);
        if ($album && (int)$album['uid_owner'] === $uid) {
            $selectedId = $preferredAlbumId;
        }
    }

    $options = '';

    // 0 = default (виртуальное UX-значение)
    $defaultTitle = '';
    if ($defaultId > 0) {
        $d = $db->fetch_array($db->simple_select('af_gallery_albums', 'title', "id='{$defaultId}'", ['limit' => 1]));
        $defaultTitle = (string)($d['title'] ?? '');
    }
    $defaultLabel = $defaultTitle !== ''
        ? (htmlspecialchars_uni($lang->af_advancedgallery_album_default ?? 'По умолчанию') . ' — ' . htmlspecialchars_uni($defaultTitle))
        : htmlspecialchars_uni($lang->af_advancedgallery_album_default ?? 'По умолчанию');

    $selDefault = ($selectedId === 0) ? ' selected="selected"' : '';
    $options .= '<option value="0"'.$selDefault.'>'.$defaultLabel.'</option>';

    // Provider albums cannot receive a local/legacy URL upload.
    $ordinary = ag_system_album_schema_available() ? " AND (system_key IS NULL OR LEFT(system_key,9)<>'provider_')" : '';
    // Пользовательские альбомы (включая дефолтный как обычную опцию — но мы его не дублируем)
    $q = $db->simple_select('af_gallery_albums', 'id,title', "uid_owner='{$uid}'".$ordinary, [
        'order_by'  => 'created_at',
        'order_dir' => 'DESC',
    ]);
    while ($a = $db->fetch_array($q)) {
        $aid = (int)$a['id'];
        if ($aid <= 0) {
            continue;
        }
        if ($aid === $defaultId) {
            // дефолтный уже представлен пунктом "0 (По умолчанию — ...)"
            continue;
        }

        $sel = ($selectedId === $aid) ? ' selected="selected"' : '';
        $options .= '<option value="'.$aid.'"'.$sel.'>'.htmlspecialchars_uni((string)$a['title']).'</option>';
    }

    return '<div class="ag-field">'
        .'<label for="ag_album_id">'.htmlspecialchars_uni($lang->af_advancedgallery_upload_album ?? 'Альбом для загрузки').'</label>'
        .'<select name="album_id" id="ag_album_id">'.$options.'</select>'
        .'</div>';
}

function ag_album_media_count(int $albumId): int
{
    global $db;

    $p = TABLE_PREFIX;
    $sql = "SELECT COUNT(*) AS cnt
            FROM {$p}af_gallery_album_media am
            INNER JOIN {$p}af_gallery_media m ON m.id=am.media_id
            WHERE am.album_id='".(int)$albumId."'";

    return (int)$db->fetch_field($db->write_query($sql), 'cnt');
}


function ag_album_cover_url(array $albumRow): string
{
    global $db, $mybb;

    $albumId = (int)($albumRow['id'] ?? 0);
    $coverId = (int)($albumRow['cover_media_id'] ?? 0);

    // 1) если есть явная обложка — используем её
    if ($coverId > 0) {
        $media = $db->fetch_array($db->simple_select('af_gallery_media', '*', "id='{$coverId}'", ['limit' => 1]));
        if ($media) {
            $canView = $media['status'] === 'approved'
                || (int)$media['uid_owner'] === (int)$mybb->user['uid']
                || ag_can_moderate();
            if ($canView) {
                return ag_media_thumb_url($media);
            }
        }
    }

    // 2) авто-превью: берём последнюю медию из альбома
    if ($albumId > 0) {
        $extraStatus = '';
        $viewerUid = (int)$mybb->user['uid'];
        $isOwner = ((int)($albumRow['uid_owner'] ?? 0) === $viewerUid);
        $canSeeUnapproved = (ag_can_moderate() || $isOwner);

        if (!$canSeeUnapproved) {
            $extraStatus = " AND m.status='approved'";
        }

        $p = TABLE_PREFIX;
        $sql = "SELECT m.* FROM {$p}af_gallery_album_media am
                INNER JOIN {$p}af_gallery_media m ON m.id=am.media_id
                WHERE am.album_id='{$albumId}'{$extraStatus}
                ORDER BY m.created_at DESC
                LIMIT 1";
        $m = $db->fetch_array($db->write_query($sql));
        if ($m) {
            return ag_media_thumb_url($m);
        }
    }

    return ag_placeholder_thumb_url('Album');
}

function ag_album_autoset_cover_if_empty(int $albumId, int $mediaId): void
{
    global $db;

    if ($albumId <= 0 || $mediaId <= 0) {
        return;
    }

    // обновляем обложку только если:
    // - у альбома нет cover_media_id
    // - это дефолтный альбом (is_default=1)
    $album = $db->fetch_array($db->simple_select('af_gallery_albums', 'id,cover_media_id,is_default', "id='{$albumId}'", ['limit' => 1]));
    if (!$album) {
        return;
    }

    if ((int)($album['cover_media_id'] ?? 0) !== 0) {
        return;
    }

    if ((int)($album['is_default'] ?? 0) !== 1) {
        return;
    }

    $db->update_query('af_gallery_albums', [
        'cover_media_id' => $mediaId,
        'updated_at'     => TIME_NOW,
    ], "id='{$albumId}'");
}

function ag_can_view_album(array $albumRow): bool
{
    global $mybb;

    $uid = (int)$mybb->user['uid'];
    if ((int)$albumRow['uid_owner'] === $uid) {
        return true;
    }
    if (ag_can_moderate()) {
        return true;
    }

    if (ag_is_system_album($albumRow)) return false;

    $visibility = (string)$albumRow['visibility'];
    if ($visibility === 'public') {
        return true;
    }
    if ($visibility === 'registered') {
        return $uid > 0;
    }
    if ($visibility === 'private') {
        return false;
    }
    if ($visibility === 'groups') {
        $allowed = array_filter(array_map('trim', explode(',', (string)$albumRow['allowed_groups'])));
        $allowed = array_map('intval', $allowed);
        return ag_user_in_groups($allowed);
    }

    return false;
}

function ag_can_manage_albums(): bool
{
    global $mybb;
    return (int)$mybb->user['uid'] > 0 && ag_can_upload();
}

function ag_can_manage_album(array $albumRow): bool
{
    global $mybb;
    return ag_can_moderate() || (int)$albumRow['uid_owner'] === (int)$mybb->user['uid'];
}

function ag_enforce_album_limits(int $uid): void
{
    global $db, $lang;

    $limit = (int)af_ag_get_setting('max_albums', 20);
    if ($limit <= 0) {
        return;
    }

    $ordinary = ag_system_album_schema_available() ? " AND system_key IS NULL" : "";
    $count = (int)$db->fetch_field(
        $db->simple_select('af_gallery_albums', 'COUNT(*) AS cnt', "uid_owner='{$uid}'".$ordinary),
        'cnt'
    );
    if ($count >= $limit) {
        error($lang->af_advancedgallery_limit_albums_reached ?? 'Album limit reached.');
    }
}

function ag_enforce_media_limits(int $albumId): void
{
    global $lang;

    $limit = (int)af_ag_get_setting('max_media_per_album', 200);
    if ($limit <= 0) {
        return;
    }

    $count = ag_album_media_count($albumId);
    if ($count >= $limit) {
        error($lang->af_advancedgallery_limit_media_reached ?? 'Media limit reached.');
    }
}

/* -------------------- PERMISSIONS -------------------- */

function ag_get_user_groups(): array
{
    global $mybb;
    $groups = [];
    $groups[] = (int)$mybb->user['usergroup'];
    if (!empty($mybb->user['additionalgroups'])) {
        $extra = array_filter(array_map('trim', explode(',', $mybb->user['additionalgroups'])));
        foreach ($extra as $gid) {
            $groups[] = (int)$gid;
        }
    }
    return array_unique($groups);
}

function ag_groups_from_setting(string $key): array
{
    global $mybb;

    // Поддержка двух вариантов ключей:
    // 1) короткий: can_upload_groups
    // 2) полный:  af_advancedgallery_can_upload_groups  (если вдруг кто-то так передал)
    $raw = '';

    // если передали полный ключ — читаем напрямую
    if ($key !== '' && strpos($key, 'af_'.AF_AG_ID.'_') === 0) {
        $raw = (string)($mybb->settings[$key] ?? '');
    } else {
        // иначе — читаем через наш хелпер (он сам добавит префикс)
        $raw = (string)af_ag_get_setting($key, '');
    }

    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }

    $items = array_filter(array_map('trim', explode(',', $raw)));
    return array_values(array_unique(array_map('intval', $items)));
}

function ag_user_in_groups(array $allowed): bool
{
    if (empty($allowed)) {
        return false;
    }
    $userGroups = ag_get_user_groups();
    foreach ($userGroups as $gid) {
        if (in_array((int)$gid, $allowed, true)) {
            return true;
        }
    }
    return false;
}

function ag_can_view(): bool
{
    global $mybb;
    return !empty($mybb->settings['af_advancedgallery_enabled']);
}

function ag_can_upload(): bool
{
    global $mybb;

    // гости — нет
    if ((int)$mybb->user['uid'] <= 0) {
        return false;
    }

    // если список групп не задан — разрешаем всем зарегистрированным
    $allowed = ag_groups_from_setting('can_upload_groups');
    if (empty($allowed)) {
        return true;
    }

    return ag_user_in_groups($allowed);
}

function ag_can_moderate(): bool
{
    $allowed = ag_groups_from_setting('can_moderate_groups');
    if (empty($allowed)) {
        return false;
    }
    return ag_user_in_groups($allowed);
}

function ag_is_autoapprove(): bool
{
    $allowed = ag_groups_from_setting('autoapprove_groups');
    if (empty($allowed)) {
        return false;
    }
    return ag_user_in_groups($allowed);
}

function ag_remote_enabled(): bool
{
    global $mybb;
    return !empty($mybb->settings['af_advancedgallery_remote_enabled']);
}

function ag_can_delete_media(array $media): bool
{
    global $mybb;
    if (ag_can_moderate()) {
        return true;
    }
    return (int)$media['uid_owner'] === (int)$mybb->user['uid'];
}

function ag_is_frontend(): bool
{
    if (defined('IN_ADMINCP') && IN_ADMINCP) {
        return false;
    }

    if (defined('THIS_SCRIPT')) {
        $s = (string)THIS_SCRIPT;
        if ($s === 'modcp.php') {
            return false;
        }
    }

    return true;
}

function ag_page_has_editor(string $page): bool
{
    if (stripos($page, 'bbcodes_sceditor.js') !== false) {
        return true;
    }
    if (stripos($page, 'sceditor') !== false && stripos($page, 'toolbar') !== false) {
        return true;
    }
    if (stripos($page, '/rin/') !== false && stripos($page, 'editor') !== false) {
        return true;
    }
    return false;
}

function ag_placeholder_thumb_url(string $label = 'Media'): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300">'
        .'<rect width="100%" height="100%" fill="#f2f2f2"/>'
        .'<text x="50%" y="50%" font-size="20" text-anchor="middle" fill="#999" dy=".3em">'
        .htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        .'</text>'
        .'</svg>';
    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

function ag_media_thumb_url(array $media): string
{
    global $mybb;

    if (($media['type'] ?? '') === 'remote') {
        $thumb = (string)($media['thumb_path'] ?? '');
        if (preg_match('~^https?://~i', $thumb)) {
            return $thumb;
        }
        if (ag_media_is_direct_image($media)) {
            return (string)($media['remote_url'] ?? '');
        }
        return ag_placeholder_thumb_url('Media');
    }

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    $thumbRel = (string)($media['thumb_path'] ?? '');
    if ($thumbRel === '') {
        $thumbRel = (string)($media['storage_path'] ?? '');
    }
    if ($thumbRel === '') {
        return ag_placeholder_thumb_url('Media');
    }
    return $bburl . '/' . ltrim($thumbRel, '/');
}

function ag_media_is_direct_image(array $media): bool
{
    if (($media['type'] ?? '') !== 'remote') {
        return true;
    }
    $provider = (string)($media['provider'] ?? '');
    if (ag_managed_external_image($media)) return true;
    if (in_array($provider, ['direct', 'imgur', 'giphy', 'discord'], true)) {
        return ag_remote_is_image_url((string)($media['remote_url'] ?? ''));
    }
    return false;
}

function ag_media_bbcode(array $media, string $fallbackUrl): string
{
    $url = $fallbackUrl;
    if (($media['type'] ?? '') === 'remote') {
        $url = (string)($media['remote_url'] ?? $fallbackUrl);
    }
    if (ag_media_is_direct_image($media)) {
        return '[img]'.$url.'[/img]';
    }
    return '[url='.$url.']'.$url.'[/url]';
}

function ag_render_media_view(array $media, string $fallbackUrl): string
{
    $title = htmlspecialchars_uni((string)($media['title'] ?? ''));

    if (($media['type'] ?? '') === 'local') {
        $src = htmlspecialchars_uni($fallbackUrl);
        return '<img src="'.$src.'" alt="'.$title.'" />';
    }

    $provider = (string)($media['provider'] ?? '');
    $embed = (string)($media['embed_html'] ?? '');
    if (in_array($provider, ['youtube', 'vimeo'], true) && $embed !== '') {
        return $embed;
    }

    $remoteUrl = (string)($media['remote_url'] ?? '');
    $remoteEsc = htmlspecialchars_uni($remoteUrl);
    if (ag_media_is_direct_image($media)) {
        return '<img src="'.$remoteEsc.'" alt="'.$title.'" />';
    }

    $thumb = ag_media_thumb_url($media);
    $thumbEsc = htmlspecialchars_uni($thumb);
    $thumbHtml = '';
    if ($thumb !== '' && strpos($thumb, 'data:image/svg+xml') !== 0) {
        $thumbHtml = '<img src="'.$thumbEsc.'" alt="'.$title.'" />';
    }

    return '<a href="'.$remoteEsc.'" target="_blank" rel="noopener">'.$thumbHtml.$remoteEsc.'</a>';
}

function ag_remote_normalize_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    $url = preg_replace('~[\s\x00-\x1F\x7F]+~u', '', $url);
    if ($url === '') {
        return '';
    }

    $max = (int)af_ag_get_setting('remote_max_url_len', 500);
    if ($max > 0 && strlen($url) > $max) {
        return '';
    }

    $parts = @parse_url($url);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower($parts['scheme'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }
    if (empty($parts['host'])) {
        return '';
    }

    return $url;
}

function ag_remote_is_domain_allowed(string $host): bool
{
    $host = strtolower(trim($host, ". \t\n\r\0\x0B"));
    if ($host === '') {
        return false;
    }

    $raw = trim((string)af_ag_get_setting('remote_whitelist_domains', ''));
    $domains = [];

    if ($raw !== '') {
        // Пользовательский whitelist (по одному в строке). Поддержка:
        // - домен
        // - URL (берем host)
        $lines = preg_split('~\r\n|\r|\n~', $raw);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim((string)$line);
                if ($line === '') {
                    continue;
                }

                $line = preg_replace('~[\s\x00-\x1F\x7F]+~u', '', $line);
                $line = trim($line);

                // Если дали URL — вытащим host
                if (preg_match('~^https?://~i', $line)) {
                    $p = @parse_url($line);
                    $h = strtolower((string)($p['host'] ?? ''));
                    $h = trim($h, ". \t\n\r\0\x0B");
                    if ($h !== '') {
                        $domains[] = $h;
                    }
                    continue;
                }

                // Иначе считаем доменом/хостом
                $line = strtolower($line);
                $line = trim($line, ". \t\n\r\0\x0B");
                if ($line !== '') {
                    $domains[] = $line;
                }
            }
        }
    } else {
        // Встроенный whitelist (если настройка пустая)
        $domains = [
            // видео
            'youtube.com',
            'youtu.be',
            'vimeo.com',

            // старые
            'imgur.com',
            'i.imgur.com',
            'giphy.com',
            'media.giphy.com',
            'cdn.discordapp.com',
            'media.discordapp.net',

            // === NEW: image hosts ===
            // imgbb / ibb
            'imgbb.com',
            'i.ibb.co',

            // imagebam (у них часто картинки на *.imagebam.com или на imagebam.com)
            'imagebam.com',

            // iimg.su (часто прямые картинки там же)
            'iimg.su',

            // postimages (картинки могут быть на i.postimg.cc / postimg.cc / postimages.org)
            'postimages.org',
            'postimg.cc',
            'i.postimg.cc',

            // imgbox (картинки бывают на i.imgbox.com)
            'imgbox.com',
            'i.imgbox.com',
        ];
    }

    // Подстраховка от дублей
    $domains = array_values(array_unique(array_filter($domains)));

    foreach ($domains as $domain) {
        $domain = strtolower(trim((string)$domain, ". \t\n\r\0\x0B"));
        if ($domain === '') {
            continue;
        }

        if ($host === $domain) {
            return true;
        }

        // Разрешаем поддомены: xxx.domain.tld
        if (strlen($host) > strlen($domain) && substr($host, -strlen('.' . $domain)) === '.' . $domain) {
            return true;
        }
    }

    return false;
}

function ag_remote_is_image_url(string $url): bool
{
    $parts = @parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    $path = (string)($parts['path'] ?? '');
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === '') {
        return false;
    }
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
}

function ag_remote_extract_youtube_id(array $parts): string
{
    $host = strtolower($parts['host'] ?? '');
    $path = (string)($parts['path'] ?? '');
    $query = (string)($parts['query'] ?? '');

    if ($host === 'youtu.be') {
        $id = trim($path, '/');
        if ($id !== '') {
            return $id;
        }
    }

    if (strpos($host, 'youtube.com') !== false) {
        if ($query !== '') {
            parse_str($query, $vars);
            if (!empty($vars['v'])) {
                return (string)$vars['v'];
            }
        }
        if (preg_match('~^/(embed|shorts)/([^/?]+)~', $path, $m)) {
            return (string)$m[2];
        }
    }

    return '';
}

function ag_remote_extract_vimeo_id(array $parts): string
{
    $path = (string)($parts['path'] ?? '');
    if (preg_match('~/(\\d+)(?:$|/)~', $path, $m)) {
        return (string)$m[1];
    }
    return '';
}

function ag_remote_build_embed(string $provider, string $id): array
{
    if ($provider === 'youtube') {
        $safeId = preg_replace('~[^a-zA-Z0-9_-]~', '', $id);
        if ($safeId === '') {
            return ['embed' => '', 'thumb' => ''];
        }
        $src = 'https://www.youtube.com/embed/'.$safeId;
        $thumb = 'https://i.ytimg.com/vi/'.$safeId.'/hqdefault.jpg';
        $embed = '<iframe class="ag-embed" width="560" height="315" src="'
            .htmlspecialchars_uni($src)
            .'" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>';
        return ['embed' => $embed, 'thumb' => $thumb];
    }
    if ($provider === 'vimeo') {
        $safeId = preg_replace('~[^0-9]~', '', $id);
        if ($safeId === '') {
            return ['embed' => '', 'thumb' => ''];
        }
        $src = 'https://player.vimeo.com/video/'.$safeId;
        $embed = '<iframe class="ag-embed" width="560" height="315" src="'
            .htmlspecialchars_uni($src)
            .'" title="Vimeo video player" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>';
        return ['embed' => $embed, 'thumb' => ''];
    }
    return ['embed' => '', 'thumb' => ''];
}

function ag_remote_resolve_url(string $url): ?array
{
    $parts = @parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $host = strtolower($parts['host'] ?? '');
    $path = (string)($parts['path'] ?? '');
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    $isImage = $ext !== '' && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    $videoExt = in_array($ext, ['mp4', 'webm'], true) ? $ext : '';

    if (strpos($host, 'youtube.com') !== false || $host === 'youtu.be') {
        $id = ag_remote_extract_youtube_id($parts);
        if ($id === '') {
            return null;
        }
        $embed = ag_remote_build_embed('youtube', $id);
        return [
            'provider' => 'youtube',
            'embed_html' => $embed['embed'],
            'thumb_url' => $embed['thumb'],
            'is_direct_image' => false,
            'ext' => '',
        ];
    }

    if (strpos($host, 'vimeo.com') !== false) {
        $id = ag_remote_extract_vimeo_id($parts);
        if ($id === '') {
            return null;
        }
        $embed = ag_remote_build_embed('vimeo', $id);
        return [
            'provider' => 'vimeo',
            'embed_html' => $embed['embed'],
            'thumb_url' => $embed['thumb'],
            'is_direct_image' => false,
            'ext' => '',
        ];
    }

    if (strpos($host, 'imgur.com') !== false) {
        if ($isImage) {
            return [
                'provider' => 'imgur',
                'embed_html' => '',
                'thumb_url' => '',
                'is_direct_image' => true,
                'ext' => $ext,
            ];
        }
        return null;
    }

    if (strpos($host, 'giphy.com') !== false) {
        return [
            'provider' => 'giphy',
            'embed_html' => '',
            'thumb_url' => '',
            'is_direct_image' => $isImage,
            'ext' => $isImage ? $ext : ($videoExt !== '' ? $videoExt : ''),
        ];
    }

    if (strpos($host, 'discordapp.com') !== false || strpos($host, 'discordapp.net') !== false) {
        return [
            'provider' => 'discord',
            'embed_html' => '',
            'thumb_url' => '',
            'is_direct_image' => $isImage,
            'ext' => $isImage ? $ext : ($videoExt !== '' ? $videoExt : ''),
        ];
    }

    if ($isImage) {
        return [
            'provider' => 'direct',
            'embed_html' => '',
            'thumb_url' => '',
            'is_direct_image' => true,
            'ext' => $ext,
        ];
    }

    return null;
}

/* -------------------- FILE HELPERS -------------------- */

function af_ag_resolve_upload_path(): string
{
    global $mybb;
    $uploadspath = (string)($mybb->settings['uploadspath'] ?? 'uploads');
    if ($uploadspath === '') {
        $uploadspath = 'uploads';
    }

    if ($uploadspath[0] !== '/' && !preg_match('~^[A-Za-z]:\\\\~', $uploadspath)) {
        $uploadspath = rtrim(MYBB_ROOT, '/\\') . '/' . ltrim($uploadspath, '/\\');
    }

    return rtrim($uploadspath, '/\\');
}

function af_ag_relpath(string $absPath): string
{
    $root = rtrim(MYBB_ROOT, '/\\') . '/';
    if (strpos($absPath, $root) === 0) {
        return ltrim(substr($absPath, strlen($root)), '/\\');
    }
    return $absPath;
}

function af_ag_abs_path(string $path): string
{
    if ($path === '') {
        return '';
    }
    if ($path[0] === '/' || preg_match('~^[A-Za-z]:\\\\~', $path)) {
        return $path;
    }
    return rtrim(MYBB_ROOT, '/\\') . '/' . ltrim($path, '/\\');
}

function ag_make_thumb(string $src, string $dst, int $w, int $h): string
{
    $info = @getimagesize($src);
    if (!$info) {
        return $dst;
    }

    // Ensure destination directory exists
    $dstDir = dirname($dst);
    if (!is_dir($dstDir)) {
        @mkdir($dstDir, 0755, true);
    }

    $mime = (string)($info['mime'] ?? '');
    $srcW = (int)($info[0] ?? 0);
    $srcH = (int)($info[1] ?? 0);

    if ($srcW <= 0 || $srcH <= 0 || $w <= 0 || $h <= 0) {
        return $dst;
    }

    $create = null;
    $save = null;

    switch ($mime) {
        case 'image/jpeg':
            $create = 'imagecreatefromjpeg';
            $save = 'imagejpeg';
            break;

        case 'image/png':
            $create = 'imagecreatefrompng';
            $save = 'imagepng';
            break;

        case 'image/gif':
            $create = 'imagecreatefromgif';
            $save = 'imagegif';
            break;

        case 'image/webp':
            if (function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
                $create = 'imagecreatefromwebp';
                $save = 'imagewebp';
            } else {
                // Fallback: decode via imagecreatefromstring and save as jpg
                $create = 'imagecreatefromstring';
                $save = 'imagejpeg';
                $dst = preg_replace('~\.webp$~i', '.jpg', $dst);
            }
            break;

        default:
            // Last resort: try to decode
            $create = 'imagecreatefromstring';
            $save = 'imagejpeg';
            break;
    }

    if (!$create || (!function_exists($create) && $create !== 'imagecreatefromstring')) {
        return $dst;
    }

    if ($create === 'imagecreatefromstring') {
        $srcData = @file_get_contents($src);
        $srcImg = ($srcData !== false) ? @imagecreatefromstring($srcData) : false;
    } else {
        $srcImg = @$create($src);
    }

    if (!$srcImg) {
        return $dst;
    }

    // Cover-crop math
    $ratio = max($w / $srcW, $h / $srcH);
    $newW = (int)ceil($srcW * $ratio);
    $newH = (int)ceil($srcH * $ratio);

    $dstImg = imagecreatetruecolor($w, $h);

    // Preserve alpha for png/gif/webp
    if ($mime === 'image/png' || $mime === 'image/gif' || $mime === 'image/webp') {
        imagealphablending($dstImg, false);
        imagesavealpha($dstImg, true);
        $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
        imagefilledrectangle($dstImg, 0, 0, $w, $h, $transparent);
    }

    // Center crop offsets
    $dstX = (int)floor(($w - $newW) / 2);
    $dstY = (int)floor(($h - $newH) / 2);

    // One-step resample directly into destination
    imagecopyresampled(
        $dstImg,
        $srcImg,
        $dstX,
        $dstY,
        0,
        0,
        $newW,
        $newH,
        $srcW,
        $srcH
    );

    // Save
    if ($save === 'imagejpeg') {
        @imagejpeg($dstImg, $dst, 90);
    } elseif ($save === 'imagepng') {
        @imagepng($dstImg, $dst);
    } elseif ($save === 'imagegif') {
        @imagegif($dstImg, $dst);
    } elseif ($save === 'imagewebp') {
        @imagewebp($dstImg, $dst, 90);
    }

    // GD objects are released on scope exit (imagedestroy is deprecated in PHP 8.5).

    return $dst;
}
