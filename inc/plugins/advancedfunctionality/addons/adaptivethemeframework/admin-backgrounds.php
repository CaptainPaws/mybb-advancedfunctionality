<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');
require_once __DIR__.'/admin-background-effects.php';

class AF_ATF_Admin_Backgrounds
{
    private static function url(array $params = []): string
    {
        return AF_Admin_Adaptivethemeframework::libraryProviderUrl('backgrounds', $params);
    }

    private static function inStudio(): bool
    {
        global $mybb;
        return $mybb->get_input('atf_tab') === 'studio';
    }

    private static function studioUpload(): string
    {
        global $lang;
        return AF_Admin_UI::link(AF_Admin_Adaptivethemeframework::url('studio',
            ['studio_area'=>'library','library_view'=>'upload']), $lang->atf_studio_legacy_background_upload, true);
    }

    public static function dispatch(): void
    {
        global $mybb;
        $new = $mybb->get_input('atf_new') === '1';
        if (self::inStudio() && $new) {
            echo self::studioUpload();
            return;
        }
        $trace = new AF_ATF_Admin_Save_Trace('Фоновые изображения', $new);
        $trace->add('Обработчик', 'Достигнут');
        $state = af_atf_config_library('backgrounds');
        $readError = AF_ATF_Admin_Library_Storage::readError($state);
        if ($readError !== '') {
            echo '<p class="error" data-atf-bg-save-error>'.af_atf_header_escape($readError).'</p>';
            $trace->output('Чтение БД: '.$readError);
            return;
        }
        $library = $state['library'];
        $revision = $state['revision'];
        $id = $mybb->get_input('atf_background');
        if ($new) $id = '';
        $entry = $new ? self::newEntry($library) : ($library['records'][$id] ?? null);
        if ($id === 'default') $entry = $library['stock'] + ['customized'=>(bool)$library['stock']] + self::newEntry($library);
        $error = '';

        if ($mybb->request_method === 'post') {
            $trace->add('Параметры', ['действие сохранения'=>$mybb->get_input('atf_background_action') === 'save',
                'форма'=>$mybb->get_input('atf_background_data', MyBB::INPUT_ARRAY) !== [],
                'ревизия'=>$mybb->get_input('atf_revision') !== '', 'файл'=>isset($_FILES['atf_background_file']),
                'целевой объект'=>$entry !== null]);
            $postLimit = ini_parse_quantity((string)ini_get('post_max_size'));
            if (!$mybb->get_input('my_post_key') && $postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
                $error = 'Сервер отклонил размер запроса. Выберите файл меньшего размера.';
            } elseif (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                $error = 'Проверка сеанса не пройдена. Войдите в ACP и повторите действие.';
            } else {
                $error = self::save($library, $state, $revision, $id, $entry, $new, $trace);
            }
        }

        if ($mybb->request_method === 'post' && $error === ''
            && ($mybb->get_input('atf_background_async') === '1' || $mybb->get_input('atf_trace') === '1')) return;
        if ($error !== '') {
            echo '<p class="error" data-atf-bg-save-error>'.af_atf_header_escape($error).'</p>';
            $trace->output($error);
        }
        if ($error !== '' && $entry !== null && $mybb->request_method === 'post'
            && $mybb->get_input('atf_background_action') === 'save') {
            $draft = $mybb->get_input('atf_background_data', MyBB::INPUT_ARRAY);
            if (is_string($draft['label'] ?? null)) $entry['label'] = $draft['label'];
            if (is_string($draft['order'] ?? null) && preg_match('/^\d{1,4}$/D', $draft['order'])) {
                $entry['order'] = (int)$draft['order'];
            }
            if ($id !== 'default') $entry['enabled'] = ($draft['enabled'] ?? '') === '1';
            if (is_array($draft['effects'] ?? null)) $entry['effects'] = af_atf_background_effects($draft['effects']);
            $revision = $mybb->get_input('atf_revision');
        }
        if ($entry !== null) self::editor($entry, $id, $new, $revision);
        else self::library($library, $revision);
    }

    private static function newEntry(array $library): array
    {
        return [
            'label'=>'', 'image'=>'', 'thumbnail'=>'', 'original'=>'', 'enabled'=>true,
            'order'=>count($library['records']) * 10, 'effects'=>af_atf_background_effects([]),
        ];
    }

    private static function save(array $library, array $state, string $revision, string $id, ?array &$entry, bool $new, AF_ATF_Admin_Save_Trace $trace): string
    {
        global $mybb;
        if (!hash_equals($revision, $mybb->get_input('atf_revision'))) {
            return 'Библиотека изменилась. Обновите страницу и повторите действие.';
        }

        $action = $mybb->get_input('atf_background_action');
        $stock = $id === 'default';
        $isDefault = $library['default'] === $id;
        $edit = '';
        $notice = 'Библиотека фоновых изображений обновлена.';
        $files = [];
        $discard = true;
        try {
            switch ($action) {
                case 'policy':
                    $library['enabled'] = $mybb->get_input('atf_background_enabled') === '1';
                    $library['allow_none'] = $mybb->get_input('atf_background_allow_none') === '1';
                    if (!$library['allow_none'] && $library['default'] === 'none') $library['default'] = 'default';
                    break;
                case 'default':
                    if ($new || ($id === 'none' && !$library['allow_none'])
                        || (!in_array($id, ['default','none'], true)
                            && (!$entry || !$entry['enabled'] || !af_atf_background_file($entry['image'])))) {
                        return 'Выберите доступный фон.';
                    }
                    $library['default'] = $id;
                    break;
                case 'toggle':
                    if (!$entry || $new || $stock) return 'Фон недоступен.';
                    if ($isDefault && $entry['enabled']) return 'Сначала назначьте другой фон по умолчанию.';
                    $library['records'][$id]['enabled'] = !$entry['enabled'];
                    break;
                case 'delete':
                    if (!$entry || $new || $stock || $mybb->get_input('atf_confirm_delete') !== '1') return 'Подтвердите удаление.';
                    if ($isDefault) return 'Сначала назначьте другой фон по умолчанию.';
                    $referenced = self::hasReferences($library['records'], $id, $entry);
                    unset($library['records'][$id]);
                    $notice = $referenced
                        ? 'Запись удалена. Изображение сохранено, поскольку есть ссылки или пользовательские предпочтения.'
                        : 'Запись удалена из библиотеки. Файлы сохранены для совместимости с внешними ссылками.';
                    break;
                case 'restore_stock':
                    if (!$stock) return 'Действие недоступно.';
                    $library['stock'] = [];
                    $notice = 'Восстановлен исходный фон темы MyBB.';
                    break;
                case 'save':
                    if (!$entry) return 'Фон недоступен.';
                    $input = $mybb->get_input('atf_background_data', MyBB::INPUT_ARRAY);
                    $label = is_string($input['label'] ?? null) ? trim($input['label']) : '';
                    $order = $input['order'] ?? null;
                    $effects = is_array($input['effects'] ?? null) ? af_atf_background_effects($input['effects'], true) : null;
                    $enabled = ($input['enabled'] ?? '') === '1';
                    if ($effects === null || (!$stock && ($label === '' || strlen($label) > 180
                        || !is_string($order) || !preg_match('/^\d{1,4}$/D', $order)))) {
                        return 'Проверьте название, порядок и диапазоны эффектов.';
                    }
                    if ($isDefault && !$enabled && !$stock) return 'Сначала назначьте другой фон по умолчанию.';
                    if ($new && count($library['records']) >= 36) return 'В библиотеке может быть до 36 фонов.';
                    $trace->add('Валидация', 'OK');
                    $entry['effects'] = $effects;
                    if (!$stock) $entry = array_replace($entry, ['label'=>$label,'order'=>(int)$order,'enabled'=>$enabled]);
                    $upload = $_FILES['atf_background_file'] ?? [];
                    if ($new || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        if (self::inStudio()) {
                            global $lang;
                            return $lang->atf_studio_legacy_background_scope;
                        }
                        $files = af_atf_background_upload($upload);
                        register_shutdown_function(static function () use (&$discard, &$files): void {
                            if ($discard) af_atf_background_discard_upload($files);
                        });
                    }
                    if ($new) {
                        do { $id = 'bg-'.bin2hex(random_bytes(9)); } while (isset($library['records'][$id]));
                    }
                    if ($stock) {
                        $library['stock'] = [
                            'image'=>$files['image'] ?? $entry['image'],
                            'thumbnail'=>$files['thumbnail'] ?? $entry['thumbnail'],
                            'original'=>$files['original'] ?? $entry['original'],
                            'effects'=>$effects,
                        ];
                    } else {
                        $library['records'][$id] = array_replace($entry, $files);
                    }
                    $edit = $new ? '' : $id;
                    $notice = $new ? 'Фон добавлен в библиотеку.' : 'Изменения фона сохранены.';
                    break;
                default:
                    return 'Действие недоступно.';
            }

            $trace->add('Валидация', 'OK');
            // Once a write is possible, retain the upload until the DB proves it is unused.
            $discard = false;
            $error = AF_ATF_Admin_Library_Storage::write('backgrounds', $state, $library, $trace);
            if ($error !== '') return $error;
            flash_message($notice, 'success');
            $destination = self::url($edit === '' ? [] : ['atf_background'=>$edit]);
            if ($mybb->get_input('atf_background_async') === '1') {
                $trace->output($notice);
                echo '<span hidden data-atf-bg-saved="'.af_atf_header_escape($destination).'"></span>';
            } elseif ($trace->output($notice)) {
                echo AF_Admin_UI::link($destination, 'К сохранённым значениям');
            } else {
                admin_redirect($destination);
            }
            return '';
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        } finally {
            if ($discard && $files) {
                af_atf_background_discard_upload($files);
                $files = [];
            }
        }
    }

    private static function hasReferences(array $records, string $id, array $entry): bool
    {
        global $db;
        foreach ($records as $other => $record) {
            if ($other !== $id && array_intersect(
                array_filter([$entry['image'], $entry['thumbnail'], $entry['original']]),
                [$record['image'], $record['thumbnail'], $record['original']]
            )) return true;
        }
        $banner = af_atf_header_settings()['banner_url'];
        if ($banner !== '' && af_atf_header_absolute_url($banner) === af_atf_style_url($entry['image'])) return true;
        if (!af_adaptivethemeframework_preferences_available()) return false;
        $fragment = $db->escape_string('"background":"'.$id.'"');
        return (bool)$db->fetch_array($db->simple_select(AF_PRESENTATION_PREFERENCES_TABLE_NAME, 'uid',
            "preference_key='forum_style' AND preference_value LIKE '%".$fragment."%'", ['limit'=>1]));
    }

    private static function hidden(string $revision): string
    {
        global $mybb;
        return '<input type="hidden" name="my_post_key" value="'.af_atf_header_escape($mybb->post_code).'">'
            .'<input type="hidden" name="atf_revision" value="'.af_atf_header_escape($revision).'">';
    }

    private static function library(array $library, string $revision): void
    {
        global $lang;
        $e = 'af_atf_header_escape';
        if (self::inStudio()) {
            echo '<p>'.AF_Admin_UI::e($lang->atf_studio_legacy_background_scope).'</p><div class="af-acp-actions">'
                .self::studioUpload().AF_Admin_UI::link(AF_Admin_Adaptivethemeframework::url('backgrounds'),
                    $lang->atf_studio_legacy_background_tab).'</div>';
        }
        echo '<form class="af-acp-panel atf-acp-card atf-acp-bg-policy" method="post" action="'.$e(self::url()).'">'
            .self::hidden($revision).'<input type="hidden" name="atf_background_action" value="policy">'
            .'<label><input type="checkbox" name="atf_background_enabled" value="1"'.($library['enabled'] ? ' checked' : '').'> Выбор фона в AdvancedMenu</label>'
            .'<label><input type="checkbox" name="atf_background_allow_none" value="1"'.($library['allow_none'] ? ' checked' : '').'> Разрешить «Без изображения»</label>'
            .'<button type="submit">Сохранить доступность</button></form>'
            .(self::inStudio() ? '' : '<div class="atf-acp-bg-add">'.AF_Admin_UI::link(self::url(['atf_new'=>'1']), 'Добавить фон', true).'</div>');
        $policy = af_atf_style_policy();
        $effectiveDefault = $policy['defaults']['background'];
        echo '<div class="atf-acp-preset-grid">';
        $special = ['default'=>'Штатный фон форума'] + ($library['allow_none'] ? ['none'=>'Без изображения'] : []);
        foreach ($special as $id => $label) {
            $thumbnail = $id === 'default' ? ($policy['stock']['thumbnail'] ?? '') : '';
            echo '<article class="af-acp-panel atf-acp-card atf-acp-library-card">';
            if ($thumbnail !== '') {
                echo '<img class="atf-acp-bg-thumb" src="'.$e(af_atf_style_url($thumbnail)).'" alt="" loading="lazy">';
            } else {
                $themePreview = $id === 'default';
                echo '<div class="atf-acp-bg-thumb atf-acp-bg-thumb--symbol" aria-hidden="true"'
                    .($themePreview ? ' data-atf-stock-thumbnail' : '').'>'.AF_Admin_UI::icon($id === 'none' ? 'overview' : 'platform').'</div>';
                if ($themePreview) {
                    AF_Admin_Adaptivethemeframework::asset('background-admin.js');
                    echo self::stockSource();
                }
            }
            echo '<h3>'.$label.'</h3>';
            if ($id === 'default') echo AF_Admin_UI::link(self::url(['atf_background'=>$id]), 'Редактировать');
            if ($effectiveDefault === $id) echo '<div class="atf-acp-status">'.AF_Admin_UI::badge('По умолчанию', 'pending').'</div>';
            else echo '<form method="post" action="'.$e(self::url(['atf_background'=>$id])).'">'.self::hidden($revision)
                .'<button class="button" name="atf_background_action" value="default">Назначить по умолчанию</button></form>';
            echo '</article>';
        }

        foreach ($library['records'] as $id => $entry) {
            $default = $library['default'] === $id;
            $file = af_atf_background_file($entry['image']);
            $thumb = af_atf_background_file($entry['thumbnail']) ? $entry['thumbnail'] : $entry['image'];
            $edit = $e(self::url(['atf_background'=>$id]));
            echo '<article class="af-acp-panel atf-acp-card atf-acp-library-card">';
            if ($file) {
                $size = @getimagesize($file);
                $original = $entry['original'] !== '' ? MYBB_ROOT.$entry['original'] : $file;
                $bytes = is_file($original) ? (int)filesize($original) : (int)filesize($file);
                echo '<img class="atf-acp-bg-thumb" src="'.$e(af_atf_style_url($thumb)).'" alt="" loading="lazy">'
                    .'<p>'.($size ? $size[0].' × '.$size[1].' px · ' : '').number_format($bytes / 1024, 1, ',', ' ').' КБ</p>';
            }
            $status = !$file ? AF_Admin_UI::badge('Файл недоступен', 'error')
                : ($entry['enabled'] ? AF_Admin_UI::badge('Доступен', 'success') : AF_Admin_UI::badge('Отключён'));
            echo '<h3>'.$e($entry['label']).'</h3><div class="atf-acp-status">'.$status
                .($effectiveDefault === $id ? AF_Admin_UI::badge('По умолчанию', 'pending') : '').'</div><p>Порядок '.$entry['order'].'</p>'
                .'<div class="atf-acp-actions"><a class="button" href="'.$edit.'">Редактировать</a>'
                .'<a class="button" href="'.$edit.'#atf-bg-upload">Заменить</a></div>'
                .'<details><summary>Действия</summary><form class="atf-acp-actions" method="post" action="'.$edit.'">'.self::hidden($revision);
            if (!$default) {
                echo '<button class="button" name="atf_background_action" value="toggle">'.($entry['enabled'] ? 'Отключить' : 'Включить').'</button>';
                if ($file && $entry['enabled']) echo '<button class="button" name="atf_background_action" value="default">Назначить по умолчанию</button>';
                echo '<label><input type="checkbox" name="atf_confirm_delete" value="1"> Подтверждаю удаление записи</label>'
                    .'<button class="af-acp-danger" name="atf_background_action" value="delete">Удалить</button>';
            } else {
                echo '<p>Чтобы отключить или удалить фон, сначала назначьте другой фон по умолчанию.</p>';
            }
            echo '</form></details></article>';
        }
        echo '</div>';
    }

    private static function editor(array $entry, string $id, bool $new, string $revision): void
    {
        $e = 'af_atf_header_escape';
        $image = af_atf_background_file($entry['image']) ? af_atf_style_url($entry['image']) : '';
        $base = $e(self::url());
        $action = $e(self::url($new ? ['atf_new'=>'1'] : ['atf_background'=>$id]));
        $tokens = af_atf_background_tokens($entry['effects'], $image);
        $defaults = $e(json_encode(af_atf_background_effects([])));
        AF_Admin_Adaptivethemeframework::asset('background-upload.js');
        AF_Admin_Adaptivethemeframework::asset('background-admin.js');
        $stock = $id === 'default';
        echo '<p><a href="'.$base.'">К библиотеке</a> '
            .($new ? '' : AF_Admin_Adaptivethemeframework::familyAssignmentsLink('background',$id)).'</p>';
        echo '<form class="atf-acp-bg-editor" method="post" enctype="multipart/form-data" action="'.$action.'"'
            .' data-atf-bg-save data-atf-background-editor="'.$defaults.'" data-atf-image="'.$e($image).'"'
            .'>'.self::hidden($revision)
            .'<input type="hidden" name="atf_background_action" value="save">'
            .'<div class="atf-acp-bg-layout">';
        self::preview($tokens, $image === '');
        if ($stock && $image === '') {
            echo self::stockSource();
        }
        global $lang;
        echo '<div class="atf-acp-bg-controls"><fieldset id="atf-bg-upload" class="af-acp-panel atf-acp-card"><legend>'.($new ? 'Новый фон' : 'Настройки фона').'</legend>';
        if (self::inStudio()) {
            echo '<p>'.AF_Admin_UI::e($lang->atf_studio_legacy_background_scope).'</p>'.self::studioUpload()
                .AF_Admin_UI::link(AF_Admin_Adaptivethemeframework::url('backgrounds', ['atf_background'=>$id]),
                    $lang->atf_studio_legacy_background_tab);
        } else {
            echo af_atf_background_upload_control($new ? 'Перетащите изображение или выберите файл' : 'Перетащите или выберите замену', $new);
        }
        if ($stock) {
            echo '<p>Штатный фон используется, когда фон по умолчанию не выбран из коллекции. Здесь можно настроить исходное изображение темы или загрузить замену.</p></fieldset>';
        } else {
            echo '<div class="atf-acp-fields"><label>Название<input class="textbox" name="atf_background_data[label]" value="'.$e($entry['label']).'" required></label>'
                .'<label>Порядок<input class="textbox" type="number" min="0" max="9999" required name="atf_background_data[order]" value="'.$entry['order'].'"></label>'
                .'<label><input type="checkbox" name="atf_background_data[enabled]" value="1"'.($entry['enabled'] ? ' checked' : '').'> Доступен пользователям</label></div></fieldset>';
        }

        af_atf_background_admin_controls('atf_background_data[effects]', $entry['effects']);
        echo '</div></div><div class="af-acp-panel atf-acp-bg-actions">'
            .'<p data-atf-bg-save-status role="status" hidden></p><div class="atf-acp-actions">'
            .'<button class="af-acp-primary" type="submit" data-atf-save-button>'.($new ? 'Сохранить фон' : 'Сохранить изменения').'</button>'
            .'<button type="button" data-atf-reset-all>Сбросить эффекты</button>'
            .AF_Admin_UI::link(self::url(), 'Отмена').AF_ATF_Admin_Save_Trace::control();
        if ($stock && $entry['customized']) echo '<button form="atf-restore-stock" type="submit">Восстановить исходное оформление</button>';
        echo '</div></div></form>';
        if ($stock) echo '<form id="atf-restore-stock" method="post" action="'.$action.'">'.self::hidden($revision)
            .'<input type="hidden" name="atf_background_action" value="restore_stock"></form>';
    }

    private static function stockSource(): string
    {
        return '<iframe class="atf-acp-bg-source" aria-hidden="true" tabindex="-1" title="Исходный фон темы"'
            .' sandbox="allow-same-origin" data-atf-stock-source="'.af_atf_header_escape(af_atf_style_url('index.php')).'"></iframe>';
    }

    private static function preview(string $tokens, bool $empty): void
    {
        $e = 'af_atf_header_escape';
        $policy = af_atf_style_policy();
        $active = $policy['defaults']['accent'];
        echo '<section class="af-acp-panel atf-acp-card atf-acp-preview atf-acp-bg-preview"><h3>Предпросмотр</h3>'
            .'<label>Цветовой пресет <select data-atf-preview-preset>';
        foreach ($policy['presets'] as $id => $preset) {
            echo '<option value="'.$e($id).'" data-atf-palette="'.$e(json_encode($preset['tokens'])).'"'
                .($active === $id ? ' selected' : '').'>'.$e($preset['label']).'</option>';
        }
        echo '</select></label><div class="af-acp-preview-surface atf-index atf-acp-bg-demo" data-atf-bg-preview'.($empty ? ' data-atf-bg-empty' : '').' style="'
            .$e(af_atf_style_tokens($policy['presets'][$active]).$tokens).'" tabindex="0" aria-label="Прокручиваемый предпросмотр">'
            .af_adaptivethemeframework_frame_library()
            .af_atf_background_layer()
            .'<p data-atf-preview-placeholder'.($empty ? '' : ' hidden').'>Выберите изображение для предпросмотра.</p>'
            .'<div class="atf-index__hero">'.af_adaptivethemeframework_frame('ornate')
            .'<div class="atf-index__branding"><h1>WARP</h1><p class="atf-index__subtitle">Пример текста шапки</p></div></div>'
            .'<article class="atf-forum-card">'.af_adaptivethemeframework_frame('card')
            .'<div class="atf-forum-card__status">'.af_adaptivethemeframework_frame('icon')
            .af_adaptivethemeframework_frame_icon('chat').'</div>'
            .'<div class="atf-forum-card__identity"><h4 class="atf-forum-card__title">Карточка форума</h4>'
            .'<p>Пример читаемости обычного текста.</p></div></article>'
            .'<p class="atf-acp-bg-preview-scroll">Прокрутите пример, чтобы сравнить движение фона.</p></div></section>';
    }
}
