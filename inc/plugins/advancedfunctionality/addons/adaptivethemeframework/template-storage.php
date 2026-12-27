<?php
if (!defined('IN_MYBB')) die('No direct access');

/** Fixed scope on the MyBB writer. No request can name a table. */
function af_atf_template_storage_tables(): array
{
    global $db;
    if (!(($db->write_link ?? null) instanceof mysqli) || !preg_match('/\A[A-Za-z0-9_]*\z/D', (string)TABLE_PREFIX)) {
        throw new RuntimeException('ATF_TEMPLATE_TRANSACTION_UNAVAILABLE');
    }
    $tables = [TABLE_PREFIX.'templates', TABLE_PREFIX.'templatesets',
        TABLE_PREFIX.AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME];
    sort($tables, SORT_STRING);
    return $tables;
}

/** Grant-filtered metadata can omit a row. Ask the same writer for the exact table in that case. */
function af_atf_template_storage_engines(array $tables): array
{
    global $db;
    if (!$tables || array_diff($tables, af_atf_template_storage_tables())) {
        throw new RuntimeException('ATF_TEMPLATE_STORAGE_SCOPE');
    }
    $engines = array_fill_keys($tables, null);
    $names = "'" . implode("','", $tables) . "'";
    try {
        $result = $db->write_query("SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ({$names})", true);
    } catch (mysqli_sql_exception) {
        $result = false;
    }
    while ($result && ($row = $db->fetch_array($result))) {
        if (array_key_exists($row['table_name'], $engines)) {
            $engines[$row['table_name']] = $row['engine'];
        }
    }
    foreach ($engines as $table => $engine) {
        if ($engine !== null) continue;
        try {
            $result = $db->write_query("SHOW TABLE STATUS WHERE Name='{$table}'", true);
        } catch (mysqli_sql_exception) {
            $result = false;
        }
        while ($result && ($row = $db->fetch_array($result))) {
            if ($row['Name'] === $table) {
                $engines[$table] = $row['Engine'] ?? null;
                break;
            }
        }
    }
    return $engines;
}

/** Also called with metadata locks held immediately before a lease write. */
function af_atf_require_template_storage(array $tables): void
{
    $unavailable = [];
    foreach (af_atf_template_storage_engines($tables) as $table => $engine) {
        if ($engine !== 'InnoDB') $unavailable[] = $table.'='.($engine ?? 'unknown or unavailable');
    }
    if ($unavailable) {
        throw new RuntimeException('ATF_TEMPLATE_STORAGE_NOT_TRANSACTIONAL: '.implode(', ', $unavailable)
            .'. Check AdvancedFunctionality > ATF template storage. Retry the ATF lifecycle action after correcting any reported server issue.');
    }
}

/** Read-only discovery for the owner lifecycle and ACP preview. */
function af_atf_template_storage_plan(bool $allowNewOwnership): array
{
    global $db;
    $engines = af_atf_template_storage_engines(af_atf_template_storage_tables());
    $ownership = TABLE_PREFIX.AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
    $newOwnership = $allowNewOwnership && $engines[$ownership] === null
        && !$db->table_exists(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME);
    $required = $engines;
    if ($newOwnership) unset($required[$ownership]);
    return [
        'engines' => $engines,
        'new_ownership' => $newOwnership,
        'convert' => array_keys($required, 'MyISAM', true),
        'blocked' => array_filter($required, static fn($engine) => $engine !== 'InnoDB' && $engine !== 'MyISAM'),
    ];
}

/** Lifecycle callbacks can check readiness, but cannot authorize a conversion. */
function af_atf_prepare_template_storage(bool $allowNewOwnership): void
{
    af_adaptivethemeframework_activation_stage('template_storage_preflight');
    $plan = af_atf_template_storage_plan($allowNewOwnership);
    $tables = array_merge(array_keys($plan['blocked']), $plan['convert']);
    if ($tables) af_atf_require_template_storage($tables);
}

/** Shared privilege/capability checks. The ACP preview leaves the writer session untouched. */
function af_atf_template_storage_preflight(array $plan, bool $execute = false): void
{
    global $db;
    if ($plan['blocked']) {
        throw new RuntimeException('ATF_TEMPLATE_STORAGE_NOT_TRANSACTIONAL: '.implode(', ', array_keys($plan['blocked'])));
    }
    if (!$plan['convert'] && !$plan['new_ownership']) return;
    if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
        throw new RuntimeException('ATF_TEMPLATE_STORAGE_ACP_REQUIRED');
    }
    // The AF ACP caller holds the lifecycle lock across preflight, DDL and the
    // original operation. Never let an implicit DDL commit end another transaction.
    $session = af_atf_template_storage_query('SELECT DATABASE() AS name, @@autocommit AS autocommit,
        @@transaction_isolation AS isolation, @@partial_revokes AS partial_revokes', 'writer session');
    $session = $db->fetch_array($session);
    if (empty($session['name']) || (int)$session['autocommit'] !== 1
        || !in_array($session['isolation'], ['READ-UNCOMMITTED', 'READ-COMMITTED', 'REPEATABLE-READ', 'SERIALIZABLE'], true)) {
        throw new RuntimeException('ATF_TEMPLATE_TRANSACTION_UNAVAILABLE: a separate autocommit writer is required.');
    }
    // MySQL refuses this statement inside an active transaction. Preserve the session's isolation.
    if ($execute) {
        af_atf_template_storage_query('SET TRANSACTION ISOLATION LEVEL '.str_replace('-', ' ', $session['isolation']),
            'writer transaction state');
    }

    $supported = false;
    $result = af_atf_template_storage_query('SHOW ENGINES', 'InnoDB availability');
    while ($row = $db->fetch_array($result)) {
        if ($row['Engine'] === 'InnoDB' && in_array($row['Support'], ['YES', 'DEFAULT'], true)) {
            $supported = true;
            break;
        }
    }
    if (!$supported) throw new RuntimeException('ATF_TEMPLATE_STORAGE_UNAVAILABLE: enable InnoDB on the MySQL server.');

    foreach ($plan['convert'] as $table) {
        $indexes = [];
        $result = af_atf_template_storage_query("SHOW INDEX FROM `{$table}`", 'inspect indexes for '.$table);
        while ($row = $db->fetch_array($result)) {
            if ((int)$row['Seq_in_index'] === 1) $indexes[] = $row['Column_name'];
        }
        $result = af_atf_template_storage_query("SHOW COLUMNS FROM `{$table}`", 'inspect columns for '.$table);
        while ($row = $db->fetch_array($result)) {
            if (stripos($row['Extra'], 'auto_increment') !== false && !in_array($row['Field'], $indexes, true)) {
                throw new RuntimeException('ATF_TEMPLATE_STORAGE_AUTO_INCREMENT_INDEX: '.$table.'.'.$row['Field']);
            }
        }
    }

    $required = array_fill_keys($plan['convert'], ['ALTER', 'CREATE', 'INSERT']);
    if ($plan['new_ownership']) $required[TABLE_PREFIX.AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME] = ['CREATE'];
    af_atf_template_storage_check_grants($session['name'], (bool)$session['partial_revokes'], $required, $plan['engines']);
}

/** The common ACP controller calls this under the owner lock, after checking the current plan. */
function af_atf_convert_template_storage(array $plan): void
{
    global $db, $mybb;
    if (!defined('IN_ADMINCP') || !IN_ADMINCP || !AF_Owner_Maintenance::allowed()
        || $mybb->get_input('backup_created') !== 'yes') {
        throw new RuntimeException('ATF_TEMPLATE_STORAGE_CONFIRMATION_REQUIRED');
    }
    AF_Owner_Maintenance::checkPost();
    af_atf_template_storage_preflight($plan, true);

    // Bound time spent waiting for a metadata lock on the writer.
    $timeoutRow = $db->fetch_array(af_atf_template_storage_query('SELECT @@SESSION.lock_wait_timeout AS seconds', 'metadata lock timeout'));
    $timeout = (int)$timeoutRow['seconds'];
    af_atf_template_storage_query('SET SESSION lock_wait_timeout='.min(10, $timeout), 'metadata lock timeout');
    try {
        foreach ($plan['convert'] as $table) {
            af_adaptivethemeframework_activation_stage("template_storage_convert[table={$table}]");
            $engine = af_atf_template_storage_engines([$table])[$table];
            if ($engine === 'InnoDB') continue;
            if ($engine !== 'MyISAM') throw new RuntimeException('ATF_TEMPLATE_STORAGE_PLAN_CHANGED: '.$table);
            af_atf_template_storage_query("ALTER TABLE `{$table}` ENGINE=InnoDB",
                "{$table}=MyISAM. Check database grants, disk space and metadata locks. Retry the same ACP action");
            af_atf_require_template_storage([$table]);
        }
    } finally {
        af_atf_template_storage_query('SET SESSION lock_wait_timeout='.$timeout, 'restore metadata lock timeout');
    }
    af_adaptivethemeframework_activation_stage('template_storage_verify');
    af_atf_prepare_template_storage($plan['new_ownership']);
}

function af_atf_template_storage_query(string $sql, string $context): mixed
{
    global $db;
    try {
        $result = $db->write_query($sql, true);
        if ($result) return $result;
        $code = (int)$db->write_link->errno;
    } catch (mysqli_sql_exception $error) {
        $code = $error->getCode();
    }
    $reason = match ($code) {
        1044, 1045, 1142, 1143, 1227 => 'database permission denied',
        1075 => 'AUTO_INCREMENT must be supported by an InnoDB index',
        1114, 1021 => 'storage full',
        1205, 1213 => 'database lock conflict',
        1179, 1568 => 'the writer already has an active transaction',
        default => 'statement failed',
    };
    throw new RuntimeException("ATF_TEMPLATE_STORAGE_UNAVAILABLE: {$context} ({$reason}, MySQL {$code}).");
}

/** Check effective table privileges up front, including enabled MySQL roles. */
function af_atf_template_storage_check_grants(string $database, bool $partialRevokes, array $required, array $engines): void
{
    global $db;
    $roles = [];
    $result = af_atf_template_storage_query('SELECT ROLE_NAME, ROLE_HOST FROM information_schema.ENABLED_ROLES', 'enabled database roles');
    while ($row = $db->fetch_array($result)) {
        $roles[] = '`'.str_replace('`', '``', $row['ROLE_NAME']).'`@`'.str_replace('`', '``', $row['ROLE_HOST']).'`';
    }
    $result = af_atf_template_storage_query('SHOW GRANTS FOR CURRENT_USER'.($roles ? ' USING '.implode(', ', $roles) : ''), 'database grants');
    $global = $databaseGrants = $restrictions = $tableGrants = [];
    while ($row = $db->fetch_array($result)) {
        $grant = reset($row);
        if (!preg_match('/^(GRANT|REVOKE) ([A-Z ,]+) ON (\*|`(?:[^`]|\x60\x60)+`)\.(\*|`(?:[^`]|\x60\x60)+`) (?:TO|FROM) /i', $grant, $scope)) continue;
        [, $operation, $list, $schema, $table] = $scope;
        $privileges = explode(', ', strtoupper($list));
        if (array_intersect(['ALL', 'ALL PRIVILEGES'], $privileges)) $privileges = ['ALTER', 'CREATE', 'INSERT'];
        if ($schema === '*' && $table === '*') {
            $global = array_merge($global, $privileges);
            continue;
        }
        $schema = str_replace('``', '`', substr($schema, 1, -1));
        $tableName = str_replace('``', '`', substr($table, 1, -1));
        if ($table !== '*') {
            if ($schema === $database && isset($required[$tableName])) {
                $tableGrants[$tableName] = array_merge($tableGrants[$tableName] ?? [], $privileges);
            }
        } elseif ($operation === 'REVOKE') {
            if ($schema === $database) $restrictions = array_merge($restrictions, $privileges);
        } else {
            // MySQL treats unescaped % and _ in database grants as patterns unless partial revokes is enabled.
            $pattern = preg_replace_callback('/\\\\.|[%_]|./s', static fn($m) => match ($m[0]) {
                '%' => '.*', '_' => '.', default => preg_quote(ltrim($m[0], '\\'), '~'),
            }, $schema);
            if (($partialRevokes && $schema === $database)
                || (!$partialRevokes && preg_match('~\A'.$pattern.'\z~D', $database))) {
                $databaseGrants = array_merge($databaseGrants, $privileges);
            }
        }
    }
    foreach ($required as $table => $privileges) {
        $available = array_merge(array_diff($global, $restrictions), $databaseGrants, $tableGrants[$table] ?? []);
        $missing = array_diff($privileges, $available);
        if ($missing) {
            throw new RuntimeException('ATF_TEMPLATE_STORAGE_PRIVILEGES: '.$table.'='.($engines[$table] ?? 'missing')
                .'. Required database privileges: '.implode(', ', $missing).'. Grant them and retry the same ACP action.');
        }
    }
}
