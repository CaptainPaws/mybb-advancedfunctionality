<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once dirname(__DIR__, 3).'/admin/ui.php';

final class AF_AGE_AdminUI
{
    public static function e(string $text): string
    {
        return AF_Admin_UI::e($text);
    }

    public static function t(array $labels, string $key): string
    {
        return self::e($labels[$key] ?? $key);
    }

    public static function icon(string $name): string
    {
        return AF_Admin_UI::icon($name);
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
        return AF_Admin_UI::link($url, $label, $primary);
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
