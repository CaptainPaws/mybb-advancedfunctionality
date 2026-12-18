<?php
/** Whole-composition preview built from the shared ATF renderer and surface classes.
 *  Used by the ACP visual-family preview; no parallel composition renderer. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_preview_composition_markup(string $family, string $viewport, string $layout): string
{
    $e = 'af_atf_header_escape';
    $frame = static fn(string $role): string => af_atf_component_frame($role, $family);
    $t = static fn(string $key): string => af_atf_header_escape(af_atf_header_lang($key));
    $header = af_atf_header_settings();
    $previewMode = in_array($viewport, ['tablet', 'mobile'], true) ? $viewport : null;
    $html = '<div class="af-am-rail">'.$frame('navigation').'<span>'.$t('vf_sample_navigation').'</span></div>'
        .af_atf_render_header_panel($header, 'member', true, $family, $previewMode);
    $html .= '<section class="atf-forum-category"><div class="atf-forum-category__header">'.$frame('category')
        .'<h2 class="atf-forum-category__title">'.$t('vf_sample_category').'</h2></div>'
        .'<div class="atf-forum-category__forums atf-grid">';
    foreach (['chat'=>'vf_sample_forum', 'file'=>'vf_sample_archive'] as $icon => $label) {
        $html .= '<article class="atf-forum-card">'.$frame('forum')
            .'<div class="atf-forum-card__status">'.$frame('forum-status').af_adaptivethemeframework_frame_icon($icon, $family).'</div>'
            .'<div class="atf-forum-card__identity"><h3 class="atf-forum-card__title">'.$t($label).'</h3>'
            .'<p class="atf-forum-card__description">'.$t('vf_sample_topic').'</p></div></article>';
    }
    $html .= '</div></section><section class="atf-index__statistics">'.$frame('statistics')
        .'<h2 class="atf-index__statistics-title">'.$t('vf_sample_statistics').'</h2>'
        .'<dl class="atf-stat-grid"><div>'.$frame('metric').'<dt>'.$t('vf_sample_topics').'</dt><dd>1 284</dd></div>'
        .'<div>'.$frame('metric').'<dt>'.$t('vf_sample_members').'</dt><dd>964</dd></div></dl>'.$frame('separator').'</section>';
    $html .= '<section class="atf-section"><div class="atf-grid"><aside class="atf-card">'.$frame('drawer')
        .'<h3>'.$t('vf_sample_profile').'</h3><img class="atf-avatar" src="'.$e(af_adaptivethemeframework_default_avatar_url()).'" alt=""></aside>'
        .'<div class="atf-modal-dialog atf-modal-framed" role="group" aria-label="'.$t('vf_sample_dialog').'">'
        .$frame('modal').'<header class="atf-modal-header"><h3 class="atf-modal-title">'.$t('vf_sample_dialog').'</h3></header>'
        .'<div class="atf-modal-body"><button type="button" class="atf-button">'.$t('vf_sample_confirm').'</button> '
        .'<button type="button" class="atf-button atf-button--secondary">'.$t('vf_sample_cancel').'</button></div></div></div></section>';
    return '<div class="atf-index atf-forum-layout--'.$e($layout).'">'.$html.'</div>';
}

function af_atf_preview_composition_document(string $markup, array $preset, string $family, string $viewport, string $scheme): string
{
    $e = 'af_atf_header_escape';
    $root = '/inc/plugins/advancedfunctionality/addons/';
    $requiredAssets = [
        'adaptivethemeframework/assets/adaptivethemeframework.css',
        'adaptivethemeframework/assets/ornaments.css',
        'adaptivethemeframework/assets/background-layer.css',
        'adaptivethemeframework/assets/surfaces/index.css',
        'adaptivethemeframework/assets/surfaces/navigation.css',
        'adaptivethemeframework/assets/surfaces/compose.css',
        'adaptivethemeframework/assets/surfaces/modals.css',
    ];
    $assets = [...$requiredAssets, 'advancedfontawesome/assets/font-awesome-6/css/all.min.css'];
    if (!empty($GLOBALS['mybb']->settings['af_advancedmenu_enabled']) && af_is_addon_enabled('advancedmenu')) {
        $assets[] = 'advancedmenu/assets/advancedmenu.css';
    }
    $styles = '';
    foreach ($assets as $path) {
        if (is_file(rtrim(MYBB_ROOT, '/').$root.$path)) {
            $styles .= '<link rel="stylesheet" href="'.$e(af_asset_build_url($root.$path)).'">';
        } elseif (in_array($path, $requiredAssets, true)) {
            throw new RuntimeException('Missing ATF preview stylesheet: '.$path);
        }
    }
    $widths = ['desktop'=>'1440px', 'tablet'=>'834px', 'mobile'=>'390px', 'full'=>'100%'];
    $width = $widths[$viewport] ?? $widths['desktop'];
    $page = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .'<title>'.$e(af_atf_header_lang('visual_family_preview_tab')).'</title>'.$styles
        .'<style>html{'.af_atf_style_tokens($preset).'}body.atf-active{margin:0;box-sizing:border-box;'
        .'background:var(--atf-color-page);color:var(--atf-color-text);color-scheme:dark}'
        .'body.atf-active[data-afn-scheme="light"]{color-scheme:light;--atf-color-page:#f6f6f4;'
        .'--atf-color-page-subtle:#eae9e5;--atf-color-surface:#fff;--atf-color-text:#23262c;'
        .'--atf-color-text-muted:#535961;--atf-color-border:#a4a7ad;--atf-panel-paint:var(--atf-color-page-subtle);'
        .'--atf-color-link:color-mix(in srgb,var(--atf-theme-accent) 72%,#202124)}'
        .'.atf-section>h2{margin:0 0 .8rem;font:700 1rem/1.3 var(--atf-font-heading)}'
        .'.atf-index__statistics-title{margin:0 0 .8rem;font:700 1rem/1.3 var(--atf-font-heading)}'
        .'.atf-stat-grid>div{position:relative;background:var(--atf-color-page-subtle)}'
        .'.atf-stat-grid dt{color:var(--atf-color-text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.05em}'
        .'.atf-stat-grid dd{margin:.15rem 0 0;font:700 1.15rem/1.2 var(--atf-font-heading)}'
        .'.atf-modal-dialog{position:relative;margin:0}'
        .'</style></head><body class="atf-active atf-index-page af-rwd-enabled" data-afn-scheme="'.$e($scheme).'">'
        .af_adaptivethemeframework_frame_library($family)
        .'<main class="pun atf-page-shell atf-index atf-pun-frame" style="max-width:'.$width.'">'
        .af_atf_component_frame('page', $family).$markup.'</main></body></html>';
    af_adaptivethemeframework_inject_page_settings($page, 'index.php', $family);
    return $page;
}
