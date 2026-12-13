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
    if (in_array($variant, ['ornate', 'pun', 'statistics', 'navigation', 'metric'], true)) {
        $hasBottomClasp = in_array($variant, ['ornate', 'statistics', 'navigation'], true);
        foreach (['top', 'bottom'] as $side) {
            if ($side === 'bottom' && $hasBottomClasp) {
                $parts .= af_adaptivethemeframework_frame_piece('edge', 'bottom atf-frame__edge--start')
                    .af_adaptivethemeframework_frame_piece('edge', 'bottom atf-frame__edge--end');
            } else {
                $parts .= af_adaptivethemeframework_frame_piece('edge', $side);
            }
            if ($variant === 'ornate') {
                foreach (['outer-start', 'inner-start', 'inner-end', 'outer-end'] as $position) {
                    $parts .= af_adaptivethemeframework_frame_piece('insert', $side.' atf-frame__'.$position);
                }
            }
        }
        foreach (['left', 'right'] as $side) {
            $parts .= af_adaptivethemeframework_frame_piece('vertical', $side);
            if ($variant !== 'metric') $parts .= af_adaptivethemeframework_frame_piece('side-insert', $side);
        }
        foreach (['tl', 'tr', 'bl', 'br'] as $corner) $parts .= af_adaptivethemeframework_frame_piece('corner', $corner);

        if ($variant === 'ornate') {
            $parts .= af_adaptivethemeframework_frame_piece('crest', 'top')
                .af_adaptivethemeframework_frame_piece('clasp', 'bottom');
        } elseif ($variant === 'statistics') {
            $parts .= af_adaptivethemeframework_frame_piece('insert', 'top atf-frame__center')
                .af_adaptivethemeframework_frame_piece('clasp', 'bottom');
        } elseif ($variant === 'navigation') {
            foreach (['top', 'bottom'] as $side) $parts .= af_adaptivethemeframework_frame_piece('clasp', $side);
        }
    } elseif (in_array($variant, ['card', 'standard', 'compact', 'modal'], true)) {
        foreach (['top', 'bottom'] as $side) $parts .= af_adaptivethemeframework_frame_piece('card-edge', $side);
        foreach (['left', 'right'] as $side) $parts .= af_adaptivethemeframework_frame_piece('card-vertical', $side);
        foreach (['tl', 'tr', 'bl', 'br'] as $corner) $parts .= af_adaptivethemeframework_frame_piece('card-corner', $corner);
    } elseif ($variant === 'category') {
        $parts = af_adaptivethemeframework_frame_piece('category-end', 'left')
            .af_adaptivethemeframework_frame_piece('category-end', 'right')
            .af_adaptivethemeframework_frame_piece('gem');
    } elseif (in_array($variant, ['icon', 'gem', 'insert'], true)) {
        $parts = af_adaptivethemeframework_frame_piece($variant === 'icon' ? 'medallion' : $variant);
    } elseif ($variant !== 'separator') {
        return '';
    }
    return $frames[$variant] = '<span class="atf-frame atf-frame--'.$variant.'" aria-hidden="true">'.$parts.'</span>';
}

/** Decorate an existing ATF page shell without wrapping or moving its contents. */
function af_adaptivethemeframework_decorate_pun(string &$page): void
{
    if (!str_contains($page, 'atf-page-shell')) return;

    $decorated = false;
    $page = (string)preg_replace_callback(
        '~(<(?:div|main|section)\b[^>]*?\sclass\s*=\s*)(["\'])([^"\']*)\2([^>]*>)~i',
        static function (array $match) use (&$decorated): string {
            if ($decorated) return $match[0];
            $classes = preg_split('/\s+/', trim($match[3])) ?: [];
            if (!in_array('pun', $classes, true) || !in_array('atf-page-shell', $classes, true)) return $match[0];

            $decorated = true;
            if (in_array('atf-pun-frame', $classes, true)) return $match[0];
            return $match[1].$match[2].'atf-pun-frame '.$match[3].$match[2].$match[4]
                .af_adaptivethemeframework_frame('pun');
        },
        $page
    );
}

/** AdvancedMenu owns markup and actions; ATF supplies the shared rail frame. */
function af_adaptivethemeframework_decorate_navigation(string &$page): void
{
    if (!str_contains($page, 'data-af-am-navigation="1"')
        || str_contains($page, 'class="atf-frame atf-frame--navigation"')) return;

    $rail = '<div class="af-am-rail">';
    $page = str_replace($rail, $rail.af_adaptivethemeframework_frame('navigation'), $page);
}

function af_adaptivethemeframework_frame_icon(string $icon): string
{
    return '<svg class="atf-frame-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        .'<use href="#atf-warp-icon-'.$icon.'"/></svg>';
}
