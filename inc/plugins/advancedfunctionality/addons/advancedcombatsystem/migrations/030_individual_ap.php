<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
return ['version'=>'030_individual_ap','tables'=>[
'individual_ap'=> <<<'SQL'
CREATE TABLE `{prefix}af_acs_individual_ap` (
  round_id bigint unsigned NOT NULL,
  entity_id bigint unsigned NOT NULL,
  ap_budget int NOT NULL,
  ap_spent int NOT NULL,
  ap_version bigint unsigned NOT NULL,
  PRIMARY KEY (round_id,entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;
SQL,
]];
