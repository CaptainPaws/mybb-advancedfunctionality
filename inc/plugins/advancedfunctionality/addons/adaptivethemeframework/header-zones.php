<?php
if (!defined('IN_MYBB')) die('No direct access');
af_forum_header_require('adaptivethemeframework/header-grid.php');

/** Render each permitted module once. The browser can move those same nodes between zones. */
function af_atf_render_header_zones(array $header, array $panel, array $modules, array $family,
    bool $preview = false, ?string $previewFamily = null, ?string $previewMode = null): string
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $customLogo = isset($header['logo']);
    $logo = !$customLogo && $header['show_logo'] ? af_atf_header_logo($preview) : '';
    $branding = $customLogo ? '' : af_atf_header_branding($header, $logo, false);
    $logoMarkup = ['before'=>'', 'inside'=>'', 'attributes'=>''];
    if ($customLogo) {
        af_forum_header_require('adaptivethemeframework/header-logo.php');
        $logoMarkup = af_atf_header_logo_composition($header);
    }
    $hasLogoInside = $logoMarkup['inside'] !== '';

    $layouts = [];
    $backgrounds = [];
    $renderable = [];
    $ornaments = [];
    $titles = [];
    $hasHero = $hasLogoInside;
    $hasAnchors = false;
    $ownsNews = false;
    foreach (AF_FASTNEWS_COMPOSITION_BREAKPOINTS as $mode) {
        $zones = af_fastnews_resolve_composition($panel, $preview ? $previewFamily : $family['id'], $mode, $preview);
        $projection = !$preview ? ($header['_atfAppearance']['layout'][$mode] ?? []) : [];
        if ($projection) {
            // Reuse AFN's normalized content and visibility, applying only the saved visual projection.
            $byId = [];
            foreach ($zones as $entries) foreach ($entries as $id=>$display) $byId[$id] = $display;
            foreach (['hero','panel','below'] as $zone) {
                foreach ($projection[$zone] ?? [] as $id=>$style) {
                    if (!isset($byId[$id]) || !is_array($style)) continue;
                    $patch = af_fastnews_normalize_display_patch(array_intersect_key($style, array_flip([
                        'position','width','anchor','max_width','text_align','padding','style','layer','order','hide_title',
                    ])), false);
                    if ($patch === null) continue;
                    foreach (array_keys($zones) as $prior) unset($zones[$prior][$id]);
                    $zones[$zone][$id] = array_replace($byId[$id], $patch, ['zone'=>$zone]);
                }
            }
            foreach ($zones as &$entries) uasort($entries, static fn($a,$b) => $a['order'] <=> $b['order']);
            unset($entries);
        }
        foreach ($zones as $zone => &$entries) {
            foreach ($entries as $id => $display) {
                $module = $modules[$id] ?? null;
                if (!$display['visible'] || $module === null
                    || (!empty($display['hide_title']) && !empty($module['welcome_title_only'])) || ($module['type'] === 'banner'
                    && $branding === '' && ($zone !== 'hero' || !$header['show_banner']))) {
                    unset($entries[$id]);
                    continue;
                }
                // An image-only banner enables the surface without occupying a grid cell.
                if ($module['type'] === 'banner' && $branding === '' && trim($module['html']) === '') {
                    $backgrounds[$mode] = true;
                    unset($entries[$id]);
                    continue;
                }
                $renderable[$id] = true;
                if ($module['type'] === 'news') $ownsNews = true;
                if ($display['style'] === 'framed') $ornaments[$id] = true;
                if (empty($display['hide_title'])) {
                    $titles[$id] ??= false;
                    if (in_array($display['style'], ['separator', 'default', 'plain', 'surface'], true)) {
                        $titles[$id] = true;
                    }
                }
                if ($zone === 'hero' && ($display['anchor'] ?? 'flow') !== 'flow') $hasAnchors = true;
            }
        }
        unset($entries);
        $hasHero = $hasHero || !empty($zones['hero']) || isset($backgrounds[$mode]);
        $layouts[$mode] = $zones;
    }
    if (!$renderable && !$hasLogoInside && $logoMarkup['before'] === '') return '';

    $blocks = [];
    foreach (array_intersect_key($modules, $renderable) as $id => $module) {
        $banner = $module['type'] === 'banner';
        $titleOnly = $module['welcome_title_only'];
        $label = $titleOnly ? $header['welcome_title'] : $module['title'];
        $heading = '';
        if (!$banner && $label !== '' && isset($titles[$id])) {
            $heading = '<h2 class="atf-hero-panel__heading">'.$e($label).'</h2>';
            if ($titles[$id]) {
                $separator = af_atf_component_frame('header-separator', $family['id']);
                if ($separator !== '') $heading .= '<span class="atf-hero-panel__separator">'.$separator.'</span>';
            }
        }
        $content = $banner && $branding !== '' ? '<div class="atf-index__branding">'.$branding.'</div>'
            : ($titleOnly ? '' : $module['html']);
        $frame = isset($ornaments[$id]) ? af_atf_component_frame('header-block', $family['id']) : '';
        if ($frame !== '') $frame = '<span class="atf-hero-panel__ornament">'.$frame.'</span>';
        $blocks[$id] = $heading.$content.$frame;
    }

    $logoPreset = $header['logo']['preset'] ?? '';
    $mobileLogo = $header['logo']['mobile_position'] ?? 'inherit';
    $gridLogo = $hasLogoInside && ($hasAnchors || $mobileLogo !== 'inherit') && in_array($logoPreset, ['left', 'center', 'right'], true);
    if ($gridLogo) {
        $blocks['brand'] = $logoMarkup['inside'];
        $hasLogoInside = false;
    }
    foreach ($layouts as $mode => &$layout) {
        $brandBand = null;
        if ($gridLogo && $mode === 'mobile' && $mobileLogo !== 'inherit') {
            [$edge] = explode('-', $mobileLogo, 2);
            $brandBand = $edge;
        } elseif ($gridLogo) {
            $anchor = $mode !== 'mobile' && $hasAnchors ? 'middle-'.$logoPreset : 'flow';
            $layout['hero'] = ['brand'=>['anchor'=>$anchor, 'width'=>$anchor === 'flow' ? 12 : ($mode === 'tablet' ? 6 : 4)]] + $layout['hero'];
        }
        $layout['hero'] = af_atf_header_grid_bands($layout['hero']);
        if ($brandBand !== null) {
            $brand = ['brand-'.$brandBand=>['brand'=>['width'=>12]]];
            $layout['hero'] = $brandBand === 'top' ? $brand + $layout['hero'] : $layout['hero'] + $brand;
        }
        foreach ($layout['hero'] as &$band) {
            $band = array_map('af_atf_header_grid_attributes', $band);
        }
        unset($band);
        foreach (['panel', 'below'] as $zone) {
            $layout[$zone] = array_map('af_atf_header_grid_attributes', af_atf_header_grid_flow($layout[$zone]));
        }
        $layout['background'] = isset($backgrounds[$mode]);
    }
    unset($layout);

    $initialMode = isset($layouts[$previewMode ?? '']) ? $previewMode : 'desktop';
    $initial = $layouts[$initialMode];
    $artOnly = $initial['background'] && !$hasLogoInside && !$initial['hero'];
    $heroVisible = $hasLogoInside || $initial['background'] || !empty($initial['hero']);
    $grids = [];
    foreach (['hero', 'panel', 'below'] as $zone) {
        $entries = $initial[$zone];
        if ($zone === 'hero') {
            $html = '';
            foreach ($entries as $band => $items) {
                $html .= '<div class="atf-hero-panel__grid" data-afn-band="'.$band.'">'
                    .af_atf_header_grid_items($items, $blocks).'</div>';
            }
        } else {
            $html = af_atf_header_grid_items($entries, $blocks);
        }
        $class = $zone === 'hero' ? 'atf-header-zones__bands' : 'atf-hero-panel__grid';
        $grids[$zone] = '<div class="'.$class.'" data-afn-zone="'.$zone.'"'
            .($html === '' ? ' hidden' : '').'>'.$html.'</div>';
    }
    $parked = '';
    foreach ($blocks as $id => $content) $parked .= af_atf_header_zone_block($id, $content);

    $breakpoints = af_adaptivethemeframework_validate_page_settings((array)$mybb->settings);
    $art = $hasHero && $header['show_banner'] ? af_atf_header_art($header, $preview) : '';
    $watermark = $logo === '' ? '' : '<img class="atf-header-zones__watermark" src="'
        .$e(af_atf_header_absolute_url($logo)).'" alt="" aria-hidden="true">';
    $style = af_atf_header_art_style($header);
    $script = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/header-zones.js').'&atf='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
    $styleVars = '';
    if (!empty($header['_atfAppearance']['design'])) {
        require_once __DIR__.'/src/Assets/HeaderAppearance.php';
        $design = \ATF\Assets\HeaderAppearance::design($header['_atfAppearance']['design']);
        if (isset($design['material'])) $styleVars .= '--atf-header-material:'.$design['material'].';';
        if (isset($design['typography'])) $styleVars .= '--atf-header-type:'.\ATF\Assets\HeaderAppearance::FONTS[$design['typography']].';';
    }
    $surface = '';
    if (defined('IN_ADMINCP') || (defined('ATF_VISUAL_API_ENABLED') && ATF_VISUAL_API_ENABLED === true)) {
        require_once __DIR__.'/src/Components/VisualContract.php';
        $surface = \ATF\Components\VisualContract::nativeAttributes(\ATF\Components\VisualContract::HEADER_PANEL, defined('IN_ADMINCP'));
    }
    return '<div class="atf-header-zones"'.$surface.($ownsNews ? ' data-afn-news-owner="1"' : '')
        .($styleVars === '' ? '' : ' style="'.$e($styleVars).'"')
        .' data-afn-mode="'.$e($initialMode).'"'
        .($previewMode === $initialMode ? ' data-afn-preview-mode="'.$e($initialMode).'"' : '')
        .' data-afn-revision="'.$e($header['_atfSourceRevision'] ?? '').'"'
        .' data-atf-header-composition="'
        .$e(json_encode($layouts, JSON_THROW_ON_ERROR)).'" data-atf-visual-family="'.$e($family['id']).'" data-mobile="'.$breakpoints['af_atf_breakpoint_mobile']
        .'" data-tablet="'.$breakpoints['af_atf_breakpoint_tablet'].'"'.$logoMarkup['attributes'].'>'.$logoMarkup['before']
        .'<section class="atf-hero-panel atf-header-zones__frame" aria-label="'.htmlspecialchars_uni(af_atf_header_lang('region')).'"'
        .(!$heroVisible && !$initial['panel'] ? ' hidden' : '').'>'
        .$watermark.'<div class="atf-header-zones__hero"'.($artOnly ? ' data-afn-art-only' : '').(!$heroVisible ? ' hidden' : '')
        .($style === '' ? '' : ' style="'.$e($style).'"').'>'.$art
        .($hasLogoInside ? '<div class="atf-header-logo" data-afn-hero-brand>'.$logoMarkup['inside'].'</div>' : '')
        .$grids['hero'].'</div>'
        .$grids['panel'].af_atf_component_frame('header', $family['id']).'</section>'
        .$grids['below'].'<div data-afn-parked hidden>'.$parked.'</div></div>'
        .'<script src="'.$e($script).'" defer></script>';
}

function af_atf_header_grid_items(array $entries, array &$blocks): string
{
    $html = '';
    foreach ($entries as $id => $display) {
        $html .= af_atf_header_zone_block($id, $blocks[$id], $display);
        unset($blocks[$id]);
    }
    return $html;
}

function af_atf_header_zone_block(string $id, string $content, array $display = []): string
{
    $class = 'atf-hero-panel__block'.($id === 'brand' ? ' atf-header-logo atf-header-logo--grid' : '');
    return '<section id="atf-header-'.af_atf_header_escape($id).'" class="'.$class.'"'
        .' data-afn-style="'.($display['style'] ?? 'default').'" style="'.($display['css'] ?? '').'"'
        .(!empty($display['auto']) ? ' data-afn-auto' : '').(!empty($display['hide_title']) ? ' data-afn-hide-title' : '')
        .'>'.$content.'</section>';
}
