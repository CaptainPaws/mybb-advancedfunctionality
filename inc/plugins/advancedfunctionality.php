<?php
/**
 * Advanced functionality — экосистема внутренних аддонов
 * MyBB 1.8.x, PHP 8.0–8.5
 *
 * Добавлено:
 *  - Автогенерация языковых файлов RU/EN (фронт и админ) для ядра и внутренних аддонов.
 *  - Синхронизация языков аддонов по описанию в manifest.php['lang'].
 */

if (!defined('IN_MYBB')) { die('No direct access'); }


define('AF_PLUGIN_ID', 'advancedfunctionality');
define('AF_BASE', MYBB_ROOT.'inc/plugins/'.AF_PLUGIN_ID.'/');
define('AF_ADDONS', AF_BASE.'addons/');
define('AF_ADMIN', AF_BASE.'admin/');
define('AF_ASSETS', AF_BASE.'assets/');
define('AF_CACHE',  AF_BASE.'cache/');
define('AF_ADMIN_PROXY_DIR', MYBB_ROOT.'admin/modules/'.AF_PLUGIN_ID.'/');
define('AF_ADMIN_PROXY', AF_ADMIN_PROXY_DIR.'index.php');
define('AF_SETTINGS_FILE', MYBB_ROOT.'inc/settings.php');
define('AF_GATEWAY_STUB', AF_BASE.'gateway_stub.php');
// Runtime файл в КОРНЕ форума
define('AF_GATEWAY_RUNTIME', MYBB_ROOT.'advancedfunctionality_gateway.php');
define('AF_THEME_STYLESHEETS_TABLE', 'af_theme_stylesheets');
define('AF_THEME_BUNDLE_ADDON_ID', '__af_bundle__');
define('AF_THEME_BUNDLE_LOGICAL_ID', 'advancedstyles');
define('AF_THEME_BUNDLE_NAME', 'advancedstyles.css');

require_once AF_BASE.'config/store.php';
require_once AF_BASE.'tasks.php';
require_once AF_BASE.'post-sync.php';



// Папки языков (ядро)
define('AF_LANG_BASE', MYBB_ROOT.'inc/languages/');
define('AF_LANG_EN', AF_LANG_BASE.'english/');
define('AF_LANG_EN_ADMIN', AF_LANG_EN.'admin/');
define('AF_LANG_RU', AF_LANG_BASE.'russian/');
define('AF_LANG_RU_ADMIN', AF_LANG_RU.'admin/');


/* ========================= INFO ========================= */
function advancedfunctionality_info()
{
    return [
        'name'          => 'Advanced functionality',
        'description'   => 'Экосистема внутренних аддонов: единая точка включения/отключения и параметры.',
        'website'       => '',
        'author'        => 'CaptainPaws',
        'authorsite'    => 'https://github.com/CaptainPaws',
        'version'       => '1.3.1',
        'compatibility' => '18*',
        'codename'      => AF_PLUGIN_ID
    ];
}

function advancedfunctionality_is_installed()
{
    global $db;
    $query = $db->simple_select('settinggroups', 'gid', "name='af_core'", ['limit' => 1]);
    return (bool)$db->fetch_field($query, 'gid');
}

function advancedfunctionality_install()
{
    global $db;
    AF_Config_Store::installArchive($db);
    // ВАЖНО: никаких $lang->load() ДО записи файлов языков.

    // 1) Папки плагина + языковые каталоги
    af_ensure_scaffold(/*force_refresh*/ false);

    // 2) Сразу пишем языковые файлы ядра (EN/RU, front/admin)
    af_ensure_core_languages(true);

    // 3) Настройки ядра
    $gid = af_ensure_settinggroup('af_core', 'Advanced functionality', 'Основные настройки экосистемы аддонов');
    af_ensure_setting('af_core', 'af_core_admin_link', 'Ссылка в админке', 'Показывать пункт "Расширенный функционал" в меню Конфигурация.', 'yesno', '1', 1);
    af_install_acp_theme_setting();
    af_install_post_sync_setting();
    rebuild_settings();

    // 3.1) Инфраструктура theme stylesheets для AF-аддонов
    af_theme_stylesheets_install_schema(true);

    // 4) Прокси-модуль ACP (чтобы модуль сразу открывался)
    af_write_admin_proxy();

    // 5) Первичная синхронизация языков уже лежащих аддонов (если есть)
    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        af_sync_addon_languages($meta, true);
    }
    af_run_lifecycle_theme_stylesheet_sync('install');

    // 6) Gateway runtime (в корень форума)
    af_ensure_gateway_runtime(true);

    // 7) Служебный кэш
    af_write_cache('installed_at', (string)TIME_NOW);
    if (defined('IN_ADMINCP') && IN_ADMINCP) {
        require_once AF_ADMIN.'environment.php';
        try {
            AF_Admin_Environment::rememberInstallation();
        } catch (Throwable $error) {
            af_store_addon_lifecycle_diagnostic(AF_PLUGIN_ID, 'install', 'environment_baseline', $error);
        }
    }
}


/**
 * ЕДИНСТВЕННАЯ версия activate() — объединяет обе логики:
 * - пересборка папок/роутера
 * - обновление языков ядра и аддонов
 * - запись last_activation
 */
function advancedfunctionality_activate()
{
    global $db;
    AF_Config_Store::installArchive($db);
    // Refresh the AF-owned generated router; foreign routers are preserved.
    af_ensure_scaffold(false);

    // Языки ядра можно обновлять безопасно
    af_ensure_core_languages(true);

    // Языки аддонов синхронизируем
    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        af_sync_addon_languages($meta, true);
    }

    // Core activation can run through MyBB's plugin page. Keep an unprepared
    // ATF out of the template and Studio writes until its owner route is used.
    $skip = [];
    if (af_is_addon_enabled('adaptivethemeframework')) {
        try {
            $atf = AF_Admin::addonBootstrap('adaptivethemeframework');
            if (!$atf || !is_readable($atf)) throw new RuntimeException('ATF_BOOTSTRAP_UNAVAILABLE');
            require_once $atf;
            af_atf_prepare_template_storage(false);
        } catch (Throwable $error) {
            $skip[] = 'adaptivethemeframework';
            af_store_addon_lifecycle_diagnostic('adaptivethemeframework', 'activate', 'template_storage_preflight', $error);
        }
    }

    // Шаблоны аддонов -> в БД (master templates)
    af_sync_all_addon_templates(true, $skip);
    af_run_lifecycle_theme_stylesheet_sync('activate');

    // Шлюз: обновляем runtime в корне форума из stub
    af_ensure_gateway_runtime(true);

    if (!$skip && af_is_addon_enabled('adaptivethemeframework')) {
        $atf = AF_Admin::addonBootstrap('adaptivethemeframework');
        if ($atf && is_readable($atf)) {
            require_once $atf;
            if (!af_atf_studio_install_schema()) {
                af_store_addon_lifecycle_diagnostic('adaptivethemeframework', 'activate', 'studio_schema',
                    new RuntimeException('ATF_SCHEMA_INVALID'));
            }
        }
    }

    af_finish_core_task_operation('activate');

    // Кэш
    af_write_cache('last_activation', (string)TIME_NOW);

    // сбрасываем флаг "нужно обновить"
    @file_put_contents(AF_CACHE.'needs_refresh.txt', '0');
}




function advancedfunctionality_uninstall()
{
    global $db;
    af_finish_core_task_operation('uninstall');

    $gid = af_find_gid('af_core');
    if ($gid) {
        $db->delete_query('settings', "gid='".(int)$gid."'");
        $db->delete_query('settinggroups', "gid='".(int)$gid."'");
        rebuild_settings();
    }

    // Сносим admin/modules/advancedfunctionality полностью (и proxy, и meta)
    $adminAbs = af_admin_absdir();
    $modDir   = rtrim($adminAbs,'/').'/modules/'.AF_PLUGIN_ID;

    if (is_dir($modDir)) {
        // безопасное рекурсивное удаление
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($modDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($modDir);
    }

    // Папки/языки/AF registry theme stylesheets не трогаем:
    // registry нужен для устойчивого восстановления интеграции после reinstall.
}


function advancedfunctionality_deactivate()
{
    // Retrofit guards into known legacy files even when deactivating directly
    // after uploading the new release.
    af_finish_core_task_operation('deactivate');
    af_write_cache('needs_refresh', '1');
}

/** Stop an unapproved destructive uninstall while owner storage contains rows. */
function af_require_empty_addon_storage(string $addonId, array $tables): void
{
    global $db;
    foreach ($tables as $table) {
        if ($db->table_exists($table) && $db->fetch_array($db->simple_select($table, '*', '', ['limit' => 1]))) {
            throw new RuntimeException('AF_UNINSTALL_RETENTION_REQUIRED: ' . $addonId . '/' . $table);
        }
    }
}

/** MyBB 1.8.41 ignores lifecycle return values and otherwise flashes success. */
function af_finish_core_task_operation(string $operation): void
{
    global $plugins;
    $failure = AF_Task_Manager::failure(AF_Task_Manager::sync($operation));
    if ($failure === null) return;

    if (!defined('IN_ADMINCP') || !function_exists('flash_message') || !function_exists('admin_redirect')) {
        error_log('[AF tasks] '.$failure);
        return;
    }

    $GLOBALS['af_task_sync_report'] = [$operation, $failure];
    if ($operation === 'uninstall') {
        af_report_core_task_operation();
    } else {
        // MyBB accepts named hooks and commits its plugin cache before this fires.
        $plugins->add_hook('admin_config_plugins_'.$operation.'_commit', 'af_report_core_task_operation');
    }
}

function af_report_core_task_operation(): void
{
    global $lang;
    [$operation, $failure] = $GLOBALS['af_task_sync_report'];
    af_ensure_core_languages(true);
    $lang->load('advancedfunctionality');
    $prefix = match ($operation) {
        'activate' => $lang->af_task_plugin_active ?? 'AF is active. ',
        'deactivate' => $lang->af_task_plugin_inactive ?? 'AF is inactive. ',
        default => '',
    };
    $message = $lang->sprintf($lang->af_task_sync_failed ?? 'MyBB task synchronization failed ({1}).',
        htmlspecialchars_uni($failure));
    flash_message($prefix.$message, 'error');
    admin_redirect('index.php?module=config-plugins');
}

/* ========================= LANG LOAD ========================= */
function advancedfunctionality_load_lang()
{
    global $lang;
    if (!isset($lang->af)) {
        $lang->load('advancedfunctionality');
    }
    // В админке MyBB сам подхватывает admin/версию, но продублируем:
    if (defined('IN_ADMINCP')) {
        $lang->load('advancedfunctionality');
    }
}

/** Абсолютный путь к каталогу админки (устойчиво к кастомному имени папки) */
function af_admin_absdir(): string
{
    $root = rtrim(MYBB_ROOT, '/');

    if (defined('MYBB_ADMIN_DIR')) {
        $d = rtrim((string)MYBB_ADMIN_DIR, '/');
    } else {
        $d = 'admin';
    }
    if ($d === '' || $d === '.' || $d === '..') { $d = 'admin'; }

    // Абсолютный путь?
    if (isset($d[0]) && ($d[0] === '/' || preg_match('~^[A-Za-z]:[\\\\/]~', $d))) {
        return $d;
    }
    return $root.'/'.ltrim($d, '/');
}

function af_rebuild_and_reload_settings(): void
{
    global $mybb;
    $runtimeInternal = $mybb->settings['internal'] ?? null;

    // 1) Пересобрать inc/settings.php из БД
    rebuild_settings();

    // 2) Если включён OPcache — инвалидируем конкретный файл
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(AF_SETTINGS_FILE, /*force*/ true);
    }

    // 3) На всякий случай — сброс метаданных файла
    clearstatcache(true, AF_SETTINGS_FILE);

    // 4) Чистое чтение и заливка в рантайм
    $settings = null;
    /** @noinspection PhpIncludeInspection */
    require AF_SETTINGS_FILE;
    if (isset($settings) && is_array($settings)) {
        // MyBB adds this in inc/init.php; it is absent from inc/settings.php.
        if (is_array($runtimeInternal)) $settings['internal'] = $runtimeInternal;
        $mybb->settings = $settings;
    }
}


/* ===================== ВСПОМОГАТЕЛЬНЫЕ ====================== */
function af_front_ensure_header_bits(): void
{
    global $templates, $headerinclude, $header, $footer;

    if (!is_object($templates)) {
        return;
    }

    if (empty($headerinclude)) {
        eval('$headerinclude = "'.$templates->get('headerinclude').'";');
    }
    if (empty($header)) {
        eval('$header = "'.$templates->get('header').'";');
    }
    if (empty($footer)) {
        eval('$footer = "'.$templates->get('footer').'";');
    }
}

/**
 * Рендерит MyBB-строку с {$var} (и {$theme['x']}) через eval() и выводит как полный документ одним куском.
 * Используй это вместо "return '...{$headerinclude}...';"
 */
function af_front_output_template_string(string $pageTitle, string $templateString, array $vars = []): void
{
    global $mybb, $lang, $headerinclude, $header, $footer;

    af_front_ensure_header_bits();

    // Вбрасываем переменные в локальный scope для {$var}
    foreach ($vars as $k => $v) {
        if (is_string($k) && preg_match('~^[a-zA-Z_][a-zA-Z0-9_]*$~', $k)) {
            ${$k} = $v;
        }
    }

    // Безопасно готовим строку для eval
    $safe = str_replace(["\\", "\""], ["\\\\", "\\\""], $templateString);
    $safe = str_replace(["\r\n", "\r", "\n"], ["\\n", "", "\\n"], $safe);

    $content = '';
    eval('$content = "'.$safe.'";');

    // Если аддон уже вернул полный HTML-документ — просто отдаём
    if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<html') !== false) {
        output_page($content);
        exit;
    }

    $bbname = htmlspecialchars_uni((string)($mybb->settings['bbname'] ?? ''));
    $title  = htmlspecialchars_uni($pageTitle);

    $page = "<!DOCTYPE html>\n";
    $page .= "<html".(!empty($lang->settings['htmllang']) ? " lang=\"".htmlspecialchars_uni($lang->settings['htmllang'])."\"" : "").">\n";
    $page .= "<head>\n";
    $page .= "<title>{$title} - {$bbname}</title>\n";
    $page .= $headerinclude . "\n";
    $page .= "</head>\n<body>\n";
    $page .= $header . "\n";
    $page .= $content . "\n";
    $page .= $footer . "\n";
    $page .= "</body>\n</html>";

    output_page($page);
    exit;
}


/** Store a body-free lifecycle failure that survives the ACP redirect. */
function af_store_addon_lifecycle_diagnostic(string $addon, string $operation, string $stage, Throwable $error, array $context = []): array
{
    $safeMessage = str_replace(["\r", "\n"], ' ', $error->getMessage());
    $safeMessage = (string)preg_replace('~\b(password|passwd|pwd)\s*[=:]\s*[^\s;,]+~i', '$1=[redacted]', $safeMessage);
    $diagnostic = [
        'addon' => preg_replace('~[^a-z0-9_-]~i', '', $addon),
        'operation' => preg_replace('~[^a-z0-9_-]~i', '', $operation),
        'stage' => substr($stage, 0, 190),
        'exception' => get_class($error),
        'message' => substr($safeMessage, 0, 1000),
        'template_sid' => preg_match('~\[sid=(-?\d+)\]~', $stage, $match) ? (int)$match[1] : null,
        'recorded_at' => defined('TIME_NOW') ? TIME_NOW : time(),
    ];
    if ($diagnostic['addon'] === 'advancedcombatsystem') {
        foreach ([
            'schema_status' => '/\A[A-Z_]{1,40}\z/D',
            'migration' => '/\A[0-9]{3}_[a-z0-9_]{1,60}\z/D',
            'object' => '/\A[a-zA-Z0-9_]{1,64}\z/D',
            'error_id' => '/\A[a-f0-9]{32}\z/D',
        ] as $field => $pattern) {
            if (is_string($context[$field] ?? null) && preg_match($pattern, $context[$field])) {
                $diagnostic[$field] = $context[$field];
            }
        }
    }
    $path = AF_CACHE.'lifecycle_'.$diagnostic['addon'].'.json';
    @file_put_contents($path, json_encode($diagnostic, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $diagnostic;
}

function af_read_addon_lifecycle_diagnostic(string $addon): ?array
{
    $addon = preg_replace('~[^a-z0-9_-]~i', '', $addon);
    $json = @file_get_contents(AF_CACHE.'lifecycle_'.$addon.'.json');
    $value = is_string($json) ? json_decode($json, true) : null;
    return is_array($value) ? $value : null;
}

function af_clear_addon_lifecycle_diagnostic(string $addon): void
{
    $addon = preg_replace('~[^a-z0-9_-]~i', '', $addon);
    @unlink(AF_CACHE.'lifecycle_'.$addon.'.json');
}

function af_format_addon_lifecycle_diagnostic(array $diagnostic): string
{
    $addon = (string)($diagnostic['addon'] ?? 'Addon');
    $name = ['adaptivethemeframework' => 'ATF', 'advancedcombatsystem' => 'AdvancedCombatSystem'][$addon] ?? $addon;
    $operation = (string)($diagnostic['operation'] ?? 'enable');
    $action = in_array($operation, ['enable', 'activate'], true) ? 'activation' : $operation;
    if ($addon === 'advancedcombatsystem' && isset($diagnostic['error_id'])) {
        $message = $name.' lifecycle failed; operation: '.$operation
            .'; phase: '.($diagnostic['stage'] ?? 'unknown')
            .'; code: '.($diagnostic['message'] ?? 'unknown')
            .'; schema: '.($diagnostic['schema_status'] ?? 'NOT_CHECKED');
        foreach (['migration', 'object', 'error_id'] as $field) {
            if (isset($diagnostic[$field])) $message .= '; '.$field.': '.$diagnostic[$field];
        }
        return $message;
    }
    return $name.' '.$action.' failed; stage: '.($diagnostic['stage'] ?? 'unknown')
        .'; exception: '.($diagnostic['exception'] ?? 'unknown')
        .'; message: '.($diagnostic['message'] ?? 'unknown');
}

class AF_Admin
{
    private static ?string $taskSyncFailure = null;
    public static function dispatch()
    {
        global $mybb, $page, $lang;

        af_ensure_scaffold(false);
        af_ensure_core_languages(false);
        $lang->load('advancedfunctionality');

        $page->add_breadcrumb_item($lang->af_admin_title);

        $action = $mybb->get_input('af_action');
        $addon  = $mybb->get_input('addon');
        $view   = $mybb->get_input('af_view');

        if (($action === 'sync_theme_stylesheets' || strpos($action, 'theme_stylesheets_') === 0)
            && $mybb->request_method !== 'post') {
            flash_message($lang->af_lc_confirm_required, 'error');
            admin_redirect('index.php?module='.AF_PLUGIN_ID.'&af_view=theme_stylesheets');
        }

        if ($action === 'sync_theme_stylesheets') {
            verify_post_check($mybb->get_input('my_post_key'));
            $sync = af_sync_theme_stylesheets(false);
            flash_message(af_theme_stylesheets_action_message('sync_all', $sync, $lang), empty($sync['errors']) ? 'success' : 'error');
            admin_redirect('index.php?module='.AF_PLUGIN_ID.'&_='.TIME_NOW);
        }

        if (strpos((string)$action, 'theme_stylesheets_') === 0) {
            verify_post_check($mybb->get_input('my_post_key'));
            self::handleThemeStylesheetsAction($action, $addon);
        }

        require_once AF_ADMIN.'addon-lifecycle.php';
        if (in_array($action, ['enable', 'disable', 'upgrade', 'uninstall', 'repair'], true)) {
            AF_Admin_Lifecycle::handle($addon, $action);
        }

        if ($view === 'environment' && $mybb->get_input('environment_check') === 'yes') {
            AF_Admin_Environment::submit();
        }

        af_reload_settings_runtime();

        if ($view === 'theme_stylesheets') {
            $adminCssUrl = af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-theme-stylesheets-admin.css');
            if ($adminCssUrl !== '') {
                $page->extra_header .= '<link rel="stylesheet" href="'.htmlspecialchars_uni($adminCssUrl).'">';
            }
            $codeMirrorRoot = rtrim((string)MYBB_ADMIN_DIR, '/\\').'/jscripts/codemirror';
            if (is_file($codeMirrorRoot.'/lib/codemirror.js')) {
                $page->extra_header .= "\n<link rel=\"stylesheet\" href=\"./jscripts/codemirror/lib/codemirror.css?ver=1813\">\n";
                $page->extra_header .= "<link rel=\"stylesheet\" href=\"./jscripts/codemirror/addon/dialog/dialog-mybb.css?ver=1813\">\n";
                $page->extra_header .= "<script src=\"./jscripts/codemirror/lib/codemirror.js?ver=1813\"></script>\n";
                $page->extra_header .= "<script src=\"./jscripts/codemirror/mode/css/css.js?ver=1813\"></script>\n";
                $page->extra_header .= "<script src=\"./jscripts/codemirror/addon/dialog/dialog.js?ver=1813\"></script>\n";
                $page->extra_header .= "<script src=\"./jscripts/codemirror/addon/search/searchcursor.js?ver=1813\"></script>\n";
                $page->extra_header .= "<script src=\"./jscripts/codemirror/addon/search/search.js?ver=1821\"></script>\n";
                if (is_file($codeMirrorRoot.'/addon/edit/matchbrackets.js')) {
                    $page->extra_header .= '<script src="./jscripts/codemirror/addon/edit/matchbrackets.js?ver=1813"></script>';
                }
            }
        }

        $fastnewsLayout = null;
        if ($view === 'fastnews') {
            $ctrl = self::findAdminController($view);
            if ($ctrl && is_file($ctrl['path'])) {
                if (!empty($ctrl['bootstrap']) && is_file($ctrl['bootstrap'])) {
                    require_once $ctrl['bootstrap'];
                }
                require_once $ctrl['path'];
                $fastnewsLayout = AF_Admin_Fastnews::prepareLayout();
            }
        }

        $atfTab = $mybb->get_input('atf_tab');
        if ($view === 'adaptivethemeframework' && in_array($atfTab,['studio_v1','studio_package_download'],true)) {
            $ctrl = self::findAdminController($view);
            if ($ctrl && is_file($ctrl['path'])) {
                if (!empty($ctrl['bootstrap']) && is_file($ctrl['bootstrap'])) require_once $ctrl['bootstrap'];
                require_once $ctrl['path'];
                if ($atfTab === 'studio_package_download') AF_Admin_Adaptivethemeframework::studioPackageDownload();
                AF_Admin_Adaptivethemeframework::studioResponse();
            }
        }

        if ($view === '' || $view === 'lifecycle_confirm') {
            $url = af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-lifecycle-admin.css');
            $page->extra_header .= '<link rel="stylesheet" href="'.htmlspecialchars_uni($url).'">';
        }

        require_once AF_ADMIN.'ui.php';
        if ($view === '' || $view === 'lifecycle_confirm') {
            AF_Admin_UI::catalogAssets();
        }
        $page->output_header($lang->af_admin_title);

        if ($view === 'lifecycle_confirm') {
            AF_Admin_Lifecycle::confirmation($addon, $mybb->get_input('operation'));
        } elseif ($view === 'lifecycle_diagnostic') {
            AF_Admin_Lifecycle::diagnostic($addon);
        } elseif ($view === 'environment') {
            AF_Admin_Environment::render();
        } elseif ($view === 'owner_purge') {
            require_once AF_ADMIN . 'addon-purge.php';
            AF_Admin_Addon_Purge::render($addon);
        } elseif ($view === 'atf_template_storage') {
            require_once AF_ADDONS.'adaptivethemeframework/admin-template-storage.php';
            AF_ATF_Admin_Template_Storage::render();
        } elseif ($view === 'theme_stylesheets') {
            self::renderThemeStylesheetsPage();
        } elseif ($view === 'theme_stylesheet_section') {
            self::renderThemeStylesheetSectionEditor();
        } elseif ($view) {
            $sections = self::collectAdminSections();
            foreach ($sections as $sec) {
                if ($sec['slug'] === $view) {
                    $page->add_breadcrumb_item($sec['title']);
                    break;
                }
            }

            $ctrl = self::findAdminController($view);
            if ($ctrl && file_exists($ctrl['path'])) {
                if (!empty($ctrl['bootstrap']) && is_file($ctrl['bootstrap'])) {
                    require_once $ctrl['bootstrap'];
                }
                require_once $ctrl['path'];
                $klass = $ctrl['class'];

                if (class_exists($klass) && method_exists($klass, 'dispatch')) {
                    if ($view === 'fastnews') {
                        $klass::dispatch($fastnewsLayout);
                    } else {
                        $klass::dispatch();
                    }
                } else {
                    echo '<div class="error">Контроллер найден, но класс/метод не обнаружен.</div>';
                }
            } else {
                echo '<div class="error">Не найден контроллер для указанного раздела.</div>';
            }
        } else {
            require_once AF_ADMIN.'addon-catalog.php';
            af_admin_addon_catalog();
        }

        $page->output_footer();
        exit;
    }

    private static function findThemeStylesheetEntry(string $addonId, string $logicalId): ?array
    {
        foreach (af_discover_theme_stylesheets() as $entry) {
            if ((string)($entry['addon_id'] ?? '') === $addonId && (string)($entry['logical_id'] ?? '') === $logicalId) {
                return $entry;
            }
        }
        return null;
    }

    private static function updateThemeStylesheetSource(int $themeTid, string $addonId, string $logicalId, ?string $css, bool $restore, string $openedChecksum = ''): array
    {
        global $db, $mybb;

        $entry = self::findThemeStylesheetEntry($addonId, $logicalId);
        if (!$entry || !isset($entry['addon_meta']) || !is_array($entry['addon_meta'])) {
            return ['ok' => false, 'message' => 'CSS source is not present in the addon manifest'];
        }
        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        if (!$seed) return ['ok' => false, 'message' => 'Physical addon CSS source is unavailable'];

        $addonEsc = $db->escape_string($addonId);
        $logicalEsc = $db->escape_string($logicalId);
        $stateQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', "theme_tid='".max(1, $themeTid)."' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['limit' => 1]);
        $state = $db->fetch_array($stateQ) ?: [];
        $mode = strtolower((string)($state['delivery_mode'] ?? ($entry['delivery_hint'] ?? 'auto')));
        if ($mode === 'file' || !empty($entry['disable_theme_integration'])) {
            return ['ok' => false, 'message' => 'Switch this source to Theme mode before editing its Theme CSS'];
        }

        $stylesheetName = trim((string)($state['stylesheet_name'] ?? ''));
        if ($stylesheetName === '') {
            $stylesheetName = af_theme_stylesheet_build_name(
                $addonId,
                $logicalId,
                (string)($entry['file'] ?? ''),
                (string)($entry['stylesheet_name'] ?? '')
            );
        }
        $sid = (int)($state['stylesheet_sid'] ?? 0);
        $targetRow = null;
        if ($sid > 0) {
            $existingQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet', "sid='{$sid}' AND tid='".max(1, $themeTid)."'", ['limit' => 1]);
            $targetRow = $db->fetch_array($existingQ) ?: null;
        }
        if (!$targetRow) {
            $existingQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet', "tid='".max(1, $themeTid)."' AND name='".$db->escape_string($stylesheetName)."'", ['limit' => 1]);
            $targetRow = $db->fetch_array($existingQ) ?: null;
        }

        if (!$restore && preg_match('~^[a-f0-9]{40}$~i', $openedChecksum)) {
            $openedCurrent = (string)($targetRow['stylesheet'] ?? '');
            if (!hash_equals($openedChecksum, sha1($openedCurrent))) {
                return ['ok' => false, 'message' => 'Theme CSS changed after the editor was opened. Reload before saving.'];
            }
        }

        try {
            if ($restore) {
                $registered = af_register_theme_stylesheet(max(1, $themeTid), (array)$entry['addon_meta'], $entry, $seed, true);
                $sid = (int)($registered['sid'] ?? 0);
                if ($sid <= 0) return ['ok' => false, 'message' => 'Theme stylesheet could not be restored'];
                return ['ok' => true, 'message' => 'Theme CSS restored from the physical addon file', 'name' => (string)($registered['name'] ?? '')];
            }

            // Saving edits an existing Theme stylesheet in place. Registration is only
            // needed when File -> Theme did not create the row for some reason; that
            // path seeds the missing row once, then immediately applies the submitted CSS.
            if (!$targetRow) {
                $registered = af_register_theme_stylesheet(max(1, $themeTid), (array)$entry['addon_meta'], $entry, $seed, false);
                $sid = (int)($registered['sid'] ?? 0);
                if ($sid <= 0) return ['ok' => false, 'message' => 'Theme stylesheet could not be created'];
                $stylesheetName = (string)($registered['name'] ?? $stylesheetName);
                $targetQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet', "sid='{$sid}' AND tid='".max(1, $themeTid)."'", ['limit' => 1]);
                $targetRow = $db->fetch_array($targetQ) ?: null;
            } else {
                $sid = (int)$targetRow['sid'];
                $stylesheetName = (string)($targetRow['name'] ?? $stylesheetName);
            }
            if ($sid <= 0 || !$targetRow) return ['ok' => false, 'message' => 'Theme stylesheet could not be created or verified'];

            $css = (string)$css;
            $db->update_query('themestylesheets', [
                'stylesheet' => af_theme_stylesheet_db_css($css),
                'attachedto' => af_build_theme_stylesheet_attach_string((array)$entry['attach']),
                'lastmodified' => TIME_NOW,
            ], "sid='{$sid}' AND tid='".max(1, $themeTid)."'");
            $installedChecksum = (string)($state['installed_checksum'] ?? ($state['last_synced_checksum'] ?? ''));
            $currentChecksum = sha1($css);
            $seedChecksum = (string)$seed['checksum'];
            $manualOverride = !hash_equals($seedChecksum, $currentChecksum);
            $syncState = !$manualOverride
                ? 'clean'
                : ($installedChecksum !== '' && $installedChecksum !== $seedChecksum ? 'customized_seed_changed' : 'customized');
            $name = $stylesheetName;
            $entry['stylesheet_name'] = $name;
            af_mark_theme_stylesheet_managed(
                max(1, $themeTid), $sid, $entry, $seed, $manualOverride, $name,
                $installedChecksum !== '' ? $installedChecksum : $seedChecksum,
                $currentChecksum, $syncState
            );
            $cache = af_theme_stylesheet_cache_row(max(1, $themeTid), $sid, $css, $name);
            if (empty($cache['ok'])) return ['ok' => false, 'message' => 'CSS saved but stylesheet cache rebuild failed: '.(string)($cache['error'] ?? 'unknown error')];
            if (function_exists('update_theme_stylesheet_list')) update_theme_stylesheet_list(max(1, $themeTid));
            return ['ok' => true, 'message' => 'Theme CSS saved', 'name' => $name];
        } catch (Throwable $error) {
            return ['ok' => false, 'message' => 'Could not update Theme CSS: '.$error->getMessage()];
        }
    }

    private static function handleThemeStylesheetsAction(string $action, string $addon): void
    {
        global $mybb, $lang;

        $addonId = trim($addon);
        $logicalId = trim((string)$mybb->get_input('logical_id'));
        $confirmForce = $mybb->get_input('confirm_force', MyBB::INPUT_INT) === 1;
        $themeTid = $mybb->get_input('theme_tid', MyBB::INPUT_INT);
        $statusFilter = strtolower(trim((string)$mybb->get_input('status_filter')));
        $search = trim((string)$mybb->get_input('q'));
        $themeScope = strtolower(trim((string)$mybb->get_input('theme_scope')));
        if (!in_array($themeScope, ['current', 'all'], true)) {
            $themeScope = 'all';
        }

        if ($action === 'theme_stylesheets_save_source' || $action === 'theme_stylesheets_restore_source') {
            $restore = $action === 'theme_stylesheets_restore_source';
            if ($restore && !$confirmForce) {
                flash_message('Restore from file replaces this Theme stylesheet and removes its manual edits. Confirm the action explicitly.', 'error');
            } else {
                $css = $restore ? null : (string)$mybb->get_input('source_css');
                $updated = self::updateThemeStylesheetSource(
                    $themeTid, $addonId, $logicalId, $css, $restore,
                    trim((string)$mybb->get_input('opened_checksum'))
                );
                flash_message(htmlspecialchars_uni((string)$updated['message']), !empty($updated['ok']) ? 'success' : 'error');
            }
            admin_redirect(self::themeStylesheetsUrl($addonId, max(1, $themeTid), $themeScope, $logicalId, $statusFilter, $search));
        }

        if ($action === 'theme_stylesheets_save_section') {
            $sectionId = trim((string)$mybb->get_input('section_id'));
            $bundleHash = trim((string)$mybb->get_input('bundle_hash'));
            $sectionHash = trim((string)$mybb->get_input('section_hash'));
            $css = (string)$mybb->get_input('section_css');
            $saved = af_theme_stylesheet_save_section($themeTid, $sectionId, $bundleHash, $sectionHash, $css);
            flash_message(htmlspecialchars_uni((string)$saved['message']), !empty($saved['ok']) ? 'success' : 'error');
            if (empty($saved['ok'])) {
                admin_redirect('index.php?module='.AF_PLUGIN_ID.'&af_view=theme_stylesheet_section&theme_tid='.(int)$themeTid.'&section_id='.rawurlencode($sectionId));
            }
            admin_redirect(self::themeStylesheetsUrl(null, $themeTid, 'all'));
        }
        if ($action === 'theme_stylesheets_repair_structure') {
            $repaired = af_theme_stylesheet_repair_bundle_structure($themeTid, trim((string)$mybb->get_input('bundle_hash')));
            flash_message(htmlspecialchars_uni((string)$repaired['message']), !empty($repaired['ok']) ? 'success' : 'error');
            admin_redirect(self::themeStylesheetsUrl(null, $themeTid, 'all'));
        }
        if ($action === 'theme_stylesheets_migrate_legacy') {
            try {
                $migrated = af_theme_stylesheet_migrate_bundle_to_sources($themeTid);
            } catch (Throwable $error) {
                if (function_exists('update_theme_stylesheet_list')) update_theme_stylesheet_list(max(1, $themeTid));
                $migrated = ['ok' => false, 'message' => 'Migration stopped safely: '.$error->getMessage()];
            }
            flash_message(htmlspecialchars_uni((string)$migrated['message']), !empty($migrated['ok']) ? 'success' : 'error');
            admin_redirect(self::themeStylesheetsUrl(null, $themeTid, 'all'));
        }

        if ($action === 'theme_stylesheets_force_resync' && !$confirmForce) {
            flash_message($lang->af_theme_stylesheets_force_confirm, 'error');
            admin_redirect(self::themeStylesheetsUrl($addonId !== '' ? $addonId : null, $themeTid > 0 ? $themeTid : null, $themeScope, $logicalId, $statusFilter, $search));
        }

        $op = 'status';
        if ($action === 'theme_stylesheets_sync_all') {
            $op = 'sync_all';
        } elseif ($action === 'theme_stylesheets_integrate') {
            $op = 'integrate';
        } elseif ($action === 'theme_stylesheets_set_file_mode') {
            $op = 'set_file_mode';
        } elseif ($action === 'theme_stylesheets_set_theme_mode') {
            $op = 'set_theme_mode';
        } elseif ($action === 'theme_stylesheets_set_file_mode_bulk') {
            $op = 'set_file_mode_bulk';
        } elseif ($action === 'theme_stylesheets_set_theme_mode_bulk') {
            $op = 'set_theme_mode_bulk';
        } elseif ($action === 'theme_stylesheets_set_auto_mode') {
            $op = 'set_auto_mode';
        } elseif ($action === 'theme_stylesheets_sync_addon') {
            $op = 'sync_addon';
        } elseif ($action === 'theme_stylesheets_rebuild_missing') {
            $op = 'rebuild_missing';
        } elseif ($action === 'theme_stylesheets_force_resync') {
            $op = 'force_resync';
        } elseif ($action === 'theme_stylesheets_restore_safe') {
            $op = 'restore_safe';
        } elseif ($action === 'theme_stylesheets_hash_status') {
            $op = 'hash_status';
        }

        $result = af_theme_stylesheets_execute_action($op, $addonId !== '' ? $addonId : null, $confirmForce, $themeTid > 0 ? $themeTid : null, $logicalId !== '' ? $logicalId : null);
        $message = af_theme_stylesheets_action_message($op, $result, $lang);
        flash_message($message, empty($result['errors']) ? 'success' : 'error');
        admin_redirect(self::themeStylesheetsUrl($addonId !== '' ? $addonId : null, $themeTid > 0 ? $themeTid : null, $themeScope, $logicalId, $statusFilter, $search));
    }

    private static function renderThemeStylesheetsPage(): void
    {
        global $mybb, $lang;
        $ui = static function (string $key, string $fallback) use ($lang): string {
            $name = 'af_theme_stylesheets_ui_'.$key;
            return isset($lang->{$name}) ? (string)$lang->{$name} : $fallback;
        };

        $themeTid = $mybb->get_input('theme_tid', MyBB::INPUT_INT);
        if ($themeTid <= 0) $themeTid = self::currentThemeTid();
        $addonFilter = trim((string)$mybb->get_input('addon'));
        $logicalFilter = trim((string)$mybb->get_input('logical_id'));
        $statusFilter = strtolower(trim((string)$mybb->get_input('status_filter')));
        $search = trim((string)$mybb->get_input('q'));
        if (!in_array($statusFilter, ['all', 'theme', 'file', 'customized', 'attention'], true)) $statusFilter = 'all';

        $allRows = array_values(array_filter(af_collect_theme_stylesheet_diagnostics(null, $themeTid, true), static function (array $row) use ($themeTid): bool {
            return (int)($row['theme_tid'] ?? 0) === $themeTid;
        }));
        $groups = [];
        foreach ($allRows as $row) {
            $entry = (array)($row['entry'] ?? []);
            $meta = (array)($entry['addon_meta'] ?? []);
            $addonId = (string)($row['addon_id'] ?? '');
            $title = trim((string)($meta['name'] ?? ''));
            if ($title === '') $title = $addonId;
            $file = (string)($entry['file'] ?? '');
            $filename = (string)($row['stylesheet_name'] ?? basename($file));
            $mode = (string)($row['mode'] ?? 'auto');
            $customized = !empty($row['manual_override']);
            $attention = in_array((string)($row['status'] ?? ''), ['source_missing', 'stylesheet_detached', 'duplicate_risk'], true)
                || ((string)($row['effective_reason'] ?? '') !== 'theme_delivery_ok' && $mode !== 'file')
                || ($mode !== 'file' && !empty($row['seed_changed']));
            $matchesFilter = match ($statusFilter) {
                'theme' => $mode !== 'file',
                'file' => $mode === 'file',
                'customized' => $customized,
                'attention' => $attention,
                default => true,
            };
            $haystack = strtolower($title.' '.$addonId.' '.$filename.' '.$file);
            if (!$matchesFilter || ($search !== '' && strpos($haystack, strtolower($search)) === false)) continue;
            $row['_addon_title'] = $title;
            $row['_filename'] = $filename;
            $row['_attention'] = $attention;
            $groups[$addonId]['title'] = $title;
            $groups[$addonId]['rows'][] = $row;
        }
        uasort($groups, static fn(array $a, array $b): int => strcasecmp((string)$a['title'], (string)$b['title']));

        if ($addonFilter === '' || !isset($groups[$addonFilter])) {
            $addonFilter = (string)(array_key_first($groups) ?? '');
        }
        $selectedRows = (array)($groups[$addonFilter]['rows'] ?? []);
        if (!$selectedRows) {
            $logicalFilter = '';
        } else {
            $hasLogical = false;
            foreach ($selectedRows as $sourceRow) {
                if ((string)$sourceRow['logical_id'] === $logicalFilter) $hasLogical = true;
            }
            if (!$hasLogical) $logicalFilter = (string)$selectedRows[0]['logical_id'];
        }
        $selected = [];
        foreach ($selectedRows as $sourceRow) {
            if ((string)$sourceRow['logical_id'] === $logicalFilter) {
                $selected = $sourceRow;
                break;
            }
        }

        $unsavedMessage = $ui('unsaved_confirm', 'There are unsaved CSS changes. Leave this page?');
        echo '<div class="af-theme-editor" data-unsaved-message="'.htmlspecialchars_uni($unsavedMessage).'">';
        echo '<h2>'.htmlspecialchars_uni($lang->af_theme_stylesheets_title).'</h2>';
        echo '<form method="get" action="index.php" class="af-ts-tools">';
        echo '<input type="hidden" name="module" value="'.AF_PLUGIN_ID.'"><input type="hidden" name="af_view" value="theme_stylesheets">';
        echo '<input type="hidden" name="addon" value="'.htmlspecialchars_uni($addonFilter).'"><input type="hidden" name="logical_id" value="'.htmlspecialchars_uni($logicalFilter).'">';
        echo '<label>'.htmlspecialchars_uni($ui('theme', 'Theme')).'<select name="theme_tid" onchange="this.form.submit()">';
        global $db;
        $themeQuery = $db->simple_select('themes', 'tid,name', '', ['order_by' => 'tid', 'order_dir' => 'asc']);
        while ($theme = $db->fetch_array($themeQuery)) {
            $tid = (int)($theme['tid'] ?? 0);
            $selectedAttr = $tid === $themeTid ? ' selected="selected"' : '';
            echo '<option value="'.$tid.'"'.$selectedAttr.'>'.htmlspecialchars_uni((string)($theme['name'] ?? ('Theme #'.$tid))).'</option>';
        }
        echo '</select></label>';
        echo '<label>'.htmlspecialchars_uni($ui('filter', 'Filter')).'<select name="status_filter">';
        foreach ([
            'all' => $ui('all', 'All'), 'theme' => $ui('theme_mode', 'Theme'),
            'file' => $ui('file_mode', 'File'), 'customized' => $ui('customized', 'Customized'),
            'attention' => $ui('attention', 'Needs attention'),
        ] as $value => $label) {
            echo '<option value="'.$value.'"'.($statusFilter === $value ? ' selected="selected"' : '').'>'.htmlspecialchars_uni($label).'</option>';
        }
        echo '</select></label>';
        echo '<label>'.htmlspecialchars_uni($ui('search', 'Search')).'<input type="search" name="q" value="'.htmlspecialchars_uni($search).'" placeholder="'.htmlspecialchars_uni($ui('search_hint', 'Addon or CSS file')).'"></label>';
        echo '<button type="submit" class="submit_button">'.htmlspecialchars_uni($ui('apply', 'Apply')).'</button>';
        echo '</form>';

        echo '<div class="af-ts-actions">';
        $selectedContext = ['addon' => $addonFilter, 'logical_id' => $logicalFilter, 'status_filter' => $statusFilter, 'q' => $search];
        echo self::renderThemeStylesheetActionForm('theme_stylesheets_sync_all', $lang->af_theme_stylesheets_sync_all, '', true, false, 'current', $themeTid, '', 'secondary', $selectedContext);
        echo self::renderThemeStylesheetActionForm('theme_stylesheets_rebuild_missing', $lang->af_theme_stylesheets_rebuild_missing, '', true, false, 'current', $themeTid, '', 'secondary', $selectedContext);
        echo self::renderThemeStylesheetActionForm('theme_stylesheets_force_resync', $lang->af_theme_stylesheets_force_resync, '', true, true, 'current', $themeTid, '', 'secondary', $selectedContext);
        echo self::renderThemeStylesheetActionForm('theme_stylesheets_hash_status', $lang->af_theme_stylesheets_hash_status, '', true, false, 'current', $themeTid, '', 'secondary', $selectedContext);
        echo '</div>';

        echo '<div class="af-ts-workspace"><aside class="af-ts-sidebar"><h3>'.htmlspecialchars_uni($ui('plugins', 'Plugins')).'</h3>';
        if (!$groups) {
            echo '<p class="smalltext">'.htmlspecialchars_uni($ui('empty', 'No CSS sources were found for the selected theme.')).'</p>';
        }
        foreach ($groups as $addonId => $group) {
            $modes = array_unique(array_map(static fn(array $r): string => (string)$r['mode'], (array)$group['rows']));
            $statusParts = [];
            if (in_array('theme', $modes, true) || in_array('auto', $modes, true)) $statusParts[] = $ui('theme_mode', 'Theme');
            if (in_array('file', $modes, true)) $statusParts[] = $ui('file_mode', 'File');
            if (count(array_filter((array)$group['rows'], static fn(array $r): bool => !empty($r['manual_override']))) > 0) $statusParts[] = $ui('customized', 'Customized');
            if (count(array_filter((array)$group['rows'], static fn(array $r): bool => !empty($r['_attention']))) > 0) $statusParts[] = $ui('attention', 'Needs attention');
            $firstLogical = (string)$group['rows'][0]['logical_id'];
            $href = self::themeStylesheetsUrl((string)$addonId, $themeTid, 'current', $firstLogical, $statusFilter, $search);
            echo '<a class="af-ts-plugin'.($addonId === $addonFilter ? ' selected' : '').'" href="'.htmlspecialchars_uni($href).'">'
                .'<span class="af-ts-plugin-name">'.htmlspecialchars_uni((string)$group['title']).'</span>'
                .'<span class="af-ts-plugin-status">'.htmlspecialchars_uni(implode(' · ', $statusParts)).'</span></a>';
        }
        echo '</aside><section class="af-ts-editor">';

        if (!$selected) {
            echo '<h3>'.htmlspecialchars_uni($ui('editor', 'CSS editor')).'</h3><p>'.htmlspecialchars_uni($ui('select_source', 'Select a plugin with a stylesheet source.')).'</p>';
        } else {
            $entry = (array)$selected['entry'];
            $name = (string)$selected['_filename'];
            $sourcePath = (string)($entry['file'] ?? '');
            $mode = (string)($selected['mode'] ?? 'auto');
            $isFileMode = $mode === 'file';
            $customized = !empty($selected['manual_override']);
            $attention = !empty($selected['_attention']);
            $statusLabel = $attention ? $ui('needs_attention', 'Needs attention') : ($customized ? $ui('changed', 'Changed') : $ui('synced', 'Synchronized'));
            $statusClass = $attention ? 'bad' : ($customized ? 'warn' : 'ok');
            echo '<div class="af-ts-editor-head"><div><h3>'.htmlspecialchars_uni((string)$selected['_addon_title']).'</h3>'
                .'<strong>'.htmlspecialchars_uni($name).'</strong></div><div class="af-ts-badges">'
                .'<span class="af-ts-badge">'.htmlspecialchars_uni($isFileMode ? $ui('file_mode', 'File') : $ui('theme_mode', 'Theme')).'</span>'
                .'<span class="af-ts-badge '.$statusClass.'">'.htmlspecialchars_uni($statusLabel).'</span></div></div>';
            if (count($selectedRows) > 1) {
                echo '<nav class="af-ts-source-tabs" aria-label="CSS sources">';
                foreach ($selectedRows as $sourceRow) {
                    $tabUrl = self::themeStylesheetsUrl($addonFilter, $themeTid, 'current', (string)$sourceRow['logical_id'], $statusFilter, $search);
                    echo '<a class="'.((string)$sourceRow['logical_id'] === $logicalFilter ? 'selected' : '').'" href="'.htmlspecialchars_uni($tabUrl).'">'.htmlspecialchars_uni((string)$sourceRow['_filename']).'</a>';
                }
                echo '</nav>';
            }
            echo '<div class="af-ts-source-meta"><span><strong>'.htmlspecialchars_uni($ui('source', 'Source')).':</strong><br>'.htmlspecialchars_uni($sourcePath).'</span>'
                .'<span><strong>'.htmlspecialchars_uni($ui('mode', 'Mode')).':</strong><br>'.htmlspecialchars_uni($isFileMode ? $ui('file_mode', 'File') : $ui('theme_mode', 'Theme')).'</span>'
                .'<span><strong>'.htmlspecialchars_uni($ui('status', 'Status')).':</strong><br>'.htmlspecialchars_uni($statusLabel).'</span></div>';

            $css = $isFileMode
                ? (string)(($selected['seed']['source'] ?? ''))
                : (string)($selected['theme_css'] ?? '');
            if (!$isFileMode) {
                echo '<form method="post" action="index.php?module='.AF_PLUGIN_ID.'">';
                echo '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">';
                echo '<input type="hidden" name="af_view" value="theme_stylesheets"><input type="hidden" name="af_action" value="theme_stylesheets_save_source">';
                echo '<input type="hidden" name="addon" value="'.htmlspecialchars_uni($addonFilter).'"><input type="hidden" name="logical_id" value="'.htmlspecialchars_uni($logicalFilter).'">';
                echo '<input type="hidden" name="theme_tid" value="'.(int)$themeTid.'"><input type="hidden" name="theme_scope" value="current">';
                echo '<input type="hidden" name="status_filter" value="'.htmlspecialchars_uni($statusFilter).'"><input type="hidden" name="q" value="'.htmlspecialchars_uni($search).'">';
                echo '<input type="hidden" name="opened_checksum" value="'.sha1($css).'">';
                echo '<div class="af-ts-code-panel"><div class="af-ts-editor-toolbar"><span><strong>'.htmlspecialchars_uni($name).'</strong><span class="af-ts-toolbar-kind">CSS</span></span><span class="af-ts-unsaved" hidden>'.htmlspecialchars_uni($ui('unsaved', 'Unsaved changes')).'</span></div>';
                echo '<textarea class="af-ts-css" id="af-ts-css-source" name="source_css" spellcheck="false">'.htmlspecialchars_uni($css).'</textarea></div>';
                echo '<div class="af-ts-editor-actions"><button type="submit" class="submit_button">'.htmlspecialchars_uni($ui('save', 'Save')).'</button></div>';
                echo '</form><div class="af-ts-editor-actions">';
                echo self::renderThemeStylesheetActionForm('theme_stylesheets_restore_source', $ui('restore', 'Restore from file'), $addonFilter, true, true, 'current', $themeTid, $logicalFilter, 'secondary', ['status_filter' => $statusFilter, 'q' => $search]);
                echo self::renderThemeStylesheetActionForm('theme_stylesheets_set_file_mode', $ui('switch_file', 'Switch to File mode'), $addonFilter, true, false, 'current', $themeTid, $logicalFilter, 'secondary', ['status_filter' => $statusFilter, 'q' => $search]);
                echo '</div>';
            } else {
                echo '<div class="af-ts-code-panel"><div class="af-ts-editor-toolbar"><span><strong>'.htmlspecialchars_uni($name).'</strong><span class="af-ts-toolbar-kind">CSS · READ ONLY</span></span></div>';
                echo '<textarea class="af-ts-css" id="af-ts-css-source" readonly="readonly" spellcheck="false">'.htmlspecialchars_uni($css).'</textarea></div>';
                echo '<div class="af-ts-editor-actions">';
                echo self::renderThemeStylesheetActionForm('theme_stylesheets_set_theme_mode', $ui('switch_theme', 'Switch to Theme mode'), $addonFilter, true, false, 'current', $themeTid, $logicalFilter, 'primary', ['status_filter' => $statusFilter, 'q' => $search]);
                echo '</div><p class="smalltext">'.htmlspecialchars_uni($ui('file_readonly', 'The physical CSS file is read-only in this editor.')).'</p>';
            }
            echo '<details class="af-ts-tech"><summary>'.htmlspecialchars_uni($ui('technical', 'Technical information')).'</summary><dl>'
                .'<dt>addon_id</dt><dd>'.htmlspecialchars_uni((string)$selected['addon_id']).'</dd>'
                .'<dt>logical_id</dt><dd>'.htmlspecialchars_uni((string)$selected['logical_id']).'</dd>'
                .'<dt>stylesheet SID</dt><dd>'.(int)($selected['stylesheet_sid'] ?? 0).'</dd>'
                .'<dt>attached to</dt><dd>'.htmlspecialchars_uni((string)($selected['attached_to'] ?? '')).'</dd>'
                .'<dt>seed checksum</dt><dd>'.htmlspecialchars_uni((string)($selected['seed_checksum'] ?? '')).'</dd>'
                .'<dt>installed checksum</dt><dd>'.htmlspecialchars_uni((string)($selected['installed_checksum'] ?? '')).'</dd>'
                .'<dt>current checksum</dt><dd>'.htmlspecialchars_uni((string)($selected['current_checksum'] ?? '')).'</dd>'
                .'</dl></details>';
        }
        echo '</section></div>';

        $lastSync = af_theme_stylesheet_read_last_sync();
        echo '<details class="af-ts-tech"><summary>'.htmlspecialchars_uni($ui('diagnostics', 'Sync diagnostics')).'</summary>';
        echo '<p class="smalltext">Addons: '.(int)($lastSync['addon_count'] ?? 0).'; CSS sources: '.(int)($lastSync['manifest_css_entry_count'] ?? 0)
            .'; enabled: '.(int)($lastSync['enabled_source_count'] ?? 0).'.</p>';
        foreach ((array)($lastSync['errors'] ?? []) as $error) {
            echo '<p style="color:#a00">'.htmlspecialchars_uni((string)($error['message'] ?? 'unknown error')).'</p>';
        }
        foreach ((array)($lastSync['legacy_bundle_migrations'] ?? []) as $migration) {
            echo '<p>'.htmlspecialchars_uni((string)($migration['message'] ?? ($migration['status'] ?? 'unknown status'))).'</p>';
        }
        echo '<pre style="white-space:pre-wrap;max-height:360px;overflow:auto">'.htmlspecialchars_uni(json_encode($lastSync, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '').'</pre>';
        echo '</details>';
        if ($selected) {
            $editorJsUrl = af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-theme-stylesheets-editor.js');
            if ($editorJsUrl !== '') echo '<script src="'.htmlspecialchars_uni($editorJsUrl).'"></script>';
        }
        echo '</div>';
    }

    private static function renderThemeStylesheetSectionEditor(): void
    {
        global $mybb, $lang;
        $themeTid = $mybb->get_input('theme_tid', MyBB::INPUT_INT);
        $sectionId = trim((string)$mybb->get_input('section_id'));
        $row = af_theme_stylesheet_get_bundle_row($themeTid);
        $css = (string)($row['stylesheet'] ?? '');
        $parsed = af_theme_stylesheet_parse_bundle($css);
        if (empty($parsed['ok']) || !isset($parsed['sections'][$sectionId])) {
            echo '<div class="error"><p>'.htmlspecialchars_uni($lang->af_theme_stylesheets_structure_error).': '.htmlspecialchars_uni((string)($parsed['error'] ?? 'section not found')).'</p></div>';
            return;
        }
        $section = $parsed['sections'][$sectionId];
        $meta = (array)$section['meta'];
        $title = (string)($meta['addon_title'] ?? $meta['addon_id']).' — '.(string)($meta['source_file'] ?? '');
        echo '<h2>'.htmlspecialchars_uni($lang->af_theme_stylesheets_section_editor).': '.htmlspecialchars_uni($title).'</h2>';
        echo '<p class="smalltext">'.htmlspecialchars_uni($lang->af_theme_stylesheets_section_help).'</p>';
        echo '<form method="post" action="index.php?module='.AF_PLUGIN_ID.'">';
        echo '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">';
        echo '<input type="hidden" name="af_action" value="theme_stylesheets_save_section">';
        echo '<input type="hidden" name="theme_tid" value="'.(int)$themeTid.'">';
        echo '<input type="hidden" name="section_id" value="'.htmlspecialchars_uni($sectionId).'">';
        echo '<input type="hidden" name="bundle_hash" value="'.sha1($css).'">';
        echo '<input type="hidden" name="section_hash" value="'.sha1((string)$section['body']).'">';
        echo '<textarea name="section_css" rows="35" style="box-sizing:border-box;width:100%;font-family:monospace;white-space:pre;">'.htmlspecialchars_uni((string)$section['body']).'</textarea>';
        echo '<p><input type="submit" class="submit_button" value="'.htmlspecialchars_uni($lang->af_theme_stylesheets_section_save).'"> '
            .'<a href="'.self::themeStylesheetsUrl(null, $themeTid, 'all').'">'.htmlspecialchars_uni($lang->af_theme_stylesheets_section_cancel).'</a></p>';
        echo '</form>';
    }

    private static function renderThemeStylesheetFilters(string $addonFilter, string $themeScope): void
    {
        global $lang;

        $addons = [];
        foreach (self::discoverAddons() as $meta) {
            $id = (string)($meta['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $addons[$id] = (string)($meta['name'] ?? $id);
        }
        ksort($addons, SORT_STRING);

        echo '<form method="get" action="index.php" style="margin:10px 0 12px 0;">';
        echo '<input type="hidden" name="module" value="'.AF_PLUGIN_ID.'">';
        echo '<input type="hidden" name="af_view" value="theme_stylesheets">';
        echo '<label style="margin-right:8px;">'.htmlspecialchars_uni($lang->af_theme_stylesheets_filter_addon).': ';
        echo '<select name="addon">';
        echo '<option value="">'.htmlspecialchars_uni($lang->af_theme_stylesheets_filter_all_addons).'</option>';
        foreach ($addons as $id => $title) {
            $selected = ($addonFilter === $id) ? ' selected="selected"' : '';
            echo '<option value="'.htmlspecialchars_uni($id).'"'.$selected.'>'.htmlspecialchars_uni($title).' ('.htmlspecialchars_uni($id).')</option>';
        }
        echo '</select></label>';

        echo '<label style="margin-right:8px;">'.htmlspecialchars_uni($lang->af_theme_stylesheets_filter_theme_scope).': ';
        echo '<select name="theme_scope">';
        echo '<option value="all"'.($themeScope === 'all' ? ' selected="selected"' : '').'>'.htmlspecialchars_uni($lang->af_theme_stylesheets_filter_all_themes).'</option>';
        echo '<option value="current"'.($themeScope === 'current' ? ' selected="selected"' : '').'>'.htmlspecialchars_uni($lang->af_theme_stylesheets_filter_current_theme).'</option>';
        echo '</select></label>';

        echo '<input type="submit" class="submit_button" value="'.htmlspecialchars_uni($lang->af_theme_stylesheets_apply_filter).'">';
        echo '&nbsp;<a href="index.php?module='.AF_PLUGIN_ID.'&amp;af_view=theme_stylesheets&amp;theme_scope=all">'.htmlspecialchars_uni($lang->af_theme_stylesheets_clear_filter).'</a>';
        echo '</form>';
    }

    private static function buildThemeStylesheetEditLink(array $row, string $label, string $action, string $variant = 'primary'): string
    {
        $themeTid = (int)($row['theme_tid'] ?? 0);
        $file = trim((string)($row['db_stylesheet_name'] ?? ($row['stylesheet_name'] ?? '')));

        if ($themeTid <= 0 || $file === '') {
            return '<span style="color:#777;">'.htmlspecialchars_uni($label).'</span>';
        }

        $resolvedAction = 'edit_stylesheet';
        if ($action === 'stylesheet_properties') {
            $resolvedAction = 'stylesheet_properties';
        }

        $url = 'index.php?module=style-themes&amp;action='.$resolvedAction.'&amp;file='.rawurlencode($file).'&amp;tid='.$themeTid;
        if ($resolvedAction === 'edit_stylesheet') {
            $url .= '&amp;mode=advanced';
        }

        $class = 'button '.($variant === 'secondary' ? 'af-ts-btn-secondary' : 'af-ts-btn-primary');

        return '<a class="'.trim($class).'" href="'.$url.'">'.htmlspecialchars_uni($label).'</a>';
    }

    private static function renderThemeStylesheetActionForm(string $action, string $label, string $addon = '', bool $inline = false, bool $confirm = false, string $themeScope = 'all', ?int $themeTid = null, string $logicalId = '', string $variant = 'primary', array $extra = []): string
    {
        global $mybb, $lang;

        $html = '<form method="post" action="index.php?module='.AF_PLUGIN_ID.'" style="margin:0;'.($inline ? 'display:inline-block;' : '').'">';
        $html .= '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">';
        $html .= '<input type="hidden" name="af_view" value="theme_stylesheets">';
        $html .= '<input type="hidden" name="theme_scope" value="'.htmlspecialchars_uni($themeScope).'">';
        $html .= '<input type="hidden" name="af_action" value="'.htmlspecialchars_uni($action).'">';
        if ($addon !== '') {
            $html .= '<input type="hidden" name="addon" value="'.htmlspecialchars_uni($addon).'">';
        }
        if ($themeTid !== null && $themeTid > 0) {
            $html .= '<input type="hidden" name="theme_tid" value="'.(int)$themeTid.'">';
        }
        if ($logicalId !== '') {
            $html .= '<input type="hidden" name="logical_id" value="'.htmlspecialchars_uni($logicalId).'">';
        }
        if ($confirm) {
            $html .= '<input type="hidden" name="confirm_force" value="1">';
        }
        foreach ($extra as $key => $value) {
            if (!preg_match('~^[a-z0-9_]+$~i', (string)$key)) continue;
            $html .= '<input type="hidden" name="'.htmlspecialchars_uni((string)$key).'" value="'.htmlspecialchars_uni((string)$value).'">';
        }
        $buttonClass = $inline ? 'button' : 'submit_button';
        $buttonClass .= ($variant === 'secondary') ? ' af-ts-btn-secondary' : ' af-ts-btn-primary';
        $confirmMessage = $action === 'theme_stylesheets_force_resync'
            ? (string)($lang->af_theme_stylesheets_force_confirm ?? 'Force Resync replaces Theme CSS with the addon physical CSS file and removes manual edits.')
            : ($action === 'theme_stylesheets_restore_source'
                ? 'Restore from file replaces this Theme stylesheet with the physical addon CSS and removes its manual edits.'
                : ($action === 'theme_stylesheets_migrate_legacy'
                    ? 'Transfer every recognized section to its separate Theme stylesheet. The original advancedstyles.css will be detached and kept as a backup only after every section succeeds.'
                    : 'Create a recovery copy and migrate advancedstyles.css?'));
        $confirmLiteral = json_encode($confirmMessage, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
        $confirmAttr = $confirm && $confirmLiteral !== false
            ? ' onclick="return confirm('.htmlspecialchars_uni($confirmLiteral).');"'
            : '';
        $html .= '<input type="submit" class="'.$buttonClass.'"'.$confirmAttr.' value="'.htmlspecialchars_uni($label).'">';
        $html .= '</form>';

        return $html;
    }

    private static function shortCell(string $value, int $limit = 32): string
    {
        $value = trim($value);
        if ($value === '') {
            return '—';
        }
        if (function_exists('my_substr') && my_strlen($value) > $limit) {
            return '<span title="'.htmlspecialchars_uni($value).'">'.htmlspecialchars_uni(my_substr($value, 0, $limit)).'…</span>';
        }
        if (strlen($value) > $limit) {
            return '<span title="'.htmlspecialchars_uni($value).'">'.htmlspecialchars_uni(substr($value, 0, $limit)).'…</span>';
        }
        return '<span title="'.htmlspecialchars_uni($value).'">'.htmlspecialchars_uni($value).'</span>';
    }

    private static function currentThemeTid(): int
    {
        $theme = $GLOBALS['theme'] ?? null;
        if (is_array($theme ?? null)) {
            $tid = (int)($theme['tid'] ?? 0);
            if ($tid > 0) {
                return $tid;
            }
        }

        global $mybb;
        $tid = (int)($mybb->settings['theme'] ?? 0);
        if ($tid > 1) {
            return $tid;
        }
        global $db;
        $q = $db->simple_select('themes', 'tid', "tid > 1", ['order_by' => 'tid', 'order_dir' => 'asc', 'limit' => 1]);
        $fallback = (int)$db->fetch_field($q, 'tid');
        return $fallback > 1 ? $fallback : 1;
    }

    private static function themeStylesheetsUrl(?string $addon = null, ?int $themeTid = null, string $themeScope = 'all', ?string $logicalId = null, string $statusFilter = 'all', string $search = ''): string
    {
        $url = 'index.php?module='.AF_PLUGIN_ID.'&af_view=theme_stylesheets';
        if ($addon !== null && $addon !== '') {
            $url .= '&addon='.rawurlencode($addon);
        }
        if ($themeTid !== null && $themeTid > 0) {
            $url .= '&theme_tid='.(int)$themeTid;
        }
        if (!in_array($themeScope, ['all', 'current'], true)) {
            $themeScope = 'all';
        }
        $url .= '&theme_scope='.$themeScope;
        if ($logicalId !== null && $logicalId !== '') {
            $url .= '&logical_id='.rawurlencode($logicalId);
        }
        if (in_array($statusFilter, ['all', 'theme', 'file', 'customized', 'attention'], true) && $statusFilter !== 'all') {
            $url .= '&status_filter='.rawurlencode($statusFilter);
        }
        if ($search !== '') {
            $url .= '&q='.rawurlencode($search);
        }
        return $url;
    }

    public static function collectAdminSections(): array
    {
        $out = [[
            'id' => 'core',
            'slug' => 'theme_stylesheets',
            'title' => 'Theme Stylesheets',
        ]];
        foreach (self::discoverAddons() as $meta) {
            // ACS maintenance (install/upgrade/confirmed uninstall) must remain
            // reachable while disabled, behind the same MyBB ACP permissions.
            if (!self::isAddonEnabled($meta['id']) && $meta['id'] !== 'advancedcombatsystem') continue;
            if (empty($meta['admin']['slug'])) continue;
            $out[] = [
                'id'    => $meta['id'],
                'slug'  => $meta['admin']['slug'],
                'title' => $meta['admin']['title'] ?? $meta['name'],
            ];
        }
        usort($out, fn($a,$b)=>strcasecmp($a['title'],$b['title']));
        return $out;
    }

    /** Describe the package declaration independently of dispatch permissions and lifecycle state. */
    public static function describeAdminController(array $meta): ?array
    {
        $slug = $meta['admin']['slug'] ?? '';
        if ($slug === '') return null;

        return [
            'path' => $meta['path'].($meta['admin']['controller'] ?? ''),
            'class' => 'AF_Admin_'.preg_replace('~[^A-Za-z0-9]+~', '', ucfirst($slug)),
            'bootstrap' => $meta['bootstrap'] ?? null,
        ];
    }

    public static function adminControllerLifecycleAllows(string $id, string $slug, string $do = '', string $section = ''): bool
    {
        return self::isAddonEnabled($id) || $id === 'advancedcombatsystem'
            || ($slug === 'advancedinventory' && in_array($do, ['legacy_repair', 'legacy_item_repair', 'acs_schema'], true))
            || ($slug === 'advancedappearance' && $section === 'legacy_repair');
    }

    public static function findAdminController(string $slug): ?array
    {
        global $mybb;
        foreach (self::discoverAddons() as $meta) {
            if (empty($meta['admin']['slug']) || $meta['admin']['slug'] !== $slug
                || !self::adminControllerLifecycleAllows($meta['id'], $slug, $mybb->get_input('do'), $mybb->get_input('section'))) {
                continue;
            }
            return self::describeAdminController($meta);
        }
        return null;
    }

    public static function discoverAddons(): array { return af_discover_addons(); }

    public static function isAddonEnabled(string $id): bool
    {
        global $mybb;
        return isset($mybb->settings['af_'.$id.'_enabled']) && $mybb->settings['af_'.$id.'_enabled'] === '1';
    }

    public static function enableAddon(string $id): bool
    {
        if (defined('IN_ADMINCP') && IN_ADMINCP) {
            require_once AF_ADMIN . 'addon-purge.php';
            if ($id === 'adaptivethemeframework' || AF_Admin_Addon_Purge::supports($id)) {
                return AF_Owner_Maintenance::lifecycle($id, static function () use ($id): bool {
                    $stage = 'load_addon';
                    return self::enableAddonInternal($id, $stage);
                });
            }
        }

        $stage = 'load_addon';
        if ($id !== 'advancedinventory') return self::enableAddonInternal($id, $stage);

        af_clear_addon_lifecycle_diagnostic($id);
        try {
            return self::enableAddonInternal($id, $stage);
        } catch (Throwable $error) {
            $code = preg_match('/\AINV_[A-Z0-9_]{1,90}\z/D', $error->getMessage())
                ? $error->getMessage() : 'INV_LIFECYCLE_FAILED';
            $failure = new RuntimeException($code);
            af_store_addon_lifecycle_diagnostic($id, 'enable', $stage, $failure);
            throw $failure;
        }
    }

    private static function enableAddonInternal(string $id, string &$stage): bool
    {
        $isAtf = $id === 'adaptivethemeframework';
        if ($isAtf) {
            af_clear_addon_lifecycle_diagnostic($id);
            $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'load_addon';
        }
        self::$taskSyncFailure = null;
        $bootstrap = self::addonBootstrap($id);
        if (!$bootstrap || !is_file($bootstrap)) {
            if ($id === 'advancedinventory') throw new RuntimeException('INV_BOOTSTRAP_UNAVAILABLE');
            if ($isAtf) {
                af_store_addon_lifecycle_diagnostic($id, 'enable', 'load_addon', new RuntimeException('addon bootstrap was not found'));
            }
            return false;
        }
        require_once $bootstrap;

        if ($id === 'advancedcombatsystem') {
            // ACS prepares its schema before the separate activation check.
            if (!af_advancedcombatsystem_prepare_enable()) { return false; }
            if (af_advancedcombatsystem_activate() !== true) { return false; }
        } elseif ($id === 'advancedinventory') {
            $stage = 'is_installed';
            if (!af_advancedinventory_is_installed()) {
                if (af_advinv_reservation_writers_enabled()) throw new RuntimeException('INV_SCHEMA_NOT_READY');
                $stage = 'install';
                af_advancedinventory_install();
            }
            $stage = 'activate';
            af_advancedinventory_activate();
        } elseif ($isAtf) {
            $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'is_installed';
            $installedFn = 'af_'.$id.'_is_installed';
            $installed = function_exists($installedFn) && (bool)$installedFn();
            if (!$installed) {
                $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'install';
                $installFn = 'af_'.$id.'_install';
                if (!function_exists($installFn) || $installFn() !== true) {
                    if (!af_read_addon_lifecycle_diagnostic($id)) {
                        af_store_addon_lifecycle_diagnostic($id, 'enable', 'install', new RuntimeException('install returned false'));
                    }
                    return false;
                }
            }
            $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'activate';
            $activateFn = 'af_'.$id.'_activate';
            if (!function_exists($activateFn) || $activateFn() !== true) {
                if (!af_read_addon_lifecycle_diagnostic($id)) {
                    af_store_addon_lifecycle_diagnostic($id, 'enable', 'activate', new RuntimeException('activate returned false'));
                }
                return false;
            }
        } else {
            $fn = 'af_'.$id.'_install';
            if (function_exists($fn)) {
                af_clear_addon_lifecycle_diagnostic($id);
                try {
                    $installed = $fn();
                } catch (Throwable $error) {
                    if (!af_read_addon_lifecycle_diagnostic($id)) {
                        af_store_addon_lifecycle_diagnostic($id, 'enable', 'install', $error);
                    }
                    throw $error;
                }
                if ($installed === false) {
                    if (!af_read_addon_lifecycle_diagnostic($id)) {
                        af_store_addon_lifecycle_diagnostic($id, 'enable', 'install', new RuntimeException('install returned false'));
                    }
                    return false;
                }
            }
        }
        $stage = 'task_sync';
        self::$taskSyncFailure = AF_Task_Manager::failure(AF_Task_Manager::sync('enable', $id, true));
        if ($isAtf) { $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'persist_enabled_setting'; }
        $stage = 'persist_enabled_setting';
        self::ensureEnabledSetting($id, 1);
        af_rebuild_and_reload_settings();
        if ($isAtf) { $GLOBALS['af_adaptivethemeframework_activation_stage'] = 'sync_theme_stylesheets'; }
        $stage = 'sync_theme_stylesheets';
        af_sync_theme_stylesheets(false, $id);
        return true;
    }

    /** Invoke only after the ACP controller has checked the owner and environment under its lock. */
    public static function runOwnerLifecycle(array $meta, string $operation, array $state, bool $retry): bool
    {
        $id = $meta['id'];
        self::$taskSyncFailure = null;
        af_clear_addon_lifecycle_diagnostic($id);
        if ($operation === 'enable') {
            $enabled = self::enableAddon($id);
            if (self::$taskSyncFailure !== null) throw new RuntimeException(self::$taskSyncFailure);
            return $enabled;
        }
        if ($operation === 'disable') {
            self::disableAddonInternal($id);
            if (self::$taskSyncFailure !== null) throw new RuntimeException(self::$taskSyncFailure);
            return true;
        }
        $callback = AF_Admin_Lifecycle::ownerCallback($meta, $state, $operation, $retry);
        if ($callback === null || $callback() === false) return false;
        if ($operation === 'repair') return true;
        af_sync_theme_stylesheets(false, $id);
        return true;
    }

    public static function disableAddon(string $id): void
    {
        if ($id === 'adaptivethemeframework' && defined('IN_ADMINCP') && IN_ADMINCP) {
            require_once AF_ADMIN.'owner-maintenance.php';
            AF_Owner_Maintenance::lifecycle($id, static fn() => self::disableAddonInternal($id));
            return;
        }
        self::disableAddonInternal($id);
    }

    private static function disableAddonInternal(string $id): void
    {
        if ($id === 'adaptivethemeframework') {
            af_clear_addon_lifecycle_diagnostic($id);
            $bootstrap = self::addonBootstrap($id);
            if ($bootstrap && is_file($bootstrap)) {
                require_once $bootstrap;
            }
            if (!function_exists('af_adaptivethemeframework_deactivate') || !af_adaptivethemeframework_deactivate()) {
                throw new RuntimeException('ATF template release could not be completed.');
            }
        }

        self::$taskSyncFailure = AF_Task_Manager::failure(AF_Task_Manager::sync('deactivate', $id));
        self::ensureEnabledSetting($id, 0);
        af_rebuild_and_reload_settings();
        af_disable_theme_stylesheet_sources($id);
        af_sync_theme_stylesheets(false, $id);

        if ($id === 'adaptivethemeframework') {
            return;
        }

        $bootstrap = self::addonBootstrap($id);
        if ($bootstrap && is_file($bootstrap)) {
            require_once $bootstrap;
        }

        $fn = 'af_'.$id.'_deactivate';
        if (function_exists($fn)) {
            $fn();
        }
    }

    public static function flashTaskResult(string $lifecycleMessage): void
    {
        global $lang;
        if (self::$taskSyncFailure === null) {
            flash_message($lifecycleMessage, 'success');
            return;
        }
        flash_message(htmlspecialchars_uni($lifecycleMessage.' '
            .$lang->sprintf($lang->af_task_sync_failed, self::$taskSyncFailure)), 'error');
    }

    public static function addonBootstrap(string $id): ?string
    {
        foreach (self::discoverAddons() as $meta) {
            if (($meta['id'] ?? '') === $id) {
                return $meta['bootstrap'] ?? null;
            }
        }
        return null;
    }

    public static function ensureEnabledSetting(string $id, int $value): void
    {
        global $db;

        $group_name = 'af_'.$id;
        $setting    = 'af_'.$id.'_enabled';

        $q = $db->simple_select('settinggroups','gid',"name='".$db->escape_string($group_name)."'", ['limit'=>1]);
        $gid = (int)$db->fetch_field($q, 'gid');
        if (!$gid) {
            $gid = af_ensure_settinggroup($group_name, 'AF: '.$id, 'Настройки внутреннего аддона '.$id);
        }

        af_ensure_setting($group_name, $setting, 'Включить аддон', 'Включает или отключает аддон.', 'yesno', ($value ? '1' : '0'), 1);

        $name_esc = $db->escape_string($setting);
        $dupes_q  = $db->simple_select('settings', 'sid', "name='{$name_esc}'", ['order_by' => 'sid', 'order_dir' => 'asc']);
        $sids     = [];
        while ($r = $db->fetch_array($dupes_q)) { $sids[] = (int)$r['sid']; }

        if (count($sids) > 1) {
            $keep = array_shift($sids);
            $db->delete_query('settings', "sid IN (".implode(',', array_map('intval',$sids)).")");
            $db->update_query('settings', ['gid' => (int)$gid, 'value' => ($value ? '1' : '0')], "sid=".(int)$keep);
        }
    }

    public static function findSettingsGroup(string $name): ?int
    {
        global $db;
        $q = $db->simple_select('settinggroups','gid',"name='".$db->escape_string($name)."'", ['limit'=>1]);
        $gid = $db->fetch_field($q, 'gid');
        return $gid ? (int)$gid : null;
    }
}

/** Bundled source: keep byte-identical to advancedfunctionality/avatar.php. */
function af_avatar_runtime_source(): string
{
    return <<<'AF_AVATAR_RUNTIME_SOURCE'
<?php
/** Shared avatar contracts; persistence remains owned by MyBB/APF. */
if (!defined('IN_MYBB')) die('No direct access');

function af_avatar_state(string $role): array
{
    global $mybb,$db;
    $uid=(int)($mybb->user['uid']??0);
    if ($uid<=0 || empty($mybb->usergroup['canusercp']) || !in_array($role,['primary','secondary'],true)) error_no_permission();
    $path='';$dimensions='';$type='';
    if ($role==='primary') {
        $row=$db->fetch_array($db->simple_select('users','avatar,avatardimensions,avatartype',"uid='{$uid}'",['limit'=>1]));
        if (!$row) throw new RuntimeException('Не удалось прочитать сохранённый аватар пользователя.');
        $url=(string)$row['avatar'];$dimensions=(string)$row['avatardimensions'];$type=(string)$row['avatartype'];
        if ($type==='upload') {
            $candidate=strtok($url,'?');
            $path=str_starts_with($candidate,'/')?$candidate:rtrim(MYBB_ROOT,'/').'/'.$candidate;
            $root=realpath((string)$mybb->settings['avataruploadpath']);
            $actual=realpath($path);
            $path=$root && $actual && str_starts_with($actual,$root.DIRECTORY_SEPARATOR)?$actual:'';
        }
    } else {
        if (!function_exists('af_apf_is_enabled') || !af_apf_is_enabled()) throw new RuntimeException('Обработчик аватара персонажа отключён.');
        // Read the existing APF storage, not a user-supplied uid or URL.
        unset($GLOBALS['af_apf_system_value_cache'][$uid.':'.AF_APF_SECONDARY_AVATAR_KEY]);
        $relative=af_apf_secondary_avatar_path($uid);$url=af_apf_get_secondary_avatar($uid);
        $path=$relative!==''?rtrim(MYBB_ROOT,'/').'/'.$relative:'';$type=$relative!==''?'upload':'';
    }
    $hash=$path!=='' && is_file($path)?hash_file('sha256',$path):'';
    return ['uid'=>$uid,'role'=>$role,'url'=>$url,'has_avatar'=>$url!=='','dimensions'=>$dimensions,'type'=>$type,
        'mime'=>$path!=='' && is_file($path)?((@getimagesize($path))['mime']??''):'',
        'version'=>hash('sha256',json_encode([$url,$dimensions,$type,$hash],JSON_UNESCAPED_SLASHES))];
}

function af_avatar_json(array $data,int $status=200): void
{
    // Core's shutdown buffer also runs after exit; JSON must bypass HTML providers.
    $GLOBALS['af_disable_pre_output'] = true;
    http_response_code($status);header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');
    echo json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;
}

/** Only called after an owning handler has committed; verify the actual stored value. */
function af_avatar_saved_response(string $role,string $expected): void
{
    global $mybb;
    if ($mybb->get_input('atf_avatar_async')!=='1') return;
    verify_post_check($mybb->get_input('my_post_key'));
    try {
        $state=af_avatar_state($role);
        $actual=$role==='primary'?$state['url']:af_apf_secondary_avatar_path((int)$mybb->user['uid']);
        if ($state['type']==='upload' && $state['has_avatar'] && $state['mime']==='') throw new RuntimeException('Данные записаны, но файл аватара недоступен. Обновите страницу и обратитесь к администратору.');
        if ($actual!==$expected && $actual!==stripslashes($expected)) throw new RuntimeException('Проверка сохранённых данных аватара не прошла. Обновите страницу перед следующей попыткой.');
        af_avatar_json(['ok'=>true,'avatar'=>$state]);
    } catch (RuntimeException $e) {af_avatar_json(['ok'=>false,'error'=>$e->getMessage()],500);}
}

function af_avatar_native_saved(): void
{
    global $updated_avatar;
    if (isset($updated_avatar['avatar'])) af_avatar_saved_response('primary',(string)$updated_avatar['avatar']);
}

/** Read-only recovery after an ambiguous response: never repeats a save. */
function af_avatar_state_route(): void
{
    global $mybb;
    if ($mybb->get_input('action')!=='af_avatar_state' && !($mybb->get_input('action')==='avatar' && $mybb->get_input('af_avatar_state')==='1')) return;
    verify_post_check($mybb->get_input('my_post_key'));
    try {af_avatar_json(['ok'=>true,'avatar'=>af_avatar_state($mybb->get_input('role'))]);}
    catch (RuntimeException $e) {af_avatar_json(['ok'=>false,'error'=>$e->getMessage()],422);}
}

/** One source for server validation, Gallery, input accept and client limits. */
function af_avatar_capabilities(string $role): array
{
    global $mybb,$cache;
    $types=['image/jpeg'=>IMAGETYPE_JPEG,'image/png'=>IMAGETYPE_PNG,'image/webp'=>IMAGETYPE_WEBP,'image/gif'=>IMAGETYPE_GIF];
    if ($role==='secondary') return ['mimes'=>array_keys($types),'image_types'=>$types,'mime_limits'=>[],
        'max_bytes'=>max(0,(int)($mybb->settings['maxavatarsize']??0))*1024,'max_width'=>0,'max_height'=>0,'webp_target'=>'','notice'=>''];
    $limits=[];
    foreach ((array)$cache->read('attachtypes') as $type) {
        if (!empty($type['avatarfile']) && is_member($type['groups']) && (int)$type['maxsize']>0) $limits[strtolower($type['mimetype'])]=(int)$type['maxsize']*1024;
    }
    $target=isset($limits['image/png'])?'image/png':(isset($limits['image/jpeg'])?'image/jpeg':'');
    $decoder=function_exists('imagecreatefromwebp') && ($target==='image/png'?function_exists('imagepng'):function_exists('imagejpeg'));
    $notice='';
    if (isset($limits['image/webp']) && (!$decoder || $target==='')) {
        $notice=$target===''?'Для WebP необходимо разрешить PNG или JPG в типах аватаров ACP.':'Для обработки WebP на сервере требуется GD с поддержкой WebP.';
        unset($limits['image/webp']);
    }
    if (isset($limits['image/bmp'])) $types['image/bmp']=IMAGETYPE_BMP;
    $types=array_intersect_key($types,$limits);
    $dims=preg_split('/[x|]/i',(string)($mybb->settings['maxavatardims']??''));
    return ['mimes'=>array_keys($types),'image_types'=>$types,'mime_limits'=>array_intersect_key($limits,$types),
        'max_bytes'=>(int)round(max(0,(float)($mybb->settings['avatarsize']??0))*1024),'max_width'=>max(0,(int)($dims[0]??0)),
        'max_height'=>max(0,(int)($dims[1]??0)),'webp_target'=>$target,'notice'=>$notice];
}

function af_avatar_failure(string $message): void
{
    global $mybb;
    if ($mybb->get_input('atf_avatar_async')==='1') af_avatar_json(['ok'=>false,'error'=>$message],422);
    error(htmlspecialchars_uni($message));
}

/** Convert only the genuine multipart temp file; the original Gallery file is never touched. */
function af_avatar_primary_compat(): void
{
    global $mybb;
    if ($mybb->request_method!=='post' || !empty($mybb->input['remove'])) return;
    $file=$_FILES['avatarupload']??[];
    if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return;
    $info=@getimagesize($file['tmp_name']);
    if (($info[2]??0)!==IMAGETYPE_WEBP) return;
    verify_post_check($mybb->get_input('my_post_key'));
    if (empty($mybb->user['uid']) || empty($mybb->usergroup['canusercp']) || empty($mybb->usergroup['canuploadavatars'])) error_no_permission();
    $caps=af_avatar_capabilities('primary');
    if (!in_array('image/webp',$caps['mimes'],true)) af_avatar_failure($caps['notice']?:'WebP не разрешён для аватаров вашей группы.');
    $bytes=filesize($file['tmp_name']);$limit=$caps['mime_limits']['image/webp'];
    if ($caps['max_bytes']>0) $limit=min($limit,$caps['max_bytes']);
    if ($bytes<=0 || $bytes>$limit) af_avatar_failure('WebP превышает допустимый размер '.round($limit/1024,2).' КБ.');
    // VP8X animation bit is authoritative; never flatten an animated WebP silently.
    $stream=@fopen($file['tmp_name'],'rb');
    if (!$stream) af_avatar_failure('Временный файл загрузки недоступен. Выберите изображение повторно.');
    $header=fread($stream,30);fclose($stream);
    if (substr($header,12,4)==='VP8X' && (ord($header[20])&2)) af_avatar_failure('Анимированный WebP нельзя безопасно преобразовать для MyBB. Используйте GIF подходящего размера.');
    $tooLarge=($caps['max_width'] && $info[0]>$caps['max_width']) || ($caps['max_height'] && $info[1]>$caps['max_height']);
    $resize=($mybb->settings['avatarresizing']??'')==='auto' || (($mybb->settings['avatarresizing']??'')==='user' && $mybb->get_input('auto_resize')==='1');
    if ($tooLarge && !$resize) af_avatar_failure('Изображение превышает допустимые размеры '.($caps['max_width']?:'∞').' × '.($caps['max_height']?:'∞').' px.');
    if ($info[0]*$info[1]>16000000) af_avatar_failure('Изображение слишком велико для безопасной обработки. Уменьшите его разрешение.');
    $memory=(string)ini_get('memory_limit');
    if (preg_match('/^(\d+)([KMG]?)$/i',$memory,$m)) {
        $available=(int)$m[1]*1024**([''=>0,'K'=>1,'M'=>2,'G'=>3][strtoupper($m[2])]);
        if ($info[0]*$info[1]*12+memory_get_usage(true)>$available*.8) af_avatar_failure('Недостаточно памяти для обработки этого изображения. Уменьшите его разрешение.');
    }
    $image=@imagecreatefromwebp($file['tmp_name']);
    if (!$image) af_avatar_failure('Не удалось декодировать WebP. Файл повреждён или его вариант не поддерживается.');
    $temporary=@tempnam(sys_get_temp_dir(),'af-avatar-');
    if (!$temporary) {unset($image);af_avatar_failure('Не удалось подготовить временную копию аватара.');}
    try {
        if ($caps['webp_target']==='image/png') {
            imagealphablending($image,false);imagesavealpha($image,true);
            $ok=@imagepng($image,$temporary);$extension='png';
        } else {$ok=@imagejpeg($image,$temporary,92);$extension='jpg';}
        unset($image);
        if (!$ok || !getimagesize($temporary)) throw new RuntimeException('Не удалось подготовить совместимую копию WebP.');
        $outputSize=filesize($temporary);$outputLimit=$caps['mime_limits'][$caps['webp_target']];
        if ($caps['max_bytes']>0) $outputLimit=min($outputLimit,$caps['max_bytes']);
        if (!$tooLarge && $outputSize>$outputLimit) throw new RuntimeException('Подготовленная копия превышает лимит '.round($outputLimit/1024,2).' КБ. Уменьшите изображение.');
        // Overwrite rather than move: PHP still recognizes this path as a genuine uploaded file.
        if (!@copy($temporary,$file['tmp_name'])) throw new RuntimeException('Не удалось передать подготовленный аватар обработчику MyBB.');
        $_FILES['avatarupload']['name']='avatar.'.$extension;
        $_FILES['avatarupload']['type']=$caps['webp_target'];
        $_FILES['avatarupload']['size']=$outputSize;
    } catch (RuntimeException $e) {@unlink($temporary);af_avatar_failure($e->getMessage());}
    finally {@unlink($temporary);}
}
AF_AVATAR_RUNTIME_SOURCE . "\n";
}

/** Restore the AF-owned helper before addon discovery; never fetch executable code. */
function af_ensure_avatar_runtime(): void
{
    $target = AF_BASE.'avatar.php';
    $source = af_avatar_runtime_source();
    if (is_file($target) && @file_get_contents($target) === $source) return;
    $temporary = @tempnam(AF_BASE, '.avatar-');
    if ($temporary === false) throw new RuntimeException('AF: cannot create avatar.php installation file. Check directory permissions.');
    try {
        if (@file_put_contents($temporary, $source, LOCK_EX) !== strlen($source)
            || !@chmod($temporary, 0644) || !@rename($temporary, $target)) {
            throw new RuntimeException('AF: cannot install avatar.php. Check directory permissions.');
        }
        clearstatcache(true, $target);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($target, true);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

/** Register in Core, independently of the ATF UI hook lifecycle. */
function advancedfunctionality_avatar_state_bridge(): void
{
    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'usercp.php') return;
    global $mybb;
    if ($mybb->get_input('action') !== 'af_avatar_state'
        && !($mybb->get_input('action') === 'avatar' && $mybb->get_input('af_avatar_state') === '1')) return;
    advancedfunctionality_bootstrap_addons();
    require_once AF_BASE.'avatar.php';
    af_avatar_state_route();
}

function af_ensure_scaffold(bool $force_refresh = false): void
{
    foreach ([AF_BASE, AF_ADDONS, AF_ADMIN, AF_ASSETS, AF_CACHE] as $dir) {
        if (!is_dir($dir)) @mkdir($dir, 0777, true);
    }
    foreach ([AF_LANG_EN, AF_LANG_EN_ADMIN, AF_LANG_RU, AF_LANG_RU_ADMIN] as $dir) {
        if (!is_dir($dir)) @mkdir($dir, 0777, true);
    }

    af_ensure_avatar_runtime();

    // Migrate the old generated AF_Admin copy to a bootstrap-only router.
    af_ensure_admin_router_proxy();

    // --- 2) Админ-модуль: module_meta.php + index.php-прокси (в РЕАЛЬНУЮ папку админки)
    $adminAbs = af_admin_absdir();
    $modDir   = rtrim($adminAbs,'/').'/modules/'.AF_PLUGIN_ID;
    if (!is_dir($modDir)) { @mkdir($modDir, 0777, true); }

    // 2.1 module_meta.php — системный левый сайдбар с динамическими подпунктами
    $metaFile = $modDir.'/module_meta.php';
    if ($force_refresh || !is_file($metaFile)
        || !str_contains((string)@file_get_contents($metaFile), 'af_studio_acp_permissions_v2')) {
        $s  = <<<PHP
<?php
if (!defined('IN_MYBB')) die('No direct access');

/**
 * Интеграция AF в системный левый сайдбар MyBB.
 * Подпункты набираются из ВКЛЮЧЁННЫХ аддонов, у которых manifest['admin']['slug'] задан.
 */
function advancedfunctionality_meta()
{
    global \$page, \$mybb, \$lang;

    // Подтягиваем основной файл плагина, чтобы были доступны af_* хелперы
    require_once MYBB_ROOT.'inc/plugins/advancedfunctionality.php';
    \$lang->load('advancedfunctionality');

    // Базовые подпункты
    \$sub_menu   = [];
    \$sub_menu[] = [
        'id'    => 'index',
        'title' => (string)(\$lang->af_admin_menu_overview ?? 'Обзор аддонов'),
        'link'  => 'index.php?module=advancedfunctionality',
    ];
    \$sub_menu[] = [
        'id'    => 'view_theme_stylesheets',
        'title' => (string)(\$lang->af_theme_stylesheets_title ?? 'Theme Stylesheets'),
        'link'  => 'index.php?module=advancedfunctionality&af_view=theme_stylesheets',
    ];

    // Динамические подпункты из включённых аддонов с admin-страницами
    \$addons = af_discover_addons();
    foreach (\$addons as \$meta) {
        if (empty(\$meta['admin']['slug'])) { continue; }
        if (!af_is_addon_enabled(\$meta['id'])) { continue; }

        \$slug  = preg_replace('~[^a-z0-9_\\-]+~i', '', (string)\$meta['admin']['slug']);
        \$title = !empty(\$meta['admin']['title']) ? \$meta['admin']['title'] : \$meta['name'];

        \$sub_menu[] = [
            'id'    => 'view_'.\$slug,
            'title' => \$title,
            'link'  => 'index.php?module=advancedfunctionality&af_view='.rawurlencode(\$slug),
        ];

        if (!empty(\$meta['admin']['menu']) && is_array(\$meta['admin']['menu'])) {
            foreach (\$meta['admin']['menu'] as \$menuItem) {
                if (!is_array(\$menuItem)) { continue; }
                \$menuDo = preg_replace('~[^a-z0-9_\\-]+~i', '', (string)(\$menuItem['do'] ?? ''));
                if (\$menuDo === '') { continue; }
                \$menuTitle = trim((string)(\$menuItem['title'] ?? ''));
                if (\$menuTitle === '') { continue; }

                \$sub_menu[] = [
                    'id'    => 'view_'.\$slug.'_'.\$menuDo,
                    'title' => \$menuTitle,
                    'link'  => 'index.php?module=advancedfunctionality&af_view='.rawurlencode(\$slug).'&do='.rawurlencode(\$menuDo),
                ];
            }
        }
    }

    // Регистрируем пункт верхнего уровня + подпункты
    \$page->add_menu_item((string)(\$lang->af_admin_title ?? 'Advanced functionality'), 'advancedfunctionality', 'index.php?module=advancedfunctionality', 60, \$sub_menu);
    return true;
}

/**
 * Подсветка активного подпункта и выбор файла контроллера.
 * Мы всегда возвращаем 'index.php' — дальше роутер AF разбирает af_view сам.
 */
function advancedfunctionality_action_handler(\$action)
{
    global \$page, \$mybb, \$lang;
    \$page->active_module = 'advancedfunctionality';

    \$view = \$mybb->get_input('af_view');
    \$do = preg_replace('~[^a-z0-9_\\-]+~i', '', (string)\$mybb->get_input('do'));
    if (\$view) {
        \$viewSafe = preg_replace('~[^a-z0-9_\\-]+~i', '', (string)\$view);
        \$page->active_action = 'view_'.\$viewSafe.((\$do !== '') ? ('_'.\$do) : '');
        return 'index.php';
    }

    \$page->active_action = 'index';
    return 'index.php';
}

/** Права доступа модуля */
function advancedfunctionality_admin_permissions()
{
    return [
        'name'        => 'Advanced functionality',
        'permissions' => [
            'index' => 'Доступ',
            'owner_purge' => 'Отдельное удаление данных аддона (Purge)',
            // af_studio_acp_permissions_v2
            'atf_studio_view' => 'ATF Studio · View',
            'atf_studio_create' => 'ATF Studio · Create families',
            'atf_studio_edit' => 'ATF Studio · Edit drafts',
            'atf_studio_preview' => 'ATF Studio · Preview components',
            'atf_studio_assets' => 'ATF Studio · Manage and upload resources',
            'atf_studio_css' => 'ATF Studio · Edit CSS',
            'atf_studio_templates' => 'ATF Studio · Edit templates',
            'atf_studio_javascript' => 'ATF Studio · Edit Trusted JS',
            'atf_studio_accept' => 'ATF Studio · Accept staged builds',
            'atf_studio_publish' => 'ATF Studio · Publish',
            'atf_studio_publish_trusted' => 'ATF Studio · Publish Trusted JS',
            'atf_studio_rollback' => 'ATF Studio · Roll back',
            'atf_studio_import' => 'ATF Studio · Import',
            'atf_studio_export' => 'ATF Studio · Export',
            'atf_studio_delete' => 'ATF Studio · Delete resources',
            'atf_studio_security' => 'ATF Studio · Manage security',
        ],
        'disporder'   => 60
    ];
}
PHP;
        @file_put_contents($metaFile, $s);
    }

    // 2.2 index.php — прокси в наш router.php (без изменений)
    $idx = $modDir.'/index.php';
    if (!is_file($idx) || $force_refresh) {
        $code = <<<PHP
<?php
if (!defined('IN_MYBB')) die('No direct access');
require_once MYBB_ROOT.'inc/plugins/advancedfunctionality/admin/router.php';
PHP;
        @file_put_contents($idx, $code);
    }
}





function af_admin_router_proxy_contents(): string
{
    return <<<'PHP'
<?php
if (!defined('IN_MYBB')) {
    die('No direct access');
}

require_once MYBB_ROOT.'inc/plugins/advancedfunctionality.php';

AF_Admin::dispatch();
PHP;
}

/** Ensure the plugin-owned ACP router contains no implementation code. */
function af_ensure_admin_router_proxy(): bool
{
    $router = AF_ADMIN.'router.php';
    $proxy = af_admin_router_proxy_contents();

    if (is_file($router) && (string)@file_get_contents($router) === $proxy) {
        return true;
    }

    return @file_put_contents($router, $proxy, LOCK_EX) === strlen($proxy);
}


function af_write_admin_proxy(): void
{
    $adminAbs = af_admin_absdir();
    $proxyDir = rtrim($adminAbs,'/').'/modules/'.AF_PLUGIN_ID;
    if (!is_dir($proxyDir)) @mkdir($proxyDir, 0777, true);

    // В админке IN_MYBB уже определён — лишние init/require не нужны.
    $code = <<<PHP
<?php
if (!defined('IN_MYBB')) die('No direct access');
require_once MYBB_ROOT.'inc/plugins/advancedfunctionality/admin/router.php';
PHP;
    @file_put_contents($proxyDir.'/index.php', $code);
}



function af_write_cache(string $key, string $value): void
{
    @file_put_contents(AF_CACHE.$key.'.txt', $value);
}

function af_theme_stylesheet_write_last_sync(array $result): void
{
    $payload = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (is_string($payload)) {
        @file_put_contents(AF_CACHE.'theme_stylesheets_last_sync.json', $payload."\n", LOCK_EX);
    }
}

function af_theme_stylesheet_read_last_sync(): array
{
    $raw = @file_get_contents(AF_CACHE.'theme_stylesheets_last_sync.json');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : [];
}

/** Keep activation non-fatal while reporting per-source stylesheet sync failures. */
function af_handle_lifecycle_theme_stylesheet_sync(string $operation, array $result): void
{
    if (empty($result['errors'])) {
        return;
    }
    foreach ($result['errors'] as $error) {
        $themeTid = (int)($error['theme_tid'] ?? 0);
        $message = (string)($error['message'] ?? 'unknown stylesheet sync error');
        af_theme_stylesheets_log($operation.' failed: '.$message, '__sync__', 'theme='.$themeTid);
    }
    if (function_exists('flash_message')) {
        $first = (array)reset($result['errors']);
        flash_message('AF stylesheet sync failed: '.(string)($first['message'] ?? 'unknown stylesheet sync error'), 'error');
    }
}

function af_run_lifecycle_theme_stylesheet_sync(string $operation): array
{
    try {
        af_theme_stylesheets_install_schema(true);
        $result = af_sync_theme_stylesheets(false);
    } catch (Throwable $error) {
        $result = [
            'timestamp' => defined('TIME_NOW') ? TIME_NOW : time(), 'themes' => [],
            'errors' => [['theme_tid' => 0, 'message' => get_class($error).': '.$error->getMessage()]],
        ];
        af_theme_stylesheet_write_last_sync($result);
    }
    af_handle_lifecycle_theme_stylesheet_sync($operation, $result);
    return $result;
}

function af_gateway_signature(): string
{
    return 'AF-GENERATED: advancedfunctionality_gateway v2';
}


/**
 * Пишет/обновляет runtime gateway-файл в корне форума из stub-файла.
 * - если runtime уже существует БЕЗ нашей сигнатуры — не трогаем
 * - если существует с сигнатурой — обновляем при отличии
 */
function af_ensure_gateway_runtime(bool $force_refresh = false): void
{
    $stub = AF_GATEWAY_STUB;
    $dst  = AF_GATEWAY_RUNTIME;

    if (!is_file($stub)) {
        return;
    }

    $code = (string)@file_get_contents($stub);
    if ($code === '') {
        return;
    }

    // Базовый маркер "нашести" — принимаем любую версию (v1/v2/будущие)
    $baseMarker = 'AF-GENERATED: advancedfunctionality_gateway';

    // Stub должен содержать базовый маркер и текущую сигнатуру (защита от "левых" файлов)
    if (strpos($code, $baseMarker) === false || strpos($code, af_gateway_signature()) === false) {
        return;
    }

    if (is_file($dst)) {
        $cur = (string)@file_get_contents($dst);

        // Если runtime вообще не наш (нет базового маркера) — не трогаем
        if (strpos($cur, $baseMarker) === false) {
            return;
        }

        // Если не форсим и контент идентичен — не перезаписываем
        if (!$force_refresh && $cur === $code) {
            return;
        }
    }

    @file_put_contents($dst, $code, LOCK_EX);
}


/** Подключает runtime gateway (или stub как fallback), чтобы функция роутера точно существовала */
function af_require_gateway_router(): void
{
    if (function_exists('af_gateway_xmlhttp_router')) {
        return;
    }

    if (is_file(AF_GATEWAY_RUNTIME)) {
        require_once AF_GATEWAY_RUNTIME;
        return;
    }

    if (is_file(AF_GATEWAY_STUB)) {
        require_once AF_GATEWAY_STUB;
        return;
    }
}


function af_find_gid(string $group_name): ?int
{
    global $db;
    $q = $db->simple_select('settinggroups','gid',"name='".$db->escape_string($group_name)."'", ['limit'=>1]);
    $gid = $db->fetch_field($q, 'gid');
    return $gid ? (int)$gid : null;
}

function af_ensure_settinggroup(string $name, string $title, string $desc): int
{
    global $db;
    $gid = af_find_gid($name);
    if ($gid) return $gid;

    $max = $db->fetch_field($db->simple_select('settinggroups','MAX(disporder) AS m'), 'm');
    $disp = (int)$max + 1;

    $ins = [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'disporder'   => $disp,
        'isdefault'   => 0
    ];
    $db->insert_query('settinggroups', $ins);
    return (int)$db->insert_id();
}

function af_ensure_setting(string $group_name, string $name, string $title, string $desc, string $type, string $value, int $disporder, bool $preserveExistingValue = false): void
{
    global $db;

    // 0) На всякий случай — нормализуем имя (MyBB обычно хранит латиницу/нижнее подчёркивание)
    $name = preg_replace('~[^a-z0-9_]+~i', '_', $name);

    // 1) Гарантируем группу
    $gid = af_find_gid($group_name);
    if (!$gid)
    {
        $gid = af_ensure_settinggroup($group_name, $group_name, $group_name);
    }

    // 2) Найдём все строки с таким же name (возможны дубликаты после старых тестов)
    $name_esc = $db->escape_string($name);
    $dupes_q  = $db->simple_select('settings', 'sid,gid', "name='{$name_esc}'");
    $sids     = [];
    while ($row = $db->fetch_array($dupes_q)) {
        $sids[] = (int)$row['sid'];
    }

    // 3) Если ничего не нашли — просто вставим
    if (!$sids)
    {
        $row = [
            'name'        => $name_esc,
            'title'       => $db->escape_string($title),
            'description' => $db->escape_string($desc),
            'optionscode' => $db->escape_string($type),
            'value'       => $db->escape_string($value),
            'disporder'   => (int)$disporder,
            'gid'         => (int)$gid,
        ];
        $db->insert_query('settings', $row);
        return;
    }

    // 4) Если нашлась хотя бы одна — оставим первую как «каноническую», остальные удалим
    $keep_sid = array_shift($sids); // первая найденная
    if (!$preserveExistingValue && !empty($sids)) {
        $db->delete_query('settings', "sid IN (".implode(',', array_map('intval',$sids)).")");
    }

    // 5) Обновим «каноническую» запись по содержимому (и переведём её в верный gid)
    $row = [
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'optionscode' => $db->escape_string($type),
        'disporder'   => (int)$disporder,
        'gid'         => (int)$gid,
    ];
    if (!$preserveExistingValue) $row['value'] = $db->escape_string($value);
    $db->update_query('settings', $row, "sid=".(int)$keep_sid);
}


/* =================== LANG: ядро и аддоны =================== */
/**
 * Создаёт/обновляет языковые файлы ядра (RU/EN фронт+админ).
 * $force=true — перезаписать.
 */
function af_ensure_core_languages(bool $force = false): void
{
    require_once AF_BASE . 'presentation/character-catalog/language.php';

    // RU фронт
    af_write_lang_file(
        AF_LANG_RU.'advancedfunctionality.lang.php',
        [
            'af' => 'Advanced functionality',
        ] + af_character_catalog_language('russian') + af_post_sync_language('russian'),
        $force
    );

    // RU админ
    af_write_lang_file(
        AF_LANG_RU_ADMIN.'advancedfunctionality.lang.php',
        [
            'af_admin_title'   => 'Расширенный функционал',
            'af_acp_description' => 'Управление внутренними расширениями',
            'af_acp_addons' => 'Аддоны',
            'af_acp_styles' => 'Стили',
            'af_acp_diagnostics' => 'Диагностика',
            'af_acp_recovery' => 'Восстановление',
            'af_acp_search' => 'Поиск аддонов',
            'af_acp_all' => 'Все состояния',
            'af_acp_pending' => 'Требуется восстановление',
            'af_acp_filtered' => 'Аддон «{1}» больше не соответствует выбранному фильтру.',
            'af_lc_current' => 'Актуальная версия',
            'af_lc_version_unknown' => 'Версия исходников или установленного аддона неизвестна. Проверьте диагностику.',
            'af_lc_source_help' => 'Исходники — версия файлов на сервере.',
            'af_lc_installed_help' => 'Установленная версия подтверждается завершённой операцией аддона.',
            'af_lc_upgrade_help' => 'Обновление применяет изменения из уже загруженных на сервер файлов.',
            'af_lc_repair' => 'Восстановить компоненты',
            'af_lc_repaired' => 'Компоненты аддона восстановлены.',
            'af_acp_close' => 'Закрыть',
            'af_acp_navigation' => 'Меню ACP',
            'af_acp_appearance' => 'Оформление ACP',
            'af_acp_apply' => 'Применить',
            'af_tbl_name_desc' => 'Название и описание',
            'af_tbl_version'   => 'Версия',
            'af_tbl_status'    => 'Статус',
            'af_tbl_toggle'    => 'Переключить',
            'af_tbl_settings'  => 'Параметры',
            'af_no_addons'     => 'Внутренние плагины (аддоны) не найдены.',
            'af_on'            => 'Включён',
            'af_off'           => 'Отключён',
            'af_lc_actions' => 'Действия',
            'af_lc_maintenance' => 'Обслуживание',
            'af_lc_diagnostic' => 'Диагностика',
            'af_lc_owner_acp' => 'Панель аддона',
            'af_lc_danger' => 'Опасные операции',
            'af_lc_uninstall' => 'Деинсталлировать',
            'af_lc_purge' => 'Purge · предпросмотр',
            'af_lc_upgrade' => 'Обновить',
            'af_lc_updated' => 'Аддон обновлён.',
            'af_lc_source' => 'Исходники',
            'af_lc_installed' => 'Установленная версия',
            'af_lc_unknown' => 'Не определено',
            'af_lc_update_available' => 'Доступно обновление',
            'af_lc_older_sources' => 'Исходники старше подтверждённой установки. Сверьте пакет и схему.',
            'af_lc_uninstalled' => 'Деинсталлирован',
            'af_lc_uninstalled_success' => 'Воспроизводимая инфраструктура удалена. Данные сохранены.',
            'af_lc_owner_missing' => 'Безопасная операция владельца недоступна.',
            'af_lc_state_unknown' => 'Состояние установки не подтверждено. Проверьте диагностику.',
            'af_lc_disable_first' => 'Сначала отключите аддон.',
            'af_lc_enable_first' => 'Сначала включите аддон.',
            'af_lc_dependencies' => 'Блокирующие зависимости',
            'af_lc_plan_changed' => 'План или состояние аддона изменились. Откройте актуальный предпросмотр.',
            'af_lc_resume' => 'Возобновить обслуживание',
            'af_lc_resume_first' => 'Требуется завершить или безопасно восстановить предыдущую операцию.',
            'af_lc_confirm_required' => 'Требуется подтверждение актуального предпросмотра.',
            'af_lc_confirm_uninstall' => 'Подтверждаю деинсталляцию указанного аддона.',
            'af_lc_retention' => 'Данные и настройки владельца сохраняются. Для дальнейшей работы потребуется штатное включение.',
            'af_lc_cancel' => 'Отмена',
            'af_lc_continue' => 'Продолжить операцию',
            'af_lc_legacy' => 'Исправление legacy',
            'af_lc_prepare_storage' => 'Подготовка хранилища шаблонов ATF',
            'af_lc_storage_reason' => 'Владение ATF требует транзакций InnoDB для атомарного изменения шаблона и его записи в журнале.',
            'af_lc_storage_backup' => 'Конвертация сохраняет данные и может временно блокировать таблицы. Выделите окно обслуживания, проверьте место и создайте резервную копию БД. Отметка ниже подтверждает создание копии. Проверку восстановления проведите отдельно.',
            'af_lc_backup_created' => 'Резервная копия базы данных создана.',
            'af_lc_table' => 'Таблица',
            'af_lc_engine' => 'Движок',
            'af_lc_create_innodb' => 'Будет создана владельцем · InnoDB',
            'af_lc_environment' => 'Совместимость окружения и восстановление',
            'af_lc_check' => 'Проверить окружение',
            'af_lc_backup_guide' => 'Перед обновлением MyBB сохраните согласованный снимок БД, файлов MyBB, Core и аддонов, конфигурации, медиа и планировщика. Зафиксируйте версии среды и схем. Проверьте восстановление на изолированной копии. После работы штатного upgrader откройте эту проверку до обслуживания аддонов.',
            'af_lc_recovery_guide' => 'После сбоя сначала сохраните текущее состояние и сравните его со снимком, включая более поздние покупки. Для частичной подготовки ATF обновите план таблиц и повторите исходную операцию. При несовместимой схеме проверьте восстановление согласованных файлов и БД на копии. Откат только файлов допустим после проверки совместимости схемы.',
            'af_lc_reviewed_recovery' => 'Я сверил согласованность снимка, схемы и текущих данных. Сохранить новый baseline после успешной проверки.',
            'af_lc_mybb_rollback' => 'Обнаружен откат версии MyBB. Структура базы данных может не соответствовать установленной версии движка. Рекомендуется восстановить согласованную резервную копию файлов и базы данных.',
            'af_lc_remove_advancedchronology' => 'Будут удалены принадлежащие аддону маршруты. Эпизоды, журнал и конфигурация сохраняются.',
            'af_lc_remove_advancedcharacters' => 'Будет удалена принадлежащая аддону копия маршрута. Каталог персонажей и настройки сохраняются.',
            'af_lc_remove_advancedjsbandle' => 'Будут сняты принадлежащие аддону маркеры headerinclude. Настройки сохраняются.',
            'af_lc_remove_advancedrules' => 'Черновики, публикации, исходные правила, шаблоны и настройки сохраняются.',
            'af_lc_remove_balance' => 'Будет удалена принадлежащая Balance копия маршрута. Балансы, журнал проводок и настройки сохраняются.',
            'af_lc_remove_advancedappearance' => 'Будут удалены принадлежащие Appearance копии маршрутов. Пресеты, назначения, история покупок и изменения шаблонов сохраняются.',
            'af_lc_remove_advancedfontawesome' => 'Будут сняты маркеры headerinclude и установленный ACP bridge. Иконки форумов и определение MyCode сохраняются.',
            'af_lc_remove_advancedgallery' => 'Будет удалена принадлежащая Gallery копия маршрута. Каталог, файлы и настройки хранилища сохраняются.',
            'af_lc_remove_advancedprofilefields' => 'Будут сняты принадлежащие APF патчи и исходные шаблоны APF без пользовательских изменений. Поля, значения и настройки сохраняются.',
            'af_lc_remove_advancedprofileui' => 'Будут сняты принадлежащие APUI подмены шаблонов. Архив и настройки сохраняются.',
            'af_lc_remove_fakeonline' => 'Будет снята принадлежащая FakeOnline задача. Состояние симуляции сохраняется.',
            'af_btn_enable'    => 'Включить',
            'af_btn_disable'   => 'Отключить',
            'af_open_settings' => 'Открыть параметры',
            'af_addon_enabled' => 'Аддон включён.',
            'af_afo_bridge_modified' => 'Откройте список плагинов MyBB, проверьте изменённый мост AdvancedFontAwesome и отключите его штатным действием.',
            'af_external_plugins' => 'Внешние плагины',
            'af_task_sync_failed' => 'Синхронизация задач MyBB не завершена ({1}). Сведения сохранены в диагностике жизненного цикла AF.',
            'af_task_plugin_active' => 'AF активирован. ',
            'af_task_plugin_inactive' => 'AF отключён. ',
            'af_addon_disabled'=> 'Аддон отключён.',
            'af_author'        => 'Автор',
            'af_admin_menu_overview' => 'Обзор аддонов',
            'af_theme_stylesheets_title' => 'Стили тем AF',
            'af_theme_stylesheets_help' => 'Сервисная страница регистрации и обслуживания стилей тем, управляемых AF.',
            'af_theme_stylesheets_ui_theme' => 'Тема',
            'af_theme_stylesheets_ui_filter' => 'Фильтр',
            'af_theme_stylesheets_ui_all' => 'Все',
            'af_theme_stylesheets_ui_theme_mode' => 'Theme',
            'af_theme_stylesheets_ui_file_mode' => 'File',
            'af_theme_stylesheets_ui_customized' => 'Изменённые',
            'af_theme_stylesheets_ui_attention' => 'Требуют внимания',
            'af_theme_stylesheets_ui_search' => 'Поиск',
            'af_theme_stylesheets_ui_search_hint' => 'Addon или CSS-файл',
            'af_theme_stylesheets_ui_plugins' => 'Плагины',
            'af_theme_stylesheets_ui_empty' => 'Для выбранной темы CSS sources не найдены.',
            'af_theme_stylesheets_ui_editor' => 'CSS редактор',
            'af_theme_stylesheets_ui_select_source' => 'Выберите плагин со stylesheet source.',
            'af_theme_stylesheets_ui_source' => 'Источник',
            'af_theme_stylesheets_ui_mode' => 'Режим',
            'af_theme_stylesheets_ui_status' => 'Статус',
            'af_theme_stylesheets_ui_changed' => 'Изменён',
            'af_theme_stylesheets_ui_synced' => 'Синхронизирован',
            'af_theme_stylesheets_ui_needs_attention' => 'Требует внимания',
            'af_theme_stylesheets_ui_apply' => 'Применить',
            'af_theme_stylesheets_ui_save' => 'Сохранить',
            'af_theme_stylesheets_ui_restore' => 'Восстановить из файла',
            'af_theme_stylesheets_ui_switch_file' => 'Переключить в File mode',
            'af_theme_stylesheets_ui_switch_theme' => 'Переключить в Theme mode',
            'af_theme_stylesheets_ui_file_readonly' => 'Физический CSS доступен только для чтения в этом редакторе.',
            'af_theme_stylesheets_ui_technical' => 'Техническая информация',
            'af_theme_stylesheets_ui_diagnostics' => 'Диагностика синхронизации',
            'af_theme_stylesheets_ui_unsaved' => 'Есть несохранённые изменения',
            'af_theme_stylesheets_ui_unsaved_confirm' => 'В CSS есть несохранённые изменения. Покинуть страницу и потерять их?',
            'af_theme_stylesheets_sections' => 'Секции аддонов',
            'af_theme_stylesheets_structure_error' => 'Структура секций повреждена. Содержимое не перезаписано',
            'af_theme_stylesheets_legacy_status' => 'Старый формат advancedstyles.css',
            'af_theme_stylesheets_legacy_help' => 'Файл ещё не переведён в секционный формат. Обычная синхронизация не изменяет его содержимое.',
            'af_theme_stylesheets_migrate_legacy' => 'Перенести в отдельные stylesheet',
            'af_theme_stylesheets_section_editor' => 'Редактор секции CSS',
            'af_theme_stylesheets_section_help' => 'Сохраняется только выбранная секция. Серверный CSS не меняется. При изменении общего файла после открытия сохранение будет отклонено как конфликт.',
            'af_theme_stylesheets_section_save' => 'Сохранить секцию',
            'af_theme_stylesheets_section_cancel' => 'Отмена',
            'af_theme_stylesheets_repair_structure' => 'Восстановить структуру',
            'af_theme_stylesheets_help_actions' => 'Редактирование CSS и свойств выполняется в штатном редакторе stylesheet’ов ACP MyBB.',
            'af_theme_stylesheets_help_actions_title' => 'Памятка по действиям',
            'af_theme_stylesheets_col_theme_id' => 'ID темы',
            'af_theme_stylesheets_col_theme_title' => 'Название темы',
            'af_theme_stylesheets_col_addon' => 'ID аддона',
            'af_theme_stylesheets_col_logical' => 'Логический ID',
            'af_theme_stylesheets_col_name' => 'Stylesheet MyBB',
            'af_theme_stylesheets_col_seed' => 'Seed-файл',
            'af_theme_stylesheets_col_mode' => 'Режим',
            'af_theme_stylesheets_col_status' => 'Статус',
            'af_theme_stylesheets_col_attached' => 'Подключён к',
            'af_theme_stylesheets_col_sync' => 'Последняя синхронизация',
            'af_theme_stylesheets_col_actions' => 'Действия',
            'af_theme_stylesheets_empty' => 'Зарегистрированные theme stylesheets не найдены.',
            'af_theme_stylesheets_edit_stylesheet' => 'РЕДАКТИРОВАТЬ СТИЛИ',
            'af_theme_stylesheets_edit_properties' => 'РЕДАКТИРОВАТЬ СВОЙСТВА',
            'af_theme_stylesheets_integrate' => 'ИНТЕГРИРОВАТЬ В ACP',
            'af_theme_stylesheets_set_file_mode' => 'Файловый режим',
            'af_theme_stylesheets_set_theme_mode' => 'Theme-режим',
            'af_theme_stylesheets_bulk_all_theme' => 'Все → Theme mode',
            'af_theme_stylesheets_bulk_all_file' => 'Все → File mode',
            'af_theme_stylesheets_bulk_current_theme' => 'Текущая тема → Theme',
            'af_theme_stylesheets_bulk_current_file' => 'Текущая тема → File',
            'af_theme_stylesheets_bulk_filtered_theme' => 'Отфильтрованные → Theme',
            'af_theme_stylesheets_bulk_filtered_file' => 'Отфильтрованные → File',
            'af_theme_stylesheets_sync_all' => 'Синхронизировать всё',
            'af_theme_stylesheets_sync_addon' => 'Синхронизировать аддон',
            'af_theme_stylesheets_rebuild_missing' => 'Восстановить отсутствующие',
            'af_theme_stylesheets_force_resync' => 'Принудительная пересинхронизация',
            'af_theme_stylesheets_hash_status' => 'Показать статус diff/hash',
            'af_theme_stylesheets_restore_safe' => 'Восстановить из seed (safe)',
            'af_theme_stylesheets_help_integrate' => 'создаёт/подключает stylesheet в теме MyBB, чтобы его можно было редактировать через ACP.',
            'af_theme_stylesheets_help_edit_stylesheet' => 'открывает CSS stylesheet в редакторе темы.',
            'af_theme_stylesheets_help_edit_properties' => 'открывает свойства stylesheet в теме.',
            'af_theme_stylesheets_help_file_mode' => 'использовать исходный CSS-файл аддона.',
            'af_theme_stylesheets_help_theme_mode' => 'использовать theme stylesheet из ACP.',
            'af_theme_stylesheets_help_sync_addon' => 'синхронизирует данные конкретного аддона.',
            'af_theme_stylesheets_help_force_resync' => 'заменяет Theme CSS содержимым физического CSS-файла аддона; обычная синхронизация сохраняет ручные правки.',
            'af_theme_stylesheets_help_rebuild_missing' => 'восстанавливает отсутствующие stylesheet-записи.',
            'af_theme_stylesheets_filter_addon' => 'Фильтр по аддону',
            'af_theme_stylesheets_filter_all_addons' => 'Все аддоны',
            'af_theme_stylesheets_filter_theme_scope' => 'Темы',
            'af_theme_stylesheets_filter_current_theme' => 'Текущая тема',
            'af_theme_stylesheets_filter_all_themes' => 'Все темы',
            'af_theme_stylesheets_apply_filter' => 'Применить фильтр',
            'af_theme_stylesheets_clear_filter' => 'Сбросить',
            'af_theme_stylesheets_force_confirm' => 'Force Resync заменит Theme CSS содержимым физического CSS-файла аддона и удалит ручные правки. Требуется явное подтверждение.',
            'af_theme_stylesheets_diag_found' => 'найдено в теме',
            'af_theme_stylesheets_diag_seed' => 'контрольная сумма seed',
            'af_theme_stylesheets_diag_duplicate' => 'риск дубликата',
            'af_theme_stylesheets_diag_attached' => 'подключённые страницы',
            'af_theme_stylesheets_status_ok' => 'ок',
            'af_theme_stylesheets_status_not_integrated' => 'не интегрирован',
            'af_theme_stylesheets_status_bundle_source' => 'источник bundle',
            'af_theme_stylesheets_status_source_missing' => 'источник отсутствует в bundle',
            'af_theme_stylesheets_status_file_source' => 'источник file mode',
            'af_theme_stylesheets_status_bundle_detached' => 'bundle отсоединён',
            'af_theme_stylesheets_status_missing' => 'отсутствует',
            'af_theme_stylesheets_status_manual_override' => 'локально изменён в ACP',
            'af_theme_stylesheets_status_manual_override_help' => 'Этот stylesheet вручную изменён в ACP для текущей темы. Обычный sync из seed не перезаписывает такие изменения.',
            'af_theme_stylesheets_status_outdated' => 'устарел',
            'af_theme_stylesheets_status_duplicate_risk' => 'риск дубликата',
            'af_theme_stylesheets_msg_integrate' => 'Интеграция stylesheet выполнена.',
            'af_theme_stylesheets_msg_set_file_mode' => 'Режим file включён.',
            'af_theme_stylesheets_msg_set_theme_mode' => 'Режим theme включён.',
            'af_theme_stylesheets_msg_set_auto_mode' => 'Режим auto включён.',
            'af_theme_stylesheets_msg_sync_all' => 'Синхронизация всех завершена.',
            'af_theme_stylesheets_msg_sync_addon' => 'Синхронизация аддона завершена.',
            'af_theme_stylesheets_msg_rebuild_missing' => 'Восстановление отсутствующих завершено.',
            'af_theme_stylesheets_msg_force_resync' => 'Принудительная пересинхронизация завершена.',
            'af_theme_stylesheets_msg_restore_safe' => 'Безопасное восстановление завершено.',
            'af_theme_stylesheets_msg_hash_status' => 'Статус обновлён.',
        ] + af_post_sync_language('russian'),
        $force
    );

    // EN front
    af_write_lang_file(
        AF_LANG_EN.'advancedfunctionality.lang.php',
        [
            'af' => 'Advanced functionality',
        ] + af_character_catalog_language('english') + af_post_sync_language('english'),
        $force
    );

    // EN admin
    af_write_lang_file(
        AF_LANG_EN_ADMIN.'advancedfunctionality.lang.php',
        [
            'af_admin_title'   => 'Advanced functionality',
            'af_acp_description' => 'Manage internal extensions',
            'af_acp_addons' => 'Add-ons',
            'af_acp_styles' => 'Styles',
            'af_acp_diagnostics' => 'Diagnostics',
            'af_acp_recovery' => 'Recovery',
            'af_acp_search' => 'Search add-ons',
            'af_acp_all' => 'All states',
            'af_acp_pending' => 'Recovery required',
            'af_acp_filtered' => '{1} is no longer included in the selected filter.',
            'af_lc_current' => 'Up to date',
            'af_lc_version_unknown' => 'The source or installed version is unknown. Check diagnostics.',
            'af_lc_source_help' => 'Source is the version of the files on the server.',
            'af_lc_installed_help' => 'Installed is the version confirmed by a completed addon operation.',
            'af_lc_upgrade_help' => 'Update applies changes from files already uploaded to the server.',
            'af_lc_repair' => 'Repair components',
            'af_lc_repaired' => 'Addon components repaired.',
            'af_acp_close' => 'Close',
            'af_acp_navigation' => 'ACP menu',
            'af_acp_appearance' => 'ACP appearance',
            'af_acp_apply' => 'Apply',
            'af_tbl_name_desc' => 'Name & description',
            'af_tbl_version'   => 'Version',
            'af_tbl_status'    => 'Status',
            'af_tbl_toggle'    => 'Toggle',
            'af_tbl_settings'  => 'Settings',
            'af_no_addons'     => 'No internal addons found.',
            'af_on'            => 'Enabled',
            'af_off'           => 'Disabled',
            'af_lc_actions' => 'Actions',
            'af_lc_maintenance' => 'Maintenance',
            'af_lc_diagnostic' => 'Diagnostics',
            'af_lc_owner_acp' => 'Addon control panel',
            'af_lc_danger' => 'Dangerous operations',
            'af_lc_uninstall' => 'Uninstall',
            'af_lc_purge' => 'Purge preview',
            'af_lc_upgrade' => 'Update',
            'af_lc_updated' => 'Addon updated.',
            'af_lc_source' => 'Source',
            'af_lc_installed' => 'Installed version',
            'af_lc_unknown' => 'Unknown',
            'af_lc_update_available' => 'Update available',
            'af_lc_older_sources' => 'The source is older than the recorded installation. Check the package and schema.',
            'af_lc_uninstalled' => 'Uninstalled',
            'af_lc_uninstalled_success' => 'Reproducible infrastructure removed. Addon data retained.',
            'af_lc_owner_missing' => 'No verified owner operation is available.',
            'af_lc_state_unknown' => 'Installation state is unconfirmed. Check diagnostics.',
            'af_lc_disable_first' => 'Disable the addon first.',
            'af_lc_enable_first' => 'Enable the addon first.',
            'af_lc_dependencies' => 'Blocking dependencies',
            'af_lc_plan_changed' => 'The plan or addon state changed. Open a new preview.',
            'af_lc_resume' => 'Resume maintenance',
            'af_lc_resume_first' => 'Complete or recover the previous operation first.',
            'af_lc_confirm_required' => 'Confirmation from a current preview is required.',
            'af_lc_confirm_uninstall' => 'I confirm uninstalling this addon.',
            'af_lc_retention' => 'Addon data and settings are retained. Enable the addon again to resume operation.',
            'af_lc_cancel' => 'Cancel',
            'af_lc_continue' => 'Continue operation',
            'af_lc_legacy' => 'Legacy repair',
            'af_lc_prepare_storage' => 'Prepare ATF template storage',
            'af_lc_storage_reason' => 'ATF needs InnoDB transactions to change a template and its ownership record atomically.',
            'af_lc_storage_backup' => 'Conversion preserves data and may temporarily lock tables. Plan a maintenance window, check free space, and back up the database. The checkbox records that a backup was created. Verify recovery separately.',
            'af_lc_backup_created' => 'I created a database backup.',
            'af_lc_table' => 'Table',
            'af_lc_engine' => 'Engine',
            'af_lc_create_innodb' => 'Owner will create this table · InnoDB',
            'af_lc_environment' => 'Environment compatibility and recovery',
            'af_lc_check' => 'Check environment',
            'af_lc_backup_guide' => 'Before updating MyBB, capture a consistent snapshot of the database, MyBB, Core and addon files, configuration, media and scheduler. Record environment and schema versions. Verify recovery on an isolated copy. After the MyBB upgrader finishes, run this check before addon maintenance.',
            'af_lc_recovery_guide' => 'After a failure, preserve current state and compare it with the snapshot, including newer purchases. For interrupted ATF preparation, refresh the table plan and retry the original action. For an incompatible schema, verify recovery with matching files and database on an isolated copy. Roll back files alone only after checking schema compatibility.',
            'af_lc_reviewed_recovery' => 'I checked the snapshot, schema and current data. Record a new baseline if the checks succeed.',
            'af_lc_mybb_rollback' => 'MyBB rollback detected. The database structure may not match the installed engine version. Restore a consistent backup of the files and database.',
            'af_lc_remove_advancedchronology' => 'The owned route files are removed. Episodes, history and configuration are retained.',
            'af_lc_remove_advancedcharacters' => 'The owned addon route file is removed. Character data and settings are retained.',
            'af_lc_remove_advancedjsbandle' => 'Owned headerinclude markers are removed. Settings are retained.',
            'af_lc_remove_advancedrules' => 'Drafts, publications, legacy rules, templates and settings are retained.',
            'af_lc_remove_balance' => 'The owned Balance route file is removed. Balances, transactions and settings are retained.',
            'af_lc_remove_advancedappearance' => 'Owned Appearance route files are removed. Presets, assignments, purchase history and template edits are retained.',
            'af_lc_remove_advancedfontawesome' => 'The headerinclude markers and installed ACP bridge are removed. Forum icons and the MyCode definition are retained.',
            'af_lc_remove_advancedgallery' => 'The owned Gallery route file is removed. The catalog, media files and storage settings are retained.',
            'af_lc_remove_advancedprofilefields' => 'Owned APF patches and unmodified APF defaults are removed. Fields, values and settings are retained.',
            'af_lc_remove_advancedprofileui' => 'Owned APUI template overrides are released. The recovery archive and settings are retained.',
            'af_lc_remove_fakeonline' => 'The owned FakeOnline task is removed. Simulation state is retained.',
            'af_btn_enable'    => 'Enable',
            'af_btn_disable'   => 'Disable',
            'af_open_settings' => 'Open settings',
            'af_addon_enabled' => 'Addon enabled.',
            'af_afo_bridge_modified' => 'Review the modified AdvancedFontAwesome bridge and deactivate it using the MyBB plugin list.',
            'af_external_plugins' => 'External plugins',
            'af_task_sync_failed' => 'MyBB task synchronization did not complete ({1}). See the AF lifecycle diagnostic.',
            'af_task_plugin_active' => 'AF is active. ',
            'af_task_plugin_inactive' => 'AF is inactive. ',
            'af_addon_disabled'=> 'Addon disabled.',
            'af_author'        => 'Author',
            'af_admin_menu_overview' => 'Addons overview',
            'af_theme_stylesheets_title' => 'AF Theme Stylesheets',
            'af_theme_stylesheets_help' => 'Service page for registering and maintaining AF-managed theme stylesheets.',
            'af_theme_stylesheets_ui_theme' => 'Theme',
            'af_theme_stylesheets_ui_filter' => 'Filter',
            'af_theme_stylesheets_ui_all' => 'All',
            'af_theme_stylesheets_ui_theme_mode' => 'Theme',
            'af_theme_stylesheets_ui_file_mode' => 'File',
            'af_theme_stylesheets_ui_customized' => 'Customized',
            'af_theme_stylesheets_ui_attention' => 'Needs attention',
            'af_theme_stylesheets_ui_search' => 'Search',
            'af_theme_stylesheets_ui_search_hint' => 'Addon or CSS file',
            'af_theme_stylesheets_ui_plugins' => 'Plugins',
            'af_theme_stylesheets_ui_empty' => 'No CSS sources were found for the selected theme.',
            'af_theme_stylesheets_ui_editor' => 'CSS editor',
            'af_theme_stylesheets_ui_select_source' => 'Select a plugin with a stylesheet source.',
            'af_theme_stylesheets_ui_source' => 'Source',
            'af_theme_stylesheets_ui_mode' => 'Mode',
            'af_theme_stylesheets_ui_status' => 'Status',
            'af_theme_stylesheets_ui_changed' => 'Changed',
            'af_theme_stylesheets_ui_synced' => 'Synchronized',
            'af_theme_stylesheets_ui_needs_attention' => 'Needs attention',
            'af_theme_stylesheets_ui_apply' => 'Apply',
            'af_theme_stylesheets_ui_save' => 'Save',
            'af_theme_stylesheets_ui_restore' => 'Restore from file',
            'af_theme_stylesheets_ui_switch_file' => 'Switch to File mode',
            'af_theme_stylesheets_ui_switch_theme' => 'Switch to Theme mode',
            'af_theme_stylesheets_ui_file_readonly' => 'The physical CSS file is read-only in this editor.',
            'af_theme_stylesheets_ui_technical' => 'Technical information',
            'af_theme_stylesheets_ui_diagnostics' => 'Sync diagnostics',
            'af_theme_stylesheets_ui_unsaved' => 'Unsaved changes',
            'af_theme_stylesheets_ui_unsaved_confirm' => 'There are unsaved CSS changes. Leave this page and discard them?',
            'af_theme_stylesheets_sections' => 'Addon sections',
            'af_theme_stylesheets_structure_error' => 'Section structure is corrupt. Content was not overwritten',
            'af_theme_stylesheets_legacy_status' => 'Legacy advancedstyles.css format',
            'af_theme_stylesheets_legacy_help' => 'This file has not been migrated to sections. Normal synchronization leaves its content unchanged.',
            'af_theme_stylesheets_migrate_legacy' => 'Migrate to separate stylesheets',
            'af_theme_stylesheets_section_editor' => 'CSS section editor',
            'af_theme_stylesheets_section_help' => 'Only this section is saved. Server CSS is never changed. Saving is rejected if the bundle changed after opening.',
            'af_theme_stylesheets_section_save' => 'Save section',
            'af_theme_stylesheets_section_cancel' => 'Cancel',
            'af_theme_stylesheets_repair_structure' => 'Repair structure',
            'af_theme_stylesheets_help_actions' => 'CSS and stylesheet properties are edited in native MyBB ACP stylesheet editor.',
            'af_theme_stylesheets_help_actions_title' => 'Actions quick help',
            'af_theme_stylesheets_col_theme_id' => 'Theme ID',
            'af_theme_stylesheets_col_theme_title' => 'Theme title',
            'af_theme_stylesheets_col_addon' => 'Addon ID',
            'af_theme_stylesheets_col_logical' => 'Logical ID',
            'af_theme_stylesheets_col_name' => 'MyBB stylesheet',
            'af_theme_stylesheets_col_seed' => 'Seed file',
            'af_theme_stylesheets_col_mode' => 'Mode',
            'af_theme_stylesheets_col_status' => 'Status',
            'af_theme_stylesheets_col_attached' => 'Attached to',
            'af_theme_stylesheets_col_sync' => 'Last sync',
            'af_theme_stylesheets_col_actions' => 'Actions',
            'af_theme_stylesheets_empty' => 'No registered theme stylesheets found.',
            'af_theme_stylesheets_edit_stylesheet' => 'EDIT STYLES',
            'af_theme_stylesheets_edit_properties' => 'EDIT PROPERTIES',
            'af_theme_stylesheets_integrate' => 'INTEGRATE INTO ACP',
            'af_theme_stylesheets_set_file_mode' => 'File mode',
            'af_theme_stylesheets_set_theme_mode' => 'Theme mode',
            'af_theme_stylesheets_bulk_all_theme' => 'All → Theme mode',
            'af_theme_stylesheets_bulk_all_file' => 'All → File mode',
            'af_theme_stylesheets_bulk_current_theme' => 'Current theme → Theme',
            'af_theme_stylesheets_bulk_current_file' => 'Current theme → File',
            'af_theme_stylesheets_bulk_filtered_theme' => 'Filtered → Theme',
            'af_theme_stylesheets_bulk_filtered_file' => 'Filtered → File',
            'af_theme_stylesheets_sync_all' => 'Sync all',
            'af_theme_stylesheets_sync_addon' => 'Sync addon',
            'af_theme_stylesheets_rebuild_missing' => 'Rebuild missing',
            'af_theme_stylesheets_force_resync' => 'Force resync',
            'af_theme_stylesheets_hash_status' => 'Show diff/hash status',
            'af_theme_stylesheets_restore_safe' => 'Restore from seed (safe)',
            'af_theme_stylesheets_help_integrate' => 'creates/attaches a stylesheet in MyBB theme so it can be edited via ACP.',
            'af_theme_stylesheets_help_edit_stylesheet' => 'opens CSS stylesheet in the theme editor.',
            'af_theme_stylesheets_help_edit_properties' => 'opens stylesheet properties in the theme editor.',
            'af_theme_stylesheets_help_file_mode' => 'use addon source CSS file.',
            'af_theme_stylesheets_help_theme_mode' => 'use theme stylesheet from ACP.',
            'af_theme_stylesheets_help_sync_addon' => 'synchronizes data for a specific addon.',
            'af_theme_stylesheets_help_force_resync' => 'replaces Theme CSS with the addon physical CSS file; regular sync preserves manual edits.',
            'af_theme_stylesheets_help_rebuild_missing' => 'restores missing stylesheet records.',
            'af_theme_stylesheets_filter_addon' => 'Addon filter',
            'af_theme_stylesheets_filter_all_addons' => 'All addons',
            'af_theme_stylesheets_filter_theme_scope' => 'Themes',
            'af_theme_stylesheets_filter_current_theme' => 'Current theme',
            'af_theme_stylesheets_filter_all_themes' => 'All themes',
            'af_theme_stylesheets_apply_filter' => 'Apply filter',
            'af_theme_stylesheets_clear_filter' => 'clear',
            'af_theme_stylesheets_force_confirm' => 'Force Resync replaces Theme CSS with the addon physical CSS file and removes manual edits. Explicit confirmation is required.',
            'af_theme_stylesheets_diag_found' => 'found in theme',
            'af_theme_stylesheets_diag_seed' => 'seed checksum',
            'af_theme_stylesheets_diag_duplicate' => 'duplicate risk',
            'af_theme_stylesheets_diag_attached' => 'attached pages',
            'af_theme_stylesheets_status_ok' => 'ok',
            'af_theme_stylesheets_status_not_integrated' => 'not integrated',
            'af_theme_stylesheets_status_bundle_source' => 'bundle source',
            'af_theme_stylesheets_status_source_missing' => 'source missing from bundle',
            'af_theme_stylesheets_status_file_source' => 'file-mode source',
            'af_theme_stylesheets_status_bundle_detached' => 'bundle detached',
            'af_theme_stylesheets_status_missing' => 'missing',
            'af_theme_stylesheets_status_manual_override' => 'locally edited in ACP',
            'af_theme_stylesheets_status_manual_override_help' => 'This stylesheet was edited manually in ACP for this theme. Regular sync from seed will not overwrite it.',
            'af_theme_stylesheets_status_outdated' => 'outdated',
            'af_theme_stylesheets_status_duplicate_risk' => 'duplicate risk',
            'af_theme_stylesheets_msg_integrate' => 'Stylesheet integrated.',
            'af_theme_stylesheets_msg_set_file_mode' => 'File mode enabled.',
            'af_theme_stylesheets_msg_set_theme_mode' => 'Theme mode enabled.',
            'af_theme_stylesheets_msg_set_auto_mode' => 'Auto mode enabled.',
            'af_theme_stylesheets_msg_sync_all' => 'Sync all completed.',
            'af_theme_stylesheets_msg_sync_addon' => 'Sync addon completed.',
            'af_theme_stylesheets_msg_rebuild_missing' => 'Rebuild missing completed.',
            'af_theme_stylesheets_msg_force_resync' => 'Force resync completed.',
            'af_theme_stylesheets_msg_restore_safe' => 'Safe restore completed.',
            'af_theme_stylesheets_msg_hash_status' => 'Status refreshed.',
        ] + af_post_sync_language('english'),
        $force
    );
}


/**
 * Синхронизирует языки одного аддона по его manifest.php['lang'].
 * Формат:
 *  'lang' => [
 *    'russian' => ['front' => ['key'=>'val', ...], 'admin' => ['key'=>'val', ...]],
 *    'english' => ['front' => [...], 'admin' => [...]],
 *  ]
 */
function af_sync_addon_languages(array $meta, bool $force = false): void
{
    if (empty($meta['id'])) return;
    $id = $meta['id'];
    $lang = $meta['lang'] ?? null;
    // Имена файлов: advancedfunctionality_{id}.lang.php
    $fname_front = 'advancedfunctionality_'.$id.'.lang.php';

    // Если lang отсутствует — создадим минимальные заглушки, чтобы $lang->load() не падал
    $ru_front  = $lang['russian']['front'] ?? [];
    $ru_admin  = $lang['russian']['admin'] ?? [];
    $en_front  = $lang['english']['front'] ?? [];
    $en_admin  = $lang['english']['admin'] ?? [];

    // RU
    if (!empty($ru_front) || $force) {
        af_write_lang_file(AF_LANG_RU.$fname_front, $ru_front ?: [
            'af_'.$id.'_name'        => ucfirst($id),
            'af_'.$id.'_description' => '',
        ], $force);
    }
    if (!empty($ru_admin) || $force) {
        af_write_lang_file(AF_LANG_RU_ADMIN.$fname_front, $ru_admin ?: [], $force);
    }
    // EN
    if (!empty($en_front) || $force) {
        af_write_lang_file(AF_LANG_EN.$fname_front, $en_front ?: [
            'af_'.$id.'_name'        => ucfirst($id),
            'af_'.$id.'_description' => '',
        ], $force);
    }
    if (!empty($en_admin) || $force) {
        af_write_lang_file(AF_LANG_EN_ADMIN.$fname_front, $en_admin ?: [], $force);
    }
}

/**
 * Пишет PHP-файл с массивом $l[...] — безопасно, читабельно.
 */
function af_write_lang_file(string $fullpath, array $pairs, bool $force): void
{
    if (!is_dir(dirname($fullpath))) {
        @mkdir(dirname($fullpath), 0777, true);
    }

    $signature = '// AF language source: ' . hash('sha256', serialize($pairs)) . "\n";
    if (!$force && ($handle = @fopen($fullpath, 'rb')) !== false) {
        $header = fgets($handle, 128);
        $storedSignature = fgets($handle, 128);
        fclose($handle);
        if ($header === "<?php\n" && $storedSignature === $signature) {
            return;
        }
    }

    // Экранируем значения, собираем код
    $buf  = "<?php\n" . $signature;
    foreach ($pairs as $k => $v) {
        $rawKey = ltrim((string)$k, "\xEF\xBB\xBF");
        $rawValue = ltrim((string)$v, "\xEF\xBB\xBF");
        if (preg_match('//u', $rawKey) !== 1 || preg_match('//u', $rawValue) !== 1) {
            throw new RuntimeException('AF language source is not valid UTF-8: '.$fullpath);
        }
        $key = preg_replace('~[^a-z0-9_]+~i', '_', $rawKey);
        $val = str_replace(['\\', "'"], ['\\\\', "\\'"], $rawValue);
        $buf .= "\$l['{$key}'] = '{$val}';\n";
    }

    $temporary = @tempnam(dirname($fullpath), '.af-lang-');
    if ($temporary !== false) {
        $mode = is_file($fullpath) ? (@fileperms($fullpath) & 0777) : 0644;
        if (@file_put_contents($temporary, $buf, LOCK_EX) !== strlen($buf)
            || !@chmod($temporary, $mode ?: 0644) || !@rename($temporary, $fullpath)) {
            @unlink($temporary);
        }
    }
}

function af_reload_settings_runtime(): void
{
    global $mybb;
    $runtimeInternal = $mybb->settings['internal'] ?? null;
    if (is_file(MYBB_ROOT.'inc/settings.php')) {
        /** @noinspection PhpIncludeInspection */
        require MYBB_ROOT.'inc/settings.php';
        if (isset($settings) && is_array($settings)) {
            // Preserve the encryption key used by generate_post_check()/verify_post_check().
            if (is_array($runtimeInternal)) $settings['internal'] = $runtimeInternal;
            $mybb->settings = $settings;
        }
    }
}



/* =================== ХУКИ ЗАГРУЗКИ АДДОНОВ =================== */
global $plugins;

// Языки ядра (полезно и во фронте, и в ACP)
$plugins->add_hook('global_start', 'advancedfunctionality_load_lang', 0);

// Подключение аддонов
$plugins->add_hook('global_start', 'advancedfunctionality_combat_reply_guard', PHP_INT_MIN);
$plugins->add_hook('global_start', 'advancedfunctionality_bootstrap_addons', 1);
$plugins->add_hook('usercp_start', 'advancedfunctionality_avatar_state_bridge', 0);
$plugins->add_hook('global_start', 'advancedfunctionality_profile_lazy_endpoint_bridge', 2);
$plugins->add_hook('pre_output_page', 'advancedfunctionality_bootstrap_addons_preoutput', 1);
// Буфер-страховка для страниц, которые печатаются без output_page() (особенно usercp/misc)
$plugins->add_hook('global_start', 'advancedfunctionality_outputbuffer_start', -5);

$plugins->add_hook('xmlhttp', 'af_core_xmlhttp_bootstrap_addons', 1);

// Provider hooks must be present when MyBB builds the request's hook list.
// Addon bootstrap still happens at global_start, but registering this stable
// bridge here prevents data providers from depending on a hook which is added
// from inside another running hook.
$plugins->add_hook('postbit', 'advancedfunctionality_apf_postbit_provider', 20);
$plugins->add_hook('postbit_prev', 'advancedfunctionality_apf_postbit_provider', 20);
$plugins->add_hook('postbit_pm', 'advancedfunctionality_apf_postbit_provider', 20);


// XMLHTTP роутинг (аналог MyAlerts)
$plugins->add_hook('xmlhttp', 'af_xmlhttp_router', -1);
$plugins->add_hook('showthread_start', 'af_post_sync_prepare_native');
$plugins->add_hook('newreply_do_newreply_end', 'af_post_sync_prepare_native');
if (defined('THIS_SCRIPT') && in_array(THIS_SCRIPT, ['showthread.php', 'newreply.php'], true)) {
    $plugins->add_hook('postbit', 'af_post_sync_mark_post', PHP_INT_MAX);
}
if (defined('IN_ADMINCP') && IN_ADMINCP) {
    $plugins->add_hook('admin_load', 'af_bootstrap_native_acp_addons');
    $plugins->add_hook('admin_page_output_header', 'af_acp_theme_header', 30);
    $plugins->add_hook('admin_config_settings_change', 'af_acp_theme_settings_upgrade');
}

function af_install_acp_theme_setting(): void
{
    global $mybb;
    $russian = str_starts_with((string)($GLOBALS['lang']->language ?? $mybb->settings['cplanguage'] ?? ''), 'russian');
    af_ensure_setting('af_core', 'af_core_acp_theme',
        $russian ? 'Оформление ACP' : 'ACP appearance',
        $russian ? 'Цветовая схема административной панели.' : 'Color scheme for the administration panel.',
        "select\n1=AF Dark\nlight=AF Light\nsystem=System\n0=Original MyBB", '1', 2, true);
}

function af_install_post_sync_setting(): void
{
    af_ensure_setting('af_core', 'af_post_sync_enabled', 'AF Post Sync',
        af_post_sync_text('af_post_sync_setting_desc'), 'yesno', '1', 3, true);
}

function af_acp_theme_settings_upgrade(): void
{
    global $mybb, $cache, $lang, $db;
    if (!isset($cache->read('plugins')['active'][AF_PLUGIN_ID])) {
        return;
    }
    $russian = str_starts_with((string)($lang->language ?? ''), 'russian');
    $lang->setting_af_core_acp_theme = $russian ? 'Оформление ACP' : 'ACP appearance';
    $lang->setting_af_core_acp_theme_desc = $russian ? 'Цветовая схема административной панели.'
        : 'Color scheme for the administration panel.';
    $lang->setting_af_core_acp_theme_system = $russian ? 'Как в системе' : 'System';
    $lang->setting_af_core_acp_theme_0 = $russian ? 'Оригинальное MyBB' : 'Original MyBB';
    $lang->setting_af_post_sync_enabled = 'AF Post Sync';
    $lang->setting_af_post_sync_enabled_desc = af_post_sync_text('af_post_sync_setting_desc');

    $gid = $mybb->get_input('gid', MyBB::INPUT_INT);
    if ($mybb->request_method !== 'get' || !$gid || $gid !== af_find_gid('af_core')) {
        return;
    }

    $setting = $db->simple_select('settings', 'optionscode', "gid={$gid} AND name='af_core_acp_theme'");
    $upgradeTheme = !str_starts_with((string)$db->fetch_field($setting, 'optionscode'), "select\n");
    $installPostSync = !isset($mybb->settings['af_post_sync_enabled']);
    if ($upgradeTheme) {
        af_install_acp_theme_setting();
    }
    if ($installPostSync) {
        af_install_post_sync_setting();
    }
    if ($upgradeTheme || $installPostSync) {
        rebuild_settings();
    }
}

function af_acp_theme_header(): void
{
    require_once AF_ADMIN.'ui.php';
    AF_Admin_UI::globalStylesheet();
}

function af_bootstrap_native_acp_addons(): void
{
    global $mybb, $cache;

    $active = $cache->read('plugins')['active'] ?? [];
    if (!isset($active[AF_PLUGIN_ID]) || !empty($mybb->settings['no_plugins'])) {
        return;
    }
    require_once AF_ADMIN.'native-addon-bootstrap.php';
    af_native_acp_bootstrap($active);
}

$plugins->add_hook('admin_config_settings_change', 'af_filter_postcounter_label_setting');
$plugins->add_hook('admin_style_themes_edit_stylesheet_simple_commit', 'af_theme_stylesheet_acp_resign', 100);
$plugins->add_hook('admin_style_themes_edit_stylesheet_advanced_commit', 'af_theme_stylesheet_acp_resign', 100);

/** A stale ACS combat form must never fall through to ordinary MyBB insertion when disabled. */
function advancedfunctionality_combat_reply_guard(): void
{
    global $mybb,$plugins;
    if (!defined('THIS_SCRIPT') || THIS_SCRIPT!=='newreply.php') { return; }
    if (in_array($mybb->get_input('acs_mode'),['','narrative'],true) && $mybb->get_input('acs_operation')==='') { return; }
    $hooks=$plugins->hooks['global_start']??[];ksort($hooks);$priority=reset($hooks);$first=$priority?reset($priority):null;
    if (($first['function']??null)!==__FUNCTION__) {
        http_response_code(409);header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok'=>false,'error'=>['code'=>'ACS_NATIVE_LIFECYCLE_UNVERIFIED','message'=>'Порядок обработчиков MyBB не подтверждён. Отправка заблокирована.']],JSON_UNESCAPED_UNICODE);exit;
    }
    $entry=AF_ADDONS.'advancedcombatsystem/modules/Bootstrap/EditorPublicationEntry.php';
    if (is_file($entry)) { require_once $entry;af_advancedcombatsystem_reply_guard();return; }
    http_response_code(409);header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');
    echo json_encode(['ok'=>false,'error'=>['code'=>'ACS_EDITOR_TEST_DISABLED','message'=>'Боевая публикация недоступна. Текст сохраните; обычная публикация не выполнена.']],JSON_UNESCAPED_UNICODE);exit;
}

function advancedfunctionality_bootstrap_addons()
{
    // защита от повторной загрузки за один запрос
    if (!empty($GLOBALS['af_addons_bootstrapped'])) {
        return;
    }
    $GLOBALS['af_addons_bootstrapped'] = true;

    // AdvancedOnlineAvatar was folded into AdvancedPosterAvatar.  Migrate an
    // existing installation before discovery so a site which only enabled the
    // former addon does not silently lose its online-list avatars after the
    // upgrade.  The legacy setting is retained (but disabled) deliberately:
    // administrators do not have to clean the database by hand and rollback
    // remains possible.
    af_migrate_advancedavatar_addons();

    // Подключаем активные аддоны и их языки (front)
    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        $id = $meta['id'] ?? '';
        if ($id === '') continue;

        // A renamed addon cannot run its own upgrade while its new lifecycle
        // setting is still absent. Manifests may therefore declare legacy_ids;
        // the canonical bootstrap gets one migration-only call before the
        // ordinary enabled check. This is generic and keeps aliases out of
        // discovery (there is still exactly one addon).
        $migrationNeeded = false;
        foreach ((array)($meta['legacy_ids'] ?? []) as $legacyId) {
            if (isset($GLOBALS['mybb']->settings['af_'.$legacyId.'_enabled'])) {
                $migrationNeeded = true;
                break;
            }
        }
        foreach ((array)($meta['legacy_lifecycle_settings'] ?? []) as $legacySetting) {
            if (isset($GLOBALS['mybb']->settings[(string)$legacySetting])) {
                $migrationNeeded = true;
                break;
            }
        }
        if ($migrationNeeded && !empty($meta['bootstrap']) && is_file($meta['bootstrap'])) {
            require_once $meta['bootstrap'];
            $migrationFn = 'af_'.$id.'_migrate_identity';
            if (function_exists($migrationFn)) {
                $migrationFn();
            }
        }

        if (af_is_addon_enabled($id)) {
            // гарантируем языки (лениво), грузим их
            af_sync_addon_languages($meta, false);
            af_load_addon_lang($id);

            if (!empty($meta['bootstrap']) && is_file($meta['bootstrap'])) {
                require_once $meta['bootstrap'];

                $fn = 'af_'.$id.'_init';
                if (function_exists($fn)) { $fn(); }
            }
        }
    }
}

/**
 * Dispatch APUI's profile-fragment endpoint from a hook registered before
 * global_start begins. Addons are bootstrapped by the preceding hook, so an
 * endpoint hook registered from inside an addon would otherwise miss the
 * current global_start dispatch on MyBB 1.8.
 */
function advancedfunctionality_profile_lazy_endpoint_bridge(): void
{
    if (defined('IN_ADMINCP') || !defined('THIS_SCRIPT') || THIS_SCRIPT !== 'member.php') {
        return;
    }

    advancedfunctionality_bootstrap_addons();
    if (function_exists('af_apui_maybe_serve_lazy_profile_tab')) {
        af_apui_maybe_serve_lazy_profile_tab();
    }
}

/**
 * Early-registered bridge for the APF-owned secondary-avatar value.
 *
 * The bridge deliberately owns no rendering. APF resolves the URL and ATF
 * later renders it. Calling the ordinary bootstrap here is an idempotent
 * safety net for non-standard MyBB entry points which omit global_start.
 */
function advancedfunctionality_apf_postbit_provider(array &$post): void
{
    advancedfunctionality_bootstrap_addons();
    if (function_exists('af_apf_is_enabled')
        && af_apf_is_enabled()
        && function_exists('af_apf_postbit_secondary_avatar')) {
        af_apf_postbit_secondary_avatar($post);
    }
}

function af_migrate_advancedavatar_addons(): void
{
    global $db, $mybb;

    if (($mybb->settings['af_advancedonlineavatar_enabled'] ?? '0') !== '1') {
        return;
    }

    if (($mybb->settings['af_advancedposteravatar_enabled'] ?? '0') !== '1') {
        $bootstrap = AF_ADDONS . 'advancedposteravatar/advancedposteravatar.php';
        if (is_file($bootstrap)) {
            require_once $bootstrap;
            if (function_exists('af_advancedposteravatar_install')) {
                af_advancedposteravatar_install();
            }
        }

        af_ensure_settinggroup(
            'af_advancedposteravatar',
            'AF: AdvancedAvatar',
            'Unified poster and online avatar settings.'
        );
        af_ensure_setting(
            'af_advancedposteravatar',
            'af_advancedposteravatar_enabled',
            'Enable addon',
            'Enables poster and online-list avatars.',
            'yesno',
            '1',
            1
        );
        $db->update_query('settings', ['value' => '1'], "name='af_advancedposteravatar_enabled'");
    }

    $db->update_query('settings', ['value' => '0'], "name='af_advancedonlineavatar_enabled'");
    af_rebuild_and_reload_settings();
}


function advancedfunctionality_bootstrap_addons_preoutput(&$page)
{
    if (af_should_skip_preoutput()) {
        return $page;
    }

    // если уже прогнали через AF — не трогаем (важно, чтобы буфер-страховка не “двоила” инъекции)
    if (is_string($page) && strpos($page, '<!--af_core_preoutput_done-->') !== false) {
        return $page;
    }

    // гарантируем, что init аддонов уже был
    advancedfunctionality_bootstrap_addons();

    $page = af_apply_preoutput_filters((string)$page);

    // маркер “AF уже обработал HTML”
    if (strpos($page, '<!--af_core_preoutput_done-->') === false) {
        $page .= "\n<!--af_core_preoutput_done-->";
    }

    return $page;
}

function advancedfunctionality_outputbuffer_start()
{
    // не стартуем буфер в админке и в xmlhttp
    if (defined('IN_ADMINCP')) return;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'xmlhttp.php') return;

    $script = defined('THIS_SCRIPT') ? (string)THIS_SCRIPT : basename($_SERVER['SCRIPT_NAME'] ?? '');
    // минимальный безопасный whitelist: ровно те места, где у тебя “ручной вывод” чаще всего
    $whitelist = ['usercp.php', 'misc.php'];
    if (!in_array($script, $whitelist, true)) {
        return;
    }

    if (!empty($GLOBALS['af_ob_started'])) {
        return;
    }
    $GLOBALS['af_ob_started'] = true;

    // запоминаем уровень, чтобы корректно снять именно наш буфер
    $GLOBALS['af_ob_level'] = ob_get_level();

    ob_start();

    // shutdown сработает даже если кто-то делает exit;
    register_shutdown_function('advancedfunctionality_outputbuffer_flush');
}

function af_core_xmlhttp_bootstrap_addons(): void
{
    global $mybb;

    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'xmlhttp.php') {
        return;
    }
    if (!defined('AF_ADDONS')) {
        return;
    }

    // Exact AF routes dispatch through the owner. Native and ambiguous
    // actions still use the original XMLHTTP init sequence and priorities.
    if (af_xmlhttp_route_owner((string)$mybb->get_input('action'), (string)$mybb->get_input('addon')) !== null) {
        return;
    }

    $addons = af_discover_addons();
    usort($addons, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
    foreach ($addons as $manifest) {
        $id = (string)$manifest['id'];
        if (empty($mybb->settings['af_' . $id . '_enabled'])) {
            continue;
        }

        $bootstrapPath = (string)($manifest['bootstrap'] ?? ($manifest['path'] . $id . '.php'));
        if (is_file($bootstrapPath)) {
            require_once $bootstrapPath;
        }

        // ВАЖНО: в xmlhttp-рантайме зовём ТОЛЬКО явную xmlhttp-инициализацию аддона
        $xmlInitFn = 'af_' . $id . '_xmlhttp_init';
        if (function_exists($xmlInitFn)) {
            $xmlInitFn();
        }
    }
}

function advancedfunctionality_outputbuffer_flush()
{
    if (empty($GLOBALS['af_ob_started'])) {
        return;
    }

    // если буфер уже кто-то снял — выходим молча
    if (!isset($GLOBALS['af_ob_level']) || ob_get_level() <= (int)$GLOBALS['af_ob_level']) {
        return;
    }

    $html = (string)ob_get_clean();
    if ($html === '') {
        return;
    }

    if (af_should_skip_preoutput()) {
        echo $html;
        return;
    }

    // если уже обработано через pre_output_page (output_page) — просто отдаём как есть
    if (strpos($html, '<!--af_core_preoutput_done-->') !== false) {
        echo $html;
        return;
    }

    // гарантируем init аддонов
    advancedfunctionality_bootstrap_addons();

    // прогоняем pre_output аддонов вручную
    $html = af_apply_preoutput_filters($html);

    // ставим маркер, чтобы ничего не двоилось
    if (strpos($html, '<!--af_core_preoutput_done-->') === false) {
        $html .= "\n<!--af_core_preoutput_done-->";
    }

    echo $html;
}

/**
 * Общий прогон всех enabled аддонов по pre_output.
 * Вынесено отдельно, чтобы использовать и из pre_output_page, и из буфера.
 */
function af_apply_preoutput_filters(string $page): string
{
    if (af_should_skip_preoutput()) {
        return $page;
    }

    // 0) Рантайм-синк шаблонов
    af_maybe_sync_templates_runtime();

    // 0.1) Рантайм-синк theme stylesheets
    af_maybe_sync_theme_stylesheets_runtime();

    $previousLookup = $GLOBALS['af_stylesheet_delivery_lookup'] ?? null;
    $GLOBALS['af_stylesheet_delivery_lookup'] = [];
    try {
        return af_render_preoutput_assets($page);
    } finally {
        if ($previousLookup === null) {
            unset($GLOBALS['af_stylesheet_delivery_lookup']);
        } else {
            $GLOBALS['af_stylesheet_delivery_lookup'] = $previousLookup;
        }
    }
}

function af_render_preoutput_assets(string $page): string
{
    // 1) Прогоняем pre_output аддонов
    $addons = af_discover_addons();

    foreach ($addons as $meta) {
        $id = $meta['id'] ?? '';
        if ($id === '' || !af_is_addon_enabled($id)) {
            continue;
        }

        // AdvancedJSBundle is a final-page transformer.  Running it while the
        // source owners are still emitting markup makes its source set stale.
        if ($id === 'advancedjsbandle') {
            continue;
        }

        if (!empty($meta['bootstrap']) && is_file($meta['bootstrap'])) {
            require_once $meta['bootstrap'];
        }

        $fn = 'af_' . $id . '_pre_output';
        if (!function_exists($fn)) {
            continue;
        }

        $before = $page;
        $res = $fn($page);

        if (is_string($res) && $res !== '' && $res !== $before) {
            $page = $res;
        }
    }

    // 1.1) Если какие-то аддоны уже успели насрать file-CSS в очередь вручную —
    // вычищаем очередь по theme-mode до финальной инъекции.
    af_prune_queued_css_by_theme_mode();

    // 2) Вклеиваем ассеты (CSS/JS) всех включённых аддонов
    $page = af_post_sync_assets($page);
    $page = af_inject_enabled_addon_assets($page);

    // 2.1) Bundle must observe the final, permission-filtered owner output.
    if (af_is_addon_enabled('advancedjsbandle')) {
        $bundleBootstrap = AF_ADDONS.'advancedjsbandle/advancedjsbandle.php';
        if (is_file($bundleBootstrap)) {
            require_once $bundleBootstrap;
        }
        if (function_exists('af_advancedjsbandle_pre_output')) {
            af_advancedjsbandle_pre_output($page);
        }
    }

    // 3) Страховка: если внезапно нет НИ ОДНОГО rel="stylesheet" — вклеим $stylesheets
    $page = af_inject_core_stylesheets_if_missing($page);

    // MyBB normally emits attached stylesheets through {$stylesheets}. Some
    // customized themes omit that variable, so make the delivery contract
    // explicit before the final de-duplicator runs.
    $page = af_ensure_theme_bundle_link($page);

    // 4) Last-resort дедуп/нормализация CSS
    $page = af_hard_normalize_stylesheet_link_tags($page);

    // 5) Last-resort дедуп <script src>
    $page = af_hard_dedup_script_src_tags($page);

    return af_ensure_utf8_document_charset($page);
}

function af_ensure_theme_bundle_link(string $page): string
{
    if ($page === '' || defined('IN_ADMINCP')) return $page;
    global $mybb;
    $themeTids = af_get_theme_inheritance_tids(af_current_theme_tid());
    $statesByTheme = array_fill_keys($themeTids, []);
    foreach (af_stylesheet_registry_read($themeTids) as $state) {
        $statesByTheme[(int)$state['theme_tid']][(string)$state['addon_id']."\0".(string)$state['logical_id']] = $state;
    }
    $links = [];
    foreach (af_discover_theme_stylesheets() as $entry) {
        if (!empty($entry['disable_theme_integration'])) continue;
        $setting = (string)($entry['enabled_setting'] ?? '');
        if ($setting !== '' && (string)($mybb->settings[$setting] ?? '') !== '1') continue;
        foreach ($statesByTheme as $tid => $states) {
            $key = (string)$entry['addon_id']."\0".(string)$entry['logical_id'];
            $state = $states[$key] ?? [];
            if (!$state || strtolower((string)($state['delivery_mode'] ?? 'auto')) === 'file') continue;
            if (!af_theme_stylesheet_is_usable_on_current_request($state, (int)$tid)) continue;
            $href = af_theme_stylesheet_resolve_theme_href_from_state($state, (int)$tid);
            if ($href === '') continue;
            $clean = af_asset_clean_path($href);
            if (($clean !== '' && strpos($page, $clean) !== false) || strpos($page, $href) !== false) continue;
            $links[$href] = $href;
            // The nearest available stylesheet in the theme inheritance chain wins.
            break;
        }
    }
    $markup = '';
    foreach ($links as $href) {
        $markup .= "\n<!--af_theme_stylesheet-->\n<link rel=\"stylesheet\" href=\"".htmlspecialchars_uni($href)."\">\n";
    }
    return $markup === '' ? $page : af_inject_into_head($page, $markup);
}

/**
 * AF source strings and generated language files are UTF-8.  Make that byte
 * contract explicit at the HTTP/HTML boundary instead of transcoding text.
 */
function af_ensure_utf8_document_charset(string $page): string
{
    if ($page === '' || stripos($page, '<html') === false) {
        return $page;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }

    $page = (string)preg_replace(
        '~(<meta\b[^>]*\bcharset\s*=\s*["\']?)([^"\'\s/>;]+)~i',
        '$1UTF-8',
        $page
    );
    $page = (string)preg_replace(
        '~(<meta\b[^>]*\bcontent\s*=\s*["\'][^"\']*?charset\s*=\s*)([^"\'\s;>]+)~i',
        '$1UTF-8',
        $page
    );

    if (!preg_match('~<meta\b[^>]*(?:\bcharset\s*=|\bcontent\s*=\s*["\'][^"\']*charset\s*=)~i', $page)) {
        $page = (string)preg_replace('~<head\b([^>]*)>~i', '<head$1><meta charset="UTF-8">', $page, 1);
    }

    return $page;
}

function af_hard_normalize_stylesheet_link_tags(string $page): string
{
    if ($page === '' || stripos($page, '<link') === false) {
        return $page;
    }

    $seenExact = [];
    $seenThemeLayer = [];

    return (string)preg_replace_callback(
        '~<link\b[^>]*>~is',
        static function (array $m) use (&$seenExact, &$seenThemeLayer): string {
            $tag = (string)($m[0] ?? '');
            if ($tag === '') {
                return $tag;
            }

            if (!preg_match('~\brel\s*=\s*(["\']?)([^"\'>\s]+)\1~i', $tag, $relMatch)) {
                return $tag;
            }

            $rel = strtolower(trim((string)($relMatch[2] ?? '')));
            if ($rel !== 'stylesheet') {
                return $tag;
            }

            if (!preg_match('~\bhref\s*=\s*(["\'])(.*?)\1~i', $tag, $hrefMatch)) {
                return $tag;
            }

            $href = html_entity_decode((string)($hrefMatch[2] ?? ''), ENT_QUOTES, 'UTF-8');
            $cleanPath = af_asset_clean_path($href);
            if ($cleanPath === '') {
                return $tag;
            }

            $exactKey = strtolower($cleanPath);
            // MyBB's DB fallback serves distinct stylesheets from one path.
            // Dropping the stylesheet ID collapses all css.php links into one.
            if (strtolower(basename($cleanPath)) === 'css.php') {
                parse_str((string)parse_url($href, PHP_URL_QUERY), $query);
                if (isset($query['stylesheet']) && is_scalar($query['stylesheet']) && (int)$query['stylesheet'] > 0) {
                    $exactKey .= '?stylesheet='.(int)$query['stylesheet'];
                }
            }

            // ЖЁСТКИЙ САНИТАЙЗЕР:
            // любой AF addon css-file режем, если theme-mode не разрешает file delivery.
            $cssCtx = af_resolve_af_addon_css_delivery_context($cleanPath);
            if (!empty($cssCtx['is_af_addon_css']) && empty($cssCtx['allow_file'])) {
                return '';
            }

            // Exact dedup
            if (isset($seenExact[$exactKey])) {
                return '';
            }

            // theme cache dedup: af_x.css / af_x.min.css считаем одним слоем
            if (preg_match('~^/cache/themes/theme\d+/([^/?#]+)$~i', $cleanPath, $tm)) {
                $file = strtolower((string)($tm[1] ?? ''));
                $layer = preg_replace('~(?:\.min)?\.css$~i', '', $file);
                $layer = (string)$layer;

                if ($layer !== '') {
                    if (isset($seenThemeLayer[$layer])) {
                        return '';
                    }
                    $seenThemeLayer[$layer] = true;
                }
            }

            $seenExact[$exactKey] = true;
            return $tag;
        },
        $page
    );
}

function af_theme_stylesheet_expected_names_for_file(string $addonId, string $fileRel, array $candidate = [], array $states = []): array
{
    $names = [];

    foreach ($states as $state) {
        $n = trim((string)($state['stylesheet_name'] ?? ''));
        if ($n !== '') {
            $names[] = $n;
        }
    }

    $logicalId = $addonId . '__' . af_theme_stylesheet_base_from_rel($fileRel);
    $sourceRel = $fileRel;

    if ($candidate) {
        $n = trim((string)($candidate['stylesheet_name'] ?? ''));
        if ($n !== '') {
            $names[] = $n;
        }

        if (!empty($candidate['logical_id'])) {
            $logicalId = (string)$candidate['logical_id'];
        }
        if (!empty($candidate['source_file_rel'])) {
            $sourceRel = (string)$candidate['source_file_rel'];
        }
    }

    $names[] = af_theme_stylesheet_build_name($addonId, $logicalId, $sourceRel, (string)($candidate['stylesheet_name'] ?? ''));
    $names[] = af_theme_stylesheet_expected_legacy_name($addonId, $sourceRel);

    $out = [];
    foreach ($names as $name) {
        $name = trim((string)$name);
        if ($name === '') {
            continue;
        }
        $out[strtolower($name)] = $name;
    }

    return array_values($out);
}

function af_page_contains_theme_stylesheet_name(string $page, array $names, array $themeTids): bool
{
    $pageLower = strtolower($page);

    foreach ($themeTids as $themeTid) {
        $themeTid = (int)$themeTid;
        if ($themeTid <= 0) {
            continue;
        }

        foreach ($names as $name) {
            $name = strtolower(trim((string)$name));
            if ($name === '') {
                continue;
            }

            $variants = [$name];
            if (substr($name, -4) === '.css') {
                $variants[] = preg_replace('~\.css$~i', '.min.css', $name);
            }

            foreach (array_unique($variants) as $variant) {
                $needle = '/cache/themes/theme' . $themeTid . '/' . strtolower((string)$variant);
                if (strpos($pageLower, $needle) !== false) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * Last-resort дедупликация одинаковых <script src="..."> по clean path.
 * Нужна как предохранитель, если какой-то аддон обошёл AF Asset Manager.
 */
function af_hard_dedup_script_src_tags(string $page): string
{
    if ($page === '' || stripos($page, '<script') === false) {
        return $page;
    }

    $seen = [];

    return (string)preg_replace_callback(
        '~<script\b[^>]*\bsrc\s*=\s*("|\')(.*?)\1[^>]*>\s*</script>~is',
        static function (array $m) use (&$seen): string {
            $src = html_entity_decode((string)($m[2] ?? ''), ENT_QUOTES, 'UTF-8');
            $cleanPath = af_asset_clean_path($src);
            if ($cleanPath === '') {
                return $m[0];
            }

            if (isset($seen[$cleanPath])) {
                return '';
            }

            $seen[$cleanPath] = true;
            return $m[0];
        },
        $page
    );
}

function af_is_ajax_request(): bool
{
    global $mybb;

    if (defined('IN_MYBB') && isset($mybb) && is_object($mybb)) {
        if ((int)$mybb->get_input('ajax', MyBB::INPUT_INT) === 1) {
            return true;
        }
    }

    $xrw = strtolower(trim((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')));
    if ($xrw === 'xmlhttprequest') {
        return true;
    }

    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strpos($accept, 'application/json') !== false;
}

function af_should_skip_preoutput(): bool
{
    if (!empty($GLOBALS['af_disable_pre_output'])) {
        return true;
    }

    // Shutdown runs after JSON handlers have set their response headers.
    // Respect the actual response type even for fetch requests without ajax=1.
    foreach (headers_list() as $header) {
        if (preg_match('~^Content-Type:\s*application/(?:json|[a-z0-9!#$&^_.+-]+\+json)(?:\s*;|\s*$)~i', $header)) {
            return true;
        }
    }

    if (af_is_ajax_request()) {
        return true;
    }

    return defined('AF_NO_PRE_OUTPUT') && AF_NO_PRE_OUTPUT;
}


/** Filter the PostCounter label before MyBB persists it. */
function af_filter_postcounter_label_setting(): void
{
    global $mybb;
    $name = 'af_advancedpostcounter_postbit_label_html';
    if ($mybb->request_method !== 'post' || !is_array($mybb->input['upsetting'] ?? null)
        || !array_key_exists($name, $mybb->input['upsetting'])) {
        return;
    }
    $input = $mybb->input['upsetting'][$name];
    $bootstrap = af_get_addon_bootstrap_path('advancedpostcounter');
    if (!is_string($input) || !$bootstrap || !is_file($bootstrap)) {
        unset($mybb->input['upsetting'][$name]);
        return;
    }
    require_once $bootstrap;
    if (function_exists('af_apc_sanitize_label_html')) {
        $mybb->input['upsetting'][$name] = af_apc_sanitize_label_html($input);
    } else {
        unset($mybb->input['upsetting'][$name]);
    }
}

function af_discover_addons(bool $refresh = false): array
{
    static $discovered = null;
    if (!$refresh && $discovered !== null) {
        return $discovered;
    }
    unset($GLOBALS['af_css_candidates'], $GLOBALS['af_template_files']);
    $out = [];
    if (!is_dir(AF_ADDONS)) return $out;
    $scan = scandir(AF_ADDONS) ?: [];
    foreach ($scan as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = AF_ADDONS.$entry.'/';
        if (!is_dir($path)) continue;
        $manifest = $path.'manifest.php';
        if (is_file($manifest)) {
            $meta = @include $manifest;
            if (is_array($meta) && !empty($meta['id']) && !empty($meta['name'])) {
                $meta['path'] = $path;
                if (!empty($meta['bootstrap'])) $meta['bootstrap'] = $path.$meta['bootstrap'];
                $out[] = $meta;
            }
        }
    }
    usort($out, fn($a,$b)=>strcasecmp($a['name'],$b['name']));
    return $discovered = $out;
}

/**
 * Normalizes the optional declarative frontend section of an addon manifest.
 *
 * Invalid metadata deliberately falls back to legacy mode.  This keeps old
 * manifests, and addons deployed while a manifest is being edited, fail-open.
 * The cache lives only for the duration of this PHP request.
 */
function af_resolve_frontend_manifest(array $manifest): array
{
    static $cache = [];

    $frontend = $manifest['frontend'] ?? null;
    $cacheKey = md5(serialize($frontend));
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $legacy = [
        'mode' => 'legacy',
        'routes' => [],
        'response_rules' => [],
        'directory_fallback' => true,
        'legacy_fallback' => true,
        'valid' => true,
        'diagnostic' => '',
    ];

    if ($frontend === null) {
        return $cache[$cacheKey] = $legacy;
    }
    if (!is_array($frontend)) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'frontend metadata must be an array';
        return $cache[$cacheKey] = $legacy;
    }

    if (array_key_exists('mode', $frontend) && !is_string($frontend['mode'])) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'frontend mode must be a string';
        return $cache[$cacheKey] = $legacy;
    }
    $mode = strtolower(trim((string)($frontend['mode'] ?? 'legacy')));
    if (!in_array($mode, ['legacy', 'global', 'contextual'], true)) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'unknown frontend mode';
        return $cache[$cacheKey] = $legacy;
    }
    if ($mode === 'legacy') {
        return $cache[$cacheKey] = $legacy;
    }
    if ($mode === 'global') {
        if (array_key_exists('directory_fallback', $frontend) && !is_bool($frontend['directory_fallback'])) {
            $legacy['valid'] = false;
            $legacy['diagnostic'] = 'frontend directory fallback flag must be boolean';
            return $cache[$cacheKey] = $legacy;
        }
        return $cache[$cacheKey] = [
            'mode' => 'global',
            'routes' => [],
            'response_rules' => [],
            'directory_fallback' => $frontend['directory_fallback'] ?? true,
            'legacy_fallback' => false,
            'valid' => true,
            'diagnostic' => '',
        ];
    }

    $routes = $frontend['routes'] ?? null;
    if (!is_array($routes) || !array_is_list($routes)) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'contextual frontend routes must be a list';
        return $cache[$cacheKey] = $legacy;
    }
    if (array_key_exists('directory_fallback', $frontend) && !is_bool($frontend['directory_fallback'])) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'frontend directory fallback flag must be boolean';
        return $cache[$cacheKey] = $legacy;
    }

    $normalizedRoutes = [];
    foreach ($routes as $route) {
        if (!is_array($route)) {
            $legacy['valid'] = false;
            $legacy['diagnostic'] = 'each frontend route must be an array';
            return $cache[$cacheKey] = $legacy;
        }

        $normalized = [];
        if (array_key_exists('script', $route)) {
            if (!is_string($route['script'])) {
                $legacy['valid'] = false;
                $legacy['diagnostic'] = 'frontend route script must be a string';
                return $cache[$cacheKey] = $legacy;
            }
            $normalized['script'] = af_normalize_script_name($route['script']);
        }
        if (array_key_exists('action', $route)) {
            if (!is_string($route['action'])) {
                $legacy['valid'] = false;
                $legacy['diagnostic'] = 'frontend route action must be a string';
                return $cache[$cacheKey] = $legacy;
            }
            $normalized['action'] = strtolower(trim($route['action']));
        }
        foreach (['fid', 'tid'] as $numericKey) {
            if (!array_key_exists($numericKey, $route)) {
                continue;
            }
            $values = is_array($route[$numericKey]) ? $route[$numericKey] : [$route[$numericKey]];
            if ($values === []) {
                $normalized = [];
                break;
            }
            $normalized[$numericKey] = [];
            foreach ($values as $value) {
                if (!(is_int($value) || (is_string($value) && ctype_digit($value)))) {
                    $normalized = [];
                    break 2;
                }
                $normalized[$numericKey][] = (int)$value;
            }
        }

        if ($normalized === [] || (isset($normalized['script']) && $normalized['script'] === '')) {
            $legacy['valid'] = false;
            $legacy['diagnostic'] = 'frontend route contains no valid match criteria';
            return $cache[$cacheKey] = $legacy;
        }
        $normalizedRoutes[] = $normalized;
    }

    $responseRules = $frontend['response_rules'] ?? [];
    if (!is_array($responseRules) || !array_is_list($responseRules)) {
        $legacy['valid'] = false;
        $legacy['diagnostic'] = 'frontend response rules must be a list';
        return $cache[$cacheKey] = $legacy;
    }
    $normalizedResponseRules = [];
    foreach ($responseRules as $rule) {
        if (!is_array($rule) || $rule === []) {
            $legacy['valid'] = false;
            $legacy['diagnostic'] = 'each frontend response rule must be a non-empty array';
            return $cache[$cacheKey] = $legacy;
        }
        foreach ($rule as $fact => $expected) {
            if (!is_string($fact) || trim($fact) === '' || !is_scalar($expected)) {
                $legacy['valid'] = false;
                $legacy['diagnostic'] = 'frontend response rule facts must have scalar values';
                return $cache[$cacheKey] = $legacy;
            }
        }
        $normalizedResponseRules[] = $rule;
    }

    return $cache[$cacheKey] = [
        'mode' => 'contextual',
        'routes' => $normalizedRoutes,
        'response_rules' => $normalizedResponseRules,
        'directory_fallback' => $frontend['directory_fallback'] ?? true,
        'legacy_fallback' => false,
        'valid' => true,
        'diagnostic' => '',
    ];
}

/** Returns true when every criterion in a normalized route matches. */
function af_frontend_route_matches(array $route, array $context): bool
{
    if (isset($route['script']) && af_normalize_script_name((string)($context['script'] ?? '')) !== $route['script']) {
        return false;
    }
    if (isset($route['action']) && strtolower(trim((string)($context['action'] ?? ''))) !== $route['action']) {
        return false;
    }
    foreach (['fid', 'tid'] as $numericKey) {
        if (isset($route[$numericKey]) && !in_array((int)($context[$numericKey] ?? 0), $route[$numericKey], true)) {
            return false;
        }
    }
    return true;
}

/**
 * Detailed, side-effect-free decision for diagnostics and tests.
 * Response facts are intentionally separate from the immutable request context.
 */
function af_frontend_asset_decision($addon, $resource = null, ?array $context = null, array $responseFacts = []): array
{
    $manifest = is_array($addon) ? $addon : [];
    if (!is_array($addon) && is_string($addon) && $addon !== '') {
        foreach (af_discover_addons() as $candidate) {
            if ((string)($candidate['id'] ?? '') === $addon) {
                $manifest = $candidate;
                break;
            }
        }
    }

    // A resource may narrow (never broaden implicitly) its addon's frontend
    // contract.  Keeping this in the canonical resolver prevents late owners
    // such as AdvancedJSBundle from growing plugin-specific permission code.
    if (is_string($resource) && $resource !== '') {
        $resources = $manifest['frontend']['resources'] ?? null;
        if (is_array($resources) && isset($resources[$resource]) && is_array($resources[$resource])) {
            $manifest['frontend'] = $resources[$resource];
        }
    }
    $frontend = af_resolve_frontend_manifest($manifest);
    $context = $context ?? af_frontend_request_context();
    $allowed = true;
    $matchedRoute = null;

    if ($frontend['mode'] === 'contextual') {
        $allowed = false;
        foreach ($frontend['routes'] as $index => $route) {
            if (af_frontend_route_matches($route, $context)) {
                $allowed = true;
                $matchedRoute = $index;
                break;
            }
        }
        if (!$allowed) {
            foreach ($frontend['response_rules'] as $index => $rule) {
                $matches = true;
                foreach ($rule as $fact => $expected) {
                    if (!array_key_exists($fact, $responseFacts) || $responseFacts[$fact] !== $expected) {
                        $matches = false;
                        break;
                    }
                }
                if ($matches) {
                    $allowed = true;
                    $matchedRoute = 'response:'.$index;
                    break;
                }
            }
        }
    }

    return [
        'addon' => (string)($manifest['id'] ?? (is_string($addon) ? $addon : '')),
        'resource' => $resource,
        'mode' => $frontend['mode'],
        'matched_route' => $matchedRoute,
        'allowed' => $allowed,
        'legacy_fallback' => $frontend['legacy_fallback'],
        'valid' => $frontend['valid'],
        'diagnostic' => $frontend['diagnostic'],
        'response_facts' => $responseFacts,
    ];
}

/** Canonical frontend permission API. It makes a decision and emits no HTML. */
function af_frontend_asset_allowed($addon, $resource = null, ?array $context = null, array $responseFacts = []): bool
{
    $decision = af_frontend_asset_decision($addon, $resource, $context, $responseFacts);
    return !empty($decision['allowed']);
}

function af_db_table_columns(string $table): array
{
    global $db;

    $out = [];
    $q = $db->write_query("SHOW COLUMNS FROM ".TABLE_PREFIX.$db->escape_string($table));
    while ($row = $db->fetch_array($q)) {
        $name = strtolower((string)($row['Field'] ?? ''));
        if ($name !== '') {
            $out[$name] = true;
        }
    }

    return $out;
}

function af_theme_stylesheets_install_schema(?bool $allowDdl = null): bool
{
    global $db, $mybb;
    static $ready = false;
    if ($ready) return true;
    $allowDdl ??= defined('IN_ADMINCP') && IN_ADMINCP && ($mybb->request_method ?? '') === 'post';

    $table = TABLE_PREFIX.AF_THEME_STYLESHEETS_TABLE;
    if (!$db->table_exists(AF_THEME_STYLESHEETS_TABLE)) {
        if (!$allowDdl) return false;
        $collation = $db->build_create_table_collation();
        $ready = (bool)$db->write_query("
            CREATE TABLE {$table} (
                id int unsigned NOT NULL auto_increment,
                theme_tid int unsigned NOT NULL default 0,
                stylesheet_sid int unsigned NOT NULL default 0,
                addon_id varchar(120) NOT NULL default '',
                logical_id varchar(190) NOT NULL default '',
                stylesheet_name varchar(190) NOT NULL default '',
                source_file varchar(255) NOT NULL default '',
                seed_file varchar(255) NOT NULL default '',
                seed_checksum char(40) NOT NULL default '',
                installed_checksum char(40) NOT NULL default '',
                current_checksum char(40) NOT NULL default '',
                sync_state varchar(32) NOT NULL default 'uninitialized',
                last_synced_checksum char(40) NOT NULL default '',
                is_integrated tinyint(1) NOT NULL default 0,
                delivery_mode varchar(20) NOT NULL default 'auto',
                discovered_from varchar(40) NOT NULL default '',
                is_admin_only tinyint(1) NOT NULL default 0,
                last_synced_at int unsigned NOT NULL default 0,
                manual_override tinyint(1) NOT NULL default 0,
                created_at int unsigned NOT NULL default 0,
                updated_at int unsigned NOT NULL default 0,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_theme_addon_logical (theme_tid, addon_id, logical_id),
                KEY idx_stylesheet_sid (stylesheet_sid),
                KEY idx_addon (addon_id)
            ) ENGINE=InnoDB {$collation};
        ");
        return $ready;
    }

    $columns = af_db_table_columns(AF_THEME_STYLESHEETS_TABLE);
    $queries = [];
    // Some installations predate the per-source ownership checksums. Finish
    // these additive schema migrations before source sync reads or writes them.
    if (!isset($columns['source_file'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN source_file varchar(255) NOT NULL default '' AFTER stylesheet_name";
    }
    if (!isset($columns['seed_file'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN seed_file varchar(255) NOT NULL default '' AFTER source_file";
    }
    if (!isset($columns['seed_checksum'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN seed_checksum char(40) NOT NULL default '' AFTER seed_file";
    }
    if (!isset($columns['installed_checksum'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN installed_checksum char(40) NOT NULL default '' AFTER seed_checksum";
    }
    if (!isset($columns['current_checksum'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN current_checksum char(40) NOT NULL default '' AFTER installed_checksum";
    }
    if (!isset($columns['sync_state'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN sync_state varchar(32) NOT NULL default 'uninitialized' AFTER current_checksum";
    }
    if (!isset($columns['last_synced_checksum'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN last_synced_checksum char(40) NOT NULL default '' AFTER sync_state";
    }
    if (!isset($columns['is_integrated'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN is_integrated tinyint(1) NOT NULL default 0 AFTER last_synced_checksum";
    }
    if (!isset($columns['delivery_mode'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN delivery_mode varchar(20) NOT NULL default 'auto' AFTER is_integrated";
    }
    if (!isset($columns['discovered_from'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN discovered_from varchar(40) NOT NULL default '' AFTER delivery_mode";
    }
    if (!isset($columns['is_admin_only'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN is_admin_only tinyint(1) NOT NULL default 0 AFTER discovered_from";
    }
    if (!isset($columns['last_synced_at'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN last_synced_at int unsigned NOT NULL default 0 AFTER is_admin_only";
    }
    if (!isset($columns['manual_override'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN manual_override tinyint(1) NOT NULL default 0 AFTER last_synced_at";
    }
    if (!isset($columns['created_at'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN created_at int unsigned NOT NULL default 0 AFTER manual_override";
    }
    if (!isset($columns['updated_at'])) {
        $queries[] = "ALTER TABLE {$table} ADD COLUMN updated_at int unsigned NOT NULL default 0 AFTER created_at";
    }
    if ($queries && !$allowDdl) return false;
    foreach ($queries as $sql) {
        if (!$db->write_query($sql)) return false;
    }
    return $ready = true;
}

function af_theme_stylesheet_base_from_rel(string $rel): string
{
    $rel = strtolower(trim($rel));
    if ($rel === '') {
        return 'main';
    }
    if (substr($rel, -4) === '.css') {
        $rel = substr($rel, 0, -4);
    }
    $rel = preg_replace('~[^a-z0-9_./-]+~', '_', $rel);
    $rel = trim(str_replace(['\\', '/'], '__', $rel), '_');
    return $rel !== '' ? $rel : 'main';
}

function af_theme_stylesheet_short_addon_id(string $addonId): string
{
    $addonId = strtolower(trim($addonId));
    $addonId = preg_replace('~[^a-z0-9]+~', '_', $addonId);
    $addonId = trim((string)$addonId, '_');
    if ($addonId === '') {
        return 'core';
    }
    $parts = preg_split('~_+~', $addonId) ?: [];
    $short = '';
    foreach ($parts as $part) {
        if ($part === '') {
            continue;
        }
        $short .= substr($part, 0, 1);
        if (strlen($short) >= 6) {
            break;
        }
    }
    if ($short === '') {
        $short = substr($addonId, 0, 6);
    }
    return substr($short, 0, 6);
}

function af_theme_stylesheet_build_name(string $addonId, string $logicalId, string $sourceFileRel, string $preferred = ''): string
{
    $sourceFileRel = ltrim(str_replace('\\', '/', $sourceFileRel), '/');
    $basename = basename($sourceFileRel);
    if ($basename === '' || strtolower(substr($basename, -4)) !== '.css') {
        $basename = af_theme_stylesheet_base_from_rel($sourceFileRel).'.css';
    }

    // Keep the physical CSS basename whenever it is unique. When multiple
    // manifest sources share it, qualify every colliding source with its
    // addon ID so the names remain readable and deterministic.
    static $collisionMap = null;
    if ($collisionMap === null) {
        $collisionMap = [];
        $sourcesByBase = [];
        foreach (af_discover_addon_css_candidates() as $candidate) {
            if (empty($candidate['is_frontend_candidate'])) continue;
            $candidateBase = strtolower(basename((string)($candidate['source_file_rel'] ?? '')));
            if ($candidateBase === '') continue;
            $candidateRel = ltrim(str_replace('\\', '/', (string)($candidate['source_file_rel'] ?? '')), '/');
            $owner = strtolower((string)($candidate['addon_id'] ?? ''));
            $sourcesByBase[$candidateBase][$owner."\0".strtolower($candidateRel)] = [$owner, $candidateRel];
        }
        foreach ($sourcesByBase as $sources) {
            if (count($sources) < 2) continue;
            $ownerCounts = [];
            foreach ($sources as [$owner]) $ownerCounts[$owner] = ($ownerCounts[$owner] ?? 0) + 1;
            foreach ($sources as [$owner, $candidateRel]) {
                $stem = preg_replace('~\.css$~i', '', basename($candidateRel)) ?? basename($candidateRel);
                if (($ownerCounts[$owner] ?? 0) > 1) {
                    $relativeStem = preg_replace('~\.css$~i', '', $candidateRel) ?? $candidateRel;
                    $stem = str_replace('/', '-', $relativeStem);
                    $stem = preg_replace('~[^a-z0-9_-]+~i', '-', $stem) ?? $stem;
                } else {
                    $stem = $owner.'-'.$stem;
                }
                $collisionMap[$owner."\0".strtolower($candidateRel)] = $stem.'.css';
            }
        }
    }
    $key = strtolower(trim($addonId))."\0".strtolower($sourceFileRel);
    $name = (string)($collisionMap[$key] ?? $basename);
    // MyBB accepts stylesheet names up to 30 characters. Preserve the useful
    // owner prefix and CSS suffix if a collision fallback exceeds that limit.
    if (strlen($name) > 30) {
        $stem = preg_replace('~\.css$~i', '', $name) ?? $name;
        $name = substr($stem, 0, 26).'.css';
    }
    return $name;
}

function af_theme_stylesheet_expected_legacy_name(string $addonId, string $sourceFileRel): string
{
    return 'af_'.$addonId.'__'.af_theme_stylesheet_base_from_rel($sourceFileRel).'.css';
}

function af_discover_addon_css_candidates(?array $addons = null): array
{
    $allAddons = af_discover_addons();
    $addons ??= $allAddons;
    $cacheable = $addons === $allAddons;
    if ($cacheable && isset($GLOBALS['af_css_candidates'])) {
        return $GLOBALS['af_css_candidates'];
    }
    $out = [];

    foreach ($addons as $meta) {
        $addonId = trim((string)($meta['id'] ?? ''));
        $addonPath = rtrim((string)($meta['path'] ?? ''), '/\\');
        if ($addonId === '' || $addonPath === '') {
            continue;
        }

        $seenByRel = [];
        $manifestAssets = $meta['assets'] ?? [];
        if (is_array($manifestAssets)) {
            foreach (['front', 'admin', 'both'] as $section) {
                $isAdminOnly = ($section === 'admin');
                foreach ((array)($manifestAssets[$section]['css'] ?? []) as $assetRel) {
                    $assetRel = ltrim(str_replace('\\', '/', trim((string)$assetRel)), '/');
                    if ($assetRel === '' || substr(strtolower($assetRel), -4) !== '.css') {
                        continue;
                    }
                    $seenByRel[$assetRel] = true;
                    $base = af_theme_stylesheet_base_from_rel($assetRel);
                    $out[] = [
                        'addon_id' => $addonId,
                        'addon_meta' => $meta,
                        'source_file_abs' => $addonPath.'/'.$assetRel,
                        'source_file_rel' => $assetRel,
                        'logical_id' => $addonId.'__'.$base,
                        'stylesheet_name' => basename($assetRel),
                        'is_admin_only' => $isAdminOnly,
                        'is_frontend_candidate' => !$isAdminOnly,
                        'suggested_attach' => [['file' => 'global']],
                        'enabled_setting' => 'af_'.$addonId.'_enabled',
                        'discovered_from' => 'manifest_assets',
                    ];
                }
            }
        }

        $assetsDir = $addonPath.'/assets';
        if (is_dir($assetsDir)) {
            $files = @scandir($assetsDir);
            if (is_array($files)) {
                sort($files, SORT_STRING);
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..') {
                        continue;
                    }
                    if (substr(strtolower($file), -4) !== '.css') {
                        continue;
                    }
                    $rel = 'assets/'.$file;
                    if (isset($seenByRel[$rel])) {
                        continue;
                    }
                    $isAdminOnly = af_asset_is_admin_only('/inc/plugins/'.AF_PLUGIN_ID.'/addons/'.$addonId.'/'.$rel);
                    $base = af_theme_stylesheet_base_from_rel($rel);
                    $out[] = [
                        'addon_id' => $addonId,
                        'addon_meta' => $meta,
                        'source_file_abs' => $assetsDir.'/'.$file,
                        'source_file_rel' => $rel,
                        'logical_id' => $addonId.'__'.$base,
                        'stylesheet_name' => basename($rel),
                        'is_admin_only' => $isAdminOnly,
                        'is_frontend_candidate' => !$isAdminOnly,
                        'suggested_attach' => [['file' => 'global']],
                        'enabled_setting' => 'af_'.$addonId.'_enabled',
                        'discovered_from' => 'assets_dir',
                    ];
                }
            }
        }

        $manifestTheme = $meta['theme_stylesheets'] ?? [];
        if (is_array($manifestTheme)) {
            foreach ($manifestTheme as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $entryFile = ltrim(str_replace('\\', '/', trim((string)($entry['file'] ?? ''))), '/');
                if ($entryFile === '' || substr(strtolower($entryFile), -4) !== '.css') {
                    continue;
                }
                $entryId = trim((string)($entry['id'] ?? ''));
                $base = $entryId !== '' ? preg_replace('~[^a-z0-9_\-\.]+~i', '_', $entryId) : af_theme_stylesheet_base_from_rel($entryFile);
                $logicalId = $addonId.'__'.$base;
                $out[] = [
                    'addon_id' => $addonId,
                    'addon_meta' => $meta,
                    'source_file_abs' => $addonPath.'/'.$entryFile,
                    'source_file_rel' => $entryFile,
                    'logical_id' => $logicalId,
                    'stylesheet_name' => basename($entryFile),
                    'is_admin_only' => (int)($entry['admin_only'] ?? 0) === 1,
                    'is_frontend_candidate' => !((int)($entry['admin_only'] ?? 0) === 1),
                    'suggested_attach' => af_normalize_theme_stylesheet_attach($entry['attach'] ?? [['file' => 'global']]),
                    'enabled_setting' => trim((string)($entry['enabled_setting'] ?? ('af_'.$addonId.'_enabled'))),
                    'discovered_from' => 'manifest_theme_stylesheets',
                    'exclude_autodiscovery' => !empty($entry['exclude_autodiscovery']),
                    'disable_theme_integration' => !empty($entry['disable_theme_integration']),
                    'conditional' => !empty($entry['conditional']),
                    'display_title' => trim((string)($entry['label'] ?? '')),
                    'delivery_hint' => trim((string)($entry['delivery_mode'] ?? 'auto')),
                ];
            }
        }
    }

    $indexed = [];
    $indexedByFile = [];
    $priorities = [];
    foreach ($out as $row) {
        $addonId = (string)$row['addon_id'];
        $logicalId = (string)$row['logical_id'];
        if ($addonId === '' || $logicalId === '') {
            continue;
        }

        $k = $addonId.'|'.$logicalId;
        $canonicalFile = function_exists('af_theme_stylesheet_canonical_source_file')
            ? af_theme_stylesheet_canonical_source_file($addonId, (string)($row['source_file_rel'] ?? ''))
            : strtolower(ltrim(str_replace('\\', '/', (string)($row['source_file_rel'] ?? '')), '/'));
        $fileKey = $canonicalFile !== '' ? strtolower($addonId).'|'.$canonicalFile : '';

        // Explicit theme_stylesheets metadata is authoritative for a physical
        // source file. Manifest assets are next, bare assets/ discovery last.
        $source = (string)($row['discovered_from'] ?? '');
        $priority = $source === 'manifest_theme_stylesheets' ? 3
            : ($source === 'manifest_assets' ? 2 : 1);

        // De-duplicate by physical addon source first, not by logical id. A
        // manifest entry may intentionally rename the logical id of a CSS file
        // that was previously auto-discovered. Each physical source must own
        // exactly one registry row and MyBB stylesheet.
        if ($fileKey !== '' && isset($indexedByFile[$fileKey])) {
            $existingKey = $indexedByFile[$fileKey];
            $existingPriority = (int)($priorities[$existingKey] ?? 0);

            if ($priority < $existingPriority) {
                continue;
            }

            if ($priority > $existingPriority || $existingKey !== $k) {
                unset($indexed[$existingKey], $priorities[$existingKey]);
                $indexedByFile[$fileKey] = $k;
                $indexed[$k] = $row;
                $priorities[$k] = $priority;
                continue;
            }
        }

        if (isset($indexed[$k])) {
            $existingPriority = (int)($priorities[$k] ?? 0);
            if ($priority >= $existingPriority) {
                $indexed[$k] = array_merge($indexed[$k], $row);
                $priorities[$k] = $priority;
            }
        } else {
            $indexed[$k] = $row;
            $priorities[$k] = $priority;
        }

        if ($fileKey !== '') {
            $indexedByFile[$fileKey] = $k;
        }
    }

    $candidates = array_values($indexed);
    if ($cacheable) {
        $GLOBALS['af_css_candidates'] = $candidates;
    }
    return $candidates;
}

function af_discover_theme_stylesheets(?array $addons = null): array
{
    $candidates = af_discover_addon_css_candidates($addons);
    $out = [];
    foreach ($candidates as $candidate) {
        if (empty($candidate['is_frontend_candidate'])) {
            continue;
        }
        $out[] = [
            'addon_id' => (string)$candidate['addon_id'],
            'addon_meta' => (array)$candidate['addon_meta'],
            'logical_id' => (string)$candidate['logical_id'],
            'file' => (string)$candidate['source_file_rel'],
            'stylesheet_name' => af_theme_stylesheet_build_name(
                (string)$candidate['addon_id'],
                (string)$candidate['logical_id'],
                (string)$candidate['source_file_rel'],
                (string)$candidate['stylesheet_name']
            ),
            'attach' => af_normalize_theme_stylesheet_attach($candidate['suggested_attach'] ?? [['file' => 'global']]),
            'enabled_setting' => trim((string)($candidate['enabled_setting'] ?? '')),
            'discovered_from' => (string)($candidate['discovered_from'] ?? ''),
            'is_admin_only' => !empty($candidate['is_admin_only']) ? 1 : 0,
            'delivery_hint' => trim((string)($candidate['delivery_hint'] ?? 'auto')),
            'conditional' => !empty($candidate['conditional']),
            'disable_theme_integration' => !empty($candidate['disable_theme_integration']),
        ];
    }
    return $out;
}

function af_normalize_theme_stylesheet_attach($attach): array
{
    $out = [];

    if (!is_array($attach)) {
        return [['file' => 'global']];
    }

    foreach ($attach as $one) {
        if (!is_array($one)) {
            continue;
        }

        $file = trim((string)($one['file'] ?? ''));
        $action = trim((string)($one['action'] ?? ''));

        if ($file === '') {
            continue;
        }

        if ($file !== 'global') {
            $file = basename($file);
            if (strpos($file, '.php') === false) {
                $file .= '.php';
            }
        }

        $row = ['file' => $file];
        if ($action !== '') {
            $row['action'] = preg_replace('~[^a-z0-9_\-]+~i', '', $action);
        }

        $out[] = $row;
    }

    return $out;
}

function af_build_theme_stylesheet_attach_string(array $attach): string
{
    $tokens = [];
    foreach ($attach as $row) {
        $file = (string)($row['file'] ?? '');
        if ($file === '') {
            continue;
        }

        if ($file === 'global') {
            $tokens[] = 'global';
            continue;
        }

        $token = $file;
        $action = trim((string)($row['action'] ?? ''));
        if ($action !== '') {
            $token .= '?action='.$action;
        }
        $tokens[] = $token;
    }

    $tokens = array_values(array_unique($tokens));
    return implode('|', $tokens);
}

function af_get_theme_stylesheet_source(array $meta, array $entry): ?array
{
    $base = rtrim((string)($meta['path'] ?? ''), '/\\');
    if ($base === '') {
        return null;
    }

    $relative = ltrim(str_replace('\\', '/', (string)($entry['file'] ?? '')), '/');
    $baseReal = realpath($base);
    $seedPath = realpath($base.'/'.$relative);
    if ($baseReal === false || $seedPath === false || !is_file($seedPath) || !is_readable($seedPath)
        || strtolower((string)pathinfo($seedPath, PATHINFO_EXTENSION)) !== 'css'
        || ($seedPath !== $baseReal && strpos($seedPath, rtrim($baseReal, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) !== 0)) {
        @error_log('[AF advancedstyles] operation=source_validation addon_id='.(string)($entry['addon_id'] ?? '').' logical_id='.(string)($entry['logical_id'] ?? '').' source_file='.$relative);
        return null;
    }

    $read = @file_get_contents($seedPath);
    if (!is_string($read) || strpos($read, "\0") !== false) {
        @error_log('[AF advancedstyles] operation=source_read addon_id='.(string)($entry['addon_id'] ?? '').' logical_id='.(string)($entry['logical_id'] ?? '').' source_file='.$relative);
        return null;
    }
    $source = $read;

    return [
        'path' => $seedPath,
        'source' => $source,
        'checksum' => sha1($source),
    ];
}

function af_get_theme_tids(): array
{
    global $db;

    $tids = [];
    $q = $db->simple_select('themes', 'tid');
    while ($row = $db->fetch_array($q)) {
        $tid = (int)($row['tid'] ?? 0);
        if ($tid > 0) {
            $tids[] = $tid;
        }
    }
    $tids = array_values(array_unique($tids));
    sort($tids, SORT_NUMERIC);

    return $tids;
}

/**
 * Build the single, deterministic ACP-editable AF stylesheet.
 *
 * The comments are deliberately stable: besides making the generated file
 * readable they make it possible to identify the source of every block when
 * reviewing an ACP customization.  Admin-only CSS is excluded here.
 */
function af_theme_stylesheet_build_bundle(?string $onlyAddonId = null): array
{
    global $mybb;

    $entries = af_discover_theme_stylesheets();
    usort($entries, static function (array $a, array $b): int {
        return [strtolower((string)$a['addon_id']), (string)$a['logical_id'], strtolower(str_replace('\\', '/', (string)$a['file']))]
            <=> [strtolower((string)$b['addon_id']), (string)$b['logical_id'], strtolower(str_replace('\\', '/', (string)$b['file']))];
    });

    $blocks = [];
    $sources = [];
    $sourceDiagnostics = [];
    $identities = [];
    foreach ($entries as $entry) {
        $addonId = (string)$entry['addon_id'];
        if ($onlyAddonId !== null && $onlyAddonId !== '' && $addonId !== $onlyAddonId) {
            continue;
        }
        $enabledSetting = (string)($entry['enabled_setting'] ?? '');
        $runtimeValue = $enabledSetting === '' ? '1' : (string)($mybb->settings[$enabledSetting] ?? '<missing>');
        $sourceDiagnostic = [
            'addon_id' => $addonId, 'logical_id' => (string)$entry['logical_id'],
            'enabled_setting' => $enabledSetting, 'runtime_value' => $runtimeValue,
            'included' => false, 'reason' => '',
        ];
        if ($enabledSetting !== '' && $runtimeValue !== '1') {
            $sourceDiagnostic['reason'] = $runtimeValue === '<missing>' ? 'setting_missing' : 'setting_disabled';
            $sourceDiagnostics[] = $sourceDiagnostic;
            continue;
        }
        // Explicit file delivery is manifest-owned, but cannot be integrated
        // into a global stylesheet without losing its surface attachments.
        if (!empty($entry['disable_theme_integration'])) {
            $sourceDiagnostic['reason'] = 'manifest_file_delivery';
            $sourceDiagnostics[] = $sourceDiagnostic;
            continue;
        }
        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        if (!$seed) {
            $sourceDiagnostic['reason'] = 'source_unreadable';
            $sourceDiagnostics[] = $sourceDiagnostic;
            continue;
        }
        $sourceDiagnostic['included'] = true;
        $sourceDiagnostic['reason'] = 'included';
        $sourceDiagnostics[] = $sourceDiagnostic;
        $addonName = trim((string)($entry['addon_meta']['name'] ?? $addonId));
        $file = function_exists('af_theme_stylesheet_canonical_source_file')
            ? af_theme_stylesheet_canonical_source_file($addonId, (string)$entry['file'])
            : strtolower(ltrim(str_replace('\\', '/', (string)$entry['file']), './'));
        // Canonicalise line endings before *both* hashing and writing. Do not
        // trim: final newlines and other whitespace are legitimate CSS data.
        $seedCss = str_replace(["\r\n", "\r"], "\n", (string)$seed['source']);
        $seedCss = af_theme_stylesheet_rebase_css_urls($seedCss, $addonId, $file);
        $meta = [
            'addon_id' => $addonId,
            'addon_title' => $addonName,
            'logical_id' => (string)$entry['logical_id'],
            'source_file' => $file,
            // Persist the rebased seed identity used by three-way incremental sync.
            'seed_body_sha1' => sha1($seedCss),
            'seed_checksum' => (string)$seed['checksum'],
        ];
        $identity = sha1($addonId."\0".(string)$entry['logical_id']."\0".$file);
        if (isset($identities[$identity])) {
            throw new RuntimeException('duplicate section identity: '.$identities[$identity].' and '.$addonId.':'.$file);
        }
        $identities[$identity] = $addonId.':'.$file;
        $blocks[] = af_theme_stylesheet_encode_section($meta, $seedCss);
        $sources[] = $addonId . ':' . $file . ':' . (string)$seed['checksum'];
    }

    $css = "/* AdvancedFunctionality theme bundle (structured v1). Edit sections in AF ACP.\n"
        . " * Normal synchronization preserves an ACP-edited bundle.\n"
        . " * Force resync intentionally replaces it from the server sources.\n"
        . " */\n\n" . implode("\n", $blocks);

    $built = ['source' => $css, 'checksum' => sha1($css), 'sources' => $sources, 'source_diagnostics' => $sourceDiagnostics, 'discovered_count' => count($entries)];
    $validation = function_exists('af_theme_stylesheet_validate_bundle') ? af_theme_stylesheet_validate_bundle($built) : ['ok' => true, 'sections' => []];
    if (empty($validation['ok'])) {
        throw new RuntimeException('generated advancedstyles.css failed self-validation: '.(string)$validation['error']);
    }
    $built['sections'] = $validation['sections'];
    return $built;
}

function af_theme_stylesheet_section_id(array $meta): string
{
    return sha1((string)($meta['addon_id'] ?? '')."\0".(string)($meta['logical_id'] ?? '')."\0".(string)($meta['source_file'] ?? ''));
}

/**
 * Encode a length-delimited bundle section. The parser never searches for a
 * CSS/comment sentinel in the body: it reads the exact byte count authenticated
 * by the metadata hash. Thus marker-looking text inside valid CSS is harmless.
 */
function af_theme_stylesheet_encode_section(array $meta, string $css): string
{
    $meta['version'] = 1;
    $meta['section_id'] = sha1((string)($meta['addon_id'] ?? '')."\0".(string)($meta['logical_id'] ?? '')."\0".(string)($meta['source_file'] ?? ''));
    $meta['bytes'] = strlen($css);
    $meta['length'] = strlen($css);
    $meta['body_sha1'] = sha1($css);
    $meta['checksum'] = sha1($css);
    $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($json) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Cannot encode AF stylesheet section metadata: '.json_last_error_msg());
    }
    return '/* AF-SECTION-V1 '.base64_encode($json)." */\n".$css."\n/* AF-END-SECTION-V1 */\n";
}

/** Parse the authenticated, length-delimited sections and retain byte offsets. */
function af_theme_stylesheet_parse_bundle(string $css): array
{
    $marker = '/* AF-SECTION-V1 ';
    $endMarker = "\n/* AF-END-SECTION-V1 */\n";
    // A file which has never contained either marker is the pre-structured
    // bundle written by AF releases before the section editor.  It is user
    // data, not a malformed attempt at a structured bundle.
    if (strpos($css, 'AF-SECTION-V1') === false && strpos($css, 'AF-END-SECTION-V1') === false) {
        return ['ok' => false, 'status' => 'legacy', 'error' => 'no structured sections', 'sections' => []];
    }
    $cursor = 0;
    $seen = false;
    $sections = [];
    while (($start = strpos($css, $marker, $cursor)) !== false) {
        if ($seen && trim(substr($css, $cursor, $start - $cursor)) !== '') return ['ok' => false, 'error' => 'unmanaged content between sections', 'sections' => $sections];
        $headerEnd = strpos($css, " */\n", $start + strlen($marker));
        if ($headerEnd === false) return ['ok' => false, 'error' => 'unterminated section header', 'sections' => $sections];
        $encoded = substr($css, $start + strlen($marker), $headerEnd - ($start + strlen($marker)));
        $decoded = base64_decode($encoded, true);
        $meta = is_string($decoded) ? json_decode($decoded, true) : null;
        if (!is_array($meta) || (int)($meta['version'] ?? 0) !== 1 || !isset($meta['bytes'], $meta['section_id'])) {
            return ['ok' => false, 'error' => 'invalid section metadata', 'sections' => $sections];
        }
        $bodyStart = $headerEnd + 4;
        $bytes = (int)$meta['bytes'];
        if ($bytes < 0 || $bodyStart + $bytes > strlen($css)) return ['ok' => false, 'error' => 'invalid section length', 'sections' => $sections];
        $body = substr($css, $bodyStart, $bytes);
        if (!hash_equals((string)($meta['body_sha1'] ?? ''), sha1($body))) return ['ok' => false, 'error' => 'section checksum mismatch', 'sections' => $sections];
        $trailerStart = $bodyStart + $bytes;
        if (substr($css, $trailerStart, strlen($endMarker)) !== $endMarker) return ['ok' => false, 'error' => 'section boundary mismatch', 'sections' => $sections];
        $expectedId = sha1((string)($meta['addon_id'] ?? '')."\0".(string)($meta['logical_id'] ?? '')."\0".(string)($meta['source_file'] ?? ''));
        if (!hash_equals($expectedId, (string)$meta['section_id'])) return ['ok' => false, 'error' => 'section identity mismatch', 'sections' => $sections];
        if (isset($sections[$expectedId])) return ['ok' => false, 'error' => 'duplicate section identity', 'sections' => $sections];
        $end = $trailerStart + strlen($endMarker);
        $sections[$expectedId] = ['meta' => $meta, 'body' => $body, 'start' => $start, 'end' => $end];
        $cursor = $end;
        $seen = true;
    }
    if (!$sections) {
        if (strpos($css, 'AdvancedFunctionality theme bundle (structured v1)') !== false) {
            return ['ok' => true, 'status' => 'structured', 'error' => '', 'sections' => []];
        }
        return ['ok' => false, 'status' => 'corrupt', 'error' => 'no structured sections', 'sections' => []];
    }
    if (trim(substr($css, $cursor)) !== '') return ['ok' => false, 'error' => 'unmanaged content after sections', 'sections' => $sections];
    return ['ok' => true, 'status' => 'structured', 'error' => '', 'sections' => $sections];
}

/** Compare a freshly built bundle with its parsed byte representation. */
function af_theme_stylesheet_validate_bundle(array $built): array
{
    $parsed = af_theme_stylesheet_parse_bundle((string)($built['source'] ?? ''));
    if (empty($parsed['ok'])) return $parsed;
    foreach ($parsed['sections'] as $id => $section) {
        $body = (string)$section['body'];
        $meta = (array)$section['meta'];
        if ((int)($meta['bytes'] ?? -1) !== strlen($body) || !hash_equals((string)($meta['body_sha1'] ?? ''), sha1($body))) {
            return ['ok' => false, 'error' => 'self-validation mismatch for '.(string)($meta['addon_id'] ?? '?').':'.(string)($meta['logical_id'] ?? '?'), 'sections' => $parsed['sections']];
        }
    }
    return $parsed;
}

/**
 * Re-sign a structurally recognisable bundle after MyBB's whole-file editor.
 * Delimiters, identities and JSON remain protected; only section body length
 * and checksum are regenerated and the section is marked as user edited.
 */
function af_theme_stylesheet_resign_edited_bundle(string $css): array
{
    $marker = '/* AF-SECTION-V1 ';
    $trailer = "\n/* AF-END-SECTION-V1 */\n";
    $cursor = 0; $output = ''; $count = 0;
    while (($start = strpos($css, $marker, $cursor)) !== false) {
        $output .= substr($css, $cursor, $start - $cursor);
        $headerEnd = strpos($css, " */\n", $start + strlen($marker));
        if ($headerEnd === false) return ['ok' => false, 'error' => 'unterminated section header'];
        $raw = substr($css, $start + strlen($marker), $headerEnd - $start - strlen($marker));
        $decoded = base64_decode($raw, true);
        $meta = is_string($decoded) ? json_decode($decoded, true) : null;
        if (!is_array($meta) || (int)($meta['version'] ?? 0) !== 1 || !isset($meta['section_id'])) return ['ok' => false, 'error' => 'invalid section metadata'];
        if (!hash_equals(af_theme_stylesheet_section_id($meta), (string)$meta['section_id'])) return ['ok' => false, 'error' => 'section identity mismatch'];
        $bodyStart = $headerEnd + 4;
        $end = strpos($css, $trailer, $bodyStart);
        if ($end === false) return ['ok' => false, 'error' => 'section boundary mismatch'];
        $body = substr($css, $bodyStart, $end - $bodyStart);
        $meta['manual_override'] = true;
        $output .= af_theme_stylesheet_encode_section($meta, $body);
        $cursor = $end + strlen($trailer); $count++;
    }
    $output .= substr($css, $cursor);
    if ($count === 0) return ['ok' => false, 'error' => 'no structured sections'];
    $parsed = af_theme_stylesheet_parse_bundle($output);
    return empty($parsed['ok']) ? $parsed : ['ok' => true, 'source' => $output, 'sections' => $parsed['sections']];
}

function af_theme_stylesheet_get_bundle_row(int $themeTid): array
{
    global $db;
    $state = af_theme_stylesheet_bundle_state($themeTid);
    $sid = (int)($state['stylesheet_sid'] ?? 0);
    if ($sid > 0) {
        $q = $db->simple_select('themestylesheets', 'sid,tid,name,stylesheet,attachedto,cachefile', "sid='{$sid}' AND tid='".(int)$themeTid."'", ['limit' => 1]);
        $row = $db->fetch_array($q) ?: [];
        if ($row) {
            return $row;
        }
    }

    // A stylesheet can predate the AF registry row (or the row can contain a
    // stale sid after a theme import).  The ACP editor must still find it by
    // its stable MyBB name; activation will repair the registry afterwards.
    $name = $db->escape_string(AF_THEME_BUNDLE_NAME);
    $q = $db->simple_select('themestylesheets', 'sid,tid,name,stylesheet,attachedto,cachefile', "tid='".(int)$themeTid."' AND name='{$name}'", ['order_by' => 'sid', 'order_dir' => 'asc', 'limit' => 1]);
    return $db->fetch_array($q) ?: [];
}

/**
 * Prepare a stylesheet body for MyBB's array query builders.
 *
 * MyBB 1.8's insert_query()/update_query() quote string values, but do not
 * call escape_string() for them.  Keep this at the DB boundary so the source
 * used for hashing, parsing, caching, and verification always remains raw.
 */
function af_theme_stylesheet_db_css(string $css): string
{
    global $db;
    return $db->escape_string($css);
}

/** Execute a CSS DB operation with a useful, body-free production diagnostic. */
function af_theme_stylesheet_sql_stage(string $stage, int $themeTid, callable $callback)
{
    try {
        return $callback();
    } catch (Throwable $error) {
        $context = 'operation=sync_bundle theme_tid='.$themeTid
            .' function=af_theme_stylesheet_sync_bundle stage='.$stage
            .' addon='.AF_THEME_BUNDLE_ADDON_ID;
        @error_log('[AF advancedstyles] '.$context.' exception='.get_class($error).': '.$error->getMessage());
        throw new RuntimeException($context.'; '.$error->getMessage(), 0, $error);
    }
}

/** Persist a complete, non-delivered snapshot before a destructive CSS write. */
function af_theme_stylesheet_create_recovery(int $themeTid, array $row, string $css): array
{
    $dir = rtrim(AF_CACHE, '/\\').'/css_recovery';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return ['ok' => false, 'message' => 'Cannot create CSS recovery directory'];
    }
    $stamp = gmdate('Ymd_His');
    $base = 'advancedstyles_tid'.max(1, $themeTid).'_'.$stamp;
    $path = $dir.'/'.$base.'.css';
    for ($attempt = 1; is_file($path); $attempt++) {
        $path = $dir.'/'.$base.'_'.sprintf('%02d', $attempt).'.css';
    }
    $metaPath = substr($path, 0, -4).'.json';
    $meta = [
        'theme_tid' => $themeTid,
        'stylesheet_sid' => (int)($row['sid'] ?? 0),
        'sha1' => sha1($css),
        'length' => strlen($css),
        'created_at' => defined('TIME_NOW') ? TIME_NOW : time(),
    ];
    if (@file_put_contents($path, $css, LOCK_EX) !== strlen($css)
        || @file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n", LOCK_EX) === false) {
        @unlink($path);
        @unlink($metaPath);
        return ['ok' => false, 'message' => 'Cannot write complete CSS recovery snapshot'];
    }
    return ['ok' => true, 'path' => $path, 'meta_path' => $metaPath, 'meta' => $meta];
}

/**
 * Convert the known pre-section AF bundle into sections without duplicating
 * its CSS.  Bodies are matched by the old addon/source headings.  A changed
 * matched body becomes that source section (so deletions also survive); only
 * genuinely unassigned CSS is placed in __legacy_manual__.
 */
function af_theme_stylesheet_plan_legacy_migration(string $legacy, array $fresh): array
{
    $parsedFresh = af_theme_stylesheet_parse_bundle((string)($fresh['source'] ?? ''));
    if (empty($parsedFresh['ok'])) return ['ok' => false, 'message' => 'Generated bundle is not structured'];

    $header = '~(?:/\*\s*=+\s*\n)?\s*AF addon:\s*(.*?)\s*\[([^\]\r\n]+)\]\s*\n\s*Source:\s*([^\r\n]+)\s*\n\s*=+\s*\*/\s*\n?~';
    preg_match_all($header, $legacy, $matches, PREG_OFFSET_CAPTURE);
    $byKey = [];
    $unassigned = '';
    if (!empty($matches[0])) {
        $first = (int)$matches[0][0][1];
        $prefix = substr($legacy, 0, $first);
        // The standard generated preamble has no semantic CSS.
        $prefix = preg_replace('~/\*\s*AdvancedFunctionality theme bundle\..*?\*/\s*~s', '', $prefix, 1);
        $unassigned .= (string)$prefix;
        $count = count($matches[0]);
        for ($i = 0; $i < $count; $i++) {
            $bodyStart = (int)$matches[0][$i][1] + strlen((string)$matches[0][$i][0]);
            $bodyEnd = $i + 1 < $count ? (int)$matches[0][$i + 1][1] : strlen($legacy);
            $key = trim((string)$matches[2][$i][0])."\0".trim((string)$matches[3][$i][0]);
            if (isset($byKey[$key])) return ['ok' => false, 'message' => 'Duplicate legacy addon/source heading'];
            $byKey[$key] = trim(substr($legacy, $bodyStart, $bodyEnd - $bodyStart));
        }
    } else {
        $expectedBodies = array_map(static fn(array $s): string => trim((string)$s['body']), array_values($parsedFresh['sections']));
        if (trim($legacy) !== trim(implode("\n\n", $expectedBodies))) {
            return ['ok' => false, 'message' => 'Legacy layout cannot be mapped safely; CSS was not changed'];
        }
        foreach ($parsedFresh['sections'] as $section) {
            $meta = (array)$section['meta'];
            $byKey[(string)$meta['addon_id']."\0".(string)$meta['source_file']] = trim((string)$section['body']);
        }
    }

    $blocks = [];
    $manual = trim($unassigned);
    $changed = false;
    foreach ($parsedFresh['sections'] as $section) {
        $meta = (array)$section['meta'];
        $key = (string)$meta['addon_id']."\0".(string)$meta['source_file'];
        $body = (string)$section['body'];
        if (array_key_exists($key, $byKey)) {
            $legacyBody = trim((string)$byKey[$key]);
            $seedBody = trim($body);
            // Content appended after an otherwise byte-identical generated
            // source is unambiguously a manual tail, not part of that source.
            if ($seedBody !== '' && strncmp($legacyBody, $seedBody, strlen($seedBody)) === 0) {
                $tail = trim(substr($legacyBody, strlen($seedBody)));
                if ($tail !== '') {
                    $manual .= ($manual === '' ? '' : "\n\n").$tail;
                    $legacyBody = $seedBody;
                }
            }
            if ($legacyBody !== trim($body)) $changed = true;
            $body = $legacyBody;
            unset($byKey[$key]);
        }
        $blocks[] = af_theme_stylesheet_encode_section($meta, $body);
    }
    foreach ($byKey as $body) {
        if (trim((string)$body) !== '') $manual .= ($manual === '' ? '' : "\n\n").trim((string)$body);
    }
    if ($manual !== '') {
        $changed = true;
        $blocks[] = af_theme_stylesheet_encode_section([
            'addon_id' => '__manual_overrides__', 'addon_title' => 'Legacy manual overrides',
            'logical_id' => '__legacy_manual__', 'source_file' => 'legacy advancedstyles.css',
        ], $manual);
    }
    $source = "/* AdvancedFunctionality theme bundle (structured v1). Edit sections in AF ACP.\n"
        . " * Migrated losslessly from the pre-structured advancedstyles.css.\n */\n\n".implode("\n", $blocks);
    return ['ok' => true, 'source' => $source, 'checksum' => sha1($source), 'manual_override' => $changed, 'manual_css' => $manual];
}

/** Explicit, optimistic-locking migration; activation and normal sync never call it. */
function af_theme_stylesheet_migrate_legacy_bundle(int $themeTid, string $expectedHash): array
{
    global $db;
    $row = af_theme_stylesheet_get_bundle_row($themeTid);
    if (!$row) return ['ok' => false, 'message' => 'advancedstyles.css is missing'];
    $current = (string)$row['stylesheet'];
    if (!hash_equals(sha1($current), $expectedHash)) return ['ok' => false, 'message' => 'CSS changed after the migration page was opened'];
    $classification = af_theme_stylesheet_parse_bundle($current);
    if (!empty($classification['ok'])) return ['ok' => false, 'message' => 'Bundle already uses structured format'];
    if (($classification['status'] ?? '') !== 'legacy') return ['ok' => false, 'message' => 'Bundle is structurally corrupt; use structure recovery'];
    $plan = af_theme_stylesheet_plan_legacy_migration($current, af_theme_stylesheet_build_bundle());
    if (empty($plan['ok'])) return $plan;
    $backup = af_theme_stylesheet_create_recovery($themeTid, $row, $current);
    if (empty($backup['ok'])) return $backup;

    $sid = (int)$row['sid'];
    $updated = (string)$plan['source'];
    $db->update_query('themestylesheets', ['stylesheet' => af_theme_stylesheet_db_css($updated), 'lastmodified' => TIME_NOW], "sid='{$sid}' AND tid='".(int)$themeTid."'");
    $seed = af_theme_stylesheet_build_bundle();
    $payload = [
        'theme_tid' => $themeTid, 'stylesheet_sid' => $sid, 'addon_id' => AF_THEME_BUNDLE_ADDON_ID,
        'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID, 'stylesheet_name' => AF_THEME_BUNDLE_NAME,
        'source_file' => '', 'seed_file' => 'generated:enabled-addon-css', 'seed_checksum' => (string)$seed['checksum'],
        'last_synced_checksum' => sha1($updated), 'is_integrated' => 1,
        'delivery_mode' => (string)(af_theme_stylesheet_bundle_state($themeTid)['delivery_mode'] ?? 'theme'),
        'discovered_from' => 'unified_bundle', 'is_admin_only' => 0, 'last_synced_at' => TIME_NOW,
        'manual_override' => !empty($plan['manual_override']) ? 1 : 0, 'updated_at' => TIME_NOW,
    ];
    $state = af_theme_stylesheet_bundle_state($themeTid);
    if ($state) $db->update_query(AF_THEME_STYLESHEETS_TABLE, $payload, "id='".(int)$state['id']."'");
    else { $payload['created_at'] = TIME_NOW; $db->insert_query(AF_THEME_STYLESHEETS_TABLE, $payload); }
    af_theme_stylesheet_cache_row($themeTid, $sid, $updated);
    af_theme_stylesheets_log('legacy bundle migrated; recovery: '.basename((string)$backup['path']), AF_THEME_BUNDLE_ADDON_ID, AF_THEME_BUNDLE_LOGICAL_ID);
    return ['ok' => true, 'message' => 'Legacy bundle migrated to structured format', 'backup' => $backup['path'], 'manual_override' => !empty($plan['manual_override'])];
}

/** Optimistic, section-only update; every byte outside the selected block stays unchanged. */
function af_theme_stylesheet_save_section(int $themeTid, string $sectionId, string $openedBundleHash, string $openedSectionHash, string $newCss): array
{
    global $db;
    $row = af_theme_stylesheet_get_bundle_row($themeTid);
    if (!$row) return ['ok' => false, 'code' => 'missing', 'message' => 'advancedstyles.css is missing'];
    $current = (string)$row['stylesheet'];
    if (!hash_equals(sha1($current), $openedBundleHash)) return ['ok' => false, 'code' => 'conflict', 'message' => 'advancedstyles.css changed after this section was opened'];
    $parsed = af_theme_stylesheet_parse_bundle($current);
    if (empty($parsed['ok'])) return ['ok' => false, 'code' => 'structure', 'message' => (string)$parsed['error']];
    if (!isset($parsed['sections'][$sectionId])) return ['ok' => false, 'code' => 'missing_section', 'message' => 'section no longer exists'];
    $section = $parsed['sections'][$sectionId];
    if (!hash_equals(sha1((string)$section['body']), $openedSectionHash)) return ['ok' => false, 'code' => 'conflict', 'message' => 'section changed after it was opened'];
    $editedMeta = (array)$section['meta'];
    $editedMeta['manual_override'] = true;
    $replacement = af_theme_stylesheet_encode_section($editedMeta, $newCss);
    $updated = substr($current, 0, (int)$section['start']).$replacement.substr($current, (int)$section['end']);
    $sid = (int)$row['sid'];
    $db->update_query('themestylesheets', ['stylesheet' => af_theme_stylesheet_db_css($updated), 'lastmodified' => TIME_NOW], "sid='{$sid}' AND tid='".(int)$themeTid."'");
    $state = af_theme_stylesheet_bundle_state($themeTid);
    if ($state) $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['last_synced_checksum' => sha1($updated), 'manual_override' => 1, 'updated_at' => TIME_NOW], "id='".(int)$state['id']."'");
    $addonId = (string)($editedMeta['addon_id'] ?? '');
    $logicalId = (string)($editedMeta['logical_id'] ?? '');
    if ($addonId !== '' && $logicalId !== '') {
        $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['manual_override' => 1, 'updated_at' => TIME_NOW],
            "theme_tid='".(int)$themeTid."' AND addon_id='".$db->escape_string($addonId)."' AND logical_id='".$db->escape_string($logicalId)."'");
    }
    af_theme_stylesheet_cache_row($themeTid, $sid, $updated);
    af_theme_stylesheets_log('section saved', (string)$section['meta']['addon_id'], (string)$section['meta']['logical_id']);
    return ['ok' => true, 'code' => 'saved', 'message' => 'section saved'];
}

/** Rebuild malformed markers after writing a separate, non-delivered backup. */
function af_theme_stylesheet_repair_bundle_structure(int $themeTid, string $expectedHash): array
{
    global $db;
    $row = af_theme_stylesheet_get_bundle_row($themeTid);
    if (!$row) return ['ok' => false, 'message' => 'advancedstyles.css is missing'];
    $current = (string)$row['stylesheet'];
    if (!hash_equals(sha1($current), $expectedHash)) return ['ok' => false, 'message' => 'advancedstyles.css changed before repair'];
    $classification = af_theme_stylesheet_parse_bundle($current);
    if (!empty($classification['ok'])) return ['ok' => true, 'message' => 'structure is already valid'];
    if (($classification['status'] ?? '') === 'legacy') return ['ok' => false, 'message' => 'Legacy bundle requires the migration action'];
    // A normal whole-file ACP edit changes authenticated body bytes but not
    // section identities. Preserve it by re-signing rather than replacing it.
    $resigned = af_theme_stylesheet_resign_edited_bundle($current);
    $fresh = !empty($resigned['ok'])
        ? ['source' => (string)$resigned['source'], 'checksum' => sha1((string)$resigned['source'])]
        : af_theme_stylesheet_build_bundle();
    $validated = af_theme_stylesheet_validate_bundle($fresh);
    if (empty($validated['ok'])) {
        return ['ok' => false, 'message' => 'Fresh bundle validation failed: '.(string)($validated['error'] ?? 'unknown error')];
    }
    $backup = af_theme_stylesheet_create_recovery($themeTid, $row, $current);
    if (empty($backup['ok'])) return $backup;
    $updated = (string)$fresh['source'];
    $sid = (int)$row['sid'];
    $db->update_query('themestylesheets', ['stylesheet' => af_theme_stylesheet_db_css($updated), 'lastmodified' => TIME_NOW], "sid='{$sid}' AND tid='".(int)$themeTid."'");
    $state = af_theme_stylesheet_bundle_state($themeTid);
    $manual = !empty($resigned['ok']);
    if ($state) $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['last_synced_checksum' => sha1($updated), 'manual_override' => $manual ? 1 : 0, 'updated_at' => TIME_NOW], "id='".(int)$state['id']."'");
    $cache = af_theme_stylesheet_cache_row($themeTid, $sid, $updated);
    af_theme_stylesheets_log('bundle structure repaired; external recovery: '.basename((string)$backup['path']), AF_THEME_BUNDLE_ADDON_ID, '*');
    return ['ok' => true, 'message' => 'structure repaired; original bundle saved outside frontend CSS', 'cache' => $cache, 'preserved_manual_content' => $manual];
}

/** Rebase local url() references because the bundle is served from cache/themes. */
function af_theme_stylesheet_rebase_css_urls(string $css, string $addonId, string $sourceFile): string
{
    $sourceDir = trim(str_replace('\\', '/', (string)dirname($sourceFile)), './');
    $baseParts = array_values(array_filter(explode('/', $sourceDir), static fn(string $part): bool => $part !== ''));

    return (string)preg_replace_callback(
        '~url\(\s*([\'\"]?)([^\'\")]+)\1\s*\)~i',
        static function (array $match) use ($addonId, $baseParts): string {
            $url = trim((string)($match[2] ?? ''));
            if ($url === '' || $url[0] === '/' || $url[0] === '#'
                || preg_match('~^(?:data:|https?:|//)~i', $url)) {
                return (string)$match[0];
            }
            $suffix = '';
            if (preg_match('~^([^?#]*)([?#].*)$~', $url, $parts)) {
                $url = (string)$parts[1];
                $suffix = (string)$parts[2];
            }
            $segments = $baseParts;
            foreach (explode('/', str_replace('\\', '/', $url)) as $segment) {
                if ($segment === '' || $segment === '.') continue;
                if ($segment === '..') {
                    array_pop($segments);
                } else {
                    $segments[] = $segment;
                }
            }
            $path = '/inc/plugins/' . AF_PLUGIN_ID . '/addons/' . rawurlencode($addonId) . '/';
            $path .= implode('/', array_map('rawurlencode', $segments));
            return "url('" . $path . $suffix . "')";
        },
        $css
    );
}

function af_theme_stylesheet_bundle_state(int $themeTid): array
{
    global $db;
    $q = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        '*',
        "theme_tid='".(int)$themeTid."' AND addon_id='".$db->escape_string(AF_THEME_BUNDLE_ADDON_ID)."' AND logical_id='".$db->escape_string(AF_THEME_BUNDLE_LOGICAL_ID)."'",
        ['limit' => 1]
    );
    $state = $db->fetch_array($q) ?: [];
    if (!$state) return [];

    // Theme imports commonly invalidate stored SIDs while preserving the
    // named stylesheet. Adopt that row immediately so runtime diagnostics and
    // the next cache rebuild no longer operate on a stale registry pointer.
    $sid = (int)($state['stylesheet_sid'] ?? 0);
    $valid = [];
    if ($sid > 0) {
        $validQ = $db->simple_select('themestylesheets', 'sid', "sid='{$sid}' AND tid='".(int)$themeTid."' AND name='".$db->escape_string(AF_THEME_BUNDLE_NAME)."'", ['limit' => 1]);
        $valid = $db->fetch_array($validQ) ?: [];
    }
    if (!$valid) {
        $name = $db->escape_string(AF_THEME_BUNDLE_NAME);
        $rowQ = $db->simple_select('themestylesheets', 'sid', "tid='".(int)$themeTid."' AND name='{$name}'", ['order_by' => 'sid', 'order_dir' => 'desc', 'limit' => 1]);
        $repairSid = (int)$db->fetch_field($rowQ, 'sid');
        if ($repairSid > 0) {
            $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['stylesheet_sid' => $repairSid, 'is_integrated' => 1, 'updated_at' => TIME_NOW], "id='".(int)$state['id']."'");
            $state['stylesheet_sid'] = $repairSid;
            $state['is_integrated'] = 1;
        }
    }
    return $state;
}

function af_theme_stylesheet_cache_row(int $themeTid, int $sid, string $css, ?string $stylesheetName = null): array
{
    global $db;
    $stylesheetName = trim((string)$stylesheetName) !== '' ? (string)$stylesheetName : AF_THEME_BUNDLE_NAME;
    if (!function_exists('cache_stylesheet') || !function_exists('update_theme_stylesheet_list')) {
        $adminInc = rtrim(af_admin_absdir(), '/').'/inc/functions_themes.php';
        if (is_file($adminInc)) {
            require_once $adminInc;
        }
    }
    try {
        if (function_exists('cache_stylesheet')) {
            $cached = cache_stylesheet($themeTid, $stylesheetName, $css);
            $db->update_query('themestylesheets', ['cachefile' => $cached !== false ? $stylesheetName : ''], "sid='{$sid}'");
            if ($cached === false) return ['ok' => false, 'error' => 'cache_stylesheet returned false'];
        }
        return ['ok' => true];
    } catch (Throwable $error) {
        @error_log('[AF advancedstyles] operation=cache theme_tid='.$themeTid.' exception='.get_class($error).': '.$error->getMessage());
        return ['ok' => false, 'error' => $error->getMessage()];
    }
}

/** Import a structured legacy bundle into its manifest-owned Theme stylesheets. */
function af_theme_stylesheet_migrate_bundle_to_sources(int $themeTid): array
{
    global $db, $mybb;

    $themeTid = max(1, $themeTid);
    $legacyRow = af_theme_stylesheet_get_bundle_row($themeTid);
    if (!$legacyRow) return ['ok' => true, 'status' => 'absent', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'No legacy bundle found'];

    $bundleState = af_theme_stylesheet_bundle_state($themeTid);
    if ((string)($bundleState['discovered_from'] ?? '') === 'legacy_migrated_detached') {
        return ['ok' => true, 'status' => 'already_migrated', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Legacy bundle is already detached'];
    }

    $legacyCss = (string)($legacyRow['stylesheet'] ?? '');
    $parsed = af_theme_stylesheet_parse_bundle($legacyCss);
    if (empty($parsed['ok']) || ($parsed['status'] ?? '') !== 'structured') {
        $message = empty($parsed['ok'])
            ? 'Legacy advancedstyles.css could not be parsed: '.(string)($parsed['error'] ?? 'unknown structure error')
            : 'Legacy advancedstyles.css has no recognized structured sections';
        return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => $message];
    }
    if (empty($parsed['sections'])) {
        return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Legacy bundle has no sections to map; it remains attached'];
    }

    $entries = af_discover_theme_stylesheets(af_discover_addons());
    $entriesByIdentity = [];
    foreach ($entries as $entry) {
        $addonId = strtolower(trim((string)($entry['addon_id'] ?? '')));
        $logicalId = trim((string)($entry['logical_id'] ?? ''));
        $sourceFile = af_theme_stylesheet_canonical_source_file($addonId, (string)($entry['file'] ?? ''));
        if ($addonId === '' || $logicalId === '' || $sourceFile === '') continue;
        $identity = $addonId."\0".$logicalId."\0".$sourceFile;
        if (isset($entriesByIdentity[$identity])) {
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Multiple manifest sources match one legacy section identity'];
        }
        $entriesByIdentity[$identity] = $entry;
    }

    // Resolve every section and its current seed before writing any stylesheet.
    // Unknown, disabled, or unreadable sources keep the original bundle attached.
    $plans = [];
    foreach ((array)$parsed['sections'] as $section) {
        $meta = (array)($section['meta'] ?? []);
        $addonId = strtolower(trim((string)($meta['addon_id'] ?? '')));
        $logicalId = trim((string)($meta['logical_id'] ?? ''));
        $sourceFile = af_theme_stylesheet_canonical_source_file($addonId, (string)($meta['source_file'] ?? ''));
        $identity = $addonId."\0".$logicalId."\0".$sourceFile;
        $entry = $entriesByIdentity[$identity] ?? null;
        if (!$entry) {
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Unmapped legacy section: '.$addonId.'/'.$logicalId.' ('.$sourceFile.')'];
        }
        $enabledSetting = (string)($entry['enabled_setting'] ?? '');
        if ($enabledSetting !== '' && (!isset($mybb->settings[$enabledSetting]) || (string)$mybb->settings[$enabledSetting] !== '1')) {
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Legacy section source is disabled: '.$addonId.'/'.$logicalId];
        }
        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        if (!$seed) {
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Legacy section source is unreadable: '.$addonId.'/'.$logicalId];
        }
        $sectionBody = (string)($section['body'] ?? '');
        $storedSeedHash = strtolower((string)($meta['seed_body_sha1'] ?? ''));
        $seedBody = str_replace(["\r\n", "\r"], "\n", (string)$seed['source']);
        $seedBody = af_theme_stylesheet_rebase_css_urls($seedBody, $addonId, $sourceFile);
        $currentSeedBodyHash = sha1($seedBody);
        if (!preg_match('~^[a-f0-9]{40}$~i', $storedSeedHash)) {
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Legacy section has no stored seed checksum: '.$addonId.'/'.$logicalId];
        }
        $isCustomized = !hash_equals($storedSeedHash, sha1($sectionBody));
        $plans[] = [
            'entry' => $entry, 'seed' => $seed, 'meta' => $meta, 'body' => $sectionBody,
            'customized' => $isCustomized, 'seed_changed' => !hash_equals($storedSeedHash, $currentSeedBodyHash),
        ];
    }

    // A target stylesheet with a distinct untracked/custom body is ambiguous.
    // Preserve it and the attached bundle for an administrator to resolve.
    foreach ($plans as $plan) {
        $entry = (array)$plan['entry'];
        $addonEsc = $db->escape_string((string)$entry['addon_id']);
        $logicalEsc = $db->escape_string((string)$entry['logical_id']);
        $stateQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['limit' => 1]);
        $state = $db->fetch_array($stateQ) ?: [];
        $sid = (int)($state['stylesheet_sid'] ?? 0);
        $target = [];
        if ($sid > 0) {
            $targetQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto', "sid='{$sid}' AND tid='{$themeTid}'", ['limit' => 1]);
            $target = $db->fetch_array($targetQ) ?: [];
        }
        if (!$target) {
            $name = af_theme_stylesheet_build_name((string)$entry['addon_id'], (string)$entry['logical_id'], (string)$entry['file'], (string)($entry['stylesheet_name'] ?? ''));
            $targetQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto', "tid='{$themeTid}' AND name='".$db->escape_string($name)."'", ['order_by' => 'sid', 'order_dir' => 'asc', 'limit' => 1]);
            $target = $db->fetch_array($targetQ) ?: [];
        }
        if (!$target) continue;
        $targetCss = (string)($target['stylesheet'] ?? '');
        if (hash_equals(sha1($targetCss), sha1((string)$plan['body']))) continue;
        $installedHash = (string)($state['installed_checksum'] ?? ($state['last_synced_checksum'] ?? ''));
        $seedHash = (string)($plan['seed']['checksum'] ?? '');
        $targetIsClean = ($installedHash !== '' && hash_equals($installedHash, sha1($targetCss)))
            || ($seedHash !== '' && hash_equals($seedHash, sha1($targetCss)));
        if (!$targetIsClean) {
            $meta = (array)$plan['meta'];
            return ['ok' => false, 'status' => 'blocked', 'theme_tid' => $themeTid, 'migrated_sections' => 0, 'customized_sections' => 0, 'message' => 'Target stylesheet has a different manual edit: '.(string)($meta['addon_id'] ?? '').'/'.(string)($meta['logical_id'] ?? '')];
        }
    }

    $migrated = 0;
    $customized = 0;
    $sourceSheets = [];
    foreach ($plans as $plan) {
        $entry = (array)$plan['entry'];
        $seed = (array)$plan['seed'];
        $registered = af_register_theme_stylesheet($themeTid, (array)$entry['addon_meta'], $entry, $seed, false);
        $sid = (int)($registered['sid'] ?? 0);
        if ($sid <= 0) throw new RuntimeException('Per-source Theme stylesheet creation returned no SID');
        $name = (string)($registered['name'] ?? $entry['stylesheet_name']);
        $sheetQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto', "sid='{$sid}' AND tid='{$themeTid}'", ['limit' => 1]);
        $sheet = $db->fetch_array($sheetQ) ?: [];
        if (!$sheet) throw new RuntimeException('Per-source Theme stylesheet could not be verified for SID '.$sid);
        $sourceSheets[] = ['sid' => $sid, 'entry' => $entry];
        // Keep the old bundle as the sole delivery path until every section
        // has been transferred. A failed attempt then cannot double-deliver.
        $db->update_query('themestylesheets', ['attachedto' => ''], "sid='{$sid}' AND tid='{$themeTid}'");

        if (!empty($plan['customized'])) {
            $body = (string)$plan['body'];
            if ((string)($sheet['stylesheet'] ?? '') !== $body) {
                $db->update_query('themestylesheets', ['stylesheet' => af_theme_stylesheet_db_css($body), 'lastmodified' => TIME_NOW], "sid='{$sid}' AND tid='{$themeTid}'");
                $cache = af_theme_stylesheet_cache_row($themeTid, $sid, $body, $name);
                if (empty($cache['ok'])) throw new RuntimeException('Could not cache migrated stylesheet '.$name.': '.(string)($cache['error'] ?? 'unknown cache error'));
            }
            $manualState = !empty($plan['seed_changed']) ? 'customized_seed_changed' : 'customized';
            $entry['stylesheet_name'] = $name;
            af_mark_theme_stylesheet_managed($themeTid, $sid, $entry, $seed, true, $name, (string)$seed['checksum'], sha1($body), $manualState);
            $customized++;
        }
        $migrated++;
    }

    // Keep the complete old bundle as a detached backup. It is never deleted.
    $bundleSid = (int)($legacyRow['sid'] ?? 0);
    if ($bundleSid <= 0) throw new RuntimeException('Legacy bundle SID could not be verified');
    $latestBundle = af_theme_stylesheet_get_bundle_row($themeTid);
    if (!$latestBundle || !hash_equals(sha1($legacyCss), sha1((string)($latestBundle['stylesheet'] ?? '')))) {
        throw new RuntimeException('Legacy bundle changed during migration; it remains the recovery source');
    }
    // Stop global delivery before enabling contextual per-source sheets.
    $db->update_query('themestylesheets', ['attachedto' => '', 'lastmodified' => TIME_NOW], "sid='{$bundleSid}' AND tid='{$themeTid}'");
    foreach ($sourceSheets as $sourceSheet) {
        $entry = (array)$sourceSheet['entry'];
        $addonEsc = $db->escape_string((string)$entry['addon_id']);
        $logicalEsc = $db->escape_string((string)$entry['logical_id']);
        $stateQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, 'delivery_mode', "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['limit' => 1]);
        $state = $db->fetch_array($stateQ) ?: [];
        $mode = strtolower((string)($state['delivery_mode'] ?? ($entry['delivery_hint'] ?? 'auto')));
        $attach = ($mode === 'file' || !empty($entry['disable_theme_integration']))
            ? '' : af_build_theme_stylesheet_attach_string((array)$entry['attach']);
        $sid = (int)$sourceSheet['sid'];
        $db->update_query('themestylesheets', ['attachedto' => $attach], "sid='{$sid}' AND tid='{$themeTid}'");
    }
    if ($bundleState) {
        $db->update_query(AF_THEME_STYLESHEETS_TABLE, [
            'stylesheet_sid' => $bundleSid, 'is_integrated' => 0,
            'discovered_from' => 'legacy_migrated_detached', 'sync_state' => 'migrated',
            'current_checksum' => sha1($legacyCss), 'updated_at' => TIME_NOW,
        ], "id='".(int)$bundleState['id']."'");
    } else {
        $db->insert_query(AF_THEME_STYLESHEETS_TABLE, [
            'theme_tid' => $themeTid, 'stylesheet_sid' => $bundleSid,
            'addon_id' => AF_THEME_BUNDLE_ADDON_ID, 'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID,
            'stylesheet_name' => AF_THEME_BUNDLE_NAME, 'source_file' => '', 'seed_file' => '',
            'seed_checksum' => '', 'installed_checksum' => '', 'current_checksum' => sha1($legacyCss),
            'sync_state' => 'migrated', 'last_synced_checksum' => '', 'is_integrated' => 0,
            'delivery_mode' => 'file', 'discovered_from' => 'legacy_migrated_detached',
            'is_admin_only' => 0, 'last_synced_at' => TIME_NOW, 'manual_override' => 0,
            'created_at' => TIME_NOW, 'updated_at' => TIME_NOW,
        ]);
    }
    if (function_exists('update_theme_stylesheet_list')) update_theme_stylesheet_list($themeTid);

    return ['ok' => true, 'status' => 'migrated', 'theme_tid' => $themeTid, 'migrated_sections' => $migrated, 'customized_sections' => $customized, 'message' => 'Legacy bundle detached after all sections were transferred'];
}

/** Merge fresh seeds into an existing structured bundle without touching unrelated bodies. */
function af_theme_stylesheet_incremental_bundle(string $current, array $fresh): array
{
    $old = af_theme_stylesheet_parse_bundle($current);
    $new = af_theme_stylesheet_parse_bundle((string)($fresh['source'] ?? ''));
    if (empty($old['ok']) || empty($new['ok'])) {
        return ['ok' => false, 'error' => empty($old['ok']) ? (string)($old['error'] ?? 'existing bundle invalid') : (string)($new['error'] ?? 'seed bundle invalid')];
    }

    // Historical bundles can contain two identities for one physical file:
    // an auto-discovered logical id and a later explicit manifest logical id.
    // Build a source-key index so a fresh manifest section can consume its
    // predecessor instead of preserving it forever as an inactive duplicate.
    $oldBySource = [];
    foreach ($old['sections'] as $oldId => $oldSection) {
        $meta = (array)($oldSection['meta'] ?? []);
        $addon = strtolower(trim((string)($meta['addon_id'] ?? '')));
        $file = $addon !== ''
            ? af_theme_stylesheet_canonical_source_file($addon, (string)($meta['source_file'] ?? ''))
            : '';
        if ($addon !== '' && $file !== '') {
            $oldBySource[$addon.'|'.$file][] = (string)$oldId;
        }
    }

    $blocks = [];
    $manual = false;
    $added = 0;
    $updated = 0;
    $consumedOldIds = [];

    foreach ($new['sections'] as $id => $seedSection) {
        $seedMeta = (array)$seedSection['meta'];
        $seedBody = (string)$seedSection['body'];
        $seedAddon = strtolower(trim((string)($seedMeta['addon_id'] ?? '')));
        $seedFile = $seedAddon !== ''
            ? af_theme_stylesheet_canonical_source_file($seedAddon, (string)($seedMeta['source_file'] ?? ''))
            : '';
        $sourceKey = ($seedAddon !== '' && $seedFile !== '') ? $seedAddon.'|'.$seedFile : '';
        $sourceCandidates = $sourceKey !== '' ? (array)($oldBySource[$sourceKey] ?? []) : [];

        // Exact identity remains preferred, but source aliases are also
        // consumed. If an alias carries the only manual edit, migrate that
        // body to the new identity rather than dropping the customization.
        $candidateIds = [];
        if (isset($old['sections'][$id])) {
            $candidateIds[] = (string)$id;
        }
        foreach ($sourceCandidates as $candidateId) {
            if (!in_array($candidateId, $candidateIds, true)) {
                $candidateIds[] = $candidateId;
            }
        }

        $selectedId = '';
        $editedCandidates = [];
        foreach ($candidateIds as $candidateId) {
            $candidate = $old['sections'][$candidateId] ?? null;
            if (!is_array($candidate)) {
                continue;
            }
            $candidateMeta = (array)($candidate['meta'] ?? []);
            $candidateBody = (string)($candidate['body'] ?? '');
            $candidateSeedBody = (string)($candidateMeta['seed_body_sha1'] ?? '');
            $candidateEdited = !empty($candidateMeta['manual_override'])
                || ($candidateSeedBody !== '' && !hash_equals($candidateSeedBody, sha1($candidateBody)));
            if ($candidateEdited) {
                $editedCandidates[$candidateId] = $candidateBody;
            }
        }

        if (count($editedCandidates) > 1) {
            $distinctBodies = array_values(array_unique(array_values($editedCandidates)));
            if (count($distinctBodies) > 1) {
                return [
                    'ok' => false,
                    'error' => 'conflicting manual stylesheet aliases for '.$seedAddon.':'.$seedFile,
                ];
            }
        }

        if ($editedCandidates) {
            $selectedId = (string)array_key_first($editedCandidates);
        } elseif (isset($old['sections'][$id])) {
            $selectedId = (string)$id;
        } elseif ($candidateIds) {
            $selectedId = (string)$candidateIds[0];
        }

        if ($selectedId === '') {
            $blocks[] = af_theme_stylesheet_encode_section($seedMeta, $seedBody);
            $added++;
            continue;
        }

        foreach ($candidateIds as $candidateId) {
            $consumedOldIds[$candidateId] = true;
        }

        $existing = $old['sections'][$selectedId];
        $oldMeta = (array)$existing['meta'];
        $oldBody = (string)$existing['body'];
        $previousSeedBody = (string)($oldMeta['seed_body_sha1'] ?? '');
        $wasEdited = !empty($oldMeta['manual_override'])
            || ($previousSeedBody !== '' && !hash_equals($previousSeedBody, sha1($oldBody)));

        if (!$wasEdited && $previousSeedBody !== '' && !hash_equals($previousSeedBody, (string)($seedMeta['seed_body_sha1'] ?? ''))) {
            // Upstream changed and the selected predecessor still equals its old base.
            $oldBody = $seedBody;
            $updated++;
        } elseif ($wasEdited) {
            $manual = true;
            $seedMeta['manual_override'] = true;
            if (($oldMeta['seed_checksum'] ?? '') !== ($seedMeta['seed_checksum'] ?? '')) {
                $seedMeta['seed_changed'] = true;
            }
        }

        // Always emit the fresh identity/display metadata. A predecessor body
        // survives only when it is the authoritative manual customization.
        $blocks[] = af_theme_stylesheet_encode_section($seedMeta, $oldBody);
    }

    // Preserve genuinely non-seed recovery/manual/disabled sections. Source
    // aliases consumed above are intentionally omitted, collapsing duplicate
    // buttons and duplicate CSS bodies without requiring Force Resync.
    foreach ($old['sections'] as $id => $section) {
        if (isset($new['sections'][$id]) || isset($consumedOldIds[(string)$id])) continue;
        $meta = (array)$section['meta'];
        $meta['inactive'] = true;
        $blocks[] = af_theme_stylesheet_encode_section($meta, (string)$section['body']);
        if (!empty($meta['manual_override'])) $manual = true;
    }

    $source = "/* AdvancedFunctionality theme bundle (structured v1). Edit sections in AF ACP.\n"
        . " * Incremental synchronization preserves section bodies and reconciles historical source aliases.\n */\n\n".implode("\n", $blocks);
    $parsed = af_theme_stylesheet_parse_bundle($source);
    if (empty($parsed['ok'])) return ['ok' => false, 'error' => (string)($parsed['error'] ?? 'incremental validation failed')];
    return ['ok' => true, 'source' => $source, 'checksum' => sha1($source), 'sections' => $parsed['sections'], 'manual_override' => $manual, 'added' => $added, 'updated' => $updated];
}

/** Create/update advancedstyles.css without touching any legacy af_a_*.css body. */
function af_theme_stylesheet_sync_bundle(int $themeTid, bool $force = false): array
{
    global $db;

    $bundle = af_theme_stylesheet_build_bundle();
    $validation = function_exists('af_theme_stylesheet_validate_bundle') ? af_theme_stylesheet_validate_bundle($bundle) : ['ok' => true];
    if (empty($validation['ok'])) {
        return ['updated' => false, 'manual_override' => false, 'sid' => 0, 'error' => 'generated bundle invalid: '.(string)($validation['error'] ?? '')];
    }
    $sourceCount = count((array)($bundle['sources'] ?? []));
    $sectionCount = count((array)($validation['sections'] ?? []));
    $baseDiagnostic = [
        'theme_tid' => $themeTid,
        'discovered_source_count' => (int)($bundle['discovered_count'] ?? $sourceCount),
        'enabled_source_count' => $sourceCount,
        'built_section_count' => $sectionCount,
        'bundle_creation_attempted' => false,
        'inserted_sid' => 0,
        'insert_verified' => false,
        'registry_sid' => 0,
        'registry_verified' => false,
        'db_created' => false,
        'cache_created' => false,
        'cache_result' => 'not attempted',
        'source_diagnostics' => (array)($bundle['source_diagnostics'] ?? []),
    ];
    if ($sourceCount !== $sectionCount) {
        return [
            'updated' => false, 'manual_override' => false, 'sid' => 0,
            'source_count' => $sourceCount, 'section_count' => $sectionCount,
            'error' => "generated bundle source/section mismatch: {$sourceCount}/{$sectionCount}",
            'diagnostic' => $baseDiagnostic,
        ];
    }
    $state = af_theme_stylesheet_bundle_state($themeTid);
    $sid = (int)($state['stylesheet_sid'] ?? 0);
    $nameEsc = $db->escape_string(AF_THEME_BUNDLE_NAME);
    $row = [];
    if ($sid > 0) {
        $q = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto', "sid='{$sid}' AND tid='{$themeTid}'", ['limit' => 1]);
        $row = $db->fetch_array($q) ?: [];
    }
    if (!$row) {
        $q = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto', "tid='{$themeTid}' AND name='{$nameEsc}'", ['limit' => 1]);
        $row = $db->fetch_array($q) ?: [];
        $sid = (int)($row['sid'] ?? 0);
    }

    // One-time safe migration: carry verified edits from legacy AF sheets into
    // the end of a newly created bundle. The old records themselves are kept.
    $migratedLegacyOverride = false;
    if (!$row && !$state && !$force) {
        $legacyBlocks = [];
        $legacyQ = $db->simple_select(
            AF_THEME_STYLESHEETS_TABLE,
            'stylesheet_sid,stylesheet_name,last_synced_checksum,manual_override',
            "theme_tid='{$themeTid}' AND addon_id!='".$db->escape_string(AF_THEME_BUNDLE_ADDON_ID)."' AND stylesheet_sid > 0"
        );
        while ($legacy = $db->fetch_array($legacyQ)) {
            $legacySid = (int)($legacy['stylesheet_sid'] ?? 0);
            $cssQ = $db->simple_select('themestylesheets', 'stylesheet,name', "sid='{$legacySid}' AND tid='{$themeTid}'", ['limit' => 1]);
            $cssRow = $db->fetch_array($cssQ) ?: [];
            $legacyCss = (string)($cssRow['stylesheet'] ?? '');
            $lastHash = (string)($legacy['last_synced_checksum'] ?? '');
            $isEdited = (int)($legacy['manual_override'] ?? 0) === 1
                || ($legacyCss !== '' && $lastHash !== '' && sha1($legacyCss) !== $lastHash);
            if (!$isEdited || $legacyCss === '') {
                continue;
            }
            $legacyName = str_replace('*/', '* /', (string)($cssRow['name'] ?? $legacy['stylesheet_name'] ?? 'legacy.css'));
            $legacyBlocks[] = af_theme_stylesheet_encode_section([
                'addon_id' => '__af_legacy__',
                'addon_title' => 'Preserved legacy ACP override',
                'logical_id' => 'legacy_'.(int)$legacySid,
                'source_file' => $legacyName,
            ], rtrim($legacyCss));
        }
        if ($legacyBlocks) {
            $bundle['source'] .= "\n" . implode("\n", $legacyBlocks);
            $bundle['checksum'] = sha1((string)$bundle['source']);
            $migratedLegacyOverride = true;
            $validation = function_exists('af_theme_stylesheet_validate_bundle') ? af_theme_stylesheet_validate_bundle($bundle) : ['ok' => true];
            if (empty($validation['ok'])) return ['updated' => false, 'manual_override' => true, 'sid' => 0, 'error' => 'legacy merge validation failed: '.(string)$validation['error']];
        }
    }

    // An existing advancedstyles.css without a registry row is user data, not
    // proof that AF generated the current seed. Adopt its SID and exact hash;
    // ordinary activation must not convert it or embed it in a generated
    // recovery section. Structural repair remains an explicit ACP operation.
    $adoptingExistingBundle = (bool)($row && !$state && !$force);

    // Normal sync is incremental. An owned structured bundle is merged even
    // when its whole-file hash is marked manual; only Force Resync may discard
    // section bodies. A pre-registry/legacy file is adopted unchanged.
    if ($row && $state && !$force && function_exists('af_theme_stylesheet_incremental_bundle')) {
        $incremental = af_theme_stylesheet_incremental_bundle((string)($row['stylesheet'] ?? ''), $bundle);
        if (!empty($incremental['ok'])) {
            $bundle = array_merge($bundle, $incremental);
        } elseif (($incremental['error'] ?? '') !== 'no structured sections') {
            return ['updated' => false, 'manual_override' => true, 'sid' => $sid, 'error' => 'incremental merge refused: '.(string)$incremental['error']];
        }
    }

    $mode = strtolower((string)($state['delivery_mode'] ?? 'theme'));
    if (!in_array($mode, ['file', 'theme'], true)) {
        $mode = 'theme';
    }
    $attachedTo = $mode === 'theme' ? 'global' : '';
    $write = false;
    $manual = $migratedLegacyOverride;
    if (!$row) {
        $baseDiagnostic['bundle_creation_attempted'] = true;
        // MyBB's array helper adds SQL quotes but does not escape their body.
        // Escape exactly once here, at the DB boundary.
        $insertResult = af_theme_stylesheet_sql_stage('insert_themestylesheets', $themeTid, static fn() => $db->insert_query('themestylesheets', [
            'name' => AF_THEME_BUNDLE_NAME, 'tid' => $themeTid, 'attachedto' => $attachedTo,
            'stylesheet' => af_theme_stylesheet_db_css((string)$bundle['source']), 'cachefile' => '', 'lastmodified' => TIME_NOW,
        ]));
        $sid = (int)$insertResult;
        // Some compatible DB adapters report success and expose the generated
        // auto-increment value separately instead of returning it directly.
        if ($sid <= 0 && method_exists($db, 'insert_id')) {
            $sid = (int)$db->insert_id();
        }
        if ($sid <= 0) {
            return [
                'updated' => false, 'manual_override' => false, 'sid' => 0,
                'source_count' => $sourceCount, 'section_count' => $sectionCount,
                'error' => 'MyBB did not return a SID for the new advancedstyles.css row', 'diagnostic' => $baseDiagnostic,
            ];
        }
        $baseDiagnostic['inserted_sid'] = $sid;
        $verifyQ = $db->simple_select('themestylesheets', 'sid,tid,name', "sid='{$sid}'", ['limit' => 1]);
        $verifiedInsert = $db->fetch_array($verifyQ) ?: [];
        if ((int)($verifiedInsert['sid'] ?? 0) !== $sid
            || (int)($verifiedInsert['tid'] ?? 0) !== $themeTid
            || (string)($verifiedInsert['name'] ?? '') !== AF_THEME_BUNDLE_NAME) {
            return [
                'updated' => false, 'manual_override' => false, 'sid' => $sid,
                'source_count' => $sourceCount, 'section_count' => $sectionCount,
                'error' => "advancedstyles.css INSERT was not confirmed by SELECT for SID {$sid}",
                'diagnostic' => $baseDiagnostic,
            ];
        }
        $baseDiagnostic['insert_verified'] = true;
        $baseDiagnostic['db_created'] = true;
        $row = ['sid' => $sid, 'tid' => $themeTid, 'name' => AF_THEME_BUNDLE_NAME, 'stylesheet' => (string)$bundle['source']];
        $write = true;
    } else {
        $baseDiagnostic['inserted_sid'] = $sid;
        $baseDiagnostic['insert_verified'] = true;
        $baseDiagnostic['db_created'] = true;
        $current = (string)($row['stylesheet'] ?? '');
        $currentHash = sha1($current);
        $lastHash = (string)($state['last_synced_checksum'] ?? '');
        // With no registry checksum AF cannot establish ownership of an
        // existing file.  Treat it as manual until it has been migrated.
        $manual = $adoptingExistingBundle
            || $migratedLegacyOverride
            || (int)($state['manual_override'] ?? 0) === 1
            || ($lastHash !== '' && $currentHash !== $lastHash);
        $structuredOwned = $state && function_exists('af_theme_stylesheet_parse_bundle')
            && !empty(af_theme_stylesheet_parse_bundle($current)['ok']);
        $write = $force || ($structuredOwned && $currentHash !== (string)$bundle['checksum'])
            || (!$manual && $currentHash !== (string)$bundle['checksum']);
        $update = ['name' => AF_THEME_BUNDLE_NAME, 'attachedto' => $attachedTo, 'lastmodified' => TIME_NOW];
        if ($write && $force && $current !== (string)$bundle['source']) {
            $backup = af_theme_stylesheet_create_recovery($themeTid, $row, $current);
            if (empty($backup['ok'])) {
                return ['updated' => false, 'manual_override' => true, 'sid' => $sid, 'error' => (string)$backup['message']];
            }
        }
        if ($write) {
            $update['stylesheet'] = af_theme_stylesheet_db_css((string)$bundle['source']);
            $manual = $force ? false : ($migratedLegacyOverride || !empty($bundle['manual_override']));
        }
        $db->update_query('themestylesheets', $update, "sid='{$sid}'");
    }

    $cacheCss = $write ? (string)$bundle['source'] : (string)($row['stylesheet'] ?? '');
    $cache = af_theme_stylesheet_cache_row($themeTid, $sid, $cacheCss);
    if (!is_array($cache)) $cache = ['ok' => true]; // compatibility with older integrations
    $baseDiagnostic['cache_created'] = !empty($cache['ok']);
    $baseDiagnostic['cache_result'] = !empty($cache['ok']) ? 'ok' : (string)($cache['error'] ?? 'unknown cache error');

    // Project first-class section state back to each source registry row.
    $finalParsed = function_exists('af_theme_stylesheet_parse_bundle')
        ? af_theme_stylesheet_parse_bundle($cacheCss) : ['ok' => false];
    if (!empty($finalParsed['ok'])) {
        foreach ($finalParsed['sections'] as $section) {
            $sectionMeta = (array)($section['meta'] ?? []);
            $sectionAddon = (string)($sectionMeta['addon_id'] ?? '');
            $sectionLogical = (string)($sectionMeta['logical_id'] ?? '');
            if ($sectionAddon === '' || $sectionAddon === AF_THEME_BUNDLE_ADDON_ID || $sectionLogical === '') continue;
            $sectionManual = !empty($sectionMeta['manual_override']);
            $sourcePayload = [
                'manual_override' => $sectionManual ? 1 : 0,
                'last_synced_at' => TIME_NOW,
                'updated_at' => TIME_NOW,
            ];
            if (!$sectionManual && !empty($sectionMeta['seed_checksum'])) {
                $sourcePayload['last_synced_checksum'] = (string)$sectionMeta['seed_checksum'];
            }
            $db->update_query(AF_THEME_STYLESHEETS_TABLE, $sourcePayload,
                "theme_tid='".(int)$themeTid."' AND addon_id='".$db->escape_string($sectionAddon)."' AND logical_id='".$db->escape_string($sectionLogical)."'");
        }
    }

    $payload = [
        'theme_tid' => $themeTid, 'stylesheet_sid' => $sid,
        'addon_id' => AF_THEME_BUNDLE_ADDON_ID, 'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID,
        'stylesheet_name' => AF_THEME_BUNDLE_NAME, 'source_file' => '', 'seed_file' => 'generated:enabled-addon-css',
        'seed_checksum' => (string)$bundle['checksum'],
        'last_synced_checksum' => $adoptingExistingBundle
            ? sha1((string)($row['stylesheet'] ?? ''))
            : ($write || !$state ? (string)$bundle['checksum'] : (string)($state['last_synced_checksum'] ?? '')),
        'is_integrated' => 1, 'delivery_mode' => $mode, 'discovered_from' => 'unified_bundle',
        'is_admin_only' => 0, 'last_synced_at' => TIME_NOW, 'manual_override' => $manual ? 1 : 0,
        'updated_at' => TIME_NOW,
    ];
    if ($state) {
        $db->update_query(AF_THEME_STYLESHEETS_TABLE, $payload, "id='".(int)$state['id']."'");
    } else {
        $payload['created_at'] = TIME_NOW;
        $db->insert_query(AF_THEME_STYLESHEETS_TABLE, $payload);
    }

    $registryQ = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        'stylesheet_sid',
        "theme_tid='{$themeTid}' AND addon_id='".$db->escape_string(AF_THEME_BUNDLE_ADDON_ID)."' AND logical_id='".$db->escape_string(AF_THEME_BUNDLE_LOGICAL_ID)."'",
        ['limit' => 1]
    );
    $registryVerification = $db->fetch_array($registryQ) ?: [];
    $registrySid = (int)($registryVerification['stylesheet_sid'] ?? 0);
    $baseDiagnostic['registry_sid'] = $registrySid;
    $baseDiagnostic['registry_verified'] = $registrySid === $sid;
    if ($registrySid !== $sid) {
        return [
            'updated' => $write, 'manual_override' => $manual, 'sid' => $sid,
            'source_count' => $sourceCount, 'section_count' => $sectionCount, 'cache' => $cache,
            'error' => "bundle registry SID {$registrySid} does not match stylesheet SID {$sid}",
            'diagnostic' => $baseDiagnostic,
        ];
    }

    // Migration is intentionally non-destructive: legacy rows and CSS bodies
    // remain available for rollback, but are detached to avoid double delivery.
    $legacyQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, 'stylesheet_sid', "theme_tid='{$themeTid}' AND addon_id!='".$db->escape_string(AF_THEME_BUNDLE_ADDON_ID)."' AND stylesheet_sid > 0");
    while ($legacy = $db->fetch_array($legacyQ)) {
        $legacySid = (int)($legacy['stylesheet_sid'] ?? 0);
        if ($legacySid > 0 && $legacySid !== $sid) {
            $db->update_query('themestylesheets', ['attachedto' => ''], "sid='{$legacySid}' AND tid='{$themeTid}'");
        }
    }
    if (function_exists('update_theme_stylesheet_list')) {
        update_theme_stylesheet_list($themeTid);
    }

    return [
        'updated' => $write, 'manual_override' => $manual, 'sid' => $sid,
        'source_count' => $sourceCount, 'section_count' => $sectionCount,
        'cache' => $cache, 'error' => empty($cache['ok']) ? (string)$cache['error'] : '',
        'diagnostic' => $baseDiagnostic,
    ];
}

function af_mark_theme_stylesheet_managed(int $themeTid, int $sid, array $entry, array $seed, bool $manualOverride, ?string $resolvedName = null, string $installedChecksum = '', string $currentChecksum = '', string $syncState = 'clean'): void
{
    global $db;

    af_theme_stylesheets_install_schema();

    $themeTid = max(0, $themeTid);
    $sid = max(0, $sid);
    $addonId = $db->escape_string((string)$entry['addon_id']);
    $logicalId = $db->escape_string((string)$entry['logical_id']);
    $now = TIME_NOW;
    $existingQ = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        '*',
        "theme_tid='{$themeTid}' AND addon_id='{$addonId}' AND logical_id='{$logicalId}'",
        ['limit' => 1]
    );
    $existing = $db->fetch_array($existingQ) ?: [];

    $payload = [
        'theme_tid'            => $themeTid,
        'stylesheet_sid'       => $sid,
        'addon_id'             => (string)$entry['addon_id'],
        'logical_id'           => (string)$entry['logical_id'],
        'stylesheet_name'      => (string)($resolvedName !== null && $resolvedName !== '' ? $resolvedName : $entry['stylesheet_name']),
        'source_file'          => ltrim(str_replace('\\', '/', (string)($entry['file'] ?? '')), '/'),
        'seed_file'            => str_replace('\\', '/', str_replace(AF_BASE, '', (string)$seed['path'])),
        'seed_checksum'        => (string)$seed['checksum'],
        'installed_checksum'   => $installedChecksum,
        'current_checksum'     => $currentChecksum,
        'sync_state'           => $syncState,
        // Keep the previous column populated for legacy bundle diagnostics.
        'last_synced_checksum' => $installedChecksum,
        'is_integrated'        => $sid > 0 ? 1 : (int)($existing['is_integrated'] ?? 0),
        'delivery_mode'        => (string)($existing['delivery_mode'] ?? ($entry['delivery_hint'] ?? 'auto')),
        'discovered_from'      => (string)($entry['discovered_from'] ?? ''),
        'is_admin_only'        => !empty($entry['is_admin_only']) ? 1 : 0,
        'last_synced_at'       => $now,
        'manual_override'      => $manualOverride ? 1 : 0,
        'updated_at'           => $now,
    ];
    $id = (int)($existing['id'] ?? 0);

    if ($id > 0) {
        $db->update_query(AF_THEME_STYLESHEETS_TABLE, $payload, "id='{$id}'");
        return;
    }

    $payload['created_at'] = $now;
    $db->insert_query(AF_THEME_STYLESHEETS_TABLE, $payload);
}

function af_register_theme_stylesheet(int $themeTid, array $meta, array $entry, array $seed, bool $force = false): array
{
    global $db;

    $themeTid = max(1, $themeTid);
    $entry['stylesheet_name'] = af_theme_stylesheet_build_name(
        (string)$entry['addon_id'],
        (string)$entry['logical_id'],
        (string)($entry['file'] ?? ''),
        (string)$entry['stylesheet_name']
    );

    $nameEsc    = $db->escape_string((string)$entry['stylesheet_name']);
    $addonEsc   = $db->escape_string((string)$entry['addon_id']);
    $logicalEsc = $db->escape_string((string)$entry['logical_id']);

    $seedCssRaw  = (string)($seed['source'] ?? '');
    $seedCssEsc  = $db->escape_string($seedCssRaw);

    $stateQ = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        '*',
        "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'",
        ['limit' => 1]
    );
    $state = $db->fetch_array($stateQ) ?: [];
    $mode = strtolower((string)($state['delivery_mode'] ?? ($entry['delivery_hint'] ?? 'auto')));
    $attachRaw = ($mode === 'file' || !empty($entry['disable_theme_integration']))
        ? '' : af_build_theme_stylesheet_attach_string((array)$entry['attach']);
    $attachEsc = $db->escape_string($attachRaw);

    $expectedName = (string)$entry['stylesheet_name'];
    $legacyName   = af_theme_stylesheet_expected_legacy_name((string)$entry['addon_id'], (string)($entry['file'] ?? ''));
    $sid          = (int)($state['stylesheet_sid'] ?? 0);
    $row          = null;

    if ($sid > 0) {
        $rowQ = $db->simple_select(
            'themestylesheets',
            'sid,name,stylesheet,attachedto',
            "sid='{$sid}' AND tid='{$themeTid}'",
            ['limit' => 1]
        );
        $row = $db->fetch_array($rowQ) ?: null;
    }

    if (!$row) {
        foreach (array_values(array_unique([$expectedName, (string)($state['stylesheet_name'] ?? ''), $legacyName])) as $candidateName) {
            if ($candidateName === '') {
                continue;
            }
            $candidateEsc = $db->escape_string($candidateName);
            $rowQ = $db->simple_select(
                'themestylesheets',
                'sid,name,stylesheet,attachedto',
                "tid='{$themeTid}' AND name='{$candidateEsc}'",
                ['order_by' => 'sid', 'order_dir' => 'asc', 'limit' => 1]
            );
            $row = $db->fetch_array($rowQ) ?: null;
            if ($row) {
                $sid = (int)($row['sid'] ?? 0);
                break;
            }
        }
    }

    $seedChecksum = (string)$seed['checksum'];
    $installedChecksum = (string)($state['installed_checksum'] ?? '');
    if ($installedChecksum === '') {
        // Earlier per-source releases recorded the last installed seed in
        // last_synced_checksum. Use it as the ownership baseline on upgrade.
        $installedChecksum = (string)($state['last_synced_checksum'] ?? '');
    }
    $manualOverride = false;
    $mustWriteSeed = false;
    $cssForCacheWrite = $seedCssRaw;
    $currentChecksum = '';
    $syncState = 'clean';

    if (!$row) {
        $sid = (int)$db->insert_query('themestylesheets', [
            'name'         => $nameEsc,
            'tid'          => $themeTid,
            'attachedto'   => $attachEsc,
            'stylesheet'   => $seedCssEsc,
            'cachefile'    => '',
            'lastmodified' => TIME_NOW,
        ]);

        $mustWriteSeed  = true;
        $manualOverride = false;
        $installedChecksum = $seedChecksum;
        $currentChecksum = $seedChecksum;
        $row = [
            'sid'        => $sid,
            'name'       => (string)$entry['stylesheet_name'],
            'stylesheet' => $seedCssRaw,
        ];
    } else {
        $currentCss          = (string)($row['stylesheet'] ?? '');
        $currentChecksum     = sha1($currentCss);

        if ($force) {
            if ($currentChecksum !== $seedChecksum) {
                $backup = af_theme_stylesheet_create_recovery($themeTid, $row, $currentCss);
                if (empty($backup['ok'])) {
                    throw new RuntimeException('Force resync stopped: '.(string)($backup['message'] ?? 'could not create recovery snapshot'));
                }
            }
            $mustWriteSeed = true;
            $installedChecksum = $seedChecksum;
        } elseif ($currentChecksum === $seedChecksum) {
            // An administrator may intentionally restore the stylesheet to
            // the current file seed. Content evidence clears the override.
            $installedChecksum = $seedChecksum;
        } elseif ($installedChecksum !== '' && $currentChecksum === $installedChecksum) {
            // The Theme CSS is still exactly AF's installed version. Only this
            // case authorizes a regular sync to install a changed seed.
            if ($seedChecksum !== $installedChecksum) {
                $mustWriteSeed = true;
                $installedChecksum = $seedChecksum;
            }
        } else {
            $manualOverride = true;
        }

        if ($manualOverride) {
            $syncState = $installedChecksum === ''
                ? 'customized_untracked'
                : ($seedChecksum !== $installedChecksum ? 'customized_seed_changed' : 'customized');
        } elseif ($currentChecksum === $seedChecksum || $mustWriteSeed) {
            $syncState = 'clean';
        } elseif ($installedChecksum === '') {
            $syncState = 'customized_untracked';
        }

        $resolvedName = trim((string)($row['name'] ?? ''));
        if ($resolvedName === '' || strlen($resolvedName) > 30 || $resolvedName !== $expectedName) {
            $resolvedName = $expectedName;
        }

        $update = [
            'name'         => $db->escape_string($resolvedName),
            'attachedto'   => $attachEsc,
            'lastmodified' => TIME_NOW,
        ];

        if ($mustWriteSeed) {
            $update['stylesheet'] = $seedCssEsc;
            $cssForCacheWrite = $seedCssRaw;
        } else {
            $cssForCacheWrite = $currentCss;
        }

        $db->update_query('themestylesheets', $update, "sid='{$sid}'");
        $row['name'] = $resolvedName;
        if ($mustWriteSeed) {
            $row['stylesheet'] = $seedCssRaw;
        }
    }

    $currentChecksum = $mustWriteSeed ? $seedChecksum : sha1((string)($row['stylesheet'] ?? ''));
    if (!$manualOverride && $currentChecksum === $seedChecksum) {
        $installedChecksum = $seedChecksum;
        $syncState = 'clean';
    }

    if (!function_exists('cache_stylesheet') || !function_exists('update_theme_stylesheet_list')) {
        $adminInc = rtrim(af_admin_absdir(), '/').'/inc/functions_themes.php';
        if (is_file($adminInc)) {
            require_once $adminInc;
        }
    }

    if (function_exists('cache_stylesheet')) {
        $cached = cache_stylesheet($themeTid, (string)$row['name'], $cssForCacheWrite);
        $db->update_query(
            'themestylesheets',
            ['cachefile' => $cached !== false ? (string)$row['name'] : ''],
            "sid='{$sid}'"
        );
    }

    if (function_exists('update_theme_stylesheet_list')) {
        update_theme_stylesheet_list($themeTid);
    }

    af_mark_theme_stylesheet_managed(
        $themeTid,
        $sid,
        $entry,
        $seed,
        $manualOverride,
        (string)($row['name'] ?? $entry['stylesheet_name']),
        $installedChecksum,
        $currentChecksum,
        $syncState
    );

    return [
        'sid'               => $sid,
        'updated_from_seed' => $mustWriteSeed,
        'manual_override'   => $manualOverride,
        'installed_checksum' => $installedChecksum,
        'current_checksum' => $currentChecksum,
        'sync_state' => $syncState,
        'name'              => (string)($row['name'] ?? $entry['stylesheet_name']),
    ];
}

function af_reconcile_theme_stylesheet_registry_state(int $themeTid, array $entry, ?array $seed = null): void
{
    global $db;

    $themeTid = max(1, $themeTid);
    $addonEsc = $db->escape_string((string)$entry['addon_id']);
    $logicalEsc = $db->escape_string((string)$entry['logical_id']);
    $stateQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['limit' => 1]);
    $state = $db->fetch_array($stateQ) ?: [];
    if (!$state) {
        return;
    }

    $expectedName = af_theme_stylesheet_build_name((string)$entry['addon_id'], (string)$entry['logical_id'], (string)($entry['file'] ?? ''), (string)($state['stylesheet_name'] ?? $entry['stylesheet_name']));
    $sid = (int)($state['stylesheet_sid'] ?? 0);
    // Do not resolve a missing SID by stylesheet name: source rows are bundle
    // metadata now. A still-valid historical SID is retained only until bundle
    // sync has had a chance to preserve edited legacy CSS, then it is cleared.

    $payload = [
        'stylesheet_name' => $expectedName,
        'updated_at' => TIME_NOW,
    ];
    if ($seed) {
        // seed_checksum is current upstream; last_synced_checksum remains the
        // last seed actually applied to the section (the three-way base).
        $payload['seed_checksum'] = (string)($seed['checksum'] ?? '');
        $payload['seed_file'] = str_replace('\\', '/', str_replace(AF_BASE, '', (string)($seed['path'] ?? '')));
    }
    $payload['stylesheet_sid'] = $sid;
    $payload['is_integrated'] = $seed ? 1 : 0;
    // Never clear manual_override here: activation/reconciliation is metadata
    // discovery, not authorization to replace an edited section.
    $db->update_query(AF_THEME_STYLESHEETS_TABLE, $payload, "id='".(int)$state['id']."'");
}

function af_ensure_theme_stylesheet_registry_row(int $themeTid, array $entry): void
{
    global $db;

    af_theme_stylesheets_install_schema();
    $themeTid = max(1, $themeTid);
    $addonEsc = $db->escape_string((string)$entry['addon_id']);
    $logicalEsc = $db->escape_string((string)$entry['logical_id']);
    $existsQ = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        'id',
        "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'",
        ['limit' => 1]
    );
    $exists = (int)$db->fetch_field($existsQ, 'id');
    if ($exists > 0) {
        return;
    }

    $now = TIME_NOW;
    $db->insert_query(AF_THEME_STYLESHEETS_TABLE, [
        'theme_tid' => $themeTid,
        'stylesheet_sid' => 0,
        'addon_id' => (string)$entry['addon_id'],
        'logical_id' => (string)$entry['logical_id'],
        'stylesheet_name' => (string)$entry['stylesheet_name'],
        'source_file' => ltrim(str_replace('\\', '/', (string)($entry['file'] ?? '')), '/'),
        'seed_file' => '',
        'seed_checksum' => '',
        'installed_checksum' => '',
        'current_checksum' => '',
        'sync_state' => 'uninitialized',
        'last_synced_checksum' => '',
        // Registration has not created/verified the source stylesheet yet.
        'is_integrated' => 0,
        'delivery_mode' => in_array(strtolower((string)($entry['delivery_hint'] ?? 'auto')), ['file', 'theme', 'auto'], true)
            ? strtolower((string)($entry['delivery_hint'] ?? 'auto')) : 'auto',
        'discovered_from' => (string)($entry['discovered_from'] ?? ''),
        'is_admin_only' => !empty($entry['is_admin_only']) ? 1 : 0,
        'last_synced_at' => 0,
        'manual_override' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
}

function af_theme_stylesheet_repair_legacy_registry_row(int $themeTid, array $entry): void
{
    global $db;

    $themeTid = max(1, $themeTid);
    $addonEsc = $db->escape_string((string)$entry['addon_id']);
    $logicalEsc = $db->escape_string((string)$entry['logical_id']);
    $sourceEsc = $db->escape_string(ltrim(str_replace('\\', '/', (string)($entry['file'] ?? '')), '/'));
    $expectedName = (string)$entry['stylesheet_name'];

    // Old installations did not always have the unique identity key. Collapse
    // those rows before any legacy logical-id promotion, otherwise promoting a
    // second row can raise ER_DUP_ENTRY and abort addon enable with HTTP 500.
    $targetQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['order_by' => 'id', 'order_dir' => 'asc']);
    $target = $db->fetch_array($targetQ) ?: null;
    if ($target) {
        while ($duplicate = $db->fetch_array($targetQ)) {
            if ((int)($target['stylesheet_sid'] ?? 0) <= 0 && (int)($duplicate['stylesheet_sid'] ?? 0) > 0) {
                $target['stylesheet_sid'] = (int)$duplicate['stylesheet_sid'];
                $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['stylesheet_sid' => (int)$duplicate['stylesheet_sid']], "id='".(int)$target['id']."'");
            }
            $db->delete_query(AF_THEME_STYLESHEETS_TABLE, "id='".(int)$duplicate['id']."'");
        }
    }

    // An empty source_file was a common placeholder. It is not an identity and
    // must not merge every stylesheet belonging to an addon.
    if ($sourceEsc === '') {
        return;
    }

    $legacyQ = $db->simple_select(
        AF_THEME_STYLESHEETS_TABLE,
        '*',
        "theme_tid='{$themeTid}' AND addon_id='{$addonEsc}' AND source_file='{$sourceEsc}' AND logical_id!='{$logicalEsc}'"
    );
    while ($legacy = $db->fetch_array($legacyQ)) {
        $legacyId = (int)($legacy['id'] ?? 0);
        if ($legacyId <= 0) {
            continue;
        }
        if ($target) {
            $promote = [
                'updated_at' => TIME_NOW,
                'stylesheet_name' => $expectedName,
            ];
            if ((int)($target['stylesheet_sid'] ?? 0) <= 0 && (int)($legacy['stylesheet_sid'] ?? 0) > 0) {
                $promote['stylesheet_sid'] = (int)$legacy['stylesheet_sid'];
                $promote['is_integrated'] = (int)($legacy['is_integrated'] ?? 0);
                $promote['manual_override'] = (int)($legacy['manual_override'] ?? 0);
                $promote['last_synced_checksum'] = (string)($legacy['last_synced_checksum'] ?? '');
                $promote['last_synced_at'] = (int)($legacy['last_synced_at'] ?? 0);
            }
            $db->update_query(AF_THEME_STYLESHEETS_TABLE, $promote, "id='".(int)$target['id']."'");
            $db->delete_query(AF_THEME_STYLESHEETS_TABLE, "id='{$legacyId}'");
        } else {
            $db->update_query(AF_THEME_STYLESHEETS_TABLE, [
                'logical_id' => (string)$entry['logical_id'],
                'stylesheet_name' => $expectedName,
                'updated_at' => TIME_NOW,
            ], "id='{$legacyId}'");
            $target = $legacy;
            $target['id'] = $legacyId;
            $target['logical_id'] = (string)$entry['logical_id'];
            $target['stylesheet_name'] = $expectedName;
        }
    }
}

/** Remove registry duplicates left by schemas which predate the unique key. */
function af_theme_stylesheet_deduplicate_registry(): void
{
    global $db;

    $query = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', '', ['order_by' => 'id', 'order_dir' => 'asc']);
    $canonical = [];
    while ($row = $db->fetch_array($query)) {
        $key = (int)($row['theme_tid'] ?? 0)."\0".(string)($row['addon_id'] ?? '')."\0".(string)($row['logical_id'] ?? '');
        if (!isset($canonical[$key])) {
            $canonical[$key] = $row;
            continue;
        }
        $keep = $canonical[$key];
        $payload = ['updated_at' => TIME_NOW];
        if ((int)($keep['stylesheet_sid'] ?? 0) <= 0 && (int)($row['stylesheet_sid'] ?? 0) > 0) {
            $payload['stylesheet_sid'] = (int)$row['stylesheet_sid'];
            $canonical[$key]['stylesheet_sid'] = (int)$row['stylesheet_sid'];
        }
        $db->update_query(AF_THEME_STYLESHEETS_TABLE, $payload, "id='".(int)$keep['id']."'");
        $db->delete_query(AF_THEME_STYLESHEETS_TABLE, "id='".(int)$row['id']."'");
    }
}

function af_sync_theme_stylesheets(bool $force = false, ?string $onlyAddonId = null): array
{
    global $mybb, $db;

    if (!af_theme_stylesheets_install_schema()) {
        return ['themes'=>[], 'errors'=>[['theme_tid'=>0, 'message'=>'AF_STYLESHEET_REGISTRY_REQUIRES_MAINTENANCE']]];
    }
    af_theme_stylesheet_deduplicate_registry();

    $addons = af_discover_addons();
    $entries = af_discover_theme_stylesheets($addons);
    $themeTids = af_get_theme_tids();
    $sourceDiagnostics = [];
    foreach ($entries as $entry) {
        $setting = (string)($entry['enabled_setting'] ?? '');
        $value = $setting === '' ? '1' : (string)($mybb->settings[$setting] ?? '<missing>');
        $enabled = $setting === '' || $value === '1';
        $readable = $enabled && (bool)af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        $sourceDiagnostics[] = [
            'addon_id' => (string)$entry['addon_id'],
            'logical_id' => (string)$entry['logical_id'],
            'enabled_setting' => $setting,
            'runtime_value' => $value,
            'included' => $readable,
            'reason' => !$enabled ? ($value === '<missing>' ? 'setting_missing' : 'setting_disabled') : ($readable ? 'included' : 'source_unreadable'),
        ];
    }
    $result = [
        'timestamp' => defined('TIME_NOW') ? TIME_NOW : time(),
        'addon_count' => count($addons), 'manifest_css_entry_count' => count($entries),
        'theme_tids' => $themeTids,
        'enabled_source_count' => count(array_filter($sourceDiagnostics, static fn(array $row): bool => !empty($row['included']))),
        'source_diagnostics' => $sourceDiagnostics, 'themes' => [],
        'created_or_updated' => 0, 'manual_override' => 0, 'skipped' => 0,
        'skipped_migration_blocked' => 0, 'skipped_disabled' => 0,
        'skipped_source_missing' => 0, 'skipped_file_mode' => 0,
        'warnings' => [], 'errors' => [],
    ];
    if (!$themeTids) {
        $result['errors'][] = ['theme_tid' => 0, 'message' => 'No MyBB themes were discovered'];
        if (function_exists('af_theme_stylesheet_write_last_sync')) af_theme_stylesheet_write_last_sync($result);
        return $result;
    }

    $result['legacy_bundle_migrations'] = [];
    foreach ($themeTids as $themeTid) {
        try {
            $migration = af_theme_stylesheet_diagnostic_call(
                'af_theme_stylesheet_migrate_bundle_to_sources',
                'theme='.(int)$themeTid,
                static fn() => af_theme_stylesheet_migrate_bundle_to_sources((int)$themeTid)
            );
            if (!in_array((string)($migration['status'] ?? ''), ['absent', 'already_migrated'], true)) {
                $result['legacy_bundle_migrations'][] = $migration;
            }
            if (empty($migration['ok'])) {
                // An unmappable legacy bundle is a recovery concern. The
                // independent manifest sources below must still sync.
                $result['warnings'][] = [
                    'theme_tid' => (int)$themeTid,
                    'addon_id' => AF_THEME_BUNDLE_ADDON_ID,
                    'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID,
                    'status' => (string)($migration['status'] ?? 'blocked'),
                    'message' => (string)($migration['message'] ?? 'Legacy bundle migration blocked'),
                ];
            }
        } catch (Throwable $error) {
            $diagnostic = [
                'ok' => false, 'status' => 'blocked', 'theme_tid' => (int)$themeTid,
                'migrated_sections' => 0, 'customized_sections' => 0,
                'message' => 'Legacy bundle migration stopped safely: '.$error->getMessage(),
            ];
            $result['legacy_bundle_migrations'][] = $diagnostic;
            $result['warnings'][] = [
                'theme_tid' => (int)$themeTid, 'addon_id' => AF_THEME_BUNDLE_ADDON_ID,
                'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID, 'status' => 'blocked',
                'message' => $diagnostic['message'],
            ];
            if (function_exists('update_theme_stylesheet_list')) {
                try {
                    update_theme_stylesheet_list((int)$themeTid);
                } catch (Throwable $rebuildError) {
                    $result['warnings'][] = [
                        'theme_tid' => (int)$themeTid, 'addon_id' => AF_THEME_BUNDLE_ADDON_ID,
                        'logical_id' => AF_THEME_BUNDLE_LOGICAL_ID, 'status' => 'rebuild_failed',
                        'message' => 'Theme stylesheet list rebuild also failed: '.$rebuildError->getMessage(),
                    ];
                }
            }
        }
    }

    foreach ($entries as $entry) {
        $addonId = (string)$entry['addon_id'];
        if ($onlyAddonId !== null && $onlyAddonId !== '' && $onlyAddonId !== $addonId) {
            continue;
        }

        $enabledSetting = (string)$entry['enabled_setting'];
        if ($enabledSetting !== '') {
            if (!isset($mybb->settings[$enabledSetting]) || (string)$mybb->settings[$enabledSetting] !== '1') {
                foreach ($themeTids as $_themeTid) {
                    $result['skipped']++;
                    $result['skipped_disabled']++;
                }
                continue;
            }
        }

        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);

        foreach ($themeTids as $themeTid) {
            $context = $addonId.':'.(string)$entry['logical_id'].':theme='.(int)$themeTid;
            af_theme_stylesheet_diagnostic_call('af_theme_stylesheet_repair_legacy_registry_row', $context,
                static fn() => af_theme_stylesheet_repair_legacy_registry_row($themeTid, $entry));
            af_theme_stylesheet_diagnostic_call('af_ensure_theme_stylesheet_registry_row', $context,
                static fn() => af_ensure_theme_stylesheet_registry_row($themeTid, $entry));
            af_theme_stylesheet_diagnostic_call('af_reconcile_theme_stylesheet_registry_state', $context,
                static fn() => af_reconcile_theme_stylesheet_registry_state($themeTid, $entry, $seed ?: null));
            if (!$seed) {
                $result['skipped']++;
                $result['skipped_source_missing']++;
                continue;
            }
            try {
                $registered = af_theme_stylesheet_diagnostic_call('af_register_theme_stylesheet', $context,
                    static fn() => af_register_theme_stylesheet((int)$themeTid, (array)$entry['addon_meta'], $entry, $seed, $force));
                $result['created_or_updated'] += !empty($registered['updated_from_seed']) ? 1 : 0;
                $result['manual_override'] += !empty($registered['manual_override']) ? 1 : 0;
                $result['themes'][] = [
                    'theme_tid' => (int)$themeTid,
                    'addon_id' => $addonId,
                    'logical_id' => (string)$entry['logical_id'],
                    'stylesheet_name' => (string)($registered['name'] ?? $entry['stylesheet_name']),
                    'stylesheet_sid' => (int)($registered['sid'] ?? 0),
                    'attachedto' => af_build_theme_stylesheet_attach_string((array)$entry['attach']),
                    'updated' => !empty($registered['updated_from_seed']),
                    'manual_override' => !empty($registered['manual_override']),
                ];
            } catch (Throwable $error) {
                @error_log('[AF stylesheet] operation=sync addon_id='.$addonId.' logical_id='.(string)$entry['logical_id'].' theme_tid='.(int)$themeTid.' exception='.get_class($error).': '.$error->getMessage());
                $result['errors'][] = ['theme_tid' => (int)$themeTid, 'addon_id' => $addonId, 'logical_id' => (string)$entry['logical_id'], 'message' => $error->getMessage()];
            }
        }
    }

    if (function_exists('af_theme_stylesheet_write_last_sync')) af_theme_stylesheet_write_last_sync($result);
    return $result;
}

/** Re-authenticate legitimate body edits made in MyBB's native CSS editor. */
function af_theme_stylesheet_acp_resign(): void
{
    global $db, $mybb;
    $sid = isset($mybb) && method_exists($mybb, 'get_input') ? (int)$mybb->get_input('sid') : (int)($_REQUEST['sid'] ?? 0);
    $tid = isset($mybb) && method_exists($mybb, 'get_input') ? (int)$mybb->get_input('tid') : (int)($_REQUEST['tid'] ?? 0);
    $file = isset($mybb) && method_exists($mybb, 'get_input') ? (string)$mybb->get_input('file') : (string)($_REQUEST['file'] ?? '');
    if ($sid > 0) {
        $where = "sid='{$sid}'";
    } elseif ($tid > 0 && $file === AF_THEME_BUNDLE_NAME) {
        $where = "tid='{$tid}' AND name='".$db->escape_string(AF_THEME_BUNDLE_NAME)."'";
    } else {
        return;
    }
    $q = $db->simple_select('themestylesheets', 'sid,tid,name,stylesheet', $where, ['order_by' => 'sid', 'order_dir' => 'desc', 'limit' => 1]);
    $row = $db->fetch_array($q) ?: [];
    if ((string)($row['name'] ?? '') !== AF_THEME_BUNDLE_NAME) return;
    $sid = (int)$row['sid'];
    $css = (string)($row['stylesheet'] ?? '');
    $parsed = af_theme_stylesheet_parse_bundle($css);
    if (!empty($parsed['ok'])) return;
    $resigned = af_theme_stylesheet_resign_edited_bundle($css);
    if (empty($resigned['ok'])) {
        @error_log('[AF advancedstyles] operation=acp_resign theme_tid='.(int)($row['tid'] ?? 0).' exception='.(string)($resigned['error'] ?? 'structural corruption'));
        return;
    }
    $updated = (string)$resigned['source'];
    $db->update_query('themestylesheets', ['stylesheet' => af_theme_stylesheet_db_css($updated), 'lastmodified' => TIME_NOW], "sid='{$sid}'");
    $state = af_theme_stylesheet_bundle_state((int)$row['tid']);
    if ($state) $db->update_query(AF_THEME_STYLESHEETS_TABLE, ['last_synced_checksum' => sha1($updated), 'manual_override' => 1, 'updated_at' => TIME_NOW], "id='".(int)$state['id']."'");
    af_theme_stylesheet_cache_row((int)$row['tid'], $sid, $updated);
}

/** Log the exact stylesheet operation which threw without changing its error semantics. */
function af_theme_stylesheet_diagnostic_call(string $operation, string $context, callable $callback)
{
    try {
        return $callback();
    } catch (Throwable $error) {
        @error_log('[AF advancedstyles] '.$operation.' failed; '.$context.'; '
            .get_class($error).': '.$error->getMessage().' in '.$error->getFile().':'.$error->getLine());
        throw $error;
    }
}

function af_collect_theme_stylesheet_diagnostics(?string $onlyAddonId = null, ?int $onlyThemeTid = null, bool $includeThemeCss = false): array
{
    global $db, $mybb;

    $hasRegistry = $db->table_exists(AF_THEME_STYLESHEETS_TABLE);

    $addons = af_discover_addons();
    $entries = af_discover_theme_stylesheets($addons);
    $themeTids = af_get_theme_tids();
    if ($onlyThemeTid !== null && $onlyThemeTid > 0) {
        $themeTids = array_values(array_filter($themeTids, static fn(int $tid): bool => $tid === $onlyThemeTid));
    }
    $rows = [];

    $themeTitles = [];
    if (!empty($themeTids)) {
        $themeQuery = $db->simple_select('themes', 'tid,name');
        while ($themeRow = $db->fetch_array($themeQuery)) {
            $themeTitles[(int)($themeRow['tid'] ?? 0)] = (string)($themeRow['name'] ?? '');
        }
    }

    foreach ($entries as $entry) {
        $addonId = (string)$entry['addon_id'];
        if ($onlyAddonId !== null && $onlyAddonId !== '' && $onlyAddonId !== $addonId) {
            continue;
        }

        $enabledSetting = (string)($entry['enabled_setting'] ?? '');
        if ($enabledSetting !== '' && (!isset($mybb->settings[$enabledSetting]) || (string)$mybb->settings[$enabledSetting] !== '1')) {
            continue;
        }

        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        if (!$seed) {
            af_theme_stylesheets_log('fallback to file mode', $addonId, (string)$entry['logical_id']);
        }
        $seedChecksum = (string)($seed['checksum'] ?? '');

        foreach ($themeTids as $themeTid) {
            $addonEsc = $db->escape_string($addonId);
            $logicalEsc = $db->escape_string((string)$entry['logical_id']);
            $state = $hasRegistry ? ($db->fetch_array($db->simple_select(
                AF_THEME_STYLESHEETS_TABLE,
                '*',
                "theme_tid='".(int)$themeTid."' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'",
                ['limit' => 1]
            )) ?: []) : [];
            $mode = !empty($entry['disable_theme_integration'])
                ? 'file' : strtolower((string)($state['delivery_mode'] ?? 'auto'));
            if (!in_array($mode, ['file', 'theme', 'auto'], true)) $mode = 'auto';
            $stylesheetSid = (int)($state['stylesheet_sid'] ?? 0);
            $stylesheetName = (string)($state['stylesheet_name'] ?? $entry['stylesheet_name']);
            $nameEsc = $db->escape_string($stylesheetName);
            $sheetQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto,cachefile', "tid='".(int)$themeTid."' AND name='{$nameEsc}'", ['order_by' => 'sid', 'order_dir' => 'asc', 'limit' => 1]);
            $sheet = $db->fetch_array($sheetQ) ?: [];
            if ($stylesheetSid > 0) {
                $sidQ = $db->simple_select('themestylesheets', 'sid,name,stylesheet,attachedto,cachefile', "sid='{$stylesheetSid}' AND tid='".(int)$themeTid."'", ['limit' => 1]);
                $sheet = $db->fetch_array($sidQ) ?: $sheet;
            }
            $attachedTo = (string)($sheet['attachedto'] ?? '');
            $expectedAttach = af_build_theme_stylesheet_attach_string((array)$entry['attach']);
            $foundInTheme = !empty($sheet);
            $currentChecksum = $foundInTheme ? sha1((string)$sheet['stylesheet']) : '';
            $installedChecksum = (string)($state['installed_checksum'] ?? ($state['last_synced_checksum'] ?? ''));
            $lastSyncedChecksum = (string)($state['last_synced_checksum'] ?? '');
            $manualOverride = ((int)($state['manual_override'] ?? 0) === 1);
            $syncState = (string)($state['sync_state'] ?? ($manualOverride ? 'customized' : 'uninitialized'));
            $seedChanged = $installedChecksum !== '' && $seedChecksum !== $installedChecksum;
            $duplicateQ = $db->simple_select('themestylesheets', 'COUNT(*) AS c', "tid='".(int)$themeTid."' AND name='{$nameEsc}'");
            $duplicateCount = (int)$db->fetch_field($duplicateQ, 'c');
            $duplicateRisk = $duplicateCount > 1;

            $status = $mode === 'file' ? 'file_source' : 'theme_source';
            if (!$foundInTheme) $status = 'source_missing';
            elseif ($manualOverride) $status = 'manual_override';
            elseif ($mode !== 'file' && $attachedTo !== $expectedAttach) $status = 'stylesheet_detached';
            elseif ($duplicateRisk) $status = 'duplicate_risk';

            $effectiveReason = 'theme_delivery_ok';
            if ($mode === 'file') $effectiveReason = 'file_mode';
            elseif (!$foundInTheme) $effectiveReason = 'stylesheet_missing';
            elseif ($attachedTo !== $expectedAttach) $effectiveReason = 'attachment_mismatch';
            elseif ((string)($sheet['cachefile'] ?? '') !== $stylesheetName) $effectiveReason = 'stylesheet_cache_missing';
            $effectiveDelivery = $mode === 'file' ? 'FILE' : ($effectiveReason === 'theme_delivery_ok' ? $stylesheetName : 'FILE FALLBACK');

            $rows[] = [
                'theme_tid' => (int)$themeTid,
                'theme_title' => (string)($themeTitles[(int)$themeTid] ?? ('Theme #'.(int)$themeTid)),
                'addon_id' => $addonId,
                'logical_id' => (string)$entry['logical_id'],
                'stylesheet_sid' => (int)($sheet['sid'] ?? 0),
                'stylesheet_name' => $stylesheetName,
                'db_stylesheet_name' => $stylesheetName,
                'theme_css' => $includeThemeCss && $foundInTheme ? (string)($sheet['stylesheet'] ?? '') : '',
                'seed_file' => (string)($seed['path'] ?? ''),
                'seed_checksum' => (string)($state['seed_checksum'] ?? $seedChecksum),
                'mode' => $mode,
                'status' => $status,
                'effective_delivery' => $effectiveDelivery,
                'effective_reason' => $effectiveReason,
                'bundle_stylesheet_sid' => 0,
                'bundle_cachefile' => '',
                'bundle_section_present' => $foundInTheme,
                'section_id' => '',
                'section_meta' => [],
                'seed_changed' => $seedChanged,
                'is_integrated' => $foundInTheme,
                'attached_to' => $mode === 'file' ? '—' : $attachedTo,
                'expected_attach' => $mode === 'file' ? '' : $expectedAttach,
                'last_synced_at' => (int)($state['last_synced_at'] ?? 0),
                'manual_override' => $manualOverride,
                'sync_state' => $syncState,
                'installed_checksum' => $installedChecksum,
                'current_checksum' => $currentChecksum,
                'found_in_theme' => $foundInTheme,
                'seed_checksum_match' => ($seedChecksum !== '' && (string)($state['seed_checksum'] ?? '') === $seedChecksum),
                'duplicate_risk' => $duplicateRisk,
                'attached_match' => $mode === 'file' || $attachedTo === $expectedAttach,
                'seed' => $seed,
                'entry' => $entry,
                'state' => $state,
                'current_checksum' => $currentChecksum,
                'last_synced_checksum' => $lastSyncedChecksum,
            ];
        }
    }

    usort($rows, static function (array $a, array $b): int {
        return [$a['addon_id'], $a['logical_id'], $a['theme_tid']] <=> [$b['addon_id'], $b['logical_id'], $b['theme_tid']];
    });

    return $rows;
}

function af_theme_stylesheet_set_delivery_mode(int $themeTid, string $addonId, string $logicalId, string $mode): bool
{
    global $db;
    if (!in_array($mode, ['file', 'theme', 'auto'], true)) {
        return false;
    }
    $entries = af_discover_theme_stylesheets();
    $entry = null;
    foreach ($entries as $candidate) {
        if ((string)$candidate['addon_id'] === $addonId && (string)$candidate['logical_id'] === $logicalId) {
            $entry = $candidate;
            break;
        }
    }
    if (!$entry || !empty($entry['disable_theme_integration'])) {
        return false;
    }
    $effectiveMode = $mode === 'auto' ? 'theme' : $mode;
    af_ensure_theme_stylesheet_registry_row($themeTid, $entry);
    $addonEsc = $db->escape_string($addonId);
    $logicalEsc = $db->escape_string($logicalId);
    $db->update_query(
        AF_THEME_STYLESHEETS_TABLE,
        ['delivery_mode' => $effectiveMode, 'updated_at' => TIME_NOW],
        "theme_tid='".(int)$themeTid."' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'"
    );
    $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
    if ($seed) {
        $registered = af_register_theme_stylesheet($themeTid, (array)$entry['addon_meta'], $entry, $seed, false);
        $sid = (int)($registered['sid'] ?? 0);
    } else {
        $stateQ = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, 'stylesheet_sid', "theme_tid='".(int)$themeTid."' AND addon_id='{$addonEsc}' AND logical_id='{$logicalEsc}'", ['limit' => 1]);
        $sid = (int)$db->fetch_field($stateQ, 'stylesheet_sid');
    }
    if ($sid > 0) {
        $attachedTo = $effectiveMode === 'theme' ? af_build_theme_stylesheet_attach_string((array)$entry['attach']) : '';
        $db->update_query('themestylesheets', ['attachedto' => $db->escape_string($attachedTo)], "sid='{$sid}' AND tid='".(int)$themeTid."'");
        if (function_exists('update_theme_stylesheet_list')) {
            update_theme_stylesheet_list($themeTid);
        }
    }
    return true;
}

function af_theme_stylesheet_integrate(int $themeTid, string $addonId, string $logicalId, bool $force = false): bool
{
    global $db;

    $entries = af_discover_theme_stylesheets();
    $match = null;
    foreach ($entries as $entry) {
        if ((string)$entry['addon_id'] === $addonId && (string)$entry['logical_id'] === $logicalId) {
            $match = $entry;
            break;
        }
    }
    if (!$match || !empty($match['disable_theme_integration'])) {
        return false;
    }
    $seed = af_get_theme_stylesheet_source((array)$match['addon_meta'], $match);
    if (!$seed) {
        return false;
    }
    af_theme_stylesheet_repair_legacy_registry_row($themeTid, $match);
    af_ensure_theme_stylesheet_registry_row($themeTid, $match);
    af_reconcile_theme_stylesheet_registry_state($themeTid, $match, $seed);
    $registered = af_register_theme_stylesheet($themeTid, (array)$match['addon_meta'], $match, $seed, $force);
    return (int)($registered['sid'] ?? 0) > 0;
}

function af_theme_stylesheets_execute_action(string $action, ?string $addonId = null, bool $confirmed = false, ?int $themeTid = null, ?string $logicalId = null): array
{
    $stats = [
        'created_or_updated' => 0,
        'manual_override' => 0,
        'skipped' => 0,
        'restored' => 0,
        'missing' => 0,
        'changed' => 0,
    ];

    if ($action === 'integrate' && $themeTid !== null && $logicalId !== null && $addonId !== null) {
        $stats['changed'] = af_theme_stylesheet_integrate($themeTid, $addonId, $logicalId, false) ? 1 : 0;
        return $stats;
    }
    if ($action === 'set_file_mode' && $themeTid !== null && $logicalId !== null && $addonId !== null) {
        $stats['changed'] = af_theme_stylesheet_set_delivery_mode($themeTid, $addonId, $logicalId, 'file') ? 1 : 0;
        return $stats;
    }
    if ($action === 'set_theme_mode' && $themeTid !== null && $logicalId !== null && $addonId !== null) {
        $stats['changed'] = af_theme_stylesheet_set_delivery_mode($themeTid, $addonId, $logicalId, 'theme') ? 1 : 0;
        return $stats;
    }
    if ($action === 'set_auto_mode' && $themeTid !== null && $logicalId !== null && $addonId !== null) {
        $stats['changed'] = af_theme_stylesheet_set_delivery_mode($themeTid, $addonId, $logicalId, 'auto') ? 1 : 0;
        return $stats;
    }
    if ($action === 'set_file_mode_bulk' || $action === 'set_theme_mode_bulk') {
        af_theme_stylesheets_install_schema();
        $mode = $action === 'set_theme_mode_bulk' ? 'theme' : 'file';
        $tids = $themeTid !== null && $themeTid > 0 ? [$themeTid] : af_get_theme_tids();
        $entries = af_discover_theme_stylesheets();
        foreach ($tids as $tid) {
            foreach ($entries as $entry) {
                if ($addonId !== null && $addonId !== '' && (string)$entry['addon_id'] !== $addonId) continue;
                if (af_theme_stylesheet_set_delivery_mode((int)$tid, (string)$entry['addon_id'], (string)$entry['logical_id'], $mode)) {
                    $stats['changed']++;
                }
            }
        }
        return $stats;
    }

    if ($action === 'sync_all') {
        $sync = af_sync_theme_stylesheets(false, null);
        af_theme_stylesheets_log('synced', $addonId ?? '*', '*');
        return array_merge($stats, $sync);
    }
    if ($action === 'sync_addon') {
        $sync = af_sync_theme_stylesheets(false, $addonId);
        af_theme_stylesheets_log('synced', $addonId ?? '*', '*');
        return array_merge($stats, $sync);
    }
    if ($action === 'force_resync') {
        if (!$confirmed) {
            return $stats;
        }
        $sync = af_sync_theme_stylesheets(true, $addonId);
        af_theme_stylesheets_log('synced', $addonId ?? '*', '*');
        return array_merge($stats, $sync);
    }
    if ($action === 'rebuild_missing' || $action === 'restore_safe') {
        $sync = af_sync_theme_stylesheets(false, $addonId);
        $stats = array_merge($stats, $sync);
        $stats['restored'] = (int)($sync['created_or_updated'] ?? 0);
        return $stats;
    }

    return $stats;
}

function af_theme_stylesheets_action_message(string $action, array $result, $lang): string
{
    $base = [
        'created_or_updated' => (int)($result['created_or_updated'] ?? 0),
        'manual_override' => (int)($result['manual_override'] ?? 0),
        'restored' => (int)($result['restored'] ?? 0),
        'skipped' => (int)($result['skipped'] ?? 0),
    ];
    $suffix = " (synced: {$base['created_or_updated']}, restored: {$base['restored']}, manual override: {$base['manual_override']}, skipped: {$base['skipped']})";
    $skipReasons = [];
    foreach ([
        'disabled' => (int)($result['skipped_disabled'] ?? 0),
        'source missing' => (int)($result['skipped_source_missing'] ?? 0),
        'file mode' => (int)($result['skipped_file_mode'] ?? 0),
        'migration blocked' => (int)($result['skipped_migration_blocked'] ?? 0),
    ] as $reason => $count) {
        if ($count > 0) $skipReasons[] = $reason.': '.$count;
    }
    if ($skipReasons) $suffix .= ' (skip reasons: '.implode(', ', $skipReasons).')';
    foreach ((array)($result['warnings'] ?? []) as $warning) {
        if (($warning['addon_id'] ?? '') !== AF_THEME_BUNDLE_ADDON_ID) continue;
        $message = trim((string)($warning['message'] ?? 'Legacy bundle migration warning'));
        if ($message !== '') $suffix .= ' (legacy migration warning: '.$message.')';
        break;
    }

    $map = [
        'integrate' => 'af_theme_stylesheets_msg_integrate',
        'set_file_mode' => 'af_theme_stylesheets_msg_set_file_mode',
        'set_theme_mode' => 'af_theme_stylesheets_msg_set_theme_mode',
        'set_auto_mode' => 'af_theme_stylesheets_msg_set_auto_mode',
        'set_file_mode_bulk' => 'af_theme_stylesheets_msg_set_file_mode',
        'set_theme_mode_bulk' => 'af_theme_stylesheets_msg_set_theme_mode',
        'sync_all' => 'af_theme_stylesheets_msg_sync_all',
        'sync_addon' => 'af_theme_stylesheets_msg_sync_addon',
        'rebuild_missing' => 'af_theme_stylesheets_msg_rebuild_missing',
        'force_resync' => 'af_theme_stylesheets_msg_force_resync',
        'restore_safe' => 'af_theme_stylesheets_msg_restore_safe',
        'hash_status' => 'af_theme_stylesheets_msg_hash_status',
        'status' => 'af_theme_stylesheets_msg_hash_status',
    ];
    $key = $map[$action] ?? 'af_theme_stylesheets_msg_hash_status';
    $prefix = isset($lang->{$key}) ? (string)$lang->{$key} : 'Done';
    return $prefix.$suffix;
}

function af_theme_stylesheets_log(string $event, string $addonId, string $logicalId): void
{
    $payload = '[AF theme stylesheets] '.$event.'; addon='.$addonId.'; logical='.$logicalId;
    if (function_exists('log_admin_action')) {
        @log_admin_action($payload);
    }
    @error_log($payload);
}

/**
 * Disable is not an ordinary source sync: retain source identity for a future
 * enable, but explicitly detach it from the generated bundle state.
 */
function af_disable_theme_stylesheet_sources(string $addonId): void
{
    global $db;

    $addonId = preg_replace('~[^a-z0-9_\-]+~i', '', $addonId) ?: '';
    if ($addonId === '') {
        return;
    }

    af_theme_stylesheets_install_schema();
    af_theme_stylesheet_deduplicate_registry();
    $db->update_query(AF_THEME_STYLESHEETS_TABLE, [
        'stylesheet_sid' => 0,
        'is_integrated' => 0,
        'updated_at' => TIME_NOW,
    ], "addon_id='".$db->escape_string($addonId)."'");
}

function af_theme_stylesheets_signature_for_enabled_addons(): string
{
    global $mybb;

    $addons = af_discover_addons();
    $entries = af_discover_theme_stylesheets($addons);
    $parts = [];

    foreach ($entries as $entry) {
        $enabledSetting = (string)$entry['enabled_setting'];
        if ($enabledSetting !== '') {
            if (!isset($mybb->settings[$enabledSetting]) || (string)$mybb->settings[$enabledSetting] !== '1') {
                continue;
            }
        }

        $seed = af_get_theme_stylesheet_source((array)$entry['addon_meta'], $entry);
        if (!$seed) {
            continue;
        }

        $path = (string)$seed['path'];
        $parts[] = implode('|', [
            (string)$entry['addon_id'],
            (string)$entry['logical_id'],
            (string)$entry['stylesheet_name'],
            (string)$seed['checksum'],
            (string)(@filemtime($path) ?: 0),
        ]);
    }

    if (!$parts) {
        return '';
    }

    sort($parts, SORT_STRING);
    return sha1(implode(';', $parts));
}

function af_maybe_sync_theme_stylesheets_runtime(): void
{
    if (!empty($GLOBALS['af_theme_stylesheets_synced_runtime'])) {
        return;
    }
    $GLOBALS['af_theme_stylesheets_synced_runtime'] = true;

    if (defined('IN_ADMINCP')) {
        return;
    }

    $sigNow = af_theme_stylesheets_signature_for_enabled_addons();
    if ($sigNow === '') {
        return;
    }

    $sigFile = AF_CACHE.'theme_stylesheets_sig.txt';
    $sigOld = is_file($sigFile) ? trim((string)@file_get_contents($sigFile)) : '';

    if ($sigOld === $sigNow) {
        return;
    }

    af_sync_theme_stylesheets(false);
    @file_put_contents($sigFile, $sigNow, LOCK_EX);
}

function af_is_addon_enabled(string $id): bool
{
    global $mybb;
    return isset($mybb->settings['af_'.$id.'_enabled']) && $mybb->settings['af_'.$id.'_enabled'] === '1';
}


/** Грузим $lang для аддона: advancedfunctionality_{id} (front/admin подхватится средой) */
/**
 * Detect current context: AdminCP or frontend.
 */
function af_is_admin_context(): bool
{
    if (defined('IN_ADMINCP') && IN_ADMINCP) {
        return true;
    }

    // Иногда в прокси/роутерах IN_ADMINCP может не быть, но путь/переменные намекают
    if (!empty($_SERVER['PHP_SELF']) && strpos((string)$_SERVER['PHP_SELF'], '/admin/') !== false) {
        return true;
    }

    return false;
}

/**
 * Build ordered list of language candidates for loading.
 * - AdminCP: cplanguage -> user language -> bblanguage -> english
 * - Front:  user language -> bblanguage -> english
 */
function af_lang_get_candidates(bool $admin, ?string $override = null): array
{
    $langs = [];

    if (is_string($override) && trim($override) !== '') {
        $langs[] = trim($override);
    }

    $mybb = $GLOBALS['mybb'] ?? null;

    if ($admin) {
        if (is_object($mybb) && !empty($mybb->settings['cplanguage'])) {
            $langs[] = (string)$mybb->settings['cplanguage'];
        }
    }

    if (is_object($mybb) && !empty($mybb->user['language'])) {
        $langs[] = (string)$mybb->user['language'];
    }

    if (is_object($mybb) && !empty($mybb->settings['bblanguage'])) {
        $langs[] = (string)$mybb->settings['bblanguage'];
    }

    // last resort
    $langs[] = 'english';

    // normalize unique
    $langs = array_values(array_unique(array_filter(array_map('trim', $langs), static function ($x) {
        return is_string($x) && $x !== '';
    })));

    return $langs;
}

/**
 * Ensure addon lang file exists physically (create placeholder if missing).
 * Returns absolute path if exists/created; otherwise null.
 */
function af_lang_ensure_addon_file(string $addonId, string $lang, bool $admin): ?string
{
    if (!defined('MYBB_ROOT')) {
        return null;
    }

    $addonId = trim($addonId);
    if ($addonId === '') {
        return null;
    }

    $lang = trim($lang);
    if ($lang === '') {
        $lang = 'english';
    }

    $file = 'advancedfunctionality_' . $addonId . '.lang.php';
    $dir  = MYBB_ROOT . 'inc/languages/' . $lang . '/' . ($admin ? 'admin/' : '');
    $path = $dir . $file;

    if (file_exists($path)) {
        return $path;
    }

    // Try create directories
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        return null; // no perms
    }

    // Placeholder content — цель: не падать с "does not exist"
    $mode = $admin ? 'admin' : 'front';

    $content =
        "<?php\n"
      . "/**\n"
      . " * Auto-generated placeholder for AF addon: {$addonId}\n"
      . " * Lang: {$lang}, Mode: {$mode}\n"
      . " * Purpose: prevent missing-language include errors.\n"
      . " */\n"
      . "if (!isset(\$l) || !is_array(\$l)) { \$l = []; }\n"
      . "\$l['af_{$addonId}_name'] = \$l['af_{$addonId}_name'] ?? '" . addslashes($addonId) . "';\n"
      . "\$l['af_{$addonId}_description'] = \$l['af_{$addonId}_description'] ?? '';\n";

    if ($admin) {
        $content .= "\$l['af_{$addonId}_group'] = \$l['af_{$addonId}_group'] ?? '" . addslashes($addonId) . "';\n";
        $content .= "\$l['af_{$addonId}_group_desc'] = \$l['af_{$addonId}_group_desc'] ?? '';\n";
    }

    @file_put_contents($path, $content, LOCK_EX);

    return file_exists($path) ? $path : null;
}

/**
 * Merge loaded $l array into global $lang object safely.
 */
function af_lang_merge(array $l): void
{
    if (empty($l)) {
        return;
    }

    global $lang;

    if (!is_object($lang)) {
        if (class_exists('MyLanguage')) {
            $lang = new MyLanguage();
        } else {
            return;
        }
    }

    foreach ($l as $k => $v) {
        if (!is_string($k)) {
            continue;
        }
        // MyBB language vars обычно доступны как $lang->key
        $lang->$k = $v;
    }
}

/**
 * Stable AF addon language loader.
 *
 * Supported usages (backward-friendly):
 *  - af_load_addon_lang('addonid')
 *  - af_load_addon_lang('addonid', true)  // admin
 *  - af_load_addon_lang('addonid', false) // front
 *  - af_load_addon_lang('addonid', true, 'russian') // force lang
 *
 * IMPORTANT: This does not depend on MyBB internal $lang->load() signature.
 * It includes the language file directly and merges $l into $lang object.
 */
function af_load_addon_lang(string $addonId, $admin = null, ?string $langOverride = null): void
{
    $addonId = trim($addonId);
    if ($addonId === '') {
        return;
    }

    // Backward-compat: if second argument is string, treat it as lang override
    if (is_string($admin) && $langOverride === null) {
        $langOverride = $admin;
        $admin = null;
    }

    $isAdmin = is_bool($admin) ? $admin : af_is_admin_context();

    $candidates = af_lang_get_candidates($isAdmin, $langOverride);

    foreach ($candidates as $lng) {
        $path = af_lang_ensure_addon_file($addonId, $lng, $isAdmin);
        if (!$path) {
            continue;
        }

        $l = [];
        // include in local scope, capture $l
        @include $path;

        if (is_array($l) && !empty($l)) {
            af_lang_merge($l);
            return;
        }
    }

    // If everything failed, last-resort: try english placeholder explicitly
    $path = af_lang_ensure_addon_file($addonId, 'english', $isAdmin);
    if ($path) {
        $l = [];
        @include $path;
        if (is_array($l) && !empty($l)) {
            af_lang_merge($l);
        }
    }
}


/**
 * XMLHTTP роутер AF (аналог myalerts_xmlhttp()).
 * Срабатывает в /xmlhttp.php до того, как MyBB выведет что-либо.
 */
function af_xmlhttp_router(): void
{
    global $mybb, $lang;

    $action = (string)$mybb->get_input('action');
    if ($action === AF_POST_SYNC_ACTION) {
        af_post_sync_xmlhttp();
        return;
    }
    $requested = (string)$mybb->get_input('addon');
    $owner = af_xmlhttp_route_owner($action, $requested);
    if ($owner === null) {
        // Third-party directives without an explicit route declaration keep
        // the original direct callback and the compatible bootstrap pass.
        if ($action === 'af_addon_api' && preg_match('/\A[a-z0-9_]+\z/D', $requested)) {
            af_xmlhttp_call_addon($requested);
        }
        return;
    }
    $handler = $owner === '' ? '' : 'af_' . $owner . '_xmlhttp';
    $bootstrap = $owner !== '' && af_is_addon_enabled($owner) ? af_get_addon_bootstrap_path($owner) : null;
    if ($bootstrap && is_file($bootstrap)) {
        af_xmlhttp_call_addon($owner);
        if (function_exists($handler) || ($owner === 'advancedalertsandmentions' && function_exists('af_aam_xmlhttp'))) {
            return;
        }
    }

    if (function_exists('xmlhttp_error')) {
        xmlhttp_error($lang->error_nopermission ?? 'This action is unavailable.');
    }
}

/** null means legacy/native dispatch; an empty string means an invalid explicit target. */
function af_xmlhttp_route_owner(string $action, string $requestedAddon = ''): ?string
{
    if ($action === AF_POST_SYNC_ACTION) {
        return AF_PLUGIN_ID;
    }
    if ($action !== 'af_addon_api' && !str_starts_with($action, 'af_')) {
        return null;
    }

    $owners = [];
    foreach (af_discover_addons() as $manifest) {
        $id = (string)$manifest['id'];
        if ($action === 'af_addon_api') {
            if ($id === $requestedAddon && preg_match('/\A[a-z0-9_]+\z/D', $requestedAddon)) {
                return !empty($manifest['xmlhttp_addon_api']) ? $id : null;
            }
        } elseif (in_array($action, (array)($manifest['xmlhttp_actions'] ?? []), true)) {
            $owners[] = $id;
        }
    }
    if ($action === 'af_addon_api') {
        return '';
    }
    return count($owners) === 1 ? $owners[0] : null;
}

/**
 * Подключает bootstrap аддона и вызывает его xmlhttp-хендлер.
 * Если аддон не включён — ничего не делает.
 */
function af_xmlhttp_call_addon(string $id): void
{
    // ВАЖНО: никаких fatals — если чего-то нет, просто выходим
    if (!function_exists('af_discover_addons')) {
        return;
    }

    // аддон должен быть включён через AF settings
    if (function_exists('af_is_addon_enabled')) {
        if (!af_is_addon_enabled($id)) {
            return;
        }
    } else {
        // fallback, если вдруг helper не объявлен
        global $mybb;
        if (empty($mybb->settings['af_'.$id.'_enabled']) || (string)$mybb->settings['af_'.$id.'_enabled'] !== '1') {
            return;
        }
    }

    $bootstrap = af_get_addon_bootstrap_path($id);
    if (!$bootstrap || !is_file($bootstrap)) {
        return;
    }

    require_once $bootstrap;

    // Канонический контракт: аддон может объявить af_{id}_xmlhttp()
    $fn = 'af_'.$id.'_xmlhttp';
    if (function_exists($fn)) {
        $fn(); // обычно внутри будет JSON + exit
        return;
    }

    // Fallback именно для AAM (если ты оставила старую точку входа)
    if ($id === 'advancedalertsandmentions') {
        if (function_exists('af_aam_xmlhttp')) {
            af_aam_xmlhttp();
            return;
        }
    }
}

/**
 * Находит абсолютный путь до bootstrap-файла аддона по его id.
 */
function af_get_addon_bootstrap_path(string $id): ?string
{
    $id = preg_replace('~[^a-z0-9_]+~i', '', $id);
    if ($id === '') {
        return null;
    }

    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        if (empty($meta['id']) || (string)$meta['id'] !== $id) {
            continue;
        }

        // meta может хранить:
        // - path (абсолютный путь до папки аддона)
        // - bootstrap (имя файла или абсолютный путь)
        $bootstrap = $meta['bootstrap'] ?? '';
        $path      = $meta['path'] ?? '';

        if (!is_string($bootstrap) || $bootstrap === '') {
            return null;
        }

        // Абсолютный путь?
        if (isset($bootstrap[0]) && ($bootstrap[0] === '/' || preg_match('~^[A-Za-z]:[\\\\/]~', $bootstrap))) {
            return $bootstrap;
        }

        // Если есть meta['path'] — клеим к нему
        if (is_string($path) && $path !== '') {
            return rtrim($path, '/\\') . '/' . ltrim($bootstrap, '/\\');
        }

        // Последний fallback: стандартная структура AF
        return rtrim(AF_ADDONS, '/\\') . '/' . $id . '/' . ltrim($bootstrap, '/\\');
    }

    return null;
}
/* =================== AUTO TEMPLATES SYNC =================== */

/**
 * Синхронизирует шаблоны ВСЕХ аддонов (templates/*.html) в master templates (sid=-2).
 * Вызывается на activate(force=true). В рантайме — через af_maybe_sync_templates_runtime().
 */
function af_sync_all_addon_templates(bool $force = false, array $skip = []): void
{
    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        if (in_array($meta['id'], $skip, true)) continue;
        af_sync_addon_templates($meta, $force);
    }
}

/**
 * Рантайм-проверка: если набор templates-файлов поменялся (mtime/size) — пересинхронизируем.
 * Чтобы не “жевать диск” каждый хит — используем сигнатуру в кэше.
 */
function af_maybe_sync_templates_runtime(): void
{
    if (!empty($GLOBALS['af_templates_synced_runtime'])) {
        return;
    }
    $GLOBALS['af_templates_synced_runtime'] = true;

    // не в админке и не в xmlhttp
    if (defined('IN_ADMINCP')) return;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'xmlhttp.php') return;

    $sigNow = af_templates_signature_for_enabled_addons();
    if ($sigNow === '') return;

    $sigFile = AF_CACHE.'templates_sig.txt';
    $sigOld  = is_file($sigFile) ? (string)@file_get_contents($sigFile) : '';

    // форсим если стоит needs_refresh
    $needsRefresh = false;
    $nrFile = AF_CACHE.'needs_refresh.txt';
    if (is_file($nrFile)) {
        $needsRefresh = trim((string)@file_get_contents($nrFile)) === '1';
    }

    if (!$needsRefresh && $sigOld === $sigNow) {
        return;
    }

    // пересинк только включённых аддонов (достаточно для рантайма)
    $addons = af_discover_addons();
    foreach ($addons as $meta) {
        $id = $meta['id'] ?? '';
        if ($id === '' || !af_is_addon_enabled($id)) continue;
        af_sync_addon_templates($meta, true);
    }

    @file_put_contents($sigFile, $sigNow, LOCK_EX);
    @file_put_contents($nrFile, '0', LOCK_EX);
}

/**
 * Сигнатура templates по ВКЛЮЧЁННЫМ аддонам: учитываем mtime+size всех templates/*.html.
 */
function af_templates_signature_for_enabled_addons(): string
{
    $addons = af_discover_addons();
    $parts  = [];

    foreach ($addons as $meta) {
        $id = $meta['id'] ?? '';
        if ($id === '' || !af_is_addon_enabled($id)) continue;

        $files = af_addon_template_files((string)($meta['path'] ?? ''));
        foreach ($files as $f) {
            $mt = @filemtime($f) ?: 0;
            $sz = @filesize($f) ?: 0;
            $parts[] = $id.'|'.basename($f).'|'.$mt.'|'.$sz;
        }
    }

    if (!$parts) return '';
    return sha1(implode(';', $parts));
}

function af_addon_template_files(string $path): array
{
    if ($path === '') {
        return [];
    }
    return $GLOBALS['af_template_files'][$path] ??= (glob(rtrim($path, '/\\') . '/templates/*.html') ?: []);
}

/**
 * Синхронизирует шаблоны ОДНОГО аддона:
 * - читает все templates/*.html
 * - парсит блоки <!-- TEMPLATE: name --> ... 
 * - кладёт в mybb_templates (sid=-2)
 */
function af_sync_addon_templates(array $meta, bool $force = false): void
{
    if (empty($meta['id']) || empty($meta['path'])) {
        return;
    }

    $files = af_addon_template_files((string)$meta['path']);

    foreach ($files as $file) {
        $raw = (string)@file_get_contents($file);
        if ($raw === '') continue;

        $tpls = af_parse_templates_bundle($raw);
        foreach ($tpls as $title => $html) {
            af_upsert_master_template($title, $html, $force);
        }
    }
}

/**
 * Парсер “бандла” шаблонов:
 * <!-- TEMPLATE: some_name -->
 * html...
 * <!-- TEMPLATE: other_name -->
 * html...
 */
function af_parse_templates_bundle(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    $raw = str_replace("\r", "\n", $raw);

    $out = [];
    $re  = '~<!--\s*TEMPLATE:\s*([a-zA-Z0-9_\-\.]+)\s*-->\s*(.*?)(?=(?:<!--\s*TEMPLATE:)|\z)~s';
    if (preg_match_all($re, $raw, $m, PREG_SET_ORDER)) {
        foreach ($m as $one) {
            $name = trim((string)$one[1]);
            $html = (string)$one[2];
            $html = preg_replace("~\n{3,}~", "\n\n", $html);
            $out[$name] = trim($html);
        }
    }
    return $out;
}

/**
 * Upsert шаблона в master set (sid=-2) с дедупликацией.
 */
function af_upsert_master_template(string $title, string $html, bool $force = false): void
{
    global $db;

    $title = trim($title);
    if ($title === '') return;

    // MyBB любит title без пробелов/экзотики
    $titleNorm = preg_replace('~[^a-zA-Z0-9_\-\.]+~', '_', $title);

    $sid = -2;

    $tEsc = $db->escape_string($titleNorm);
    $q = $db->simple_select('templates', 'tid,template', "title='{$tEsc}' AND sid='{$sid}'", ['order_by'=>'tid','order_dir'=>'asc']);
    $rows = [];
    while ($r = $db->fetch_array($q)) {
        $rows[] = $r;
    }

    // дедуп
    if (count($rows) > 1) {
        $keep = (int)$rows[0]['tid'];
        $kill = [];
        for ($i=1; $i<count($rows); $i++) $kill[] = (int)$rows[$i]['tid'];
        if ($kill) {
            $db->delete_query('templates', "tid IN (".implode(',', $kill).")");
        }
        // оставляем $keep
        $rows = [ $rows[0] ];
        $rows[0]['tid'] = $keep;
    }

    $payload = [
        'title'    => $tEsc,
        'template' => $db->escape_string($html),
        'sid'      => $sid,
        'version'  => '1800',
        'dateline' => TIME_NOW,
    ];

    if (!$rows) {
        $db->insert_query('templates', $payload);
        return;
    }

    $tid = (int)$rows[0]['tid'];
    if (!$force) {
        $cur = (string)$rows[0]['template'];
        if ($cur === (string)$html) {
            return;
        }
    }

    $db->update_query('templates', $payload, "tid='{$tid}'");
}


/* =================== AUTO ASSETS INJECTION =================== */

/**
 * Вклеивает CSS/JS включённых аддонов в HTML один раз.
 */
function af_inject_enabled_addon_assets(string $page): string
{
    // уже вклеивали
    if (strpos($page, '<!--af_assets_done-->') !== false) {
        return $page;
    }

    if (af_should_skip_assets_injection($page)) {
        return $page;
    }

    $assets = af_collect_enabled_addon_assets();
    $css = $assets['css'] ?? [];
    $js  = $assets['js']  ?? [];

    if (!$css && !$js) {
        // всё равно ставим маркер, чтобы не проверять второй раз
        return $page . "\n<!--af_assets_done-->";
    }

    $tags = af_assets_build_tags($assets, $page);
    if ($tags === '') {
        return $page . "\n<!--af_assets_done-->";
    }

    af_assets_inject_headerinclude($assets);

    $page = af_inject_into_head($page, $tags);

    // маркер
    $page .= "\n<!--af_assets_done-->";

    return $page;
}

/**
 * Контекст Asset Manager.
 */
function af_assets_init_context(): array
{
    global $mybb;

    static $ctx = null;
    if (is_array($ctx)) {
        return $ctx;
    }

    $script = (string)(defined('THIS_SCRIPT') ? THIS_SCRIPT : basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    $self   = strtolower((string)($_SERVER['PHP_SELF'] ?? ''));
    $uri    = strtolower((string)($_SERVER['REQUEST_URI'] ?? ''));

    $isAdmin = (defined('IN_ADMINCP') && IN_ADMINCP)
        || (defined('ADMIN_CP') && ADMIN_CP)
        || (strpos($self, '/admin/') !== false)
        || (strpos($uri, '/admin/') !== false)
        || ($script === 'index.php' && (strpos($self, '/admin/index.php') !== false || strpos($uri, '/admin/index.php') !== false));

    $isAjax = false;
    if (defined('IN_MYBB') && isset($mybb) && is_object($mybb)) {
        $isAjax = ((int)$mybb->get_input('ajax', MyBB::INPUT_INT) === 1);
    } elseif (isset($_REQUEST['ajax'])) {
        $isAjax = ((int)$_REQUEST['ajax'] === 1);
    }

    $ctx = [
        'is_admincp' => $isAdmin,
        'script'     => $script,
        'is_ajax'    => $isAjax,
        'bburl'      => rtrim((string)($mybb->settings['bburl'] ?? ''), '/'),
    ];

    return $ctx;
}

/**
 * Resolves immutable request facts used by all frontend permission decisions.
 * Late facts derived from rendered HTML must be passed separately to the
 * permission API and are never stored in this request-local context.
 */
function af_frontend_request_context(): array
{
    global $mybb;

    static $context = null;
    if (is_array($context)) {
        return $context;
    }

    $script = af_normalize_script_name((string)(defined('THIS_SCRIPT')
        ? THIS_SCRIPT
        : ($_SERVER['SCRIPT_NAME'] ?? '')));
    $self = strtolower(str_replace('\\', '/', (string)($_SERVER['PHP_SELF'] ?? '')));
    $uri = strtolower((string)($_SERVER['REQUEST_URI'] ?? ''));
    $admin = (defined('IN_ADMINCP') && IN_ADMINCP)
        || (defined('ADMIN_CP') && ADMIN_CP)
        || strpos($self, '/admin/') !== false
        || strpos($uri, '/admin/') !== false;
    $xmlhttp = $script === 'xmlhttp.php';

    $input = [];
    if (isset($mybb) && is_object($mybb) && isset($mybb->input) && is_array($mybb->input)) {
        $input = $mybb->input;
    } elseif (is_array($_REQUEST ?? null)) {
        $input = $_REQUEST;
    }

    $action = strtolower(trim((string)($input['action'] ?? '')));
    $ajax = af_is_ajax_request() || (int)($input['ajax'] ?? 0) === 1;
    $acceptsJson = strpos(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json') !== false;

    $context = [
        'script' => $script,
        'action' => $action,
        'fid' => max(0, (int)($input['fid'] ?? 0)),
        'tid' => max(0, (int)($input['tid'] ?? 0)),
        'ajax' => $ajax,
        'method' => strtoupper(trim((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))) ?: 'GET',
        'admin' => $admin,
        'xmlhttp' => $xmlhttp,
        'response_capabilities' => [
            'html' => !$ajax && !$xmlhttp,
            'json' => $ajax || $xmlhttp || $acceptsJson,
            'late_response_facts' => !$admin && !$xmlhttp,
        ],
    ];

    return $context;
}

function af_asset_clean_path(string $urlOrPath): string
{
    $urlOrPath = trim($urlOrPath);
    if ($urlOrPath === '') {
        return '';
    }

    $urlOrPath = str_replace('\\', '/', $urlOrPath);
    $path = (string)parse_url($urlOrPath, PHP_URL_PATH);
    if ($path === '') {
        $path = $urlOrPath;
    }

    $ctx = af_assets_init_context();
    $bburl = (string)($ctx['bburl'] ?? '');
    if ($bburl !== '' && strpos($urlOrPath, $bburl) === 0) {
        $path = substr($urlOrPath, strlen($bburl));
    }

    if ($path === '') {
        return '';
    }

    $path = '/'.ltrim($path, '/');
    $path = preg_replace('~/+~', '/', $path);
    return $path;
}

function af_asset_build_url(string $cleanPath, array $opts = []): string
{
    $cleanPath = af_asset_clean_path($cleanPath);
    if ($cleanPath === '') {
        return '';
    }

    $ctx = af_assets_init_context();
    $bburl = (string)($ctx['bburl'] ?? '');

    $absPath = rtrim((string)MYBB_ROOT, '/\\') . $cleanPath;
    $buster = @filemtime($absPath);
    if (!$buster) {
        $buster = trim((string)($opts['version'] ?? ''));
    }
    if ($buster === '' || $buster === null) {
        $buster = TIME_NOW;
    }

    $url = ($bburl !== '' ? $bburl : '') . $cleanPath;
    return $url . '?v=' . rawurlencode((string)$buster);
}

function af_normalize_script_name(string $script): string
{
    $script = strtolower(trim($script));
    if ($script === '') {
        return '';
    }

    return basename(str_replace('\\', '/', $script));
}

function af_current_script_name_from_this_script(): string
{
    if (!defined('THIS_SCRIPT')) {
        return '';
    }

    return af_normalize_script_name((string)THIS_SCRIPT);
}

function af_parse_assets_blacklist_conditions(string $raw): array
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
                foreach (explode('&', $query) as $part) {
                    $part = trim((string)$part);
                    if ($part === '') {
                        continue;
                    }

                    $eqPos = strpos($part, '=');
                    if ($eqPos === false) {
                        continue;
                    }

                    $k = strtolower(trim(substr($part, 0, $eqPos)));
                    $v = strtolower(trim(substr($part, $eqPos + 1)));
                    if ($k === 'action') {
                        $action = $v;
                        break;
                    }
                }
            }
        }

        if ($script === '') {
            continue;
        }

        $out[] = ['script' => basename(str_replace('\\', '/', $script)), 'action' => $action];
    }

    return $out;
}

function af_setting_blacklist_disabled_for_current_page(string $settingName, string $defaultRaw = '', string $script = ''): bool
{
    global $mybb;

    $script = af_normalize_script_name($script);
    if ($script === '') {
        $script = af_current_script_name_from_this_script();
    }
    if ($script === '') {
        $script = af_normalize_script_name((string)basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    }
    if ($script === '') {
        return false;
    }

    $raw = trim((string)($mybb->settings[$settingName] ?? ''));
    if ($raw === '') {
        $raw = trim($defaultRaw);
    }
    if ($raw === '') {
        return false;
    }

    $action = strtolower((string)($mybb->input['action'] ?? ''));
    $conditions = af_parse_assets_blacklist_conditions($raw);
    foreach ($conditions as $cond) {
        $condScript = strtolower((string)($cond['script'] ?? ''));
        if ($condScript === '' || $condScript !== $script) {
            continue;
        }

        $condAction = strtolower((string)($cond['action'] ?? ''));
        if ($condAction === '' || $condAction === $action) {
            return true;
        }
    }

    return false;
}

function af_is_blacklisted(string $addonId, string $script = ''): bool
{
    $addonId = strtolower(trim($addonId));
    if ($addonId === '') {
        return false;
    }

    $settings = [
        'af_' . $addonId . '_assets_blacklist',
        'af_' . $addonId . '_disable_on',
    ];

    // Backward compatibility: legacy setting keys in old addons.
    $legacySettingsByAddon = [
        'advancedprofilefields' => ['af_apf_assets_blacklist'],
        'advancedthreadfields' => ['af_atf_assets_blacklist'],
        'charactersheets' => ['af_cs_assets_blacklist'],
    ];
    foreach (($legacySettingsByAddon[$addonId] ?? []) as $legacySettingName) {
        $settings[] = (string)$legacySettingName;
    }

    $defaultBySetting = [
        'af_advancededitor_disable_on' => "index.php\nforumdisplay.php\npostsactivity.php\nusercp.php\nuserlist.php\nsearch.php\ngallery.php",
    ];

    foreach ($settings as $settingName) {
        $defaultRaw = $defaultBySetting[$settingName] ?? '';
        if (af_setting_blacklist_disabled_for_current_page($settingName, $defaultRaw, $script)) {
            return true;
        }
    }

    return false;
}

function af_asset_is_admin_only(string $cleanPath): bool
{
    $cleanPath = af_asset_clean_path($cleanPath);
    if ($cleanPath === '') {
        return false;
    }

    if (preg_match('~/(?:admin)(?:/|$)~i', $cleanPath)) {
        return true;
    }

    $file = strtolower((string)pathinfo($cleanPath, PATHINFO_FILENAME));
    if (preg_match('~(?:^|[._-])admin(?:[._-]|$)~i', $file)) {
        return true;
    }

    $patterns = [
        '~/(?:acp|admincp)/~i',
        '~/(?:assets|js|css)/.*(?:^|[._-])admin(?:[._-]|$)~i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $cleanPath)) {
            return true;
        }
    }

    return false;
}

function af_resolve_af_addon_css_from_clean_path(string $cleanPath): array
{
    $cleanPath = af_asset_clean_path($cleanPath);
    if ($cleanPath === '') {
        return [];
    }

    if (preg_match(
        '~^/inc/plugins/' . preg_quote(AF_PLUGIN_ID, '~') . '/addons/([^/]+)/(.+?\.css)$~i',
        $cleanPath,
        $m
    )) {
        return [
            'addon_id'   => strtolower((string)$m[1]),
            'file_rel'   => ltrim((string)$m[2], '/'),
            'clean_path' => $cleanPath,
        ];
    }

    return [];
}

function af_resolve_af_addon_css_delivery_context(string $cleanPath): array
{
    $resolved = af_resolve_af_addon_css_from_clean_path($cleanPath);
    if (!$resolved) {
        return [
            'is_af_addon_css' => false,
            'allow_file'      => true,
            'decision'        => [],
        ];
    }

    // Vendor stylesheets with relative binary assets must stay at their
    // canonical URL.  Treating them as theme-managed CSS makes the global
    // normalizer remove the link in Theme mode and would also resolve
    // ../webfonts against /cache/themes/... if they were bundled.
    if (
        (string)$resolved['addon_id'] === 'advancedfontawesome'
        && strpos((string)$resolved['file_rel'], 'assets/font-awesome-6/css/') === 0
    ) {
        return [
            'is_af_addon_css' => false,
            'is_vendor_runtime_css' => true,
            'addon_id' => (string)$resolved['addon_id'],
            'file_rel' => (string)$resolved['file_rel'],
            'clean_path' => (string)$resolved['clean_path'],
            'decision' => [
                'mode' => 'file', 'include_file' => true,
                'use_theme_stylesheet' => false, 'reason' => 'vendor_runtime_css',
            ],
            'allow_file' => true,
        ];
    }

    $decision = af_theme_stylesheet_delivery_decision(
        (string)$resolved['addon_id'],
        (string)$resolved['file_rel']
    );

    return [
        'is_af_addon_css' => true,
        'addon_id'        => (string)$resolved['addon_id'],
        'file_rel'        => (string)$resolved['file_rel'],
        'clean_path'      => (string)$resolved['clean_path'],
        'decision'        => $decision,
        'allow_file'      => !empty($decision['include_file']),
    ];
}

function af_css_file_asset_allowed_by_theme_mode(string $cleanPath): bool
{
    $ctx = af_assets_init_context();

    // В админке не режем фронтовые file-css через этот механизм
    if (!empty($ctx['is_admincp'])) {
        return true;
    }

    $info = af_resolve_af_addon_css_delivery_context($cleanPath);
    if (empty($info['is_af_addon_css'])) {
        return true;
    }

    return !empty($info['allow_file']);
}

function af_prune_queued_css_by_theme_mode(): void
{
    if (
        empty($GLOBALS['af_assets_queue']['css']) ||
        !is_array($GLOBALS['af_assets_queue']['css'])
    ) {
        return;
    }

    foreach ($GLOBALS['af_assets_queue']['css'] as $assetKey => $href) {
        $cleanPath = af_asset_clean_path((string)$href);
        if ($cleanPath === '') {
            $cleanPath = af_asset_clean_path((string)$assetKey);
        }
        if ($cleanPath === '') {
            continue;
        }

        if (!af_css_file_asset_allowed_by_theme_mode($cleanPath)) {
            unset($GLOBALS['af_assets_queue']['css'][$assetKey]);
        }
    }
}

function af_add_js_once(string $urlOrPath, array $meta = []): void
{
    af_add_asset_once('js', $urlOrPath, $meta);
}

function af_add_css_once(string $urlOrPath, array $meta = []): void
{
    af_add_asset_once('css', $urlOrPath, $meta);
}

function af_add_asset_once(string $type, string $urlOrPath, array $meta = []): void
{
    $rawUrl = trim((string)($meta['raw_url'] ?? ''));
    $cleanPath = af_asset_clean_path($urlOrPath);

    if ((($rawUrl === '') && ($cleanPath === '')) || ($type !== 'js' && $type !== 'css')) {
        return;
    }

    $ctx = af_assets_init_context();
    $scope = strtolower((string)($meta['scope'] ?? 'both'));

    if ($scope === 'admin' && empty($ctx['is_admincp'])) {
        return;
    }
    if ($scope === 'front' && !empty($ctx['is_admincp'])) {
        return;
    }

    if (empty($ctx['is_admincp']) && af_asset_is_admin_only($cleanPath)) {
        return;
    }

    // ЖЁСТКИЙ ЦЕНТРАЛЬНЫЙ GATE:
    // если это CSS-файл AF-аддона и для него режим theme/auto запрещает file delivery,
    // не даём вообще положить его в очередь.
    if ($type === 'css') {
        $candidatePath = $cleanPath;
        if ($candidatePath === '' && $rawUrl !== '') {
            $candidatePath = af_asset_clean_path($rawUrl);
        }

        if ($candidatePath !== '' && !af_css_file_asset_allowed_by_theme_mode($candidatePath)) {
            return;
        }
    }

    if (!isset($GLOBALS['af_assets_loaded']) || !is_array($GLOBALS['af_assets_loaded'])) {
        $GLOBALS['af_assets_loaded'] = ['js' => [], 'css' => []];
    }

    $assetKey = $rawUrl !== '' ? 'raw:' . $rawUrl : $cleanPath;
    if (!empty($GLOBALS['af_assets_loaded'][$type][$assetKey])) {
        return;
    }
    $GLOBALS['af_assets_loaded'][$type][$assetKey] = true;

    if (!isset($GLOBALS['af_assets_queue']) || !is_array($GLOBALS['af_assets_queue'])) {
        $GLOBALS['af_assets_queue'] = ['js' => [], 'css' => []];
    }

    $url = $rawUrl !== '' ? $rawUrl : af_asset_build_url($cleanPath, $meta);
    if ($url === '') {
        return;
    }

    $GLOBALS['af_assets_queue'][$type][$assetKey] = $url;
}

function af_assets_build_tags(array $assets = [], string $page = ''): string
{
    $queueCss = $GLOBALS['af_assets_queue']['css'] ?? [];
    $queueJs  = $GLOBALS['af_assets_queue']['js'] ?? [];

    $tags = "\n<!--af_assets_begin-->\n";

    foreach ($queueCss as $cleanPath => $href) {
        if (!empty($page) && stripos($page, (string)$cleanPath) !== false) continue;
        $tags .= '<link rel="stylesheet" type="text/css" href="'.htmlspecialchars_uni((string)$href).'" />'."\n";
    }
    foreach ($queueJs as $cleanPath => $src) {
        if (!empty($page) && stripos($page, (string)$cleanPath) !== false) continue;
        $tags .= '<script type="text/javascript" src="'.htmlspecialchars_uni((string)$src).'" defer></script>'."\n";
    }

    $tags .= "<!--af_assets_end-->\n";

    if ($tags === "\n<!--af_assets_begin-->\n<!--af_assets_end-->\n") {
        return '';
    }

    return $tags;
}

function af_assets_inject_headerinclude(array $assets): void
{
    global $headerinclude;

    $tags = af_assets_build_tags($assets);
    if ($tags === '') {
        return;
    }

    if (!is_string($headerinclude)) {
        $headerinclude = '';
    }

    if (strpos($headerinclude, '<!--af_assets_begin-->') !== false) {
        return;
    }

    $headerinclude .= "\n" . $tags;
}

/**
 * Страховка: если страница пришла вообще без rel="stylesheet", а $stylesheets есть —
 * вклеиваем $stylesheets в head.
 */
function af_inject_core_stylesheets_if_missing(string $page): string
{
    if (defined('IN_ADMINCP')) return $page;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'xmlhttp.php') return $page;

    // если уже есть хотя бы один stylesheet — не трогаем
    if (stripos($page, 'rel="stylesheet"') !== false || stripos($page, "rel='stylesheet'") !== false) {
        return $page;
    }

    global $stylesheets;
    if (empty($stylesheets) || !is_string($stylesheets)) {
        return $page;
    }

    // не дублим
    if (strpos($page, '<!--af_core_stylesheets_rescue-->') !== false) {
        return $page;
    }

    $tags = "\n<!--af_core_stylesheets_rescue-->\n".$stylesheets."\n";

    return af_inject_into_head($page, $tags);
}

function af_current_theme_tid(): int
{
    $theme = $GLOBALS['theme'] ?? null;
    if (is_array($theme)) {
        $tid = (int)($theme['tid'] ?? 0);
        if ($tid > 0) {
            return $tid;
        }
    }
    global $mybb, $db;
    // MyBB resolves a member's selected theme into $mybb->user['style'] before
    // every front-end page.  Asset collection can run before the global
    // $theme array is populated, so falling straight back to the board default
    // routed members with a custom theme through the wrong bundle.
    $userTid = (int)($mybb->user['style'] ?? 0);
    if ($userTid > 0) {
        return $userTid;
    }
    $tid = (int)($mybb->settings['theme'] ?? 1);
    if ($tid > 1) {
        return $tid;
    }
    $q = $db->simple_select('themes', 'tid', "tid > 1", ['order_by' => 'tid', 'order_dir' => 'asc', 'limit' => 1]);
    $fallback = (int)$db->fetch_field($q, 'tid');
    return $fallback > 1 ? $fallback : 1;
}

/** Canonical source identity shared by discovery, bundle writing and lookup. */
function af_theme_stylesheet_canonical_source_file(string $addonId, string $file): string
{
    $addonId = strtolower(trim($addonId));
    $file = str_replace('\\', '/', trim($file));
    $file = preg_replace('~(?:^|/)\./~', '/', $file) ?? $file;
    $file = ltrim($file, '/');
    $prefix = 'inc/plugins/'.strtolower(AF_PLUGIN_ID).'/addons/'.$addonId.'/';
    if ($addonId !== '' && strpos(strtolower($file), $prefix) === 0) {
        $file = substr($file, strlen($prefix));
    }
    $parts = [];
    foreach (explode('/', $file) as $part) {
        if ($part === '' || $part === '.') continue;
        if ($part === '..') { array_pop($parts); continue; }
        $parts[] = $part;
    }
    return strtolower(implode('/', $parts));
}

function af_get_theme_inheritance_tids(?int $startTid = null): array
{
    global $db;

    $startTid = ($startTid !== null && $startTid > 0) ? (int)$startTid : af_current_theme_tid();
    if ($startTid <= 0) {
        $startTid = 1;
    }

    if (isset($GLOBALS['af_stylesheet_delivery_lookup']['inheritance'][$startTid])) {
        return $GLOBALS['af_stylesheet_delivery_lookup']['inheritance'][$startTid];
    }
    $out = [];
    $seen = [];
    $tid = $startTid;
    $guard = 0;

    while ($tid > 0 && empty($seen[$tid]) && $guard < 20) {
        $seen[$tid] = true;
        $out[] = $tid;

        $q = $db->simple_select('themes', 'pid', "tid='".(int)$tid."'", ['limit' => 1]);
        $pid = (int)$db->fetch_field($q, 'pid');

        if ($pid <= 0 || $pid === $tid) {
            break;
        }

        $tid = $pid;
        $guard++;
    }

    if (isset($GLOBALS['af_stylesheet_delivery_lookup'])) {
        $GLOBALS['af_stylesheet_delivery_lookup']['inheritance'][$startTid] = $out;
    }
    return $out;
}

/** During output, load registry rows once for the whole inheritance chain. */
function af_stylesheet_registry_read(array $themeTids, string $addonId = ''): array
{
    global $db;
    $themeIn = implode(',', array_map('intval', $themeTids));
    $cacheable = isset($GLOBALS['af_stylesheet_delivery_lookup']);
    if ($cacheable && isset($GLOBALS['af_stylesheet_delivery_lookup']['registry'][$themeIn])) {
        $rows = $GLOBALS['af_stylesheet_delivery_lookup']['registry'][$themeIn];
    } else {
        $where = "theme_tid IN ({$themeIn})";
        if (!$cacheable && $addonId !== '') {
            $where .= " AND addon_id='" . $db->escape_string($addonId) . "'";
        }
        $rows = [];
        $query = $db->simple_select(AF_THEME_STYLESHEETS_TABLE, '*', $where);
        while ($row = $db->fetch_array($query)) {
            $rows[] = $row;
        }
        if ($cacheable) {
            $GLOBALS['af_stylesheet_delivery_lookup']['registry'][$themeIn] = $rows;
        }
    }
    if ($addonId !== '') {
        return array_filter($rows, static fn(array $row): bool => strcasecmp((string)$row['addon_id'], $addonId) === 0);
    }
    return $rows;
}

function af_find_theme_stylesheet_registry_states_for_file(string $addonId, string $fileRel, array $themeTids = []): array
{
    $addonId = trim($addonId);
    $fileRel = ltrim(str_replace('\\', '/', trim($fileRel)), '/');

    if ($addonId === '' || $fileRel === '') {
        return [];
    }

    $themeTids = array_values(array_unique(array_filter(array_map('intval', $themeTids))));
    if (!$themeTids) {
        $themeTids = af_get_theme_inheritance_tids();
    }

    $themeOrder = array_flip($themeTids);

    $targetBase = af_theme_stylesheet_base_from_rel($fileRel);
    $targetLogicalId = $addonId . '__' . $targetBase;
    $targetBasename = strtolower((string)basename($fileRel));

    $matches = [];

    foreach (af_stylesheet_registry_read($themeTids, $addonId) as $row) {
        $rowThemeTid = (int)($row['theme_tid'] ?? 0);
        $rowSource = ltrim(str_replace('\\', '/', (string)($row['source_file'] ?? '')), '/');
        $rowLogical = (string)($row['logical_id'] ?? '');

        $score = -1;

        if ($rowSource !== '' && strtolower($rowSource) === strtolower($fileRel)) {
            $score = 1000;
        } elseif ($rowLogical !== '' && $rowLogical === $targetLogicalId) {
            $score = 900;
        } elseif ($rowSource !== '' && strtolower((string)basename($rowSource)) === $targetBasename) {
            $score = 700;
        } elseif ($rowSource !== '' && af_theme_stylesheet_base_from_rel($rowSource) === $targetBase) {
            $score = 500;
        }

        if ($score < 0) {
            continue;
        }

        $depth = $themeOrder[$rowThemeTid] ?? 99;

        $mode = strtolower((string)($row['delivery_mode'] ?? 'auto'));
        if (!in_array($mode, ['file', 'theme', 'auto'], true)) {
            $mode = 'auto';
        }

        // Чем ближе тема в цепочке наследования — тем приоритетнее
        $score -= ($depth * 25);

        // Небольшой приоритет для theme/auto над file
        if ($mode === 'theme') {
            $score += 30;
        } elseif ($mode === 'auto') {
            $score += 15;
        }

        if ((int)($row['is_integrated'] ?? 0) === 1) {
            $score += 10;
        }
        if ((int)($row['stylesheet_sid'] ?? 0) > 0) {
            $score += 5;
        }

        $matches[] = [
            'row' => $row,
            'score' => $score,
            'depth' => $depth,
        ];
    }

    usort($matches, static function (array $a, array $b): int {
        if ($a['score'] === $b['score']) {
            return $a['depth'] <=> $b['depth'];
        }
        return $b['score'] <=> $a['score'];
    });

    return array_map(static function (array $item): array {
        return (array)$item['row'];
    }, $matches);
}

function af_find_theme_stylesheet_registry_state_for_file(string $addonId, string $fileRel, int $themeTid): array
{
    $states = af_find_theme_stylesheet_registry_states_for_file($addonId, $fileRel, af_get_theme_inheritance_tids($themeTid));
    return $states ? (array)$states[0] : [];
}

function af_find_css_candidate_for_file(string $addonId, string $fileRel): array
{
    static $exactMap = null;
    static $basenameMap = null;
    static $baseMap = null;

    $addonId = strtolower(trim($addonId));
    $fileRel = ltrim(str_replace('\\', '/', trim($fileRel)), '/');

    if ($addonId === '' || $fileRel === '') {
        return [];
    }

    if ($exactMap === null || $basenameMap === null || $baseMap === null) {
        $exactMap = [];
        $basenameMap = [];
        $baseMap = [];

        $candidates = af_discover_addon_css_candidates();
        foreach ($candidates as $candidate) {
            $cid = strtolower(trim((string)($candidate['addon_id'] ?? '')));
            $rel = ltrim(str_replace('\\', '/', trim((string)($candidate['source_file_rel'] ?? ''))), '/');

            if ($cid === '' || $rel === '') {
                continue;
            }

            $priority = ((string)($candidate['discovered_from'] ?? '') === 'manifest_theme_stylesheets') ? 2 : 1;

            $exactKey = $cid . '|' . strtolower($rel);
            $nameKey  = $cid . '|' . strtolower((string)basename($rel));
            $baseKey  = $cid . '|' . strtolower(af_theme_stylesheet_base_from_rel($rel));

            if (!isset($exactMap[$exactKey]) || (($exactMap[$exactKey]['__priority'] ?? 0) < $priority)) {
                $candidate['__priority'] = $priority;
                $exactMap[$exactKey] = $candidate;
            }

            if (!isset($basenameMap[$nameKey]) || (($basenameMap[$nameKey]['__priority'] ?? 0) < $priority)) {
                $candidate['__priority'] = $priority;
                $basenameMap[$nameKey] = $candidate;
            }

            if (!isset($baseMap[$baseKey]) || (($baseMap[$baseKey]['__priority'] ?? 0) < $priority)) {
                $candidate['__priority'] = $priority;
                $baseMap[$baseKey] = $candidate;
            }
        }
    }

    $exactKey = $addonId . '|' . strtolower($fileRel);
    if (isset($exactMap[$exactKey])) {
        return $exactMap[$exactKey];
    }

    $nameKey = $addonId . '|' . strtolower((string)basename($fileRel));
    if (isset($basenameMap[$nameKey])) {
        return $basenameMap[$nameKey];
    }

    $baseKey = $addonId . '|' . strtolower(af_theme_stylesheet_base_from_rel($fileRel));
    if (isset($baseMap[$baseKey])) {
        return $baseMap[$baseKey];
    }

    return [];
}

/** Fetch an individual stylesheet once during delivery, with the legacy name fallback. */
function af_stylesheet_delivery_row(int $themeTid, int $sid, string $name): array
{
    global $db;

    $cacheable = isset($GLOBALS['af_stylesheet_delivery_lookup']);
    $where = "tid='{$themeTid}'";
    $fields = 'sid,name,stylesheet,cachefile,attachedto';
    $row = [];
    if ($sid > 0) {
        if ($cacheable && isset($GLOBALS['af_stylesheet_delivery_lookup']['sid'][$themeTid][$sid])) {
            $row = $GLOBALS['af_stylesheet_delivery_lookup']['sid'][$themeTid][$sid];
        } else {
            $query = $db->simple_select('themestylesheets', $fields, $where . " AND sid='{$sid}'", ['limit' => 1]);
            $row = $db->fetch_array($query) ?: [];
            if ($cacheable) {
                $GLOBALS['af_stylesheet_delivery_lookup']['sid'][$themeTid][$sid] = $row;
            }
        }
    }
    if ($row || $name === '') {
        return $row;
    }

    if ($cacheable && isset($GLOBALS['af_stylesheet_delivery_lookup']['name'][$themeTid][$name])) {
        return $GLOBALS['af_stylesheet_delivery_lookup']['name'][$themeTid][$name];
    }
    $escaped = $db->escape_string($name);
    $query = $db->simple_select('themestylesheets', $fields, $where . " AND name='{$escaped}'",
        ['order_by' => 'sid', 'order_dir' => 'asc', 'limit' => 1]);
    $row = $db->fetch_array($query) ?: [];
    if ($cacheable) {
        $GLOBALS['af_stylesheet_delivery_lookup']['name'][$themeTid][$name] = $row;
        if ($row) {
            $GLOBALS['af_stylesheet_delivery_lookup']['sid'][$themeTid][(int)$row['sid']] = $row;
        }
    }
    return $row;
}

function af_theme_stylesheet_resolve_theme_href_from_state(array $state, int $themeTid = 0): string
{
    global $mybb;

    if ($themeTid <= 0) {
        $themeTid = (int)($state['theme_tid'] ?? 0);
    }

    if ($themeTid <= 0 || !$state) {
        return '';
    }

    $sid = (int)($state['stylesheet_sid'] ?? 0);
    $themeRow = af_stylesheet_delivery_row($themeTid, $sid, trim((string)($state['stylesheet_name'] ?? '')));
    $name = trim((string)($themeRow['name'] ?? ''));
    if ($name === '') {
        return '';
    }

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    $cacheDirFs = MYBB_ROOT . 'cache/themes/theme' . $themeTid . '/';
    // The content hash, unlike TIME_NOW, changes even for two ACP saves in
    // the same second and makes browser/proxy invalidation deterministic.
    $version = substr(sha1((string)($themeRow['stylesheet'] ?? '')), 0, 16);
    $cacheReady = (string)($themeRow['cachefile'] ?? '') === $name;

    $nameMin = preg_replace('~\.css$~i', '.min.css', $name) ?? $name;
    $nameMin = trim((string)$nameMin);

    if ($cacheReady && $nameMin !== '' && is_file($cacheDirFs . $nameMin)) {
        return $bburl . '/cache/themes/theme' . $themeTid . '/' . rawurlencode($nameMin) . '?v=' . $version;
    }

    if ($cacheReady && is_file($cacheDirFs . $name)) {
        return $bburl . '/cache/themes/theme' . $themeTid . '/' . rawurlencode($name) . '?v=' . $version;
    }

    // css.php is MyBB's canonical database-backed stylesheet fallback. It
    // keeps the unified bundle usable when cache/themes is temporarily not
    // writable, rather than forcing every addon back to an external file.
    return $bburl . '/css.php?stylesheet=' . (int)$themeRow['sid'] . '&v=' . $version;
}

function af_theme_stylesheet_is_attached_to_request(string $attachedTo): bool
{
    global $mybb;

    $attachedTo = trim($attachedTo);
    if ($attachedTo === '') {
        return false;
    }

    $script = defined('THIS_SCRIPT') ? strtolower((string)THIS_SCRIPT) : '';
    $action = strtolower(trim((string)($mybb->input['action'] ?? '')));
    $tokens = preg_split('~\|~', $attachedTo) ?: [];

    foreach ($tokens as $tokenRaw) {
        $token = trim((string)$tokenRaw);
        if ($token === '') {
            continue;
        }

        if (strtolower($token) === 'global') {
            return true;
        }

        $parts = explode('?', $token, 2);
        $file = strtolower(trim((string)$parts[0]));
        $file = basename($file);
        if ($file === '') {
            continue;
        }
        if (strpos($file, '.php') === false) {
            $file .= '.php';
        }

        if ($script !== '' && $file !== $script) {
            continue;
        }

        if (!isset($parts[1]) || trim((string)$parts[1]) === '') {
            return true;
        }

        parse_str((string)$parts[1], $query);
        $neededAction = strtolower(trim((string)($query['action'] ?? '')));
        if ($neededAction === '' || $neededAction === $action) {
            return true;
        }
    }

    return false;
}

function af_theme_stylesheet_is_usable_on_current_request(array $state, int $themeTid): bool
{
    $sid = (int)($state['stylesheet_sid'] ?? 0);
    $name = trim((string)($state['stylesheet_name'] ?? ''));

    if ($sid <= 0 && $name === '') {
        return false;
    }

    $row = af_stylesheet_delivery_row($themeTid, $sid, $name);
    if (!$row) {
        return false;
    }

    return af_theme_stylesheet_is_attached_to_request((string)($row['attachedto'] ?? ''));
}

/**
 * Prove that the attached unified bundle actually carries a source file.
 *
 * Attachment alone is not sufficient: a preserved/manual or stale bundle can
 * be perfectly loadable while lacking a newly registered addon section.  In
 * that case callers must fail open to the source file rather than suppressing
 * the only copy of its CSS.
 */
function af_theme_stylesheet_bundle_contains_source(array $state, int $themeTid, string $addonId, string $fileRel): bool
{
    $addonId = strtolower(trim($addonId));
    $fileRel = af_theme_stylesheet_canonical_source_file($addonId, $fileRel);
    $candidate = af_find_css_candidate_for_file($addonId, $fileRel);
    $logicalId = (string)($candidate['logical_id'] ?? '');
    if ($themeTid <= 0 || $addonId === '' || $fileRel === '') {
        return false;
    }

    $sid = (int)($state['stylesheet_sid'] ?? 0);
    $name = trim((string)($state['stylesheet_name'] ?? ''));
    $row = af_stylesheet_delivery_row($themeTid, $sid, $name);
    if (!$row) {
        return false;
    }

    static $parsedByRow = [];
    $css = (string)($row['stylesheet'] ?? '');
    $cacheKey = $themeTid . ':' . (int)($row['sid'] ?? 0) . ':' . sha1($css);
    if (!array_key_exists($cacheKey, $parsedByRow)) {
        $parsedByRow[$cacheKey] = af_theme_stylesheet_parse_bundle($css);
    }
    $parsed = $parsedByRow[$cacheKey];
    if (empty($parsed['ok']) || empty($parsed['sections']) || !is_array($parsed['sections'])) {
        return false;
    }

    foreach ($parsed['sections'] as $section) {
        $meta = (array)($section['meta'] ?? []);
        $sectionAddon = strtolower(trim((string)($meta['addon_id'] ?? '')));
        $sectionFile = af_theme_stylesheet_canonical_source_file($sectionAddon, (string)($meta['source_file'] ?? ''));
        $sectionLogical = (string)($meta['logical_id'] ?? '');
        $identityMatches = $sectionAddon === $addonId
            && (($sectionFile !== '' && $sectionFile === $fileRel)
                || ($logicalId !== '' && $sectionLogical === $logicalId));
        // Empty CSS is still a valid, authenticated section and must not force
        // file delivery (which would make an intentional ACP empty override
        // impossible).
        if ($identityMatches) {
            return true;
        }
    }

    return false;
}

function af_theme_stylesheet_frontend_href_for_candidate(string $addonId, string $fileRel): string
{
    $decision = af_theme_stylesheet_delivery_decision($addonId, $fileRel);
    return (string)($decision['theme_href'] ?? '');
}

function af_theme_stylesheet_delivery_decision(string $addonId, string $fileRel): array
{
    $addonId = trim($addonId);
    $fileRel = ltrim(str_replace('\\', '/', trim($fileRel)), '/');

    if ($addonId === '' || $fileRel === '') {
        return [
            'mode' => 'auto',
            'state_found' => false,
            'is_integrated' => false,
            'include_file' => true,
            'use_theme_stylesheet' => false,
            'theme_href' => '', 'reason' => 'invalid_source',
        ];
    }

    $candidate = af_find_css_candidate_for_file($addonId, $fileRel);
    if (!empty($candidate['disable_theme_integration'])) {
        return ['mode' => 'file', 'state_found' => false, 'is_integrated' => false,
            'include_file' => true, 'use_theme_stylesheet' => false, 'theme_href' => '',
            'reason' => 'manifest_file_delivery'];
    }

    $currentThemeTid = af_current_theme_tid();
    $themeTids       = af_get_theme_inheritance_tids($currentThemeTid);

    $states          = af_find_theme_stylesheet_registry_states_for_file($addonId, $fileRel, $themeTids);

    if ($states) {
        foreach ($states as $state) {
            $mode = strtolower(trim((string)($state['delivery_mode'] ?? 'auto')));
            if (!in_array($mode, ['file', 'theme', 'auto'], true)) {
                $mode = 'auto';
            }

            $stateThemeTid = (int)($state['theme_tid'] ?? 0);
            $themeHref = af_theme_stylesheet_resolve_theme_href_from_state($state, $stateThemeTid);
            $themeUsable = ($themeHref !== '')
                && (af_theme_stylesheet_is_usable_on_current_request($state, $stateThemeTid) || !empty($candidate['conditional']));

            if ($mode === 'theme') {
                return [
                    'mode' => 'theme',
                    'state_found' => true,
                    'is_integrated' => $themeUsable,
                    'include_file' => !$themeUsable,
                    'use_theme_stylesheet' => $themeUsable,
                    'theme_href' => $themeHref,
                ];
            }

            if ($mode === 'file') {
                return [
                    'mode' => 'file',
                    'state_found' => true,
                    'is_integrated' => false,
                    'include_file' => true,
                    'use_theme_stylesheet' => false,
                    'theme_href' => '',
                ];
            }

            if ($mode === 'auto' && $themeUsable) {
                return [
                    'mode' => 'auto',
                    'state_found' => true,
                    'is_integrated' => true,
                    'include_file' => false,
                    'use_theme_stylesheet' => true,
                    'theme_href' => $themeHref,
                ];
            }
        }

        return [
            'mode' => 'auto',
            'state_found' => true,
            'is_integrated' => false,
            'include_file' => true,
            'use_theme_stylesheet' => false,
            'theme_href' => '',
        ];
    }

    if ($candidate) {
        $mode = strtolower(trim((string)($candidate['delivery_hint'] ?? 'auto')));
        if (!in_array($mode, ['file', 'theme', 'auto'], true)) {
            $mode = 'auto';
        }

        $names = [];
        $names[] = (string)($candidate['stylesheet_name'] ?? '');
        $names[] = af_theme_stylesheet_build_name(
            (string)$candidate['addon_id'],
            (string)$candidate['logical_id'],
            (string)$candidate['source_file_rel'],
            (string)($candidate['stylesheet_name'] ?? '')
        );
        $names[] = af_theme_stylesheet_expected_legacy_name(
            (string)$candidate['addon_id'],
            (string)$candidate['source_file_rel']
        );

        $names = array_values(array_unique(array_filter(array_map('trim', $names), static function ($v) {
            return $v !== '';
        })));

        foreach ($themeTids as $themeTid) {
            foreach ($names as $name) {
                $row = af_stylesheet_delivery_row((int)$themeTid, 0, $name);

                if (!$row) {
                    continue;
                }

                $pseudoState = [
                    'theme_tid' => $themeTid,
                    'stylesheet_sid' => (int)($row['sid'] ?? 0),
                    'stylesheet_name' => (string)($row['name'] ?? $name),
                ];

                $themeHref = af_theme_stylesheet_resolve_theme_href_from_state($pseudoState, $themeTid);
                $themeUsable = ($themeHref !== '')
                    && (af_theme_stylesheet_is_usable_on_current_request($pseudoState, $themeTid) || !empty($candidate['conditional']));

                if ($mode === 'theme') {
                    return [
                        'mode' => 'theme',
                        'state_found' => true,
                        'is_integrated' => $themeUsable,
                        'include_file' => !$themeUsable,
                        'use_theme_stylesheet' => $themeUsable,
                        'theme_href' => $themeHref,
                    ];
                }

                if ($mode === 'auto' && $themeUsable) {
                    return [
                        'mode' => 'auto',
                        'state_found' => true,
                        'is_integrated' => true,
                        'include_file' => false,
                        'use_theme_stylesheet' => true,
                        'theme_href' => $themeHref,
                    ];
                }
            }
        }

        if ($mode === 'theme') {
            return [
                'mode' => 'theme',
                'state_found' => false,
                'is_integrated' => false,
                'include_file' => false,
                'use_theme_stylesheet' => false,
                'theme_href' => '',
            ];
        }

        if ($mode === 'file') {
            return [
                'mode' => 'file',
                'state_found' => false,
                'is_integrated' => false,
                'include_file' => true,
                'use_theme_stylesheet' => false,
                'theme_href' => '',
            ];
        }
    }

    return [
        'mode' => 'auto',
        'state_found' => false,
        'is_integrated' => false,
        'include_file' => true,
        'use_theme_stylesheet' => false,
        'theme_href' => '', 'reason' => 'bundle_missing',
        'addon_id' => $addonId, 'file_rel' => af_theme_stylesheet_canonical_source_file($addonId, $fileRel),
        'current_theme_tid' => $currentThemeTid, 'inheritance_tids' => $themeTids,
        'bundle_found' => false,
    ];
}

/**
 * Собирает все css/js из assets/ у включённых аддонов.
 * URL строим от bburl.
 */
function af_collect_enabled_addon_assets(): array
{
    if (!isset($GLOBALS['af_assets_queue']) || !is_array($GLOBALS['af_assets_queue'])) {
        $GLOBALS['af_assets_queue'] = ['css' => [], 'js' => []];
    }

    $addons = af_discover_addons();

    foreach ($addons as $meta) {
        $id = $meta['id'] ?? '';
        if ($id === '' || !af_is_addon_enabled($id)) {
            continue;
        }
        if (!af_frontend_asset_allowed($meta)) {
            continue;
        }
        if (af_is_blacklisted($id)) {
            continue;
        }

        // Positive route ownership, independent of global bundle delivery.
        // File mode detaches a Theme stylesheet from MyBB, so enqueue its
        // manifest source only on routes declared by that source. Conditional
        // sources remain mounted by the provider that detects their surface.
        foreach ((array)($meta['theme_stylesheets'] ?? []) as $source) {
            if (!empty($source['conditional']) || !empty($source['exclude_autodiscovery'])) continue;
            $setting = (string)($source['enabled_setting'] ?? '');
            if ($setting !== '' && (string)($GLOBALS['mybb']->settings[$setting] ?? '0') !== '1') continue;
            if (!af_theme_stylesheet_is_attached_to_request(af_build_theme_stylesheet_attach_string(
                af_normalize_theme_stylesheet_attach($source['attach'] ?? [])
            ))) continue;
            $file = ltrim(str_replace('\\', '/', (string)($source['file'] ?? '')), '/');
            if ($file === '') continue;
            $delivery = af_theme_stylesheet_delivery_decision((string)$id, $file);
            if (empty($delivery['include_file']) || !is_file($meta['path'].'/'.$file)) continue;
            af_add_css_once('/inc/plugins/' . AF_PLUGIN_ID . '/addons/' . $id . '/' . $file,
                ['scope' => 'front', 'version' => (string)($meta['version'] ?? '')]);
        }

        $manifestAssets = $meta['assets'] ?? null;
        if (is_array($manifestAssets)) {
            $version = (string)($meta['version'] ?? '');

            foreach (['front' => 'front', 'admin' => 'admin', 'both' => 'both'] as $section => $scope) {
                if (empty($manifestAssets[$section]) || !is_array($manifestAssets[$section])) {
                    continue;
                }

                foreach (['css', 'js'] as $type) {
                    foreach ((array)($manifestAssets[$section][$type] ?? []) as $relAsset) {
                        $relAsset = trim((string)$relAsset);
                        if ($relAsset === '') {
                            continue;
                        }

                        $cleanPath = '/inc/plugins/' . AF_PLUGIN_ID . '/addons/' . $id . '/' . ltrim(str_replace('\\', '/', $relAsset), '/');

                        if ($type === 'css') {
                            $decision = af_theme_stylesheet_delivery_decision($id, ltrim(str_replace('\\', '/', $relAsset), '/'));

                            // ВАЖНО:
                            // theme stylesheet в режиме theme/auto НЕ докидываем вручную.
                            // Его подключает сам MyBB через $stylesheets.
                            if (!empty($decision['include_file'])) {
                                af_add_css_once($cleanPath, ['scope' => $scope, 'version' => $version]);
                            }
                        }

                        if ($type === 'js') {
                            af_add_js_once($cleanPath, ['scope' => $scope, 'version' => $version]);
                        }
                    }
                }
            }

            continue;
        }

        $frontend = af_resolve_frontend_manifest($meta);
        if (empty($frontend['directory_fallback'])) {
            continue;
        }

        $assetsDir = rtrim((string)($meta['path'] ?? ''), '/\\') . '/assets/';
        if (!is_dir($assetsDir)) {
            continue;
        }

        $files = @scandir($assetsDir);
        if (!$files) {
            continue;
        }

        sort($files, SORT_STRING);

        foreach ($files as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            if (!is_file($assetsDir . $f)) {
                continue;
            }

            $ext = strtolower((string)pathinfo($f, PATHINFO_EXTENSION));
            if ($ext !== 'css' && $ext !== 'js') {
                continue;
            }

            $cleanPath = '/inc/plugins/' . AF_PLUGIN_ID . '/addons/' . $id . '/assets/' . $f;

            if ($ext === 'css') {
                $decision = af_theme_stylesheet_delivery_decision($id, 'assets/' . $f);

                // ВАЖНО:
                // theme stylesheet в режиме theme/auto НЕ докидываем вручную.
                if (!empty($decision['include_file'])) {
                    af_add_css_once($cleanPath, ['scope' => 'both', 'version' => (string)($meta['version'] ?? '')]);
                }
            }

            if ($ext === 'js') {
                af_add_js_once($cleanPath, ['scope' => 'both', 'version' => (string)($meta['version'] ?? '')]);
            }
        }
    }

    return [
        'css' => array_values($GLOBALS['af_assets_queue']['css'] ?? []),
        'js'  => array_values($GLOBALS['af_assets_queue']['js'] ?? []),
    ];
}

/**
 * Не вставляем ассеты на редиректах/прокладках и т.п.
 */
function af_should_skip_assets_injection(string $page): bool
{
    if (defined('IN_ADMINCP')) return true;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'xmlhttp.php') return true;

    // редирект-страницы: meta refresh, “redirecting”, “переадресация”
    $p = strtolower($page);
    if (strpos($p, 'http-equiv="refresh"') !== false) return true;
    if (strpos($p, 'redirecting') !== false) return true;
    if (strpos($p, 'переадрес') !== false) return true;
    if (strpos($p, 'class="redirect"') !== false) return true;

    return false;
}

/**
 * Вставляет $insert перед </head>, иначе перед </body>, иначе в конец.
 */
function af_inject_into_head(string $page, string $insert): string
{
    $pos = stripos($page, '</head>');
    if ($pos !== false) {
        return substr($page, 0, $pos) . $insert . substr($page, $pos);
    }

    $pos = stripos($page, '</body>');
    if ($pos !== false) {
        return substr($page, 0, $pos) . $insert . substr($page, $pos);
    }

    return $page . $insert;
}
