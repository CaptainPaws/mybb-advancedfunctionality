<?php
/** Shared SVG ornaments for ATF surfaces. The sprite is emitted once per document. */
if (!defined('IN_MYBB')) die('No direct access');

/** Read only packaged sprites from the registry. Memoize their symbol tables for this request. */
function af_atf_frame_sprite(string $family): array
{
    static $sprites = [];
    // The effective profile drives the sprite: public baseline vs integrated preview.
    $entry = af_atf_resolve_visual_family($family)['design']['sprite'] ?? null;
    if (!$entry) return $sprites[$family] = ['markup'=>'', 'symbols'=>[], 'prefix'=>''];
    $key = $entry['file'].':'.$entry['prefix'];
    if (isset($sprites[$key])) return $sprites[$key];
    $path = __DIR__.'/assets/frames/'.$entry['file'];
    $markup = is_file($path) && is_readable($path) ? (@file_get_contents($path) ?: '') : '';
    preg_match_all('~<symbol\b[^>]*\sid=["\']([a-z0-9-]+)["\']~i', $markup, $matches);
    return $sprites[$key] = ['markup'=>$markup, 'symbols'=>array_fill_keys($matches[1], true), 'prefix'=>$entry['prefix']];
}

function af_adaptivethemeframework_frame_library(?string $requested = null): string
{
    $id = af_atf_resolve_visual_family($requested)['id'];
    if (!empty(af_atf_resolve_visual_family($id)['design']['css_only'])) {
        $icons = af_atf_shared_frame_icons();
        return '<svg class="atf-frame-library" width="0" height="0" aria-hidden="true">'.$icons.'</svg>';
    }
    return af_atf_frame_sprite($id)['markup'];
}

function af_atf_frame_symbol(string $part, string $family): string
{
    $sprite = af_atf_frame_sprite($family);
    $symbol = $sprite['prefix'].$part;
    if (isset($sprite['symbols'][$symbol])) return $symbol;
    return '';
}

/** One semantic frame entry point for page shells and all shared components. */
function af_atf_component_frame(string $role, ?string $requested = null): string
{
    $family = af_atf_resolve_visual_family($requested);
    $roles = $family['design']['frames'] ?? [];
    $fallback = af_atf_visual_family_registry()['gothic']['design']['frames'];
    // Layout-specific roles reuse the existing geometry and active family sprite.
    $sharedRole = match ($role) {
        'post', 'thread-banner' => 'card',
        'post-plaque', 'post-signature', 'post-reputation', 'thread-editor' => 'drawer',
        'post-divider', 'signature-divider' => 'separator',
        default => $role,
    };
    $variant = match ($role) {
        'header'=>$family['header']['frames']['outer'],
        'header-block'=>$family['header']['frames']['block'],
        'header-separator'=>$family['header']['separator'],
        default=>array_key_exists($role, $roles) ? $roles[$role] : (array_key_exists($sharedRole, $roles) ? $roles[$sharedRole] : ($fallback[$sharedRole] ?? null)),
    };
    $frame = is_string($variant) ? af_adaptivethemeframework_frame($variant, $family['id']) : '';
    if (!defined('IN_ADMINCP') && class_exists(\ATF\Runtime\Panel::class,false)) {
        $art = \ATF\Runtime\Panel::frameDecoration($role);
        if ($art !== '') {
            if ($frame === '') return '<span class="atf-frame" data-atf-frame-role="'.$role.'" aria-hidden="true">'.$art.'</span>';
            if (str_ends_with($frame,'</span>')) $frame = substr($frame,0,-7).$art.'</span>';
        }
    }
    return $frame === '' ? '' : '<span data-atf-frame-role="'.$role.'"'.substr($frame, strlen('<span'));
}

/** Shared local SVG reference for packaged frame symbols. */
function af_atf_frame_use(string $symbol, string $width = '100%', string $height = '100%'): string
{
    return '<use href="#'.htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8').'" width="'
        .htmlspecialchars($width, ENT_QUOTES, 'UTF-8').'" height="'.htmlspecialchars($height, ENT_QUOTES, 'UTF-8').'"/>';
}

function af_adaptivethemeframework_frame_piece(string $part, string $position = '', ?string $family = null, string $style = ''): string
{
    $symbol = af_atf_frame_symbol($part, $family ?? af_atf_active_visual_family());
    if ($symbol === '') return '';
    // Placement styles come only from the packaged registry (trusted code) and
    // let a family position/count/asymmetrise ornaments without new renderers.
    $attr = $style === '' ? '' : ' style="'.htmlspecialchars($style, ENT_QUOTES, 'UTF-8').'"';
    return '<svg class="atf-frame__piece atf-frame__'.$part.($position === '' ? '' : ' atf-frame__'.$position)
        .'"'.$attr.' aria-hidden="true" focusable="false">'.af_atf_frame_use($symbol).'</svg>';
}

function af_adaptivethemeframework_frame(string $variant, ?string $requested = null): string
{
    static $frames = [];
    $profile = af_atf_resolve_visual_family($requested);
    $family = $profile['id'];
    $key = $family.':'.($profile['design']['sprite']['prefix'] ?? 'css').':'.$variant;
    if (isset($frames[$key])) return $frames[$key];

    $piece = static fn(string $part, string $position = ''): string => af_adaptivethemeframework_frame_piece($part, $position, $family);
    $parts = '';
    // ATF-VF-00-R2: a family may declare its own composition per variant —
    // an ordered list of [part, position, placement-style] placements. Roles
    // still name component purpose; geometry stays family-owned. Without a
    // composition the legacy presets below keep every shipped family intact.
    $composition = $profile['design']['compositions'][$variant] ?? null;
    if (is_array($composition)) {
        foreach ($composition as $place) {
            if (!is_array($place) || !isset($place[0]) || !is_string($place[0])) continue;
            $parts .= af_adaptivethemeframework_frame_piece($place[0], $place[1] ?? '', $family, $place[2] ?? '');
        }
    } elseif (in_array($variant, ['ornate', 'pun', 'statistics', 'navigation', 'metric'], true)) {
        foreach (['top', 'bottom'] as $side) {
            $parts .= $piece('edge', $side);
            if ($variant === 'ornate') {
                foreach (['outer-start', 'inner-start', 'inner-end', 'outer-end'] as $position) {
                    $parts .= $piece('insert', $side.' atf-frame__'.$position);
                }
            }
        }
        foreach (['left', 'right'] as $side) {
            $parts .= $piece('vertical', $side);
            if ($variant !== 'metric') $parts .= $piece('side-insert', $side);
        }
        foreach (['tl', 'tr', 'bl', 'br'] as $corner) $parts .= $piece('corner', $corner);

        if ($variant === 'ornate') {
            $parts .= $piece('crest', 'top')
                .$piece('clasp', 'bottom');
        } elseif (in_array($variant, ['statistics', 'navigation'], true)) {
            foreach (['top', 'bottom'] as $side) $parts .= $piece('clasp', $side);
        }
    } elseif (in_array($variant, ['card', 'standard', 'compact', 'modal'], true)) {
        foreach (['top', 'bottom'] as $side) $parts .= $piece('card-edge', $side);
        foreach (['left', 'right'] as $side) $parts .= $piece('card-vertical', $side);
        foreach (['tl', 'tr', 'bl', 'br'] as $corner) $parts .= $piece('card-corner', $corner);
    } elseif ($variant === 'category') {
        $parts = $piece('category-end', 'left')
            .$piece('category-end', 'right')
            .$piece('gem');
    } elseif (in_array($variant, ['icon', 'gem', 'insert'], true)) {
        $parts = $piece($variant === 'icon' ? 'medallion' : $variant);
    } elseif ($variant !== 'separator') {
        return '';
    }
    $missing = $parts === '' && $variant !== 'separator';
    if ($missing && in_array($variant, ['icon', 'gem', 'insert'], true)) return '';
    return $frames[$key] = '<span class="atf-frame atf-frame--'.$variant.($missing ? ' atf-frame--plain' : '')
        .'" aria-hidden="true">'.$parts.'</span>';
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
                .af_atf_component_frame('page');
        },
        $page
    );
}

/** AdvancedMenu owns markup and actions; ATF supplies the shared rail frame. */
function af_adaptivethemeframework_decorate_navigation(string &$page): void
{
    if (!str_contains($page, 'data-af-am-navigation="1"')
        || str_contains($page, 'data-atf-frame-role="navigation"')
        || str_contains($page, 'class="atf-frame atf-frame--navigation"')) return;

    $rail = '<div class="af-am-rail">';
    $page = str_replace($rail, $rail.af_atf_component_frame('navigation'), $page);
}

function af_atf_shared_frame_icons(): string
{
    static $icons;
    if ($icons !== null) return $icons;
    $file = __DIR__.'/assets/frames/warp.svg';
    $markup = is_readable($file) ? (string)@file_get_contents($file) : '';
    preg_match_all('~<symbol id="atf-warp-icon-[a-z0-9-]+".*?</symbol>~s', $markup, $matches);
    return $icons = implode('', $matches[0]);
}

function af_adaptivethemeframework_frame_icon(string $icon, ?string $requested = null): string
{
    $profile = af_atf_resolve_visual_family($requested);
    if (!preg_match('/^[a-z0-9-]+$/D', $icon)) return '';
    if (!empty($profile['design']['css_only'])) {
        $symbol = 'atf-warp-icon-'.$icon;
        if (!str_contains(af_atf_shared_frame_icons(), 'id="'.$symbol.'"')) return '';
    } else {
        $symbol = af_atf_frame_symbol('icon-'.$icon, $profile['id']);
        if ($symbol === '') return '';
    }
    return '<svg class="atf-frame-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        .'<use href="#'.$symbol.'"/></svg>';
}
