<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

return ['version'=>'033_turnless_publication','tables'=>[
'drafts'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_drafts` MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL
SQL,
'submissions'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_submissions` MODIFY COLUMN session_id bigint unsigned NULL, MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL
SQL,
'post_links'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_post_links` MODIFY COLUMN session_id bigint unsigned NULL, MODIFY COLUMN encounter_id bigint unsigned NULL, MODIFY COLUMN turn_id bigint unsigned NULL
SQL,
'combat_results'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_combat_results` MODIFY COLUMN turn_id bigint unsigned NULL, MODIFY COLUMN event_id bigint unsigned NULL
SQL,
'combat_receipts'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_combat_receipts` MODIFY COLUMN turn_id bigint unsigned NULL
SQL,
'snapshots'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_snapshots` MODIFY COLUMN session_id bigint unsigned NULL
SQL,
'rolls'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_rolls` MODIFY COLUMN session_id bigint unsigned NULL
SQL,
]];
