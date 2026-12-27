<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_asb_presentation_options(): array
{
    $alignment = ['default'=>'По шаблону','left'=>'Слева','center'=>'По центру','right'=>'Справа'];
    return [
        'media_position'=>['default'=>'По шаблону','left'=>'Слева','right'=>'Справа','top'=>'Сверху','bottom'=>'Снизу'],
        'text_align'=>$alignment,
        'links_align'=>$alignment,
        'link_style'=>['button'=>'Кнопки','plain'=>'Обычные ссылки'],
        'gallery_columns'=>['auto'=>'Автоматически','two'=>'До двух','three'=>'До трёх'],
        'media_ratio'=>['default'=>'По шаблону','compact'=>'Узкая','balanced'=>'Равные доли'],
        'link_effect'=>af_asb_effect_options('link'),
        'button_effect'=>af_asb_effect_options('button'),
        'image_effect'=>af_asb_effect_options('image'),
    ];
}

function af_asb_effect_options(string $target): array
{
    $effects = [
        'none'=>['Без анимации',['link','button','image']],
        'glow'=>['Свечение',['link','button']],
        'underline'=>['Подчёркивание',['link','button']],
        'color'=>['Цвет',['link','button']],
        'lift'=>['Приподнимание',['button']],
        'shine'=>['Блик',['button','image']],
        'fade'=>['Прозрачность',['image']],
    ];
    $options = [];
    foreach ($effects as $key=>[$label,$targets]) {
        if (in_array($target,$targets,true)) $options[$key] = $label;
    }
    return $options;
}

function af_asb_media_position(array $model): string
{
    if (!in_array($model['template'],['card','gallery'],true)) return 'top';
    $position = $model['media_position'] ?? 'default';
    return $position === 'default' ? ($model['template'] === 'card' ? 'left' : 'top') : $position;
}

function af_asb_effect_attr(string $effect): string
{
    return $effect === 'none' ? '' : ' data-asb-effect="'.$effect.'"';
}
