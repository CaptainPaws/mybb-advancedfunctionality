<?php
/**
 * Plugin Settings Shortcuts
 * MyBB 1.8.x + PHP 8.0–8.4
 *
 * Добавляет в /admin/index.php?module=config-plugins столбец "Параметры" с шестерёнкой (30x30),
 * ведущей прямо в /admin/index.php?module=config-settings&action=change&gid={GID} для каждого плагина.
 *
 * Усиленные эвристики поиска gid:
 *  - Алиасы: pid, pid без вендор-префиксов (dvz_, ougc_, mybbstuff_, frostschutz_, mybb_, my_ и т.п.),
 *    последний сегмент после "_", слаг из {pid}_info()['name'] и его варианты.
 *  - Скоринг: совпадение settinggroups.name, префикс name, попадание в title/description,
 *    наличие настроек с префиксом alias_, попадания alias в имена/тайтлы/описания настроек.
 */

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function plugin_settings_shortcuts_info()
{
    return [
        'name'          => 'Plugin Settings Shortcuts',
        'description'   => 'Добавляет столбец «Параметры» со ссылкой-шестерёнкой к настройкам каждого плагина прямо в списке плагинов.',
        'website'       => '',
        'author'        => 'CaptainPaws',
        'authorsite'    => 'https://github.com/CaptainPaws',
        'version'       => '1.1.1',
        'compatibility' => '18*',
    ];
}

function plugin_settings_shortcuts_is_installed() { return true; }
function plugin_settings_shortcuts_install() { /* no-op */ }
function plugin_settings_shortcuts_uninstall() { /* no-op */ }
function plugin_settings_shortcuts_activate() { /* no-op */ }
function plugin_settings_shortcuts_deactivate() { /* no-op */ }

/* -------------------------
   HOOK
-------------------------- */
$plugins->add_hook('admin_page_output_header', 'plugin_settings_shortcuts_header');

function plugin_settings_shortcuts_header()
{
    global $mybb, $page, $db;

    if (($mybb->input['module'] ?? '') !== 'config-plugins') {
        return;
    }

    $map  = plugin_settings_shortcuts_build_gid_map($db);
    $json = json_encode($map, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    // Юникод-иконка ⚙️; фиксируем 30×30 и выравниваем
    $page->extra_header .= '
<style>
.pss-cell{ text-align:center; width:60px; }
.pss-gear-link{
  display:inline-flex; width:30px; height:30px;
  align-items:center; justify-content:center;
  text-decoration:none; font-size:22px; line-height:30px;
}
.pss-gear-link .pss-gear{ display:block; width:30px; height:30px; line-height:30px; }
.pss-gear-link:focus{ outline:2px solid var(--acp-accent,#5f9ea0); outline-offset:2px; border-radius:4px; }
.pss-cell--empty{ color:#999; font-size:12px; }
</style>
<script>
(function(){
  const MAP = ' . $json . ';

  function getPluginIdFromRow(tr){
    // Ищем ссылку-действие, содержащую &plugin=
    const a = tr.querySelector("a[href*=\\"module=config-plugins\\"][href*=\\"plugin=\\"]");
    if(!a) return null;
    const m = a.href.match(/[?&]plugin=([a-z0-9_]+)/i);
    return m ? m[1].toLowerCase() : null;
  }

  function buildLink(gid){
    const a=document.createElement("a");
    a.className="pss-gear-link";
    a.href="index.php?module=config-settings&action=change&gid="+encodeURIComponent(gid);
    a.setAttribute("title","Перейти к параметрам");
    const span=document.createElement("span");
    span.className="pss-gear";
    span.setAttribute("aria-hidden","true");
    // Юникод ⚙️ (U+2699, с вариацией emoji)
    span.textContent="⚙️";
    a.appendChild(span);
    return a;
  }

  function run(){
    const tables=Array.from(document.querySelectorAll("table.general, table"));
    let table=null;
    for(const t of tables){
      const ths=Array.from(t.querySelectorAll("thead th")).map(x=>x.textContent.trim());
      const line=ths.join("|").toLowerCase();
      if(line.includes("плагин") || line.includes("plugins") || ths.includes("Plugin")){
        table=t; break;
      }
    }
    if(!table) return;

    const headRow=table.querySelector("thead tr");
    if(headRow && !Array.from(headRow.children).some(th=>th.textContent.trim()==="Параметры")){
      const th=document.createElement("th"); th.textContent="Параметры"; headRow.appendChild(th);
    }
    const rows=table.querySelectorAll("tbody tr");
    rows.forEach(tr=>{
      if(tr.querySelector(".pss-cell")) return;
      const td=document.createElement("td"); td.className="pss-cell";
      const pid=getPluginIdFromRow(tr);
      if(pid && MAP[pid]){ td.appendChild(buildLink(MAP[pid])); }
      else { td.classList.add("pss-cell--empty"); td.textContent="—"; }
      tr.appendChild(td);
    });
  }

  if(document.readyState==="loading"){ document.addEventListener("DOMContentLoaded", run); } else { run(); }
})();
</script>';
}

/* -------------------------
   ГЛАВНАЯ ЛОГИКА ПОИСКА GID
-------------------------- */
function plugin_settings_shortcuts_build_gid_map($db)
{
    $root = rtrim(MYBB_ROOT, '/\\') . '/inc/plugins/';
    $map  = [];

    $plugin_ids = [];
    foreach (glob($root.'*.php') as $file) {
        $id = strtolower(preg_replace('~\.php$~i', '', basename($file)));
        if ($id === 'plugin_settings_shortcuts') continue; // себя пропускаем
        $plugin_ids[] = $id;
    }

    // Группы
    $groups = [];
    $q = $db->simple_select('settinggroups', '*');
    while ($g = $db->fetch_array($q)) {
        $g['_lc_name']  = mb_strtolower($g['name']);
        $g['_lc_title'] = mb_strtolower($g['title']);
        $g['_lc_desc']  = mb_strtolower((string)($g['description'] ?? ''));
        $groups[] = $g;
    }

    // Настройки по gid
    $settingsByGid = [];
    $q2 = $db->simple_select('settings', 'name,title,description,gid');
    while ($s = $db->fetch_array($q2)) {
        $gid = (int)$s['gid'];
        if (!isset($settingsByGid[$gid])) $settingsByGid[$gid] = [];
        $settingsByGid[$gid][] = [
            'name'  => mb_strtolower($s['name']),
            'title' => mb_strtolower((string)$s['title']),
            'desc'  => mb_strtolower((string)$s['description']),
        ];
    }

    foreach ($plugin_ids as $pid) {
        $gid = plugin_settings_shortcuts_resolve_gid_for($pid, $groups, $settingsByGid);
        if ($gid) $map[$pid] = $gid;
    }

    return $map;
}

/* -------------------------
   ЭВРИСТИКИ + СКОРИНГ
-------------------------- */
function plugin_settings_shortcuts_resolve_gid_for(string $pid, array $groups, array $settingsByGid): ?int
{
    $pid_lc = mb_strtolower($pid);

    // Алиасы из id
    $aliases = plugin_settings_shortcuts_build_aliases($pid_lc);

    // Имя из *_info()
    if ($infoName = plugin_settings_shortcuts_try_get_plugin_display_name($pid_lc)) {
        $aliases = array_merge($aliases, plugin_settings_shortcuts_name_aliases($infoName));
    }

    // Уникализировать и отсортировать по длине (длиннее — раньше)
    $aliases = array_values(array_unique($aliases));
    usort($aliases, function($a,$b){ return mb_strlen($b) <=> mb_strlen($a); });

    $best   = null;
    $bScore = -INF;

    foreach ($groups as $g) {
        $gid   = (int)$g['gid'];
        $score = 0;

        foreach ($aliases as $a) {
            if ($g['_lc_name'] === $a)                 $score += 8; // точное имя
            if (str_starts_with($g['_lc_name'], $a.'_')) $score += 6; // префикс
            if (str_contains($g['_lc_title'], $a))     $score += 3; // заголовок
            if ($g['_lc_desc'] && str_contains($g['_lc_desc'], $a)) $score += 2;

            $names = $settingsByGid[$gid] ?? [];
            $hasPrefix=false; $hasContains=false; $hits=0;
            foreach ($names as $s) {
                if (str_starts_with($s['name'], $a.'_')) { $hasPrefix=true; $hits++; }
                else if (str_contains($s['name'], $a))   { $hasContains=true; $hits++; }
                if ($s['title'] && str_contains($s['title'], $a)) $hits++;
                if ($s['desc']  && str_contains($s['desc'],  $a)) $hits++;
            }
            if ($hasPrefix)   $score += 5;
            if ($hasContains) $score += 2;
            $score += min($hits, 10) * 0.2;
        }

        $score += count($settingsByGid[$gid] ?? []) * 0.01;

        if ($score > $bScore) { $bScore = $score; $best = $g; }
    }

    // Порог отсечения для снижения ложных совпадений
    if ($bScore > 3) return (int)$best['gid'];
    return null;
}

function plugin_settings_shortcuts_build_aliases(string $pid_lc): array
{
    $aliases = [$pid_lc];

    // Снять распространённые вендорные префиксы
    $vendorPrefixes = ['dvz_', 'ougc_', 'mybbstuff_', 'frostschutz_', 'mybb_', 'my_', 'xf_'];
    foreach ($vendorPrefixes as $pref) {
        if (str_starts_with($pid_lc, $pref)) $aliases[] = substr($pid_lc, strlen($pref));
    }

    // Последний сегмент и базовый без последнего
    if (str_contains($pid_lc, '_')) {
        $parts = explode('_', $pid_lc);
        $last  = end($parts);
        if ($last && $last !== $pid_lc) $aliases[] = $last;
        if (count($parts) > 1) $aliases[] = implode('_', array_slice($parts, 0, -1));
    }

    // Без подчёркиваний
    $aliases[] = str_replace('_', '', $pid_lc);

    return $aliases;
}

function plugin_settings_shortcuts_name_aliases(string $infoName): array
{
    $a = [];
    $name = mb_strtolower($infoName);
    $a[] = plugin_settings_shortcuts_slugify($name);                          // modern_thread_tags
    $a[] = str_replace('_', '', plugin_settings_shortcuts_slugify($name));    // modernthreadtags
    $tokens = preg_split('~[\s\-_/]+~u', $name);
    foreach ($tokens as $t) {
        $t = plugin_settings_shortcuts_slugify($t);
        if (mb_strlen($t) >= 3) $a[] = $t;
    }
    return array_values(array_unique(array_filter($a)));
}

function plugin_settings_shortcuts_slugify(string $s): string
{
    $s = mb_strtolower($s);
    $s = preg_replace('~[^a-z0-9]+~u', '_', $s);
    $s = trim($s, '_');
    return $s ?: '';
}

/* -------------------------
   БЕЗОПАСНЫЙ ДОСТУП К *_info()
-------------------------- */
function plugin_settings_shortcuts_try_get_plugin_display_name(string $pid_lc): ?string
{
    $file = rtrim(MYBB_ROOT, '/\\') . '/inc/plugins/' . $pid_lc . '.php';
    if (!is_file($file)) return null;

    $fn = $pid_lc . '_info';
    if (function_exists($fn)) {
        try {
            $info = $fn();
            return (is_array($info) && !empty($info['name'])) ? (string)$info['name'] : null;
        } catch (Throwable $e) { return null; }
    }

    if (!class_exists('PSS_DummyPlugins', false)) {
        class PSS_DummyPlugins {
            public function add_hook($hook, $function, $priority = 10) { /* no-op */ }
            public function run_hooks() { /* no-op */ }
        }
    }

    $orig_plugins = $GLOBALS['plugins'] ?? null;
    $orig_lang    = $GLOBALS['lang'] ?? null;
    if (!isset($GLOBALS['plugins']) || !is_object($GLOBALS['plugins'])) $GLOBALS['plugins'] = new PSS_DummyPlugins();
    if (!isset($GLOBALS['lang'])    || !is_object($GLOBALS['lang']))    $GLOBALS['lang']    = new stdClass();

    ob_start();
    try { require_once $file; } catch (Throwable $e) {
        ob_end_clean();
        if ($orig_plugins !== null) $GLOBALS['plugins'] = $orig_plugins; else unset($GLOBALS['plugins']);
        if ($orig_lang !== null)    $GLOBALS['lang']    = $orig_lang;    else unset($GLOBALS['lang']);
        return null;
    }
    ob_end_clean();

    if ($orig_plugins !== null) $GLOBALS['plugins'] = $orig_plugins; else unset($GLOBALS['plugins']);
    if ($orig_lang !== null)    $GLOBALS['lang']    = $orig_lang;    else unset($GLOBALS['lang']);

    if (function_exists($fn)) {
        try {
            $info = $fn();
            return (is_array($info) && !empty($info['name'])) ? (string)$info['name'] : null;
        } catch (Throwable $e) { return null; }
    }
    return null;
}
