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
            .'. Open AdvancedFunctionality > ATF template storage to verify or prepare the tables.');
    }
}
