<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_atf_admin_family_select(string $name, string $label, array $options, string $selected): string
{
    $e = 'af_atf_header_escape';
    $html = '<label>'.$e($label).' <select name="'.$e($name).'">';
    foreach ($options as $value => $text) {
        $html .= '<option value="'.$e((string)$value).'"'.((string)$value === $selected ? ' selected' : '').'>'.$e($text).'</option>';
    }
    return $html.'</select></label>';
}

/** ACP visual-family preview: whole composition through the shared ATF renderer.
 *  Switching the preview never writes forum settings or user preferences. */
function af_atf_admin_visual_families_dispatch(): void
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $t = 'af_atf_header_lang';
    $registry = af_atf_visual_family_registry();
    $base = AF_Admin_Adaptivethemeframework::url('families');

    if ($mybb->request_method === 'post'
        && in_array($mybb->get_input('atf_action'), ['visual_family_preview_start', 'visual_family_preview_stop'], true)) {
        if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
            echo '<p class="error">Проверка сеанса не пройдена. Войдите в ACP и повторите действие.</p>';
        } else {
            $family = (string)$mybb->get_input('atf_preview_family');
            if ($mybb->get_input('atf_action') === 'visual_family_preview_start') {
                if (!isset(af_atf_previewable_visual_families()[$family])) {
                    flash_message($t('visual_family_not_ready', $registry[$family]['label'] ?? $family), 'error');
                } else {
                    my_setcookie('atf_vf_preview', $family, 0, true);
                    flash_message('Предпросмотр семейства включён только для вашего аккаунта.', 'success');
                }
            } else {
                my_setcookie('atf_vf_preview', '', TIME_NOW - 3600, true);
                flash_message('Предпросмотр семейства завершён.', 'success');
            }
            admin_redirect($base);
            return;
        }
    }

    $choices = [
        'atf_preview_family'=>array_keys($registry),
        'atf_preview_viewport'=>['desktop', 'tablet', 'mobile', 'full'],
        'atf_preview_layout'=>['grid', 'full'],
        'atf_preview_scheme'=>['dark', 'light'],
    ];
    $context = [];
    foreach ($choices as $key => $values) {
        $value = (string)$mybb->get_input($key);
        $context[$key] = in_array($value, $values, true) ? $value : $values[0];
    }
    $policy = af_atf_style_policy();
    $accent = (string)$mybb->get_input('accent');
    if (!isset($policy['presets'][$accent])) $accent = $policy['defaults']['accent'];
    $preset = $policy['presets'][$accent];
    $family = $context['atf_preview_family'];
    $previewable = isset(af_atf_previewable_visual_families()[$family]);
    $live = af_atf_visual_family_live_preview();

    echo '<section class="af-acp-panel atf-acp-card"><h3>'.$e($t('visual_family_preview_tab')).'</h3>'
        .'<p>'.$e($t('visual_family_preview_hint')).' Переключение предпросмотра не изменяет штатное семейство форума, '
        .'личные предпочтения и сохранённые настройки. Публичная композиция остаётся базовой до ручной приёмки интеграции.</p>';

    echo '<form class="af-acp-actions" method="get" action="index.php#atf-family-preview">'
        .'<input type="hidden" name="module" value="advancedfunctionality">'
        .'<input type="hidden" name="af_view" value="adaptivethemeframework">'
        .'<input type="hidden" name="atf_tab" value="families">';
    $labels = [];
    foreach ($registry as $id => $profile) $labels[$id] = $profile['label'].(empty($profile['ready']) ? ' (не готово)' : '');
    echo af_atf_admin_family_select('atf_preview_family', 'Семейство', $labels, $family)
        .af_atf_admin_family_select('atf_preview_viewport', 'Представление', [
            'desktop'=>'Десктоп · 1440 px', 'tablet'=>'Планшет · 834 px', 'mobile'=>'Мобильный · 390 px', 'full'=>'Во всю ширину',
        ], $context['atf_preview_viewport'])
        .af_atf_admin_family_select('atf_preview_layout', 'Раскладка форумов', ['grid'=>'Grid', 'full'=>'Full-width'], $context['atf_preview_layout'])
        .af_atf_admin_family_select('atf_preview_scheme', 'Цветовая схема', ['dark'=>'Тёмная', 'light'=>'Светлая'], $context['atf_preview_scheme'])
        .af_atf_admin_family_select('accent', 'Акцент', array_map(static fn(array $item): string => $item['label'], $policy['presets']), $accent)
        .'<button type="submit">Обновить предпросмотр</button></form>';

    echo '<div class="af-acp-actions" id="atf-family-preview-live"><form method="post" action="'.$e($base).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
        .'<input type="hidden" name="atf_preview_family" value="'.$e($family).'">';
    if ($live !== null) {
        echo '<p role="status">Временный предпросмотр на живом форуме активен: '.$e($registry[$live]['label'] ?? $live)
            .' (только ваш аккаунт, cookie сессионный).</p>'
            .'<button class="button" name="atf_action" value="visual_family_preview_stop">Завершить предпросмотр на форуме</button>';
    } else {
        echo '<p>Временный предпросмотр на живом форуме выключен. Включение действует только для вашего аккаунта '
            .'и не попадает в общий кеш оформления.</p>'
            .'<button class="button" name="atf_action" value="visual_family_preview_start"'.($previewable ? '' : ' disabled')
            .'>Включить предпросмотр на форуме</button>';
    }
    echo '</form></div>';

    if (!$previewable) {
        echo '<p class="error" role="alert" id="atf-family-preview">'.$e($t('visual_family_not_ready', $registry[$family]['label'] ?? $family)).'</p>';
        echo '</section>';
        return;
    }
    try {
        require_once __DIR__.'/preview-composition.php';
        $markup = af_atf_preview_composition_markup($family, $context['atf_preview_viewport'], $context['atf_preview_layout']);
        $document = af_atf_preview_composition_document($markup, $preset, $family, $context['atf_preview_viewport'], $context['atf_preview_scheme']);
        echo '<div id="atf-family-preview" class="atf-acp-preview-surface" style="padding:.6rem;background:var(--atf-color-page,#060c15)">'
            .'<iframe title="'.$e($t('visual_family_preview_tab')).'" style="width:100%;height:80vh;border:1px solid #3a485b;border-radius:3px;background:#060c15" '
            .'srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true).'"></iframe></div>';
    } catch (Throwable $error) {
        echo '<p class="error" role="alert">Не удалось собрать предпросмотр: '.$e($error->getMessage()).'</p>';
    }
    echo '</section>';
}
