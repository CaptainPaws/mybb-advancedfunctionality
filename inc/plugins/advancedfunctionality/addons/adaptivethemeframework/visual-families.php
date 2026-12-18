<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_header_lang(string $key, int|string ...$args): string
{
    global $lang;
    $name = 'atf_header_'.$key;
    $text = (string)($lang->$name ?? $name);
    return $args ? $lang->sprintf($text, ...$args) : $text;
}

function af_atf_visual_family_label(string $id): string
{
    return af_atf_header_lang('family_'.$id);
}

/** ATF visual identities are independent of the forum's accent and background registries. */
function af_atf_visual_family_registry(): array
{
    $frames = [
        'page'=>'pun', 'category'=>'category', 'forum'=>'card', 'card'=>'card', 'statistics'=>'statistics',
        'metric'=>'metric', 'navigation'=>'navigation', 'drawer'=>'compact', 'modal'=>'modal',
        'separator'=>'separator', 'forum-status'=>'icon',
    ];
    $header = [
        'frames'=>['outer'=>'ornate', 'block'=>'card'],
        'separator'=>'separator',
        'links'=>['style'=>'text', 'effect'=>'surface'],
        'buttons'=>['style'=>'button', 'effect'=>'surface'],
        'composition'=>[
            'base'=>['anchor'=>'flow'],
            'types'=>['banner'=>['zone'=>'hero'], 'links'=>['style'=>'transparent']],
        ],
        'decorative_areas'=>[
            'rear'=>['above'=>'page-background', 'below'=>'rear-logo'],
            'front'=>['above'=>'header-content', 'below'=>'frame-ornaments'],
        ],
    ];
    return [
        'gothic'=>[
            'label'=>af_atf_visual_family_label('gothic'), 'ready'=>true,
            // ATF-VF-01.2: integrated ATF-VF-01.1 composition. Public documents keep
            // the baseline profile until manual acceptance flips 'accepted'; ACP and
            // admin live previews resolve the integrated design below.
            'accepted'=>false,
            'design'=>[
                'sprite'=>['file'=>'gothic.svg', 'prefix'=>'atf-gothic-'],
                'frames'=>$frames,
                'tokens'=>[
                    'frame-accent'=>'var(--atf-theme-accent, #a76af2)',
                    'frame-radius'=>'2px', 'card-radius'=>'2px', 'button-radius'=>'2px', 'modal-radius'=>'3px',
                    'panel-paint'=>'linear-gradient(180deg, rgb(255 255 255 / 3%), transparent 9rem), linear-gradient(180deg, #101b2a, var(--atf-color-page-subtle, #0b1422) 44%, #080f1b)',
                    'separator-paint'=>'linear-gradient(90deg, transparent, color-mix(in srgb, var(--atf-color-border-strong, #607089), transparent 45%) 26%, color-mix(in srgb, var(--atf-separator-color, var(--atf-theme-accent-light, var(--atf-theme-accent, #a76af2))) clamp(0%, calc(62% * var(--atf-theme-glow-strength, 1)), 100%), #8a96a6) 50%, color-mix(in srgb, var(--atf-color-border-strong, #607089), transparent 45%) 74%, transparent)',
                    'button-surface'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-theme-accent-light, var(--atf-theme-accent, #a76af2)), white 14%), var(--atf-theme-accent, #a76af2) 52%, color-mix(in srgb, var(--atf-theme-accent, #a76af2), #100a1c 32%))',
                    'button-border'=>'color-mix(in srgb, var(--atf-theme-accent, #a76af2), #c2c8ce 34%)',
                    'button-secondary-surface'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-color-surface-raised, #293545), #c2c8ce 10%), var(--atf-color-surface-raised, #293545) 46%, color-mix(in srgb, var(--atf-color-surface-raised, #293545), black 34%))',
                ],
                'css'=>['assets/gothic.css'],
            ],
            'header'=>$header,
            'baseline'=>[
                'design'=>['sprite'=>['file'=>'warp.svg', 'prefix'=>'atf-warp-'], 'frames'=>$frames, 'tokens'=>[]],
                'header'=>$header,
            ],
        ],
        'grimdark'=>['label'=>af_atf_visual_family_label('grimdark'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'cyberpunk'=>['label'=>af_atf_visual_family_label('cyberpunk'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'astral'=>['label'=>af_atf_visual_family_label('astral'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'fantasy'=>['label'=>af_atf_visual_family_label('fantasy'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'minimal'=>[
            'label'=>af_atf_visual_family_label('minimal'), 'ready'=>false,
            // ATF-VF-06.1: CSS-only composition. No sprite and no SVG stubs: every
            // role resolves through the renderer's plain CSS contour; separators
            // stay CSS gradients. Shared stroke icons come from the Gothic library.
            'design'=>[
                'sprite'=>null,
                'css_only'=>true,
                'frames'=>[
                    'page'=>'pun', 'category'=>'separator', 'forum'=>'card', 'card'=>'card', 'statistics'=>'statistics',
                    'metric'=>'metric', 'navigation'=>'navigation', 'drawer'=>'compact', 'modal'=>'modal',
                    'separator'=>'separator', 'forum-status'=>'icon',
                ],
                'tokens'=>[
                    'frame-accent'=>'var(--atf-theme-accent, #a76af2)',
                    'frame-border'=>'var(--atf-color-border-strong, #607089)',
                    'frame-radius'=>'6px', 'card-radius'=>'6px', 'button-radius'=>'6px', 'modal-radius'=>'8px',
                    'panel-paint'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-color-surface, #101d2d), white 3%), var(--atf-color-surface, #101d2d) 42%, color-mix(in srgb, var(--atf-color-surface, #101d2d), black 7%))',
                    'card-surface'=>'var(--atf-color-surface, #101d2d)',
                    'card-border'=>'var(--atf-color-border, #3a485b)',
                    'separator-paint'=>'linear-gradient(90deg, transparent, var(--atf-color-border, #3a485b) 10%, color-mix(in srgb, var(--atf-color-border, #3a485b), var(--atf-separator-color, var(--atf-theme-accent, #a76af2)) 35%) 46%, color-mix(in srgb, var(--atf-color-border, #3a485b), var(--atf-separator-color, var(--atf-theme-accent, #a76af2)) 35%) 54%, var(--atf-color-border, #3a485b) 90%, transparent)',
                    'button-surface'=>'var(--atf-theme-accent-light, var(--atf-color-accent, #8fb7ff))',
                    'button-secondary-surface'=>'var(--atf-color-surface-raised, #293545)',
                    'modal-surface'=>'var(--atf-color-surface, #101d2d)',
                    'modal-border'=>'var(--atf-color-border, #3a485b)',
                    'modal-backdrop'=>'rgb(0 0 0 / 55%)',
                ],
                'css'=>['assets/minimal.css'],
            ],
            'header'=>[
                'frames'=>['outer'=>'card', 'block'=>'card'],
                'separator'=>'separator',
                'links'=>['style'=>'text', 'effect'=>'surface'],
                'buttons'=>['style'=>'button', 'effect'=>'surface'],
                'composition'=>[
                    'base'=>['anchor'=>'flow'],
                    'types'=>['banner'=>['zone'=>'hero'], 'links'=>['style'=>'transparent']],
                ],
                'decorative_areas'=>[
                    'rear'=>['above'=>'page-background', 'below'=>'rear-logo'],
                    'front'=>['above'=>'header-content', 'below'=>'frame-ornaments'],
                ],
            ],
        ],
    ];
}

function af_atf_ready_visual_families(): array
{
    return array_filter(af_atf_visual_family_registry(), static fn(array $family): bool =>
        !empty($family['ready']) && isset($family['design'], $family['header']));
}

/** Families with implemented resources, previewable regardless of the public ready flag. */
function af_atf_previewable_visual_families(): array
{
    return array_filter(af_atf_visual_family_registry(), static fn(array $family): bool =>
        isset($family['design'], $family['header']));
}

/** Per-admin temporary live preview cookie; never written to preferences or settings. */
function af_atf_visual_family_live_preview(): ?string
{
    static $resolved = false;
    static $id = null;
    if ($resolved) return $id;
    $resolved = true;
    global $mybb;
    if (defined('IN_ADMINCP') || empty($mybb->user['uid']) || empty($mybb->usergroup['cancp'])) return $id = null;
    if (!function_exists('af_adaptivethemeframework_presentation_is_active')
        || !af_adaptivethemeframework_presentation_is_active()) return $id = null;
    $raw = (string)($mybb->cookies['atf_vf_preview'] ?? '');
    if (!preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $raw)) return $id = null;
    return $id = isset(af_atf_previewable_visual_families()[$raw]) ? $raw : null;
}

/** Previews (ACP documents and the admin live preview) see integrated designs. */
function af_atf_visual_family_preview_context(): bool
{
    return defined('IN_ADMINCP') || af_atf_visual_family_live_preview() !== null;
}

function af_atf_default_visual_family(): string
{
    $requested = (string)($GLOBALS['mybb']->settings['af_atf_visual_family_default'] ?? '');
    return isset(af_atf_ready_visual_families()[$requested]) ? $requested : 'gothic';
}

/** Resolve the account or guest preference without normalizing the stored selection. */
function af_atf_active_visual_family(): string
{
    if (isset($GLOBALS['af_atf_active_family'])) return $GLOBALS['af_atf_active_family'];
    $default = af_atf_default_visual_family();
    // Seed before calling providers that may read the current family from the hook.
    $GLOBALS['af_atf_active_family'] = $default;
    $preferences = function_exists('af_adaptivethemeframework_presentation_preferences')
        ? af_adaptivethemeframework_presentation_preferences() : [];
    $requested = $preferences['visual_family'] ?? '';
    $ready = af_atf_ready_visual_families();
    if (isset($ready[$requested])) return $GLOBALS['af_atf_active_family'] = $requested;
    if ($requested !== '') return $default;
    if (isset($GLOBALS['plugins'])) $requested = $GLOBALS['plugins']->run_hooks('af_atf_active_visual_family', $default);
    if (is_string($requested) && isset($ready[$requested])) $GLOBALS['af_atf_active_family'] = $requested;
    // The admin live preview overrides only this administrator's current request.
    $preview = af_atf_visual_family_live_preview();
    if ($preview !== null) return $GLOBALS['af_atf_active_family'] = $preview;
    return $GLOBALS['af_atf_active_family'];
}

function af_atf_resolve_visual_family(?string $requested = null): array
{
    $registry = af_atf_visual_family_registry();
    $requested = $requested === null || $requested === '' ? af_atf_active_visual_family() : $requested;
    $allowed = af_atf_ready_visual_families();
    $preview = af_atf_visual_family_preview_context();
    if ($preview) $allowed += af_atf_previewable_visual_families();
    $id = isset($allowed[$requested]) ? $requested : af_atf_default_visual_family();
    $profile = $registry[$id];
    if ($id !== 'gothic') {
        $profile['header'] = array_replace_recursive($registry['gothic']['header'], $profile['header']);
    }
    // Public documents keep the approved baseline until manual acceptance; a single
    // effective profile per document means one frame per component, never both.
    if (!$preview && empty($profile['accepted']) && isset($profile['baseline'])) {
        $profile['design'] = $profile['baseline']['design'];
        $profile['header'] = $profile['baseline']['header'];
    }
    return ['id'=>$id] + $profile;
}

/** Attach an already resolved family to a full document, including isolated previews. */
function af_atf_mount_visual_family(string &$page, ?string $requested = null): void
{
    $family = af_atf_resolve_visual_family($requested);
    $id = $family['id'];
    $page = (string)preg_replace_callback('~<html(?=[\s>])[^>]*>~i', static function (array $match) use ($id): string {
        $root = preg_replace('~\sdata-atf-visual-family=(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $match[0]);
        return substr($root, 0, -1).' data-atf-visual-family="'.$id.'">';
    }, $page, 1);

    // Values are trusted CSS from the registry. No user preferences or content are serialized here.
    $tokens = '';
    foreach ($family['design']['tokens'] ?? [] as $name => $value) {
        $tokens .= '--atf-family-'.$name.':'.$value.';';
    }
    // Family stylesheets ship as file links of the effective profile only, so the
    // baseline public document never loads preview styles and nothing enters the
    // shared theme stylesheet cache.
    $links = '';
    foreach ($family['design']['css'] ?? [] as $file) {
        $path = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/'.$file;
        if (is_file(MYBB_ROOT.$path)) {
            $links .= '<link rel="stylesheet" href="'.htmlspecialchars_uni(af_asset_build_url('/'.$path)).'">';
        }
    }
    if ($tokens !== '' || $links !== '') {
        $page = (string)preg_replace_callback('~</head>~i',
            static fn() => $links.($tokens === '' ? '' : '<style data-atf-family-tokens>html[data-atf-visual-family="'.$id.'"] > body.atf-active{'
                .$tokens.'}</style>').'</head>', $page, 1);
    }

    // Reserved independently of images, page backgrounds and the family sprite.
    // Empty layers are hidden; they contribute neither layout nor interaction.
    if (!preg_match('~<body\b[^>]*\sdata-af-layout=(["\'])content-only\1~i', $page)) {
        $page = (string)preg_replace_callback('~</body>~i', static fn() =>
            '<div data-atf-seasonal-layer="rear" aria-hidden="true" inert></div>'
            .'<div data-atf-seasonal-layer="front" aria-hidden="true" inert></div></body>', $page, 1);
    }
}
