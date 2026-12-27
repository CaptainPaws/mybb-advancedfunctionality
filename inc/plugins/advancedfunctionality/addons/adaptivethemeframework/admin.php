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

    private static function languages(): void
    {
        global $lang;
        af_sync_addon_languages(require __DIR__.'/manifest.php');
        af_load_addon_lang('adaptivethemeframework', true, explode('/', (string)($lang->language ?? ''), 2)[0]);
    }

    /** Called before the ACP prints its layout, through the existing controller. */
    public static function studioResponse(): never
    {
        global $mybb, $lang;
        self::languages();
        require_once __DIR__.'/src/Application/StudioV1.php';
        require_once __DIR__.'/src/Application/Diagnostics.php';
        $base64 = $mybb->get_input('atf_response') === 'base64';
        if ($base64) ob_start();
        try {
            if (\ATF\Application\StudioV1::allowed('view')) {
                \ATF\Components\VisualContract::loadStudioOwners();
            }
            $result = \ATF\Application\StudioV1::dispatch();
        } catch (Throwable $error) {
            $fault = \ATF\Application\Diagnostics::workspaceFault('request',$error);
            $result = ['ok'=>false,'code'=>503,'data'=>$fault,'diagnosticId'=>$fault['diagnosticId']];
        } finally {
            if ($base64 && trim((string)ob_get_clean()) !== '') {
                error_log('[ATF] '.$result['diagnosticId'].' studio_response unexpected_output');
            }
        }
        if ($mybb->request_method === 'get' && $mybb->get_input('studio_action') === 'asset.thumbnail'
            && $mybb->get_input('image') === '1') {
            $data = $result['data']['image'] ?? '';
            if (!$result['ok'] || !preg_match('~^data:(image/(?:png|jpeg|webp|avif|svg\+xml));base64,~',$data,$mime)) {
                http_response_code($result['ok'] ? 404 : $result['code']);
                exit;
            }
            $GLOBALS['af_disable_pre_output'] = true;
            header('Content-Type: '.$mime[1]);
            header('Cache-Control: private, no-store');
            header('Content-Security-Policy: sandbox; default-src \'none\'');
            header('Cross-Origin-Resource-Policy: same-origin');
            header('X-Content-Type-Options: nosniff');
            echo base64_decode(substr($data, strlen($mime[0])),true);
            exit;
        }
        $ajax = $mybb->get_input('atf_response') === 'base64';
        if ($ajax) {
            try {
                $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                error_log('[ATF] '.$result['diagnosticId'].' studio_response '.$error::class);
                $json = json_encode(['ok'=>false, 'code'=>503, 'data'=>['reason'=>'atf.response_serialization'],
                    'diagnosticId'=>$result['diagnosticId']], JSON_THROW_ON_ERROR);
            }
            $typed = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/vnd.atf.studio+base64';
            header('Content-Type: '.($typed ? 'application/vnd.atf.studio+base64' : 'text/html; charset=UTF-8'));
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            $encoded = base64_encode($json);
            echo $typed ? $encoded : '<pre data-atf-response="base64" hidden>'.$encoded.'</pre>';
            exit;
        }

        $data = $result['data'] ?? [];
        $action = $mybb->get_input('studio_action');
        $area = $mybb->get_input('studio_area');
        $params = in_array($area, ['families','library','manage'], true) ? ['studio_area'=>$area] : [];
        foreach (['resource','collectionId','resourceType','resource_group','library_view','manage_view','reviewFamily','pickType','resourceView','resourceSort','resourceState','search','tag','compatibleOnly','resourceBefore','decorRole'] as $key) {
            $value = $mybb->get_input($key);
            if ($value !== '') $params[$key] = $value;
        }
        if (!empty($data['deleted']) && $action === 'asset.delete') unset($params['resource']);
        $svgCard = $mybb->get_input('media_context') === 'svg';
        if (!$result['ok'] && ($svgCard || ($params['library_view'] ?? '') === 'svg_studio')) {
            $media = $mybb->get_input('mediaId', MyBB::INPUT_INT);
            if ($media > 0) $params['mediaId'] = $media;
        }
        $snapshot = (int)($data['draftId'] ?? $data['snapshotId'] ?? $mybb->get_input('snapshot', MyBB::INPUT_INT));
        if ($snapshot > 0) $params['snapshot'] = $snapshot;
        foreach (['resourceId'=>'resource','collectionId'=>'collectionId','revisionId'=>'inspectRevision',
            'packageJob'=>'packageJob','backupIndexAfter'=>'backupIndexAfter','mediaId'=>'mediaId'] as $key=>$param) {
            if (!empty($data[$key])) $params[$param] = (int)$data[$key];
        }
        $mediaEditor = $svgCard || ($mybb->get_input('media_context') === 'resource' && $action === 'media.submit');
        if ($mediaEditor && empty($params['resource'])) {
            $newType = $mybb->get_input('resource_new');
            if ($newType !== '') $params['resource_new'] = $newType;
        }
        if (str_starts_with($action, 'files.')) {
            $params['fileFolder'] = (int)($data['fileFolder'] ?? $mybb->get_input('fileFolder', MyBB::INPUT_INT));
            $entry = $mybb->get_input('fileEntry', MyBB::INPUT_INT);
            if ($entry > 0 && $action !== 'files.cancel') $params['fileEntry'] = $entry;
        }
        $job = (int)($data['operationId'] ?? 0);
        if ($job && isset($data['snapshotId'])) $params['result'] = $job;
        if (in_array($action,['script.grant','script.revoke'],true) && $mybb->get_input('operationId',MyBB::INPUT_INT) > 0) {
            $params['result'] = $mybb->get_input('operationId',MyBB::INPUT_INT);
        }
        $message = $result['ok'] ? ($data['validationMessage'] ?? $lang->atf_studio_result_done) : ($data['message'] ?? match ($result['code']) {
            403=>$lang->atf_studio_result_denied,
            409=>$lang->atf_studio_result_conflict,
            422=>$lang->atf_studio_result_input,
            503=>$lang->atf_studio_result_unavailable,
            default=>$lang->atf_studio_result_revision,
        });
        if ($result['ok'] && ($job || !empty($data['packageJob']) || isset($data['backupIndexedJobs']))) {
            $message = $lang->atf_studio_queued;
        }
        // Preserve the downloadable response for existing synchronous package exports.
        if (isset($data['package'])) {
            global $page;
            $page->output_header($lang->atf_studio_title);
            echo '<a class="af-acp-button" download="theme.atftheme" href="data:application/zip;base64,'
                .AF_Admin_UI::e($data['package']).'">'.AF_Admin_UI::e($lang->atf_studio_result_download).'</a>';
            echo AF_Admin_UI::link(self::url('studio', $params), $lang->atf_studio_result_back);
            $page->output_footer();
            exit;
        }

        $retry = [];
        if (!$result['ok'] && $result['code'] !== 403 && $mybb->request_method === 'post') {
            if (in_array($action, ['families.create','families.clone','families.inherit'], true)) {
                $params['create'] = $action === 'families.create' ? 'base' : 'copy';
            }
            if ($action === 'asset.create' && $mybb->get_input('resource_new') !== '') {
                $params['resource_new'] = $mybb->get_input('resource_new');
            }
            // Keep bounded form data in the current ACP session, never in redirect URLs.
            $fields = $_POST;
            unset($fields['my_post_key'], $fields['studio_action'], $fields['atf_response'], $fields['svgSource']);
            if (strlen(serialize($fields)) <= 24576) $retry = $fields;
        }
        update_admin_session('atf_studio_feedback', ['message'=>$message, 'result'=>$result['code'],
            'reason'=>$data['reason'] ?? '', 'diagnosticId'=>$result['diagnosticId'], 'retry'=>$retry, 'action'=>$action, 'fileReports'=>$data['fileReports'] ?? []]);
        if (str_starts_with($action, 'collection.') && !empty($params['collectionId']) && empty($params['resource'])) {
            $params['library_view'] = 'collections';
        }
        $url = !empty($data['mediaId']) && $result['ok'] && !$mediaEditor && !in_array(($params['library_view'] ?? ''),['upload','svg_studio'],true)
            ? self::url('studio_media', ['mediaId'=>(int)$data['mediaId']])
            : self::url('studio', $params).(isset($params['result']) ? '#atf-studio-builds' : '');
        header('Location: '.$url, true, 303);
        exit;
    }

    public static function feedback(): array
    {
        global $admin_session, $lang;
        $feedback = $admin_session['data']['atf_studio_feedback'] ?? null;
        if (!is_array($feedback)) return [];
        update_admin_session('atf_studio_feedback', null);
        $ok = $feedback['result'] === 200;
        echo '<p role="'.($ok ? 'status' : 'alert').'">'.AF_Admin_UI::e($feedback['message']).'</p>';
        if (!empty($feedback['fileReports'])) {
            require_once __DIR__.'/src/Application/StudioText.php';
            echo '<ul>';
            foreach ($feedback['fileReports'] as [$name,$label]) {
                echo '<li>'.AF_Admin_UI::e($name).' · '.\ATF\Application\StudioText::label($label).'</li>';
            }
            echo '</ul>';
        }
        if (!$ok) {
            echo '<details><summary>'.AF_Admin_UI::e($lang->atf_studio_workspace_tech).'</summary><p>'
                .AF_Admin_UI::e(implode(' · ', [$feedback['result'], $feedback['reason'], $feedback['diagnosticId']])).'</p></details>';
        }
        return $feedback;
    }

    public static function studioPackageDownload(): never
    {
        global $mybb, $lang, $db;
        $GLOBALS['af_disable_pre_output'] = true;
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($mybb->request_method !== 'get') {
            header('Allow: GET');
            http_response_code(405);
            exit;
        }
        self::languages();
        require_once __DIR__.'/src/Application/StudioV1.php';
        require_once __DIR__.'/src/Application/PackagePanel.php';
        try {
            \ATF\Application\PackagePanel::download($db,$mybb);
        } catch (Throwable $error) {
            http_response_code($error instanceof DomainException ? 404 : 503);
            header('Content-Type: text/plain; charset=UTF-8');
            echo $lang->atf_studio_result_unavailable;
        }
        exit;
    }

    public static function dispatch(string $action = ''): void
    {
        global $mybb, $lang, $db;
        self::languages();
        if ($mybb->get_input('atf_tab') === 'studio_media') {
            self::feedback();
            require_once __DIR__.'/src/Application/StudioV1.php';
            if (!\ATF\Application\StudioV1::allowed('assets')) {
                echo AF_Admin_UI::e($lang->access_denied);
                return;
            }
            require_once __DIR__.'/src/Assets/Media.php';
            try {
                [$metadata, $bytes] = \ATF\Assets\Media::configured($db)->inspect(
                    $mybb->get_input('mediaId', MyBB::INPUT_INT), (int)$mybb->user['uid']);
                self::asset('studio-workspace.css');
                require_once __DIR__.'/src/Application/AssetManager.php';
                \ATF\Application\AssetManager::mediaPreview($metadata, $bytes);
                $mediaId = $mybb->get_input('mediaId', MyBB::INPUT_INT);
                $label = [\ATF\Application\StudioText::class, 'raw'];
                $library = ['studio_area'=>'library', 'mediaId'=>$mediaId];
                $review = ['library_view'=>'upload', 'studio_area'=>'library'];
                echo '<div class="af-acp-actions">';
                if ($metadata['mime'] === 'image/svg+xml') {
                    echo AF_Admin_UI::link(self::url('studio', $library+['library_view'=>'svg_studio']),
                        $label('media_review_svg'), true);
                } else {
                    foreach (['image'=>'catalog_type_image','background'=>'library_backgrounds'] as $type=>$title) {
                        echo AF_Admin_UI::link(self::url('studio', $library+['resource_new'=>$type]), $label($title), true);
                    }
                }
                echo AF_Admin_UI::link(self::url('studio', $review), $label('asset_upload')).'</div>'
                    .'<form method="post" action="'.AF_Admin_UI::e(self::url('studio_v1', $review)).'">'
                    .'<input type="hidden" name="my_post_key" value="'.AF_Admin_UI::e($mybb->post_code).'">'
                    .'<input type="hidden" name="mediaId" value="'.$mediaId.'">'
                    .'<button name="studio_action" value="media.reject">'.AF_Admin_UI::e($label('media_reject')).'</button></form>';
            } catch (Throwable $error) {
                echo AF_Admin_UI::e($lang->atf_media_unavailable);
            }
            return;
        }
        $sections = [
            'general' => [$lang->atf_acp_general, $lang->atf_acp_general_hint, 'process'],
            'presets' => [$lang->atf_acp_presets, $lang->atf_acp_presets_hint, 'platform'],
            'backgrounds' => [$lang->atf_acp_backgrounds, $lang->atf_acp_backgrounds_hint, 'filesystem'],
            'diagnostics' => [$lang->atf_acp_diagnostics, $lang->atf_acp_diagnostics_hint, 'diagnostics'],
            'forums' => [$lang->atf_acp_forums, $lang->atf_acp_forums_hint, 'overview'],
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
        if ($tab === 'diagnostics') {
            require_once __DIR__.'/admin-library-storage.php';
            self::asset('registry-admin.js');
        }
        AF_Admin_UI::stylesheet();
        self::asset('admin.css');
        echo '<div class="af-acp-root atf-acp"><nav class="af-acp-tabs" aria-label="'.AF_Admin_UI::e($lang->atf_acp_navigation).'">';
        foreach ($sections as $id => [$label, , $icon]) {
            if ($id !== $tab && isset($sections['studio'])) {
                if (in_array($id, ['families','studio_diagnostics'], true)) continue;
                if (in_array($id, ['presets','studio_fonts'], true) && \ATF\Application\StudioV1::allowed('assets')) continue;
            }
            echo AF_Admin_UI::tab(self::url($id), $label, $icon, $id === $tab);
        }
        echo '</nav>';
        [$label, $hint, $icon] = $sections[$tab];
        AF_Admin_UI::heading($icon, $label, $hint);
        switch ($tab) {
            case 'studio':
                require_once __DIR__.'/src/Application/Workspace.php';
                try {
                    \ATF\Components\VisualContract::loadStudioOwners();
                    \ATF\Application\Workspace::render($db, $mybb);
                } catch (Throwable $error) {
                    require_once __DIR__.'/src/Application/Diagnostics.php';
                    \ATF\Application\Diagnostics::workspaceAlert(\ATF\Application\Diagnostics::workspaceFault('shell',$error,
                        ['snapshot'=>$mybb->get_input('snapshot',MyBB::INPUT_INT)]));
                }
                break;
            case 'studio_diagnostics':
                self::asset('studio-workspace.css');
                require_once __DIR__.'/src/Application/Diagnostics.php';
                echo '<div class="atf-studio-hub atf-studio-management">';
                \ATF\Application\Diagnostics::render($db, $mybb);
                echo '</div>';
                break;
            case 'studio_fonts':
                self::studioLink('fonts');
                self::renderFonts();
                break;
            case 'diagnostics':
                require_once __DIR__.'/admin-library-diagnostics.php';
                af_atf_admin_library_diagnostics();
                break;
            case 'presets':
                self::studioLink('presets');
                self::renderLibraryProvider('presets');
                break;
            case 'forums':
                require_once __DIR__.'/admin-forum-images.php';
                self::previewAssets();
                af_atf_forum_image_admin_dispatch();
                break;
            case 'families':
                if (\ATF\Application\StudioV1::allowed('view')) {
                    echo AF_Admin_UI::link(self::url('studio'), $lang->atf_studio_catalog_families);
                }
                self::asset('family-cards.css');
                require_once __DIR__.'/admin-visual-families.php';
                af_atf_admin_visual_families_dispatch();
                break;
            case 'backgrounds':
                self::studioLink('backgrounds');
                self::renderLibraryProvider('backgrounds');
                break;
            default:
                self::generalTab();
        }
        echo '</div>';
    }

    public static function libraryProviderUrl(string $provider, array $params = []): string
    {
        global $mybb;
        if ($mybb->get_input('atf_tab') === 'studio') {
            $context = ['studio_area'=>'library', 'library_view'=>$provider];
            $snapshot = $mybb->get_input('snapshot', MyBB::INPUT_INT);
            if ($snapshot > 0) $context['snapshot'] = $snapshot;
            return self::url('studio', $context + $params);
        }
        return self::url($provider === 'fonts' ? 'studio_fonts' : $provider, $params);
    }

    private static function studioLink(string $provider): void
    {
        global $lang;
        if (\ATF\Application\StudioV1::allowed('assets')) {
            echo AF_Admin_UI::link(self::url('studio', ['studio_area'=>'library', 'library_view'=>$provider]),
                $lang->atf_studio_catalog_library);
        }
    }

    public static function renderLibraryProvider(string $provider): void
    {
        if ($provider === 'fonts') {
            self::renderFonts();
            return;
        }
        require_once __DIR__.'/admin-library-storage.php';
        self::asset('registry-admin.js');
        self::previewAssets();
        self::asset('surfaces/header.css');
        if ($provider === 'presets') {
            require_once __DIR__.'/admin-presets.php';
            AF_ATF_Admin_Presets::dispatch();
        } elseif ($provider === 'backgrounds') {
            require_once __DIR__.'/admin-backgrounds.php';
            self::asset('background-layer.css');
            AF_ATF_Admin_Backgrounds::dispatch();
        }
    }

    public static function familyAssignmentsLink(string $role, string $legacyId): string
    {
        global $db, $mybb;
        if (!\ATF\Application\StudioV1::allowed('assets') || !defined('ATF_CATALOG_SCHEMA_ENABLED')
            || !ATF_CATALOG_SCHEMA_ENABLED) return '';
        require_once __DIR__.'/src/Assets/Catalog.php';
        require_once __DIR__.'/src/Application/StudioText.php';
        try {
            $revision = (new \ATF\Assets\Catalog($db))->legacyChoiceRevisions($role)[$legacyId] ?? 0;
        } catch (Throwable) {
            return '';
        }
        return AF_Admin_UI::link(self::url('studio', [
            'studio_area'=>'library','library_view'=>'compatibility','resourceType'=>$role,
            'inspectRevision'=>$revision,'snapshot'=>$mybb->get_input('snapshot', MyBB::INPUT_INT),
        ]), \ATF\Application\StudioText::raw('choice_families'));
    }

    private static function renderFonts(): void
    {
        global $mybb, $lang;
        if (af_is_addon_enabled('advancededitor')) {
            echo AF_Admin_UI::link('index.php?module=advancedfunctionality&af_view=advancededitor&do=fonts',
                $lang->atf_studio_catalog_manage_fonts);
        }
        require_once __DIR__.'/src/Assets/EditorFonts.php';
        $page = max(1, $mybb->get_input('page', MyBB::INPUT_INT));
        try {
            $fonts = \ATF\Assets\EditorFonts::listing($page, $mybb->get_input('fontId'));
        } catch (Throwable $error) {
            echo AF_Admin_UI::e($lang->atf_fonts_error);
            return;
        }
        if (!$fonts['items']) {
            echo AF_Admin_UI::e($lang->atf_fonts_empty);
            return;
        }
        require_once MYBB_ADMIN_DIR.'inc/class_table.php';
        $table = new Table();
        foreach ([$lang->atf_fonts_family, $lang->atf_fonts_file, $lang->atf_fonts_face,
            $lang->atf_fonts_header, $lang->atf_fonts_coverage] as $heading) {
            $table->construct_header(AF_Admin_UI::e($heading));
        }
        foreach ($fonts['items'] as $item) {
            $table->construct_cell(AF_Admin_UI::e($item['family']));
            $table->construct_cell(AF_Admin_UI::e($item['file']));
            $table->construct_cell(AF_Admin_UI::e($item['weight'].' '.$item['style']));
            $table->construct_cell(AF_Admin_UI::badge($item['header']
                ? $lang->atf_fonts_match : $lang->atf_fonts_invalid));
            $inspect = self::libraryProviderUrl('fonts', ['page' => $page, 'fontId' => $item['id']]);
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
            $table->construct_row();
        }
        $table->output(AF_Admin_UI::e($lang->atf_fonts_title));
        if ($page > 1) echo AF_Admin_UI::link(self::libraryProviderUrl('fonts', ['page' => $page - 1]), $lang->atf_fonts_previous);
        if ($page * 50 < $fonts['total']) echo AF_Admin_UI::link(self::libraryProviderUrl('fonts', ['page' => $page + 1]), $lang->atf_fonts_next);
    }

    public static function asset(string $file): void
    {
        $base = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/';
        $url = af_atf_header_escape(in_array($file, ['admin.css', 'studio-workspace.css', 'studio-workspace.js'], true)
            ? af_asset_build_url('/'.$base.$file)
            : af_atf_style_url($base.$file).'?v='.AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
        if (in_array($file, ['studio-workspace.css','studio-workspace.js'], true)) {
            $url .= '&amp;atf='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
        }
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
