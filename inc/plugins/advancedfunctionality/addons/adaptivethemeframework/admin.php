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
        if ($mybb->request_method === 'post') {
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
        self::renderFrameSamples();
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
        global $mybb;
        $src = rtrim((string)$mybb->settings['bburl'], '/')
            .'/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/ornaments.css';
        echo '<link rel="stylesheet" href="'.htmlspecialchars_uni($src).'?v='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION).'">';
        echo af_adaptivethemeframework_frame_library();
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
