<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_builder_zones(): array
{
    return [
        'hero'=>af_fastnews_lang('zone_hero'),
        'panel'=>af_fastnews_lang('zone_panel'),
        'below'=>af_fastnews_lang('zone_below'),
    ];
}

function af_fastnews_builder_devices(): array
{
    return [
        'base'=>af_fastnews_lang('all_devices'),
        'desktop'=>af_fastnews_lang('desktop'),
        'tablet'=>af_fastnews_lang('tablet'),
        'mobile'=>af_fastnews_lang('mobile'),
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
    $t = 'af_fastnews_lang';
    $anchors = ['flow'=>$t('normal_flow')] + array_combine(AF_FASTNEWS_HERO_ANCHORS, [
        $t('top_left'), $t('top_center'), $t('top_right'),
        $t('middle_left'), $t('center'), $t('middle_right'),
        $t('bottom_left'), $t('bottom_center'), $t('bottom_right'),
    ]);
    $widths = ['auto'=>$t('automatic'), 12=>$t('full_width'),
        3=>'¼', 4=>'⅓', 6=>'½', 8=>'⅔', 9=>'¾'];
    foreach ([1, 2, 5, 7, 10, 11] as $span) $widths[$span] = $span.'/12';
    return [
        'zone'=>[$t('zone'), af_fastnews_builder_zones()],
        'anchor'=>[$t('hero_position'), $anchors],
        'position'=>[$t('row_flow'), ['flow'=>$t('continue_row'), 'row'=>$t('start_a_new_row')]],
        'width'=>[$t('width'), $widths],
        'style'=>[$t('appearance'), [
            'transparent'=>$t('transparent'), 'separator'=>$t('separator'),
            'glass'=>$t('glass'), 'card'=>$t('card'), 'framed'=>$t('framed'),
            'default'=>$t('default'), 'plain'=>$t('plain'), 'surface'=>$t('surface'),
        ]],
        'order'=>[$t('order'), [0, 999], true],
        'layer'=>[$t('layer'), [0, 100], true],
        'visible'=>[$t('visibility_in_this_layout'), ['1'=>$t('visible'), '0'=>$t('hidden')]],
        'hide_title'=>[$t('heading'), ['0'=>$t('show'), '1'=>$t('hide')]],
        'max_width'=>[$t('maximum_width_px_0_for_unlimited'), [0, 1200], true],
        'padding'=>[$t('padding_px'), [0, 64], true],
        'text_align'=>[$t('hdr_content_alignment'), ['start'=>$t('start'), 'center'=>$t('center'), 'end'=>$t('end')]],
    ];
}

function af_fastnews_builder_save_display(array &$panel, string $id, string $family, string $device, array $posted): void
{
    $stored = &af_fastnews_builder_patch($panel, $id, $family, $device);
    $patch = array_intersect_key($stored, ['responsive'=>true]);
    foreach (af_fastnews_builder_display_fields() as $key => $field) {
        $value = $posted[$key] ?? '';
        if ($value === '') continue;
        if (!is_string($value)) throw new InvalidArgumentException(af_fastnews_lang('check_the_block_settings'));
        if (in_array($key, ['visible', 'hide_title'], true) && in_array($value, ['0', '1'], true)) {
            $value = $value === '1';
        } elseif (($key === 'width' || !empty($field[2])) && preg_match('/^\d{1,4}$/D', $value)) {
            $value = (int)$value;
        }
        $patch[$key] = $value;
    }
    if (af_fastnews_normalize_display_patch($patch) === null) {
        throw new InvalidArgumentException(af_fastnews_lang('check_the_block_settings'));
    }
    $stored = $patch;
}

function af_fastnews_builder_sources(array $panel, string $id, string $family, string $device): array
{
    $t = 'af_fastnews_lang';
    $common = $panel['composition']['base'][$id] ?? [];
    $preset = $family === '' ? [] : ($panel['composition']['families'][$family][$id] ?? []);
    $stages = [
        [$common, $t('shared_composition')],
        [$preset, $t('visual_family')],
    ];
    if ($device !== 'base') {
        foreach ([['desktop', $common], ['desktop', $preset]] as [$mode, $layer]) {
            $stages[] = [$layer['responsive'][$mode] ?? [], af_fastnews_builder_devices()[$mode]];
        }
        if ($device === 'mobile') {
            $stages[] = [['width'=>true, 'anchor'=>true], $t('mobile_default')];
        }
        if ($device !== 'desktop') {
            $stages[] = [$common['responsive'][$device] ?? [], $t('shared_responsive_layer')];
            $stages[] = [$preset['responsive'][$device] ?? [], $t('family_responsive_layer')];
        }
    }
    $source = [];
    foreach ($stages as [$patch, $label]) {
        $source = array_replace($source, array_fill_keys(array_keys($patch), $label));
    }
    return $source;
}

function af_fastnews_builder_fields(array $panel, string $id, string $family, string $device, string $visibility, string $additional): string
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $target = &af_fastnews_builder_patch($panel, $id, $family, $device);
    $layer = $target;
    $target = array_intersect_key($target, ['responsive'=>true]);
    $sources = af_fastnews_builder_sources($panel, $id, $family, $device);
    $fallback = [];
    foreach (af_fastnews_builder_layout($panel, $family, $device) as $zone) {
        if (isset($zone[$id])) $fallback = $zone[$id];
    }
    $scope = $family === '' ? $t('shared_composition')
        : af_atf_visual_family_label($family);
    $scope .= ' · '.af_fastnews_builder_devices()[$device];
    $groups = [
        'hdr_editor_placement'=>'', 'hdr_editor_appearance'=>'',
        'hdr_editor_visibility'=>$visibility, 'hdr_editor_advanced'=>$additional,
    ];
    $html = '<input type="hidden" name="edit_display" value="1"><p class="af-fastnews-scope">'
        .$e($scope).' · '.$e($t('hdr_inheritance_hint')).'</p>';
    $fields = af_fastnews_builder_display_fields();
    foreach ($fields as $key => [$label, $options]) {
        $name = 'display['.$key.']';
        $value = array_key_exists($key, $layer) ? (string)(is_bool($layer[$key]) ? (int)$layer[$key] : $layer[$key]) : '';
        $inherited = $fallback[$key] ?? match ($key) {
            'anchor'=>'flow', 'text_align'=>'start', 'hide_title'=>false, 'max_width'=>0, default=>null,
        };
        if (is_bool($inherited)) $inherited = (int)$inherited;
        $numeric = !empty($fields[$key][2]);
        $hint = $inherited === null ? $t('default')
            : (string)($numeric ? $inherited : ($options[$inherited] ?? $inherited));
        $source = $sources[$key] ?? $t('base_value_or_atf_recommendation');
        $state = $value === '' ? $t('inherited').' · '.$source.' · '.$hint : $t('overridden').' · '.$scope;
        $indicator = '<span class="af-fastnews-field-state" title="'.$e($state).'" aria-label="'.$e($state).'">'
            .($value === '' ? '↳' : '●').'</span>';
        $group = match ($key) {
            'zone', 'anchor', 'position', 'width', 'order'=>'hdr_editor_placement',
            'visible'=>'hdr_editor_visibility',
            'layer'=>'hdr_editor_advanced',
            default=>'hdr_editor_appearance',
        };
        if ($key === 'anchor') {
            $fullWidth = (string)($layer['width'] ?? $fallback['width'] ?? 12) === '12';
            $isHero = ($layer['zone'] ?? $fallback['zone'] ?? 'panel') === 'hero';
            $control = '<fieldset class="af-fastnews-anchor" data-afn-anchor="'.$e($fallback['zone'] ?? 'panel')
                .'" data-afn-inherited-width="'.$e((string)($fallback['width'] ?? 12)).'"'.($fullWidth ? ' data-afn-full-width' : '').'><legend>'
                .$e($label).' '.$indicator.'</legend><div data-afn-hero-positions'.($isHero ? '' : ' hidden').'>'
                .'<p>'.$e($t('hdr_anchor_axes')).'</p><div class="af-fastnews-anchor-options">'
                .af_fastnews_builder_radio($name, '', $t('inherit'), $value)
                .af_fastnews_builder_radio($name, 'flow', $options['flow'], $value).'</div><div class="af-fastnews-anchor-grid">';
            foreach (AF_FASTNEWS_HERO_ANCHORS as $anchor) {
                $control .= '<label title="'.$e($options[$anchor]).'"><input type="radio" name="'.$e($name).'" value="'.$e($anchor)
                    .'" aria-label="'.$e($options[$anchor]).'"'.($anchor === $value ? ' checked' : '').'></label>';
            }
            $groups[$group] .= $control.'</div><p data-afn-width-note'.($fullWidth ? '' : ' hidden').'>'
                .$e($t('hdr_anchor_full_width')).'</p><p>'.$e($t('hdr_anchor_group_space')).'</p></div>'
                .'<p data-afn-flow-note'.($isHero ? ' hidden' : '').'>'.$e($t('hdr_anchor_flow_zone')).'</p></fieldset>';
        } elseif ($numeric) {
            $groups[$group] .= '<label>'.$e($label).' '.$indicator.' <input type="number" name="'.$name.'" min="'.$options[0]
                .'" max="'.$options[1].'" value="'.$e($value).'" placeholder="'.$e($hint).'"></label>';
        } else {
            $groups[$group] .= '<div class="af-fastnews-select-state">'
                .af_fastnews_builder_select($name, $label, [''=>$t('inherit').' · '.$hint] + $options, $value).$indicator.'</div>';
        }
    }
    foreach ($groups as $key => $controls) {
        $html .= '<details class="af-fastnews-editor-group"'.($key === 'hdr_editor_placement' ? ' id="fastnews-placement" open' : '').'><summary>'.$e($t($key)).'</summary>'
            .'<div class="af-fastnews-editor-fields">'.$controls.'</div></details>';
    }
    return $html;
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

function af_fastnews_builder_logo(array $header, string $url, string $fields, bool $uploads, bool $unsaved = false): void
{
    $t = 'af_fastnews_lang';
    $e = 'htmlspecialchars_uni';
    $configured = isset($header['logo']);
    $logo = $header['logo'] ?? af_fastnews_normalize_header_logo([]);
    $align = ['center'=>$t('center'), 'left'=>$t('left'), 'right'=>$t('right')];
    $presets = ['center'=>$t('hdr_logo_inside_center'), 'left'=>$t('hdr_logo_inside_left'), 'right'=>$t('hdr_logo_inside_right'),
        'above'=>$t('above_the_header'),
        'overlap'=>$t('overlap'), 'over-frame'=>$t('over_the_frame')];
    $baseStyles = ['default'=>$t('default'), 'plain'=>$t('plain')];
    $forumName = (string)($GLOBALS['mybb']->settings['bbname'] ?? '');
    $logoText = !$configured && trim($forumName) !== '' ? $forumName : $header['title'];

    echo '<form id="fastnews-logo" class="af-acp-panel" data-afn-logo'.($unsaved ? ' data-afn-unsaved' : '').' method="post" enctype="multipart/form-data" action="'
        .$e($url.'#fastnews-logo').'">'.$fields.'<h2>'.$t('logo').'</h2>'
        .af_fastnews_builder_select('logo[type]', $t('logo_type'),
            ['legacy'=>$t('hdr_logo_keep_existing'), 'text'=>$t('text'), 'image'=>$t('image'), 'svg'=>'SVG'],
            $configured ? $logo['type'] : 'legacy')
        .'<p data-afn-types="legacy">'.$e($t('hdr_logo_enable_hint')).'</p>'
        .'<fieldset><legend>'.$t('composition_preset').'</legend><div class="af-fastnews-logo-presets">';
    foreach ($presets as $preset => $label) {
        echo af_fastnews_builder_radio('logo[preset]', $preset, $label, $configured ? $logo['preset'] : '',
            '<span class="af-fastnews-logo-diagram" data-preset="'.$preset.'" aria-hidden="true"></span>');
    }
    echo '</div></fieldset><div data-afn-types="text image svg"><div class="atf-acp-fields">'
        .'<label data-afn-types="text">'.$t('logo_text').' <input name="logo_title" maxlength="240" value="'.$e($logoText).'"></label>'
        .'<label data-afn-types="text"><input type="checkbox" name="show_logo_title" value="1"'.(!$configured || $header['show_title'] ? ' checked' : '').'> '
        .$t('show_logo_text').'</label>'
        .'<div data-afn-types="image"><label>'.$t('processed_atf_image_path')
        .' <input name="logo_raster" value="'.$e($logo['type'] === 'image' ? $logo['image'] : '').'"></label>'
        .($uploads ? af_atf_background_upload_control($t('upload_a_logo_image')) : '').'</div>';

    $svg = [''=>$t('choose_an_svg_supplied_with_atf')];
    foreach (glob(MYBB_ROOT.AF_FASTNEWS_LOGO_SVG_DIRECTORY.'*.svg') ?: [] as $file) {
        $name = basename($file);
        if (preg_match('/^[a-z0-9_-]{1,80}\.svg$/D', $name)) $svg[AF_FASTNEWS_LOGO_SVG_DIRECTORY.$name] = $name;
    }
    $svgPath = $logo['type'] === 'svg' ? $logo['image'] : '';
    if ($svgPath !== '' && !isset($svg[$svgPath])) $svg[$svgPath] = basename($svgPath);
    echo '<div data-afn-types="svg">'.af_fastnews_builder_select('logo_svg', 'SVG', $svg, $svgPath).'</div>'
        .'<label data-afn-types="image svg">'.$t('alternative_text')
        .' <input name="logo[alt]" maxlength="240" value="'.$e($logo['alt']).'"></label>'
        .'<div data-afn-presets="above overlap over-frame">'.af_fastnews_builder_select('logo[align]', $t('horizontal_alignment'), $align, $logo['align']).'</div>';

    $mobilePositions = ['inherit'=>$t('inherit_preset'),
        'top-left'=>$t('top_left'), 'top-center'=>$t('top_center'), 'top-right'=>$t('top_right'),
        'bottom-left'=>$t('bottom_left'), 'bottom-center'=>$t('bottom_center'), 'bottom-right'=>$t('bottom_right')];
    echo '<div data-afn-presets="center left right">'
        .af_fastnews_builder_select('logo[mobile_position]', $t('logo_position_on_phones'),
            $mobilePositions, $logo['mobile_position']).'</div>';
    $numbers = [
        'size'=>$t('size_px'),
        'mobile_size'=>$t('size_on_phones_px_0_to_inherit'), 'tracking'=>$t('letter_spacing_em'),
        'opacity'=>$t('opacity'), 'overlap'=>$t('overlap_px'),
        'reveal'=>$t('reveal_distance'), 'duration'=>$t('duration_ms'),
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
    $flags = ['shadow'=>$t('shadow'), 'glow'=>$t('glow'),
        'animate'=>$t('reveal_animation'), 'mobile_overlap'=>$t('overlap_on_phones')];
    foreach ($flags as $key => $label) {
        $condition = match ($key) {
            'animate'=>' data-afn-presets="overlap"', 'mobile_overlap'=>' data-afn-presets="overlap over-frame"', default=>'',
        };
        echo '<label'.$condition.'><input type="hidden" name="logo['.$key.']" value="0"><input type="checkbox" name="logo['
            .$key.']" value="1"'.($logo[$key] ? ' checked' : '').'> '.$label.'</label>';
    }
    foreach ([
        'subtitle'=>[$t('subtitle'), 'subtitle_style', $baseStyles + ['muted'=>$t('muted')]],
        'description'=>[$t('tagline'), 'tagline_style', $baseStyles + ['accent'=>$t('accented')]],
    ] as $key => [$label, $style, $options]) {
        echo '<label>'.$label.' <input name="logo_'.$key.'" value="'.$e($header[$key]).'"></label>'
            .'<label><input type="checkbox" name="logo_show_'.$key.'" value="1"'.($header['show_'.$key] ? ' checked' : '').'> '
            .$t('show').' '.$label.'</label>'
            .af_fastnews_builder_select('logo['.$style.']', $t('style').' · '.$label, $options, $logo[$style]);
    }
    echo '</div></div><div class="af-acp-actions"><button class="af-acp-primary" name="op" value="save_logo">'
        .$t('save_logo_to_draft').'</button>';
    if ($uploads) echo '<button name="op" value="preview_logo" formaction="'.$e($url.'#fastnews-panel-preview').'">'
        .$t('hdr_preview_unsaved').'</button>';
    echo '</div></form>';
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
    if ($logo === null) throw new InvalidArgumentException(af_fastnews_lang('check_the_logo_settings_and_file_path'));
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
        throw new InvalidArgumentException(af_fastnews_lang('the_block_is_missing_from_the_selected_composition'));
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
        throw new InvalidArgumentException(af_fastnews_lang('choose_a_valid_zone_and_position'));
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
        'welcome-hero'=>af_fastnews_lang('welcome_over_the_image_on_the_right'),
        'welcome-panel'=>af_fastnews_lang('welcome_and_links_below_the_image'),
    ];
}

function af_fastnews_builder_apply_preset(array &$panel, string $preset, string $family, string $device): void
{
    if (!isset(af_fastnews_builder_presets()[$preset])) {
        throw new InvalidArgumentException(af_fastnews_lang('choose_a_composition_preset'));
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
