<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}

/** Common ACP and database primitives. Each caller supplies its own plan and data policy. */
final class AF_Owner_Maintenance
{
    public const ARCHIVE = 'af_config_legacy_archive';

    public static function allowed(string $permission = 'index'): bool
    {
        global $mybb;
        $uid = (int)($mybb->user['uid'] ?? 0);
        return $uid > 0 && !empty($mybb->usergroup['cancp'])
            && function_exists('is_super_admin') && is_super_admin($uid)
            && function_exists('check_admin_permissions')
            && check_admin_permissions(['module' => 'advancedfunctionality', 'action' => $permission], false);
    }

    public static function checkPost(): void
    {
        global $mybb;
        if ($mybb->request_method !== 'post' || !verify_post_check($mybb->get_input('my_post_key'), true)) {
            throw new RuntimeException('Недействительное подтверждение операции.');
        }
    }

    /** An administrator attests to a restore check of the exact previewed scope. */
    public static function backupAttestation(string $expected): array
    {
        global $mybb;
        $reference = trim($mybb->get_input('backup_reference'));
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $expected)
            || $reference === '' || strlen($reference) > 160
            || $mybb->get_input('backup_scope') !== $expected
            || $mybb->get_input('backup_verified') !== 'yes') {
            throw new RuntimeException('Подтвердите проверку восстановления копии для указанного отпечатка плана.');
        }
        return ['reference' => $reference, 'scope' => $expected, 'verified_by_uid' => (int)$mybb->user['uid'],
            'attested_at' => TIME_NOW];
    }

    public static function backupFields(string $fingerprint): string
    {
        return '<p>Отпечаток объёма копии <code>' . self::esc($fingerprint) . '</code></p>'
            . '<p><label>Идентификатор копии <input name="backup_reference" maxlength="160" required></label></p>'
            . '<p><label>Отпечаток из описи копии <input name="backup_scope" maxlength="64" required></label></p>'
            . '<p><label><input type="checkbox" name="backup_verified" value="yes" required> '
            . 'Я проверил восстановление копии для показанного состава записей и файлов</label></p>';
    }

    public static function fingerprint(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    public static function column(string $name): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/D', $name)) {
            throw new RuntimeException('Неподдерживаемое имя столбца.');
        }
        return $name;
    }

    public static function table(string $name): string
    {
        if (!preg_match('/\A[A-Za-z0-9_]*\z/D', (string)TABLE_PREFIX)
            || !preg_match('/\A[a-z][a-z0-9_]*\z/D', $name)) {
            throw new RuntimeException('Неподдерживаемое имя таблицы.');
        }
        return TABLE_PREFIX . $name;
    }

    public static function query(string $sql): mixed
    {
        global $db;
        try {
            $result = $db->write_query($sql, true);
        } catch (Throwable) {
            throw new RuntimeException('Операция на основной БД не подтверждена.');
        }
        if (!$result) {
            throw new RuntimeException('Операция на основной БД не подтверждена.');
        }
        return $result;
    }

    public static function rows(string $sql): array
    {
        global $db;
        $result = self::query($sql);
        $rows = [];
        while ($row = $db->fetch_array($result)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** Serialize owner preparation with actions that require the owner to remain disabled. */
    public static function lifecycle(string $owner, callable $operation): mixed
    {
        global $db;
        if (!(($db->write_link ?? null) instanceof mysqli)) {
            return $operation(); // This driver cannot run transactional Purge.
        }
        $database = (string)(self::rows('SELECT DATABASE() AS name')[0]['name'] ?? '');
        if ($database === '') {
            throw new RuntimeException('Не подтверждена активная БД владельца.');
        }
        $lock = 'af_lifecycle_' . sha1($database . ':' . TABLE_PREFIX . ':' . $owner);
        if ((int)(self::rows("SELECT GET_LOCK('{$lock}',0) AS acquired")[0]['acquired'] ?? 0) !== 1) {
            throw new RuntimeException('Другая операция владельца уже выполняется.');
        }
        try {
            return $operation();
        } finally {
            self::query("SELECT RELEASE_LOCK('{$lock}')");
        }
    }

    public static function transaction(array $tables, callable $apply): mixed
    {
        global $db;
        if (!(($db->write_link ?? null) instanceof mysqli)
            || (int)(self::rows('SELECT @@autocommit AS enabled')[0]['enabled'] ?? 0) !== 1) {
            throw new RuntimeException('Требуется отдельная транзакция на MySQL/InnoDB.');
        }

        // MySQL refuses to change the isolation of an already active transaction.
        self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        self::query('START TRANSACTION');
        try {
            $names = array_map([self::class, 'table'], array_unique($tables));
            sort($names, SORT_STRING);
            foreach ($names as $name) {
                // Open the named table before checking its engine, so concurrent
                // DDL cannot replace it between the check and the owner write.
                self::query("SELECT 1 FROM {$name} LIMIT 0 FOR UPDATE");
            }
            $in = "'" . implode("','", $names) . "'";
            $engines = self::rows("SELECT COUNT(*) AS n FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ({$in}) AND ENGINE='InnoDB'");
            if ((int)($engines[0]['n'] ?? 0) !== count($names)) {
                throw new RuntimeException('Одна из таблиц не поддерживает транзакционный возврат.');
            }
            $result = $apply();
            self::query('COMMIT');
            return $result;
        } catch (Throwable $error) {
            self::query('ROLLBACK');
            throw $error;
        }
    }

    public static function archive(string $owner, array $plan): string
    {
        global $db, $mybb;
        $id = hash('sha256', $owner . "\0" . self::fingerprint($plan));
        $record = ['owner' => $owner, 'actor_uid' => (int)$mybb->user['uid'], 'plan' => $plan];
        $archive = new AF_Config_Store($db, self::ARCHIVE, 1, static fn(array $data): array => $data);
        if (($archive->create($id, $record)['status'] ?? '') !== 'saved') {
            throw new RuntimeException('Исходная копия уже существует или её запись не подтверждена.');
        }
        return $id;
    }

    public static function readArchive(string $owner, string $id, string $permission = 'index'): array
    {
        global $db;
        if (!self::allowed($permission) || !preg_match('/\A[a-f0-9]{64}\z/D', $id)) {
            throw new RuntimeException('Архив недоступен.');
        }
        $store = new AF_Config_Store($db, self::ARCHIVE, 1, static fn(array $record): array => $record);
        $record = $store->read($id, [], true);
        if ($record['source'] !== 'current' || ($record['data']['owner'] ?? '') !== $owner
            || !is_array($record['data']['plan'] ?? null)
            || !hash_equals($id, hash('sha256', $owner . "\0" . self::fingerprint($record['data']['plan'])))) {
            throw new RuntimeException('Запись архива не найдена у этого владельца.');
        }
        return $record['data'];
    }

    public static function esc(string $value): string
    {
        return htmlspecialchars_uni($value);
    }

    public static function preview(array $data): string
    {
        return '<pre>' . self::esc(json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
    }

    public static function hasForeignKeysTo(string $table): bool
    {
        $qualified = self::table($table);
        return (bool)self::rows("SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
            WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='{$qualified}' LIMIT 1");
    }
}
