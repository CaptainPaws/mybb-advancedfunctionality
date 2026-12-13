<?php
if (!defined('IN_MYBB')) die('No direct access');

/** A collection in an addon's own table. One row is one independently editable object. */
final class AF_Config_Store
{
    private const MAX_BYTES = 262144;
    private const ARCHIVE = 'af_config_legacy_archive';
    private static array $reads = [];

    private string $table;
    private Closure $validate;

    /** The validator returns a normalized array or throws InvalidArgumentException. */
    public function __construct(
        private object $db,
        string $table,
        private int $version,
        callable $validate,
    ) {
        $this->table = self::qualifiedTable($db, $table);
        if ($version < 1) throw new InvalidArgumentException('Invalid AF configuration schema version.');
        $this->validate = Closure::fromCallable($validate);
    }

    public static function install(object $db, string $table): void
    {
        $qualified = self::qualifiedTable($db, $table);
        $options = match ($db->type) {
            'mysql', 'mysqli' => ' ENGINE=InnoDB '.$db->build_create_table_collation(),
            'pgsql', 'sqlite' => '',
            default => throw new RuntimeException('Unsupported AF configuration database driver.'),
        };
        self::query($db, "CREATE TABLE IF NOT EXISTS {$qualified} (
            record_id VARCHAR(64) NOT NULL PRIMARY KEY,
            schema_version INTEGER NOT NULL,
            revision CHAR(32) NOT NULL,
            payload ".($options === '' ? 'TEXT' : 'MEDIUMTEXT')." NOT NULL,
            previous_version INTEGER NULL,
            previous_payload ".($options === '' ? 'TEXT' : 'MEDIUMTEXT')." NULL,
            deleted INTEGER NOT NULL,
            updated_at BIGINT NOT NULL
        ){$options}");
    }

    /** Installation and activation keep the archive available without touching legacy settings. */
    public static function installArchive(object $db): void
    {
        self::install($db, self::ARCHIVE);
    }

    private static function qualifiedTable(object $db, string $table): string
    {
        $qualified = $db->table_prefix.$table;
        if (!preg_match('/\Aaf_[a-z0-9_]{1,47}\z/D', $table)
            || !preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]{0,62}\z/D', $qualified)) {
            throw new InvalidArgumentException('Invalid AF configuration table identifier.');
        }
        return $qualified;
    }

    private static function query(object $db, string $sql): mixed
    {
        // Use the writer to keep confirmation independent of replica lag.
        try {
            $result = $db->write_query($sql, 1);
            if ($result !== false && $result !== null) return $result;
        } catch (Throwable) {
            // Driver exceptions can include the entire query and its payload.
        }
        throw new RuntimeException('AF configuration database operation failed.');
    }

    private function cacheKey(string $id): string
    {
        return spl_object_id($this->db).':'.$this->table.':'.$id;
    }

    private function row(string $id, bool $fresh): ?array
    {
        $key = $this->cacheKey($id);
        if (!$fresh && array_key_exists($key, self::$reads)) return self::$reads[$key];
        $quoted = $this->quote($id);
        $result = self::query($this->db, "SELECT * FROM {$this->table} WHERE record_id={$quoted}");
        return self::$reads[$key] = ($this->db->fetch_array($result) ?: null);
    }

    private static function checkId(string $id): void
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid AF configuration record ID.');
        }
    }

    private function quote(string $value): string
    {
        return "'".$this->db->escape_string($value)."'";
    }

    private function encode(array $data): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES, 64);
        if (strlen($json) > self::MAX_BYTES) throw new InvalidArgumentException('AF configuration payload is too large.');
        return $json;
    }

    private function decode(string $raw, int $version): array
    {
        if ($version < 1 || $version > $this->version || strlen($raw) > self::MAX_BYTES) {
            throw new UnexpectedValueException('Unsupported AF configuration payload.');
        }
        $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new UnexpectedValueException('Invalid AF configuration payload.');
        return ($this->validate)($data, $version);
    }

    /**
     * Returns data, source (current/previous/default), reason, and current row metadata.
     * The supplied default must be a valid component-owned configuration.
     */
    public function read(string $id, array $default, bool $fresh = false): array
    {
        self::checkId($id);
        try {
            $row = $this->row($id, $fresh);
        } catch (Throwable) {
            return ['data'=>$default, 'source'=>'default', 'reason'=>'database_unavailable', 'revision'=>null, 'version'=>null, 'updated_at'=>null];
        }

        $metadata = [
            'revision'=>$row['revision'] ?? null,
            'version'=>$row === null ? null : (int)$row['schema_version'],
            'updated_at'=>$row === null ? null : (int)$row['updated_at'],
        ];
        if ($row === null || (int)$row['deleted'] === 1) {
            return ['data'=>$default, 'source'=>'default', 'reason'=>$row === null ? 'not_found' : 'deleted'] + $metadata;
        }
        try {
            $data = $this->decode($row['payload'], $metadata['version']);
            return ['data'=>$data, 'source'=>'current', 'reason'=>null] + $metadata;
        } catch (Throwable) {
            if ($row['previous_payload'] !== null) {
                try {
                    $data = $this->decode($row['previous_payload'], (int)$row['previous_version']);
                    return ['data'=>$data, 'source'=>'previous', 'reason'=>'invalid_current'] + $metadata;
                } catch (Throwable) {
                    return ['data'=>$default, 'source'=>'default', 'reason'=>'invalid_current_and_previous'] + $metadata;
                }
            }
            return ['data'=>$default, 'source'=>'default', 'reason'=>'invalid_current'] + $metadata;
        }
    }

    /** Read the validated predecessor and matching current revision for guarded restore. */
    public function previous(string $id): ?array
    {
        self::checkId($id);
        $row = $this->row($id, true);
        if (!$row || $row['previous_payload'] === null || (int)$row['deleted'] === 1) return null;
        try {
            return ['data'=>$this->decode($row['previous_payload'], (int)$row['previous_version']),
                'revision'=>$row['revision']];
        } catch (Throwable) {
            return null;
        }
    }

    /** Enumerate IDs in one query and prime the request cache for validator-backed reads. */
    public function ids(): array
    {
        $result = self::query($this->db, "SELECT * FROM {$this->table} WHERE deleted=0 ORDER BY record_id");
        $ids = [];
        while ($row = $this->db->fetch_array($result)) {
            $id = $row['record_id'];
            self::$reads[$this->cacheKey($id)] = $row;
            $ids[] = $id;
        }
        return $ids;
    }

    public function create(string $id, array $data): array
    {
        return $this->mutate($id, $data, null);
    }

    public function update(string $id, array $data, string $revision): array
    {
        return $this->mutate($id, $data, $revision);
    }

    public function delete(string $id, string $revision): array
    {
        return $this->mutate($id, null, $revision);
    }

    /** A verified atomic row transition; null payload is an explicit logical deletion. */
    private function mutate(string $id, ?array $data, ?string $expected): array
    {
        self::checkId($id);
        if ($expected !== null && !preg_match('/\A[a-f0-9]{32}\z/D', $expected)) {
            return ['status'=>'invalid_revision'];
        }
        try {
            $payload = $data === null ? '[]' : $this->encode(($this->validate)($data, $this->version));
        } catch (InvalidArgumentException | JsonException) {
            return ['status'=>'invalid_data'];
        }
        try {
            $current = $this->row($id, true);
        } catch (RuntimeException) {
            return ['status'=>'database_error'];
        }
        if (($current['revision'] ?? null) !== $expected || ($current && (int)$current['deleted'] === 1)) {
            return ['status'=>'conflict'];
        }

        if ($current) {
            try {
                $this->decode($current['payload'], (int)$current['schema_version']);
            } catch (Throwable) {
                return ['status'=>'invalid_current'];
            }
            if ($data !== null && $payload === $current['payload'] && $this->version === (int)$current['schema_version']) {
                return ['status'=>'unchanged', 'revision'=>$expected];
            }
        }
        $revision = bin2hex(random_bytes(16));
        $quotedId = $this->quote($id);
        $quotedPayload = $this->quote($payload);
        $now = time();
        $deleted = $data === null ? 1 : 0;
        if ($current === null) {
            $sql = "INSERT INTO {$this->table} (record_id, schema_version, revision, payload, deleted, updated_at)
                VALUES ({$quotedId}, {$this->version}, '{$revision}', {$quotedPayload}, 0, {$now})";
        } else {
            $previous = $this->quote($current['payload']);
            $previousVersion = (int)$current['schema_version'];
            $sql = "UPDATE {$this->table} SET schema_version={$this->version}, revision='{$revision}', payload={$quotedPayload},
                previous_version={$previousVersion}, previous_payload={$previous}, deleted={$deleted}, updated_at={$now}
                WHERE record_id={$quotedId} AND revision='{$expected}' AND deleted=0";
        }

        $writeFailed = false;
        $affected = null;
        unset(self::$reads[$this->cacheKey($id)]);
        try {
            $written = self::query($this->db, $sql);
            $affected = $this->db->affected_rows($written);
        } catch (RuntimeException) {
            $writeFailed = true;
        }
        try {
            $observed = $this->row($id, true);
        } catch (RuntimeException) {
            return ['status'=>'unconfirmed'];
        }
        if ($observed && $observed['revision'] === $revision) {
            return $observed['payload'] === $payload && (int)$observed['schema_version'] === $this->version
                && (int)$observed['deleted'] === $deleted && (int)$observed['updated_at'] === $now
                && ($observed['previous_payload'] ?? null) === ($current['payload'] ?? null)
                && (int)$observed['previous_version'] === (int)($current['schema_version'] ?? 0)
                ? ['status'=>'saved', 'revision'=>$revision] : ['status'=>'unconfirmed'];
        }
        if ($affected > 0) return ['status'=>'unconfirmed'];
        if (($observed['revision'] ?? null) !== $expected) return ['status'=>'conflict'];
        return ['status'=>$writeFailed ? 'database_error' : 'unconfirmed'];
    }

    /**
     * Copy one legacy setting to stable record IDs. The owning migration performs cutover.
     * Mapper receives exact source bytes and returns an ID => configuration map.
     */
    public function importLegacy(string $setting, callable $map): array
    {
        if (!preg_match('/\Aaf_[a-z0-9_]{1,59}\z/D', $setting)) {
            throw new InvalidArgumentException('Invalid legacy AF setting name.');
        }
        try {
            $quoted = $this->quote($setting);
            $table = $this->db->table_prefix.'settings';
            $result = self::query($this->db, "SELECT value FROM {$table} WHERE name={$quoted} LIMIT 2");
            $row = $this->db->fetch_array($result);
            if (!$row) return ['status'=>'source_missing'];
            if ($this->db->fetch_array($result)) return ['status'=>'duplicate_source'];

            $raw = (string)$row['value'];
            $digest = hash('sha256', $raw);
            $archiveId = hash('sha256', $setting."\0".$raw);
            $archive = self::archive($this->db);
            $snapshot = ['setting'=>$setting, 'sha256'=>$digest, 'base64'=>base64_encode($raw)];
            $archive->create($archiveId, $snapshot);
            $saved = $archive->read($archiveId, [], true);
            if ($saved['source'] !== 'current' || $saved['data'] !== $snapshot) return ['status'=>'archive_unconfirmed'];

            $records = $map($raw);
            if (!is_array($records)) return ['status'=>'invalid_legacy', 'archive_id'=>$archiveId];
            // Validate every item before the first destination write.
            foreach ($records as $id => $data) {
                if (!is_array($data)) return ['status'=>'invalid_legacy', 'archive_id'=>$archiveId];
                self::checkId((string)$id);
                $records[$id] = ($this->validate)($data, $this->version);
                $this->encode($records[$id]);
            }
            $result = $this->copyRecords($records);
            if ($result['status'] !== 'copied') return $result + ['archive_id'=>$archiveId];
            return ['status'=>'copied', 'archive_id'=>$archiveId, 'source_sha256'=>$digest, 'count'=>count($records)];
        } catch (InvalidArgumentException | JsonException) {
            return ['status'=>'invalid_legacy', 'archive_id'=>$archiveId ?? null];
        } catch (RuntimeException) {
            return ['status'=>'database_error', 'archive_id'=>$archiveId ?? null];
        }
    }

    /** Read a verified archive in the owning admin migration or rollback action. */
    public static function legacyBackup(object $db, string $archiveId): array
    {
        return self::archive($db)->read($archiveId, [], true);
    }

    private static function archive(object $db): self
    {
        return new self($db, self::ARCHIVE, 1, static function (array $data): array {
            $bytes = is_string($data['base64'] ?? null) ? base64_decode($data['base64'], true) : false;
            if ($bytes === false || !is_string($data['setting'] ?? null)
                || ($data['sha256'] ?? null) !== hash('sha256', $bytes)) {
                throw new InvalidArgumentException('Invalid AF legacy archive.');
            }
            return $data;
        });
    }

    /** Run a batch on the writer. Throw from the callback to roll it back. */
    public function transaction(callable $apply): mixed
    {
        self::query($this->db, in_array($this->db->type, ['mysql', 'mysqli'], true) ? 'START TRANSACTION' : 'BEGIN');
        $committed = false;
        try {
            $result = $apply();
            self::query($this->db, 'COMMIT');
            $committed = true;
            return $result;
        } finally {
            if (!$committed) {
                $prefix = spl_object_id($this->db).':';
                foreach (array_keys(self::$reads) as $key) {
                    if (str_starts_with($key, $prefix)) unset(self::$reads[$key]);
                }
                self::query($this->db, 'ROLLBACK');
            }
        }
    }

    private function copyRecords(array $records): array
    {
        self::query($this->db, in_array($this->db->type, ['mysql', 'mysqli'], true) ? 'START TRANSACTION' : 'BEGIN');
        $committed = false;
        try {
            foreach ($records as $id => $data) {
                $id = (string)$id;
                $before = $this->read($id, [], true);
                if ($before['reason'] === 'not_found') {
                    $this->create($id, $data);
                }
                $after = $this->read($id, [], true);
                if ($after['source'] !== 'current' || $after['data'] !== $data) {
                    return ['status'=>'destination_unconfirmed', 'record_id'=>$id];
                }
            }
            self::query($this->db, 'COMMIT');
            $committed = true;
            return ['status'=>'copied'];
        } finally {
            foreach (array_keys($records) as $id) unset(self::$reads[$this->cacheKey((string)$id)]);
            if (!$committed) self::query($this->db, 'ROLLBACK');
        }
    }
}
