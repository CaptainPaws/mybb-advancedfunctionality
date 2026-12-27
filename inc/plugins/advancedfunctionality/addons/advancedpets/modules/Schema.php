<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

/** First version. Future versions must upgrade retained data before updating the marker. */
function af_pets_schema_v1(): array
{
    return [
        'af_pets_instances' => "pet_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            owner_uid INT UNSIGNED NOT NULL,
            species_key VARCHAR(191) NOT NULL,
            species_json JSON NOT NULL,
            pet_name VARCHAR(191) NOT NULL,
            hp_units BIGINT UNSIGNED NOT NULL,
            max_hp INT UNSIGNED NOT NULL,
            recovery_at BIGINT UNSIGNED NOT NULL,
            life_state VARCHAR(32) NOT NULL,
            progress_json JSON NOT NULL,
            version BIGINT UNSIGNED NOT NULL,
            source_system VARBINARY(32) NOT NULL,
            source_event VARBINARY(128) NOT NULL,
            grant_index INT UNSIGNED NOT NULL,
            grant_fingerprint CHAR(64) NOT NULL,
            created_at BIGINT UNSIGNED NOT NULL,
            UNIQUE KEY grant_source(source_system,source_event,grant_index),
            KEY owner_collection(owner_uid,pet_id)",
        'af_pets_operations' => "operation_key VARBINARY(128) PRIMARY KEY,
            command VARCHAR(32) NOT NULL,
            fingerprint CHAR(64) NOT NULL,
            actor_uid INT UNSIGNED NOT NULL,
            pet_id INT UNSIGNED DEFAULT NULL,
            status VARCHAR(20) NOT NULL,
            receipt_json JSON DEFAULT NULL,
            created_at BIGINT UNSIGNED NOT NULL,
            KEY instance_history(pet_id,created_at,operation_key),
            KEY recovery_queue(status,created_at,operation_key)",
        'af_pets_battle' => "pet_id INT UNSIGNED PRIMARY KEY,
            character_key VARBINARY(191) NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            encounter_id BIGINT UNSIGNED NOT NULL,
            operation_key VARBINARY(128) NOT NULL,
            phase VARCHAR(20) NOT NULL,
            version BIGINT UNSIGNED NOT NULL,
            snapshot_json JSON NOT NULL,
            UNIQUE KEY character_slot(character_key),
            UNIQUE KEY operation_identity(operation_key)",
        'af_pets_recall' => "pet_id INT UNSIGNED NOT NULL,
            encounter_id BIGINT UNSIGNED NOT NULL,
            earliest_round INT UNSIGNED NOT NULL,
            PRIMARY KEY(pet_id,encounter_id)",
    ];
}
