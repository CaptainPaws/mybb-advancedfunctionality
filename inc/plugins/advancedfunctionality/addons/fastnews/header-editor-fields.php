<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_banner_source(array $header): string
{
    return af_atf_header_absolute_url($header['banner_url'] ?: 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/warp-city.svg');
}

/** Shared content fields live alongside their corresponding composition block. */
function af_fastnews_header_editor_fields(string $type, array $draft, bool $hasEffects, array $retry = []): void
{
    $bannerSource = $hasEffects && $type === 'banner' ? af_fastnews_banner_source($draft) : '';
    $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $value = static fn(array $values, string $key): string => is_scalar($values[$key] ?? null) ? (string)$values[$key] : '';
    $select = static function (string $name, array $options, string $selected) use ($e): string {
        $html = '<select name="'.$e($name).'">';
        foreach ($options as $id => $label) {
            $html .= '<option value="'.$e($id).'"'.($id === $selected ? ' selected' : '').'>'.$e($label).'</option>';
        }
        return $html.'</select>';
    };
    $check = static function (string $name, string $label, mixed $value) use ($e): string {
        return '<input type="hidden" name="'.$e($name).'" value="0"><label><input type="checkbox" name="'
            .$e($name).'" value="1"'.(in_array($value, [true, '1', 1], true) ? ' checked' : '').'> '.$e($label).'</label>';
    };

    $links = $retry['links'] ?? null;
    $draft = array_replace($draft, array_filter($retry, 'is_string'));
    if (is_array($links)) {
        $draft['links'] = [];
        foreach (array_slice($links, 0, 24) as $row) {
            if (is_array($row)) $draft['links'][] = array_filter($row, 'is_string');
        }
    }
    if ($type === 'banner') {
        if (is_array($retry['banner_focus'] ?? null)) {
            $draft['banner_focus'] = $retry['banner_focus'];
        }
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Основная информация</legend>';
        foreach (['title' => 'Название', 'subtitle' => 'Подзаголовок', 'description' => 'Описание'] as $key => $label) {
            echo '<p class="atf-acp-field"><label>'.$label.' <input class="textbox" type="text" name="atf_header['.$key.']" value="'.$e($value($draft, $key)).'"></label> '
                .$check('atf_header[show_'.$key.']', 'Показывать', $draft['show_'.$key]).'</p>';
        }
        echo '<p>'.$check('atf_header[show_logo]', 'Показывать логотип текущей темы MyBB', $draft['show_logo']).'</p></fieldset>';
        $positions = array_map(static fn(array $position): string => $position[0], af_forum_header_positions());
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Фоновое изображение шапки</legend>'
            .'<p>'.$check('atf_header[show_banner]', 'Показывать изображение', $draft['show_banner']).'</p>'
            .'<p class="atf-acp-banner-url"><label>URL изображения <input class="textbox" type="text" name="atf_header[banner_url]" value="'.$e($value($draft, 'banner_url')).'"></label>'
            .'<small>Пустое поле сохраняет штатный баннер. Допускается путь относительно форума или HTTP/HTTPS-адрес.</small></p>'
            .'<div class="atf-acp-fields"><label>Положение '.$select('atf_header[banner_position]', $positions, $value($draft, 'banner_position')).'</label> '
            .'<label>Масштаб '.$select('atf_header[banner_fit]', af_forum_header_fits(), $value($draft, 'banner_fit')).'</label> '
            .'<label>Затемнение, % <input class="textbox" type="number" min="0" max="100" name="atf_header[banner_shade]" value="'.$e($value($draft, 'banner_shade')).'"></label></div>'
            .'</fieldset>';
        $t = 'af_fastnews_builder_text';
        echo '<fieldset class="af-acp-panel"><legend>'.$t('Фокус изображения', 'Image focal point').'</legend>'
            .'<p>'.$t('Оставьте обе координаты пустыми для наследования.', 'Leave both coordinates empty to inherit.').'</p>';
        foreach (array_diff_key(af_fastnews_builder_devices(), ['base'=>true]) as $device => $label) {
            echo '<fieldset><legend>'.$e($label).'</legend>';
            foreach (['x'=>'X, %', 'y'=>'Y, %'] as $axis => $caption) {
                $point = $draft['banner_focus'][$device] ?? [];
                if (!is_array($point)) $point = [];
                echo '<label>'.$caption.' <input type="number" min="0" max="100" name="atf_header[banner_focus]['
                    .$device.']['.$axis.']" value="'.$e($value($point, $axis)).'"></label> ';
            }
            echo '</fieldset>';
        }
        echo '</fieldset>';
        if ($hasEffects) {
            $effects = $draft['effect_controls'] ?? af_atf_background_effects($draft['banner_effects']);
            echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Загрузка и эффекты ATF</legend>'
                .af_atf_background_upload_control('Выберите файл или перетащите его сюда')
                .'<p>Выбранное изображение заменит URL баннера при сохранении. Для просмотра выбранного файла используйте область ниже.</p><p>'
                .$check('atf_header_enable_effects', 'Применять эффекты ATF вместо стандартного позиционирования, масштаба и затемнения', ($draft['effects_enabled'] ?? !empty($draft['banner_effects'])))
                .'</p><div class="atf-acp-constructor-grid"><div>';
            af_atf_background_admin_controls('atf_header_effects', $effects, false);
            echo '<button type="button" data-atf-reset-all>Сбросить все эффекты</button></div>'
                .'<section class="af-acp-panel atf-acp-preview"><h3>Предпросмотр изображения</h3>'
                .'<div class="af-acp-preview-surface atf-index atf-acp-bg-demo" data-atf-bg-preview style="'
                .$e(af_atf_background_tokens($effects, $bannerSource)).'">'.af_atf_background_layer()
                .'<p data-atf-preview-placeholder hidden>Выберите изображение.</p>'
                .'<div class="atf-index__hero">'.af_adaptivethemeframework_frame('ornate')
                .'<div class="atf-index__branding"><h2>'.$e($draft['title']).'</h2></div></div></div></section></div></fieldset>';
        }
        return;
    }
    if ($type === 'text') {
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Приветственный блок</legend><p>'.$check('atf_header[show_welcome]', 'Показывать блок', $draft['show_welcome']).'</p>'
            .'<p class="atf-acp-field"><label>Заголовок <input class="textbox" type="text" name="atf_header[welcome_title]" value="'.$e($value($draft, 'welcome_title')).'"></label> '
            .$check('atf_header[show_welcome_title]', 'Показывать заголовок', $draft['show_welcome_title']).'</p>'
            .'<p class="atf-acp-field"><label>Текст<textarea class="textarea" name="atf_header[welcome_text]" rows="4" cols="60">'
            .$e($value($draft, 'welcome_text')).'</textarea></label></p></fieldset>';
        return;
    }
    if ($type !== 'links') return;
    echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Полезные ссылки</legend><p>'.$check('atf_header[show_links]', 'Показывать блок', $draft['show_links']).'</p>'
        .'<p>Откройте «Добавить ссылку», чтобы создать новую запись. Меньшее число в поле «Порядок» выводится раньше.</p>';
    $rows = is_array($draft['links'] ?? null) ? array_slice(array_values($draft['links']), 0, 25) : [];
    $rows = array_values(array_filter($rows, static fn(mixed $row): bool => is_array($row)
        && (($row['label'] ?? '') !== '' || ($row['url'] ?? '') !== '' || ($row['icon'] ?? '') !== ''
            || ($row['description'] ?? '') !== '')));
    $newIndex = count($rows) < 24 ? count($rows) : null;
    if ($newIndex !== null) $rows[] = ['active'=>true, 'order'=>(string)($newIndex * 10)];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) continue;
        $prefix = 'atf_header[links]['.$index.']';
        $new = $index === $newIndex;
        $title = $value($row, 'label') ?: 'Ссылка №'.($index + 1);
        echo '<details class="atf-acp-link"><summary>'
            .($new ? 'Добавить ссылку' : $e($title).' · Редактировать').'</summary><div class="atf-acp-fields">';

        foreach (['label' => 'Название', 'url' => 'URL', 'icon' => 'Font Awesome', 'description' => 'Описание для быстрых ссылок'] as $key => $label) {
            echo '<label>'.$label.' <input class="textbox" type="text" name="'.$prefix.'['.$key.']" value="'.$e($value($row, $key)).'"'
                .($key === 'icon' ? ' placeholder="fa-solid fa-link"' : '').'></label> ';
        }
        echo '<label>Порядок <input class="textbox" type="number" min="0" max="9999" name="'.$prefix.'[order]" value="'.$e($value($row, 'order')).'"></label> '
            .'<label>Аудитория '.$select($prefix.'[audience]', af_forum_header_audiences(), $value($row, 'audience')).'</label> '
            .$check($prefix.'[active]', 'Активна', $row['active'] ?? false).' '
            .$check($prefix.'[new_tab]', 'Новая вкладка', $row['new_tab'] ?? false);
        echo ' <label>Оформление '.$select($prefix.'[style]', af_forum_header_link_styles(), $row['style'] ?? 'text').'</label> '
            .'<label>Эффект '.$select($prefix.'[effect]', af_forum_header_link_effects(), $row['effect'] ?? 'inherit').'</label>';
        if (!$new) {
            echo '<div class="atf-acp-actions"><button class="button" type="button" data-atf-move="-1">Выше</button>'
                .'<button class="button" type="button" data-atf-move="1">Ниже</button>'
                .'<button class="af-acp-danger" type="button" data-atf-delete hidden>Удалить</button><span>'
                .$check($prefix.'[delete]', 'Удалить при сохранении', $row['delete'] ?? false).'</span></div>';
        }
        echo '</div></details>';
    }
    echo '</fieldset>';
}

function af_fastnews_header_editor_input(string $type, array $header, bool $visual): array
{
    global $mybb;
    [$content, $errors] = af_forum_header_validate(array_replace($header, af_fastnews_header_editor_values($type)));
    if ($errors) throw new InvalidArgumentException(implode(' ', $errors));
    if ($type === 'banner' && $visual && isset($mybb->input['atf_header_enable_effects'])) {
        $enabled = $mybb->get_input('atf_header_enable_effects') === '1';
        $input = $mybb->get_input('atf_header_effects', MyBB::INPUT_ARRAY);
        $effects = $enabled ? af_atf_background_effects($input, true) : [];
        if ($effects === null) throw new InvalidArgumentException('Проверьте параметры эффектов баннера.');
        $content['banner_effects'] = $effects;
    }
    if ($type === 'banner' && isset($mybb->input['atf_header']['banner_focus'])) unset($header['banner_focus']);
    return array_replace($header, $content);
}

function af_fastnews_header_editor_values(string $type): array
{
    global $mybb;
    $fields = match ($type) {
        'banner'=>['title','subtitle','description','show_title','show_subtitle','show_description',
            'show_logo','show_banner','banner_url','banner_position','banner_fit','banner_shade','banner_focus'],
        'text'=>['show_welcome','show_welcome_title','welcome_title','welcome_text'],
        'links'=>['show_links','links'],
        default=>[],
    };
    $posted = $mybb->get_input('atf_header', MyBB::INPUT_ARRAY);
    return array_intersect_key($posted, array_flip($fields));
}
