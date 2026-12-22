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
        [, $default, $min, $max] = $definition;
        $raw = (string)($settings[$key] ?? $default);
        $value = preg_match('/^\d+$/D', $raw) ? (int)$raw : $default;
        $values[$key] = max($min, min($max, $value));
    }
    // Invalid ordering falls back as a unit; never emit contradictory media ranges.
    if ($values['af_atf_breakpoint_narrow'] >= $values['af_atf_breakpoint_mobile']
        || $values['af_atf_breakpoint_mobile'] >= $values['af_atf_breakpoint_tablet']) {
        foreach (['tablet', 'mobile', 'narrow'] as $name) {
            $key = 'af_atf_breakpoint_' . $name;
            $values[$key] = af_adaptivethemeframework_page_setting_definitions()[$key][1];
        }
    }
    return $values;
}

/** Lifecycle-only registration. Preserve saved values, including the enabled switch. */
function af_adaptivethemeframework_ensure_page_settings(): void
{
    global $db;
    if (!is_object($db)) return;
    $group = 'af_adaptivethemeframework';
    af_ensure_settinggroup($group, 'AF: Adaptive Theme Framework', 'Единая рамка страниц и адаптивность. Значения в px; narrow < mobile < tablet.');
    $order = 10;
    foreach (af_adaptivethemeframework_page_setting_definitions() as $key => [$title, $default, $min, $max]) {
        af_ensure_setting($group, $key, $title, "{$min}–{$max}px. narrow < mobile < tablet. Некорректный порядок возвращает breakpoints к 480/768/1024px.",
            'numeric', (string)$default, $order++, true);
    }
    af_ensure_setting($group, 'af_atf_pin_first_post', 'Закреплять первый пост на всех страницах темы',
        'Показывает первое сообщение над ответами на последующих страницах обычной темы.', 'yesno', '0', 16, true);
    $order = 20;
    foreach (af_atf_style_setting_definitions() as $key => [$title, $description, $type, $default]) {
        af_ensure_setting($group, $key, $title, $description, $type, $default, $order++, true);
    }
    af_atf_ensure_visual_family_default_setting();
    if (function_exists('rebuild_settings')) af_rebuild_and_reload_settings();
}

/** Register the default independently of the accent/background settings. */
function af_atf_ensure_visual_family_default_setting(): void
{
    af_load_addon_lang('adaptivethemeframework', true);
    af_ensure_setting('af_adaptivethemeframework', 'af_atf_visual_family_default',
        af_atf_header_lang('visual_family_default'), af_atf_header_lang('visual_family_default_hint'),
        'text', 'gothic', 22, true);
    af_ensure_setting('af_adaptivethemeframework', 'af_atf_visual_family_public',
        af_atf_header_lang('vf_public'), af_atf_header_lang('visual_family_preview_hint'), 'text', '', 23, true);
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

/** Older themes can use MyBB's native content root for the standard public routes. */
function af_adaptivethemeframework_promote_native_shell(string &$page, string $script): void
{
    if (str_contains($page, 'atf-page-shell')
        || !in_array($script, ['forumdisplay.php', 'showthread.php', 'memberlist.php',
            'member.php', 'usercp.php', 'private.php', 'search.php'], true)) return;

    $page = (string)preg_replace_callback(
        '~<(?:main|div)\b[^>]*\sid=(["\'])content\1[^>]*>~i',
        static function (array $match): string {
            $tag = $match[0];
            $classes = 'atf-page-shell atf-page';
            if (preg_match('~\sclass=(["\'])([^"\']*)\1~i', $tag, $class)) {
                if (!in_array('pun', preg_split('/\s+/', trim($class[2])) ?: [], true)) $classes .= ' pun';
                return str_replace($class[0], ' class='.$class[1].$classes.' '.$class[2].$class[1], $tag);
            }
            return substr($tag, 0, -1).' class="pun '.$classes.'">';
        },
        $page,
        1
    );
}

/** Resolve the slot before the shell opener, including templates predating the slot. */
function af_atf_before_page_shell_slot(string $page, string $marker): array
{
    $position = strpos($page, $marker);
    if ($position !== false) return [$position, strlen($marker), 'semantic'];

    $openers = [
        'shell' => '~<(?:main|div|section)\b[^>]*\sclass\s*=\s*(["\'])[^"\']*(?<![^\s"\'])atf-page-shell(?=[\s"\'])[^"\']*\1[^>]*>~i',
        'native_content' => '~<(?:main|div)\b[^>]*\sid\s*=\s*(["\'])content\1[^>]*>~i',
        'legacy_main' => '~<main\b[^>]*>~i',
    ];
    foreach ($openers as $slot => $pattern) {
        if (preg_match($pattern, $page, $shell, PREG_OFFSET_CAPTURE)) return [$shell[0][1], 0, $slot];
    }
    return [false, 0, 'missing'];
}

/** Small generated CSS in both Theme and File mode; no generated stylesheet bundle. */
function af_adaptivethemeframework_inject_page_settings(string &$page, ?string $surface = null, ?string $visualFamily = null): void
{
    if (stripos($page, '</head>') === false || stripos($page, '<body') === false
        || strpos($page, 'data-atf-page-settings') !== false) return;
    $page = (string)preg_replace_callback('~<body\b[^>]*>~i', static function (array $match) use ($surface): string {
        $script = $surface ?? (defined('THIS_SCRIPT') ? THIS_SCRIPT : '');
        $classes = ['atf-active'];
        if ($script === 'index.php') {
            $classes[] = 'atf-index-page';
            if (!preg_match('/\batf-forum-layout--(?:grid|full)\b/', $match[0])) {
                $classes[] = 'atf-forum-layout--'.($GLOBALS['atf_forum_layout'] ?? 'full');
            }
        } elseif ($script === 'moderation.php') {
            $classes[] = 'atf-moderation-page';
        }
        if (!preg_match('~\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $match[0], $class, PREG_OFFSET_CAPTURE)) {
            return substr($match[0], 0, -1).' class="'.implode(' ', $classes).'">';
        }
        $existing = $class[1][0] ?: ($class[2][0] ?? '');
        if ($existing === '') $existing = $class[3][0] ?? '';
        $existing = preg_split('/\s+/', trim($existing), -1, PREG_SPLIT_NO_EMPTY);
        $value = htmlspecialchars(implode(' ', array_unique([...$existing, ...$classes])), ENT_QUOTES, 'UTF-8', false);
        return substr_replace($match[0], ' class="'.$value.'"', $class[0][1], strlen($class[0][0]));
    }, $page, 1);
    af_atf_mount_visual_family($page, $visualFamily);
    af_adaptivethemeframework_inject_preview_banner($page);
    $script = $surface ?? (defined('THIS_SCRIPT') ? THIS_SCRIPT : '');
    $css = af_atf_page_settings_css((array)($GLOBALS['mybb']->settings ?? []), $script === 'index.php'
        || (function_exists('af_fastnews_show_header_on_page') && af_fastnews_show_header_on_page($page)));
    if (stripos($page, 'name="viewport"') === false && stripos($page, "name='viewport'") === false) {
        $page = (string)preg_replace_callback('~</head>~i', static fn() => '<meta name="viewport" content="width=device-width, initial-scale=1"></head>', $page, 1);
    }
    $page = (string)preg_replace('~<body\b~i', '<body data-atf-page-settings="1"', $page, 1);
    $page = (string)preg_replace_callback('~</head>~i', static fn() => '<style data-atf-page-settings-css>' . $css . '</style></head>', $page, 1);
}

/** Shared geometry rules for the public shell and the isolated Studio document. */
function af_atf_page_settings_css(array $settings, bool $headerLayout): string
{
    $values = af_adaptivethemeframework_validate_page_settings($settings);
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
  padding-inline: var(--atf-index-shell-padding, var(--atf-page-padding)) !important;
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
  body.atf-active[data-atf-page-settings] .atf-pun-frame { --atf-panel-corner: 25px; }
  body.atf-active[data-atf-page-settings] .atf-table-scroll { min-width: 0; max-width: 100%; overflow-x: auto; }
}
@media (max-width: {$narrow}px) {
  body.atf-active[data-atf-page-settings] { --atf-component-gap: var(--atf-space-2); }
  body.atf-active[data-atf-page-settings] .atf-button { width: 100%; }
}
@media (max-width: {$tablet}px) {
  body.atf-active.af-advancedmenu-layout { --af-am-rail-width: 56px; }
}
/* AdvancedMenu uses the same mobile breakpoint as the ATF page shell. */
@media (max-width: {$mobile}px) {
  body.atf-active.af-advancedmenu-layout:has(.af-am-mobile-head) { padding: 0; }
  body.atf-active.af-advancedmenu-layout .af-am-navigation:has(.af-am-mobile-head) {
    position: relative;
    width: var(--atf-page-content-width);
    height: auto;
    margin: max(.5rem, env(safe-area-inset-top, 0px)) auto 0;
  }
  body.atf-active.af-advancedmenu-layout .af-am-rail:has(.af-am-mobile-head) {
    position: relative;
    inset: auto;
    width: 100%;
    height: auto;
    max-height: none;
    margin: 0;
    padding: 0;
    border: 0;
    background: var(--af-am-surface-alt);
    z-index: 3;
  }
  body.atf-active.af-advancedmenu-layout.af-am-drawer-open .af-am-rail:has(.af-am-mobile-head) { z-index: 1200; }
  body.atf-active.af-advancedmenu-layout .af-am-rail > .atf-frame--navigation { display: none; }
  body.atf-active.af-advancedmenu-layout .af-am-mobile-frame { display: contents; }
  body.atf-active.af-advancedmenu-layout .af-am-rail-scroll:has(.af-am-mobile-head) {
    display: flex;
    flex-flow: row wrap;
    align-items: center;
    height: auto;
    max-height: none;
    padding: .4rem .5rem;
    gap: .35rem;
    overflow: visible;
  }
  body.atf-active.af-advancedmenu-layout .af-am-mobile-head { display: flex; flex: 1 1 auto; align-items: center; gap: .3rem; min-width: 0; }
  .af-am-mobile-actions {
    display: flex;
    flex: 1 1 auto;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: .3rem;
    margin: 0;
    padding: 0;
    list-style: none;
  }
  .af-am-mobile-actions:empty { display: none; }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-avatar-control { order: 2; margin: 0; }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-guest-account { order: 2; width: auto; }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-guest-actions {
    flex-direction: row;
    flex-wrap: wrap;
    width: auto;
  }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-guest-action {
    width: auto;
    max-width: none;
    padding-inline: .45rem;
    gap: .25rem;
  }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-guest-action .af-am-title {
    position: static;
    width: auto;
    height: auto;
    clip-path: none;
  }
  body.atf-active.af-advancedmenu-layout .af-am-rail .af-am-avatar-control:has(.af-am-guest-avatar),
  body.atf-active.af-advancedmenu-layout .af-am-navigation[data-af-am-mobile-ready] .af-am-bar,
  body.atf-active.af-advancedmenu-layout .af-am-navigation[data-af-am-mobile-ready] .af-am-logout,
  body.atf-active.af-advancedmenu-layout .af-am-mobile-duplicate { display: none; }
  body.atf-active.af-advancedmenu-layout .af-am-mobile-drawer-links:not([hidden]) {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .35rem;
    margin-block-end: .65rem;
  }
  body.atf-active.af-advancedmenu-layout .af-am-drawer-tablist:not(:focus-within) {
    position: static;
    width: auto;
    height: auto;
    overflow: visible;
    clip-path: none;
    margin-block-end: .85rem;
  }
  body.atf-active.af-advancedmenu-layout .af-am-drawer {
    top: auto;
    bottom: max(8px, env(safe-area-inset-bottom, 0px));
    left: max(8px, var(--af-am-safe-left));
    width: min(var(--af-am-drawer-width, 340px), calc(100% - max(8px, var(--af-am-safe-left)) - max(8px, env(safe-area-inset-right, 0px))));
    max-height: calc(100dvh - 5rem - env(safe-area-inset-bottom, 0px));
  }
}
CSS;
    if ($headerLayout) {
        $stackedForumCard = <<<CSS
    --atf-index-card-columns: auto minmax(0, 1fr);
    --atf-index-card-areas: "art art" "status identity" ". stats" ". subforums" "lastpost lastpost";
    --atf-index-card-rows: var(--atf-index-card-art-row, 0px) auto auto auto auto;
    --atf-index-card-row-gap: 0;
    --atf-index-card-identity-display: contents;
    --atf-index-card-art-limit: calc(var(--atf-index-card-art-row, 0px) + 2rem);
    --atf-index-card-art-mask: linear-gradient(#000 70%, transparent);
    --atf-index-card-status-align: start;
    --atf-index-stacked-lastpost-padding: .55rem 0 0;
    --atf-index-full-lastpost-separator: block;
CSS;
        $css .= <<<CSS
@media (max-width: {$tablet}px) {
  body.atf-active.atf-index-page {
    --atf-index-forum-cols: 2;
    --atf-index-forum-tail-even: auto;
    --atf-index-forum-tail-odd: 1 / -1;
    --atf-index-panel-cols: 2;
    --atf-index-stat-cols: 2;
    --atf-index-ornate-corner: 37px;
    --atf-index-ornate-crest: 83px;
    --atf-index-section-gap: .85rem;
  }
  body.atf-active.atf-index-page .atf-index .atf-forum-category { container: atf-forum-category / inline-size; }
  body.atf-active.atf-index-page .atf-index__statistics { container: atf-index-statistics / inline-size; }
  body.atf-active.atf-index-page .atf-index__statistics .af_as_panel { container: atf-index-stat-panel / inline-size; }
  body.atf-active.atf-index-page .atf-index__statistics .af_as_panel:last-child { grid-column: 1 / -1; }
  body.atf-active.atf-index-page .atf-index__statistics .af_as_stats { grid-auto-rows: auto; }
  body.atf-active.atf-index-page .atf-index__statistics .af_as_stat_lbl { font-size: .72rem; }
  body.atf-active.atf-index-page .atf-index__statistics .af_as_recent_title { white-space: normal; }
  body.atf-active.atf-index-page .atf-index__statistics :is(.af_as_recent_title, .af_as_stat_num, .af_as_stat_lbl, .atf-index__record) {
    overflow-wrap: anywhere;
  }
  body.atf-active.atf-index-page .atf-index__statistics .atf-index__record > .atf-frame-icon { flex: none; }
  body.atf-active.atf-index-page.atf-forum-layout--grid .atf-index .atf-forum-card {
{$stackedForumCard}
  }
  @container atf-forum-category (max-width: 36rem) {
    body.atf-active.atf-index-page.atf-forum-layout--grid .atf-index .atf-forum-category__forums { --atf-index-forum-cols: 1; }
    body.atf-active.atf-index-page.atf-forum-layout--full .atf-index .atf-forum-card {
{$stackedForumCard}
    }
  }
  body.atf-active.atf-index-page .atf-index .atf-forum-card {
    --atf-index-card-padding: .7rem .75rem .65rem;
    min-width: 0;
  }
  body.atf-active.atf-index-page .atf-index :is(.atf-forum-card__description, .atf-forum-card__stat dd) {
    min-width: 0;
    overflow-wrap: anywhere;
  }
  body.atf-active.atf-index-page .atf-index .atf-forum-lastpost__thread { white-space: normal; overflow-wrap: anywhere; }
  body.atf-active.atf-index-page .atf-index .atf-forum-category__identity { min-width: 0; overflow-wrap: anywhere; }
  body.atf-active.atf-index-page .atf-index .atf-forum-category__collapse { flex: 0 0 2.75rem; height: 2.75rem; }
  body.atf-active.atf-index-page .atf-index .atf-forum-category__count { display: block; }
  body.atf-active.atf-index-page .atf-index .atf-subforums-chip { min-height: 2.25rem; }
  body.atf-active.atf-index-page .atf-index .atf-subforums-popover a { min-height: 2.75rem; align-items: center; }
  body.atf-active.atf-index-page :is(.atf-page-shell.atf-index, .atf-footer-composition) { box-sizing: border-box; }
  body.atf-active .atf-index__hero { --afn-focus:var(--afn-focus-tablet, var(--afn-focus-desktop)); }
  body.atf-active .atf-hero-panel__grid:not([data-afn-zone], [data-afn-band]) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  body.atf-active .atf-hero-panel__block:not([data-afn-style]) { grid-column: span 1; }
  body.atf-active.atf-index-page :is(.atf-hero-panel__banner, .atf-hero-panel__block--wide) { grid-column: 1 / -1; }
  body.atf-active.atf-index-page .af-fastnews-links {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
  }
  body.atf-active.atf-index-page .af-fastnews-links[data-columns="1"] { grid-template-columns: minmax(0, 1fr); }
  body.atf-active.atf-index-page .af-fastnews-links a > span { min-width: 0; overflow-wrap: anywhere; }
  body.atf-active.atf-index-page .af-fastnews-promo { height: auto; max-height: none; }
  body.atf-active.atf-index-page .af-fastnews-news-image { height: auto; object-fit: contain; }
}
@media (max-width: {$mobile}px) {
  body.atf-active.atf-index-page {
    --atf-index-shell-top: 17px;
    --atf-index-section-gap: .8rem;
    --atf-index-pun-padding: .8rem .45rem;
    --atf-index-shell-padding: 0;
    --atf-index-card-height: 0px;
    --atf-frame-insert-max-width: 48px;
    --atf-index-forum-cols: 1;
    --atf-index-panel-cols: 1;
    --atf-index-recent-limit: none;
    --atf-index-recent-overflow: visible;
    --atf-index-hero-direction: column;
    --atf-index-hero-welcome-margin: 0;
    --atf-index-hero-align: flex-start;
    --atf-index-hero-padding: 1.3rem 1.45rem;
    --atf-index-hero-gap: .6rem;
    --atf-index-hero-shade: linear-gradient(90deg, #060c15f0, #060c15b3 41%, #060c150d 100%);
    --atf-index-banner-position: 57% center;
    --atf-index-medallion: 39px;

  }
  body.atf-active.atf-index-page.af-advancedmenu-layout { padding-inline-start: 0; }
  body.atf-active.atf-index-page #container,
  body.atf-active.atf-index-page #content,
  body.atf-active.atf-index-page .wrapper {
    box-sizing: border-box;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    padding-inline: 0;
  }
  body.atf-active .atf-hero-panel,
  body.atf-active .atf-index__hero,
  body.atf-active.atf-index-page .atf-forum-category__header {
    box-sizing: border-box;
    min-width: 0;
    max-width: 100%;
  }
  body.atf-active .atf-index__branding,
  body.atf-active .atf-index__welcome { width: 100%; }
  body.atf-active.atf-index-page .atf-index .atf-forum-category__forums { row-gap: .55rem; }
  body.atf-active.atf-index-page .atf-index .atf-forum-card__title { white-space: normal; }
  body.atf-active.atf-index-page.atf-forum-layout--full .atf-index .atf-forum-card {
{$stackedForumCard}
  }
  body.atf-active.atf-index-page .atf-index__statistics { --atf-panel-corner: 29px; }
  body.atf-active.atf-index-page #footer .wrapper,
  body.atf-active.atf-index-page .atf-footer-composition {
    width: var(--atf-page-content-width);
    padding-inline: 0;
    overflow-wrap: anywhere;
  }
  body.atf-active .atf-index__hero { --afn-focus:var(--afn-focus-mobile, var(--afn-focus-desktop)); }
  body.atf-active .atf-index__welcome { max-width: 100%; }
  body.atf-active .atf-index__branding h1 { font-size: clamp(1.55rem, 6vw, 2.4rem); letter-spacing: .11em; }
  body.atf-active .atf-hero-panel { padding: .72rem; }
  body.atf-active .atf-header-zones[data-afn-mode="desktop"] [data-afn-style] {
    grid-column:1 / -1;
    grid-row:auto;
  }
  body.atf-active .atf-header-zones[data-logo-mobile-flat] {
    --afn-logo-hang: 0px;
    --afn-logo-lift: 0px;
  }
  body.atf-active .atf-hero-panel__grid:not([data-afn-zone], [data-afn-band]) { grid-template-columns: minmax(0, 1fr); }
  body.atf-active .atf-hero-panel__block:not([data-afn-style]) { grid-column: 1 / -1; }

  body.atf-active.atf-index-page { background-attachment: scroll; --atf-bg-page-height: 100lvh; }

}
@media (max-width: {$narrow}px) {
  body.atf-active.atf-index-page {
    --atf-index-ornate-corner: 29px;
    --atf-index-ornate-crest: 57px;
    --atf-index-hero-padding: 1.05rem 1rem;
  }

}
CSS;
    }
    return $css;
}

/** Admin-only notice for the temporary live preview; guests never receive it. */
function af_adaptivethemeframework_inject_preview_banner(string &$page): void
{
    if (defined('IN_ADMINCP')) return;
    $preview = af_atf_visual_family_live_preview();
    if ($preview === null || strpos($page, 'data-atf-family-preview-banner') !== false) return;
    $e = 'htmlspecialchars_uni';
    $banner = '<div data-atf-family-preview-banner role="status">'
        .$e(af_atf_header_lang('visual_family_preview_banner', af_atf_visual_family_label($preview)))
        .'<form data-atf-family-controls method="post" action="'.$e(af_atf_family_preview_endpoint()).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e((string)$GLOBALS['mybb']->post_code).'">'
        .'<button name="family" value="" data-atf-family-preview="">'.$e(af_atf_header_lang('vf_stop')).'</button><span role="status" aria-live="polite"></span></form></div>';
    $page = (string)preg_replace_callback('~<body\b[^>]*>~i', static fn(array $m): string => $m[0].$banner, $page, 1);
    $page = (string)preg_replace_callback('~</head>~i', static fn() => '<style data-atf-family-preview-banner-css>'
        .'[data-atf-family-preview-banner]{position:fixed;top:0;left:0;right:0;z-index:2000;display:flex;flex-wrap:wrap;'
        .'gap:.25rem .6rem;align-items:center;justify-content:center;padding:.35rem .8rem;background:#141c26f2;'
        .'color:#dfe2ea;font:500 .8rem/1.4 sans-serif;border-bottom:1px solid #607089}'
        .'[data-atf-family-preview-banner] a{color:#e2b7ff}'
        .'body.atf-active{padding-top:2.1rem}</style></head>', $page, 1);
}
