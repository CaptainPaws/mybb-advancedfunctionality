<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_Fastnews_Panel_Admin
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=fastnews&action=layout';
    // MyBB normalizes the reserved request key "id" to an integer.
    private const ITEM_PARAM = 'af_fastnews_block_id';
    private const COLLECTION_PARAM = 'af_fastnews_collection';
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
            return ['loadError' => af_fastnews_builder_text('Не удалось загрузить черновик. Код диагностики',
                'Could not load the draft. Diagnostic ID').' '.$diagnostic];
        }

        $atf = dirname(__DIR__).'/adaptivethemeframework/';
        $visual = is_file($atf.'admin-background-effects.php') && is_file($atf.'admin.php') && is_file($atf.'adaptivethemeframework.php');
        $dependencyError = null;
        if ($visual) {
            try {
                require_once $atf.'adaptivethemeframework.php';
                require_once $atf.'admin.php';
                require_once $atf.'admin-background-effects.php';
            } catch (Throwable $error) {
                $visual = false;
                $dependencyError = $error;
            }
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
        $newsUrl = self::collectionUrl('news', $palette).$scope;
        $base = $collection === 'news' ? $newsUrl : $compositionUrl;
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
        $error = '';
        $submitted = [];
        if ($invalidCollection) {
            $error = 'Коллекция конструктора недоступна.';
        } elseif ($invalidSelection) {
            $error = $bannerRequested
                ? 'В черновике нет блока «Основной баннер».'
                : 'Элемент не найден в выбранной коллекции черновика. Выберите его в списке ниже.';
        } elseif ($mybb->request_method === 'post') {
            $postLimit = ini_parse_quantity((string)ini_get('post_max_size'));
            if (!$mybb->get_input('my_post_key') && $postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
                $error = 'Сервер отклонил размер запроса. Выберите файл меньшего размера.';
            } elseif (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                $error = 'Сессия устарела. Обновите страницу.';
            } elseif (in_array($mybb->get_input('op'), ['publish', 'restore'], true)) {
                try {
                    $published = $mybb->get_input('published_revision');
                    if ($mybb->get_input('op') === 'restore') af_fastnews_header_restore($published);
                    else af_fastnews_header_publish($mybb->get_input('publish_revision'), $published);
                    http_response_code(303);
                    admin_redirect($location.($editing ? self::EDITOR_ANCHOR : self::LIST_ANCHOR));
                } catch (Throwable $failure) {
                    $errorId = af_fastnews_header_diagnostic('change_publication', $failure, [
                        'operation'=>$mybb->get_input('op'), 'revision'=>$revision, 'block_id'=>$id ?: null,
                        'family'=>$family, 'device'=>$device, 'collection'=>$collection,
                    ]);
                    $error = af_fastnews_builder_text('Не удалось изменить публикацию. Код диагностики',
                        'Could not update the publication. Diagnostic ID').' '.$errorId;
                }
            } elseif (!hash_equals($revision, $mybb->get_input('revision'))) {
                $error = 'Шапка уже изменена. Загрузите страницу заново.';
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
            'palette', 'compositionUrl', 'newsUrl', 'base', 'editing', 'location', 'visual', 'error', 'submitted', 'family', 'device', 'previewContext', 'dependencyError');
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
            'compositionUrl' => $compositionUrl, 'newsUrl' => $newsUrl, 'base' => $base,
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
            $error .= ' Перед повторным сохранением выберите файл заново.';
        }
        $alert = $error === '' ? '' : '<p class="error" role="alert">'.htmlspecialchars_uni($error).'</p>';
        $previewFailed = $visual && $editing && $alert !== ''
            && $mybb->request_method === 'post' && $mybb->get_input('op') === 'preview';
        if (!$editing) echo $alert;

        echo '<nav class="af-acp-actions" aria-label="Конструктор">'
            .AF_Admin_UI::link($compositionUrl, 'Композиция', $collection === 'blocks')
            .AF_Admin_UI::link($newsUrl, 'Объявления', $collection === 'news').'</nav>';
        if ($persisted === null) echo '<p>Баннер, приветствие и ссылки включены в начальную композицию. Чтобы применить её, сохраните черновик и опубликуйте его.</p>';
        if ($collection === 'news') echo '<p>Объявления используются общим блоком новостей. Прежний текст FastNews редактируется во вкладке «Контент».</p>';

        if ($collection === 'blocks') {
            self::scope($family, $device, $editing ? $id : '', $compositionUrl, $revision, $previewContext, $palette);
            if (!$editing) af_fastnews_builder_logo($header, $compositionUrl, self::fields($revision), $visual);
        }
        if ($editing) {
            $entry = $panel[$collection][$id];
            $retry = [];
            if ($alert !== '' && $submitted) {
                $entry = self::restoreEditorFields($entry, $submitted);
                $retry = af_fastnews_header_editor_values($entry['type']);
            }
            self::editor($entry, $header, $location, $revision, $collection, $visual, $newsUrl, $previewFailed ? '' : $alert, $retry, $panel, $id, $family, $device);
        }
        self::listing($panel, $base, $revision, $collection, $editing ? $id : '', $family, $device);
        $routing = ['module'=>'advancedfunctionality', 'af_view'=>'fastnews', 'action'=>'layout',
            self::COLLECTION_PARAM=>$collection, 'afn_family'=>$family, 'afn_device'=>$device];
        if ($editing) $routing[self::ITEM_PARAM] = $id;
        if ($previewFailed) echo $alert;
        $previewHeader = $snapshot['data']['header'];
        $previewHeader['panel'] ??= $persisted ?? self::initialLayout($previewHeader);
        if ($mybb->request_method === 'post' && $mybb->get_input('op') === 'preview' && $error === '') {
            $previewContext['afn_source'] = 'draft';
            $previewHeader = array_replace($header, ['panel'=>$panel]);
        }
        af_fastnews_preview_render($previewHeader, $previewContext, $routing, $palette, $revision, $visual, $dependencyError);
        af_fastnews_header_actions($snapshot, $location.($editing ? self::EDITOR_ANCHOR : ''), $editing);
    }

    private static function collectionUrl(string $collection, string $palette): string
    {
        return self::URL.'&'.self::COLLECTION_PARAM.'='.$collection.($palette === '' ? '' : '&accent='.rawurlencode($palette));
    }

    private static function itemUrl(string $base, string $id): string
    {
        return $base.'&'.self::ITEM_PARAM.'='.rawurlencode($id);
    }

    private static function entryTitle(array $entry): string
    {
        return $entry['title'] ?: (af_fastnews_panel_types()[$entry['type']] ?? 'Объявление');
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
            $blocks['b000000000003'] = af_fastnews_panel_record(['title'=>'Полезные ссылки'], 'links');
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
        $next = $base.self::LIST_ANCHOR;
        $stage = 'apply_operation';
        $diagnosticContext = [
            'operation'=>$op, 'collection'=>$collection, 'block_id'=>$id ?: null,
            'family'=>$family, 'device'=>$device, 'revision'=>$snapshot['revision'],
        ];
        try {
            if ($op === 'save_logo' && $collection === 'blocks') {
                af_fastnews_builder_save_logo($stored, $visual, $files);
                $next = $base.'#fastnews-logo';
            } elseif ($op === 'apply_preset' && $collection === 'blocks') {
                af_fastnews_builder_apply_preset($panel, $mybb->get_input('preset'), $family, $device);
            } elseif ($op === 'save_layout' && $id === '') {
                // Commit the initial composition even when no editor is selected.
            } elseif ($op === 'add' || $op === 'copy') {
                if (count($items) >= 24) return 'В этой коллекции может быть до 24 элементов.';
                $type = $collection === 'news' ? 'announcement' : $mybb->get_input('type');
                if ($op === 'copy') {
                    if (!isset($items[$id])) return 'Элемент больше недоступен.';
                    $entry = $items[$id];
                } else {
                    if ($collection === 'blocks' && !isset(af_fastnews_panel_types()[$type])) return 'Выберите тип блока.';
                    $entry = af_fastnews_panel_record(['active'=>false], $type);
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
                $next = self::itemUrl($base, $newId).self::EDITOR_ANCHOR;
            } else {
                if (!isset($items[$id])) return 'Элемент больше недоступен.';
                switch ($op) {
                    case 'move':
                    case 'up':
                    case 'down':
                        if ($collection === 'blocks') {
                            $target = $mybb->get_input('target_zone');
                            $diagnosticContext['zone'] = isset(af_fastnews_builder_zones()[$target]) ? $target : null;
                            af_fastnews_builder_move($panel, $id, $family, $device, $op, $target, $mybb->get_input('before'));
                            // Show the modified snapshot after the fresh GET, even if publication was being inspected.
                            $next = preg_replace('/([&?]afn_source=)published(?=&|$)/', '${1}draft', $base).self::LIST_ANCHOR;
                            break;
                        }
                        if ($op === 'move') return af_fastnews_builder_text('Выберите блок композиции.', 'Select a layout block.');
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
                        break;
                    case 'delete':
                        unset($items[$id]);
                        break;
                    case 'preview':
                    case 'save':
                        $input = $mybb->get_input('item', MyBB::INPUT_ARRAY);
                        $input['active'] = $input['active'] ?? false;
                        $type = $items[$id]['type'];
                        $input += array_intersect_key($items[$id], ['width'=>true, 'position'=>true]);
                        $record = af_fastnews_panel_record($input, $type);
                        if ($collection === 'blocks' && $mybb->get_input('edit_display') === '1') {
                            af_fastnews_builder_save_display($panel, $id, $family, $device,
                                $mybb->get_input('display', MyBB::INPUT_ARRAY));
                        }
                        $items[$id] = $record;
                        foreach (af_fastnews_panel_fields($type) as $key => [$label, $kind]) {
                            $value = $input['params'][$key] ?? '';
                            if ($kind !== 'flag' && $value !== '' && $record['params'][$key] === '') {
                                return 'Проверьте поле «'.$label.'» редактируемого блока.';
                            }
                        }
                        if ($type === 'post' && $record['params']['source'] !== '' && (af_fastnews_panel_target($record['params']['source'])[0] ?? '') !== 'post') {
                            return 'Укажите ID сообщения или прямую ссылку на сообщение этого форума.';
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
                        $next = self::itemUrl($base, $id).self::EDITOR_ANCHOR;
                        break;
                    default:
                        return 'Действие недоступно.';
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
                return $result['error'].' '.af_fastnews_builder_text('Код диагностики', 'Diagnostic ID').' '.$errorId;
            }
        } catch (Throwable $error) {
            $errorId = af_fastnews_header_diagnostic($stage, $error, $diagnosticContext);
            $message = $error instanceof InvalidArgumentException && $stage !== 'save_draft'
                ? $error->getMessage()
                : af_fastnews_builder_text('Не удалось применить изменение черновика.', 'Could not apply the draft change.');
            return $message.' '.af_fastnews_builder_text('Код диагностики', 'Diagnostic ID').' '.$errorId;
        } finally {
            if ($discardUpload && $files) af_atf_background_discard_upload($files);
        }
        log_admin_action('fastnews', 'header panel draft', $collection);
        flash_message('Черновик сохранён.', 'success');
        http_response_code(303);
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

    private static function scope(string $family, string $device, string $id, string $base, string $revision, array $previewContext, string $accent): void
    {
        $e = 'htmlspecialchars_uni';
        $t = 'af_fastnews_builder_text';
        $families = [''=>$t('Общая композиция', 'Shared composition')];
        foreach (af_atf_visual_family_registry() as $key => $profile) {
            $label = $t($profile['label'], ucfirst($key));
            $families[$key] = $label.($profile['ready'] ? '' : ' · '.$t('ресурсы ожидаются', 'resources pending'));
        }
        echo '<section class="af-acp-panel"><h2>'.$t('Композиционные пресеты', 'Composition presets').'</h2>'
            .'<form class="af-acp-actions" method="get" action="index.php">'
            .'<input type="hidden" name="module" value="advancedfunctionality"><input type="hidden" name="af_view" value="fastnews">'
            .'<input type="hidden" name="action" value="layout">'
            .($id === '' ? '' : '<input type="hidden" name="'.self::ITEM_PARAM.'" value="'.$e($id).'">')
            .af_fastnews_builder_select('afn_family', $t('Композиция', 'Composition'), $families, $family)
            .af_fastnews_builder_select('afn_device', $t('Уровень адаптива', 'Responsive layer'), af_fastnews_builder_devices(), $device)
            .'<input type="hidden" name="accent" value="'.$e($accent).'">';
        foreach ($previewContext as $key => $value) {
            echo '<input type="hidden" name="'.$e($key).'" value="'.$e($value).'">';
        }
        echo '<button type="submit">'.$t('Открыть', 'Open').'</button></form>';
        if ($family !== '' && !af_atf_visual_family_registry()[$family]['ready']) {
            echo '<p>'.$t('Переопределения сохранятся в черновике и станут видимы после появления ресурсов семейства.',
                'Overrides are saved in the draft and become visible when family assets are available.').'</p>';
        }
        if ($id === '') {
            echo '<form class="af-acp-actions" method="post" action="'.$e($base).'">'.self::fields($revision)
                .af_fastnews_builder_select('preset', $t('Пресет размещения', 'Placement preset'), af_fastnews_builder_presets(), '')
                .'<button name="op" value="apply_preset">'.$t('Применить к черновику', 'Apply to draft').'</button></form>'
                .'<p><a href="#fastnews-logo">'.$t('Логотип', 'Logo').'</a> · <a href="#fastnews-panel-preview">'
                .$t('Предпросмотр', 'Preview').'</a></p>';
        }
        echo '</section>';
    }

    private static function listing(array $panel, string $base, string $revision, string $collection, string $selected,
        string $family, string $device): void
    {
        $e = 'htmlspecialchars_uni';
        $t = 'af_fastnews_builder_text';
        $zoneLabels = af_fastnews_builder_zones();
        echo '<section id="fastnews-panel-list" tabindex="-1"><h2>'.($collection === 'news'
            ? $t('Объявления', 'Announcements') : $t('Блоки композиции', 'Composition blocks')).'</h2>'
            .'<form class="af-acp-actions" method="post" action="'.$e($base).'">'.self::fields($revision);
        if ($collection === 'blocks') {
            echo self::select('type', $t('Тип блока', 'Block type'), af_fastnews_panel_types(), 'banner')
                .af_fastnews_builder_select('target_zone', $t('Зона', 'Zone'), $zoneLabels, 'panel');
        }
        echo '<button class="af-acp-primary" name="op" value="add">'.($collection === 'news'
            ? $t('Добавить объявление', 'Add announcement') : $t('Добавить блок', 'Add block')).'</button></form>';
        $groups = $collection === 'blocks' ? af_fastnews_builder_layout($panel, $family, $device) : ['news'=>$panel['news']];
        if ($collection === 'blocks') echo '<div class="af-fastnews-zones">';
        foreach ($groups as $zone => $items) {
            if ($collection === 'blocks') echo '<section class="af-acp-panel" data-afn-zone-list="'.$zone.'"><h3>'.$e($zoneLabels[$zone]).'</h3>';
            if (!$items) echo '<p>'.$t('Здесь пока пусто.', 'This area is empty.').'</p>';
            foreach ($items as $id => $display) {
                $entry = $panel[$collection][$id];
                $url = self::itemUrl($base, $id);
                $current = $id === $selected;
                echo '<article class="af-acp-panel"'.($collection === 'blocks' ? ' data-afn-block="'.$e($id).'"' : '').'>'
                    .'<h4>'.$e(self::entryTitle($entry)).'</h4>'
                    .($current ? AF_Admin_UI::badge($t('Редактируется', 'Editing'), 'success') : '')
                    .AF_Admin_UI::badge($entry['active'] ? $t('Включён', 'Enabled') : $t('Отключён', 'Disabled'), $entry['active'] ? 'success' : 'neutral')
                    .'<form class="af-acp-actions" method="post" action="'.$e($url).'">'.self::fields($revision)
                    .AF_Admin_UI::link($url.self::EDITOR_ANCHOR, $t('Редактировать', 'Edit'), $current)
                    .'<button name="op" value="up">'.$t('Выше', 'Up').'</button><button name="op" value="down">'.$t('Ниже', 'Down').'</button>'
                    .'<button name="op" value="toggle">'.($entry['active'] ? $t('Отключить', 'Disable') : $t('Включить', 'Enable')).'</button>'
                    .'<button name="op" value="copy">'.$t('Дублировать', 'Duplicate').'</button>';
                if ($collection === 'blocks') {
                    echo af_fastnews_builder_select('target_zone', $t('Зона назначения', 'Destination zone'), $zoneLabels, $zone)
                        .'<button name="op" value="move">'.$t('Переместить', 'Move').'</button>';
                }
                echo '</form></article>';
            }
            if ($collection === 'blocks') echo '</section>';
        }
        if ($collection === 'blocks') echo '</div>';
        echo '</section>';
    }

    private static function editor(array $entry, array $header, string $url, string $revision, string $collection, bool $visual, string $newsUrl, string $alert, array $retry, array $panel, string $id, string $family, string $device): void
    {
        $e = 'htmlspecialchars_uni';
        $effects = '';
        if ($entry['type'] === 'banner' && $visual) {
            $effects = ' data-atf-background-editor="'.$e(json_encode(af_atf_background_effects([]))).'"'
                .' data-atf-effect-prefix="atf_header_effects" data-atf-image="'.$e(af_fastnews_banner_source($header)).'"';
        }
        echo '<form id="fastnews-block-editor" tabindex="-1" aria-labelledby="fastnews-block-title" class="af-acp-panel atf-acp-header" data-af-fastnews-panel-form method="post" enctype="multipart/form-data" action="'.$e($url.self::EDITOR_ANCHOR).'"'.$effects.'>'.self::fields($revision)
            .'<h2 id="fastnews-block-title">Редактирование: '.$e(self::entryTitle($entry)).'</h2>'.$alert
            .'<div class="atf-acp-fields"><label>Заголовок<input name="item[title]" value="'.$e($entry['title']).'"></label>'
            .'<label><input name="item[active]" type="checkbox" value="1"'.($entry['active'] ? ' checked' : '').'> Показывать</label>'
            .self::select('item[audience]', 'Аудитория', af_forum_header_audiences(), $entry['audience'])
            .'<label>ID групп через запятую<input name="item[groups]" value="'.$e($entry['groups']).'"></label>';
        echo '</div>';
        if ($collection === 'blocks') echo af_fastnews_builder_fields($panel, $id, $family, $device);
        if ($entry['type'] === 'news') {
            echo '<p>Здесь задаются параметры блока. Объявления для него редактируются в общей коллекции черновика.</p>'
                .'<div class="af-acp-actions">'.AF_Admin_UI::link($newsUrl.self::LIST_ANCHOR, 'Управление объявлениями').'</div>';
        }
        foreach (af_fastnews_panel_fields($entry['type']) as $key => [$label, $kind, $limit]) {
            $name = 'item[params]['.$key.']';
            $value = $entry['params'][$key];
            if ($kind === 'flag') {
                echo '<p><label><input type="checkbox" name="'.$name.'" value="1"'.($value ? ' checked' : '').'>'.$e($label).'</label></p>';
            } elseif ($kind === 'text') {
                echo '<p><label>'.$e($label).'<textarea name="'.$name.'" rows="4" maxlength="'.$limit.'">'.$e($value).'</textarea></label></p>';
            } else {
                $type = in_array($kind, ['number','date'], true) ? $kind : 'text';
                echo '<p><label>'.$e($label).'<input type="'.$type.'" name="'.$name.'" value="'.$e((string)$value).'"></label></p>';
                if ($kind === 'image' && $visual) {
                    $image = $value === '' || str_starts_with($value, '#') ? '' : af_fastnews_panel_absolute($value);
                    echo af_atf_background_upload_control('Перетащите изображение или выберите файл')
                        .'<img data-af-fastnews-image-preview data-saved-image="'.$e($value === '' ? '' : $image).'" class="af-fastnews-promo"'
                        .($image === '' ? ' hidden' : ' src="'.$e($image).'"').' alt="Предпросмотр изображения">';
                }
            }
        }
        af_fastnews_header_editor_fields($entry['type'], $header, $visual, $retry);
        if ($visual) {
            echo '<div class="af-acp-actions"><button name="op" value="preview" formaction="'
                .$e($url.self::PREVIEW_ANCHOR).'">Предпросмотр без сохранения</button></div>';
        }
        echo '</form>'
            .'<details><summary>'.af_fastnews_builder_text('Удаление', 'Delete').'</summary><form method="post" action="'.$e($url).'">'.self::fields($revision)
            .'<p>'.af_fastnews_builder_text('Удалить этот элемент из черновика?', 'Remove this item from the draft?').'</p>'
            .'<button class="af-acp-danger" name="op" value="delete">'.af_fastnews_builder_text('Подтвердить удаление', 'Confirm deletion').'</button></form></details>';
    }
}
