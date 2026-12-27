<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_workflow_accepted(array $workflow): bool
{
    return in_array($workflow['state'] ?? '', [AF_CWF_STATE_ACCEPTED, AF_CWF_STATE_APPROVED, AF_CWF_STATE_TRANSFERRED], true);
}

/** Resolve accepted application TIDs to KB IDs and their explicit playing accounts. */
function af_achron_characters(array $tids, ?int $viewer, ?array &$issues = null): array
{
    $tids = array_values(array_unique(array_filter(array_map('intval', $tids), static fn(int $tid): bool => $tid > 0)));
    if ($issues !== null) {
        $issues = array_fill_keys($tids, 'identity_source_unavailable');
    }
    if (!$tids || !af_is_addon_enabled('characterworkflow') || !af_is_addon_enabled('knowledgebase')
        || !function_exists('af_cwf_preload_rows') || !function_exists('af_kb_episode_characters')) {
        return [];
    }
    af_cwf_preload_rows($tids);
    $threads = AF_AchronStorage::rows('SELECT tid,fid,uid,visible,closed FROM '.AF_AchronStorage::native('threads').
        ' WHERE tid IN ('.implode(',', $tids).')');
    $links = [];
    foreach ($threads as $thread) {
        $tid = (int)$thread['tid'];
        if ((int)$thread['visible'] !== 1 || str_starts_with($thread['closed'], 'moved|')
            || ($viewer !== null && !af_achron_can_read_thread($thread, $viewer))) {
            continue;
        }
        $workflow = af_cwf_get_row($tid);
        if (!af_achron_workflow_accepted($workflow) || empty($workflow['kb_entry_id']) || (int)$thread['uid'] < 1) {
            if ($issues !== null) {
                $issues[$tid] = (int)$thread['uid'] < 1 ? 'identity_missing_account'
                    : (!af_achron_workflow_accepted($workflow) ? 'identity_revoked' : 'identity_missing_link');
            }
            continue;
        }
        $links[$tid] = ['account_uid' => (int)$thread['uid'], 'character_id' => (int)$workflow['kb_entry_id']];
    }
    $kbIssues = $issues === null ? null : [];
    $entries = af_kb_episode_characters(array_column($links, 'character_id'), $viewer, $kbIssues);
    $result = [];
    foreach ($links as $tid => $link) {
        $entry = $entries[$link['character_id']] ?? null;
        if ($entry && $entry['application_tid'] === $tid && $entry['account_uid'] === $link['account_uid']) {
            $result[$tid] = $link + $entry;
            if ($issues !== null) {
                unset($issues[$tid]);
            }
        } elseif ($issues !== null) {
            $issues[$tid] = match (true) {
                !$entry => $kbIssues[$link['character_id']] ?? 'identity_source_unavailable',
                $entry['application_tid'] !== $tid => 'identity_missing_link',
                default => 'identity_owner_mismatch',
            };
        }
    }
    return $result;
}

function af_achron_rosters(array $episodeIds, ?int $viewer = null, bool $allStates = false): array
{
    if (!$episodeIds) {
        return [];
    }
    $ids = implode(',', array_map('intval', $episodeIds));
    $rows = AF_AchronStorage::rows('SELECT p.*,u.avatar FROM '.AF_AchronStorage::table('participant').' p JOIN '.
        AF_AchronStorage::native('users').' u ON u.uid=p.account_uid WHERE p.episode_id IN ('.$ids.')'.
        ($allStates ? '' : " AND p.status='active'").' ORDER BY p.position,p.id');
    $characters = af_achron_characters(array_column($rows, 'application_tid'), $viewer);
    $result = [];
    foreach ($rows as $row) {
        $character = $characters[(int)$row['application_tid']] ?? [];
        if (($character['account_uid'] ?? 0) === (int)$row['account_uid']
            && ($character['character_id'] ?? 0) === (int)$row['character_id']) {
            $result[(int)$row['episode_id']][(int)$row['id']] = $row + ['name' => $character['name']];
        }
    }
    return $result;
}

function af_achron_set_participant(array $episode, string $action, int $id, int $application, string $role, int $uid, bool $manager): array
{
    $table = AF_AchronStorage::table('participant');
    $episodeId = (int)$episode['id'];
    $row = $id ? AF_AchronStorage::row("SELECT * FROM $table WHERE id=? AND episode_id=?", [$id, $episodeId]) : null;
    if ($action === 'invite') {
        if (!$manager || !in_array($role, ['player', 'gm'], true)) {
            throw new DomainException('forbidden');
        }
        $character = af_achron_characters([$application], $uid)[$application] ?? null;
        if (!$character) {
            throw new DomainException('identity_unconfirmed');
        }
        $existing = AF_AchronStorage::row("SELECT * FROM $table WHERE episode_id=? AND character_id=?",
            [$episodeId, $character['character_id']]);
        if ($existing && in_array($existing['status'], ['invited', 'active'], true)) {
            throw new DomainException('invalid_participant');
        }
        $count = AF_AchronStorage::row("SELECT COUNT(*) AS total,COALESCE(MAX(position),0) AS last FROM $table WHERE episode_id=?", [$episodeId]);
        if (!$existing && (int)$count['total'] >= 64) {
            throw new DomainException('roster_full');
        }
        $account = $character['account_uid'];
        $position = $existing ? (int)$existing['position'] : (int)$count['last'] + 1;
        AF_AchronStorage::write("INSERT INTO $table (episode_id,character_id,application_tid,account_uid,role,status,position)
            VALUES (?,?,?,?,?,'invited',?) ON DUPLICATE KEY UPDATE application_tid=?,account_uid=?,role=?,status='invited',
            joined_at=NULL,left_at=NULL,revision=revision+1",
            [$episodeId, $character['character_id'], $application, $account, $role, $position, $application, $account, $role]);
        return ['affected_uid' => $account, 'application_tid' => $application];
    }
    if (!$row) {
        throw new DomainException('invalid_participant');
    }
    $account = (int)$row['account_uid'];
    switch ($action) {
        case 'accept':
            if ($uid !== $account || $row['status'] !== 'invited'
                || !isset(af_achron_rosters([$episodeId], $uid, true)[$episodeId][$id])) {
                throw new DomainException('forbidden');
            }
            AF_AchronStorage::write("UPDATE $table SET status='active',joined_at=?,left_at=NULL,revision=revision+1 WHERE id=?",
                [time(), $id]);
            break;
        case 'leave':
        case 'remove':
            if (($action === 'leave' ? $uid !== $account : !$manager)
                || !in_array($row['status'], ['invited', 'active'], true)) {
                throw new DomainException('forbidden');
            }
            AF_AchronStorage::write("UPDATE $table SET status='left',left_at=?,revision=revision+1 WHERE id=?",
                [time(), $id]);
            break;
        case 'role':
            if (!$manager || !in_array($role, ['player', 'gm'], true) || $row['status'] === 'left') {
                throw new DomainException('forbidden');
            }
            AF_AchronStorage::write("UPDATE $table SET role=?,revision=revision+1 WHERE id=?", [$role, $id]);
            break;
    }
    return ['affected_uid' => $account, 'participant_id' => $id];
}
