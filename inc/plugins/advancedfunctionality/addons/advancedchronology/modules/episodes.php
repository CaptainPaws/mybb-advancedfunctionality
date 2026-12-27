<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_native_thread(int $tid, bool $lock = false): ?array
{
    return AF_AchronStorage::row('SELECT tid,fid,uid,subject,visible,closed,firstpost,replies,lastpost FROM '.
        AF_AchronStorage::native('threads').' WHERE tid=?'.($lock ? ' FOR UPDATE' : ''), [$tid]);
}

function af_achron_episode_for_thread(int $tid, bool $lock = false): ?array
{
    return AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('episode').' WHERE tid=?'.
        ($lock ? ' FOR UPDATE' : ''), [$tid]);
}

function af_achron_calendar(int $id): array
{
    static $calendars = [];
    if (!isset($calendars[$id])) {
        $row = AF_AchronStorage::row('SELECT definition FROM '.AF_AchronStorage::table('calendar').' WHERE id=?', [$id]);
        if (!$row) {
            throw new DomainException('invalid_calendar');
        }
        $calendars[$id] = json_decode($row['definition'], true, 16, JSON_THROW_ON_ERROR);
    }
    return $calendars[$id];
}

function af_achron_fields(int $fid): array
{
    if (!af_is_addon_enabled('advancedthreadfields') || !function_exists('af_atf_get_fields_for_forum')) {
        return [];
    }
    $allowed = ['episode_start', 'episode_end', 'episode_location', 'episode_type', 'episode_summary'];
    $mapped = [];
    $duplicates = [];
    foreach (af_atf_get_fields_for_forum($fid) as $field) {
        $name = $field['name'];
        if (in_array($name, $allowed, true)) {
            if (isset($mapped[$name])) {
                $duplicates[$name] = true;
            }
            $mapped[$name] = (int)$field['fieldid'];
        }
    }
    return $duplicates ? [] : $mapped;
}

function af_achron_metadata(array $fields, array $values, int $calendarId, bool $required, bool $legacy = false): array
{
    if (!isset($fields['episode_start']) && !$legacy) {
        throw new DomainException('source_unavailable');
    }
    $source = [];
    foreach ($fields as $key => $id) {
        $source[$key] = trim((string)($values[$id] ?? ''));
    }
    $date = af_achron_date_range($source['episode_start'] ?? '', $source['episode_end'] ?? '',
        af_achron_calendar($calendarId), $required, $legacy);
    $type = $source['episode_type'] ?? '';
    $typeId = null;
    if ($type !== '') {
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/D', $type)
            || !AF_AchronStorage::row('SELECT id FROM '.AF_AchronStorage::table('type').' WHERE id=?', [$type])) {
            throw new DomainException('invalid_type');
        }
        $typeId = (int)$type;
    }
    $location = $source['episode_location'] ?? '';
    $description = $source['episode_summary'] ?? '';
    if (my_strlen($location) > 190 || my_strlen($description) > 4000) {
        throw new DomainException('invalid_metadata');
    }

    return [
        'calendar_id' => $calendarId,
        'start_year' => $date['start']['year'] ?? null,
        'start_month' => $date['start']['month'] ?? null,
        'start_day' => $date['start']['day'] ?? null,
        'end_year' => $date['end']['year'] ?? null,
        'end_month' => $date['end']['month'] ?? null,
        'end_day' => $date['end']['day'] ?? null,
        'start_key' => $date['start']['key'] ?? null,
        'end_key' => $date['end']['key'] ?? null,
        'latest_key' => $date['end']['last_key'] ?? $date['start']['last_key'] ?? null,
        'location' => $location,
        'type_id' => $typeId,
        'description' => $description,
        'source_json' => json_encode(['fields' => $fields, 'values' => $source], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ];
}

function af_achron_saved_metadata(array $thread, int $calendarId, bool $legacy): array
{
    $fid = (int)$thread['fid'];
    $fields = af_achron_fields($fid);
    $values = $fields ? af_atf_get_values_by_tid((int)$thread['tid']) : [];
    return af_achron_metadata($fields, $values, $calendarId,
        !$legacy && in_array($fid, af_achron_config()['date_required'], true), $legacy && af_is_addon_enabled('advancedthreadfields'));
}

function af_achron_event(int $id, string $operation, string $kind, int $actor, int $from, int $to, array $detail = []): int
{
    AF_AchronStorage::write('INSERT INTO '.AF_AchronStorage::table('event').
        ' (episode_id,operation,kind,actor_uid,occurred_at,from_revision,to_revision,detail) VALUES (?,?,?,?,?,?,?,?)',
        [$id, $operation, $kind, $actor, time(), $from, $to, json_encode($detail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    return AF_AchronStorage::insertId();
}

/** The episode row is the serialization point for state, roster, PID and outbox changes. */
function af_achron_update(array $episode, array $changes, string $operation, string $kind, int $actor, array $detail = []): int
{
    $id = (int)$episode['id'];
    $revision = (int)$episode['revision'];
    $changes['revision'] = $revision + 1;
    $set = implode(',', array_map(static fn(string $key): string => $key.'=?', array_keys($changes)));
    if (AF_AchronStorage::write('UPDATE '.AF_AchronStorage::table('episode').' SET '.$set.' WHERE id=? AND revision=?',
        [...array_values($changes), $id, $revision]) !== 1) {
        throw new DomainException('stale');
    }
    return af_achron_event($id, $operation, $kind, $actor, $revision, $revision + 1, $detail);
}

function af_achron_register(int $tid, int $actor, bool $legacy, ?array $expected = null): ?int
{
    return AF_AchronStorage::transaction(static function () use ($tid, $actor, $legacy, $expected): ?int {
        $thread = af_achron_native_thread($tid);
        if (!$thread || (int)$thread['visible'] !== 1 || str_starts_with($thread['closed'], 'moved|')
            || !af_achron_is_game_forum((int)$thread['fid'])) {
            return null;
        }
        if (af_achron_episode_for_thread($tid, true)) {
            return null;
        }
        $config = af_achron_config();
        $metadata = af_achron_saved_metadata($thread, $config['calendar_id'], $legacy);
        if ($expected !== null && $expected !== $metadata) {
            throw new DomainException('stale');
        }
        $data = [
            'tid' => $tid,
            'state' => $legacy ? 'paused' : 'active',
            'mode' => $config['mode'],
            'legacy' => (int)$legacy,
            'source_fid' => (int)$thread['fid'],
            'registered_at' => time(),
            'registered_by' => $actor,
        ] + $metadata;
        $insert = AF_AchronStorage::write('INSERT INTO '.AF_AchronStorage::table('episode').
            ' ('.implode(',', array_keys($data)).') VALUES ('.implode(',', array_fill(0, count($data), '?')).
            ') ON DUPLICATE KEY UPDATE tid=tid', array_values($data));
        if ($insert !== 1) {
            return null;
        }
        $id = AF_AchronStorage::insertId();
        af_achron_event($id, 'register:'.$tid, 'register', $actor, 0, 1, ['legacy' => $legacy]);
        return $id;
    });
}

function af_achron_sync_episode(int $tid, string $reason = 'source_changed', ?int $expected = null, array $evidence = []): void
{
    AF_AchronStorage::transaction(static function () use ($tid, $reason, $expected, $evidence): void {
        $episode = af_achron_episode_for_thread($tid, true);
        if (!$episode) {
            return;
        }
        if ($expected !== null && (int)$episode['revision'] !== $expected) {
            throw new DomainException('stale');
        }
        $thread = af_achron_native_thread($tid, $expected !== null);
        if ($expected !== null && (!$thread || !af_achron_can_manage($thread))) {
            throw new DomainException('forbidden');
        }
        $issue = '';
        $changes = [];
        if (!$thread || (int)$thread['visible'] !== 1 || str_starts_with($thread['closed'], 'moved|')
            || !af_achron_is_game_forum((int)$thread['fid'])) {
            $issue = 'thread_unavailable';
        } else {
            try {
                $changes = af_achron_saved_metadata($thread, (int)$episode['calendar_id'], !empty($episode['legacy']));
                $changes['source_fid'] = (int)$thread['fid'];
            } catch (DomainException $error) {
                $issue = $error->getMessage();
            }
        }
        if ($episode['issue'] === 'reconcile' || $reason === 'history_changed') {
            $issue = 'reconcile';
        }
        $changes['issue'] = $issue;
        foreach ($changes as $key => $value) {
            if ($episode[$key] === $value || ($value !== null && (string)$episode[$key] === (string)$value)) {
                unset($changes[$key]);
            }
        }
        if ($changes) {
            af_achron_update($episode, $changes, 'sync:'.$episode['id'].':'.$episode['revision'], $reason,
                af_achron_uid(), ['issue' => $issue] + $evidence);
        }
    });
}

function af_achron_validate_topic(&$handler): void
{
    if (!defined('THIS_SCRIPT') || !in_array(THIS_SCRIPT, ['newthread.php', 'editpost.php'], true) || !AF_AchronStorage::ready()) {
        return;
    }
    $fid = (int)($handler->data['fid'] ?? $GLOBALS['fid'] ?? 0);
    $tid = 0;
    if ($handler->method === 'update') {
        $pid = (int)($handler->data['pid'] ?? $GLOBALS['pid'] ?? 0);
        $thread = af_achron_native_thread((int)($GLOBALS['tid'] ?? 0));
        if (!$thread || (int)$thread['firstpost'] !== $pid) {
            return;
        }
        $fid = (int)$thread['fid'];
        $tid = (int)$thread['tid'];
    } elseif ($GLOBALS['mybb']->get_input('savedraft') !== '') {
        return;
    }
    if (!af_achron_is_game_forum($fid)) {
        return;
    }

    $fields = af_achron_fields($fid);
    if (!$fields) {
        return;
    }
    try {
        $episode = $tid ? af_achron_episode_for_thread($tid) : null;
        $calendar = (int)($episode['calendar_id'] ?? 0);
        $legacy = !empty($episode['legacy']);
        $savedTid = $tid ?: (int)($GLOBALS['tid'] ?? 0);
        $stored = $savedTid > 0 ? af_atf_get_values_by_tid($savedTid) : [];
        // ATFields parses form names and retains its own draft and preview semantics.
        $values = af_atf_read_posted_fields(af_atf_get_fields_for_forum($fid)) + $stored;
        af_achron_metadata($fields, $values, $calendar ?: af_achron_config()['calendar_id'],
            !$legacy && in_array($fid, af_achron_config()['date_required'], true), $legacy);
    } catch (DomainException $error) {
        $handler->set_error(af_achron_e(af_achron_t($error->getMessage())));
    } catch (Throwable $error) {
        error_log('AdvancedChronology validation: '.get_class($error));
    }
}
