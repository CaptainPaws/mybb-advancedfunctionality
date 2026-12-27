<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_next(array $roster, ?int $current): ?int
{
    $ids = array_keys($roster);
    if (!$ids) {
        return null;
    }
    $index = $current === null ? false : array_search($current, $ids, true);
    return $ids[$index === false ? 0 : ($index + 1) % count($ids)];
}

function af_achron_transition(array $episode, ?int $current): array
{
    return [
        'current_id' => $current,
        'turn_sequence' => (int)$episode['turn_sequence'] + 1,
        'waiting_since' => $current === null ? null : time(),
    ];
}

function af_achron_outbox(int $event, int $episode, int $recipient, string $kind, int $turn = 0): void
{
    if ($recipient <= 0 || !af_achron_config()['alerts']) {
        return;
    }
    AF_AchronStorage::write('INSERT INTO '.AF_AchronStorage::table('outbox').
        ' (event_id,recipient_uid,kind,episode_id,turn_sequence,updated_at) VALUES (?,?,?,?,?,?)',
        [$event, $recipient, $kind, $episode, $turn, time()]);
}

function af_achron_turn_outbox(int $event, array $episode, array $changes, array $roster, array $thread): void
{
    if (!array_key_exists('turn_sequence', $changes) || ($changes['state'] ?? $episode['state']) !== 'active'
        || ($changes['issue'] ?? $episode['issue']) !== '' || (string)$thread['closed'] !== '0') {
        return;
    }
    $current = $roster[$changes['current_id'] ?? 0] ?? null;
    if ($current) {
        af_achron_outbox($event, (int)$episode['id'], (int)$current['account_uid'], 'turn', (int)$changes['turn_sequence']);
    }
}

function af_achron_command(int $tid, int $expected, string $action, array $input, ?callable $guard = null): int
{
    return AF_AchronStorage::transaction(static function () use ($tid, $expected, $action, $input, $guard): int {
        $episode = af_achron_episode_for_thread($tid, true);
        $thread = af_achron_native_thread($tid, $guard !== null);
        $uid = af_achron_uid();
        if (!$episode || !$thread || $uid === 0 || !af_achron_is_game_forum((int)$thread['fid'])
            || !af_achron_can_read_thread($thread, $uid)) {
            throw new DomainException('forbidden');
        }
        if ((int)$episode['revision'] !== $expected) {
            throw new DomainException('stale');
        }
        if ($guard !== null) {
            $guard($episode, $thread);
        }

        $id = (int)$episode['id'];
        $participant = (int)($input['participant'] ?? 0);
        $reason = trim((string)($input['reason'] ?? ''));
        if (my_strlen($reason) > 400) {
            throw new DomainException('invalid_metadata');
        }
        $manager = af_achron_can_manage($thread);
        $roster = af_achron_rosters([$id])[$id] ?? [];
        $current = (int)($episode['current_id'] ?? 0) ?: null;
        $ownTurn = $current !== null && (int)($roster[$current]['account_uid'] ?? 0) === $uid;
        $gm = false;
        foreach ($roster as $member) {
            if ($member['role'] === 'gm' && (int)$member['account_uid'] === $uid) {
                $gm = true;
                break;
            }
        }
        if (!$manager && !$gm && !in_array($action, ['accept', 'leave', 'skip'], true)) {
            throw new DomainException('forbidden');
        }
        if ($episode['state'] === 'completed' && !in_array($action, ['reopen', 'repair'], true)) {
            throw new DomainException('forbidden');
        }

        $changes = [];
        $detail = ['reason' => $reason];
        $notice = '';
        switch ($action) {
            case 'invite':
            case 'accept':
            case 'leave':
            case 'remove':
            case 'role':
                $detail += af_achron_set_participant($episode, $action, $participant, (int)($input['application'] ?? 0),
                    (string)($input['role'] ?? 'player'), $uid, $manager || $gm);
                $roster = af_achron_rosters([$id])[$id] ?? [];
                if ($current === null || !isset($roster[$current])) {
                    $next = $episode['mode'] === 'fixed' ? af_achron_next($roster, null) : null;
                    if ($current !== $next) {
                        $changes = af_achron_transition($episode, $next);
                    }
                }
                $notice = $action === 'invite' ? 'invite' : 'participation';
                break;
            case 'reorder':
                $order = preg_split('/[ ,]+/', trim((string)($input['order'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
                $order = array_map('intval', $order);
                if (count($order) !== count($roster) || count(array_unique($order)) !== count($order)
                    || array_diff($order, array_keys($roster))) {
                    throw new DomainException('invalid_order');
                }
                foreach ($order as $position => $member) {
                    AF_AchronStorage::write('UPDATE '.AF_AchronStorage::table('participant').
                        ' SET position=?,revision=revision+1 WHERE episode_id=? AND id=?', [$position + 1, $id, $member]);
                }
                $detail['order'] = $order;
                break;
            case 'mode':
                $mode = $input['mode'] ?? '';
                if (!in_array($mode, ['fixed', 'free', 'gm'], true)) {
                    throw new DomainException('invalid_order');
                }
                $target = $mode === 'fixed' ? (isset($roster[$current]) ? $current : af_achron_next($roster, null)) : null;
                $changes = ['mode' => $mode];
                if ($current !== $target) {
                    $changes += af_achron_transition($episode, $target);
                }
                break;
            case 'skip':
                if ((!$ownTurn && !$manager && !$gm) || !$current || $episode['state'] !== 'active'
                    || $episode['issue'] !== '' || (string)$thread['closed'] !== '0') {
                    throw new DomainException('forbidden');
                }
                $next = $episode['mode'] === 'fixed' ? af_achron_next($roster, $current) : null;
                $changes = af_achron_transition($episode, $next);
                $detail['skipped'] = $current;
                break;
            case 'accept_post':
                $pid = (int)($input['pid'] ?? 0);
                $postTable = AF_AchronStorage::table('post');
                $post = AF_AchronStorage::row('SELECT p.disposition,p.kind,p.participant_id,n.dateline FROM '.$postTable.
                    ' p JOIN '.AF_AchronStorage::native('posts').' n ON n.pid=p.pid WHERE p.pid=? AND p.episode_id=? AND n.tid=? AND n.visible=1',
                    [$pid, $id, $tid]);
                $author = (int)($post['participant_id'] ?? 0);
                if (!$post || $post['disposition'] !== 'outside_turn' || $post['kind'] !== 'ic' || !isset($roster[$author])
                    || $reason === '' || $episode['state'] !== 'active' || $episode['issue'] !== '' || (string)$thread['closed'] !== '0') {
                    throw new DomainException('invalid_order');
                }
                AF_AchronStorage::write("UPDATE $postTable SET disposition='accounted',accounted_revision=? WHERE pid=?",
                    [$expected + 1, $pid]);
                $changes = ['last_pid' => $pid, 'last_activity' => (int)$post['dateline']];
                if ($episode['mode'] !== 'free') {
                    $changes += af_achron_transition($episode, $episode['mode'] === 'fixed' ? af_achron_next($roster, $author) : null);
                }
                $detail['pid'] = $pid;
                break;
            case 'assign':
            case 'repair':
                if ($reason === '' || ($participant && (!isset($roster[$participant])
                    || ($action === 'repair' && !isset(af_achron_rosters([$id], $uid)[$id][$participant]))))
                    || (($episode['mode'] === 'free' || $episode['state'] === 'completed') && $participant)
                    || ($episode['mode'] === 'fixed' && $episode['state'] !== 'completed' && !$participant && $roster)) {
                    throw new DomainException('invalid_order');
                }
                if ($action === 'repair') {
                    $changes = ['issue' => '', 'last_pid' => null, 'last_activity' => null];
                    $records = AF_AchronStorage::table('post');
                    $native = AF_AchronStorage::native('posts');
                    AF_AchronStorage::write("UPDATE $records p LEFT JOIN $native n ON n.pid=p.pid
                        SET p.disposition='reviewed' WHERE p.episode_id=? AND p.accounted_revision IS NULL AND
                        (p.disposition IN ('ready','recovered') OR (n.tid=? AND n.visible=1
                            AND (p.disposition='pending' OR (p.kind='unconfirmed' AND p.disposition='ignored'))))", [$id, $tid]);
                }
                if ($action === 'repair' || $current !== ($participant ?: null)) {
                    $changes += af_achron_transition($episode, $participant ?: null);
                }
                $detail['from'] = $current;
                $detail['to'] = $participant ?: null;
                break;
            case 'pause':
            case 'resume':
            case 'complete':
            case 'reopen':
                $previous = ['pause' => 'active', 'resume' => 'paused', 'complete' => null, 'reopen' => 'completed'][$action];
                if ($previous !== null && $episode['state'] !== $previous) {
                    throw new DomainException('stale');
                }
                $state = ['pause' => 'paused', 'resume' => 'active', 'complete' => 'completed', 'reopen' => 'paused'][$action];
                $changes = ['state' => $state, 'completed_at' => $state === 'completed' ? time() : null];
                if ($action === 'complete') {
                    $changes += ['current_id' => null, 'waiting_since' => null];
                }
                if ($action === 'resume' && $episode['mode'] === 'fixed' && !isset($roster[$current])) {
                    $next = af_achron_next($roster, null);
                    if ($next !== null) {
                        $changes += af_achron_transition($episode, $next);
                    }
                }
                $notice = $action;
                break;
            default:
                throw new DomainException('forbidden');
        }

        $detail['state_before'] = $episode['state'];
        $detail['current_before'] = $current;
        $detail['current_after'] = array_key_exists('current_id', $changes) ? $changes['current_id'] : $current;
        $event = af_achron_update($episode, $changes, 'command:'.$id.':'.$expected, $action, $uid, $detail);
        if ($action !== 'repair') {
            af_achron_turn_outbox($event, $episode, $changes, $roster, $thread);
        }
        if ($notice !== '') {
            $recipients = isset($detail['affected_uid']) ? [$detail['affected_uid']] : array_column($roster, 'account_uid');
            foreach (array_unique(array_map('intval', $recipients)) as $recipient) {
                af_achron_outbox($event, $id, $recipient, $notice);
            }
        }
        return $event;
    });
}
