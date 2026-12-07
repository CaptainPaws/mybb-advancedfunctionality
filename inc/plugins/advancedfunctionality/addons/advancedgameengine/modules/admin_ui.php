<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_AdminUI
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

    public static function t(array $labels, string $key): string
    {
        return self::e($labels[$key] ?? $key);
    }

    public static function icon(string $name): string
    {
        return '<svg class="af-age-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            .'stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><path d="'
            .(self::ICONS[$name] ?? self::ICONS['overview']).'"/></svg>';
    }

    public static function badge(array $labels, string $status, ?string $key = null): string
    {
        $tone = match ($status) {
            'PASS', 'VERIFIED', 'ACTIVE', 'OK', 'ENABLED' => 'success',
            'WARNING', 'PENDING', 'STALE', 'NOT_VERIFIED', 'OVERDUE', 'BLOCKED' => 'pending',
            'ERROR', 'FAILED' => 'error',
            default => 'neutral',
        };
        return '<span class="af-age-badge af-age-'.$tone.'">'.self::t($labels, $key ?? $status).'</span>';
    }

    public static function card(array $labels, string $icon, string $title, string $value, string $status, string $note = '', string $action = '', bool $showBadge = true): void
    {
        echo '<article class="af-age-card"><span class="af-age-iconbox">'.self::icon($icon).'</span><div><h3>'
            .self::t($labels, $title).'</h3>'.($value === '' ? '' : '<strong>'.self::e($value).'</strong>')
            .($showBadge ? self::badge($labels, $status) : '')
            .($note === '' ? '' : '<p>'.self::e($note).'</p>').$action.'</div></article>';
    }

    public static function panel(array $labels, string $title, string $icon = 'overview'): void
    {
        echo '<section class="af-age-panel"><h3 class="af-age-panel-heading">'.self::icon($icon).self::t($labels, $title).'</h3>';
    }

    public static function link(string $url, string $label, bool $primary = false): string
    {
        return '<a class="af-age-button'.($primary ? ' af-age-primary' : '').'" href="'.self::e($url).'">'.self::e($label).'</a>';
    }

    public static function path(string $path, array $labels): string
    {
        return '<div class="af-age-code"><code>'.self::e($path).'</code><button type="button" class="af-age-button" data-af-age-copy="'
            .self::e($path).'" aria-label="'.self::t($labels, 'ui_copy_path').'">'.self::icon('copy').'</button></div>';
    }

    public static function values(array $labels, array $values): void
    {
        echo '<dl class="af-age-values">';
        foreach ($values as $label => $html) {
            echo '<div><dt>'.self::t($labels, $label).'</dt><dd>'.$html.'</dd></div>';
        }
        echo '</dl>';
    }

    public static function stepper(array $workflow, array $labels, bool $compact = false): void
    {
        $candidate = $workflow['candidate'];
        $step = $workflow['step'];
        $probe = $workflow['record']['results'][$candidate['profile'] ?? ''] ?? [];
        $stages = [
            'environment' => !empty($workflow['placement']['context']['af']) && $step !== 'incompatible',
            'location' => !empty($candidate['available']),
            'directory' => !empty($candidate['prepared']),
            'write' => AF_AGE_RuntimeProtection::probeValid($probe, $candidate),
            'protection' => $step === 'verified',
        ];
        // In the embedded profile the initial write is a preparation milestone.
        if (($candidate['profile'] ?? null) === AF_AGE_RuntimePaths::EMBEDDED_RUNTIME && $stages['directory']) {
            $stages['write'] = is_int($workflow['record']['prepared']['write_checked'] ?? null);
        }
        $done = count(array_filter($stages));
        echo '<div class="af-age-progress"><strong>'.self::e(sprintf($labels['ui_progress'], $done, count($stages))).'</strong>'
            .'<progress max="'.count($stages).'" value="'.$done.'" aria-label="'.self::t($labels, 'maintenance_stages').'"></progress></div>'
            .'<ol class="af-age-stepper'.($compact ? ' af-age-stepper-compact' : '').'">';
        $marked = false;
        $index = 0;
        foreach ($stages as $name => $complete) {
            ++$index;
            $active = !$complete && !$marked;
            $marked = $marked || $active;
            echo '<li class="'.($complete ? 'af-age-step-done' : ($active ? 'af-age-step-current' : 'af-age-step-waiting')).'"'
                .($active ? ' aria-current="step"' : '').'><span class="af-age-step-icon" aria-hidden="true">'
                .($complete ? self::icon('check') : $index).'</span><div><strong>'.self::t($labels, 'workflow_stage_'.$name).'</strong>'
                .(!$compact ? '<p>'.self::t($labels, 'ui_step_'.$name).'</p>' : '').'</div>'
                .self::badge($labels, $complete ? 'PASS' : ($active ? 'PENDING' : 'UNKNOWN'),
                    $complete ? 'workflow_done' : ($active ? 'maintenance_current_step' : 'workflow_waiting')).'</li>';
        }
        echo '</ol>';
    }
}
