<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
return ['version'=>'031_session_energy','tables'=>[
'session_energy'=> <<<'SQL'
CREATE TABLE `{prefix}af_acs_session_energy` (
  session_id bigint unsigned NOT NULL,
  owner_sheet_id bigint unsigned NOT NULL,
  gameplay_policy varchar(64) NOT NULL,
  source_snapshot_id bigint unsigned NOT NULL,
  current_ep bigint NOT NULL,
  maximum_ep bigint NOT NULL,
  pool_version bigint unsigned NOT NULL,
  PRIMARY KEY (session_id,owner_sheet_id,gameplay_policy)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;
SQL,
]];
