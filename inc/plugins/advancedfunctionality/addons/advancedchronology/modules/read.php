<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_from(): string
{
    return ' FROM '.AF_AchronStorage::table('episode').' e JOIN '.AF_AchronStorage::native('threads').' t ON t.tid=e.tid';
}

function af_achron_read_where(): string
{
    return af_achron_thread_filter(af_achron_config()['forums'], af_achron_uid());
}

function af_achron_read_fields(): string
{
    return 'e.*,t.fid,t.uid,t.subject,t.closed,t.visible,t.replies,t.firstpost,
        ty.label AS type_label,cal.definition AS calendar_definition,pp.pid AS visible_last_pid';
}

function af_achron_joins(): string
{
    return ' LEFT JOIN '.AF_AchronStorage::table('type').' ty ON ty.id=e.type_id LEFT JOIN '.
        AF_AchronStorage::table('calendar').' cal ON cal.id=e.calendar_id LEFT JOIN '.
        AF_AchronStorage::native('posts').' pp ON pp.pid=e.last_pid AND pp.tid=t.tid AND pp.visible=1';
}

function af_achron_character_options(string $where, array $args): array
{
    $rows = AF_AchronStorage::rows('SELECT DISTINCT p.application_tid'.
        af_achron_from().' JOIN '.AF_AchronStorage::table('participant')." p ON p.episode_id=e.id AND p.status='active'".
        ' WHERE '.$where.' ORDER BY p.application_tid DESC LIMIT 100', $args);
    return af_achron_characters(array_column($rows, 'application_tid'), af_achron_uid());
}

function af_achron_chronology_data(array $filters, ?int $episodeId = null, ?int $tid = null): array
{
    $where = af_achron_read_where();
    $args = [];
    $pageSize = (int)af_achron_config()['page_size'];
    if ($episodeId !== null || $tid !== null) {
        $field = $episodeId !== null ? 'e.id' : 'e.tid';
        $row = AF_AchronStorage::row('SELECT '.af_achron_read_fields().af_achron_from().af_achron_joins().
            ' WHERE '.$where.' AND '.$field.'=?', [$episodeId ?? $tid]);
        return ['rows' => $row ? [$row] : []];
    }
    $options = [];
    if (!empty($filters['include_options'])) {
        $options['dates'] = AF_AchronStorage::rows('SELECT e.start_year,e.start_month,COUNT(*) AS total'.
            af_achron_from().' WHERE '.$where.' GROUP BY e.start_year,e.start_month ORDER BY e.start_year DESC,e.start_month DESC LIMIT 240');
        $options['locations'] = array_column(AF_AchronStorage::rows('SELECT DISTINCT e.location'.
            af_achron_from().' WHERE '.$where." AND e.location <> '' ORDER BY e.location LIMIT 100"), 'location');
        $options['types'] = AF_AchronStorage::rows('SELECT DISTINCT ty.id,ty.label'.af_achron_from().' JOIN '.
            AF_AchronStorage::table('type').' ty ON ty.id=e.type_id WHERE '.$where.' ORDER BY ty.label,ty.id LIMIT 100');
        $options['characters'] = af_achron_character_options($where, []);
        $arcs = af_achron_plotter('arcs', ['limit' => 100]);
        $options['arcs'] = [];
        foreach (array_slice((array)($arcs['arcs'] ?? []), 0, 100) as $arc) {
            if (is_array($arc) && (int)($arc['id'] ?? 0) > 0 && is_string($arc['title'] ?? null)) {
                $options['arcs'][(int)$arc['id']] = $arc['title'];
            }
        }
    }

    if (!empty($filters['arc'])) {
        $projection = af_achron_plotter('episode_ids', ['arc_id' => (int)$filters['arc'], 'limit' => 250]);
        $ids = array_values(array_filter(array_map('intval', array_slice((array)($projection['episode_ids'] ?? []), 0, 250))));
        $where .= $ids ? ' AND e.id IN ('.implode(',', $ids).')' : ' AND 1=0';
    }
    if (in_array($filters['state'] ?? '', ['active', 'paused', 'completed'], true)) {
        $where .= ' AND e.state=?';
        $args[] = $filters['state'];
    }
    if (($filters['year'] ?? '') === 'undated') {
        $where .= ' AND e.start_key IS NULL';
    } elseif (preg_match('/\A-?[0-9]{1,6}\z/D', (string)($filters['year'] ?? ''))) {
        $where .= ' AND e.start_year=?';
        $args[] = (int)$filters['year'];
        if ((int)($filters['month'] ?? 0) > 0) {
            $where .= ' AND e.start_month=?';
            $args[] = (int)$filters['month'];
        }
    }
    if (($filters['from'] ?? null) !== null) {
        $where .= ' AND e.latest_key>=?';
        $args[] = (int)$filters['from'];
    }
    if (($filters['through'] ?? null) !== null) {
        $where .= ' AND e.start_key<=?';
        $args[] = (int)$filters['through'];
    }
    if (trim((string)($filters['location'] ?? '')) !== '') {
        $where .= ' AND e.location=?';
        $args[] = (string)$filters['location'];
    }
    if ((int)($filters['type'] ?? 0) > 0) {
        $where .= ' AND e.type_id=?';
        $args[] = (int)$filters['type'];
    }
    if ((int)($filters['character'] ?? 0) > 0) {
        $application = (int)$filters['character'];
        $character = af_achron_characters([$application], af_achron_uid())[$application] ?? null;
        if (!$character) {
            $where .= ' AND 1=0';
        } else {
            $where .= ' AND EXISTS (SELECT 1 FROM '.AF_AchronStorage::table('participant').
                " p WHERE p.episode_id=e.id AND p.application_tid=? AND p.character_id=? AND p.account_uid=? AND p.status='active')";
            array_push($args, $application, $character['character_id'], $character['account_uid']);
        }
    }
    $query = trim((string)($filters['q'] ?? ''));
    if ($query !== '') {
        $pattern = '%'.strtr(my_substr($query, 0, 120), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $where .= " AND (t.subject LIKE ? ESCAPE '!' OR e.description LIKE ? ESCAPE '!')";
        array_push($args, $pattern, $pattern);
    }

    $direction = ($filters['sort'] ?? '') === 'oldest' ? 'ASC' : 'DESC';
    $page = max(1, min(10000, (int)($filters['page'] ?? 1)));
    $offset = ($page - 1) * $pageSize;
    $rows = AF_AchronStorage::rows('SELECT '.af_achron_read_fields().af_achron_from().af_achron_joins().
        ' WHERE '.$where." ORDER BY e.start_key IS NULL,e.start_key $direction,e.id $direction LIMIT ".($pageSize + 1)." OFFSET $offset", $args);
    $more = count($rows) > $pageSize;
    return ['rows' => array_slice($rows, 0, $pageSize), 'options' => $options, 'more' => $more, 'page' => $page];
}

function af_achron_checker_data(array $filters, int $limit = 250): array
{
    $accounts = af_achron_account_ids(($filters['account'] ?? '') !== 'current');
    $summary = ['all' => 0, 'mine' => 0, 'waiting' => 0, 'paused' => 0];
    if (!$accounts) {
        return ['rows' => [], 'summary' => $summary, 'rosters' => [], 'characters' => [], 'bounded' => false];
    }
    $where = af_achron_read_where()." AND e.state IN ('active','paused') AND EXISTS (SELECT 1 FROM ".
        AF_AchronStorage::table('participant')." p WHERE p.episode_id=e.id AND p.account_uid IN (".implode(',', $accounts).
        ") AND p.status IN ('active','invited'))";
    $selected = (int)($filters['character'] ?? 0);
    $selection = [];
    $characters = [];
    if ($selected > 0) {
        $possible = AF_AchronStorage::rows('SELECT DISTINCT p.application_tid'.af_achron_from().' JOIN '.
            AF_AchronStorage::table('participant')." p ON p.episode_id=e.id AND p.status IN ('active','invited')
            WHERE ".$where.' AND p.account_uid IN ('.implode(',', $accounts).') ORDER BY p.application_tid DESC LIMIT 100');
        foreach (af_achron_characters(array_column($possible, 'application_tid'), af_achron_uid()) as $tid => $character) {
            $characters[$tid] = $character['name'];
        }
        $character = af_achron_characters([$selected], af_achron_uid())[$selected] ?? null;
        if (!$character || !in_array($character['account_uid'], $accounts, true)) {
            $where .= ' AND 1=0';
        } else {
            $where .= ' AND EXISTS (SELECT 1 FROM '.AF_AchronStorage::table('participant').
                " cp WHERE cp.episode_id=e.id AND cp.status IN ('active','invited') AND cp.application_tid=?
                AND cp.character_id=? AND cp.account_uid=?)";
            $selection = [$selected, $character['character_id'], $character['account_uid']];
        }
    }
    $rows = AF_AchronStorage::rows('SELECT '.af_achron_read_fields().af_achron_from().af_achron_joins().
        ' WHERE '.$where.' ORDER BY e.waiting_since DESC,e.id DESC LIMIT '.($limit + 1), $selection);
    $bounded = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);
    $rosters = af_achron_rosters(array_column($rows, 'id'), af_achron_uid(), true);
    $result = [];
    $status = (string)($filters['status'] ?? '');
    $staleBefore = time() - 3600 * af_achron_config()['stale_hours'];
    foreach ($rows as $row) {
        $roster = $rosters[(int)$row['id']] ?? [];
        $own = array_filter($roster, static fn(array $member): bool =>
            in_array((int)$member['account_uid'], $accounts, true) && in_array($member['status'], ['active', 'invited'], true));
        if (!$own) {
            continue;
        }
        foreach ($own as $member) {
            $characters[(int)$member['application_tid']] = $member['name'];
        }
        if ($selected && !in_array($selected, array_map('intval', array_column($own, 'application_tid')), true)) {
            continue;
        }
        $current = $roster[(int)($row['current_id'] ?? 0)] ?? [];
        $myTurn = $row['state'] === 'active' && $row['issue'] === '' && (string)$row['closed'] === '0'
            && $row['mode'] !== 'free' && ($current['status'] ?? '') === 'active'
            && isset($own[(int)($row['current_id'] ?? 0)])
            && ($selected === 0 || (int)$current['application_tid'] === $selected);
        $group = $row['state'] === 'paused' ? 'paused' : ($myTurn ? 'mine' : 'waiting');
        $summary[$group]++;
        $summary['all']++;
        $activity = (int)($row['waiting_since'] ?? $row['last_activity'] ?? $row['registered_at']);
        if (($status === 'stale' && $activity > $staleBefore)
            || (in_array($status, ['mine', 'waiting', 'paused'], true) && $group !== $status)) {
            continue;
        }
        $row['group'] = $group;
        $row['own'] = $own;
        $row['activity'] = $activity;
        $result[] = $row;
    }
    $priority = ['mine' => 0, 'waiting' => 1, 'paused' => 2];
    usort($result, static fn(array $a, array $b): int =>
        [$priority[$a['group']], $a['activity'], (int)$a['id']] <=> [$priority[$b['group']], $b['activity'], (int)$b['id']]);
    return ['rows' => $result, 'summary' => $summary, 'rosters' => $rosters, 'characters' => $characters, 'bounded' => $bounded];
}

/**
 * Chronology → Plotter, version 1. The viewer is always the authenticated
 * MyBB request context, including when a connected account was selected.
 */
function af_advancedchronology_api(int $version, string $operation, array $arguments = []): ?array
{
    if ($version !== 1 || !af_is_addon_enabled('advancedchronology') || !AF_AchronStorage::ready()) {
        return null;
    }
    if ($operation === 'capabilities') {
        return ['version' => 1, 'reads' => ['episode', 'thread', 'list'], 'plotter_links' => 1];
    }
    if (!in_array($operation, ['episode', 'thread', 'list'], true)) {
        return null;
    }
    if ($operation === 'list') {
        unset($arguments['include_options']);
        $read = af_achron_chronology_data($arguments);
    } elseif ($operation === 'episode') {
        $read = af_achron_chronology_data([], (int)($arguments['episode_id'] ?? 0));
    } else {
        $read = af_achron_chronology_data([], null, (int)($arguments['thread_id'] ?? 0));
    }
    $rosters = af_achron_rosters(array_column($read['rows'], 'id'), af_achron_uid());
    $results = [];
    foreach ($read['rows'] as $row) {
        $date = static function (string $prefix) use ($row): ?array {
            return $row[$prefix.'_year'] === null ? null : [
                'year' => (int)$row[$prefix.'_year'],
                'month' => $row[$prefix.'_month'] === null ? null : (int)$row[$prefix.'_month'],
                'day' => $row[$prefix.'_day'] === null ? null : (int)$row[$prefix.'_day'],
            ];
        };
        $results[] = [
            'episode_id' => (int)$row['id'], 'thread_id' => (int)$row['tid'], 'title' => (string)$row['subject'],
            'url' => get_thread_link((int)$row['tid']), 'state' => $row['state'], 'revision' => (int)$row['revision'],
            'calendar_revision' => (int)$row['calendar_id'], 'start' => $date('start'), 'end' => $date('end'),
            'participants' => array_values(array_map(static fn(array $member): array =>
                ['character_id' => (int)$member['character_id'], 'name' => $member['name']],
                $rosters[(int)$row['id']] ?? [])),
        ];
    }
    return $operation === 'list' ? ['version' => 1, 'episodes' => $results, 'more' => $read['more']] : ($results[0] ?? null);
}

/** Optional provider. The future addon's bootstrap must already be active. */
function af_achron_plotter(string $operation, array $arguments): ?array
{
    if (!af_is_addon_enabled('advancedplotter') || !function_exists('af_advancedplotter_chronology_api')) {
        return null;
    }
    try {
        $reply = af_advancedplotter_chronology_api(1, $operation, $arguments);
        return is_array($reply) && ($reply['version'] ?? null) === 1 ? $reply : null;
    } catch (Throwable) {
        return null;
    }
}
