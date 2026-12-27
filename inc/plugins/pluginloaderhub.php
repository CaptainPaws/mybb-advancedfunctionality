<?php
/**
 * PluginLoaderHub — упрощённый импорт ZIP-плагинов с правильной раскладкой по папкам MyBB
 * MyBB 1.8.x + PHP 8.0–8.4
 *
 * Возможности:
 *  - Загрузка ZIP в packages/ и распаковка в реальные каталоги форума
 *  - Поддержка раскладок: /Upload/{inc,admin,jscripts,images,uploads,root} и плоская /{inc,admin,jscripts,images,uploads,root}
 *  - Нормализация архивов с одиночной корневой папкой
 *  - Бэкап перезаписываемых файлов, deploy-манифест для будущего отката
 *  - Админ-модуль: загрузка, список архивов, кнопка «Распаковать», кнопка «Настройки» + шестерёнка ⚙
 *  - На странице config-plugins добавляется шестерёнка к нашему плагину (ссылка на Параметры)
 *
 * Важно: файл — один, сам создаёт свой админ-модуль и группу настроек.
 */

if (!defined('IN_MYBB')) { die('No direct access'); }

/* ===========================================================
   ============== 1) Утилиты и служебные функции =============
   =========================================================== */

/** Абсолютный путь к папке админки без зависимости от раннего MYBB_ADMIN_DIR */
function plhub_admin_absdir(): string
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

/** Рекурсивно удалить каталог */
function plhub_rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        if ($f->isDir()) { @rmdir($f->getPathname()); }
        else             { @unlink($f->getPathname()); }
    }
    @rmdir($dir);
}

/** Относительный путь от base к abs (кроссплатформенно) */
function plhub_rel(string $base, string $abs): string
{
    $rb = realpath($base);
    $ra = realpath($abs);
    if ($rb === false || $ra === false) return '';
    $rb = rtrim($rb, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    $rel = substr($ra, strlen($rb));
    return ltrim(str_replace('\\','/',$rel), '/');
}

/**
 * Сканирует корень полезной нагрузки и составляет карту копирования:
 *  - каталоги: inc, admin, jscripts, images, uploads, root
 *  - одиночные файлы в корне (Upload/ или плоская) → корень форума
 *
 * Возвращает массив вида:
 *   [
 *     '/path/to/src_dir_or_file' => '/absolute/destination/dir',
 *     ...
 *   ]
 */
function plhub_pathmap(string $payloadRoot): array
{
    $payloadRoot = rtrim($payloadRoot, '/').'/';
    $hasUpload = (is_dir($payloadRoot.'Upload') || is_dir($payloadRoot.'upload'));
    $base = $hasUpload
        ? (is_dir($payloadRoot.'Upload') ? $payloadRoot.'Upload/' : $payloadRoot.'upload/')
        : $payloadRoot;

    $map = [];

    // 1) Стандартные каталоги
    if (is_dir($base.'inc')) {
        $map[$base.'inc'] = rtrim(MYBB_ROOT, '/').'/inc';
    }
    if (is_dir($base.'admin')) {
        $map[$base.'admin'] = plhub_admin_absdir();
    }
    if (is_dir($base.'jscripts')) {
        $map[$base.'jscripts'] = rtrim(MYBB_ROOT, '/').'/jscripts';
    }
    if (is_dir($base.'images')) {
        $map[$base.'images'] = rtrim(MYBB_ROOT, '/').'/images';
    }
    // Часто плагины кладут сюда вложения/ресурсы — ожидаем системный каталог /uploads
    if (is_dir($base.'uploads')) {
        $map[$base.'uploads'] = rtrim(MYBB_ROOT, '/').'/uploads';
    }
    // Специальная папка root → в корень сайта
    if (is_dir($base.'root')) {
        $map[$base.'root'] = rtrim(MYBB_ROOT, '/');
    }

    // 2) Одиночные файлы в корне base (например Upload/accountlist.php)
    $known = ['inc','admin','jscripts','images','uploads','root','cache'];
    $entries = @scandir($base);
    if ($entries !== false) {
        foreach ($entries as $e) {
            if ($e === '.' || $e === '..') continue;
            $full = $base.$e;
            if (is_file($full)) {
                // Пропускаем очевидные заглушки лицензии/ридми: при желании можно включить, но обычно не нужно в корне форума
                // Однако по просьбе пользователя — копируем все файлы; при конфликте они бэкапятся.
                $map[$full] = rtrim(MYBB_ROOT, '/');
            }
            // Каталоги-нестандарты игнорируются — ими займётся рекурсивный деплой, если это понадобится в будущем.
        }
    }

    return $map;
}

/** Находит корень полезной нагрузки внутри распакованного архива */
function plhub_locate_payload_root(string $tmpRoot): array
{
    $tmpRoot = rtrim($tmpRoot, '/').'/';
    $entries = array_values(array_filter(scandir($tmpRoot), fn($f)=>$f!=='.' && $f!=='..'));

    // Если одна папка в корне — заходим в неё
    if (count($entries) === 1 && is_dir($tmpRoot.$entries[0])) {
        $tmpRoot = $tmpRoot.$entries[0].'/';
        $entries = array_values(array_filter(scandir($tmpRoot), fn($f)=>$f!=='.' && $f!=='..'));
    }

    // Прямое попадание: Upload/
    $lower = array_map('strtolower', $entries);
    $idx = array_search('upload', $lower, true);
    if ($idx !== false && is_dir($tmpRoot.$entries[$idx].'/')) {
        return [$tmpRoot, true];
    }

    // Плоская раскладка
    $hints = ['inc','admin','jscripts','images','uploads','cache','root'];
    foreach ($hints as $h) {
        if (is_dir($tmpRoot.$h.'/') || is_file($tmpRoot.$h)) {
            return [$tmpRoot, false];
        }
    }

    // Эвристика: найти inc/plugins/*.php и подняться до каталога, где есть inc/
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && preg_match('~inc/plugins/[^/]+\.php$~i', str_replace('\\','/',$f->getPathname()))) {
            $p = $f->getPath();
            while ($p !== dirname($p)) {
                if (is_dir($p.'/inc')) return [rtrim($p,'/').'/', false];
                $p = dirname($p);
            }
        }
    }
    return ['', false];
}

/**
 * Копирует файлы по карте (каталоги и одиночные файлы), бэкапит перезапись, пишет deploy-манифест
 * @param string $slug
 * @param array $map ['/srcDirOrFile' => '/dstDir', ...]
 * @param string $payloadRoot
 */
function plhub_deploy(string $slug, array $map, string $payloadRoot): bool
{
    $slug = preg_replace('~[^a-z0-9_\-]~i','', $slug);
    if ($slug === '') return false;

    $base = rtrim(MYBB_ROOT,'/').'/inc/plugins/pluginloaderhub/';
    if (!is_dir($base)) { @mkdir($base, 0775, true); }
    $manifestFile = $base.'.deploy.'.$slug.'.json';

    $stamp  = date('Ymd_His');
    $backup = $base.'.backup/'.$slug.'/'.$stamp.'/';
    if (!is_dir($backup)) @mkdir($backup, 0775, true);

    $manifest = [
        'slug'   => $slug,
        'time'   => $stamp,
        'items'  => [],
        'backup' => [],
        'root'   => rtrim(MYBB_ROOT,'/'),
    ];

    foreach ($map as $src => $dstDir) {
        $src = rtrim($src, '/');
        $dstDir = rtrim($dstDir, '/');

        // Если источник — одиночный файл
        if (is_file($src)) {
            $rel = basename($src);
            $to  = $dstDir.'/'.$rel;

            if (is_file($to)) {
                $bak = $backup.str_replace(['/','\\'], '__', $rel);
                if (!is_dir(dirname($bak))) @mkdir(dirname($bak), 0775, true);
                @copy($to, $bak);
                $manifest['backup'][] = ['dst'=>$to,'backup'=>$bak];
            } else {
                if (!is_dir(dirname($to))) @mkdir(dirname($to), 0775, true);
            }

            if (@copy($src, $to)) {
                $manifest['items'][] = $to;
            }
            continue;
        }

        // Иначе — каталог
        if (!is_dir($src)) continue;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $p) {
            $rel = plhub_rel($src, $p->getPathname());
            if ($rel === '') continue;
            $to  = $dstDir.'/'.$rel;

            if ($p->isDir()) {
                if (!is_dir($to)) { @mkdir($to, 0775, true); }
                continue;
            }

            if (is_file($to)) {
                $bak = $backup.str_replace(['/','\\'], '__', $rel);
                if (!is_dir(dirname($bak))) @mkdir(dirname($bak), 0775, true);
                @copy($to, $bak);
                $manifest['backup'][] = ['dst'=>$to,'backup'=>$bak];
            } else {
                if (!is_dir(dirname($to))) @mkdir(dirname($to), 0775, true);
            }

            if (@copy($p->getPathname(), $to)) {
                $manifest['items'][] = $to;
            }
        }
    }

    @file_put_contents($manifestFile, json_encode($manifest, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));
    return true;
}

/** Подбирает slug по inc/plugins/*.php или имени архива */
function plhub_infer_slug(string $payloadRoot, string $zipPath): string
{
    $c = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($payloadRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && preg_match('~inc/plugins/([a-z0-9_\-]+)\.php$~i', str_replace('\\','/',$f->getPathname()), $m)) {
            $c[] = strtolower($m[1]);
        }
    }
    if ($c) {
        usort($c, fn($a,$b)=>strlen($a)<=>strlen($b));
        return preg_replace('~[^a-z0-9_\-]~','',$c[0]);
    }
    $base = strtolower(basename($zipPath, '.zip'));
    $base = preg_replace('~[^a-z0-9_\-]~','',$base);
    return $base ?: ('addon_'.time());
}

/* ===========================================================
   ============== 2) Ядро импорта ZIP ========================
   =========================================================== */

function plhub_import_zip(string $zipFile): array
{
    // Возвращает [ok(bool), msg(string)]
    $zipFile = str_replace('\\','/',$zipFile);

    if (!is_file($zipFile)) {
        return [false, 'Архив не найден: '.htmlspecialchars($zipFile)];
    }
    if (!class_exists('ZipArchive')) {
        return [false, 'Расширение ZipArchive недоступно на сервере.'];
    }

    $pkgName = basename($zipFile);
    $workDir = rtrim(MYBB_ROOT,'/').'/inc/plugins/pluginloaderhub/tmp/'.time().'_'.mt_rand(1000,9999);
    if (!is_dir($workDir) && !@mkdir($workDir, 0775, true)) {
        return [false, 'Нет прав на создание временной папки.'];
    }

    $za = new ZipArchive();
    $open = @$za->open($zipFile);
    if ($open !== true) {
        return [false, 'Не удалось открыть архив (код '.$open.'): '.htmlspecialchars($pkgName)];
    }
    @mkdir($workDir, 0775, true);
    if (!@$za->extractTo($workDir)) {
        $za->close();
        plhub_rrmdir($workDir);
        return [false, 'Не удалось распаковать архив. Проверь формат/права.'];
    }
    $za->close();

    [$payloadRoot, $hasUpload] = plhub_locate_payload_root($workDir);
    if ($payloadRoot === '') {
        plhub_rrmdir($workDir);
        return [false, 'Не найдены знакомые папки (inc/, admin/, jscripts/, images/, uploads/ или Upload/).'];
    }

    $map = plhub_pathmap($payloadRoot);
    if (!$map) {
        plhub_rrmdir($workDir);
        return [false, 'В архиве нет поддерживаемых объектов (inc/admin/jscripts/images/uploads/root или файлы в корне).'];
    }

    foreach ($map as $src => $dst) {
        if (!is_dir($dst)) {
            if (!@mkdir($dst, 0775, true)) {
                plhub_rrmdir($workDir);
                return [false, 'Нет прав на создание каталога назначения: '.$dst];
            }
        }
        if (!is_writable($dst)) {
            plhub_rrmdir($workDir);
            return [false, 'Нет прав на запись в каталог назначения: '.$dst];
        }
    }

    $slug = plhub_infer_slug($payloadRoot, $zipFile);
    if ($slug === '') { $slug = 'addon_'.time(); }

    $ok = plhub_deploy($slug, $map, $payloadRoot);
    plhub_rrmdir($workDir);

    if (!$ok) {
        return [false, 'Ошибка при копировании файлов. Проверь права.'];
    }

    @unlink($zipFile);

    return [true, 'Архив распакован: '.$slug];
}

/* ===========================================================
   ============== 3) Метаданные плагина ======================
   =========================================================== */

function pluginloaderhub_info()
{
    return [
        'name'          => 'PluginLoaderHub',
        'description'   => 'Импорт ZIP-плагинов с корректной раскладкой по папкам MyBB. Включает админ-модуль и резервное копирование перезаписанных файлов.',
        'website'       => '',
        'author'        => 'CaptainPaws',
        'authorsite'    => 'https://github.com/CaptainPaws',
        'version'       => '1.2.0',
        'compatibility' => '18*',
    ];
}

/* ===========================================================
   ============== 4) Установка / Актив. / Настройки ==========
   =========================================================== */

function pluginloaderhub_install()
{
    global $db;

    // Служебные папки
    $base = rtrim(MYBB_ROOT,'/').'/inc/plugins/pluginloaderhub/';
    @mkdir($base, 0775, true);
    @mkdir($base.'packages', 0775, true);
    @mkdir($base.'tmp', 0775, true);

    // Группа настроек
    $gid = pluginloaderhub_settings_gid();
    if (!$gid) {
        $group = [
            'name'        => 'pluginloaderhub',
            'title'       => 'PluginLoaderHub — настройки',
            'description' => 'Параметры импорта ZIP-плагинов',
            'disporder'   => 70,
            'isdefault'   => 0
        ];
        $db->insert_query('settinggroups', $group);
        $gid = (int)$db->insert_id();

        $order = 1;
        $settings = [
            [
                'name'        => 'plhub_allow_override',
                'title'       => 'Разрешить перезапись существующих файлов',
                'description' => 'Если включено, при распаковке файлы будут перезаписаны (с бэкапом).',
                'optionscode' => 'onoff',
                'value'       => '1',
                'disporder'   => $order++,
                'gid'         => $gid,
            ],
            [
                'name'        => 'plhub_cleanup_packages',
                'title'       => 'Удалять ZIP после успешной распаковки',
                'description' => 'Если включено, исходный архив из packages/ будет удалён после раскладки.',
                'optionscode' => 'onoff',
                'value'       => '1',
                'disporder'   => $order++,
                'gid'         => $gid,
            ],
        ];
        foreach ($settings as $s) { $db->insert_query('settings', $s); }
        rebuild_settings();
    }

    // Админ-модуль
    pluginloaderhub_ensure_admin_module();
}

function pluginloaderhub_is_installed()
{
    $mod = plhub_admin_absdir().'/modules/pluginloaderhub/index.php';
    return is_file($mod);
}

function pluginloaderhub_uninstall()
{
    // Ничего не удаляем: модуль и служебные файлы остаются.
}

function pluginloaderhub_activate()
{
    global $plugins;
    pluginloaderhub_ensure_admin_module();

    // хук для добавления шестерёнки на странице config-plugins
    if (isset($plugins) && method_exists($plugins, 'add_hook')) {
        $plugins->add_hook('admin_page_output_footer', 'pluginloaderhub_inject_settings_gear');
    }
}

function pluginloaderhub_deactivate()
{
    // Оставляем модуль и настройки
}

/** Возвращает gid группы настроек или 0 */
function pluginloaderhub_settings_gid(): int
{
    global $db;
    $q = $db->simple_select('settinggroups', 'gid', "name='pluginloaderhub'", ['limit'=>1]);
    $gid = (int)$db->fetch_field($q, 'gid');
    return $gid ?: 0;
}

/**
 * Добавляет шестерёнку на странице /admin/index.php?module=config-plugins
 * Рядом с нашим плагином ("PluginLoaderHub") появится ⚙ со ссылкой на настройки.
 */
function pluginloaderhub_inject_settings_gear()
{
    global $mybb;
    if (($mybb->input['module'] ?? '') !== 'config-plugins') return;

    $gid = pluginloaderhub_settings_gid();
    $settings_url = 'index.php?module=config-settings';
    if ($gid) {
        $settings_url = 'index.php?module=config-settings&amp;action=change&amp;gid='.$gid;
    }

    echo '<script>
    (function(){
        try {
            var rows = document.querySelectorAll("table.general > tbody > tr, table > tbody > tr");
            for (var i=0;i<rows.length;i++){
                var r = rows[i];
                var title = r.querySelector("strong, .smalltext"); // разные темы/версии
                if(!title) continue;
                var txt = title.textContent || "";
                if(txt.toLowerCase().indexOf("pluginloaderhub") !== -1){
                    // Найдём ячейку с названием и вставим шестерёнку
                    var cell = title.parentElement;
                    var a = document.createElement("a");
                    a.href = "'.$settings_url.'";
                    a.title = "Настройки PluginLoaderHub";
                    a.style.marginLeft = "6px";
                    a.innerHTML = "&#9881;&#xfe0f;";
                    cell.appendChild(a);
                }
            }
        } catch(e){}
    })();
    </script>';
}

/* ===========================================================
   ============== 5) Генерация админ-модуля ==================
   =========================================================== */

function pluginloaderhub_ensure_admin_module(): void
{
    $adminAbs = plhub_admin_absdir();
    $modDir   = rtrim($adminAbs,'/').'/modules/pluginloaderhub';
    if (!is_dir($modDir)) { @mkdir($modDir, 0775, true); }

    // module_meta.php — регистрация модуля и маршрутизации
    $meta = $modDir.'/module_meta.php';
    if (!is_file($meta)) {
        $s  = "<?php\n";
        $s .= "if (!defined('IN_MYBB')) die('No direct access');\n\n";
        $s .= "function pluginloaderhub_meta(){\n";
        $s .= "  global \$page; \$page->add_menu_item('PluginLoaderHub', 'pluginloaderhub', 'index.php?module=pluginloaderhub', 70, []); return true; }\n";
        $s .= "function pluginloaderhub_action_handler(\$action){\n";
        $s .= "  global \$page; \$page->active_module='pluginloaderhub';\n";
        $s .= "  \$map=['index'=>['active'=>'index','file'=>'index.php'], 'upload'=>['active'=>'index','file'=>'index.php'], 'import'=>['active'=>'index','file'=>'index.php']];\n";
        $s .= "  if(isset(\$map[\$action])){ \$page->active_action=\$map[\$action]['active']; return \$map[\$action]['file']; }\n";
        $s .= "  \$page->active_action='index'; return 'index.php'; }\n";
        $s .= "function pluginloaderhub_admin_permissions(){ return ['name'=>'PluginLoaderHub','permissions'=>['index'=>'Доступ'], 'disporder'=>70]; }\n";
        @file_put_contents($meta, $s);
    }

    // index.php — экран загрузки/распаковки + ссылки на настройки
    $idx = $modDir.'/index.php';
    if (!is_file($idx)) {
        $s = <<<'PHP'
<?php
if (!defined('IN_MYBB')) die('No direct access');

if (!class_exists('Table', false)) {
    $t = rtrim(MYBB_ADMIN_DIR, '/').'/inc/class_table.php';
    if (file_exists($t)) require_once $t; else die('Admin class_table.php not found');
}
if (!class_exists('Form', false)) {
    $f = rtrim(MYBB_ADMIN_DIR, '/').'/inc/class_form.php';
    if (file_exists($f)) require_once $f; else die('Admin class_form.php not found');
}

class PluginLoaderHub_Admin
{
    public static function dispatch()
    {
        global $mybb, $page;

        if (empty($mybb->user['uid']) || empty($mybb->usergroup['cancp'])) { die('No permission'); }

        require_once MYBB_ROOT.'inc/plugins/pluginloaderhub.php';
        $action = $mybb->get_input('action') ?: 'index';

        $page->add_breadcrumb_item('PluginLoaderHub', 'index.php?module=pluginloaderhub');
        $page->output_header('PluginLoaderHub');

        $tabs = [
            'index'=>['title'=>'Импорт', 'link'=>'index.php?module=pluginloaderhub&action=index', 'description'=>'Загрузка ZIP и раскладка по папкам'],
        ];
        $page->output_nav_tabs($tabs, 'index');

        if ($action === 'upload') { self::upload(); exit; }
        if ($action === 'import') { self::import(); exit; }

        self::screen();
        $page->output_footer();
    }

    protected static function settings_bar()
    {
        global $mybb;

        $gid = 0;
        if (function_exists('pluginloaderhub_settings_gid')) {
            $gid = (int)pluginloaderhub_settings_gid();
        }
        $settings_url = $gid
            ? 'index.php?module=config-settings&amp;action=change&amp;gid='.$gid
            : 'index.php?module=config-settings';

        echo '<div style="margin:0 0 12px 0;padding:10px;border:1px solid;background:inherit;display:flex;align-items:center;gap:10px;">';
        echo '<a class="submit_button" href="'.$settings_url.'" style="text-decoration:none;display:inline-block;">Настройки</a>';
        echo '<a title="Настройки" href="'.$settings_url.'" style="text-decoration:none;font-size:18px;line-height:1;">&#9881;&#xfe0f;</a>'; // ⚙️
        echo '<span class="smalltext" style="color:#666;margin-left:6px;">Откроются параметры группы <em>PluginLoaderHub — настройки</em>.</span>';
        echo '</div>';
    }

    protected static function screen()
    {
        global $mybb;

        self::settings_bar();

        // Загрузка ZIP
        echo '<div style="margin:0 0 15px 0;padding:10px;border:1px solid;background:inherit;">';
        echo '<form method="post" action="index.php?module=pluginloaderhub&amp;action=upload" enctype="multipart/form-data" style="margin:0;">';
        echo '<input type="hidden" name="my_post_key" value="'.htmlspecialchars($mybb->post_code).'">';
        echo '<strong style="display:inline-block;margin-right:10px;">Загрузить ZIP-плагин:</strong>';
        echo '<input type="file" name="plhub_zip" accept=".zip" required> ';
        echo '<input type="submit" class="submit_button" value="Загрузить в packages">';
        echo '</form>';
        echo '<div class="smalltext" style="margin-top:6px;color:#666;">Поддерживаются архивы с папкой Upload/ либо плоские inc/admin/jscripts/images/uploads/root. Файлы из корня Upload/ попадут в корень форума.</div>';
        echo '</div>';

        // Список пакетов
        $pkgDir = MYBB_ROOT.'inc/plugins/pluginloaderhub/packages';
        $zips = [];
        if (is_dir($pkgDir) && ($dh = opendir($pkgDir))) {
            while (false !== ($f = readdir($dh))) {
                if ($f === '.' || $f === '..') continue;
                if (preg_match('~\.zip$~i', $f)) $zips[] = $f;
            }
            closedir($dh);
        }

        $table = new Table;
        $table->construct_header('Архив');
        $table->construct_header('Действие', ['class'=>'align_center','width'=>'30%']);
        if ($zips) {
            foreach ($zips as $zf) {
                $table->construct_cell(htmlspecialchars($zf));
                $btn = '<form method="post" action="index.php?module=pluginloaderhub&amp;action=import" style="margin:0;text-align:center;">'
                     . '<input type="hidden" name="my_post_key" value="'.htmlspecialchars($mybb->post_code).'">'
                     . '<input type="hidden" name="file" value="'.htmlspecialchars($zf).'">'
                     . '<input type="submit" class="submit_button" value="Распаковать">'
                     . '</form>';
                $table->construct_cell($btn, ['class'=>'align_center']);
                $table->construct_row();
            }
        } else {
            $table->construct_cell('<em>Нет файлов в packages</em>', ['colspan'=>2, 'class'=>'align_center']);
            $table->construct_row();
        }
        $table->output('Готово к распаковке');
    }

    protected static function upload()
    {
        global $mybb;
        verify_post_check($mybb->get_input('my_post_key'));
        if (!isset($_FILES['plhub_zip']) || $_FILES['plhub_zip']['error'] !== UPLOAD_ERR_OK) {
            flash_message('Файл не получен.', 'error');
            admin_redirect('index.php?module=pluginloaderhub&action=index');
        }
        $name = $_FILES['plhub_zip']['name'] ?? '';
        if (!preg_match('~\.zip$~i', $name)) {
            flash_message('Разрешены только ZIP.', 'error');
            admin_redirect('index.php?module=pluginloaderhub&action=index');
        }
        $tmp  = $_FILES['plhub_zip']['tmp_name'];
        $dst  = rtrim(MYBB_ROOT,'/').'/inc/plugins/pluginloaderhub/packages/'.basename($name);
        if (@move_uploaded_file($tmp, $dst)) {
            @chmod($dst, 0644);
            flash_message('ZIP загружен: '.htmlspecialchars(basename($name)), 'success');
        } else {
            flash_message('Не удалось сохранить файл (проверьте права на /inc/plugins/pluginloaderhub/packages).', 'error');
        }
        admin_redirect('index.php?module=pluginloaderhub&action=index');
    }

    protected static function import()
    {
        global $mybb, $db;

        verify_post_check($mybb->get_input('my_post_key'));
        $file = basename($mybb->get_input('file'));
        $pkg  = rtrim(MYBB_ROOT,'/').'/inc/plugins/pluginloaderhub/packages/'.$file;

        if (!is_file($pkg)) {
            flash_message('Архив не найден.', 'error');
            admin_redirect('index.php?module=pluginloaderhub&action=index');
        }

        require_once MYBB_ROOT.'inc/plugins/pluginloaderhub.php';
        [$ok, $msg] = plhub_import_zip($pkg);

        // Удаление ZIP после успеха — если включено в настройках
        $cleanup = (int)($mybb->settings['plhub_cleanup_packages'] ?? 1);
        if ($ok && $cleanup) { @unlink($pkg); }

        flash_message($msg, $ok ? 'success' : 'error');

        // Требование: после распаковки — перейти в общий список плагинов
        admin_redirect('index.php?module=config-plugins');
    }
}

PluginLoaderHub_Admin::dispatch();
PHP;
        @file_put_contents($idx, $s);
    }
}

/* ====== Конец файла ====== */
