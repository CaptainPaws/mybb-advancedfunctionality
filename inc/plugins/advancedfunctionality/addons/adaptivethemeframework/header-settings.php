<?php
/** ATF owns the header surface and its fallback presentation. */
if (!defined('IN_MYBB')) die('No direct access');
require_once dirname(__DIR__, 2).'/forum-header.php';
af_forum_header_require('adaptivethemeframework/visual-families.php');

function af_atf_header_settings(?string &$revision = null): array
{
    $revision = null;
    if (!af_is_addon_enabled('fastnews')) return af_forum_header_defaults();

    $provider = dirname(__DIR__).'/fastnews/header-content.php';
    try {
        if (!function_exists('af_fastnews_header_content') && is_file($provider)) require_once $provider;
        if (function_exists('af_fastnews_header_content')) {
            $header = af_fastnews_header_content($revision);
            if (!defined('IN_ADMINCP') && is_string($revision)
                && defined('ATF_STUDIO_FLAGS') && (ATF_STUDIO_FLAGS['runtime_v2_enabled'] ?? false) === true) {
                $header['_atfSourceRevision'] = $revision;
                require_once __DIR__.'/src/Runtime/Panel.php';
                $projection = \ATF\Runtime\Panel::headerAppearance($revision);
                if ($projection !== null) {
                    $header = array_replace($header, array_intersect_key($projection['visual'] ?? [], array_flip([
                        'banner_position','banner_fit','banner_shade','banner_height','banner_fade','banner_focus','banner_effects',
                    ])));
                    $header['_atfAppearance'] = $projection;
                }
            }
            return $header;
        }
        throw new RuntimeException('FastNews publication provider is unavailable.');
    } catch (Throwable $error) {
        if (function_exists('af_fastnews_header_diagnostic')) {
            af_fastnews_header_diagnostic('read_publication', $error, ['revision'=>$revision, 'fallback'=>'default']);
        } else {
            error_log('[AF ATF header] FastNews publication provider unavailable: '.$error->getMessage());
        }
    }
    return af_forum_header_defaults();
}

/** Place the published composition after the owning shell has been resolved. */
function af_atf_place_public_header(string &$page): void
{
    // A leased template can still include the former slot inside PUN.
    $page = str_replace('<!--atf-public-header-->', '', $page);
    $marker = '<!--atf-before-page-shell-->';
    if (str_contains($page, '<!--afn-public-header-->') || !function_exists('af_fastnews_show_header_on_page')
        || !af_is_addon_enabled('fastnews')) {
        $page = str_replace($marker, '', $page);
        return;
    }

    $context = af_fastnews_header_page_context($page);
    $visibility = $context === null ? 'excluded' : (af_fastnews_show_header_on_page($page) ? 'enabled' : 'disabled');
    [$position, $slotLength, $slot] = af_atf_before_page_shell_slot($page, $marker);

    $trace = [
        'page_context'=>$context ?? 'excluded', 'visibility'=>$visibility, 'slot'=>$slot,
        'render'=>'skipped', 'publication'=>'unchecked',
    ];
    if ($visibility !== 'enabled' || $position === false) {
        $reason = match ($visibility) {
            'excluded'=>'route_or_response_excluded',
            'disabled'=>'visibility_disabled',
            default=>'slot_missing',
        };
        if ($slotLength) $page = str_replace($marker, '', $page);
        af_fastnews_trace_public_header($trace + ['placement_reason'=>$reason]);
        return;
    }

    $revision = null;
    try {
        $audience = empty($GLOBALS['mybb']->user['uid']) ? 'guest' : 'member';
        $header = af_atf_header_settings($revision);
        $trace['publication'] = $revision === null ? 'legacy_or_default' : 'revision';
        $markup = af_atf_render_header_panel($header, $audience);
        $result = $markup === '' ? '' : '<div class="afn-page-header">'.$markup.'</div>';
        $page = substr_replace($page, '<!--afn-public-header-->'.$result, $position, $slotLength);
        if ($result !== '') af_atf_attach_shared_header_styles($page);
        $page = af_atf_remove_owned_legacy_news($page, $markup);
        $trace['render'] = $result === '' ? 'empty' : 'inserted';
        $trace['placement_reason'] = $result === '' ? 'empty_composition' : 'placed';
    } catch (Throwable $error) {
        if ($slotLength) $page = str_replace($marker, '', $page);
        $trace['render'] = 'failed';
        $trace['placement_reason'] = 'renderer_failed';
        af_fastnews_header_diagnostic('render_public_header', $error, $trace + ['revision'=>$revision, 'fallback'=>'omitted']);
    }
    af_fastnews_trace_public_header($trace + ['revision'=>$revision]);
}

function af_atf_attach_shared_header_styles(string &$page): void
{
    if (str_contains($page, 'data-atf-header-styles')) return;
    $url = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/surfaces/header.css').'&atf='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
    $link = '<link rel="stylesheet" data-atf-header-styles href="'.af_atf_header_escape($url).'">';
    $page = (string)preg_replace_callback('~</head>~i', static fn(array $tag): string => $link.$tag[0], $page, 1);
}

function af_atf_remove_owned_legacy_news(string $page, string $header): string
{
    if (str_starts_with($header, '<section class="atf-hero-panel"')
        || str_starts_with($header, '<div class="atf-header-zones" data-afn-news-owner="1"')) {
        return (string)preg_replace('~<!--af_fastnews-->.*?<!--/af_fastnews-->~s', '', $page);
    }
    return $page;
}

/** Keep the optional header isolated from the rest of the index. */
function af_atf_index_header_markup(string $page, string $audience, ?string &$revision = null): array
{
    $revision = null;
    $hero = '<!--atf-index-hero-->';
    $art = '<!--atf-index-banner-art-->';
    $frame = '<!--atf-index-hero-frame-->';
    $markers = [];
    foreach ([$hero, $art, $frame] as $marker) {
        if (str_contains($page, $marker)) $markers[$marker] = '';
    }
    // Older WARP index templates put both markers inside one fixed HERO section.
    $legacySlot = null;
    if (!isset($markers[$hero]) && isset($markers[$art], $markers[$frame]) && preg_match(
        '~<section[^>]*class=(["\x27])atf-index__hero\1[^>]*>\s*<!--atf-index-banner-art-->\s*<!--atf-index-hero-frame-->(?:(?!</?section).)*</section>~s',
        $page,
        $match
    )) $legacySlot = $match[0];

    if (af_is_addon_enabled('fastnews') && function_exists('af_fastnews_show_header_on_page')
        && !af_fastnews_show_header_on_page($page)) {
        if ($legacySlot !== null) $markers[$legacySlot] = '';
        return $markers;
    }

    foreach ([true, false] as $custom) {
        $revision = null;
        try {
            $header = $custom ? af_atf_header_settings($revision) : af_forum_header_defaults();
            $rendered = $markers;
            if (!isset($markers[$hero]) && isset($header['panel'])) {
                if ($legacySlot !== null) {
                    // strtr gives the complete carrier precedence over its nested art/frame markers.
                    $rendered[$legacySlot] = af_atf_render_header_panel($header, $audience);
                    return $rendered;
                }
                if (function_exists('af_fastnews_header_diagnostic')) {
                    af_fastnews_header_diagnostic('publication_template_slot', new RuntimeException('The index has no supported full header slot.'),
                        ['revision'=>$revision, 'fallback'=>$markers ? 'split_markers' : 'installed_template']);
                }
            }
            if (isset($markers[$hero])) {
                $rendered[$hero] = af_atf_render_header_panel($header, $audience);
                // The complete header owns its art and frame even when its composition is empty.
                return $rendered;
            }
            if (isset($markers[$art])) $rendered[$art] = af_atf_header_art($header);
            if (isset($markers[$frame])) {
                $rendered[$frame] = af_atf_component_frame('header');
            }
            return $rendered;
        } catch (Throwable $error) {
            if (function_exists('af_fastnews_header_diagnostic')) {
                af_fastnews_header_diagnostic('render_public_header', $error, ['revision'=>$revision, 'fallback'=>$custom ? 'default' : 'omitted']);
            }
            // Public rendering is read-only. Try the bundled header, then omit the surface.
        }
    }
    return $markers;
}

/** Escape text and attributes, including ampersands in entity-like input. */
function af_atf_header_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Use the selected MyBB theme's logo. ACP previews use the board default. */
function af_atf_header_logo(bool $preview): string
{
    global $theme, $db;
    if ($preview) {
        $query = $db->simple_select('themes', 'properties', "def='1'", ['limit' => 1]);
        $properties = my_unserialize((string)$db->fetch_field($query, 'properties'));
        $logo = is_array($properties) ? ($properties['logo'] ?? '') : '';
    } else {
        $logo = $theme['logo'] ?? '';
    }
    return is_string($logo) ? (af_forum_header_url($logo) ?? '') : '';
}

function af_atf_header_absolute_url(string $url): string
{
    global $mybb;
    if (preg_match('~^(?:https?://|/|#)~i', $url)) return $url;
    return rtrim((string)$mybb->settings['bburl'], '/').'/'.$url;
}

function af_atf_header_art(array $data, bool $preview = false): string
{
    if (!$data['show_banner']) return '<div class="atf-index__hero-surface atf-index__hero-surface--empty" aria-hidden="true"></div>';
    $default = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/warp-city.svg';
    $prepared = defined('IN_ADMINCP') && !empty($data['_atfStudioArt'])
        && preg_match('~^data:image/(?:svg\+xml|png|jpeg|webp|avif);base64,[a-z0-9+/=]+$~iD',$data['_atfStudioArt'])
        ? $data['_atfStudioArt'] : null;
    if (!empty($data['banner_effects'])) {
        $effects = af_atf_background_effects($data['banner_effects'], true);
        if ($effects === null) throw new UnexpectedValueException(af_atf_header_lang('invalid_banner_effects'));
        $image = $prepared ?? af_atf_header_absolute_url($data['banner_url'] ?: $default);
        return '<div class="atf-index__hero-surface atf-index__hero-surface--effects" aria-hidden="true" style="'
            .af_atf_header_escape(af_atf_background_tokens($effects, $image).'--afn-effect-focus:'.$effects['x'].'% '.$effects['y'].'%;').'">'
            .af_atf_background_layer().'</div>';
    }
    return '<div class="atf-index__hero-surface" aria-hidden="true"><img class="atf-index__banner-art" src="'
        .af_atf_header_escape($prepared ?? af_atf_header_absolute_url($data['banner_url'] ?: $default))
        .'" alt=""'.($preview ? '' : ' fetchpriority="high"').'></div>';
}

function af_atf_header_branding(array $data, string $logo, bool $framed): string
{
    $e = 'af_atf_header_escape';
    $title = $data['show_title'] ? $data['title'] : '';
    $branding = '';
    if ($logo !== '') {
        $branding .= '<img class="atf-index__logo" src="'.$e(af_atf_header_absolute_url($logo))
            .'" alt="'.$e($title === '' ? (string)($GLOBALS['mybb']->settings['bbname'] ?? '') : '').'">';
    }
    if ($title !== '') $branding .= $framed ? '<h1 id="atf-index-title">'.$e($title).'</h1>' : '<h1>'.$e($title).'</h1>';
    if ($data['show_subtitle'] && $data['subtitle'] !== '') $branding .= '<p class="atf-index__subtitle">'.$e($data['subtitle']).'</p>';
    if ($data['show_description'] && $data['description'] !== '') $branding .= '<p class="atf-index__tagline">'.$e($data['description']).'</p>';
    return $branding;
}

function af_atf_header_art_style(array $data): string
{
    $style = '';
    if ($data['show_banner'] && empty($data['banner_effects'])) {
        $position = af_forum_header_positions()[$data['banner_position']][1];
        if ($position !== '') $style .= '--atf-index-banner-position:'.$position.';';
        if ($data['banner_fit'] !== 'cover') $style .= '--atf-index-banner-fit:'.$data['banner_fit'].';';
        if ($data['banner_shade'] !== '100') $style .= '--atf-index-banner-shade-opacity:'.((int)$data['banner_shade'] / 100).';';
        // Preserve pre-existing stylesheet banner overrides in the default mode.
        if ($data['banner_url'] !== '') $style .= '--atf-index-banner-image:none;';
    }

    if ($data['show_banner']) {
        if (isset($data['banner_height'])) $style .= '--afn-hero-height:'.$data['banner_height'].'px;';
        if (isset($data['banner_fade'])) {
            $style .= '--afn-banner-mask:'.($data['banner_fade'] === 100 ? 'none'
                : 'linear-gradient(to bottom, #000 '.$data['banner_fade'].'%, transparent)').';';
        }
        foreach ($data['banner_focus'] ?? [] as $device => $point) {
            $style .= '--afn-focus-'.$device.':'.$point['x'].'% '.$point['y'].'%;';
        }
    }
    return $style;
}

/** Shared frontend and ACP renderer. Only validated configuration reaches this boundary. */
function af_atf_render_header(array $data, string $audience, bool $preview = false, bool $framed = true, ?string $visualFamily = null): string
{
    $e = 'af_atf_header_escape';
    $title = $data['show_title'] ? $data['title'] : '';
    $logo = $data['show_logo'] ? af_atf_header_logo($preview) : '';
    $branding = af_atf_header_branding($data, $logo, $framed);

    $welcome = '';
    if ($data['show_welcome']) {
        if ($data['show_welcome_title'] && $data['welcome_title'] !== '') $welcome .= '<h2>'.$e($data['welcome_title']).'</h2>';
        if ($data['welcome_text'] !== '') $welcome .= '<p>'.$e($data['welcome_text']).'</p>';
    }

    $links = '';
    if ($data['show_links']) {
        foreach ($data['links'] as $link) {
            if (!$link['active'] || !in_array($link['audience'], ['all', $audience], true)) continue;
            $icon = $link['icon'];
            if ($icon !== '' && !str_contains($icon, ' ')) $icon = 'fa-solid '.$icon;
            $links .= '<li><a href="'.$e(af_atf_header_absolute_url($link['url'])).'"'
                .($link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '').'>'
                .($icon !== '' ? '<i class="'.$e($icon).'" aria-hidden="true"></i>' : '')
                .$e($link['label']).'</a></li>';
        }
    }
    if ($links !== '') $branding .= '<ul class="atf-index__hero-links" aria-label="'.htmlspecialchars_uni(af_atf_header_lang('useful_links')).'">'.$links.'</ul>';

    $art = af_atf_header_art($data, $preview);
    if ($branding === '' && $welcome === '' && !$data['show_banner']) return '';

    $style = af_atf_header_art_style($data);
    $class = 'atf-index__hero'.($branding === '' ? ' atf-index__hero--no-branding' : '');
    return '<section class="'.$class.'"'.($title !== '' && $framed ? ' aria-labelledby="atf-index-title"' : ' aria-label="'.htmlspecialchars_uni(af_atf_header_lang('forum_header')).'"')
        .($style === '' ? '' : ' style="'.$e($style).'"').'>'.$art.($framed ? af_atf_component_frame('header', $visualFamily) : '')
        .($branding === '' ? '' : '<div class="atf-index__branding">'.$branding.'</div>')
        .($welcome === '' ? '' : '<div class="atf-index__welcome">'.$welcome.'</div>').'</section>';
}


/** The provider prepares content; only ATF places it inside the shared frame. */
function af_atf_render_header_panel(array $header, string $audience, bool $preview = false, ?string $visualFamily = null, ?string $previewMode = null): string
{
    $panel = $header['panel'] ?? null;
    if ($panel === null) return af_atf_render_header($header, $audience, $preview, true, $visualFamily);
    af_forum_header_require('fastnews/header-panel-render.php');
    if (!function_exists('af_fastnews_header_modules')) throw new RuntimeException(af_atf_header_lang('fastnews_renderer_missing'));

    $visualFamily ??= $header['_atfAppearance']['family'] ?? null;
    $family = af_atf_resolve_visual_family($visualFamily);
    $appearance = $family['header'];
    $guestPreview = $preview && $audience === 'guest' && !empty($GLOBALS['mybb']->user['uid']);
    $zoned = !empty($panel['composition']) || isset($header['logo']) || !empty($header['_atfAppearance']['layout']);
    $modules = af_fastnews_header_modules($header, $panel, $appearance['links'], $appearance['buttons'], $guestPreview, !$zoned, $preview);
    if ($modules === null) throw new UnexpectedValueException('FastNews did not return modules for a published panel.');
    $navigationScript = in_array(true, array_column($modules, 'navigation_menu'), true)
        ? '<script src="'.af_atf_header_escape(af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/header-navigation.js')).'" defer></script>'
        : '';
    if ($zoned) {
        af_forum_header_require('adaptivethemeframework/header-zones.php');
        $markup = af_atf_render_header_zones($header, $panel, $modules, $family, $preview, $visualFamily, $preview ? $previewMode : null);
        return $markup === '' ? '' : $markup.$navigationScript;
    }
    $banner = array_replace($header, ['show_welcome'=>false, 'show_links'=>false]);
    $e = 'af_atf_header_escape';
    $rows = [];
    $html = '';
    foreach ($modules as $id => $module) {
        $isBanner = $module['type'] === 'banner';
        $content = $isBanner ? af_atf_render_header($banner, $audience, $preview, false) : $module['html'];
        if ($content === '') continue;
        $title = !$isBanner && $module['title'] !== '' ? '<h2>'.$e($module['title']).'</h2>'
            .($module['type'] === 'links' && !$module['legacy_links'] ? '' : af_atf_component_frame('header-separator', $family['id'])) : '';
        if ($module['position'] === 'row' && $html !== '') {
            $rows[] = $html;
            $html = '';
        }
        $span = (int)$module['width'];
        $class = 'atf-hero-panel__block'.($isBanner ? ' atf-hero-panel__banner' : '');
        if ($module['type'] === 'links' && !$module['legacy_links']) $class .= ' atf-hero-panel__links';
        if ($span > 6) $class .= ' atf-hero-panel__block--wide';
        $html .= '<section id="atf-header-'.$e($id).'" class="'.$class.'"'
            .' style="--atf-hero-span:'.$span.'">'.$title.$content.'</section>';
    }
    if ($html === '') return '';
    $rows[] = $html;
    return '<section class="atf-hero-panel" aria-label="'.htmlspecialchars_uni(af_atf_header_lang('region')).'">'
        .af_atf_component_frame('header', $family['id']).'<div class="atf-hero-panel__grid">'
        .implode('</div><div class="atf-hero-panel__grid">', $rows).'</div></section>'.$navigationScript;
}
