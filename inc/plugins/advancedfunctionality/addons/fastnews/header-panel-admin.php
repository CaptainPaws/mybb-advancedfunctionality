<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_Fastnews_Panel_Admin
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=fastnews&action=layout';

    public static function dispatch(): void
    {
        global $mybb, $db;
        af_fastnews_header_migrate();
        $row = $db->fetch_array($db->simple_select('settings', 'sid,value', "name='af_fastnews_header_config'", ['limit'=>1]));
        if (!$row) {
            echo '<p class="error">Хранилище шапки недоступно.</p>';
            return;
        }

        $atf = dirname(__DIR__).'/adaptivethemeframework/';
        $visual = is_file($atf.'admin-background-effects.php') && is_file($atf.'admin.php') && is_file($atf.'adaptivethemeframework.php');
        if ($visual) {
            require_once $atf.'adaptivethemeframework.php';
            require_once $atf.'admin.php';
            require_once $atf.'admin-background-effects.php';
            AF_Admin_Adaptivethemeframework::previewAssets();
            AF_Admin_Adaptivethemeframework::asset('admin.css');
            AF_Admin_Adaptivethemeframework::asset('background-layer.css');
            AF_Admin_Adaptivethemeframework::asset('background-upload.js');
            echo '<script src="'.htmlspecialchars_uni(af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/panel-admin.js')).'" defer></script>';
            echo af_adaptivethemeframework_frame_library();
        }

        $raw = (string)$row['value'];
        $stored = (array)json_decode($raw, true);
        $header = af_forum_header_validate($stored)[0];
        $persisted = af_fastnews_panel_config($stored['panel'] ?? null);
        if (isset($stored['panel']) && $persisted === null) {
            echo '<p class="error">Версия конфигурации шапки не поддерживается этим редактором.</p>';
            return;
        }
        $panel = $persisted ?? self::initialLayout($header);
        $revision = hash('sha256', $raw);
        $collection = $mybb->get_input('collection') === 'news' ? 'news' : 'blocks';
        $base = self::URL.($collection === 'news' ? '&collection=news' : '');
        $id = $mybb->get_input('id');
        $palette = $mybb->get_input('accent');
        if ($mybb->request_method === 'post') {
            $postLimit = ini_parse_quantity((string)ini_get('post_max_size'));
            if (!$mybb->get_input('my_post_key') && $postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
                echo '<p class="error">Сервер отклонил размер запроса. Выберите файл меньшего размера.</p>';
            } elseif (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                echo '<p class="error">Сессия устарела. Обновите страницу.</p>';
            } elseif (!hash_equals($revision, $mybb->get_input('revision'))) {
                echo '<p class="error">Шапка уже изменена. Загрузите страницу заново.</p>';
            } else {
                $error = self::change($row, $stored, $panel, $collection, $id, $base, $visual);
                if ($error !== '') echo '<p class="error">'.htmlspecialchars_uni($error).'</p>';
            }
        }

        echo '<nav class="af-acp-actions" aria-label="Конструктор">'
            .AF_Admin_UI::link(self::URL, 'Композиция')
            .AF_Admin_UI::link(self::URL.'&collection=news', 'Объявления')
            .AF_Admin_UI::link('index.php?module=advancedfunctionality&af_view=fastnews&action=header', 'Баннер и быстрые ссылки').'</nav>';
        if ($persisted === null) echo '<p>После первого сохранения главная будет использовать эту композицию. Баннер, приветствие и ссылки внесены в черновик.</p>';
        if ($collection === 'news') echo '<p>Объявления используются общим блоком новостей. Прежний текст FastNews редактируется во вкладке «Контент».</p>';

        $paletteSelect = self::paletteSelect($visual, $palette);
        if (isset($panel[$collection][$id])) {
            self::editor($panel[$collection][$id], $base.'&id='.$id, $revision, $collection, $paletteSelect, $visual);
        } else {
            self::listing($panel[$collection], $base, $revision, $collection);
            if ($paletteSelect !== '') {
                echo '<form class="af-acp-actions" method="get" action="index.php">'
                    .'<input type="hidden" name="module" value="advancedfunctionality"><input type="hidden" name="af_view" value="fastnews">'
                    .'<input type="hidden" name="action" value="layout"><input type="hidden" name="collection" value="'.$collection.'">'
                    .$paletteSelect.'<button type="submit">Обновить предпросмотр</button></form>';
            }
        }
        if ($visual) {
            $policy = af_atf_style_policy();
            $preset = $policy['presets'][$palette] ?? $policy['presets'][$policy['defaults']['accent']];
            $header['panel'] = $panel;
            echo '<section class="af-acp-panel atf-acp-preview"><h3>Предпросмотр композиции</h3>'
                .'<div class="atf-index af-acp-preview-surface" style="'.htmlspecialchars_uni(af_atf_style_tokens($preset)).';--atf-color-surface:#101d2d">'
                .(af_atf_render_header_panel($header, empty($mybb->user['uid']) ? 'guest' : 'member', true) ?: '<p>Нет доступных для предпросмотра блоков.</p>')
                .'</div></section>';
        }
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
        return ['version'=>1, 'blocks'=>$blocks, 'news'=>[]];
    }

    private static function change(array $row, array $stored, array &$panel, string $collection, string $id, string $base, bool $visual): string
    {
        global $mybb, $db;
        $op = $mybb->get_input('op');
        $items = &$panel[$collection];
        $files = [];
        $committed = false;
        $next = $base;
        try {
            if ($op === 'add' || $op === 'copy') {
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
                $next .= '&id='.$newId;
            } else {
                if (!isset($items[$id])) return 'Элемент больше недоступен.';
                switch ($op) {
                    case 'up':
                    case 'down':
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
                        $record = af_fastnews_panel_record($input, $type);
                        foreach (af_fastnews_panel_fields($type) as $key => [, $kind]) {
                            $value = $input['params'][$key] ?? '';
                            if (in_array($kind, ['url','image','icon','date'], true) && $value !== '' && $record['params'][$key] === '') {
                                return 'Проверьте URL, дату и обозначение иконки.';
                            }
                        }
                        if ($type === 'post' && $record['params']['source'] !== '' && (af_fastnews_panel_target($record['params']['source'])[0] ?? '') !== 'post') {
                            return 'Укажите ID сообщения или прямую ссылку на сообщение этого форума.';
                        }
                        $items[$id] = $record;
                        if ($op === 'preview') return '';
                        $upload = $_FILES['atf_background_file'] ?? [];
                        if ($visual && in_array($type, ['promo','announcement'], true) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $files = af_atf_background_upload($upload);
                            $items[$id]['params']['image'] = $files['image'];
                        }
                        $next .= '&id='.$id;
                        break;
                    default:
                        return 'Действие недоступно.';
                }
            }

            $stored['panel'] = $panel;
            $json = json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false || strlen($json) > 63000) return 'Превышен общий объём конфигурации. Сократите тексты или число элементов.';
            if ($json !== $row['value']) {
                $db->update_query('settings', ['value'=>$db->escape_string($json)],
                    "sid=".(int)$row['sid']." AND name='af_fastnews_header_config' AND value='".$db->escape_string((string)$row['value'])."'");
                if ($db->affected_rows() !== 1) return 'Конфигурация уже изменена в другой сессии.';
                $committed = true;
                af_rebuild_and_reload_settings();
            }
        } catch (RuntimeException $error) {
            return $error->getMessage();
        } finally {
            if (!$committed && $files) af_atf_background_discard_upload($files);
        }
        log_admin_action('fastnews', 'header panel', $collection);
        flash_message('Конфигурация сохранена.', 'success');
        admin_redirect($next);
        return '';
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

    private static function paletteSelect(bool $visual, string $accent): string
    {
        if (!$visual) return '';
        $policy = af_atf_style_policy();
        return self::select('accent', 'Пресет предпросмотра', array_map(static fn(array $preset): string => $preset['label'], $policy['presets']), $accent ?: $policy['defaults']['accent']);
    }

    private static function listing(array $items, string $base, string $revision, string $collection): void
    {
        $e = 'htmlspecialchars_uni';
        echo '<form class="af-acp-actions" method="post" action="'.$e($base).'">'.self::fields($revision)
            .($collection === 'blocks' ? self::select('type', 'Тип блока', af_fastnews_panel_types(), 'banner') : '')
            .'<button class="af-acp-primary" name="op" value="add">'.($collection === 'news' ? 'Добавить объявление' : 'Добавить блок').'</button></form>';
        foreach ($items as $id => $entry) {
            $url = $base.'&id='.$id;
            echo '<section class="af-acp-panel"><h3>'.$e($entry['title'] ?: (af_fastnews_panel_types()[$entry['type']] ?? 'Объявление')).'</h3>'
                .AF_Admin_UI::badge($entry['active'] ? 'Включён' : 'Отключён', $entry['active'] ? 'success' : 'neutral')
                .'<form class="af-acp-actions" method="post" action="'.$e($url).'">'.self::fields($revision)
                .AF_Admin_UI::link($url, 'Редактировать')
                .'<button name="op" value="up">Выше</button><button name="op" value="down">Ниже</button>'
                .'<button name="op" value="toggle">'.($entry['active'] ? 'Отключить' : 'Включить').'</button>'
                .'<button name="op" value="copy">Дублировать</button></form></section>';
        }
    }

    private static function editor(array $entry, string $url, string $revision, string $collection, string $palette, bool $visual): void
    {
        $e = 'htmlspecialchars_uni';
        echo '<form class="af-acp-panel" data-af-fastnews-panel-form method="post" enctype="multipart/form-data" action="'.$e($url).'">'.self::fields($revision)
            .'<div class="atf-acp-fields"><label>Заголовок<input name="item[title]" value="'.$e($entry['title']).'"></label>'
            .'<label><input name="item[active]" type="checkbox" value="1"'.($entry['active'] ? ' checked' : '').'> Показывать</label>'
            .self::select('item[audience]', 'Аудитория', af_forum_header_audiences(), $entry['audience'])
            .'<label>ID групп через запятую<input name="item[groups]" value="'.$e($entry['groups']).'"></label>';
        if ($collection === 'blocks') {
            echo self::select('item[width]', 'Ширина', af_fastnews_panel_widths(), (string)$entry['width'])
                .self::select('item[position]', 'Расположение', ['flow'=>'По порядку в текущем ряду', 'row'=>'С новой строки'], $entry['position']);
        }
        echo '</div>';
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
        echo '<div class="af-acp-actions">'.$palette.'<button name="op" value="preview">Предпросмотр без сохранения</button>'
            .'<button class="af-acp-primary" name="op" value="save">Сохранить</button></div></form>'
            .'<details><summary>Удаление</summary><form method="post" action="'.$e($url).'">'.self::fields($revision)
            .'<button class="af-acp-danger" name="op" value="delete">Удалить элемент</button></form></details>';
    }
}
