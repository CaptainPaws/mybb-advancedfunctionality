<?php
/** Shared SVG ornaments for ATF surfaces. The sprite is emitted once per document. */
if (!defined('IN_MYBB')) die('No direct access');

function af_adaptivethemeframework_frame_library(): string
{
    static $library;
    return $library ??= (string)file_get_contents(__DIR__.'/assets/frames/warp.svg');
}

function af_adaptivethemeframework_frame_piece(string $part, string $position = ''): string
{
    return '<svg class="atf-frame__piece atf-frame__'.$part.($position === '' ? '' : ' atf-frame__'.$position)
        .'" aria-hidden="true" focusable="false"><use href="#atf-warp-'.$part.'" width="100%" height="100%"/></svg>';
}

function af_adaptivethemeframework_frame(string $variant): string
{
    static $frames = [];
    if (isset($frames[$variant])) return $frames[$variant];

    $parts = '';
    if (in_array($variant, ['ornate', 'standard', 'compact', 'category', 'navigation'], true)) {
        foreach (['top', 'bottom'] as $side) $parts .= af_adaptivethemeframework_frame_piece('edge', $side);
        foreach (['left', 'right'] as $side) $parts .= af_adaptivethemeframework_frame_piece('vertical', $side);
        foreach (['tl', 'tr', 'bl', 'br'] as $corner) $parts .= af_adaptivethemeframework_frame_piece('corner', $corner);
        if (in_array($variant, ['ornate', 'navigation'], true)) {
            foreach (['top', 'bottom'] as $side) $parts .= af_adaptivethemeframework_frame_piece('crest', $side);
        }
        if ($variant === 'category') $parts .= af_adaptivethemeframework_frame_piece('gem');
    } elseif ($variant === 'icon' || $variant === 'separator') {
        $parts = af_adaptivethemeframework_frame_piece($variant === 'icon' ? 'medallion' : 'separator');
    } else {
        return '';
    }
    return $frames[$variant] = '<span class="atf-frame atf-frame--'.$variant.'" aria-hidden="true">'.$parts.'</span>';
}

function af_adaptivethemeframework_frame_icon(string $icon): string
{
    return '<svg class="atf-frame-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        .'<use href="#atf-warp-icon-'.$icon.'"/></svg>';
}
