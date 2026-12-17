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
    return [
        'gothic'=>[
            'label'=>af_atf_visual_family_label('gothic'), 'ready'=>true,
            'design'=>[
                'sprite'=>['file'=>'warp.svg', 'prefix'=>'atf-warp-'],
                'frames'=>[
                    'page'=>'pun', 'category'=>'category', 'forum'=>'card', 'card'=>'card', 'statistics'=>'statistics',
                    'metric'=>'metric', 'navigation'=>'navigation', 'drawer'=>'compact', 'modal'=>'modal',
                    'separator'=>'separator', 'forum-status'=>'icon',
                ],
                // Gothic inherits the current ATF palette and geometry.
                'tokens'=>[],
            ],
            'header'=>[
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
            ],
        ],
        'grimdark'=>['label'=>af_atf_visual_family_label('grimdark'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'cyberpunk'=>['label'=>af_atf_visual_family_label('cyberpunk'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'astral'=>['label'=>af_atf_visual_family_label('astral'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'fantasy'=>['label'=>af_atf_visual_family_label('fantasy'), 'ready'=>false, 'design'=>null, 'header'=>null],
        'minimal'=>['label'=>af_atf_visual_family_label('minimal'), 'ready'=>false, 'design'=>null, 'header'=>null],
    ];
}

function af_atf_ready_visual_families(): array
{
    return array_filter(af_atf_visual_family_registry(), static fn(array $family): bool =>
        !empty($family['ready']) && isset($family['design'], $family['header']));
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
    if (is_string($requested) && isset($ready[$requested])) return $GLOBALS['af_atf_active_family'] = $requested;
    return $GLOBALS['af_atf_active_family'];
}

function af_atf_resolve_visual_family(?string $requested = null): array
{
    $registry = af_atf_visual_family_registry();
    $requested = $requested === null || $requested === '' ? af_atf_active_visual_family() : $requested;
    $id = isset(af_atf_ready_visual_families()[$requested]) ? $requested : af_atf_default_visual_family();
    $profile = $registry[$id];
    if ($id !== 'gothic') {
        $profile['header'] = array_replace_recursive($registry['gothic']['header'], $profile['header']);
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
    if ($tokens !== '') {
        $page = (string)preg_replace_callback('~</head>~i',
            static fn() => '<style data-atf-family-tokens>html[data-atf-visual-family="'.$id.'"] > body.atf-active{'
                .$tokens.'}</style></head>', $page, 1);
    }

    // Reserved independently of images, page backgrounds and the family sprite.
    // Empty layers are hidden; they contribute neither layout nor interaction.
    if (!preg_match('~<body\b[^>]*\sdata-af-layout=(["\'])content-only\1~i', $page)) {
        $page = (string)preg_replace_callback('~</body>~i', static fn() =>
            '<div data-atf-seasonal-layer="rear" aria-hidden="true" inert></div>'
            .'<div data-atf-seasonal-layer="front" aria-hidden="true" inert></div></body>', $page, 1);
    }
}
