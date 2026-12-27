<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

final class AF_AchronStorage
{
    public const SCHEMA = 1;
    private const TABLES = [
        'meta' => 'af_achron_meta',
        'calendar' => 'af_achron_calendar',
        'type' => 'af_achron_type',
        'episode' => 'af_achron_episode',
        'participant' => 'af_achron_participant',
        'post' => 'af_achron_post',
        'candidate' => 'af_achron_candidate',
        'event' => 'af_achron_event',
        'outbox' => 'af_achron_outbox',
        'diagnostic' => 'af_achron_diagnostic',
    ];

    public static function table(string $key): string
    {
        return self::native(self::TABLES[$key]);
    }

    public static function native(string $table): string
    {
        return chr(96).TABLE_PREFIX.$table.chr(96);
    }

    private static function writer(): mysqli
    {
        global $db;
        if (!(($db->write_link ?? null) instanceof mysqli)) {
            throw new RuntimeException('storage_unavailable');
        }
        return $db->write_link;
    }

    private static function statement(string $sql, array $values): mysqli_stmt
    {
        $statement = self::writer()->prepare($sql);
        if (!$statement) {
            throw new RuntimeException('storage_unavailable');
        }
        try {
            if ($values && !$statement->bind_param(str_repeat('s', count($values)), ...$values)) {
                throw new RuntimeException('storage_unavailable');
            }
            if (!$statement->execute()) {
                throw new RuntimeException('storage_unavailable');
            }
            return $statement;
        } catch (Throwable $error) {
            $statement->close();
            throw $error;
        }
    }

    public static function rows(string $sql, array $values = []): array
    {
        $statement = self::statement($sql, $values);
        try {
            return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {
            $statement->close();
        }
    }

    public static function row(string $sql, array $values = []): ?array
    {
        return self::rows($sql, $values)[0] ?? null;
    }

    public static function write(string $sql, array $values = []): int
    {
        $statement = self::statement($sql, $values);
        try {
            return $statement->affected_rows;
        } finally {
            $statement->close();
        }
    }

    public static function insertId(): int
    {
        return (int)self::writer()->insert_id;
    }

    public static function transaction(callable $work)
    {
        $writer = self::writer();
        $state = $writer->query('SELECT @@session.autocommit');
        if (!$state || (int)$state->fetch_row()[0] !== 1
            || !$writer->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')
            || !$writer->begin_transaction()) {
            throw new RuntimeException('storage_unavailable');
        }
        try {
            $result = $work();
            if (!$writer->commit()) {
                throw new RuntimeException('storage_unavailable');
            }
            return $result;
        } catch (Throwable $error) {
            $writer->rollback();
            throw $error;
        }
    }

    public static function definitions(): array
    {
        return [
            'meta' => "id tinyint unsigned PRIMARY KEY, schema_version smallint unsigned NOT NULL,
                config_revision int unsigned NOT NULL DEFAULT 1,
                calendar_id int unsigned NOT NULL, config_json text NOT NULL",
            'calendar' => "id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, definition text NOT NULL,
                created_at bigint unsigned NOT NULL",
            'type' => "id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, label varchar(120) NOT NULL,
                archived tinyint unsigned NOT NULL DEFAULT 0, revision int unsigned NOT NULL DEFAULT 1",
            'episode' => "id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, tid int unsigned NOT NULL,
                state varchar(12) NOT NULL, mode varchar(12) NOT NULL, legacy tinyint unsigned NOT NULL DEFAULT 0, revision int unsigned NOT NULL DEFAULT 1,
                issue varchar(32) NOT NULL DEFAULT '', current_id bigint unsigned DEFAULT NULL,
                turn_sequence bigint unsigned NOT NULL DEFAULT 0, waiting_since bigint unsigned DEFAULT NULL,
                last_pid int unsigned DEFAULT NULL, last_activity bigint unsigned DEFAULT NULL,
                calendar_id int unsigned NOT NULL, start_year int DEFAULT NULL, start_month tinyint unsigned DEFAULT NULL,
                start_day smallint unsigned DEFAULT NULL, end_year int DEFAULT NULL, end_month tinyint unsigned DEFAULT NULL,
                end_day smallint unsigned DEFAULT NULL, start_key bigint DEFAULT NULL, end_key bigint DEFAULT NULL,
                latest_key bigint DEFAULT NULL,
                location varchar(190) NOT NULL DEFAULT '', type_id int unsigned DEFAULT NULL, description text NOT NULL,
                source_fid int unsigned NOT NULL, source_json text NOT NULL,
                registered_at bigint unsigned NOT NULL, registered_by int unsigned NOT NULL, completed_at bigint unsigned DEFAULT NULL,
                UNIQUE KEY thread (tid), KEY timeline (start_key,id), KEY `year_month` (start_year,start_month,id),
                KEY state_lookup (state,id), KEY type_lookup (type_id,id)",
            'participant' => "id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, episode_id bigint unsigned NOT NULL,
                character_id int unsigned NOT NULL, application_tid int unsigned NOT NULL, account_uid int unsigned NOT NULL,
                role varchar(12) NOT NULL, status varchar(12) NOT NULL, position smallint unsigned NOT NULL,
                joined_at bigint unsigned DEFAULT NULL, left_at bigint unsigned DEFAULT NULL, revision int unsigned NOT NULL DEFAULT 1,
                UNIQUE KEY identity (episode_id,character_id), KEY roster (episode_id,status,position,id),
                KEY account (account_uid,status,episode_id), KEY `character` (character_id,status,episode_id)",
            'candidate' => "tid int unsigned PRIMARY KEY, actor_uid int unsigned NOT NULL, observed_at bigint unsigned NOT NULL",
            'post' => "pid int unsigned PRIMARY KEY, episode_id bigint unsigned NOT NULL, author_uid int unsigned NOT NULL,
                kind varchar(16) NOT NULL, disposition varchar(20) NOT NULL, participant_id bigint unsigned DEFAULT NULL,
                accounted_revision int unsigned DEFAULT NULL, observed_turn bigint unsigned DEFAULT NULL, observed_at bigint unsigned NOT NULL,
                KEY episode_post (episode_id,pid)",
            'event' => "id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, episode_id bigint unsigned NOT NULL,
                operation varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, kind varchar(32) NOT NULL,
                actor_uid int unsigned NOT NULL, occurred_at bigint unsigned NOT NULL, from_revision int unsigned NOT NULL,
                to_revision int unsigned NOT NULL, detail text NOT NULL,
                UNIQUE KEY operation_key (operation), KEY episode_event (episode_id,id)",
            'diagnostic' => "viewer_uid int unsigned NOT NULL, episode_id bigint unsigned NOT NULL,
                revision int unsigned NOT NULL, config_revision int unsigned NOT NULL,
                replies int unsigned NOT NULL, lastpost int unsigned NOT NULL, checked_at bigint unsigned NOT NULL,
                flags smallint unsigned NOT NULL, problem varchar(32) NOT NULL, missing_count tinyint unsigned DEFAULT NULL,
                PRIMARY KEY (viewer_uid,episode_id)",
            'outbox' => "event_id bigint unsigned NOT NULL, recipient_uid int unsigned NOT NULL, kind varchar(24) NOT NULL,
                episode_id bigint unsigned NOT NULL, turn_sequence bigint unsigned NOT NULL DEFAULT 0,
                delivery_state varchar(16) NOT NULL DEFAULT 'pending', updated_at bigint unsigned NOT NULL,
                PRIMARY KEY (event_id,recipient_uid,kind), KEY pending (delivery_state,event_id),
                KEY episode (episode_id,event_id)",
        ];
    }

    public static function ready(): bool
    {
        static $ready;
        global $db;
        if ($ready !== null) {
            return $ready;
        }
        try {
            if (!$db->table_exists(self::TABLES['meta'])) {
                return $ready = false;
            }
            $schema = self::row('SELECT schema_version FROM '.self::table('meta').' WHERE id=1');
            return $ready = (int)($schema['schema_version'] ?? 0) === self::SCHEMA;
        } catch (Throwable) {
            return $ready = false;
        }
    }

    public static function install(): void
    {
        foreach (self::definitions() as $key => $definition) {
            self::write('CREATE TABLE IF NOT EXISTS '.self::table($key).' ('.$definition.
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
        $tables = array_map(static fn(string $table): string => TABLE_PREFIX.$table, array_values(self::TABLES));
        $params = implode(',', array_fill(0, count($tables), '?'));
        $rows = self::rows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.$params.')', $tables);
        if (count($rows) !== count($tables) || array_diff(array_column($rows, 'ENGINE'), ['InnoDB'])) {
            throw new RuntimeException('schema_unavailable');
        }

        self::transaction(static function (): void {
            $meta = self::row('SELECT schema_version FROM '.self::table('meta').' WHERE id=1 FOR UPDATE');
            if ($meta) {
                if ((int)$meta['schema_version'] !== self::SCHEMA) {
                    throw new RuntimeException('schema_unavailable');
                }
                return;
            }
            self::write('INSERT INTO '.self::table('calendar').' (definition,created_at) VALUES (?,?)',
                [json_encode(af_achron_default_calendar(), JSON_THROW_ON_ERROR), time()]);
            $calendar = self::insertId();
            self::write('INSERT INTO '.self::table('meta').' (id,schema_version,calendar_id,config_json) VALUES (1,?,?,?)',
                [self::SCHEMA, $calendar, '{}']);
        });
    }
}
