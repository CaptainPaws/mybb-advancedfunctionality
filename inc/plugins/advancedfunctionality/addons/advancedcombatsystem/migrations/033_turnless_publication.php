<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

return ['version'=>'033_turnless_publication','tables'=>[
    'drafts'=>'ALTER TABLE `{prefix}af_acs_drafts` MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL',
    'submissions'=>'ALTER TABLE `{prefix}af_acs_submissions` MODIFY COLUMN session_id bigint unsigned NULL, MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL',
    'post_links'=>'ALTER TABLE `{prefix}af_acs_post_links` MODIFY COLUMN session_id bigint unsigned NULL, MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL',
    'combat_results'=>'ALTER TABLE `{prefix}af_acs_combat_results` MODIFY COLUMN turn_id bigint unsigned NULL, MODIFY COLUMN event_id bigint unsigned NULL',
    'combat_receipts'=>'ALTER TABLE `{prefix}af_acs_combat_receipts` MODIFY COLUMN turn_id bigint unsigned NULL',
    'snapshots'=>'ALTER TABLE `{prefix}af_acs_snapshots` MODIFY COLUMN session_id bigint unsigned NULL',
    'rolls'=>'ALTER TABLE `{prefix}af_acs_rolls` MODIFY COLUMN session_id bigint unsigned NULL',
]];
