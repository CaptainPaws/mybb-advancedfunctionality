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
        'cyberpunk'=>['label'=>af_atf_visual_family_label('cyberpunk'), 'ready'=>false, 'header'=>null],
        'astral'=>['label'=>af_atf_visual_family_label('astral'), 'ready'=>false, 'header'=>null],
        'fantasy'=>['label'=>af_atf_visual_family_label('fantasy'), 'ready'=>false, 'header'=>null],
        'minimal'=>['label'=>af_atf_visual_family_label('minimal'), 'ready'=>false, 'header'=>null],
    ];
}

/** Only families backed by visual resources can be resolved for public rendering. */
function af_atf_resolve_visual_family(?string $requested = null): array
{
    $registry = af_atf_visual_family_registry();
    $id = $requested !== null && !empty($registry[$requested]['ready']) ? $requested : 'gothic';
    return ['id'=>$id] + $registry[$id];
}
