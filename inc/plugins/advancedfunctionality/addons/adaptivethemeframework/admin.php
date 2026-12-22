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
        global $mybb, $lang, $db;
        af_sync_addon_languages(require __DIR__.'/manifest.php');
        af_load_addon_lang('adaptivethemeframework', true, explode('/', (string)($lang->language ?? ''), 2)[0]);
        if ($mybb->get_input('atf_tab') === 'studio_package_download') {
            require_once __DIR__.'/src/Application/StudioV1.php';
            require_once __DIR__.'/src/Application/PackagePanel.php';
            try {
                \ATF\Application\PackagePanel::download($db,$mybb);
            } catch (Throwable $error) {
                echo AF_Admin_UI::e($lang->atf_studio_result_unavailable);
            }
            return;
        }
        if ($mybb->get_input('atf_tab') === 'studio_media') {
            require_once __DIR__.'/src/Application/StudioV1.php';
            if (!\ATF\Application\StudioV1::allowed('assets')) {
                echo AF_Admin_UI::e($lang->access_denied);
                return;
            }
            require_once __DIR__.'/src/Assets/Media.php';
            try {
                [$metadata, $bytes] = \ATF\Assets\Media::configured($db)->inspect(
                    $mybb->get_input('mediaId', MyBB::INPUT_INT), (int)$mybb->user['uid']);
                // SVG is displayed in image mode. Never insert its markup into ACP.
                $image = 'data:'.$metadata['mime'].';base64,'.base64_encode($bytes);
                echo '<figure>';
                if ($metadata['mime'] === 'image/svg+xml') {
                    echo '<label><input type="checkbox" id="atf-svg-dark"> '.AF_Admin_UI::e($lang->atf_studio_panel_expert_dark).'</label>'
                        .'<style>figure:has(#atf-svg-dark) img{background:#fff}'
                        .'figure:has(#atf-svg-dark:checked) img{background:#222}</style>';
                }
                echo '<img alt="" style="display:block;max-width:100%;max-height:480px" src="'
                    .AF_Admin_UI::e($image).'"><figcaption><pre>'.AF_Admin_UI::e(json_encode(
                        $metadata, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</pre></figcaption></figure>';
            } catch (Throwable $error) {
                echo AF_Admin_UI::e($lang->atf_media_unavailable);
            }
            return;
        }
        if ($mybb->get_input('atf_tab') === 'studio_v1') {
            require_once __DIR__.'/src/Application/StudioV1.php';
            $result = \ATF\Application\StudioV1::dispatch();
            if (isset($result['data']['package'])) {
                echo '<a class="af-acp-button" download="theme.atftheme" href="data:application/zip;base64,'
                    .AF_Admin_UI::e($result['data']['package']).'">'.AF_Admin_UI::e($lang->atf_studio_result_download).'</a>';
                unset($result['data']['package']);
            }
            try {
                $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                error_log('[ATF] '.$result['diagnosticId'].' studio_response '.$error::class);
                $result = ['ok'=>false, 'code'=>503, 'data'=>['reason'=>'atf.response_serialization'],
                    'diagnosticId'=>$result['diagnosticId']];
                $json = json_encode($result, JSON_THROW_ON_ERROR);
            }
            if (isset($result['data']['mediaId'])) {
                echo AF_Admin_UI::link(self::url('studio_media', ['mediaId' => (int)$result['data']['mediaId']]),
                    $lang->atf_media_inspect);
            }
            $params = [];
            $studioArea = $mybb->get_input('studio_area');
            if (in_array($studioArea, ['library','manage'], true)) $params['studio_area'] = $studioArea;
            $target = (int)($result['data']['draftId'] ?? $result['data']['snapshotId'] ?? $mybb->get_input('snapshot', MyBB::INPUT_INT));
            if ($target > 0) $params['snapshot'] = $target;
            if (!empty($result['data']['resourceId'])) $params['resource'] = (int)$result['data']['resourceId'];
            if (isset($params['resource'], $result['data']['revisionId'])) {
                $params['inspectRevision'] = (int)$result['data']['revisionId'];
            }
            if (isset($result['data']['packageJob'])) {
                $params['packageJob'] = (int)$result['data']['packageJob'];
                echo '<p>'.AF_Admin_UI::e($lang->atf_studio_queued).' #'.$params['packageJob'].'</p>';
            }
            if (isset($result['data']['backupIndexedJobs'])) {
                echo '<p>'.AF_Admin_UI::e($lang->atf_studio_queued).' · '.(int)$result['data']['backupIndexedJobs'].'</p>';
                if (!empty($result['data']['backupIndexAfter'])) $params['backupIndexAfter'] = (int)$result['data']['backupIndexAfter'];
            }
            $job = (int)($result['data']['operationId'] ?? 0);
            $build = $job && isset($result['data']['snapshotId']);
            if ($build) {
                $params['result'] = $job;
                echo '<p>'.AF_Admin_UI::e($lang->atf_studio_queued).' #'.$job.'</p>';
            } elseif (!$result['ok']) {
                $message = match ($result['code']) {
                    403=>$lang->atf_studio_result_denied,
                    409=>$lang->atf_studio_result_conflict,
                    422=>$lang->atf_studio_result_input,
                    503=>$lang->atf_studio_result_unavailable,
                    default=>$lang->atf_studio_result_revision,
                };
                echo '<p role="alert">'.AF_Admin_UI::e($result['data']['message'] ?? $message).'</p>';
                if ($result['code'] === 503 && \ATF\Application\StudioV1::allowed('security')) {
                    echo AF_Admin_UI::link(self::url('studio_diagnostics'), $lang->atf_studio_diagnostics);
                }
            }
            echo AF_Admin_UI::link(self::url('studio', $params).($build ? '#atf-studio-builds' : ''), $build ? $lang->atf_studio_result_build :
                (isset($result['data']['draftId']) ? $lang->atf_studio_result_draft : $lang->atf_studio_result_back), true);
            if ($mybb->get_input('atf_response') === 'base64') {
                // Keep AJAX payloads opaque to HTML entity decoding and page formatting.
                echo '<pre data-atf-response="base64" hidden>'.base64_encode($json).'</pre>';
            } else {
                echo '<pre data-atf-response>'.htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</pre>';
            }
            return;
        }
        $sections = [
            'general' => ['Общие', 'Геометрия страниц и доступность редактора стиля.', 'process'],
            'presets' => ['Цветовые пресеты', 'Палитры форума и предпросмотр компонентов.', 'platform'],
            'backgrounds' => ['Фоновые изображения', 'Текущая коллекция пользовательских фонов.', 'filesystem'],
            'diagnostics' => ['Диагностика', 'Состояние реестров оформления и кеша настроек.', 'diagnostics'],
            'forums' => ['Оформление форумов', 'Изображения и эффекты карточек форумов.', 'overview'],
            'families' => [af_atf_header_lang('visual_family_preview_tab'), af_atf_header_lang('visual_family_preview_hint'), 'platform'],
        ];
        require_once __DIR__.'/src/Application/StudioV1.php';
        if (!function_exists('advancedfunctionality_admin_permissions')
            || empty(advancedfunctionality_admin_permissions()['permissions']['atf_studio_view'])) {
            echo '<p role="alert">'.AF_Admin_UI::e($lang->atf_studio_permission_missing).'</p>';
        } elseif (!\ATF\Application\StudioV1::enabled('studio_enabled')) {
            echo '<p>'.AF_Admin_UI::e($lang->atf_studio_disabled).'</p>';
        } elseif (\ATF\Application\StudioV1::allowed('view')) {
            $sections['studio'] = [$lang->atf_studio_title, $lang->atf_studio_workspace_hint, 'platform'];
        } else {
            echo '<p>'.AF_Admin_UI::e($lang->atf_studio_access_hint).'</p>';
        }
        if (\ATF\Application\StudioV1::allowed('security')) {
            $sections['studio_diagnostics'] = [$lang->atf_studio_diagnostics, $lang->atf_studio_diagnostics_hint, 'diagnostics'];
        }
        if (\ATF\Application\StudioV1::allowed('assets')) {
            $sections['studio_fonts'] = [$lang->atf_fonts_title, $lang->atf_fonts_hint, 'filesystem'];
        }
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
            case 'studio':
                require_once __DIR__.'/src/Application/Workspace.php';
                try {
                    \ATF\Application\Workspace::render($db, $mybb);
                } catch (Throwable $error) {
                    echo '<p role="alert">'.AF_Admin_UI::e($lang->atf_studio_load_error).'</p>';
                }
                break;
            case 'studio_diagnostics':
                self::asset('studio-workspace.css');
                require_once __DIR__.'/src/Application/Diagnostics.php';
                \ATF\Application\Diagnostics::render($db, $mybb);
                break;
            case 'studio_fonts':
                require_once __DIR__.'/src/Assets/EditorFonts.php';
                $page = max(1, $mybb->get_input('page', MyBB::INPUT_INT));
                try {
                    $fonts = \ATF\Assets\EditorFonts::listing($page, $mybb->get_input('fontId'));
                } catch (Throwable $error) {
                    echo AF_Admin_UI::e($lang->atf_fonts_error);
                    break;
                }
                if (!$fonts['items']) {
                    echo AF_Admin_UI::e($lang->atf_fonts_empty);
                    break;
                }
                require_once MYBB_ADMIN_DIR.'inc/class_table.php';
                $table = new Table();
                foreach ([$lang->atf_fonts_family, $lang->atf_fonts_file, $lang->atf_fonts_face,
                    $lang->atf_fonts_header, $lang->atf_fonts_coverage, 'ID'] as $heading) {
                    $table->construct_header(AF_Admin_UI::e($heading));
                }
                foreach ($fonts['items'] as $item) {
                    $table->construct_cell(AF_Admin_UI::e($item['family']));
                    $table->construct_cell(AF_Admin_UI::e($item['file']));
                    $table->construct_cell(AF_Admin_UI::e($item['weight'].' '.$item['style']));
                    $table->construct_cell(AF_Admin_UI::badge($item['header']
                        ? $lang->atf_fonts_match : $lang->atf_fonts_invalid));
                    $inspect = self::url($tab, ['page' => $page, 'fontId' => $item['id']]);
                    $coverage = AF_Admin_UI::link($inspect, $lang->atf_fonts_inspect);
                    if ($mybb->get_input('fontId') === $item['id']) {
                        require_once __DIR__.'/src/Assets/FontCoverage.php';
                        try {
                            $result = \ATF\Assets\FontCoverage::inspect($item['id']);
                            $coverage = AF_Admin_UI::e($lang->atf_fonts_unknown);
                            if ($result['status'] === 'inspected') {
                                $coverage = AF_Admin_UI::e($lang->atf_fonts_missing);
                                foreach ($result['missing'] as $locale => $letters) {
                                    $codes = array_map(static fn($n) => sprintf('U+%04X', $n), $letters);
                                    $coverage .= '<br>'.strtoupper($locale).' ('.count($codes).') '.implode(' ', $codes);
                                }
                            }
                        } catch (Throwable $error) {
                            $coverage = AF_Admin_UI::e($lang->atf_fonts_unknown);
                        }
                    }
                    $table->construct_cell($coverage);
                    $table->construct_cell('<code>'.wordwrap($item['id'], 16, '<wbr>', true).'</code>');
                    $table->construct_row();
                }
                $table->output(AF_Admin_UI::e($lang->atf_fonts_title));
                if ($page > 1) echo AF_Admin_UI::link(self::url($tab, ['page' => $page - 1]), $lang->atf_fonts_previous);
                if ($page * 50 < $fonts['total']) echo AF_Admin_UI::link(self::url($tab, ['page' => $page + 1]), $lang->atf_fonts_next);
                break;
            case 'diagnostics':
                require_once __DIR__.'/admin-library-diagnostics.php';
                af_atf_admin_library_diagnostics();
                break;
            case 'presets':
                require_once __DIR__.'/admin-presets.php';
                self::previewAssets();
                self::asset('surfaces/header.css');
                AF_ATF_Admin_Presets::dispatch();
                break;
            case 'forums':
                require_once __DIR__.'/admin-forum-images.php';
                self::previewAssets();
                af_atf_forum_image_admin_dispatch();
                break;
            case 'families':
                self::asset('family-cards.css');
                require_once __DIR__.'/admin-visual-families.php';
                af_atf_admin_visual_families_dispatch();
                break;
            case 'backgrounds':
                require_once __DIR__.'/admin-backgrounds.php';
                self::previewAssets();
                self::asset('background-layer.css');
                self::asset('surfaces/header.css');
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
        $url = af_atf_header_escape(in_array($file, ['admin.css', 'studio-workspace.css', 'studio-workspace.js'], true)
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

}
