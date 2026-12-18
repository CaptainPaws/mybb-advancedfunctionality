<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_Fastnews_Panel_Admin
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=fastnews&action=layout';
    // MyBB normalizes the reserved request key "id" to an integer.
    private const ITEM_PARAM = 'af_fastnews_block_id';
    private const COLLECTION_PARAM = 'af_fastnews_collection';
    private const NEWS_BLOCK_PARAM = 'afn_news_block';
    private const NEWS_ANCHOR = '#fastnews-announcements';
    private const NEWS_EDITOR_ANCHOR = '#fastnews-announcement-editor';
    private const EDITOR_ANCHOR = '#fastnews-block-editor';
    private const LIST_ANCHOR = '#fastnews-panel-list';
    private const PREVIEW_ANCHOR = '#fastnews-panel-preview';

    public static function prepare(): array
    {
        global $mybb;
        require_once __DIR__.'/header-content.php';
        require_once __DIR__.'/header-publication.php';
        require_once __DIR__.'/header-editor-fields.php';
        require_once __DIR__.'/header-builder-admin.php';
        require_once __DIR__.'/header-preview-admin.php';
        try {
            $snapshot = af_fastnews_header_draft();
        } catch (Throwable $error) {
            $diagnostic = af_fastnews_header_diagnostic('read_draft', $error);
            return ['loadError' => af_fastnews_lang('could_not_load_the_draft_diagnostic_id').' '.$diagnostic];
        }

        $visual = true;
        $dependencyError = null;
        try {
            af_forum_header_require('adaptivethemeframework/adaptivethemeframework.php');
            af_forum_header_require('adaptivethemeframework/admin.php');
            af_forum_header_require('adaptivethemeframework/admin-background-effects.php');
        } catch (Throwable $error) {
            $visual = false;
            $dependencyError = $error;
        }

        $header = $snapshot['data']['header'];
        $persisted = $header['panel'];
        $panel = $persisted ?? self::initialLayout($header);
        $revision = $snapshot['revision'];
        $collection = $mybb->get_input(self::COLLECTION_PARAM) ?: 'blocks';
        $invalidCollection = !in_array($collection, ['blocks', 'news'], true);
        if ($invalidCollection) $collection = 'blocks';
        $id = (string)$mybb->get_input(self::ITEM_PARAM);
        $palette = $mybb->get_input('accent');
        $family = $mybb->get_input('afn_family');
        if (!isset(af_atf_visual_family_registry()[$family])) $family = '';
        $device = $mybb->get_input('afn_device');
        if (!isset(af_fastnews_builder_devices()[$device])) $device = 'base';
        $previewContext = af_fastnews_preview_context();
        $scope = '&afn_family='.rawurlencode($family).'&afn_device='.rawurlencode($device).'&'.http_build_query($previewContext);
        $compositionUrl = self::collectionUrl('blocks', $palette).$scope;
        $newsBlock = $collection === 'news' ? $mybb->get_input(self::NEWS_BLOCK_PARAM) : '';
        if ($collection === 'news' && $newsBlock === '') {
            // Old announcement links did not carry the news block ID.
            $newsBlock = (string)array_search('news', array_map(static fn(array $block): string => $block['type'], $panel['blocks']), true);
        }
        if ($collection === 'news' && ($panel['blocks'][$newsBlock]['type'] ?? '') !== 'news') {
            $invalidCollection = true;
            $collection = 'blocks';
            $id = '';
        }
        $newsUrl = self::collectionUrl('news', $palette).$scope;
        $base = $collection === 'news' ? self::newsUrl($newsUrl, $newsBlock) : $compositionUrl;
        $bannerRequested = $collection === 'blocks' && $mybb->get_input('section') === 'banner' && $id === '';
        if ($bannerRequested) {
            foreach ($panel['blocks'] as $blockId => $block) {
                if ($block['type'] === 'banner') {
                    $id = $blockId;
                    break;
                }
            }
        }
        $editing = isset($panel[$collection][$id]);
        $location = $editing ? self::itemUrl($base, $id) : $base;
        $invalidSelection = ($id !== '' || $bannerRequested) && !$editing;
        $editorAnchor = $collection === 'news' ? self::NEWS_EDITOR_ANCHOR : self::EDITOR_ANCHOR;
        $listAnchor = $collection === 'news' ? self::NEWS_ANCHOR : self::LIST_ANCHOR;
        $error = '';
        $submitted = [];
        if ($invalidCollection) {
            $error = af_fastnews_lang('hdr_collection_unavailable');
        } elseif ($invalidSelection) {
            $error = $bannerRequested
                ? af_fastnews_lang('hdr_missing_banner')
                : af_fastnews_lang('hdr_item_not_found');
        } elseif ($mybb->request_method === 'post') {
            $postLimit = ini_parse_quantity((string)ini_get('post_max_size'));
            if (!$mybb->get_input('my_post_key') && $postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
                $error = af_fastnews_lang('hdr_post_too_large');
            } elseif (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                $error = af_fastnews_lang('hdr_session_expired');
            } elseif (in_array($mybb->get_input('op'), ['publish', 'restore'], true)) {
                try {
                    $published = $mybb->get_input('published_revision');
                    if ($mybb->get_input('op') === 'restore') af_fastnews_header_restore($published);
                    else af_fastnews_header_publish($mybb->get_input('publish_revision'), $published);
                    http_response_code(303);
                    admin_redirect($location.($editing ? $editorAnchor : $listAnchor));
                } catch (Throwable $failure) {
                    $errorId = af_fastnews_header_diagnostic('change_publication', $failure, [
                        'operation'=>$mybb->get_input('op'), 'revision'=>$revision, 'block_id'=>$id ?: null,
                        'family'=>$family, 'device'=>$device, 'collection'=>$collection,
                    ]);
                    $error = af_fastnews_lang('could_not_update_the_publication_diagnostic_id').' '.$errorId;
                }
            } elseif (!hash_equals($revision, $mybb->get_input('revision'))) {
                $error = af_fastnews_lang('hdr_header_changed');
            } else {
                if ($editing && in_array($mybb->get_input('op'), ['save', 'preview'], true)) {
                    $submitted = $mybb->get_input('item', MyBB::INPUT_ARRAY);
                }
                $editedPanel = $panel;
                $error = self::change($snapshot, $header, $editedPanel, $collection, $id, $base, $visual, $family, $device);
                if ($error === '' || $submitted) $panel = $editedPanel;
            }
        }
        return compact('snapshot', 'header', 'persisted', 'panel', 'revision', 'collection', 'id',
            'palette', 'compositionUrl', 'newsUrl', 'newsBlock', 'base', 'editing', 'location', 'visual', 'error', 'submitted', 'family', 'device', 'previewContext', 'dependencyError');
    }

    public static function render(array $state): void
    {
        global $mybb;
        if (isset($state['loadError'])) {
            echo '<p class="error" role="alert">'.htmlspecialchars_uni($state['loadError']).'</p>';
            return;
        }
        [
            'snapshot' => $snapshot, 'header' => $header, 'persisted' => $persisted, 'panel' => $panel,
            'revision' => $revision, 'collection' => $collection, 'id' => $id, 'palette' => $palette,
            'compositionUrl' => $compositionUrl, 'newsUrl' => $newsUrl, 'newsBlock' => $newsBlock, 'base' => $base,
            'editing' => $editing, 'location' => $location, 'visual' => $visual, 'error' => $error,
            'submitted' => $submitted, 'family' => $family, 'device' => $device, 'previewContext' => $previewContext,
            'dependencyError' => $dependencyError,
        ] = $state;
        foreach (['header-admin.css','header-admin.js'] as $asset) {
            $url = htmlspecialchars_uni(af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/'.$asset));
            echo str_ends_with($asset, '.js') ? '<script src="'.$url.'" defer></script>' : '<link rel="stylesheet" href="'.$url.'">';
        }
        if ($visual) {
            AF_Admin_Adaptivethemeframework::asset('admin.css');
            $type = $editing ? $panel[$collection][$id]['type'] : '';
            if ((!$editing && $collection === 'blocks') || in_array($type, ['banner', 'promo', 'announcement'], true)) {
                AF_Admin_Adaptivethemeframework::asset('background-upload.js');
            }
            if ($type === 'banner') {
                AF_Admin_Adaptivethemeframework::previewAssets();
                AF_Admin_Adaptivethemeframework::asset('background-layer.css');
                AF_Admin_Adaptivethemeframework::asset('background-admin.js');
                echo af_adaptivethemeframework_frame_library();
            } elseif (in_array($type, ['promo', 'announcement'], true)) {
                echo '<script src="'.htmlspecialchars_uni(af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/panel-admin.js')).'" defer></script>';
            }
        }
        if ($error !== '' && ($_FILES['atf_background_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $error .= ' '.af_fastnews_lang('hdr_retry_file');
        }
        $alert = $error === '' ? '' : '<p class="error" role="alert">'.htmlspecialchars_uni($error).'</p>';
        $previewFailed = $visual && $editing && $alert !== ''
            && $mybb->request_method === 'post' && $mybb->get_input('op') === 'preview';
        if (!$editing) echo $alert;

        if ($persisted === null) echo '<p>'.htmlspecialchars_uni(af_fastnews_lang('hdr_initial_notice')).'</p>';

        $blockId = $collection === 'news' ? $newsBlock : ($editing ? $id : '');
        $routing = ['module'=>'advancedfunctionality', 'af_view'=>'fastnews', 'action'=>'layout',
            self::COLLECTION_PARAM=>$collection, 'afn_family'=>$family, 'afn_device'=>$device];
        if ($collection === 'news') $routing[self::NEWS_BLOCK_PARAM] = $newsBlock;
        if ($editing) $routing[self::ITEM_PARAM] = $id;
        if ($previewFailed) echo $alert;
        $previewHeader = $snapshot['data']['header'];
        $previewHeader['panel'] ??= $persisted ?? self::initialLayout($previewHeader);
        $logoPreview = $mybb->request_method === 'post' && $mybb->get_input('op') === 'preview_logo' && $error === '';
        if ($mybb->request_method === 'post' && in_array($mybb->get_input('op'), ['preview', 'preview_logo'], true) && $error === '') {
            $previewContext['afn_source'] = 'draft';
            $previewHeader = array_replace($header, ['panel'=>$panel]);
        }
        af_fastnews_preview_render($previewHeader, $previewContext, $routing, $palette, $revision, $visual, $dependencyError);
        echo '<div class="af-fastnews-workbench"><div class="af-fastnews-structure">';
        echo '<h2>'.htmlspecialchars_uni(af_fastnews_lang('hdr_composition_structure')).'</h2>';
        self::devicePicker($device, $palette, $routing, $previewContext, $blockId !== '');
        self::scope($family, $device, $blockId, $compositionUrl, $revision, $previewContext, $palette, $routing);
        self::listing($panel, $compositionUrl, $revision, 'blocks', $blockId, $family, $device);
        echo '</div><div class="af-fastnews-selection" data-afn-editor-region>';
        if ($blockId === '') {
            af_fastnews_builder_logo($header, $compositionUrl, self::fields($revision), $visual, $logoPreview);
        } else {
            $isNews = $panel['blocks'][$blockId]['type'] === 'news';
            if ($isNews) echo '<section class="af-acp-panel" aria-labelledby="fastnews-block-title">';
            $blockUrl = self::itemUrl($compositionUrl, $blockId);
            $block = $panel['blocks'][$blockId];
            $retry = [];
            if ($collection === 'blocks' && $alert !== '' && $submitted) {
                $block = self::restoreEditorFields($block, $submitted);
                $retry = af_fastnews_header_editor_values($block['type']);
            }
            self::editor($block, $header, $blockUrl, $revision, 'blocks', $visual,
                $collection === 'blocks' && !$previewFailed ? $alert : '', $retry, $panel, $blockId, $family, $device);
            if ($isNews) {
                if (!$block['active']) echo '<p>'.htmlspecialchars_uni(af_fastnews_lang('hdr_news_block_disabled')).'</p>';
                self::listing($panel, self::newsUrl($newsUrl, $blockId), $revision, 'news', $collection === 'news' && $editing ? $id : '', $family, $device);
                if ($collection === 'news' && $editing) {
                    $announcement = $panel['news'][$id];
                    if ($alert !== '' && $submitted) $announcement = self::restoreEditorFields($announcement, $submitted);
                    self::editor($announcement, $header, $location, $revision, 'news', $visual,
                        $previewFailed ? '' : $alert, [], $panel, $id, $family, $device);
                }
                echo '</section>';
            }
        }
        echo '</div></div>';
        $actionsUrl = $collection === 'news' && !$editing ? $blockUrl : $location;
        $actionsAnchor = $collection === 'news' && $editing ? self::NEWS_EDITOR_ANCHOR : self::EDITOR_ANCHOR;
        af_fastnews_header_actions($snapshot, $actionsUrl.($blockId !== '' ? $actionsAnchor : ''), $blockId !== '',
            $collection === 'news' && $editing ? 'fastnews-announcement-editor' : 'fastnews-block-editor');
    }

    private static function collectionUrl(string $collection, string $palette): string
    {
        return self::URL.'&'.self::COLLECTION_PARAM.'='.$collection.($palette === '' ? '' : '&accent='.rawurlencode($palette));
    }

    private static function newsUrl(string $base, string $id): string
    {
        return $base.'&'.self::NEWS_BLOCK_PARAM.'='.rawurlencode($id);
    }

    private static function itemUrl(string $base, string $id): string
    {
        return $base.'&'.self::ITEM_PARAM.'='.rawurlencode($id);
    }

    private static function entryTitle(array $entry): string
    {
        return $entry['title'] ?: (af_fastnews_panel_types()[$entry['type']] ?? af_fastnews_lang('hdr_announcement'));
    }

    private static function initialLayout(array $header): array
    {
        $blocks = ['b000000000001'=>af_fastnews_panel_record([], 'banner')];
        if ($header['show_welcome'] && ($header['welcome_text'] !== '' || ($header['show_welcome_title'] && $header['welcome_title'] !== ''))) {
            $blocks['b000000000002'] = af_fastnews_panel_record([
                'title'=>$header['show_welcome_title'] ? $header['welcome_title'] : '', 'params'=>['welcome'=>true],
            ], 'text');
        }
        if ($header['show_links'] && $header['links']) {
            $blocks['b000000000003'] = af_fastnews_panel_record(['title'=>af_fastnews_lang('hdr_useful_links')], 'links');
        }
        return [
            'version'=>2, 'blocks'=>$blocks, 'news'=>[],
            'composition'=>['base'=>['b000000000001'=>['zone'=>'hero']]],
        ];
    }

    private static function change(array $snapshot, array &$stored, array &$panel, string $collection, string $id, string $base, bool $visual, string $family, string $device): string
    {
        global $mybb;
        $op = $mybb->get_input('op');
        $items = &$panel[$collection];
        $files = [];
        $discardUpload = true;
        $listAnchor = $collection === 'news' ? self::NEWS_ANCHOR : self::LIST_ANCHOR;
        $editorAnchor = $collection === 'news' ? self::NEWS_EDITOR_ANCHOR : self::EDITOR_ANCHOR;
        $next = $base.$listAnchor;
        $stage = 'apply_operation';
        $diagnosticContext = [
            'operation'=>$op, 'collection'=>$collection, 'block_id'=>$id ?: null,
            'family'=>$family, 'device'=>$device, 'revision'=>$snapshot['revision'],
        ];
        try {
            if (in_array($op, ['save_logo', 'preview_logo'], true) && $collection === 'blocks' && $id === '') {
                if ($op === 'preview_logo') {
                    $candidate = $stored;
                    $candidate['panel'] = $panel;
                    af_fastnews_builder_save_logo($candidate, false, $files);
                    $stored = af_fastnews_header_validate($candidate);
                    return '';
                }
                af_fastnews_builder_save_logo($stored, $visual, $files);
                $next = $base.'#fastnews-logo';
            } elseif ($op === 'apply_preset' && $collection === 'blocks') {
                af_fastnews_builder_apply_preset($panel, $mybb->get_input('preset'), $family, $device);
            } elseif ($op === 'save_layout' && $id === '') {
                // Commit the initial composition even when no editor is selected.
            } elseif ($op === 'add' || $op === 'copy') {
                if (count($items) >= 24) return af_fastnews_lang('hdr_collection_limit');
                $type = $collection === 'news' ? 'announcement' : $mybb->get_input('type');
                if ($op === 'copy') {
                    if (!isset($items[$id])) return af_fastnews_lang('hdr_item_unavailable');
                    $entry = $items[$id];
                } else {
                    if ($collection === 'blocks' && !isset(af_fastnews_panel_types()[$type])) return af_fastnews_lang('hdr_choose_type');
                    $entry = af_fastnews_panel_record(['active'=>$collection === 'news'], $type);
                }
                if ($entry['type'] === 'links') {
                    $source = $op === 'copy' ? $stored : ['links'=>[], 'show_links'=>true];
                    $entry['navigation'] = af_fastnews_navigation($entry, $source);
                }
                $newId = 'b'.bin2hex(random_bytes(6));
                $items[$newId] = $entry;
                $zone = $mybb->get_input('target_zone');
                if ($collection === 'blocks' && $op === 'add' && isset(af_fastnews_builder_zones()[$zone])) {
                    $panel['composition']['base'][$newId] = ['zone'=>$zone];
                } elseif ($collection === 'blocks' && $op === 'copy') {
                    if (isset($panel['composition']['base'][$id])) {
                        $panel['composition']['base'][$newId] = $panel['composition']['base'][$id];
                    }
                    foreach ($panel['composition']['families'] ?? [] as $key => $entries) {
                        if (isset($entries[$id])) $panel['composition']['families'][$key][$newId] = $entries[$id];
                    }
                }
                $next = self::itemUrl($base, $newId).$editorAnchor;
            } else {
                if (!isset($items[$id])) return af_fastnews_lang('hdr_item_unavailable');
                switch ($op) {
                    case 'move':
                    case 'up':
                    case 'down':
                        if ($collection === 'blocks') {
                            $target = $mybb->get_input('target_zone');
                            $diagnosticContext['zone'] = isset(af_fastnews_builder_zones()[$target]) ? $target : null;
                            af_fastnews_builder_move($panel, $id, $family, $device, $op, $target, $mybb->get_input('before'));
                            // Show the modified snapshot after the fresh GET, even if publication was being inspected.
                            $next = self::itemUrl(preg_replace('/([&?]afn_source=)published(?=&|$)/', '${1}draft', $base), $id).$editorAnchor;
                            break;
                        }
                        if ($op === 'move') return af_fastnews_lang('select_a_layout_block');
                        $keys = array_keys($items);
                        $index = array_search($id, $keys, true);
                        $target = $index + ($op === 'up' ? -1 : 1);
                        if (isset($keys[$target])) {
                            [$keys[$index],$keys[$target]] = [$keys[$target],$keys[$index]];
                            $items = array_replace(array_fill_keys($keys, []), $items);
                        }
                        break;
                    case 'toggle':
                        $items[$id]['active'] = !$items[$id]['active'];
                        if ($collection === 'blocks') $next = self::itemUrl($base, $id).$editorAnchor;
                        break;
                    case 'delete':
                        unset($items[$id]);
                        break;
                    case 'refresh_leaderboard':
                        if ($items[$id]['type'] !== 'leaderboard') return af_fastnews_lang('hdr_action_unavailable');
                        if (!af_fastnews_leaderboard_refresh($items[$id]['leaderboard'])) {
                            return af_fastnews_lang('leaderboard_refresh_failed');
                        }
                        flash_message(af_fastnews_lang('leaderboard_refreshed'), 'success');
                        http_response_code(303);
                        admin_redirect(self::itemUrl($base, $id).$editorAnchor);
                        return '';
                    case 'preview':
                    case 'save':
                        $input = $mybb->get_input('item', MyBB::INPUT_ARRAY);
                        $input['active'] = $input['active'] ?? false;
                        $type = $items[$id]['type'];
                        $input += array_intersect_key($items[$id], ['width'=>true, 'position'=>true]);
                        if ($type === 'links') $input['params'] ??= $items[$id]['params'];
                        if ($type === 'links') {
                            $navigation = af_fastnews_navigation($items[$id], $stored);
                            if ($mybb->get_input('edit_navigation') === '1') {
                                $posted = $mybb->get_input('navigation', MyBB::INPUT_ARRAY);
                                // A full list replacement allows deleting the last URL.
                                $posted['items'] ??= [];
                                $navigation = array_replace($navigation, $posted);
                            }
                            $input['navigation'] = $navigation;
                        }
                        if ($type === 'leaderboard') {
                            $leaderboard = $mybb->get_input('leaderboard', MyBB::INPUT_ARRAY);
                            if ($leaderboard) $leaderboard['forums'] ??= [];
                            $input['leaderboard'] = array_replace($items[$id]['leaderboard'], $leaderboard);
                        }
                        if ($type === 'post') {
                            $posted = $mybb->get_input('featured', MyBB::INPUT_ARRAY);
                            if ($posted) $posted['forums'] ??= [];
                            $input['featured'] = array_replace($items[$id]['featured'], $posted);
                        }
                        $record = af_fastnews_panel_record($input, $type);
                        if ($collection === 'blocks' && $mybb->get_input('edit_display') === '1') {
                            af_fastnews_builder_save_display($panel, $id, $family, $device,
                                $mybb->get_input('display', MyBB::INPUT_ARRAY));
                        }
                        $items[$id] = $record;
                        foreach (af_fastnews_panel_fields($type) as $key => [$label, $kind]) {
                            $value = $input['params'][$key] ?? '';
                            if ($kind !== 'flag' && $value !== '' && $record['params'][$key] === '') {
                                return af_fastnews_lang('hdr_check_field', $label);
                            }
                        }
                        if ($type === 'post' && $record['featured']['mode'] === 'editorial') {
                            $source = $record['params']['source'];
                            if ($source !== '' || $record['active']) {
                                $pid = af_fastnews_featured_pid($source);
                                if (!$pid) return af_fastnews_lang('hdr_post_url_invalid');
                                if (!isset(af_fastnews_panel_posts([$pid], true)[$pid])) {
                                    return af_fastnews_lang('featured_post_unavailable');
                                }
                            }
                        }
                        $stored = af_fastnews_header_editor_input($type, $stored, $visual);
                        if ($op === 'preview') {
                            $panel = af_fastnews_header_validate(array_replace($stored, ['panel'=>$panel]))['panel'];
                            return '';
                        }
                        $candidate = $stored;
                        $candidate['panel'] = $panel;
                        $upload = $_FILES['atf_background_file'] ?? [];
                        if ($visual && in_array($type, ['banner','promo','announcement'], true) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $files = af_atf_background_upload($upload);
                            if ($type === 'banner') $candidate['banner_url'] = $files['image'];
                            else $candidate['panel'][$collection][$id]['params']['image'] = $files['image'];
                        }
                        $next = self::itemUrl($base, $id).$editorAnchor;
                        break;
                    default:
                        return af_fastnews_lang('hdr_action_unavailable');
                }
            }

            $stage = 'validate_draft';
            $candidate ??= array_replace($stored, ['panel' => $panel]);
            $candidate = af_fastnews_header_validate($candidate);
            $discardUpload = false;
            $stage = 'save_draft';
            $result = af_fastnews_header_save_draft($candidate, $snapshot);
            $discardUpload = $result['discard_upload'];
            if ($result['error'] !== '') {
                $diagnosticContext['status'] = $result['status'];
                $errorId = af_fastnews_header_diagnostic($stage, new RuntimeException($result['error']), $diagnosticContext);
                return $result['error'].' '.af_fastnews_lang('diagnostic_id').' '.$errorId;
            }
        } catch (Throwable $error) {
            $errorId = af_fastnews_header_diagnostic($stage, $error, $diagnosticContext);
            $message = $error instanceof InvalidArgumentException && $stage !== 'save_draft'
                ? $error->getMessage()
                : af_fastnews_lang('could_not_apply_the_draft_change');
            return $message.' '.af_fastnews_lang('diagnostic_id').' '.$errorId;
        } finally {
            if ($discardUpload && $files) af_atf_background_discard_upload($files);
        }
        log_admin_action('fastnews', 'header panel draft', $collection);
        flash_message(af_fastnews_lang('hdr_draft_saved'), 'success');
        http_response_code(303);
        if ($collection === 'news' || ($items[$id]['type'] ?? '') === 'news') {
            $next = preg_replace('/([&?]afn_source=)published(?=&|#|$)/', '${1}draft', $next);
        }
        admin_redirect($next);
        return '';
    }

    private static function restoreEditorFields(array $entry, array $input): array
    {
        foreach (['title', 'groups'] as $key) {
            if (is_string($input[$key] ?? null)) $entry[$key] = $input[$key];
        }
        foreach (af_fastnews_panel_fields($entry['type']) as $key => [, $kind]) {
            // Keep resource previews on validated URLs.
            if ($kind !== 'image' && $kind !== 'flag' && is_string($input['params'][$key] ?? null)) {
                $entry['params'][$key] = $input['params'][$key];
            }
        }
        return $entry;
    }

    private static function fields(string $revision): string
    {
        global $mybb;
        return '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
            .'<input type="hidden" name="revision" value="'.$revision.'">';
    }

    private static function select(string $name, string $label, array $options, string $selected): string
    {
        $html = '<label>'.htmlspecialchars_uni($label).' <select name="'.$name.'">';
        foreach ($options as $id => $text) {
            $html .= '<option value="'.htmlspecialchars_uni((string)$id).'"'.((string)$id === $selected ? ' selected' : '').'>'
                .htmlspecialchars_uni($text).'</option>';
        }
        return $html.'</select></label>';
    }

    private static function devicePicker(string $device, string $accent, array $routing, array $preview, bool $hasBlock): void
    {
        $e = 'htmlspecialchars_uni';
        echo '<nav class="af-acp-actions af-fastnews-device-picker" aria-label="'.$e(af_fastnews_lang('responsive_layer')).'">';
        foreach (af_fastnews_builder_devices() as $key => $label) {
            $route = array_replace($routing, $preview, ['afn_device'=>$key, 'afn_viewport'=>'scope', 'accent'=>$accent]);
            $target = isset($route[self::NEWS_BLOCK_PARAM]) ? self::EDITOR_ANCHOR : ($hasBlock ? '#fastnews-placement' : '#fastnews-panel-preview');
            $current = $key === $device;
            echo '<a class="af-acp-button'.($current ? ' af-acp-primary' : '').'"'
                .($current ? ' aria-current="true"' : '').' href="'.$e('index.php?'.http_build_query($route).$target).'">'
                .$e($label).'</a>';
        }
        echo '</nav>';
    }

    private static function scope(string $family, string $device, string $id, string $base, string $revision, array $previewContext, string $accent, array $routing): void
    {
        $e = 'htmlspecialchars_uni';
        $t = 'af_fastnews_lang';
        $families = [''=>$t('shared_composition')];
        $ready = af_atf_previewable_visual_families() + af_atf_ready_visual_families();
        foreach (af_atf_visual_family_registry() as $key => $profile) {
            $families[$key] = $profile['label'].(isset($ready[$key]) ? '' : ' · '.$t('resources_pending'));
        }
        echo '<details class="af-acp-panel"><summary>'.$t('composition_presets').'</summary>'
            .'<form class="af-acp-actions" method="get" action="index.php">'
            .'<input type="hidden" name="module" value="advancedfunctionality"><input type="hidden" name="af_view" value="fastnews">'
            .'<input type="hidden" name="action" value="layout">'
            .af_fastnews_builder_select('afn_family', $t('composition'), $families, $family)
            .'<input type="hidden" name="afn_device" value="'.$e($device).'">'
            .'<input type="hidden" name="accent" value="'.$e($accent).'">';
        $routeFields = array_intersect_key($routing, array_fill_keys([self::ITEM_PARAM, self::COLLECTION_PARAM, self::NEWS_BLOCK_PARAM], true));
        foreach ($routeFields + $previewContext as $key => $value) {
            echo '<input type="hidden" name="'.$e($key).'" value="'.$e($value).'">';
        }
        echo '<button type="submit">'.$t('open').'</button></form>';
        if ($family !== '' && !isset($ready[$family])) {
            echo '<p>'.$t('overrides_are_saved_in_the_draft_and_become_visible_when_family_assets_are_available').'</p>';
        }
        if ($id === '') {
            echo '<form class="af-acp-actions" method="post" action="'.$e($base).'">'.self::fields($revision)
                .af_fastnews_builder_select('preset', $t('placement_preset'), af_fastnews_builder_presets(), '')
                .'<button name="op" value="apply_preset">'.$t('apply_to_draft').'</button></form>';
        }
        echo '</details>';
    }

    private static function listing(array $panel, string $base, string $revision, string $collection, string $selected,
        string $family, string $device): void
    {
        $e = 'htmlspecialchars_uni';
        $t = 'af_fastnews_lang';
        $zoneLabels = af_fastnews_builder_zones();
        $isNews = $collection === 'news';
        $listAnchor = $isNews ? self::NEWS_ANCHOR : self::LIST_ANCHOR;
        $editorAnchor = $isNews ? self::NEWS_EDITOR_ANCHOR : self::EDITOR_ANCHOR;
        echo '<section id="'.substr($listAnchor, 1).'" tabindex="-1">';
        if ($isNews) echo '<h2>'.$e($t('announcements')).'</h2>';
        if (!$isNews) {
            $bannerId = null;
            foreach ($panel['blocks'] as $blockId => $block) {
                if ($block['type'] === 'banner') {
                    $bannerId = $blockId;
                    break;
                }
            }
            echo '<div class="af-acp-actions af-fastnews-elements">'
                .AF_Admin_UI::link($base.'#fastnews-logo', $t('logo'), $selected === '')
                .AF_Admin_UI::link($bannerId === null ? '#fastnews-add-block' : self::itemUrl($base, $bannerId).'#fastnews-background',
                    $t('hdr_banner_image'), $bannerId !== null && $selected === $bannerId)
                .'</div>';
            if ($bannerId === null) echo '<p>'.$e($t('hdr_background_needs_banner')).'</p>';
        }
        if (!$isNews && $panel['news'] && !in_array('news', array_column($panel['blocks'], 'type'), true)) {
            echo '<p>'.$e($t('hdr_announcements_need_block')).'</p>';
        }
        if ($isNews) {
            echo '<p>'.$e($t('hdr_announcements_hint')).'</p>';
            if ($panel['news'] && !array_filter($panel['news'],
                static fn(array $entry): bool => $entry['active'] && af_fastnews_panel_announcement_has_content($entry))) {
                echo '<p>'.$e($t('hdr_announcements_inactive')).'</p>';
            }
        }
        echo '<form'.(!$isNews ? ' id="fastnews-add-block"' : '').' class="af-acp-actions" method="post" action="'.$e($base).'">'.self::fields($revision);
        if ($collection === 'blocks') {
            echo self::select('type', $t('block_type'), af_fastnews_panel_types(), 'banner')
                .af_fastnews_builder_select('target_zone', $t('zone'), $zoneLabels, 'panel');
        }
        echo '<button class="af-acp-primary" name="op" value="add">'.($collection === 'news'
            ? $t('add_announcement') : $t('add_block')).'</button></form>';
        $groups = $collection === 'blocks' ? af_fastnews_builder_layout($panel, $family, $device) : ['news'=>$panel['news']];
        if ($collection === 'blocks') echo '<div class="af-fastnews-zones">';
        foreach ($groups as $zone => $items) {
            if ($collection === 'blocks') echo '<section class="af-acp-panel" data-afn-zone-list="'.$zone.'"><h3>'.$e($zoneLabels[$zone]).'</h3>';
            if (!$items) echo '<p>'.$e($t($isNews ? 'hdr_announcements_empty' : 'this_area_is_empty')).'</p>';
            foreach ($items as $id => $display) {
                $entry = $panel[$collection][$id];
                $url = self::itemUrl($base, $id);
                $current = $id === $selected;
                echo '<article class="af-acp-panel"'.($collection === 'blocks' ? ' data-afn-block="'.$e($id).'"' : '').'>'
                    .'<h4>'.AF_Admin_UI::link($url.$editorAnchor, self::entryTitle($entry), $current).'</h4>'
                    .($current ? AF_Admin_UI::badge($t('editing'), 'success') : '')
                    .($isNews && $entry['params']['pinned'] ? AF_Admin_UI::badge($t('hdr_pinned'), 'neutral') : '')
                    .AF_Admin_UI::badge($entry['active'] ? $t('block_enabled') : $t('disabled'), $entry['active'] ? 'success' : 'neutral')
                    .'<details class="af-fastnews-item-actions"><summary>'.$e($t('hdr_block_actions')).'</summary>'
                    .'<form class="af-acp-actions" method="post" action="'.$e($url).'">'.self::fields($revision)
                    .'<button name="op" value="up">'.$t('up').'</button><button name="op" value="down">'.$t('down').'</button>'
                    .'<button name="op" value="toggle">'.($entry['active'] ? $t('disable') : $t('enable')).'</button>'
                    .'<button name="op" value="copy">'.$t('duplicate').'</button>';
                if ($collection === 'blocks') {
                    echo af_fastnews_builder_select('target_zone', $t('destination_zone'), $zoneLabels, $zone)
                        .'<button name="op" value="move">'.$t('move').'</button>';
                }
                echo '</form></details></article>';
            }
            if ($collection === 'blocks') echo '</section>';
        }
        if ($collection === 'blocks') echo '</div>';
        echo '</section>';
    }

    private static function editor(array $entry, array $header, string $url, string $revision, string $collection, bool $visual, string $alert, array $retry, array $panel, string $id, string $family, string $device): void
    {
        $e = 'htmlspecialchars_uni';
        global $mybb;
        $activeCollection = $mybb->get_input(self::COLLECTION_PARAM) ?: 'blocks';
        $unsaved = $mybb->request_method === 'post' && $collection === $activeCollection
            && in_array($mybb->get_input('op'), ['preview', 'save'], true);
        $editorId = $collection === 'news' ? 'fastnews-announcement-editor' : 'fastnews-block-editor';
        $titleId = $collection === 'news' ? 'fastnews-announcement-title' : 'fastnews-block-title';
        $effects = '';
        if ($entry['type'] === 'banner' && $visual) {
            $effects = ' data-atf-background-editor="'.$e(json_encode(af_atf_background_effects([]))).'"'
                .' data-atf-effect-prefix="atf_header_effects" data-atf-image="'.$e(af_fastnews_banner_source($header)).'"';
        }
        echo '<form id="'.$editorId.'" tabindex="-1" aria-labelledby="'.$titleId.'" class="af-acp-panel atf-acp-header" data-af-fastnews-panel-form'.($unsaved ? ' data-afn-unsaved' : '').' data-delete-label="'.$e(af_fastnews_lang('delete')).'"'
            .' data-undo-delete-label="'.$e(af_fastnews_lang('undo_delete')).'" method="post" enctype="multipart/form-data" action="'.$e($url.'#'.$editorId).'"'.$effects.'>'.self::fields($revision)
            .'<h2 id="'.$titleId.'">'.htmlspecialchars_uni(af_fastnews_lang('hdr_edit_heading')).' '.$e(self::entryTitle($entry)).'</h2>'.$alert
            .'<details class="af-fastnews-editor-group" open><summary>'.$e(af_fastnews_lang('hdr_editor_content')).'</summary>'
            .'<div class="af-fastnews-editor-fields"><label>'.$e(af_fastnews_lang('heading')).'<input name="item[title]" value="'.$e($entry['title']).'"></label>';
        $additional = [];
        foreach ($entry['type'] === 'links' ? [] : af_fastnews_panel_fields($entry['type']) as $key => [$label, $kind, $limit]) {
            $name = 'item[params]['.$key.']';
            $value = $entry['params'][$key];
            if ($kind === 'news_mode') {
                $additional[] = self::select($name, $label, af_fastnews_panel_news_modes(), $value);
            } elseif ($kind === 'flag') {
                $additional[] = '<label><input type="checkbox" name="'.$name.'" value="1"'.($value ? ' checked' : '').'> '.$e($label).'</label>';
            } elseif ($kind === 'text') {
                echo '<p><label>'.$e($label).'<textarea name="'.$name.'" rows="4" maxlength="'.$limit.'">'.$e($value).'</textarea></label></p>';
            } else {
                $type = in_array($kind, ['number','date'], true) ? $kind : 'text';
                $mode = $entry['type'] === 'post' && $key === 'source' ? ' data-afn-featured-modes="editorial"' : '';
                echo '<p'.$mode.'><label>'.$e($label).'<input type="'.$type.'" name="'.$name.'" value="'.$e((string)$value).'"></label></p>';
                if ($kind === 'image' && $visual) {
                    $image = $value === '' || str_starts_with($value, '#') ? '' : af_fastnews_panel_absolute($value);
                    echo af_atf_background_upload_control(af_fastnews_lang('hdr_drop_file'))
                        .'<img data-af-fastnews-image-preview data-saved-image="'.$e($value === '' ? '' : $image).'" class="af-fastnews-promo"'
                        .($image === '' ? ' hidden' : ' src="'.$e($image).'"').' alt="'.htmlspecialchars_uni(af_fastnews_lang('hdr_image_preview')).'">';
                }
            }
        }
        echo '</div></details>';
        $navigation = $entry['type'] === 'links' ? af_fastnews_navigation($entry, $header) : null;
        if ($navigation !== null && $unsaved && $mybb->get_input('edit_navigation') === '1') {
            $navigation = array_replace($navigation, $mybb->get_input('navigation', MyBB::INPUT_ARRAY));
        }
        af_fastnews_header_editor_fields($entry['type'], $header, $visual, $retry, $navigation);
        if ($entry['type'] === 'post') af_fastnews_featured_editor($entry);
        if ($entry['type'] === 'leaderboard') {
            $posted = $unsaved ? $mybb->get_input('leaderboard', MyBB::INPUT_ARRAY) : [];
            if ($posted) $posted['forums'] ??= [];
            af_fastnews_leaderboard_editor(array_replace($entry['leaderboard'], $posted));
        }
        $visibility = '<label><input name="item[active]" type="checkbox" value="1"'.($entry['active'] ? ' checked' : '').'> '.$e(af_fastnews_lang('show')).'</label>'
            .self::select('item[audience]', af_fastnews_lang('audience'), af_forum_header_audiences(), $entry['audience'])
            .'<label>'.$e(af_fastnews_lang('hdr_group_ids')).'<input name="item[groups]" value="'.$e($entry['groups']).'"></label>';
        if ($collection === 'blocks') {
            echo af_fastnews_builder_fields($panel, $id, $family, $device, $visibility, implode('', $additional));
        } else {
            echo '<details class="af-fastnews-editor-group"><summary>'.$e(af_fastnews_lang('hdr_editor_visibility'))
                .'</summary><div class="af-fastnews-editor-fields">'.$visibility.'</div></details>';
            if ($additional) echo '<details class="af-fastnews-editor-group"><summary>'.$e(af_fastnews_lang('hdr_editor_advanced'))
                .'</summary><div class="af-fastnews-editor-fields">'.implode('', $additional).'</div></details>';
        }
        echo '<div class="af-acp-actions"><button class="af-acp-primary" name="op" value="save">'
            .$e(af_fastnews_lang('hdr_save_draft')).'</button>';
        if ($visual || $entry['type'] === 'post') {
            $anchor = $entry['type'] === 'post' ? '#fastnews-featured-inspection' : self::PREVIEW_ANCHOR;
            echo '<button name="op" value="preview" formaction="'
                .$e($url.$anchor).'">'.$e(af_fastnews_lang($entry['type'] === 'post' ? 'featured_check' : 'hdr_preview_unsaved')).'</button>';
        }
        echo '</div>';
        echo '</form>';
        if ($entry['type'] === 'leaderboard') {
            // The action always refreshes the saved draft, never the values of the open form.
            $snapshot = af_fastnews_leaderboard_snapshot($entry['leaderboard'], true);
            echo '<form class="af-acp-actions" method="post" action="'.$e($url).'">'.self::fields($revision)
                .'<p>'.$e($snapshot ? af_fastnews_lang('leaderboard_updated_at', my_date('Y-m-d H:i', $snapshot['updated_at']))
                    : af_fastnews_lang('leaderboard_no_snapshot')).'</p>'
                .($snapshot && !$snapshot['rows'] ? '<p>'.$e(af_fastnews_lang('leaderboard_empty')).'</p>' : '')
                .'<button name="op" value="refresh_leaderboard">'.$e(af_fastnews_lang('leaderboard_refresh')).'</button></form>';
        }
        echo '<details><summary>'.af_fastnews_lang('delete').'</summary><form method="post" action="'.$e($url).'">'.self::fields($revision)
            .'<p>'.af_fastnews_lang('remove_this_item_from_the_draft').'</p>'
            .'<button class="af-acp-danger" name="op" value="delete">'.af_fastnews_lang('confirm_deletion').'</button></form></details>';
    }
}
