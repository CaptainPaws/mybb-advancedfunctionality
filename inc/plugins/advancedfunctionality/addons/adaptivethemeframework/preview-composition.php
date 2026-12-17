<?php
/** Whole-composition preview built from the shared ATF renderer and surface classes.
 *  Used by the ACP visual-family preview; no parallel composition renderer. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_preview_composition_markup(string $family, string $viewport, string $layout): string
{
    $e = 'af_atf_header_escape';
    $frame = static fn(string $role): string => af_atf_component_frame($role, $family);
    $icon = static fn(string $name): string => af_adaptivethemeframework_frame_icon($name);
    $avatar = $e(af_adaptivethemeframework_default_avatar_url());
    $header = array_replace(af_forum_header_defaults(), [
        'title'=>'Шапка форума', 'show_subtitle'=>false, 'show_description'=>false, 'show_welcome'=>true,
    ]);
    $previewMode = in_array($viewport, ['tablet', 'mobile'], true) ? $viewport : null;
    $html = af_atf_render_header_panel($header, 'member', true, $family, $previewMode);

    $forumCard = static function (string $title, string $description, string $iconName) use ($frame, $icon, $avatar, $e): string {
        return '<article class="atf-forum-card">'.$frame('forum')
            .'<div class="atf-forum-card__status">'.$frame('forum-status').$icon($iconName).'</div>'
            .'<div class="atf-forum-card__identity"><h4 class="atf-forum-card__title"><a href="#atf-family-preview">'.$e($title).'</a></h4>'
            .'<p class="atf-forum-card__description">'.$e($description).'</p></div>'
            .'<div class="atf-forum-card__lastpost">'.$frame('separator').'<div class="atf-forum-lastpost">'
            .'<span class="atf-forum-lastpost__avatar"><img src="'.$avatar.'" alt=""></span>'
            .'<span class="atf-forum-lastpost__thread">Последняя тема: Врата северной башни</span></div></div></article>';
    };
    $html .= '<section class="atf-forum-category"><div class="atf-forum-category__header">'.$frame('category')
        .'<span class="atf-forum-category__title atf-forum-category__identity">Архивы королевства</span>'
        .'<span class="atf-forum-category__count">2 форума</span><span aria-hidden="true">⌃</span></div>'
        .'<div class="atf-forum-category__forums atf-grid">'
        .$forumCard('Таверна «Сломанный меч»', 'Обсуждения, истории и байки у очага.', 'chat')
        .$forumCard('Летописи и своды правил', 'Официальные документы, указы и хроники событий.', 'file')
        .'</div></section>';

    $html .= '<section class="atf-index__statistics">'.$frame('statistics')
        .'<h2 class="atf-index__statistics-title">Статистика королевства</h2>'
        .'<dl class="atf-stat-grid">'
        .'<div>'.$frame('metric').'<dt>Всего тем</dt><dd>1 284</dd></div>'
        .'<div>'.$frame('metric').'<dt>Сообщений</dt><dd>48 302</dd></div>'
        .'<div>'.$frame('metric').'<dt>Участников</dt><dd>964</dd></div>'
        .'<div>'.$frame('metric').'<dt>Рекорд онлайн</dt><dd>312</dd></div>'
        .'</dl>'.$frame('separator')
        .'<p class="atf-meta"><span>Новейший участник: <a href="#atf-family-preview">Серафина</a></span><span>Сегодня родились: 3</span></p></section>';

    $personCard = static function (string $name, string $role, string $note) use ($frame, $avatar, $e): string {
        return '<article class="atf-card">'.$frame('card')
            .'<div class="atf-card__identity"><span class="atf-avatar"><img src="'.$avatar.'" alt=""></span>'
            .'<div><a class="atf-card__title" href="#atf-family-preview">'.$e($name).'</a>'
            .'<div class="atf-meta"><span class="atf-chip">'.$e($role).'</span><span class="atf-chip">В сети</span></div></div></div>'
            .'<p class="atf-card__body">'.$e($note).'</p>'
            .'<div class="atf-card__actions"><button type="button" class="atf-button atf-button--secondary">Профиль</button>'
            .'<button type="button" class="atf-button atf-button--link">Сообщение</button></div></article>';
    };
    $html .= '<section class="atf-section"><h2>Участники и персонажи</h2><div class="atf-grid">'
        .$personCard('Магистр Ольгерд', 'Хранитель', 'Сообщений: 2 411 · Репутация: 312')
        .$personCard('Серафина из Зимнего предела', 'Персонаж · следопыт', 'Лист персонажа: утверждён · Инвентарь: 12 слотов')
        .'</div></section>';

    $html .= '<section class="atf-section"><h2>Компоненты</h2><div class="atf-stack">'
        .'<div class="atf-card__actions"><button type="button" class="atf-button">Основная</button>'
        .'<button type="button" class="atf-button atf-button--secondary">Вторичная</button>'
        .'<button type="button" class="atf-button atf-button--danger">Опасная</button>'
        .'<button type="button" class="atf-button atf-button--link">Ссылка-действие</button>'
        .'<button type="button" class="atf-button" disabled>Отключена</button></div>'
        .'<nav class="atf-tabs" aria-label="Вкладки предпросмотра">'
        .'<a class="atf-tabs__item atf-tabs__item--active" href="#atf-family-preview" aria-current="page">Обзор</a>'
        .'<a class="atf-tabs__item" href="#atf-family-preview">Сообщения</a>'
        .'<a class="atf-tabs__item" href="#atf-family-preview">Репутация</a></nav>'
        .'<div class="atf-form-section"><div class="atf-form-row"><label class="atf-form-row__label" for="atf-preview-field">Заголовок темы</label>'
        .'<input id="atf-preview-field" class="textbox" type="text" value="Врата северной башни">'
        .'<span class="atf-form-row__hint">Поле наследует фокус-кольцо ATF.</span></div></div>'
        .'<div class="atf-card__actions"><span class="atf-chip">Закреплено</span><span class="atf-chip">Опрос</span>'
        .'<span class="atf-status atf-chip" style="color:#7fd08c;border-color:#3f6b4a;">Открыто</span>'
        .'<span class="atf-status atf-chip" style="color:#ff9b9b;border-color:#6b3f3f;">Закрыто</span></div>'
        .'<div class="atf-card__actions">'.$frame('gem').$frame('insert')
        .'<span class="atf-meta">Компактные украшения: камень и вставка</span></div>'
        .'</div></section>';

    $html .= '<section class="atf-section"><h2>Панель и модальное окно</h2><div class="atf-grid">'
        .'<aside class="atf-card">'.$frame('drawer').'<strong>Панель пользователя</strong>'
        .'<div class="atf-meta"><span>ЛС: 2</span><span>Уведомления: 5</span></div></aside>'
        .'<div class="atf-modal-dialog atf-modal-framed" role="dialog" aria-modal="false" aria-label="Пример модального окна">'
        .$frame('modal').'<header class="atf-modal-header"><h3 class="atf-modal-title">Подтверждение</h3>'
        .'<button type="button" class="atf-button atf-button--secondary atf-modal-close">Закрыть</button></header>'
        .'<div class="atf-modal-body"><p>Запечатать врата до рассвета? Действие можно отменить в течение часа.</p></div>'
        .'<footer class="atf-modal-footer"><div class="atf-modal-actions">'
        .'<button type="button" class="atf-button atf-button--secondary">Отмена</button>'
        .'<button type="button" class="atf-button">Подтвердить</button></div></footer></div>'
        .'</div></section>';

    $html .= '<div class="atf-section">'.$frame('separator').'</div>';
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
    $page = '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .'<title>ATF visual family preview</title>'.$styles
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
