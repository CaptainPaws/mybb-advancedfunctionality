<?php

if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}

const AF_ACHRON_DIAGNOSTIC_BATCH = 10;
const AF_ACHRON_DIAGNOSTIC_MANUAL = 1;
const AF_ACHRON_DIAGNOSTIC_IDENTITY = 2;
const AF_ACHRON_DIAGNOSTIC_SAFE = 4;
const AF_ACHRON_DIAGNOSTIC_SOURCE = 8;
const AF_ACHRON_DIAGNOSTIC_ERROR = 16;

function af_achron_diagnostic_identity(int $episodeId): array
{
    $rows = AF_AchronStorage::rows('SELECT p.application_tid,p.character_id,p.account_uid,u.uid FROM '.
        AF_AchronStorage::table('participant').' p LEFT JOIN '.AF_AchronStorage::native('users').
        " u ON u.uid=p.account_uid WHERE p.episode_id=? AND p.status IN ('active','invited')", [$episodeId]);
    $issues = [];
    $characters = af_achron_characters(array_column($rows, 'application_tid'), af_achron_uid(), $issues);
    $reasons = [];
    foreach ($rows as $row) {
        $application = (int)$row['application_tid'];
        $character = $characters[$application] ?? null;
        $reason = match (true) {
            !$row['uid'] => 'identity_missing_account',
            !$character => $issues[$application] ?? 'identity_missing_link',
            $character['account_uid'] !== (int)$row['account_uid'] => 'identity_owner_mismatch',
            $character['character_id'] !== (int)$row['character_id'] => 'identity_revoked',
            default => '',
        };
        if ($reason === '' && af_is_addon_enabled('charactersheets') && function_exists('af_charactersheets_get_accept_row')) {
            $accepted = af_charactersheets_get_accept_row($application);
            if (!empty($accepted['kb_entry_id']) && (int)$accepted['kb_entry_id'] !== $character['character_id']) {
                $reason = 'identity_sheet_conflict';
            }
        }
        if ($reason !== '') {
            // An application link is actionable only when independently visible.
            $thread = af_achron_native_thread($application);
            $reasons[] = [$reason, $thread && af_achron_can_read_thread($thread, af_achron_uid()) ? $application : null];
        }
    }
    return $reasons;
}

function af_achron_diagnose(array $episode, array $thread, bool $lock = false): array
{
    if (!af_achron_can_read_thread($thread, af_achron_uid())) {
        throw new DomainException('forbidden');
    }
    $result = ['flags' => 0, 'missing' => [], 'identity' => [], 'issues' => [], 'ready' => [], 'plan' => null, 'evidence' => []];
    if (!af_achron_is_game_forum((int)$thread['fid'])) {
        $result['flags'] = AF_ACHRON_DIAGNOSTIC_SOURCE;
        $result['issues'][] = 'thread_unavailable';
        return $result;
    }

    $id = (int)$episode['id'];
    $tid = (int)$thread['tid'];
    $posts = AF_AchronStorage::native('posts');
    $records = AF_AchronStorage::table('post');
    $events = AF_AchronStorage::table('event');
    $repair = AF_AchronStorage::row("SELECT to_revision FROM $events WHERE episode_id=? AND kind='repair' ORDER BY id DESC LIMIT 1", [$id]);
    $changed = AF_AchronStorage::row("SELECT p.pid,n.tid,n.fid,n.visible,n.uid,n.edittime FROM $records p LEFT JOIN $posts n ON n.pid=p.pid
        WHERE p.episode_id=? AND p.accounted_revision>? AND
        (n.pid IS NULL OR n.tid<>? OR n.fid<>? OR n.visible<>1 OR n.uid<>p.author_uid OR n.edittime>p.observed_at) ORDER BY p.pid LIMIT 1",
        [$id, (int)($repair['to_revision'] ?? 0), $tid, (int)$thread['fid']]);
    $wrongEpisode = AF_AchronStorage::row("SELECT p.pid,p.episode_id FROM $posts n JOIN $records p ON p.pid=n.pid
        WHERE n.tid=? AND n.visible=1 AND n.pid<>? AND p.episode_id<>? ORDER BY n.pid LIMIT 1", [$tid, (int)$thread['firstpost'], $id]);
    $unresolved = AF_AchronStorage::row("SELECT p.pid,p.kind,p.disposition,n.edittime FROM $records p JOIN $posts n ON n.pid=p.pid
        WHERE p.episode_id=? AND n.tid=? AND n.visible=1 AND p.disposition NOT IN ('ready','reviewed')
        AND (p.kind='unconfirmed' OR p.disposition IN ('pending','recovered')) ORDER BY p.pid LIMIT 1", [$id, $tid]);
    $ready = AF_AchronStorage::rows("SELECT p.pid,(n.tid=? AND n.visible=1) AS accessible FROM $records p
        LEFT JOIN $posts n ON n.pid=p.pid WHERE p.episode_id=? AND p.disposition='ready' ORDER BY p.pid LIMIT 2", [$tid, $id]);

    $result['missing'] = af_achron_recovery_preview($episode, $thread, true);
    $result['identity'] = af_achron_diagnostic_identity($id);
    $result['ready'] = array_map('intval', array_column(array_filter($ready, static fn(array $row): bool =>
        (bool)$row['accessible']), 'pid'));
    $roster = af_achron_rosters([$id])[$id] ?? [];
    $current = (int)$episode['current_id'];
    $queue = ($current && !isset($roster[$current]))
        || ($episode['mode'] === 'free' && $current)
        || ($episode['state'] === 'active' && $episode['mode'] === 'fixed' && !$current && $roster);
    foreach ([
        'diagnostic_history' => $changed, 'diagnostic_wrong_episode' => $wrongEpisode, 'diagnostic_unresolved' => $unresolved,
        'diagnostic_queue' => $queue, 'diagnostic_interrupted' => $ready,
    ] as $key => $present) {
        if ($present) {
            $result['issues'][] = $key;
        }
    }
    if ($unresolved && $roster) {
        $shared = array_filter(array_count_values(array_column($roster, 'account_uid')), static fn(int $count): bool => $count > 1);
        if ($shared && AF_AchronStorage::row("SELECT 1 FROM $records p JOIN $posts n ON n.pid=p.pid
            WHERE p.episode_id=? AND n.tid=? AND n.visible=1 AND p.kind='unconfirmed' AND p.disposition='ignored'
            AND p.author_uid IN (".implode(',', array_map('intval', array_keys($shared))).') LIMIT 1', [$id, $tid])) {
            $result['identity'][] = ['identity_ambiguous_choice', null];
        }
    }
    $source = json_decode($episode['source_json'], true);
    try {
        if ((int)$episode['source_fid'] !== (int)$thread['fid']
            || (!empty($source['fields']) && !af_is_addon_enabled('advancedthreadfields'))
            || af_achron_saved_metadata($thread, (int)$episode['calendar_id'], !empty($episode['legacy']))['source_json']
                !== $episode['source_json']) {
            $result['issues'][] = 'diagnostic_source';
            $result['flags'] |= AF_ACHRON_DIAGNOSTIC_SOURCE;
        }
    } catch (DomainException $error) {
        $result['issues'][] = $error->getMessage();
        $result['flags'] |= AF_ACHRON_DIAGNOSTIC_SOURCE;
    }
    if ($episode['issue'] !== '') {
        $result['issues'][] = $episode['issue'];
        if ($episode['issue'] !== 'reconcile') {
            $result['flags'] |= AF_ACHRON_DIAGNOSTIC_SOURCE;
        }
    }
    if ($result['identity']) {
        $result['flags'] |= AF_ACHRON_DIAGNOSTIC_IDENTITY;
        $result['issues'][] = 'identity_unconfirmed';
    }
    if ($result['missing']) {
        $result['issues'][] = 'preview_recovery';
    }

    $latest = AF_AchronStorage::row("SELECT MAX(pid) AS pid FROM $posts WHERE tid=? AND visible=1", [$tid]);
    // The journal proves an interrupted individual decision. Any competing or unknown work requires review.
    if (count($ready) === 1 && count($result['ready']) === 1
        && $result['issues'] === ['diagnostic_interrupted'] && af_achron_can_manage($thread)) {
        $visibleRoster = af_achron_rosters([$id], af_achron_uid())[$id] ?? [];
        $pid = $result['ready'][0];
        if (array_keys($roster) === array_keys($visibleRoster) && (int)$latest['pid'] === $pid) {
            $plan = af_achron_staged_plan($episode, $thread, $pid, $lock);
            if ($plan && $plan['observed_turn'] !== null) {
                $result['plan'] = $plan;
                $result['flags'] |= AF_ACHRON_DIAGNOSTIC_SAFE;
            }
        }
    }
    if ($result['issues'] && !$result['plan']) {
        $result['flags'] |= AF_ACHRON_DIAGNOSTIC_MANUAL;
    }
    $result['evidence'] = [$changed, $wrongEpisode, $unresolved, $latest];
    return $result;
}

/** The preview binds the current evidence as well as the revision. Never accept a displayed scan snapshot as a plan. */
function af_achron_diagnostic_token(array $episode, array $thread, array $diagnosis, string $purpose): string
{
    return af_achron_recovery_token($episode, [
        $thread, $diagnosis['missing'], $diagnosis['issues'], $diagnosis['identity'], $diagnosis['ready'], $diagnosis['evidence'],
        $diagnosis['plan'] === null ? null : array_diff_key($diagnosis['plan'], ['roster' => true]),
    ], $purpose);
}

function af_achron_commit_diagnostic(int $tid, int $id, int $revision, string $action, string $token, array $input): int
{
    $validate = static function (array $episode, array $thread) use ($id, $revision, $action, $token): array {
        if ((int)$episode['id'] !== $id || !af_achron_can_manage($thread) || !af_achron_is_game_forum((int)$thread['fid'])) {
            throw new DomainException('forbidden');
        }
        if ((int)$episode['revision'] !== $revision) {
            throw new DomainException('stale');
        }
        $diagnosis = af_achron_diagnose($episode, $thread, true);
        if (!af_achron_can_manage($thread)
            || !hash_equals(af_achron_diagnostic_token($episode, $thread, $diagnosis, $action), $token)) {
            throw new DomainException('stale');
        }
        return $diagnosis;
    };
    if ($action === 'repair') {
        return af_achron_command($tid, $revision, 'repair', $input, static function (array $episode, array $thread) use ($validate): void {
            $diagnosis = $validate($episode, $thread);
            if (!($diagnosis['flags'] & AF_ACHRON_DIAGNOSTIC_MANUAL)
                || ($diagnosis['flags'] & AF_ACHRON_DIAGNOSTIC_SOURCE) || $diagnosis['missing']) {
                throw new DomainException('stale');
            }
        });
    }
    $reason = trim($input['reason']);
    if ($reason === '' || my_strlen($reason) > 400) {
        throw new DomainException('invalid_metadata');
    }
    return AF_AchronStorage::transaction(static function () use ($tid, $validate, $reason): int {
        $episode = af_achron_episode_for_thread($tid, true);
        $thread = af_achron_native_thread($tid, true);
        if (!$episode || !$thread) {
            throw new DomainException('forbidden');
        }
        $diagnosis = $validate($episode, $thread);
        if (!$diagnosis['plan']) {
            throw new DomainException('stale');
        }
        return af_achron_apply_staged_post($episode, $diagnosis['plan'], true, $reason);
    });
}

function af_achron_diagnostic_scope(): string
{
    global $cache;
    // A visible thread may have moved out of a configured game forum.
    return af_achron_thread_filter(array_map('intval', array_keys((array)$cache->read('forums'))), af_achron_uid());
}

function af_achron_scan_cursor(int $after, int $upper): string
{
    $range = $after.':'.$upper;
    return $range.':'.hash_hmac('sha256', 'achron:scan:'.af_achron_uid().':'.af_achron_config()['revision'].':'.$range, (string)$GLOBALS['mybb']->post_code);
}

function af_achron_scan_range(string $cursor): array
{
    $parts = explode(':', $cursor);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])
        || (int)$parts[0] > (int)$parts[1] || !hash_equals(af_achron_scan_cursor((int)$parts[0], (int)$parts[1]), $cursor)) {
        throw new DomainException('stale');
    }
    return [(int)$parts[0], (int)$parts[1]];
}

function af_achron_scan_batch(string $cursor, int $configRevision): array
{
    $from = af_achron_from();
    $scope = af_achron_diagnostic_scope();
    if ($cursor === '') {
        $after = 0;
        $upper = (int)AF_AchronStorage::row('SELECT COALESCE(MAX(e.id),0) AS id'.$from.' WHERE '.$scope)['id'];
    } else {
        [$after, $upper] = af_achron_scan_range($cursor);
    }
    $report = ['diagnostic_checked' => 0, 'diagnostic_found' => 0, 'diagnostic_restored' => 0,
        'diagnostic_manual' => 0, 'diagnostic_unavailable' => 0, 'diagnostic_error' => 0, 'diagnostic_remaining' => 0];
    $rows = AF_AchronStorage::rows('SELECT e.tid,e.id'.$from.' WHERE '.$scope.
        ' AND e.id>? AND e.id<=? ORDER BY e.id LIMIT '.AF_ACHRON_DIAGNOSTIC_BATCH, [$after, $upper]);
    $table = AF_AchronStorage::table('diagnostic');
    foreach ($rows as $row) {
        $after = (int)$row['id'];
        $episode = af_achron_episode_for_thread((int)$row['tid']);
        $thread = af_achron_native_thread((int)$row['tid']);
        if (!$episode || !$thread || !af_achron_can_read_thread($thread, af_achron_uid())) {
            continue;
        }
        try {
            $diagnosis = af_achron_diagnose($episode, $thread);
            $flags = $diagnosis['flags'];
            $problem = $diagnosis['issues'][0] ?? '';
            if ($problem === '') {
                $events = AF_AchronStorage::table('event');
                $last = AF_AchronStorage::row("SELECT kind,to_revision FROM $events WHERE episode_id=? ORDER BY id DESC LIMIT 1", [$after]);
                if ((int)($last['to_revision'] ?? 0) === (int)$episode['revision']
                    && in_array($last['kind'], ['repair', 'replay_post'], true)) {
                    $problem = 'diagnostic_restored';
                }
            }
            $missing = $flags & AF_ACHRON_DIAGNOSTIC_SOURCE && !af_achron_is_game_forum((int)$thread['fid'])
                ? null : count($diagnosis['missing']);
        } catch (Throwable $error) {
            $flags = AF_ACHRON_DIAGNOSTIC_ERROR;
            $problem = 'diagnostic_error';
            $missing = null;
        }
        AF_AchronStorage::write("INSERT INTO $table (viewer_uid,episode_id,revision,config_revision,replies,lastpost,checked_at,flags,problem,missing_count)
            VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision),config_revision=VALUES(config_revision),
            replies=VALUES(replies),lastpost=VALUES(lastpost),checked_at=VALUES(checked_at),flags=VALUES(flags),
            problem=VALUES(problem),missing_count=VALUES(missing_count)",
            [af_achron_uid(), $after, (int)$episode['revision'], $configRevision, (int)$thread['replies'],
                (int)$thread['lastpost'], time(), $flags, $problem, $missing]);
        $report['diagnostic_checked']++;
        $report['diagnostic_found'] += (int)($flags !== 0 && !($flags & AF_ACHRON_DIAGNOSTIC_ERROR));
        $report['diagnostic_restored'] += (int)($problem === 'diagnostic_restored');
        $report['diagnostic_manual'] += (int)(bool)($flags & AF_ACHRON_DIAGNOSTIC_MANUAL);
        $report['diagnostic_unavailable'] += (int)(bool)($flags & AF_ACHRON_DIAGNOSTIC_SOURCE);
        $report['diagnostic_error'] += (int)(bool)($flags & AF_ACHRON_DIAGNOSTIC_ERROR);
    }
    $report['diagnostic_remaining'] = (int)AF_AchronStorage::row('SELECT COUNT(*) AS total'.$from.' WHERE '.$scope.
        ' AND e.id>? AND e.id<=?', [$after, $upper])['total'];
    return ['report' => $report, 'cursor' => $report['diagnostic_remaining'] ? af_achron_scan_cursor($after, $upper) : ''];
}
