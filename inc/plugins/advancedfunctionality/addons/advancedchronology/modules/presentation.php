<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_assets(?string &$output = null): void
{
    $panel = defined('THIS_SCRIPT') && THIS_SCRIPT === 'showthread.php';
    if (!af_frontend_asset_allowed('advancedchronology', 'surface_css', null, ['has_achron_panel' => $panel])) {
        return;
    }
    $source = 'assets/episodes.css';
    $delivery = af_theme_stylesheet_delivery_decision('advancedchronology', $source);
    if (!empty($delivery['use_theme_stylesheet']) && !empty($delivery['theme_href'])) {
        $href = $delivery['theme_href'];
    } elseif (!empty($delivery['include_file'])) {
        $href = af_asset_build_url('inc/plugins/advancedfunctionality/addons/advancedchronology/'.$source);
    } else {
        return;
    }
    if ($output !== null && !str_contains($output, 'data-achron-css')) {
        $tag = '<link rel="stylesheet" href="'.af_achron_e($href).'" data-achron-css>';
        $output = (string)preg_replace_callback('~</head>~i', static fn() => $tag.'</head>', $output, 1);
    }
}

function af_achron_frame(string $role): string
{
    if (!af_is_addon_enabled('adaptivethemeframework') || !function_exists('af_atf_active_visual_family')
        || !function_exists('af_atf_component_frame')) {
        return '';
    }
    return af_atf_component_frame($role, af_atf_active_visual_family());
}

function af_achron_select(string $name, string $label, array $options, string $selected): string
{
    $html = '<label><span>'.af_achron_e(af_achron_t($label)).'</span><select name="'.af_achron_e($name).'">';
    foreach ($options as $key => $value) {
        $html .= '<option value="'.af_achron_e((string)$key).'"'.((string)$key === $selected ? ' selected' : '').'>'.
            af_achron_e((string)$value).'</option>';
    }
    return $html.'</select></label>';
}

function af_achron_link(string $route, array $parameters = []): string
{
    return af_achron_e($route.($parameters ? '?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986) : ''));
}

function af_achron_month_label(int $month, array $calendar = []): string
{
    $entry = $calendar['months'][$month - 1] ?? [];
    $name = $entry['name'] ?? '';
    $standard = explode('|', af_achron_t('months'));
    return $name !== '' ? $name : ($standard[(int)($entry['standard'] ?? $month) - 1] ?? (string)$month);
}

function af_achron_date_label(array $row, string $prefix = 'start', bool $dayOnly = false): string
{
    $year = $row[$prefix.'_year'] ?? null;
    if ($year === null) {
        return af_achron_t('undated');
    }
    $calendar = json_decode($row['calendar_definition'] ?? '{}', true) ?: [];
    $month = (int)$row[$prefix.'_month'];
    $day = (int)$row[$prefix.'_day'];
    $era = $calendar['era'] ?? '';
    $label = ($day ? $day.' ' : '').($month ? af_achron_month_label($month, $calendar) : '');
    return trim($dayOnly && $label !== '' ? $label : $label.' '.$year.' '.$era);
}

function af_achron_status_chip(string $state, string $key = '', bool $live = false): string
{
    return '<span'.($live ? ' data-af-sync-class="state" data-af-sync-class-prefix="achron-chip--" data-af-sync-class-value="'.af_achron_e($state).'" data-af-sync-field="state_label"' : '')
        .' data-atf-component="atf.achron.episode-status" class="achron-chip achron-chip--'.af_achron_e($state).'">'.af_achron_e(af_achron_t($key ?: $state)).'</span>';
}

function af_achron_card(array $row, array $roster): string
{
    $href = af_achron_e(get_thread_link((int)$row['tid']));
    $html = '<article class="achron-card atf-framed-card" data-atf-component="atf.achron.episode-card">'.
        af_achron_frame('card').'<div class="achron-card-head">'.af_achron_status_chip($row['state']).
        '<a class="achron-card-link" href="'.$href.'" aria-label="'.af_achron_e(af_achron_t('episode_link')).'">↗</a></div>'.
        '<h2><a href="'.$href.'">'.af_achron_e($row['subject']).'</a></h2>';
    if ($row['end_year'] !== null) {
        $html .= '<p>'.af_achron_e(af_achron_date_label($row).' – '.af_achron_date_label($row, 'end')).'</p>';
    }
    $meta = array_filter([$row['location'], $row['type_label'] ?? ''], static fn(string $value): bool => $value !== '');
    if ($meta) {
        $html .= '<p class="achron-meta">'.af_achron_e(implode(' · ', $meta)).'</p>';
    }
    if ($row['description'] !== '') {
        $html .= '<p class="achron-description">'.nl2br(af_achron_e($row['description'])).'</p>';
    }
    $counts = [];
    if ($roster) {
        $counts[] = af_achron_t('participants').' '.count($roster);
    }
    $counts[] = af_achron_t('posts').' '.((int)$row['replies'] + 1);
    return $html.'<footer class="achron-card-foot"><span>'.af_achron_e(implode(' · ', $counts)).'</span>'.
        '<a href="'.$href.'">'.af_achron_e(af_achron_t('episode_link')).'</a></footer></article>';
}

function af_achron_timeline(array $model, array $filters): string
{
    $route = 'chronology.php';
    $options = $model['options'];
    $years = ['' => af_achron_t('any'), 'undated' => af_achron_t('undated')];
    $months = ['' => af_achron_t('any')];
    $calendar = af_achron_calendar(af_achron_config()['calendar_id']);
    foreach ($calendar['months'] as $index => $month) {
        $months[$index + 1] = af_achron_month_label($index + 1, $calendar);
    }
    $nav = '<nav class="achron-date-nav atf-framed-card" data-atf-component="atf.achron.date-navigation" aria-label="'.
        af_achron_e(af_achron_t('date')).'">'.af_achron_frame('navigation').'<ul>';
    $previousYear = null;
    foreach ($options['dates'] as $date) {
        $year = $date['start_year'] === null ? 'undated' : (string)$date['start_year'];
        $month = (int)$date['start_month'];
        $years[$year] = $year === 'undated' ? af_achron_t('undated') : $year;
        if ($year !== $previousYear) {
            $href = af_achron_link($route, ['year' => $year, 'month' => ''] + array_diff_key($filters, ['page' => true]));
            $nav .= '<li class="achron-year"><a href="'.$href.'">'.af_achron_e($years[$year]).'</a></li>';
            $previousYear = $year;
        }
        if ($month > 0) {
            $selected = (string)$filters['year'] === $year && (int)$filters['month'] === $month;
            $href = af_achron_link($route, ['year' => $year, 'month' => $month] + array_diff_key($filters, ['page' => true]));
            $nav .= '<li><a'.($selected ? ' aria-current="date"' : '').' href="'.$href.'">'.
                af_achron_e(af_achron_month_label($month, $calendar).' · '.$date['total']).'</a></li>';
        }
    }
    $nav .= '</ul></nav>';

    $labels = static fn(array $keys): array => array_combine($keys, array_map('af_achron_t', $keys));
    $controls = af_achron_select('year', 'year', $years, (string)$filters['year']).
        af_achron_select('state', 'state', ['' => af_achron_t('any')] + $labels(['active', 'paused', 'completed']), $filters['state']).
        af_achron_select('type', 'type', [0 => af_achron_t('any')] + array_column($options['types'], 'label', 'id'), (string)$filters['type']).
        af_achron_select('character', 'character', [0 => af_achron_t('filter_character')] + array_column($options['characters'], 'name', 'application_tid'), (string)$filters['character']).
        af_achron_select('location', 'location', ['' => af_achron_t('filter_location')] + array_combine($options['locations'], $options['locations']), $filters['location']).
        af_achron_select('sort', 'sort', $labels(['newest', 'oldest']), $filters['sort']).
        af_achron_select('month', 'month', $months, (string)$filters['month']);
    if ($options['arcs']) {
        $controls .= af_achron_select('arc', 'arc', [0 => af_achron_t('any')] + $options['arcs'], (string)$filters['arc']);
    }
    $form = '<details open class="achron-filters" data-atf-component="atf.achron.filter-panel"><summary>'.af_achron_e(af_achron_t('filters')).'</summary>'.
        '<form action="'.$route.'" method="get"><div class="achron-fields">'.$controls.'</div>'.
        '<div class="achron-search"><label><span class="achron-sr">'.af_achron_e(af_achron_t('search')).'</span>'.
        '<input type="search" name="q" value="'.af_achron_e($filters['q']).'" placeholder="'.af_achron_e(af_achron_t('search')).'"></label>'.
        '<button class="achron-button">'.af_achron_e(af_achron_t('apply')).'</button></div></form></details>';
    $html = $form.'<div class="achron-timeline" data-atf-component="atf.achron.timeline">'.$nav.'<div class="achron-track">';
    $rosters = af_achron_rosters(array_column($model['rows'], 'id'), af_achron_uid());
    $monthKey = '';
    $dateKey = '';
    foreach ($model['rows'] as $row) {
        $month = $row['calendar_id'].'-'.$row['start_year'].'-'.$row['start_month'];
        if ($month !== $monthKey) {
            $definition = json_decode($row['calendar_definition'] ?? '{}', true) ?: [];
            $heading = $row['start_year'] === null ? af_achron_t('undated')
                : trim(($row['start_month'] ? af_achron_month_label((int)$row['start_month'], $definition) : '').' '.$row['start_year'].' '.($definition['era'] ?? ''));
            $html .= '<h2 class="achron-month">'.af_achron_e($heading).'</h2>';
            $monthKey = $month;
            $dateKey = '';
        }
        $date = $month.'-'.(int)$row['start_day'];
        if ($date !== $dateKey) {
            $html .= '<div class="achron-date" data-atf-component="atf.achron.timeline-group">'.af_achron_e(af_achron_date_label($row, 'start', true)).'</div>';
            $dateKey = $date;
        }
        $html .= af_achron_card($row, $rosters[(int)$row['id']] ?? []);
    }
    if (!$model['rows']) {
        $html .= '<p class="achron-empty">'.af_achron_e(af_achron_t('episodes_empty')).'</p>';
    }
    return $html.af_achron_pager($route, $filters, $model['page'], $model['more']).'</div></div>';
}

function af_achron_pager(string $route, array $filters, int $page, bool $more): string
{
    $html = '<nav class="achron-pagination" aria-label="'.af_achron_e(af_achron_t('next')).'">';
    if ($page > 1) {
        $html .= '<a rel="prev" href="'.af_achron_link($route, ['page' => $page - 1] + $filters).'">'.af_achron_e(af_achron_t('previous')).'</a>';
    }
    if ($more) {
        $html .= '<a rel="next" href="'.af_achron_link($route, ['page' => $page + 1] + $filters).'">'.af_achron_e(af_achron_t('next')).'</a>';
    }
    return $html.'</nav>';
}

function af_achron_queue(array $roster, int $current, bool $live = false): string
{
    if (!$roster) {
        return '';
    }
    $html = '<ol class="achron-queue" data-atf-component="atf.achron.participant-row">';
    foreach ($roster as $member) {
        if ($member['status'] !== 'active') {
            continue;
        }
        $selected = (int)$member['id'] === $current;
        $avatar = (string)$member['avatar'];
        $image = preg_match('~\A(?:https?://|(?:\./)?(?:uploads|images)/)[^\s<>"\x27]+\z~iD', $avatar)
            ? '<img src="'.af_achron_e($avatar).'" alt="" loading="lazy">' : '';
        $liveAttrs = $live ? ' data-af-sync-choice="current" data-af-sync-choice-component="atf.achron.turn-indicator" data-af-sync-choice-id="'.(int)$member['id'].'"' : '';
        $html .= '<li'.$liveAttrs.($selected ? ' aria-current="step" data-atf-component="atf.achron.turn-indicator"' : '').'>'.
            $image.'<span>'.af_achron_e($member['name']).'</span>'.
            ($selected || $live ? '<span class="achron-sr"'.($live ? ' data-af-sync-choice-label' : '').($selected ? '' : ' hidden').'>'
                .af_achron_e(af_achron_t('current')).'</span>' : '').'</li>';
    }
    return $html.'</ol>';
}

function af_achron_checker_view(array $model, array $filters): string
{
    $html = '<dl class="achron-summary" data-atf-component="atf.achron.checker-summary">';
    foreach ($model['summary'] as $key => $count) {
        $html .= '<div class="achron-summary--'.$key.'"><dt>'.af_achron_e(af_achron_t($key)).'</dt><dd>'.$count.'</dd></div>';
    }
    $html .= '</dl><div class="achron-checker-tools"><nav aria-label="'.af_achron_e(af_achron_t('filters')).'">';
    foreach (['' => 'any_episodes', 'mine' => 'mine', 'waiting' => 'waiting', 'paused' => 'paused', 'stale' => 'stale_filter'] as $key => $label) {
        $url = af_achron_link('episodechecker.php', ['status' => $key, 'page' => 1] + $filters);
        $html .= '<a href="'.$url.'"'.($key === $filters['status'] ? ' aria-current="page"' : '').'>'.af_achron_e(af_achron_t($label)).'</a>';
    }
    $html .= '</nav><form action="episodechecker.php" method="get"><input type="hidden" name="status" value="'.af_achron_e($filters['status']).'">'.
        af_achron_select('account', 'account', ['' => af_achron_t('linked_accounts'), 'current' => af_achron_t('current_account')], $filters['account']).
        af_achron_select('character', 'character', [0 => af_achron_t('all_characters')] + $model['characters'], (string)$filters['character']).
        '<button class="achron-button">'.af_achron_e(af_achron_t('apply')).'</button></form></div>';
    $rows = $model['rows'];
    foreach ($rows as $row) {
        $current = $row['issue'] !== '' || $row['state'] !== 'active' || (string)$row['closed'] !== '0'
            ? 0 : (int)$row['current_id'];
        $roster = $model['rosters'][(int)$row['id']] ?? [];
        $href = af_achron_e(get_thread_link((int)$row['tid']));
        $html .= '<article class="achron-card atf-framed-card'.($row['group'] === 'mine' ? ' achron-card--mine' : '').'">'.
            af_achron_frame('card').'<div class="achron-card-head"><div>'.
            af_achron_status_chip($row['group'], $row['group'] === 'mine' ? 'your_turn' : '').
            ' <span>'.af_achron_e(af_achron_t($row['mode'] === 'gm' ? 'mode_gm' : $row['mode'])).'</span></div>';
        if ($current && $row['waiting_since'] !== null) {
            $html .= '<span>'.af_achron_e(af_achron_t('wait_since')).' '.
                my_date('relative', (int)$row['waiting_since']).'</span>';
        }
        $html .= '</div><h2><a href="'.$href.'">'.af_achron_e($row['subject']).'</a></h2><p>'.
            af_achron_e(af_achron_t('own_character').' · '.implode(', ', array_column($row['own'], 'name'))).'</p>';
        if ($row['state'] === 'paused' || $row['issue'] !== '') {
            $html .= '<p>'.af_achron_e(af_achron_t($row['state'] === 'paused' ? 'monitor_paused' : 'monitor_blocked')).'</p>';
        } elseif ($row['mode'] !== 'free') {
            $html .= af_achron_queue($roster, $current);
        }
        $html .= '<footer class="achron-card-foot">';
        if ($row['visible_last_pid'] !== null) {
            $html .= '<a href="'.af_achron_e(get_post_link((int)$row['visible_last_pid'], (int)$row['tid'])).
                '#pid'.(int)$row['visible_last_pid'].'">'.af_achron_e(af_achron_t('last_post')).'</a>';
        }
        $own = $roster[$current] ?? [];
        if ($row['group'] === 'mine' && (int)($own['account_uid'] ?? 0) === af_achron_uid() && af_achron_can_reply($row)) {
            $href = af_achron_link('newreply.php', ['tid' => (int)$row['tid']]);
            $html .= '<a class="achron-button" href="'.$href.'">'.af_achron_e(af_achron_t('answer')).'</a>';
        } else {
            $html .= '<a href="'.$href.'">'.af_achron_e(af_achron_t('episode_link')).'</a>';
        }
        $html .= '</footer></article>';
    }
    if (!$rows) {
        $html .= '<p class="achron-empty">'.af_achron_e(af_achron_t('episodes_empty')).'</p>';
    }
    return $html.af_achron_pager('episodechecker.php', $filters, $model['page'], $model['more']);
}

function af_achron_render_page(string $surface): void
{
    global $mybb;
    $checker = $surface === 'episodechecker';
    $config = af_achron_config();
    if (!($config[$checker ? 'checker' : 'chronology']) || ($checker && !af_achron_uid())) {
        error_no_permission();
    }
    $title = af_achron_t($checker ? 'checker' : 'chronology');
    add_breadcrumb($title, $surface.'.php');

    $filters = ['page' => $mybb->get_input('page', MyBB::INPUT_INT), 'character' => $mybb->get_input('character', MyBB::INPUT_INT)];
    if ($checker) {
        foreach (['account', 'status'] as $key) {
            $filters[$key] = $mybb->get_input($key);
        }
        $view = af_achron_checker_view(af_achron_checker_data($filters), $filters);
    } else {
        foreach (['year', 'month', 'state', 'location', 'sort', 'q'] as $key) {
            $filters[$key] = $mybb->get_input($key);
        }
        $filters['type'] = $mybb->get_input('type', MyBB::INPUT_INT);
        $filters['arc'] = $mybb->get_input('arc', MyBB::INPUT_INT);
        $view = af_achron_timeline(af_achron_chronology_data($filters + ['include_options' => true]), $filters);
    }
    $content = '<div class="achron achron--'.$surface.'" data-achron-page="'.$surface.'"><h1>'.af_achron_e($title).'</h1>'.$view.'</div>';
    af_front_output_template_string($title, file_get_contents(dirname(__DIR__).'/templates/page.html'), ['achron_content' => $content]);
}

function af_achron_hidden(string $name, string $value): string
{
    return '<input type="hidden" name="'.af_achron_e($name).'" value="'.af_achron_e($value).'">';
}

function af_achron_field(string $name, string $label, string $value = '', string $type = 'text', string $attributes = ''): string
{
    return '<label><span>'.af_achron_e(af_achron_t($label)).'</span><input type="'.$type.'" name="'.af_achron_e($name).
        '" value="'.af_achron_e($value).'" '.$attributes.'></label>';
}

function af_achron_episode_form(array $episode, string $command, string $fields = '', string $label = '', bool $expanded = true, string $attrs = ''): string
{
    global $mybb;
    return '<form class="achron-action'.($expanded ? '' : ' achron-action--inline').'" method="post" action="chronology.php?action=manage"'.$attrs.'>'.
        af_achron_hidden('my_post_key', $mybb->post_code).af_achron_hidden('tid', (string)$episode['tid']).
        af_achron_hidden('revision', (string)$episode['revision']).af_achron_hidden('command', $command).$fields.
        '<button class="achron-button" type="submit">'.af_achron_e(af_achron_t($label ?: $command)).'</button></form>';
}

function af_achron_panel_content(array $row, array $roster, bool $manager, bool $live = false): string
{
    $tid = (int)$row['tid'];
    $current = af_achron_post_sync_turn($row);
    $info = ['date' => af_achron_date_label($row), 'location' => $row['location'], 'type' => $row['type_label'] ?? '',
        'mode' => af_achron_t($row['mode'] === 'gm' ? 'mode_gm' : $row['mode'])];
    if ($row['end_year'] !== null) {
        $info['date'] .= ' – '.af_achron_date_label($row, 'end');
    }
    $html = '<div class="achron-card-head"><h2>'.af_achron_e(af_achron_t('episode_info')).'</h2>'.
        af_achron_status_chip($row['state'], '', $live).'</div><dl class="achron-info">';
    foreach ($info as $key => $value) {
        if ($value !== '') {
            $html .= '<div><dt>'.af_achron_e(af_achron_t($key)).'</dt><dd>'.af_achron_e($value).'</dd></div>';
        }
    }
    $html .= '</dl>';
    if ($roster) {
        $html .= '<h3>'.af_achron_e(af_achron_t('queue')).'</h3>'.af_achron_queue($roster, $current, $live);
    }
    if ($row['issue'] !== '' || $live) {
        $html .= '<p role="status"'.($live ? ' data-af-sync-field="issue" data-af-sync-hide-empty' : '').($row['issue'] === '' ? ' hidden' : '').'>'.
            ($row['issue'] === '' ? '' : af_achron_e(af_achron_t($row['issue']))).'</p>';
    }
    $html .= '<div class="achron-panel-actions">';
    if (af_achron_config()['chronology']) {
        $html .= '<a href="chronology.php">'.af_achron_e(af_achron_t('chronology')).'</a>';
    }
    $own = array_filter($roster, static fn(array $member): bool => (int)$member['account_uid'] === af_achron_uid());
    $manager = $manager || (bool)array_filter($own,
        static fn(array $member): bool => $member['role'] === 'gm' && $member['status'] === 'active');
    if ($manager || $own) {
        $html .= '<a class="achron-button" href="'.af_achron_link('chronology.php', ['action' => 'manage', 'tid' => $tid]).'">'.
            af_achron_e(af_achron_t('manage')).'</a>';
    }
    $canSkip = $current && ($manager || isset($own[$current]));
    if ($canSkip || ($live && ($manager || $own))) {
        $attrs = $live ? ' data-af-sync-show="skip" data-af-sync-revision="revision"' : '';
        $html .= af_achron_episode_form($row, 'skip', '', '', false, $attrs.($canSkip ? '' : ' hidden'));
    }
    if ($manager) {
        $actions = match ($row['state']) {
            'paused' => ['resume', 'complete'],
            'completed' => ['reopen'],
            default => ['pause', 'complete'],
        };
        foreach ($actions as $action) {
            $html .= af_achron_episode_form($row, $action, '', '', false);
        }
    }
    return $html.'</div>';
}

function af_achron_render_panel(int $tid): string
{
    static $rendered = [];
    if (array_key_exists($tid, $rendered)) {
        return $rendered[$tid];
    }
    if ($tid <= 0 || !AF_AchronStorage::ready()) {
        return $rendered[$tid] = '';
    }
    try {
        $row = af_achron_chronology_data([], null, $tid)['rows'][0] ?? null;
        if (!$row) {
            return $rendered[$tid] = '';
        }
        $roster = af_achron_rosters([(int)$row['id']], af_achron_uid(), true)[(int)$row['id']] ?? [];
        $live = af_post_sync_enabled();
        $attrs = $live ? ' data-af-sync-area="chronology" data-af-sync-tid="'.$tid.'"' : '';
        return $rendered[$tid] = '<section class="achron achron-panel atf-framed-card" data-achron-panel'.$attrs
            .' data-atf-component="atf.achron.episode-information">'
            .af_achron_frame('card').af_achron_panel_content($row, $roster, af_achron_can_manage($row), $live).'</section>';
    } catch (Throwable) {
        return $rendered[$tid] = '';
    }
}

function af_achron_manage_page(): void
{
    global $mybb;
    $uid = af_achron_uid();
    $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
    $row = af_achron_chronology_data([], null, $tid)['rows'][0] ?? null;
    if (!$row || !$uid) {
        error_no_permission();
    }
    $roster = af_achron_rosters([(int)$row['id']], $uid, true)[(int)$row['id']] ?? [];
    $own = array_filter($roster, static fn(array $member): bool => (int)$member['account_uid'] === $uid);
    $owner = af_achron_can_manage($row);
    $manager = $owner || (bool)array_filter($own, static fn(array $member): bool =>
        $member['status'] === 'active' && $member['role'] === 'gm');
    // A native post author can submit a classification correction with the same ACL checks.
    if (!$manager && !$own && $mybb->request_method !== 'post') {
        error_no_permission();
    }

    $message = '';
    if ($mybb->request_method === 'post') {
        verify_post_check($mybb->get_input('my_post_key'));
        try {
            $input = [];
            foreach (['reason', 'role', 'order', 'mode', 'kind'] as $key) {
                $input[$key] = $mybb->get_input($key);
            }
            foreach (['participant', 'application', 'pid'] as $key) {
                $input[$key] = $mybb->get_input($key, MyBB::INPUT_INT);
            }
            $command = $mybb->get_input('command');
            $revision = $mybb->get_input('revision', MyBB::INPUT_INT);
            $event = match ($command) {
                'classify' => af_achron_reclassify($tid, $revision, $input['pid'], $input['kind'], $input['reason']),
                'recover_posts' => af_achron_recover_posts($tid, $revision, $mybb->get_input('recovery_token'), $input['reason']),
                default => af_achron_command($tid, $revision, $command, $input),
            };
            af_achron_observe(static fn() => af_achron_dispatch_events([$event]));
            redirect(get_thread_link($tid), af_achron_t('saved'));
            return;
        } catch (DomainException $error) {
            $message = af_achron_t($error->getMessage());
        } catch (Throwable) {
            $message = af_achron_t('storage_unavailable');
        }
    }

    $title = af_achron_t('manage');
    add_breadcrumb(af_achron_e($row['subject']), get_thread_link($tid));
    add_breadcrumb($title);
    $html = '<div class="achron" data-achron-page="manage"><h1>'.af_achron_e($title).'</h1>';
    if ($message !== '') {
        $html .= '<p role="alert">'.af_achron_e($message).'</p>';
    }
    $html .= '<section class="achron-panel">'.af_achron_panel_content($row, $roster, $owner).'</section>';
    if ($row['state'] !== 'completed') {
        $html .= '<section class="achron-panel"><h2>'.af_achron_e(af_achron_t('participants')).'</h2>';
        if ($manager) {
            $query = $mybb->get_input('character_query');
            $html .= '<form class="achron-action" method="get" action="chronology.php">'.
                af_achron_hidden('action', 'manage').af_achron_hidden('tid', (string)$tid).
                af_achron_field('character_query', 'character_search', $query, 'search', 'minlength="2" maxlength="100" required').
                '<button class="achron-button">'.af_achron_e(af_achron_t('search')).'</button></form>';
            $matches = function_exists('af_kb_episode_character_search') ? af_kb_episode_character_search($query) : [];
            $eligible = af_achron_characters(array_column($matches, 'application_tid'), $uid);
            $choices = array_column($eligible, 'name', 'application_tid');
            if ($query !== '' && !$choices) {
                $html .= '<p>'.af_achron_e(af_achron_t('identity_unconfirmed')).'</p>';
            }
            $target = $choices ? af_achron_select('application', 'character', $choices, '')
                : af_achron_field('application', 'application', '', 'number', 'min="1" required');
            $html .= af_achron_episode_form($row, 'invite', $target.
                af_achron_select('role', 'role', ['player' => af_achron_t('player'), 'gm' => af_achron_t('gm')], 'player'));
        }
        foreach ($roster as $member) {
            if ($member['status'] === 'left' || (!$manager && (int)$member['account_uid'] !== $uid)) {
                continue;
            }
            $hidden = af_achron_hidden('participant', (string)$member['id']);
            $html .= '<div class="achron-member"><strong>'.af_achron_e($member['name']).'</strong> <span>#'.
                (int)$member['id'].' · '.af_achron_e(af_achron_t($member['status'])).'</span>';
            if ((int)$member['account_uid'] === $uid) {
                if ($member['status'] === 'invited') {
                    $html .= af_achron_episode_form($row, 'accept', $hidden, '', false);
                }
                $html .= af_achron_episode_form($row, 'leave', $hidden, '', false);
            }
            if ($manager) {
                $html .= af_achron_episode_form($row, 'remove', $hidden, '', false).
                    af_achron_episode_form($row, 'role', $hidden.
                    af_achron_select('role', 'role', ['player' => af_achron_t('player'), 'gm' => af_achron_t('gm')], $member['role']), 'submit');
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }
    if ($manager && $row['state'] !== 'completed') {
        $active = array_filter($roster, static fn(array $member): bool => $member['status'] === 'active');
        $participants = [0 => '—'] + array_column($active, 'name', 'id');
        $reason = af_achron_field('reason', 'reason', '', 'text', 'maxlength="400" required');
        $html .= '<section class="achron-panel"><h2>'.af_achron_e(af_achron_t('queue')).'</h2>'.
            '<p>'.af_achron_e(af_achron_t('thread_queue_help')).'</p>'.
            af_achron_episode_form($row, 'mode',
                af_achron_select('mode', 'mode', ['fixed' => af_achron_t('fixed'), 'free' => af_achron_t('free'), 'gm' => af_achron_t('mode_gm')],
                    $row['mode']), 'submit').
            af_achron_episode_form($row, 'reorder', af_achron_field('order', 'order_hint', implode(' ', array_keys($active)))).
            af_achron_episode_form($row, $row['issue'] !== '' ? 'repair' : 'assign',
                af_achron_select('participant', 'current', $participants, (string)($row['current_id'] ?? 0)).$reason).
            af_achron_episode_form($row, 'accept_post', af_achron_field('pid', 'pid', '', 'number', 'min="1" required').$reason);
        if ($owner && (int)$row['firstpost'] > 0) {
            $html .= '<a href="'.af_achron_link('editpost.php', ['pid' => $row['firstpost']]).'">'.af_achron_e(af_achron_t('native_edit')).'</a>';
        }
        $html .= '</section>';
        if ($row['issue'] === 'reconcile') {
            $events = AF_AchronStorage::rows('SELECT kind,occurred_at,from_revision,to_revision,detail FROM '.
                AF_AchronStorage::table('event').' WHERE episode_id=? ORDER BY id DESC LIMIT 20', [(int)$row['id']]);
            $html .= '<section class="achron-panel"><h2>'.af_achron_e(af_achron_t('diagnostics')).'</h2><ol>';
            foreach ($events as $event) {
                $detail = json_decode($event['detail'], true) ?: [];
                $html .= '<li>'.my_date('relative', (int)$event['occurred_at']).' · '.af_achron_e(af_achron_t($event['kind'])).
                    ' · '.(int)$event['from_revision'].' → '.(int)$event['to_revision'].
                    (isset($detail['pid']) ? ' · PID '.(int)$detail['pid'] : '').'</li>';
            }
            $html .= '</ol></section>';
        }
    }
    if ($owner && $mybb->get_input('recovery') === '1') {
        $native = af_achron_native_thread($tid);
        $candidates = $native && af_achron_can_manage($native) ? af_achron_recovery_preview($row, $native) : [];
        $html .= '<section class="achron-panel"><h2>'.af_achron_e(af_achron_t('recovery')).'</h2>';
        if ($candidates) {
            $html .= '<ul>';
            foreach ($candidates as $post) {
                $postId = (int)$post['pid'];
                $html .= '<li><a href="'.af_achron_e(get_post_link($postId, $tid)).'#pid'.$postId.'">PID '.$postId.'</a></li>';
            }
            $html .= '</ul>'.af_achron_episode_form($row, 'recover_posts',
                af_achron_hidden('recovery_token', af_achron_missing_token($row, $native, $candidates)).
                af_achron_field('reason', 'reason', '', 'text', 'maxlength="400" required'));
        } else {
            $html .= '<p>'.af_achron_e(af_achron_t('no_recovery_posts')).'</p>';
        }
        $html .= '</section>';
    } elseif ($owner) {
        $html .= '<a href="'.af_achron_link('chronology.php', ['action' => 'manage', 'tid' => $tid, 'recovery' => 1]).'">'.
            af_achron_e(af_achron_t('preview_recovery')).'</a>';
    }
    if ($manager || $own) {
        $html .= '<section class="achron-panel"><h2>'.af_achron_e(af_achron_t('post_kind')).'</h2>'.
            af_achron_episode_form($row, 'classify', af_achron_field('pid', 'pid', '', 'number', 'min="1" required').
                af_achron_select('kind', 'post_kind', ['ic' => af_achron_t('ic'), 'ooc' => af_achron_t('ooc'), 'gm' => af_achron_t('gm_post')], 'ooc').
                af_achron_field('reason', 'reason', '', 'text', 'maxlength="400" required')).'</section>';
    }

    af_front_output_template_string($title, file_get_contents(dirname(__DIR__).'/templates/page.html'),
        ['achron_content' => $html.'</div>']);
}
