<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

class AF_ATF_Admin_Presets
{
    public static function dispatch(): void
    {
        global $db, $mybb;
        $settings = [];
        $new = $mybb->get_input('atf_new') === '1';
        $trace = new AF_ATF_Admin_Save_Trace('Цветовые пресеты', $new);
        $trace->add('Обработчик', 'Достигнут');
        $state = af_atf_config_library('presets');
        $readError = AF_ATF_Admin_Library_Storage::readError($state);
        if ($readError !== '') {
            echo '<p class="error" data-atf-bg-save-error>'.af_atf_header_escape($readError).'</p>';
            $trace->output('Чтение БД: '.$readError);
            return;
        }
        $library = $state['library'];
        $revision = $state['revision'];
        $id = $mybb->get_input('atf_preset');
        if ($new) $id = '';
        $record = $library['records'][$id] ?? ($new ? af_atf_preset_custom_seed() : null);
        $error = '';
        $draft = [];
        if ($mybb->request_method === 'post') {
            $action = $mybb->get_input('atf_preset_action');
            if ($action === 'save') {
                $draft = $mybb->get_input('atf_preset_data', MyBB::INPUT_ARRAY);
                $draft['enabled'] = $draft['enabled'] ?? '0';
            }
            $trace->add('Параметры', ['действие сохранения'=>$action === 'save',
                'форма'=>$draft !== [], 'ревизия'=>$mybb->get_input('atf_revision') !== '',
                'целевой объект'=>$record !== null]);
            if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                $error = 'Проверка сеанса не пройдена. Войдите в ACP и повторите действие.';
            } elseif (!hash_equals($revision, $mybb->get_input('atf_revision'))) {
                $error = 'Библиотека изменилась. Обновите страницу и повторите действие.';
            } elseif ($record === null) {
                $error = 'Пресет недоступен.';
            } else {
                [$error, $edit] = self::change($library, $settings, $id, $record, $new, $action);
                $trace->add('Валидация', $error === '' ? 'OK' : $error);
                if ($error === '') {
                    $project = null;
                    if (\ATF\Application\StudioV1::allowed('assets')
                        && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true
                        && $db->table_exists('af_atf_source_map') && $db->table_exists('af_atf_resources')
                        && $db->table_exists('af_atf_resource_revisions')) {
                        $key = $edit !== '' ? $edit : $id;
                        $updated = $library['records'][$key] ?? null;
                        if ($updated !== null && $updated !== ($state['library']['records'][$key] ?? null)) {
                            $project = static function () use ($db, $key, $updated): void {
                                require_once __DIR__.'/src/Migration/Library.php';
                                $passport = \ATF\Migration\Library::palettePassport($key, $updated);
                                (new \ATF\Assets\Catalog($db))->seedLegacy('palette', $key, $passport, null, true);
                            };
                        }
                    }
                    $error = AF_ATF_Admin_Library_Storage::write('presets', $state, $library, $trace, $project);
                    if ($error === '') {
                        $notice = 'Библиотека пресетов обновлена.';
                        $destination = AF_Admin_Adaptivethemeframework::libraryProviderUrl('presets', $edit === '' ? [] : ['atf_preset'=>$edit]);
                        flash_message($notice, 'success');
                        if ($mybb->get_input('atf_registry_async') === '1') {
                            $trace->output($notice);
                            echo '<span hidden data-atf-bg-saved="'.af_atf_header_escape($destination).'"></span>';
                        } elseif ($trace->output($notice)) {
                            echo AF_Admin_UI::link($destination, 'К сохранённым значениям');
                        } else {
                            admin_redirect($destination);
                            return;
                        }
                        return;
                    }
                }
            }
        }
        if ($error !== '') {
            echo '<p class="error" data-atf-bg-save-error>'.af_atf_header_escape($error).'</p>';
            $trace->output($error);
        }
        if ($record !== null && ($new || $mybb->request_method !== 'post' || $mybb->get_input('atf_preset_action') === 'save')) {
            if ($draft) {
                $record = af_atf_preset_validate(array_diff_key($draft, ['name'=>true]), $record) ?? $record;
                $revision = $mybb->get_input('atf_revision');
            }
            self::editor($record, $id, $new, $revision, $draft);
        } else {
            self::library($library, $revision);
        }
    }

    private static function change(array &$library, array $settings, string $id, array $record, bool $new, string $action): array
    {
        global $mybb;
        $isDefault = $library['default'] === $id;
        $edit = '';
        switch ($action) {
            case 'save':
                $input = $mybb->get_input('atf_preset_data', MyBB::INPUT_ARRAY);
                $input['enabled'] = $input['enabled'] ?? '0';
                $updated = af_atf_preset_validate($input, $record, true);
                if ($updated === null) return ['Проверьте название, значения HEX и числовые диапазоны.', ''];
                if ($isDefault && !$updated['enabled']) return ['Сначала назначьте другой доступный пресет по умолчанию.', ''];
                if ($new) {
                    if (count($library['records']) >= 42) return ['В библиотеке уже 24 пользовательских пресета.', ''];
                    $id = 'custom-'.bin2hex(random_bytes(6));
                }
                $library['records'][$id] = $updated;
                $edit = $id;
                break;
            case 'duplicate':
                if ($new) return ['Сначала сохраните пресет.', ''];
                if (count($library['records']) >= 42) return ['В библиотеке уже 24 пользовательских пресета.', ''];
                $name = $record['name'] ?: $record['ru'];
                $record['name'] = my_substr($name, 0, 38).' — копия';
                $record['builtin'] = false;
                $record['enabled'] = false;
                $edit = 'custom-'.bin2hex(random_bytes(6));
                $library['records'][$edit] = $record;
                break;
            case 'default':
                if ($new || !$record['enabled']) return ['Умолчанием может быть только доступный пресет.', ''];
                $library['default'] = $id;
                break;
            case 'toggle':
                if ($new || $isDefault) return ['Сначала назначьте другой доступный пресет по умолчанию.', ''];
                $library['records'][$id]['enabled'] = !$record['enabled'];
                break;
            case 'restore':
                if (!$record['builtin'] || $new) return ['Восстановление доступно встроенным пресетам.', ''];
                $seed = af_atf_preset_seeds($settings)[$id];
                $seed['enabled'] = $record['enabled'];
                $library['records'][$id] = $seed;
                break;
            case 'delete':
                if ($new || $record['builtin'] || $isDefault || $mybb->get_input('atf_confirm_delete') !== '1') {
                    return ['Удаление требует подтверждения. Пресет должен быть пользовательским и не выбранным по умолчанию.', ''];
                }
                if (self::inUse($id)) return ['Пресет используется в настройках пользователя или имеет ревизии Studio.', ''];
                unset($library['records'][$id]);
                break;
            default:
                return ['Действие недоступно.', ''];
        }
        return ['', $edit];
    }

    private static function inUse(string $id): bool
    {
        global $db;
        if (af_adaptivethemeframework_preferences_available()) {
            $fragment = $db->escape_string('"accent":"'.$id.'"');
            if ($db->fetch_array($db->simple_select(AF_PRESENTATION_PREFERENCES_TABLE_NAME, 'uid',
                "preference_key='forum_style' AND preference_value LIKE '%".$fragment."%'", ['limit'=>1]))) return true;
        }
        if (!$db->table_exists('af_atf_source_map')) return false;
        $key = $db->escape_string($id);
        $p = TABLE_PREFIX;
        $use = $db->write_query("SELECT m.resource_id FROM {$p}af_atf_source_map m
            JOIN {$p}af_atf_resource_revisions v ON v.resource_id=m.resource_id
            WHERE m.owner='adaptivethemeframework' AND m.kind='palette' AND m.source_key='{$key}'
                AND (EXISTS (SELECT 1 FROM {$p}af_atf_resource_refs x WHERE x.resource_revision_id=v.id)
                    OR EXISTS (SELECT 1 FROM {$p}af_atf_resource_dependencies d WHERE d.target_revision_id=v.id)
                    OR EXISTS (SELECT 1 FROM {$p}af_atf_compatibility c WHERE c.resource_revision_id=v.id))
            LIMIT 1", true);
        return !$use || (bool)$db->fetch_array($use);
    }

    private static function library(array $library, string $revision): void
    {
        global $db, $mybb;
        $e = 'af_atf_header_escape';
        $url = [AF_Admin_Adaptivethemeframework::class, 'libraryProviderUrl'];
        $mapped = [];
        if ($mybb->get_input('atf_tab') === 'studio' && $db->table_exists('af_atf_source_map')) {
            require_once __DIR__.'/src/Assets/Catalog.php';
            try { $mapped = (new \ATF\Assets\Catalog($db))->legacyPaletteRevisions(); }
            catch (\Throwable) { /* The shared editor remains available without the catalog. */ }
        }
        echo '<div class="af-acp-actions">'.AF_Admin_UI::link($url('presets', ['atf_new'=>'1']), 'Создать пресет', true)
            .'</div><div class="atf-acp-preset-grid">';
        foreach ($library['records'] as $id => $record) {
            $preset = af_atf_preset_theme($record, false);
            $default = $id === $library['default'];
            $edit = $url('presets', ['atf_preset'=>$id]);
            echo '<article class="af-acp-panel atf-acp-card atf-acp-library-card"><div class="atf-acp-swatch" style="background:'.$e($preset['gradient']).'"></div>'
                .'<h3>'.$e($preset['label']).'</h3><div class="atf-acp-palette" aria-hidden="true">';
            foreach (['main','light','dark'] as $part) echo '<span style="background:'.$e($preset[$part]).'"></span>';
            echo '</div><div class="atf-acp-status">'
                .($preset['enabled'] ? AF_Admin_UI::badge('Доступен', 'success') : AF_Admin_UI::badge('Отключён'))
                .($default ? AF_Admin_UI::badge('По умолчанию', 'pending') : '').'</div><p>Порядок '.$record['order'].'</p>'
                .'<a class="button" href="'.$e($edit).'">Редактировать и упорядочить</a>'
                .(isset($mapped[$id]) ? ' '.AF_Admin_UI::link(AF_Admin_Adaptivethemeframework::url('studio', [
                    'studio_area'=>'library','library_view'=>'compatibility','resourceType'=>'palette',
                    'inspectRevision'=>$mapped[$id],'snapshot'=>$mybb->get_input('snapshot', MyBB::INPUT_INT),
                ]), \ATF\Application\StudioText::raw('catalog_compatibility')) : '')
                .'<details><summary>Действия</summary><form class="atf-acp-actions" method="post" action="'.$e($edit).'">'
                .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
                .'<input type="hidden" name="atf_revision" value="'.$revision.'">';
            $actions = ['duplicate'=>'Дублировать'];
            if (!$default) {
                $actions['toggle'] = $preset['enabled'] ? 'Отключить' : 'Включить';
                if ($preset['enabled']) $actions['default'] = 'Назначить по умолчанию';
            }
            if ($record['builtin']) $actions['restore'] = 'Восстановить исходные цвета';
            foreach ($actions as $key => $label) {
                echo '<button class="button" name="atf_preset_action" value="'.$key.'">'.$label.'</button>';
            }
            if (!$default && !$record['builtin']) {
                echo '<label><input type="checkbox" name="atf_confirm_delete" value="1"> Подтверждаю удаление</label>'
                    .'<button class="af-acp-danger" name="atf_preset_action" value="delete">Удалить</button>';
            }
            echo '</form></details></article>';
        }
        echo '</div>';
    }

    private static function colorField(string $name, string $label, string $value, string $fallback, bool $required = false): void
    {
        $e = 'af_atf_header_escape';
        echo '<div class="atf-acp-color" data-atf-color data-fallback="'.$e($fallback).'">'
            .'<label>'.self::appearanceLabel($label).'<input class="textbox" type="text" name="'.$e($name).'" value="'.$e($value)
            .'" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="'.self::appearanceLabel('Авто').'"'.($required ? ' required' : '').'></label>'
            .'<input type="color" value="'.$e(af_atf_preset_hex($value) ? $value : $fallback).'" aria-label="'.$e(self::appearanceLabel($label)).'">'
            .'<button type="button" class="button" data-atf-reset-color>'.self::appearanceLabel('Сбросить').'</button></div>';
    }

    private static function editor(array $record, string $id, bool $new, string $revision, array $draft = []): void
    {
        global $mybb;
        $e = 'af_atf_header_escape';
        $base = AF_Admin_Adaptivethemeframework::libraryProviderUrl('presets');
        $action = AF_Admin_Adaptivethemeframework::libraryProviderUrl('presets', $new ? ['atf_new'=>'1'] : ['atf_preset'=>$id]);
        $preset = af_atf_preset_theme($record, false);
        $name = is_string($draft['name'] ?? null) ? $draft['name'] : ($new ? $record['name'] : $preset['label']);
        echo '<p><a href="'.$e($base).'">К библиотеке</a> '
            .($new ? '' : AF_Admin_Adaptivethemeframework::familyAssignmentsLink('palette',$id))
            .'</p><form method="post" class="atf-acp-constructor" action="'.$e($action).'"'
            .'>'
            .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<input type="hidden" name="atf_revision" value="'.$e($revision).'"><input type="hidden" name="atf_preset_action" value="save">'
            .'<div class="atf-acp-constructor-grid"><div><fieldset class="af-acp-panel atf-acp-card"><legend>'.($new ? 'Новый пресет' : 'Редактирование пресета').'</legend>'
            .'<div class="atf-acp-fields"><label>Название<input class="textbox" name="atf_preset_data[name]" value="'.$e($name).'" required></label>'
            .'<label>Порядок<input class="textbox" type="number" min="0" max="9999" required name="atf_preset_data[order]" value="'.$record['order'].'"></label>'
            .'<label><input type="checkbox" name="atf_preset_data[enabled]" value="1"'.($record['enabled'] ? ' checked' : '').'> Доступен пользователям</label>'
            .'</div></fieldset><div'.self::appearanceAttributes($record).'>';
        self::appearanceFields($record,$draft);
        echo '</div><button class="af-acp-primary" type="submit">Сохранить пресет</button>'.AF_ATF_Admin_Save_Trace::control()
            .'<p role="status" data-atf-registry-status hidden></p></div>';
        self::preview($preset);
        echo '</div></form>';
    }

    public static function appearanceAttributes(array $record): string
    {
        $meta = [
            'seed' => $record['seed_main'], 'recipes' => af_atf_preset_recipes($record),
            'zones' => array_merge(...array_values(af_atf_preset_zones())), 'levels' => af_atf_preset_levels(),
        ];
        AF_Admin_Adaptivethemeframework::asset('admin.js');
        return ' data-atf-constructor="'.af_atf_header_escape(json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)).'"';
    }

    private static function appearanceLabel(string $label): string
    {
        if (($GLOBALS['lang']->language ?? '') === 'russian') return $label;
        return [
            'Металл' => 'Metal',
            'Кристаллы' => 'Crystals',
            'Технологические элементы' => 'Technical details',
            'Сепараторы' => 'Separators',
            'Карточки форумов' => 'Forum cards',
            'Интерфейс' => 'Interface',
            'Основной металл' => 'Base metal',
            'Светлые фаски' => 'Light bevels',
            'Тёмные поверхности' => 'Dark surfaces',
            'Тени' => 'Shadows',
            'Основной цвет' => 'Base crystal',
            'Светлые грани' => 'Light facets',
            'Тёмные грани' => 'Dark facets',
            'Блики' => 'Highlights',
            'Световые вставки' => 'Light inserts',
            'Декоративные акценты' => 'Decorative accents',
            'Свечение' => 'Glow',
            'Линия' => 'Line',
            'Свечение линии' => 'Line glow',
            'Акцентный фильтр' => 'Accent tint',
            'Локальная подсветка' => 'Local glow',
            'Акцентные ссылки' => 'Accent links',
            'Активная навигация' => 'Active navigation',
            'Декоративные иконки' => 'Decorative icons',
            'Свечение рамок' => 'Frame glow',
            'Акцентный фильтр карточек' => 'Card accent tint',
            'Локальная подсветка карточек' => 'Card glow',
            'Затемнение карточек' => 'Card shade',
            'Режим' => 'Mode',
            'Упрощённый' => 'Simple',
            'Расширенный' => 'Advanced',
            'Основной акцент' => 'Main accent',
            'Интенсивность карточек' => 'Card intensity',
            'Сбросить' => 'Reset',
            'Авто' => 'Auto',
            'Предпросмотр' => 'Preview',
        ][$label] ?? $label;
    }

    public static function appearanceFields(array $record, array $draft = []): void
    {
        echo
            '<label>'.self::appearanceLabel('Режим').'<select name="atf_preset_data[mode]"><option value="simple"'.($record['mode'] === 'simple' ? ' selected' : '').'>'.self::appearanceLabel('Упрощённый').'</option>'
            .'<option value="advanced"'.($record['mode'] === 'advanced' ? ' selected' : '').'>'.self::appearanceLabel('Расширенный').'</option></select></label>';
        self::colorField('atf_preset_data[main]', 'Основной акцент', is_string($draft['main'] ?? null) ? $draft['main'] : $record['main'], $record['seed_main'], true);
        self::levelField('glow', af_atf_preset_levels()['glow'], $record);
        echo '<div data-atf-advanced>';
        foreach (af_atf_preset_zones() as $group => $zones) {
            echo '<fieldset class="af-acp-panel atf-acp-card"><legend>'.self::appearanceLabel($group).'</legend><div class="atf-acp-fields">';
            foreach ($zones as $key => [$label, , $fallback]) {
                $seed = $fallback ?? match ($key) {
                    'light', 'link' => $record['seed_light'], 'dark' => $record['seed_dark'], default => $record['main'],
                };
                self::colorField('atf_preset_data[colors]['.$key.']', $label, is_string($draft['colors'][$key] ?? null) ? $draft['colors'][$key] : ($record['colors'][$key] ?? ''), $seed);
            }
            echo '</div></fieldset>';
        }
        echo '<fieldset class="af-acp-panel atf-acp-card"><legend>'.self::appearanceLabel('Интенсивность карточек').'</legend>';
        foreach (array_slice(af_atf_preset_levels(), 1) as $key => $definition) self::levelField($key, $definition, $record);
        echo '</fieldset></div>';
    }

    private static function levelField(string $key, array $definition, array $record): void
    {
        [$label, , $default] = $definition;
        $value = $record['levels'][$key] ?? $default;
        echo '<label class="atf-acp-range">'.self::appearanceLabel($label).' <output>'.$value.'%</output>'
            .'<input type="range" min="0" max="100" name="atf_preset_data[levels]['.$key.']" value="'.$value.'"></label>';
    }

    public static function preview(array $preset): void
    {
        $e = 'af_atf_header_escape';
        $frame = 'af_adaptivethemeframework_frame';
        $icon = 'af_adaptivethemeframework_frame_icon';
        $avatar = $e(af_adaptivethemeframework_default_avatar_url());
        $menuCss = 'inc/plugins/advancedfunctionality/addons/advancedmenu/assets/advancedmenu.css';
        if (is_file(MYBB_ROOT.$menuCss)) echo '<link rel="stylesheet" href="'.$e(af_atf_style_url($menuCss)).'">';
        $header = array_replace(af_forum_header_defaults(), [
            'title'=>'Шапка форума', 'show_subtitle'=>false, 'show_description'=>false, 'show_welcome'=>false,
        ]);
        echo '<section id="atf-preset-preview" class="af-acp-panel atf-acp-card atf-acp-preview" data-atf-palette-preview style="'.$e(af_atf_style_tokens($preset)).'"><h3>'.self::appearanceLabel('Предпросмотр').'</h3>'
            .af_adaptivethemeframework_frame_library()
            .'<div class="af-acp-preview-surface atf-index">'.af_atf_render_header($header, 'member', true)
            .'<article class="atf-forum-card">'.$frame('card')
            .'<div class="atf-forum-card__status">'.$frame('icon').$icon('chat').'</div>'
            .'<div class="atf-forum-card__identity"><h4 class="atf-forum-card__title">Карточка форума</h4></div>'
            .'<div class="atf-forum-card__lastpost">'.$frame('separator').'<div class="atf-forum-lastpost">'
            .'<span class="atf-forum-lastpost__avatar"><img src="'.$avatar.'" alt=""></span>'
            .'<span class="atf-forum-lastpost__thread">Последняя тема</span></div></div></article>'
            .'<div class="atf-acp-preview-links"><div class="af-am-rail"><button type="button" class="af-am-link is-active"'
            .' aria-label="Активный пункт">'.$icon('star').'</button></div>'
            .'<a class="atf-forum-lastpost__thread" href="#atf-preset-preview">Акцентная ссылка</a></div></div>';
        self::previewFrameProfiles();
        echo '</section>';
    }

    private static function previewFrameProfiles(): void
    {
        $piece = 'af_adaptivethemeframework_frame_piece';
        $frame = 'af_adaptivethemeframework_frame';
        $sample = '<div class="atf-index atf-acp-frame-sheet">'
            .'<figure><div class="atf-acp-frame-sample"><span class="atf-frame" aria-hidden="true">'
            .$piece('edge', 'top').'</span></div><figcaption>Прямой профиль</figcaption></figure>'
            .'<figure><div class="atf-acp-frame-sample"><span class="atf-frame" aria-hidden="true">'
            .$piece('corner', 'tl').'</span></div><figcaption>Угловой профиль</figcaption></figure>'
            .'<figure><div class="atf-acp-frame-sample"><span class="atf-frame" aria-hidden="true">'
            .$piece('edge', 'top').$piece('vertical', 'left').$piece('corner', 'tl')
            .'</span></div><figcaption>Стыки с горизонтальной и вертикальной рейками</figcaption></figure>'
            .'<figure><div class="atf-acp-frame-sample"><span class="atf-frame" aria-hidden="true">'
            .$piece('crest', 'top').'</span></div><figcaption>Главный кристалл</figcaption></figure>'
            .'<figure><div class="atf-acp-frame-sample">'.$frame('insert').'</div><figcaption>Световая вставка</figcaption></figure>'
            .'<figure><div class="atf-forum-category__header">'.$frame('category')
            .'<span class="atf-forum-category__title atf-forum-category__identity">Категория</span>'
            .'<span class="atf-forum-category__count">3 форума</span><span aria-hidden="true">⌃</span></div>'
            .'<figcaption>Заголовок категории</figcaption></figure>'
            .'<figure class="atf-acp-frame-sample--wide"><div class="atf-acp-frame-sample">'.$frame('ornate')
            .'</div><figcaption>Полная рамка</figcaption></figure></div>';

        echo '<details class="atf-acp-frame-profiles"><summary>Металлические профили и украшения</summary>'
            .'<h4>Тёмный фон</h4>'.$sample.'<h4>Светлый фон</h4>'
            .'<div class="atf-acp-frame-sheet-light">'.$sample.'</div></details>';
    }
}
