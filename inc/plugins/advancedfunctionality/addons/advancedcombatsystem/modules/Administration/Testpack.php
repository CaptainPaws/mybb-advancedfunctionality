<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) { die('No direct access'); }

final class AF_ACS_Testpack
{
    private const LEDGER_TYPE = 'acs_testpack';
    private const COLUMNS = [
        'af_kb_entries'=>'id type key title_ru title_en short_ru short_en body_ru body_en tech_ru tech_en data_json meta_json item_kind active updated_at',
        'af_kb_blocks'=>'id entry_id block_key content_ru content_en data_json sortorder',
        'af_kb_log'=>'id uid action type key diff_json dateline',
        'af_shop_shops'=>'shop_id code title_ru enabled settings_json',
        'af_shop_categories'=>'cat_id shop_id title description enabled',
        'af_shop_slots'=>'slot_id shop_id cat_id source_type source_ref_id kb_type kb_id kb_key price currency stock enabled sortorder',
    ];

    private static function esc(string $value): string { return htmlspecialchars_uni($value); }

    /** MyBB's normal SQL error path exits, so use its quiet query mode here. */
    private static function query(string $sql, string $code = 'ACS_TESTPACK_DATABASE_ERROR')
    {
        global $db;
        try {
            $result = $db->write_query($sql, 1);
        } catch (mysqli_sql_exception $error) {
            throw new RuntimeException($code, 0, $error);
        }
        if ($result === false) throw new RuntimeException($code);
        return $result;
    }

    private static function row(string $table, string $where, string $suffix = ''): ?array
    {
        global $db;
        return $db->fetch_array(self::query('SELECT * FROM `'.TABLE_PREFIX.$table.'` WHERE '.$where.' LIMIT 1'.$suffix)) ?: null;
    }

    private static function insert(string $table, array $row): int
    {
        global $db;
        // Fields and table are installer constants or from the checked Shop source projection.
        $columns = explode(' ', self::COLUMNS[$table]);
        if (array_diff(array_keys($row), $columns)) throw new RuntimeException('ACS_TESTPACK_SCHEMA_INVALID:'.$table);
        $values = array_map(static fn($value): string => is_int($value)
            ? (string)$value : "'".$db->escape_string($value)."'", $row);
        self::query('INSERT INTO `'.TABLE_PREFIX.$table.'` (`'.implode('`,`', array_keys($row))
            .'`) VALUES ('.implode(',', $values).')','ACS_TESTPACK_WRITE_FAILED:'.$table);
        $id = (int)$db->insert_id();
        if ($id < 1) throw new RuntimeException('ACS_TESTPACK_INSERT_ID_MISSING:'.$table);
        return $id;
    }

    private static function ledger(): ?array
    {
        $row = self::row('af_kb_log', "type='".self::LEDGER_TYPE."' AND `key`='".AF_ACS_TestpackDefinitions::SHOP."' AND action='install'");
        if (!$row) return null;
        $ledger = json_decode($row['diff_json'], true);
        if (($ledger['version'] ?? null) !== 1 || !is_int($ledger['shop'] ?? null) || $ledger['shop'] < 1
            || !is_array($ledger['kb'] ?? null) || !is_array($ledger['slots'] ?? null)
            || !is_array($ledger['category'] ?? null)) {
            throw new RuntimeException('ACS_TESTPACK_PROVENANCE_INVALID');
        }
        global $db;
        $extensions = self::query('SELECT diff_json FROM `'.TABLE_PREFIX."af_kb_log` WHERE type='".self::LEDGER_TYPE
            ."' AND `key`='".AF_ACS_TestpackDefinitions::SHOP."' AND action='extend_ep' ORDER BY id");
        while ($extension = $db->fetch_array($extensions)) {
            $data = json_decode($extension['diff_json'], true);
            if (($data['version'] ?? null) !== 1 || ($data['shop'] ?? null) !== $ledger['shop']
                || ($data['category'] ?? null) !== $ledger['category'] || !is_array($data['kb'] ?? null)
                || !is_array($data['slots'] ?? null) || !$data['kb'] || array_diff_key($data['kb'],$data['slots'])
                || array_diff_key($data['slots'],$data['kb'])) {
                throw new RuntimeException('ACS_TESTPACK_PROVENANCE_INVALID');
            }
            foreach ($data['kb'] as $key=>$id) {
                $slot = $data['slots'][$key];
                if (!in_array($key,AF_ACS_TestpackDefinitions::EP_ITEMS,true) || !is_int($id) || $id < 1
                    || !is_int($slot) || $slot < 1 || isset($ledger['kb'][$key]) || isset($ledger['slots'][$key])
                    || in_array($id,$ledger['kb'],true) || in_array($slot,$ledger['slots'],true)) {
                    throw new RuntimeException('ACS_TESTPACK_PROVENANCE_INVALID');
                }
                $ledger['kb'][$key] = $id;
                $ledger['slots'][$key] = $slot;
            }
        }
        return $ledger;
    }

    /** Load owner APIs only on this ACP route. Failed checks carry safe reason codes. */
    private static function prerequisites(array &$checks): void
    {
        global $db, $mybb;
        foreach (['knowledgebase','advancedshop','advancedinventory','charactersheets','advancedcombatsystem','balance'] as $addon) {
            $checks[$addon] = af_is_addon_enabled($addon) ? '' : 'ADDON_DISABLED';
        }
        $writer = isset($db->read_link, $db->write_link) && $db->write_link instanceof mysqli;
        $checks['MySQL writer'] = $writer ? '' : 'MYSQL_WRITER_UNAVAILABLE';
        if ($writer) {
            foreach (self::COLUMNS + ['af_kb_types'=>'id type type_key mechanic_key is_active active sortorder title_ru title_en'] as $table => $columns) {
                if (!$db->table_exists($table)) {
                    $checks[$table] = 'TABLE_MISSING';
                    continue;
                }
                $name = TABLE_PREFIX.$table;
                $result = self::query('SHOW COLUMNS FROM `'.$name.'`');
                $actual = [];
                while ($column = $db->fetch_array($result)) $actual[] = $column['Field'];
                $missing = array_diff(explode(' ', $columns), $actual);
                $checks[$table] = $missing ? 'COLUMNS_MISSING: '.implode(', ', $missing) : '';
                if (isset(self::COLUMNS[$table])) {
                    $safe = $db->escape_string($name);
                    $result = self::query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$safe}'");
                    if (strcasecmp((string)$db->fetch_field($result,'ENGINE'),'InnoDB') !== 0) {
                        $checks[$table] = ltrim($checks[$table].' INNODB_REQUIRED');
                    }
                }
            }
            foreach (['af_kb_entries'=>['type','key'], 'af_shop_shops'=>['code']] as $table => $identity) {
                if ($checks[$table] !== '') continue;
                $indexes = [];
                $result = self::query('SHOW INDEX FROM `'.TABLE_PREFIX.$table.'`');
                while ($index = $db->fetch_array($result)) {
                    if ((int)$index['Non_unique'] === 0) {
                        $indexes[$index['Key_name']][(int)$index['Seq_in_index']] = $index['Sub_part'] === null ? $index['Column_name'] : null;
                    }
                }
                $unique = false;
                foreach ($indexes as $columns) {
                    ksort($columns);
                    if (array_values($columns) === $identity) $unique = true;
                }
                if (!$unique) $checks[$table] = 'UNIQUE_IDENTITY_MISSING';
            }
            foreach (['af_advinv_items','af_advinv_equipped','af_cs_sheets','af_balance','af_balance_tx'] as $table) {
                $checks[$table] = $db->table_exists($table) ? '' : 'TABLE_MISSING';
            }
        }
        $checks['Настройка KB'] = !empty($mybb->settings['af_knowledgebase_enabled']) ? '' : 'KB_SETTING_DISABLED';
        $checks['Настройка Shop'] = (int)($mybb->settings['af_advancedshop_enabled'] ?? 1) === 1 ? '' : 'SHOP_SETTING_DISABLED';
        try {
            require_once __DIR__.'/../../advancedcombatsystem.php';
            af_advancedcombatsystem_migrations()->assertInstalled();
            $checks['Схема ACS'] = '';
        } catch (Throwable $error) {
            $checks['Схема ACS'] = 'ACS_SCHEMA_UNAVAILABLE: '.self::safeCode($error);
        }
        if ($checks['knowledgebase'] === '') {
            @require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
            $checks['Контракт KB'] = self::missingFunctions([
                'af_kb_arpg_primary_elements','af_kb_arpg_character_stat_registry','af_kb_find_type_row',
                'af_kb_arpg_read_element','af_kb_arpg_envelope_defaults','af_kb_default_type_profile_payload_arpg',
                'af_kb_validate_arpg_entry_by_type','af_kb_arpg_public_mechanics_errors',
                'af_kb_arpg_service_mechanics_errors','af_kb_arpg_prepare_bestiary_ability_ref',
                'af_kb_ability_catalog_metadata_valid','af_kb_arpg_acs_lookup','af_kb_url',
                'af_kb_arpg_bestiary_ability_pin','af_kb_arpg_acs_reference_matches_row','af_kb_arpg_math_modifier_errors',
            ]);
            if ($checks['Контракт KB'] === '' && ($checks['af_kb_types'] ?? null) === ''
                && ($checks['af_kb_entries'] ?? null) === '') {
                foreach (['arpg_origin','arpg_archetype','arpg_ability','arpg_bestiary','arpg_item','arpg_mechanics','arpg_element'] as $type) {
                    $checks[$type] = !empty(af_kb_find_type_row($type)['active']) ? '' : 'KB_TYPE_MISSING_OR_INACTIVE';
                }
                $fire = af_kb_arpg_read_element('fire');
                $checks['arpg_element:fire'] = $fire['supported'] && ($fire['root_element'] ?? null) === 'fire'
                    ? '' : 'KB_FIRE_UNAVAILABLE';
            }
        }
        if ($checks['advancedshop'] === '') {
            @require_once AF_ADDONS.'advancedshop/advancedshop.php';
            $checks['Контракт Shop'] = self::missingFunctions([
                'af_advancedshop_slot_payload_from_source','af_advancedshop_assert_source_matches_shop',
                'af_advancedshop_money_to_minor','af_advancedshop_url','mb_strtolower',
            ]);
        }
        if ($checks['advancedinventory'] === '') {
            @require_once AF_ADDONS.'advancedinventory/advancedinventory.php';
            $checks['Контракт Inventory'] = self::missingFunctions(['af_inv_candidate_slots_for_item','af_inv_add_item']);
        }
        if ($checks['charactersheets'] === '') {
            @require_once AF_ADDONS.'charactersheets/modules/combat_snapshot.php';
            $checks['Источник CharacterSheets'] = self::missingFunctions(['af_charactersheets_prepare_combat_snapshot']);
        }
    }

    private static function missingFunctions(array $names): string
    {
        $missing = array_filter($names, static fn(string $name): bool => !function_exists($name));
        return $missing ? 'API_MISSING: '.implode(', ', $missing) : '';
    }

    private static function validate(string $type, array $rules): array
    {
        $payload = af_kb_arpg_envelope_defaults($type);
        $payload['rules'] = array_replace($payload['rules'], af_kb_default_type_profile_payload_arpg($type), $rules);
        $errors = [];
        $payload = af_kb_validate_arpg_entry_by_type($type,$payload,$errors);
        $errors = array_merge($errors, af_kb_arpg_public_mechanics_errors($payload['rules']));
        if ($type === 'arpg_mechanics') {
            foreach ($payload['rules']['entries'] as $entry) {
                $errors = array_merge($errors,af_kb_arpg_service_mechanics_errors($payload['rules']['service_kind'],$entry));
            }
        }
        return [$payload,$errors];
    }

    private static function writeEntry(string $key, array $definition, int $uid): int
    {
        $type = $definition['type'];
        $rules = $definition['rules'];
        if ($type === 'arpg_bestiary') {
            $errors = [];
            foreach ($rules['ability_keys'] as &$ability) $ability = af_kb_arpg_prepare_bestiary_ability_ref($ability,$errors);
            unset($ability);
            if ($errors) throw new RuntimeException('ACS_TESTPACK_PIN_UNAVAILABLE:'.$key);
        }
        [$payload,$errors] = self::validate($type,$rules);
        if ($errors) throw new RuntimeException('ACS_TESTPACK_KB_INVALID:'.$key);
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $meta = ['kb_type'=>$type,'rules'=>$payload['rules'],'ui'=>$payload['ui']];
        if ($definition['catalog']) {
            if (!af_kb_ability_catalog_metadata_valid($definition['catalog'])) throw new RuntimeException('ACS_TESTPACK_KB_INVALID:'.$key);
            $meta['ability_catalog'] = $definition['catalog'];
        }
        $id = self::insert('af_kb_entries',[
            'type'=>$type,'key'=>$key,'title_ru'=>$definition['title'],'short_ru'=>$definition['description'],
            'short_en'=>'','body_ru'=>$definition['description'],'body_en'=>'','tech_ru'=>'','tech_en'=>'',
            'data_json'=>$json,'meta_json'=>json_encode($meta,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'item_kind'=>$type === 'arpg_item' ? $rules['item_kind'] : '', 'active'=>1,'updated_at'=>TIME_NOW,
        ]);
        self::insert('af_kb_blocks',[
            'entry_id'=>$id,'block_key'=>'data','content_ru'=>'','content_en'=>'','data_json'=>$json,'sortorder'=>9999,
        ]);
        self::insert('af_kb_log',['uid'=>$uid,'action'=>'create','type'=>$type,'key'=>$key,
            'diff_json'=>json_encode(['provenance'=>self::LEDGER_TYPE,'id'=>$id],JSON_THROW_ON_ERROR),'dateline'=>TIME_NOW]);
        return $id;
    }

    private static function shopSlot(array $shop, int $shopId, int $categoryId, int $kbId, int $price, int $sortorder): int
    {
        $source = af_advancedshop_slot_payload_from_source('kb',['kb_id'=>$kbId]);
        af_advancedshop_assert_source_matches_shop($shop,$source);
        unset($source['appearance_preset']);
        return self::insert('af_shop_slots',$source + ['shop_id'=>$shopId,'cat_id'=>$categoryId,
            'price'=>af_advancedshop_money_to_minor((string)$price),'currency'=>'credits','enabled'=>1,'stock'=>-1,
            'sortorder'=>$sortorder]);
    }

    private static function lockExpression(): string
    {
        global $db;
        $prefix = $db->escape_string(TABLE_PREFIX);
        return "CONCAT('acs_testpack_', LEFT(SHA2(CONCAT(DATABASE(), ':', '{$prefix}'), 256), 32))";
    }

    private static function install(array $entries,int $uid): bool
    {
        global $db;
        $lock = self::lockExpression();
        $result = self::query("SELECT GET_LOCK({$lock}, 5) AS acquired");
        if ((int)$db->fetch_field($result,'acquired') !== 1) throw new RuntimeException('ACS_TESTPACK_BUSY');
        $readLink = $db->read_link;
        $db->read_link = $db->write_link; // Owner API reads must see uncommitted rows on this connection.
        try {
            if (self::ledger() !== null) return false;
            self::query('START TRANSACTION');
            try {
                foreach ($entries as $key => $entry) {
                    $type = $entry['type'];
                    if (self::row('af_kb_entries',"type='{$type}' AND `key`='{$key}'")) {
                        throw new RuntimeException('ACS_TESTPACK_FOREIGN_KEY:'.$type.':'.$key);
                    }
                }
                $code = AF_ACS_TestpackDefinitions::SHOP;
                if (self::row('af_shop_shops',"code='{$code}'")) throw new RuntimeException('ACS_TESTPACK_FOREIGN_KEY:'.$code);
                $ids = [];
                foreach ($entries as $key => $entry) $ids[$key] = self::writeEntry($key,$entry,$uid);
                $shop = ['code'=>$code,'title_ru'=>'ACS — Испытательный арсенал','enabled'=>1,
                    'settings_json'=>json_encode(['mechanic_key'=>'arpg'],JSON_THROW_ON_ERROR)];
                $shopId = self::insert('af_shop_shops',$shop);
                $categoryId = self::insert('af_shop_categories',['shop_id'=>$shopId,'title'=>'Учебное снаряжение',
                    'description'=>'Предметы для ручной проверки ACS.']);
                $slots = [];
                foreach ($entries as $key => $entry) {
                    if ($entry['type'] !== 'arpg_item') continue;
                    $slots[$key] = self::shopSlot($shop,$shopId,$categoryId,$ids[$key],$entry['price'],count($slots));
                }
                self::insert('af_kb_log',[
                    'uid'=>$uid,'action'=>'install','type'=>self::LEDGER_TYPE,'key'=>$code,'dateline'=>TIME_NOW,
                    'diff_json'=>json_encode(['version'=>1,'kb'=>$ids,'shop'=>$shopId,
                        'category'=>[AF_ACS_TestpackDefinitions::CATEGORY=>$categoryId],'slots'=>$slots],JSON_THROW_ON_ERROR),
                ]);
                self::query('COMMIT');
            } catch (Throwable $error) {
                $db->write_query('ROLLBACK', 1);
                throw $error;
            }
            return true;
        } finally {
            $db->read_link = $readLink;
            $db->write_query("SELECT RELEASE_LOCK({$lock})", 1);
        }
    }

    private static function codes(array $diagnostics): array
    {
        return array_values(array_unique(array_map(static fn(array $row): string => (string)($row['code'] ?? 'source_invalid'),
            array_filter($diagnostics, static fn(array $row): bool => ($row['severity'] ?? 'error') === 'error'))));
    }

    private static function safeCode(Throwable $error): string
    {
        $code = $error->getMessage();
        if (in_array($code,['ACS_DEFINITION_VERSION_CONFLICT','ACS_DEFINITION_LIMIT'],true)) return $code;
        return preg_match('/\A(?:ACS_TESTPACK_[A-Z_]+(?::[a-z0-9_]+){0,2}|[a-z][a-z0-9_]{3,100})\z/D',$code) ? $code : 'ACS_TESTPACK_CHECK_FAILED';
    }

    /** Preserve JSON object/list types and untouched fields in each stored projection. */
    private static function patchJson(mixed $original, mixed $before, mixed $after): mixed
    {
        if ($before === $after) return $original;
        if (!is_array($before) || !is_array($after)) return $after;
        $values = (array)$original;
        foreach (array_diff_key($before,$after) as $key=>$ignored) unset($values[$key]);
        foreach ($after as $key=>$value) {
            $values[$key] = array_key_exists($key,$before)
                ? self::patchJson($values[$key] ?? null,$before[$key],$value) : $value;
        }
        return is_object($original) ? (object)$values : $values;
    }

    /** Plan additions only for unclaimed identities in the ledger's own Shop. */
    private static function epAddition(string $key, array $entry, array $ledger, string $suffix, bool $allowEp): array
    {
        $item = ['id'=>0,'type'=>'arpg_item','changes'=>[],'manual'=>[],'problem'=>'','writes'=>[]];
        if (!$allowEp) {
            $item['problem'] = 'Добавление требует готовых KB, Shop и Inventory.';
            return $item;
        }
        $shopId = (int)$ledger['shop'];
        $categoryId = (int)($ledger['category'][AF_ACS_TestpackDefinitions::CATEGORY] ?? 0);
        $shop = self::row('af_shop_shops','shop_id='.$shopId,$suffix);
        $category = self::row('af_shop_categories','cat_id='.$categoryId.' AND shop_id='.$shopId,$suffix);
        if (!$shop || $shop['code'] !== AF_ACS_TestpackDefinitions::SHOP || empty($shop['enabled']) || empty($category['enabled'])) {
            $item['problem'] = 'Магазин или категория из ledger недоступны.';
            return $item;
        }
        $existing = self::row('af_kb_entries',"type='arpg_item' AND `key`='{$key}'",$suffix);
        $slot = self::row('af_shop_slots',"shop_id={$shopId} AND kb_type='arpg_item' AND kb_key='{$key}'",$suffix);
        if ($existing || $slot || isset($ledger['slots'][$key])) {
            $item['problem'] = 'Обнаружена запись или позиция без подтверждённой пары в ledger.';
            $item['manual']['identity'] = ['kb_id'=>$existing['id'] ?? null,'slot_id'=>$slot['slot_id'] ?? null];
            return $item;
        }
        try {
            af_advancedshop_assert_source_matches_shop($shop,['source_type'=>'kb','kb_type'=>'arpg_item']);
        } catch (RuntimeException $error) {
            $item['problem'] = 'Настройки магазина не принимают arpg_item.';
            return $item;
        }
        [, $errors] = self::validate('arpg_item',$entry['rules']);
        if ($errors) {
            $item['problem'] = 'Определение EP отклонено валидатором KB.';
            $item['manual']['validation'] = $errors;
            return $item;
        }
        $item['changes']['add'] = ['title'=>$entry['title'],'credits'=>$entry['price'],'math_modifiers'=>$entry['rules']['math_modifiers']];
        $item['add'] = ['definition'=>af_kb_arpg_acs_fingerprint($entry),'shop'=>af_kb_arpg_acs_fingerprint($shop),
            'category'=>af_kb_arpg_acs_fingerprint($category)];
        return $item;
    }

    /** The installation ledger establishes ownership. Custom mechanics remain as stored. */
    private static function repairPlan(array $entries, array $ledger, bool $allowEp, bool $lock = false): array
    {
        global $db;
        $plan = $pins = [];
        $suffix = $lock ? ' FOR UPDATE' : '';
        foreach ($entries as $key => $entry) {
            $type = $entry['type'];
            $id = (int)($ledger['kb'][$key] ?? 0);
            if (!$id && in_array($key,AF_ACS_TestpackDefinitions::EP_ITEMS,true)) {
                $plan[$key] = self::epAddition($key,$entry,$ledger,$suffix,$allowEp);
                continue;
            }
            $plan[$key] = ['id'=>$id, 'type'=>$type, 'changes'=>[], 'manual'=>[], 'problem'=>'', 'writes'=>[]];
            $item = &$plan[$key];
            $row = self::row('af_kb_entries', "id={$id} AND type='{$type}' AND `key`='{$key}'",$suffix);
            if (!$row || !$row['active']) {
                $item['problem'] = 'Запись отсутствует, заменена или отключена.';
                unset($item);
                continue;
            }
            if ($allowEp && in_array($key,AF_ACS_TestpackDefinitions::EP_ITEMS,true)) {
                $slotId = (int)($ledger['slots'][$key] ?? 0);
                $shopId = (int)$ledger['shop'];
                $categoryId = (int)($ledger['category'][AF_ACS_TestpackDefinitions::CATEGORY] ?? 0);
                if (!self::row('af_shop_slots',"slot_id={$slotId} AND shop_id={$shopId} AND cat_id={$categoryId}"
                    ." AND source_type='kb' AND source_ref_id={$id} AND kb_id={$id} AND kb_type='arpg_item' AND kb_key='{$key}' AND enabled=1",$suffix)) {
                    $item['manual']['shop'] = ['ledger_slot_id'=>$slotId, 'review'=>'Проверьте существующую позицию в Shop.'];
                }
            }
            $issues = [];
            $source = af_kb_arpg_acs_source($row,$issues);
            $old = $source['rules'];
            $data = json_decode($row['data_json']);
            $meta = json_decode($row['meta_json']);
            $blockRows = self::query('SELECT id,data_json FROM `'.TABLE_PREFIX."af_kb_blocks` WHERE entry_id={$id} AND block_key='data' ORDER BY id LIMIT 2".$suffix);
            $block = $db->fetch_array($blockRows);
            if ($issues || !is_object($data->rules ?? null) || !is_object($meta->rules ?? null)
                || !$block || $db->fetch_array($blockRows) || ($old['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA) {
                $item['problem'] = 'Проверьте проекции KB и блок данных отдельно.';
                unset($item);
                continue;
            }
            $blockData = json_decode($block['data_json']);
            if (!is_object($blockData->rules ?? null)
                || af_kb_arpg_acs_fingerprint($blockData->rules) !== $source['fingerprint']) {
                $item['problem'] = 'Блок данных отличается от механической записи. Нужна отдельная сверка в KB.';
                unset($item);
                continue;
            }
            $new = $old;
            if ($type === 'arpg_ability') {
                $new = af_kb_arpg_omit_empty_ability_timing($old);
                // Old public ability forms also materialized empty service-only settings.
                if (($new['service_kind'] ?? null) === '') unset($new['service_kind']);
                $visibility = $new['visibility'] ?? null;
                if (is_array($visibility) && count($visibility) === 3
                    && ($visibility['catalog'] ?? null) === false && ($visibility['search'] ?? null) === false
                    && ($visibility['internal'] ?? null) === false) unset($new['visibility']);
                foreach (($old['effects'] ?? []) as $index=>$effect) {
                    if (is_array($effect)) $new['effects'][$index] = af_kb_arpg_omit_empty_ability_timing($effect);
                }
            }
            if ($type === 'arpg_archetype') {
                if (!array_key_exists('accuracy_base',$old)) $new['accuracy_base'] = $entry['rules']['accuracy_base'];
                if (!array_key_exists('status_resist_base',$old) && !array_key_exists('status_resistance_base',$old)) {
                    $new['status_resist_base'] = $entry['rules']['status_resist_base'];
                }
            }
            if ($type === 'arpg_origin' && !array_key_exists('resistances',$old) && !array_key_exists('resists',$old)) {
                $new['resistances'] = $entry['rules']['resistances'];
            }
            if ($type === 'arpg_bestiary') {
                $expectedKeys = array_column($entry['rules']['ability_keys'],'_editor_ability_key');
                foreach (array_diff_key($expectedKeys,(array)($old['ability_keys'] ?? [])) as $index=>$abilityKey) {
                    $item['manual']['ability_keys.'.$index] = ['stored'=>null,'template'=>$abilityKey];
                }
                foreach (($old['ability_keys'] ?? []) as $index=>$ref) {
                    $abilityKey = is_array($ref) ? ($ref['ability_kb_key'] ?? null) : null;
                    if ($abilityKey !== ($expectedKeys[$index] ?? null)) {
                        $item['manual']['ability_keys.'.$index] = ['stored'=>$ref,'template'=>$expectedKeys[$index] ?? null];
                        continue;
                    }
                    if (!isset($pins[$abilityKey])) {
                        if ($key === 'acs_test_shadow_beast') {
                            $diagnostics = [];
                            af_kb_arpg_bestiary_ability_pin($ref,'ability_keys.'.$index,$diagnostics);
                            if ($diagnostics) $item['manual']['ability_keys.'.$index] = [
                                'stored'=>$ref, 'diagnostics'=>self::codes($diagnostics), 'review'=>'Сверьте способность и явно закрепите согласованную версию в KB.',
                            ];
                        }
                        continue;
                    }
                    [$from,$to] = $pins[$abilityKey];
                    if (isset($ref['ability_definition_version'],$ref['ability_fingerprint'])
                        && af_kb_arpg_acs_fingerprint($ref['ability_definition_version']) === af_kb_arpg_acs_fingerprint($from)
                        && $ref['ability_fingerprint'] === $from['fingerprint']) {
                        $new['ability_keys'][$index]['ability_definition_version'] = $to;
                        $new['ability_keys'][$index]['ability_fingerprint'] = $to['fingerprint'];
                    } else {
                        $item['manual']['ability_keys.'.$index] = ['stored'=>$ref,'template_pin'=>$from,'review'=>'Проверьте закреплённую версию в KB.'];
                    }
                }
            }
            $template = $entry['rules'];
            if ($type === 'arpg_bestiary') unset($template['ability_keys']); // Compared by key and pin above.
            [$expected,$errors] = self::validate($type,$template);
            if ($errors) throw new RuntimeException('ACS_TESTPACK_KB_INVALID:'.$key);
            $legacyElixirText='Товар для проверки покупки и хранения. Боевое восстановление ресурса не поддерживается.';
            $repairElixir=$allowEp && $key==='acs_test_energy_elixir' && empty($old['item']['on_use']['effects'])
                && $row['short_ru']===$legacyElixirText && $row['body_ru']===$legacyElixirText;
            if ($repairElixir) $new['item']['on_use']=$expected['rules']['item']['on_use'];
            foreach (array_unique(array_merge(array_keys($old),array_keys($expected['rules']))) as $field) {
                if ($field !== 'ability_keys' && af_kb_arpg_acs_fingerprint($new[$field] ?? null)
                    !== af_kb_arpg_acs_fingerprint($expected['rules'][$field] ?? null)) {
                    $item['manual'][$field] = ['stored'=>$old[$field] ?? null,'template'=>$expected['rules'][$field] ?? null];
                }
            }
            foreach (['title_ru'=>'title','short_ru'=>'description','body_ru'=>'description'] as $column=>$field) {
                if ($repairElixir && $column!=='title_ru') continue;
                if ($row[$column] !== $entry[$field]) $item['manual'][$column] = ['stored'=>$row[$column],'template'=>$entry[$field]];
            }
            if ($type === 'arpg_ability' && af_kb_arpg_acs_fingerprint($meta->ability_catalog ?? null)
                !== af_kb_arpg_acs_fingerprint($entry['catalog'])) {
                $item['manual']['ability_catalog'] = ['stored'=>$meta->ability_catalog ?? null, 'template'=>$entry['catalog']];
            }
            if ($new !== $old && !$item['manual']) {
                [, $errors] = self::validate($type,$new);
                if ($errors) {
                    $item['problem'] = implode('; ', $errors);
                    unset($item);
                    continue;
                }
                foreach (array_unique(array_merge(array_keys($old),array_keys($new))) as $field) {
                    if (($old[$field] ?? null) !== ($new[$field] ?? null) || array_key_exists($field,$old) !== array_key_exists($field,$new)) {
                        $item['changes'][$field] = ['before'=>$old[$field] ?? null,'after'=>$new[$field] ?? null];
                    }
                }
                $data->rules = self::patchJson($data->rules,$old,$new);
                if (($meta->rules->schema ?? null) === AF_KB_ARPG_META_SCHEMA && is_object($meta->rules->rules ?? null)) {
                    $meta->rules->rules = self::patchJson($meta->rules->rules,$old,$new);
                } else {
                    $meta->rules = self::patchJson($meta->rules,$old,$new);
                }
                $blockData->rules = self::patchJson($blockData->rules,$old,$new);
                $item['writes'] = ['data'=>$data,'meta'=>$meta,'block'=>$blockData,'block_id'=>(int)$block['id'],
                    'expected'=>af_kb_arpg_acs_fingerprint([$row['data_json'],$row['meta_json'],$block['data_json']])];
                if ($repairElixir) {
                    $item['writes']['description']=$entry['description'];
                    $item['changes']['description']=['before'=>$legacyElixirText,'after'=>$entry['description']];
                }
                if ($type === 'arpg_ability') {
                    $version = ['revision'=>$row['revision'] ?? $old['revision'] ?? null,
                        'declared_version'=>$old['version'] ?? null,'fingerprint'=>$source['fingerprint']];
                    $pins[$key] = [$version,array_replace($version,['fingerprint'=>af_kb_arpg_acs_fingerprint($data->rules)])];
                }
            }
            unset($item);
        }
        // An ability repair and every affected managed bestiary pin must advance together.
        $blockedAbilities = [];
        foreach ($entries as $key=>$entry) {
            if ($entry['type'] !== 'arpg_bestiary' || $plan[$key]['writes']) continue;
            foreach (array_column($entry['rules']['ability_keys'],'_editor_ability_key') as $abilityKey) {
                if (isset($pins[$abilityKey])) $blockedAbilities[$abilityKey] = true;
            }
        }
        if ($blockedAbilities) {
            foreach ($plan as &$item) {
                if (!$item['writes'] || !in_array($item['type'],['arpg_ability','arpg_bestiary'],true)) continue;
                $item['manual'] += $item['changes'];
                $item['changes'] = $item['writes'] = [];
                $item['problem'] = 'Связанные определения способностей и ссылки бестиария требуют ручной сверки.';
            }
            unset($item);
        }
        return $plan;
    }

    private static function repair(array $entries, string $expected, int $uid, bool $allowEp): int
    {
        global $db;
        $lock = self::lockExpression();
        $result = self::query("SELECT GET_LOCK({$lock}, 5) AS acquired");
        if ((int)$db->fetch_field($result,'acquired') !== 1) throw new RuntimeException('ACS_TESTPACK_BUSY');
        $readLink = $db->read_link;
        $db->read_link = $db->write_link;
        try {
            self::query('START TRANSACTION');
            $ledger = self::ledger();
            if ($ledger === null) throw new RuntimeException('ACS_TESTPACK_PROVENANCE_INVALID');
            $plan = self::repairPlan($entries,$ledger,$allowEp,true);
            if (!hash_equals(af_kb_arpg_acs_fingerprint($plan),$expected)) throw new RuntimeException('ACS_TESTPACK_PREVIEW_CHANGED');
            $count = 0;
            $addition = ['version'=>1,'shop'=>$ledger['shop'],'category'=>$ledger['category'],'kb'=>[],'slots'=>[]];
            foreach ($plan as $key=>$item) {
                if (isset($item['add'])) {
                    $shopId = (int)$ledger['shop'];
                    $categoryId = (int)$ledger['category'][AF_ACS_TestpackDefinitions::CATEGORY];
                    $shop = self::row('af_shop_shops','shop_id='.$shopId,' FOR UPDATE');
                    $last = self::query('SELECT COALESCE(MAX(sortorder), -1) AS last_sort FROM `'.TABLE_PREFIX
                        .'af_shop_slots` WHERE shop_id='.$shopId);
                    $id = self::writeEntry($key,$entries[$key],$uid);
                    $addition['kb'][$key] = $id;
                    $addition['slots'][$key] = self::shopSlot($shop,$shopId,$categoryId,$id,$entries[$key]['price'],
                        (int)$db->fetch_field($last,'last_sort') + 1);
                    ++$count;
                    continue;
                }
                if (!$item['writes']) continue;
                $write = $item['writes'];
                $quote = static fn(object $value): string => "'".$db->escape_string(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION))."'";
                $description='';
                if (isset($write['description'])) {
                    $text="'".$db->escape_string($write['description'])."'";
                    $description=',short_ru='.$text.',body_ru='.$text;
                }
                self::query('UPDATE `'.TABLE_PREFIX.'af_kb_entries` SET data_json='.$quote($write['data'])
                    .',meta_json='.$quote($write['meta']).$description.',updated_at='.TIME_NOW.' WHERE id='.$item['id']);
                self::query('UPDATE `'.TABLE_PREFIX.'af_kb_blocks` SET data_json='.$quote($write['block']).' WHERE id='.$write['block_id']);
                self::insert('af_kb_log',['uid'=>$uid,'action'=>'update','type'=>$item['type'],'key'=>$key,
                    'diff_json'=>json_encode(['provenance'=>self::LEDGER_TYPE,'repair'=>'ACS-TESTPACK-02',
                        'id'=>$item['id'],'changes'=>$item['changes']],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),'dateline'=>TIME_NOW]);
                ++$count;
            }
            if ($addition['kb']) {
                self::insert('af_kb_log',['uid'=>$uid,'action'=>'extend_ep','type'=>self::LEDGER_TYPE,
                    'key'=>AF_ACS_TestpackDefinitions::SHOP,'diff_json'=>json_encode($addition,JSON_THROW_ON_ERROR),'dateline'=>TIME_NOW]);
            }
            self::query('COMMIT');
            return $count;
        } catch (Throwable $error) {
            $db->write_query('ROLLBACK', 1);
            throw $error;
        } finally {
            $db->read_link = $readLink;
            $db->write_query("SELECT RELEASE_LOCK({$lock})", 1);
        }
    }

    private static function renderRepair(array $plan): void
    {
        global $mybb;
        echo '<h3>Обновить тестовый комплект</h3>'
            .'<p>Для каждого совпавшего ID журнала показаны безопасные изменения и поля для отдельной проверки в редакторе KB.</p><ul>';
        $hasWrites = false;
        foreach ($plan as $key=>$item) {
            echo '<li><code>'.self::esc($key).'</code> · ID '.$item['id'];
            if ($item['problem'] !== '') echo ' · '.self::esc($item['problem']);
            if ($item['manual']) {
                echo '<details><summary>Отличия для отдельной проверки в KB</summary><pre>'
                    .self::esc(json_encode($item['manual'],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)).'</pre></details>';
            }
            if ($item['changes']) {
                $hasWrites = true;
                echo '<details><summary>Безопасные изменения</summary><pre>'.self::esc(json_encode($item['changes'],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)).'</pre></details>';
            } elseif (!$item['manual'] && $item['problem'] === '') echo ' · Актуально';
            echo '</li>';
        }
        echo '</ul>';
        if (!$hasWrites) return;
        echo '<form method="post"><input type="hidden" name="my_post_key" value="'.self::esc($mybb->post_code).'">'
            .'<input type="hidden" name="acs_command" value="repair_testpack">'
            .'<input type="hidden" name="acs_repair_preview" value="'.self::esc(af_kb_arpg_acs_fingerprint($plan)).'">'
            .'<label><input type="checkbox" name="acs_confirm" value="1" required> Подтверждаю показанные безопасные изменения.</label> '
            .'<button type="submit" class="submit_button">Обновить тестовый комплект</button></form>';
    }

    private static function abilityCodes(string $key, int $uid): array
    {
        $adapter = new AF_ACS_KnowledgeBaseAdapter;
        $dto = $adapter->readDefinition('arpg_ability',$key,$uid);
        if (empty($dto['ready'])) {
            $codes = self::codes($dto['diagnostics'] ?? []);
            foreach ($dto['diagnostics'] ?? [] as $issue) {
                if (($issue['code'] ?? null) === 'source_changed_during_read'
                    && in_array($issue['path'] ?? null,['definition','definition.version','references'],true)) {
                    $codes[] = 'source_changed_during_read:'.$issue['path'];
                }
            }
            return array_values(array_unique($codes)) ?: ['ability_definition_unavailable'];
        }
        try {
            if (in_array($key,['acs_test_defender_stance','acs_test_stone_skin','acs_test_bandage'],true)) {
                $adapter->reactionDefinition($key.'_reaction',$uid);
            } else {
                AF_ACS_QueryService::compileAbility($dto);
            }
        } catch (Throwable $error) {
            return [self::safeCode($error)];
        }
        return [];
    }

    private static function readiness(array $entries, array $ledger, int $uid): void
    {
        require_once __DIR__.'/../Infrastructure/Adapters/RegistrationSource.php';
        require_once __DIR__.'/../Application/QueryService.php';
        $shopId = (int)$ledger['shop'];
        $categoryId = (int)($ledger['category'][AF_ACS_TestpackDefinitions::CATEGORY] ?? 0);
        $shop = self::row('af_shop_shops','shop_id='.$shopId);
        $shopValid = $shop && $shop['code'] === AF_ACS_TestpackDefinitions::SHOP && !empty($shop['enabled'])
            && self::row('af_shop_categories','cat_id='.$categoryId.' AND shop_id='.$shopId.' AND enabled=1');
        if ($shopValid) {
            $url = rtrim((string)$GLOBALS['mybb']->settings['bburl'],'/').'/'.af_advancedshop_url('shop',['shop'=>AF_ACS_TestpackDefinitions::SHOP]);
            echo '<p><a href="'.self::esc($url).'">ACS — Испытательный арсенал</a></p>';
        }
        echo '<h3>Готовность определений</h3><ul>';
        if (!$shopValid) echo '<li>Shop: shop_category_unavailable</li>';
        $ep = array_intersect_key($entries,array_fill_keys(AF_ACS_TestpackDefinitions::EP_ITEMS,true)) + [
            'acs_test_energy_elixir'=>$entries['acs_test_energy_elixir'],
        ];
        $shadow = array_intersect_key($entries,array_flip(['acs_test_shadow_beast','acs_test_beast_claw','acs_test_shadow_mark']));
        foreach (array_diff_key($entries,$ep,$shadow) + $ep + $shadow as $key => $entry) {
            if ($key === array_key_first($ep)) echo '</ul><h3>Определения и предметы EP</h3><ul>';
            if ($key === array_key_first($shadow)) echo '</ul><h3>Теневой зверь</h3><ul>';
            $type = $entry['type'];
            $row = af_kb_arpg_acs_lookup($type,$key);
            $codes = [];
            $slotProblem = '';
            $source=[];
            if (!$row || (int)$row['id'] !== (int)($ledger['kb'][$key] ?? 0) || empty($row['active'])) {
                $codes[] = 'provenance_object_missing_replaced_or_disabled';
            } else {
                try {
                    $diagnostics = [];
                    $source = af_kb_arpg_acs_source($row,$diagnostics);
                    $codes = self::codes($diagnostics);
                    [, $errors] = self::validate($type,$source['rules']);
                    foreach ($errors as $error) $codes[] = 'kb_validation: '.$error;
                    if (!$codes && $type === 'arpg_ability') {
                        $codes = self::abilityCodes($key,$uid);
                        if ($key === 'acs_test_beast_claw') {
                            $statusIssues = [];
                            $status = af_kb_arpg_acs_reference('status_def','acs_test_shadow_mark','status',$statusIssues);
                            $statusRow = af_kb_arpg_acs_lookup('arpg_mechanics','acs_test_shadow_mark');
                            $statusReady = !$statusIssues && !empty($status['resolved']) && $statusRow
                                && (int)$statusRow['id'] === (int)($ledger['kb']['acs_test_shadow_mark'] ?? 0)
                                && af_kb_arpg_acs_reference_matches_row($status,$statusRow,$statusIssues);
                            $matches = array_filter($source['rules']['effects'] ?? [], static fn($effect) =>
                                is_array($effect) && ($effect['effect_type'] ?? null) === 'status'
                                && ($effect['status_key'] ?? null) === 'acs_test_shadow_mark');
                            if (count($matches) !== 1) $codes[] = 'shadow_mark_reference_unexpected';
                            if (!$statusReady) $codes[] = 'shadow_mark_pin_unverified';
                            $slotProblem .= $statusReady && count($matches) === 1
                                ? ' · Версия, fingerprint статуса и ссылка согласованы' : ' · Требуется сверка ссылки на статус';
                        }
                    } elseif (!$codes && in_array($type,['arpg_origin','arpg_archetype'],true)) {
                        $codes = self::codes(af_kb_arpg_normalize_entry($row)['diagnostics']);
                    } elseif (!$codes && $type === 'arpg_bestiary') {
                        if ($key === 'acs_test_shadow_beast') {
                            $pins = [];
                            $abilityKeys = $source['rules']['ability_keys'] ?? [];
                            if (array_column($abilityKeys,'ability_kb_key') !== ['acs_test_beast_claw']) {
                                $pins[] = ['code'=>'shadow_beast_ability_reference_unexpected','severity'=>'error'];
                            }
                            foreach ($abilityKeys as $index=>$ref) {
                                if (is_array($ref)) af_kb_arpg_bestiary_ability_pin($ref,'ability_keys.'.$index,$pins);
                            }
                            $slotProblem .= $pins ? ' · Pin способности: '.implode(', ',self::codes($pins)) : ' · Pin способности согласован';
                        }
                        $registration = new AF_ACS_RegistrationSource;
                        $dto = $registration->read('monster',$key,$uid);
                        if (empty($dto['ready'])) {
                            $codes = self::codes($dto['diagnostics'] ?? []) ?: ['registration_source_unavailable'];
                        } else {
                            foreach (array_keys($registration->definitions($dto,$uid)) as $ability) {
                                array_push($codes,...self::abilityCodes($ability,$uid));
                            }
                        }
                    } elseif (!$codes && $type === 'arpg_item') {
                        $meta = af_kb_decode_json($row['meta_json']);
                        $meta['kb_type'] = 'arpg_item';
                        $target = af_advancedshop_detect_inventory_target_from_kb_meta($meta);
                        if ($target['slot'] !== 'equipment') $codes[] = 'inventory_destination_unavailable';
                        $expected = $source['rules']['item']['equip']['slot'] ?? null;
                        if ($expected !== null) {
                            $slots = af_inv_candidate_slots_for_item(['entity'=>'equipment','subtype'=>$target['subtype'],'meta_json'=>$row['meta_json']]);
                            $candidates = $expected === 'accessory' ? ['ring_1','ring_2','amulet','accessory_1','accessory_2'] : [$expected];
                            if (!array_intersect($candidates,$slots)) $codes[] = 'inventory_equip_slot_unavailable';
                        }
                        if (in_array($key,AF_ACS_TestpackDefinitions::EP_ITEMS,true)) {
                            if (af_kb_arpg_acs_fingerprint($source['rules']['math_modifiers'] ?? null)
                                !== af_kb_arpg_acs_fingerprint($entry['rules']['math_modifiers'])) $codes[] = 'ep_modifier_template_differs';
                            $slotProblem .= $codes ? ' · Контракт EP требует сверки' : ' · Контракт EP принят KB';
                        }
                    }
                } catch (Throwable $error) {
                    $codes[] = self::safeCode($error);
                }
            }
            if ($key === 'acs_test_energy_elixir') {
                $effect=$source['rules']['item']['on_use']['effects']??[];
                $slotProblem .= $effect===[['op'=>'add_ep','value'=>30]]?' · +30 EP · Revision 3':' · Определение +30 EP требует обновления';
            }
            if ($type === 'arpg_item') {
                $slotId = (int)($ledger['slots'][$key] ?? 0);
                $kbId = (int)($ledger['kb'][$key] ?? 0);
                $linked = $shopValid && $row && (int)$row['id'] === $kbId && self::row('af_shop_slots',
                    "slot_id={$slotId} AND shop_id={$shopId} AND cat_id={$categoryId} AND source_type='kb' AND source_ref_id={$kbId} AND kb_id={$kbId} AND kb_type='arpg_item' AND kb_key='{$key}' AND enabled=1");
                $slotProblem .= $linked ? ' · Shop: позиция связана' : ' · Shop: shop_slot_unlinked';
            }
            $title = self::esc($row['title_ru'] ?? $entry['title']);
            if ($row && (int)$row['id'] === (int)($ledger['kb'][$key] ?? 0) && $type !== 'arpg_mechanics') {
                $url = rtrim((string)$GLOBALS['mybb']->settings['bburl'],'/').'/'.af_kb_url(['type'=>$type,'key'=>$key]);
                $title = '<a href="'.self::esc($url).'">'.$title.'</a>';
            }
            $ok = match ($type) {
                'arpg_bestiary' => 'источник регистрации готов',
                'arpg_ability' => 'DTO нормализован и принят компилятором',
                default => 'KB valid',
            };
            echo '<li>'.$title.' <code>'.self::esc($key).'</code> — '.self::esc($codes ? implode(', ', $codes) : $ok)
                .self::esc($slotProblem).'</li>';
        }
        echo '</ul><p>Боевой запуск, покупка и экипировка проверяются вручную на выбранном аккаунте.</p>';
    }

    public static function render(AF_ACS_AuthorizationService $auth): void
    {
        global $mybb;
        $auth->requirePermission('admin.schema.manage');
        echo '<h2>Тестовый комплект ACS</h2><p>Установить тестовый комплект ACS</p>'
            .'<p>После подтверждения будут добавлены определения KB и отдельный магазин.</p>';

        $checks = [];
        $entries = [];
        $failure = '';
        $stage = 'ACS_TESTPACK_BOOTSTRAP_ERROR';
        try {
            self::prerequisites($checks);
            $stage = 'ACS_TESTPACK_DEFINITIONS_ERROR';
            @require_once __DIR__.'/TestpackDefinitions.php';
            if (($checks['Контракт KB'] ?? null) === '') {
                $elements = af_kb_arpg_primary_elements();
                if (count($elements) !== 17) throw new RuntimeException('ACS_TESTPACK_ELEMENT_REGISTRY_INVALID');
                $entries = AF_ACS_TestpackDefinitions::entries(af_kb_arpg_character_stat_registry(), $elements);
                if (!$entries) throw new RuntimeException('ACS_TESTPACK_DEFINITIONS_EMPTY');
            }
        } catch (Throwable $error) {
            $failure = $error instanceof Error ? $stage : self::safeCode($error);
        }
        $ready = $failure === '' && $entries && !array_filter($checks);
        $repairReady = $failure === '' && $entries && !array_filter(array_intersect_key($checks,array_flip([
            'knowledgebase','MySQL writer','af_kb_entries','af_kb_blocks','af_kb_log','af_kb_types','Контракт KB','Настройка KB',
        ])));
        echo '<h3>Зависимости</h3><table class="general"><thead><tr><th>Компонент</th><th>Состояние</th></tr></thead><tbody>';
        foreach ($checks as $name => $reason) {
            echo '<tr><td>'.self::esc($name).'</td><td>'.($reason === '' ? 'Доступно' : self::esc($reason)).'</td></tr>';
        }
        echo '</tbody></table>';
        if ($entries) {
            echo '<details open><summary>Состав комплекта</summary><ul>';
            foreach ($entries as $key => $entry) {
                echo '<li>'.self::esc($entry['title'].' · '.$entry['type'].' / '.$key)
                    .($entry['price'] > 0 ? ' · '.$entry['price'].' credits' : '').'</li>';
            }
            echo '</ul><p>Магазин «ACS — Испытательный арсенал» с одной категорией учебных товаров.</p></details>';
        } else {
            echo '<p>Список записей недоступен. Проверьте контракт KB и диагностику ниже.</p>';
        }

        $ledger = null;
        $created = false;
        $repaired = null;
        $uid = (int)$mybb->user['uid'];
        try {
            if (($checks['af_kb_log'] ?? null) === '') $ledger = self::ledger();
            if ($mybb->request_method === 'post') {
                if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                    throw new RuntimeException('ACS_TESTPACK_CSRF_INVALID');
                }
                $command = $mybb->get_input('acs_command');
                if (!in_array($command,['install_testpack','repair_testpack'],true) || $mybb->get_input('acs_confirm') !== '1') {
                    throw new RuntimeException('ACS_TESTPACK_CONFIRMATION_REQUIRED');
                }
                if ($command === 'repair_testpack') {
                    if (!$ledger || !$repairReady) throw new RuntimeException('ACS_TESTPACK_DEPENDENCY_UNAVAILABLE');
                    $repaired = self::repair($entries,$mybb->get_input('acs_repair_preview'),$uid,$ready);
                    $ledger = self::ledger();
                } elseif ($ledger === null) {
                    if (!$ready) throw new RuntimeException('ACS_TESTPACK_DEPENDENCY_UNAVAILABLE');
                    $created = self::install($entries,$uid);
                    $ledger = self::ledger();
                    if ($ledger === null) throw new RuntimeException('ACS_TESTPACK_PROVENANCE_INVALID');
                    if ($created && function_exists('log_admin_action')) {
                        log_admin_action('acs_install_testpack',AF_ACS_TestpackDefinitions::SHOP);
                    }
                }
            }
        } catch (Throwable $error) {
            if ($failure === '') $failure = self::safeCode($error);
        }

        $state = $failure !== '' || (!$ready && !$ledger) ? 'ошибка' : ($ledger ? 'установлен' : 'не установлен');
        echo '<p><strong>Статус: '.$state.'</strong></p>';
        if ($failure !== '' || !$ready) {
            echo '<p class="error">'.self::esc($failure ?: 'ACS_TESTPACK_DEPENDENCY_UNAVAILABLE').'</p>';
        }
        if ($ledger) {
            echo $created ? '<p>Тестовый комплект установлен.</p>' : '<p>Тестовый комплект уже установлен.</p>';
            if ($repairReady || $ready) {
                try {
                    if ($repaired !== null) echo '<p role="status">Добавлено или обновлено записей: '.(int)$repaired.'.</p>';
                    if ($repairReady) self::renderRepair(self::repairPlan($entries,$ledger,$ready));
                    if ($ready) self::readiness($entries,$ledger,$uid);
                } catch (Throwable $error) {
                    echo '<p class="error">Ошибка проверки: '.self::esc(self::safeCode($error)).'</p>';
                }
            }
        } elseif ($ready) {
            echo '<form method="post" action="index.php?module=advancedfunctionality&amp;af_view=advancedcombatsystem&amp;acs_section=testpack">'
                .'<input type="hidden" name="my_post_key" value="'.self::esc($mybb->post_code).'">'
                .'<input type="hidden" name="acs_command" value="install_testpack">'
                .'<label><input type="checkbox" name="acs_confirm" value="1" required> Подтверждаю создание перечисленных записей.</label> '
                .'<button type="submit" class="submit_button">Установить тестовый комплект ACS</button></form>';
        }
        echo '<p>Порядок подготовки персонажа и боя приведён в <a href="https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/main/docs/design/acs/ACS_TESTPACK_01_MANUAL_SETUP.md">инструкции ручной приёмки</a>.</p>';
    }
}
