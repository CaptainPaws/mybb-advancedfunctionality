<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_achron_outbox_row(int $event, int $uid, string $kind): ?array
{
    return AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('outbox').
        ' WHERE event_id=? AND recipient_uid=? AND kind=?', [$event, $uid, $kind]);
}

function af_achron_alert_access(array $intent, bool $delivery): ?array
{
    $uid = (int)$intent['recipient_uid'];
    $episode = AF_AchronStorage::row('SELECT * FROM '.AF_AchronStorage::table('episode').
        ' WHERE id=?'.($delivery ? ' FOR UPDATE' : ''), [(int)$intent['episode_id']]);
    $thread = $episode ? af_achron_native_thread((int)$episode['tid']) : null;
    if (!$thread || !get_user($uid) || !af_achron_is_game_forum((int)$thread['fid']) || !af_achron_can_read_thread($thread, $uid)
        || ($delivery && !af_achron_config()['alerts'])) {
        return null;
    }
    $kind = $intent['kind'];
    if ($kind === 'turn') {
        if ($episode['state'] !== 'active' || $episode['issue'] !== '' || (string)$thread['closed'] !== '0'
            || (int)$episode['turn_sequence'] !== (int)$intent['turn_sequence']) {
            return null;
        }
        $roster = af_achron_rosters([(int)$episode['id']], $uid);
        $current = $roster[(int)$episode['id']][(int)$episode['current_id']] ?? null;
        return $current && (int)$current['account_uid'] === $uid ? $thread : null;
    }
    $rows = af_achron_rosters([(int)$episode['id']], $uid, true)[(int)$episode['id']] ?? [];
    foreach ($rows as $participant) {
        if ((int)$participant['account_uid'] === $uid && ($kind !== 'invite' || $participant['status'] === 'invited')) {
            return $thread;
        }
    }
    return null;
}

function af_achron_dispatch_events(array $events = [], int $after = 0, ?int $episodeId = null, ?int $expectedRevision = null): array
{
    global $db;
    if (!af_is_addon_enabled('advancedalertsandmentions') || !function_exists('af_aam_is_enabled') || !af_aam_is_enabled()) {
        return ['sent' => 0, 'pending' => true];
    }
    require_once dirname(__DIR__, 2).'/advancedalertsandmentions/combat_delivery.php';
    if (!defined('AF_AAM_CombatDelivery::CHRONOLOGY_TYPES')) {
        return ['sent' => 0, 'pending' => true];
    }

    $authority = new class implements AF_AAM_DeliveryAuthority {
        public function authorize(array $message): bool
        {
            $kind = substr($message['type'], strlen('achron_'));
            $intent = af_achron_outbox_row($message['payload']['event_id'], (int)$message['recipient_uid'], $kind);
            return $intent && (int)$intent['episode_id'] === $message['payload']['episode_id']
                && af_achron_alert_access($intent, true) !== null;
        }
    };
    $owner = new AF_AAM_CombatDelivery($db, $authority);
    $eventFilter = $events ? ' AND event_id IN ('.implode(',', array_map('intval', $events)).')' : '';
    $table = AF_AchronStorage::table('outbox');
    $rows = AF_AchronStorage::rows("SELECT * FROM $table WHERE delivery_state='pending' AND event_id > ?".
        $eventFilter.($episodeId === null ? '' : ' AND episode_id=?').' ORDER BY event_id,recipient_uid,kind LIMIT 25',
        $episodeId === null ? [$after] : [$after, $episodeId]);
    $sent = 0;
    foreach ($rows as $row) {
        if ($expectedRevision !== null) {
            $episode = AF_AchronStorage::row('SELECT tid,revision FROM '.AF_AchronStorage::table('episode').
                ' WHERE id=?', [(int)$row['episode_id']]);
            $thread = $episode ? af_achron_native_thread((int)$episode['tid']) : null;
            if (!$thread || !af_achron_can_manage($thread) || (int)$episode['revision'] !== $expectedRevision) {
                throw new DomainException('stale');
            }
        }
        $event = 'achron:'.$row['episode_id'].':'.$row['event_id'];
        $type = 'achron_'.$row['kind'];
        $uid = (string)$row['recipient_uid'];
        $message = [
            'event_identity' => $event,
            'operation_key' => 'achron:alert:'.hash('sha256', $event.':'.$uid.':'.$type),
            'recipient_uid' => $uid,
            'type' => $type,
            'payload' => ['episode_id' => (int)$row['episode_id'], 'event_id' => (int)$row['event_id']],
        ];
        $message['payload_hash'] = hash('sha256', AF_AAM_CombatDelivery::json($message));
        try {
            // The owner returns the durable receipt on retry, even after cleanup of its alert.
            $ack = $owner->deliver($message);
            AF_AchronStorage::write("UPDATE $table SET delivery_state=?,updated_at=? WHERE event_id=? AND recipient_uid=? AND kind=? AND delivery_state='pending'",
                [$ack['status'], time(), (int)$row['event_id'], (int)$uid, $row['kind']]);
            $sent += (int)($ack['status'] === 'delivered');
        } catch (Throwable $error) {
            // Keep the same identity for recovery. No legacy send or guessed acknowledgement.
            return ['sent' => $sent, 'pending' => true];
        }
    }
    return ['sent' => $sent, 'pending' => count($rows) === 25];
}

function af_achron_format_alert(array $alert, array $payload): array
{
    $hidden = ['text' => af_achron_t('alert_unavailable'), 'url' => ''];
    $uid = af_achron_uid();
    if ($uid <= 0 || $uid !== (int)($alert['uid'] ?? 0) || !AF_AchronStorage::ready()) {
        return $hidden;
    }
    try {
        $kind = substr((string)$alert['code'], strlen('achron_'));
        $row = af_achron_outbox_row((int)($payload['event_id'] ?? 0), $uid, $kind);
        if (!$row || (int)$row['episode_id'] !== (int)($payload['episode_id'] ?? 0)) {
            return $hidden;
        }
        $thread = af_achron_alert_access($row, false);
        return $thread ? ['text' => af_achron_t('alert_'.$kind), 'url' => get_thread_link((int)$thread['tid'])] : $hidden;
    } catch (Throwable) {
        return $hidden;
    }
}
