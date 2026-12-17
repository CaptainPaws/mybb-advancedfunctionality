<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_preview_context(): array
{
    global $mybb;
    $choices = [
        'afn_source'=>['draft', 'published'],
        'afn_preview_family'=>['gothic'],
        'afn_scheme'=>['dark', 'light'],
        'afn_audience'=>['member', 'guest'],
        'afn_viewport'=>['desktop', 'tablet', 'mobile', 'full'],
    ];
    $choices['afn_preview_family'] = array_keys(array_filter(af_atf_visual_family_registry(),
        static fn(array $family): bool => $family['ready']));
    $context = [];
    foreach ($choices as $key => $values) {
        $value = $mybb->get_input($key);
        $context[$key] = in_array($value, $values, true) ? $value : $values[0];
    }
    if (empty($mybb->user['uid'])) $context['afn_audience'] = 'guest';
    return $context;
}

function af_fastnews_preview_document(string $markup, array $preset, array $context): string
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $root = '/inc/plugins/advancedfunctionality/addons/';
    $assets = [
        'adaptivethemeframework/assets/adaptivethemeframework.css',
        'adaptivethemeframework/assets/ornaments.css',
        'adaptivethemeframework/assets/background-layer.css',
        'adaptivethemeframework/assets/surfaces/index.css',
        'advancedfontawesome/assets/font-awesome-6/css/all.min.css',
    ];
    $rail = !empty($mybb->settings['af_advancedmenu_enabled']) && af_is_addon_enabled('advancedmenu');
    if ($rail) $assets[] = 'advancedmenu/assets/advancedmenu.css';
    $styles = '';
    foreach ($assets as $path) {
        if (is_file(rtrim(MYBB_ROOT, '/').$root.$path)) {
            $styles .= '<link rel="stylesheet" href="'.$e(af_asset_build_url($root.$path)).'">';
        }
    }
    $language = af_fastnews_builder_text('ru', 'en');
    $classes = 'atf-active atf-index-page af-rwd-enabled'.($rail ? ' af-advancedmenu-layout' : '');
    $page = '<!doctype html><html lang="'.$language.'"><head><meta charset="utf-8"><title>'
        .af_fastnews_builder_text('Предпросмотр шапки', 'Header preview').'</title>'.$styles
        .'<style>html{'.af_atf_style_tokens($preset).'}body.atf-active{margin:0;box-sizing:border-box;'
        .'background:var(--atf-color-page);color:var(--atf-color-text);color-scheme:dark}'
        .'body.atf-active[data-afn-scheme="light"]{color-scheme:light;--atf-color-page:#f6f6f4;'
        .'--atf-color-page-subtle:#eae9e5;--atf-color-surface:#fff;--atf-color-text:#23262c;'
        .'--atf-color-text-muted:#535961;--atf-color-border:#a4a7ad;--atf-panel-paint:var(--atf-color-page-subtle);'
        .'--atf-color-link:color-mix(in srgb,var(--atf-theme-accent) 72%,#202124)}'
        .'.af-am-rail{pointer-events:none}</style></head><body class="'.$classes.'" data-afn-scheme="'.$e($context['afn_scheme']).'">'
        .af_adaptivethemeframework_frame_library().($rail ? '<div class="af-am-rail" aria-hidden="true"></div>' : '')
        .'<main class="atf-page-shell atf-index">'.$markup.'</main></body></html>';
    af_adaptivethemeframework_inject_page_settings($page);
    return $page;
}

function af_fastnews_preview_render(array $header, array $context, array $routing, string $accent): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_builder_text';
    $policy = af_atf_style_policy();
    $preset = $policy['presets'][$accent] ?? $policy['presets'][$policy['defaults']['accent']];
    $family = $context['afn_preview_family'];
    $families = [];
    foreach (af_atf_visual_family_registry() as $id => $profile) {
        if ($profile['ready']) $families[$id] = $t($profile['label'], ucfirst($id));
    }
    echo '<section id="fastnews-panel-preview" tabindex="-1" class="af-acp-panel"><h3>'.$t('Предпросмотр композиции', 'Composition preview').'</h3>'
        .'<form class="af-acp-actions" method="get" action="index.php#fastnews-panel-preview">';
    foreach ($routing as $name => $value) {
        echo '<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';
    }
    echo af_fastnews_builder_select('afn_source', $t('Снимок', 'Snapshot'),
            ['draft'=>$t('Черновик', 'Draft'), 'published'=>$t('Публикация', 'Published')], $context['afn_source'])
        .af_fastnews_builder_select('afn_preview_family', $t('Визуальное семейство', 'Visual family'), $families, $family)
        .af_fastnews_builder_select('accent', $t('Акцент', 'Accent'),
            array_map(static fn(array $item): string => $item['label'], $policy['presets']), $accent ?: $policy['defaults']['accent'])
        .af_fastnews_builder_select('afn_scheme', $t('Цветовая схема', 'Color scheme'),
            ['dark'=>$t('Тёмная', 'Dark'), 'light'=>$t('Светлая', 'Light')], $context['afn_scheme'])
        .af_fastnews_builder_select('afn_audience', $t('Аудитория', 'Audience'),
            ['member'=>$t('Текущий участник', 'Current member'), 'guest'=>$t('Гость', 'Guest')], $context['afn_audience'])
        .af_fastnews_builder_select('afn_viewport', $t('Размер окна', 'Viewport'), [
            'desktop'=>'Desktop · 1440 px', 'tablet'=>'Tablet · 834 px', 'mobile'=>'Mobile · 390 px', 'full'=>$t('Полный размер', 'Full size'),
        ], $context['afn_viewport'])
        .'<button type="submit">'.$t('Обновить предпросмотр', 'Update preview').'</button></form>';
    try {
        $markup = af_atf_render_header_panel($header, $context['afn_audience'], true, $family);
        $document = af_fastnews_preview_document($markup ?: '<p>'.$t('Нет доступных блоков.', 'No visible blocks.').'</p>', $preset, $context);
        echo '<dialog open class="af-fastnews-preview-window" data-afn-viewport="'.$e($context['afn_viewport']).'">'
            .'<button type="button" data-afn-preview-close hidden>'.$t('Закрыть полноразмерный предпросмотр', 'Close full-size preview').'</button>'
            .'<iframe sandbox="allow-scripts" title="'.$t('Предпросмотр шапки', 'Header preview').'" srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true).'"></iframe></dialog>';
    } catch (Throwable) {
        echo '<p class="error" role="alert">'.$t('Не удалось сформировать предпросмотр. Проверьте параметры блоков.',
            'Could not render the preview. Check the block settings.').'</p>';
    }
    echo '</section>';
}
