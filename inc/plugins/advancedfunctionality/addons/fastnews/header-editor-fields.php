<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_banner_source(array $header): string
{
    return af_atf_header_absolute_url($header['banner_url'] ?: 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/warp-city.svg');
}

/** Shared content fields live alongside their corresponding composition block. */
function af_fastnews_header_editor_fields(string $type, array $draft, bool $hasEffects, array $retry = [], ?array $navigation = null): void
{
    $bannerSource = $hasEffects && $type === 'banner' ? af_fastnews_banner_source($draft) : '';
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

    $draft = array_replace($draft, array_filter($retry, 'is_string'));
    if ($type === 'banner') {
        if (is_array($retry['banner_focus'] ?? null)) {
            $draft['banner_focus'] = $retry['banner_focus'];
        }
        echo '<details class="af-fastnews-editor-group"><summary>'.$e(af_fastnews_lang('hdr_general')).'</summary>';
        foreach (['title' => af_fastnews_lang('hdr_name'), 'subtitle' => af_fastnews_lang('subtitle'), 'description' => af_fastnews_lang('hdr_description')] as $key => $label) {
            echo '<p class="atf-acp-field"><label>'.$label.' <input class="textbox" type="text" name="atf_header['.$key.']" value="'.$e($value($draft, $key)).'"></label> '
                .$check('atf_header[show_'.$key.']', af_fastnews_lang('show'), $draft['show_'.$key]).'</p>';
        }
        echo '<p>'.$check('atf_header[show_logo]', af_fastnews_lang('hdr_show_theme_logo'), $draft['show_logo']).'</p></details>';
        $positions = array_map(static fn(array $position): string => $position[0], af_forum_header_positions());
        echo '<details id="fastnews-background" class="af-fastnews-editor-group" open><summary>'.$e(af_fastnews_lang('hdr_banner_image')).'</summary>'
            .'<p>'.$check('atf_header[show_banner]', af_fastnews_lang('hdr_show_image'), $draft['show_banner']).'</p>'
            .'<p class="atf-acp-banner-url"><label>'.htmlspecialchars_uni(af_fastnews_lang('hdr_banner_url')).' <input class="textbox" type="text" name="atf_header[banner_url]" value="'.$e($value($draft, 'banner_url')).'"></label>'
            .'<small>'.htmlspecialchars_uni(af_fastnews_lang('hdr_banner_url_hint')).'</small></p>'
            .'<div class="atf-acp-fields"><label>'.htmlspecialchars_uni(af_fastnews_lang('hdr_position')).' '.$select('atf_header[banner_position]', $positions, $value($draft, 'banner_position')).'</label> '
            .'<label>'.htmlspecialchars_uni(af_fastnews_lang('hdr_scale')).' '.$select('atf_header[banner_fit]', af_forum_header_fits(), $value($draft, 'banner_fit')).'</label> '
            .'<label>'.$e(af_fastnews_lang('hdr_shade_percent')).' <input class="textbox" type="number" min="0" max="100" name="atf_header[banner_shade]" value="'.$e($value($draft, 'banner_shade')).'"></label>'
            .'<label>'.$e(af_fastnews_lang('hdr_banner_height')).' <input type="number" min="120" max="960" name="atf_header[banner_height]" value="'.$e($value($draft, 'banner_height')).'"></label>'
            .'<label>'.$e(af_fastnews_lang('hdr_banner_fade')).' <input type="number" min="0" max="100" name="atf_header[banner_fade]" value="'.$e($value($draft, 'banner_fade')).'"></label></div>'
            .'<p>'.$e(af_fastnews_lang('hdr_banner_geometry_hint')).'</p>'
            .(!empty($draft['banner_effects']) ? '<p>'.$e(af_fastnews_lang('hdr_banner_effects_hint')).'</p>' : '')
            .($hasEffects ? af_atf_background_upload_control(af_fastnews_lang('hdr_choose_upload'))
                .'<p>'.$e(af_fastnews_lang('hdr_upload_hint')).'</p>' : '');
        $t = 'af_fastnews_lang';
        echo '<fieldset class="af-acp-panel"><legend>'.$t('image_focal_point').'</legend>'
            .'<p>'.$t('leave_both_coordinates_empty_to_inherit').'</p>';
        foreach (array_diff_key(af_fastnews_builder_devices(), ['base'=>true]) as $device => $label) {
            echo '<fieldset><legend>'.$e($label).'</legend>';
            foreach (['x'=>'X, %', 'y'=>'Y, %'] as $axis => $caption) {
                $point = $draft['banner_focus'][$device] ?? [];
                if (!is_array($point)) $point = [];
                echo '<label>'.$caption.' <input type="number" min="0" max="100" name="atf_header[banner_focus]['
                    .$device.']['.$axis.']" value="'.$e($value($point, $axis)).'"></label> ';
            }
            echo '</fieldset>';
        }
        echo '</fieldset></details>';
        if ($hasEffects) {
            $effects = $draft['effect_controls'] ?? af_atf_background_effects($draft['banner_effects']);
            echo '<details class="af-fastnews-editor-group"><summary>'.$e(af_fastnews_lang('hdr_atf_effects')).'</summary>'
                .'<p>'
                .$check('atf_header_enable_effects', af_fastnews_lang('hdr_apply_effects'), ($draft['effects_enabled'] ?? !empty($draft['banner_effects'])))
                .'</p><div class="atf-acp-constructor-grid"><div>';
            af_atf_background_admin_controls('atf_header_effects', $effects, false);
            echo '<button type="button" data-atf-reset-all>'.htmlspecialchars_uni(af_fastnews_lang('hdr_reset_all_effects')).'</button></div>'
                .'<section class="af-acp-panel atf-acp-preview"><h3>'.htmlspecialchars_uni(af_fastnews_lang('hdr_image_preview')).'</h3>'
                .'<div class="af-acp-preview-surface atf-index atf-acp-bg-demo" data-atf-bg-preview style="'
                .$e(af_atf_background_tokens($effects, $bannerSource)).'">'.af_atf_background_layer()
                .'<p data-atf-preview-placeholder hidden>'.htmlspecialchars_uni(af_fastnews_lang('hdr_choose_image')).'</p>'
                .'<div class="atf-index__hero">'.af_adaptivethemeframework_frame('ornate')
                .'<div class="atf-index__branding"><h2>'.$e($draft['title']).'</h2></div></div></div></section></div></details>';
        }
        return;
    }
    if ($type === 'text') {
        echo '<details class="af-fastnews-editor-group"><summary>'.$e(af_fastnews_lang('hdr_welcome_block')).'</summary><p>'.$check('atf_header[show_welcome]', af_fastnews_lang('hdr_show_block'), $draft['show_welcome']).'</p>'
            .'<p class="atf-acp-field"><label>'.htmlspecialchars_uni(af_fastnews_lang('heading')).' <input class="textbox" type="text" name="atf_header[welcome_title]" value="'.$e($value($draft, 'welcome_title')).'"></label> '
            .$check('atf_header[show_welcome_title]', af_fastnews_lang('hdr_show_heading'), $draft['show_welcome_title']).'</p>'
            .'<p class="atf-acp-field"><label>'.htmlspecialchars_uni(af_fastnews_lang('text')).'<textarea class="textarea" name="atf_header[welcome_text]" rows="4" cols="60">'
            .$e($value($draft, 'welcome_text')).'</textarea></label></p></details>';
        return;
    }
    if ($navigation === null) return;
    $t = 'af_fastnews_lang';
    echo '<details class="af-fastnews-editor-group" open><summary>'.$e($t('nav_settings')).'</summary>'
        .'<input type="hidden" name="edit_navigation" value="1"><div class="af-fastnews-editor-fields">';
    $labels = ['mode'=>'nav_mode','align'=>'horizontal_alignment','container'=>'nav_container',
        'item_style'=>'nav_item_style','direction'=>'nav_direction'];
    foreach (af_fastnews_navigation_choices() as $key => $choices) {
        echo '<label'.($key === 'direction' ? ' data-afn-nav-modes="menu"' : '').'>'.$e($t($labels[$key]))
            .$select('navigation['.$key.']', $choices, $value($navigation, $key)).'</label>';
    }
    foreach (['columns'=>['hdr_columns',1,4,'grid'], 'width'=>['nav_width',25,100,''],
        'height'=>['nav_height',80,640,'menu scroll'], 'padding'=>['padding_px',0,48,'']] as $key => [$label,$min,$max,$modes]) {
        echo '<label'.($modes === '' ? '' : ' data-afn-nav-modes="'.$modes.'"').'>'.$e($t($label))
            .'<input type="number" name="navigation['.$key.']" min="'.$min.'" max="'.$max.'" value="'.$e($value($navigation, $key)).'"></label>';
    }
    foreach (['button_label'=>'nav_button_label', 'button_icon'=>'nav_button_icon'] as $key=>$label) {
        echo '<label data-afn-nav-modes="menu panel">'.$e($t($label)).'<input name="navigation['.$key.']" value="'.$e($value($navigation, $key)).'"></label>';
    }
    echo $check('navigation[enabled]', $t('hdr_show_block'), $navigation['enabled'] ?? false)
        .$check('navigation[show_title]', $t('hdr_show_heading'), $navigation['show_title'] ?? false).'</div></details>';
    echo '<details class="af-fastnews-editor-group" open><summary>'.$e($t('hdr_useful_links')).'</summary>'
        .'<p>'.$e($t('nav_independent_hint')).'</p><p>'.$e($t('hdr_link_order_help')).'</p>';
    $rows = is_array($navigation['items'] ?? null) ? array_slice(array_values($navigation['items']), 0, 25) : [];
    $rows = array_values(array_filter($rows, static fn(mixed $row): bool => is_array($row)
        && (($row['label'] ?? '') !== '' || ($row['url'] ?? '') !== '' || ($row['icon'] ?? '') !== ''
            || ($row['description'] ?? '') !== '')));
    $newIndex = count($rows) < 24 ? count($rows) : null;
    if ($newIndex !== null) $rows[] = ['active'=>true, 'order'=>(string)($newIndex * 10)];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) continue;
        $prefix = 'navigation[items]['.$index.']';
        $new = $index === $newIndex;
        $title = $value($row, 'label') ?: af_fastnews_lang('hdr_link_number', $index + 1);
        echo '<details class="atf-acp-link"><summary>'
            .($new ? af_fastnews_lang('hdr_add_link') : $e($title).' · '.$e(af_fastnews_lang('edit'))).'</summary><div class="atf-acp-fields">';

        foreach (['label' => af_fastnews_lang('hdr_name'), 'url' => 'URL', 'icon' => 'Font Awesome', 'description' => af_fastnews_lang('hdr_link_description')] as $key => $label) {
            echo '<label>'.$label.' <input class="textbox" type="text" name="'.$prefix.'['.$key.']" value="'.$e($value($row, $key)).'"'
                .($key === 'icon' ? ' placeholder="fa-solid fa-link"' : '').'></label> ';
        }
        echo '<label>'.htmlspecialchars_uni(af_fastnews_lang('order')).' <input class="textbox" type="number" min="0" max="9999" name="'.$prefix.'[order]" value="'.$e($value($row, 'order')).'"></label> '
            .'<label>'.htmlspecialchars_uni(af_fastnews_lang('audience')).' '.$select($prefix.'[audience]', af_forum_header_audiences(), $value($row, 'audience')).'</label> '
            .$check($prefix.'[active]', af_fastnews_lang('hdr_link_active'), $row['active'] ?? false).' '
            .$check($prefix.'[new_tab]', af_fastnews_lang('hdr_new_tab'), $row['new_tab'] ?? false);
        echo ' <label>'.htmlspecialchars_uni(af_fastnews_lang('style')).' '.$select($prefix.'[style]', ['inherit'=>$t('inherit')] + af_forum_header_link_styles(), $value($row, 'style') ?: 'inherit').'</label> '
            .'<label>'.htmlspecialchars_uni(af_fastnews_lang('hdr_effect')).' '.$select($prefix.'[effect]', af_forum_header_link_effects(), $value($row, 'effect') ?: 'inherit').'</label>';
        if (!$new) {
            echo '<div class="atf-acp-actions"><button class="button" type="button" data-atf-move="-1">'.htmlspecialchars_uni(af_fastnews_lang('up')).'</button>'
                .'<button class="button" type="button" data-atf-move="1">'.htmlspecialchars_uni(af_fastnews_lang('down')).'</button>'
                .'<button class="af-acp-danger" type="button" data-atf-delete hidden>'.htmlspecialchars_uni(af_fastnews_lang('hdr_delete')).'</button><span>'
                .$check($prefix.'[delete]', af_fastnews_lang('hdr_delete_on_save'), $row['delete'] ?? false).'</span></div>';
        }
        echo '</div></details>';
    }
    echo '</details>';
}

function af_fastnews_header_editor_input(string $type, array $header, bool $visual): array
{
    global $mybb;
    $posted = af_fastnews_header_editor_values($type);
    [$content, $errors] = af_forum_header_validate(array_replace($header, $posted));
    if ($errors) throw new InvalidArgumentException(implode(' ', $errors));
    if ($type === 'banner' && $visual && isset($mybb->input['atf_header_enable_effects'])) {
        $enabled = $mybb->get_input('atf_header_enable_effects') === '1';
        $input = $mybb->get_input('atf_header_effects', MyBB::INPUT_ARRAY);
        $effects = $enabled ? af_atf_background_effects($input, true) : [];
        if ($effects === null) throw new InvalidArgumentException(af_fastnews_lang('hdr_effects_check'));
        $content['banner_effects'] = $effects;
    }
    if ($type === 'banner') {
        foreach (['banner_focus', 'banner_height', 'banner_fade'] as $key) {
            if (array_key_exists($key, $posted)) unset($header[$key]);
        }
    }
    return array_replace($header, $content);
}

function af_fastnews_header_editor_values(string $type): array
{
    global $mybb;
    $fields = match ($type) {
        'banner'=>['title','subtitle','description','show_title','show_subtitle','show_description',
            'show_logo','show_banner','banner_url','banner_position','banner_fit','banner_shade','banner_focus','banner_height','banner_fade'],
        'text'=>['show_welcome','show_welcome_title','welcome_title','welcome_text'],
        default=>[],
    };
    $posted = $mybb->get_input('atf_header', MyBB::INPUT_ARRAY);
    return array_intersect_key($posted, array_flip($fields));
}

function af_fastnews_leaderboard_editor(array $settings): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $value = static fn(string $key): string => is_scalar($settings[$key] ?? null) ? (string)$settings[$key] : '';
    $labels = ['source'=>'leaderboard_source','period'=>'leaderboard_period','participant'=>'leaderboard_participant',
        'avatar'=>'leaderboard_avatar','link'=>'leaderboard_link','layout'=>'leaderboard_layout'];
    echo '<details class="af-fastnews-editor-group" open><summary>'.$e($t('leaderboard_settings')).'</summary>'
        .'<div class="af-fastnews-editor-fields">';
    foreach (af_fastnews_leaderboard_choices() as $key => $options) {
        $selected = $value($key);
        if (!isset($options[$selected]) && $selected !== '') $options[$selected] = $t('leaderboard_unavailable_source', $selected);
        echo af_fastnews_builder_select('leaderboard['.$key.']', $t($labels[$key]), $options, $selected);
    }
    echo '<label>'.$e($t('leaderboard_limit')).'<input type="number" name="leaderboard[limit]" min="1" max="10" value="'.$e($value('limit')).'"></label>';
    foreach (['start'=>'leaderboard_start', 'end'=>'leaderboard_end'] as $key => $label) {
        echo '<label data-afn-leaderboard-date>'.$e($t($label)).'<input type="date" name="leaderboard['.$key.']" value="'.$e($value($key)).'"></label>';
    }
    af_fastnews_editor_forum_picker('leaderboard', $settings['forums']);
    foreach (['include_children'=>'leaderboard_children','show_position'=>'leaderboard_show_position',
        'show_value'=>'leaderboard_show_value','show_name'=>'leaderboard_show_name','show_period'=>'leaderboard_show_period',
        'show_updated'=>'leaderboard_show_updated'] as $key => $label) {
        $name = 'leaderboard['.$key.']';
        echo '<label><input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1"'
            .(in_array($settings[$key], [true, '1', 1], true) ? ' checked' : '').'> '.$e($t($label)).'</label>';
    }
    echo '</div></details>';
}

function af_fastnews_editor_forum_picker(string $field, mixed $value): void
{
    global $cache;
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    echo '<label>'.$e($t('leaderboard_forums')).'<select name="'.$e($field).'[forums][]" multiple size="6">';
    $selected = is_array($value) ? af_activity_statistics_ids($value) : [];
    $forums = $cache->read('forums') ?: [];
    $displayed = [];
    foreach ($forums as $fid => $forum) {
        if (empty($forum['active']) || !in_array($forum['type'], ['c','f'], true) || !empty($forum['linkto'])) continue;
        $displayed[(int)$fid] = true;
        $indent = str_repeat('— ', min(8, substr_count((string)$forum['parentlist'], ',')));
        echo '<option value="'.(int)$fid.'"'.(in_array((int)$fid, $selected, true) ? ' selected' : '').'>'
            .$e($indent.$forum['name'].' (#'.$fid.')').'</option>';
    }
    foreach ($selected as $fid) {
        if (!isset($displayed[$fid])) echo '<option selected value="'.$fid.'">'.$e($t('leaderboard_unavailable_forum', $fid)).'</option>';
    }
    echo '</select><small>'.$e($t('leaderboard_forums_hint')).'</small></label>';
}

function af_fastnews_leaderboard_refresh(array $settings): bool
{
    global $db;
    $query = $db->simple_select('tasks', 'tid', "file='af_activity_statistics'", ['limit'=>1]);
    $tid = $query ? (int)$db->fetch_field($query, 'tid') : 0;
    if (!$tid || !is_file(MYBB_ROOT.'inc/tasks/af_activity_statistics.php')) return false;
    require_once MYBB_ROOT.'inc/functions_task.php';
    if (!run_task($tid)) return false;
    $snapshot = af_fastnews_leaderboard_snapshot($settings, true);
    return ($snapshot['updated_at'] ?? null) === TIME_NOW;
}

function af_fastnews_featured_editor(array $block): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $settings = $block['featured'];
    $rated = $settings['mode'] === 'rated';
    echo '<details class="af-fastnews-editor-group" open><summary>'.$e($t('featured_settings')).'</summary>'
        .'<div class="af-fastnews-editor-fields">'
        .af_fastnews_builder_select('featured[mode]', $t('featured_mode'),
            ['editorial'=>$t('featured_editorial'), 'rated'=>$t('featured_rated')], $settings['mode'])
        .af_fastnews_builder_select('featured[layout]', $t('leaderboard_layout'),
            ['compact'=>$t('featured_compact'), 'expanded'=>$t('featured_expanded')], $settings['layout']);
    foreach (['show_avatar'=>'featured_avatar', 'show_author'=>'featured_author', 'show_topic'=>'featured_topic',
        'show_date'=>'featured_date', 'show_link'=>'featured_link'] as $key=>$label) {
        af_fastnews_featured_checkbox($settings, $key, $label);
    }
    echo '</div><div data-afn-featured-modes="rated" class="af-fastnews-editor-fields">'
        .af_fastnews_builder_select('featured[period]', $t('leaderboard_period'), [
            'all'=>$t('leaderboard_all'), 'today'=>$t('leaderboard_today'), 'week'=>$t('leaderboard_week'), 'month'=>$t('leaderboard_month'),
        ], $settings['period']);
    af_fastnews_editor_forum_picker('featured', $settings['forums']);
    af_fastnews_featured_checkbox($settings, 'include_children', 'leaderboard_children');
    af_fastnews_featured_checkbox($settings, 'show_rating', 'featured_show_rating');
    echo '<p>'.$e($t('featured_scheduled')).'</p></div></details>';

    $snapshot = $rated ? af_fastnews_featured_snapshot($settings, true) : null;
    $source = $block['params']['source'];
    $pid = $rated ? ($snapshot['winner']['pid'] ?? 0) : af_fastnews_featured_pid($source);
    $post = $pid ? (af_fastnews_panel_posts([$pid], true)[$pid] ?? null) : null;
    if ($snapshot && $post && !in_array((int)$post['fid'], $snapshot['forums'], true)) $post = null;
    $status = match (true) {
        $post !== null => $t('featured_available'),
        $rated && !af_fastnews_featured_ratings_enabled() => $t('featured_ratings_disabled'),
        $rated && $snapshot === null => $t('featured_pending'),
        $rated && !$pid => $t('featured_no_votes'),
        !$rated && $source === '' => $t('featured_no_source'),
        !$rated && !$pid => $t('hdr_post_url_invalid'),
        default => $t('featured_post_unavailable'),
    };
    echo '<section id="fastnews-featured-inspection" class="af-acp-panel"><h3>'.$e($t('featured_inspection')).'</h3>'
        .'<p role="status">'.$e($status).'</p>';
    if ($snapshot) echo '<p>'.$e($t('leaderboard_updated_at', my_date('Y-m-d H:i', $snapshot['updated_at']))).'</p>';
    if ($post !== null) echo af_fastnews_featured_card($block, $post, $snapshot['winner']['score'] ?? null, true);
    echo '</section>';
}

function af_fastnews_featured_checkbox(array $settings, string $key, string $label): void
{
    $name = 'featured['.$key.']';
    echo '<label><input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1"'
        .($settings[$key] ? ' checked' : '').'> '.htmlspecialchars_uni(af_fastnews_lang($label)).'</label>';
}
