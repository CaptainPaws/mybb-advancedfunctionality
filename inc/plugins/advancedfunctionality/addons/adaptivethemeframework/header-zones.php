<?php
if (!defined('IN_MYBB')) die('No direct access');
require_once __DIR__.'/header-grid.php';

/** Render each permitted module once. The browser can move those same nodes between zones. */
function af_atf_render_header_zones(array $header, array $panel, array $modules): string
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $customLogo = isset($header['logo']);
    $logo = !$customLogo && $header['show_logo'] ? af_atf_header_logo(false) : '';
    $branding = $customLogo ? '' : af_atf_header_branding($header, $logo, false);
    $logoMarkup = ['before'=>'', 'inside'=>'', 'attributes'=>''];
    if ($customLogo) {
        require_once __DIR__.'/header-logo.php';
        $logoMarkup = af_atf_header_logo_composition($header);
        if (empty($panel['composition'])) {
            foreach ($panel['blocks'] as $id => $block) {
                if ($block['type'] === 'banner') $panel['composition']['base'][$id] = ['zone'=>'hero'];
            }
        }
    }
    $hasLogoInside = $logoMarkup['inside'] !== '';
    $policy = af_atf_style_policy();
    $preferences = af_adaptivethemeframework_presentation_preferences()['forum_style'];
    $accent = $preferences['accent'] ?: $policy['defaults']['accent'];
    $families = array_intersect_key($panel['composition']['families'] ?? [],
        $policy['accents'] + [$accent => true, $policy['defaults']['accent'] => true]);

    $layouts = [];
    $renderable = [];
    $ornaments = [];
    $titles = [];
    $hasHero = $hasLogoInside;
    $hasAnchors = false;
    foreach (array_merge([null], array_keys($families)) as $family) {
        foreach (AF_FASTNEWS_COMPOSITION_BREAKPOINTS as $mode) {
            $zones = af_fastnews_resolve_composition($panel, $family, $mode);
            foreach ($zones as $zone => &$entries) {
                foreach ($entries as $id => $display) {
                    $module = $modules[$id] ?? null;
                    if (!$display['visible'] || $module === null
                        || (!empty($display['hide_title']) && !empty($module['welcome_title_only'])) || ($module['type'] === 'banner'
                        && $branding === '' && ($zone !== 'hero' || !$header['show_banner']))) {
                        unset($entries[$id]);
                        continue;
                    }
                    $renderable[$id] = true;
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
            $hasHero = $hasHero || !empty($zones['hero']);
            $layouts[$family ?? ''][$mode] = $zones;
        }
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
            if ($titles[$id]) $heading .= af_adaptivethemeframework_frame('separator');
        }
        $content = $banner && $branding !== '' ? '<div class="atf-index__branding">'.$branding.'</div>'
            : ($titleOnly ? '' : $module['html']);
        $frame = isset($ornaments[$id]) ? af_adaptivethemeframework_frame('card') : '';
        $blocks[$id] = $heading.$content.$frame;
    }

    $logoPreset = $header['logo']['preset'] ?? '';
    $gridLogo = $hasLogoInside && $hasAnchors && in_array($logoPreset, ['left', 'center', 'right'], true);
    if ($gridLogo) {
        $blocks['brand'] = $logoMarkup['inside'];
        $hasLogoInside = false;
    }
    foreach ($layouts as &$modes) {
        foreach ($modes as $mode => &$layout) {
            if ($gridLogo) {
                $anchor = $mode !== 'mobile' ? 'middle-'.$logoPreset : 'flow';
                $layout['hero'] = ['brand'=>['anchor'=>$anchor, 'width'=>$anchor === 'flow' ? 12 : 4]] + $layout['hero'];
            }
            $layout['hero'] = af_atf_header_grid_bands($layout['hero']);
            foreach ($layout['hero'] as &$band) {
                $band = array_map('af_atf_header_grid_attributes', $band);
            }
            unset($band);
            foreach (['panel', 'below'] as $zone) {
                $layout[$zone] = array_map('af_atf_header_grid_attributes', $layout[$zone]);
            }
        }
        unset($layout);
    }
    unset($modes);

    $initial = ($layouts[$accent] ?? $layouts[''])['desktop'];
    $heroVisible = $hasLogoInside || !empty($initial['hero']);
    $grids = [];
    foreach ($initial as $zone => $entries) {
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
    $art = $hasHero && $header['show_banner'] ? af_atf_header_art($header) : '';
    $watermark = $logo === '' ? '' : '<img class="atf-header-zones__watermark" src="'
        .$e(af_atf_header_absolute_url($logo)).'" alt="" aria-hidden="true">';
    $style = af_atf_header_art_style($header);
    $script = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/header-zones.js');
    return '<div class="atf-header-zones" data-afn-mode="desktop" data-atf-header-composition="'
        .$e(json_encode($layouts, JSON_THROW_ON_ERROR)).'" data-accent="'.$e($accent).'" data-mobile="'.$breakpoints['af_atf_breakpoint_mobile']
        .'" data-tablet="'.$breakpoints['af_atf_breakpoint_tablet'].'"'.$logoMarkup['attributes'].'>'.$logoMarkup['before']
        .'<section class="atf-hero-panel atf-header-zones__frame" aria-label="Информационная шапка"'
        .(!$heroVisible && !$initial['panel'] ? ' hidden' : '').'>'
        .$watermark.'<div class="atf-header-zones__hero"'.(!$heroVisible ? ' hidden' : '')
        .($style === '' ? '' : ' style="'.$e($style).'"').'>'.$art
        .($hasLogoInside ? '<div class="atf-header-logo" data-afn-hero-brand>'.$logoMarkup['inside'].'</div>' : '')
        .$grids['hero'].'</div>'
        .$grids['panel'].af_adaptivethemeframework_frame('ornate').'</section>'
        .$grids['below'].'<div data-afn-parked hidden>'.$parked.'</div></div>'
        .'<script src="'.$e($script).'" defer></script>';
}

function af_atf_header_grid_items(array $entries, array &$blocks): string
{
    $html = '';
    foreach ($entries as $id => $display) {
        if ($display['break']) $html .= '<div class="atf-hero-panel__break" aria-hidden="true"></div>';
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
