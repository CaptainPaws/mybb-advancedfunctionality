<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_config(): array
{
    static $config;
    if ($config !== null) {
        return $config;
    }

    $row = AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('meta').' WHERE id=1');
    $saved = json_decode($row['config_json'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
    return $config = [
        'revision' => (int)($row['config_revision'] ?? 0),
        'calendar_id' => (int)($row['calendar_id'] ?? 0),
    ] + $saved + [
        'forums' => [],
        'date_required' => [],
        'chronology' => true,
        'checker' => true,
        'alerts' => true,
        'mode' => 'fixed',
        'page_size' => 20,
        'stale_hours' => 168,
    ];
}

function af_achron_is_game_forum(int $fid): bool
{
    return in_array($fid, af_achron_config()['forums'], true);
}

function af_achron_uid(): int
{
    return (int)($GLOBALS['mybb']->user['uid'] ?? 0);
}

function af_achron_forum_permissions(int $fid, int $uid): ?array
{
    if ($uid < 0 || ($uid === 0 && af_achron_uid() !== 0)) {
        return null;
    }
    $forum = get_forum($fid);
    if (!$forum || $forum['type'] !== 'f' || empty($forum['active'])) {
        return null;
    }

    if ($uid === af_achron_uid()) {
        if (!forum_password_validated($forum, true, true)) {
            return null;
        }
    } else {
        // A server-side consumer cannot attest to another account's browser cookie.
        foreach (explode(',', $forum['parentlist']) as $ancestor) {
            $parent = get_forum((int)$ancestor);
            if (!$parent || ($parent['password'] ?? null) !== '') {
                return null;
            }
        }
    }

    $permissions = forum_permissions($fid, $uid);
    return empty($permissions['canview']) || empty($permissions['canviewthreads']) ? null : $permissions;
}

function af_achron_can_read_thread(array $thread, int $uid): bool
{
    if ((int)($thread['visible'] ?? 0) !== 1 || str_starts_with((string)($thread['closed'] ?? ''), 'moved|')) {
        return false;
    }
    $permissions = af_achron_forum_permissions((int)$thread['fid'], $uid);
    return $permissions !== null && (empty($permissions['canonlyviewownthreads']) || (int)$thread['uid'] === $uid);
}

function af_achron_can_manage(array $thread): bool
{
    $uid = af_achron_uid();
    $fid = (int)$thread['fid'];
    return $uid > 0 && af_achron_can_read_thread($thread, $uid)
        && ((int)$thread['uid'] === $uid || is_moderator($fid, 'canmanagethreads'));
}

function af_achron_can_reply(array $thread): bool
{
    global $mybb;
    $uid = af_achron_uid();
    $fid = (int)$thread['fid'];
    if ($uid === 0 || !af_achron_can_read_thread($thread, $uid) || !empty($mybb->user['suspendposting'])) {
        return false;
    }
    $permissions = af_achron_forum_permissions($fid, $uid);
    $forum = get_forum($fid);
    return !empty($permissions['canpostreplys'])
        && (empty($permissions['canonlyreplyownthreads']) || (int)$thread['uid'] === $uid)
        && ((!empty($forum['open']) && (string)$thread['closed'] === '0') || is_moderator($fid, 'canpostclosedthreads'));
}

function af_achron_thread_filter(array $forums, int $uid): string
{
    $all = [];
    $own = [];
    foreach ($forums as $fid) {
        $permissions = af_achron_forum_permissions($fid, $uid);
        if ($permissions === null) {
            continue;
        }
        if (!empty($permissions['canonlyviewownthreads'])) {
            $own[] = $fid;
        } else {
            $all[] = $fid;
        }
    }
    $allowed = ['1=0'];
    if ($all) {
        $allowed[] = 't.fid IN ('.implode(',', $all).')';
    }
    if ($own && $uid > 0) {
        $allowed[] = '(t.uid='.$uid.' AND t.fid IN ('.implode(',', $own).'))';
    }
    return "t.visible=1 AND t.closed NOT LIKE 'moved|%' AND (".implode(' OR ', $allowed).')';
}

function af_achron_account_ids(bool $linked): array
{
    $uid = af_achron_uid();
    if ($uid === 0) {
        return [];
    }
    if (!$linked || !af_is_addon_enabled('advancedaccountswitcher') || !function_exists('af_aas_get_linked_accounts')
        || !af_aas_user_allowed($uid)) {
        return [$uid];
    }

    $master = af_aas_get_master_uid($uid);
    $linkedIds = [$master];
    foreach (af_aas_get_linked_accounts($master, false) as $row) {
        $linkedIds[] = (int)$row['uid'];
    }
    $ids = [$uid];
    foreach (array_unique($linkedIds) as $candidate) {
        if ($candidate !== $uid && $candidate > 0 && !af_aas_is_user_banned($candidate)) {
            $target = get_user($candidate);
            if ($target && ($target['loginkey'] ?? '') !== '') {
                $ids[] = $candidate;
            }
        }
    }
    return $ids;
}
