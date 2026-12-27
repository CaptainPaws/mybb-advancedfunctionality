<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class StudioSchema
{
    private static function tables(): array
    {
        $tables = [
            'af_atf_activation' => "
                family_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                enabled TINYINT UNSIGNED NOT NULL, version INT UNSIGNED NOT NULL,
                default_family_id BIGINT UNSIGNED NOT NULL DEFAULT 0",
            'af_atf_public_assets' => "
                operation_id BIGINT UNSIGNED NOT NULL, file_name VARCHAR(70) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                bytes INT UNSIGNED NOT NULL, file_key CHAR(32) NOT NULL,
                PRIMARY KEY(operation_id,file_name), KEY by_name(file_name), KEY by_file(file_key)",
            'af_atf_files' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                parent_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(12) NOT NULL,
                name VARCHAR(150) NOT NULL, file_key CHAR(32) NOT NULL,
                actor INT UNSIGNED NOT NULL, media_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                resource_id BIGINT UNSIGNED NOT NULL DEFAULT 0, revision_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                expected_version INT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY by_name(parent_id,name), UNIQUE KEY by_file(file_key), KEY by_resource(resource_id)",
            'af_atf_package_publishers' => "
                public_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                label VARCHAR(120) NOT NULL, trusted TINYINT UNSIGNED NOT NULL DEFAULT 0",
            'af_atf_package_results' => "
                operation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, result_digest CHAR(64) NULL,
                summary JSON NOT NULL, KEY by_digest(result_digest)",
            'af_atf_package_resources' => "
                source_ref VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                source_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                payload_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                operation_id BIGINT UNSIGNED NOT NULL, revision_id BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY(source_ref,source_digest,revision_id), KEY by_revision(revision_id), KEY by_operation(operation_id)",
            'af_atf_family_imports' => "
                family_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, package_id CHAR(36) NOT NULL,
                digest CHAR(64) NOT NULL, manifest JSON NOT NULL, actor INT UNSIGNED NOT NULL,
                created_at BIGINT UNSIGNED NOT NULL, KEY by_package(package_id)",
            'af_atf_backups' => "
                operation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, digest CHAR(64) NOT NULL,
                actor INT UNSIGNED NOT NULL, created_at BIGINT UNSIGNED NOT NULL, KEY by_digest(digest)",
            'af_atf_backup_blobs' => "
                operation_id BIGINT UNSIGNED NOT NULL, digest CHAR(64) NOT NULL,
                PRIMARY KEY(operation_id,digest), KEY by_digest(digest)",
            'af_atf_migration_events' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                source_digest CHAR(64) NOT NULL, version INT UNSIGNED NOT NULL,
                step CHAR(2) NOT NULL, attempt CHAR(24) NOT NULL, state VARCHAR(24) NOT NULL,
                position_id BIGINT UNSIGNED NOT NULL, diagnostic VARCHAR(64) NOT NULL,
                actor INT UNSIGNED NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
                KEY by_source(source_digest,version,step,id)",
            'af_atf_migrations' => "
                source_digest CHAR(64) NOT NULL, version INT UNSIGNED NOT NULL,
                step CHAR(2) NOT NULL, state VARCHAR(24) NOT NULL, position_id BIGINT UNSIGNED NOT NULL,
                actor INT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY(source_digest,version,step)",
            'af_atf_appearance_index' => "
                operation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, build_hash CHAR(64) NOT NULL,
                choices JSON NOT NULL",
            'af_atf_palette_imports' => "
                family_id BIGINT UNSIGNED NOT NULL, revision_no INT UNSIGNED NOT NULL,
                edit_version INT UNSIGNED NOT NULL, package_id CHAR(36) NOT NULL,
                digest CHAR(64) NOT NULL, manifest JSON NOT NULL, colors JSON NOT NULL,
                actor INT UNSIGNED NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY(family_id,revision_no,edit_version), KEY by_package(package_id)",
            'af_atf_script_trust' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, revision_id BIGINT UNSIGNED NOT NULL,
                digest CHAR(64) NOT NULL, build_hash CHAR(64) NOT NULL, allowed TINYINT UNSIGNED NOT NULL,
                actor INT UNSIGNED NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
                module_version CHAR(32) NOT NULL DEFAULT '',
                KEY by_script(revision_id,digest,build_hash,id)",
            'af_atf_pending_preferences' => "
                source_digest CHAR(64) NOT NULL, uid INT UNSIGNED NOT NULL, original JSON NOT NULL,
                PRIMARY KEY(source_digest,uid), KEY by_user(uid)",
            'af_atf_user_family_preferences' => "
                uid INT UNSIGNED NOT NULL, family_id BIGINT UNSIGNED NOT NULL,
                schema_version INT UNSIGNED NOT NULL, edit_version INT UNSIGNED NOT NULL,
                preferences JSON NOT NULL, PRIMARY KEY(uid,family_id)",
            'af_atf_publications' => "
                family_id BIGINT UNSIGNED NOT NULL, generation BIGINT UNSIGNED NOT NULL,
                operation_id BIGINT UNSIGNED NOT NULL, snapshot_id BIGINT UNSIGNED NOT NULL,
                previous_operation BIGINT UNSIGNED NOT NULL, action VARCHAR(16) NOT NULL,
                actor INT UNSIGNED NOT NULL, request_id CHAR(24) NOT NULL UNIQUE,
                created_at BIGINT UNSIGNED NOT NULL, PRIMARY KEY(family_id,generation)",
            'af_atf_build_acceptances' => "
                operation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                build_hash CHAR(64) NOT NULL, actor INT UNSIGNED NOT NULL,
                accepted_at BIGINT UNSIGNED NOT NULL",
            'af_atf_build_inputs' => "
                input_digest CHAR(64) NOT NULL PRIMARY KEY, payload JSON NOT NULL",
            'af_atf_build_artifacts' => "
                operation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                snapshot_id BIGINT UNSIGNED NOT NULL,
                input_digest CHAR(64) NOT NULL, build_hash CHAR(64) NOT NULL,
                manifest_digest CHAR(64) NOT NULL, css_digest CHAR(64) NOT NULL,
                KEY by_snapshot (snapshot_id)",
            'af_atf_worker_health' => "
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
                script_hash CHAR(64) NOT NULL, checked_at BIGINT UNSIGNED NOT NULL,
                failure VARCHAR(64) NOT NULL DEFAULT '', runtime_json VARCHAR(1024) NOT NULL DEFAULT ''",
            'af_atf_operations' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                kind VARCHAR(32) NOT NULL, actor INT UNSIGNED NOT NULL,
                target BIGINT UNSIGNED NOT NULL, input_digest CHAR(64) NOT NULL,
                request_key CHAR(64) NOT NULL UNIQUE, diagnostic_id CHAR(24) NOT NULL,
                state VARCHAR(16) NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
                lease CHAR(32) NULL, lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
                progress INT UNSIGNED NOT NULL DEFAULT 0, journal JSON NOT NULL,
                created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
                KEY pending (state,lease_until,id)",
            'af_atf_audit_log' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                actor INT UNSIGNED NOT NULL, action VARCHAR(64) NOT NULL,
                target BIGINT UNSIGNED NOT NULL, revision BIGINT UNSIGNED NOT NULL DEFAULT 0, before_digest CHAR(64) NULL,
                after_digest CHAR(64) NULL, outcome VARCHAR(16) NOT NULL,
                correlation_id CHAR(24) NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
                KEY by_target (target,created_at), KEY by_actor (actor,created_at)",

            'af_atf_families' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                portable_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
                slug VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
                origin VARCHAR(8) NOT NULL, name VARCHAR(191) NOT NULL,
                active_revision_id BIGINT UNSIGNED NULL, status VARCHAR(16) NOT NULL,
                created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL",
            'af_atf_family_revisions' => "
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                family_id BIGINT UNSIGNED NOT NULL, revision_no INT UNSIGNED NOT NULL,
                schema_version INT UNSIGNED NOT NULL, config_json JSON NOT NULL,
                digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                parent_revision_id BIGINT UNSIGNED NULL, state VARCHAR(16) NOT NULL,
                edit_version INT UNSIGNED NOT NULL, author INT UNSIGNED NOT NULL,
                created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
                UNIQUE KEY family_revision (family_id,revision_no),
                KEY parent_revision (parent_revision_id), KEY family_state (family_id,state)",
        ];
        if (defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once dirname(__DIR__).'/Assets/CatalogSchema.php';
            $tables += \ATF\Assets\CatalogSchema::tables();
        }
        return $tables;
    }

    /** One writer-side metadata read. Only the controlled DDL above supplies identifiers. */
    public static function missing(object $db): array
    {
        $tables = self::tables();
        $names = array_map(static fn(string $name): string => "'".$db->escape_string(TABLE_PREFIX.$name)."'", array_keys($tables));
        $list = implode(',', $names);
        $query = $db->write_query("SELECT t.TABLE_NAME AS tbl,t.ENGINE AS engine,c.COLUMN_NAME AS col,c.DATA_TYPE AS kind
            FROM information_schema.TABLES t JOIN information_schema.COLUMNS c
            ON c.TABLE_SCHEMA=t.TABLE_SCHEMA AND c.TABLE_NAME=t.TABLE_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN ({$list})", true);
        if (!$query) return ['information_schema'];
        $columns = $engines = $missing = [];
        while ($row = $db->fetch_array($query)) {
            $engines[$row['tbl']] = strtolower((string)$row['engine']);
            $columns[$row['tbl']][$row['col']] = strtolower($row['kind']);
        }
        foreach ($tables as $table=>$definition) {
            $name = TABLE_PREFIX.$table;
            if (!isset($columns[$name])) {
                $missing[] = $table;
                continue;
            }
            if ($engines[$name] !== 'innodb') $missing[] = $table.'.InnoDB';
            preg_match_all('/(?:^|,)\s*([a-z0-9_]+)\s+(BIGINT|INT|TINYINT|CHAR|VARCHAR|JSON)\b/', $definition, $fields, PREG_SET_ORDER);
            foreach ($fields as [, $field, $type]) {
                $actual = $columns[$name][$field] ?? '';
                // MariaDB exposes JSON columns as LONGTEXT.
                if ($actual !== strtolower($type) && !($type === 'JSON' && $actual === 'longtext')) {
                    $missing[] = $table.'.'.$field;
                }
            }
        }
        return $missing;
    }

    // Each ALTER is independently restartable. Only fields with safe defaults
    // may be added to an existing table without reconstructing user records.
    private const ADDITIVE_COLUMNS = [
        'af_atf_script_trust.module_version' => "CHAR(32) NOT NULL DEFAULT ''",
        'af_atf_activation.default_family_id' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_resource_revisions.archived_at' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_worker_health.runtime_json' => "VARCHAR(1024) NOT NULL DEFAULT ''",
        'af_atf_audit_log.revision' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_worker_health.failure' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'af_atf_operations.attempts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_operations.lease' => 'CHAR(32) NULL',
        'af_atf_operations.lease_until' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_operations.progress' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'af_atf_compatibility.edit_version' => 'INT UNSIGNED NOT NULL DEFAULT 1',
        'af_atf_compatibility.choice_order' => 'INT UNSIGNED NOT NULL DEFAULT 1000',
    ];

    public static function install(object $db): bool
    {
        foreach (self::tables() as $table => $definition) {
            if (!$db->table_exists($table)) {
                $db->write_query('CREATE TABLE IF NOT EXISTS '.TABLE_PREFIX.$table
                    .' ('.$definition.') ENGINE=InnoDB '.$db->build_create_table_collation(), true);
            }
            if (!$db->table_exists($table)) {
                return false;
            }
        }
        $missing = self::missing($db);
        foreach (array_intersect_key(self::ADDITIVE_COLUMNS, array_flip($missing)) as $key => $definition) {
            [$table, $column] = explode('.', $key, 2);
            if (in_array($table.'.InnoDB', $missing, true)) continue;
            // A wrong type (or a concurrent upgrade) makes ADD fail. The
            // final metadata check determines whether the schema is usable.
            $db->write_query('ALTER TABLE '.TABLE_PREFIX.$table.' ADD COLUMN '.$column.' '.$definition, true);
        }
        return !$missing || !self::missing($db);
    }
}
