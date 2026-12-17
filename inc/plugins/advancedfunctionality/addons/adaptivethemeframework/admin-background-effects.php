<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

require_once __DIR__.'/background-upload.php';

function af_atf_background_admin_controls(string $prefix, array $effects, bool $allowAttachment = true): void
{
    $e = 'af_atf_header_escape';
    $groups = [
        'image'=>['x','y','scale'],
        'color'=>['brightness','contrast','saturation','blur'],
        'shade'=>['shade','tint_alpha','vignette'],
        'texture'=>['grain','grain_size'],
    ];
    $ranges = af_atf_background_ranges();
    foreach ($groups as $group => $keys) {
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>'.$e(af_atf_header_lang('effect_group_'.$group)).'</legend>';
        if ($group === 'image') {
            af_atf_background_admin_position($effects);
        }
        if ($group === 'texture') {
            echo '<label><input type="hidden" name="'.$e($prefix).'[grain_enabled]" value="0">'
                .'<input type="checkbox" name="'.$e($prefix).'[grain_enabled]" value="1" data-atf-effect="grain_enabled"'
                .($effects['grain_enabled'] ? ' checked' : '').'> '.htmlspecialchars_uni(af_atf_header_lang('grain_enabled')).'</label>';
        }
        foreach ($keys as $key) {
            [$caption,$min,$max,, $suffix] = $ranges[$key];
            $value = $effects[$key];
            echo af_atf_image_admin_range($prefix.'['.$key.']', $caption, $min, $max, $value,
                $value.$suffix, ['data-atf-effect'=>$key, 'data-atf-unit'=>$suffix], af_atf_background_admin_reset($key));
        }
        if ($group === 'image') {
            foreach (af_atf_background_options() as $key => [$caption,$options]) {
                if (!$allowAttachment && $key === 'attachment') continue;
                echo '<div class="atf-acp-bg-control"><label>'.$caption.' <select name="'.$e($prefix).'['.$key.']" data-atf-effect="'.$key.'">';
                foreach ($options as $value => $text) {
                    echo '<option value="'.$value.'"'.($effects[$key] === $value ? ' selected' : '').'>'.$text.'</option>';
                }
                echo '</select></label>'.af_atf_background_admin_reset($key).'</div>';
            }
        } elseif ($group === 'shade') {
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
    return '<button type="button" data-atf-reset-effect="'.$key.'">'.htmlspecialchars_uni(af_atf_header_lang('reset')).'</button>';
}

function af_atf_background_admin_position(array $effects): void
{
    echo '<div class="atf-acp-bg-position" role="group" aria-label="'.htmlspecialchars_uni(af_atf_header_lang('image_position')).'">';
    foreach ([0=>af_atf_header_lang('top'), 50=>af_atf_header_lang('middle'), 100=>af_atf_header_lang('bottom')] as $y => $vertical) {
        foreach ([0=>af_atf_header_lang('left'), 50=>af_atf_header_lang('center'), 100=>af_atf_header_lang('right')] as $x => $horizontal) {
            echo '<button type="button" data-atf-position="'.$x.','.$y.'" aria-label="'.$vertical.' '.$horizontal.'" aria-pressed="'
                .($effects['x'] === $x && $effects['y'] === $y ? 'true' : 'false').'"><span aria-hidden="true">•</span></button>';
        }
    }
    echo '</div>';
}
