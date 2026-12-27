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

/**
 * Authorize the distinct character bindings once, independently of the number
 * of episodes. Numeric tuples retain the triple proven by the owner APIs.
 */
function af_achron_checker_bindings(array $accounts): array
{
    if (!$accounts) {
        return [];
    }
    $table = AF_AchronStorage::table('participant');
    $rows = AF_AchronStorage::rows("SELECT DISTINCT application_tid,account_uid,character_id FROM $table
        WHERE account_uid IN (".implode(',', array_map('intval', $accounts)).") AND status IN ('active','invited')");
    $characters = af_achron_characters(array_column($rows, 'application_tid'), af_achron_uid());
    $result = [];
    foreach ($rows as $binding) {
        $tid = (int)$binding['application_tid'];
        $character = $characters[$tid] ?? [];
        if (($character['character_id'] ?? 0) === (int)$binding['character_id']
            && ($character['account_uid'] ?? 0) === (int)$binding['account_uid']) {
            $result[$tid] = $character;
        }
    }
    return $result;
}

function af_achron_binding_predicate(array $characters, string $alias): string
{
    if (!$characters) {
        return '1=0';
    }
    $tuples = [];
    foreach ($characters as $tid => $character) {
        $tuples[] = '(' . (int)$tid . ',' . $character['account_uid'] . ',' . $character['character_id'] . ')';
    }
    return "($alias.application_tid,$alias.account_uid,$alias.character_id) IN (".implode(',', $tuples).')';
}

function af_achron_checker_data(array $filters): array
{
    $accounts = af_achron_account_ids(($filters['account'] ?? '') !== 'current');
    $characters = af_achron_checker_bindings($accounts);
    $summary = ['all' => 0, 'mine' => 0, 'waiting' => 0, 'paused' => 0];
    $page = max(1, min(10000, (int)($filters['page'] ?? 1)));
    $model = ['rows' => [], 'summary' => $summary, 'rosters' => [], 'characters' => array_column($characters, 'name', 'application_tid'),
        'page' => $page, 'more' => false];

    $selected = (int)($filters['character'] ?? 0);
    $allowed = $selected > 0 ? array_intersect_key($characters, [$selected => true]) : $characters;
    if (!$allowed) {
        return $model;
    }

    $participants = AF_AchronStorage::table('participant');
    $allowedOwn = af_achron_binding_predicate($allowed, 'p');
    $allowedTurn = af_achron_binding_predicate($allowed, 'c');
    $where = af_achron_read_where()." AND e.state IN ('active','paused') AND EXISTS (SELECT 1 FROM $participants p
        WHERE p.episode_id=e.id AND p.status IN ('active','invited') AND $allowedOwn)";
    $isOwnTurn = "e.state='active' AND e.issue='' AND t.closed='0' AND e.mode IN ('fixed','gm')
        AND EXISTS (SELECT 1 FROM $participants c WHERE c.id=e.current_id AND c.episode_id=e.id
            AND c.status='active' AND $allowedTurn)";
    $group = "CASE WHEN e.state='paused' THEN 'paused' WHEN ($isOwnTurn) THEN 'mine' ELSE 'waiting' END";
    $counts = AF_AchronStorage::rows("SELECT $group AS turn_group,COUNT(*) AS total".af_achron_from().
        ' WHERE '.$where.' GROUP BY turn_group');
    foreach ($counts as $count) {
        $summary[$count['turn_group']] = (int)$count['total'];
        $summary['all'] += (int)$count['total'];
    }

    $status = (string)($filters['status'] ?? '');
    $activity = 'COALESCE(e.waiting_since, e.last_activity, e.registered_at)';
    $arguments = [];
    if (in_array($status, ['mine', 'waiting', 'paused'], true)) {
        $where .= " AND ($group)=?";
        $arguments[] = $status;
    } elseif ($status === 'stale') {
        $where .= " AND $activity<=?";
        $arguments[] = time() - 3600 * af_achron_config()['stale_hours'];
    }
    $size = (int)af_achron_config()['page_size'];
    $offset = ($page - 1) * $size;
    $rows = AF_AchronStorage::rows('SELECT '.af_achron_read_fields().", $group AS turn_group".
        af_achron_from().af_achron_joins().' WHERE '.$where.
        " ORDER BY FIELD(turn_group,'mine','waiting','paused'),$activity,e.id LIMIT ".($size + 1)." OFFSET $offset", $arguments);
    $model['more'] = count($rows) > $size;
    $rows = array_slice($rows, 0, $size);
    $rosters = af_achron_rosters(array_column($rows, 'id'), af_achron_uid(), true);
    foreach ($rows as $row) {
        $roster = $rosters[(int)$row['id']] ?? [];
        $own = array_filter($roster, static fn(array $member): bool =>
            isset($allowed[(int)$member['application_tid']]) && in_array($member['status'], ['active', 'invited'], true));
        if (!$own) {
            continue;
        }
        $row['group'] = $row['turn_group'];
        $row['own'] = $own;
        $model['rows'][] = $row;
    }
    $model['summary'] = $summary;
    $model['rosters'] = $rosters;
    return $model;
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
