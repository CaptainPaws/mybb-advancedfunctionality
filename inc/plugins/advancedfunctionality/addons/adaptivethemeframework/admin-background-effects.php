<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

require_once __DIR__.'/background-upload.php';

function af_atf_background_admin_controls(string $prefix, array $effects, bool $allowAttachment = true): void
{
    $e = 'af_atf_header_escape';
    $groups = [
        'Изображение'=>['x','y','scale'],
        'Цветокоррекция'=>['brightness','contrast','saturation','blur'],
        'Затемнение и фильтры'=>['shade','tint_alpha','vignette'],
        'Текстурные эффекты'=>['grain','grain_size'],
    ];
    $ranges = af_atf_background_ranges();
    foreach ($groups as $label => $keys) {
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>'.$label.'</legend>';
        if ($label === 'Изображение') {
            af_atf_background_admin_position($effects);
        }
        if ($label === 'Текстурные эффекты') {
            echo '<label><input type="hidden" name="'.$e($prefix).'[grain_enabled]" value="0">'
                .'<input type="checkbox" name="'.$e($prefix).'[grain_enabled]" value="1" data-atf-effect="grain_enabled"'
                .($effects['grain_enabled'] ? ' checked' : '').'> Включить зернистость</label>';
        }
        foreach ($keys as $key) {
            [$caption,$min,$max,, $suffix] = $ranges[$key];
            $value = $effects[$key];
            echo af_atf_image_admin_range($prefix.'['.$key.']', $caption, $min, $max, $value,
                $value.$suffix, ['data-atf-effect'=>$key, 'data-atf-unit'=>$suffix], af_atf_background_admin_reset($key));
        }
        if ($label === 'Изображение') {
            foreach (af_atf_background_options() as $key => [$caption,$options]) {
                if (!$allowAttachment && $key === 'attachment') continue;
                echo '<div class="atf-acp-bg-control"><label>'.$caption.' <select name="'.$e($prefix).'['.$key.']" data-atf-effect="'.$key.'">';
                foreach ($options as $value => $text) {
                    echo '<option value="'.$value.'"'.($effects[$key] === $value ? ' selected' : '').'>'.$text.'</option>';
                }
                echo '</select></label>'.af_atf_background_admin_reset($key).'</div>';
            }
        } elseif ($label === 'Затемнение и фильтры') {
            foreach (af_atf_background_colors() as $key => [$caption]) {
                echo '<div class="atf-acp-bg-control"><label>'.$caption.' <input type="color" name="'.$e($prefix).'['.$key.']"'
                    .' data-atf-effect="'.$key.'" value="'.$e($effects[$key]).'"></label>'.af_atf_background_admin_reset($key).'</div>';
            }
        }
        echo '</fieldset>';
    }
}

function af_atf_background_admin_reset(string $key): string
{
    return '<button type="button" data-atf-reset-effect="'.$key.'">Сбросить</button>';
}

function af_atf_background_admin_position(array $effects): void
{
    echo '<div class="atf-acp-bg-position" role="group" aria-label="Положение изображения">';
    foreach ([0=>'Сверху', 50=>'Посередине', 100=>'Снизу'] as $y => $vertical) {
        foreach ([0=>'слева', 50=>'по центру', 100=>'справа'] as $x => $horizontal) {
            echo '<button type="button" data-atf-position="'.$x.','.$y.'" aria-label="'.$vertical.' '.$horizontal.'" aria-pressed="'
                .($effects['x'] === $x && $effects['y'] === $y ? 'true' : 'false').'"><span aria-hidden="true">•</span></button>';
        }
    }
    echo '</div>';
}
