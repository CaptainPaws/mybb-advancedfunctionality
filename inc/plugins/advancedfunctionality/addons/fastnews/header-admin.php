<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_Fastnews_Header_Admin
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=fastnews&action=header';

    public static function dispatch(): void
    {
        global $mybb, $db;
        af_fastnews_header_migrate();

        $atf = dirname(__DIR__).'/adaptivethemeframework/';
        $hasEffects = is_file($atf.'adaptivethemeframework.php') && is_file($atf.'admin-background-effects.php') && is_file($atf.'admin.php');
        if ($hasEffects) {
            require_once $atf.'adaptivethemeframework.php';
            require_once $atf.'admin.php';
            require_once $atf.'admin-background-effects.php';
            AF_Admin_Adaptivethemeframework::previewAssets();
            foreach (['admin.css','background-layer.css','background-upload.js','background-admin.js'] as $asset) {
                AF_Admin_Adaptivethemeframework::asset($asset);
            }
            echo af_adaptivethemeframework_frame_library();
        }

        $url = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/header-admin.js');
        $css = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/header-admin.css');
        echo '<link rel="stylesheet" href="'.htmlspecialchars_uni($css).'">'
            .'<script src="'.htmlspecialchars_uni($url).'" defer></script><div class="atf-acp">';
        $row = $db->fetch_array($db->simple_select('settings', 'sid,value', "name='af_fastnews_header_config'", ['limit'=>1]));
        if (!$row) {
            echo '<p class="error" data-fastnews-header-error role="alert">Не удалось подготовить хранилище шапки.</p></div>';
            return;
        }

        $raw = (string)$row['value'];
        $revision = hash('sha256', $raw);
        $formRevision = $revision;
        try {
            $stored = af_fastnews_decode_header_config($raw);
        } catch (JsonException | UnexpectedValueException) {
            echo '<p class="error" data-fastnews-header-error role="alert">Конфигурация шапки повреждена. Запись заблокирована, исходное значение сохранено.</p></div>';
            return;
        }
        [$draft, $errors] = af_forum_header_validate($stored);
        $preview = $draft;
        if (isset($stored['panel']) && af_fastnews_panel_config($stored['panel']) === null) {
            echo '<p class="error" role="alert">Конфигурация конструктора шапки не распознана. Её исходное значение сохранено.</p>';
        }
        $audience = 'member';
        $action = $mybb->get_input('atf_header_action');
        $async = $mybb->request_method === 'post' && $mybb->get_input('af_fastnews_header_async') === '1';
        if ($mybb->request_method === 'post') {
            $postLimit = ini_parse_quantity((string)ini_get('post_max_size'));
            if (!$mybb->get_input('my_post_key') && $postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
                $errors[] = 'Сервер отклонил размер запроса. Выберите файл меньшего размера.';
            } elseif (in_array($action, ['save', 'preview'], true)) {
                $formRevision = $mybb->get_input('af_fastnews_header_revision');
                $input = array_intersect_key($mybb->get_input('atf_header', MyBB::INPUT_ARRAY), af_forum_header_defaults());
                unset($input['banner_effects']);
                [$preview, $errors] = af_forum_header_validate(array_replace($draft, $input));
                $draft = array_replace($preview, $input);
                $audience = $mybb->get_input('atf_header_audience') === 'guest' ? 'guest' : 'member';
                $effectsEnabled = $mybb->input['atf_header_enable_effects'] ?? null;
                if ($hasEffects && $effectsEnabled !== null) {
                    $effectInput = $mybb->get_input('atf_header_effects', MyBB::INPUT_ARRAY);
                    $effectDraft = array_replace($preview['banner_effects'], $effectInput);
                    $effects = af_atf_background_effects($effectDraft, true);
                    if ($effects === null && $effectsEnabled === '1') $errors[] = 'Проверьте допустимые значения эффектов баннера.';
                    $preview['banner_effects'] = $effectsEnabled === '1' && $effects !== null ? $effects : [];
                    $draft['banner_effects'] = $effectsEnabled === '1' ? af_atf_background_effects($effectDraft) : [];
                    $draft['effect_controls'] = af_atf_background_effects($effectDraft);
                    $draft['effects_enabled'] = $effectsEnabled === '1';
                }
                if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                    $errors[] = 'Сессия устарела. Обновите страницу перед сохранением.';
                } elseif ($action === 'save' && !$errors) {
                    if (!hash_equals($revision, $formRevision)) {
                        $errors[] = 'Шапка уже изменена в другой сессии. Обновите страницу перед сохранением.';
                    } else {
                        $error = self::save((int)$row['sid'], $raw, array_replace($stored, $preview), $hasEffects);
                        if ($error === '') {
                            if ($async) {
                                echo '<span hidden data-fastnews-header-saved></span></div>';
                            } else {
                                admin_redirect(self::URL);
                            }
                            return;
                        }
                        $errors[] = $error;
                    }
                }
                if (!$errors && $action === 'preview') {
                    $draft['links'] = $preview['links'];
                }
            } else {
                $errors[] = 'Действие формы не распознано. Повторите отправку.';
            }
        }
        self::renderHeaderSettings($draft, $preview, $errors, $audience, $hasEffects, $formRevision);
        echo '</div>';
    }

    private static function save(int $sid, string $raw, array $header, bool $hasEffects): string
    {
        global $db, $mybb;
        $files = [];
        $discardUpload = true;
        try {
            $upload = $_FILES['atf_background_file'] ?? [];
            if ($hasEffects && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $files = af_atf_background_upload($upload);
                $header['banner_url'] = $files['image'];
            }
            $json = json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false || strlen($json) > 63000) return 'Сократите содержимое шапки.';
            $discardUpload = false;
            // Use the writer for both operations to avoid read-replica lag.
            $scope = "sid={$sid} AND name='af_fastnews_header_config'";
            $table = $db->table_prefix.'settings';
            if ($raw !== $json) {
                $value = $db->escape_string($json);
                $oldValue = $db->escape_string($raw);
                $written = $db->write_query("UPDATE {$table} SET value='{$value}' WHERE {$scope} AND value='{$oldValue}'", 1);
            }
            $result = $db->write_query("SELECT value FROM {$table} WHERE {$scope}", 1);
            $row = $result ? $db->fetch_array($result) : null;
            $observed = $row ? (string)$row['value'] : null;
            if ($observed !== $json) {
                $discardUpload = $observed === $raw;
                return isset($written) && !$written ? 'База данных отклонила запись шапки.'
                    : 'Контрольное чтение БД не подтвердило сохранение шапки.';
            }
        } catch (RuntimeException $error) {
            return $discardUpload ? $error->getMessage() : 'Не удалось подтвердить запись шапки в БД.';
        } catch (Throwable) {
            return 'Не удалось подтвердить запись шапки в БД.';
        } finally {
            if ($discardUpload && $files) af_atf_background_discard_upload($files);
        }

        $cacheConfirmed = false;
        try {
            if (is_file(AF_SETTINGS_FILE) && is_writable(AF_SETTINGS_FILE)) {
                af_rebuild_and_reload_settings();
                $source = @file_get_contents(AF_SETTINGS_FILE);
                // MyBB emits one escaped assignment per setting.
                $assignment = "\$settings['af_fastnews_header_config'] = \"".addcslashes($json, '\\"$').'";';
                $cacheConfirmed = is_string($source) && str_contains($source, "\n".$assignment."\n")
                    && ($mybb->settings['af_fastnews_header_config'] ?? null) === $json;
            }
        } catch (Throwable) {
            // The verified DB row owns the uploaded image even if the cache failed.
        }

        log_admin_action('fastnews', 'forum header');
        flash_message(
            $cacheConfirmed ? 'Шапка форума сохранена.' : 'Шапка записана в БД, но обновление кеша настроек не подтверждено.',
            $cacheConfirmed ? 'success' : 'error'
        );
        return '';
    }

    private static function renderHeaderSettings(array $draft, array $preview, array $errors, string $audience, bool $hasEffects, string $revision): void
    {
        global $mybb;
        $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

        $editor = '';
        if ($hasEffects) {
            $source = af_atf_header_absolute_url($preview['banner_url'] ?: 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/warp-city.svg');
            $editor = ' data-atf-background-editor="'.$e(json_encode(af_atf_background_effects([]))).'"'
                .' data-atf-effect-prefix="atf_header_effects" data-atf-image="'.$e($source).'"';
        }
        foreach ($errors as $error) echo '<p class="error" data-fastnews-header-error role="alert">'.$e($error).'</p>';
        echo '<form id="atf-header-settings" class="atf-acp-header" method="post" enctype="multipart/form-data" action="'.$e(self::URL).'#atf-header-settings"'.$editor.'>'
            .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<input type="hidden" name="af_fastnews_header_revision" value="'.$e($revision).'">'
            .'<input type="hidden" name="atf_header_action" value="save">'
            .'<div class="atf-acp-settings-grid"><fieldset class="af-acp-panel atf-acp-card"><legend>Основная информация</legend>';
        foreach (['title' => 'Название', 'subtitle' => 'Подзаголовок', 'description' => 'Описание'] as $key => $label) {
            echo '<p class="atf-acp-field"><label>'.$label.' <input class="textbox" type="text" name="atf_header['.$key.']" value="'.$e($value($draft, $key)).'"></label> '
                .$check('atf_header[show_'.$key.']', 'Показывать', $draft['show_'.$key]).'</p>';
        }
        echo '<p>'.$check('atf_header[show_logo]', 'Показывать логотип текущей темы MyBB', $draft['show_logo']).'</p></fieldset>'
            .'<fieldset class="af-acp-panel atf-acp-card"><legend>Приветственный блок</legend><p>'.$check('atf_header[show_welcome]', 'Показывать блок', $draft['show_welcome']).'</p>'
            .'<p class="atf-acp-field"><label>Заголовок <input class="textbox" type="text" name="atf_header[welcome_title]" value="'.$e($value($draft, 'welcome_title')).'"></label> '
            .$check('atf_header[show_welcome_title]', 'Показывать заголовок', $draft['show_welcome_title']).'</p>'
            .'<p class="atf-acp-field"><label>Текст<textarea class="textarea" name="atf_header[welcome_text]" rows="4" cols="60">'
            .$e($value($draft, 'welcome_text')).'</textarea></label></p></fieldset></div>';

        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Полезные ссылки</legend><p>'.$check('atf_header[show_links]', 'Показывать блок', $draft['show_links']).'</p>'
            .'<p>Откройте «Добавить ссылку», чтобы создать новую запись. Меньшее число в поле «Порядок» выводится раньше.</p>';
        $rows = is_array($draft['links'] ?? null) ? array_slice(array_values($draft['links']), 0, 25) : [];
        $rows = array_values(array_filter($rows, static fn(mixed $row): bool => is_array($row)
            && (($row['label'] ?? '') !== '' || ($row['url'] ?? '') !== '' || ($row['icon'] ?? '') !== ''
                || ($row['description'] ?? '') !== '')));
        $newIndex = count($rows) < 24 ? count($rows) : null;
        if ($newIndex !== null) $rows[] = ['active'=>true, 'order'=>(string)($newIndex * 10)];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;
            $prefix = 'atf_header[links]['.$index.']';
            $new = $index === $newIndex;
            $title = $value($row, 'label') ?: 'Ссылка №'.($index + 1);
            echo '<details class="atf-acp-link"'.($new && $errors ? ' open' : '').'><summary>'
                .($new ? 'Добавить ссылку' : $e($title).' · Редактировать').'</summary><div class="atf-acp-fields">';

            foreach (['label' => 'Название', 'url' => 'URL', 'icon' => 'Font Awesome', 'description' => 'Описание для быстрых ссылок'] as $key => $label) {
                echo '<label>'.$label.' <input class="textbox" type="text" name="'.$prefix.'['.$key.']" value="'.$e($value($row, $key)).'"'
                    .($key === 'icon' ? ' placeholder="fa-solid fa-link"' : '').'></label> ';
            }
            echo '<label>Порядок <input class="textbox" type="number" min="0" max="9999" name="'.$prefix.'[order]" value="'.$e($value($row, 'order')).'"></label> '
                .'<label>Аудитория '.$select($prefix.'[audience]', af_forum_header_audiences(), $value($row, 'audience')).'</label> '
                .$check($prefix.'[active]', 'Активна', $row['active'] ?? false).' '
                .$check($prefix.'[new_tab]', 'Новая вкладка', $row['new_tab'] ?? false);
            if (!$new) {
                echo '<div class="atf-acp-actions"><button class="button" type="button" data-atf-move="-1">Выше</button>'
                    .'<button class="button" type="button" data-atf-move="1">Ниже</button>'
                    .'<button class="af-acp-danger" type="button" data-atf-delete hidden>Удалить</button><span>'
                    .$check($prefix.'[delete]', 'Удалить при сохранении', $row['delete'] ?? false).'</span></div>';
            }
            echo '</div></details>';
        }
        echo '</fieldset>';

        $positions = array_map(static fn(array $position): string => $position[0], af_forum_header_positions());
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Фоновое изображение шапки</legend>'
            .'<p>'.$check('atf_header[show_banner]', 'Показывать изображение', $draft['show_banner']).'</p>'
            .'<p class="atf-acp-banner-url"><label>URL изображения <input class="textbox" type="text" name="atf_header[banner_url]" value="'.$e($value($draft, 'banner_url')).'"></label>'
            .'<small>Пустое поле сохраняет штатный баннер. Допускается путь относительно форума или HTTP/HTTPS-адрес.</small></p>'
            .'<div class="atf-acp-fields"><label>Положение '.$select('atf_header[banner_position]', $positions, $value($draft, 'banner_position')).'</label> '
            .'<label>Масштаб '.$select('atf_header[banner_fit]', af_forum_header_fits(), $value($draft, 'banner_fit')).'</label> '
            .'<label>Затемнение, % <input class="textbox" type="number" min="0" max="100" name="atf_header[banner_shade]" value="'.$e($value($draft, 'banner_shade')).'"></label></div>'
            .'</fieldset>';
        if ($hasEffects) {
            $effects = $draft['effect_controls'] ?? af_atf_background_effects($draft['banner_effects']);
            echo '<fieldset class="af-acp-panel atf-acp-card"><legend>Загрузка и эффекты ATF</legend>'
                .af_atf_background_upload_control('Выберите файл или перетащите его сюда')
                .'<p>Выбранное изображение заменит URL баннера при сохранении. Для просмотра выбранного файла используйте область ниже.</p><p>'
                .$check('atf_header_enable_effects', 'Применять эффекты ATF вместо стандартного позиционирования, масштаба и затемнения', ($draft['effects_enabled'] ?? !empty($draft['banner_effects'])))
                .'</p><div class="atf-acp-constructor-grid"><div>';
            af_atf_background_admin_controls('atf_header_effects', $effects, false);
            echo '<button type="button" data-atf-reset-all>Сбросить все эффекты</button></div>'
                .'<section class="af-acp-panel atf-acp-preview"><h3>Предпросмотр изображения</h3>'
                .'<div class="af-acp-preview-surface atf-index atf-acp-bg-demo" data-atf-bg-preview style="'
                .$e(af_atf_background_tokens($effects, $source)).'">'.af_atf_background_layer()
                .'<p data-atf-preview-placeholder hidden>Выберите изображение.</p>'
                .'<div class="atf-index__hero">'.af_adaptivethemeframework_frame('ornate')
                .'<div class="atf-index__branding"><h2>'.$e($preview['title']).'</h2></div></div></div></section></div></fieldset>';
        }
        echo '<div class="af-acp-panel af-fastnews-header-actions"><div class="af-acp-actions">'
            .'<button class="af-acp-primary" type="submit" data-fastnews-header-save>Сохранить изменения</button>'
            .AF_Admin_UI::link(self::URL, 'Отменить изменения')
            .'<label>Предпросмотр для '
            .$select('atf_header_audience', ['member'=>'Авторизованных', 'guest'=>'Гостей'], $audience).'</label>'
            .'<button class="button" type="submit" name="atf_header_action" value="preview">Обновить предпросмотр</button>'
            .'</div><div data-fastnews-header-status role="status" aria-live="polite" hidden></div></div></form>';

        if (!$hasEffects) return;
        echo '<section class="af-acp-panel atf-acp-card"><h3>Предпросмотр шапки</h3>';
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
            echo '<p>Для этой аудитории шапка пуста.</p></section>';
            return;
        }
        echo '<div class="af-acp-preview-surface atf-index" style="max-width:820px;margin:12px 0 0;--atf-color-page-subtle:#0b1422;'
            .'--atf-color-text:#dfe2ea;--atf-color-text-muted:#aab2c0;--atf-index-link:#39d5df;'
            .'--atf-color-border:#3a485b;--atf-index-heading:Georgia,serif;--atf-index-hero-height:108px;'
            .'--atf-index-ornate-corner:32px;--atf-index-ornate-crest:72px;color:var(--atf-color-text);'.$e($tokens).'">'
            .$previewMarkup.'</div></section>';
    }

}
