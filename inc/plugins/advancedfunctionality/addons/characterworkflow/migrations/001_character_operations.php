<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

/** Additive, resumable schema. Called only by CharacterWorkflow lifecycle hooks. */
function af_cwf_install_character_operations(): bool
{
    global $db;
    if (!is_object($db) || !in_array($db->type, ['mysql','mysqli','pdo_mysql'], true)) return false;
    $operations = TABLE_PREFIX.'af_cwf_operations';
    $history = TABLE_PREFIX.'af_cwf_operation_history';
    return (bool)$db->write_query("CREATE TABLE IF NOT EXISTS `{$operations}` (
        tid INT UNSIGNED NOT NULL,
        operation_type VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        contract_version TINYINT UNSIGNED NOT NULL,
        state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        mode VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        initiator_uid INT UNSIGNED NOT NULL,
        revision INT UNSIGNED NOT NULL,
        updated_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (tid,operation_type),
        KEY review_queue (operation_type,state,tid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", true)
        && (bool)$db->write_query("CREATE TABLE IF NOT EXISTS `{$history}` (
        tid INT UNSIGNED NOT NULL,
        operation_type VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        revision INT UNSIGNED NOT NULL,
        action VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        actor_uid INT UNSIGNED NOT NULL,
        reason VARCHAR(500) NOT NULL DEFAULT '',
        diagnostic VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
        payload MEDIUMTEXT NOT NULL,
        dateline INT UNSIGNED NOT NULL,
        PRIMARY KEY (tid,operation_type,revision)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", true);
}
