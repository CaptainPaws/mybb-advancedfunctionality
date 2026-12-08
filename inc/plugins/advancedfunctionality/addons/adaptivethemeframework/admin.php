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
            if ($error === '') {
                foreach ($validated as $key => $value) {
                    $db->update_query('settings', ['value' => (string)$value], "name='" . $db->escape_string($key) . "'");
                }
                $db->update_query('settings', ['value' => $pinFirstPost], "name='af_atf_pin_first_post'");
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
        echo '<button type="submit">Сохранить</button></form>';
        self::renderFrameSamples();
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
  .atf-frame-samples { display:grid; gap:16px; margin-block:20px; }
  .atf-frame-samples article { position:relative; box-sizing:border-box; width:min(100%,var(--sample-width, 640px));
    min-height:var(--sample-height, 90px); display:grid; place-items:center; padding:8px;
    background:#0b1422; color:#dfe2ea; }
</style>
<details><summary>Образцы SVG-рамок WARP</summary><div class="atf-frame-samples">
HTML;
        foreach ([
            ['ornate', 640, 118, '#a56ae0'],
            ['standard', 410, 82, '#39d5df'],
            ['compact', 220, 45, '#b78567'],
            ['category', 500, 34, '#a56ae0'],
            ['navigation', 70, 156, '#39d5df'],
            ['icon', 48, 48, '#a56ae0'],
            ['separator', 285, 32, '#b78567'],
        ] as [$variant, $width, $height, $accent]) {
            echo '<div><p><code>'.$variant.'</code></p><article style="--sample-width:'.$width.'px;--sample-height:'
                .$height.'px;--atf-color-accent:'.$accent.'">'.af_adaptivethemeframework_frame($variant)
                .($variant === 'icon' ? af_adaptivethemeframework_frame_icon('star') : '').'</article></div>';
        }
        echo '</div></details>';
    }
}
