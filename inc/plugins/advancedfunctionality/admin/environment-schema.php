<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

/** Installed interfaces needed by the owner. Schema versions and migration journals stay with the owner. */
final class AF_Environment_Schema
{
    // Table => required columns, primary key, optional unique keys, optional transactional requirement.
    private const TABLES = [
        'adaptivethemeframework' => [
            'af_presentation_preferences' => ['uid,preference_key,preference_value','uid,preference_key',[],true],
        ],
        'advancedaccountswitcher' => [
            'af_aas_links' => ['id,master_uid,attached_uid,is_secondary,is_shared,is_hidden,display_order','id',['master_uid,attached_uid']],
            'af_aas_switch_log' => ['id,actor_uid,from_uid,to_uid,created_at','id'],
            'af_aas_audit_log' => ['id,action,actor_uid,master_uid,attached_uid,created_at','id'],
        ],
        'advancedalertsandmentions' => [
            'aam_alert_types' => ['id,code,enabled,can_be_user_disabled,default_user_enabled','id',['code']],
            'aam_alerts' => ['id,uid,is_read,type_id,object_id,from_uid,extra','id'],
            'users' => ['uid,af_aam_disabled_types,af_aam_prefs','uid'],
        ],
        'advancedappearance' => [
            'af_aa_presets' => ['id,slug,title,target_key,settings_json,enabled,owner_uid,schema_version,draft_json,publication_state','id',['slug,target_key'],true],
            'af_aa_assignments' => ['id,entity_type,entity_id,target_key,preset_id,is_enabled','id',['entity_type,entity_id,target_key'],true],
            'af_aa_slot_grants' => ['id,uid,source_key,is_enabled','id',['source_key'],true],
        ],
        'advancedbuddylist' => ['users' => ['uid,buddylist,ignorelist','uid']],
        'advancededitor' => ['af_ae_buttons' => ['bid,name,title,opentag,closetag,active,disporder','bid',['name']]],
        'advancedelementtheme' => [
            'af_element_theme_styles' => ['element_key,palette_json','element_key'],
            'af_element_theme_surfaces' => ['element_key,surface,palette_json','element_key,surface'],
        ],
        'advancedfontawesome' => ['forums' => ['fid,af_fa_icon','fid']],
        'advancedgallery' => [
            'af_gallery_media' => ['id,uid_owner,type,status,storage_path,thumb_path,preview_path,remote_url','id'],
            'af_gallery_logs' => ['id,media_id,uid_actor,uid_owner,action','id'],
            'af_gallery_albums' => ['id,uid_owner,visibility,cover_media_id','id'],
            'af_gallery_album_media' => ['id,album_id,media_id,sort_order','id',['album_id,media_id']],
        ],
        'advancedgameengine' => ['af_age_guard_state' => ['id,state_json','id',[],true]],
        'advancedinventory' => [
            'af_advinv_items' => ['id,uid,entity,slot,subtype,kb_type,kb_key,qty,meta_json','id'],
            'af_advinv_equipped' => ['uid,equip_slot,item_id','uid,equip_slot'],
            'af_advinv_support_slots' => ['uid,slot_code,item_id','uid,slot_code'],
            'af_advinv_entities' => ['entity,enabled,renderer,settings_json','entity'],
            'af_advinv_entity_filters' => ['id,entity,code,match_json','id',['entity,code']],
            'af_advinv_shop_map' => ['id,shop_code,shop_cat_id,inventory_entity','id'],
        ],
        'advancedmenu' => [
            'af_advancedmenu_items' => ['id,location,container,slug,title,url,enabled,visibility','id',['location,slug']],
            'af_advancedmenu_overrides' => ['source_addon,item_key,container,sortorder','source_addon,item_key'],
        ],
        'advancedmessenger' => [
            'privatemessages' => ['pmid,uid,fromid,folder','pmid'],
            'af_am_groups' => ['gid,title,creator,active','gid'],
            'af_am_members' => ['gid,uid,active','gid,uid'],
            'af_am_links' => ['gid,pmid','gid,pmid',['pmid']],
        ],
        'advancedprofilefields' => ['af_apf_values' => ['uid,field_key,field_value','uid,field_key']],
        'advancedprofileui' => ['af_apui_template_backups' => ['id,template_tid,title,sid,original_template,checksum','id',['template_tid']]],
        'advancedrules' => [
            'af_rules_categories' => ['id,title,description,disporder','id'],
            'af_rules_documents' => ['document,revision,draft,published,previous,updated_at,updated_by,published_at','document'],
            'af_rules_items' => ['id,cid,title,body,disporder','id'],
        ],
        'advancedshop' => [
            'af_shop_categories' => ['cat_id,shop_id,parent_id,enabled','cat_id'],
            'af_shop_slots' => ['slot_id,shop_id,cat_id,kb_type,kb_key,source_type,source_ref_id,price,currency,stock','slot_id'],
            'af_shop_carts' => ['cart_id,shop_id,uid','cart_id'],
            'af_shop_cart_items' => ['id,cart_id,slot_id,qty','id'],
            'af_shop_orders' => ['order_id,shop_id,uid,total,currency,status,items_json','order_id',[],true],
        ],
        'advancedsignaturebuilder' => ['af_asb_signatures' => ['uid,draft_json,published_json,published_hash,legacy_backup,background_backup','uid']],
        'advancedthreadfields' => [
            'af_atf_groups' => ['gid,title,forums,active,sortorder','gid'],
            'af_atf_fields' => ['fieldid,groupid,name,type,options,active','fieldid',['name']],
            'af_atf_values' => ['tid,fieldid,value','tid,fieldid'],
        ],
        'advancedwanted' => [
            'af_wanted_entries' => ['id,author_uid,status,reserved_by_uid,reserved_until,application_tid','id'],
            'af_wanted_fields' => ['id,field_key,title,type,active','id',['field_key']],
            'af_wanted_values' => ['wanted_id,field_id,value,value_key','wanted_id,field_id'],
        ],
        'balance' => [
            'af_balance' => ['uid,exp,credits,ability_tokens,updated_at','uid'],
            'af_balance_tx' => ['id,uid,kind,amount,balance_after,reason,ref_type,ref_id,meta_json','id'],
            'af_post_rewards' => ['pid,uid,exp_scaled,credits_scaled,ability_tokens_scaled,last_hash','pid'],
        ],
        'charactersheets' => [
            'af_charactersheets_accept' => ['tid,uid,accepted,accepted_pid,sheet_slug,kb_entry_id','tid'],
            'af_charactersheets_config' => ['id,accept_post_template,updated_at','id'],
            'af_cs_sheets' => ['id,uid,tid,slug,base_json,build_json,progress_json','id',['slug']],
            'af_cs_exp_ledger' => ['id,sheet_id,event_key,event_type,amount','id',['event_key']],
            'af_cs_points_ledger' => ['id,sheet_id,point_type,amount','id'],
            'af_cs_skills_catalog' => ['id,slug,title,attr_key,active','id',['slug']],
            'af_cs_skills' => ['id,uid,sheet_id,skill_key,skill_rank','id',['sheet_id,skill_key']],
        ],
        'characterworkflow' => ['af_character_workflow' => [
            'tid,state,source_fid,wanted_id,kb_entry_id,sheet_id,greeting_post_id','tid',[],false,['wanted_id'],
        ]],
        'fakeonline' => ['af_fakeonline_state' => ['uid,next_action,online_until,last_location,fake_ip,fake_sid','uid']],
        'fastnews' => ['af_fastnews_config' => ['record_id,schema_version,revision,payload,deleted,updated_at','record_id',[],true]],
        'knowledgebase' => [
            'af_kb_types' => ['id,type,mechanic_key,active','id'],
            'af_kb_entries' => ['id,type,key,data_json,meta_json,active','id',['type,key']],
            'af_kb_blocks' => ['id,entry_id,block_key,data_json,active','id'],
            'af_kb_categories' => ['cat_id,type,key,parent_id,active','cat_id',['type,key']],
            'af_kb_entry_categories' => ['id,entry_id,cat_id,is_primary','id',['entry_id,cat_id']],
            'af_kb_relations' => ['id,from_type,from_key,rel_type,to_type,to_key','id'],
        ],
    ];

    // These owners use existing MyBB/AF stores or an owner diagnostic rather than a separate required table here.
    private const NO_TABLE_PROFILE = [
        'advancedcharacters', 'advancedcombatsystem', 'advancedjsbandle', 'advancedpostcounter',
        'advancedposteravatar', 'advancedstatistic', 'forcerefresh', 'headerwelcomeavatar',
        'indexredirect', 'smarturltitles',
    ];

    public static function knowsOwner(string $owner): bool
    {
        return isset(self::TABLES[$owner]) || in_array($owner, self::NO_TABLE_PROFILE, true);
    }

    public static function inspect(string $owner): array
    {
        if (!isset(self::TABLES[$owner])) {
            return ['status'=>in_array($owner, self::NO_TABLE_PROFILE, true) ? 'NOT_APPLICABLE' : 'UNKNOWN'];
        }
        $tables = self::metadata();
        if ($tables === null) return ['status'=>'UNKNOWN', 'issues'=>['SCHEMA_METADATA_UNAVAILABLE']];

        $issues = [];
        $engines = [];
        $shape = [];
        foreach (self::TABLES[$owner] as $name => $contract) {
            [$columns, $primary] = $contract;
            $table = $tables[$name] ?? null;
            if ($table === null) {
                $issues[] = "TABLE_MISSING: {$name}";
                continue;
            }
            $engines[$name] = $table['engine'];
            $shape[$name] = $table;
            foreach (array_diff(explode(',', $columns), array_keys($table['columns'] ?? [])) as $column) {
                $issues[] = "COLUMN_MISSING: {$name}.{$column}";
            }
            $indexes = $table['indexes'] ?? [];
            if (!empty($indexes['PRIMARY']['prefix']) || implode(',', $indexes['PRIMARY']['columns'] ?? []) !== $primary) {
                $issues[] = "PRIMARY_KEY_MISMATCH: {$name} ({$primary})";
            }
            $unique = $indexed = [];
            foreach ($indexes as $index) {
                if ($index['prefix']) continue;
                $signature = implode(',', $index['columns']);
                $indexed[] = $signature;
                if ($index['unique']) $unique[] = $signature;
            }
            foreach (array_diff($contract[4] ?? [], $indexed) as $key) {
                $issues[] = "INDEX_MISSING: {$name} ({$key})";
            }
            foreach (array_diff($contract[2] ?? [], $unique) as $key) {
                $issues[] = "UNIQUE_KEY_MISSING: {$name} ({$key})";
            }
            if (($contract[3] ?? false) && $table['engine'] !== 'InnoDB') {
                $issues[] = "TRANSACTIONAL_ENGINE_REQUIRED: {$name}";
            }
        }
        return ['status'=>$issues ? 'PREPARATION_REQUIRED' : 'COMPATIBLE', 'issues'=>$issues, 'engines'=>$engines,
            'fingerprint'=>AF_Owner_Maintenance::fingerprint($shape)];
    }

    /** Batch on the authoritative writer and scope metadata reads to known owner tables. */
    private static function metadata(): ?array
    {
        global $db;
        static $loaded = false, $tables = null;
        if ($loaded) return $tables;
        $loaded = true;
        if (!(($db->write_link ?? null) instanceof mysqli)) return null;

        $names = [];
        foreach (self::TABLES as $profile) {
            foreach (array_keys($profile) as $name) $names[$name] = AF_Owner_Maintenance::table($name);
        }
        $unprefixed = array_flip($names);
        $scope = "TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".implode("','", $names)."')";
        try {
            $found = [];
            foreach (AF_Owner_Maintenance::rows("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE {$scope} AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $row) {
                $found[$unprefixed[$row['TABLE_NAME']]] = ['engine'=>$row['ENGINE'], 'columns'=>[], 'indexes'=>[]];
            }
            foreach (AF_Owner_Maintenance::rows("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
                FROM information_schema.COLUMNS WHERE {$scope} ORDER BY TABLE_NAME,ORDINAL_POSITION") as $row) {
                $name = $unprefixed[$row['TABLE_NAME']];
                if (isset($found[$name])) $found[$name]['columns'][$row['COLUMN_NAME']] = [$row['COLUMN_TYPE'],$row['IS_NULLABLE']];
            }
            foreach (AF_Owner_Maintenance::rows("SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SUB_PART
                FROM information_schema.STATISTICS WHERE {$scope} ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX") as $row) {
                $name = $unprefixed[$row['TABLE_NAME']];
                if (!isset($found[$name])) continue;
                $index = &$found[$name]['indexes'][$row['INDEX_NAME']];
                $index['unique'] = (int)$row['NON_UNIQUE'] === 0;
                $index['prefix'] = !empty($index['prefix']) || $row['SUB_PART'] !== null;
                $index['columns'][] = (string)$row['COLUMN_NAME'];
                unset($index);
            }
            $tables = $found;
        } catch (Throwable) {
            // Unavailable metadata cannot establish either presence or absence.
        }
        return $tables;
    }
}
