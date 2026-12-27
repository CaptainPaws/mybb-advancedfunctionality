<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_Admin_UI
{
    private const ICONS = [
        'home' => 'M3 11l9-8 9 8 M5 10v10h5v-6h4v6h5V10',
        'forums' => 'M4 4h16v12H9l-5 4z M7 8h10 M7 12h7',
        'users' => 'M12 4a3 3 0 1 0 0 6 3 3 0 1 0 0-6 M4 19v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2z',
        'style' => 'M3 4h18v16H3z M3 9h18 M9 9v11',
        'overview' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'diagnostics' => 'M2 12h4l3-7 5 14 3-7h5',
        'security' => 'M12 22s7-4 7-11V5l-7-3-7 3v6c0 7 7 11 7 11z M9 12l2 2 4-4',
        'installation' => 'M4 8h16v12H4z M3 4h18v4H3z M9 12h6',
        'platform' => 'M3 6l9-4 9 4-9 4z M3 12l9 4 9-4 M3 18l9 4 9-4',
        'php' => 'M8 5l-5 7 5 7 M16 5l5 7-5 7 M14 4l-4 16',
        'filesystem' => 'M3 7h7l2 3h9v10H3z M3 7V4h7l2 3h7v3',
        'process' => 'M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2 M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10z',
        'maintenance' => 'M20 7a9 9 0 1 0 1 9 M20 2v5h-5 M12 7v5l3 2',
        'settings' => 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8z M9 2h6l1 3 3 1 2 5-2 2v3l-4 4-3-1-3 1-4-4v-3l-2-2 2-5 3-1z',
        'check' => 'M5 12l4 4L19 6',
        'copy' => 'M8 8h12v12H8z M16 4H4v12',
    ];

    public static function e(string $text): string
    {
        return htmlspecialchars_uni($text);
    }

    public static function icon(string $name): string
    {
        return '<svg class="af-acp-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            .'stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><path d="'
            .(self::ICONS[$name] ?? self::ICONS['overview']).'"/></svg>';
    }

    public static function link(string $url, string $label, bool $primary = false): string
    {
        return '<a class="af-acp-button'.($primary ? ' af-acp-primary' : '').'" href="'.self::e($url).'">'.self::e($label).'</a>';
    }

    private static bool $stylesheetLoaded = false;
    private static bool $scriptLoaded = false;

    public static function mode(): string
    {
        global $mybb, $cache;
        if (!isset($cache->read('plugins')['active'][AF_PLUGIN_ID]) || !empty($mybb->settings['no_plugins'])
            || ($mybb->config['af_acp_theme'] ?? true) === false) {
            return 'original';
        }
        return match ((string)($mybb->settings['af_core_acp_theme'] ?? '1')) {
            '1' => 'dark',
            'light' => 'light',
            'system' => 'system',
            default => 'original',
        };
    }

    public static function globalEnabled(): bool
    {
        return self::mode() !== 'original';
    }

    private static function styleTag(string $attributes = ''): string
    {
        return '<link rel="stylesheet"'.$attributes.' href="'
            .self::e(af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-admin-ui.css')).'">';
    }

    public static function stylesheet(): void
    {
        if (!self::$stylesheetLoaded) {
            self::$stylesheetLoaded = true;
            echo self::styleTag();
        }
    }

    public static function catalogAssets(): void
    {
        global $page;
        if (self::globalEnabled()) {
            return;
        }
        if (!self::$stylesheetLoaded) {
            self::$stylesheetLoaded = true;
            $page->extra_header .= self::styleTag();
        }
        self::script();
    }

    public static function globalStylesheet(): void
    {
        global $mybb, $page;
        $mode = self::mode();
        if ($mode === 'original' || self::$scriptLoaded) {
            return;
        }
        $settings = $page->active_module === 'config' && $page->active_action === 'settings'
            && $mybb->get_input('action') === 'change';
        $route = $page->active_module.'-'.$page->active_action;
        $page->extra_header .= '<meta name="viewport" content="width=device-width, initial-scale=1">'
            .self::styleTag(' id="af-acp-theme" data-mode="'.$mode.'" data-route="'.self::e($route).'"'
                .($settings ? ' data-settings-group="1"' : ''));
        self::$stylesheetLoaded = true;

        $appearance = '';
        if (check_admin_permissions(['module'=>'config','action'=>'settings'], false)) {
            $gid = af_find_gid('af_core');
            if ($gid) {
                $appearance = 'index.php?module=config-settings&action=change&gid='.$gid.'#setting_af_core_acp_theme';
            }
        }
        self::script($appearance);
    }

    private static function script(string $appearance = ''): void
    {
        global $page, $lang, $mybb;
        if (self::$scriptLoaded) {
            return;
        }
        self::$scriptLoaded = true;
        $russian = str_starts_with((string)($lang->language ?? ''), 'russian');
        $labels = [
            'close' => $lang->af_acp_close ?? ($russian ? 'Закрыть' : 'Close'),
            'navigation' => $lang->af_acp_navigation ?? ($russian ? 'Меню ACP' : 'ACP menu'),
            'appearance' => $lang->af_acp_appearance ?? ($russian ? 'Оформление ACP' : 'ACP appearance'),
            'plugin-search' => $russian ? 'Найти плагин' : 'Find a plugin',
            'no-plugins' => $russian ? 'Плагины не найдены.' : 'No matching plugins.',
            'brand' => $mybb->settings['bbname'] ?? 'MyBB',
            'hint' => $lang->mybb_admin_cp,
            'appearance-url' => $appearance,
            'navigation-icons' => json_encode(array_intersect_key(self::ICONS, array_flip([
                'home', 'forums', 'users', 'style', 'process', 'platform', 'maintenance', 'installation',
            ])), JSON_THROW_ON_ERROR),
        ];
        $attributes = '';
        foreach ($labels as $key => $label) {
            $attributes .= ' data-'.$key.'="'.self::e((string)$label).'"';
        }
        $page->extra_header .= '<script defer id="af-acp-script"'.$attributes.' src="'
            .self::e(af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-admin-ui.js')).'"></script>';
    }

    public static function dropdown(string $id, string $label, array $groups): string
    {
        $id = self::e($id);
        $html = '<div class="af-dropdown"><button type="button" class="af-acp-button" id="'.$id.'-trigger"'
            .' data-af-dropdown="'.$id.'" popovertarget="'.$id.'" aria-controls="'.$id.'">'.self::e($label).'</button>'
            .'<div class="af-dropdown-panel" popover="auto" id="'.$id.'" role="group" aria-labelledby="'.$id.'-trigger">';
        foreach ($groups as $group) {
            $html .= '<div class="af-dropdown-group'.(!empty($group['danger']) ? ' af-dropdown-danger' : '').'">';
            if (isset($group['title'])) {
                $html .= '<strong>'.self::e($group['title']).'</strong>';
            }
            $html .= '<ul><li>'.implode('</li><li>', $group['items']).'</li></ul></div>';
        }
        return $html.'</div></div>';
    }

    public static function tab(string $url, string $label, string $icon, bool $active): string
    {
        return '<a'.($active ? ' aria-current="page"' : '').' href="'.self::e($url).'">'
            .self::icon($icon).self::e($label).'</a>';
    }

    public static function heading(string $icon, string $title, string $description): void
    {
        echo '<header class="af-acp-pagehead"><span class="af-acp-iconbox">'.self::icon($icon).'</span><div><h2>'
            .self::e($title).'</h2><p>'.self::e($description).'</p></div></header>';
    }

    public static function badge(string $label, string $tone = 'neutral'): string
    {
        $tone = in_array($tone, ['success', 'pending', 'error'], true) ? $tone : 'neutral';
        return '<span class="af-acp-badge af-acp-'.$tone.'">'.self::e($label).'</span>';
    }
}
