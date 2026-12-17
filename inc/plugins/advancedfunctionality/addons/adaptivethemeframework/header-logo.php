<?php
if (!defined('IN_MYBB')) die('No direct access');

/** Explicit branding shares the existing header copy and uses image URLs only. */
function af_atf_header_logo_composition(array $header): array
{
    $logo = $header['logo'];
    $e = 'af_atf_header_escape';
    $title = $header['show_title'] ? $header['title'] : '';
    $image = $logo['image'];
    $available = match ($logo['type']) {
        'image' => af_atf_background_file($image) !== null,
        'svg' => realpath(MYBB_ROOT.$image) === realpath(MYBB_ROOT).'/'.$image && is_file(MYBB_ROOT.$image),
        default => false,
    };
    $mark = $title === '' ? '' : $e($title);
    if ($available) {
        $alt = $logo['alt'] !== '' ? $logo['alt'] : ($header['title'] ?: (string)($GLOBALS['mybb']->settings['bbname'] ?? ''));
        $mark = '<img src="'.$e(af_atf_header_absolute_url($image)).'" alt="'.$e($alt).'">';
    }
    if ($mark !== '') {
        $mark = '<div class="atf-header-logo__slot"><h1 class="atf-header-logo__mark"'
            .($logo['shadow'] ? ' data-logo-shadow' : '').($logo['glow'] ? ' data-logo-glow' : '').'>'.$mark.'</h1></div>';
    }

    $copy = '';
    foreach ([
        'subtitle'=>['atf-index__subtitle', $logo['subtitle_style']],
        'description'=>['atf-index__tagline', $logo['tagline_style']],
    ] as $field => [$class, $style]) {
        if ($header['show_'.$field] && $header[$field] !== '') {
            $copy .= '<p class="'.$class.'" data-logo-copy="'.$e($style).'">'.$e($header[$field]).'</p>';
        }
    }
    if ($copy !== '') $copy = '<div class="atf-header-logo__copy">'.$copy.'</div>';

    $preset = $logo['preset'];
    $outside = in_array($preset, ['above', 'overlap', 'over-frame'], true);
    $align = in_array($preset, ['left', 'right', 'center'], true) ? $preset : $logo['align'];
    $style = '--afn-logo-size:'.$logo['size'].'px;--afn-logo-tracking:'.($logo['tracking'] / 100).'em;'
        .'--afn-logo-opacity:'.($logo['opacity'] / 100).';--afn-logo-overlap:'.$logo['overlap'].'px;'
        .'--afn-logo-reveal:'.($logo['animate'] ? $logo['reveal'] : 0).'px;--afn-logo-duration:'.$logo['duration'].'ms;'
        .'--afn-logo-align:'.$align;
    if ($logo['mobile_size'] > 0) $style .= ';--afn-mobile-logo-size:'.max(24, $logo['mobile_size']).'px';
    if ($logo['mobile_position'] !== 'inherit') {
        [, $mobileAlign] = explode('-', $logo['mobile_position'], 2);
        $style .= ';--afn-mobile-logo-align:'.$mobileAlign;
    }
    return [
        'before'=>$outside ? $mark : '',
        'inside'=>($outside ? '' : $mark).$copy,
        'attributes'=>' data-logo-preset="'.$e($preset).'"'
            .($logo['mobile_overlap'] ? '' : ' data-logo-mobile-flat').' style="'.$e($style).'"',
    ];
}
