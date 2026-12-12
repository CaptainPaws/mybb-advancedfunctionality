<?php
/** ATF owns page geometry; component-specific responsive CSS stays with its owner. */
if (!defined('IN_MYBB') || !defined('AF_ADDONS')) {
    die('AdvancedFunctionality core required');
}

function af_adaptivethemeframework_page_setting_definitions(): array
{
    return [
        'af_atf_page_max_width' => ['Максимальная ширина страницы', 1200, 800, 1920],
        'af_atf_page_padding' => ['Внутренние отступы', 20, 8, 48],
        'af_atf_page_mobile_gutter' => ['Боковые отступы на мобильных', 12, 4, 32],
        'af_atf_breakpoint_tablet' => ['Tablet breakpoint', 1024, 242, 2560],
        'af_atf_breakpoint_mobile' => ['Mobile breakpoint', 768, 241, 2559],
        'af_atf_breakpoint_narrow' => ['Narrow mobile breakpoint', 480, 240, 2558],
    ];
}

/** Validate at the server boundary, including settings saved directly in MyBB ACP. */
function af_adaptivethemeframework_validate_page_settings(array $settings): array
{
    $values = [];
    foreach (af_adaptivethemeframework_page_setting_definitions() as $key => $definition) {
        [$title, $default, $min, $max] = $definition;
        af_ensure_setting($group, $key, $title, "{$min}–{$max}px. narrow < mobile < tablet. Некорректный порядок возвращает breakpoints к 480/768/1024px.",
            'numeric', (string)$default, 10 + array_search($key, array_keys(af_adaptivethemeframework_page_setting_definitions()), true), true);
    }
    af_ensure_setting($group, 'af_atf_pin_first_post', 'Закреплять первый пост на всех страницах темы',
        'Показывает первое сообщение над ответами на последующих страницах обычной темы.', 'yesno', '0', 16, true);
    $order = 20;
    foreach (af_atf_style_setting_definitions() as $key => [$title, $description, $type, $default]) {
        af_ensure_setting($group, $key, $title, $description, $type, $default, $order++, true);
    }
    af_ensure_setting($group, 'af_atf_preset_library', 'Библиотека цветовых пресетов',
        'Управление в разделе Adaptive Theme Framework → Цветовые пресеты.', 'textarea', '', 30, true);
    af_ensure_setting($group, 'af_atf_background_library', 'Библиотека фоновых изображений',
        'Управление во вкладке «Фоновые изображения» ATF.', 'textarea', '', 31, true);
    if (function_exists('rebuild_settings')) af_rebuild_and_reload_settings();
}

/** Lifecycle-only registration. Preserve saved values, including the enabled switch. */
function af_adaptivethemeframework_ensure_page_settings(): void
{
    global $db;
    if (!is_object($db)) return;
    $group = 'af_adaptivethemeframework';
    af_ensure_settinggroup($group, 'AF: Adaptive Theme Framework', 'Единая рамка страниц и адаптивность. Значения в px; narrow < mobile < tablet.');
    foreach (af_adaptivethemeframework_page_setting_definitions() as $key => $definition) {
        [$title, $default, $min, $max] = $definition;
        $existing = $db->fetch_array($db->simple_select('settings', 'value', "name='" . $db->escape_string($key) . "'", ['limit' => 1]));
        $value = $existing ? (string)$existing['value'] : (string)$default;
        af_ensure_setting($group, $key, $title, "{$min}–{$max}px. narrow < mobile < tablet. Некорректный порядок возвращает breakpoints к 480/768/1024px.", 'numeric', $value, 10 + array_search($key, array_keys(af_adaptivethemeframework_page_setting_definitions()), true));
    }
    $pinFirstPost = $db->fetch_field($db->simple_select('settings', 'value', "name='af_atf_pin_first_post'", ['limit' => 1]), 'value');
    af_ensure_setting($group, 'af_atf_pin_first_post', 'Закреплять первый пост на всех страницах темы',
        'Показывает первое сообщение над ответами на последующих страницах обычной темы.', 'yesno',
        (string)$pinFirstPost === '1' ? '1' : '0', 16);
    $order = 20;
    foreach (af_atf_style_setting_definitions() as $key => [$title, $description, $type, $default]) {
        af_ensure_setting($group, $key, $title, $description, $type, $default, $order++);
    }
    af_ensure_setting($group, 'af_atf_preset_library', 'Библиотека цветовых пресетов',
        'Управление в разделе Adaptive Theme Framework → Цветовые пресеты.', 'textarea', '', 30);
    af_ensure_setting($group, 'af_atf_background_library', 'Библиотека фоновых изображений',
        'Управление во вкладке «Фоновые изображения» ATF.', 'textarea', '', 31);
    if (function_exists('rebuild_settings')) rebuild_settings();
}

/** Promote an existing full-page semantic root, without touching children or DB ownership. */
function af_adaptivethemeframework_wrap_page_content(string $page, string $rootClass): string
{
    if (!af_adaptivethemeframework_presentation_is_active()
        || stripos($page, '<body') === false || strpos($page, 'atf-page-shell') !== false) return $page;
    return (string)preg_replace_callback(
        '~(<(?:div|main)\b[^>]*\bclass=)(["\'])([^"\']*)\2~i',
        static function (array $match) use ($rootClass): string {
            $classes = preg_split('/\s+/', trim($match[3])) ?: [];
            if (!in_array($rootClass, $classes, true)) return $match[0];
            if (!in_array('pun', $classes, true)) $classes[] = 'pun';
            $classes[] = 'atf-page-shell';
            return $match[1] . $match[2] . implode(' ', $classes) . $match[2];
        },
        $page
    );
}

/** Small generated CSS in both Theme and File mode; no generated stylesheet bundle. */
function af_adaptivethemeframework_inject_page_settings(string &$page): void
{
    if (stripos($page, '</head>') === false || stripos($page, '<body') === false
        || strpos($page, 'data-atf-page-settings') !== false) return;
    $values = af_adaptivethemeframework_validate_page_settings((array)($GLOBALS['mybb']->settings ?? []));
    $variables = '';
    foreach ($values as $key => $value) {
        $variables .= '--atf-' . str_replace('_', '-', substr($key, 7)) . ':' . $value . 'px;';
    }
    $tablet = $values['af_atf_breakpoint_tablet'];
    $mobile = $values['af_atf_breakpoint_mobile'];
    $narrow = $values['af_atf_breakpoint_narrow'];
    $css = 'body.atf-active[data-atf-page-settings]{' . $variables
        . '--atf-page-gap:var(--atf-page-padding);--atf-page-content-width:min(100%,var(--atf-page-max-width));}';
    $css .= <<<CSS
body.atf-active.af-rwd-enabled .pun.atf-page-shell,
body.atf-active.af-rwd-enabled #content.pun.atf-page-shell,
body.atf-active.af-rwd-enabled .atf-page-shell.atf-index {
  width: var(--atf-page-content-width) !important;
  max-width: var(--atf-page-max-width) !important;
  min-width: 0 !important;
  margin-inline: auto !important;
  padding-inline: var(--atf-page-padding) !important;
}
@media (max-width: {$tablet}px) {
  body.atf-active[data-atf-page-settings] { --atf-component-gap: var(--atf-space-3); }
}
@media (max-width: {$mobile}px) {
  body.atf-active[data-atf-page-settings] {
    --atf-page-content-width: min(calc(100% - 2 * var(--atf-page-mobile-gutter)), var(--atf-page-max-width));
  }
  body.atf-active[data-atf-page-settings] .pun.atf-page-shell,
  body.atf-active[data-atf-page-settings] #content.pun.atf-page-shell,
  body.atf-active[data-atf-page-settings] .atf-page-shell.atf-index { width: var(--atf-page-content-width); }
  body.atf-active[data-atf-page-settings] .atf-grid, body.atf-active[data-atf-page-settings] .atf-options-grid, body.atf-active[data-atf-page-settings] .atf-stat-grid { grid-template-columns: minmax(0, 1fr); }
  body.atf-active[data-atf-page-settings] .atf-card { padding: var(--atf-space-4); }
  body.atf-active[data-atf-page-settings] .atf-form-actions { align-items: stretch; flex-direction: column; }
  body.atf-active[data-atf-page-settings] .atf-button,
  body.atf-active[data-atf-page-settings] .atf-page form :is(input[type="text"], input[type="password"], input[type="email"], input[type="number"], input[type="search"], select) { min-height: 2.75rem; }
  body.atf-active[data-atf-page-settings] .atf-table-scroll { min-width: 0; max-width: 100%; overflow-x: auto; }
}
@media (max-width: {$narrow}px) {
  body.atf-active[data-atf-page-settings] { --atf-component-gap: var(--atf-space-2); }
  body.atf-active[data-atf-page-settings] .atf-button { width: 100%; }
}
CSS;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'index.php') {
        $css .= <<<CSS
@media (max-width: {$tablet}px) {
  body.atf-active.atf-index-page {
    --atf-index-forum-cols: 2;
    --atf-index-panel-cols: 2;
    --atf-index-stat-cols: 3;
    --atf-index-ornate-corner: 37px;
    --atf-index-ornate-crest: 83px;
  }
}
@media (max-width: {$mobile}px) {
  body.atf-active.atf-index-page {
    --atf-index-shell-top: 17px;
    --atf-index-pun-padding: .8rem .45rem;
    --atf-index-forum-cols: 1;
    --atf-index-panel-cols: 1;
    --atf-index-stat-cols: 2;
    --atf-index-last-stat: 1 / -1;
    --atf-index-hero-direction: column;
    --atf-index-hero-welcome-margin: 0;
    --atf-index-hero-align: flex-start;
    --atf-index-hero-padding: 1.3rem 1.45rem;
    --atf-index-hero-gap: .6rem;
    --atf-index-hero-shade: linear-gradient(90deg, #060c15f0, #060c15b3 41%, #060c150d 100%);
    --atf-index-banner-position: 57% center;
    --atf-index-card-height: 96px;
    --atf-index-card-padding: 1.1rem .7rem .55rem;
    --atf-index-medallion: 39px;
    --atf-index-rail-position: relative;
    --atf-index-rail-inset: auto;
    --atf-index-rail-width: var(--atf-page-content-width);
    --atf-index-rail-height: auto;
    --atf-index-rail-scroll-max: 45dvh;
    --atf-index-rail-margin: 0 auto;
    --atf-index-rail-display: grid;
    --atf-index-nav-size: 100%;
    --atf-index-nav-height: auto;
    --atf-index-mobile-head: flex;
    --atf-index-rail-padding: .45rem .65rem;
    --atf-index-guest-actions: row;
    --atf-index-guest-width: auto;
    --atf-index-guest-pad: .35rem;
    --atf-index-guest-label: static;
    --atf-index-guest-label-width: auto;
    --atf-index-guest-label-clip: none;
  }
  body.atf-active.atf-index-page.af-advancedmenu-layout { padding-inline-start: 0; }
  body.atf-active.atf-index-page .af-am-navigation { margin-block-start: 10px; }
  body.atf-active.atf-index-page .af-am-rail-scroll[data-atf-menu="closed"] > :not(.atf-index__mobile-head, .af-am-guest-account) { display: none; }
  body.atf-active.atf-index-page .af-am-rail .af-am-avatar-control { grid-row: 2; margin: 0; justify-self: start; }
  body.atf-active.atf-index-page .af-am-rail .atf-frame--navigation { --atf-svg-clasp: 28px; }
  body.atf-active.atf-index-page .af-am-rail-scroll > :is(.af-am-main, .af-am-secondary, .af-am-user-controls, .af-am-logout) { grid-column: 1 / -1; width: 100%; }
  body.atf-active.atf-index-page .af-am-rail .af-am-list { flex-direction: row; flex-wrap: wrap; }
  body.atf-active.atf-index-page .af-am-rail .af-am-list > li { width: auto; }
  body.atf-active.atf-index-page .af-am-drawer { top: 10px; bottom: auto; left: max(8px, var(--af-am-safe-left)); }
}
@media (max-width: {$narrow}px) {
  body.atf-active.atf-index-page {
    --atf-index-ornate-corner: 29px;
    --atf-index-ornate-crest: 57px;
    --atf-index-hero-padding: 1.05rem 1rem;
  }
  body.atf-active.atf-index-page .af-am-guest-action :is(i, svg) { display:none; }
}
CSS;
    }
    // Stock MyBB headerinclude has no viewport meta. Inject it server-side when
    // absent so the CSS-only responsive contract works on every ATF page; this
    // is a static tag, not JS viewport/UA detection.
    if (stripos($page, 'name="viewport"') === false && stripos($page, "name='viewport'") === false) {
        $page = (string)preg_replace_callback('~</head>~i', static fn() => '<meta name="viewport" content="width=device-width, initial-scale=1"></head>', $page, 1);
    }
    $page = (string)preg_replace('~<body\b~i', '<body data-atf-page-settings="1"', $page, 1);
    $page = (string)preg_replace_callback('~</head>~i', static fn() => '<style data-atf-page-settings-css>' . $css . '</style></head>', $page, 1);
}
