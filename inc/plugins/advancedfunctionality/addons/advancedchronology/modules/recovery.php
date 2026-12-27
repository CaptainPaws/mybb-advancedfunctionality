<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_checkpoint_post(int $pid, bool $lock = false): ?array
{
    return AF_AchronStorage::row('SELECT pid,tid,fid,uid,visible,dateline,edittime,edituid,SHA2(message,256) AS body_hash FROM '.
        AF_AchronStorage::native('posts').' WHERE pid=?'.($lock ? ' FOR UPDATE' : ''), [$pid]);
}

function af_achron_checkpoint_basis(array $episode, array $thread, array $roster): array
{
    return [
        'episode' => array_intersect_key($episode, array_flip([
            'id', 'tid', 'revision', 'mode', 'state', 'issue', 'current_id', 'turn_sequence',
            'waiting_since', 'last_pid', 'last_activity',
        ])),
        'thread' => array_intersect_key($thread, array_flip(['tid', 'fid', 'uid', 'visible', 'closed', 'firstpost'])),
        'roster' => array_map(static fn(array $member): array => array_intersect_key($member, array_flip([
            'id', 'application_tid', 'character_id', 'account_uid', 'role', 'position', 'status', 'revision',
        ])), $roster),
    ];
}

function af_achron_stage_post(array $episode, array $thread, array $roster, array $post, int $participant,
    ?int $observedTurn, bool $seen): array
{
    $pid = (int)$post['pid'];
    $native = af_achron_checkpoint_post($pid, true);
    foreach ($post as $key => $value) {
        if (($native[$key] ?? null) !== $value) {
            throw new DomainException('stale');
        }
    }
    $id = (int)$episode['id'];
    $revision = (int)$episode['revision'];
    $now = time();
    $table = AF_AchronStorage::table('post');
    if ($seen) {
        AF_AchronStorage::write("UPDATE $table SET disposition='ready',observed_at=? WHERE pid=? AND disposition='pending'",
            [$now, $pid]);
    } else {
        AF_AchronStorage::write("INSERT INTO $table (pid,episode_id,author_uid,kind,disposition,participant_id,observed_turn,observed_at)
            VALUES (?,?,?,'ic','ready',?,?,?)", [$pid, $id, (int)$post['uid'], $participant, $observedTurn, $now]);
    }
    af_achron_event($id, 'stage-post:'.$id.':'.$revision, 'stage_post', (int)$post['uid'], $revision, $revision, [
        'pid' => $pid, 'kind' => 'ic', 'participant_id' => $participant, 'observed_turn' => $observedTurn,
        'basis' => af_achron_checkpoint_basis($episode, $thread, $roster),
        'native_hash' => hash('sha256', json_encode($native, JSON_THROW_ON_ERROR)),
    ]);
    return ['tid' => (int)$thread['tid']];
}

function af_achron_staged_plan(array $episode, array $thread, int $pid, bool $lock = false): ?array
{
    $id = (int)$episode['id'];
    $revision = (int)$episode['revision'];
    $event = AF_AchronStorage::row('SELECT id,occurred_at,from_revision,to_revision,detail FROM '.AF_AchronStorage::table('event').
        " WHERE episode_id=? AND operation=? AND kind='stage_post'", [$id, 'stage-post:'.$id.':'.$revision]);
    if (!$event || (int)$event['from_revision'] !== $revision || (int)$event['to_revision'] !== $revision
        || $episode['state'] !== 'active' || $episode['issue'] !== '' || (int)$thread['visible'] !== 1
        || (string)$thread['closed'] !== '0' || !af_achron_is_game_forum((int)$thread['fid'])) {
        return null;
    }

    $detail = json_decode($event['detail'], true, 32, JSON_THROW_ON_ERROR);
    $record = AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('post').
        " WHERE episode_id=? AND pid=? AND disposition='ready' AND kind='ic' AND accounted_revision IS NULL", [$id, $pid]);
    $native = af_achron_checkpoint_post($pid, $lock);
    $roster = af_achron_rosters([$id])[$id] ?? [];
    $participant = (int)($record['participant_id'] ?? 0);
    $turn = isset($record['observed_turn']) ? (int)$record['observed_turn'] : null;
    $current = (int)$episode['current_id'];
    if (!$record || !$native || (int)$native['tid'] !== (int)$thread['tid'] || (int)$native['visible'] !== 1
        || (int)$thread['firstpost'] === $pid || (int)$native['fid'] !== (int)$thread['fid'] || (int)$native['uid'] !== (int)$record['author_uid']
        || (int)($roster[$participant]['account_uid'] ?? 0) !== (int)$native['uid']
        || !isset($roster[$participant]) || ($current && !isset($roster[$current]))
        || ($episode['mode'] !== 'free' && ($participant !== $current || $turn !== (int)$episode['turn_sequence']))
        || ($detail['pid'] ?? null) !== $pid || ($detail['kind'] ?? '') !== 'ic'
        || ($detail['participant_id'] ?? null) !== $participant || !array_key_exists('observed_turn', $detail)
        || $detail['observed_turn'] !== $turn
        || ($detail['basis'] ?? null) !== af_achron_checkpoint_basis($episode, $thread, $roster)
        || ($detail['native_hash'] ?? '') !== hash('sha256', json_encode($native, JSON_THROW_ON_ERROR))) {
        return null;
    }

    $changes = ['last_pid' => $pid, 'last_activity' => (int)$native['dateline']];
    if ($episode['mode'] !== 'free') {
        $next = $episode['mode'] === 'fixed' ? af_achron_next($roster, $current) : null;
        $changes += af_achron_transition($episode, $next);
        $changes['waiting_since'] = $next === null ? null : (int)$event['occurred_at'];
    }
    return ['pid' => $pid, 'event' => (int)$event['id'], 'actor' => (int)$native['uid'],
        'participant' => $participant, 'observed_turn' => $turn, 'roster' => $roster, 'changes' => $changes, 'basis' => $detail['basis']];
}

/** Must run inside the transaction that locked the episode and validated the plan. */
function af_achron_apply_staged_post(array $episode, array $plan, bool $recovery, string $reason): int
{
    $pid = $plan['pid'];
    if (AF_AchronStorage::write('UPDATE '.AF_AchronStorage::table('post').
        " SET disposition='accounted',accounted_revision=? WHERE episode_id=? AND pid=? AND disposition='ready' AND accounted_revision IS NULL",
        [(int)$episode['revision'] + 1, (int)$episode['id'], $pid]) !== 1) {
        throw new DomainException('stale');
    }
    return af_achron_update($episode, $plan['changes'], 'post:'.$pid, $recovery ? 'replay_post' : 'observe_post',
        $recovery ? af_achron_uid() : $plan['actor'], [
            'pid' => $pid, 'kind' => 'ic', 'disposition' => 'accounted', 'participant_id' => $plan['participant'],
            'checkpoint_event' => $plan['event'], 'reason' => $reason,
        ]);
}
