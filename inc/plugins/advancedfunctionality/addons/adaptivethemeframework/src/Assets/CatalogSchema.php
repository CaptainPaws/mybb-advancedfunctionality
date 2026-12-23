<?php
declare(strict_types=1);

namespace ATF\Assets;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class CatalogSchema
{
    public static function tables(): array
    {
        $id = 'BIGINT UNSIGNED NOT NULL';
        $pk = $id.' AUTO_INCREMENT PRIMARY KEY';
        $key = 'VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL';
        $hash = 'CHAR(64) CHARACTER SET ascii COLLATE ascii_bin';
        $uuid = 'CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE';
        return [
            'af_atf_source_map' => "owner {$key},kind {$key},source_key {$key},
                resource_id {$id},source_digest {$hash} NOT NULL,
                PRIMARY KEY(owner,kind,source_key), UNIQUE KEY source_target(resource_id)",
            'af_atf_compatibility' => "family_id {$id},resource_revision_id {$id},
                edit_version INT UNSIGNED NOT NULL DEFAULT 1, technical VARCHAR(16) NOT NULL, artistic VARCHAR(16) NOT NULL,
                enabled TINYINT UNSIGNED NOT NULL DEFAULT 0, choice_order INT UNSIGNED NOT NULL DEFAULT 1000, reason VARCHAR(191) NOT NULL,
                overrides JSON NOT NULL, actor INT UNSIGNED NOT NULL, updated_at {$id},
                PRIMARY KEY(family_id,resource_revision_id), KEY reverse_review(resource_revision_id)",
            'af_atf_media' => "id {$pk}, actor INT UNSIGNED NOT NULL,
                original_hash {$hash} NOT NULL, mime VARCHAR(128) NOT NULL,
                bytes {$id}, state VARCHAR(16) NOT NULL, derivative JSON NULL,
                created_at {$id}, UNIQUE KEY by_actor(actor,original_hash)",
            'af_atf_resources' => "id {$pk}, portable_id {$uuid}, slug {$key} UNIQUE,
                type {$key}, origin VARCHAR(16) NOT NULL, owner {$key}, state VARCHAR(16) NOT NULL,
                created_at {$id}, updated_at {$id}, KEY catalog (type,state)",
            'af_atf_resource_revisions' => "id {$pk}, resource_id {$id}, revision_no INT UNSIGNED NOT NULL,
                schema_version INT UNSIGNED NOT NULL, passport_json JSON NOT NULL,
                blob_hash {$hash} NULL, digest {$hash} NOT NULL, status VARCHAR(16) NOT NULL,
                archived_at BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at {$id}, UNIQUE KEY revision (resource_id,revision_no), KEY blob_usage (blob_hash)",
            'af_atf_asset_blobs' => "sha256 {$hash} NOT NULL PRIMARY KEY, storage_key {$key} UNIQUE,
                bytes {$id}, mime VARCHAR(128) NOT NULL, status VARCHAR(16) NOT NULL, created_at {$id}",
            'af_atf_resource_dependencies' => "resource_revision_id {$id},target_revision_id {$id},
                required TINYINT UNSIGNED NOT NULL,role {$key},
                PRIMARY KEY(resource_revision_id,target_revision_id,role),KEY incoming(target_revision_id)",
            'af_atf_resource_refs' => "scope {$key},source_id {$id},resource_revision_id {$id},role {$key},
                PRIMARY KEY(scope,source_id,resource_revision_id,role),KEY incoming(resource_revision_id)",
            'af_atf_collections' => "id {$pk},portable_id {$uuid},name VARCHAR(191) NOT NULL",
            'af_atf_collection_items' => "collection_id {$id},resource_id {$id},
                PRIMARY KEY(collection_id,resource_id),KEY membership(resource_id)",
        ];
    }
}
