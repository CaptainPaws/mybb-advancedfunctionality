<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class StudioSchema
{
    public static function install(object $db): bool
    {
        $tables = [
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
        foreach ($tables as $table => $definition) {
            if (!$db->table_exists($table)) {
                $db->write_query('CREATE TABLE IF NOT EXISTS '.TABLE_PREFIX.$table
                    .' ('.$definition.') ENGINE=InnoDB '.$db->build_create_table_collation());
            }
            if (!$db->table_exists($table)) {
                return false;
            }
        }
        return true;
    }
}
