<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

/** Side effects run after native writes; an AF failure must never interrupt the MyBB action. */
function af_achron_observe(callable $work): void
{
    try {
        if (AF_AchronStorage::ready()) {
            $work();
        }
    } catch (Throwable $error) {
        if (function_exists('error_log')) {
            error_log('AdvancedChronology observer: '.get_class($error));
        }
    }
}

function af_achron_new_topic(&$handler): void
{
    $tid = (int)($handler->return_values['tid'] ?? 0);
    $fid = (int)($handler->data['fid'] ?? 0);
    $visible = (int)($handler->return_values['visible'] ?? -2);
    if ($tid <= 0 || !in_array($visible, [0, 1], true)) {
        return;
    }
    af_achron_observe(static function () use ($tid, $fid, $visible): void {
        if (!af_achron_is_game_forum($fid)) {
            return;
        }
        AF_AchronStorage::write('INSERT INTO '.AF_AchronStorage::table('candidate').
            ' (tid,actor_uid,observed_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE tid=tid',
            [$tid, af_achron_uid(), time()]);
        if ($visible === 1) {
            af_achron_register_candidate($tid);
        }
    });
}

function af_achron_register_candidate(int $tid): void
{
    $candidate = AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
    if (!$candidate) {
        return;
    }
    $id = af_achron_register($tid, (int)$candidate['actor_uid'], false);
    if ($id !== null || af_achron_episode_for_thread($tid)) {
        AF_AchronStorage::write('DELETE FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
    }
}

function af_achron_capture_reply(&$handler): void
{
    $tid = (int)($handler->data['tid'] ?? 0);
    if ($tid <= 0) {
        return;
    }
    af_achron_observe(static function () use ($handler, $tid): void {
        $thread = af_achron_native_thread($tid);
        if (!$thread || !af_achron_is_game_forum((int)$thread['fid'])) {
            return;
        }
        $episode = af_achron_episode_for_thread($tid);
        if ($episode) {
            $handler->data['af_achron_turn'] = (int)$episode['turn_sequence'];
        }
    });
}

function af_achron_reply_saved(&$handler): void
{
    global $mybb;
    $pid = (int)($handler->return_values['pid'] ?? 0);
    if ($pid <= 0 || !isset($handler->data['af_achron_turn'])) {
        return;
    }
    $kind = 'ic';
    $character = 0;
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'newreply.php' && $mybb->request_method === 'post'
        && af_achron_uid() === (int)($handler->data['uid'] ?? 0)) {
        $mode = $mybb->get_input('af_achron_post_kind');
        $kind = in_array($mode, ['ooc', 'gm'], true) ? $mode : 'ic';
        $character = $mybb->get_input('af_achron_character', MyBB::INPUT_INT);
    }
    af_achron_observe(static function () use ($pid, $kind, $character, $handler): void {
        $event = af_achron_observe_post($pid, $kind, $character, (int)$handler->data['af_achron_turn'], false);
        if ($event !== null) {
            af_achron_dispatch_events([$event]);
        }
    });
}

function af_achron_observe_post(int $pid, string $requested, int $character, ?int $observedTurn, bool $moderation): ?int
{
    $result = AF_AchronStorage::transaction(static function () use ($pid, $requested, $character, $observedTurn, $moderation): int|array|null {
        $post = AF_AchronStorage::row('SELECT tid,uid,pid,visible,dateline FROM '.AF_AchronStorage::native('posts').' WHERE pid=?', [$pid]);
        if (!$post || (int)$post['visible'] < 0) {
            return null;
        }
        $tid = (int)$post['tid'];
        $episode = af_achron_episode_for_thread($tid, true);
        $thread = af_achron_native_thread($tid);
        if (!$episode || !$thread || (int)$thread['firstpost'] === $pid || !af_achron_is_game_forum((int)$thread['fid'])) {
            return null;
        }
        $episodeId = (int)$episode['id'];
        $table = AF_AchronStorage::table('post');
        $seen = AF_AchronStorage::row("SELECT * FROM $table WHERE pid=?", [$pid]);
        if ($seen && ((int)$seen['episode_id'] !== $episodeId || $seen['disposition'] !== 'pending')) {
            return null;
        }
        // Moderation only promotes a recorded, native post from the monitored period.
        if ($moderation && !$seen) {
            return null;
        }

        $author = (int)$post['uid'];
        $roster = af_achron_rosters([$episodeId])[$episodeId] ?? [];
        $matching = array_filter($roster, static fn(array $member): bool =>
            (int)$member['account_uid'] === $author && ($character === 0 || (int)$member['character_id'] === $character));
        $matched = count($matching) === 1 ? (int)array_key_first($matching) : 0;
        if ($seen) {
            $requested = $seen['kind'];
            $matched = (int)$seen['participant_id'];
            $observedTurn = $seen['observed_turn'] === null ? null : (int)$seen['observed_turn'];
            if ((int)$seen['author_uid'] !== $author) {
                $matched = 0;
            }
        }
        $kind = $requested;
        if ($requested === 'gm' && ($matched === 0 || ($roster[$matched]['role'] ?? '') !== 'gm')
            && $author !== (int)$thread['uid']) {
            $kind = 'ooc';
        }
        if ($kind === 'ic' && ($matched === 0 || !isset($roster[$matched]))) {
            $kind = 'unconfirmed';
        }

        $changes = [];
        $disposition = 'ignored';
        $active = $episode['state'] === 'active' && $episode['issue'] === '' && (int)$thread['visible'] === 1
            && (string)$thread['closed'] === '0';
        if ((int)$post['visible'] !== 1 || (int)$thread['visible'] !== 1) {
            $disposition = 'pending';
        } elseif ($active && ((int)$episode['current_id'] > 0 && !isset($roster[(int)$episode['current_id']])
            || ($kind === 'unconfirmed' && count($matching) > 1))) {
            $changes['issue'] = 'reconcile';
        } elseif ($active && $kind === 'ic') {
            $current = (int)($episode['current_id'] ?? 0);
            $disposition = 'outside_turn';
            if ($episode['mode'] === 'free' || ($matched === $current && $observedTurn === (int)$episode['turn_sequence'])) {
                $inFlight = AF_AchronStorage::row('SELECT id FROM '.AF_AchronStorage::table('event').' WHERE operation=?',
                    ['stage-post:'.$episodeId.':'.$episode['revision']]);
                if (!$inFlight) {
                    // A failed or interrupted apply leaves verifiable evidence.
                    return af_achron_stage_post($episode, $thread, $roster, $post, $matched, $observedTurn, $seen !== null);
                }
                $changes['issue'] = 'reconcile';
            }
        }

        if ($seen) {
            AF_AchronStorage::write("UPDATE $table SET disposition=?,kind=?,accounted_revision=? WHERE pid=?",
                [$disposition, $kind, null, $pid]);
        } else {
            AF_AchronStorage::write("INSERT INTO $table (pid,episode_id,author_uid,kind,disposition,participant_id,accounted_revision,observed_turn,observed_at)
                VALUES (?,?,?,?,?,?,?,?,?)", [$pid, $episodeId, $author, $kind, $disposition, $matched ?: null, null, $observedTurn, time()]);
        }
        if ($disposition === 'pending') {
            return null;
        }
        return af_achron_update($episode, $changes, 'post:'.$pid, 'observe_post', $author,
            ['pid' => $pid, 'kind' => $kind, 'disposition' => $disposition, 'participant_id' => $matched ?: null]);
    });
    if (!is_array($result)) {
        return $result;
    }
    return AF_AchronStorage::transaction(static function () use ($result, $pid): ?int {
        $episode = af_achron_episode_for_thread($result['tid'], true);
        $thread = af_achron_native_thread($result['tid']);
        $plan = $episode && $thread ? af_achron_staged_plan($episode, $thread, $pid, true) : null;
        if (!$plan) {
            return null;
        }
        $event = af_achron_apply_staged_post($episode, $plan, false, '');
        af_achron_turn_outbox($event, $episode, $plan['changes'], $plan['roster'], $thread);
        return $event;
    });
}

function af_achron_post_history(int $pid, string $reason): void
{
    $row = AF_AchronStorage::row('SELECT e.tid,p.accounted_revision,p.disposition FROM '.AF_AchronStorage::table('post').' p JOIN '.
        AF_AchronStorage::table('episode').' e ON e.id=p.episode_id WHERE p.pid=?', [$pid]);
    if (!$row || ($row['accounted_revision'] === null && $row['disposition'] !== 'ready')) {
        return;
    }
    af_achron_sync_episode((int)$row['tid'], 'history_changed', null, ['pid' => $pid, 'cause' => $reason]);
}

function af_achron_moderated_posts($pids): void
{
    global $plugins;
    $hook = $plugins->current_hook;
    $ids = array_filter(array_map('intval', (array)$pids));
    af_achron_observe(static function () use ($ids, $hook): void {
        foreach ($ids as $pid) {
            if ($hook === 'class_moderation_approve_posts') {
                $event = af_achron_observe_post($pid, 'ic', 0, null, true);
                if ($event !== null) {
                    af_achron_dispatch_events([$event]);
                }
            } else {
                af_achron_post_history($pid, $hook);
            }
        }
    });
}

function af_achron_post_edited(&$handler): void
{
    $pid = (int)($handler->return_values['pid'] ?? $handler->data['pid'] ?? $GLOBALS['pid'] ?? 0);
    if ($pid <= 0) {
        return;
    }
    af_achron_observe(static function () use ($pid): void {
        $post = AF_AchronStorage::row('SELECT p.tid,t.firstpost FROM '.AF_AchronStorage::native('posts').' p JOIN '.
            AF_AchronStorage::native('threads').' t ON t.tid=p.tid WHERE p.pid=?', [$pid]);
        if ($post && (int)$post['firstpost'] === $pid) {
            $tid = (int)$post['tid'];
            af_achron_sync_episode($tid);
            af_achron_register_candidate($tid);
        }
        af_achron_post_history($pid, 'edited');
    });
}

function af_achron_moderated_threads($tids): void
{
    global $plugins;
    $hook = $plugins->current_hook;
    $ids = array_filter(array_map('intval', (array)$tids));
    af_achron_observe(static function () use ($ids, $hook): void {
        foreach ($ids as $tid) {
            af_achron_sync_episode($tid);
            if ($hook === 'class_moderation_approve_threads') {
                af_achron_register_candidate($tid);
            }
        }
    });
}

function af_achron_relocated(array $arguments): void
{
    global $plugins;
    $hook = $plugins->current_hook;
    $tids = array_filter(array_map('intval', [
        ...($arguments['tids'] ?? []), $arguments['tid'] ?? 0, $arguments['mergetid'] ?? 0, $arguments['destination_tid'] ?? 0,
    ]));
    $pids = array_filter(array_map('intval', $arguments['pids'] ?? []));
    // The single-thread move hook precedes the native update.
    register_shutdown_function(static function () use ($tids, $pids, $hook): void {
        af_achron_observe(static function () use ($tids, $pids, $hook): void {
            foreach ($tids as $tid) {
                $history = in_array($hook, ['class_moderation_split_posts', 'class_moderation_merge_threads', 'class_moderation_merge_posts'], true);
                af_achron_sync_episode($tid, $history ? 'history_changed' : 'source_changed');
            }
            foreach ($pids as $pid) {
                af_achron_post_history($pid, $hook);
            }
        });
    });
}

function af_achron_reclassify(int $tid, int $expected, int $pid, string $kind, string $reason): int
{
    return AF_AchronStorage::transaction(static function () use ($tid, $expected, $pid, $kind, $reason): int {
        $episode = af_achron_episode_for_thread($tid, true);
        $thread = af_achron_native_thread($tid);
        $post = AF_AchronStorage::row('SELECT pid,uid,visible,dateline FROM '.AF_AchronStorage::native('posts').' WHERE pid=? AND tid=?', [$pid, $tid]);
        $uid = af_achron_uid();
        if (!$episode || !$thread || !$post || !$uid || (int)$post['visible'] !== 1 || !af_achron_can_read_thread($thread, $uid)) {
            throw new DomainException('forbidden');
        }
        $fid = (int)$thread['fid'];
        $perms = af_achron_forum_permissions($fid, $uid);
        $moderator = is_moderator($fid, 'caneditposts');
        $mybb = $GLOBALS['mybb'];
        $forum = get_forum($fid);
        $minutes = (int)($mybb->usergroup['edittimelimit'] ?? 0);
        $own = (int)$post['uid'] === $uid && !empty($perms['caneditposts']) && !empty($forum['open'])
            && (string)$thread['closed'] === '0' && ($minutes <= 0 || (int)$post['dateline'] >= time() - $minutes * 60);
        if (!empty($mybb->user['suspendposting']) || (!$moderator && !$own) || ($kind === 'gm' && !$moderator && !af_achron_can_manage($thread))
            || !in_array($kind, ['ic', 'ooc', 'gm'], true) || trim($reason) === '' || my_strlen($reason) > 400) {
            throw new DomainException('forbidden');
        }
        if ((int)$episode['revision'] !== $expected) {
            throw new DomainException('stale');
        }
        $table = AF_AchronStorage::table('post');
        $episodeId = (int)$episode['id'];
        $record = AF_AchronStorage::row("SELECT * FROM $table WHERE pid=?", [$pid]);
        if ($record && (int)$record['episode_id'] !== $episodeId) {
            throw new DomainException('forbidden');
        }
        if ($record) {
            AF_AchronStorage::write("UPDATE $table SET kind=? WHERE pid=?", [$kind, $pid]);
        } else {
            AF_AchronStorage::write("INSERT INTO $table (pid,episode_id,author_uid,kind,disposition,observed_at)
                VALUES (?,?,?,?,'manual',?)", [$pid, $episodeId, (int)$post['uid'], $kind, time()]);
        }
        $changes = $kind === 'ic' || ($record && $record['accounted_revision'] !== null) ? ['issue' => 'reconcile'] : [];
        return af_achron_update($episode, $changes, 'classify:'.$pid.':'.$expected, 'classify', $uid,
            ['pid' => $pid, 'previous' => $record['kind'] ?? null, 'kind' => $kind, 'reason' => $reason]);
    });
}

/** A bounded preview of native posts whose classification was not observed. */
function af_achron_recovery_preview(array $episode, array $thread, bool $diagnostics = false): array
{
    if ($diagnostics ? !af_achron_can_read_thread($thread, af_achron_uid()) : !af_achron_can_manage($thread)) {
        throw new DomainException('forbidden');
    }
    $posts = AF_AchronStorage::native('posts');
    $observed = AF_AchronStorage::table('post');
    return AF_AchronStorage::rows("SELECT n.pid,n.uid,n.dateline,n.edittime FROM $posts n
        LEFT JOIN $observed p ON p.pid=n.pid
        WHERE n.tid=? AND n.visible=1 AND n.pid<>? AND n.dateline>=? AND p.pid IS NULL
        ORDER BY n.pid LIMIT 25", [(int)$thread['tid'], (int)$thread['firstpost'], (int)$episode['registered_at']]);
}

function af_achron_recovery_token(array $episode, array $rows, string $purpose = 'missing'): string
{
    return hash_hmac('sha256', json_encode([$purpose, (int)$episode['id'], (int)$episode['revision'], $rows], JSON_THROW_ON_ERROR),
        (string)$GLOBALS['mybb']->post_code);
}

function af_achron_missing_token(array $episode, array $thread, array $posts): string
{
    return af_achron_recovery_token($episode, [$posts, $thread['fid'], $thread['firstpost'], $thread['replies'], $thread['lastpost']]);
}

function af_achron_recover_posts(int $tid, int $revision, string $token, string $reason, ?int $episodeId = null): int
{
    return AF_AchronStorage::transaction(static function () use ($tid, $revision, $token, $reason, $episodeId): int {
        $episode = af_achron_episode_for_thread($tid, true);
        $thread = af_achron_native_thread($tid, true);
        if (!$episode || ($episodeId !== null && (int)$episode['id'] !== $episodeId) || !$thread
            || !af_achron_can_manage($thread) || !af_achron_is_game_forum((int)$thread['fid'])
            || trim($reason) === '' || my_strlen($reason) > 400) {
            throw new DomainException('forbidden');
        }
        $posts = af_achron_recovery_preview($episode, $thread);
        if (!$posts || (int)$episode['revision'] !== $revision || !hash_equals(af_achron_missing_token($episode, $thread, $posts), $token)) {
            throw new DomainException('stale');
        }
        $native = AF_AchronStorage::native('posts');
        $pids = implode(',', array_map('intval', array_column($posts, 'pid')));
        AF_AchronStorage::rows("SELECT pid FROM $native WHERE pid IN ($pids) ORDER BY pid FOR UPDATE");
        if (af_achron_recovery_preview($episode, $thread) !== $posts) {
            throw new DomainException('stale');
        }
        $table = AF_AchronStorage::table('post');
        $id = (int)$episode['id'];
        foreach ($posts as $post) {
            AF_AchronStorage::write("INSERT INTO $table (pid,episode_id,author_uid,kind,disposition,observed_at)
                VALUES (?,?,?,'unconfirmed','recovered',?)", [(int)$post['pid'], $id, (int)$post['uid'], time()]);
        }
        return af_achron_update($episode, ['issue' => 'reconcile'], 'recover:'.$id.':'.$revision,
            'recovery', af_achron_uid(), ['reason' => $reason, 'pids' => array_map('intval', array_column($posts, 'pid'))]);
    });
}
