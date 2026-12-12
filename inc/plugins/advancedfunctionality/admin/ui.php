<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_Admin_UI
{
    private const ICONS = [
        'overview' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'diagnostics' => 'M2 12h4l3-7 5 14 3-7h5',
        'security' => 'M12 22s7-4 7-11V5l-7-3-7 3v6c0 7 7 11 7 11z M9 12l2 2 4-4',
        'installation' => 'M4 8h16v12H4z M3 4h18v4H3z M9 12h6',
        'platform' => 'M3 6l9-4 9 4-9 4z M3 12l9 4 9-4 M3 18l9 4 9-4',
        'php' => 'M8 5l-5 7 5 7 M16 5l5 7-5 7 M14 4l-4 16',
        'filesystem' => 'M3 7h7l2 3h9v10H3z M3 7V4h7l2 3h7v3',
        'process' => 'M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2 M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10z',
        'maintenance' => 'M20 7a9 9 0 1 0 1 9 M20 2v5h-5 M12 7v5l3 2',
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

    public static function stylesheet(): void
    {
        echo '<link rel="stylesheet" href="'.self::e(af_asset_build_url('/inc/plugins/advancedfunctionality/assets/af-admin-ui.css')).'">';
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
