<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

/** Validated ACP editor, using the existing AF admin controller dispatcher. */
class AF_Admin_Adaptivethemeframework
{
    public static function dispatch(string $action = ''): void
    {
        global $mybb, $db;
        af_adaptivethemeframework_ensure_page_settings();
        $definitions = af_adaptivethemeframework_page_setting_definitions();
        $values = (array)$mybb->settings;
        $pinFirstPost = (string)($values['af_atf_pin_first_post'] ?? '0');
        $error = '';
        $styleDefinitions = af_atf_style_setting_definitions();
        $style = [];
        foreach ($styleDefinitions as $key => $definition) {
            $style[$key] = $mybb->settings[$key] ?? $definition[3];
        }
        $header = af_atf_header_settings();
        $headerDraft = $header;
        $headerErrors = [];
        $previewAudience = 'member';
        $headerAction = $mybb->get_input('atf_header_action');
        if ($mybb->request_method === 'post' && in_array($headerAction, ['save', 'preview'], true)) {
            verify_post_check($mybb->get_input('my_post_key'));
            $input = $mybb->get_input('atf_header', MyBB::INPUT_ARRAY);
            [$header, $headerErrors] = af_atf_header_validate($input);
            $previewAudience = $mybb->get_input('atf_header_audience') === 'guest' ? 'guest' : 'member';
            $headerDraft = $headerErrors ? array_replace(af_atf_header_defaults(), $input) : $header;
            if ($headerAction === 'save' && !$headerErrors) {
                $json = json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                $db->update_query('settings', ['value' => $db->escape_string($json)], "name='af_atf_header_config'");
                af_rebuild_and_reload_settings();
                flash_message('Настройки шапки форума сохранены.', 'success');
                admin_redirect('index.php?module=advancedfunctionality&af_view=adaptivethemeframework#atf-header-settings');
                return;
            }
        } elseif ($mybb->request_method === 'post') {
            verify_post_check($mybb->get_input('my_post_key'));
            $values = [];
            foreach ($definitions as $key => $definition) $values[$key] = $mybb->get_input($key);
            $validated = af_adaptivethemeframework_validate_page_settings($values);
            foreach ($values as $key => $raw) {
                if (!preg_match('/^\d+$/D', (string)$raw) || (int)$raw !== $validated[$key]) {
                    $error = 'Проверьте диапазоны значений и порядок narrow < mobile < tablet.';
                    break;
                }
            }
            $pinFirstPost = $mybb->get_input('af_atf_pin_first_post') === '1' ? '1' : '0';
            foreach ($styleDefinitions as $key => [, , $type]) {
                $raw = trim($mybb->get_input($key));
                $style[$key] = $type === 'yesno' ? ($raw === '1' ? '1' : '0') : $raw;
            }
            $requested = $mybb->get_input('atf_available_presets', MyBB::INPUT_ARRAY);
            $selected = array_intersect(array_keys(af_atf_style_presets()), array_filter($requested, 'is_string'));
            $style['af_atf_style_presets'] = implode(',', $selected);
            [$backgrounds, $invalidLines] = af_atf_style_backgrounds($style['af_atf_style_collection']);
            $defaultBackground = $style['af_atf_style_default_background'];
            if ($invalidLines) {
                $error .= ' Проверьте строки коллекции фонов: '.implode(', ', $invalidLines).'.';
            } elseif ($defaultBackground !== 'default' && !isset($backgrounds[$defaultBackground])
                && !($defaultBackground === 'none' && $style['af_atf_style_no_background'] === '1')) {
                $error .= ' Фон по умолчанию должен быть доступен в коллекции.';
            }
            if (!$selected || !in_array($style['af_atf_style_default_accent'], $selected, true)) {
                $error .= ' Пресет по умолчанию должен входить в список разрешённых.';
            }
            if ($error === '') {
                foreach ($validated as $key => $value) {
                    $db->update_query('settings', ['value' => (string)$value], "name='" . $db->escape_string($key) . "'");
                }
                $db->update_query('settings', ['value' => $pinFirstPost], "name='af_atf_pin_first_post'");
                foreach ($style as $key => $value) {
                    $db->update_query('settings', ['value' => $db->escape_string($value)], "name='" . $db->escape_string($key) . "'");
                }
                af_rebuild_and_reload_settings();
                flash_message('Настройки Adaptive Theme Framework сохранены.', 'success');
                admin_redirect('index.php?module=advancedfunctionality&af_view=adaptivethemeframework');
                return;
            }
        }
        echo '<h2>Adaptive Theme Framework</h2>';
        if ($error !== '') echo '<p class="error">' . htmlspecialchars_uni($error) . '</p>';
        echo '<form method="post" action="index.php?module=advancedfunctionality&amp;af_view=adaptivethemeframework">';
        echo '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '">';
        echo '<p>Все значения в px. narrow &lt; mobile &lt; tablet.</p>';
        foreach ($definitions as $key => [$title, $default, $min, $max]) {
            echo '<p><label>' . htmlspecialchars_uni($title) . ' <input type="number" required name="' . $key . '" min="' . $min . '" max="' . $max . '" value="' . htmlspecialchars_uni((string)($values[$key] ?? $default)) . '"></label> (' . $min . '–' . $max . 'px)</p>';
        }
        echo '<p><label>Закреплять первый пост на всех страницах темы <select name="af_atf_pin_first_post">'
            . '<option value="0"' . ($pinFirstPost === '0' ? ' selected' : '') . '>Нет</option>'
            . '<option value="1"' . ($pinFirstPost === '1' ? ' selected' : '') . '>Да</option>'
            . '</select></label></p>';
        self::renderStyleSettings($style, $styleDefinitions);
        echo '<button type="submit">Сохранить</button></form>';
        $assets = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/';
        foreach (['ornaments.css', 'surfaces/index.css'] as $file) {
            echo '<link rel="stylesheet" href="'.htmlspecialchars_uni(af_atf_header_absolute_url($assets.$file))
                .'?v='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION).'">';
        }
        $font = 'inc/plugins/advancedfunctionality/addons/advancedfontawesome/assets/font-awesome-6/css/all.min.css';
        if (is_file(MYBB_ROOT.$font)) {
            echo '<link rel="stylesheet" href="'.htmlspecialchars_uni(af_atf_header_absolute_url($font)).'">';
        }
        echo af_adaptivethemeframework_frame_library();
        self::renderHeaderSettings($headerDraft, $header, $headerErrors, $previewAudience);
        self::renderFrameSamples();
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

        echo '<h3 id="atf-header-settings">Шапка форума</h3>';
        foreach ($errors as $error) echo '<p class="error">'.$e($error).'</p>';
        echo '<form method="post" action="index.php?module=advancedfunctionality&amp;af_view=adaptivethemeframework#atf-header-settings">'
            .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<fieldset><legend>Основной блок</legend>';
        foreach (['title' => 'Название', 'subtitle' => 'Подзаголовок', 'description' => 'Описание'] as $key => $label) {
            echo '<p><label>'.$label.' <input type="text" name="atf_header['.$key.']" value="'.$e($value($draft, $key)).'"></label> '
                .$check('atf_header[show_'.$key.']', 'Показывать', $draft['show_'.$key]).'</p>';
        }
        echo '<p>'.$check('atf_header[show_logo]', 'Показывать логотип текущей темы MyBB', $draft['show_logo']).'</p></fieldset>'
            .'<fieldset><legend>Приветствие</legend><p>'.$check('atf_header[show_welcome]', 'Показывать блок', $draft['show_welcome']).'</p>'
            .'<p><label>Заголовок <input type="text" name="atf_header[welcome_title]" value="'.$e($value($draft, 'welcome_title')).'"></label> '
            .$check('atf_header[show_welcome_title]', 'Показывать заголовок', $draft['show_welcome_title']).'</p>'
            .'<p><label>Текст<br><textarea name="atf_header[welcome_text]" rows="4" cols="60">'
            .$e($value($draft, 'welcome_text')).'</textarea></label></p></fieldset>';

        echo '<fieldset><legend>Полезные ссылки</legend><p>'.$check('atf_header[show_links]', 'Показывать блок', $draft['show_links']).'</p>'
            .'<p>Заполните строку «Новая ссылка», чтобы добавить ссылку. Меньшее число в поле «Порядок» выводится раньше.</p>';
        $rows = is_array($draft['links'] ?? null) ? array_slice(array_values($draft['links']), 0, 25) : [];
        $rows[] = ['active' => true, 'order' => (string)(count($rows) * 10)];
        $last = array_key_last($rows);
        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;
            $prefix = 'atf_header[links]['.$index.']';
            echo '<fieldset><legend>'.($index === $last ? 'Новая ссылка' : 'Ссылка №'.($index + 1)).'</legend>';
            foreach (['label' => 'Название', 'url' => 'URL', 'icon' => 'Font Awesome'] as $key => $label) {
                echo '<label>'.$label.' <input type="text" name="'.$prefix.'['.$key.']" value="'.$e($value($row, $key)).'"'
                    .($key === 'icon' ? ' placeholder="fa-solid fa-link"' : '').'></label> ';
            }
            echo '<label>Порядок <input type="number" min="0" max="9999" name="'.$prefix.'[order]" value="'.$e($value($row, 'order')).'"></label> '
                .'<label>Аудитория '.$select($prefix.'[audience]', af_atf_header_audiences(), $value($row, 'audience')).'</label> '
                .$check($prefix.'[active]', 'Активна', $row['active'] ?? false).' '
                .$check($prefix.'[new_tab]', 'Новая вкладка', $row['new_tab'] ?? false);
            if ($index !== $last) echo ' '.$check($prefix.'[delete]', 'Удалить', $row['delete'] ?? false);
            echo '</fieldset>';
        }
        echo '</fieldset>';

        $positions = array_map(static fn(array $position): string => $position[0], af_atf_header_positions());
        echo '<fieldset><legend>Фоновое изображение шапки</legend>'
            .'<p>'.$check('atf_header[show_banner]', 'Показывать изображение', $draft['show_banner']).'</p>'
            .'<p><label>URL изображения <input type="text" name="atf_header[banner_url]" value="'.$e($value($draft, 'banner_url')).'"></label>'
            .'<br><small>Пустое поле сохраняет штатный баннер. Допускается путь относительно форума или HTTP/HTTPS-адрес.</small></p>'
            .'<p><label>Положение '.$select('atf_header[banner_position]', $positions, $value($draft, 'banner_position')).'</label> '
            .'<label>Масштаб '.$select('atf_header[banner_fit]', af_atf_header_fits(), $value($draft, 'banner_fit')).'</label> '
            .'<label>Затемнение, % <input type="number" min="0" max="100" name="atf_header[banner_shade]" value="'.$e($value($draft, 'banner_shade')).'"></label></p>'
            .'</fieldset><p><label>Предпросмотр для '
            .$select('atf_header_audience', ['member'=>'Авторизованных', 'guest'=>'Гостей'], $audience).'</label> '
            .'<button type="submit" name="atf_header_action" value="preview">Обновить предпросмотр</button> '
            .'<button type="submit" name="atf_header_action" value="save">Сохранить шапку</button></p></form>';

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
            echo '<p>Для этой аудитории шапка пуста.</p>';
            return;
        }
        echo '<div class="atf-index" style="max-width:820px;margin:24px 0;--atf-color-page-subtle:#0b1422;'
            .'--atf-color-text:#dfe2ea;--atf-color-text-muted:#aab2c0;--atf-index-link:#39d5df;'
            .'--atf-color-border:#3a485b;--atf-index-heading:Georgia,serif;--atf-index-hero-height:108px;'
            .'--atf-index-ornate-corner:32px;--atf-index-ornate-crest:72px;color:var(--atf-color-text);'.$e($tokens).'">'
            .$previewMarkup.'</div>';
    }

    private static function renderStyleSettings(array $style, array $definitions): void
    {
        echo '<fieldset><legend>Редактор стиля</legend>';
        $presets = af_atf_style_presets();
        foreach ($definitions as $key => [$title, $description, $type]) {
            if ($key === 'af_atf_style_presets') {
                $enabled = explode(',', $style[$key]);
                echo '<fieldset><legend>'.$title.'</legend>';
                foreach ($presets as $id => [$label]) {
                    echo '<label><input type="checkbox" name="atf_available_presets[]" value="'.$id.'"'
                        .(in_array($id, $enabled, true) ? ' checked' : '').'> '.$label.'</label> ';
                }
                echo '</fieldset>';
                continue;
            }
            $value = htmlspecialchars_uni($style[$key]);
            echo '<p><label>'.$title.' ';
            if ($type === 'yesno') {
                echo '<input type="checkbox" name="'.$key.'" value="1"'.($value === '1' ? ' checked' : '').'>';
            } elseif ($type === 'textarea') {
                echo '<br><textarea name="'.$key.'" rows="6" cols="65">'.$value.'</textarea>';
            } elseif ($key === 'af_atf_style_default_accent') {
                echo '<select name="'.$key.'">';
                foreach ($presets as $id => [$label]) {
                    echo '<option value="'.$id.'"'.($value === $id ? ' selected' : '').'>'.$label.'</option>';
                }
                echo '</select>';
            } else {
                echo '<input type="text" name="'.$key.'" value="'.$value.'" required>';
            }
            echo '</label><br><small>'.$description.'</small></p>';
        }
        echo '</fieldset>';
    }

    /** Existing ACP route hosts the actual production sprite and frame styles. */
    private static function renderFrameSamples(): void
    {
        echo <<<'HTML'
<style>
  .atf-frame-samples { display:grid; gap:24px; margin-block:20px; }
  .atf-frame-samples figure { margin:0; }
  .atf-frame-samples figcaption { margin-bottom:16px; }
  .atf-frame-sample { position:relative; box-sizing:border-box; width:min(100%,var(--sample-width));
    min-height:var(--sample-height); display:grid; place-items:center;
    background:#0b1422; color:#dfe2ea; }
  .atf-frame-sample-palettes { display:flex; flex-wrap:wrap; gap:20px; }
  .atf-frame-sample-palettes > figure { flex:1 1 170px; }
</style>
<details><summary>Образцы SVG-рамок WARP</summary><div class="atf-frame-samples">
HTML;
        foreach ([
            ['ornate', 'Шапка', 640, 118],
            ['pun', 'Контейнер форумов', 640, 100],
            ['statistics', 'Статистика', 540, 90],
            ['card', 'Карточка форума', 390, 68],
            ['navigation', 'Боковая навигация', 72, 156],
            ['icon', 'Медальон иконки', 48, 48],
            ['separator', 'Сепаратор', 300, 12],
            ['insert', 'Световая вставка', 150, 36],
        ] as [$variant, $label, $width, $height]) {
            echo '<figure><figcaption>'.$label.'</figcaption><div class="atf-frame-sample" style="--sample-width:'
                .$width.'px;--sample-height:'.$height.'px">'.af_adaptivethemeframework_frame($variant)
                .($variant === 'icon' ? af_adaptivethemeframework_frame_icon('star') : '').'</div></figure>';
        }

        echo '<div class="atf-frame-sample-palettes">';
        $presets = af_atf_style_policy()['presets'];
        foreach (['astral', 'water', 'fire'] as $id) {
            $preset = $presets[$id];
            echo '<figure><figcaption>'.$preset['label'].'</figcaption><div class="atf-frame-sample" '
                .'style="--sample-width:220px;--sample-height:56px;'.af_atf_style_tokens($preset).'">'
                .af_adaptivethemeframework_frame('gem').'</div></figure>';
        }
        echo '</div>';
        echo '</div></details>';
    }
}
