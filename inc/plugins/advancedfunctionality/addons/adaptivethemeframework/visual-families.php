<?php
if (!defined('IN_MYBB')) die('No direct access');

/** ATF visual identities are independent of the forum's accent and background registries. */
function af_atf_visual_family_registry(): array
{
    return [
        'gothic'=>[
            'label'=>'Готика', 'ready'=>true,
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
        'cyberpunk'=>['label'=>'Киберпанк', 'ready'=>false, 'header'=>null],
        'astral'=>['label'=>'Космос', 'ready'=>false, 'header'=>null],
        'fantasy'=>['label'=>'Фэнтези', 'ready'=>false, 'header'=>null],
        'minimal'=>['label'=>'Минимализм', 'ready'=>false, 'header'=>null],
    ];
}

/** Only families backed by visual resources can be resolved for public rendering. */
function af_atf_resolve_visual_family(?string $requested = null): array
{
    $registry = af_atf_visual_family_registry();
    $id = $requested !== null && !empty($registry[$requested]['ready']) ? $requested : 'gothic';
    return ['id'=>$id] + $registry[$id];
}
