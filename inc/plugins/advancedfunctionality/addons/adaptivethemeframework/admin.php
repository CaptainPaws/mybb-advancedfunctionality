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
        global $mybb, $lang;
        af_sync_addon_languages(require __DIR__.'/manifest.php');
        af_load_addon_lang('adaptivethemeframework', true, explode('/', (string)($lang->language ?? ''), 2)[0]);
        $sections = [
            'general' => ['Общие', 'Геометрия страниц и доступность редактора стиля.', 'process'],
            'presets' => ['Цветовые пресеты', 'Палитры форума и предпросмотр компонентов.', 'platform'],
            'backgrounds' => ['Фоновые изображения', 'Текущая коллекция пользовательских фонов.', 'filesystem'],
            'diagnostics' => ['Диагностика', 'Состояние реестров оформления и кеша настроек.', 'diagnostics'],
            'forums' => ['Оформление форумов', 'Изображения и эффекты карточек форумов.', 'overview'],
            'families' => ['Визуальные семейства', 'Целостный предпросмотр композиции и временный предпросмотр на форуме.', 'platform'],
        ];
        $tab = $mybb->get_input('atf_tab');
        if ($tab === 'header' && af_is_addon_enabled('fastnews')) {
            admin_redirect('index.php?module=advancedfunctionality&af_view=fastnews&action=header');
            return;
        }
        if (!isset($sections[$tab])) $tab = 'general';
        if (in_array($tab, ['presets', 'backgrounds', 'diagnostics'], true)) {
            require_once __DIR__.'/admin-library-storage.php';
            self::asset('registry-admin.js');
        }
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
            case 'diagnostics':
                require_once __DIR__.'/admin-library-diagnostics.php';
                af_atf_admin_library_diagnostics();
                break;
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
            case 'families':
                require_once __DIR__.'/admin-visual-families.php';
                af_atf_admin_visual_families_dispatch();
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

    public static function previewAssets(): void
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
        if ($mybb->request_method === 'post' && $mybb->get_input('atf_action') === 'visual_family_default') {
            verify_post_check($mybb->get_input('my_post_key'));
            $family = $mybb->get_input('af_atf_visual_family_default');
            if (isset(af_atf_ready_visual_families()[$family])) {
                af_atf_ensure_visual_family_default_setting();
                self::saveSettings(['af_atf_visual_family_default'=>$family], 'general');
                return;
            }
            echo '<p class="error">'.htmlspecialchars_uni(af_atf_header_lang('visual_family_unavailable')).'</p>';
        } elseif ($mybb->request_method === 'post') {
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

        $familyForm = new Form(self::url('general'), 'post');
        echo $familyForm->generate_hidden_field('my_post_key', $mybb->post_code)
            .$familyForm->generate_hidden_field('atf_action', 'visual_family_default');
        $label = af_atf_header_lang('visual_family_default');
        $container = new FormContainer($label);
        $key = 'af_atf_visual_family_default';
        $options = array_map(static fn(array $family): string => $family['label'], af_atf_ready_visual_families());
        $container->output_row($label, af_atf_header_lang('visual_family_default_hint'),
            $familyForm->generate_select_box($key, $options, af_atf_default_visual_family(), ['id'=>$key]), $key);
        $container->end();
        $familyForm->output_submit_wrapper([$familyForm->generate_submit_button(af_atf_header_lang('visual_family_save'))]);
        $familyForm->end();
    }

}
