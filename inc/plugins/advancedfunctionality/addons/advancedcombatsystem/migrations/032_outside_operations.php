<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
return ['version'=>'032_outside_operations','tables'=>[
'operations'=> <<<'SQL'
ALTER TABLE `{prefix}af_acs_operations` MODIFY COLUMN session_id bigint unsigned NULL
SQL,
]];
