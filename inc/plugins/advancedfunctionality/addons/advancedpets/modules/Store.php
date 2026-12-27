<?php

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Schema.php';

final class AF_Pets_Store
{
    private mysqli $connection;
    private string $prefix;

    public function __construct(object $db)
    {
        $this->prefix = (string)TABLE_PREFIX;
        if (PHP_INT_SIZE !== 8 || !preg_match('/^[a-zA-Z0-9_]{0,30}$/D', $this->prefix) || !(($db->write_link ?? null) instanceof mysqli)) {
            throw new RuntimeException('PETS_STORAGE_UNAVAILABLE');
        }
        $this->connection = $db->write_link;
    }

    public function table(string $name): string
    {
        return $this->prefix.$name;
    }

    public function install(): bool
    {
        $schema = af_pets_schema_v1();
        $this->execute('CREATE TABLE IF NOT EXISTS '.$this->table('af_pets_schema').'
            (id TINYINT UNSIGNED PRIMARY KEY, version INT UNSIGNED NOT NULL) ENGINE=InnoDB');
        $version = $this->rows('SELECT version FROM '.$this->table('af_pets_schema').' WHERE id=1')[0]['version'] ?? null;
        if ($version === null) {
            foreach ($schema as $name => $declaration) {
                $this->execute('CREATE TABLE IF NOT EXISTS '.$this->table($name)." ({$declaration}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            $this->assertTables();
            $this->assertUniqueKeys();
            $this->execute('INSERT IGNORE INTO '.$this->table('af_pets_schema').'(id,version) VALUES (1,1)');
        } else {
            $this->assertReady();
            $this->assertUniqueKeys();
        }
        return true;
    }

    private function assertTables(): void
    {
        $names = array_merge(['af_pets_schema'], array_keys(af_pets_schema_v1()));
        $sql = 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\'
            AND TABLE_NAME IN ('.implode(',', array_fill(0, count($names), '?')).')';
        if (count($this->rows($sql, array_map([$this,'table'], $names))) !== count($names)) {
            throw new RuntimeException('PETS_SCHEMA_INCOMPLETE');
        }
    }

    private function assertUniqueKeys(): void
    {
        $required = [
            'af_pets_schema'=>['PRIMARY'=>'id'],
            'af_pets_instances'=>['PRIMARY'=>'pet_id','grant_source'=>'source_system,source_event,grant_index'],
            'af_pets_operations'=>['PRIMARY'=>'operation_key'],
            'af_pets_battle'=>['PRIMARY'=>'pet_id','character_slot'=>'character_key','operation_identity'=>'operation_key'],
            'af_pets_recall'=>['PRIMARY'=>'pet_id,encounter_id'],
        ];
        foreach ($required as $table=>$indexes) {
            $rows = $this->rows('SELECT INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS index_columns
                FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0
                AND SUB_PART IS NULL GROUP BY INDEX_NAME',[$this->table($table)]);
            $actual = array_column($rows,'index_columns','INDEX_NAME');
            if (array_diff_assoc($indexes,$actual)) throw new RuntimeException('PETS_SCHEMA_INCOMPLETE');
        }
    }

    public function assertReady(): void
    {
        $this->assertTables();
        $version = $this->rows('SELECT version FROM '.$this->table('af_pets_schema').' WHERE id=1')[0]['version'] ?? 0;
        if ((int)$version !== 1) throw new RuntimeException('PETS_SCHEMA_UNSUPPORTED');
    }

    /** A battle command participates in the authoritative ACS transaction. */
    public function assertBattleTransaction(): void
    {
        require_once __DIR__.'/../../advancedcombatsystem/modules/Infrastructure/TransactionManager.php';
        AF_ACS_TransactionManager::assertOwnedConnection($this->connection);
    }

    public function transaction(callable $work): mixed
    {
        if ($this->connection->character_set_name() !== 'utf8mb4'
            || (int)$this->rows('SELECT @@autocommit AS enabled')[0]['enabled'] !== 1) {
            throw new RuntimeException('PETS_WRITER_UNAVAILABLE');
        }
        // SET TRANSACTION fails inside an ambient transaction without committing it.
        $this->execute('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        if (!$this->connection->begin_transaction()) throw new RuntimeException('PETS_WRITER_UNAVAILABLE');
        $committing = false;
        try {
            $result = $work();
            $committing = true;
            if (!$this->connection->commit()) throw new RuntimeException('PETS_RESULT_UNKNOWN');
            return $result;
        } catch (Throwable $error) {
            if ($committing || !$this->connection->rollback()) throw new RuntimeException('PETS_RESULT_UNKNOWN', 0, $error);
            throw $error;
        }
    }

    public function rows(string $sql, array $values = []): array
    {
        $stmt = $this->statement($sql, $values);
        try {
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {
            $stmt->close();
        }
    }

    public function execute(string $sql, array $values = [], bool $insertId = false): int
    {
        $stmt = $this->statement($sql, $values);
        try {
            return (int)($insertId ? $stmt->insert_id : $stmt->affected_rows);
        } finally {
            $stmt->close();
        }
    }

    private function statement(string $sql, array $values): mysqli_stmt
    {
        $stmt = $this->connection->prepare($sql);
        if (!$stmt) throw new RuntimeException('PETS_STORAGE_UNAVAILABLE');
        try {
            if (($values && !$stmt->bind_param(str_repeat('s', count($values)), ...$values)) || !$stmt->execute()) {
                throw new RuntimeException('PETS_STORAGE_UNAVAILABLE', $stmt->errno);
            }
            return $stmt;
        } catch (Throwable $error) {
            $stmt->close();
            throw $error;
        }
    }
}
