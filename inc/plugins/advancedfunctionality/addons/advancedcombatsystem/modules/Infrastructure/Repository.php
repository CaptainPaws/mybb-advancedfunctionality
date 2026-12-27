<?php

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Domain/GameplayPolicy.php';
require_once __DIR__.'/TransactionManager.php';
require_once __DIR__.'/SummonPersistence.php';
require_once __DIR__.'/ObjectPersistence.php';
require_once __DIR__.'/CooperationPersistence.php';
require_once __DIR__.'/SpatialPersistence.php';
require_once __DIR__.'/CoverPersistence.php';
require_once __DIR__.'/AwarenessPersistence.php';
require_once __DIR__.'/SpawnPersistence.php';
require_once __DIR__.'/EpisodeModePersistence.php';
require_once __DIR__.'/IndividualAPPersistence.php';
require_once __DIR__.'/SessionEnergyPersistence.php';
require_once __DIR__.'/PermanentPetPersistence.php';

/** Internal persistence API. No endpoint; authorization belongs to callers. */
class AF_ACS_Repository
{
    use AF_ACS_CoverPersistence, AF_ACS_SpatialPersistence, AF_ACS_CooperationPersistence, AF_ACS_SummonPersistence, AF_ACS_ObjectPersistence, AF_ACS_AwarenessPersistence, AF_ACS_SpawnPersistence;
    use AF_ACS_EpisodeModePersistence, AF_ACS_IndividualAPPersistence, AF_ACS_SessionEnergyPersistence;
    use AF_ACS_PermanentPetPersistence;
    protected mysqli $connection;
    protected AF_ACS_TransactionManager $transactions;
    protected string $prefix;

    public function __construct(object $database)
    {
        $link = $database instanceof mysqli ? $database : ($database->write_link ?? null);
        if (!$link instanceof mysqli || PHP_INT_SIZE !== 8 || !function_exists('mysqli_stmt_get_result')) {
            throw new RuntimeException('ACS_MYSQLI_64BIT_REQUIRED');
        }
        $this->connection = $link;
        $this->prefix = (string)TABLE_PREFIX;
        if (!preg_match('/\A[A-Za-z0-9_]*\z/D', $this->prefix) || strlen($this->prefix.'af_acs_schema_migrations') > 64) {
            throw new RuntimeException('ACS_INVALID_TABLE_PREFIX');
        }
        $databaseName = $this->sql('SELECT DATABASE() AS db')['rows'][0]['db'] ?? null;
        if (!is_string($databaseName) || $databaseName === '') {
            throw new RuntimeException('ACS_DB_SCHEMA_NOT_SELECTED');
        }
        $this->transactions = new AF_ACS_TransactionManager($link, 'acs:'.substr(hash('sha256', $databaseName.':'.$this->prefix), 0, 56));
    }

    public function assertReadConnection(object $database): void
    {
        $link=$database instanceof mysqli?$database:($database->write_link??null);
        if ($link!==$this->connection) throw new RuntimeException('ACS_AUTHORITATIVE_CONNECTION_REQUIRED');
    }

    /** Run a cross-addon read on the same connection with ACS session settings. */
    public function withReadConnection(object $database, callable $read): mixed
    {
        $this->assertReadConnection($database);
        return AF_ACS_TransactionManager::databaseSettings($this->connection, $read);
    }

    protected function table(string $name): string
    {
        if (!in_array($name, ['session_energy', 'individual_ap', 'statistics', 'statistics_consumers', 'statistics_receipts', 'archive_policies', 'achievement_progress', 'achievement_events', 'correction_reviews', 'rewards', 'loot_claims', 'loot_pools', 'loot_entries', 'encounter_resolutions', 'pre_round_commitments', 'prepared_actions', 'prepared_executions', 'schema_migrations', 'sessions', 'session_roles', 'snapshots', 'operations', 'events', 'event_details', 'diagnostics', 'control_groups', 'entities', 'entity_states', 'resources', 'controllers', 'encounters', 'sides', 'side_relationships', 'participants', 'rounds', 'turns', 'entity_turns', 'cooldowns', 'drafts', 'sealed_actions', 'rolls', 'submissions', 'publication_audit', 'post_links', 'combat_results', 'combat_receipts', 'outbox', 'effects', 'reactions', 'barrier_pools', 'barrier_targets', 'equipment', 'custody', 'delegations', 'objects', 'awareness', 'objectives', 'contributions', 'cover_assignments', 'zones', 'zone_connections', 'positions', 'engagements'], true)) {
            throw new RuntimeException('ACS_UNKNOWN_TABLE');
        }
        return '`'.$this->prefix.'af_acs_'.$name.'`';
    }

    /** SQL templates are developer-owned; every data value is bound as text. */
    protected function sql(string $sql, array $parameters = []): array
    {
        return AF_ACS_TransactionManager::databaseSettings($this->connection, fn() => $this->statement($sql, $parameters));
    }

    private function statement(string $sql, array $parameters): array
    {
        $statement = null;
        try {
            $statement = $this->connection->prepare($sql);
            if (!$statement) { throw new RuntimeException('ACS_DATABASE_ERROR', $this->connection->errno); }
            if ($parameters) {
                $parameters = array_map(static fn($v) => $v === null ? null : (string)$v, $parameters);
                if (!$statement->bind_param(str_repeat('s', count($parameters)), ...$parameters)) {
                    throw new RuntimeException('ACS_DATABASE_ERROR', $statement->errno);
                }
            }
            if (!$statement->execute()) { throw new RuntimeException('ACS_DATABASE_ERROR', $statement->errno); }
            $result = $statement->get_result();
            if ($result === false && $statement->field_count > 0) {
                throw new RuntimeException('ACS_DATABASE_ERROR', $statement->errno);
            }
            return ['rows' => $result ? $result->fetch_all(MYSQLI_ASSOC) : [], 'affected' => $statement->affected_rows, 'id' => (string)$statement->insert_id];
        } catch (mysqli_sql_exception $error) {
            // No query, connection information or data in public exceptions.
            throw new RuntimeException('ACS_DATABASE_ERROR', (int)$error->getCode());
        } finally {
            if ($statement) { $statement->close(); }
        }
    }

    protected function writable(): void
    {
        if (!af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])) {
            throw new RuntimeException('ACS_DISABLED');
        }
        require_once __DIR__.'/../Administration/Migrations.php';
        (new AF_ACS_Migrations($this->connection))->assertWritableSchema();
    }

    /** Conservative session-wide barrier until publication dependencies can be narrowed safely. */
    protected function assertNoPendingPublication(string $sid): void
    {
        if ($this->sql('SELECT submission_id FROM '.$this->table('submissions')." WHERE session_id=? AND status NOT IN ('committed','rejected') LIMIT 1", [$sid])['rows']) {
            throw new RuntimeException('ACS_PUBLICATION_UNRESOLVED');
        }
    }

    /** Current sheet ownership is an authority check, independent of the retained build. */
    public function assertEpisodeCharacterOwner(array $entity, bool $lock = false): void
    {
        if ($entity['kind'] !== 'character') return;
        if (!af_is_addon_enabled('charactersheets')) throw new RuntimeException('ACS_RULESET_CAPABILITY');
        $sheet=$this->sql('SELECT uid FROM `'.$this->prefix.'af_cs_sheets` WHERE id=?'.($lock ? ' FOR SHARE' : ''),
            [self::integer($entity['sheet_id'])])['rows'][0]??null;
        if (!$sheet || (string)$sheet['uid']!==(string)$entity['owner_uid']) {
            throw new RuntimeException('ACS_COMBAT_CONTROL_DENIED');
        }
    }

    /** Item actions are fenced per session; unrelated non-item mechanics do not acquire an Inventory dependency. */
    public function assertInventorySettled(string $sid,?array $items=null): void
    {
        if ($items===[]) return;
        $filter='';$args=$items===null?[$sid]:[];
        if ($items!==null) {$filter=" AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.payload.item_id')) IN (".implode(',',array_fill(0,count($items),'?')).')';array_push($args,...$items);}
        if ($this->sql('SELECT operation_key FROM '.$this->table('operations')." WHERE external_system='advancedinventory' ".($items===null?' AND session_id=?':'')." AND status IN ('prepared','recovery_required')".$filter.' LIMIT 1',$args)['rows']) throw new RuntimeException('ACS_INVENTORY_RECOVERY_REQUIRED');
    }

    public function assertCurrentEquipmentOwners(array $owners, bool $lock = false): void
    {
        if (!$owners) return;
        if (!af_is_addon_enabled('advancedinventory')) throw new RuntimeException('ACS_INVENTORY_UNAVAILABLE');
        ksort($owners,SORT_STRING);
        $ids=array_keys($owners);
        $owned=array_column($this->sql('SELECT id,uid,qty FROM `'.$this->prefix.'af_advinv_items` WHERE id IN ('
            .implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'.($lock?' FOR SHARE':''),$ids)['rows'],null,'id');
        foreach ($owners as $id=>$owner) {
            if (!isset($owned[$id]) || (string)$owned[$id]['uid']!==(string)$owner || (int)$owned[$id]['qty']<1) {
                throw new RuntimeException('ACS_ITEM_DEPENDENCY_CONFLICT');
            }
        }
    }

    /** A new owner-verified pin after a partial transfer is valid; an older kit is not. */
    public function assertInventoryEquipment(string $sid,array $pins,bool $currentOwnership=false): void
    {
        $ids=array_map('strval',array_keys($pins));$this->assertInventorySettled($sid,$ids);if (!$ids) return;
        if ($currentOwnership) $this->assertCurrentEquipmentOwners(array_map(static fn(array $pin)=>$pin['owner_uid'],$pins));
        require_once __DIR__.'/../Domain/InventoryReceipt.php';
        $rows=$this->sql('SELECT request_json,payload_hash,result_json FROM '.$this->table('operations')." WHERE external_system='advancedinventory' AND kind='inventory.transfer' AND status='committed' AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.payload.item_id')) IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY operation_key',$ids)['rows'];
        foreach ($rows as $row) {
            if (!hash_equals($row['payload_hash'],hash('sha256',$row['request_json']))) throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');
            $intent=json_decode($row['request_json'],true,64,JSON_THROW_ON_ERROR);$receipt=json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR)['owner_receipt']??[];AF_ACS_InventoryReceipt::verify($intent,$receipt);
            if ($receipt['status']!=='committed') throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');
            $pin=$pins[(string)$intent['payload']['item_id']];$after=null;
            foreach ($receipt['inventory_versions'] as $version) if ($version['uid']===$intent['payload']['from_uid']) $after=$version['after'];
            if ($after===null || (string)$pin['owner_uid']!==(string)$intent['payload']['from_uid'] || (int)$pin['inventory_version']<$after) throw new RuntimeException('ACS_ITEM_DEPENDENCY_CONFLICT');
        }
    }

    /** Exact decimal IDs/versions; callers never pass floats or overflowing ints. */
    public static function integer(mixed $value, string $maximum = '18446744073709551615', bool $zero = false): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/D', (string)$value)) {
            throw new InvalidArgumentException('ACS_INVALID_INTEGER');
        }
        $text = (string)$value;
        if ((!$zero && $text === '0') || strlen($text) > strlen($maximum) || (strlen($text) === strlen($maximum) && strcmp($text, $maximum) > 0)) {
            throw new InvalidArgumentException('ACS_INTEGER_RANGE');
        }
        return $text;
    }

    protected static function text(string $value, int $limit): string
    {
        if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit || str_contains($value, "\0")) {
            throw new InvalidArgumentException('ACS_INVALID_TEXT');
        }
        return $value;
    }

    protected static function key(string $value, int $limit = 191): string
    {
        // Binary-safe identity despite the schema's case-insensitive collation.
        if (!preg_match('/\A[a-z0-9][a-z0-9:_.-]*\z/D', $value) || strlen($value) > $limit) {
            throw new InvalidArgumentException('ACS_INVALID_KEY');
        }
        return $value;
    }

    public static function json(array $payload): string
    {
        self::integer($payload['schema_version'] ?? null, '2147483647');
        $visit = static function ($v, int $depth = 0) use (&$visit): void {
            if ($depth > 32 || is_object($v) || is_resource($v) || (is_float($v) && !is_finite($v))
                || (is_int($v) && ($v > 9007199254740991 || $v < -9007199254740991))) {
                throw new InvalidArgumentException('ACS_INVALID_JSON');
            }
            if (is_array($v)) { foreach ($v as $child) { $visit($child, $depth + 1); } }
        };
        $visit($payload);
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE);
        } finally { ini_set('serialize_precision', (string)$precision); }
        if (strlen($json) > 262144) { throw new InvalidArgumentException('ACS_JSON_TOO_LARGE'); }
        return $json;
    }


    /** Existing identity registry; callers own the audited transaction. */
    protected function insertEntityIdentity(array $e): string
    {
        return $this->sql('INSERT INTO '.$this->table('entities').' (session_id,control_group_id,kind,owner_uid,sheet_id,template_snapshot_id,source_entity_id,spawn_key,name,entity_version,definition_json) VALUES (?,?,?,?,?,?,?,?,?,1,?)',
            [$e['session_id'],$e['control_group_id'],$e['kind'],$e['owner_uid'],$e['sheet_id'],$e['template_snapshot_id'],$e['source_entity_id'],$e['spawn_key'],self::text($e['name'],191),self::json($e['definition'])])['id'];
    }

    /** Conservative creation counts: lifetime expiry/admission is not inferred here. */
    public function spawnCounts(string $sid,string $encounter): array
    {
        $counts=[];
        foreach($this->sql('SELECT source_entity_id,definition_json FROM '.$this->table('entities').' WHERE session_id=? AND spawn_key LIKE ?', [self::integer($sid),'spawn:%'])['rows'] as $row){
            $definition=json_decode($row['definition_json'],true,64,JSON_THROW_ON_ERROR);if(($definition['lifecycle']['status']??null)==='despawned')continue;
            $d=$definition['spawn']??throw new RuntimeException('ACS_SPAWN_IDENTITY_INVALID');
            if($d['encounter_id']!==$encounter)continue;
            $key=$d['spec']['template']['type'].':'.$d['spec']['template']['key'];
            foreach(['source:'.$row['source_entity_id'].':'.$key,'encounter:'.$key] as $k)$counts[$k]=($counts[$k]??0)+1;
        }
        ksort($counts);return $counts;
    }

    /** Caller must own the session transaction; insert-only, no historical mutator. */
    protected function insertSnapshot(?string $sessionId, array $source, array $payload): string
    {
        $json = self::json($payload);
        // Arithmetic/engine identifiers are explicit, never inferred on reload.
        self::text($payload['numeric_policy'] ?? '', 64);
        self::text($payload['engine_version'] ?? '', 64);
        $values = [$sessionId===null?null:self::integer($sessionId), self::key($source['source_system'] ?? '', 32), self::text($source['source_key'] ?? '', 191), self::key($source['contract_id'] ?? '', 96), self::text($source['contract_version'] ?? '', 64), $payload['schema_version'], hash('sha256', $json), $json, time()];
        return $this->sql('INSERT INTO '.$this->table('snapshots').' (session_id,source_system,source_key,contract_id,contract_version,schema_version,content_hash,payload_json,created_at) VALUES (?,?,?,?,?,?,?,?,?)', $values)['id'];
    }

    protected function lockSession(string $sessionId): array
    {
        $sessionId = self::integer($sessionId);
        $row = $this->sql('SELECT * FROM '.$this->table('sessions').' WHERE id=? FOR UPDATE', [$sessionId])['rows'][0] ?? null;
        if (!$row) { throw new RuntimeException('ACS_SESSION_NOT_FOUND'); }
        $this->assertEpisodeCombat((string)$row['tid']);
        self::integer($row['session_version']);
        self::integer($row['next_sequence']);
        return $row;
    }

    public function session(string $sessionId): ?array
    {
        return $this->sql('SELECT * FROM '.$this->table('sessions').' WHERE id=?', [self::integer($sessionId)])['rows'][0] ?? null;
    }

    /** Stage 1 accepts session-only audit events; future non-NULL links fail closed. */
    public function appendEvent(array $event, array $details, array $visibility): string
    {
        foreach (['encounter_id', 'event_sequence', 'source_entity_id', 'target_entity_id', 'submission_id'] as $future) {
            if (($event[$future] ?? null) !== null) { throw new RuntimeException('ACS_FUTURE_REFERENCE_UNAVAILABLE'); }
        }
        $sessionId = self::integer($event['session_id'] ?? null);
        $operation = self::key($event['operation_key'] ?? '');
        $type = self::key($event['event_type'] ?? '', 64);
        $engine = self::text($event['engine_version'] ?? '', 64);
        $actor = self::integer($event['actor_uid'] ?? null, '4294967295', true);
        $policy = self::text($details['numeric_policy'] ?? '', 64);
        $payload = self::json($details);
        $visibilityJson = self::json($visibility);
        if (isset($details['snapshot_refs']) && !is_array($details['snapshot_refs'])) { throw new InvalidArgumentException('ACS_INVALID_SNAPSHOT_REFS'); }
        $hash = hash('sha256', $payload."\n".$visibilityJson);
        return $this->transactions->run(function () use ($event, $sessionId, $operation, $type, $engine, $actor, $policy, $payload, $visibilityJson, $hash, $details) {
            $this->writable();
            $session = $this->lockSession($sessionId);
            foreach ($details['snapshot_refs'] ?? [] as $snapshotId) {
                $snapshot = $this->sql('SELECT session_id FROM '.$this->table('snapshots').' WHERE id=?', [self::integer($snapshotId)])['rows'][0] ?? null;
                if (!$snapshot || (string)$snapshot['session_id'] !== $sessionId) { throw new RuntimeException('ACS_SNAPSHOT_SCOPE'); }
            }
            $op = $this->sql('SELECT * FROM '.$this->table('operations').' WHERE operation_key=? FOR UPDATE', [$operation])['rows'][0] ?? null;
            if (!$op || (string)$op['session_id'] !== $sessionId || $op['encounter_id'] !== null) { throw new RuntimeException('ACS_OPERATION_SCOPE'); }
            // A confirmed operation is read via lookup; never applied again.
            if ($op['status'] !== 'prepared' || $op['external_system'] !== null) { throw new RuntimeException('ACS_OPERATION_ALREADY_RESOLVED'); }
            $refs = [];
            foreach (['parent_event_id', 'cause_event_id', 'correction_of_event_id'] as $field) {
                $id = $event[$field] ?? null;
                if ($id !== null) {
                    $id = self::integer($id);
                    $parent = $this->sql('SELECT session_id FROM '.$this->table('events').' WHERE id=?', [$id])['rows'][0] ?? null;
                    if (!$parent || (string)$parent['session_id'] !== $sessionId) { throw new RuntimeException('ACS_EVENT_SCOPE'); }
                }
                $refs[] = $id;
            }
            if ($actor !== '0' && !$this->sql('SELECT uid FROM `'.$this->prefix.'users` WHERE uid=?', [$actor])['rows']) { throw new RuntimeException('ACS_ACTOR_NOT_FOUND'); }
            $version = self::integer($session['session_version'], '18446744073709551614');
            $sequence = self::integer($session['next_sequence'], '18446744073709551614');
            self::integer($op['operation_version'], '18446744073709551614');
            $id = $this->sql('INSERT INTO '.$this->table('events').' (session_id,session_sequence,operation_key,event_type,actor_uid,parent_event_id,cause_event_id,correction_of_event_id,engine_version,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$sessionId, $sequence, $operation, $type, $actor, ...$refs, $engine, time()])['id'];
            $this->sql('INSERT INTO '.$this->table('event_details').' (event_id,schema_version,numeric_policy,payload_json,visibility_json,content_hash) VALUES (?,?,?,?,?,?)', [$id, $details['schema_version'], $policy, $payload, $visibilityJson, $hash]);
            $updated = $this->sql('UPDATE '.$this->table('sessions').' SET next_sequence=next_sequence+1,session_version=session_version+1,updated_at=? WHERE id=? AND session_version=?', [time(), $sessionId, $version]);
            if ($updated['affected'] !== 1) { throw new RuntimeException('ACS_VERSION_CONFLICT'); }
            $this->sql('UPDATE '.$this->table('operations').' SET status=?,operation_version=operation_version+1,result_json=?,updated_at=? WHERE operation_key=?', ['committed', self::json(['schema_version' => 1, 'event_id' => $id]), time(), $operation]);
            return $id;
        });
    }

    public function event(string $id): ?array
    {
        return $this->sql('SELECT e.*,d.schema_version,d.numeric_policy,d.payload_json,d.visibility_json,d.content_hash FROM '.$this->table('events').' e JOIN '.$this->table('event_details').' d ON d.event_id=e.id WHERE e.id=?', [self::integer($id)])['rows'][0] ?? null;
    }

    /** Diagnostics deliberately accept no arbitrary SQL, stack trace or payload. */
    public function recordDiagnostic(string $requestId, string $category, string $operation, string $phase, ?string $code = null, ?string $component = null): string
    {
        if (!in_array($category, ['VALIDATION_ERROR', 'STATE_CONFLICT', 'PERMISSION_DENIED', 'DEPENDENCY_ERROR', 'INTERNAL_ERROR', 'RECOVERY_REQUIRED', 'MAINTENANCE'], true)) { throw new InvalidArgumentException('ACS_INVALID_CATEGORY'); }
        $details = ['schema_version' => 1, 'code' => self::diagnosticCode($code) ?? $category];
        if (self::diagnosticComponent($component) !== null) $details['component'] = $component;
        $id = bin2hex(random_bytes(16));
        $this->transactions->run(function () use ($id, $requestId, $category, $operation, $phase, $details) {
            $this->sql('INSERT INTO '.$this->table('diagnostics').' (error_id,request_id,category,operation,phase,created_at,details_json) VALUES (?,?,?,?,?,?,?)', [$id, self::key($requestId, 96), $category, self::key($operation, 64), self::key($phase, 64), time(), self::json($details)]);
        });
        return $id;
    }

    private static function diagnosticCode(?string $code): ?string
    {
        return $code !== null && preg_match('/\A(?:(?:ACS|INV)_[A-Z0-9_]{1,90}|UNEXPECTED_EXCEPTION)\z/D', $code) ? $code : null;
    }

    private static function diagnosticComponent(?string $component): ?string
    {
        return $component !== null && preg_match('/\A[a-z][a-z0-9_.]{0,63}\z/D', $component) ? $component : null;
    }

    /** ACP-only, bounded projection of safe diagnostic metadata. */
    public function recentDiagnostics(string $id = ''): array
    {
        require_once __DIR__.'/../Application/AuthorizationService.php';
        (new AF_ACS_AuthorizationService)->requirePermission('admin.diagnostics.view');
        if ($id !== '' && !preg_match('/\A[a-f0-9]{32}\z/D', $id)) throw new RuntimeException('ACS_INVALID_KEY');
        $rows = $this->sql("SELECT error_id,category,operation,phase,created_at,
            CASE WHEN JSON_VALID(details_json) THEN JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.code')) END AS code,
            CASE WHEN JSON_VALID(details_json) THEN JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.component')) END AS component
            FROM ".$this->table('diagnostics').($id !== '' ? ' WHERE error_id=?' : '')
            .' ORDER BY created_at DESC,error_id DESC LIMIT 20', $id !== '' ? [$id] : [])['rows'];
        foreach ($rows as &$row) {
            foreach (['error_id', 'operation', 'phase'] as $field) {
                if (!preg_match('/\A[a-z0-9:_.-]{1,64}\z/D', $row[$field])) $row[$field] = 'redacted';
            }
            if (!in_array($row['category'], ['VALIDATION_ERROR', 'STATE_CONFLICT', 'PERMISSION_DENIED', 'DEPENDENCY_ERROR', 'INTERNAL_ERROR', 'RECOVERY_REQUIRED', 'MAINTENANCE'], true)) $row['category'] = 'INTERNAL_ERROR';
            $row['code'] = self::diagnosticCode($row['code']) ?? $row['category'];
            $row['component'] = self::diagnosticComponent($row['component']);
        }
        unset($row);
        return $rows;
    }
}
