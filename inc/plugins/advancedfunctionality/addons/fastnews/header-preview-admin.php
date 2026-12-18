<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_preview_context(): array
{
    global $mybb;
    $choices = [
        'afn_source'=>['draft', 'published'],
        'afn_preview_family'=>['scope'],
        'afn_scheme'=>['dark', 'light'],
        'afn_audience'=>['member', 'guest'],
        'afn_viewport'=>['scope', 'desktop', 'tablet', 'mobile', 'full'],
    ];
    // Preview admissibility is independent of the public ready flag; families
    // without implemented resources render an explicit notice instead.
    $choices['afn_preview_family'] = array_merge(['scope'], array_keys(af_atf_visual_family_registry()));
    $context = [];
    foreach ($choices as $key => $values) {
        $value = $mybb->get_input($key);
        $context[$key] = in_array($value, $values, true) ? $value : $values[0];
    }
    if (empty($mybb->user['uid'])) $context['afn_audience'] = 'guest';
    return $context;
}

function af_fastnews_preview_document(string $markup, array $preset, array $context, ?string $family = null): string
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $root = '/inc/plugins/advancedfunctionality/addons/';
    $requiredAssets = [
        'adaptivethemeframework/assets/adaptivethemeframework.css',
        'adaptivethemeframework/assets/ornaments.css',
        'adaptivethemeframework/assets/background-layer.css',
        'adaptivethemeframework/assets/surfaces/index.css',
        'adaptivethemeframework/assets/surfaces/header.css',
    ];
    $assets = [...$requiredAssets, 'advancedfontawesome/assets/font-awesome-6/css/all.min.css'];
    $rail = !empty($mybb->settings['af_advancedmenu_enabled']) && af_is_addon_enabled('advancedmenu');
    if ($rail) $assets[] = 'advancedmenu/assets/advancedmenu.css';
    $styles = '';
    foreach ($assets as $path) {
        if (is_file(rtrim(MYBB_ROOT, '/').$root.$path)) {
            $styles .= '<link rel="stylesheet" href="'.$e(af_asset_build_url($root.$path)).'">';
        } elseif (in_array($path, $requiredAssets, true)) {
            throw new RuntimeException('Missing ATF preview stylesheet: '.$path);
        }
    }
    $language = af_fastnews_lang('locale');
    $classes = 'atf-active atf-index-page af-rwd-enabled'.($rail ? ' af-advancedmenu-layout' : '');
    $page = '<!doctype html><html lang="'.$language.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        .af_fastnews_lang('header_preview').'</title>'.$styles
        .'<style>html{'.af_atf_style_tokens($preset).'}body.atf-active{margin:0;box-sizing:border-box;'
        .'background:var(--atf-color-page);color:var(--atf-color-text);color-scheme:dark}'
        .'body.atf-active[data-afn-scheme="light"]{color-scheme:light;--atf-color-page:#f6f6f4;'
        .'--atf-color-page-subtle:#eae9e5;--atf-color-surface:#fff;--atf-color-text:#23262c;'
        .'--atf-color-text-muted:#535961;--atf-color-border:#a4a7ad;--atf-panel-paint:var(--atf-color-page-subtle);'
        .'--atf-color-link:color-mix(in srgb,var(--atf-theme-accent) 72%,#202124)}'
        .'.af-am-rail{pointer-events:none}</style></head><body class="'.$classes.'" data-afn-scheme="'.$e($context['afn_scheme']).'">'
        .af_adaptivethemeframework_frame_library($family).($rail ? '<div class="af-am-rail" aria-hidden="true"></div>' : '')
        .'<main class="atf-page-shell atf-index">'.$markup.'</main></body></html>';
    af_adaptivethemeframework_inject_page_settings($page, 'index.php', $family);
    return $page;
}

function af_fastnews_preview_render(array $header, array $context, array $routing, string $accent, ?string $revision, bool $visual, ?Throwable $dependencyError = null): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $stage = 'preview_dependencies';
    $diagnostic = [
        'revision'=>$revision, 'block_id'=>$routing['af_fastnews_block_id'] ?? null,
        'collection'=>$routing['af_fastnews_collection'],
        'edit_family'=>$routing['afn_family'], 'edit_device'=>$routing['afn_device'],
        'accent'=>$accent,
    ] + $context;
    $zonesByBlock = [];
    echo '<section id="fastnews-panel-preview" tabindex="-1" class="af-acp-panel"><h3>'
        .$t('composition_preview').'</h3>';
    try {
        if ($dependencyError !== null) throw $dependencyError;
        if (!$visual || !function_exists('af_atf_render_header_panel')
            || !function_exists('af_adaptivethemeframework_inject_page_settings')) {
            throw new RuntimeException('ATF preview dependencies are unavailable.');
        }
        $stage = 'preview_snapshot';
        if ($context['afn_source'] === 'published') {
            $header = af_atf_header_settings($revision);
            $diagnostic['revision'] = $revision;
        }
        $stage = 'preview_context';
        $policy = af_atf_style_policy(af_fastnews_lang('locale') === 'en');
        $preset = $policy['presets'][$accent] ?? $policy['presets'][$policy['defaults']['accent']];
        $requestedFamily = $context['afn_preview_family'];
        $family = $requestedFamily === 'scope' ? ($context['afn_source'] === 'draft' ? $routing['afn_family'] : null) : $requestedFamily;
        $families = ['scope'=>$t('follow_builder_or_publication')];
        foreach (af_atf_visual_family_registry() as $id => $profile) {
            $families[$id] = $profile['label'];
        }
        $scopeViewport = in_array($routing['afn_device'], ['tablet', 'mobile'], true) ? $routing['afn_device'] : 'desktop';
        $viewport = $context['afn_viewport'] === 'scope' ? $scopeViewport : $context['afn_viewport'];
        $previewMode = $context['afn_viewport'] === 'scope' && $context['afn_source'] === 'draft' ? $scopeViewport : null;
        $diagnostic['family'] = $family;
        $diagnostic['viewport'] = $viewport;
        if (isset($header['panel'])) {
            foreach (af_fastnews_resolve_composition($header['panel'], $family, $viewport, true) as $zone => $entries) {
                foreach ($entries as $id => $display) $zonesByBlock[$id] = $zone;
            }
        }
        echo '<form class="af-acp-actions" method="get" action="index.php#fastnews-panel-preview">';
        foreach ($routing as $name => $value) {
            echo '<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';
        }
        echo af_fastnews_builder_select('afn_source', $t('snapshot'),
                ['draft'=>$t('draft'), 'published'=>$t('published')], $context['afn_source'])
            .af_fastnews_builder_select('afn_preview_family', $t('visual_family'), $families, $requestedFamily)
            .af_fastnews_builder_select('accent', $t('accent'),
                array_map(static fn(array $item): string => $item['label'], $policy['presets']), $accent ?: $policy['defaults']['accent'])
            .af_fastnews_builder_select('afn_scheme', $t('color_scheme'),
                ['dark'=>$t('dark'), 'light'=>$t('light')], $context['afn_scheme'])
            .af_fastnews_builder_select('afn_audience', $t('audience'),
                ['member'=>$t('current_member'), 'guest'=>$t('guest')], $context['afn_audience'])
            .af_fastnews_builder_select('afn_viewport', $t('viewport'), [
                'scope'=>$t('follow_builder'), 'desktop'=>$t('desktop').' · 1440 px', 'tablet'=>$t('tablet').' · 834 px', 'mobile'=>$t('mobile').' · 390 px', 'full'=>$t('full_size'),
            ], $context['afn_viewport'])
            .'<button type="submit">'.$t('update_preview').'</button></form>';
        if ($family !== null && $family !== '' && !isset((af_atf_previewable_visual_families() + af_atf_ready_visual_families())[$family])) {
            echo '<p class="error" role="alert">'.$e($t('family_not_implemented', af_atf_visual_family_label($family))).'</p>';
            echo '</section>';
            return;
        }
        $stage = 'preview_render';
        $integrated = $family !== null && $family !== '' && !isset(af_atf_ready_visual_families()[$family]);
        $integrated = $integrated || af_atf_visual_family_live_preview() === ($family ?: af_atf_active_visual_family());
        af_atf_with_family_render_mode($integrated, static function () use (
            &$document, &$stage, $header, $context, $family, $previewMode, $preset, $t
        ): void {
            $markup = af_atf_render_header_panel($header, $context['afn_audience'], true, $family, $previewMode);
            $stage = 'preview_document';
            $document = af_fastnews_preview_document($markup ?: '<p>'.$t('no_visible_blocks').'</p>', $preset, $context, $family);
        });
        echo '<dialog open class="af-fastnews-preview-window" data-afn-viewport="'.$e($viewport).'" data-afn-scope-viewport="'.$e($scopeViewport).'"'.($previewMode === null ? '' : ' data-afn-follow-scope').'>'
            .'<button type="button" data-afn-preview-close hidden>'.$t('close_full_size_preview').'</button>'
            .'<iframe sandbox="allow-scripts" title="'.$t('header_preview').'" srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true).'"></iframe></dialog>';
    } catch (Throwable $error) {
        $blockId = $error instanceof AF_Fastnews_Header_Block_Error ? $error->blockId : $diagnostic['block_id'];
        $diagnostic['zone'] = $zonesByBlock[$blockId ?? ''] ?? null;
        $errorId = af_fastnews_header_diagnostic($stage, $error, $diagnostic);
        echo '<p class="error" role="alert">'.$t('could_not_render_the_preview_diagnostic_id').' <code>'.$e($errorId).'</code> '
            .AF_Admin_UI::link(af_fastnews_diagnostic_url($errorId), $t('diag_details')).'</p>';
    }
    echo '</section>';
}
