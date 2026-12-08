<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_GuardStorage
{
    private const TABLE = 'af_age_guard_state';
    private const LIMIT = 49152;

    private mysqli $connection;
    private string $table;
    private string $lock;

    public function __construct()
    {
        global $db;

        $connection = $db->write_link ?? $db->read_link ?? null;
        if (!$connection instanceof mysqli || !defined('TABLE_PREFIX')
            || !preg_match('/\A[A-Za-z0-9_]*\z/D', TABLE_PREFIX)
            || strlen(TABLE_PREFIX.self::TABLE) > 64) {
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        $this->connection = $connection;
        $this->table = TABLE_PREFIX.self::TABLE;
        $this->lock = hash('sha256', (string)$this->query('SELECT DATABASE()')->fetch_row()[0].':'.$this->table);
    }

    private function query(string $sql, array $parameters = []): mysqli_result|bool
    {
        try {
            $result = @$this->connection->execute_query($sql, $parameters);
        } catch (Throwable) {
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        if ($result === false) {
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        return $result;
    }

    private function readRow(int $id): ?array
    {
        try {
            $result = @$this->connection->execute_query("SELECT state_json FROM `{$this->table}` WHERE id = ?", [$id]);
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() === 1146) {
                return null;
            }
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        if ($result === false) {
            if ($this->connection->errno === 1146) {
                return null;
            }
            throw new RuntimeException('STORAGE_UNAVAILABLE');
        }
        $row = $result->fetch_row();
        if ($row === null) {
            return null;
        }
        if (strlen($row[0]) > self::LIMIT) {
            throw new RuntimeException('STORAGE_INVALID');
        }
        $record = json_decode($row[0], true, 24);
        if (!is_array($record)) {
            throw new RuntimeException('STORAGE_INVALID');
        }
        return $record;
    }

    public function readPlacement(): ?array
    {
        return $this->readRow(2);
    }

    public function read(): ?array
    {
        $record = $this->readRow(1);
        if ($record === null) {
            return null;
        }
        if (!is_int($record['version'] ?? null)
            || !is_string($record['instance'] ?? null) || !is_string($record['id'] ?? null)
            || !is_string($record['revision'] ?? null) || !is_string($record['reason'] ?? null)
            || !in_array($record['status'] ?? null, ['INCOMPLETE', 'BLOCKED', 'VERIFIED'], true)
            || !in_array($record['cleanup'] ?? null, ['PENDING', 'COMPLETE'], true)
            || !is_array($record['objects'] ?? null) || !is_array($record['context'] ?? null)
            || !is_array($record['results'] ?? null) || !is_array($record['evidence']['routes'] ?? null)
            || !is_int($record['started'] ?? null) || !is_int($record['expires'] ?? null)) {
            throw new RuntimeException('STORAGE_INVALID');
        }
        return $record;
    }

    public function locked(callable $operation): array
    {
        if ((int)$this->query('SELECT GET_LOCK(?, 0)', [$this->lock])->fetch_row()[0] !== 1) {
            throw new RuntimeException('GUARD_BUSY');
        }
        try {
            return $operation($this->read());
        } finally {
            $this->query('SELECT RELEASE_LOCK(?)', [$this->lock]);
        }
    }

    public function initialize(): void
    {
        $this->query("CREATE TABLE IF NOT EXISTS `{$this->table}` (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            state_json MEDIUMTEXT NOT NULL
        ) ENGINE=InnoDB");
    }

    public function save(array $record): void
    {
        $this->saveRow(1, $record);
    }

    public function savePlacement(array $record): void
    {
        $this->saveRow(2, $record);
    }

    public function readMaintenance(): ?array
    {
        return $this->readRow(3);
    }

    public function saveMaintenance(array $record): void
    {
        $this->saveRow(3, $record);
    }

    public function readReleasePolicy(): ?array
    {
        return $this->readRow(4);
    }

    public function saveReleasePolicy(array $policy): void
    {
        $this->saveRow(4, $policy);
    }

    public function readProductionPolicy(): ?array
    {
        return $this->readRow(7);
    }

    public function saveProductionPolicy(array $policy): void
    {
        $this->saveRow(7, $policy);
    }

    public function readTrustRefresh(): ?array
    {
        return $this->readRow(8);
    }

    public function saveTrustRefresh(array $attempt): void
    {
        $this->saveRow(8, $attempt);
    }

    public function readPortableSlot(): ?array
    {
        return $this->readRow(5);
    }

    public function savePortableSlot(array $slot): void
    {
        $this->saveRow(5, $slot);
    }

    public function readFirstRun(): ?array
    {
        return $this->readRow(6);
    }

    public function saveFirstRun(array $result): void
    {
        $this->saveRow(6, $result);
    }

    public function readInstallation(): ?array
    {
        return $this->readRow(9);
    }

    public function saveInstallation(array $operation): void
    {
        $this->saveRow(9, $operation);
    }

    public function installationPending(): bool
    {
        $record = $this->readInstallation();
        return $record !== null && !in_array($record['stage'] ?? null, ['INSTALLED', 'CANCELLED', 'REMOVED'], true);
    }

    public function installationBlocksLaunch(): bool
    {
        $record = $this->readInstallation();
        if ($record === null || in_array($record['stage'] ?? null, ['INSTALLED', 'CANCELLED', 'REMOVED'], true)) {
            return false;
        }
        return ($record['instance'] ?? null) !== AF_AGE_Configuration::instanceId()
            || ($record['kind'] ?? null) !== 'update'
            || !in_array($record['stage'] ?? null, ['RESERVED', 'ACQUIRING', 'STAGED', 'VERIFIED', 'PLACING', 'PLACED'], true);
    }

    public function readUpdateCheck(): ?array
    {
        return $this->readRow(11);
    }

    public function saveUpdateCheck(array $result): void
    {
        $this->saveRow(11, $result);
    }

    public function installationLock(callable $operation): array
    {
        $name = hash('sha256', $this->lock.':installer');
        if ((int)$this->query('SELECT GET_LOCK(?, 0)', [$name])->fetch_row()[0] !== 1) {
            throw new RuntimeException('INSTALL_BUSY');
        }
        try {
            return $operation();
        } finally {
            $this->query('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    public function readManagement(): array
    {
        $record = $this->readRow(10);
        if ($record === null) {
            return ['journal' => null, 'history' => []];
        }
        if (!array_key_exists('journal', $record) || ($record['journal'] !== null && !is_array($record['journal']))
            || !is_array($record['history'] ?? null)) {
            throw new RuntimeException('MANAGEMENT_RECOVERY');
        }
        return $record;
    }

    public function saveManagement(array $record): void
    {
        $this->saveRow(10, $record);
    }

    public function managementPending(): bool
    {
        return $this->readManagement()['journal'] !== null;
    }

    private function saveRow(int $id, array $record): void
    {
        $state = json_encode($record, JSON_THROW_ON_ERROR);
        if (strlen($state) > self::LIMIT) {
            throw new RuntimeException('STORAGE_INVALID');
        }
        $this->query("INSERT INTO `{$this->table}` (id, state_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE state_json = ?",
            [$id, $state, $state]);
    }
}
