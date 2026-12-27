<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/CapabilityValidator.php';

/** Authenticated, owner-authorized KB reads. No JSON parser, migrations or writes. */
final class AF_ACS_KnowledgeBaseAdapter
{
    public static function removalEffect(array $dto,array $effect):array
    {
        require_once __DIR__.'/../../Domain/Effects.php';$p=$effect['parameters']??[];$index=$effect['source_index']??null;
        if(($dto['ready']??null)!==true||($effect['supported']??null)!==true||!is_int($index)||($dto['data']['definition']['effects'][$index]??null)!==($effect['raw']??null)
            ||!in_array($p['effect_type']??null,['cleanse','dispel'],true))throw new AF_ACS_FormulaError('status_removal_reference_invalid');
        if(array_key_exists('mass',$p)&&!is_bool($p['mass']))throw new AF_ACS_FormulaError('status_removal_policy_invalid');
        if((($p['mass']??false)&&array_key_exists('limit',$p))||(!(($p['mass']??false))&&array_key_exists('limit',$p)&&$p['limit']===null))throw new AF_ACS_FormulaError('status_removal_policy_invalid');
        $policy=['kind'=>$p['effect_type'],'categories'=>(array_key_exists('categories',$p)?$p['categories']:[]),'limit'=>($p['mass']??false)?null:(array_key_exists('limit',$p)?$p['limit']:1),
            'remove_stacks'=>$p['remove_stacks']??null,'chance'=>array_key_exists('chance',$p)?$p['chance']:100];
        if((array_key_exists('chance_scope',$p)&&$p['chance_scope']!=='operation')||($policy['chance']<100&&($policy['limit']===null||$policy['limit']>1)&&($p['chance_scope']??null)!=='operation'))throw new AF_ACS_FormulaError('status_removal_probability_scope_unsupported');
        AF_ACS_Effects::removalSpec($policy);$trigger=array_key_exists('trigger',$p)?$p['trigger']:'on_cast';
        if(!in_array($trigger,['on_cast','on_hit','on_damage'],true))throw new AF_ACS_FormulaError('status_trigger_unsupported');
        return ['effect_definition_ref'=>['type'=>$dto['source']['type'],'key'=>$dto['source']['key'],'version'=>$dto['definition_version']['declared_version'],
            'fingerprint'=>$dto['definition_version']['fingerprint'],'effect_index'=>$index],'trigger'=>$trigger,'policy'=>$policy];
    }
    /** Narrow projection of an already authorized/pinned B1 effect; never fetch latest or guess missing semantics. */
    public static function statusEffect(array $dto,array $effect):array
    {
        require_once __DIR__.'/../../Domain/Effects.php';
        $fail=static function(string $code):never{throw new AF_ACS_FormulaError($code,'status');};
        if(($dto['ready']??null)!==true||($dto['contract_id']??null)!=='IC-KB.read.v1'||($dto['source']['type']??null)!=='arpg_ability'||($effect['supported']??null)!==true)$fail('status_definition_missing');
        $p=$effect['parameters']??[];$ref=$effect['references']['status_key']??[];$definition=$ref['definition']??null;
        if(($p['effect_type']??null)!=='status'||($ref['kind']??null)!=='status_def'||($ref['resolved']??null)!==true||!is_array($definition)
            ||($ref['key']??null)!==($p['status_key']??null)||($definition['schema']??null)!=='af_kb.arpg.mechanic.v1'||($definition['key']??null)!==$ref['key'])$fail('status_definition_missing');
        foreach(['condition_ref','effect_ref','limits','resistances','immunities','formula_refs'] as $field)if(!empty($definition[$field]))$fail('status_definition_override_unsupported');
        $pin=$ref['definition_version']??[];
        if(!is_string($pin['version']??null)||($definition['version']??null)!==$pin['version']||!is_string($pin['fingerprint']??null)
            ||!hash_equals($pin['fingerprint'],'sha256:'.hash('sha256',json_encode(af_kb_arpg_acs_canonical($definition),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))))$fail('status_definition_pin_invalid');
        // Application semantics belong to the concrete effect. No fallback to value, phase, labels or parent ability.
        foreach(['base_chance','polarity','trigger'] as $field)if(!array_key_exists($field,$p))$fail('status_application_contract_missing');
        $index=$effect['source_index']??null;
        if(!is_int($index)||($dto['data']['definition']['effects'][$index]??null)!==($effect['raw']??null))$fail('status_effect_reference_invalid');
        $status=['effect_type'=>'status','effect_definition_ref'=>['type'=>$dto['source']['type'],'key'=>$dto['source']['key'],
            'version'=>$dto['definition_version']['declared_version']??null,'fingerprint'=>$dto['definition_version']['fingerprint']??null,'effect_index'=>$index],
            'status_definition_ref'=>['key'=>$ref['key'],'version'=>$pin['version'],'fingerprint'=>$pin['fingerprint']],
            'status_type'=>$definition['type']??null,'polarity'=>$p['polarity'],'trigger'=>$p['trigger'],'base_chance'=>$p['base_chance']];
        if(array_key_exists('probability_check',$p))$status['probability_check']=$p['probability_check'];
        $check=AF_ACS_Effects::status($status,['source'=>'1','target'=>'2','relationship'=>'hostile','immunities'=>[],
            'cast_success'=>false,'hit_success'=>false,'hp_loss'=>0,'status_hit'=>0,'status_resistance'=>0])->serverData();
        if(!$check['supported'])$fail($check['reasons'][0]);
        $status['instance']=self::statusInstanceSpec($dto,$effect);return $status;
    }
    /** Preserve existing cost rows; never assign one ability upkeep to several status instances. */
    public static function statusInstanceSpec(array $dto,array $effect):array
    {
        require_once __DIR__.'/../../Domain/Effects.php';
        $ref=$effect['references']['status_key']??[];$definition=$ref['definition']??[];$costs=$dto['data']['definition']['costs']??[];
        if($costs){
            $statuses=array_filter($dto['data']['ability_profile']['effects']??[],static fn($e)=>($e['parameters']['effect_type']??null)==='status');
            if(count($statuses)!==1)throw new AF_ACS_FormulaError('upkeep_status_binding_ambiguous');
        }
        return AF_ACS_Effects::instanceSpec($definition,$effect['parameters']??[],$ref['tick_definitions']??[],AF_ACS_Effects::upkeepSpec($costs,$definition['mechanical_parameters']??[]));
    }
    /** Explicit graph acquisition for a controller command, never performed by Resolver/recovery. */
    public function reactionDefinition(string $key,int $actor):array
    {
        if(!$this->available($actor))throw new RuntimeException('ACS_REACTION_DEFINITION_UNAVAILABLE');require_once __DIR__.'/../../Domain/Effects.php';
        $issues=[];$trigger=af_kb_arpg_acs_reference('trigger_template',$key,'reaction',$issues);$seen=[];
        if(empty($trigger['resolved'])||$issues||!$this->references($trigger,$actor,$issues,$seen))throw new RuntimeException('ACS_REACTION_DEFINITION_UNAVAILABLE');
        $definition=$trigger['definition'];$effect=$definition['effect_ref']??[];
        if(($effect['type']??null)!=='arpg_ability')throw new RuntimeException('ACS_REACTION_DEFINITION_UNAVAILABLE');
        $ability=$this->readDefinition('arpg_ability',(string)($effect['key']??''),$actor);if(empty($ability['ready']))throw new RuntimeException('ACS_REACTION_DEFINITION_UNAVAILABLE');
        $node=static function(array $d,string $key):array{$json=json_encode(af_kb_arpg_acs_canonical($d),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);return ['json'=>$json,'ref'=>['key'=>$key,'version'=>$d['version']??null,'fingerprint'=>'sha256:'.hash('sha256',$json)]];};
        $condition=null;
        if(($definition['condition_ref']??null)!==null){$ref=af_kb_arpg_acs_reference('condition_template',substr($definition['condition_ref'],19),'reaction.condition',$issues);
            if(empty($ref['resolved'])||$issues||!$this->references($ref,$actor,$issues,$seen))throw new RuntimeException('ACS_REACTION_DEFINITION_UNAVAILABLE');$condition=$node($ref['definition'],$ref['key']);}
        $snapshot=['schema_version'=>1,'trigger'=>$node($definition,$key),'ability'=>$node($ability['data']['definition'],$effect['key']),'condition'=>$condition];
        $queue=$ability['data']['definition']['passive_effects']??[];$passives=[];$seen=[];$bytes=0;
        while($queue){$wrapper=array_shift($queue);if(!is_array($wrapper)||array_diff(array_keys($wrapper),['kind','control_type','effect_ref'])||($wrapper['kind']??null)!=='control'||($wrapper['control_type']??null)!=='passive')throw new RuntimeException('ACS_PASSIVE_SCHEMA_UNSUPPORTED');$ref=$wrapper['effect_ref']??[];
            if(($ref['type']??null)!=='arpg_ability'||!is_string($ref['key']??null)||!is_int($ref['effect_index']??null))throw new RuntimeException('ACS_PASSIVE_SCHEMA_UNSUPPORTED');$id=$ref['key'].':'.$ref['effect_index'];if(isset($seen[$id]))continue;$seen[$id]=true;
            $dto=$this->readDefinition('arpg_ability',$ref['key'],$actor);if(empty($dto['ready']))throw new RuntimeException('ACS_PASSIVE_DEFINITION_UNAVAILABLE');$d=$dto['data']['definition'];$n=$node($d,$ref['key']);$bytes+=strlen($n['json']);if($bytes>262144)throw new RuntimeException('ACS_JSON_TOO_LARGE');
            $passives[]=['source'=>$n,'effect_index'=>$ref['effect_index']];array_push($queue,...($d['passive_effects']??[]));
        }
        if($passives)$snapshot['passives']=$passives;
        if($snapshot['ability']['ref']['fingerprint']!==$ability['definition_version']['fingerprint'])throw new RuntimeException('ACS_REACTION_PIN_CHANGED');
        return ['snapshot'=>$snapshot,'spec'=>AF_ACS_Effects::reactionSpec($snapshot)];
    }
    /** Opt-in loot table graph. Exact item pins are acquired before battle, never during generation/replay. */
    public function lootDefinition(string $key,int $actor):array
    {
        require_once __DIR__.'/../../Domain/Rewards.php';
        $dto=$this->readDefinition('arpg_mechanics',$key,$actor);$d=$dto['data']['definition']??[];$entry=$d['entries'][0]??[];
        if(empty($dto['ready'])||($d['service_kind']??null)!=='combat_template'||count($d['entries']??[])!==1
            ||array_diff(array_keys($d),['schema','type_profile','version','service_kind','entries'])
            ||array_diff(array_keys($entry),['schema','key','version','phases','limits','formula_refs','loot_source'])
            ||($entry['schema']??null)!=='af_kb.arpg.mechanic.v1'||($entry['key']??null)!==$key
            ||!is_string($entry['version']??null)||!empty($entry['phases'])||!empty($entry['limits'])||!empty($entry['formula_refs']))throw new RuntimeException('ACS_LOOT_DEFINITION_UNAVAILABLE');
        $definition=AF_ACS_Rewards::definition($entry['loot_source']??[]);$items=[];
        foreach($definition['entries'] as $e){
            $ref=$e['item'];$item=$this->readDefinition('arpg_item',$ref['key'],$actor);
            if(empty($item['ready'])||($item['definition_version']['declared_version']??null)!==$ref['version']||($item['definition_version']['fingerprint']??null)!==$ref['fingerprint'])throw new RuntimeException('ACS_LOOT_ITEM_PIN_INVALID');
            $items[$e['key']]=$item;
        }
        return ['schema_version'=>1,'table'=>$dto,'definition'=>$definition,'items'=>$items];
    }
    /** Exact opt-in reward mechanics, acquired and pinned before encounter start. */
    public function rewardDefinition(string $key,int $actor):array
    {
        require_once __DIR__.'/../../Domain/RewardDistribution.php';
        $dto=$this->readDefinition('arpg_mechanics',$key,$actor);$d=$dto['data']['definition']??[];$e=$d['entries'][0]??[];
        if(empty($dto['ready'])||($d['service_kind']??null)!=='combat_template'||count($d['entries']??[])!==1||array_diff(array_keys($d),['schema','type_profile','version','service_kind','entries'])||array_diff(array_keys($e),['schema','key','version','phases','limits','formula_refs','reward_source'])||($e['schema']??null)!=='af_kb.arpg.mechanic.v1'||($e['key']??null)!==$key||!is_string($e['version']??null)||!empty($e['phases'])||!empty($e['limits'])||!empty($e['formula_refs']))throw new RuntimeException('ACS_REWARD_DEFINITION_UNAVAILABLE');
        return ['schema_version'=>1,'table'=>$dto,'definition'=>AF_ACS_RewardDistribution::definition($e['reward_source']??[])];
    }
    public function achievementDefinition(string $key,int $actor):array
    {
        require_once __DIR__.'/../../Domain/Achievements.php';
        $dto=$this->readDefinition('arpg_mechanics',$key,$actor);$d=$dto['data']['definition']??[];$e=$d['entries'][0]??[];
        if(empty($dto['ready'])||($d['service_kind']??null)!=='combat_template'||count($d['entries']??[])!==1||array_diff(array_keys($d),['schema','type_profile','version','service_kind','entries'])||array_diff(array_keys($e),['schema','key','version','phases','limits','formula_refs','achievement'])||($e['schema']??null)!=='af_kb.arpg.mechanic.v1'||($e['key']??null)!==$key||!is_string($e['version']??null)||!is_string($dto['definition_version']['declared_version']??null)||!empty($e['phases'])||!empty($e['limits'])||!empty($e['formula_refs']))throw new RuntimeException('ACS_ACHIEVEMENT_DEFINITION_UNAVAILABLE');
        return ['schema_version'=>1,'table'=>$dto,'definition'=>AF_ACS_Achievements::definition($e['achievement']??[])];
    }
    private function available(int $actorUid): bool
    {
        global $mybb;
        if ($actorUid <= 0 || $actorUid !== (int)($mybb->user['uid'] ?? 0) || !function_exists('af_is_addon_enabled')
            || !af_is_addon_enabled('advancedcombatsystem') || !af_is_addon_enabled('knowledgebase') || !empty($GLOBALS['af_acs_deactivated'])) return false;
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        return af_kb_can_view();
    }

    private function failure(string $code): array
    {
        return ['schema_version'=>1,'contract_id'=>'IC-KB.read.v1','ready'=>false,'executable'=>false,'persistent'=>false,
            'diagnostics'=>[['code'=>$code,'path'=>'source','severity'=>'error']]];
    }

    private function visible(array $entry, int $actorUid): bool
    {
        if (!af_kb_entry_visible_in_context($entry,'entry',af_kb_can_edit())) return false;
        if (($entry['type'] ?? null) === 'character' && !af_kb_can_edit()) {
            $issues = [];
            $rules = af_kb_arpg_acs_source($entry,$issues)['rules'];
            return !$issues && (int)($rules['character_meta']['availability']['owner_uid'] ?? 0) === $actorUid;
        }
        return true;
    }

    /** Check every owner-resolved nested reference before returning any data. */
    private function references(array $value, int $actorUid, array &$issues, array &$seen): bool
    {
        if (isset($value['source_key'],$value['kind'],$value['fingerprint']) && in_array($value['kind'],['primary_element','magic_direction'],true)) {
            $key = (string)$value['source_key']; $index = 'arpg_element:'.$key;
            if (!isset($seen[$index])) {
                $seen[$index] = true;
                $entry = af_kb_arpg_element_lookup($key);
                if (!$entry || !$this->visible($entry,$actorUid)) return false;
                $node = af_kb_arpg_element_node($entry,$issues);
                if ($node['fingerprint'] !== $value['fingerprint']) AF_ACS_CapabilityValidator::issue($issues,'source_changed_during_read','references');
                if (!is_int($node['definition_version']) || $node['definition_version'] < 1) AF_ACS_CapabilityValidator::issue($issues,'element_version_invalid','references');
            }
        } elseif (!empty($value['resolved']) && isset($value['entry_key'],$value['kind'],$value['fingerprint'])) {
            $type = in_array($value['kind'],['arpg_ability','arpg_item','arpg_bestiary'],true) ? $value['kind'] : 'arpg_mechanics';
            $index = $type.':'.$value['entry_key'].':'.($value['key'] ?? '').':'.$value['fingerprint'];
            if (!isset($seen[$index])) {
                $seen[$index] = true;
                $entry = af_kb_arpg_acs_lookup($type,(string)$value['entry_key']);
                if (!$entry || !$this->visible($entry,$actorUid)) return false;
                if (!af_kb_arpg_acs_reference_matches_row($value,$entry,$issues)) AF_ACS_CapabilityValidator::issue($issues,'source_changed_during_read','references');
            }
        }
        foreach ($value as $key=>$child) {
            if (is_array($child) && !in_array($key,['raw','parameters','rules','entry'],true) && !$this->references($child,$actorUid,$issues,$seen)) return false;
        }
        return true;
    }

    public function readDefinition(string $type, string $key, int $actorUid, ?int $abilityIndex = null, bool $reportUnexpected = false, ?array $exactBestiaryVersion = null): array
    {
        try {
            if (!$this->available($actorUid)) return $this->failure('access_denied');
            if (!in_array($type,['character','arpg_item','arpg_bestiary','arpg_ability','arpg_element','arpg_mechanics'],true)
                || !preg_match(AF_KB_KEY_PATTERN,$key)) return $this->failure('unsupported_entry_type');
            if ($abilityIndex !== null && $type !== 'character') return $this->failure('unexpected_ability_index');
            $sourceKey = $key;
            if ($type === 'arpg_element') $sourceKey = af_kb_arpg_read_element($key)['source_key'];
            if ($exactBestiaryVersion !== null && $type !== 'arpg_bestiary') return $this->failure('unsupported_entry_type');
            $entry = $exactBestiaryVersion === null ? af_kb_arpg_acs_lookup($type,$sourceKey)
                : af_kb_find_definition_version('arpg_bestiary',$key,$exactBestiaryVersion);
            if (!$entry || empty($entry['active'])) return $this->failure('definition_not_found');
            if (!$this->visible($entry,$actorUid)) return $this->failure('definition_access_denied');
            $dto = $exactBestiaryVersion === null ? af_kb_arpg_read_definition($type,$key,$abilityIndex) : af_kb_arpg_normalize_entry($entry);
            if ($type === 'arpg_element') {
                // Taxonomy owns a dedicated validator; the generic mechanics recognizer
                // does not recognize minimal legacy element definitions.
                $element = af_kb_arpg_read_element($key);
                $dto['normalized'] = ['element_definition'=>$element];
                $dto['diagnostics'] = $element['diagnostics'];
                $dto['definition_version']['schema'] = $element['schema'];
                $dto['definition_version']['revision'] = $element['definition']['definition_version'] ?? null;
                $dto['definition_version']['identity_fingerprint'] = $element['definition']['fingerprint'] ?? null;
            }
            if (!$this->visible($dto['raw']['entry'] ?? $entry,$actorUid)) return $this->failure('definition_access_denied');
            if ($type !== 'arpg_element') $dto['definition_version']['schema'] = $dto['normalized']['definition']['schema'] ?? null;
            $issues = $dto['diagnostics'];
            // A whole character definition is not an indexed ability or a CS snapshot.
            if ($type === 'character' && $abilityIndex === null) $issues = array_values(array_filter($issues,static fn($i) => $i['code'] !== 'character_ability_missing'));
            if (in_array($type,['arpg_bestiary','arpg_ability'],true)) {
                $validationErrors = [];
                $envelope = af_kb_arpg_envelope_defaults($type);
                $envelope['rules'] = $dto['normalized']['definition'];
                af_kb_validate_arpg_entry_by_type($type,$envelope,$validationErrors); // Validate a copy; never replace/read-repair the source.
                if ($validationErrors) AF_ACS_CapabilityValidator::issue($issues,'unsupported_rules_schema','definition.validation');
            }
            $source = af_kb_arpg_acs_source($entry,$issues);
            if ($source['fingerprint'] !== ($dto['definition_version']['fingerprint'] ?? null)) AF_ACS_CapabilityValidator::issue($issues,'source_changed_during_read','definition');
            if (!AF_ACS_CapabilityValidator::fingerprint($dto['definition_version']['fingerprint'] ?? null)) AF_ACS_CapabilityValidator::issue($issues,'source_changed_during_read','definition.version');
            if ($type === 'arpg_bestiary') {
                AF_ACS_CapabilityValidator::stats((array)($dto['normalized']['combat_stats'] ?? []),$issues);
                AF_ACS_CapabilityValidator::resistances((array)($dto['normalized']['element_resistances'] ?? []),$issues);
            }
            if ($type === 'character') {
                $rules = $dto['normalized']['definition'];
                $normalizedStats = [];
                foreach (af_kb_arpg_character_stat_registry() as $stat=>$definition) {
                    if (array_key_exists($definition['vm_field'],(array)($rules['character_stats'] ?? []))) $normalizedStats[$definition['acs_key'] ?? $stat] = $rules['character_stats'][$definition['vm_field']];
                }
                $status = af_kb_arpg_status_resistance((array)($rules['character_stats'] ?? []),'character_stats',$issues,'character_status_resistance','character_status_resist');
                unset($normalizedStats['status_resistance']); // A conflict must not leave a chosen alias in the DTO.
                if ($status['available']) $normalizedStats['status_resistance'] = $status['value'];
                $dto['normalized']['definition_stats'] = $normalizedStats;
                AF_ACS_CapabilityValidator::stats($normalizedStats,$issues);
                $dto['normalized']['element_resistances'] = af_kb_arpg_bestiary_resistances($dto['normalized']['resistances'] ?? [],$issues);
                $dto['normalized']['classification'] = af_kb_arpg_element_damage($rules,'character',$issues);
                if ($abilityIndex === null) {
                    $dto['normalized']['ability_profiles'] = [];
                    if (!is_array($rules['character_abilities'] ?? [])) AF_ACS_CapabilityValidator::issue($issues,'expected_array','character_abilities');
                    foreach (is_array($rules['character_abilities'] ?? null) ? $rules['character_abilities'] : [] as $index=>$ability) {
                        if (!is_array($ability)) { AF_ACS_CapabilityValidator::issue($issues,'expected_ability_object','character_abilities'); continue; }
                        af_kb_arpg_bestiary_ability_pin($ability,'character_abilities.'.$index,$issues);
                        $dto['normalized']['ability_profiles'][] = af_kb_arpg_character_ability_profile($ability,'character_abilities.'.$index,$issues);
                    }
                }
            }
            // Capture only explicit periodic effect refs at the owner-authorized acquisition boundary.
            foreach($dto['normalized']['ability_profile']['effects']??[] as $i=>$effect){
                $status=$effect['references']['status_key']['definition']??[];$ticks=[];
                foreach($status['periodic_effects']??[] as $periodic){
                    $reference=$periodic['effect']??[];
                    if(($reference['type']??null)!=='arpg_ability')return $this->failure('status_tick_reference_unsupported');
                    $row=af_kb_arpg_acs_lookup('arpg_ability',(string)($reference['key']??''));
                    if(!$row||empty($row['active'])||!$this->visible($row,$actorUid))return $this->failure('definition_access_denied');
                    $source=af_kb_arpg_acs_source($row,$issues);
                    $ticks[]=['source_ref'=>['key'=>$reference['key'],'version'=>$source['rules']['version']??null,'fingerprint'=>$source['fingerprint']],
                        'source_json'=>json_encode(af_kb_arpg_acs_canonical($source['rules']),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'effect_ref'=>$reference];
                }
                if($ticks)$dto['normalized']['ability_profile']['effects'][$i]['references']['status_key']['tick_definitions']=$ticks;
            }
            $seen = [];
            if (!$this->references($dto['normalized'],$actorUid,$issues,$seen)) return $this->failure('definition_access_denied');
            AF_ACS_CapabilityValidator::explicitDamage($dto['normalized'],$issues);
            if ($type !== 'character' && $type !== 'arpg_element' && ($dto['normalized']['definition']['schema'] ?? null) !== AF_KB_ARPG_RULES_SCHEMA) AF_ACS_CapabilityValidator::issue($issues,'unsupported_rules_schema','definition.schema');
            $ready = !array_filter($issues,static fn($i) => $i['severity'] === 'error');
            $cap = $type === 'arpg_bestiary' ? 'bestiary_snapshot' : ($type === 'arpg_element' ? 'magic_direction_hierarchy' : 'definition_versioning');
            $capabilities = [];
            foreach (array_unique(array_merge([$cap,'definition_versioning','element_snapshot_provenance','magic_direction_hierarchy'],$type === 'arpg_element' ? [] : ['explicit_damage_element'],$type === 'arpg_bestiary' ? ['canonical_elements_17','legacy_element_aliases','status_resistance_mapping'] : [])) as $id) $capabilities[$id] = AF_ACS_CapabilityValidator::row($id,$ready,'selected_definition',$issues);
            return ['schema_version'=>1,'contract_id'=>'IC-KB.read.v1','adapter_version'=>'acs-kb-adapter-1',
                'ready'=>$ready,'readiness_scope'=>$type === 'character' ? 'definition_inputs_not_calculated_snapshot' : 'selected_definition','executable'=>false,'persistent'=>false,'source'=>$dto['source'],'definition_version'=>$dto['definition_version'],
                'data'=>$dto['normalized'],'diagnostics'=>$issues,'capabilities'=>$capabilities];
        } catch (Throwable $error) {
            if ($reportUnexpected) throw $error;
            return $this->failure('source_read_failed');
        }
    }

    /** Registration-time pinning only. Commit/seal must never acquire a live spawn template. */
    public function pinSpawnTemplates(array $ability,int $actor): array
    {
        require_once __DIR__.'/../../Domain/Spawn.php';
        foreach($ability['data']['ability_profile']['effects']??[] as $effect){
            if(($effect['parameters']['effect_type']??null)!=='summon')continue;
            $s=AF_ACS_Spawn::descriptor($effect['parameters']['spawn']??[]);
            $template=$this->readDefinition($s['template']['type'],$s['template']['key'],$actor);
            AF_ACS_Spawn::template($s,$template);$ability['spawn_templates'][$effect['source_index']]=$template;
        }
        return $ability;
    }

    /** Explicit owner-authorized acquisition of an exact formula; evaluation uses this retained copy only. */
    public function readFormula(array $pin, int $actorUid, string $expectedUnit): array
    {
        try {
            if (!$this->available($actorUid)) return $this->failure('access_denied');
            if (!is_string($pin['key'] ?? null) || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',$pin['key'])) return $this->failure('invalid_formula_contract');
            // Inspect both potential owner records before the KB resolver can return their contents.
            foreach (array_unique([$pin['key'],'formula_def']) as $entryKey) {
                $candidate=af_kb_arpg_acs_lookup('arpg_mechanics',$entryKey);
                if ($candidate && !$this->visible($candidate,$actorUid)) return $this->failure('definition_access_denied');
            }
            $issues=[];
            $reference=af_kb_arpg_acs_reference('formula_def',$pin['key'],'formula',$issues);
            if (empty($reference['resolved']) || !isset($reference['formula']) || array_filter($issues,static fn($i)=>$i['severity']==='error')) {
                $code=$issues[0]['code'] ?? 'reference_unresolved';
                return $this->failure($code);
            }
            $entry=af_kb_arpg_acs_lookup('arpg_mechanics',$reference['entry_key']);
            if (!$entry || !$this->visible($entry,$actorUid)) return $this->failure('definition_access_denied');
            if (empty($entry['active'])) return $this->failure('inactive_definition');
            $source=af_kb_arpg_acs_source($entry,$issues);
            if ($issues || (string)($entry['id'] ?? '')!==(string)$reference['entry_id'] || $source['fingerprint']!==$reference['fingerprint']) return $this->failure('source_changed_during_read');
            if (array_key_exists('schema',$source['rules']) && $source['rules']['schema']!==AF_KB_ARPG_RULES_SCHEMA) return $this->failure('unsupported_rules_schema');
            require_once __DIR__.'/../../Domain/Formula.php';
            AF_ACS_Formula::compile($reference['formula'],$pin,$expectedUnit); // Structural diagnostics only, never execute AST on read.
            return ['schema_version'=>1,'contract_id'=>'IC-KB.read.v1','ready'=>true,'executable'=>false,'persistent'=>false,
                'source'=>['type'=>'arpg_mechanics','key'=>$reference['entry_key'],'id'=>$reference['entry_id']],
                'definition_version'=>$reference['definition_version'],'data'=>['formula'=>$reference['formula']],
                'compiler_version'=>AF_ACS_Formula::VERSION,'diagnostics'=>[]];
        } catch (AF_ACS_FormulaError $error) { return $this->failure($error->diagnosticCode); }
        catch (Throwable $error) { return $this->failure('source_read_failed'); }
    }

    /** Fixed-size primary catalog only; never enumerate all characters/directions. */
    public function primaryElements(int $actorUid): array
    {
        try {
            if (!$this->available($actorUid)) return $this->failure('access_denied');
            $catalog = af_kb_arpg_list_primary_elements(); $issues = []; $seen = [];
            if (count($catalog) !== 17 || array_keys($catalog) !== array_keys(af_kb_arpg_primary_elements())) AF_ACS_CapabilityValidator::issue($issues,'element_kind_invalid','element_registry');
            foreach ($catalog as $key=>$element) {
                $elementIssues=$element['diagnostics'];
                if (!$this->references($element,$actorUid,$elementIssues,$seen)) return $this->failure('definition_access_denied');
                foreach($elementIssues as $issue){
                    // Bounded diagnostic metadata only. Never expose rules or raw version values.
                    $issue['canonical_key']=(string)$key;
                    $issue['entry_type']='arpg_element';
                    if($issue['code']==='element_version_invalid'){
                        $node=$element['definition']??[];
                        foreach($element['provenance']??[] as $candidate)if(!is_int($candidate['definition_version']??null)||$candidate['definition_version']<1){$node=$candidate;break;}
                        $sourceKey=(string)($node['source_key']??$key);
                        if(!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D',$sourceKey))$sourceKey=(string)$key;
                        $issue['reference']='arpg_element:'.$sourceKey.'.element_revision -> definition_version';
                        $revision=$node['definition_version']??null;
                        $issue['actual_type']=get_debug_type($revision);
                        $issue['observed_revision']=is_int($revision)?(string)$revision:($revision===null?'Отсутствует':'Значение не является JSON integer; raw значение не выводится.');
                        $issue['expected']='Целое element_revision >= 1; versioned reference с согласованным fingerprint.';
                        $issue['recommendation']='Проверьте эту запись в редакторе KB и её versioned references. Согласуйте исправление с владельцем KB; не меняйте версии или fingerprint массово. Диагностика данные не исправляет.';
                    }
                    $issues[]=$issue;
                }
            }
            return ['schema_version'=>1,'contract_id'=>'IC-KB-2','ready'=>!array_filter($issues,static fn($i) => $i['severity'] === 'error'),
                'data'=>$catalog,'diagnostics'=>$issues,'persistent'=>false,'executable'=>false];
        } catch (Throwable $error) { return $this->failure('source_read_failed'); }
    }
}
