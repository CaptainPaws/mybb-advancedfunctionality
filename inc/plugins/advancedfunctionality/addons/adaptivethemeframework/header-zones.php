<?php
if (!defined('IN_MYBB')) die('No direct access');

/** Render each permitted module once. The browser can move those same nodes between zones. */
function af_atf_render_header_zones(array $header, array $panel, array $modules): string
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $logo = $header['show_logo'] ? af_atf_header_logo(false) : '';
    $branding = af_atf_header_branding($header, $logo, false);
    $policy = af_atf_style_policy();
    $preferences = af_adaptivethemeframework_presentation_preferences()['forum_style'];
    $accent = $preferences['accent'] ?: $policy['defaults']['accent'];
    $families = array_intersect_key($panel['composition']['families'] ?? [],
        $policy['accents'] + [$accent => true, $policy['defaults']['accent'] => true]);

    $layouts = [];
    $renderable = [];
    $hasHero = false;
    foreach (array_merge([null], array_keys($families)) as $family) {
        foreach (AF_FASTNEWS_COMPOSITION_BREAKPOINTS as $mode) {
            $zones = af_fastnews_resolve_composition($panel, $family, $mode);
            foreach ($zones as $zone => &$entries) {
                foreach ($entries as $id => $display) {
                    $module = $modules[$id] ?? null;
                    if (!$display['visible'] || $module === null || ($module['type'] === 'banner'
                        && $branding === '' && ($zone !== 'hero' || !$header['show_banner']))) {
                        unset($entries[$id]);
                        continue;
                    }
                    $renderable[$id] = true;
                }
            }
            unset($entries);
            $hasHero = $hasHero || !empty($zones['hero']);
            $layouts[$family ?? ''][$mode] = $zones;
        }
    }
    if (!$renderable) return '';

    $blocks = [];
    foreach (array_intersect_key($modules, $renderable) as $id => $module) {
        $banner = $module['type'] === 'banner';
        $title = !$banner && $module['title'] !== '' ? '<h2>'.$e($module['title']).'</h2>'
            .af_adaptivethemeframework_frame('separator') : '';
        $content = $banner && $branding !== '' ? '<div class="atf-index__branding">'.$branding.'</div>' : $module['html'];
        $blocks[$id] = $title.$content;
    }

    $initial = ($layouts[$accent] ?? $layouts[''])['desktop'];
    $grids = [];
    foreach ($initial as $zone => $entries) {
        $html = '';
        foreach ($entries as $id => $display) {
            if ($display['position'] === 'row') $html .= '<div class="atf-hero-panel__break" aria-hidden="true"></div>';
            $html .= af_atf_header_zone_block($id, $blocks[$id], $display);
            unset($blocks[$id]);
        }
        $grids[$zone] = '<div class="atf-hero-panel__grid" data-afn-zone="'.$zone.'"'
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
    return '<div class="atf-header-zones" data-atf-header-composition="'
        .$e(json_encode($layouts, JSON_THROW_ON_ERROR)).'" data-accent="'.$e($accent).'" data-mobile="'.$breakpoints['af_atf_breakpoint_mobile']
        .'" data-tablet="'.$breakpoints['af_atf_breakpoint_tablet'].'">'
        .'<section class="atf-hero-panel atf-header-zones__frame" aria-label="Информационная шапка"'
        .(!$initial['hero'] && !$initial['panel'] ? ' hidden' : '').'>'
        .$watermark.'<div class="atf-header-zones__hero"'.(!$initial['hero'] ? ' hidden' : '')
        .($style === '' ? '' : ' style="'.$e($style).'"').'>'.$art.$grids['hero'].'</div>'
        .$grids['panel'].af_adaptivethemeframework_frame('ornate').'</section>'
        .$grids['below'].'<div data-afn-parked hidden>'.$parked.'</div></div>'
        .'<script src="'.$e($script).'" defer></script>';
}

function af_atf_header_zone_block(string $id, string $content, array $display = []): string
{
    return '<section id="atf-header-'.af_atf_header_escape($id).'" class="atf-hero-panel__block"'
        .' data-afn-style="'.($display['style'] ?? 'default').'" style="--atf-hero-span:'.($display['width'] ?? 12)
        .';--afn-layer:'.($display['layer'] ?? 0).'">'.$content.'</section>';
}
