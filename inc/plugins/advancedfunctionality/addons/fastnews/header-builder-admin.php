<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_builder_text(string $ru, string $en): string
{
    global $lang, $mybb;
    return ($lang->language ?? $mybb->settings['bblanguage'] ?? 'russian') === 'russian' ? $ru : $en;
}

function af_fastnews_builder_zones(): array
{
    return [
        'hero'=>af_fastnews_builder_text('HERO · На изображении', 'HERO · Over the image'),
        'panel'=>af_fastnews_builder_text('PANEL · Внутри рамки', 'PANEL · Inside the frame'),
        'below'=>af_fastnews_builder_text('BELOW · Под рамкой', 'BELOW · Below the frame'),
    ];
}

function af_fastnews_builder_devices(): array
{
    return [
        'base'=>af_fastnews_builder_text('Все устройства', 'All devices'),
        'desktop'=>af_fastnews_builder_text('Компьютер', 'Desktop'),
        'tablet'=>af_fastnews_builder_text('Планшет', 'Tablet'),
        'mobile'=>af_fastnews_builder_text('Телефон', 'Mobile'),
    ];
}

/** Return a sparse patch in the selected administrative layer. */
function &af_fastnews_builder_patch(array &$panel, string $id, string $family, string $device): array
{
    if ($family === '') $patch = &$panel['composition']['base'][$id];
    else $patch = &$panel['composition']['families'][$family][$id];
    $patch ??= [];
    if ($device === 'base') return $patch;
    $patch['responsive'][$device] ??= [];
    return $patch['responsive'][$device];
}

function af_fastnews_builder_layout(array $panel, string $family, string $device): array
{
    return af_fastnews_resolve_composition($panel, $family, $device, true);
}

function af_fastnews_builder_display_fields(): array
{
    $t = 'af_fastnews_builder_text';
    $anchors = ['flow'=>$t('Обычный поток', 'Normal flow')] + array_combine(AF_FASTNEWS_HERO_ANCHORS, [
        $t('Сверху слева', 'Top left'), $t('Сверху по центру', 'Top center'), $t('Сверху справа', 'Top right'),
        $t('Слева', 'Middle left'), $t('По центру', 'Center'), $t('Справа', 'Middle right'),
        $t('Снизу слева', 'Bottom left'), $t('Снизу по центру', 'Bottom center'), $t('Снизу справа', 'Bottom right'),
    ]);
    $widths = ['auto'=>$t('Автоматически', 'Automatic'), 12=>$t('Вся ширина', 'Full width'),
        3=>'¼', 4=>'⅓', 6=>'½', 8=>'⅔', 9=>'¾'];
    foreach ([1, 2, 5, 7, 10, 11] as $span) $widths[$span] = $span.'/12';
    return [
        'zone'=>[$t('Зона', 'Zone'), af_fastnews_builder_zones()],
        'anchor'=>[$t('Позиция HERO', 'HERO position'), $anchors],
        'position'=>[$t('Перенос в ряду', 'Row flow'), ['flow'=>$t('Продолжить ряд', 'Continue row'), 'row'=>$t('Начать новый ряд', 'Start a new row')]],
        'width'=>[$t('Ширина', 'Width'), $widths],
        'style'=>[$t('Оформление', 'Appearance'), [
            'transparent'=>$t('Прозрачное', 'Transparent'), 'separator'=>$t('Сепаратор', 'Separator'),
            'glass'=>$t('Стекло', 'Glass'), 'card'=>$t('Карточка', 'Card'), 'framed'=>$t('Рамка ATF', 'ATF frame'),
            'default'=>$t('Штатное', 'Default'), 'plain'=>$t('Без фона', 'Plain'), 'surface'=>$t('Поверхность', 'Surface'),
        ]],
        'order'=>[$t('Порядок', 'Order'), [0, 999], true],
        'layer'=>[$t('Слой', 'Layer'), [0, 100], true],
        'visible'=>[$t('Видимость в раскладке', 'Visibility in this layout'), ['1'=>$t('Виден', 'Visible'), '0'=>$t('Скрыт', 'Hidden')]],
        'hide_title'=>[$t('Заголовок', 'Heading'), ['0'=>$t('Показывать', 'Show'), '1'=>$t('Скрывать', 'Hide')]],
        'max_width'=>[$t('Максимальная ширина, px (0 — без ограничения)', 'Maximum width, px (0 for unlimited)'), [0, 1200], true],
        'padding'=>[$t('Внутренний отступ, px', 'Padding, px'), [0, 64], true],
        'text_align'=>[$t('Выравнивание текста', 'Text alignment'), ['start'=>$t('По началу', 'Start'), 'center'=>$t('По центру', 'Center'), 'end'=>$t('По концу', 'End')]],
    ];
}

function af_fastnews_builder_save_display(array &$panel, string $id, string $family, string $device, array $posted): void
{
    $stored = &af_fastnews_builder_patch($panel, $id, $family, $device);
    $patch = array_intersect_key($stored, ['responsive'=>true]);
    foreach (af_fastnews_builder_display_fields() as $key => $field) {
        $value = $posted[$key] ?? '';
        if ($value === '') continue;
        if (!is_string($value)) throw new InvalidArgumentException(af_fastnews_builder_text('Проверьте параметры блока.', 'Check the block settings.'));
        if (in_array($key, ['visible', 'hide_title'], true) && in_array($value, ['0', '1'], true)) {
            $value = $value === '1';
        } elseif (($key === 'width' || !empty($field[2])) && preg_match('/^\d{1,4}$/D', $value)) {
            $value = (int)$value;
        }
        $patch[$key] = $value;
    }
    if (af_fastnews_normalize_display_patch($patch) === null) {
        throw new InvalidArgumentException(af_fastnews_builder_text('Проверьте параметры блока.', 'Check the block settings.'));
    }
    $stored = $patch;
}

function af_fastnews_builder_sources(array $panel, string $id, string $family, string $device): array
{
    $t = 'af_fastnews_builder_text';
    $common = $panel['composition']['base'][$id] ?? [];
    $preset = $family === '' ? [] : ($panel['composition']['families'][$family][$id] ?? []);
    $stages = [
        [$common, $t('Общая композиция', 'Shared composition')],
        [$preset, $t('Семейство', 'Visual family')],
    ];
    if ($device !== 'base') {
        foreach ([['desktop', $common], ['desktop', $preset]] as [$mode, $layer]) {
            $stages[] = [$layer['responsive'][$mode] ?? [], af_fastnews_builder_devices()[$mode]];
        }
        if ($device === 'mobile') {
            $stages[] = [['width'=>true, 'anchor'=>true], $t('Мобильное значение по умолчанию', 'Mobile default')];
        }
        if ($device !== 'desktop') {
            $stages[] = [$common['responsive'][$device] ?? [], $t('Общий адаптив', 'Shared responsive layer')];
            $stages[] = [$preset['responsive'][$device] ?? [], $t('Адаптив семейства', 'Family responsive layer')];
        }
    }
    $source = [];
    foreach ($stages as [$patch, $label]) {
        $source = array_replace($source, array_fill_keys(array_keys($patch), $label));
    }
    return $source;
}

function af_fastnews_builder_fields(array $panel, string $id, string $family, string $device): string
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_builder_text';
    $target = &af_fastnews_builder_patch($panel, $id, $family, $device);
    $layer = $target;
    $target = array_intersect_key($target, ['responsive'=>true]);
    $sources = af_fastnews_builder_sources($panel, $id, $family, $device);
    $fallback = [];
    foreach (af_fastnews_builder_layout($panel, $family, $device) as $zone) {
        if (isset($zone[$id])) $fallback = $zone[$id];
    }
    $scope = $family === '' ? $t('Общая композиция', 'Shared composition')
        : $t(af_atf_visual_family_registry()[$family]['label'], ucfirst($family));
    $scope .= ' · '.af_fastnews_builder_devices()[$device];
    $html = '<fieldset class="af-acp-panel"><legend>'.$t('Размещение и оформление', 'Placement and appearance').'</legend>'
        .'<input type="hidden" name="edit_display" value="1"><p><strong>'.$e($scope).'</strong></p>'
        .'<p>'.$t('Пустое значение восстанавливает наследование. Подсказка показывает значение без переопределения на этом уровне.',
            'Clear a value to restore inheritance. The hint shows the value without an override at this level.').'</p><div class="atf-acp-fields">';
    $fields = af_fastnews_builder_display_fields();
    foreach ($fields as $key => [$label, $options]) {
        $name = 'display['.$key.']';
        $value = array_key_exists($key, $layer) ? (string)(is_bool($layer[$key]) ? (int)$layer[$key] : $layer[$key]) : '';
        $inherited = $fallback[$key] ?? match ($key) {
            'anchor'=>'flow', 'text_align'=>'start', 'hide_title'=>false, 'max_width'=>0, default=>null,
        };
        if (is_bool($inherited)) $inherited = (int)$inherited;
        $numeric = !empty($fields[$key][2]);
        $hint = $inherited === null ? $t('По умолчанию', 'Default')
            : (string)($numeric ? $inherited : ($options[$inherited] ?? $inherited));
        $source = $sources[$key] ?? $t('Базовое значение или рекомендация ATF', 'Base value or ATF recommendation');
        $state = $value === '' ? $t('Наследуется', 'Inherited').' · '.$source : $t('Переопределено', 'Overridden').' · '.$scope;
        if ($key === 'anchor') {
            $html .= '<fieldset class="af-fastnews-anchor" data-afn-anchor="'.$e($fallback['zone'] ?? 'panel').'"><legend>'.$e($label).'</legend><p>'.$e($state).'</p>'
                .af_fastnews_builder_radio($name, '', $t('Наследовать', 'Inherit').' · '.$hint, $value)
                .af_fastnews_builder_radio($name, 'flow', $options['flow'], $value).'<div class="af-fastnews-anchor-grid">';
            foreach (AF_FASTNEWS_HERO_ANCHORS as $anchor) {
                $html .= af_fastnews_builder_radio($name, $anchor, $options[$anchor], $value);
            }
            $html .= '</div></fieldset>';
        } elseif ($numeric) {
            $html .= '<label>'.$e($label).' <input type="number" name="'.$name.'" min="'.$options[0].'" max="'.$options[1]
                .'" value="'.$e($value).'" placeholder="'.$e($hint).'"><small>'.$e($state.' · '.$hint).'</small></label>';
        } else {
            $html .= '<div>'.af_fastnews_builder_select($name, $label, [''=>$t('Наследовать', 'Inherit').' · '.$hint] + $options, $value)
                .'<small>'.$e($state).'</small></div>';
        }
    }
    return $html.'</div></fieldset>';
}

function af_fastnews_builder_select(string $name, string $label, array $options, string $selected): string
{
    $e = 'htmlspecialchars_uni';
    $html = '<label>'.$e($label).' <select name="'.$e($name).'">';
    foreach ($options as $value => $text) {
        $html .= '<option value="'.$e((string)$value).'"'.((string)$value === $selected ? ' selected' : '').'>'.$e($text).'</option>';
    }
    return $html.'</select></label>';
}

function af_fastnews_builder_radio(string $name, string $value, string $label, string $selected, string $diagram = ''): string
{
    $e = 'htmlspecialchars_uni';
    return '<label><input type="radio" name="'.$e($name).'" value="'.$e($value).'"'
        .($value === $selected ? ' checked' : '').'>'.$diagram.' '.$e($label).'</label>';
}

function af_fastnews_builder_logo(array $header, string $url, string $fields, bool $uploads): void
{
    $t = 'af_fastnews_builder_text';
    $e = 'htmlspecialchars_uni';
    $configured = isset($header['logo']);
    $logo = $header['logo'] ?? af_fastnews_normalize_header_logo([]);
    $align = ['center'=>$t('По центру', 'Center'), 'left'=>$t('Слева', 'Left'), 'right'=>$t('Справа', 'Right')];
    $presets = $align + ['above'=>$t('Над шапкой', 'Above the header'),
        'overlap'=>$t('За шапкой с перекрытием', 'Behind the header'), 'over-frame'=>$t('Поверх рамки', 'Over the frame')];
    $baseStyles = ['default'=>$t('Штатное', 'Default'), 'plain'=>$t('Простое', 'Plain')];

    echo '<form id="fastnews-logo" class="af-acp-panel" data-afn-logo method="post" enctype="multipart/form-data" action="'
        .$e($url.'#fastnews-logo').'">'.$fields.'<h2>'.$t('Логотип', 'Logo').'</h2>'
        .af_fastnews_builder_select('logo[type]', $t('Тип логотипа', 'Logo type'),
            ['legacy'=>$t('Штатный заголовок', 'Default branding'), 'text'=>$t('Текст', 'Text'), 'image'=>$t('Изображение', 'Image'), 'svg'=>'SVG'],
            $configured ? $logo['type'] : 'legacy')
        .'<div data-afn-types="text image svg"><fieldset><legend>'.$t('Композиционный пресет', 'Composition preset').'</legend>'
        .'<div class="af-fastnews-logo-presets">';
    foreach ($presets as $preset => $label) {
        echo af_fastnews_builder_radio('logo[preset]', $preset, $label, $logo['preset'],
            '<span class="af-fastnews-logo-diagram" data-preset="'.$preset.'" aria-hidden="true"></span>');
    }
    echo '</div></fieldset><div class="atf-acp-fields">'
        .'<label data-afn-types="text">'.$t('Текст логотипа', 'Logo text').' <input name="logo_title" maxlength="240" value="'.$e($header['title']).'"></label>'
        .'<label data-afn-types="text"><input type="checkbox" name="show_logo_title" value="1"'.($header['show_title'] ? ' checked' : '').'> '
        .$t('Показывать текст логотипа', 'Show logo text').'</label>'
        .'<div data-afn-types="image"><label>'.$t('Путь к обработанному изображению ATF', 'Processed ATF image path')
        .' <input name="logo_raster" value="'.$e($logo['type'] === 'image' ? $logo['image'] : '').'"></label>'
        .($uploads ? af_atf_background_upload_control($t('Загрузить изображение логотипа', 'Upload a logo image')) : '').'</div>';

    $svg = [''=>$t('Выберите SVG из поставки ATF', 'Choose an SVG supplied with ATF')];
    foreach (glob(MYBB_ROOT.AF_FASTNEWS_LOGO_SVG_DIRECTORY.'*.svg') ?: [] as $file) {
        $name = basename($file);
        if (preg_match('/^[a-z0-9_-]{1,80}\.svg$/D', $name)) $svg[AF_FASTNEWS_LOGO_SVG_DIRECTORY.$name] = $name;
    }
    $svgPath = $logo['type'] === 'svg' ? $logo['image'] : '';
    if ($svgPath !== '' && !isset($svg[$svgPath])) $svg[$svgPath] = basename($svgPath);
    echo '<div data-afn-types="svg">'.af_fastnews_builder_select('logo_svg', 'SVG', $svg, $svgPath).'</div>'
        .'<label data-afn-types="image svg">'.$t('Альтернативный текст', 'Alternative text')
        .' <input name="logo[alt]" maxlength="240" value="'.$e($logo['alt']).'"></label>'
        .'<div data-afn-presets="above overlap over-frame">'.af_fastnews_builder_select('logo[align]', $t('Горизонтальное выравнивание', 'Horizontal alignment'), $align, $logo['align']).'</div>';

    $mobilePositions = ['inherit'=>$t('Наследовать пресет', 'Inherit preset'),
        'top-left'=>$t('Сверху слева', 'Top left'), 'top-center'=>$t('Сверху по центру', 'Top center'), 'top-right'=>$t('Сверху справа', 'Top right'),
        'bottom-left'=>$t('Снизу слева', 'Bottom left'), 'bottom-center'=>$t('Снизу по центру', 'Bottom center'), 'bottom-right'=>$t('Снизу справа', 'Bottom right')];
    echo '<div data-afn-presets="center left right">'
        .af_fastnews_builder_select('logo[mobile_position]', $t('Позиция логотипа на телефоне', 'Logo position on phones'),
            $mobilePositions, $logo['mobile_position']).'</div>';
    $numbers = [
        'size'=>$t('Размер, px', 'Size, px'),
        'mobile_size'=>$t('Размер на телефоне, px (0 — наследовать)', 'Size on phones, px (0 to inherit)'), 'tracking'=>$t('Межбуквенный интервал, ¹⁄₁₀₀ em', 'Letter spacing, ¹⁄₁₀₀ em'),
        'opacity'=>$t('Непрозрачность, %', 'Opacity, %'), 'overlap'=>$t('Перекрытие, px', 'Overlap, px'),
        'reveal'=>$t('Выдвижение, px', 'Reveal distance, px'), 'duration'=>$t('Длительность, мс', 'Duration, ms'),
    ];
    foreach (af_fastnews_header_logo_ranges() as $key => [, $min, $max]) {
        $conditions = match ($key) {
            'tracking'=>' data-afn-types="text"',
            'overlap'=>' data-afn-presets="overlap over-frame"',
            'reveal', 'duration'=>' data-afn-presets="overlap" data-afn-animate',
            default=>'',
        };
        echo '<label'.$conditions.'>'.$numbers[$key].' <input type="number" name="logo['.$key.']" min="'.$min
            .'" max="'.$max.'" value="'.$logo[$key].'"></label>';
    }
    $flags = ['shadow'=>$t('Тень', 'Shadow'), 'glow'=>$t('Свечение', 'Glow'),
        'animate'=>$t('Анимация выдвижения', 'Reveal animation'), 'mobile_overlap'=>$t('Перекрытие на телефонах', 'Overlap on phones')];
    foreach ($flags as $key => $label) {
        $condition = match ($key) {
            'animate'=>' data-afn-presets="overlap"', 'mobile_overlap'=>' data-afn-presets="overlap over-frame"', default=>'',
        };
        echo '<label'.$condition.'><input type="hidden" name="logo['.$key.']" value="0"><input type="checkbox" name="logo['
            .$key.']" value="1"'.($logo[$key] ? ' checked' : '').'> '.$label.'</label>';
    }
    foreach ([
        'subtitle'=>[$t('Подзаголовок', 'Subtitle'), 'subtitle_style', $baseStyles + ['muted'=>$t('Приглушённое', 'Muted')]],
        'description'=>[$t('Слоган', 'Tagline'), 'tagline_style', $baseStyles + ['accent'=>$t('Акцентное', 'Accented')]],
    ] as $key => [$label, $style, $options]) {
        echo '<label>'.$label.' <input name="logo_'.$key.'" value="'.$e($header[$key]).'"></label>'
            .'<label><input type="checkbox" name="logo_show_'.$key.'" value="1"'.($header['show_'.$key] ? ' checked' : '').'> '
            .$t('Показывать', 'Show').' '.$label.'</label>'
            .af_fastnews_builder_select('logo['.$style.']', $t('Оформление', 'Style').' · '.$label, $options, $logo[$style]);
    }
    echo '</div></div><button class="af-acp-primary" name="op" value="save_logo">'.$t('Сохранить логотип в черновик', 'Save logo to draft').'</button></form>';
}

function af_fastnews_builder_save_logo(array &$header, bool $uploads, array &$files): void
{
    global $mybb;
    $posted = $mybb->get_input('logo', MyBB::INPUT_ARRAY);
    $type = $posted['type'] ?? '';
    if ($type === 'legacy') {
        unset($header['logo']);
        return;
    }
    $logo = array_replace($header['logo'] ?? af_fastnews_normalize_header_logo([]), $posted);
    foreach (af_fastnews_header_logo_ranges() as $key => $range) {
        if (isset($posted[$key]) && is_string($posted[$key]) && preg_match('/^\d{1,4}$/D', $posted[$key])) {
            $logo[$key] = (int)$posted[$key];
        }
    }
    foreach (af_fastnews_header_logo_flags() as $key => $default) {
        if (isset($posted[$key]) && in_array($posted[$key], ['0', '1'], true)) $logo[$key] = $posted[$key] === '1';
    }
    $file = $_FILES['atf_background_file'] ?? [];
    if ($type === 'image' && $uploads && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $files = af_atf_background_upload($file);
    }
    $logo['image'] = match ($type) {
        'image' => $files['image'] ?? $mybb->get_input('logo_raster'),
        'svg' => $mybb->get_input('logo_svg'),
        default => '',
    };
    $logo = af_fastnews_normalize_header_logo($logo);
    if ($logo === null) throw new InvalidArgumentException(af_fastnews_builder_text('Проверьте настройки логотипа и путь к файлу.',
        'Check the logo settings and file path.'));
    if ($type === 'text' && array_key_exists('logo_title', $mybb->input)) {
        $header['title'] = $mybb->get_input('logo_title');
        $header['show_title'] = $mybb->get_input('show_logo_title') === '1';
    }
    foreach (['subtitle', 'description'] as $key) {
        if (!array_key_exists('logo_'.$key, $mybb->input)) continue;
        $header[$key] = $mybb->get_input('logo_'.$key);
        $header['show_'.$key] = $mybb->get_input('logo_show_'.$key) === '1';
    }
    $header['logo'] = $logo;
}

function af_fastnews_builder_move(array &$panel, string $id, string $family, string $device, string $op, string $target, string $before): void
{
    $zones = af_fastnews_builder_layout($panel, $family, $device);
    foreach ($zones as $zone => $items) {
        if (!isset($items[$id])) continue;
        $source = $zone;
        break;
    }
    if (!isset($source)) {
        throw new InvalidArgumentException(af_fastnews_builder_text('Блок отсутствует в выбранной композиции.', 'The block is missing from the selected composition.'));
    }
    if ($op !== 'move') {
        $keys = array_keys($zones[$source]);
        $index = array_search($id, $keys, true);
        $other = $index + ($op === 'up' ? -1 : 1);
        if (!isset($keys[$other])) return;
        $target = $source;
        $before = $keys[$op === 'up' ? $other : $other + 1] ?? '';
    }
    if (!isset($zones[$target]) || ($before !== '' && !isset($zones[$target][$before]))) {
        throw new InvalidArgumentException(af_fastnews_builder_text('Выберите допустимую зону и позицию.', 'Choose a valid zone and position.'));
    }
    if ($id === $before) return;
    $ordered = [];
    foreach ($zones[$target] as $key => $display) {
        if ($key === $before) $ordered[] = $id;
        if ($key !== $id) $ordered[] = $key;
    }
    if ($before === '') $ordered[] = $id;
    foreach ($ordered as $order => $key) {
        $zoneChanged = $key === $id && $source !== $target;
        $orderChanged = ($zones[$target][$key]['order'] ?? $zones[$source][$key]['order']) !== $order;
        if (!$zoneChanged && !$orderChanged) continue;
        $patch = &af_fastnews_builder_patch($panel, $key, $family, $device);
        if ($orderChanged) $patch['order'] = $order;
        if ($zoneChanged) $patch['zone'] = $target;
        unset($patch);
    }
}

function af_fastnews_builder_presets(): array
{
    return [
        'welcome-hero'=>af_fastnews_builder_text('Приветствие на изображении справа', 'Welcome over the image on the right'),
        'welcome-panel'=>af_fastnews_builder_text('Приветствие и ссылки под изображением', 'Welcome and links below the image'),
    ];
}

function af_fastnews_builder_apply_preset(array &$panel, string $preset, string $family, string $device): void
{
    if (!isset(af_fastnews_builder_presets()[$preset])) {
        throw new InvalidArgumentException(af_fastnews_builder_text('Выберите композиционный пресет.', 'Choose a composition preset.'));
    }
    foreach ($panel['blocks'] as $id => $block) {
        $values = match ($block['type']) {
            'banner'=>['zone'=>'hero', 'width'=>12, 'anchor'=>'flow'],
            'text'=>empty($block['params']['welcome']) ? [] : ($preset === 'welcome-hero'
                ? ['zone'=>'hero', 'anchor'=>'middle-right', 'width'=>6, 'style'=>'transparent']
                : ['zone'=>'panel', 'anchor'=>'flow', 'width'=>12, 'style'=>'transparent']),
            'links'=>['zone'=>'panel', 'anchor'=>'flow', 'style'=>'transparent'],
            default=>[],
        };
        if (!$values) continue;
        $patch = &af_fastnews_builder_patch($panel, $id, $family, $device);
        $patch = array_replace($patch, $values);
        unset($patch);
    }
}
