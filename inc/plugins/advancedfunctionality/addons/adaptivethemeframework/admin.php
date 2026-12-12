<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

require_once dirname(__DIR__, 2).'/admin/ui.php';

/** Validated ACP editor, using the existing AF admin controller dispatcher. */
class AF_Admin_Adaptivethemeframework
{
    public static function url(string $tab, array $params = []): string
    {
        return 'index.php?'.http_build_query(['module'=>'advancedfunctionality', 'af_view'=>'adaptivethemeframework', 'atf_tab'=>$tab] + $params);
    }

    public static function dispatch(string $action = ''): void
    {
        global $mybb;
        af_adaptivethemeframework_ensure_page_settings();
        $sections = [
            'general' => ['Общие', 'Геометрия страниц и доступность редактора стиля.', 'process'],
            'presets' => ['Цветовые пресеты', 'Палитры форума и предпросмотр компонентов.', 'platform'],
            'backgrounds' => ['Фоновые изображения', 'Текущая коллекция пользовательских фонов.', 'filesystem'],
            'forums' => ['Оформление форумов', 'Изображения и эффекты карточек форумов.', 'overview'],
            'header' => ['Шапка форума', 'Тексты, ссылки, баннер и предпросмотр главной.', 'overview'],
        ];
        $tab = $mybb->get_input('atf_tab');
        if (!isset($sections[$tab])) $tab = 'general';
        AF_Admin_UI::stylesheet();
        self::asset('admin.css');
        echo '<div class="af-acp-root atf-acp"><nav class="af-acp-tabs" aria-label="Настройки Adaptive Theme Framework">';
        foreach ($sections as $id => [$label, , $icon]) {
            echo AF_Admin_UI::tab(self::url($id), $label, $icon, $id === $tab);
        }
        echo '</nav>';
        [$label, $hint, $icon] = $sections[$tab];
        AF_Admin_UI::heading($icon, $label, $hint);
        switch ($tab) {
            case 'presets':
                require_once __DIR__.'/admin-presets.php';
                self::previewAssets();
                AF_ATF_Admin_Presets::dispatch();
                break;
            case 'forums':
                require_once __DIR__.'/admin-forum-images.php';
                self::previewAssets();
                af_atf_forum_image_admin_dispatch();
                break;
            case 'header':
                self::previewAssets();
                echo af_adaptivethemeframework_frame_library();
                self::asset('admin.js');
                self::headerTab();
                break;
            case 'backgrounds':
                require_once __DIR__.'/admin-backgrounds.php';
                self::previewAssets();
                self::asset('background-layer.css');
                AF_ATF_Admin_Backgrounds::dispatch();
                break;
            default:
                self::generalTab();
        }
        echo '</div>';
    }

    public static function asset(string $file): void
    {
        $base = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/';
        $url = af_atf_header_escape($file === 'admin.css'
            ? af_asset_build_url('/'.$base.$file)
            : af_atf_style_url($base.$file).'?v='.AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
        echo str_ends_with($file, '.js') ? '<script src="'.$url.'" defer></script>' : '<link rel="stylesheet" href="'.$url.'">';
    }

    private static function previewAssets(): void
    {
        self::asset('ornaments.css');
        self::asset('surfaces/index.css');
        $font = 'inc/plugins/advancedfunctionality/addons/advancedfontawesome/assets/font-awesome-6/css/all.min.css';
        if (is_file(MYBB_ROOT.$font)) echo '<link rel="stylesheet" href="'.af_atf_header_escape(af_atf_style_url($font)).'">';
    }

    private static function saveSettings(array $values, string $tab): void
    {
        global $db;
        foreach ($values as $key => $value) {
            $db->update_query('settings', ['value'=>$db->escape_string((string)$value)], "name='".$db->escape_string($key)."'");
        }
        af_rebuild_and_reload_settings();
        flash_message('Настройки Adaptive Theme Framework сохранены.', 'success');
        admin_redirect(self::url($tab));
    }

    private static function generalTab(): void
    {
        global $mybb;
        $values = $mybb->settings;
        $definitions = af_adaptivethemeframework_page_setting_definitions();
        $toggles = [
            'af_atf_pin_first_post'=>['Закреплять первое сообщение','На последующих страницах темы.','0'],
            'af_atf_style_editor'=>['Редактор стиля','Показывать редактор во вкладке «Тема».','1'],
            'af_atf_style_accents'=>['Выбор пресетов','Разрешить пользователям выбирать акцент.','1'],
        ];
        if ($mybb->request_method === 'post') {
            verify_post_check($mybb->get_input('my_post_key'));
            foreach ($definitions as $key => $definition) $values[$key] = $mybb->get_input($key);
            foreach ($toggles as $key => $definition) $values[$key] = $mybb->get_input($key) === '1' ? '1' : '0';
            $geometry = af_adaptivethemeframework_validate_page_settings($values);
            $valid = true;
            foreach ($geometry as $key => $value) {
                if (!ctype_digit($values[$key]) || (int)$values[$key] !== $value) $valid = false;
            }
            if ($valid) {
                self::saveSettings($geometry + array_intersect_key($values, $toggles), 'general');
                return;
            }
            echo '<p class="error">Проверьте диапазоны и порядок контрольных ширин: узкая, мобильная, планшетная.</p>';
        }
        $form = new Form(self::url('general'), 'post');
        echo $form->generate_hidden_field('my_post_key', $mybb->post_code);
        echo '<div class="atf-acp-settings-grid"><div class="atf-acp-native">';
        $container = new FormContainer('Размеры страниц');
        foreach ($definitions as $key => [$label, $default, $min, $max]) {
            $container->output_row($label, $min.'–'.$max.' px',
                $form->generate_numeric_field($key, $values[$key] ?? $default, ['id'=>$key, 'min'=>$min, 'max'=>$max]), $key);
        }
        $container->end();
        echo '</div><div class="atf-acp-native">';
        $container = new FormContainer('Возможности оформления');
        foreach ($toggles as $key => [$label,$hint,$default]) {
            $container->output_row($label, $hint, $form->generate_yes_no_radio($key, $values[$key] ?? $default));
        }
        $container->end();
        echo '</div></div><div class="atf-acp-save">';
        $form->output_submit_wrapper([$form->generate_submit_button('Сохранить общие настройки')]);
        echo '</div>';
        $form->end();
    }

    private static function headerTab(): void
    {
        global $mybb;
        $header = af_atf_header_settings();
        $draft = $header;
        $errors = [];
        $audience = 'member';
        $action = $mybb->get_input('atf_header_action');
        if ($mybb->request_method === 'post' && in_array($action, ['save', 'preview'], true)) {
            verify_post_check($mybb->get_input('my_post_key'));
            $input = $mybb->get_input('atf_header', MyBB::INPUT_ARRAY);
            [$header, $errors] = af_atf_header_validate($input);
            $audience = $mybb->get_input('atf_header_audience') === 'guest' ? 'guest' : 'member';
            $draft = $errors ? array_replace(af_atf_header_defaults(), $input) : $header;
            if ($action === 'save' && !$errors) {
                self::saveSettings(['af_atf_header_config'=>json_encode($header,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)], 'header');
                return;
            }
        }
        self::renderHeaderSettings($draft, $header, $errors, $audience);
    }

    private static function renderHeaderSettings(array $draft, array $preview, array $errors, string $audience): void
    {
        global $mybb;
        $e = 'af_atf_header_escape';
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

        foreach ($errors as $error) echo '<p class="error">'.$e($error).'</p>';
        echo '<form id="atf-header-settings" class="atf-acp-header" method="post" action="'.$e(self::url('header')).'#atf-header-settings">'
            .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<div class="atf-acp-settings-grid"><fieldset class="af-acp-panel atf-acp-card"><legend>Основная информация</legend>';
        foreach (['title' => 'Название', 'subtitle' => 'Подзаголовок', 'description' => 'Описание'] as $key => $label) {
            echo '<p class="atf-acp-field"><label>'.$label.' <input class="textbox" type="text" name="atf_header['.$key.']" value="'.$e($value($draft, $key)).'"></label> '
                .$check('atf_header[show_'.$key.']', 'Показывать', $draft['show_'.$key]).'</p>';
        }
        echo '<p>'.$check('atf_header[show_logo]', 'Показывать логотип текущей темы MyBB', $draft['show_logo']).'</p></fieldset>'
            .'<fieldset class="af-acp-panel atf-acp-card"><legend>Приветственный блок</legend><p>'.$check('atf_header[show_welcome]', 'Показывать блок', $draft['show_welcome']).'</p>'
            .'<p class="atf-acp-field"><label>Заголовок <input class="textbox" type="text" name="atf_header[welcome_title]" value="'.$e($value($draft, 'welcome_title')).'"></label> '
            .$check('atf_header[show_welcome_title]', 'Показывать заголовок', $draft['show_welcome_title']).'</p>'
            .'<p class="atf-acp-field"><label>Текст<textarea class="textarea" name="atf_header[welcome_text]" rows="4" cols="60">'
            .$e($value($draft, 'welcome_text')).'</textarea></label></p></fieldset></div>';

        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Полезные ссылки</legend><p>'.$check('atf_header[show_links]', 'Показывать блок', $draft['show_links']).'</p>'
            .'<p>Откройте «Добавить ссылку», чтобы создать новую запись. Меньшее число в поле «Порядок» выводится раньше.</p>';
        $rows = is_array($draft['links'] ?? null) ? array_slice(array_values($draft['links']), 0, 25) : [];
        $rows[] = ['active' => true, 'order' => (string)(count($rows) * 10)];
        $last = array_key_last($rows);
        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;
            $prefix = 'atf_header[links]['.$index.']';
            $new = $index === $last;
            $title = $value($row, 'label') ?: 'Ссылка №'.($index + 1);
            echo '<details class="atf-acp-link"'.($new && $errors ? ' open' : '').'><summary>'
                .($new ? 'Добавить ссылку' : $e($title).' · Редактировать').'</summary><div class="atf-acp-fields">';

            foreach (['label' => 'Название', 'url' => 'URL', 'icon' => 'Font Awesome'] as $key => $label) {
                echo '<label>'.$label.' <input class="textbox" type="text" name="'.$prefix.'['.$key.']" value="'.$e($value($row, $key)).'"'
                    .($key === 'icon' ? ' placeholder="fa-solid fa-link"' : '').'></label> ';
            }
            echo '<label>Порядок <input class="textbox" type="number" min="0" max="9999" name="'.$prefix.'[order]" value="'.$e($value($row, 'order')).'"></label> '
                .'<label>Аудитория '.$select($prefix.'[audience]', af_atf_header_audiences(), $value($row, 'audience')).'</label> '
                .$check($prefix.'[active]', 'Активна', $row['active'] ?? false).' '
                .$check($prefix.'[new_tab]', 'Новая вкладка', $row['new_tab'] ?? false);
            if (!$new) {
                echo '<div class="atf-acp-actions"><button class="button" type="button" data-atf-move="-1">Выше</button>'
                    .'<button class="button" type="button" data-atf-move="1">Ниже</button>'
                    .'<button class="af-acp-danger" type="button" data-atf-delete hidden>Удалить</button><span>'
                    .$check($prefix.'[delete]', 'Удалить при сохранении', $row['delete'] ?? false).'</span></div>';
            }
            echo '</div></details>';
        }
        echo '</fieldset>';

        $positions = array_map(static fn(array $position): string => $position[0], af_atf_header_positions());
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Фоновое изображение шапки</legend>'
            .'<p>'.$check('atf_header[show_banner]', 'Показывать изображение', $draft['show_banner']).'</p>'
            .'<p class="atf-acp-banner-url"><label>URL изображения <input class="textbox" type="text" name="atf_header[banner_url]" value="'.$e($value($draft, 'banner_url')).'"></label>'
            .'<small>Пустое поле сохраняет штатный баннер. Допускается путь относительно форума или HTTP/HTTPS-адрес.</small></p>'
            .'<div class="atf-acp-fields"><label>Положение '.$select('atf_header[banner_position]', $positions, $value($draft, 'banner_position')).'</label> '
            .'<label>Масштаб '.$select('atf_header[banner_fit]', af_atf_header_fits(), $value($draft, 'banner_fit')).'</label> '
            .'<label>Затемнение, % <input class="textbox" type="number" min="0" max="100" name="atf_header[banner_shade]" value="'.$e($value($draft, 'banner_shade')).'"></label></div>'
            .'</fieldset><p><label>Предпросмотр для '
            .$select('atf_header_audience', ['member'=>'Авторизованных', 'guest'=>'Гостей'], $audience).'</label> '
            .'<button class="button" type="submit" name="atf_header_action" value="preview">Обновить предпросмотр</button> '
            .'<button class="af-acp-primary" type="submit" name="atf_header_action" value="save">Сохранить шапку</button></p></form>';

        echo '<section class="af-acp-panel atf-acp-card"><h3>Предпросмотр</h3>';
        $hidden = [];
        foreach ([
            ['show_title', 'title', 'название'], ['show_subtitle', 'subtitle', 'подзаголовок'],
            ['show_description', 'description', 'описание'], ['show_logo', null, 'логотип'],
            ['show_welcome', null, 'приветствие'], ['show_welcome_title', 'welcome_title', 'заголовок приветствия'],
            ['show_links', null, 'полезные ссылки'], ['show_banner', null, 'баннер'],
        ] as [$flag, $field, $label]) {
            if (!$preview[$flag] || ($field !== null && $preview[$field] === '')) $hidden[] = $label;
        }
        $policy = af_atf_style_policy();
        $tokens = af_atf_style_tokens($policy['presets'][$policy['defaults']['accent']]);
        echo '<p><strong>Предпросмотр шапки</strong> · '.($audience === 'guest' ? 'гости' : 'авторизованные пользователи').'</p>';
        if ($hidden) echo '<p>Скрыто: '.$e(implode(', ', $hidden)).'.</p>';
        $previewMarkup = af_atf_render_header($preview, $audience, true);
        if ($previewMarkup === '') {
            echo '<p>Для этой аудитории шапка пуста.</p></section>';
            return;
        }
        echo '<div class="af-acp-preview-surface atf-index" style="max-width:820px;margin:12px 0 0;--atf-color-page-subtle:#0b1422;'
            .'--atf-color-text:#dfe2ea;--atf-color-text-muted:#aab2c0;--atf-index-link:#39d5df;'
            .'--atf-color-border:#3a485b;--atf-index-heading:Georgia,serif;--atf-index-hero-height:108px;'
            .'--atf-index-ornate-corner:32px;--atf-index-ornate-crest:72px;color:var(--atf-color-text);'.$e($tokens).'">'
            .$previewMarkup.'</div></section>';
    }

}
