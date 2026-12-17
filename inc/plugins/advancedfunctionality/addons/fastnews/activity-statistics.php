<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once dirname(__DIR__, 2).'/forum-header.php';

const AF_ACTIVITY_STATISTICS_CACHE = 'af_activity_statistics_v1';

function af_activity_statistics_sources(): array
{
    global $plugins;
    $sources = [
        'game_posts' => ['scope'=>'game', 'aggregate'=>'af_activity_statistics_count_posts'],
        'non_game_posts' => ['scope'=>'non_game', 'aggregate'=>'af_activity_statistics_count_posts'],
    ];
    return $plugins->run_hooks('af_activity_statistics_sources', $sources);
}

function af_activity_statistics_boards(): array
{
    global $mybb, $plugins;
    $boards = [
        'game_posts' => ['source'=>'game_posts'],
        'non_game_posts' => ['source'=>'non_game_posts',
            'forums'=>af_activity_statistics_ids((string)($mybb->settings['af_fastnews_activity_non_game_forums'] ?? ''))],
    ];
    return array_slice($plugins->run_hooks('af_activity_statistics_boards', $boards), 0, 24, true);
}

function af_activity_statistics_ids(array|string $input): array
{
    $ids = [];
    foreach (is_array($input) ? $input : explode(',', $input) as $id) {
        if ((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,9}$/D', trim((string)$id))) {
            $ids[(int)$id] = (int)$id;
        }
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function af_activity_statistics_timezone(array $board): ?DateTimeZone
{
    global $mybb;
    $offset = max(-840, min(840, (int)round(60 * ((float)($mybb->settings['timezoneoffset'] ?? 0)
        + (int)!empty($mybb->settings['dstcorrection'])))));
    $name = $board['timezone'] ?? sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+',
        intdiv(abs($offset), 60), abs($offset) % 60);
    if (!is_string($name)) return null;
    try {
        return new DateTimeZone($name);
    } catch (Exception) {
        return null;
    }
}

/** Calendar intervals use the board's timezone, independent of the task visitor. */
function af_activity_statistics_period(array $board, int $now): ?array
{
    $zone = af_activity_statistics_timezone($board);
    if ($zone === null) return null;
    $today = (new DateTimeImmutable('@'.$now))->setTimezone($zone)->setTime(0, 0);
    $period = match ($board['period'] ?? 'all') {
        'today' => [$today, $today->modify('+1 day')],
        'week' => [$today->modify('monday this week'), $today->modify('monday this week')->modify('+1 week')],
        'month' => [$today->modify('first day of this month'), $today->modify('first day of next month')],
        'all', 'custom' => [null, null],
        default => null,
    };
    if ($period === null) return null;
    [$start, $end] = $period;
    foreach (['start', 'end'] as $key) {
        if (isset($board[$key]) && (!is_int($board[$key]) || $board[$key] < 0)) return null;
    }
    $from = max($start?->getTimestamp() ?? 0, $board['start'] ?? 0);
    $until = min($end?->getTimestamp() ?? PHP_INT_MAX, $board['end'] ?? PHP_INT_MAX);
    return $until > $from ? [$from, $until === PHP_INT_MAX ? null : $until] : null;
}

/** Check every ancestor, including category visibility and password gates. */
function af_activity_statistics_forums(array $board, string $scope, bool $viewer = false): array
{
    global $cache, $mybb;
    $forums = $cache->read('forums');
    if (!is_array($forums)) return [];

    $selected = array_fill_keys(af_activity_statistics_ids($board['forums'] ?? []), true);
    if (!$selected && ($scope === 'non_game' || !empty($board['forums']))) return [];
    $game = array_fill_keys(af_activity_statistics_ids((string)($mybb->settings['af_fastnews_activity_game_forums'] ?? '')), true);
    $children = $board['include_children'] ?? true;
    $eligible = [];
    foreach ($forums as $fid => $forum) {
        if (($forum['type'] ?? '') !== 'f' || !empty($forum['linkto'])) continue;
        $chain = [];
        for ($parent = (int)$fid; $parent > 0; $parent = (int)$forums[$parent]['pid']) {
            if (isset($chain[$parent]) || empty($forums[$parent]['active']) || (string)($forums[$parent]['password'] ?? '') !== '') continue 2;
            $guest = forum_permissions($parent, -1, 1);
            $permissions = $viewer ? forum_permissions($parent) : $guest;
            foreach ([$guest, $permissions] as $access) {
                if (empty($access['canview']) || empty($access['canviewthreads']) || !empty($access['canonlyviewownthreads'])) continue 3;
            }
            $chain[$parent] = true;
        }
        if ($selected && !array_intersect_key($selected, $children ? $chain : [$fid=>true])) continue;
        $isGame = (bool)array_intersect_key($game, $chain);
        if (($scope === 'game' && !$isGame) || ($scope === 'non_game' && $isGame)) continue;
        $eligible[] = (int)$fid;
    }
    sort($eligible, SORT_NUMERIC);
    return $eligible;
}

/** Aggregate once per board; match the post's forum to the approved thread's forum. */
function af_activity_statistics_count_posts(array $forums, array $period, ?int $limit): array
{
    global $db;
    if (!$forums) return [];
    [$from, $until] = $period;
    $fids = implode(',', $forums);
    $end = min($until ?? PHP_INT_MAX, TIME_NOW + 1);
    $sql = "SELECT p.uid, COUNT(*) AS total
        FROM ".TABLE_PREFIX."posts p
        INNER JOIN ".TABLE_PREFIX."threads t ON t.tid=p.tid AND t.fid=p.fid
        INNER JOIN ".TABLE_PREFIX."users u ON u.uid=p.uid
        WHERE t.fid IN ($fids) AND p.visible=1 AND t.visible=1 AND p.uid>0
          AND t.closed NOT LIKE 'moved|%' AND p.dateline >= $from AND p.dateline < $end
        GROUP BY p.uid";
    if ($limit !== null) $sql .= " ORDER BY total DESC, p.uid ASC LIMIT $limit";
    $query = $db->query($sql);
    if (!$query) throw new RuntimeException('activity_posts_query');
    $counts = [];
    while ($row = $db->fetch_array($query)) $counts[(int)$row['uid']] = (int)$row['total'];
    return $counts;
}

/** AAS uses a unique pair, not a unique attached UID. Reject ambiguous and private links. */
function af_activity_statistics_account_owners(): array
{
    global $db, $mybb;
    if (empty($mybb->settings['af_advancedaccountswitcher_enabled']) || !$db->table_exists('af_aas_links')) return [];
    $privacy = $db->field_exists('af_aas_hide_in_list', 'users')
        ? 'CASE WHEN u.af_aas_hide_in_list=1 OR a.af_aas_hide_in_list=1 THEN 1 ELSE 0 END' : '0';
    $query = $db->query("SELECT l.attached_uid, l.master_uid, l.is_shared, l.is_hidden, u.uid AS owner_exists, $privacy AS private_link
        FROM ".TABLE_PREFIX."af_aas_links l LEFT JOIN ".TABLE_PREFIX."users u ON u.uid=l.master_uid
        LEFT JOIN ".TABLE_PREFIX."users a ON a.uid=l.attached_uid");
    if (!$query) throw new RuntimeException('activity_owners_query');
    $parents = [];
    while ($row = $db->fetch_array($query)) {
        $uid = (int)$row['attached_uid'];
        $parent = (int)$row['master_uid'];
        $parents[$uid] = array_key_exists($uid, $parents) || !$parent || !$row['owner_exists']
            || $row['is_shared'] || $row['is_hidden'] || $row['private_link'] ? 0 : $parent;
    }
    return array_filter($parents, static fn(int $parent): bool => $parent > 0 && !array_key_exists($parent, $parents));
}

function af_activity_statistics_rows(array $counts, int $limit): array
{
    global $db, $mybb;
    if (!$counts) return [];
    uksort($counts, static fn(int $a, int $b): int => ($counts[$b] <=> $counts[$a]) ?: ($a <=> $b));
    $counts = array_slice($counts, 0, $limit, true);
    $users = [];
    $query = $db->simple_select('users', 'uid,username,avatar', 'uid IN ('.implode(',', array_keys($counts)).')');
    if (!$query) throw new RuntimeException('activity_users_query');
    while ($user = $db->fetch_array($query)) $users[(int)$user['uid']] = $user;

    $profiles = !empty(usergroup_permissions(1)['canviewprofiles']);
    $rows = [];
    foreach ($counts as $uid => $count) {
        if (!isset($users[$uid])) continue;
        $avatar = (string)$users[$uid]['avatar'];
        $avatar = !empty($mybb->settings['allowremoteavatars']) || !str_contains($avatar, '://')
            ? af_forum_header_url($avatar) : null;
        $rows[] = ['id'=>$uid, 'name'=>$users[$uid]['username'], 'avatar'=>$avatar ?: null,
            'url'=>$profiles ? get_profile_link($uid) : null, 'value'=>$count, 'position'=>count($rows) + 1];
    }
    return $rows;
}

/** Run from the task only. Publish the entire refresh in one cache write. */
function af_activity_statistics_refresh(): int
{
    global $cache, $mybb;
    $sources = af_activity_statistics_sources();
    $results = [];
    $owners = null;
    $boards = af_activity_statistics_boards();
    if (function_exists('af_fastnews_activity_headers')) {
        $headers = af_fastnews_activity_headers();
        $boards = af_fastnews_leaderboard_boards($headers) + $boards;
        $results = af_fastnews_featured_refresh($headers);
    }
    foreach ($boards as $id => $board) {
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $id) || !is_array($board)) continue;
        $source = $sources[$board['source'] ?? ''] ?? null;
        $participant = $board['participant'] ?? 'account';
        $period = af_activity_statistics_period($board, TIME_NOW);
        if (!in_array($source['scope'] ?? '', ['game','non_game','public'], true) || !is_callable($source['aggregate'] ?? null)
            || !$period || !in_array($participant, ['account','main_account'], true)) continue;
        $forums = af_activity_statistics_forums($board, $source['scope']);
        $limit = max(1, min(100, (int)($board['limit'] ?? 20)));
        $counts = ($source['aggregate'])($forums, $period, $participant === 'account' ? $limit : null);
        $counts = array_filter($counts, static fn($value, $uid): bool => is_int($uid) && $uid > 0
            && is_int($value) && $value > 0, ARRAY_FILTER_USE_BOTH);
        if ($participant === 'main_account') {
            $owners ??= af_activity_statistics_account_owners();
            $merged = [];
            foreach ($counts as $uid => $count) {
                $owner = $owners[$uid] ?? $uid;
                $merged[$owner] = ($merged[$owner] ?? 0) + $count;
            }
            $counts = $merged;
        }
        $results[$id] = ['config'=>$board, 'forums'=>$forums, 'period'=>$period, 'participant'=>$participant,
            'account_switcher'=>!empty($mybb->settings['af_advancedaccountswitcher_enabled']),
            'updated_at'=>TIME_NOW, 'rows'=>af_activity_statistics_rows($counts, $limit)];
    }
    $cache->update(AF_ACTIVITY_STATISTICS_CACHE, $results);
    return count($results);
}

/** Ready snapshot or null. This path never runs an aggregate query. */
function af_activity_statistics_read(string $id): ?array
{
    $board = af_activity_statistics_boards()[$id] ?? null;
    return $board === null ? null : af_activity_statistics_read_board($id, $board);
}

function af_activity_statistics_read_board(string $id, array $board, bool $guestPreview = false): ?array
{
    global $cache, $mybb;
    if (empty($mybb->settings['af_fastnews_enabled'])) return null;
    $snapshot = ($cache->read(AF_ACTIVITY_STATISTICS_CACHE) ?: [])[$id] ?? null;
    if (!$board || !$snapshot || $snapshot['config'] !== $board
        || $snapshot['period'] !== af_activity_statistics_period($board, TIME_NOW)) return null;
    $source = af_activity_statistics_sources()[$board['source']] ?? null;
    if ($snapshot['participant'] === 'main_account'
        && $snapshot['account_switcher'] !== !empty($mybb->settings['af_advancedaccountswitcher_enabled'])) return null;
    if (!in_array($source['scope'] ?? '', ['game','non_game','public'], true) || $snapshot['forums'] !== af_activity_statistics_forums($board, $source['scope'], !$guestPreview)) return null;

    $rows = $snapshot['rows'];
    $profiles = !empty(usergroup_permissions(1)['canviewprofiles']) && ($guestPreview || !empty($mybb->usergroup['canviewprofiles']));
    foreach ($rows as &$row) {
        if (!$profiles) $row['url'] = null;
        if ($row['avatar'] && empty($mybb->settings['allowremoteavatars']) && str_contains($row['avatar'], '://')) {
            $row['avatar'] = null;
        }
    }
    unset($row);
    return ['participant'=>$snapshot['participant'], 'updated_at'=>$snapshot['updated_at'], 'rows'=>$rows];
}
