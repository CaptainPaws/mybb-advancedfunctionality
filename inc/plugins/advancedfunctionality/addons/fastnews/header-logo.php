<?php
if (!defined('IN_MYBB')) die('No direct access');

const AF_FASTNEWS_LOGO_SVG_DIRECTORY = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/branding/';

function af_fastnews_header_logo_ranges(): array
{
    return [
        'size'=>[96, 24, 320], 'mobile_size'=>[0, 0, 320], 'tracking'=>[12, 0, 40], 'opacity'=>[100, 10, 100],
        'overlap'=>[40, 0, 96], 'reveal'=>[24, 0, 64], 'duration'=>[280, 0, 1200],
    ];
}

function af_fastnews_header_logo_flags(): array
{
    return ['shadow'=>false, 'glow'=>false, 'animate'=>true, 'mobile_overlap'=>false];
}

/** Optional composition branding. Legacy visibility flags still govern text and captions. */
function af_fastnews_normalize_header_logo(mixed $input): ?array
{
    if (!is_array($input)) return null;
    $options = [
        'type'=>['text', 'image', 'svg'],
        'preset'=>['center', 'left', 'right', 'above', 'overlap', 'over-frame'],
        'align'=>['center', 'left', 'right'],
        'mobile_position'=>['inherit', 'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'],
        'subtitle_style'=>['default', 'plain', 'muted'],
        'tagline_style'=>['default', 'plain', 'accent'],
    ];
    $ranges = af_fastnews_header_logo_ranges();
    $flags = af_fastnews_header_logo_flags();
    if (array_diff_key($input, $options + $ranges + $flags + ['image'=>true, 'alt'=>true])) return null;

    $logo = [];
    foreach ($options as $key => $values) {
        $value = $input[$key] ?? $values[0];
        if (!in_array($value, $values, true)) return null;
        $logo[$key] = $value;
    }
    foreach ($ranges as $key => [$default, $min, $max]) {
        $value = $input[$key] ?? $default;
        if (!is_int($value) || $value < $min || $value > $max) return null;
        $logo[$key] = $value;
    }
    foreach ($flags as $key => $default) {
        $value = $input[$key] ?? $default;
        if (!is_bool($value)) return null;
        $logo[$key] = $value;
    }
    $image = $input['image'] ?? '';
    $alt = $input['alt'] ?? '';
    if (!is_string($image) || !is_string($alt) || strlen(trim($alt)) > 240) return null;
    $validImage = match ($logo['type']) {
        'image' => preg_match('~^uploads/af_atf_backgrounds/[a-f0-9]{32}\.(?:jpg|png|webp|avif)$~D', $image),
        'svg' => preg_match('~^'.preg_quote(AF_FASTNEWS_LOGO_SVG_DIRECTORY, '~').'[a-z0-9_-]{1,80}\.svg$~D', $image),
        default => $image === '',
    };
    if (!$validImage) return null;
    return $logo + ['image'=>$image, 'alt'=>trim($alt)];
}
