<?php
/**
 * AF Addon: Knowledge Base
 * MyBB 1.8.x / PHP 8.0–8.4
 */

if (!defined('IN_MYBB')) { die('No direct access'); }
if (!defined('AF_ADDONS')) { die('AdvancedFunctionality core required'); }

define('AF_KB_ID', 'knowledgebase');
define('AF_KB_VER', '1.0.5');
define('AF_KB_BASE', AF_ADDONS . AF_KB_ID . '/');
define('AF_KB_ASSETS', AF_KB_BASE . 'assets/');
define('AF_KB_TPL_DIR', AF_KB_BASE . 'templates/');
require_once AF_KB_BASE . 'modules/arpg_elements.php';
require_once AF_KB_BASE . 'modules/arpg_ability_catalog.php';
require_once AF_KB_BASE . 'modules/arpg_editor.php';
require_once AF_KB_BASE . 'modules/arpg_bestiary.php';
require_once AF_KB_BASE . 'modules/arpg_definition_versions.php';
require_once AF_KB_BASE . 'modules/arpg_pets.php';
require_once AF_KB_BASE . 'modules/arpg_competency.php';
require_once AF_KB_BASE . 'modules/arpg_specialization.php';
require_once AF_KB_BASE . 'modules/arpg_implants.php';
require_once AF_KB_BASE . 'modules/arpg_starting_competencies.php';
define('AF_KB_MARK', '<!--af_kb_assets-->');
define('AF_KB_RULES_SCHEMA', 'af_kb.rules.v1');
define('AF_KB_CHARACTER_SCHEMA', 'af_kb.character.contract.v1');
define('AF_KB_ARPG_META_SCHEMA', 'af_kb.arpg.meta.v1');
define('AF_KB_ARPG_RULES_SCHEMA', 'af_kb.arpg.rules.v1');
define('AF_KB_ARPG_MECHANICS_SCHEMA', 'af_kb.arpg.mechanics.v1');
define('AF_KB_ARPG_SHEET_NORMALIZED_SCHEMA', 'af_kb.arpg.sheet-normalized.v1');
define('AF_KB_TRAITS_SCHEMA', 'af_kb.traits.v1');
define('AF_KB_GRANTS_SCHEMA', 'af_kb.grants.v1');
define('AF_KB_ALIAS_MARKER', "define('AF_KB_PAGE_ALIAS', 1);");

define('AF_KB_KEY_PATTERN', '/^[a-z0-9_-]{2,64}$/');
define('AF_KB_CAT_KEY_PATTERN', '/^[a-z0-9_-]{1,64}$/');
define('AF_KB_PERPAGE', 20);

define('AF_KB_REL_RACE_HAS_VARIANT', 'race_has_variant');
define('AF_KB_TYPE_RACE', 'race');
define('AF_KB_TYPE_RACE_VARIANT', 'race_variant');
define('AF_KB_REL_ORIGIN_HAS_VARIANT', 'origin_has_variant');
define('AF_KB_TYPE_ORIGIN', 'arpg_origin');
define('AF_KB_TYPE_ORIGIN_VARIANT', 'arpg_origin_variant');
define('AF_KB_DEFAULT_MECHANIC_KEY', 'dnd');

function af_kb_arpg_supported_types(): array
{
    return array_keys(af_kb_arpg_type_registry());
}

/**
 * Public KB types which may use the ARPG mechanic.
 *
 * `character` deliberately keeps its historical public key and legacy
 * character payload. Internally it is the ARPG character profile; unlike the
 * other ARPG entities it is not an af_kb.arpg.meta.v1 envelope.
 */
function af_kb_is_arpg_ready_type(string $typeKey): bool
{
    return $typeKey === 'character' || in_array($typeKey, af_kb_arpg_supported_types(), true);
}

function af_kb_arpg_public_top_level_types(): array
{
    $result = [];
    foreach (af_kb_arpg_type_registry() as $typeKey => $typeDef) {
        if (empty($typeDef['service']) && ($typeDef['top_level'] ?? true)) {
            $result[] = $typeKey;
        }
    }
    return $result;
}

function af_kb_arpg_internal_types(): array
{
    $result = [];
    foreach (af_kb_arpg_type_registry() as $typeKey => $typeDef) {
        if (!empty($typeDef['service'])) {
            $result[] = $typeKey;
        }
    }
    return $result;
}

function af_kb_arpg_reference_types(): array
{
    return array_values(array_unique(array_values(af_kb_arpg_character_field_type_contract())));
}

function af_kb_arpg_type_registry(): array
{
    $baseEpField = ['key' => 'base_ep', 'type' => 'number', 'label' => 'Базовая энергия (EP)', 'default' => 0, 'min' => 0];

    return [
        'arpg_origin' => ['entity_kind' => 'origin', 'service' => false, 'title_ru' => 'ARPG: Происхождения', 'title_en' => 'ARPG: Origins', 'base_ep_field' => $baseEpField],
        'arpg_origin_variant' => ['entity_kind' => 'origin_variant', 'service' => false, 'top_level' => false, 'title_ru' => 'ARPG: Разновидности происхождений', 'title_en' => 'ARPG: Origin Variants'],
        'arpg_archetype' => ['entity_kind' => 'archetype', 'service' => false, 'title_ru' => 'ARPG: Архетипы', 'title_en' => 'ARPG: Archetypes', 'base_ep_field' => $baseEpField],
        'arpg_element' => ['entity_kind' => 'element', 'service' => false, 'title_ru' => 'ARPG: Стихии', 'title_en' => 'ARPG: Elements'],
        'arpg_faction' => ['entity_kind' => 'faction', 'service' => false, 'title_ru' => 'ARPG: Фракции', 'title_en' => 'ARPG: Factions'],
        'arpg_pet' => ['entity_kind' => 'pet', 'service' => false, 'title_ru' => 'ARPG: Питомцы', 'title_en' => 'ARPG: Pets'],
        'arpg_bestiary' => ['entity_kind' => 'bestiary', 'service' => false, 'title_ru' => 'ARPG: Бестиарий', 'title_en' => 'ARPG: Bestiary'],
        'arpg_ability' => ['entity_kind' => 'ability', 'service' => false, 'title_ru' => 'ARPG: Способности', 'title_en' => 'ARPG: Abilities'],
        'arpg_talent' => ['entity_kind' => 'talent', 'service' => false, 'title_ru' => 'ARPG: Таланты', 'title_en' => 'ARPG: Talents'],
        'arpg_item' => ['entity_kind' => 'item', 'service' => false, 'title_ru' => 'ARPG: Предметы', 'title_en' => 'ARPG: Items'],
        'arpg_lore' => ['entity_kind' => 'lore', 'service' => false, 'title_ru' => 'ARPG: Лор', 'title_en' => 'ARPG: Lore'],
        'arpg_mechanics' => ['entity_kind' => 'service_mechanics', 'service' => true, 'title_ru' => 'ARPG: Сервисная механика', 'title_en' => 'ARPG: Service Mechanics'],
        AF_KB_SPECIALIZATION_TYPE => ['entity_kind'=>'specialization', 'service'=>false, 'title_ru'=>'ARPG: Специализации', 'title_en'=>'ARPG: Specializations'],
        AF_KB_COMPETENCY_TYPE => ['entity_kind'=>'competency', 'service'=>false, 'title_ru'=>'ARPG: Компетенции', 'title_en'=>'ARPG: Competencies'],
    ];
}

function af_kb_arpg_character_field_type_contract(): array
{
    return [
        'character_element' => 'arpg_element',
        'character_race' => 'arpg_origin',
        'character_origin' => 'arpg_origin',
        'character_origin_variant' => 'arpg_origin_variant',
        'character_class' => 'arpg_archetype',
        'character_archetype' => 'arpg_archetype',
        'character_faction' => 'arpg_faction',
    ];
}

/**
 * Canonical ATF fields owned by the shared Character contract.
 *
 * The values are ordered compatibility candidates used when reading older KB
 * payloads. Writers (the KB editor and ATF prefill) must always use the key.
 */
function af_kb_character_profile_field_contract(): array
{
    return [
        'character_element' => ['character_element', 'element'],
        'character_pic' => ['character_pic', 'pic', 'avatar'],
        'character_prototype' => ['character_prototype', 'prototype'],
        'character_name' => ['character_name', 'name'],
        'character_name_ru' => ['character_name_ru', 'name_ru', 'name_rus'],
        'character_nicknames' => ['character_nicknames', 'nicknames'],
        'character_weapon' => ['character_weapon', 'character_weapon_type', 'weapon_type'],
        'character_age' => ['character_age', 'age'],
        'character_gen' => ['character_gen', 'character_gender', 'gender', 'sex'],
        'character_height' => ['character_height', 'height'],
        'character_weight' => ['character_weight', 'weight'],
        'character_class' => ['character_class', 'character_archetype', 'archetype', 'class'],
        'character_origin' => ['character_origin', 'character_race', 'origin', 'race'],
        'character_origin_variant' => ['character_origin_variant', 'origin_variant'],
        'character_faction' => ['character_faction', 'faction'],
        'character_activity' => ['character_activity', 'character_occupation', 'activity', 'occupation'],
        'character_app' => ['character_app', 'appearance', 'description'],
        'character_post' => ['character_post', 'post'],
        'character_userinfo' => ['character_userinfo', 'userinfo', 'additional_info'],
    ];
}

function af_kb_arpg_character_stat_keys(): array
{
    return array_keys(af_kb_arpg_character_stat_registry());
}

/** Shared ARPG stat registry. Opt-in modifier targets do not extend the legacy sheet projection. */
function af_kb_arpg_character_stat_registry(bool $includeModifierTargets = false): array
{
    return [
        'hp' => ['label' => 'Здоровье', 'vm_field' => 'character_hp'],
        'atk' => ['label' => 'Сила атаки', 'vm_field' => 'character_attack_power'],
        'def' => ['label' => 'Защита', 'vm_field' => 'character_defense'],
        'accuracy' => ['label' => 'Точность', 'vm_field' => 'character_accuracy'],
        'speed' => ['label' => 'Скорость', 'vm_field' => 'character_speed'],
        'crit_rate' => ['label' => 'Шанс крита', 'vm_field' => 'character_crit_rate'],
        'crit_dmg' => ['label' => 'Крит. урон', 'vm_field' => 'character_crit_damage'],
        'element_damage_bonus' => ['label' => 'Бонус стихийного урона', 'vm_field' => 'character_element_damage_bonus'],
        'mastery' => ['label' => 'Мастерство стихий', 'vm_field' => 'character_elemental_mastery'],
        'healing_bonus' => ['label' => 'Бонус лечения', 'vm_field' => 'character_healing_bonus'],
        'shield_strength' => ['label' => 'Бонус щита', 'vm_field' => 'character_shield_strength'],
        'status_hit' => ['label' => 'Шанс наложения статуса', 'vm_field' => 'character_status_hit'],
        'status_resist' => ['label' => 'Сопротивление статусам', 'vm_field' => 'character_status_resist', 'acs_key' => 'status_resistance'],
        'luck' => ['label' => 'Удача', 'vm_field' => 'character_luck'],
    ] + ($includeModifierTargets ? ['ep' => ['label' => 'Максимальная энергия (EP)']] : []);
}

function af_kb_arpg_character_stat_options(bool $includeModifierTargets = false): array
{
    $options = [];
    foreach (af_kb_arpg_character_stat_registry($includeModifierTargets) as $key => $definition) {
        $options[] = ['value' => $key, 'label' => (string)$definition['label']];
    }
    return $options;
}

function af_kb_arpg_character_stat_label(string $key): string
{
    $definition = af_kb_arpg_character_stat_registry()[trim($key)] ?? null;
    return is_array($definition) ? (string)($definition['label'] ?? $key) : trim($key);
}

/** Shared passive-effect types consumed by every ARPG rules editor. */
function af_kb_arpg_passive_effect_registry(): array
{
    return [
        'stat_modifier' => 'Бонус к характеристике',
        'damage_bonus' => 'Увеличение урона',
        'damage_reduction' => 'Уменьшение получаемого урона',
        'healing_bonus' => 'Бонус лечения',
        'shield_bonus' => 'Бонус щита',
        'status_apply' => 'Шанс наложения статуса',
        'status_resistance' => 'Сопротивление статусам',
        'resource_restore' => 'Восстановление ресурса',
        'element_bonus' => 'Усиление элемента',
        'immunity' => 'Иммунитет',
        'conditional_bonus' => 'Условный бонус',
        'triggered_effect' => 'Триггерный эффект',
        'description' => 'Другое / описательный эффект',
    ];
}

function af_kb_arpg_passive_effect_options(): array
{
    $options = [];
    foreach (af_kb_arpg_passive_effect_registry() as $key => $label) {
        $options[] = ['value' => $key, 'label' => $label];
    }
    return $options;
}

/**
 * Adapts mechanical Origin schema fields to the canonical keys consumed by
 * Character Sheets. The Origin defaults below remain the source of truth: a
 * mapping entry is exposed only while its schema field actually exists there.
 */
function af_kb_arpg_origin_modifier_stat_definitions(): array
{
    $originSchema = af_kb_default_type_profile_payload_arpg('arpg_origin');
    $fieldMap = [
        'hp_base' => ['key' => 'hp'], 'attack_power_base' => ['key' => 'atk'],
        'defense_base' => ['key' => 'def'], 'movement_speed' => ['key' => 'speed'],
        'crit_rate_base' => ['key' => 'crit_rate'], 'crit_damage_base' => ['key' => 'crit_dmg'],
        'elemental_damage_bonus_base' => ['key' => 'element_damage_bonus'],
        'elemental_mastery_base' => ['key' => 'mastery'], 'healing_bonus_base' => ['key' => 'healing_bonus'],
        'shield_bonus_base' => ['key' => 'shield_strength'], 'status_hit_base' => ['key' => 'status_hit'],
        'status_resist_base' => ['key' => 'status_resist'], 'luck_base' => ['key' => 'luck'],
        'hp_per_level' => ['key' => 'hp_per_level', 'label' => 'HP per Level', 'vm_field' => 'character_hp', 'level_scaled' => true],
        'defense_per_level' => ['key' => 'defense_per_level', 'label' => 'Defense per Level', 'vm_field' => 'character_defense', 'level_scaled' => true],
        'attack_power_per_level' => ['key' => 'attack_power_per_level', 'label' => 'Attack Power per Level', 'vm_field' => 'character_attack_power', 'level_scaled' => true],
        'elemental_mastery_per_level' => ['key' => 'elemental_mastery_per_level', 'label' => 'Elemental Mastery per Level', 'vm_field' => 'character_elemental_mastery', 'level_scaled' => true],
    ];

    $definitions = [];
    foreach ($fieldMap as $originField => $definition) {
        if (!array_key_exists($originField, $originSchema) || !is_numeric($originSchema[$originField])) {
            continue;
        }
        $key = (string)$definition['key'];
        unset($definition['key']);
        $definition = array_merge((array)(af_kb_arpg_character_stat_registry()[$key] ?? []), $definition);
        $definition['origin_field'] = $originField;
        $definitions[$key] = $definition;
    }
    $definitions['status_resist'] = af_kb_arpg_character_stat_registry()['status_resist'] + ['origin_field' => 'status_resist_base'];
    $definitions['accuracy'] = af_kb_arpg_character_stat_registry()['accuracy'] + ['origin_field' => 'accuracy_base'];
    return $definitions;
}

function af_kb_arpg_origin_modifier_operations(): array
{
    return ['flat', 'percent'];
}

function af_kb_arpg_apply_origin_variant_modifiers(array $stats, array $rules, int $levelSteps = 0): array
{
    $definitions = af_kb_arpg_origin_modifier_stat_definitions();
    foreach ((array)($rules['modifiers'] ?? []) as $modifier) {
        if (!is_array($modifier) || !in_array((string)($modifier['mode'] ?? 'flat'), af_kb_arpg_origin_modifier_operations(), true)) {
            continue;
        }
        $definition = $definitions[af_kb_arpg_storage_stat_key(trim((string)($modifier['stat_key'] ?? '')))] ?? null;
        if (!is_array($definition) || !is_numeric($modifier['value'] ?? null)) {
            continue;
        }
        $target = (string)$definition['vm_field'];
        $scale = !empty($definition['level_scaled']) ? max(0, $levelSteps) : 1;
        // Percent-valued ARPG stats are stored in percentage points; both modes
        // therefore aggregate numerically while retaining their display semantics.
        $stats[$target] = (float)($stats[$target] ?? 0) + ((float)$modifier['value'] * $scale);
    }
    return $stats;
}

function af_kb_arpg_validate_origin_variant_modifier($modifier): array
{
    if (!is_array($modifier)) {
        return ['must be an object'];
    }
    $errors = [];
    if (!isset(af_kb_arpg_origin_modifier_stat_definitions()[af_kb_arpg_storage_stat_key(trim((string)($modifier['stat_key'] ?? '')))])) {
        $errors[] = 'has unsupported stat_key';
    }
    if (!in_array(trim((string)($modifier['mode'] ?? 'flat')), af_kb_arpg_origin_modifier_operations(), true)) {
        $errors[] = 'has unsupported mode';
    }
    if (!array_key_exists('value', $modifier) || !is_numeric($modifier['value'])) {
        $errors[] = 'value must be numeric';
    }
    if (isset($modifier['notes']) && !is_string($modifier['notes'])) {
        $errors[] = 'notes must be a string';
    }
    return $errors;
}

/** Published legacy modifiers are readable, but authoring may only preserve them exactly. */
function af_kb_origin_variant_legacy_modifiers(array $payload): array
{
    $leaf = af_kb_arpg_extract_rules_leaf($payload);
    return array_filter((array)($leaf['modifiers'] ?? []), static fn($row): bool =>
        is_array($row) && trim((string)($row['mode'] ?? 'flat')) === 'percent');
}

function af_kb_origin_variant_authoring_errors(array $proposed, ?array $entry): array
{
    $previous = ($entry['type'] ?? null) === AF_KB_TYPE_ORIGIN_VARIANT
        ? (array)af_kb_decode_json(af_kb_get_entry_data_json_for_editor($entry)) : [];
    $incoming = af_kb_origin_variant_legacy_modifiers($proposed);
    $existing = af_kb_origin_variant_legacy_modifiers($previous);
    return af_kb_arpg_acs_canonical($incoming) === af_kb_arpg_acs_canonical($existing) ? []
        : ['Origin Variant: новые модификаторы используют flat. Сохранённые percent меняются только через восстановление в ACP.'];
}

function af_kb_arpg_type_definition(string $typeKey): array
{
    return (array)(af_kb_arpg_type_registry()[$typeKey] ?? []);
}

function af_kb_arpg_envelope_defaults(string $typeKey): array
{
    $typeDef = af_kb_arpg_type_definition($typeKey);
    $isService = !empty($typeDef['service']);
    $typeProfile = (string)($typeDef['entity_kind'] ?? $typeKey);
    $defaults = [
        'schema' => AF_KB_ARPG_META_SCHEMA,
        'mechanic' => 'arpg',
        'tags' => [],
        'ui' => [
            'icon_class' => '',
            'icon_url' => '',
            'background_url' => '',
            'background_tab_url' => '',
        ],
        'blocks' => [],
        'rules' => [
            'schema' => AF_KB_ARPG_RULES_SCHEMA,
            'type_profile' => $typeProfile,
            'version' => '1.0',
        ],
    ];

    if (in_array($typeKey, [AF_KB_COMPETENCY_TYPE, AF_KB_SPECIALIZATION_TYPE], true)) {
        $defaults['rules']['visibility'] = ['catalog'=>true, 'search'=>true, 'internal'=>false];
    }

    if ($isService) {
        $defaults['rules']['type_profile'] = 'service_mechanics';
        $defaults['rules']['service_kind'] = 'mechanic_profile';
        $defaults['rules']['category'] = 'service.mechanics';
        $defaults['rules']['visibility'] = ['catalog' => false, 'search' => false, 'internal' => true];
        $defaults['rules']['stats_registry'] = [];
        $defaults['rules']['damage_type_registry'] = [];
        $defaults['rules']['targeting_registry'] = [];
        $defaults['rules']['resource_ops_registry'] = [];
        $defaults['rules']['modifier_modes_registry'] = [];
        $defaults['rules']['talent_rank_registry'] = [];
        $defaults['rules']['item_rarity_registry'] = [];
        $defaults['rules']['bestiary_rank_registry'] = [];
        $defaults['rules']['entries'] = [];
    }

    return $defaults;
}

function af_kb_default_type_profile_payload_arpg(string $typeKey): array
{
    $map = [
        'arpg_origin' => [
            'size' => 'medium',
            'creature_type' => 'humanoid',
            'movement_speed' => 100,
            'hp_base' => 100,
            'defense_base' => 5,
            'attack_power_base' => 10,
            'crit_rate_base' => 0,
            'crit_damage_base' => 0,
            'elemental_mastery_base' => 0,
            'elemental_damage_bonus_base' => 0,
            'healing_bonus_base' => 0,
            'shield_bonus_base' => 0,
            'status_hit_base' => 0,
            'status_resist_base' => 0,
            'accuracy_base' => 0,
            'luck_base' => 0,
            'hp_per_level' => 0,
            'defense_per_level' => 0,
            'attack_power_per_level' => 0,
            'elemental_mastery_per_level' => 0,
            'racial_bonuses_text' => '',
            'racial_traits_text' => '',
            'starting_notes' => '',
        ],
        'arpg_origin_variant' => [
            'inherits_from_origin' => true,
            'modifiers' => [],
            'effects' => [],
            'grants' => [],
            'resources' => [],
            'resistances' => [],
            'weaknesses' => [],
        ],
        'arpg_archetype' => [
            'base_damage_bonus' => 0,
            'base_defense_bonus' => 0,
            'hp_base' => 0,
            'defense_base' => 0,
            'attack_power_base' => 0,
            'crit_rate_base' => 0,
            'crit_damage_base' => 0,
            'elemental_mastery_base' => 0,
            'elemental_damage_bonus_base' => 0,
            'healing_bonus_base' => 0,
            'shield_bonus_base' => 0,
            'status_hit_base' => 0,
            'status_resist_base' => 0,
            'accuracy_base' => 0,
            'luck_base' => 0,
            'hp_per_level' => 0,
            'defense_per_level' => 0,
            'attack_power_per_level' => 0,
            'elemental_mastery_per_level' => 0,
            'slot_rules_text' => '',
            'description_notes' => '',
        ],
        'arpg_faction' => [
            'standing_model' => 'neutral',
            'vendor_access_text' => '',
            'story_flags_text' => '',
            'description_text' => '',
        ],
        'arpg_element' => [
            'entity_kind' => 'primary_element',
            'parent_ref' => null,
            'family' => '',
            'counter_element' => '',
            'description_text' => '',
        ],
        'arpg_lore' => [
            'linked_entities_text' => '',
            'timeline_text' => '',
            'source_text' => '',
        ],
        'arpg_ability' => [
            'type' => 'active',
            'subtype' => '',
            'slot' => 'skill_1',
            'damage_type' => 'physical',
            'targeting' => 'single_enemy',
            'range' => 0,
            'cast_time' => 0,
            'max_charges' => 1,
            'level_cap' => 20,
            'resources' => [],
            'effects' => [],
            'modifiers' => [],
            'triggers' => [],
            'conditions' => [],
            'stacking' => [],
            'upgrade_requirements' => [],
        ],
        'arpg_talent' => [
            'tree' => 'offense',
            'tier' => 1,
            'rank' => 'rare',
            'slot_type' => 'passive',
            'node_label' => '',
            'rank_weight' => 1,
            'socket_cost' => 1,
            'effects' => [],
            'passive_effects' => [],
            'modifiers' => [],
            'grants' => [],
            'requirements' => [],
            'mutual_exclusives' => [],
        ],
        'arpg_item' => [
            'item_kind' => 'weapon',
            'equip_slot' => 'weapon_one_hand',
            'rarity' => 'common',
            'subtype' => '',
            'level_min' => 1,
            'level_max' => 100,
            'progression_stage' => 'base',
            'level_cap' => 100,
            'base_stats' => [],
            'modifiers' => [],
            'effects' => [],
            'passive_effects' => [],
            'triggers' => [],
            'grants' => [],
            'upgrade_steps' => [],
            'weapon_class' => '',
            'base_damage' => 0,
            'damage_type' => 'physical',
            'attack_speed' => 0,
            'range' => 0,
            'crit_bonus' => 0,
            'armor_class' => '',
            'base_defense' => 0,
            'resist_profile_text' => '',
            'accessory_role' => '',
            'passive_focus_text' => '',
            'artifact_set_text' => '',
            'use_kind' => '',
            'stack_max' => 1,
            'use_cooldown' => 0,
            'material_grade' => '',
            'material_usage_text' => '',
            'quest_usage_text' => '',
        ],
        'arpg_bestiary' => [
            'family' => '',
            'archetype' => '',
            'faction' => '',
            'rank' => 'normal',
            'threat_tier' => 1,
            'level' => 1,
            'combat_stats' => ['hp' => 0, 'atk' => 0, 'def' => 0, 'speed' => 0, 'crit_rate' => 0, 'crit_dmg' => 0, 'element_damage_bonus' => 0, 'mastery' => 0, 'healing_bonus' => 0, 'shield_strength' => 0, 'status_hit' => 0, 'luck' => 0],
            'resists' => [],
            'weaknesses' => [],
            'ability_keys' => [],
            'loot' => [],
        ],
        'arpg_mechanics' => [
            'type_profile' => 'service_mechanics',
            'service_kind' => 'mechanic_profile',
            'category' => 'service.mechanics',
            'visibility' => ['catalog' => false, 'search' => false, 'internal' => true],
            'stats_registry' => [],
            'damage_type_registry' => [],
            'targeting_registry' => [],
            'resource_ops_registry' => [],
            'modifier_modes_registry' => [],
            'talent_rank_registry' => [],
            'item_rarity_registry' => [],
            'bestiary_rank_registry' => [],
            'formula_profile_registry' => [],
            'weapon_type_registry' => [],
            'entries' => [],
        ],
    ];

    $defaults = $map[$typeKey] ?? [];
    $field = af_kb_arpg_type_definition($typeKey)['base_ep_field'] ?? null;
    if ($field !== null) {
        $defaults[$field['key']] = $field['default'];
    }

    return $defaults;
}

function af_kb_default_type_definitions(): array
{
    $statsFields = [
        ['path' => 'fixed_bonuses.stats.str', 'type' => 'number', 'label_ru' => 'STR', 'label_en' => 'STR', 'required' => true, 'default' => 0],
        ['path' => 'fixed_bonuses.stats.dex', 'type' => 'number', 'label_ru' => 'DEX', 'label_en' => 'DEX', 'required' => true, 'default' => 0],
        ['path' => 'fixed_bonuses.stats.con', 'type' => 'number', 'label_ru' => 'CON', 'label_en' => 'CON', 'required' => true, 'default' => 0],
        ['path' => 'fixed_bonuses.stats.int', 'type' => 'number', 'label_ru' => 'INT', 'label_en' => 'INT', 'required' => true, 'default' => 0],
        ['path' => 'fixed_bonuses.stats.wis', 'type' => 'number', 'label_ru' => 'WIS', 'label_en' => 'WIS', 'required' => true, 'default' => 0],
        ['path' => 'fixed_bonuses.stats.cha', 'type' => 'number', 'label_ru' => 'CHA', 'label_en' => 'CHA', 'required' => true, 'default' => 0],
    ];

    $base = [
        'schema' => 'af_kb.ui.v1',
        'version' => 1,
        'fields' => [
            ['path' => 'schema', 'type' => 'string', 'label_ru' => 'Схема', 'label_en' => 'Schema', 'required' => true, 'readonly' => true, 'default' => AF_KB_RULES_SCHEMA],
        ],
    ];

    $typeMap = [
        'race' => ['Расы', 'Races'],
        'race_variant' => ['Разновидности рас', 'Race Variants'],
        'class' => ['Классы', 'Classes'],
        'theme' => ['Темы', 'Themes'],
        'character' => ['Персонажи', 'Characters'],
        'bestiary' => ['Бестиарий', 'Bestiary'],
        'skill' => ['Навыки', 'Skills'],
        'knowledge' => ['Знания', 'Knowledge'],
        'language' => ['Языки', 'Languages'],
        'item' => ['Предметы', 'Items'],
        'condition' => ['Состояния', 'Conditions'],
        'faction' => ['Фракции', 'Factions'],
        'perk' => ['Перки', 'Perks'],
        'spell' => ['Заклинания/ритуалы', 'Spells/Rituals'],
    ];

    $defs = [];
    foreach ($typeMap as $key => $titles) {
        $schema = $base;
        $rulesSchema = $key === 'item' ? 'af_kb.item.v2' : AF_KB_RULES_SCHEMA;

        $schema['title_ru'] = $titles[0] . ': параметры (' . $rulesSchema . ')';
        $schema['title_en'] = $titles[1] . ': rules (' . $rulesSchema . ')';
        $schema['root_defaults'] = ['schema' => $rulesSchema];

        if (in_array($key, ['race', 'race_variant', 'class', 'theme', 'skill', 'knowledge', 'perk', 'condition', 'spell'], true)) {
            $schema['root_defaults']['fixed_bonuses'] = [
                'stats' => ['str' => 0, 'dex' => 0, 'con' => 0, 'int' => 0, 'wis' => 0, 'cha' => 0],
                'hp' => 0,
                'ep' => 0,
            ];

            $schema['fields'] = array_merge($schema['fields'], $statsFields, [
                ['path' => 'fixed_bonuses.hp', 'type' => 'number', 'label_ru' => 'HP', 'label_en' => 'HP', 'required' => true, 'default' => 0],
                ['path' => 'fixed_bonuses.ep', 'type' => 'number', 'label_ru' => 'EP', 'label_en' => 'EP', 'required' => true, 'default' => 0],
                ['path' => 'effects', 'type' => 'array', 'label_ru' => 'Эффекты', 'label_en' => 'Effects', 'item' => ['type' => 'object', 'fields' => [
                    ['path' => 'op', 'type' => 'string', 'label_ru' => 'Операция', 'label_en' => 'Operation', 'required' => true],
                    ['path' => 'value', 'type' => 'number', 'label_ru' => 'Значение', 'label_en' => 'Value'],
                ]], 'default' => []],
            ]);
        }

        if (in_array($key, ['race', 'race_variant'], true)) {
            $schema['root_defaults'] += [
                'choices' => [],
                'traits' => [],
            ];

            $schema['fields'][] = [
                'path' => 'choices',
                'type' => 'array',
                'item' => [
                    'type' => 'object',
                    'fields' => [
                        ['path' => 'id', 'type' => 'string', 'required' => true],
                        [
                            'path' => 'type',
                            'type' => 'select',
                            'required' => true,
                            'options' => [
                                ['value' => 'language_pick'],
                                ['value' => 'stat_bonus'],
                                ['value' => 'kb_pick'],
                            ],
                        ],
                        ['path' => 'pick', 'type' => 'number', 'required' => true, 'default' => 1],
                        ['path' => 'kb_type', 'type' => 'string'],
                        ['path' => 'options', 'type' => 'array', 'item' => ['type' => 'string']],
                    ],
                ],
                'default' => [],
            ];

            $schema['fields'][] = [
                'path' => 'traits',
                'type' => 'array',
                'item' => [
                    'type' => 'object',
                    'fields' => [
                        ['path' => 'id', 'type' => 'string', 'required' => true],
                        ['path' => 'title', 'type' => 'i18n', 'required' => true],
                        ['path' => 'desc', 'type' => 'i18n', 'required' => true],
                        [
                            'path' => 'effects',
                            'type' => 'array',
                            'item' => [
                                'type' => 'object',
                                'fields' => [
                                    [
                                        'path' => 'op',
                                        'type' => 'select',
                                        'options' => [['value' => 'choice_ref']],
                                        'required' => true,
                                    ],
                                    ['path' => 'choice_id', 'type' => 'string', 'required' => true],
                                ],
                            ],
                        ],
                    ],
                ],
                'default' => [],
            ];
        }

        if (in_array($key, ['race', 'race_variant'], true)) {
            $schema['root_defaults'] += [
                'size' => 'medium',
                'creature_type' => 'humanoid',
                'speed' => 30,
                'languages' => ['common'],
                'hp_base' => 10,
                'effects' => [],
            ];

            $schema['fields'][] = [
                'path' => 'size',
                'type' => 'select',
                'label_ru' => 'Размер',
                'label_en' => 'Size',
                'required' => true,
                'options' => [
                    ['value' => 'tiny'],
                    ['value' => 'small'],
                    ['value' => 'medium'],
                    ['value' => 'large'],
                    ['value' => 'huge'],
                ],
                'default' => 'medium',
            ];

            $schema['fields'][] = [
                'path' => 'creature_type',
                'type' => 'select',
                'label_ru' => 'Тип существа',
                'label_en' => 'Creature type',
                'required' => true,
                'options' => [
                    ['value' => 'humanoid'],
                    ['value' => 'android'],
                    ['value' => 'construct'],
                    ['value' => 'mutant'],
                    ['value' => 'outsider'],
                    ['value' => 'beast'],
                    ['value' => 'undead'],
                    ['value' => 'other'],
                ],
                'default' => 'humanoid',
            ];

            $schema['fields'][] = ['path' => 'speed', 'type' => 'number', 'required' => true, 'default' => 30];
            $schema['fields'][] = ['path' => 'languages', 'type' => 'array', 'required' => true, 'item' => ['type' => 'string'], 'default' => ['common']];
            $schema['fields'][] = ['path' => 'hp_base', 'type' => 'number', 'required' => true, 'default' => 10];
        }

        if ($key === 'race_variant') {
            $schema['root_defaults'] += ['inherits_from_race' => true];
        }

        if (in_array($key, ['class', 'theme'], true)) {
            $schema['fields'][] = ['path' => 'hp_base', 'type' => 'number', 'label_ru' => 'Базовое HP', 'label_en' => 'Base HP', 'required' => false, 'default' => null];
        }

        if ($key === 'bestiary') {
            $schema['root_defaults'] = [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'bestiary',
                'version' => '1.0',
                'creature' => [
                    'size' => 'medium',
                    'kind' => 'humanoid',
                    'alignment' => '',
                    'challenge_rating' => '1',
                    'xp' => 0,
                    'proficiency_bonus' => 2,
                    'armor_class' => 10,
                    'hp' => ['average' => 10, 'dice' => '2d8+2'],
                    'speed' => ['walk' => 30],
                    'ability_scores' => ['str' => 10, 'dex' => 10, 'con' => 10, 'int' => 10, 'wis' => 10, 'cha' => 10],
                    'saving_throws' => [],
                    'skills' => [],
                    'senses' => ['passive_perception' => 10],
                    'languages' => [],
                    'damage_vulnerabilities' => [],
                    'damage_resistances' => [],
                    'damage_immunities' => [],
                    'condition_immunities' => [],
                    'notes' => '',
                ],
                'traits' => [],
                'actions' => [],
                'reactions' => [],
                'legendary_actions' => [],
                'loot' => [],
                'gm_notes' => '',
            ];

            $schema['fields'] = [
                ['path' => 'schema', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => AF_KB_RULES_SCHEMA],
                ['path' => 'type_profile', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'bestiary'],
                ['path' => 'version', 'type' => 'string', 'required' => true, 'default' => '1.0'],
                ['path' => 'creature.size', 'type' => 'select', 'required' => true, 'options' => [['value' => 'tiny'], ['value' => 'small'], ['value' => 'medium'], ['value' => 'large'], ['value' => 'huge'], ['value' => 'gargantuan']], 'default' => 'medium'],
                ['path' => 'creature.kind', 'type' => 'string', 'required' => true, 'default' => 'humanoid'],
                ['path' => 'creature.challenge_rating', 'type' => 'string', 'required' => true, 'default' => '1'],
                ['path' => 'creature.xp', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'creature.proficiency_bonus', 'type' => 'number', 'required' => true, 'default' => 2],
                ['path' => 'creature.armor_class', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.hp.average', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.hp.dice', 'type' => 'string', 'required' => true, 'default' => '2d8+2'],
                ['path' => 'creature.speed.walk', 'type' => 'number', 'required' => true, 'default' => 30],
                ['path' => 'creature.ability_scores.str', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.ability_scores.dex', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.ability_scores.con', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.ability_scores.int', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.ability_scores.wis', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.ability_scores.cha', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'creature.damage_vulnerabilities', 'type' => 'array', 'item' => ['type' => 'string'], 'default' => []],
                ['path' => 'creature.damage_resistances', 'type' => 'array', 'item' => ['type' => 'string'], 'default' => []],
                ['path' => 'creature.damage_immunities', 'type' => 'array', 'item' => ['type' => 'string'], 'default' => []],
                ['path' => 'creature.condition_immunities', 'type' => 'array', 'item' => ['type' => 'string'], 'default' => []],
                ['path' => 'traits', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path' => 'name', 'type' => 'i18n', 'required' => true], ['path' => 'desc', 'type' => 'i18n', 'required' => true]]], 'default' => []],
                ['path' => 'actions', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path' => 'name', 'type' => 'i18n', 'required' => true], ['path' => 'desc', 'type' => 'i18n', 'required' => true], ['path' => 'attack_bonus', 'type' => 'number'], ['path' => 'damage', 'type' => 'string']]], 'default' => []],
                ['path' => 'reactions', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path' => 'name', 'type' => 'i18n', 'required' => true], ['path' => 'desc', 'type' => 'i18n', 'required' => true]]], 'default' => []],
                ['path' => 'legendary_actions', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path' => 'name', 'type' => 'i18n', 'required' => true], ['path' => 'desc', 'type' => 'i18n', 'required' => true], ['path' => 'cost', 'type' => 'number', 'default' => 1]]], 'default' => []],
                ['path' => 'loot', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path' => 'kind', 'type' => 'select', 'required' => true, 'options' => [['value' => 'item'], ['value' => 'resource'], ['value' => 'currency'], ['value' => 'table'], ['value' => 'note']]], ['path' => 'ref_type', 'type' => 'string'], ['path' => 'ref_key', 'type' => 'string'], ['path' => 'chance', 'type' => 'number'], ['path' => 'qty_min', 'type' => 'number'], ['path' => 'qty_max', 'type' => 'number'], ['path' => 'notes', 'type' => 'i18n']]], 'default' => []],
                ['path' => 'gm_notes', 'type' => 'string', 'default' => ''],
            ];
        }

        if ($key === 'item') {
            $schema['root_defaults'] = [
                'schema' => 'af_kb.item.v2',
                'item' => [
                    'item_kind' => 'gear',
                    'rarity' => 'common',
                    'price' => 0,
                    'currency' => '',
                    'weight' => 0,
                    'stack_max' => 1,
                    'equip' => ['slot' => '', 'armor' => ['ac_bonus' => 0, 'armor_type' => 'light']],
                    'tags' => [],
                    'on_use' => ['cooldown' => 0, 'cost' => (object)[], 'effects' => []],
                    'on_equip' => ['effects' => [], 'grants' => []],
                    'requirements' => ['level' => 0, 'tags_any' => [], 'tags_all' => []],
                ],
            ];

            $schema['fields'] = [
                ['path' => 'schema', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'af_kb.item.v2'],
                ['path' => 'item.item_kind', 'type' => 'select', 'label_ru' => 'Подтип предмета', 'label_en' => 'Item kind', 'required' => true, 'options_dynamic' => ['source' => 'kb_item_kinds'], 'default' => 'gear'],
                ['path' => 'item.rarity', 'type' => 'select', 'required' => true, 'options' => [['value'=>'common'],['value'=>'uncommon'],['value'=>'rare'],['value'=>'unique'],['value'=>'illegal'],['value'=>'restricted'],['value'=>'legendary'],['value'=>'mythic']], 'default' => 'common'],
                ['path' => 'item.price', 'type' => 'number', 'default' => 0],
                ['path' => 'item.unique_role', 'type' => 'select', 'options' => [['value'=>''],['value'=>'weapon'],['value'=>'armor'],['value'=>'augmentation'],['value'=>'artifact'],['value'=>'gear'],['value'=>'consumable'],['value'=>'ammo']]],
                ['path' => 'item.equip.slot', 'type' => 'select', 'required' => true, 'options' => [['value'=>''],['value'=>'head'],['value'=>'body'],['value'=>'hands'],['value'=>'legs'],['value'=>'feet'],['value'=>'back'],['value'=>'belt'],['value'=>'weapon_mainhand'],['value'=>'weapon_offhand'],['value'=>'weapon_twohand'],['value'=>'weapon_ranged'],['value'=>'weapon_melee'],['value'=>'support_1'],['value'=>'support_2'],['value'=>'support_3'],['value'=>'ammo'],['value'=>'ammo_pouch'],['value'=>'gear'],['value'=>'artifact'],['value'=>'accessory']]],
                ['path' => 'item.equip.armor.ac_bonus', 'type' => 'number', 'default' => 0],
                ['path' => 'item.equip.armor.armor_type', 'type' => 'select', 'options' => [['value'=>'light'],['value'=>'medium'],['value'=>'heavy']], 'default' => 'light'],
                ['path' => 'item.on_use.effects', 'type' => 'array', 'item' => ['type' => 'object', 'fields' => [['path'=>'op','type'=>'select','required'=>true,'options'=>[['value'=>'add_stat'],['value'=>'add_hp'],['value'=>'add_ep'],['value'=>'kb_grant'],['value'=>'set_flag']]],['path'=>'stat','type'=>'select','options'=>[['value'=>'str'],['value'=>'dex'],['value'=>'con'],['value'=>'int'],['value'=>'wis'],['value'=>'cha']]],['path'=>'value','type'=>'number'],['path'=>'kb_type','type'=>'string'],['path'=>'kb_key','type'=>'string'],['path'=>'flag','type'=>'string']]], 'default' => []],
            ];
        }

        if ($key === 'character') {
            $schema['root_defaults'] = [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'character',
                'version' => '1.0',
                'character_profile' => [
                    'category' => 'canons',
                    'character_pic' => '',
                    'character_prototype' => '',
                    'character_name' => '',
                    'character_name_ru' => '',
                    'character_nicknames' => '',
                    'character_element' => '',
                    'character_gen' => '',
                    'character_race' => '',
                    'character_origin_variant' => '',
                    'character_class' => '',
                    'character_faction' => '',
                    'character_weapon' => '',
                    'character_age' => '',
                    'character_height' => '',
                    'character_weight' => '',
                    'character_activity' => '',
                    'character_app' => '',
                    'character_post' => '',
                    'character_userinfo' => '',
                ],
                'character_stats' => [
                    'character_hp' => 0,
                    'character_defense' => 0,
                    'character_element_damage_bonus' => 0,
                    'character_crit_damage' => 0,
                    'character_healing_received_bonus' => 0,
                    'character_attack_power' => 0,
                    'character_elemental_mastery' => 0,
                    'character_healing_bonus' => 0,
                    'character_shield_strength' => 0,
                    'character_luck' => 0,
                ],
                'character_abilities' => [],
                'character_links' => [],
                'character_meta' => [
                    'contract' => 'af_kb.character.contract.v1',
                    'contract_version' => '1.0',
                    'source' => 'kb_manual',
                ],
            ];

            $schema['fields'] = [
                ['path' => 'schema', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => AF_KB_RULES_SCHEMA],
                ['path' => 'type_profile', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'character'],
                ['path' => 'version', 'type' => 'string', 'required' => true, 'default' => '1.0'],
                ['path' => 'character_profile.category', 'type' => 'select', 'required' => true, 'options' => [['value' => 'canons'], ['value' => 'originals'], ['value' => 'roles']], 'default' => 'canons'],
                ['path' => 'character_profile.character_pic', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_prototype', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_name', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_name_ru', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_nicknames', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_element', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_gen', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_race', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_origin_variant', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_class', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_faction', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_weapon', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_age', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_height', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_weight', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_activity', 'type' => 'string', 'default' => ''],
                ['path' => 'character_profile.character_app', 'type' => 'textarea', 'default' => ''],
                ['path' => 'character_profile.character_post', 'type' => 'textarea', 'default' => ''],
                ['path' => 'character_profile.character_userinfo', 'type' => 'textarea', 'default' => ''],
                ['path' => 'character_stats.character_hp', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_defense', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_element_damage_bonus', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_crit_damage', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_healing_received_bonus', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_attack_power', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_elemental_mastery', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_healing_bonus', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_shield_strength', 'type' => 'number', 'default' => 0],
                ['path' => 'character_stats.character_accuracy', 'type' => 'number', 'min' => 0],
                ['path' => 'character_stats.character_luck', 'type' => 'number', 'default' => 0],
                ['path' => 'character_abilities', 'type' => 'array', 'default' => [], 'item' => ['type' => 'object', 'fields' => [
                    ['path' => 'slot_index', 'type' => 'number', 'required' => true, 'default' => 1],
                    ['path' => 'title', 'type' => 'string', 'required' => true, 'default' => ''],
                    ['path' => 'icon', 'type' => 'string', 'default' => ''],
                    ['path' => 'type', 'type' => 'select', 'required' => true, 'options' => [['value' => 'active'], ['value' => 'passive']], 'default' => 'active'],
                    ['path' => 'subtype', 'type' => 'string', 'default' => ''],
                    ['path' => 'slot', 'type' => 'string', 'default' => ''],
                    ['path' => 'damage_type', 'type' => 'string', 'default' => ''],
                    ['path' => 'target', 'type' => 'string', 'default' => ''],
                    ['path' => 'formula_profile', 'type' => 'string', 'default' => ''],
                    ['path' => 'duration_value', 'type' => 'string', 'default' => ''],
                    ['path' => 'range', 'type' => 'string', 'default' => ''],
                    ['path' => 'cooldown_value', 'type' => 'string', 'default' => ''],
                    ['path' => 'cooldown_unit', 'type' => 'string', 'default' => ''],
                    ['path' => 'cost_value', 'type' => 'string', 'default' => ''],
                    ['path' => 'cost_resource', 'type' => 'string', 'default' => ''],
                    ['path' => 'effects', 'type' => 'array', 'default' => [], 'item' => ['type' => 'object']],
                    ['path' => 'description', 'type' => 'textarea', 'default' => ''],
                    ['path' => 'ability_kb_key', 'type' => 'string', 'default' => ''],
                    ['path' => 'sortorder', 'type' => 'number', 'default' => 0],
                ]]],
                ['path' => 'character_meta.contract', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'af_kb.character.contract.v1'],
                ['path' => 'character_meta.contract_version', 'type' => 'string', 'required' => true, 'default' => '1.0'],
                ['path' => 'character_meta.source', 'type' => 'string', 'default' => 'kb_manual'],
                ['path' => 'character_links', 'type' => 'array', 'default' => [], 'item' => ['type' => 'object']],
            ];
        }

        $defs[] = [
            'type_key' => $key,
            'title_ru' => $titles[0],
            'title_en' => $titles[1],
            'desc_ru' => '',
            'desc_en' => '',
            'rules_schema' => $rulesSchema,
            'ui_schema_json' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_active' => $key === 'spell' ? 0 : 1,
            'sortorder' => count($defs),
        ];
        if ($key === 'character') {
            $defs[array_key_last($defs)]['mechanic_key'] = 'arpg';
        }
    }

    foreach (af_kb_default_arpg_type_definitions() as $arpgDef) {
        $defs[] = $arpgDef;
    }

    return $defs;
}

function af_kb_default_arpg_type_definitions(): array
{
    $defs = [];
    foreach (af_kb_arpg_type_registry() as $typeKey => $typeDef) {
        $titles = [(string)($typeDef['title_ru'] ?? $typeKey), (string)($typeDef['title_en'] ?? $typeKey)];
        $isService = !empty($typeDef['service']);
        $rootDefaults = af_kb_arpg_envelope_defaults($typeKey);
        $requiredMap = [
            'arpg_origin' => ['rules.size', 'rules.creature_type', 'rules.movement_speed', 'rules.hp_base', 'rules.defense_base', 'rules.attack_power_base', 'rules.crit_rate_base', 'rules.crit_damage_base', 'rules.elemental_mastery_base', 'rules.elemental_damage_bonus_base', 'rules.healing_bonus_base', 'rules.shield_bonus_base', 'rules.status_hit_base', 'rules.luck_base', 'rules.hp_per_level', 'rules.defense_per_level', 'rules.attack_power_per_level', 'rules.elemental_mastery_per_level', 'rules.racial_bonuses_text', 'rules.racial_traits_text', 'rules.starting_notes'],
            'arpg_archetype' => ['rules.base_damage_bonus', 'rules.base_defense_bonus', 'rules.hp_base', 'rules.defense_base', 'rules.attack_power_base', 'rules.crit_rate_base', 'rules.crit_damage_base', 'rules.elemental_mastery_base', 'rules.elemental_damage_bonus_base', 'rules.healing_bonus_base', 'rules.shield_bonus_base', 'rules.status_hit_base', 'rules.luck_base', 'rules.hp_per_level', 'rules.defense_per_level', 'rules.attack_power_per_level', 'rules.elemental_mastery_per_level', 'rules.slot_rules_text', 'rules.description_notes'],
            'arpg_element' => ['rules.family', 'rules.counter_element', 'rules.description_text'],
            'arpg_faction' => ['rules.standing_model', 'rules.vendor_access_text', 'rules.story_flags_text', 'rules.description_text'],
            'arpg_lore' => ['rules.linked_entities_text', 'rules.timeline_text', 'rules.source_text'],
            'arpg_ability' => ['rules.type', 'rules.subtype', 'rules.slot', 'rules.damage_type', 'rules.targeting', 'rules.range', 'rules.cast_time', 'rules.max_charges', 'rules.level_cap', 'rules.resources', 'rules.effects', 'rules.modifiers', 'rules.triggers', 'rules.conditions', 'rules.stacking', 'rules.upgrade_requirements'],
            'arpg_talent' => ['rules.tree', 'rules.tier', 'rules.rank', 'rules.max_rank', 'rules.slot_type', 'rules.node_label', 'rules.rank_weight', 'rules.socket_cost', 'rules.effects', 'rules.passive_effects', 'rules.modifiers', 'rules.grants', 'rules.requirements', 'rules.mutual_exclusives'],
            'arpg_item' => ['rules.item_kind', 'rules.equip_slot', 'rules.rarity', 'rules.subtype', 'rules.level_min', 'rules.level_max', 'rules.progression_stage', 'rules.level_cap', 'rules.base_stats', 'rules.modifiers', 'rules.effects', 'rules.passive_effects', 'rules.triggers', 'rules.grants', 'rules.upgrade_steps'],
            'arpg_bestiary' => ['rules.family', 'rules.archetype', 'rules.faction', 'rules.rank', 'rules.threat_tier', 'rules.level', 'rules.combat_stats.hp', 'rules.combat_stats.atk', 'rules.combat_stats.def', 'rules.combat_stats.speed', 'rules.combat_stats.crit_rate', 'rules.combat_stats.crit_dmg', 'rules.combat_stats.element_damage_bonus', 'rules.combat_stats.mastery', 'rules.combat_stats.healing_bonus', 'rules.combat_stats.shield_strength', 'rules.combat_stats.status_hit', 'rules.combat_stats.luck', 'rules.resists', 'rules.weaknesses', 'rules.ability_keys', 'rules.loot'],
            'arpg_mechanics' => ['rules.service_kind', 'rules.category', 'rules.visibility.catalog', 'rules.visibility.search', 'rules.visibility.internal', 'rules.entries'],
        ];

        $fieldsMap = [
            'arpg_origin' => [
                ['path' => 'rules.size', 'type' => 'string', 'required' => true, 'default' => 'medium'],
                ['path' => 'rules.creature_type', 'type' => 'string', 'required' => true, 'default' => 'humanoid'],
                ['path' => 'rules.movement_speed', 'type' => 'number', 'required' => true, 'default' => 100],
                ['path' => 'rules.hp_base', 'type' => 'number', 'required' => true, 'default' => 100],
                ['path' => 'rules.defense_base', 'type' => 'number', 'required' => true, 'default' => 5],
                ['path' => 'rules.attack_power_base', 'type' => 'number', 'required' => true, 'default' => 10],
                ['path' => 'rules.crit_rate_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.crit_damage_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_mastery_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_damage_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.healing_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.shield_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.status_hit_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.status_resist_base', 'type' => 'number', 'required' => false],
                ['path' => 'rules.accuracy_base', 'type' => 'number', 'required' => false],
                ['path' => 'rules.luck_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.hp_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.defense_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.attack_power_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_mastery_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.racial_bonuses_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.racial_traits_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.starting_notes', 'type' => 'string', 'required' => true, 'default' => ''],
            ],
            'arpg_archetype' => [
                ['path' => 'rules.base_damage_bonus', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.base_defense_bonus', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.hp_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.defense_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.attack_power_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.crit_rate_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.crit_damage_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_mastery_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_damage_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.healing_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.shield_bonus_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.status_hit_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.status_resist_base', 'type' => 'number', 'required' => false],
                ['path' => 'rules.accuracy_base', 'type' => 'number', 'required' => false],
                ['path' => 'rules.luck_base', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.hp_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.defense_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.attack_power_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.elemental_mastery_per_level', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.slot_rules_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.description_notes', 'type' => 'string', 'required' => true, 'default' => ''],
            ],
            'arpg_faction' => [
                ['path' => 'rules.standing_model', 'type' => 'string', 'required' => true, 'default' => 'neutral'],
                ['path' => 'rules.vendor_access_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.story_flags_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.description_text', 'type' => 'string', 'required' => true, 'default' => ''],
            ],
            'arpg_element' => [
                ['path' => 'rules.entity_kind', 'type' => 'select', 'options' => ['primary_element','magic_direction']],
                ['path' => 'rules.parent_ref', 'type' => 'object', 'required' => false],
                ['path' => 'rules.family', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.counter_element', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.description_text', 'type' => 'string', 'required' => true, 'default' => ''],
            ],
            'arpg_lore' => [
                ['path' => 'rules.linked_entities_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.timeline_text', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.source_text', 'type' => 'string', 'required' => true, 'default' => ''],
            ],
            'arpg_ability' => [
                ['path' => 'rules.type', 'type' => 'string', 'required' => true, 'default' => 'active'],
                ['path' => 'rules.subtype', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.slot', 'type' => 'string', 'required' => true, 'default' => 'skill_1'],
                ['path' => 'rules.damage_type', 'type' => 'select', 'required' => true, 'options' => array_map(static fn($value) => ['value' => $value], af_kb_arpg_damage_type_values()), 'default' => 'physical'],
                ['path' => 'rules.targeting', 'type' => 'string', 'required' => true, 'default' => 'single_enemy'],
                ['path' => 'rules.range', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.cast_time', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.cooldown_value', 'type' => 'number', 'required' => false],
                ['path' => 'rules.cooldown_unit', 'type' => 'select', 'required' => false, 'options' => ['own_turn','target_turn','round']],
                ['path' => 'rules.duration_value', 'type' => 'number', 'required' => false],
                ['path' => 'rules.duration_unit', 'type' => 'select', 'required' => false, 'options' => ['own_turn','target_turn','round']],
                ['path' => 'rules.max_charges', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.level_cap', 'type' => 'number', 'required' => true, 'default' => 20],
                ['path' => 'rules.resources', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.effects', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.modifiers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.triggers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.conditions', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.stacking', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.upgrade_requirements', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
            ],
            'arpg_talent' => [
                ['path' => 'rules.tree', 'type' => 'string', 'required' => true, 'default' => 'offense'],
                ['path' => 'rules.tier', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.rank', 'type' => 'string', 'required' => true, 'default' => 'rare'],
                ['path' => 'rules.max_rank', 'type' => 'number', 'required' => false, 'default' => 1],
                ['path' => 'rules.slot_type', 'type' => 'string', 'required' => true, 'default' => 'passive'],
                ['path' => 'rules.node_label', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.rank_weight', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.socket_cost', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.effects', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.passive_effects', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.modifiers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.grants', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.requirements', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.mutual_exclusives', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
            ],
            'arpg_item' => [
                ['path' => 'rules.item_kind', 'type' => 'string', 'required' => true, 'default' => 'weapon'],
                ['path' => 'rules.equip_slot', 'type' => 'string', 'required' => true, 'default' => 'weapon_one_hand'],
                ['path' => 'rules.rarity', 'type' => 'string', 'required' => true, 'default' => 'common'],
                ['path' => 'rules.subtype', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.level_min', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.level_max', 'type' => 'number', 'required' => true, 'default' => 100],
                ['path' => 'rules.progression_stage', 'type' => 'string', 'required' => true, 'default' => 'base'],
                ['path' => 'rules.level_cap', 'type' => 'number', 'required' => true, 'default' => 100],
                ['path' => 'rules.base_stats', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.modifiers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.effects', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.passive_effects', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.triggers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.grants', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.upgrade_steps', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.weapon_class', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.base_damage', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.damage_type', 'type' => 'string', 'default' => 'physical'],
                ['path' => 'rules.attack_speed', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.range', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.crit_bonus', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.armor_class', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.base_defense', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.resist_profile_text', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.accessory_role', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.passive_focus_text', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.artifact_set_text', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.use_kind', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.stack_max', 'type' => 'number', 'default' => 1],
                ['path' => 'rules.use_cooldown', 'type' => 'number', 'default' => 0],
                ['path' => 'rules.material_grade', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.material_usage_text', 'type' => 'string', 'default' => ''],
                ['path' => 'rules.quest_usage_text', 'type' => 'string', 'default' => ''],
            ],
            'arpg_pet' => [
                ['path' => 'rules.rarity', 'type' => 'string', 'required' => true],
                ['path' => 'rules.combat_allowed', 'type' => 'boolean', 'default' => false],
                ['path' => 'rules.transfer_allowed', 'type' => 'boolean', 'default' => false],
                ['path' => 'rules.bestiary', 'type' => 'object'],
                ['path' => 'rules.max_hp', 'type' => 'number', 'min' => 0],
                ['path' => 'rules.sources', 'type' => 'array', 'item' => ['type' => 'string']],
                ['path' => 'rules.acquisition', 'type' => 'object'],
                ['path' => 'rules.progression', 'type' => 'object'],
                ['path' => 'rules.expedition', 'type' => 'object'],
            ],
            'arpg_bestiary' => [
                ['path' => 'rules.family', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.archetype', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.faction', 'type' => 'string', 'required' => true, 'default' => ''],
                ['path' => 'rules.rank', 'type' => 'select', 'required' => true, 'options' => [['value' => 'normal'], ['value' => 'elite'], ['value' => 'champion'], ['value' => 'boss'], ['value' => 'world_boss'], ['value' => 'raid_boss'], ['value' => 'custom']], 'default' => 'normal'],
                ['path' => 'rules.threat_tier', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.level', 'type' => 'number', 'required' => true, 'default' => 1],
                ['path' => 'rules.combat_stats.hp', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.atk', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.def', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.speed', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.crit_rate', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.crit_dmg', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.element_damage_bonus', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.mastery', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.healing_bonus', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.shield_strength', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.status_hit', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.combat_stats.status_resist', 'type' => 'number', 'required' => false],
                ['path' => 'rules.combat_stats.accuracy', 'type' => 'number', 'required' => false],
                ['path' => 'rules.combat_stats.luck', 'type' => 'number', 'required' => true, 'default' => 0],
                ['path' => 'rules.resists', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object', 'fields' => [['path' => 'damage_type', 'type' => 'string', 'required' => true], ['path' => 'value', 'type' => 'number', 'required' => true], ['path' => 'notes', 'type' => 'string', 'default' => '']]], 'default' => []],
                ['path' => 'rules.weaknesses', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object', 'fields' => [['path' => 'damage_type', 'type' => 'string', 'required' => true], ['path' => 'value', 'type' => 'number', 'required' => true], ['path' => 'notes', 'type' => 'string', 'default' => '']]], 'default' => []],
                ['path' => 'rules.ability_keys', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object', 'fields' => [
                    ['path' => 'slot_index', 'type' => 'number', 'default' => 1],
                    ['path' => 'ability_name', 'type' => 'string', 'default' => ''],
                    ['path' => 'icon_url', 'type' => 'string', 'default' => ''],
                    ['path' => 'icon_class', 'type' => 'string', 'default' => ''],
                    ['path' => 'type', 'type' => 'select', 'options' => [['value' => 'active'], ['value' => 'passive'], ['value' => 'ultimate']], 'default' => 'active'],
                    ['path' => 'ability_type', 'type' => 'select', 'options' => [['value' => 'active'], ['value' => 'passive']], 'default' => 'active'],
                    ['path' => 'subtype', 'type' => 'string', 'default' => ''],
                    ['path' => 'slot', 'type' => 'string', 'default' => ''],
                    ['path' => 'damage_type', 'type' => 'select', 'options' => [['value' => 'elemental'], ['value' => 'healing'], ['value' => 'hybrid'], ['value' => 'physical'], ['value' => 'fire'], ['value' => 'ice'], ['value' => 'water'], ['value' => 'electric'], ['value' => 'wind'], ['value' => 'earth'], ['value' => 'nature'], ['value' => 'light'], ['value' => 'dark'], ['value' => 'void'], ['value' => 'quantum'], ['value' => 'imaginary'], ['value' => 'aether'], ['value' => 'anomaly'], ['value' => 'ether'], ['value' => 'fusion'], ['value' => 'glacio'], ['value' => 'aero'], ['value' => 'havoc'], ['value' => 'spectro'], ['value' => 'dendro'], ['value' => 'pyro'], ['value' => 'hydro'], ['value' => 'electro'], ['value' => 'cryo'], ['value' => 'anemo'], ['value' => 'geo'], ['value' => 'lightning'], ['value' => 'poison'], ['value' => 'acid'], ['value' => 'bleed'], ['value' => 'arcane'], ['value' => 'holy'], ['value' => 'shadow'], ['value' => 'slash'], ['value' => 'pierce'], ['value' => 'blunt'], ['value' => 'true'], ['value' => 'kinetic'], ['value' => 'custom']], 'default' => 'physical'],
                    ['path' => 'targeting', 'type' => 'select', 'options' => [['value' => 'self'], ['value' => 'single_enemy'], ['value' => 'single_ally'], ['value' => 'line'], ['value' => 'cone'], ['value' => 'aoe_ground'], ['value' => 'aoe_around_self'], ['value' => 'global'], ['value' => 'custom']], 'default' => 'single_enemy'],
                    ['path' => 'range', 'type' => 'number', 'default' => 0],
                    ['path' => 'cast_time', 'type' => 'number', 'default' => 0],
                    ['path' => 'cooldown', 'type' => 'number', 'default' => 0],
                    ['path' => 'duration', 'type' => 'number', 'default' => 0],
                    ['path' => 'max_charges', 'type' => 'number', 'default' => 0],
                    ['path' => 'level_cap', 'type' => 'number', 'default' => 0],
                    ['path' => 'ability_description', 'type' => 'string', 'default' => ''],
                    ['path' => 'effects', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                    ['path' => 'modifiers', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                    ['path' => 'grants', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                    ['path' => 'ability_kb_key', 'type' => 'string', 'default' => ''],
                    ['path' => 'ability_key', 'type' => 'string', 'default' => ''],
                    ['path' => 'notes', 'type' => 'string', 'default' => ''],
                    ['path' => 'sortorder', 'type' => 'number', 'default' => 0],
                ]], 'default' => []],
                ['path' => 'rules.loot', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object', 'fields' => [['path' => 'loot_key', 'type' => 'string', 'required' => true], ['path' => 'kind', 'type' => 'string', 'required' => true], ['path' => 'qty_min', 'type' => 'number', 'required' => true], ['path' => 'qty_max', 'type' => 'number', 'required' => true], ['path' => 'chance', 'type' => 'number', 'required' => true], ['path' => 'notes', 'type' => 'string', 'default' => '']]], 'default' => []],
            ],
            'arpg_mechanics' => [
                ['path' => 'rules.service_kind', 'type' => 'select', 'required' => true, 'options' => array_map(static fn($kind) => ['value' => $kind], af_kb_arpg_service_entity_kinds())],
                ['path' => 'rules.category', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'service.mechanics'],
                ['path' => 'rules.visibility.catalog', 'type' => 'bool', 'required' => true, 'readonly' => true, 'default' => false],
                ['path' => 'rules.visibility.search', 'type' => 'bool', 'required' => true, 'readonly' => true, 'default' => false],
                ['path' => 'rules.visibility.internal', 'type' => 'bool', 'required' => true, 'readonly' => true, 'default' => true],
                ['path' => 'rules.stats_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.damage_type_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.targeting_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.resource_ops_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.modifier_modes_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.talent_rank_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.item_rarity_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.bestiary_rank_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.formula_profile_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.weapon_type_registry', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.entries', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object', 'fields' => [
                    ['path' => 'key', 'type' => 'string', 'required' => true, 'default' => ''],
                    ['path' => 'title', 'type' => 'string', 'default' => ''],
                    ['path' => 'group', 'type' => 'string', 'default' => ''],
                    ['path' => 'description', 'type' => 'string', 'default' => ''],
                    ['path' => 'calc_family', 'type' => 'string', 'default' => ''],
                    ['path' => 'duration_supported', 'type' => 'number', 'default' => 0],
                    ['path' => 'ui_hint', 'type' => 'string', 'default' => ''],
                    ['path' => 'active', 'type' => 'number', 'default' => 1],
                    ['path' => 'default_range_profile', 'type' => 'string', 'default' => ''],
                    ['path' => 'starter_weapon_template', 'type' => 'string', 'default' => ''],
                    ['path' => 'label_ru', 'type' => 'string', 'default' => ''],
                    ['path' => 'label_en', 'type' => 'string', 'default' => ''],
                    ['path' => 'label_img', 'type' => 'string', 'default' => ''],
                    ['path' => 'notes', 'type' => 'string', 'default' => ''],
                    ['path' => 'sortorder', 'type' => 'number', 'default' => 0],
                    ['path' => 'is_active', 'type' => 'number', 'default' => 1],
                ]], 'default' => []],
            ],
        ];

        $requiredMap['arpg_origin_variant'] = ['rules.inherits_from_origin', 'rules.modifiers'];
        $fieldsMap['arpg_origin_variant'] = [
            ['path' => 'rules.inherits_from_origin', 'type' => 'bool', 'required' => true, 'readonly' => true, 'default' => true],
            ['path' => 'rules.modifiers', 'type' => 'array', 'required' => true, 'item' => ['type' => 'object'], 'default' => []],
            ['path' => 'rules.effects', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
            ['path' => 'rules.grants', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
            ['path' => 'rules.resources', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
            ['path' => 'rules.resistances', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
            ['path' => 'rules.weaknesses', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
        ];

        if (isset($typeDef['base_ep_field'])) {
            $field = $typeDef['base_ep_field'];
            $fieldsMap[$typeKey][] = [
                'path' => 'rules.' . $field['key'],
                'type' => $field['type'],
                'label_ru' => $field['label'],
                'default' => $field['default'],
                'min' => $field['min'],
            ];
        }

        if (in_array($typeKey, ['arpg_ability','arpg_talent','arpg_item','arpg_bestiary'], true)) {
            $fieldsMap[$typeKey][] = ['path'=>'rules.magic_direction_ref', 'type'=>'object', 'required'=>false];
            $fieldsMap[$typeKey][] = ['path'=>'rules.damage_element', 'type'=>'string', 'required'=>false];
        }

        $schema = [
            'schema' => 'af_kb.ui.v1',
            'version' => 1,
            'title_ru' => $titles[0] . ': параметры (' . AF_KB_ARPG_META_SCHEMA . ')',
            'title_en' => $titles[1] . ': rules (' . AF_KB_ARPG_META_SCHEMA . ')',
            'ui_profile' => 'arpg',
            'rules_enabled' => true,
            'ui_rules_editor' => true,
            'modifier_stat_options' => in_array($typeKey, ['arpg_origin_variant', 'arpg_talent', 'arpg_item', 'arpg_ability'], true) ? af_kb_arpg_character_stat_options() : [],
            'modifier_operations' => $typeKey === AF_KB_TYPE_ORIGIN_VARIANT ? ['flat'] : (in_array($typeKey, ['arpg_talent', 'arpg_item', 'arpg_ability'], true) ? af_kb_arpg_origin_modifier_operations() : []),
            'rules_schema' => AF_KB_ARPG_META_SCHEMA,
            'rules_required_keys' => ['schema', 'mechanic', 'tags', 'ui', 'blocks', 'rules'],
            'required_paths' => array_values($requiredMap[$typeKey] ?? []),
            'root_defaults' => $rootDefaults,
            'fields' => array_merge([
                ['path' => 'schema', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => AF_KB_ARPG_META_SCHEMA],
                ['path' => 'mechanic', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => 'arpg'],
                ['path' => 'tags', 'type' => 'array', 'item' => ['type' => 'string'], 'default' => []],
                ['path' => 'ui.icon_class', 'type' => 'string', 'default' => ''],
                ['path' => 'ui.icon_url', 'type' => 'string', 'default' => ''],
                ['path' => 'ui.background_url', 'type' => 'string', 'default' => ''],
                ['path' => 'ui.background_tab_url', 'type' => 'string', 'default' => ''],
                ['path' => 'blocks', 'type' => 'array', 'item' => ['type' => 'object'], 'default' => []],
                ['path' => 'rules.schema', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => AF_KB_ARPG_RULES_SCHEMA],
                ['path' => 'rules.type_profile', 'type' => 'string', 'required' => true, 'readonly' => true, 'default' => (string)($rootDefaults['rules']['type_profile'] ?? '')],
                ['path' => 'rules.version', 'type' => 'string', 'required' => true, 'default' => '1.0'],
            ], (array)($fieldsMap[$typeKey] ?? [])),
        ];

        // Optional machine contracts are metadata, never defaults applied to old entries.
        $schema['math_modifier_contract'] = af_kb_arpg_math_contract();
        $schema['mechanics_contract'] = af_kb_arpg_mechanics_contract();
        if ($typeKey === 'arpg_mechanics') {
            $schema['service_entry_contracts']['formula_def'] = [
                'key' => 'string', 'version' => 'string', 'inputs' => 'numeric_type_map',
                'expression' => 'bounded_numeric_ast', 'output_type' => 'number|integer',
                'output_unit' => 'string', 'rounding' => af_kb_arpg_math_contract()['rounding'],
                'min_value' => 'optional_number', 'max_value' => 'optional_number', 'notes' => 'string',
            ];
            $schema['service_entry_contracts']['formula_profile_optional'] = [
                'formula_def_key' => 'string', 'formula_def_version' => 'string', 'parameters' => 'numeric_map', 'output_stat_key' => 'ep',
            ];
        }
        $schema['root_defaults']['rules'] = array_replace_recursive(
            (array)($schema['root_defaults']['rules'] ?? []),
            af_kb_default_type_profile_payload_arpg($typeKey)
        );

        $defs[] = [
            'type_key' => $typeKey,
            'title_ru' => $titles[0],
            'title_en' => $titles[1],
            'desc_ru' => '',
            'desc_en' => '',
            'rules_schema' => AF_KB_ARPG_META_SCHEMA,
            'ui_schema_json' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mechanic_key' => 'arpg',
            'is_active' => $isService ? 0 : 1,
            'sortorder' => 100 + count($defs),
        ];
    }

    return $defs;
}

function af_kb_default_item_kind_definitions(): array
{
    return [
        ['kind_key' => 'weapon', 'title_ru' => 'Оружие', 'title_en' => 'Weapon', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"equip":{"slot":"weapon_mainhand","unique":true,"two_handed":false,"stackable":false}}},{"op":"set_required","path":"equip.slot","required":true}]}', 'sortorder' => 10],
        ['kind_key' => 'armor', 'title_ru' => 'Броня', 'title_en' => 'Armor', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"equip":{"slot":"body","unique":true,"stackable":false}}},{"op":"set_required","path":"equip.slot","required":true}]}', 'sortorder' => 20],
        ['kind_key' => 'gear', 'title_ru' => 'Снаряжение', 'title_en' => 'Gear', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[]}', 'sortorder' => 30],
        ['kind_key' => 'consumable', 'title_ru' => 'Расходник', 'title_en' => 'Consumable', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"equip":{"slot":"support_1","stackable":true}}}]}', 'sortorder' => 40],
        ['kind_key' => 'ammo', 'title_ru' => 'Боеприпас', 'title_en' => 'Ammo', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"equip":{"slot":"ammo"}}}]}', 'sortorder' => 50],
        ['kind_key' => 'augmentation', 'title_ru' => 'Аугментация', 'title_en' => 'Augmentation', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[]}', 'sortorder' => 60],
        ['kind_key' => 'artifact', 'title_ru' => 'Артефакт', 'title_en' => 'Artifact', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"equip":{"slot":"artifact"}}}]}', 'sortorder' => 70],
        ['kind_key' => 'unique', 'title_ru' => 'Уникальный', 'title_en' => 'Unique', 'ui_schema_json' => '{"schema":"af_kb.ui.overlay.v1","version":1,"patch":[{"op":"set_defaults","defaults":{"unique_role":"gear","equip":{"slot":"gear"}}}]}', 'sortorder' => 80],
    ];
}

function af_kb_normalize_item_kind(string $kind): string
{
    $kind = strtolower(trim($kind));
    if ($kind === '') {
        return '';
    }

    $aliases = [
        'cyberware' => 'augmentation',
        'implant' => 'augmentation',
        'weapon_offhand' => 'weapon',
        'helmet' => 'armor',
    ];

    return $aliases[$kind] ?? $kind;
}

/* -------------------- LANG -------------------- */

function af_knowledgebase_load_lang(bool $admin = false): void
{
    global $lang;

    if (!is_object($lang)) {
        if (class_exists('MyLanguage')) {
            $lang = new MyLanguage();
        } else {
            return;
        }
    }

    $base = 'advancedfunctionality_' . AF_KB_ID;

    $langFolder = !empty($lang->language) ? (string)$lang->language : 'russian';
    $expectedFile = MYBB_ROOT . 'inc/languages/' . $langFolder . '/' . $base . '.lang.php';

    if (!is_file($expectedFile) && function_exists('af_sync_addon_languages')) {
        try {
            af_sync_addon_languages();
        } catch (Throwable $e) {
            // ignore
        }
    }

    if (!is_file($expectedFile)) {
        return;
    }

    if ($admin) {
        $lang->load($base, true, true);
    } else {
        $lang->load($base);
    }
}

/* -------------------- SETTINGS HELPERS -------------------- */

function af_kb_setting_name(string $key): string
{
    return 'af_' . $key;
}

function af_kb_get_setting(string $key, $default = null)
{
    global $mybb;
    return $mybb->settings[$key] ?? $default;
}

function af_kb_get_default_mechanic_mode(): string
{
    $raw = (string)af_kb_get_setting('af_kb_default_mechanic_mode', AF_KB_DEFAULT_MECHANIC_KEY);
    $normalized = strtolower(trim($raw));
    if ($normalized === 'arpg') {
        return 'arpg';
    }

    return AF_KB_DEFAULT_MECHANIC_KEY;
}

function af_kb_get_catalog_active_mechanic_key(): string
{
    return af_kb_get_default_mechanic_mode();
}

function af_kb_sql_mechanic_filter(string $column, ?string $mechanicKey = null): string
{
    global $db;

    $normalized = af_kb_normalize_mechanic_key((string)($mechanicKey ?? af_kb_get_catalog_active_mechanic_key()));
    if (!af_kb_is_allowed_mechanic_key($normalized)) {
        $normalized = AF_KB_DEFAULT_MECHANIC_KEY;
    }

    $escapedDefault = $db->escape_string(AF_KB_DEFAULT_MECHANIC_KEY);
    $escapedMechanic = $db->escape_string($normalized);
    return "(LOWER(COALESCE(NULLIF({$column}, ''), '{$escapedDefault}'))='{$escapedMechanic}')";
}

function af_kb_get_mechanic_options(): array
{
    return [
        'dnd' => 'DnD-механика',
        'arpg' => 'ARPG-механика',
    ];
}

function af_kb_is_allowed_mechanic_key(string $mechanicKey): bool
{
    $options = af_kb_get_mechanic_options();
    return isset($options[af_kb_normalize_mechanic_key($mechanicKey)]);
}

function af_kb_ensure_group(string $name, string $title, string $desc): int
{
    global $db;

    $q = $db->simple_select('settinggroups', 'gid', "name='".$db->escape_string($name)."'", ['limit' => 1]);
    $gid = (int)$db->fetch_field($q, 'gid');
    if ($gid) {
        return $gid;
    }

    $max = $db->fetch_field($db->simple_select('settinggroups', 'MAX(disporder) AS m'), 'm');
    $disp = (int)$max + 1;

    $db->insert_query('settinggroups', [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'disporder'   => $disp,
        'isdefault'   => 0,
    ]);

    return (int)$db->insert_id();
}

function af_kb_ensure_setting(int $gid, string $name, string $title, string $desc, string $type, string $value, int $order): void
{
    global $db;

    $q = $db->simple_select('settings', 'sid', "name='".$db->escape_string($name)."'", ['limit' => 1]);
    $sid = (int)$db->fetch_field($q, 'sid');

    $row = [
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'optionscode' => $db->escape_string($type),
        'disporder'   => $order,
        'gid'         => $gid,
    ];

    if ($sid) {
        // Activation and schema upgrades may refresh setting metadata, but the
        // value belongs to the administrator and must survive reactivation.
        $db->update_query('settings', $row, "sid={$sid}");
    } else {
        $row['name'] = $db->escape_string($name);
        $row['value'] = $db->escape_string($value);
        $db->insert_query('settings', $row);
    }
}

function af_kb_migrate_legacy_categories_ui_setting(): void
{
    global $db;

    $legacyUi = $db->fetch_array($db->simple_select('settings', 'sid,value', "name='af_kb_categories_ui'", ['limit' => 1]));
    if (!empty($legacyUi['sid'])) {
        $legacyValue = ((string)($legacyUi['value'] ?? 'sidebar') === 'top') ? 'top' : 'sidebar';
        $currentSid = (int)$db->fetch_field($db->simple_select(
            'settings',
            'sid',
            "name='af_kb_categories_ui_position'",
            ['limit' => 1]
        ), 'sid');

        if ($currentSid === 0) {
            $db->update_query('settings', [
                'name' => 'af_kb_categories_ui_position',
                'value' => $db->escape_string($legacyValue),
            ], 'sid=' . (int)$legacyUi['sid']);
        } else {
            // A canonical value is already present, so it wins over stale
            // migration data left by an older release.
            $db->delete_query('settings', 'sid=' . (int)$legacyUi['sid']);
        }
    }
}

function af_kb_ensure_categories_ui_position_setting(int $gid, string $title, string $desc): void
{
    global $db;

    $name = 'af_kb_categories_ui_position';
    $optionsCode = "select\nsidebar=Sidebar\ntop=Top block";

    $existing = $db->fetch_array($db->simple_select(
        'settings',
        'sid,value',
        "name='" . $db->escape_string($name) . "'",
        ['limit' => 1]
    ));

    if (!empty($existing['sid'])) {
        $updateRow = [
            'title'       => $db->escape_string($title),
            'description' => $db->escape_string($desc),
            'optionscode' => $db->escape_string($optionsCode),
            'disporder'   => 10,
            'gid'         => $gid,
        ];

        $db->update_query('settings', $updateRow, "sid=" . (int)$existing['sid']);
        return;
    }

    af_kb_ensure_setting(
        $gid,
        $name,
        $title,
        $desc,
        $optionsCode,
        'sidebar',
        10
    );
}

function af_kb_ensure_default_mechanic_mode_setting(int $gid, string $title, string $desc): void
{
    $optionsCode = "select\ndnd=DnD-механика\narpg=ARPG-механика";
    af_kb_ensure_setting(
        $gid,
        'af_kb_default_mechanic_mode',
        $title,
        $desc,
        $optionsCode,
        AF_KB_DEFAULT_MECHANIC_KEY,
        11
    );
}

/* -------------------- INSTALL / UNINSTALL -------------------- */
function af_knowledgebase_install(): bool
{
    global $db, $lang;

    af_knowledgebase_load_lang(true);

    if (!$db->table_exists('af_kb_types')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(64) NOT NULL UNIQUE,
  mechanic_key VARCHAR(32) NOT NULL DEFAULT 'dnd',
  title_ru VARCHAR(255) NOT NULL DEFAULT '',
  title_en VARCHAR(255) NOT NULL DEFAULT '',
  short_ru TEXT NOT NULL,
  short_en TEXT NOT NULL,
  description_ru TEXT NOT NULL,
  description_en TEXT NOT NULL,
  icon_class VARCHAR(128) NOT NULL DEFAULT '',
  icon_url VARCHAR(255) NOT NULL DEFAULT '',
  banner_url VARCHAR(255) NOT NULL DEFAULT '',
  bg_url VARCHAR(255) NOT NULL DEFAULT '',
  bg_tab_url VARCHAR(255) NOT NULL DEFAULT '',
  sortorder INT NOT NULL DEFAULT 0,
  show_in_catalog TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }


    if (!$db->table_exists('af_kb_item_kinds')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_item_kinds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind_key VARCHAR(64) NOT NULL UNIQUE,
  title_ru VARCHAR(255) NOT NULL,
  title_en VARCHAR(255) NOT NULL,
  desc_ru TEXT NULL,
  desc_en TEXT NULL,
  ui_schema_json MEDIUMTEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sortorder INT NOT NULL DEFAULT 0,
  updated_at INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_entries')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(64) NOT NULL,
  `key` VARCHAR(64) NOT NULL,
  title_ru VARCHAR(255) NOT NULL DEFAULT '',
  title_en VARCHAR(255) NOT NULL DEFAULT '',
  short_ru TEXT NOT NULL,
  short_en TEXT NOT NULL,
  body_ru MEDIUMTEXT NOT NULL,
  body_en MEDIUMTEXT NOT NULL,
  tech_ru TEXT NOT NULL,
  tech_en TEXT NOT NULL,
  meta_json MEDIUMTEXT NOT NULL,
  data_json MEDIUMTEXT NOT NULL,
  item_kind VARCHAR(64) NULL,
  icon_class VARCHAR(128) NOT NULL DEFAULT '',
  icon_url VARCHAR(255) NOT NULL DEFAULT '',
  banner_url VARCHAR(255) NOT NULL DEFAULT '',
  bg_url VARCHAR(255) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  sortorder INT NOT NULL DEFAULT 0,
  updated_at INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_type_key (type, `key`),
  KEY type_active_sort (type, active, sortorder),
  KEY item_kind (item_kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_blocks')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entry_id INT UNSIGNED NOT NULL,
  block_key VARCHAR(64) NOT NULL DEFAULT '',
  title_ru VARCHAR(255) NOT NULL DEFAULT '',
  title_en VARCHAR(255) NOT NULL DEFAULT '',
  content_ru MEDIUMTEXT NOT NULL,
  content_en MEDIUMTEXT NOT NULL,
  data_json MEDIUMTEXT NOT NULL,
  icon_class VARCHAR(128) NOT NULL DEFAULT '',
  icon_url VARCHAR(255) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  sortorder INT NOT NULL DEFAULT 0,
  KEY entry_sort (entry_id, sortorder),
  KEY entry_block_key (entry_id, block_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_categories')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_categories (
  cat_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(64) NOT NULL,
  parent_id INT UNSIGNED NOT NULL DEFAULT 0,
  `key` VARCHAR(64) NOT NULL,
  title_ru VARCHAR(255) NOT NULL DEFAULT '',
  title_en VARCHAR(255) NOT NULL DEFAULT '',
  description_ru MEDIUMTEXT NULL,
  description_en MEDIUMTEXT NULL,
  sortorder INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  updated_at INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_type_key (type, `key`),
  KEY type_parent_sort (type, parent_id, sortorder),
  KEY type_active (type, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_entry_categories')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_entry_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entry_id INT UNSIGNED NOT NULL,
  cat_id INT UNSIGNED NOT NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_entry_cat (entry_id, cat_id),
  KEY cat_id_idx (cat_id),
  KEY entry_id_idx (entry_id),
  KEY entry_primary (entry_id, is_primary)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_relations')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_relations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  from_type VARCHAR(64) NOT NULL,
  from_key VARCHAR(64) NOT NULL,
  rel_type VARCHAR(64) NOT NULL,
  to_type VARCHAR(64) NOT NULL,
  to_key VARCHAR(64) NOT NULL,
  meta_json MEDIUMTEXT NOT NULL,
  sortorder INT NOT NULL DEFAULT 0,
  KEY from_idx (from_type, from_key, rel_type),
  KEY to_idx (to_type, to_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    if (!$db->table_exists('af_kb_log')) {
        $sql = <<<SQL
CREATE TABLE {TABLE_PREFIX}af_kb_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uid INT UNSIGNED NOT NULL,
  action VARCHAR(32) NOT NULL,
  type VARCHAR(64) NOT NULL,
  `key` VARCHAR(64) NOT NULL,
  diff_json MEDIUMTEXT NOT NULL,
  dateline INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
        $db->write_query(str_replace('{TABLE_PREFIX}', TABLE_PREFIX, $sql));
    }

    $gid = af_kb_ensure_group(
        'af_knowledgebase',
        $lang->af_knowledgebase_group ?? 'AF: Knowledge Base',
        $lang->af_knowledgebase_group_desc ?? 'Settings for Knowledge Base addon.'
    );

    af_kb_ensure_setting(
        $gid,
        'af_knowledgebase_enabled',
        $lang->af_knowledgebase_enabled ?? 'Enable Knowledge Base',
        $lang->af_knowledgebase_enabled_desc ?? 'Yes/No',
        'yesno',
        '1',
        1
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_public_catalog',
        $lang->af_kb_public_catalog ?? 'Public catalog',
        $lang->af_kb_public_catalog_desc ?? 'Show catalog for everyone.',
        'yesno',
        '1',
        2
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_nav_link_enabled',
        $lang->af_kb_nav_link_enabled ?? 'KB nav link',
        $lang->af_kb_nav_link_enabled_desc ?? 'Show Knowledge Base link in the top navigation.',
        'yesno',
        '1',
        3
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_assets_blacklist',
        'KB assets blacklist',
        'One per line: script.php or script.php?action=value. KB JS/CSS will not be injected on matching pages.',
        'textarea',
        'index.php',
        4
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_editor_groups',
        $lang->af_kb_editor_groups ?? 'Editor groups',
        $lang->af_kb_editor_groups_desc ?? 'CSV of group IDs that can edit.',
        'text',
        '',
        5
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_types_manage_groups',
        $lang->af_kb_types_manage_groups ?? 'Type management groups',
        $lang->af_kb_types_manage_groups_desc ?? 'CSV of group IDs that can manage types.',
        'text',
        '',
        6
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_atf_map',
        $lang->af_kb_atf_map ?? 'ATF → KB mapping',
        $lang->af_kb_atf_map_desc ?? 'JSON mapping of ATF field → KB type.',
        'textarea',
        '{}',
        7
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_manage_groups',
        'KB categories management groups',
        'CSV of group IDs that can manage KB categories and entry mappings.',
        'text',
        '3,4',
        8
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_categories_enabled',
        'Enable KB categories',
        'Yes/No',
        'yesno',
        '1',
        9
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_categories_require_primary',
        'Require primary category',
        'Yes/No',
        'yesno',
        '0',
        10
    );
    af_kb_migrate_legacy_categories_ui_setting();
    af_kb_ensure_categories_ui_position_setting(
        $gid,
        $lang->af_kb_categories_ui_position ?? 'KB categories UI position',
        $lang->af_kb_categories_ui_position_desc ?? 'Sidebar or top block for categories tree.'
    );
    af_kb_ensure_default_mechanic_mode_setting(
        $gid,
        $lang->af_kb_default_mechanic_mode ?? 'KB default mechanic mode',
        $lang->af_kb_default_mechanic_mode_desc ?? 'Preferred/default KB mechanic mode for new types and upcoming UI.'
    );

    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
    if (function_exists('af_rebuild_and_reload_settings')) {
        af_rebuild_and_reload_settings();
    }

    af_kb_templates_install_or_update();
    af_kb_ensure_schema();
    af_kb_seed_defaults();
    af_kb_ensure_alias_file();

    return true;
}

function af_knowledgebase_uninstall(): bool
{
    AF_Task_Manager::requireSync('uninstall', 'knowledgebase');
    global $db;
    // DO NOT DROP KB TABLES OR DELETE ENTRIES ON UNINSTALL (Hanna requirement)

    $db->delete_query('settings', "name IN ('af_knowledgebase_enabled','af_kb_public_catalog','af_kb_nav_link_enabled','af_kb_assets_blacklist','af_kb_editor_groups','af_kb_types_manage_groups','af_kb_atf_map','af_kb_manage_groups','af_kb_categories_enabled','af_kb_categories_require_primary','af_kb_categories_ui_position','af_kb_categories_ui','af_kb_default_mechanic_mode')");
    $db->delete_query('settinggroups', "name='af_knowledgebase'");
    $db->delete_query('templates', "title LIKE 'knowledgebase_%'");

    af_kb_remove_alias_file_if_owned();

    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
    if (function_exists('af_rebuild_and_reload_settings')) {
        af_rebuild_and_reload_settings();
    }

    return true;
}

function af_knowledgebase_activate(): bool
{
    global $lang;

    af_knowledgebase_load_lang(true);

    $gid = af_kb_ensure_settinggroup(
        'af_knowledgebase',
        $lang->af_knowledgebase_group ?? 'AF: Knowledge Base',
        $lang->af_knowledgebase_group_desc ?? 'Settings for Knowledge Base addon.'
    );

    af_kb_migrate_legacy_categories_ui_setting();
    af_kb_ensure_categories_ui_position_setting(
        $gid,
        $lang->af_kb_categories_ui_position ?? 'KB categories UI position',
        $lang->af_kb_categories_ui_position_desc ?? 'Sidebar or top block for categories tree.'
    );
    af_kb_ensure_default_mechanic_mode_setting(
        $gid,
        $lang->af_kb_default_mechanic_mode ?? 'KB default mechanic mode',
        $lang->af_kb_default_mechanic_mode_desc ?? 'Preferred/default KB mechanic mode for new types and upcoming UI.'
    );
    af_kb_ensure_setting(
        $gid,
        'af_kb_assets_blacklist',
        'KB assets blacklist',
        'One per line: script.php or script.php?action=value. KB JS/CSS will not be injected on matching pages.',
        'textarea',
        'index.php',
        4
    );
    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
    if (function_exists('af_rebuild_and_reload_settings')) {
        af_rebuild_and_reload_settings();
    }

    af_kb_templates_install_or_update();
    af_kb_ensure_schema();
    af_kb_seed_defaults();
    af_kb_ensure_alias_file();
    return true;
}

function af_knowledgebase_upgrade(): bool
{
    global $db;
    if (!$db->table_exists('af_kb_types')) return false;
    af_kb_seed_arpg_types('arpg_pet');
    return af_kb_ensure_definition_history();
}

function af_knowledgebase_deactivate(): bool
{
    af_kb_remove_alias_file_if_owned();
    return true;
}

function af_kb_alias_target_path(): string
{
    return MYBB_ROOT . 'kb.php';
}

function af_kb_alias_asset_path(): string
{
    return AF_KB_ASSETS . 'kb.php';
}

function af_kb_alias_is_ours(?string $path = null): bool
{
    $path = $path ?? af_kb_alias_target_path();
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }

    $content = (string)@file_get_contents($path);
    return strpos($content, AF_KB_ALIAS_MARKER) !== false;
}

function af_kb_alias_available(): bool
{
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'kb.php') {
        return true;
    }

    return af_kb_alias_is_ours();
}

function af_kb_ensure_alias_file(): bool
{
    $target = af_kb_alias_target_path();
    $asset = af_kb_alias_asset_path();

    if (!is_file($asset) || !is_readable($asset)) {
        return false;
    }

    if (is_file($target) && !af_kb_alias_is_ours($target)) {
        if (defined('IN_ADMINCP') && function_exists('flash_message')) {
            flash_message('KnowledgeBase: kb.php already exists and is not managed by AF, alias was not installed. Fallback to misc.php is enabled.', 'error');
        }
        return false;
    }

    return (bool)@copy($asset, $target);
}

function af_kb_remove_alias_file_if_owned(): void
{
    $target = af_kb_alias_target_path();
    if (af_kb_alias_is_ours($target)) {
        @unlink($target);
    }
}

function af_kb_url(array $params = [], bool $html = false): string
{
    $useAlias = af_kb_alias_available();
    $script = $useAlias ? 'kb.php' : 'misc.php';

    if (!$useAlias) {
        $params = array_merge(['action' => 'kb'], $params);
    }

    if ($useAlias && (($params['action'] ?? '') === 'kb' || ($params['action'] ?? '') === 'index')) {
        unset($params['action']);
    }

    $url = $script;
    if (!empty($params)) {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $url .= '?' . ($html ? str_replace('&', '&amp;', $query) : $query);
    }

    return $url;
}

/* -------------------- TEMPLATES -------------------- */

function af_kb_templates_install_or_update(): void
{
    global $db;

    if (!is_dir(AF_KB_TPL_DIR)) {
        return;
    }

    $files = glob(AF_KB_TPL_DIR . '*.html');
    if (!$files) {
        return;
    }

    foreach ($files as $file) {
        $name = basename($file, '.html');
        // Retired catalog templates may still exist in older deployments.
        // Leave saved copies and administrator themes untouched on Update.
        if ($name === '' || in_array($name, ['knowledgebase_list_character', 'knowledgebase_list_character_entry'], true)) {
            continue;
        }
        $tpl = @file_get_contents($file);
        if ($tpl === false) {
            continue;
        }

        $title = $db->escape_string($name);
        $existing = $db->simple_select('templates', 'tid', "title='{$title}' AND sid='-1'", ['limit' => 1]);
        $tid = (int)$db->fetch_field($existing, 'tid');

        $row = [
            'title'    => $title,
            'template' => $db->escape_string($tpl),
            'sid'      => -1,
            'version'  => '1839',
            'dateline' => TIME_NOW,
        ];

        if ($tid) {
            $db->update_query('templates', $row, "tid='{$tid}'");
        } else {
            $db->insert_query('templates', $row);
        }
    }
}

function af_kb_ensure_schema(): void
{
    global $db;

    if (!af_kb_ensure_definition_history()) throw new RuntimeException('KB_DEFINITION_HISTORY_UNAVAILABLE');

    if ($db->table_exists('af_kb_types')) {

        if (!$db->field_exists('type_key', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'type_key', "VARCHAR(64) NOT NULL DEFAULT ''");
            $db->write_query("UPDATE ".TABLE_PREFIX."af_kb_types SET type_key=type WHERE type_key=''");
        }
        if (!$db->field_exists('mechanic_key', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'mechanic_key', "VARCHAR(32) NOT NULL DEFAULT '" . AF_KB_DEFAULT_MECHANIC_KEY . "'");
        }
        $db->write_query(
            "UPDATE " . TABLE_PREFIX . "af_kb_types"
            . " SET mechanic_key='" . $db->escape_string(AF_KB_DEFAULT_MECHANIC_KEY) . "'"
            . " WHERE mechanic_key IS NULL OR mechanic_key=''"
        );
        if (!$db->field_exists('desc_ru', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'desc_ru', "TEXT NULL");
        }
        if (!$db->field_exists('desc_en', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'desc_en', "TEXT NULL");
        }
        if (!$db->field_exists('rules_schema', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'rules_schema', "VARCHAR(64) NOT NULL DEFAULT 'af_kb.rules.v1'");
        }
        if (!$db->field_exists('ui_schema_json', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'ui_schema_json', "MEDIUMTEXT NOT NULL");
            $db->write_query("UPDATE ".TABLE_PREFIX."af_kb_types SET ui_schema_json='{}' WHERE ui_schema_json=''");
        }
        if (!$db->field_exists('show_in_catalog', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'show_in_catalog', 'TINYINT(1) NOT NULL DEFAULT 1');
            $serviceKeys = af_kb_catalog_service_keys_sql();
            $db->update_query('af_kb_types', ['show_in_catalog' => 0], "type IN ({$serviceKeys}) OR type_key IN ({$serviceKeys})");
        }
        if (!$db->field_exists('is_active', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'is_active', "TINYINT(1) NOT NULL DEFAULT 1");
            $db->write_query("UPDATE ".TABLE_PREFIX."af_kb_types SET is_active=active");
        }
        if (!$db->field_exists('updated_at', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'updated_at', "INT UNSIGNED NOT NULL DEFAULT 0");
        }
        if (!$db->field_exists('icon_class', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'icon_class', "VARCHAR(128) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('icon_url', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'icon_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('banner_url', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'banner_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('short_ru', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'short_ru', "TEXT NOT NULL");
        }
        if (!$db->field_exists('short_en', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'short_en', "TEXT NOT NULL");
        }
        if (!$db->field_exists('bg_url', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'bg_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('bg_tab_url', 'af_kb_types')) {
            $db->add_column('af_kb_types', 'bg_tab_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
    }

    if ($db->table_exists('af_kb_entries')) {

        if (!$db->field_exists('data_json', 'af_kb_entries')) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . "af_kb_entries ADD COLUMN data_json MEDIUMTEXT NOT NULL AFTER meta_json");
        }

        if (!$db->field_exists('item_kind', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'item_kind', "VARCHAR(64) NULL");
            $db->write_query("ALTER TABLE ".TABLE_PREFIX."af_kb_entries ADD KEY item_kind (item_kind)");
        }
        if (!$db->field_exists('icon_class', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'icon_class', "VARCHAR(128) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('icon_url', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'icon_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('bg_url', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'bg_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('banner_url', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'banner_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('tech_ru', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'tech_ru', "TEXT NOT NULL");
        }
        if (!$db->field_exists('tech_en', 'af_kb_entries')) {
            $db->add_column('af_kb_entries', 'tech_en', "TEXT NOT NULL");
        }

        af_kb_migrate_data_json_once();
    }

    if (!$db->table_exists('af_kb_categories')) {
        $sql = "CREATE TABLE " . TABLE_PREFIX . "af_kb_categories (
"
            . "  cat_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
"
            . "  type VARCHAR(64) NOT NULL,
"
            . "  parent_id INT UNSIGNED NOT NULL DEFAULT 0,
"
            . "  `key` VARCHAR(64) NOT NULL,
"
            . "  title_ru VARCHAR(255) NOT NULL DEFAULT '',
"
            . "  title_en VARCHAR(255) NOT NULL DEFAULT '',
"
            . "  description_ru MEDIUMTEXT NULL,
"
            . "  description_en MEDIUMTEXT NULL,
"
            . "  sortorder INT NOT NULL DEFAULT 0,
"
            . "  active TINYINT(1) NOT NULL DEFAULT 1,
"
            . "  updated_at INT UNSIGNED NOT NULL DEFAULT 0,
"
            . "  UNIQUE KEY uniq_type_key (type, `key`),
"
            . "  KEY type_parent_sort (type, parent_id, sortorder),
"
            . "  KEY type_active (type, active)
"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $db->write_query($sql);
    }

    if (!$db->table_exists('af_kb_entry_categories')) {
        $sql = "CREATE TABLE " . TABLE_PREFIX . "af_kb_entry_categories (
"
            . "  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
"
            . "  entry_id INT UNSIGNED NOT NULL,
"
            . "  cat_id INT UNSIGNED NOT NULL,
"
            . "  is_primary TINYINT(1) NOT NULL DEFAULT 0,
"
            . "  UNIQUE KEY uniq_entry_cat (entry_id, cat_id),
"
            . "  KEY cat_id_idx (cat_id),
"
            . "  KEY entry_id_idx (entry_id),
"
            . "  KEY entry_primary (entry_id, is_primary)
"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $db->write_query($sql);
    }

    if ($db->table_exists('af_kb_blocks')) {
        if (!$db->field_exists('icon_class', 'af_kb_blocks')) {
            $db->add_column('af_kb_blocks', 'icon_class', "VARCHAR(128) NOT NULL DEFAULT ''");
        }
        if (!$db->field_exists('icon_url', 'af_kb_blocks')) {
            $db->add_column('af_kb_blocks', 'icon_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        }
    }
}

function af_kb_migration_flag_key(): string
{
    return 'af_kb_data_json_migrated_v1';
}

function af_kb_migrate_data_json_once(): void
{
    global $cache;

    $flagKey = af_kb_migration_flag_key();
    $flags = [];
    if (is_object($cache)) {
        $cached = $cache->read('af_kb_schema_flags');
        if (is_array($cached)) {
            $flags = $cached;
        }
    }

    if (!empty($flags[$flagKey])) {
        return;
    }

    af_kb_migrate_data_json();

    $flags[$flagKey] = TIME_NOW;
    if (is_object($cache)) {
        $cache->update('af_kb_schema_flags', $flags);
    }
}

function af_kb_migrate_data_json(): void
{
    global $db;

    if (!$db->table_exists('af_kb_entries') || !$db->field_exists('data_json', 'af_kb_entries')) {
        return;
    }

    $where = "active=1";
    if ($db->field_exists('type', 'af_kb_entries')) {
        $where .= " AND `type`='item'";
    }

    $q = $db->simple_select('af_kb_entries', '*', $where);
    while ($entry = $db->fetch_array($q)) {
        $detected = af_kb_detect_entry_data_json((array)$entry);
        $normalized = af_kb_normalize_rules_json((string)($detected['json'] ?? '{}'));
        $db->update_query(
            'af_kb_entries',
            ['data_json' => $db->escape_string($normalized), 'updated_at' => TIME_NOW],
            'id=' . (int)$entry['id']
        );
    }
}

function af_kb_seed_defaults(): void
{
    global $db;

    $requiredTypes = ['race', 'race_variant', 'class', 'theme', 'character', 'bestiary', 'skill', 'knowledge', 'language', 'item'];
    $defaultsByType = [];
    foreach (af_kb_default_type_definitions() as $row) {
        $defaultsByType[(string)$row['type_key']] = $row;
    }

    foreach ($requiredTypes as $idx => $typeKey) {
        $existing = $db->fetch_array($db->simple_select('af_kb_types', '*', "(type='".$db->escape_string($typeKey)."' OR type_key='".$db->escape_string($typeKey)."')", ['limit' => 1]));

        $defaultRow = $defaultsByType[$typeKey] ?? [
            'type_key' => $typeKey,
            'title_ru' => ucfirst($typeKey),
            'title_en' => ucfirst($typeKey),
            'rules_schema' => $typeKey === 'item' ? 'af_kb.item.v2' : AF_KB_RULES_SCHEMA,
            'ui_schema_json' => json_encode(af_kb_default_ui_schema_for_type($typeKey), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_active' => 1,
            'sortorder' => $idx,
        ];

        $defaultUiSchemaJson = trim((string)($defaultRow['ui_schema_json'] ?? ''));
        if ($defaultUiSchemaJson === '' || $defaultUiSchemaJson === '{}' || $defaultUiSchemaJson === '[]') {
            $defaultUiSchemaJson = json_encode(
                af_kb_default_ui_schema_for_type($typeKey),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }
        $defaultRow['ui_schema_json'] = $defaultUiSchemaJson;

        $defaultRulesSchema = trim((string)($defaultRow['rules_schema'] ?? ''));
        if ($defaultRulesSchema === '') {
            $defaultRulesSchema = $typeKey === 'item' ? 'af_kb.item.v2' : AF_KB_RULES_SCHEMA;
        }

        if (!$existing) {
            $db->insert_query('af_kb_types', [
                'type' => $db->escape_string($defaultRow['type_key']),
                'type_key' => $db->escape_string($defaultRow['type_key']),
                'mechanic_key' => $db->escape_string((string)($defaultRow['mechanic_key'] ?? AF_KB_DEFAULT_MECHANIC_KEY)),
                'title_ru' => $db->escape_string($defaultRow['title_ru']),
                'title_en' => $db->escape_string($defaultRow['title_en']),
                'short_ru' => '',
                'short_en' => '',
                'description_ru' => '',
                'description_en' => '',
                'desc_ru' => '',
                'desc_en' => '',
                'rules_schema' => $db->escape_string($defaultRulesSchema),
                'ui_schema_json' => $db->escape_string($defaultRow['ui_schema_json']),
                'active' => (int)$defaultRow['is_active'],
                'is_active' => (int)$defaultRow['is_active'],
                'sortorder' => (int)$defaultRow['sortorder'],
                'updated_at' => TIME_NOW,
            ]);
            continue;
        }

        // Character has always used the ARPG character contract (ARPG
        // origins/elements/archetypes and character_* combat stats). Correct
        // only the type metadata; entry keys and payloads stay untouched.
        if ($typeKey === 'character' && af_kb_get_type_mechanic_key($existing) !== 'arpg') {
            $db->update_query('af_kb_types', [
                'mechanic_key' => $db->escape_string('arpg'),
                'updated_at' => TIME_NOW,
            ], 'id=' . (int)$existing['id']);
        }

        continue;
    }

    if ($db->table_exists('af_kb_item_kinds')) {
        foreach (af_kb_default_item_kind_definitions() as $row) {
            $existing = $db->fetch_array($db->simple_select('af_kb_item_kinds', '*', "kind_key='".$db->escape_string($row['kind_key'])."'", ['limit' => 1]));
            if (!$existing) {
                $db->insert_query('af_kb_item_kinds', [
                    'kind_key' => $db->escape_string($row['kind_key']),
                    'title_ru' => $db->escape_string($row['title_ru']),
                    'title_en' => $db->escape_string($row['title_en']),
                    'desc_ru' => '',
                    'desc_en' => '',
                    'ui_schema_json' => $db->escape_string($row['ui_schema_json']),
                    'is_active' => 1,
                    'sortorder' => (int)$row['sortorder'],
                    'updated_at' => TIME_NOW,
                ]);
                continue;
            }
        }
    }

    af_kb_seed_arpg_types();
    af_kb_seed_arpg_elements();
    af_kb_seed_arpg_mechanics_option_sets();
    af_kb_fill_arpg_mechanics_documentation();
    af_kb_seed_character_categories();
}

function af_kb_seed_character_categories(): void
{
    global $db;

    if (!$db->table_exists('af_kb_categories')) {
        return;
    }

    $defs = [
        ['key' => 'canons', 'title_ru' => 'Каноны', 'title_en' => 'Canons', 'sortorder' => 10],
        ['key' => 'originals', 'title_ru' => 'Оригиналы', 'title_en' => 'Originals', 'sortorder' => 20],
        ['key' => 'roles', 'title_ru' => 'Роли', 'title_en' => 'Roles', 'sortorder' => 30],
    ];

    foreach ($defs as $row) {
        $existing = $db->fetch_array($db->simple_select(
            'af_kb_categories',
            '*',
            "type='character' AND `key`='" . $db->escape_string((string)$row['key']) . "'",
            ['limit' => 1]
        ));

        if ($existing) {
            continue;
        }

        af_kb_cat_create(
            'character',
            0,
            (string)$row['key'],
            (string)$row['title_ru'],
            (string)$row['title_en'],
            '',
            '',
            (int)$row['sortorder'],
            1
        );
    }
}

function af_kb_seed_arpg_types(?string $only = null): void
{
    global $db;

    $definitions = af_kb_default_arpg_type_definitions();
    foreach ($definitions as $idx => $defaultRow) {
        $typeKey = (string)($defaultRow['type_key'] ?? '');
        if ($typeKey === '' || ($only !== null && $typeKey !== $only)) {
            continue;
        }

        $existing = $db->fetch_array($db->simple_select('af_kb_types', '*', "(type='".$db->escape_string($typeKey)."' OR type_key='".$db->escape_string($typeKey)."')", ['limit' => 1]));
        if (!$existing) {
            $db->insert_query('af_kb_types', [
                'type' => $db->escape_string($typeKey),
                'type_key' => $db->escape_string($typeKey),
                'mechanic_key' => $db->escape_string('arpg'),
                'title_ru' => $db->escape_string((string)($defaultRow['title_ru'] ?? $typeKey)),
                'title_en' => $db->escape_string((string)($defaultRow['title_en'] ?? $typeKey)),
                'short_ru' => '',
                'short_en' => '',
                'description_ru' => '',
                'description_en' => '',
                'desc_ru' => '',
                'desc_en' => '',
                'rules_schema' => $db->escape_string((string)($defaultRow['rules_schema'] ?? AF_KB_ARPG_META_SCHEMA)),
                'ui_schema_json' => $db->escape_string((string)($defaultRow['ui_schema_json'] ?? '{}')),
                'show_in_catalog' => in_array($typeKey, af_kb_arpg_internal_types(), true) ? 0 : 1,
                'active' => (int)($defaultRow['is_active'] ?? 1),
                'is_active' => (int)($defaultRow['is_active'] ?? 1),
                'sortorder' => 100 + $idx,
                'updated_at' => TIME_NOW,
            ]);
            continue;
        }

        continue;
    }
}

function af_kb_seed_arpg_elements(): void
{
    global $db;

    if (!$db->table_exists('af_kb_entries')) {
        return;
    }

    if (!af_kb_arpg_element_lock()) throw new RuntimeException('element_seed_busy');
    try {
        $seed = [];
        foreach (af_kb_arpg_primary_elements() as $key => $labels) {
            $seed[] = ['key'=>$key, 'title_ru'=>$labels['ru'], 'title_en'=>$labels['en']];
        }

        foreach ($seed as $idx => $row) {
            $key = (string)$row['key'];
            if ($key === 'air' && af_kb_arpg_element_lookup('wind')) continue;
            $existing = $db->fetch_array($db->simple_select(
                'af_kb_entries',
                'id',
                "type='arpg_element' AND `key`='" . $db->escape_string($key) . "'",
                ['limit' => 1]
            ));
            if ($existing) {
                continue;
            }

            $payload = af_kb_arpg_envelope_defaults('arpg_element');
            $payload['rules'] = array_replace_recursive(
                (array)($payload['rules'] ?? []),
                af_kb_default_type_profile_payload_arpg('arpg_element'),
                [
                    'family' => $key,
                    'element_schema' => 'af_kb.element.v1',
                    'entity_kind' => 'primary_element',
                    'element_revision' => 1,
                    'root_element' => $key,
                ]
            );
            $metaJson = af_kb_normalize_json((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $db->insert_query('af_kb_entries', [
                'type' => 'arpg_element',
                'key' => $db->escape_string($key),
                'title_ru' => $db->escape_string((string)$row['title_ru']),
                'title_en' => $db->escape_string((string)$row['title_en']),
                'short_ru' => '',
                'short_en' => '',
                'body_ru' => '',
                'body_en' => '',
                'tech_ru' => '',
                'tech_en' => '',
                'meta_json' => $db->escape_string($metaJson),
                'data_json' => '{}',
                'icon_class' => '',
                'icon_url' => '',
                'banner_url' => '',
                'bg_url' => '',
                'active' => 1,
                'sortorder' => 10 + $idx,
                'updated_at' => TIME_NOW,
                'item_kind' => '',
            ]);
        }
    } finally {
        af_kb_arpg_element_lock(true);
    }
}

function af_kb_arpg_mechanics_option_set_definitions(): array
{
    return [
        'ability_type' => [
            'title_ru' => 'ARPG: Тип способности',
            'title_en' => 'ARPG: Ability Type',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'active', 'label_ru' => 'Активная', 'label_en' => 'Active'],
                ['key' => 'passive', 'label_ru' => 'Пассивная', 'label_en' => 'Passive'],
                ['key' => 'ultimate', 'label_ru' => 'Ультимативная', 'label_en' => 'Ultimate'],
            ],
        ],
        'ability_subtype' => [
            'title_ru' => 'ARPG: Подтип способности',
            'title_en' => 'ARPG: Ability Subtype',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'ordinary_attack', 'label_ru' => 'Обычная атака', 'label_en' => 'Ordinary attack'],
                ['key' => 'strike', 'label_ru' => 'Удар', 'label_en' => 'Strike'],
                ['key' => 'projectile', 'label_ru' => 'Снаряд', 'label_en' => 'Projectile'],
                ['key' => 'summon', 'label_ru' => 'Призыв', 'label_en' => 'Summon'],
                ['key' => 'buff', 'label_ru' => 'Усиление', 'label_en' => 'Buff'],
                ['key' => 'debuff', 'label_ru' => 'Ослабление', 'label_en' => 'Debuff'],
                ['key' => 'mobility', 'label_ru' => 'Мобильность', 'label_en' => 'Mobility'],
                ['key' => 'utility', 'label_ru' => 'Утилита', 'label_en' => 'Utility'],
                ['key' => 'healing', 'label_ru' => 'Лечение', 'label_en' => 'Healing'],
                ['key' => 'shield', 'label_ru' => 'Щит', 'label_en' => 'Shield'],
                ['key' => 'control', 'label_ru' => 'Контроль', 'label_en' => 'Control'],
            ],
        ],
        'ability_slot' => [
            'title_ru' => 'ARPG: Слот способности',
            'title_en' => 'ARPG: Ability Slot',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'skill_1', 'label_ru' => 'Навык 1', 'label_en' => 'Skill 1'],
                ['key' => 'skill_2', 'label_ru' => 'Навык 2', 'label_en' => 'Skill 2'],
                ['key' => 'skill_3', 'label_ru' => 'Навык 3', 'label_en' => 'Skill 3'],
                ['key' => 'skill_4', 'label_ru' => 'Навык 4', 'label_en' => 'Skill 4'],
                ['key' => 'ultimate', 'label_ru' => 'Ульта', 'label_en' => 'Ultimate'],
                ['key' => 'passive', 'label_ru' => 'Пассивный', 'label_en' => 'Passive'],
                ['key' => 'support', 'label_ru' => 'Поддержка', 'label_en' => 'Support'],
                ['key' => 'special', 'label_ru' => 'Особый', 'label_en' => 'Special'],
            ],
        ],
        'ability_damage_type' => [
            'title_ru' => 'ARPG: Тип урона способности',
            'title_en' => 'ARPG: Ability Damage Type',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'physical', 'label_ru' => 'Физический', 'label_en' => 'Physical'],
                ['key' => 'elemental', 'label_ru' => 'Стихийный', 'label_en' => 'Elemental'],
                ['key' => 'true', 'label_ru' => 'Истинный', 'label_en' => 'True'],
                ['key' => 'healing', 'label_ru' => 'Лечение', 'label_en' => 'Healing'],
                ['key' => 'hybrid', 'label_ru' => 'Гибридный', 'label_en' => 'Hybrid'],
            ],
        ],
        'ability_targeting' => [
            'title_ru' => 'ARPG: Таргетинг способности',
            'title_en' => 'ARPG: Ability Targeting',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'self', 'label_ru' => 'На себя', 'label_en' => 'Self'],
                ['key' => 'single_enemy', 'label_ru' => 'Один враг', 'label_en' => 'Single enemy'],
                ['key' => 'single_ally', 'label_ru' => 'Один союзник', 'label_en' => 'Single ally'],
                ['key' => 'line', 'label_ru' => 'Линия', 'label_en' => 'Line'],
                ['key' => 'cone', 'label_ru' => 'Конус', 'label_en' => 'Cone'],
                ['key' => 'aoe_ground', 'label_ru' => 'Область', 'label_en' => 'Ground AOE'],
                ['key' => 'aoe_around_self', 'label_ru' => 'Вокруг себя', 'label_en' => 'Around self'],
                ['key' => 'global', 'label_ru' => 'Глобально', 'label_en' => 'Global'],
                ['key' => 'custom', 'label_ru' => 'Другое', 'label_en' => 'Custom'],
            ],
        ],
        'ability_range' => [
            'title_ru' => 'ARPG: Дальность способности', 'title_en' => 'ARPG: Ability Range', 'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'melee', 'label_ru' => 'Ближняя', 'label_en' => 'Melee'],
                ['key' => 'short', 'label_ru' => 'Короткая', 'label_en' => 'Short'],
                ['key' => 'medium', 'label_ru' => 'Средняя', 'label_en' => 'Medium'],
                ['key' => 'long', 'label_ru' => 'Дальняя', 'label_en' => 'Long'],
                ['key' => 'global', 'label_ru' => 'Глобальная', 'label_en' => 'Global'],
            ],
        ],
        'combat_duration_unit' => [
            'title_ru' => 'ARPG: Единицы боевой длительности', 'title_en' => 'ARPG: Combat Duration Units', 'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'own_turn', 'label_ru' => 'Собственные ходы', 'label_en' => 'Own turns'],
                ['key' => 'target_turn', 'label_ru' => 'Ходы цели', 'label_en' => 'Target turns'],
                ['key' => 'round', 'label_ru' => 'Раунды', 'label_en' => 'Rounds'],
            ],
        ],
        'ability_effect_type' => [
            'title_ru' => 'ARPG: Тип эффекта способности', 'title_en' => 'ARPG: Ability Effect Type', 'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'damage', 'label_ru' => 'Урон', 'label_en' => 'Damage'], ['key' => 'heal', 'label_ru' => 'Лечение', 'label_en' => 'Heal'],
                ['key' => 'shield', 'label_ru' => 'Щит', 'label_en' => 'Shield'], ['key' => 'status', 'label_ru' => 'Статус', 'label_en' => 'Status'],
                ['key' => 'stat_modifier', 'label_ru' => 'Модификатор характеристики', 'label_en' => 'Stat modifier'], ['key' => 'resource', 'label_ru' => 'Ресурс', 'label_en' => 'Resource'],
                ['key' => 'control', 'label_ru' => 'Контроль', 'label_en' => 'Control'], ['key' => 'dispel', 'label_ru' => 'Рассеивание', 'label_en' => 'Dispel'],
                ['key' => 'cleanse', 'label_ru' => 'Очищение', 'label_en' => 'Cleanse'], ['key' => 'movement', 'label_ru' => 'Перемещение', 'label_en' => 'Movement'],
                ['key' => 'summon', 'label_ru' => 'Призыв', 'label_en' => 'Summon'],
            ],
        ],
        'ability_effect_operation' => [
            'title_ru' => 'ARPG: Операция эффекта', 'title_en' => 'ARPG: Effect Operation', 'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'add', 'label_ru' => 'Добавить', 'label_en' => 'Add'], ['key' => 'subtract', 'label_ru' => 'Уменьшить', 'label_en' => 'Subtract'],
                ['key' => 'set', 'label_ru' => 'Установить', 'label_en' => 'Set'], ['key' => 'percent', 'label_ru' => 'Изменить на %', 'label_en' => 'Percent'],
            ],
        ],
        'ability_resource' => [
            'title_ru' => 'ARPG: Ресурс способности', 'title_en' => 'ARPG: Ability Resource', 'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'energy', 'label_ru' => 'Энергия', 'label_en' => 'Energy'],
                ['key' => 'mana', 'label_ru' => 'Мана', 'label_en' => 'Mana'],
                ['key' => 'stamina', 'label_ru' => 'Выносливость', 'label_en' => 'Stamina'],
            ],
        ],
        'ability_value_mode' => [
            'title_ru' => 'ARPG: Режим значения способности',
            'title_en' => 'ARPG: Ability Value Mode',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'flat', 'label_ru' => 'Плоское значение', 'label_en' => 'Flat'],
                ['key' => 'percent', 'label_ru' => 'Процент', 'label_en' => 'Percent'],
                ['key' => 'text', 'label_ru' => 'Текст', 'label_en' => 'Text'],
            ],
        ],
        'character_gender' => [
            'title_ru' => 'ARPG: Пол персонажа',
            'title_en' => 'ARPG: Character Gender',
            'service_kind' => 'snippet',
            'entries' => [
                ['key' => 'male', 'label_ru' => 'Мужской', 'label_en' => 'Male'],
                ['key' => 'female', 'label_ru' => 'Женский', 'label_en' => 'Female'],
            ],
        ],
        'formula_profile' => [
            'title_ru' => 'ARPG: Профили формул',
            'title_en' => 'ARPG: Formula Profiles',
            'service_kind' => 'formula_profile',
            'entries' => [
                ['key' => 'damage_flat', 'label_ru' => 'Фиксированный урон', 'title' => 'Damage Flat', 'group' => 'damage', 'description' => 'Значение урона плюс 20% характеристики масштабирования, затем бонус урона.', 'calc_family' => 'damage', 'duration_supported' => 0, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'damage_percent', 'label_ru' => 'Урон в процентах', 'title' => 'Damage Percent', 'group' => 'damage', 'description' => 'Процент от характеристики масштабирования, затем бонус урона.', 'calc_family' => 'damage', 'duration_supported' => 0, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'damage_hybrid_flat', 'label_ru' => 'Смешанный фиксированный урон', 'title' => 'Damage Hybrid Flat', 'group' => 'damage', 'description' => 'Значение урона плюс 35% характеристики масштабирования, затем бонус урона.', 'calc_family' => 'damage', 'duration_supported' => 0, 'ui_hint' => 'flat+attr', 'active' => 1],
                ['key' => 'damage_hybrid_percent', 'label_ru' => 'Смешанный процентный урон', 'title' => 'Damage Hybrid Percent', 'group' => 'damage', 'description' => 'Процент от характеристики масштабирования плюс 25% мастерства стихий, затем бонус урона.', 'calc_family' => 'damage', 'duration_supported' => 0, 'ui_hint' => '%+attr', 'active' => 1],
                ['key' => 'shield_flat', 'label_ru' => 'Фиксированная прочность щита', 'title' => 'Shield Flat', 'group' => 'shield', 'description' => 'Прочность плюс 40% HP; если HP нет — защиты или атаки, затем бонус щита.', 'calc_family' => 'shield', 'duration_supported' => 1, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'shield_percent', 'label_ru' => 'Прочность щита в процентах', 'title' => 'Shield Percent', 'group' => 'shield', 'description' => 'Процент от HP; если HP нет — защиты или атаки, затем бонус щита.', 'calc_family' => 'shield', 'duration_supported' => 1, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'heal_flat', 'label_ru' => 'Фиксированное лечение', 'title' => 'Heal Flat', 'group' => 'heal', 'description' => 'Значение лечения плюс 25% атаки; если атаки нет — HP, затем бонус лечения.', 'calc_family' => 'heal', 'duration_supported' => 0, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'heal_percent', 'label_ru' => 'Лечение в процентах', 'title' => 'Heal Percent', 'group' => 'heal', 'description' => 'Процент от атаки; если атаки нет — HP, затем бонус лечения.', 'calc_family' => 'heal', 'duration_supported' => 0, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'buff_flat', 'label_ru' => 'Фиксированное усиление', 'title' => 'Buff Flat', 'group' => 'buff', 'description' => 'Заданное числовое усиление.', 'calc_family' => 'buff', 'duration_supported' => 1, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'buff_percent', 'label_ru' => 'Усиление в процентах', 'title' => 'Buff Percent', 'group' => 'buff', 'description' => 'Усиление в процентах.', 'calc_family' => 'buff', 'duration_supported' => 1, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'debuff_flat', 'label_ru' => 'Фиксированное ослабление', 'title' => 'Debuff Flat', 'group' => 'debuff', 'description' => 'Заданное числовое ослабление.', 'calc_family' => 'debuff', 'duration_supported' => 1, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'debuff_percent', 'label_ru' => 'Ослабление в процентах', 'title' => 'Debuff Percent', 'group' => 'debuff', 'description' => 'Ослабление в процентах.', 'calc_family' => 'debuff', 'duration_supported' => 1, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'control_fixed', 'label_ru' => 'Фиксированный контроль', 'title' => 'Control Fixed', 'group' => 'control', 'description' => 'Фиксированный эффект контроля; длительность задаётся в эффекте.', 'calc_family' => 'control', 'duration_supported' => 1, 'ui_hint' => 'seconds', 'active' => 1],
                ['key' => 'utility_fixed', 'label_ru' => 'Фиксированный вспомогательный эффект', 'title' => 'Utility Fixed', 'group' => 'utility', 'description' => 'Заданное числовое значение вспомогательного эффекта.', 'calc_family' => 'utility', 'duration_supported' => 1, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'mobility_fixed', 'label_ru' => 'Фиксированное перемещение', 'title' => 'Mobility Fixed', 'group' => 'mobility', 'description' => 'Заданное числовое значение эффекта перемещения.', 'calc_family' => 'mobility', 'duration_supported' => 1, 'ui_hint' => 'units', 'active' => 1],
                ['key' => 'passive_flat', 'label_ru' => 'Фиксированный пассивный эффект', 'title' => 'Passive Flat', 'group' => 'passive', 'description' => 'Заданный числовой пассивный бонус.', 'calc_family' => 'passive', 'duration_supported' => 0, 'ui_hint' => 'value', 'active' => 1],
                ['key' => 'passive_percent', 'label_ru' => 'Пассивный эффект в процентах', 'title' => 'Passive Percent', 'group' => 'passive', 'description' => 'Пассивный бонус в процентах.', 'calc_family' => 'passive', 'duration_supported' => 0, 'ui_hint' => '%', 'active' => 1],
                ['key' => 'passive_conditional', 'label_ru' => 'Условный пассивный эффект', 'title' => 'Passive Conditional', 'group' => 'passive', 'description' => 'Условие и результат пассивного эффекта задаются описанием.', 'calc_family' => 'passive', 'duration_supported' => 0, 'ui_hint' => 'condition', 'active' => 1],
            ],
        ],
        'weapon_type' => [
            'title_ru' => 'ARPG: Типы оружия',
            'title_en' => 'ARPG: Weapon Types',
            'service_kind' => 'weapon_type',
            'entries' => [
                ['key' => 'sword', 'title' => 'Sword', 'description' => 'Balanced one-handed melee weapon.', 'default_range_profile' => 'melee_short', 'starter_weapon_template' => '', 'active' => 1],
                ['key' => 'greatsword', 'title' => 'Greatsword', 'description' => 'Two-handed heavy blade.', 'default_range_profile' => 'melee_wide', 'starter_weapon_template' => '', 'active' => 1],
                ['key' => 'spear', 'title' => 'Spear', 'description' => 'Reach-focused melee weapon.', 'default_range_profile' => 'melee_reach', 'starter_weapon_template' => '', 'active' => 1],
                ['key' => 'bow', 'title' => 'Bow', 'description' => 'Ranged projectile weapon.', 'default_range_profile' => 'ranged_long', 'starter_weapon_template' => '', 'active' => 1],
                ['key' => 'catalyst', 'title' => 'Catalyst', 'description' => 'Magical focus weapon.', 'default_range_profile' => 'ranged_magic', 'starter_weapon_template' => '', 'active' => 1],
                ['key' => 'firearm', 'title' => 'Firearm', 'description' => 'Gunpowder or ballistic ranged weapon.', 'default_range_profile' => 'ranged_ballistic', 'starter_weapon_template' => '', 'active' => 1],
            ],
        ],
    ];
}

function af_kb_arpg_mechanics_options_fallback(string $setKey): array
{
    $definitions = af_kb_arpg_mechanics_option_set_definitions();
    $serviceKind = (string)($definitions[$setKey]['service_kind'] ?? 'snippet');
    $rows = (array)($definitions[$setKey]['entries'] ?? []);
    $normalized = [];
    foreach ($rows as $idx => $row) {
        $normalized[] = af_kb_normalize_arpg_mechanics_entry_row_by_service_kind($row, $serviceKind, $idx + 1);
    }
    return $normalized;
}

function af_kb_normalize_arpg_mechanics_entry_row_by_service_kind($row, string $serviceKind, int $fallbackSortorder = 0): array
{
    $source = is_array($row) ? $row : [];
    if (($source['schema'] ?? null) === af_kb_arpg_mechanics_contract()['schema']) return $source;
    if ($serviceKind === 'modifier_template' && ($source['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) return $source;
    $key = trim((string)($source['key'] ?? ''));
    if ($key === '') {
        return [];
    }

    $serviceKind = trim($serviceKind);

    if ($serviceKind === 'formula_def' || ($serviceKind === 'modifier_template' && ($source['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema'])) {
        return $source; // Typed contracts are checked on save/read, never truncated or coerced.
    }

    if ($serviceKind === 'formula_profile') {
        $group = trim((string)($source['group'] ?? ''));
        $calcFamily = trim((string)($source['calc_family'] ?? ''));
        $normalized = [
            'key' => $key,
            'title' => trim((string)($source['title'] ?? $key)),
            'label_ru' => trim((string)($source['label_ru'] ?? '')),
            'label_en' => trim((string)($source['label_en'] ?? '')),
            'group' => $group !== '' ? $group : 'utility',
            'description' => trim((string)($source['description'] ?? '')),
            'calc_family' => $calcFamily !== '' ? $calcFamily : ($group !== '' ? $group : 'utility'),
            'duration_supported' => !empty($source['duration_supported']) ? 1 : 0,
            'ui_hint' => trim((string)($source['ui_hint'] ?? '')),
            'active' => !isset($source['active']) || !empty($source['active']) ? 1 : 0,
        ];
        foreach (['formula_def_key', 'formula_def_version', 'parameters', 'output_stat_key'] as $field) {
            if (array_key_exists($field, $source)) $normalized[$field] = $source[$field];
        }
        return $normalized;
    }

    if ($serviceKind === 'weapon_type') {
        return [
            'key' => $key,
            'title' => trim((string)($source['title'] ?? $key)),
            'description' => trim((string)($source['description'] ?? '')),
            'default_range_profile' => trim((string)($source['default_range_profile'] ?? '')),
            'starter_weapon_template' => trim((string)($source['starter_weapon_template'] ?? '')),
            'active' => !isset($source['active']) || !empty($source['active']) ? 1 : 0,
        ];
    }

    $legacyValue = trim((string)($source['value'] ?? ''));
    $labelRu = trim((string)($source['label_ru'] ?? ''));
    $labelEn = trim((string)($source['label_en'] ?? ''));
    if ($labelRu === '' && $legacyValue !== '') {
        $labelRu = $legacyValue;
    }
    if ($labelEn === '' && $legacyValue !== '') {
        $labelEn = $legacyValue;
    }
    if ($labelRu === '') {
        $labelRu = $key;
    }
    if ($labelEn === '') {
        $labelEn = $labelRu;
    }

    $sortorder = isset($source['sortorder']) ? (int)$source['sortorder'] : $fallbackSortorder;
    $activeRaw = $source['is_active'] ?? $source['active'] ?? 1;
    $isActive = (int)(is_numeric($activeRaw) ? (int)$activeRaw : (($activeRaw === false || $activeRaw === '0') ? 0 : 1));

    return [
        'key' => $key,
        'label_ru' => $labelRu,
        'label_en' => $labelEn,
        'label_img' => trim((string)($source['label_img'] ?? '')),
        'notes' => trim((string)($source['notes'] ?? '')),
        'sortorder' => $sortorder,
        'is_active' => $isActive,
    ];
}

function af_kb_normalize_arpg_mechanics_entry_row($row, int $fallbackSortorder = 0): array
{
    return af_kb_normalize_arpg_mechanics_entry_row_by_service_kind($row, 'snippet', $fallbackSortorder);
}

function af_kb_seed_arpg_mechanics_option_sets(): void
{
    global $db;

    if (!$db->table_exists('af_kb_entries')) {
        return;
    }

    foreach (af_kb_arpg_mechanics_option_set_definitions() as $setKey => $definition) {
        $existing = $db->fetch_array($db->simple_select(
            'af_kb_entries',
            '*',
            "type='arpg_mechanics' AND `key`='" . $db->escape_string((string)$setKey) . "'",
            ['limit' => 1]
        ));

        if ($existing) {
            continue;
        }

        $entriesByKey = [];
        $serviceKind = trim((string)($definition['service_kind'] ?? 'snippet')) ?: 'snippet';
        foreach ((array)($definition['entries'] ?? []) as $idx => $row) {
            $normalized = af_kb_normalize_arpg_mechanics_entry_row_by_service_kind($row, $serviceKind, $idx + 1);
            $optionKey = trim((string)($normalized['key'] ?? ''));
            if ($optionKey === '') {
                continue;
            }
            $entriesByKey[$optionKey] = $normalized;
        }

        $payload = af_kb_arpg_envelope_defaults('arpg_mechanics');
        $payload['rules']['service_kind'] = $serviceKind;
        $payload['rules']['entries'] = array_values($entriesByKey);

        $db->insert_query('af_kb_entries', [
            'type' => 'arpg_mechanics',
            'key' => $db->escape_string((string)$setKey),
            'title_ru' => $db->escape_string((string)($definition['title_ru'] ?? $setKey)),
            'title_en' => $db->escape_string((string)($definition['title_en'] ?? $setKey)),
            'short_ru' => '',
            'short_en' => '',
            'body_ru' => '',
            'body_en' => '',
            'tech_ru' => '',
            'tech_en' => '',
            'meta_json' => '{}',
            'data_json' => $db->escape_string(af_kb_normalize_json((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))),
            'icon_class' => '',
            'icon_url' => '',
            'banner_url' => '',
            'bg_url' => '',
            'active' => 1,
            'sortorder' => 200,
            'updated_at' => TIME_NOW,
            'item_kind' => '',
        ]);
    }
}

/**
 * Documentation for the built-in mechanics dictionaries.
 *
 * This deliberately is not part of the option-set seed.  A site may translate
 * or extend rules.entries, so the documentation migration only fills empty text
 * columns and never writes data_json, meta_json, titles, or labels.
 */
function af_kb_arpg_mechanics_documentation(): array
{
    $rows = [
        'ability_type' => ['Тип способности', 'Классифицирует способность как active, passive или ultimate.', 'ATF ability editor; KB Ability; Character Sheet labels', 'NO', 'Пользователь выбирает тип. Значение сохраняется в ability_type/type; справочник является source of truth для допустимых ключей и подписей. Тип не запускает способность и не меняет характеристики.'],
        'ability_subtype' => ['Подтип способности', 'Задаёт предметную категорию способности: strike, projectile, summon, buff, debuff, mobility, utility, healing, shield или control.', 'ATF ability editor; KB Ability; Character Sheet labels', 'NO', 'Пользователь выбирает подтип. Он хранится как ability_subtype/subtype и используется для формы и отображения; боевой обработчик подтипов не реализован.'],
        'ability_slot' => ['Слот способности', 'Предоставляет ключи skill_1–skill_4, ultimate, passive, support и special для размещения способности.', 'ATF ability editor; KB Ability; Character Sheet labels', 'NO', 'Пользователь выбирает слот. Справочник определяет ключ и подпись, но не проверяет доступность слота и не исполняет способность.'],
        'ability_damage_type' => ['Тип урона', 'Предоставляет классификаторы physical, elemental, true, healing и hybrid.', 'ATF ability editor; KB Ability/effects; Character Sheet', 'PARTIAL', 'Ключ хранится в damage_type. Character Sheet показывает подпись; legacy formula pipeline читает damage_type при выборе scaling stat, но для зарегистрированных значений фактическая база урона — Final ATK. Сопротивления, true damage и elemental reactions не рассчитываются.'],
        'ability_targeting' => ['Таргетинг', 'Описывает допустимую цель или геометрию выбора: self, single target, line, cone, AOE, global или custom.', 'ATF ability editor; KB Ability/effects; Character Sheet display', 'NO', 'Пользователь выбирает target/targeting. Значение сохраняется и отображается; поиск целей, дальность и попадание не исполняются.'],
        'ability_range' => ['Дальность способности', 'Классифицирует дальность как melee, short, medium, long или global.', 'ATF ability editor; KB Ability UI/display', 'NO', 'Пользователь выбирает range. Это display/schema значение без числовой дистанции и runtime-проверки.'],
        'combat_duration_unit' => ['Единица длительности', 'Предоставляет own_turn, target_turn и round для сохранения единицы длительности эффекта.', 'ATF ability effects; KB Ability effects', 'NO', 'Пользователь вводит duration_value и выбирает duration_unit. Таймер ходов/раундов не реализован; Character Sheet structured-effect formatter сейчас выводит длительность как ходы цели и не применяет эту единицу.'],
        'ability_effect_type' => ['Тип эффекта способности', 'Классифицирует элементы effects[]: damage, heal, shield, status, stat_modifier, resource, control, dispel, cleanse, movement и summon.', 'ATF ability editor; KB Ability editor/render; Character Sheet display', 'PARTIAL', 'Тип определяет релевантные поля редактора и подпись. Character Sheet форматирует structured effects, но намеренно не запускает legacy formula evaluator при наличии effects[]; применение урона, щита, статуса и других эффектов отсутствует.'],
        'ability_effect_operation' => ['Операция эффекта', 'Предоставляет add, subtract, set и percent для structured stat/resource effects.', 'ATF ability effects; KB Ability effects; Character Sheet display', 'NO', 'Пользователь выбирает operation. Ключ сохраняется и показывается, но Character Sheet не применяет операцию к stat/resource; база percent не определена runtime-кодом.'],
        'ability_resource' => ['Ресурс способности', 'Предоставляет energy, mana и stamina для стоимости и resource effects.', 'ATF ability editor; KB Ability editor/render; Character Sheet labels', 'NO', 'Пользователь выбирает resource key и вводит стоимость/значение. Расход, восстановление и проверка остатка ресурса не реализованы.'],
        'ability_value_mode' => ['Режим значения', 'Различает flat, percent и text при вводе значения способности.', 'ARPG schema/editor option source', 'NO', 'Пользователь выбирает способ интерпретации ввода. Сам registry ничего не вычисляет; процентная база должна следовать конкретному evaluator, а общего evaluator value_mode нет.'],
        'character_gender' => ['Пол персонажа', 'Предоставляет male и female для поля профиля персонажа.', 'KB Character editor/filter/display; Character Sheet label resolution', 'NO', 'Пользователь выбирает значение профиля. Это классификатор, не участвующий в stats или формулах.'],
        'weapon_type' => ['Тип оружия', 'Предоставляет типы sword, greatsword, spear, bow, catalyst и firearm вместе с default_range_profile и optional starter template.', 'KB item/equipment editors and labels', 'NO', 'Пользователь выбирает weapon type. Equipment может дать Character Sheet flat stats из JSON самого предмета, но тип оружия и default_range_profile не рассчитывают урон, дистанцию или поведение оружия.'],
    ];

    $docs = [];
    foreach ($rows as $key => $row) {
        [$name, $purpose, $consumers, $support, $details] = $row;
        $docs[$key] = [
            'body_ru' => "## {$name}\n\n{$purpose}\n\nЗапись `arpg_mechanics` служит источником допустимых ключей и подписей для редакторов. Она не заменяет сохранённые данные сущности и не создаёт отдельный runtime.",
            'tech_ru' => "## Что это?\n{$purpose}\n\n## Где используется?\n{$consumers}.\n\n## Что хранится?\n`rules.service_kind` задаёт вид справочника, а `rules.entries[]` хранит стабильный `key`, локализованные подписи и служебный `sortorder`/поля конкретного вида.\n\n## Что рассчитывается автоматически?\n**{$support}.** {$details}\n\n## Где происходит расчёт?\n" . ($support === 'NO' ? 'Расчёта нет; consumers только сохраняют или форматируют значение.' : 'Поддержанная часть выполняется в Character Sheet; ограничения перечислены выше.') . "\n\n## Что должен вводить пользователь?\n{$details}\n\n## Source of truth\nСуществующий JSON этой записи `arpg_mechanics`; выбранный key сохраняется в JSON соответствующей сущности. Итоговые stats, когда применимо, принадлежат computed VM Character Sheet.\n\n## Ограничения\nНаличие значения в select не доказывает наличие combat runtime. Неизвестные или пользовательские extension keys сохраняются в JSON и не должны заменяться seed-значениями.",
            'body_en' => "## {$name}\n\n{$purpose}\n\nThis `arpg_mechanics` record supplies stable option keys and labels to editors. It does not create a separate runtime.",
            'tech_en' => "## What is it?\n{$purpose}\n\n## Consumers\n{$consumers}.\n\n## Stored data\n`rules.service_kind` identifies the dictionary kind; `rules.entries[]` contains stable keys, labels, ordering, and kind-specific metadata.\n\n## Automatic calculation\n**{$support}.** {$details}\n\n## Source of truth and limitations\nThe existing record JSON is the option source of truth. A selectable value is not evidence of combat-runtime support; Character Sheet computed VM is authoritative only where a calculator is explicitly documented.",
        ];
    }

    $formulaSummary = 'Справочник содержит 18 профилей: damage_flat, damage_percent, damage_hybrid_flat, damage_hybrid_percent, shield_flat, shield_percent, heal_flat, heal_percent, buff_flat, buff_percent, debuff_flat, debuff_percent, control_fixed, utility_fixed, mobility_fixed, passive_flat, passive_percent и passive_conditional.';
    $docs['formula_profile'] = [
        'body_ru' => "## Профили формул\n\n{$formulaSummary}\n\nОни выбираются и сохраняются в ATF/KB Ability. Реальный evaluator существует только в Character Sheet для legacy top-level ability без structured `effects[]`; ATF и KB preview формулы не вычисляют.",
        'tech_ru' => <<<'FAQ'
## Что это и где используется?
Профили доступны в ATF ability editor и KB Ability/effect editor, сохраняются как `formula_profile` способности или эффекта и читаются Character Sheet. `rules.entries[]` хранит `key`, `title`, `group`, `description`, `calc_family`, `duration_supported`, `ui_hint`, `active`.

## Что рассчитывается автоматически?
**PARTIAL.** `af_charactersheets_arpg_build_formula_profile_applied()` вычисляет только legacy top-level ability. При наличии structured `effects[]` evaluator намеренно отключён, а `af_charactersheets_arpg_build_effect_lines()` лишь отображает данные. ATF preview: NO. KB Character/Ability preview: NO. Combat runtime: NOT IMPLEMENTED.

## Формулы и база
- `damage_flat`: `(value + FinalATK × 0.20) × (1 + damage_bonus/100)`.
- `damage_percent`: `(FinalATK × value/100) × (1 + damage_bonus/100)`.
- `damage_hybrid_flat`: `(value + FinalATK × 0.35) × (1 + damage_bonus/100)`.
- `damage_hybrid_percent`: `(FinalATK × value/100 + ElementalMastery × 0.25) × (1 + damage_bonus/100)`.
- `shield_flat`: `(value + base × 0.40) × (1 + shield_bonus/100)`.
- `shield_percent`: `(base × value/100) × (1 + shield_bonus/100)`. `base` = Final HP, fallback Final DEF, затем Final ATK.
- `heal_flat`: `(value + base × 0.25) × (1 + healing_bonus/100)`.
- `heal_percent`: `(base × value/100) × (1 + healing_bonus/100)`. `base` = Final ATK, fallback Final HP.
- `buff_flat`, `debuff_flat`, `utility_fixed`, `passive_flat`: только форматируют введённое число.
- `buff_percent`, `debuff_percent`, `passive_percent`: только форматируют введённое число со знаком `%`; процент **ни от чего не вычисляется**, база runtime не реализована.
- `control_fixed`: показывает `duration_value`, иначе value, в секундах; таймер контроля не исполняется.
- `mobility_fixed`: текущий renderer только показывает value со знаком `%`, хотя registry задаёт `ui_hint=units`; перемещение не исполняется.
- `passive_conditional`: показывает описание ability; условие не вычисляется.

Пример подтверждённой формулы: Final ATK = 1000, `damage_percent`, value = 20, damage bonus = 10% → `(1000 × 0.20) × 1.10 = 220`.

## Какие Character Sheet данные участвуют?
Final stats уже включают base/per-level Origin и Archetype, поддержанные flat Variant modifiers и flat equipment sources. Формулы читают Final HP/ATK/DEF, Elemental Mastery, damage/healing/shield bonus и crit damage. Активные эффекты не применяются. Для damage registered `physical/elemental/true/healing/hybrid` фактически используют ATK; resistance/true-damage semantics отсутствуют.

## Source of truth и ограничения
JSON `arpg_mechanics/formula_profile` — source of truth для доступных профилей и metadata. Сохранённая ability — source of truth для profile/value. Character Sheet computed stats — база реализованных legacy формул. Профиль в select не гарантирует evaluator для structured effect или combat runtime.
FAQ,
        'body_en' => '## Formula profiles\n\nThe registry contains 18 profiles selected and persisted by ATF/KB Ability. Automatic evaluation exists only in Character Sheet for legacy top-level abilities without structured `effects[]`.',
        'tech_en' => '## Runtime status\n**PARTIAL.** Character Sheet evaluates legacy damage, shield, and healing formulas and formats the remaining profiles. Structured effect profiles are display-only. ATF preview: NO; KB preview: NO; combat runtime: NOT IMPLEMENTED. Final stats include supported Origin/Archetype growth plus flat Variant and equipment modifiers. Percent buff/debuff/passive profiles have no runtime percentage base.',
    ];

    return $docs;
}

function af_kb_fill_arpg_mechanics_documentation(): void
{
    global $db;
    if (!$db->table_exists('af_kb_entries')) {
        return;
    }
    foreach (af_kb_arpg_mechanics_documentation() as $key => $documentation) {
        $existing = $db->fetch_array($db->simple_select(
            'af_kb_entries',
            'id,body_ru,body_en,tech_ru,tech_en',
            "type='arpg_mechanics' AND `key`='" . $db->escape_string($key) . "'",
            ['limit' => 1]
        ));
        if (!$existing) {
            continue;
        }
        $updates = [];
        foreach (['body_ru', 'body_en', 'tech_ru', 'tech_en'] as $field) {
            if (trim((string)($existing[$field] ?? '')) === '' && trim((string)($documentation[$field] ?? '')) !== '') {
                $updates[$field] = $db->escape_string((string)$documentation[$field]);
            }
        }
        if ($updates) {
            $updates['updated_at'] = TIME_NOW;
            $db->update_query('af_kb_entries', $updates, 'id=' . (int)$existing['id']);
        }
    }
}

/** Public registry readiness, distinct from a successfully loaded empty type. */
function af_kb_public_type_options_available(): bool
{
    global $db;
    return is_object($db) && $db->table_exists('af_kb_entries');
}

function af_kb_get_public_type_options(string $typeKey, int $limit = 500): array
{
    global $db;

    $typeKey = trim($typeKey);
    if ($typeKey === 'arpg_element') {
        $options = [];
        foreach (af_kb_arpg_list_primary_elements() as $canonical => $definition) {
            $node = $definition['definition'];
            if (!$node || !$node['active'] || $node['kind'] !== 'primary_element') continue;
            $options[] = ['key'=>$node['source_key'], 'canonical_key'=>$canonical,
                'label_ru'=>$canonical === 'air' ? 'Воздух' : ($node['title_ru'] ?: af_kb_arpg_primary_elements()[$canonical]['ru']),
                'label_en'=>$canonical === 'air' ? 'Air' : ($node['title_en'] ?: af_kb_arpg_primary_elements()[$canonical]['en'])];
        }
        return array_slice($options, 0, max(1,min(1000,$limit)));
    }
    if ($typeKey === '' || !$db->table_exists('af_kb_entries')) {
        return [];
    }

    $rows = [];
    $query = $db->simple_select(
        'af_kb_entries',
        '`key`, title_ru, title_en',
        "type='" . $db->escape_string($typeKey) . "' AND active=1",
        [
            'order_by' => 'sortorder, `key`',
            'order_dir' => 'ASC',
            'limit' => max(1, min(1000, (int)$limit)),
        ]
    );

    while ($row = $db->fetch_array($query)) {
        $entryKey = trim((string)($row['key'] ?? ''));
        if ($entryKey === '') {
            continue;
        }
        $rows[] = [
            'key' => $entryKey,
            'label_ru' => (string)($row['title_ru'] ?? $entryKey),
            'label_en' => (string)($row['title_en'] ?? $entryKey),
        ];
    }

    return $rows;
}

function af_kb_get_arpg_mechanics_entry(string $serviceKind, string $entryKey): ?array
{
    global $db;

    $serviceKind = trim($serviceKind);
    $entryKey = trim($entryKey);
    if ($serviceKind === '' || $entryKey === '' || !$db->table_exists('af_kb_entries')) {
        return null;
    }

    $row = $db->fetch_array($db->simple_select(
        'af_kb_entries',
        '*',
        "type='arpg_mechanics' AND `key`='" . $db->escape_string($entryKey) . "'",
        ['limit' => 1]
    ));
    if (!$row) {
        return null;
    }

    $payload = af_kb_decode_json((string)($row['data_json'] ?? '{}'));
    if (!is_array($payload)) {
        $payload = [];
    }
    $rules = is_array($payload['rules'] ?? null) ? $payload['rules'] : [];
    if ((string)($rules['service_kind'] ?? '') !== $serviceKind) {
        return null;
    }

    return [
        'id' => (int)($row['id'] ?? 0),
        'type' => (string)($row['type'] ?? ''),
        'key' => (string)($row['key'] ?? ''),
        'title_ru' => (string)($row['title_ru'] ?? ''),
        'title_en' => (string)($row['title_en'] ?? ''),
        'rules' => $rules,
        'entries' => is_array($rules['entries'] ?? null) ? $rules['entries'] : [],
    ];
}

function af_kb_get_arpg_mechanics_entry_by_key(string $entryKey): ?array
{
    global $db;

    $entryKey = trim($entryKey);
    if ($entryKey === '' || !$db->table_exists('af_kb_entries')) {
        return null;
    }

    $row = $db->fetch_array($db->simple_select(
        'af_kb_entries',
        '*',
        "type='arpg_mechanics' AND `key`='" . $db->escape_string($entryKey) . "'",
        ['limit' => 1]
    ));
    if (!$row) {
        return null;
    }

    $payload = af_kb_decode_json((string)($row['data_json'] ?? '{}'));
    if (!is_array($payload)) {
        $payload = [];
    }
    $rules = is_array($payload['rules'] ?? null) ? $payload['rules'] : [];

    return [
        'id' => (int)($row['id'] ?? 0),
        'type' => (string)($row['type'] ?? ''),
        'key' => (string)($row['key'] ?? ''),
        'title_ru' => (string)($row['title_ru'] ?? ''),
        'title_en' => (string)($row['title_en'] ?? ''),
        'rules' => $rules,
        'entries' => is_array($rules['entries'] ?? null) ? $rules['entries'] : [],
    ];
}

function af_kb_get_arpg_mechanics_options(string $entryKey, string $serviceKind = 'snippet'): array
{
    $entry = af_kb_get_arpg_mechanics_entry($serviceKind, $entryKey);
    if (!$entry) {
        $entry = af_kb_get_arpg_mechanics_entry_by_key($entryKey);
    }

    $resolvedServiceKind = trim($serviceKind);
    if (is_array($entry)) {
        $entryServiceKind = trim((string)($entry['rules']['service_kind'] ?? ''));
        if ($entryServiceKind !== '') {
            $resolvedServiceKind = $entryServiceKind;
        }
    }
    if ($resolvedServiceKind === '' || $resolvedServiceKind === 'snippet') {
        $definitions = af_kb_arpg_mechanics_option_set_definitions();
        $definitionServiceKind = trim((string)($definitions[$entryKey]['service_kind'] ?? ''));
        if ($definitionServiceKind !== '') {
            $resolvedServiceKind = $definitionServiceKind;
        }
    }
    if ($resolvedServiceKind === '') {
        $resolvedServiceKind = 'snippet';
    }

    $rows = [];
    if (is_array($entry['entries'] ?? null)) {
        $rows = (array)$entry['entries'];
    } elseif ($entry === null) {
        $rows = af_kb_arpg_mechanics_options_fallback($entryKey);
    }
    // status_def/resource_def/trigger_template/condition_template are also
    // valid standalone mechanics entries. Expose their real machine keys when
    // an aggregate option-set entry is not installed.
    if (!$rows && in_array($resolvedServiceKind, ['status_def', 'resource_def', 'trigger_template', 'condition_template'], true)) {
        global $db;
        if ($db->table_exists('af_kb_entries')) {
            $query = $db->simple_select('af_kb_entries', '`key`,title_ru,title_en,data_json', "type='arpg_mechanics' AND active=1", ['order_by' => 'sortorder, `key`', 'order_dir' => 'ASC']);
            while ($mechanicRow = $db->fetch_array($query)) {
                $mechanicPayload = af_kb_decode_json((string)($mechanicRow['data_json'] ?? '{}'));
                $mechanicRules = is_array($mechanicPayload['rules'] ?? null) ? $mechanicPayload['rules'] : [];
                if ((string)($mechanicRules['service_kind'] ?? '') !== $resolvedServiceKind) continue;
                $rows[] = [
                    'key' => (string)($mechanicRow['key'] ?? ''),
                    'label_ru' => (string)($mechanicRow['title_ru'] ?? ''),
                    'label_en' => (string)($mechanicRow['title_en'] ?? ''),
                    'sortorder' => (int)($mechanicRules['sortorder'] ?? 0),
                    'is_active' => 1,
                ];
            }
        }
    }
    $normalizedRows = [];
    foreach ((array)$rows as $idx => $row) {
        $normalized = af_kb_normalize_arpg_mechanics_entry_row_by_service_kind($row, $resolvedServiceKind, $idx + 1);
        $key = trim((string)($normalized['key'] ?? ''));
        if ($key === '') {
            continue;
        }
        $isActive = array_key_exists('is_active', $normalized)
            ? (int)($normalized['is_active'] ?? 1)
            : (int)($normalized['active'] ?? 1);
        if ($isActive !== 1) {
            continue;
        }
        $normalizedRows[] = $normalized;
    }

    usort($normalizedRows, static function (array $a, array $b): int {
        $leftSort = (int)($a['sortorder'] ?? 0);
        $rightSort = (int)($b['sortorder'] ?? 0);
        if ($leftSort !== $rightSort) {
            return $leftSort <=> $rightSort;
        }
        return strcmp((string)($a['key'] ?? ''), (string)($b['key'] ?? ''));
    });

    $result = [];
    foreach ($normalizedRows as $row) {
        $labelRu = (string)($row['label_ru'] ?? '');
        $labelEn = (string)($row['label_en'] ?? '');
        if ($resolvedServiceKind === 'formula_profile' || $resolvedServiceKind === 'weapon_type') {
            if ($labelRu === '' && $resolvedServiceKind === 'formula_profile') {
                foreach (af_kb_arpg_mechanics_options_fallback($entryKey) as $fallbackRow) {
                    if ((string)($fallbackRow['key'] ?? '') === (string)($row['key'] ?? '')) {
                        $labelRu = trim((string)($fallbackRow['label_ru'] ?? ''));
                        break;
                    }
                }
            }
            $title = trim((string)($row['title'] ?? ''));
            if ($labelRu === '' && $title !== '') $labelRu = $title;
            if ($labelEn === '' && $title !== '') $labelEn = $title;
        }
        if ($labelRu === '') {
            $labelRu = (string)($row['key'] ?? '');
        }
        if ($labelEn === '') {
            $labelEn = $labelRu;
        }

        $result[] = [
            'key' => (string)$row['key'],
            'label_ru' => $labelRu,
            'label_en' => $labelEn,
            'label_img' => (string)($row['label_img'] ?? ''),
            'notes' => (string)($row['notes'] ?? ''),
            'sortorder' => (int)($row['sortorder'] ?? 0),
            'is_active' => array_key_exists('is_active', $row) ? (int)($row['is_active'] ?? 1) : (int)($row['active'] ?? 1),
        ];
    }
    return $result;
}

function af_kb_get_arpg_mechanics_option_label(string $entryKey, string $optionKey, bool $isRu = true, string $serviceKind = 'snippet'): string
{
    $optionKey = trim($optionKey);
    if ($optionKey === '') {
        return '';
    }

    foreach (af_kb_get_arpg_mechanics_options($entryKey, $serviceKind) as $row) {
        if ((string)($row['key'] ?? '') !== $optionKey) {
            continue;
        }
        $localized = $isRu ? (string)($row['label_ru'] ?? '') : (string)($row['label_en'] ?? '');
        if ($localized !== '') {
            return $localized;
        }
        $fallback = (string)($isRu ? ($row['label_en'] ?? '') : ($row['label_ru'] ?? ''));
        if ($fallback !== '') {
            return $fallback;
        }
        $imgFallback = trim((string)($row['label_img'] ?? ''));
        return $imgFallback !== '' ? $imgFallback : $optionKey;
    }

    return $optionKey;
}

function af_kb_character_profile_resolved_value(string $field, string $value, bool $isRu): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $map = [
        'character_race' => 'arpg_origin',
        'character_origin' => 'arpg_origin',
        'character_origin_variant' => 'arpg_origin_variant',
        'character_class' => 'arpg_archetype',
        'character_archetype' => 'arpg_archetype',
        'character_faction' => 'arpg_faction',
        'character_element' => 'arpg_element',
    ];
    $mechanicsMap = [
        'character_gen' => 'character_gender',
        'character_weapon' => 'weapon_type',
    ];

    $mechanicsSet = (string)($mechanicsMap[$field] ?? '');
    if ($mechanicsSet !== '') {
        return af_kb_get_arpg_mechanics_option_label($mechanicsSet, $value, $isRu);
    }

    $type = (string)($map[$field] ?? '');
    if ($type === '') {
        return $value;
    }

    return af_kb_resolve_title($type, $value, $isRu ? 'ru' : 'en');
}

/**
 * Return the registered values that may be used by the public character filters.
 * Keys, rather than translated labels, are the persisted Character contract.
 */
function af_kb_character_filter_options(string $filter, bool $isRu = true, string $originKey = ''): array
{
    global $db;

    $options = [];
    if ($filter === 'gender') {
        foreach (af_kb_get_arpg_mechanics_options('character_gender') as $row) {
            if (empty($row['is_active'])) {
                continue;
            }
            $key = trim((string)($row['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $label = trim((string)($row[$isRu ? 'label_ru' : 'label_en'] ?? ''));
            $options[$key] = $label !== '' ? $label : $key;
        }
        return $options;
    }

    if ($filter === 'variant') {
        if ($originKey === '' || !function_exists('af_kb_get_origin_variants')) {
            return [];
        }
        foreach ((array)af_kb_get_origin_variants($originKey, true) as $relation) {
            $variant = is_array($relation['variant'] ?? null) ? $relation['variant'] : $relation;
            $key = trim((string)($variant['key'] ?? $relation['variant_key'] ?? ''));
            if ($key === '') continue;
            $label = trim((string)($variant[$isRu ? 'title_ru' : 'title_en'] ?? ''));
            if ($label === '') $label = trim((string)($variant[$isRu ? 'title_en' : 'title_ru'] ?? ''));
            $options[$key] = $label !== '' ? $label : $key;
        }
        return $options;
    }

    $typeMap = ['origin' => AF_KB_TYPE_ORIGIN, 'element' => 'arpg_element', 'archetype' => 'arpg_archetype', 'faction' => 'arpg_faction'];
    $type = (string)($typeMap[$filter] ?? '');
    if ($filter === 'age') {
        if (!is_object($db) || !$db->table_exists('af_kb_entries')) return [];
        $query = $db->simple_select('af_kb_entries', '*', "type='character' AND active=1");
        while ($row = $db->fetch_array($query)) {
            $contract = af_kb_extract_character_contract($row);
            $age = trim((string)($contract['profile']['character_age'] ?? ''));
            if ($age !== '') $options[$age] = $age;
        }
        uksort($options, 'strnatcasecmp');
        return $options;
    }
    if ($type === '' || !is_object($db) || !$db->table_exists('af_kb_entries')) {
        return [];
    }

    $where = "type='" . $db->escape_string($type) . "' AND active=1";
    $query = $db->simple_select('af_kb_entries', '`key`,title_ru,title_en', $where, [
        'order_by' => 'sortorder, title_ru, title_en',
        'order_dir' => 'ASC',
    ]);
    while ($row = $db->fetch_array($query)) {
        $key = trim((string)($row['key'] ?? ''));
        if ($key === '') {
            continue;
        }
        $label = trim((string)($row[$isRu ? 'title_ru' : 'title_en'] ?? ''));
        if ($label === '') {
            $label = trim((string)($row[$isRu ? 'title_en' : 'title_ru'] ?? ''));
        }
        $options[$key] = $label !== '' ? $label : $key;
    }
    return $options;
}

function af_kb_character_normalize_filters(array $input, array $optionSets): array
{
    $kindAliases = ['canon' => 'canons', 'original' => 'originals'];
    $kind = trim((string)($input['kind'] ?? ''));
    $filters = ['kind' => (string)($kindAliases[$kind] ?? '')];

    foreach (['gender', 'origin', 'variant', 'element', 'archetype', 'faction', 'age'] as $name) {
        if (!array_key_exists($name, $optionSets) && !array_key_exists($name, $input)) {
            continue;
        }
        $value = trim((string)($input[$name] ?? ''));
        $allowed = (array)($optionSets[$name] ?? []);
        $filters[$name] = $value !== '' && array_key_exists($value, $allowed) ? $value : '';
    }
    return $filters;
}

function af_kb_character_matches_filters(array $entry, array $filters): bool
{
    $rules = kb_parse_rules($entry);
    $profile = is_array($rules['character_profile'] ?? null) ? (array)$rules['character_profile'] : [];
    $values = [
        'kind' => strtolower(trim((string)($profile['category'] ?? ''))),
        'gender' => trim((string)($profile['character_gen'] ?? '')),
        'origin' => trim((string)($profile['character_origin'] ?? $profile['character_race'] ?? '')),
        'variant' => trim((string)($profile['character_origin_variant'] ?? '')),
        'element' => trim((string)($profile['character_element'] ?? '')),
        'archetype' => trim((string)($profile['character_class'] ?? $profile['character_archetype'] ?? '')),
        'faction' => trim((string)($profile['character_faction'] ?? '')),
        'age' => trim((string)($profile['character_age'] ?? '')),
    ];

    foreach ($values as $name => $value) {
        if (($filters[$name] ?? '') !== '' && $filters[$name] !== $value) {
            return false;
        }
    }
    return true;
}

function af_kb_character_catalog_route(): array
{
    if (defined('AF_CHARACTERS_PAGE_ALIAS')) return ['characters.php', []];
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'kb.php') return ['kb.php', ['type' => 'character']];
    return ['misc.php', ['action' => 'kb', 'type' => 'character']];
}

function af_kb_character_catalog_model(array $filters, array $options, string $query): array
{
    require_once dirname(__DIR__, 2) . '/presentation/character-catalog/catalog.php';
    [$script, $route] = af_kb_character_catalog_route();
    $url = static fn(array $params): string => $script . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $kind = match ($filters['kind'] ?? '') { 'canons' => 'canon', 'originals' => 'original', default => '' };
    $dimensions = array_filter(array_diff_key($filters, ['kind' => true]), static fn($value): bool => $value !== '');
    $tabParams = $route + $dimensions + ($query !== '' ? ['q' => $query] : []);
    $tabs = [];
    foreach (['' => af_character_catalog_text('all'), 'canon' => af_character_catalog_text('canon'),
                 'original' => af_character_catalog_text('original')] as $key => $label) {
        $tabs[] = ['url' => $url($tabParams + ($key !== '' ? ['kind' => $key] : [])),
            'label' => $label, 'active' => $kind === $key];
    }

    // Keep existing deep-link dimensions when the visible controls are changed.
    $extraDimensions = array_intersect_key($dimensions, array_flip(['archetype', 'faction', 'age']));
    $fields = [];
    foreach ([
        'gender' => af_character_catalog_text('gender'),
        'origin' => af_character_catalog_text('origin'),
        'variant' => af_character_catalog_text('variant'),
        'element' => af_character_catalog_text('element'),
    ] as $name => $label) {
        $variant = $name === 'variant';
        if (!$variant && empty($options[$name]) && empty($filters[$name])) continue;
        $fields[] = ['name' => $name, 'label' => $label, 'value' => (string)($filters[$name] ?? ''),
            'options' => ['' => $label] + (array)($options[$name] ?? []), 'variant' => $variant,
            'hidden' => $variant && (empty($filters['origin']) || empty($options['variant']))];
    }
    $variants = [];
    foreach (array_keys((array)($options['origin'] ?? [])) as $origin) {
        $variants[(string)$origin] = af_kb_character_filter_options('variant', af_kb_is_ru(), (string)$origin);
    }

    return [
        'action' => $script, 'hidden' => $route + ['kind' => $kind] + $extraDimensions, 'tabs' => $tabs, 'fields' => $fields,
        'search' => ['name' => 'q', 'value' => $query], 'reset' => $url($route), 'filtered' => (bool)$dimensions,
        'attributesHtml' => ' data-af-character-variants="' . htmlspecialchars_uni((string)json_encode($variants)) . '"',
    ];
}

function af_kb_render_character_element_value(string $elementKey, bool $isRu): string
{
    $elementKey = trim($elementKey);
    if ($elementKey === '') {
        return '';
    }

    $resolvedTitle = af_kb_character_profile_resolved_value('character_element', $elementKey, $isRu);
    if ($resolvedTitle === '') {
        $resolvedTitle = $elementKey;
    }

    $summary = af_kb_get_entry_summary('arpg_element', $elementKey);
    $iconUrl = af_kb_sanitize_url((string)($summary['icon_url'] ?? ''));

    $themeKey = af_is_addon_enabled('advancedelementtheme') && function_exists('af_elementtheme_resolve_key') ? af_elementtheme_resolve_key($elementKey) : '';
    $content = $iconUrl === '' ? htmlspecialchars_uni($resolvedTitle)
        : '<img src="' . htmlspecialchars_uni($iconUrl) . '" alt="' . htmlspecialchars_uni($resolvedTitle) . '" loading="lazy" />';
    $chipClass = $iconUrl === '' ? 'af-kb-char-element af-kb-char-element--text' : 'af-kb-char-element';
    return '<span class="' . $chipClass . '" data-element="' . htmlspecialchars_uni($themeKey) . '" title="' . htmlspecialchars_uni($resolvedTitle) . '">' . $content . '</span>';
}

function af_kb_character_stats_labels_dictionary(): array
{
    return [
        'character_hp' => ['ru' => 'HP', 'en' => 'HP'],
        'character_defense' => ['ru' => 'Защита', 'en' => 'Defense'],
        'character_element_damage_bonus' => ['ru' => 'Бонус урона стихией', 'en' => 'Elemental Damage Bonus'],
        'character_crit_damage' => ['ru' => 'Крит. урон', 'en' => 'Critical Damage'],
        'character_healing_received_bonus' => ['ru' => 'Бонус входящего лечения', 'en' => 'Healing Received Bonus'],
        'character_attack_power' => ['ru' => 'Сила атаки', 'en' => 'Attack Power'],
        'character_elemental_mastery' => ['ru' => 'Мастерство стихий', 'en' => 'Elemental Mastery'],
        'character_healing_bonus' => ['ru' => 'Бонус лечения', 'en' => 'Healing Bonus'],
        'character_shield_strength' => ['ru' => 'Сила щита', 'en' => 'Shield Strength'],
        'character_accuracy' => ['ru' => 'Точность', 'en' => 'Accuracy'],
        'character_luck' => ['ru' => 'Удача', 'en' => 'Luck'],
    ];
}

function af_kb_character_stat_label(string $key, bool $isRu): string
{
    $key = trim($key);
    if ($key === '') {
        return '';
    }

    $dict = af_kb_character_stats_labels_dictionary();
    $row = $dict[$key] ?? null;
    if (is_array($row)) {
        $localized = $isRu ? (string)($row['ru'] ?? '') : (string)($row['en'] ?? '');
        if ($localized !== '') {
            return $localized;
        }
    }

    return $key;
}

function af_kb_is_arpg_character_payload(array $payload): bool
{
    if (!empty($payload['mechanic']) && trim((string)$payload['mechanic']) === 'arpg') {
        return true;
    }

    $meta = (array)($payload['character_meta'] ?? []);
    if (trim((string)($meta['mechanic'] ?? '')) === 'arpg') {
        return true;
    }

    $rulesMeta = (array)($payload['meta'] ?? []);
    if (trim((string)($rulesMeta['mechanic'] ?? '')) === 'arpg') {
        return true;
    }

    return false;
}

function af_kb_strip_character_stats_from_schema(array $schema): array
{
    if (isset($schema['fields']) && is_array($schema['fields'])) {
        $schema['fields'] = array_values(array_filter($schema['fields'], static function ($field): bool {
            $path = trim((string)((is_array($field) ? ($field['path'] ?? '') : '')));
            return strpos($path, 'character_stats') !== 0;
        }));
    }

    if (isset($schema['rules_required_keys']) && is_array($schema['rules_required_keys'])) {
        $schema['rules_required_keys'] = array_values(array_filter($schema['rules_required_keys'], static function ($key): bool {
            return trim((string)$key) !== 'character_stats';
        }));
    }

    if (isset($schema['root_defaults']['character_stats'])) {
        unset($schema['root_defaults']['character_stats']);
    }
    if (isset($schema['defaults']['character_stats'])) {
        unset($schema['defaults']['character_stats']);
    }

    return $schema;
}

function af_kb_reorganize_arpg_entries_and_types(): void
{
    global $db;

    if (!$db->table_exists('af_kb_types')) {
        return;
    }

    $entryMap = af_kb_arpg_legacy_type_map();

    if ($db->table_exists('af_kb_entries')) {
        foreach ($entryMap as $oldType => $mapping) {
            $newType = (string)($mapping['new_type'] ?? '');
            $serviceKind = (string)($mapping['service_kind'] ?? '');
            $forcedRuleType = (string)($mapping['forced_rule_type'] ?? '');
            $migratedIds = [];
            if ($serviceKind !== '' || $forcedRuleType !== '') {
                $idQuery = $db->simple_select('af_kb_entries', 'id', "type='".$db->escape_string($oldType)."'");
                while ($idRow = $db->fetch_array($idQuery)) {
                    $migratedIds[] = (int)($idRow['id'] ?? 0);
                }
            }
            $db->update_query('af_kb_entries', ['type' => $db->escape_string($newType), 'updated_at' => TIME_NOW], "type='".$db->escape_string($oldType)."'");

            if ($serviceKind === '' && $forcedRuleType === '') {
                continue;
            }

            if (empty($migratedIds)) {
                continue;
            }

            $query = $db->simple_select('af_kb_entries', 'id,data_json', 'id IN (' . implode(',', array_map('intval', $migratedIds)) . ')');
            while ($row = $db->fetch_array($query)) {
                $data = af_kb_decode_json((string)($row['data_json'] ?? '{}'));
                if (!is_array($data)) {
                    $data = [];
                }
                $legacyErrors = [];
                $payload = af_kb_validate_rules_json_by_type_arpg($newType, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}', $legacyErrors);
                $normalized = af_kb_decode_json($payload);
                if (!is_array($normalized)) {
                    $normalized = af_kb_arpg_envelope_defaults($newType);
                }
                if ($serviceKind !== '') {
                    $normalized['rules']['service_kind'] = $serviceKind;
                    $normalized['rules']['type_profile'] = 'service_mechanics';
                    $normalized['rules']['category'] = 'service.mechanics';
                    $normalized['rules']['visibility'] = ['catalog' => false, 'search' => false, 'internal' => true];
                    if (!isset($normalized['rules']['entries']) || !is_array($normalized['rules']['entries'])) {
                        $normalized['rules']['entries'] = [];
                    }
                }
                if ($forcedRuleType !== '' && $newType === 'arpg_ability') {
                    $normalized['rules']['type'] = $forcedRuleType;
                }

                $db->update_query('af_kb_entries', [
                    'data_json' => $db->escape_string(json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
                    'updated_at' => TIME_NOW,
                ], 'id='.(int)$row['id']);
            }
        }

        $canonicalTypes = ['arpg_ability', 'arpg_talent', 'arpg_item', 'arpg_bestiary', 'arpg_mechanics'];
        foreach ($canonicalTypes as $canonicalType) {
            $query = $db->simple_select('af_kb_entries', 'id,data_json', "type='".$db->escape_string($canonicalType)."'");
            while ($row = $db->fetch_array($query)) {
                $legacyErrors = [];
                $payload = af_kb_validate_rules_json_by_type_arpg($canonicalType, (string)($row['data_json'] ?? '{}'), $legacyErrors);
                $db->update_query('af_kb_entries', [
                    'data_json' => $db->escape_string($payload),
                    'updated_at' => TIME_NOW,
                ], 'id='.(int)$row['id']);
            }
        }
    }

    foreach (array_keys($entryMap) as $legacyTypeKey) {
        $db->update_query('af_kb_types', [
            'active' => 0,
            'is_active' => 0,
            'updated_at' => TIME_NOW,
        ], "(type='".$db->escape_string($legacyTypeKey)."' OR type_key='".$db->escape_string($legacyTypeKey)."')");
    }

    foreach (af_kb_default_arpg_type_definitions() as $def) {
        $typeKey = (string)($def['type_key'] ?? '');
        if ($typeKey === '') {
            continue;
        }
        $row = $db->fetch_array($db->simple_select('af_kb_types', 'id', "(type='".$db->escape_string($typeKey)."' OR type_key='".$db->escape_string($typeKey)."')", ['limit' => 1]));
        if (!$row) {
            continue;
        }
        $db->update_query('af_kb_types', [
            'active' => (int)($def['is_active'] ?? 0),
            'is_active' => (int)($def['is_active'] ?? 0),
            'updated_at' => TIME_NOW,
        ], 'id='.(int)$row['id']);
    }
}

function af_kb_default_stats_dictionary(): array
{
    return [
        'str' => ['ru' => 'Сила', 'en' => 'Strength'],
        'dex' => ['ru' => 'Ловкость', 'en' => 'Dexterity'],
        'int' => ['ru' => 'Интеллект', 'en' => 'Intelligence'],
        'con' => ['ru' => 'Конституция', 'en' => 'Constitution'],
        'wis' => ['ru' => 'Мудрость', 'en' => 'Wisdom'],
        'cha' => ['ru' => 'Харизма', 'en' => 'Charisma'],
    ];
}

function af_kb_default_equip_slots_dictionary(): array
{
    return [
        'none' => ['ru' => 'Нет', 'en' => 'None'],
        'weapon_mainhand' => ['ru' => 'Основное оружие', 'en' => 'Main Hand'],
        'weapon_offhand' => ['ru' => 'Второе оружие', 'en' => 'Off Hand'],
        'weapon_twohand' => ['ru' => 'Двуручное оружие', 'en' => 'Two-hand Weapon'],
        'weapon_melee' => ['ru' => 'Оружие ближнего боя', 'en' => 'Melee Weapon'],
        'weapon_ranged' => ['ru' => 'Дальнобойное оружие', 'en' => 'Ranged Weapon'],
        'body' => ['ru' => 'Броня', 'en' => 'Body Armor'],
        'head' => ['ru' => 'Шлем', 'en' => 'Headgear'],
        'hands' => ['ru' => 'Руки', 'en' => 'Hands'],
        'legs' => ['ru' => 'Ноги', 'en' => 'Legs'],
        'feet' => ['ru' => 'Обувь', 'en' => 'Feet'],
        'back' => ['ru' => 'Спина', 'en' => 'Back'],
        'belt' => ['ru' => 'Пояс', 'en' => 'Belt'],
        'ammo' => ['ru' => 'Боеприпасы', 'en' => 'Ammo'],
        'ammo_pouch' => ['ru' => 'Подсумок', 'en' => 'Ammo pouch'],
        'artifact' => ['ru' => 'Артефакт', 'en' => 'Artifact'],
        'gear' => ['ru' => 'Снаряжение', 'en' => 'Gear'],
        'accessory' => ['ru' => 'Аксессуар', 'en' => 'Accessory'],
        'support_1' => ['ru' => 'Быстрый слот 1', 'en' => 'Quick slot 1'],
        'support_2' => ['ru' => 'Быстрый слот 2', 'en' => 'Quick slot 2'],
        'support_3' => ['ru' => 'Быстрый слот 3', 'en' => 'Quick slot 3'],
        'support_4' => ['ru' => 'Быстрый слот 4', 'en' => 'Quick slot 4'],
    ];
}

function af_kb_l10n_label(string $dict, string $key, bool $isRu): string
{
    $maps = [
        'stats' => af_kb_default_stats_dictionary(),
        'equip_slots' => af_kb_default_equip_slots_dictionary(),
    ];
    $row = $maps[$dict][$key] ?? null;
    if (!is_array($row)) {
        return $key;
    }
    return (string)($isRu ? ($row['ru'] ?? $key) : ($row['en'] ?? $key));
}


function af_kb_default_relation_types_dictionary(): array
{
    return [
        AF_KB_REL_RACE_HAS_VARIANT => ['ru' => 'Разновидности', 'en' => 'Variants'],
        AF_KB_REL_ORIGIN_HAS_VARIANT => ['ru' => 'Разновидности происхождения', 'en' => 'Origin variants'],
    ];
}

function af_kb_relation_type_label(string $relType, bool $isRu): string
{
    $relType = trim($relType);
    if ($relType == '') {
        return '';
    }

    global $lang;

    $langKey = 'af_kb_rel_type_' . preg_replace('/[^a-z0-9_]+/i', '_', strtolower($relType));
    if (isset($lang->{$langKey}) && trim((string)$lang->{$langKey}) !== '') {
        return (string)$lang->{$langKey};
    }

    $dict = af_kb_default_relation_types_dictionary();
    $row = $dict[$relType] ?? null;
    if (is_array($row)) {
        $localized = $isRu ? (string)($row['ru'] ?? '') : (string)($row['en'] ?? '');
        if ($localized !== '') {
            return $localized;
        }
        $display = (string)($row['label'] ?? '');
        if ($display !== '') {
            return $display;
        }
    }

    return $relType;
}

function af_kb_default_ui_schema_for_type(string $typeKey): array
{
    // Для этих типов фронт должен быть "чистый": только body, без секций/карточек
    $plainBodyTypes = ['theme', 'perk', 'lore', 'spell', 'item'];

    if (in_array($typeKey, $plainBodyTypes, true)) {
        return [
            'schema' => 'af_kb.ui.schema.v1',
            'version' => 1,
            'sections' => []
        ];
    }

    $raceSchemaJson = '{"schema":"af_kb.ui.schema.v1","version":1,"sections":[
            {"id":"race_overview","title":{"ru":"Кратко","en":"Overview"},"layout":"two_col","blocks":[
                {"id":"short","source":"entry","path":"short"},
                {"id":"creature_type","source":"rules","path":"creature_type"}
            ]},
            {"id":"race_stats","title":{"ru":"Характеристики","en":"Stats"},"layout":"sidebar_grid","blocks":[
                {"id":"size","source":"rules","path":"size"},
                {"id":"speed","source":"rules","path":"speed"},
                {"id":"hp_base","source":"rules","path":"hp_base"},
                {"id":"languages","source":"rules","path":"languages"},
                {"id":"language_slots","source":"rules","path":"fixed_bonuses.language_slots"},
                {"id":"knowledge_slots","source":"rules","path":"fixed_bonuses.knowledge_slots"},
                {"id":"visibility","source":"rules","path":"visibility"}
            ]},
            {"id":"race_bonuses","title":{"ru":"Бонусы","en":"Bonuses"},"layout":"cards","blocks":[
                {"id":"fixed_bonuses","source":"rules","path":"fixed_bonuses"},
                {"id":"fixed_stats","source":"rules","path":"fixed_bonuses.stats"},
                {"id":"resistances","source":"rules","path":"resistances"}
            ]},
            {"id":"race_choices","title":{"ru":"Выборы","en":"Choices"},"layout":"cards","blocks":[
                {"id":"choices","source":"rules","path":"choices"}
            ]},
            {"id":"race_grants","title":{"ru":"Выдаёт","en":"Grants"},"layout":"cards","blocks":[
                {"id":"grants","source":"rules","path":"grants"}
            ]},
            {"id":"race_traits","title":{"ru":"Черты","en":"Traits"},"layout":"stack","blocks":[
                {"id":"traits","source":"rules","path":"traits"}
            ]},
            {"id":"race_effects","title":{"ru":"Эффекты","en":"Effects"},"layout":"stack","blocks":[
                {"id":"effects","source":"rules","path":"effects"}
            ]}
        ]}';

    $schemas = [
        'race' => $raceSchemaJson,
        'race_variant' => $raceSchemaJson,

        'class' => '{"schema":"af_kb.ui.schema.v1","version":1,"sections":[
            {"id":"class_overview","title":{"ru":"Кратко","en":"Overview"},"layout":"two_col","blocks":[
                {"id":"short","source":"entry","path":"short"},
                {"id":"key_ability","source":"rules","path":"key_ability"}
            ]},
            {"id":"class_core","title":{"ru":"База класса","en":"Class Core"},"layout":"sidebar_grid","blocks":[
                {"id":"hp_base","source":"rules","path":"hp_base"},
                {"id":"hp_per_level","source":"rules","path":"hp_per_level"},
                {"id":"proficiencies","source":"rules","path":"proficiencies"}
            ]},
            {"id":"class_bonuses","title":{"ru":"Бонусы","en":"Bonuses"},"layout":"cards","blocks":[
                {"id":"fixed_bonuses","source":"rules","path":"fixed_bonuses"},
                {"id":"choices","source":"rules","path":"choices"},
                {"id":"grants","source":"rules","path":"grants"}
            ]},
            {"id":"class_progression","title":{"ru":"Прогрессия","en":"Progression"},"layout":"timeline","blocks":[
                {"id":"progression","source":"rules","path":"progression"}
            ]},
            {"id":"class_traits","title":{"ru":"Черты","en":"Traits"},"layout":"stack","blocks":[
                {"id":"traits","source":"rules","path":"traits"}
            ]}
        ]}',

        'skill' => '{"schema":"af_kb.ui.schema.v1","version":1,"sections":[
            {"id":"skill_overview","title":{"ru":"Навык","en":"Skill"},"layout":"two_col","blocks":[
                {"id":"short","source":"entry","path":"short"},
                {"id":"category","source":"rules","path":"skill.category"}
            ]},
            {"id":"skill_stats","title":{"ru":"Параметры","en":"Parameters"},"layout":"sidebar_grid","blocks":[
                {"id":"key_stat","source":"rules","path":"skill.key_stat"},
                {"id":"rank_max","source":"rules","path":"skill.rank_max"},
                {"id":"trained_only","source":"rules","path":"skill.trained_only"},
                {"id":"armor_check_penalty","source":"rules","path":"skill.armor_check_penalty"}
            ]},
            {"id":"skill_notes","title":{"ru":"Заметки","en":"Notes"},"layout":"full","blocks":[
                {"id":"notes","source":"rules","path":"skill.notes"}
            ]},
            {"id":"skill_bonuses","title":{"ru":"Бонусы/Выдачи","en":"Bonuses/Grants"},"layout":"cards","blocks":[
                {"id":"grants","source":"rules","path":"grants"},
                {"id":"choices","source":"rules","path":"choices"},
                {"id":"traits","source":"rules","path":"traits"}
            ]}
        ]}'
    ];

    $schema = af_kb_decode_json((string)($schemas[$typeKey] ?? ''));

    if (!$schema) {
        $schema = [
            'schema' => 'af_kb.ui.schema.v1',
            'version' => 1,
            'sections' => []
        ];
    }

    return $schema;
}

function af_kb_default_type_rules_config_dnd(string $typeKey): array
{
    $defaults = [
        'rules_enabled' => true,
        'rules_schema' => '',
        'rules_required_keys' => [],
        'ui_rules_editor' => true,
    ];

    $typeConfig = [
        'race' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['fixed_bonuses', 'choices', 'traits'],
            'ui_rules_editor' => true,
        ],
        'race_variant' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['fixed_bonuses', 'choices', 'traits'],
            'ui_rules_editor' => true,
        ],
        'class' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'fixed', 'grants', 'choices', 'progression'],
            'ui_rules_editor' => true,
        ],
        'theme' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'fixed', 'grants', 'choices'],
            'ui_rules_editor' => true,
        ],
        'bestiary' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'creature'],
            'ui_rules_editor' => true,
        ],
        'skill' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'skill'],
            'ui_rules_editor' => true,
        ],
        'knowledge' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'skill', 'knowledge_group'],
            'ui_rules_editor' => true,
        ],
        'language' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version'],
            'ui_rules_editor' => true,
        ],
        'item' => [
            'rules_enabled' => true,
            'rules_schema' => 'af_kb.item.v2',
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'item'],
            'ui_rules_editor' => true,
        ],
        'spell' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'spell', 'effects'],
            'ui_rules_editor' => true,
        ],
        'condition' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'condition'],
            'ui_rules_editor' => true,
        ],
        'perk' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'effects'],
            'ui_rules_editor' => true,
        ],
        'faction' => [
            'rules_enabled' => false,
            'rules_schema' => '',
            'rules_required_keys' => [],
            'ui_rules_editor' => true,
        ],
        'lore' => [
            'rules_enabled' => false,
            'rules_schema' => '',
            'rules_required_keys' => [],
            'ui_rules_editor' => false,
        ],
        'character' => [
            'rules_enabled' => true,
            'rules_schema' => AF_KB_RULES_SCHEMA,
            'rules_required_keys' => ['schema', 'type_profile', 'version', 'character_profile', 'character_stats', 'character_abilities'],
            'ui_rules_editor' => true,
        ],
    ];

    return array_replace($defaults, (array)($typeConfig[$typeKey] ?? []));
}

function af_kb_default_type_rules_config_arpg(string $typeKey): array
{
    if ($typeKey === 'character') {
        return af_kb_default_type_rules_config_dnd($typeKey);
    }

    $typeDef = af_kb_arpg_type_definition($typeKey);
    $isSupported = !empty($typeDef);
    $isService = !empty($typeDef['service']);

    $defaults = [
        'rules_enabled' => false,
        'rules_schema' => AF_KB_ARPG_META_SCHEMA,
        'rules_required_keys' => [],
        'ui_rules_editor' => false,
    ];

    if (!$isSupported) {
        return $defaults;
    }

    return [
        'rules_enabled' => true,
        'rules_schema' => AF_KB_ARPG_META_SCHEMA,
        'rules_required_keys' => ['schema', 'mechanic', 'tags', 'ui', 'blocks', 'rules'],
        'ui_rules_editor' => true,
    ];
}

function af_kb_default_type_rules_config(string $typeKey, ?string $mechanicKey = null): array
{
    $mechanic = af_kb_get_mechanic_profile($mechanicKey ?? af_kb_get_type_mechanic_key($typeKey));
    $resolver = $mechanic['providers']['rules_config'] ?? 'af_kb_default_type_rules_config_dnd';
    if (!is_string($resolver) || !function_exists($resolver)) {
        $resolver = 'af_kb_default_type_rules_config_dnd';
    }

    return (array)$resolver($typeKey);
}

function af_kb_get_type_profile_definition_dnd(string $typeKey): array
{
    $fixedStats = ['str' => 0, 'dex' => 0, 'con' => 0, 'int' => 0, 'wis' => 0, 'cha' => 0];

    $base = [
        'schema' => AF_KB_RULES_SCHEMA,
        'type_profile' => $typeKey,
        'version' => '1.0',
        'fixed' => [
            'stats' => $fixedStats,
            'hp' => 0,
            'speed' => 0,
            'ep' => 0,
            'armor' => 0,
            'initiative' => 0,
            'carry' => 0,
        ],
        'grants' => [],
        'choices' => [],
        'traits' => [],
    ];

    $profiles = [
        'race' => [
            'ui_profile' => 'race',
            'rules_enabled' => true,
            'defaults' => [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'race',
                'version' => '1.0',
                'fixed_bonuses' => [
                    'stats' => $fixedStats,
                    'hp' => 0,
                    'ep' => 0,
                ],
                'choices' => [],
                'traits' => [],
                'size' => 'medium',
                'creature_type' => 'humanoid',
                'speed' => 30,
                'hp_base' => 10,
                'languages' => ['common'],
            ],
        ],
        'race_variant' => [
            'ui_profile' => 'race_variant',
            'rules_enabled' => true,
            'defaults' => [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'race_variant',
                'version' => '1.0',
                'fixed_bonuses' => [
                    'stats' => $fixedStats,
                    'hp' => 0,
                    'ep' => 0,
                ],
                'choices' => [],
                'traits' => [],
                'size' => 'medium',
                'creature_type' => 'humanoid',
                'speed' => 30,
                'hp_base' => 10,
                'languages' => ['common'],
                'effects' => [],
                'inherits_from_race' => true,
            ],
        ],
        'class' => [
            'ui_profile' => 'class',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'hp_per_level' => 6,
                'key_ability' => 'str',
                'proficiencies' => new stdClass(),
                'progression' => [],
            ]),
        ],
        'theme' => [
            'ui_profile' => 'theme',
            'rules_enabled' => true,
            'defaults' => $base,
        ],
        'bestiary' => [
            'ui_profile' => 'bestiary',
            'rules_enabled' => true,
            'defaults' => [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'bestiary',
                'version' => '1.0',
                'creature' => [
                    'size' => 'medium',
                    'kind' => 'humanoid',
                    'challenge_rating' => '1',
                    'xp' => 0,
                    'proficiency_bonus' => 2,
                    'armor_class' => 10,
                    'hp' => ['average' => 10, 'dice' => '2d8+2'],
                    'speed' => ['walk' => 30],
                    'ability_scores' => ['str' => 10, 'dex' => 10, 'con' => 10, 'int' => 10, 'wis' => 10, 'cha' => 10],
                    'saving_throws' => [],
                    'skills' => [],
                    'damage_vulnerabilities' => [],
                    'damage_resistances' => [],
                    'damage_immunities' => [],
                    'condition_immunities' => [],
                    'senses' => ['passive_perception' => 10],
                    'languages' => [],
                    'notes' => '',
                ],
                'traits' => [],
                'actions' => [],
                'reactions' => [],
                'legendary_actions' => [],
                'loot' => [],
                'gm_notes' => '',
            ],
        ],
        'skill' => [
            'ui_profile' => 'skill',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'skill' => [
                    'trained_only' => false,
                    'untrained_allowed' => true,
                    'armor_check_penalty_applies' => false,
                    'rank_mode' => 'ranked',
                    'max_rank' => 10,
                    'rank_bonus' => 1,
                    'base_formula' => 'attribute',
                    'can_buy_rank' => true,
                ],
            ]),
        ],
        'knowledge' => [
            'ui_profile' => 'knowledge',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'knowledge_group' => 'lore',
                'skill' => [
                    'rank_mode' => 'ranked',
                    'max_rank' => 10,
                    'rank_bonus' => 1,
                    'base_formula' => 'attribute',
                    'can_buy_rank' => true,
                ],
            ]),
        ],
        'language' => [
            'ui_profile' => 'language',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'script' => '',
                'rarity' => 'common',
                'family' => '',
                'requires' => [],
            ]),
        ],
        'spell' => [
            'ui_profile' => 'spell',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'spell' => [
                    'rank' => 1,
                    'tradition' => 'arcane',
                    'casting_time' => '1_action',
                    'range' => '',
                    'duration' => '',
                    'area' => '',
                    'requires_check' => false,
                    'check_stat' => 'int',
                    'dc' => 0,
                ],
                'effects' => [],
            ]),
        ],

        'item' => [
            'ui_profile' => 'item',
            'rules_enabled' => true,
            'defaults' => [
                'schema' => 'af_kb.item.v2',
                'type_profile' => 'item',
                'version' => '1.0',
                'item' => [
                    'item_kind' => 'gear',
                    'rarity' => 'common',
                    'price' => 0,
                    'currency' => 'credits',
                    'weight' => 0,
                    'stack_max' => 1,
                    'equip' => [
                        'slot' => '',
                        'armor' => [
                            'ac_bonus' => 0,
                            'armor_type' => 'light',
                        ],
                    ],
                    'weapon' => [
                        'damage_bonus' => 0,
                        'damage_type' => 'kinetic',
                        'rate_of_fire' => 0,
                        'range' => '',
                        'ammo_type_key' => '',
                    ],
                    'ammo' => [
                        'ammo_type' => '',
                        'damage_type' => 'kinetic',
                        'damage_bonus' => 0,
                    ],
                    'gear' => [
                        'subtype' => '',
                    ],
                    'bonuses' => [],
                    'augmentation' => [
                        'subtype' => 'cybernetic',
                        'slot' => '',
                        'grade' => '',
                        'humanity_cost_percent' => 0,
                        'modifiers' => [],
                        'effects' => [],
                        'grants' => [],
                        'requirements' => [],
                        'conflicts' => [],
                    ],
                    'cyberware' => [
                        'slot' => '',
                        'grade' => '',
                        'humanity_cost_percent' => 0,
                        'modifiers' => [],
                        'effects' => [],
                        'grants' => [],
                        'requirements' => [],
                        'conflicts' => [],
                        'subtype' => 'cybernetic',
                    ],
                    'tags' => [],
                    'on_use' => [],
                    'on_equip' => [],
                    'requirements' => [],
                    'unique_role' => '',
                    'unique_base_kind' => '',
                ],
            ],
        ],

        'condition' => [
            'ui_profile' => 'condition',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'condition' => [
                    'severity' => 1,
                    'duration_default' => '',
                    'stacking' => 'none',
                    'effects' => [],
                ],
            ]),
        ],
        'perk' => [
            'ui_profile' => 'perk',
            'rules_enabled' => true,
            'defaults' => array_replace_recursive($base, [
                'tier' => 1,
                'level_req' => 1,
                'prereq' => [],
                'effects' => [],
            ]),
        ],
        'faction' => [
            'ui_profile' => 'faction',
            'rules_enabled' => false,
            'defaults' => ['meta' => []],
        ],
        'character' => [
            'ui_profile' => 'character',
            'rules_enabled' => true,
            'defaults' => [
                'schema' => AF_KB_RULES_SCHEMA,
                'type_profile' => 'character',
                'version' => '1.0',
                'character_profile' => [
                    'category' => 'canons',
                    'character_pic' => '',
                    'character_prototype' => '',
                    'character_name' => '',
                    'character_name_ru' => '',
                    'character_nicknames' => '',
                    'character_element' => '',
                    'character_gen' => '',
                    'character_race' => '',
                    'character_class' => '',
                    'character_faction' => '',
                    'character_weapon' => '',
                    'character_age' => '',
                    'character_height' => '',
                    'character_weight' => '',
                    'character_activity' => '',
                    'character_app' => '',
                    'character_post' => '',
                    'character_userinfo' => '',
                ],
                'character_stats' => [
                    'character_hp' => 0,
                    'character_defense' => 0,
                    'character_element_damage_bonus' => 0,
                    'character_crit_damage' => 0,
                    'character_healing_received_bonus' => 0,
                    'character_attack_power' => 0,
                    'character_elemental_mastery' => 0,
                    'character_healing_bonus' => 0,
                    'character_shield_strength' => 0,
                    'character_luck' => 0,
                ],
                'character_abilities' => [],
                'character_links' => [],
                'character_meta' => [
                    'contract' => 'af_kb.character.contract.v1',
                    'contract_version' => '1.0',
                    'source' => 'kb_manual',
                ],
            ],
        ],
        'lore' => [
            'ui_profile' => 'lore',
            'rules_enabled' => false,
            'defaults' => ['meta' => []],
        ],
    ];

    $profile = (array)($profiles[$typeKey] ?? [
        'ui_profile' => $typeKey,
        'rules_enabled' => true,
        'defaults' => $base,
    ]);

    $profile['allowed_choices'] = ['kb_pick', 'stat_bonus', 'language_pick', 'proficiency_pick', 'equipment_pick', 'spell_pick'];
    $profile['allowed_grants'] = ['resource', 'skill', 'item', 'sense', 'resistance', 'speed'];

    $expectedSchema = (string)($profile['defaults']['schema'] ?? AF_KB_RULES_SCHEMA);
    $profile['validators'] = array_replace_recursive(
        ['schema' => $expectedSchema],
        (array)($profile['validators'] ?? [])
    );

    return $profile;
}

function af_kb_get_type_profile_definition_arpg(string $typeKey): array
{
    if ($typeKey === 'character') {
        $profile = af_kb_get_type_profile_definition_dnd($typeKey);
        $profile['internal_profile'] = 'arpg_character';
        $profile['defaults']['character_profile']['character_origin'] = '';
        $profile['defaults']['character_profile']['character_origin_variant'] = '';
        $profile['defaults']['character_profile']['character_archetype'] = '';
        $profile['defaults']['character_meta']['mechanic'] = 'arpg';
        return $profile;
    }

    $typeDef = af_kb_arpg_type_definition($typeKey);
    $base = af_kb_arpg_envelope_defaults($typeKey);
    $base['rules'] = array_replace_recursive((array)($base['rules'] ?? []), af_kb_default_type_profile_payload_arpg($typeKey));

    return [
        'ui_profile' => 'arpg',
        'rules_enabled' => !empty($typeDef),
        'defaults' => $base,
        'validators' => [
            'schema' => AF_KB_ARPG_META_SCHEMA,
            'mechanic' => 'arpg',
            'rules_schema' => AF_KB_ARPG_RULES_SCHEMA,
        ],
    ];
}

function af_kb_get_type_profile_definition(string $typeKey, ?string $mechanicKey = null): array
{
    $mechanic = af_kb_get_mechanic_profile($mechanicKey ?? af_kb_get_type_mechanic_key($typeKey));
    $resolver = $mechanic['providers']['type_profile'] ?? 'af_kb_get_type_profile_definition_dnd';
    if (!is_string($resolver) || !function_exists($resolver)) {
        $resolver = 'af_kb_get_type_profile_definition_dnd';
    }

    return (array)$resolver($typeKey);
}

function af_kb_get_type_schema_dnd(string $typeKey): array
{
    global $db;

    $safeType = $db->escape_string($typeKey);
    $row = $db->fetch_array(
        $db->simple_select(
            'af_kb_types',
            'ui_schema_json,rules_schema',
            "(type='".$safeType."' OR type_key='".$safeType."')",
            ['limit' => 1]
        )
    );

    $schema = $row ? af_kb_decode_json((string)($row['ui_schema_json'] ?? '{}')) : [];

    // Для item и race_variant жёстко берём каноничную editor-schema,
    // даже если в БД раньше остался старый ui_schema_json.
    if (in_array($typeKey, ['item', AF_KB_TYPE_RACE_VARIANT], true)) {
        foreach (af_kb_default_type_definitions() as $def) {
            if ((string)($def['type_key'] ?? '') === $typeKey) {
                $schema = af_kb_decode_json((string)($def['ui_schema_json'] ?? '{}'));
                break;
            }
        }
    }

    if (empty($schema)) {
        $schema = af_kb_default_ui_schema_for_type($typeKey);
    }

    $rulesConfig = af_kb_default_type_rules_config($typeKey);
    if (!array_key_exists('rules_schema', $rulesConfig)) {
        $rulesConfig['rules_schema'] = '';
    }

    $dbRulesSchema = trim((string)($row['rules_schema'] ?? ''));
    if ($typeKey !== 'item' && $dbRulesSchema !== '' && !isset($schema['rules_schema'])) {
        $rulesConfig['rules_schema'] = $dbRulesSchema;
    }

    $profileSchema = af_kb_get_type_profile_definition($typeKey);

    $schema['rules_enabled'] = isset($schema['rules_enabled'])
        ? !empty($schema['rules_enabled'])
        : !empty($profileSchema['rules_enabled']);

    $schema['rules_schema'] = (string)(
        $typeKey === 'item'
            ? 'af_kb.item.v2'
            : ($schema['rules_schema'] ?? $rulesConfig['rules_schema'] ?? '')
    );

    $schema['rules_required_keys'] = isset($schema['rules_required_keys']) && is_array($schema['rules_required_keys'])
        ? array_values($schema['rules_required_keys'])
        : array_values((array)($rulesConfig['rules_required_keys'] ?? []));

    $schema['ui_rules_editor'] = isset($schema['ui_rules_editor'])
        ? !empty($schema['ui_rules_editor'])
        : !empty($rulesConfig['ui_rules_editor']);

    $schema['type_profile'] = (string)($schema['type_profile'] ?? $typeKey);
    $schema['ui_profile'] = (string)($schema['ui_profile'] ?? ($profileSchema['ui_profile'] ?? $typeKey));
    $schema['defaults'] = array_replace_recursive(
        (array)($profileSchema['defaults'] ?? []),
        (array)($schema['defaults'] ?? [])
    );
    $schema['allowed_choices'] = array_values((array)($schema['allowed_choices'] ?? $profileSchema['allowed_choices'] ?? []));
    $schema['allowed_grants'] = array_values((array)($schema['allowed_grants'] ?? $profileSchema['allowed_grants'] ?? []));
    $schema['validators'] = array_replace_recursive(
        (array)($profileSchema['validators'] ?? []),
        (array)($schema['validators'] ?? [])
    );

    if ($typeKey === 'item') {
        $schema['root_defaults'] = af_kb_normalize_item_rules_payload((array)($schema['root_defaults'] ?? []));
        $schema['root_defaults']['schema'] = 'af_kb.item.v2';
        $schema['root_defaults']['type_profile'] = 'item';
        if (!isset($schema['root_defaults']['version']) || trim((string)$schema['root_defaults']['version']) === '') {
            $schema['root_defaults']['version'] = '1.0';
        }

        if (isset($schema['fields']) && is_array($schema['fields'])) {
            foreach ($schema['fields'] as &$field) {
                if (($field['path'] ?? '') === 'schema') {
                    $field['default'] = 'af_kb.item.v2';
                }
            }
            unset($field);
        }
    }

    return $schema;
}

function af_kb_get_type_schema_arpg(string $typeKey): array
{
    if ($typeKey === 'character') {
        $schema = af_kb_get_type_schema_dnd($typeKey);
        $schema['primary_element_options'] = [];
        foreach (af_kb_arpg_primary_elements() as $key => $labels) $schema['primary_element_options'][] = ['value'=>$key,'label'=>$labels['ru']];
        $schema['internal_profile'] = 'arpg_character';
        $profile = af_kb_get_type_profile_definition_arpg($typeKey);
        $schema['defaults'] = array_replace_recursive(
            (array)($schema['defaults'] ?? []),
            (array)($profile['defaults'] ?? [])
        );
        $schema['root_defaults'] = array_replace_recursive(
            (array)($schema['root_defaults'] ?? []),
            (array)($profile['defaults'] ?? [])
        );
        $schema = af_kb_strip_character_stats_from_schema($schema);
        return $schema;
    }

    $row = af_kb_find_type_row($typeKey);

    $schema = $row ? af_kb_decode_json((string)($row['ui_schema_json'] ?? '{}')) : [];
    if (empty($schema)) {
        $schema = [
            'schema' => 'af_kb.ui.v1',
            'version' => 1,
            'ui_profile' => 'arpg',
            'fields' => [],
        ];
    }

    $rulesConfig = af_kb_default_type_rules_config_arpg($typeKey);
    $profileSchema = af_kb_get_type_profile_definition_arpg($typeKey);
    $supported = in_array($typeKey, af_kb_arpg_supported_types(), true);

    $schema['rules_enabled'] = !empty($rulesConfig['rules_enabled']) && $supported;
    $schema['ui_rules_editor'] = isset($schema['ui_rules_editor'])
        ? !empty($schema['ui_rules_editor'])
        : !empty($rulesConfig['ui_rules_editor']);
    $schema['rules_schema'] = (string)($rulesConfig['rules_schema'] ?? AF_KB_ARPG_META_SCHEMA);
    $schema['rules_required_keys'] = array_values((array)($rulesConfig['rules_required_keys'] ?? []));
    $schema['type_profile'] = (string)($schema['type_profile'] ?? $typeKey);
    $schema['ui_profile'] = 'arpg';
    $schema['defaults'] = array_replace_recursive(
        (array)($profileSchema['defaults'] ?? []),
        (array)($schema['defaults'] ?? [])
    );
    $schema['validators'] = array_replace_recursive(
        (array)($profileSchema['validators'] ?? []),
        (array)($schema['validators'] ?? [])
    );

    // Runtime-owned contract fields must not depend on a possibly stale
    // ui_schema_json persisted when the type was first installed.
    if (in_array($typeKey, [AF_KB_TYPE_ORIGIN_VARIANT, 'arpg_origin', 'arpg_archetype', 'arpg_talent', 'arpg_item', 'arpg_ability'], true)) {
        $schema['modifier_stat_options'] = af_kb_arpg_character_stat_options();
        $schema['modifier_operations'] = af_kb_arpg_origin_modifier_operations();
    }
    $field = af_kb_arpg_type_definition($typeKey)['base_ep_field'] ?? null;
    if ($field !== null) {
        $schema['base_ep_field'] = $field;
    }
    if ($typeKey === 'arpg_item') {
        $schema['math_modifier_stat_options'] = af_kb_arpg_character_stat_options(true);
    }
    if ($typeKey === 'arpg_element' && af_kb_can_edit()) {
        $schema['element_parent_options'] = af_kb_arpg_element_editor_options();
    }
    $schema['primary_element_options'] = [];
    foreach (af_kb_arpg_primary_elements() as $key => $labels) $schema['primary_element_options'][] = ['value'=>$key,'label'=>$labels['ru']];
    $schema['passive_effect_options'] = af_kb_arpg_passive_effect_options();

    return $schema;
}

function af_kb_get_type_schema(string $typeKey, ?string $mechanicKey = null): array
{
    $mechanic = af_kb_get_mechanic_profile($mechanicKey ?? af_kb_get_type_mechanic_key($typeKey));
    $resolver = $mechanic['providers']['schema'] ?? 'af_kb_get_type_schema_dnd';
    if (!is_string($resolver) || !function_exists($resolver)) {
        $resolver = 'af_kb_get_type_schema_dnd';
    }

    return (array)$resolver($typeKey);
}

function af_kb_get_item_kind_overlay(string $kindKey): array
{
    global $db;

    if (!$db->table_exists('af_kb_item_kinds') || $kindKey === '') {
        return [];
    }

    $row = $db->fetch_array($db->simple_select('af_kb_item_kinds', 'ui_schema_json', "kind_key='".$db->escape_string($kindKey)."'", ['limit' => 1]));
    if (!$row) {
        return [];
    }

    return af_kb_decode_json((string)($row['ui_schema_json'] ?? '{}'));
}

function af_kb_apply_overlay_to_schema(array $schema, array $overlay): array
{
    $patch = $overlay['patch'] ?? [];
    if (!is_array($patch)) {
        return $schema;
    }

    foreach ($patch as $op) {
        if (!is_array($op)) {
            continue;
        }

        if (($op['op'] ?? '') === 'set_required' && !empty($op['path'])) {
            $requiredMap = (array)($schema['required_paths'] ?? []);
            $requiredMap[(string)$op['path']] = !empty($op['required']);
            $schema['required_paths'] = $requiredMap;
        }

        if (($op['op'] ?? '') === 'set_defaults' && is_array($op['defaults'] ?? null)) {
            $schema['root_defaults'] = array_replace_recursive((array)($schema['root_defaults'] ?? []), $op['defaults']);
        }

        if (!isset($schema['fields']) || !is_array($schema['fields']) || empty($op['path'])) {
            continue;
        }

        foreach ($schema['fields'] as &$field) {
            if (($field['path'] ?? '') !== $op['path']) {
                continue;
            }
            if (($op['op'] ?? '') === 'set_required') {
                $field['required'] = !empty($op['required']);
                if (isset($op['min'])) {
                    $field['min'] = $op['min'];
                }
            }
        }
        unset($field);
    }

    return $schema;
}

function af_kb_get_template(string $name): string
{
    global $templates;

    $tpl = '';
    if (is_object($templates)) {
        $tpl = (string)$templates->get($name);
    }

    if ($tpl === '' && is_file(AF_KB_TPL_DIR . $name . '.html')) {
        $tpl = (string)@file_get_contents(AF_KB_TPL_DIR . $name . '.html');
    }

    return $tpl;
}

function af_kb_parse_assets_blacklist(string $raw): array
{
    $out = [];
    $lines = preg_split('~\R~', $raw);
    if (!is_array($lines)) {
        return $out;
    }

    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }

        $script = '';
        $action = null;

        $qPos = strpos($line, '?');
        if ($qPos === false) {
            $script = strtolower($line);
        } else {
            $script = strtolower(trim(substr($line, 0, $qPos)));
            $query = trim(substr($line, $qPos + 1));
            if ($query !== '') {
                $parts = explode('&', $query);
                foreach ($parts as $part) {
                    $part = trim((string)$part);
                    if ($part === '') {
                        continue;
                    }

                    $eqPos = strpos($part, '=');
                    if ($eqPos === false) {
                        continue;
                    }

                    $key = strtolower(trim(substr($part, 0, $eqPos)));
                    $val = strtolower(trim(substr($part, $eqPos + 1)));
                    if ($key === 'action') {
                        $action = $val;
                        break;
                    }
                }
            }
        }

        if ($script === '') {
            continue;
        }

        $script = strtolower(basename(str_replace('\\', '/', $script)));
        if ($script === '') {
            continue;
        }

        $out[] = ['script' => $script, 'action' => $action];
    }

    return $out;
}

function af_kb_assets_disabled_for_current_page(): bool
{
    global $mybb;

    $script = defined('THIS_SCRIPT') ? strtolower((string)THIS_SCRIPT) : '';
    if ($script !== '') {
        $script = strtolower(basename(str_replace('\\', '/', $script)));
    }
    if ($script === '') {
        return false;
    }

    // index.php — hard-disable always.
    if ($script === 'index.php') {
        return true;
    }

    $action = strtolower((string)($mybb->input['action'] ?? ''));
    $raw = trim((string)af_kb_get_setting('af_kb_assets_blacklist', 'index.php'));
    if ($raw === '') {
        return false;
    }

    $conditions = af_kb_parse_assets_blacklist($raw);
    foreach ($conditions as $cond) {
        $condScript = strtolower((string)($cond['script'] ?? ''));
        if ($condScript === '' || $condScript !== $script) {
            continue;
        }

        $condAction = $cond['action'] ?? null;
        if ($condAction === null || $condAction === '') {
            return true;
        }

        if ($action === strtolower((string)$condAction)) {
            return true;
        }
    }

    return false;
}

function af_kb_asset_version(string $filename): string
{
    $abs = AF_KB_ASSETS . ltrim($filename, '/');
    if (is_file($abs)) {
        $mtime = (int)@filemtime($abs);
        if ($mtime > 0) {
            return (string)$mtime;
        }
    }

    return AF_KB_VER;
}

function af_kb_strip_assets_from_html(string &$html): void
{
    if ($html === '') {
        return;
    }

    $patterns = [
        '~\s*<!--\s*af_kb_assets\s*-->\s*~i',
        '~\s*' . preg_quote(AF_KB_MARK, '~') . '\s*~i',
        '~\s*<link[^>]+href=["\"][^"\"]*/inc/plugins/advancedfunctionality/addons/knowledgebase/assets/knowledgebase(?:_kbui)?\.css(?:\?[^"\"]*)?["\"][^>]*>\s*~i',
        '~\s*<script[^>]+src=["\"][^"\"]*/inc/plugins/advancedfunctionality/addons/knowledgebase/assets/knowledgebase\.js(?:\?[^"\"]*)?["\"][^>]*>\s*</script>\s*~i',
        '~\s*<script[^>]+src=["\"][^"\"]*/inc/plugins/advancedfunctionality/addons/knowledgebase/assets/knowledgebase(?:_chips(?:_bootstrap)?|_insert)?\.js(?:\?[^"\"]*)?["\"][^>]*>\s*</script>\s*~i',
        '~\s*<script[^>]*>\s*window\.afKbLang\s*=.*?</script>\s*~is',
        '~\s*<script[^>]*>\s*window\.afKbEndpoints\s*=.*?</script>\s*~is',
        '~\s*<script[^>]*>\s*window\.afKbRuntimeMode\s*=.*?</script>\s*~is',
    ];

    foreach ($patterns as $pattern) {
        $html = (string)preg_replace($pattern, '', $html);
    }
}

function af_kb_build_css_include_tag(string $fileRel): string
{
    global $mybb;

    $fileRel = ltrim(str_replace('\\', '/', trim($fileRel)), '/');
    if ($fileRel === '') {
        return '';
    }

    $decision = function_exists('af_theme_stylesheet_delivery_decision')
        ? af_theme_stylesheet_delivery_decision(AF_KB_ID, $fileRel)
        : ['include_file' => true, 'use_theme_stylesheet' => false, 'theme_href' => ''];

    if (!empty($decision['use_theme_stylesheet']) && !empty($decision['theme_href'])) {
        return '<link rel="stylesheet" type="text/css" href="' . htmlspecialchars_uni((string)$decision['theme_href']) . '" />';
    }

    if (empty($decision['include_file'])) {
        return '';
    }

    $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    if ($bburl === '') {
        return '';
    }

    $assetFile = basename($fileRel);
    $href = $bburl . '/inc/plugins/advancedfunctionality/addons/' . AF_KB_ID . '/' . $fileRel
        . '?v=' . af_kb_asset_version($assetFile);
    return '<link rel="stylesheet" type="text/css" href="' . htmlspecialchars_uni($href) . '" />';
}

/** Apply the manifest decision before any KB-owned frontend output. */
function af_kb_frontend_asset_allowed(string $resource, array $responseFacts = []): bool
{
    if (function_exists('af_frontend_asset_allowed')
        && !af_frontend_asset_allowed(AF_KB_ID, $resource, null, $responseFacts)) {
        return false;
    }

    // The legacy operator blacklist remains an additional emergency control.
    return !af_kb_assets_disabled_for_current_page();
}

/**
 * Гарантированно добавляет CSS/JS KB в $headerinclude (один раз).
 * Важно: единая версия — filemtime.
 */
function af_kb_ensure_header_bits(): void
{
    global $mybb, $headerinclude;

    if (!af_kb_frontend_asset_allowed('header_ensure')) {
        return;
    }

    static $done = false;
    if ($done) return;
    $done = true;

    $assetBase = rtrim((string)($mybb->asset_url ?? ''), '/');
    if ($assetBase === '') {
        // fallback: относительные пути
        $assetBase = '';
    }

    $cssTag = af_kb_build_css_include_tag('assets/knowledgebase.css');
    $js  = $assetBase . '/inc/plugins/advancedfunctionality/addons/knowledgebase/assets/knowledgebase.js?v=' . af_kb_asset_version('knowledgebase.js');

    // marker чтобы не плодить дубли даже если $done сорвут
    if (strpos((string)$headerinclude, '<!-- af_kb_assets -->') !== false) {
        return;
    }

    $headerinclude .= "\n<!-- af_kb_assets -->\n";
    if ($cssTag !== '') {
        $headerinclude .= $cssTag . "\n";
    }
    $headerinclude .= '<script type="text/javascript" src="' . htmlspecialchars_uni($js) . '"></script>' . "\n";
}

/* -------------------- ACCESS -------------------- */

function af_kb_is_admin(): bool
{
    global $mybb;
    return !empty($mybb->user['uid']) && $mybb->user['uid'] > 0 && (int)($mybb->usergroup['cancp'] ?? 0) === 1;
}

function af_kb_get_user_groups(): array
{
    global $mybb;

    $groups = [];
    if (!empty($mybb->user['usergroup'])) {
        $groups[] = (int)$mybb->user['usergroup'];
    }
    if (!empty($mybb->user['additionalgroups'])) {
        $extra = explode(',', (string)$mybb->user['additionalgroups']);
        foreach ($extra as $gid) {
            $gid = (int)trim($gid);
            if ($gid > 0) {
                $groups[] = $gid;
            }
        }
    }

    return array_unique($groups);
}

function af_kb_user_in_groups(string $csv): bool
{
    if ($csv === '') {
        return false;
    }

    $allowed = [];
    foreach (explode(',', $csv) as $gid) {
        $gid = (int)trim($gid);
        if ($gid > 0) {
            $allowed[] = $gid;
        }
    }

    if (!$allowed) {
        return false;
    }

    $userGroups = af_kb_get_user_groups();
    foreach ($userGroups as $gid) {
        if (in_array($gid, $allowed, true)) {
            return true;
        }
    }

    return false;
}

function af_kb_can_edit(): bool
{
    if (af_kb_is_admin()) {
        return true;
    }

    $csv = (string)af_kb_get_setting('af_kb_editor_groups', '');
    return af_kb_user_in_groups($csv);
}

function af_kb_can_manage_types(): bool
{
    if (af_kb_is_admin()) {
        return true;
    }

    $csv = (string)af_kb_get_setting('af_kb_types_manage_groups', '');
    return af_kb_user_in_groups($csv);
}

function af_kb_can_view(): bool
{
    if ((int)af_kb_get_setting('af_kb_public_catalog', 1) === 1) {
        return true;
    }

    return af_kb_can_edit() || af_kb_is_admin();
}

function af_kb_cat_can_manage(): bool
{
    if (af_kb_is_admin()) {
        return true;
    }

    $csv = (string)af_kb_get_setting('af_kb_manage_groups', '3,4');
    return af_kb_user_in_groups($csv);
}

function af_kb_categories_enabled(): bool
{
    return (int)af_kb_get_setting('af_kb_categories_enabled', 1) === 1;
}

function af_kb_categories_require_primary(): bool
{
    return (int)af_kb_get_setting('af_kb_categories_require_primary', 0) === 1;
}

function af_kb_cat_validate_key($key): bool
{
    $key = trim((string)$key);
    return $key !== '' && preg_match(AF_KB_CAT_KEY_PATTERN, $key) === 1;
}

function af_kb_cat_cache_key(string $type, bool $onlyActive): string
{
    return 'af_kb_cat_tree_' . md5($type . '|' . ($onlyActive ? '1' : '0'));
}

function af_kb_cat_clear_cache(string $type): void
{
    global $cache;
    if (!is_object($cache)) {
        return;
    }
    $cache->delete(af_kb_cat_cache_key($type, true));
    $cache->delete(af_kb_cat_cache_key($type, false));
}

function af_kb_cat_get_flat(string $type, bool $onlyActive = false): array
{
    global $db;

    if (!$db->table_exists('af_kb_categories') || $type === '') {
        return [];
    }

    $where = "type='" . $db->escape_string($type) . "'";
    if ($onlyActive) {
        $where .= ' AND active=1';
    }

    $list = [];
    $q = $db->simple_select('af_kb_categories', '*', $where, ['order_by' => 'parent_id, sortorder, cat_id', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($q)) {
        $list[(int)$row['cat_id']] = $row;
    }
    return $list;
}

function af_kb_cat_get_tree(string $type, bool $onlyActive = true): array
{
    global $cache;

    if ($type === '') {
        return [];
    }

    $cacheKey = af_kb_cat_cache_key($type, $onlyActive);
    if (is_object($cache)) {
        $cached = $cache->read($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $flat = af_kb_cat_get_flat($type, $onlyActive);
    $nodes = [];
    foreach ($flat as $catId => $row) {
        $row['cat_id'] = (int)$catId;
        $row['parent_id'] = (int)($row['parent_id'] ?? 0);
        $row['children'] = [];
        $nodes[$catId] = $row;
    }

    $tree = [];
    foreach ($nodes as $catId => $node) {
        $parentId = (int)$node['parent_id'];
        if ($parentId > 0 && isset($nodes[$parentId])) {
            $nodes[$parentId]['children'][] = &$nodes[$catId];
        } else {
            $tree[] = &$nodes[$catId];
        }
    }
    unset($node);

    if (is_object($cache)) {
        $cache->update($cacheKey, $tree);
    }

    return $tree;
}

function af_kb_cat_flatten_tree_with_level(array $nodes, int $level = 0): array
{
    $flat = [];
    foreach ($nodes as $node) {
        $node['level'] = $level;
        $children = (array)($node['children'] ?? []);
        $node['children'] = [];
        $flat[] = $node;
        if ($children) {
            $flat = array_merge($flat, af_kb_cat_flatten_tree_with_level($children, $level + 1));
        }
    }
    return $flat;
}

function af_kb_cat_create($type, $parent_id, $key, $title_ru, $title_en, $description_ru = '', $description_en = '', $sortorder = 0, $active = 1): int
{
    global $db;

    if (!af_kb_cat_validate_key($key) || trim((string)$type) === '') {
        return 0;
    }

    $db->insert_query('af_kb_categories', [
        'type' => $db->escape_string((string)$type),
        'parent_id' => (int)$parent_id,
        'key' => $db->escape_string((string)$key),
        'title_ru' => $db->escape_string((string)$title_ru),
        'title_en' => $db->escape_string((string)$title_en),
        'description_ru' => $db->escape_string((string)$description_ru),
        'description_en' => $db->escape_string((string)$description_en),
        'sortorder' => (int)$sortorder,
        'active' => (int)$active === 1 ? 1 : 0,
        'updated_at' => TIME_NOW,
    ]);

    af_kb_cat_clear_cache((string)$type);
    return (int)$db->insert_id();
}

function af_kb_cat_update($cat_id, array $data): array
{
    global $db;

    $catId = (int)$cat_id;
    if ($catId <= 0) {
        return ['ok' => false, 'error' => 'Category not found'];
    }

    $existing = $db->fetch_array($db->simple_select('af_kb_categories', '*', 'cat_id=' . $catId, ['limit' => 1]));
    if (!$existing) {
        return ['ok' => false, 'error' => 'Category not found'];
    }

    $targetParentId = (int)($data['parent_id'] ?? $existing['parent_id']);
    if ($targetParentId === $catId) {
        return ['ok' => false, 'error' => 'Invalid parent category'];
    }

    if ($targetParentId > 0) {
        $parentRow = $db->fetch_array($db->simple_select('af_kb_categories', 'cat_id,type', 'cat_id=' . $targetParentId, ['limit' => 1]));
        if (!$parentRow || (string)$parentRow['type'] !== (string)$existing['type']) {
            return ['ok' => false, 'error' => 'Invalid parent category'];
        }

        $flatCats = af_kb_cat_get_flat((string)$existing['type'], false);
        $descendants = af_kb_cat_collect_descendant_ids($catId, $flatCats);
        if (in_array($targetParentId, $descendants, true)) {
            return ['ok' => false, 'error' => 'Invalid parent category'];
        }
    }

    $update = [
        'parent_id' => $targetParentId,
        'title_ru' => $db->escape_string((string)($data['title_ru'] ?? $existing['title_ru'])),
        'title_en' => $db->escape_string((string)($data['title_en'] ?? $existing['title_en'])),
        'description_ru' => $db->escape_string((string)($data['description_ru'] ?? $existing['description_ru'])),
        'description_en' => $db->escape_string((string)($data['description_en'] ?? $existing['description_en'])),
        'sortorder' => (int)($data['sortorder'] ?? $existing['sortorder']),
        'active' => (int)($data['active'] ?? $existing['active']) === 1 ? 1 : 0,
        'updated_at' => TIME_NOW,
    ];
    if ($existing['type'] !== AF_KB_COMPETENCY_TYPE && isset($data['key']) && af_kb_cat_validate_key((string)$data['key'])) {
        $update['key'] = $db->escape_string((string)$data['key']);
    }

    $db->update_query('af_kb_categories', $update, 'cat_id=' . $catId);
    af_kb_cat_clear_cache((string)$existing['type']);
    return ['ok' => true];
}

function af_kb_cat_delete($cat_id): array
{
    global $db;

    $catId = (int)$cat_id;
    $row = $db->fetch_array($db->simple_select('af_kb_categories', '*', 'cat_id=' . $catId, ['limit' => 1]));
    if (!$row) {
        return ['ok' => false, 'error' => 'Category not found'];
    }

    $hasChild = (int)$db->fetch_field($db->simple_select('af_kb_categories', 'COUNT(*) AS cnt', 'parent_id=' . $catId), 'cnt') > 0;
    if ($hasChild) {
        return ['ok' => false, 'error' => 'Category has children'];
    }

    $hasEntries = (int)$db->fetch_field($db->simple_select('af_kb_entry_categories', 'COUNT(*) AS cnt', 'cat_id=' . $catId), 'cnt') > 0;
    if ($hasEntries) {
        return ['ok' => false, 'error' => 'Category in use'];
    }

    $db->delete_query('af_kb_categories', 'cat_id=' . $catId);
    af_kb_cat_clear_cache((string)$row['type']);
    return ['ok' => true];
}

function af_kb_cat_collect_descendant_ids(int $cat_id, array $flatCats): array
{
    $all = [$cat_id];
    $changed = true;
    while ($changed) {
        $changed = false;
        foreach ($flatCats as $row) {
            $id = (int)($row['cat_id'] ?? 0);
            $parent = (int)($row['parent_id'] ?? 0);
            if ($id > 0 && in_array($parent, $all, true) && !in_array($id, $all, true)) {
                $all[] = $id;
                $changed = true;
            }
        }
    }
    return $all;
}

function af_kb_entry_get_categories(int $entry_id): array
{
    global $db;

    $result = ['cat_ids' => [], 'primary' => 0];
    if ($entry_id <= 0 || !$db->table_exists('af_kb_entry_categories')) {
        return $result;
    }

    $q = $db->simple_select('af_kb_entry_categories', 'cat_id,is_primary', 'entry_id=' . $entry_id);
    while ($row = $db->fetch_array($q)) {
        $catId = (int)$row['cat_id'];
        $result['cat_ids'][] = $catId;
        if ((int)$row['is_primary'] === 1) {
            $result['primary'] = $catId;
        }
    }
    return $result;
}

function af_kb_entry_set_categories(int $entry_id, array $cat_ids, int $primary_cat_id = 0): array
{
    global $db;

    if ($entry_id <= 0 || !$db->table_exists('af_kb_entry_categories')) {
        return ['ok' => false, 'error' => 'Invalid entry id or categories table missing'];
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', 'id,type', 'id=' . $entry_id, ['limit' => 1]));
    if (!$entry) {
        return ['ok' => false, 'error' => 'Entry not found'];
    }

    $type = (string)$entry['type'];
    $valid = [];
    $postedCatIds = [];
    foreach ($cat_ids as $catId) {
        $catId = (int)$catId;
        if ($catId <= 0) {
            continue;
        }
        $postedCatIds[] = $catId;
        $cat = $db->fetch_array($db->simple_select('af_kb_categories', 'cat_id,type', 'cat_id=' . $catId, ['limit' => 1]));
        if ($cat && (string)$cat['type'] === $type) {
            $valid[] = $catId;
        }
    }

    $valid = array_values(array_unique($valid));
    $postedCatIds = array_values(array_unique($postedCatIds));

    if ($postedCatIds && count($postedCatIds) !== count($valid)) {
        return ['ok' => false, 'error' => 'One or more categories do not belong to entry type'];
    }

    if ($primary_cat_id > 0) {
        $primaryRow = $db->fetch_array($db->simple_select('af_kb_categories', 'cat_id,type', 'cat_id=' . $primary_cat_id, ['limit' => 1]));
        if (!$primaryRow || (string)$primaryRow['type'] !== $type) {
            return ['ok' => false, 'error' => 'Primary category does not belong to entry type'];
        }
        if (!in_array($primary_cat_id, $valid, true)) {
            $valid[] = $primary_cat_id;
        }
    }

    if ($type === AF_KB_COMPETENCY_TYPE && $primary_cat_id <= 0) {
        return ['ok'=>false, 'error'=>af_kb_competency_label('category_required')];
    }
    if (af_kb_categories_require_primary() && $primary_cat_id <= 0) {
        return ['ok' => false, 'error' => 'Primary category is required'];
    }

    $valid = array_values(array_unique(array_map('intval', $valid)));

    $db->delete_query('af_kb_entry_categories', 'entry_id=' . $entry_id);

    foreach ($valid as $catId) {
        $db->insert_query('af_kb_entry_categories', [
            'entry_id' => $entry_id,
            'cat_id' => (int)$catId,
            'is_primary' => ($primary_cat_id > 0 && (int)$catId === $primary_cat_id) ? 1 : 0,
        ]);
    }

    return ['ok' => true, 'cat_ids' => $valid, 'primary_cat_id' => $primary_cat_id];
}


function af_kb_is_staff_viewer(): bool
{
    global $mybb;

    return (int)($mybb->usergroup['cancp'] ?? 0) === 1
        || (int)($mybb->usergroup['canmodcp'] ?? 0) === 1;
}

/* -------------------- UTILITIES -------------------- */

function af_kb_is_ru(): bool
{
    global $lang;
    return isset($lang->language) && $lang->language === 'russian';
}

function af_kb_pick_text(array $row, string $field): string
{
    // Presentation alias only: keep the stored legacy key/title and all references.
    if ($field === 'title' && ($row['type'] ?? '') === 'arpg_element' && ($row['key'] ?? '') === 'wind') {
        return af_kb_is_ru() ? 'Воздух' : 'Air';
    }
    $suffix = af_kb_is_ru() ? '_ru' : '_en';
    $key = $field . $suffix;
    $value = (string)($row[$key] ?? '');
    if ($value === '') {
        $fallback = (string)($row[$field . '_ru'] ?? '');
        if ($fallback === '') {
            $fallback = (string)($row[$field . '_en'] ?? '');
        }
        return $fallback;
    }

    return $value;
}

function kb_entry_localize(array $row): array
{
    return [
        'title' => af_kb_pick_text($row, 'title'),
        'short' => af_kb_pick_text($row, 'short'),
        'body'  => af_kb_pick_text($row, 'body'),
    ];
}

/**
 * Рендерит полноценную страницу (режим B): один output_page().
 * $fullpageTplName — имя шаблона ПОЛНОЙ страницы (с <!DOCTYPE ... {$headerinclude}{$header}{$footer}).
 */
function af_kb_render_fullpage(string $innerHtml, string $fullpageTplName): void
{
    global $templates, $headerinclude, $header, $footer, $theme, $lang, $mybb;

    // ассеты
    if (function_exists('af_kb_ensure_header_bits')) {
        af_kb_ensure_header_bits();
    }

    // ВАЖНО: поддерживаем оба варианта шаблонов
    $kb_content = $innerHtml;
    $af_kb_content = $innerHtml;

    $page = '';
    $tpl = af_kb_get_template($fullpageTplName);
    if ($tpl === '') {
        $tpl = af_kb_get_template('knowledgebase_page');
    }

    eval("\$page = \"" . $tpl . "\";");
    output_page($page);
    exit;
}



function af_kb_sanitize_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    $url = str_replace(["\r", "\n", "\t"], '', $url);
    $url = preg_replace('/["\'()\\\\]/', '', $url);
    if ($url === null || $url === '') {
        return '';
    }

    $parts = parse_url($url);
    if ($parts === false) {
        return '';
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme !== '') {
        if (!in_array($scheme, ['http', 'https'], true)) {
            return '';
        }

        return $url;
    }

    if (strpos($url, '//') === 0) {
        return '';
    }

    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
        return '';
    }

    return $url;
}

function af_kb_sanitize_icon_class(string $class): string
{
    $class = trim($class);
    if ($class === '') {
        return '';
    }

    $class = preg_replace('/[^a-zA-Z0-9 _:-]/', '', $class);
    return $class ?? '';
}

function af_kb_build_icon_html(string $iconUrl, string $iconClass): string
{
    $url = af_kb_sanitize_url($iconUrl);
    if ($url !== '') {
        return '<img class="af-kb-icon-img" src="' . htmlspecialchars_uni($url) . '" alt="" loading="lazy" />';
    }

    $class = af_kb_sanitize_icon_class($iconClass);
    if ($class !== '') {
        return '<i class="' . htmlspecialchars_uni($class) . '"></i>';
    }

    return '';
}

function af_kb_build_bg_style(string $bgUrl): string
{
    $url = af_kb_sanitize_url($bgUrl);
    if ($url === '') {
        return '';
    }

    return "background-image:url('" . htmlspecialchars_uni($url) . "');";
}

function af_kb_build_body_bg_style(string $bgUrl): string
{
    $url = af_kb_sanitize_url($bgUrl);
    if ($url === '') {
        return '';
    }

    $escaped = htmlspecialchars_uni($url);

    // id + marker, чтобы не плодить дубликаты при повторных прогонках pre_output_page
    return '<style id="af-kb-body-bg-style">'
        . 'html,body{'
        . 'background-image:url(\'' . $escaped . '\') !important;'
        . 'background-repeat:no-repeat !important;'
        . 'background-position:center center !important;'
        . 'background-attachment:fixed !important;'
        . 'background-size:cover !important;'
        . '}'
        . '</style><!--af_kb_body_bg-->';
}

function af_kb_resolve_body_bg_for_request(): string
{
    global $mybb, $db;

    // фон нам нужен только на витрине KB (каталог/категория/запись)
    $action = (string)$mybb->get_input('action');
    if ($action !== 'kb') {
        return '';
    }

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    $key  = trim((string)$mybb->get_input('key'));

    if ($type === '') {
        // корневой каталог — фон не задаём
        return '';
    }

    // 1) фон типа (категории)
    $typeRow = $db->fetch_array(
        $db->simple_select(
            'af_kb_types',
            'bg_url',
            "type='".$db->escape_string($type)."'",
            ['limit' => 1]
        )
    );
    $typeBg = $typeRow ? (string)($typeRow['bg_url'] ?? '') : '';

    // если это страница категории (без key) — достаточно фона типа
    if ($key === '') {
        return $typeBg;
    }

    // 2) фон записи (meta_json ui.background_url → bg_url → fallback к типу)
    $entry = $db->fetch_array(
        $db->simple_select(
            'af_kb_entries',
            'meta_json,bg_url',
            "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'",
            ['limit' => 1]
        )
    );

    $entryBg = '';
    if ($entry) {
        $meta = json_decode((string)($entry['meta_json'] ?? ''), true);
        if (is_array($meta) && isset($meta['ui']) && is_array($meta['ui'])) {
            $entryBg = (string)($meta['ui']['background_url'] ?? '');
        }
        if ($entryBg === '') {
            $entryBg = (string)($entry['bg_url'] ?? '');
        }
    }

    if ($entryBg !== '') {
        return $entryBg;
    }

    return $typeBg;
}

function af_kb_build_tech_hint(string $text): string
{
    $text = preg_replace('/^\s*\[icon=[^\]]+\]\s*/i', '', $text) ?? $text;
    $text = trim(strip_tags($text));
    if ($text === '') {
        return '';
    }

    $text = preg_replace('/\r\n?/', "\n", $text);
    $lines = preg_split('/\n+/', $text);
    if (!is_array($lines)) {
        return $text;
    }

    $lines = array_slice($lines, 0, 3);
    $text = implode("\n", $lines);
    return trim($text);
}

function af_kb_strip_tech_icon_tag(string $text): string
{
    $text = preg_replace('/^\s*\[icon=[^\]]+\]\s*/i', '', $text);
    return $text ?? '';
}

function af_kb_build_tech_note_html(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $iconHtml = '';
    if (preg_match('/^\s*\[icon=([^\]]+)\]\s*/i', $text, $matches)) {
        $rawIcon = trim($matches[1]);
        $text = substr($text, strlen($matches[0]));
        $url = af_kb_sanitize_url($rawIcon);
        if ($url !== '' && (preg_match('~^https?://~i', $rawIcon) || strpos($rawIcon, '/') !== false || strpos($rawIcon, '.') !== false)) {
            $iconHtml = '<img class="af-kb-icon-img" src="' . htmlspecialchars_uni($url) . '" alt="" loading="lazy" />';
        } else {
            $class = af_kb_sanitize_icon_class($rawIcon);
            if ($class !== '') {
                $iconHtml = '<i class="' . htmlspecialchars_uni($class) . '"></i>';
            }
        }
    }

    $parsed = af_kb_parse_message(trim($text));
    if ($parsed === '') {
        return '';
    }

    if ($iconHtml !== '') {
        return '<span class="af-kb-tech-icon">' . $iconHtml . '</span><span class="af-kb-tech-text">' . $parsed . '</span>';
    }

    return $parsed;
}

function af_kb_sanitize_rendered_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // На всякий случай прибиваем скрипты/стили (даже если allow_html=0 в модалке)
    $html = preg_replace('~<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html) ?? $html;

    // Разрешаем набор тегов, которых требует MyBB MyCode (таблицы/спойлеры/цитаты/код)
    // ВАЖНО: оставляем style и onclick (они нужны MyBB-рендеру), но чистим href/src.
    $allowed = implode('', [
        '<b><strong><i><em><u><s><br><p>',
        '<ul><ol><li>',
        '<span><div>',
        '<a><img>',
        '<blockquote><code><pre>',
        '<hr>',
        '<table><caption><colgroup><col><thead><tbody><tfoot><tr><th><td>',
        '<details><summary>',
        '<input><button>',
        '<iframe>',
    ]);

    $html = strip_tags($html, $allowed);
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // Чистим href/src от мусора и потенциально опасных схем
    // (javascript:, data:, vbscript:, file: и т.п.)
    $html = preg_replace_callback(
        '/\s(href|src)\s*=\s*("|\')(.*?)\2/i',
        static function (array $m): string {
            $attr = strtolower($m[1]);
            $val = $m[3];

            $clean = af_kb_sanitize_url($val);

            // Дополнительно рубим data: и javascript: даже если sanitize_url вдруг пропустил относительное странное
            $lower = strtolower(trim($val));
            if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'data:') === 0 || strpos($lower, 'vbscript:') === 0) {
                return '';
            }

            if ($clean === '') {
                return '';
            }

            return ' ' . $attr . '="' . htmlspecialchars_uni($clean) . '"';
        },
        $html
    );

    $html = preg_replace_callback(
        '/\s(href|src)\s*=\s*([^\s>\'"]+)/i',
        static function (array $m): string {
            $attr = strtolower($m[1]);
            $val = $m[2];

            $clean = af_kb_sanitize_url($val);
            $lower = strtolower(trim($val));
            if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'data:') === 0 || strpos($lower, 'vbscript:') === 0) {
                return '';
            }

            if ($clean === '') {
                return '';
            }

            return ' ' . $attr . '="' . htmlspecialchars_uni($clean) . '"';
        },
        $html
    );

    return $html;
}

function af_kb_render_tech_note_details(string $label, string $text, bool $collapsible = true): string
{
    $html = af_kb_build_tech_note_html($text);
    if ($html === '') {
        return '';
    }

    $content = '<div class="af-kb-tech-note">' . $html . '</div>';
    return $collapsible
        ? '<details class="af-kb-tech"><summary>' . htmlspecialchars_uni($label) . '</summary>' . $content . '</details>'
        : '<section class="af-kb-technical-section"><h4 class="af-section-heading">' . htmlspecialchars_uni($label) . '</h4>' . $content . '</section>';
}

function af_kb_parse_message(string $message): string
{
    if ($message === '') {
        return '';
    }

    if (!class_exists('postParser')) {
        require_once MYBB_ROOT . 'inc/class_parser.php';
    }

    $parser = new postParser;
    $options = [
        'allow_html'         => 1,
        'allow_mycode'       => 1,
        'allow_basicmycode'  => 1,
        'allow_smilies'      => 1,
        'allow_imgcode'      => 1,
        'allow_videocode'    => 1,
        'allow_list'         => 1,
        'allow_alignmycode'  => 1,
        'allow_font'         => 1,
        'allow_color'        => 1,
        'allow_size'         => 1,
        'filter_badwords'    => 1,
        'nl2br'              => 1,
    ];

    return $parser->parse_message($message, $options);
}

function af_kb_parse_message_modal(string $message): string
{
    if ($message === '') {
        return '';
    }

    if (!class_exists('postParser')) {
        require_once MYBB_ROOT . 'inc/class_parser.php';
    }

    $parser = new postParser;

    // В модалке мы РАЗРЕШАЕМ HTML на этапе парсера,
    // но потом ЖЁСТКО режем всё санитайзером af_kb_sanitize_rendered_html().
    // Это решает: таблицы/сложный MyCode/встроенные разметки, которые иначе “ломались”.
    $options = [
        'allow_html'         => 1,

        'allow_mycode'       => 1,
        'allow_basicmycode'  => 1,
        'allow_smilies'      => 1,
        'allow_imgcode'      => 1,
        'allow_videocode'    => 1,
        'allow_list'         => 1,
        'allow_alignmycode'  => 1,
        'allow_font'         => 1,
        'allow_color'        => 1,
        'allow_size'         => 1,
        'filter_badwords'    => 1,
        'nl2br'              => 1,
    ];

    return $parser->parse_message($message, $options);
}

function af_kb_render_block(string $raw): string
{
    if ($raw === '') {
        return '';
    }

    // Нормальный путь: парсим + санитайзим
    if (function_exists('af_kb_parse_message_modal') && function_exists('af_kb_sanitize_rendered_html')) {
        $parsed = af_kb_parse_message_modal($raw);
        $safe = af_kb_sanitize_rendered_html($parsed);

        // а возвращаем безопасный текст (как раньше были “голые BB-коды”).
        if (trim($safe) !== '') {
            return $safe;
        }

        return nl2br(htmlspecialchars_uni($raw));
    }

    return nl2br(htmlspecialchars_uni($raw));
}

function af_kb_render_json_error(string $message, int $code = 403): void
{
    af_kb_send_json(['success' => false, 'error' => $message], $code);
}

function af_kb_send_json(array $payload, int $code = 200): void
{
    $GLOBALS['af_disable_pre_output'] = true;
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function af_kb_debug_entry_cats_log_path(): string
{
    return MYBB_ROOT . 'inc/plugins/advancedfunctionality/cache/af_kb_entry_cats_last_post.json';
}

function af_kb_debug_entry_cats_store_last_post(array $payload): void
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }

    @file_put_contents(af_kb_debug_entry_cats_log_path(), $json, LOCK_EX);
}

function af_kb_debug_entry_cats_read_last_post(): ?array
{
    $path = af_kb_debug_entry_cats_log_path();
    if (!is_file($path)) {
        return null;
    }

    $raw = (string)@file_get_contents($path);
    if ($raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function af_kb_validate_json(string $raw): bool
{
    if ($raw === '') {
        return true;
    }

    json_decode($raw, true);
    return json_last_error() === JSON_ERROR_NONE;
}

function af_kb_normalize_json(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '{}';
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return $raw;
    }

    return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function af_kb_decode_json(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return [];
    }

    return $decoded;
}


function af_kb_cleanup_meta_payload(array $meta): array
{
    // Ordinary edits are deliberately non-migrating.  Legacy and extension
    // keys may still have consumers outside the current schema-driven form.
    return $meta;
}

function af_kb_merge_meta_blocks_for_save(array $existingBlocks, array $parsedBlocks): array
{
    $existingByKey = [];
    foreach ($existingBlocks as $existingBlock) {
        if (!is_array($existingBlock)) {
            continue;
        }
        $blockKey = (string)($existingBlock['block_key'] ?? '');
        $existingByKey[$blockKey][] = $existingBlock;
    }

    $result = [];
    foreach ($parsedBlocks as $parsedBlock) {
        $blockKey = (string)($parsedBlock['block_key'] ?? '');
        $existingBlock = [];
        if (!empty($existingByKey[$blockKey])) {
            $existingBlock = array_shift($existingByKey[$blockKey]);
        }

        $blockData = af_kb_decode_json((string)($parsedBlock['data_json'] ?? '{}'));
        $mergedBlock = $existingBlock;
        $mergedBlock['block_key'] = $blockKey;
        $mergedBlock['level'] = (int)($blockData['level'] ?? $existingBlock['level'] ?? 0);
        $mergedBlock['title'] = array_replace(
            is_array($existingBlock['title'] ?? null) ? $existingBlock['title'] : [],
            [
                'ru' => (string)($parsedBlock['title_ru'] ?? ''),
                'en' => (string)($parsedBlock['title_en'] ?? ''),
            ]
        );
        $mergedBlock['effects'] = isset($blockData['effects']) && is_array($blockData['effects']) ? $blockData['effects'] : [];
        $mergedBlock['data'] = $blockData;
        $result[] = $mergedBlock;
    }

    return $result;
}

function af_kb_is_empty_json(string $raw): bool
{
    $raw = trim($raw);
    if ($raw === '') {
        return true;
    }

    return in_array($raw, ['{}', '[]'], true);
}

function af_kb_is_technical_block(array $block): bool
{
    $blockKey = strtolower(trim((string)($block['block_key'] ?? '')));
    if ($blockKey === 'data' || $blockKey === 'rules' || $blockKey === 'tech' || $blockKey === 'tech_hint' || $blockKey === 'meta_json' || strpos($blockKey, 'meta') === 0) {
        return true;
    }

    $dataJson = trim((string)($block['data_json'] ?? ''));
    if ($dataJson === '') {
        return false;
    }
    $decoded = json_decode($dataJson, true);
    if (!is_array($decoded)) {
        return false;
    }

    return !empty($decoded['is_technical']) || (($decoded['visibility'] ?? '') === 'technical');
}


function af_kb_item_get_humanity_cost(array $entry): float
{
    $rules = kb_parse_rules($entry);
    $item = (array)($rules['item'] ?? []);
    $augmentation = (array)($item['augmentation'] ?? []);
    if (isset($augmentation['humanity_cost_percent'])) {
        return max(0.0, min(100.0, (float)$augmentation['humanity_cost_percent']));
    }
    $cyberware = (array)($item['cyberware'] ?? []);
    if (isset($cyberware['humanity_cost_percent'])) {
        return max(0.0, min(100.0, (float)$cyberware['humanity_cost_percent']));
    }
    if (isset($entry['humanity_cost'])) {
        return max(0.0, (float)$entry['humanity_cost']);
    }
    return 0.0;
}

function kb_item_get_humanity_cost(array $entry): float
{
    return af_kb_item_get_humanity_cost($entry);
}

function af_kb_normalize_rules_json(string $raw): string
{
    $decoded = af_kb_decode_json($raw);
    if (!$decoded) {
        return '{}';
    }

    if (is_array($decoded)) {
        $mechanic = trim((string)($decoded['mechanic'] ?? ''));
        $hasArpgEnvelope = (isset($decoded['rules']) && is_array($decoded['rules'] ?? null))
            || (isset($decoded['entity_kind']) && isset($decoded['data_json']) && is_array($decoded['data_json'] ?? null));
        if ($mechanic === 'arpg' || $hasArpgEnvelope) {
            return (string)(json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
        }
    }

    $schema = trim((string)($decoded['schema'] ?? ''));
    $typeProfile = trim((string)($decoded['type_profile'] ?? ''));
    $isItem = (
        $schema === 'af_kb.item.v2'
        || $typeProfile === 'item'
        || (isset($decoded['item']) && is_array($decoded['item']))
    );

    if ($isItem) {
        $decoded = af_kb_normalize_item_rules_payload($decoded);
        if (!isset($decoded['item']) || !is_array($decoded['item'])) {
            $decoded['item'] = [];
        }

        return (string)json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    foreach (['choices', 'traits', 'grants'] as $arrayKey) {
        if (!isset($decoded[$arrayKey]) || !is_array($decoded[$arrayKey])) {
            $decoded[$arrayKey] = [];
        }
    }

    return (string)json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function af_kb_validate_rules_json_by_type_dnd(string $type, string $normalizedJson, array &$errors): string
{
    $rulesData = af_kb_decode_json($normalizedJson);
    if (!is_array($rulesData)) {
        $rulesData = [];
    }

    $isArpgCharacter = $type === 'character' && af_kb_is_arpg_character_payload($rulesData);
    $typeSchema = af_kb_get_type_schema($type, $isArpgCharacter ? 'arpg' : 'dnd');
    $rulesEnabled = !empty($typeSchema['rules_enabled']);

    if (!$rulesEnabled) {
        return json_encode($rulesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    $isItem = ($type === 'item');

    $expectedSchema = $isArpgCharacter
        ? AF_KB_CHARACTER_SCHEMA
        : trim((string)($typeSchema['rules_schema'] ?? ($isItem ? 'af_kb.item.v2' : AF_KB_RULES_SCHEMA)));
    if ($expectedSchema === '') {
        $expectedSchema = $isItem ? 'af_kb.item.v2' : AF_KB_RULES_SCHEMA;
    }

    $defaults = (array)($typeSchema['defaults'] ?? []);

    if ($isItem) {
        $rulesData = af_kb_normalize_item_rules_payload($rulesData);
        $defaults = af_kb_normalize_item_rules_payload($defaults);
    }

    $shouldMergeDefaults = !in_array($type, ['class', 'theme'], true);
    if ($shouldMergeDefaults) {
        $rulesData = array_replace_recursive($defaults, $rulesData);
    }

    $rulesData['schema'] = $expectedSchema;
    $rulesData['type_profile'] = $type;
    if (!isset($rulesData['version']) || (string)$rulesData['version'] === '') {
        $rulesData['version'] = '1.0';
    }

    if (!$isItem && !$isArpgCharacter) {
        foreach (['traits', 'grants', 'choices'] as $k) {
            if (!isset($rulesData[$k]) || !is_array($rulesData[$k])) {
                $rulesData[$k] = [];
            }
        }
    }

    if (in_array($type, ['skill', 'knowledge'], true)) {
        $rulesData['skill'] = af_kb_normalize_skill_payload((array)($rulesData['skill'] ?? []));
    }

    if ($isItem) {
        $rulesData = af_kb_normalize_item_rules_payload($rulesData);
        if (!isset($rulesData['item']) || !is_array($rulesData['item'])) {
            $rulesData['item'] = [];
        }
        $rulesData = af_kb_validate_item_slot_requirements($rulesData, $errors);
    }

    $requiredKeys = (array)($typeSchema['rules_required_keys'] ?? []);
    if ($isArpgCharacter) {
        unset($rulesData['character_stats']);
        if (isset($defaults['character_stats'])) {
            unset($defaults['character_stats']);
        }
        $requiredKeys = array_values(array_filter($requiredKeys, static function ($key): bool {
            return trim((string)$key) !== 'character_stats';
        }));
    }
    $needsEffects = in_array('effects', $requiredKeys, true) || array_key_exists('effects', $defaults);
    if ($needsEffects && (!isset($rulesData['effects']) || !is_array($rulesData['effects']))) {
        $rulesData['effects'] = [];
    }

    foreach ($requiredKeys as $requiredKey) {
        $rk = (string)$requiredKey;
        if (!$shouldMergeDefaults && in_array($rk, ['fixed', 'grants', 'choices', 'progression'], true)) {
            continue;
        }
        if (!array_key_exists($rk, $rulesData)) {
            $errors[] = 'Required data field missing: ' . $rk;
        }
    }

    if (!$isItem && !$isArpgCharacter) {
        $rulesData['traits'] = af_kb_normalize_traits_json($rulesData['traits'], $errors);
        $rulesData['grants'] = af_kb_normalize_grants_json($rulesData['grants'], $errors);
    }

    return json_encode($rulesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
}

function af_kb_validate_rules_json_by_type_arpg(string $type, string $normalizedJson, array &$errors): string
{
    if ($type === AF_KB_COMPETENCY_TYPE) {
        if (!is_object(json_decode($normalizedJson))) {
            $errors[] = af_kb_competency_label('competency_rules_invalid');
            return $normalizedJson;
        }
        $payload = af_kb_validate_competency_payload(af_kb_decode_json($normalizedJson), $errors);
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if ($type === AF_KB_SPECIALIZATION_TYPE) {
        if (!is_object(json_decode($normalizedJson))) {
            $errors[] = af_kb_specialization_label('rules_invalid');
            return $normalizedJson;
        }
        $payload = af_kb_specialization_payload(af_kb_decode_json($normalizedJson), $errors);
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    // Explicit editor selections are resolved on the server before validation.
    $unprojected = af_kb_decode_json($normalizedJson);
    if (is_array($unprojected)) {
        if (is_array($unprojected['rules'] ?? null)) $unprojected['rules'] = af_kb_arpg_prepare_editor_refs($unprojected['rules'], $errors);
        else $unprojected = af_kb_arpg_prepare_editor_refs($unprojected, $errors);
        $normalizedJson = json_encode($unprojected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if (is_array($unprojected)) {
        $leaf = af_kb_arpg_extract_rules_leaf($unprojected);
        af_kb_arpg_validate_math_fields($leaf, $errors);
        af_kb_arpg_validate_element_fields($leaf, $errors);
        $errors = array_merge($errors, af_kb_arpg_public_mechanics_errors($leaf));
    }
    // The public character route predates ARPG envelopes and is consumed by
    // CharacterSheets in this shape. Keep it lossless while dispatching it
    // through the ARPG mechanic profile.
    if ($type === 'character') {
        $decoded = af_kb_decode_json($normalizedJson);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        if (array_key_exists('character_accuracy', (array)($decoded['character_stats'] ?? []))) {
            $accuracy = $decoded['character_stats']['character_accuracy'];
            if (!is_numeric($accuracy) || !is_finite((float)$accuracy) || (float)$accuracy < 0) {
                $errors[] = 'Accuracy must be a finite non-negative number: character_stats.character_accuracy';
            }
        }
        $profile = is_array($decoded['character_profile'] ?? null) ? $decoded['character_profile'] : [];
        $origin = trim((string)($profile['character_origin'] ?? ''));
        $variant = trim((string)($profile['character_origin_variant'] ?? ''));
        if ($variant !== '') {
            $parent = af_kb_get_origin_parent_for_variant($variant, false);
            $parentKey = trim((string)(($parent['origin'] ?? [])['key'] ?? ''));
            if ($origin === '' || $parentKey === '' || $parentKey !== $origin) {
                $errors[] = 'Selected origin variant does not belong to the selected origin.';
            }
        }
        $decoded['character_meta'] = is_array($decoded['character_meta'] ?? null) ? $decoded['character_meta'] : [];
        $decoded['character_meta']['mechanic'] = 'arpg';
        $normalized = af_kb_validate_rules_json_by_type_dnd(
            $type,
            json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            $errors
        );
        $character = af_kb_decode_json($normalized);
        // Preserve explicit ARPG fields lost by the older character projection.
        // Never synthesize a legacy value or resolve an alias conflict here.
        af_kb_arpg_validate_status_fields($decoded, $errors);
        if (is_array($character)) {
            foreach (['character_status_resist','character_status_resistance'] as $field) {
                if (array_key_exists($field, (array)($decoded['character_stats'] ?? []))) $character['character_stats'][$field] = $decoded['character_stats'][$field];
            }
            $normalized = json_encode($character, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        }
        if (is_array($character) && array_key_exists('character_accuracy', (array)($decoded['character_stats'] ?? []))) {
            $character['character_stats']['character_accuracy'] = $decoded['character_stats']['character_accuracy'];
            $normalized = json_encode($character, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        }
        if (!is_array($character)
            || ($character['schema'] ?? '') !== AF_KB_CHARACTER_SCHEMA
            || ($character['type_profile'] ?? '') !== 'character'
            || !is_array($character['character_profile'] ?? null)
            || !is_array($character['character_abilities'] ?? null)
            || !is_array($character['character_links'] ?? null)
            || !is_array($character['character_meta'] ?? null)
            || ($character['character_meta']['mechanic'] ?? '') !== 'arpg'
        ) {
            $errors[] = 'Character JSON must conform to ' . AF_KB_CHARACTER_SCHEMA . '.';
        }
        return $normalized;
    }

    $rulesData = af_kb_decode_json($normalizedJson);
    if (!is_array($rulesData)) {
        $rulesData = [];
    }

    $typeDef = af_kb_arpg_type_definition($type);
    if (empty($typeDef)) {
        $errors[] = 'ARPG rules are not configured for type "' . $type . '".';
        return json_encode($rulesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    $rulesData = af_kb_arpg_migrate_legacy_payload($type, $rulesData);

    $defaults = af_kb_arpg_envelope_defaults($type);
    $defaults['rules'] = array_replace_recursive((array)($defaults['rules'] ?? []), af_kb_default_type_profile_payload_arpg($type));
    if ($type === 'arpg_bestiary') $defaults['rules']['combat_stats'] = [];
    $rulesData = array_replace_recursive($defaults, $rulesData);

    $isService = !empty($typeDef['service']);
    $rulesData['schema'] = AF_KB_ARPG_META_SCHEMA;
    $rulesData['mechanic'] = 'arpg';
    $rulesData['rules']['schema'] = AF_KB_ARPG_RULES_SCHEMA;
    $rulesData['rules']['type_profile'] = $isService ? 'service_mechanics' : (string)($typeDef['entity_kind'] ?? '');
    if (trim((string)($rulesData['rules']['version'] ?? '')) === '') {
        $rulesData['rules']['version'] = '1.0';
    }

    $validationErrors = [];
    $rulesData = af_kb_validate_arpg_entry_by_type($type, $rulesData, $validationErrors);
    if (!empty($validationErrors)) {
        $errors = array_merge($errors, $validationErrors);
    }

    return json_encode($rulesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
}

function af_kb_arpg_legacy_type_map(): array
{
    return [
        'arpg_ability_active' => ['new_type' => 'arpg_ability', 'service_kind' => '', 'forced_rule_type' => 'active'],
        'arpg_ability_passive' => ['new_type' => 'arpg_ability', 'service_kind' => '', 'forced_rule_type' => 'passive'],
        'arpg_modifier' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'modifier_template'],
        'arpg_status' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'status_def'],
        'arpg_resource' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'resource_def'],
        'arpg_mechanic_profile' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'mechanic_profile'],
        'arpg_resource_def' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'resource_def'],
        'arpg_status_def' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'status_def'],
        'arpg_modifier_template' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'modifier_template'],
        'arpg_formula_def' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'formula_def'],
        'arpg_trigger_template' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'trigger_template'],
        'arpg_condition_template' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'condition_template'],
        'arpg_scaling_table' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'scaling_table'],
        'arpg_combat_template' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'combat_template'],
        'arpg_snippet' => ['new_type' => 'arpg_mechanics', 'service_kind' => 'snippet'],
    ];
}

function af_kb_arpg_migrate_legacy_payload(string $type, array $payload): array
{
    $typeDef = af_kb_arpg_type_definition($type);
    $typeProfile = (string)($typeDef['entity_kind'] ?? '');
    $isService = !empty($typeDef['service']);

    $canonicalRules = isset($payload['rules']) && is_array($payload['rules']) ? (array)$payload['rules'] : [];
    $legacyMeta = isset($payload['meta']) && is_array($payload['meta']) ? (array)$payload['meta'] : [];
    $legacyMetaRules = isset($legacyMeta['rules']) && is_array($legacyMeta['rules']) ? (array)$legacyMeta['rules'] : [];
    $legacyDataRoot = isset($payload['data_json']) && is_array($payload['data_json']) ? (array)$payload['data_json'] : [];
    $legacyData = $legacyDataRoot !== []
        ? (array)($legacyDataRoot['data'] ?? $legacyDataRoot['rules'] ?? $legacyDataRoot)
        : [];

    $canonicalRuleKeys = array_values(array_diff(array_keys($canonicalRules), ['schema', 'type_profile', 'version']));
    $hasMeaningfulCanonicalRules = !empty($canonicalRuleKeys);

    // Важный кейс:
    // legacy envelope уже содержит schema/mechanic/entity_kind/data_json,
    // но ещё НЕ содержит нормальный canonical rules object.
    $shouldUseLegacyEnvelope = $legacyDataRoot !== [] && !$hasMeaningfulCanonicalRules;

    if ($shouldUseLegacyEnvelope) {
        $legacyUi = [];
        if (isset($payload['ui']) && is_array($payload['ui'])) {
            $legacyUi = (array)$payload['ui'];
        } elseif (isset($legacyMeta['ui']) && is_array($legacyMeta['ui'])) {
            $legacyUi = (array)$legacyMeta['ui'];
        }

        $legacyBlocks = [];
        if (isset($payload['blocks']) && is_array($payload['blocks'])) {
            $legacyBlocks = array_values((array)$payload['blocks']);
        } elseif (isset($legacyDataRoot['blocks']) && is_array($legacyDataRoot['blocks'])) {
            $legacyBlocks = array_values((array)$legacyDataRoot['blocks']);
        } elseif (isset($legacyMeta['blocks']) && is_array($legacyMeta['blocks'])) {
            $legacyBlocks = array_values((array)$legacyMeta['blocks']);
        }

        $payload = [
            'schema' => AF_KB_ARPG_META_SCHEMA,
            'mechanic' => 'arpg',
            'tags' => array_values((array)($payload['tags'] ?? $legacyMeta['tags'] ?? [])),
            'ui' => [
                'icon_class' => (string)($legacyUi['icon_class'] ?? $legacyUi['icon'] ?? ''),
                'icon_url' => (string)($legacyUi['icon_url'] ?? ''),
                'background_url' => (string)($legacyUi['background_url'] ?? ''),
                'background_tab_url' => (string)($legacyUi['background_tab_url'] ?? ''),
            ],
            'blocks' => $legacyBlocks,
            'rules' => array_replace_recursive(
                [
                    'schema' => AF_KB_ARPG_RULES_SCHEMA,
                    'type_profile' => $typeProfile,
                    'version' => (string)($legacyMetaRules['version'] ?? $payload['version'] ?? '1.0'),
                ],
                $legacyMetaRules,
                $canonicalRules,
                $legacyData
            ),
        ];
    } elseif (
        empty($canonicalRules)
        && (
            !isset($payload['schema'])
            || isset($payload['type_profile'])
            || isset($payload['mechanics'])
            || isset($payload['classification'])
            || isset($payload['data'])
        )
    ) {
        // Старый flat payload без canonical envelope.
        $legacyUi = [];
        if (isset($payload['ui']) && is_array($payload['ui'])) {
            $legacyUi = (array)$payload['ui'];
        } elseif (isset($payload['meta']['ui']) && is_array($payload['meta']['ui'])) {
            $legacyUi = (array)$payload['meta']['ui'];
        }

        $legacyBlocks = [];
        if (isset($payload['blocks']) && is_array($payload['blocks'])) {
            $legacyBlocks = array_values((array)$payload['blocks']);
        } elseif (isset($payload['data_json']['blocks']) && is_array($payload['data_json']['blocks'])) {
            $legacyBlocks = array_values((array)$payload['data_json']['blocks']);
        }

        $legacyRules = (array)($payload['data'] ?? $payload['mechanics'] ?? $payload['classification'] ?? []);
        $payload = [
            'schema' => AF_KB_ARPG_META_SCHEMA,
            'mechanic' => 'arpg',
            'tags' => array_values((array)($payload['tags'] ?? [])),
            'ui' => [
                'icon_class' => (string)($legacyUi['icon_class'] ?? $legacyUi['icon'] ?? ''),
                'icon_url' => (string)($legacyUi['icon_url'] ?? ''),
                'background_url' => (string)($legacyUi['background_url'] ?? ''),
                'background_tab_url' => (string)($legacyUi['background_tab_url'] ?? ''),
            ],
            'blocks' => $legacyBlocks,
            'rules' => array_replace_recursive(
                [
                    'schema' => AF_KB_ARPG_RULES_SCHEMA,
                    'type_profile' => $typeProfile,
                    'version' => '1.0',
                ],
                $payload,
                $legacyRules
            ),
        ];
    }

    if (!isset($payload['rules']) || !is_array($payload['rules'])) {
        $payload['rules'] = [];
    }
    if (!isset($payload['blocks']) || !is_array($payload['blocks'])) {
        $payload['blocks'] = [];
    }
    if (!isset($payload['ui']) || !is_array($payload['ui'])) {
        $payload['ui'] = [];
    }

    $payload['blocks'] = array_values(array_filter((array)$payload['blocks'], static fn($block) => is_array($block)));
    $payload['rules'] = af_kb_arpg_migrate_legacy_rules_contract($type, (array)$payload['rules']);

    if (trim((string)($payload['rules']['schema'] ?? '')) === '') {
        $payload['rules']['schema'] = AF_KB_ARPG_RULES_SCHEMA;
    }

    if ($isService) {
        $payload['rules']['type_profile'] = 'service_mechanics';
        if (trim((string)($payload['rules']['service_kind'] ?? '')) === '') {
            $payload['rules']['service_kind'] = 'mechanic_profile';
        }
    } else {
        $payload['rules']['type_profile'] = $typeProfile;
    }

    return $payload;
}

function af_kb_arpg_pick_first(array $source, array $keys, $fallback = null)
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $source)) {
            continue;
        }
        $value = $source[$key];
        if ($value === null) {
            continue;
        }
        if (is_string($value) && trim($value) === '') {
            continue;
        }
        return $value;
    }

    return $fallback;
}

function af_kb_arpg_pick_array(array $source, array $keys): array
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $source)) {
            continue;
        }
        if (is_array($source[$key])) {
            return array_values((array)$source[$key]);
        }
    }

    return [];
}

function af_kb_arpg_migrate_legacy_rules_contract(string $type, array $rules): array
{
    if ($type === 'arpg_origin') {
        $rules['hp_base'] = af_kb_arpg_pick_first($rules, ['hp_base', 'base_hp'], $rules['hp_base'] ?? null);
        $rules['defense_base'] = af_kb_arpg_pick_first($rules, ['defense_base', 'base_defense'], $rules['defense_base'] ?? null);
        $rules['attack_power_base'] = af_kb_arpg_pick_first($rules, ['attack_power_base', 'base_damage'], $rules['attack_power_base'] ?? null);
        unset($rules['base_hp'], $rules['base_defense'], $rules['base_damage']);
    } elseif ($type === 'arpg_archetype') {
        $rules['hp_base'] = af_kb_arpg_pick_first($rules, ['hp_base', 'base_hp'], $rules['hp_base'] ?? null);
        $rules['defense_base'] = af_kb_arpg_pick_first($rules, ['defense_base', 'base_defense'], $rules['defense_base'] ?? null);
        $rules['attack_power_base'] = af_kb_arpg_pick_first($rules, ['attack_power_base', 'base_damage'], $rules['attack_power_base'] ?? null);
    } elseif ($type === 'arpg_ability') {
        $rules['type'] = (string)af_kb_arpg_pick_first($rules, ['type', 'ability_type', 'activation_type', 'cast_kind', 'kind'], '');
        $rules['subtype'] = (string)af_kb_arpg_pick_first($rules, ['subtype', 'ability_subtype'], (string)($rules['subtype'] ?? ''));
        $rules['slot'] = (string)af_kb_arpg_pick_first($rules, ['slot', 'ability_slot'], (string)($rules['slot'] ?? ''));
        $rules['damage_type'] = (string)af_kb_arpg_pick_first($rules, ['damage_type', 'element', 'damage_kind'], (string)($rules['damage_type'] ?? ''));
        $rules['targeting'] = (string)af_kb_arpg_pick_first($rules, ['targeting', 'target_type', 'target'], (string)($rules['targeting'] ?? ''));
        foreach (['range', 'cast_time', 'cooldown', 'duration', 'max_charges', 'level_cap'] as $numericKey) {
            $rules[$numericKey] = af_kb_arpg_pick_first($rules, [$numericKey, 'ability_' . $numericKey], $rules[$numericKey] ?? null);
        }
        $rules['resources'] = af_kb_arpg_pick_array($rules, ['resources', 'resource_costs', 'costs']);
        $rules['effects'] = af_kb_arpg_pick_array($rules, ['effects', 'ability_effects']);
        $rules['modifiers'] = af_kb_arpg_pick_array($rules, ['modifiers', 'buffs']);
        $rules['triggers'] = af_kb_arpg_pick_array($rules, ['triggers', 'proc_triggers']);
        $rules['conditions'] = af_kb_arpg_pick_array($rules, ['conditions', 'requirements']);
        $rules['stacking'] = af_kb_arpg_pick_array($rules, ['stacking', 'stacks']);
        $rules['upgrade_requirements'] = af_kb_arpg_pick_array($rules, ['upgrade_requirements', 'upgrades', 'progression']);
    } elseif ($type === 'arpg_talent') {
        $rules['tree'] = (string)af_kb_arpg_pick_first($rules, ['tree', 'talent_tree', 'branch'], (string)($rules['tree'] ?? ''));
        $rules['tier'] = af_kb_arpg_pick_first($rules, ['tier', 'row'], $rules['tier'] ?? null);
        $rules['rank'] = (string)af_kb_arpg_pick_first($rules, ['rank', 'rarity'], (string)($rules['rank'] ?? ''));
        $rules['slot_type'] = (string)af_kb_arpg_pick_first($rules, ['slot_type', 'slot', 'talent_slot'], (string)($rules['slot_type'] ?? ''));
        $rules['node_label'] = (string)af_kb_arpg_pick_first($rules, ['node_label', 'label', 'title'], (string)($rules['node_label'] ?? ''));
        $rules['rank_weight'] = af_kb_arpg_pick_first($rules, ['rank_weight', 'weight'], $rules['rank_weight'] ?? null);
        $rules['socket_cost'] = af_kb_arpg_pick_first($rules, ['socket_cost', 'cost', 'point_cost'], $rules['socket_cost'] ?? null);
        $rules['effects'] = af_kb_arpg_pick_array($rules, ['effects']);
        $rules['passive_effects'] = af_kb_arpg_pick_array($rules, ['passive_effects', 'passives']);
        $rules['modifiers'] = af_kb_arpg_pick_array($rules, ['modifiers']);
        $rules['grants'] = af_kb_arpg_pick_array($rules, ['grants', 'grant_refs']);
        $rules['requirements'] = af_kb_arpg_pick_array($rules, ['requirements', 'prerequisites']);
        $rules['mutual_exclusives'] = af_kb_arpg_pick_array($rules, ['mutual_exclusives', 'exclusive_with']);
    } elseif ($type === 'arpg_item') {
        $item = (array)($rules['item'] ?? []);
        $levelRange = (array)($item['level_range'] ?? $rules['level_range'] ?? []);

        $rules['item_kind'] = (string)af_kb_arpg_pick_first(
            $rules,
            ['item_kind', 'kind', 'item_type'],
            (string)af_kb_arpg_pick_first($item, ['item_kind', 'kind', 'item_type'], (string)($rules['item_kind'] ?? ''))
        );
        $rules['equip_slot'] = (string)af_kb_arpg_pick_first(
            $rules,
            ['equip_slot', 'slot', 'equipment_slot'],
            (string)af_kb_arpg_pick_first($item, ['equip_slot', 'slot', 'equipment_slot'], (string)($rules['equip_slot'] ?? ''))
        );
        $rules['rarity'] = (string)af_kb_arpg_pick_first(
            $rules,
            ['rarity', 'rank'],
            (string)af_kb_arpg_pick_first($item, ['rarity', 'rank'], (string)($rules['rarity'] ?? ''))
        );
        $rules['subtype'] = (string)af_kb_arpg_pick_first(
            $rules,
            ['subtype', 'item_subtype'],
            (string)af_kb_arpg_pick_first($item, ['subtype', 'item_subtype'], (string)($rules['subtype'] ?? ''))
        );
        $rules['progression_stage'] = (string)af_kb_arpg_pick_first(
            $rules,
            ['progression_stage', 'stage'],
            (string)af_kb_arpg_pick_first($item, ['progression_stage', 'stage'], (string)($rules['progression_stage'] ?? ''))
        );

        $rules['level_min'] = af_kb_arpg_pick_first(
            $rules,
            ['level_min'],
            af_kb_arpg_pick_first($levelRange, ['min', 'level_min'], $rules['level_min'] ?? null)
        );
        $rules['level_max'] = af_kb_arpg_pick_first(
            $rules,
            ['level_max'],
            af_kb_arpg_pick_first($levelRange, ['max', 'level_max'], $rules['level_max'] ?? null)
        );

        foreach (['level_cap', 'base_damage', 'attack_speed', 'range', 'crit_bonus', 'base_defense', 'stack_max', 'use_cooldown'] as $numericKey) {
            $rules[$numericKey] = af_kb_arpg_pick_first(
                $rules,
                [$numericKey],
                af_kb_arpg_pick_first($item, [$numericKey], $rules[$numericKey] ?? null)
            );
        }

        $rules['weapon_class'] = (string)af_kb_arpg_pick_first($rules, ['weapon_class'], (string)af_kb_arpg_pick_first($item, ['weapon_class'], (string)($rules['weapon_class'] ?? '')));
        $rules['damage_type'] = (string)af_kb_arpg_pick_first($rules, ['damage_type'], (string)af_kb_arpg_pick_first($item, ['damage_type'], (string)($rules['damage_type'] ?? '')));
        $rules['armor_class'] = (string)af_kb_arpg_pick_first($rules, ['armor_class'], (string)af_kb_arpg_pick_first($item, ['armor_class'], (string)($rules['armor_class'] ?? '')));
        $rules['resist_profile_text'] = (string)af_kb_arpg_pick_first($rules, ['resist_profile_text'], (string)af_kb_arpg_pick_first($item, ['resist_profile_text'], (string)($rules['resist_profile_text'] ?? '')));
        $rules['accessory_role'] = (string)af_kb_arpg_pick_first($rules, ['accessory_role'], (string)af_kb_arpg_pick_first($item, ['accessory_role'], (string)($rules['accessory_role'] ?? '')));
        $rules['passive_focus_text'] = (string)af_kb_arpg_pick_first($rules, ['passive_focus_text'], (string)af_kb_arpg_pick_first($item, ['passive_focus_text'], (string)($rules['passive_focus_text'] ?? '')));
        $rules['artifact_set_text'] = (string)af_kb_arpg_pick_first($rules, ['artifact_set_text'], (string)af_kb_arpg_pick_first($item, ['artifact_set_text'], (string)($rules['artifact_set_text'] ?? '')));
        $rules['use_kind'] = (string)af_kb_arpg_pick_first($rules, ['use_kind'], (string)af_kb_arpg_pick_first($item, ['use_kind'], (string)($rules['use_kind'] ?? '')));
        $rules['material_grade'] = (string)af_kb_arpg_pick_first($rules, ['material_grade'], (string)af_kb_arpg_pick_first($item, ['material_grade'], (string)($rules['material_grade'] ?? '')));
        $rules['material_usage_text'] = (string)af_kb_arpg_pick_first($rules, ['material_usage_text'], (string)af_kb_arpg_pick_first($item, ['material_usage_text'], (string)($rules['material_usage_text'] ?? '')));
        $rules['quest_usage_text'] = (string)af_kb_arpg_pick_first($rules, ['quest_usage_text'], (string)af_kb_arpg_pick_first($item, ['quest_usage_text'], (string)($rules['quest_usage_text'] ?? '')));

        $rules['base_stats'] = af_kb_arpg_pick_array($rules, ['base_stats', 'stats']);
        if ($rules['base_stats'] === [] && isset($item['base_stats']) && is_array($item['base_stats'])) {
            $rules['base_stats'] = array_values((array)$item['base_stats']);
        }

        foreach (['modifiers', 'effects', 'passive_effects', 'triggers', 'grants', 'upgrade_steps'] as $arrayKey) {
            $rules[$arrayKey] = af_kb_arpg_pick_array($rules, [$arrayKey]);
            if ($rules[$arrayKey] === [] && isset($item[$arrayKey]) && is_array($item[$arrayKey])) {
                $rules[$arrayKey] = array_values((array)$item[$arrayKey]);
            }
        }
    } elseif ($type === 'arpg_bestiary') {
        $rules['family'] = (string)af_kb_arpg_pick_first($rules, ['family', 'species_family', 'creature_family'], (string)($rules['family'] ?? ''));
        $rules['archetype'] = (string)af_kb_arpg_pick_first($rules, ['archetype', 'creature_archetype'], (string)($rules['archetype'] ?? ''));
        $rules['faction'] = (string)af_kb_arpg_pick_first($rules, ['faction', 'faction_key'], (string)($rules['faction'] ?? ''));
        $rules['rank'] = (string)af_kb_arpg_pick_first($rules, ['rank', 'monster_rank'], (string)($rules['rank'] ?? ''));
        $rules['threat_tier'] = af_kb_arpg_pick_first($rules, ['threat_tier', 'threat', 'danger_tier'], $rules['threat_tier'] ?? null);
        $rules['level'] = af_kb_arpg_pick_first($rules, ['level', 'monster_level'], $rules['level'] ?? null);

        $legacyCombat = (array)af_kb_arpg_pick_first($rules, ['combat_stats', 'stats', 'combat'], []);
        // Keep aliases and missing values intact; diagnostics resolve identity at read time.
        $rules['combat_stats'] = $legacyCombat;
        foreach (['hp'=>'health', 'atk'=>'attack', 'def'=>'defense', 'crit_rate'=>'crit', 'crit_dmg'=>'crit_damage', 'status_hit'=>'status_accuracy'] as $key => $alias) {
            if (!array_key_exists($key, $legacyCombat) && array_key_exists($alias, $legacyCombat)) $rules['combat_stats'][$key] = $legacyCombat[$alias];
        }
        // A keyed RES map must retain its element keys, including legacy wind.
        $rules['resists'] = $rules['resists'] ?? [];
        $rules['weaknesses'] = $rules['weaknesses'] ?? [];
        $rules['ability_keys'] = af_kb_arpg_pick_array($rules, ['ability_keys', 'abilities', 'ability_refs']);
        $rules['ability_keys'] = array_values(array_map(static function ($row) {
            $source = is_string($row) ? ['ability_kb_key'=>$row] : (is_array($row) ? $row : []);
            $normalized = array_replace($source, af_kb_normalize_inline_ability_row($source));
            if (isset($source['modifiers'])) $normalized['modifiers'] = $source['modifiers'];
            return $normalized;
        }, (array)$rules['ability_keys']));
        $rules['loot'] = af_kb_arpg_pick_array($rules, ['loot', 'loot_table', 'drops']);
    } elseif ($type === 'arpg_mechanics') {
        $legacyKind = (string)af_kb_arpg_pick_first($rules, ['service_kind', 'entity_kind', 'kind', 'mechanic_kind'], '');
        if ($legacyKind !== '') {
            $rules['service_kind'] = $legacyKind;
        }
        $serviceKind = trim((string)($rules['service_kind'] ?? ''));
        $entrySources = ['entries', 'templates', 'items'];
        if ($serviceKind === 'formula_profile') {
            $entrySources[] = 'formula_profile_registry';
        } elseif ($serviceKind === 'weapon_type') {
            $entrySources[] = 'weapon_type_registry';
        }

        $hasEntries = isset($rules['entries']) && is_array($rules['entries']) && $rules['entries'] !== [];
        if (!$hasEntries) {
            $rules['entries'] = af_kb_arpg_pick_array($rules, $entrySources);
        }
    }

    return $rules;
}

function af_kb_normalize_inline_ability_row($ability, int $fallbackSortorder = 0): array
{
    $row = is_array($ability) ? $ability : [];
    $abilityKbKey = trim((string)($row['ability_kb_key'] ?? ''));
    $legacyKey = trim((string)($row['ability_key'] ?? ''));
    if ($abilityKbKey === '' && $legacyKey !== '') {
        $abilityKbKey = $legacyKey;
    }

    $sort = isset($row['sortorder']) ? (int)$row['sortorder'] : $fallbackSortorder;
    $slotIndex = isset($row['slot_index']) ? (int)$row['slot_index'] : ($sort > 0 ? $sort : 1);
    $abilityType = (string)($row['ability_type'] ?? $row['type'] ?? 'active');
    $title = (string)($row['title'] ?? $row['ability_name'] ?? $row['name'] ?? '');
    $icon = (string)($row['icon'] ?? $row['icon_url'] ?? '');
    $target = (string)($row['target'] ?? $row['targeting'] ?? '');
    $description = (string)($row['description'] ?? $row['ability_description'] ?? $row['desc'] ?? '');
    $normalizeTypedRows = static function ($items, array $defs): array {
        $rows = [];
        foreach ((array)$items as $item) {
            $source = is_array($item) ? $item : [];
            $rowOut = $source;
            foreach ($defs as $def) {
                $key = (string)($def['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $default = $def['default'] ?? '';
                $type = (string)($def['type'] ?? 'string');
                $value = $source[$key] ?? $default;
                if ($type === 'number') {
                    $rowOut[$key] = (float)$value;
                } else {
                    $rowOut[$key] = (string)$value;
                }
            }
            $rows[] = $rowOut;
        }
        return array_values($rows);
    };
    $effectRows = [];
    foreach ((array)($row['effects'] ?? []) as $effect) {
        if (!is_array($effect)) continue;
        $effect['effect_type'] = (string)($effect['effect_type'] ?? $effect['kind'] ?? '');
        $effect['target'] = (string)($effect['target'] ?? $effect['targeting'] ?? '');
        $effect['formula_profile'] = (string)($effect['formula_profile'] ?? '');
        $effect['duration_value'] = (string)($effect['duration_value'] ?? $effect['duration'] ?? '');
        $effectRows[] = $effect;
    }

    $normalized = [
        'slot_index' => $slotIndex,
        'title' => $title,
        'ability_name' => $title,
        'icon' => $icon,
        'icon_url' => $icon,
        'icon_class' => (string)($row['icon_class'] ?? ''),
        'type' => $abilityType,
        'ability_type' => $abilityType,
        'subtype' => (string)($row['subtype'] ?? ''),
        'slot' => (string)($row['slot'] ?? ''),
        'damage_type' => (string)($row['damage_type'] ?? ''),
        'target' => $target,
        'targeting' => $target,
        'formula_profile' => (string)($row['formula_profile'] ?? ''),
        'value_mode' => (string)($row['value_mode'] ?? 'flat'),
        'range' => (string)($row['range'] ?? ''),
        'cooldown_value' => (string)($row['cooldown_value'] ?? ''),
        'cost_value' => (string)($row['cost_value'] ?? ''),
        'cost_resource' => (string)($row['cost_resource'] ?? ''),
        'damage_value' => isset($row['damage_value']) ? (float)$row['damage_value'] : 0.0,
        'shield_value' => isset($row['shield_value']) ? (float)$row['shield_value'] : 0.0,
        'heal_value' => isset($row['heal_value']) ? (float)$row['heal_value'] : 0.0,
        'cast_time' => isset($row['cast_time']) ? (float)$row['cast_time'] : 0.0,
        'cooldown' => isset($row['cooldown']) ? (float)$row['cooldown'] : 0.0,
        'duration' => isset($row['duration']) ? (float)$row['duration'] : 0.0,
        'max_charges' => isset($row['max_charges']) ? (int)$row['max_charges'] : 0,
        'level_cap' => isset($row['level_cap']) ? (int)$row['level_cap'] : 0,
        'duration_value' => (string)($row['duration_value'] ?? $row['duration'] ?? ''),
        'description' => $description,
        'ability_description' => $description,
        'resources' => $normalizeTypedRows($row['resources'] ?? [], [
            ['key' => 'op', 'default' => 'spend'],
            ['key' => 'resource_key', 'default' => ''],
            ['key' => 'value', 'type' => 'number', 'default' => 0],
            ['key' => 'per', 'default' => 'cast'],
            ['key' => 'duration', 'type' => 'number', 'default' => 0],
            ['key' => 'notes', 'default' => ''],
        ]),
        'effects' => $effectRows,
        'modifiers' => $normalizeTypedRows($row['modifiers'] ?? [], [
            ['key' => 'stat_key', 'default' => ''],
            ['key' => 'mode', 'default' => 'flat'],
            ['key' => 'value', 'type' => 'number', 'default' => 0],
            ['key' => 'duration', 'type' => 'number', 'default' => 0],
            ['key' => 'condition_text', 'default' => ''],
            ['key' => 'notes', 'default' => ''],
        ]),
        'triggers' => $normalizeTypedRows($row['triggers'] ?? [], [
            ['key' => 'event', 'default' => ''],
            ['key' => 'action_text', 'default' => ''],
            ['key' => 'condition_text', 'default' => ''],
            ['key' => 'notes', 'default' => ''],
        ]),
        'conditions' => $normalizeTypedRows($row['conditions'] ?? [], [
            ['key' => 'condition_type', 'default' => ''],
            ['key' => 'value', 'default' => ''],
            ['key' => 'notes', 'default' => ''],
        ]),
        'stacking' => $normalizeTypedRows($row['stacking'] ?? [], [
            ['key' => 'stack_key', 'default' => ''],
            ['key' => 'max_stacks', 'type' => 'number', 'default' => 1],
            ['key' => 'policy', 'default' => ''],
            ['key' => 'notes', 'default' => ''],
        ]),
        'upgrade_requirements' => $normalizeTypedRows($row['upgrade_requirements'] ?? [], [
            ['key' => 'level', 'type' => 'number', 'default' => 1],
            ['key' => 'required_item_key', 'default' => ''],
            ['key' => 'required_qty', 'type' => 'number', 'default' => 0],
            ['key' => 'required_currency_key', 'default' => ''],
            ['key' => 'required_currency_qty', 'type' => 'number', 'default' => 0],
            ['key' => 'notes', 'default' => ''],
        ]),
        'grants' => $normalizeTypedRows($row['grants'] ?? [], [
            ['key' => 'grant_type', 'default' => ''],
            ['key' => 'value', 'default' => ''],
            ['key' => 'value_num', 'type' => 'number', 'default' => 0],
            ['key' => 'duration', 'type' => 'number', 'default' => 0],
            ['key' => 'notes', 'default' => ''],
        ]),
        'ability_kb_key' => $abilityKbKey,
        'ability_key' => $legacyKey,
        'notes' => (string)($row['notes'] ?? ''),
        'sortorder' => $sort,
    ];
    foreach (['damage_element', 'magic_direction_ref', 'duration_unit', 'cooldown_unit', 'action_cost', 'timing', 'costs', 'target_count', 'application_conditions', 'application_mode', 'summon', 'usage_limits', 'formula_refs'] as $field) {
        if (array_key_exists($field, $row)) $normalized[$field] = $row[$field];
    }
    return array_replace($row, $normalized);
}

function af_kb_extract_character_abilities_from_payload(array $payload): array
{
    $decodeRows = static function ($value): array {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return [];
        }
        $decoded = af_kb_decode_json($value);
        if (!is_array($decoded)) {
            return [];
        }
        if (isset($decoded[0]) && is_array($decoded[0])) {
            return $decoded;
        }
        if (is_array($decoded['items'] ?? null)) {
            return (array)$decoded['items'];
        }
        if (is_array($decoded['abilities'] ?? null)) {
            return (array)$decoded['abilities'];
        }
        return array_values(array_filter($decoded, 'is_array'));
    };

    $candidates = [];
    $characterAbilities = $decodeRows($payload['character_abilities'] ?? null);
    if ($characterAbilities) {
        $candidates[] = $characterAbilities;
    }
    $abilities = $decodeRows($payload['abilities'] ?? null);
    if ($abilities) {
        $candidates[] = $abilities;
    }
    $profileAbilities = $decodeRows($payload['character_profile']['character_abilities'] ?? null);
    if ($profileAbilities) {
        $candidates[] = $profileAbilities;
    }
    $profileLegacyAbilities = $decodeRows($payload['character_profile']['character_abil'] ?? null);
    if ($profileLegacyAbilities) {
        $candidates[] = $profileLegacyAbilities;
    }
    $profileLegacyAbilitiesAlt = $decodeRows($payload['character_profile']['character_ability'] ?? null);
    if ($profileLegacyAbilitiesAlt) {
        $candidates[] = $profileLegacyAbilitiesAlt;
    }
    $rulesAbilities = $decodeRows($payload['rules']['character_abilities'] ?? null);
    if ($rulesAbilities) {
        $candidates[] = $rulesAbilities;
    }
    $rulesProfileLegacyAbilities = $decodeRows($payload['rules']['character_profile']['character_abil'] ?? null);
    if ($rulesProfileLegacyAbilities) {
        $candidates[] = $rulesProfileLegacyAbilities;
    }

    foreach ($candidates as $rows) {
        if (!$rows) {
            continue;
        }
        $normalized = [];
        foreach ($rows as $idx => $ability) {
            if (!is_array($ability)) {
                continue;
            }
            $row = af_kb_normalize_inline_ability_row($ability, (int)$idx + 1);
            if (
                trim((string)($row['title'] ?? '')) === ''
                && trim((string)($row['description'] ?? '')) === ''
                && trim((string)($row['icon'] ?? '')) === ''
                && trim((string)($row['ability_kb_key'] ?? '')) === ''
            ) {
                continue;
            }
            $normalized[] = $row;
            if (count($normalized) >= 8) {
                break;
            }
        }
        if ($normalized) {
            return $normalized;
        }
    }

    return [];
}

function af_kb_extract_inline_ability_summary_value(array $ability, string $kind): string
{
    if (array_key_exists($kind . '_value', $ability) && is_scalar($ability[$kind . '_value'])) {
        return trim((string)$ability[$kind . '_value']);
    }

    $effects = is_array($ability['effects'] ?? null) ? (array)$ability['effects'] : [];
    foreach ($effects as $effect) {
        if (!is_array($effect)) {
            continue;
        }
        $effectKind = trim((string)($effect['kind'] ?? ''));
        if ($effectKind !== $kind) {
            continue;
        }
        if (array_key_exists('value', $effect) && is_scalar($effect['value'])) {
            return trim((string)$effect['value']);
        }
    }

    return '';
}

function af_kb_reduce_embedded_ability_to_application_dto(array $ability, int $fallbackSortorder = 0): array
{
    $normalized = af_kb_normalize_inline_ability_row($ability, $fallbackSortorder);
    $type = trim((string)($normalized['type'] ?? $normalized['ability_type'] ?? ''));

    $sortorder = (int)($normalized['sortorder'] ?? $fallbackSortorder);
    if ($sortorder <= 0) {
        $sortorder = $fallbackSortorder > 0 ? $fallbackSortorder : 1;
    }

    $slotIndex = (int)($normalized['slot_index'] ?? 0);
    if ($slotIndex <= 0) {
        $slotIndex = $sortorder;
    }

    return [
        'slot_index' => $slotIndex,
        'title' => trim((string)($normalized['title'] ?? $normalized['ability_name'] ?? '')),
        'ability_name' => trim((string)($normalized['title'] ?? $normalized['ability_name'] ?? '')),
        'icon' => trim((string)($normalized['icon'] ?? $normalized['icon_url'] ?? '')),
        'icon_url' => trim((string)($normalized['icon'] ?? $normalized['icon_url'] ?? '')),
        'type' => $type,
        'subtype' => trim((string)($normalized['subtype'] ?? '')),
        'slot' => trim((string)($normalized['slot'] ?? '')),
        'damage_type' => trim((string)($normalized['damage_type'] ?? '')),
        'target' => trim((string)($normalized['target'] ?? $normalized['targeting'] ?? '')),
        'targeting' => trim((string)($normalized['target'] ?? $normalized['targeting'] ?? '')),
        'formula_profile' => trim((string)($normalized['formula_profile'] ?? '')),
        'duration_value' => trim((string)($normalized['duration_value'] ?? $normalized['duration'] ?? '')),
        'range' => trim((string)($normalized['range'] ?? '')),
        'cooldown_value' => trim((string)($normalized['cooldown_value'] ?? '')),
        'cooldown_unit' => trim((string)($normalized['cooldown_unit'] ?? '')),
        'cost_value' => trim((string)($normalized['cost_value'] ?? '')),
        'cost_resource' => trim((string)($normalized['cost_resource'] ?? '')),
        'damage_value' => trim((string)($normalized['damage_value'] ?? '')),
        'shield_value' => trim((string)($normalized['shield_value'] ?? '')),
        'heal_value' => trim((string)($normalized['heal_value'] ?? '')),
        'effects' => (array)($normalized['effects'] ?? []),
        'description' => trim((string)($normalized['description'] ?? $normalized['ability_description'] ?? '')),
        'ability_description' => trim((string)($normalized['description'] ?? $normalized['ability_description'] ?? '')),
        'desc' => trim((string)($normalized['description'] ?? $normalized['ability_description'] ?? '')),
        'sortorder' => $sortorder,
    ];
}

function af_kb_reduce_embedded_abilities_to_application_dto(array $abilities): array
{
    $reduced = [];
    foreach ($abilities as $idx => $ability) {
        if (!is_array($ability)) {
            continue;
        }
        $dto = af_kb_reduce_embedded_ability_to_application_dto($ability, $idx + 1);
        if (
            $dto['ability_name'] === ''
            && $dto['ability_description'] === ''
            && $dto['icon_url'] === ''
        ) {
            continue;
        }
        $reduced[] = $dto;
        if (count($reduced) >= 8) {
            break;
        }
    }

    return $reduced;
}

function af_kb_arpg_public_entity_kinds(): array
{
    return ['origin', 'archetype', 'faction', 'bestiary', 'ability', 'talent', 'item', 'lore'];
}

function af_kb_arpg_service_entity_kinds(): array
{
    return ['mechanic_profile', 'resource_def', 'status_def', 'modifier_template', 'formula_def', 'formula_profile', 'weapon_type', 'trigger_template', 'condition_template', 'scaling_table', 'combat_template', 'action_def', 'snippet'];
}

function af_kb_arpg_damage_type_values(): array
{
    return ['', 'physical', 'elemental', 'healing', 'hybrid', 'fire', 'ice', 'lightning', 'poison', 'acid', 'bleed', 'arcane', 'holy', 'shadow', 'true', 'kinetic', 'custom'];
}

function af_kb_arpg_get_payload_path(array $payload, string $path, bool &$exists = false)
{
    $parts = explode('.', trim($path));
    $cursor = $payload;
    foreach ($parts as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            $exists = false;
            return null;
        }
        $cursor = $cursor[$part];
    }

    $exists = true;
    return $cursor;
}

function af_kb_arpg_require_path(array $payload, string $path, string $error, array &$errors, bool $allowEmpty = false): bool
{
    $exists = false;
    $value = af_kb_arpg_get_payload_path($payload, $path, $exists);

    if (!$exists) {
        $errors[] = $error;
        return false;
    }

    if (!$allowEmpty && ($value === '' || $value === null || (is_array($value) && empty($value)))) {
        $errors[] = $error;
        return false;
    }

    return true;
}

function af_kb_arpg_validate_ref_string(string $value): bool
{
    $ref = trim($value);
    if ($ref === '') {
        return false;
    }
    return (bool)preg_match('/^[a-z0-9_]+:[a-z0-9_.\\-]+$/i', $ref);
}

function af_kb_validate_arpg_envelope(string $type, array $payload, bool $isService, array &$errors): array
{
    if ((string)($payload['schema'] ?? '') !== AF_KB_ARPG_META_SCHEMA) {
        $errors[] = 'ARPG envelope: schema must be "' . AF_KB_ARPG_META_SCHEMA . '".';
        $payload['schema'] = AF_KB_ARPG_META_SCHEMA;
    }

    if ((string)($payload['mechanic'] ?? '') !== 'arpg') {
        $errors[] = 'ARPG envelope: mechanic must be "arpg".';
        $payload['mechanic'] = 'arpg';
    }

    if (!isset($payload['tags']) || !is_array($payload['tags'])) {
        $errors[] = 'ARPG envelope: tags must be an array.';
        $payload['tags'] = [];
    }
    if (!isset($payload['ui']) || !is_array($payload['ui'])) {
        $errors[] = 'ARPG envelope: ui must be an object.';
        $payload['ui'] = [];
    }
    foreach (['icon_class', 'icon_url', 'background_url', 'background_tab_url'] as $uiKey) {
        if (!isset($payload['ui'][$uiKey]) || !is_string($payload['ui'][$uiKey])) {
            $payload['ui'][$uiKey] = '';
        }
    }
    if (!isset($payload['blocks']) || !is_array($payload['blocks'])) {
        $errors[] = 'ARPG envelope: blocks must be an array.';
        $payload['blocks'] = [];
    }
    if (!isset($payload['rules']) || !is_array($payload['rules'])) {
        $errors[] = 'ARPG envelope: rules must be an object.';
        $payload['rules'] = [];
    }
    if ((string)($payload['rules']['schema'] ?? '') !== AF_KB_ARPG_RULES_SCHEMA) {
        $errors[] = 'ARPG envelope: rules.schema must be "' . AF_KB_ARPG_RULES_SCHEMA . '".';
        $payload['rules']['schema'] = AF_KB_ARPG_RULES_SCHEMA;
    }
    if (!isset($payload['rules']['version']) || trim((string)$payload['rules']['version']) === '') {
        $payload['rules']['version'] = '1.0';
    }

    return $payload;
}

function af_kb_validate_arpg_public_entity(string $entityKind, array $payload, array &$errors): void
{
    if ($entityKind === 'pet') {
        $reason = af_kb_pet_rules_error($payload['rules']);
        if ($reason !== null) $errors[] = $reason;
    }
    if ($entityKind === 'archetype' && array_key_exists('specialization_limit', $payload['rules'])
        && !af_kb_specialization_limit_valid($payload['rules']['specialization_limit'])) {
        $errors[] = af_kb_specialization_label('class_limit_invalid');
    }
    if ($entityKind === 'element') {
        $kind = $payload['rules']['entity_kind'] ?? 'primary_element';
        if (!in_array($kind, ['primary_element','magic_direction'], true)) $errors[] = 'element_kind_invalid';
        if ($kind === 'magic_direction' && !is_string($payload['rules']['parent_ref']['key'] ?? null)) $errors[] = 'element_parent_required';
    }
    $accuracyPath = match ($entityKind) {
        'origin', 'archetype' => 'rules.accuracy_base',
        'bestiary' => 'rules.combat_stats.accuracy',
        default => null,
    };
    if ($accuracyPath !== null) {
        $exists = false;
        $value = af_kb_arpg_get_payload_path($payload, $accuracyPath, $exists);
        if ($exists && (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0)) {
            $errors[] = 'Accuracy must be a finite non-negative number: ' . $accuracyPath;
        }
    }
    $requiredMap = [
        'origin' => ['rules.type_profile', 'rules.size', 'rules.creature_type', 'rules.movement_speed', 'rules.hp_base', 'rules.defense_base', 'rules.attack_power_base', 'rules.crit_rate_base', 'rules.crit_damage_base', 'rules.elemental_mastery_base', 'rules.elemental_damage_bonus_base', 'rules.healing_bonus_base', 'rules.shield_bonus_base', 'rules.status_hit_base', 'rules.luck_base', 'rules.hp_per_level', 'rules.defense_per_level', 'rules.attack_power_per_level', 'rules.elemental_mastery_per_level', 'rules.racial_bonuses_text', 'rules.racial_traits_text', 'rules.starting_notes'],
        'archetype' => ['rules.type_profile', 'rules.base_damage_bonus', 'rules.base_defense_bonus', 'rules.hp_base', 'rules.defense_base', 'rules.attack_power_base', 'rules.crit_rate_base', 'rules.crit_damage_base', 'rules.elemental_mastery_base', 'rules.elemental_damage_bonus_base', 'rules.healing_bonus_base', 'rules.shield_bonus_base', 'rules.status_hit_base', 'rules.luck_base', 'rules.hp_per_level', 'rules.defense_per_level', 'rules.attack_power_per_level', 'rules.elemental_mastery_per_level', 'rules.slot_rules_text', 'rules.description_notes'],
        'faction' => ['rules.type_profile', 'rules.standing_model', 'rules.vendor_access_text', 'rules.story_flags_text', 'rules.description_text'],
        'lore' => ['rules.type_profile', 'rules.linked_entities_text', 'rules.timeline_text', 'rules.source_text'],
        'ability' => ['rules.type_profile', 'rules.type', 'rules.subtype', 'rules.slot', 'rules.damage_type', 'rules.targeting', 'rules.range', 'rules.cast_time', 'rules.max_charges', 'rules.level_cap', 'rules.resources', 'rules.effects', 'rules.modifiers', 'rules.triggers', 'rules.conditions', 'rules.stacking', 'rules.upgrade_requirements'],
        'talent' => ['rules.type_profile', 'rules.tree', 'rules.tier', 'rules.rank', 'rules.max_rank', 'rules.slot_type', 'rules.node_label', 'rules.rank_weight', 'rules.socket_cost', 'rules.effects', 'rules.passive_effects', 'rules.modifiers', 'rules.grants', 'rules.requirements', 'rules.mutual_exclusives'],
        'item' => ['rules.type_profile', 'rules.item_kind', 'rules.equip_slot', 'rules.rarity', 'rules.subtype', 'rules.level_min', 'rules.level_max', 'rules.progression_stage', 'rules.level_cap', 'rules.base_stats', 'rules.modifiers', 'rules.effects', 'rules.passive_effects', 'rules.triggers', 'rules.grants', 'rules.upgrade_steps'],
        'bestiary' => ['rules.type_profile', 'rules.family', 'rules.archetype', 'rules.faction', 'rules.rank', 'rules.threat_tier', 'rules.level', 'rules.combat_stats.hp', 'rules.combat_stats.atk', 'rules.combat_stats.def', 'rules.combat_stats.speed', 'rules.combat_stats.crit_rate', 'rules.combat_stats.crit_dmg', 'rules.combat_stats.element_damage_bonus', 'rules.combat_stats.mastery', 'rules.combat_stats.healing_bonus', 'rules.combat_stats.shield_strength', 'rules.combat_stats.status_hit', 'rules.combat_stats.luck', 'rules.resists', 'rules.weaknesses', 'rules.ability_keys', 'rules.loot'],
    ];

    // Для ARPG requiredMap должен проверять наличие ключа в envelope,
    // а не требовать, чтобы каждая строка/массив уже были заполнены контентом.
    foreach ((array)($requiredMap[$entityKind] ?? []) as $requiredPath) {
        if ($entityKind === 'bestiary' && str_starts_with($requiredPath, 'rules.combat_stats.')) continue;
        af_kb_arpg_require_path(
            $payload,
            (string)$requiredPath,
            'ARPG ' . $entityKind . ' requires "' . $requiredPath . '".',
            $errors,
            true
        );
    }

    if ((string)($payload['rules']['type_profile'] ?? '') !== $entityKind) {
        $errors[] = 'ARPG ' . $entityKind . ': rules.type_profile must be "' . $entityKind . '".';
    }

    if ($entityKind === 'origin_variant') {
        if (!is_array($payload['rules']['modifiers'] ?? null)) {
            $errors[] = 'ARPG origin_variant: "rules.modifiers" must be an array.';
        } else {
            foreach ($payload['rules']['modifiers'] as $idx => $modifier) {
                $number = $idx + 1;
                foreach (af_kb_arpg_validate_origin_variant_modifier($modifier) as $modifierError) {
                    $errors[] = 'ARPG origin_variant: modifier #' . $number . ' ' . $modifierError . '.';
                }
            }
        }
    }

    if ($entityKind === 'ability') {
        foreach (['type', 'slot', 'damage_type', 'targeting'] as $requiredTextKey) {
            if (trim((string)($payload['rules'][$requiredTextKey] ?? '')) === '') {
                $errors[] = 'ARPG ability requires non-empty "rules.' . $requiredTextKey . '".';
            }
        }

        foreach (['range', 'cast_time', 'max_charges', 'level_cap'] as $requiredNumberKey) {
            if (!is_numeric($payload['rules'][$requiredNumberKey] ?? null)) {
                $errors[] = 'ARPG ability requires numeric "rules.' . $requiredNumberKey . '".';
            }
        }

        $timingIssues = [];
        af_kb_arpg_acs_ability_timing(af_kb_arpg_omit_empty_ability_timing($payload['rules']), 'rules', $timingIssues);
        foreach ($timingIssues as $issue) $errors[] = $issue['path'].': '.$issue['code'];

        foreach (['resources', 'effects', 'modifiers', 'triggers', 'conditions', 'stacking', 'upgrade_requirements'] as $arrKey) {
            if (!is_array($payload['rules'][$arrKey] ?? null)) {
                $errors[] = 'ARPG ability: "rules.' . $arrKey . '" must be an array.';
            }
        }

        foreach ((array)($payload['rules']['triggers'] ?? []) as $idx => $trigger) {
            if (!is_array($trigger)) {
                $errors[] = 'ARPG ability: trigger #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            $templateRef = trim((string)($trigger['template_ref'] ?? ''));
            if ($templateRef !== '' && !af_kb_arpg_validate_ref_string($templateRef)) {
                $errors[] = 'ARPG ability: trigger #' . ($idx + 1) . ' has invalid template_ref.';
            }
        }

        foreach ((array)($payload['rules']['conditions'] ?? []) as $idx => $condition) {
            if (!is_array($condition)) {
                $errors[] = 'ARPG ability: condition #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            $templateRef = trim((string)($condition['template_ref'] ?? ''));
            if ($templateRef !== '' && !af_kb_arpg_validate_ref_string($templateRef)) {
                $errors[] = 'ARPG ability: condition #' . ($idx + 1) . ' has invalid template_ref.';
            }
        }
    }

    if ($entityKind === 'talent') {
        if (isset($payload['rules']['max_rank']) && !af_kb_talent_max_rank($payload['rules'])) {
            $errors[] = 'ARPG talent requires an integer rules.max_rank between 1 and 32.';
        }
        foreach (['tree', 'rank', 'slot_type'] as $requiredTextKey) {
            if (trim((string)($payload['rules'][$requiredTextKey] ?? '')) === '') {
                $errors[] = 'ARPG talent requires non-empty "rules.' . $requiredTextKey . '".';
            }
        }

        foreach (['tier', 'rank_weight', 'socket_cost'] as $requiredNumberKey) {
            if (!is_numeric($payload['rules'][$requiredNumberKey] ?? null)) {
                $errors[] = 'ARPG talent requires numeric "rules.' . $requiredNumberKey . '".';
            }
        }

        foreach (['effects', 'passive_effects', 'modifiers', 'grants', 'requirements', 'mutual_exclusives'] as $requiredArrKey) {
            if (!is_array($payload['rules'][$requiredArrKey] ?? null)) {
                $errors[] = 'ARPG talent requires "rules.' . $requiredArrKey . '" array.';
            }
        }
    }

    if ($entityKind === 'item') {
        foreach (['item_kind', 'rarity', 'progression_stage'] as $requiredTextKey) {
            if (trim((string)($payload['rules'][$requiredTextKey] ?? '')) === '') {
                $errors[] = 'ARPG item requires non-empty "rules.' . $requiredTextKey . '".';
            }
        }

        // subtype должен существовать как поле контракта,
        // но не обязан быть непустым на самом первом сохранении.
        if (!array_key_exists('subtype', (array)($payload['rules'] ?? [])) || !is_string($payload['rules']['subtype'])) {
            $errors[] = 'ARPG item requires string "rules.subtype".';
        }

        foreach (['level_min', 'level_max', 'level_cap'] as $requiredNumberKey) {
            if (!is_numeric($payload['rules'][$requiredNumberKey] ?? null)) {
                $errors[] = 'ARPG item requires numeric "rules.' . $requiredNumberKey . '".';
            }
        }

        foreach (['base_stats', 'modifiers', 'effects', 'passive_effects', 'triggers', 'grants', 'upgrade_steps'] as $requiredArrKey) {
            if (!is_array($payload['rules'][$requiredArrKey] ?? null)) {
                $errors[] = 'ARPG item requires "rules.' . $requiredArrKey . '" array.';
            }
        }

        if (
            is_numeric($payload['rules']['level_min'] ?? null)
            && is_numeric($payload['rules']['level_max'] ?? null)
            && (float)$payload['rules']['level_min'] > (float)$payload['rules']['level_max']
        ) {
            $errors[] = 'ARPG item requires rules.level_min <= rules.level_max.';
        }

        $equipableKinds = ['weapon', 'armor', 'accessory', 'artifact'];
        if (
            in_array((string)($payload['rules']['item_kind'] ?? ''), $equipableKinds, true)
            && trim((string)($payload['rules']['equip_slot'] ?? '')) === ''
        ) {
            $errors[] = 'ARPG item requires rules.equip_slot for equipable item_kind.';
        }
    }

    if ($entityKind === 'bestiary') {
        foreach (['resists', 'weaknesses', 'ability_keys', 'loot'] as $requiredArrKey) {
            if (!is_array($payload['rules'][$requiredArrKey] ?? null)) {
                $errors[] = 'ARPG bestiary requires "rules.' . $requiredArrKey . '" array.';
            }
        }

        foreach (['family', 'archetype', 'faction', 'rank'] as $requiredTextKey) {
            if (trim((string)($payload['rules'][$requiredTextKey] ?? '')) === '') {
                $errors[] = 'ARPG bestiary requires non-empty "rules.' . $requiredTextKey . '".';
            }
        }

        foreach (['threat_tier', 'level'] as $requiredNumberKey) {
            if (!is_numeric($payload['rules'][$requiredNumberKey] ?? null)) {
                $errors[] = 'ARPG bestiary requires numeric "rules.' . $requiredNumberKey . '".';
            }
        }

        if (!is_array($payload['rules']['combat_stats'] ?? null)) $errors[] = 'ARPG bestiary: rules.combat_stats must be an object.';
        $combatStats = (array)($payload['rules']['combat_stats'] ?? []);
        foreach (af_kb_arpg_character_stat_keys() as $statKey) {
            if (!array_key_exists($statKey, $combatStats)) continue;
            if (!is_numeric($combatStats[$statKey] ?? null) || !is_finite((float)$combatStats[$statKey])) {
                $errors[] = 'ARPG bestiary requires numeric "rules.combat_stats.' . $statKey . '".';
            }
        }

        foreach (['resists', 'weaknesses'] as $rowSetKey) {
            foreach ((array)($payload['rules'][$rowSetKey] ?? []) as $idx => $row) {
                if (is_string($idx)) continue;
                if (!is_array($row)) {
                    $errors[] = 'ARPG bestiary "' . $rowSetKey . '" row #' . ($idx + 1) . ' must be an object.';
                    continue;
                }
                if (trim((string)($row['damage_type'] ?? '')) === '') {
                    $errors[] = 'ARPG bestiary "' . $rowSetKey . '" row #' . ($idx + 1) . ' requires damage_type.';
                }
                if (!is_numeric($row['value'] ?? null)) {
                    $errors[] = 'ARPG bestiary "' . $rowSetKey . '" row #' . ($idx + 1) . ' requires numeric value.';
                }
            }
        }

        foreach ((array)($payload['rules']['ability_keys'] ?? []) as $idx => $row) {
            if (!is_array($row)) {
                $errors[] = 'ARPG bestiary "ability_keys" row #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            $row = af_kb_normalize_inline_ability_row($row, $idx + 1);
            $inlineName = trim((string)($row['ability_name'] ?? ''));
            $inlineRef = trim((string)($row['ability_kb_key'] ?? $row['ability_key'] ?? ''));
            if ($inlineName === '' && $inlineRef === '') {
                $errors[] = 'ARPG bestiary "ability_keys" row #' . ($idx + 1) . ' requires ability_name or ability_kb_key.';
            }
            foreach (['effects', 'modifiers', 'grants'] as $arrKey) {
                if (!is_array($row[$arrKey] ?? null)) {
                    $errors[] = 'ARPG bestiary "ability_keys" row #' . ($idx + 1) . ' requires array ' . $arrKey . '.';
                }
            }
        }

        $allowedLootKinds = ['item', 'currency', 'material', 'reward', 'custom'];
        foreach ((array)($payload['rules']['loot'] ?? []) as $idx => $row) {
            if (!is_array($row)) {
                $errors[] = 'ARPG bestiary "loot" row #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            if (trim((string)($row['loot_key'] ?? '')) === '') {
                $errors[] = 'ARPG bestiary "loot" row #' . ($idx + 1) . ' requires loot_key.';
            }
            $kind = trim((string)($row['kind'] ?? ''));
            if ($kind === '' || !in_array($kind, $allowedLootKinds, true)) {
                $errors[] = 'ARPG bestiary "loot" row #' . ($idx + 1) . ' has invalid kind.';
            }
            foreach (['qty_min', 'qty_max', 'chance'] as $numKey) {
                if (!is_numeric($row[$numKey] ?? null)) {
                    $errors[] = 'ARPG bestiary "loot" row #' . ($idx + 1) . ' requires numeric ' . $numKey . '.';
                }
            }
            if (
                is_numeric($row['qty_min'] ?? null)
                && is_numeric($row['qty_max'] ?? null)
                && (float)$row['qty_min'] > (float)$row['qty_max']
            ) {
                $errors[] = 'ARPG bestiary "loot" row #' . ($idx + 1) . ' requires qty_min <= qty_max.';
            }
        }
    }
}

function af_kb_validate_arpg_service_entity(string $entityKind, array $payload, array &$errors): void
{
    $mechanicKeys = [];
    foreach (is_array($payload['rules']['entries'] ?? null) ? $payload['rules']['entries'] : [] as $index => $definition) {
        foreach (af_kb_arpg_service_mechanics_errors($entityKind, $definition) as $error) $errors[] = 'entries.' . $index . ': ' . $error;
        if (is_array($definition) && ($definition['schema'] ?? null) === af_kb_arpg_mechanics_contract()['schema'] && is_string($definition['key'] ?? null)) {
            if (!array_is_list($payload['rules']['entries']) || count($payload['rules']['entries']) > 128) $errors[] = 'Typed mechanic entries require a list of at most 128 rows.';
            if (isset($mechanicKeys[$definition['key']])) $errors[] = 'Duplicate mechanic key: ' . $definition['key'];
            $mechanicKeys[$definition['key']] = true;
        }
    }
    if ($entityKind === 'formula_def') {
        $entries = $payload['rules']['entries'] ?? null;
        if (!is_array($entries) || !array_is_list($entries) || count($entries) > 128) {
            $errors[] = 'ARPG formula_def requires a list of at most 128 definitions.';
        } else {
            $keys = [];
            foreach ($entries as $index => $definition) {
                foreach (af_kb_arpg_formula_definition_errors($definition) as $error) $errors[] = 'entries.' . $index . ': ' . $error;
                if (is_array($definition) && is_string($definition['key'] ?? null)) {
                    if (isset($keys[$definition['key']])) $errors[] = 'Duplicate formula_def key: ' . $definition['key'];
                    $keys[$definition['key']] = true;
                }
            }
        }
    }
    if ($entityKind === 'modifier_template') {
        foreach ((array)($payload['rules']['entries'] ?? []) as $index => $definition) {
            if (is_array($definition) && ($definition['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) {
                foreach (af_kb_arpg_math_modifier_errors($definition) as $error) $errors[] = 'entries.' . $index . ': ' . $error;
            }
        }
    }
    if ((string)($payload['rules']['type_profile'] ?? '') !== 'service_mechanics') {
        $errors[] = 'ARPG service entry requires rules.type_profile="service_mechanics".';
    }
    if ((string)($payload['rules']['category'] ?? '') !== 'service.mechanics') {
        $errors[] = 'ARPG service entry requires rules.category="service.mechanics".';
    }
    $visibility = (array)($payload['rules']['visibility'] ?? []);
    if (!empty($visibility['catalog']) || !empty($visibility['search']) || empty($visibility['internal'])) {
        $errors[] = 'ARPG service entry requires rules.visibility={catalog:false,search:false,internal:true}.';
    }
    if (!in_array($entityKind, af_kb_arpg_service_entity_kinds(), true)) {
        $errors[] = 'ARPG service entry has unsupported rules.service_kind "' . $entityKind . '".';
    }
    if (!is_array($payload['rules']['entries'] ?? null)) {
        $errors[] = 'ARPG service entry requires rules.entries[] array.';
    }
    if ($entityKind === 'action_def') {
        $entries = $payload['rules']['entries'] ?? [];
        $entry = is_array($entries) ? ($entries[0] ?? null) : null;
        if (!is_array($entry) || count($entries) !== 1 || ($entry['schema'] ?? null) !== 'af_kb.arpg.mechanic.v1'
            || ($entry['key'] ?? null) !== ($entry['action']['key'] ?? null)
            || ($entry['version'] ?? null) !== ($entry['action']['version'] ?? null)) {
            $errors[] = 'entries: action definition requires one explicit, matching key and version.';
        }
    }
    if ($entityKind === 'mechanic_profile') {
        foreach (['stats_registry', 'damage_type_registry', 'targeting_registry', 'resource_ops_registry', 'modifier_modes_registry', 'talent_rank_registry', 'item_rarity_registry', 'bestiary_rank_registry'] as $registryKey) {
            if (!is_array($payload['rules'][$registryKey] ?? null)) {
                $errors[] = 'ARPG mechanic_profile requires rules.' . $registryKey . ' array.';
            }
        }
    }
    if ($entityKind === 'formula_profile') {
        $allowedGroups = ['damage', 'shield', 'heal', 'buff', 'debuff', 'control', 'utility', 'mobility', 'passive'];
        foreach ((array)($payload['rules']['entries'] ?? []) as $idx => $entry) {
            if (!is_array($entry)) {
                $errors[] = 'ARPG formula_profile entry #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            foreach (af_kb_arpg_formula_profile_errors($entry) as $error) $errors[] = 'entries.' . $idx . ': ' . $error;
            if (trim((string)($entry['key'] ?? '')) === '') {
                $errors[] = 'ARPG formula_profile entry #' . ($idx + 1) . ' requires key.';
            }
            if (trim((string)($entry['title'] ?? '')) === '') {
                $errors[] = 'ARPG formula_profile entry #' . ($idx + 1) . ' requires title.';
            }
            $group = trim((string)($entry['group'] ?? ''));
            if ($group === '' || !in_array($group, $allowedGroups, true)) {
                $errors[] = 'ARPG formula_profile entry #' . ($idx + 1) . ' has invalid group.';
            }
            if (trim((string)($entry['calc_family'] ?? '')) === '') {
                $errors[] = 'ARPG formula_profile entry #' . ($idx + 1) . ' requires calc_family.';
            }
        }
    }
    if ($entityKind === 'weapon_type') {
        foreach ((array)($payload['rules']['entries'] ?? []) as $idx => $entry) {
            if (!is_array($entry)) {
                $errors[] = 'ARPG weapon_type entry #' . ($idx + 1) . ' must be an object.';
                continue;
            }
            if (trim((string)($entry['key'] ?? '')) === '') {
                $errors[] = 'ARPG weapon_type entry #' . ($idx + 1) . ' requires key.';
            }
            if (trim((string)($entry['title'] ?? '')) === '') {
                $errors[] = 'ARPG weapon_type entry #' . ($idx + 1) . ' requires title.';
            }
            if (trim((string)($entry['default_range_profile'] ?? '')) === '') {
                $errors[] = 'ARPG weapon_type entry #' . ($idx + 1) . ' requires default_range_profile.';
            }
        }
    }
}

function af_kb_arpg_number_meets_minimum(mixed $value, int $minimum): bool
{
    return is_numeric($value) && is_finite((float)$value) && $value >= $minimum;
}

function af_kb_validate_arpg_entry_by_type(string $type, array $payload, array &$errors): array
{
    $typeDef = af_kb_arpg_type_definition($type);
    if (empty($typeDef)) {
        return $payload;
    }

    $isService = !empty($typeDef['service']);
    $payload = af_kb_validate_arpg_envelope($type, $payload, $isService, $errors);
    if (isset($typeDef['base_ep_field'])) {
        $field = $typeDef['base_ep_field'];
        $key = $field['key'];
        if (array_key_exists($key, $payload['rules'])) {
            $value = $payload['rules'][$key];
            if (af_kb_arpg_number_meets_minimum($value, $field['min'])) {
                $payload['rules'][$key] = $value + 0;
            } else {
                $errors[] = 'Base EP must be a finite non-negative number: rules.' . $key;
            }
        }
    }
    if ($type === 'arpg_item' && (isset($payload['rules']['implant']) || ($payload['rules']['item_kind'] ?? null) === 'implant')
        && !af_kb_implant_rules_valid($payload['rules'])) {
        $errors[] = af_kb_is_ru() ? 'Проверьте определение импланта в rules.implant.' : 'Check the implant definition in rules.implant.';
    }
    if ($type === 'arpg_item' && array_key_exists('pet_combat_consumable',$payload['rules'])
        && (!is_bool($payload['rules']['pet_combat_consumable']) || ($payload['rules']['pet_combat_consumable']
            && (isset($payload['rules']['pet_treat']) || ($payload['rules']['item']['item_kind'] ?? null) !== 'consumable')))) {
        $errors[] = 'pet_combat_consumable_invalid';
    }
    if ($type === 'arpg_item' && array_key_exists('pet_treat', $payload['rules'])
        && !af_kb_pet_treat_rules_valid($payload['rules'])) {
        $errors[] = 'pet_treat_definition_invalid';
    }
    if ($type === 'arpg_origin' && array_key_exists('anatomy',$payload['rules'])
        && !af_kb_anatomy_rules_valid($payload['rules']['anatomy'])) {
        $errors[] = af_kb_is_ru() ? 'Проверьте анатомический шаблон в rules.anatomy.' : 'Check the anatomical template in rules.anatomy.';
    }
    if ($type === 'arpg_ability') {
        $payload['rules'] = af_kb_arpg_omit_empty_ability_timing($payload['rules']);
        foreach (is_array($payload['rules']['effects'] ?? null) ? $payload['rules']['effects'] : [] as $index=>$effect) {
            if (is_array($effect)) $payload['rules']['effects'][$index] = af_kb_arpg_omit_empty_ability_timing($effect);
        }
    }
    af_kb_arpg_validate_math_fields((array)($payload['rules'] ?? []), $errors);
    af_kb_arpg_validate_element_fields((array)($payload['rules'] ?? []), $errors);
    af_kb_arpg_validate_status_fields((array)($payload['rules'] ?? []), $errors);
    if ($type === 'arpg_ability' && array_key_exists('ability_catalog', $payload['rules'])
        && !af_kb_ability_catalog_metadata_valid($payload['rules']['ability_catalog'])) {
        $errors[] = 'Invalid rules.ability_catalog metadata (expected version 1).';
    }

    if ($type === 'arpg_pet' && is_array($reference = $payload['rules']['bestiary'] ?? null)
        && $reference && !array_key_exists('definition_version',$reference)) {
        $bestiary = af_kb_pet_bestiary($reference,true);
        if ($bestiary !== null) {
            $payload['rules']['bestiary']['definition_version'] = array_intersect_key(
                $bestiary['definition_version'],array_flip(['declared_version','fingerprint']));
        }
    }

    if ($isService) {
        $payload['rules']['type_profile'] = 'service_mechanics';
        $serviceKind = (string)($payload['rules']['service_kind'] ?? '');
        af_kb_validate_arpg_service_entity($serviceKind, $payload, $errors);
    } else {
        $entityKind = (string)($typeDef['entity_kind'] ?? '');
        $payload['rules']['type_profile'] = $entityKind;
        af_kb_validate_arpg_public_entity($entityKind, $payload, $errors);
    }

    return $payload;
}

function af_kb_validate_rules_json_by_type(string $type, string $normalizedJson, array &$errors, ?string $mechanicKey = null): string
{
    $mechanic = af_kb_get_mechanic_profile($mechanicKey ?? af_kb_get_type_mechanic_key($type));
    $resolver = $mechanic['providers']['validator'] ?? 'af_kb_validate_rules_json_by_type_dnd';
    if (!is_string($resolver) || !function_exists($resolver)) {
        $resolver = 'af_kb_validate_rules_json_by_type_dnd';
    }

    return (string)$resolver($type, $normalizedJson, $errors);
}

function af_kb_item_root_fields(): array
{
    return ['item_kind', 'rarity', 'price', 'currency', 'weight', 'stack_max', 'slot', 'equip', 'weapon', 'ammo', 'gear', 'bonuses', 'passive_bonuses', 'augmentation', 'cyberware', 'tags', 'on_use', 'on_equip', 'requirements'];
}

function af_kb_item_bonus_allowed_types(): array
{
    return [
        'hp',
        'hp_max',
        'armor',
        'damage',
        'initiative',
        'speed',
        'carry',
        'ep',
        'attribute_points',
        'skill_points',
        'knowledge_slots',
        'language_slots',
        'str', 'dex', 'con', 'int', 'wis', 'cha',
    ];
}

function af_kb_normalize_item_bonus_rows($rows): array
{
    if (!is_array($rows)) {
        return [];
    }

    $allowedTypes = array_flip(af_kb_item_bonus_allowed_types());
    $normalized = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $type = trim((string)($row['type'] ?? $row['target'] ?? $row['stat'] ?? ''));
        if ($type === '') {
            continue;
        }
        if (isset($allowedTypes[$type])) {
            $target = $type;
            $type = 'resource';
        } else {
            $target = trim((string)($row['target'] ?? $row['stat'] ?? $row['attribute'] ?? $row['key'] ?? ''));
        }

        $value = isset($row['value']) ? (float)$row['value'] : (isset($row['amount']) ? (float)$row['amount'] : 0.0);
        if ($value == 0.0 && empty($row['notes']) && empty($row['conditions'])) {
            continue;
        }

        $normalized[] = [
            'type' => $type,
            'target' => $target,
            'mode' => trim((string)($row['mode'] ?? 'add')) ?: 'add',
            'value' => $value,
            'unit' => trim((string)($row['unit'] ?? '')),
            'conditions' => trim((string)($row['conditions'] ?? $row['condition'] ?? '')),
            'notes' => trim((string)($row['notes'] ?? '')),
        ];
    }

    return array_values($normalized);
}

function af_kb_normalize_item_rules_payload(array $payload): array
{
    $rootFields = af_kb_item_root_fields();
    $hasItem = isset($payload['item']) && is_array($payload['item']);

    $legacyRootSlot = trim((string)($payload['slot'] ?? ''));

    if (!$hasItem) {
        $item = [];
        foreach ($rootFields as $field) {
            if (array_key_exists($field, $payload)) {
                $item[$field] = $payload[$field];
            }
        }
        if ($item !== []) {
            $payload['item'] = $item;
        }
    }

    foreach ($rootFields as $field) {
        unset($payload[$field]);
    }

    if (!isset($payload['item']) || !is_array($payload['item'])) {
        $payload['item'] = [];
    }

    if (!isset($payload['item']['equip']) || !is_array($payload['item']['equip'])) {
        $payload['item']['equip'] = [];
    }

    $legacyItemSlot = trim((string)($payload['item']['slot'] ?? ''));
    if ($legacyRootSlot !== '' && trim((string)($payload['item']['equip']['slot'] ?? '')) === '') {
        $payload['item']['equip']['slot'] = $legacyRootSlot;
    }
    if ($legacyItemSlot !== '' && trim((string)($payload['item']['equip']['slot'] ?? '')) === '') {
        $payload['item']['equip']['slot'] = $legacyItemSlot;
    }

    unset($payload['item']['slot']);

    $item = (array)$payload['item'];
    $bonusSource = [];
    if (isset($item['bonuses']) && is_array($item['bonuses'])) {
        $bonusSource = $item['bonuses'];
    } elseif (isset($item['passive_bonuses']) && is_array($item['passive_bonuses'])) {
        $bonusSource = $item['passive_bonuses'];
    }

    $payload['item']['bonuses'] = af_kb_normalize_item_bonus_rows($bonusSource);
    unset($payload['item']['passive_bonuses']);

    return $payload;
}

function af_kb_item_augmentation_slots_allowed(): array
{
    return [
        'nervous_system',
        'circulatory_system',
        'immune_system',
        'integumentary_system',
        'operating_system',
        'skeleton',
        'arms',
        'hands',
        'legs',
        'eyes',
        'frontal_cortex',
        'cyberaudio',
    ];
}

function af_kb_prepare_item_payload_for_save(array $metaPayload, string $fallbackItemKind = ''): array
{
    $rules = $metaPayload['rules'] ?? [];
    if (!is_array($rules)) {
        $rules = [];
    }

    $rules = af_kb_normalize_item_rules_payload($rules);

    if (!isset($rules['item']) || !is_array($rules['item'])) {
        $rules['item'] = [];
    }

    $item = $rules['item'];

    $rulesItemKind = af_kb_normalize_item_kind((string)($item['item_kind'] ?? ''));
    $metaItemKind = af_kb_normalize_item_kind((string)($metaPayload['item_kind'] ?? ''));
    $fallbackItemKind = af_kb_normalize_item_kind($fallbackItemKind);

    $itemKind = $rulesItemKind !== ''
        ? $rulesItemKind
        : ($metaItemKind !== ''
            ? $metaItemKind
            : ($fallbackItemKind !== '' ? $fallbackItemKind : 'gear'));

    $item['item_kind'] = $itemKind;

    if (!isset($item['equip']) || !is_array($item['equip'])) {
        $item['equip'] = [];
    }
    if (!isset($item['augmentation']) || !is_array($item['augmentation'])) {
        $item['augmentation'] = [];
    }
    if (!isset($item['cyberware']) || !is_array($item['cyberware'])) {
        $item['cyberware'] = [];
    }

    $equipSlot = strtolower(trim((string)($item['equip']['slot'] ?? '')));
    if (strpos($equipSlot, 'consumable_') === 0) {
        $equipSlot = str_replace('consumable_', 'support_', $equipSlot);
    }

    $augmentationSlotsAllowed = af_kb_item_augmentation_slots_allowed();

    $augmentationSlot = trim((string)($item['augmentation']['slot'] ?? ''));
    $cyberwareSlot = trim((string)($item['cyberware']['slot'] ?? ''));

    if ($augmentationSlot === '' && $cyberwareSlot !== '') {
        $augmentationSlot = $cyberwareSlot;
    }
    if ($cyberwareSlot === '' && $augmentationSlot !== '') {
        $cyberwareSlot = $augmentationSlot;
    }

    $effectiveKind = $itemKind;
    if ($itemKind === 'unique') {
        $uniqueRole = af_kb_normalize_item_kind((string)($item['unique_role'] ?? $item['unique_base_kind'] ?? ''));
        if ($uniqueRole !== '') {
            $effectiveKind = $uniqueRole;
        }
    }

    if (
        $effectiveKind === 'augmentation'
        && $augmentationSlot === ''
        && $equipSlot !== ''
        && in_array($equipSlot, $augmentationSlotsAllowed, true)
    ) {
        $augmentationSlot = $equipSlot;
        $cyberwareSlot = $equipSlot;
        $equipSlot = '';
    }

    $item['equip']['slot'] = $equipSlot;
    $item['augmentation']['slot'] = $augmentationSlot;
    $item['cyberware']['slot'] = $cyberwareSlot;

    $rules['item'] = $item;
    $metaPayload['item_kind'] = $itemKind;
    $metaPayload['rules'] = $rules;

    return [
        'meta' => $metaPayload,
        'rules' => $rules,
        'item_kind' => $itemKind,
    ];
}

function af_kb_validate_item_slot_requirements(array $rulesData, array &$errors): array
{
    $rulesData = af_kb_normalize_item_rules_payload($rulesData);

    $item = is_array($rulesData['item'] ?? null) ? (array)$rulesData['item'] : [];
    $kind = af_kb_normalize_item_kind((string)($item['item_kind'] ?? ''));
    if ($kind === '') {
        $kind = 'gear';
    }
    $item['item_kind'] = $kind;

    $uniqueRole = af_kb_normalize_item_kind((string)($item['unique_role'] ?? $item['unique_base_kind'] ?? ''));
    $effectiveKind = $kind;
    if ($kind === 'unique' && $uniqueRole !== '') {
        $effectiveKind = $uniqueRole;
    }

    if (!isset($item['equip']) || !is_array($item['equip'])) {
        $item['equip'] = [];
    }
    if (!isset($item['augmentation']) || !is_array($item['augmentation'])) {
        $item['augmentation'] = [];
    }
    if (!isset($item['cyberware']) || !is_array($item['cyberware'])) {
        $item['cyberware'] = [];
    }

    $equipSlot = strtolower(trim((string)($item['equip']['slot'] ?? '')));
    if (strpos($equipSlot, 'consumable_') === 0) {
        $equipSlot = str_replace('consumable_', 'support_', $equipSlot);
    }

    $augmentationSlotsAllowed = af_kb_item_augmentation_slots_allowed();

    $slotByKind = [
        'armor' => ['head', 'body', 'hands', 'legs', 'feet', 'back', 'belt'],
        'weapon' => ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_ranged', 'weapon_melee'],
        'consumable' => ['', 'support_1', 'support_2', 'support_3', 'support_4'],
        'ammo' => ['ammo', 'ammo_pouch'],
        'gear' => ['', 'gear', 'accessory'],
        'artifact' => ['', 'artifact', 'accessory'],
        'unique' => ['', 'weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_ranged', 'weapon_melee', 'head', 'body', 'hands', 'legs', 'feet', 'back', 'belt', 'support_1', 'support_2', 'support_3', 'support_4', 'ammo', 'ammo_pouch', 'gear', 'artifact', 'accessory'],
    ];

    $augmentationSlot = strtolower(trim((string)($item['augmentation']['slot'] ?? '')));
    $cyberwareSlot = strtolower(trim((string)($item['cyberware']['slot'] ?? '')));

    if ($augmentationSlot === '' && $cyberwareSlot !== '') {
        $augmentationSlot = $cyberwareSlot;
    }
    if ($cyberwareSlot === '' && $augmentationSlot !== '') {
        $cyberwareSlot = $augmentationSlot;
    }

    if (
        $effectiveKind === 'augmentation'
        && $augmentationSlot === ''
        && $equipSlot !== ''
        && in_array($equipSlot, $augmentationSlotsAllowed, true)
    ) {
        $augmentationSlot = $equipSlot;
        $cyberwareSlot = $equipSlot;
    }

    if ($effectiveKind === 'augmentation') {
        if ($augmentationSlot !== '' && !in_array($augmentationSlot, $augmentationSlotsAllowed, true)) {
            $errors[] = 'item.augmentation.slot: incompatible with augmentation';
        }

        // Для аугментаций используем только dedicated-slot, а не equip.slot
        $equipSlot = '';
    } elseif ($kind === 'unique' && $uniqueRole === '') {
        $errors[] = 'item.unique_role: required for unique';
    } else {
        $allowed = $slotByKind[$effectiveKind] ?? [''];
        if ($equipSlot !== '' && !in_array($equipSlot, $allowed, true)) {
            $errors[] = 'item.equip.slot: incompatible with item_kind=' . $effectiveKind;
        }
        if (in_array($effectiveKind, ['armor', 'weapon'], true) && $equipSlot === '') {
            $errors[] = 'item.equip.slot: required for armor/weapon';
        }
    }

    $item['equip']['slot'] = $equipSlot;
    $item['augmentation']['slot'] = $augmentationSlot;
    $item['cyberware']['slot'] = $cyberwareSlot;

    $rulesData['item'] = $item;

    return $rulesData;
}

function af_kb_normalize_item_entries_bulk(): array
{
    global $db;

    $updated = 0;
    $seen = 0;

    $q = $db->simple_select('af_kb_entries', 'id, type', "type='item'");
    while ($entry = $db->fetch_array($q)) {
        $entryId = (int)($entry['id'] ?? 0);
        if ($entryId <= 0) {
            continue;
        }
        $seen++;

        $dataRow = $db->fetch_array($db->simple_select('af_kb_blocks', 'id, data_json', "entry_id={$entryId} AND block_key='data'", ['limit' => 1]));
        if (!$dataRow) {
            continue;
        }

        $raw = (string)($dataRow['data_json'] ?? '{}');
        $errors = [];
        $normalized = af_kb_validate_rules_json_by_type('item', af_kb_normalize_json($raw), $errors);
        $normalized = af_kb_normalize_json($normalized);
        if ($normalized === af_kb_normalize_json($raw)) {
            continue;
        }

        $db->update_query('af_kb_blocks', ['data_json' => $db->escape_string($normalized)], 'id=' . (int)$dataRow['id']);
        $updated++;
    }

    return ['seen' => $seen, 'updated' => $updated];
}

function af_kb_normalize_skill_payload(array $skillData): array
{
    $allowedStats = ['str', 'dex', 'con', 'int', 'wis', 'cha'];

    $keyStat = strtolower(trim((string)($skillData['key_stat'] ?? '')));
    $attribute = strtolower(trim((string)($skillData['attribute'] ?? '')));

    $canonical = '';
    if (in_array($keyStat, $allowedStats, true)) {
        $canonical = $keyStat;
    } elseif (in_array($attribute, $allowedStats, true)) {
        $canonical = $attribute;
    }

    if ($canonical !== '') {
        $skillData['key_stat'] = $canonical;
        $skillData['attribute'] = $canonical;
    } else {
        unset($skillData['key_stat'], $skillData['attribute']);
    }

    return $skillData;
}

function af_kb_validate_key_token(string $value): bool
{
    return (bool)preg_match('/^[a-z0-9_]+$/', $value);
}

function af_kb_trimmed_string($value, int $maxLen = 0): string
{
    $text = trim((string)$value);
    if ($maxLen > 0 && function_exists('mb_substr')) {
        return mb_substr($text, 0, $maxLen);
    }
    if ($maxLen > 0) {
        return substr($text, 0, $maxLen);
    }
    return $text;
}

function af_kb_normalize_grant_meta_fields(array $grant): array
{
    $meta = [];

    $titleRu = af_kb_trimmed_string($grant['title_ru'] ?? '', 500);
    $titleEn = af_kb_trimmed_string($grant['title_en'] ?? '', 500);
    $descRu = af_kb_trimmed_string($grant['desc_ru'] ?? '', 2000);
    $descEn = af_kb_trimmed_string($grant['desc_en'] ?? '', 2000);
    $unit = af_kb_trimmed_string($grant['unit'] ?? '', 16);
    $format = af_kb_trimmed_string($grant['format'] ?? '', 64);

    if ($titleRu !== '') {
        $meta['title_ru'] = $titleRu;
    }
    if ($titleEn !== '') {
        $meta['title_en'] = $titleEn;
    }
    if ($descRu !== '') {
        $meta['desc_ru'] = $descRu;
    }
    if ($descEn !== '') {
        $meta['desc_en'] = $descEn;
    }
    if ($unit !== '') {
        $meta['unit'] = $unit;
    }
    if ($format !== '') {
        $meta['format'] = $format;
    }

    return $meta;
}

function af_kb_normalize_traits_json($rawTraits, array &$errors): array
{
    $traits = $rawTraits;
    if (is_array($traits) && array_key_exists('schema', $traits)) {
        if ((string)($traits['schema'] ?? '') !== AF_KB_TRAITS_SCHEMA) {
            $errors[] = 'Traits JSON schema mismatch.';
        }
        $traits = $traits['traits'] ?? [];
    }
    if (!is_array($traits)) {
        $errors[] = 'Traits JSON must contain an array of traits.';
        return [];
    }

    $normalized = [];
    foreach ($traits as $index => $trait) {
        if (!is_array($trait)) {
            $errors[] = 'Trait #' . ($index + 1) . ' must be an object.';
            continue;
        }
        $key = trim((string)($trait['key'] ?? ''));
        if ($key !== '' && !af_kb_validate_key_token($key)) {
            $errors[] = 'Trait key must use [a-z0-9_].';
        }
        $titleRu = trim((string)($trait['title_ru'] ?? ''));
        $titleEn = trim((string)($trait['title_en'] ?? ''));
        if ($titleRu === '' && $titleEn === '') {
            $errors[] = 'Trait #' . ($index + 1) . ' requires title_ru or title_en.';
        }
        $normalized[] = [
            'key' => $key,
            'title_ru' => $titleRu,
            'title_en' => $titleEn,
            'desc_ru' => trim((string)($trait['desc_ru'] ?? '')),
            'desc_en' => trim((string)($trait['desc_en'] ?? '')),
            'tags' => isset($trait['tags']) && is_array($trait['tags']) ? array_values($trait['tags']) : [],
            'meta' => isset($trait['meta']) && is_array($trait['meta']) ? $trait['meta'] : [],
        ];
    }

    return $normalized;
}

function af_kb_normalize_grants_json($rawGrants, array &$errors): array
{
    $grants = $rawGrants;
    if (is_array($grants) && array_key_exists('schema', $grants)) {
        if ((string)($grants['schema'] ?? '') !== AF_KB_GRANTS_SCHEMA) {
            $errors[] = 'Grants JSON schema mismatch.';
        }
        $grants = $grants['grants'] ?? [];
    }
    if (!is_array($grants)) {
        $errors[] = 'Grants JSON must contain an array of grants.';
        return [];
    }

    $allowedOps = ['resource', 'skill', 'language', 'knowledge', 'item', 'resistance', 'sense', 'speed'];
    $allowedResourceKeys = ['hp', 'ep', 'skill_points', 'feat_points', 'perk_points', 'language_slots', 'knowledge_slots'];
    $normalized = [];
    foreach ($grants as $index => $grant) {
        if (!is_array($grant)) {
            $errors[] = 'Grant #' . ($index + 1) . ' must be an object.';
            continue;
        }
        $op = trim((string)($grant['op'] ?? ''));
        $legacyType = trim((string)($grant['type'] ?? ''));
        if ($op === '' && $legacyType !== '') {
            if ($legacyType === 'resource_gain') {
                $op = 'resource';
            } elseif ($legacyType === 'skill_rank') {
                $op = 'skill';
            } elseif ($legacyType === 'item_grant') {
                $op = 'item';
            } elseif ($legacyType === 'resistance_grant') {
                $op = 'resistance';
            } elseif ($legacyType === 'sense_grant') {
                $op = 'sense';
            } elseif ($legacyType === 'speed_grant') {
                $op = 'speed';
            } elseif ($legacyType === 'kb_grant') {
                $kbType = trim((string)($grant['kb_type'] ?? ''));
                if (in_array($kbType, ['skill', 'language', 'knowledge', 'item'], true)) {
                    $op = $kbType;
                }
            }
        }

        if (!in_array($op, $allowedOps, true)) {
            $errors[] = 'Grant #' . ($index + 1) . ' has unsupported op.';
            continue;
        }

        if ($op === 'resource') {
            $resourceKey = trim((string)($grant['key'] ?? $grant['resource'] ?? ''));
            if (!in_array($resourceKey, $allowedResourceKeys, true)) {
                $errors[] = 'Grant #' . ($index + 1) . ' resource requires valid key.';
                continue;
            }
            $mode = trim((string)($grant['mode'] ?? $grant['stack_mode'] ?? 'add'));
            if (!in_array($mode, ['add', 'set'], true)) {
                $mode = 'add';
            }
            $normalized[] = [
                'op' => 'resource',
                'key' => $resourceKey,
                'value' => (int)($grant['value'] ?? $grant['amount'] ?? 0),
                'mode' => $mode,
            ];
            continue;
        }

        if ($op === 'skill') {
            $skillKey = trim((string)($grant['key'] ?? $grant['skill_key'] ?? $grant['kb_key'] ?? ''));
            if ($skillKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' skill requires key.';
                continue;
            }
            $rankRaw = $grant['rank'] ?? $grant['skill_rank'] ?? $grant['value'] ?? 0;
            $rank = is_numeric($rankRaw) ? (int)$rankRaw : 0;
            $rank = max(0, min(4, $rank));
            $normalizedGrant = ['op' => 'skill', 'key' => $skillKey, 'rank' => $rank];
            if (isset($grant['rank_max']) && is_numeric($grant['rank_max'])) {
                $normalizedGrant['rank_max'] = max(0, (int)$grant['rank_max']);
            }
            $normalized[] = $normalizedGrant;
            continue;
        }


        if ($op === 'language') {
            $languageKey = trim((string)($grant['key'] ?? $grant['language_key'] ?? $grant['kb_key'] ?? ''));
            if ($languageKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' language requires key.';
                continue;
            }
            $normalized[] = ['op' => 'language', 'key' => $languageKey];
            continue;
        }

        if ($op === 'knowledge') {
            $knowledgeKey = trim((string)($grant['key'] ?? $grant['knowledge_key'] ?? $grant['kb_key'] ?? ''));
            if ($knowledgeKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' knowledge requires key.';
                continue;
            }
            $normalized[] = ['op' => 'knowledge', 'key' => $knowledgeKey];
            continue;
        }
        if ($op === 'item') {
            $itemKey = trim((string)($grant['key'] ?? $grant['kb_key'] ?? ''));
            if ($itemKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' item requires key.';
                continue;
            }
            $normalized[] = [
                'op' => 'item',
                'key' => $itemKey,
                'amount' => max(1, (int)($grant['amount'] ?? $grant['qty'] ?? 1)),
            ];
            continue;
        }

        if ($op === 'resistance') {
            $resistanceKey = trim((string)($grant['key'] ?? $grant['damage_type'] ?? ''));
            if ($resistanceKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' resistance requires key.';
                continue;
            }
            $normalizedGrant = [
                'op' => 'resistance',
                'key' => $resistanceKey,
                'value' => (int)($grant['value'] ?? 0),
            ];
            $normalizedGrant = array_merge($normalizedGrant, af_kb_normalize_grant_meta_fields($grant));
            $normalized[] = $normalizedGrant;
            continue;
        }

        if ($op === 'sense') {
            $senseKey = trim((string)($grant['key'] ?? $grant['sense_type'] ?? ''));
            if ($senseKey === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' sense requires key.';
                continue;
            }
            $normalizedGrant = [
                'op' => 'sense',
                'key' => $senseKey,
                'value' => (int)($grant['value'] ?? $grant['range'] ?? 0),
            ];
            $normalizedGrant = array_merge($normalizedGrant, af_kb_normalize_grant_meta_fields($grant));
            $normalized[] = $normalizedGrant;
            continue;
        }

        if ($op === 'speed') {
            $speedKind = trim((string)($grant['kind'] ?? $grant['speed_type'] ?? ''));
            if ($speedKind === '') {
                $errors[] = 'Grant #' . ($index + 1) . ' speed requires kind.';
                continue;
            }
            $mode = trim((string)($grant['mode'] ?? 'set'));
            if (!in_array($mode, ['set', 'add', 'max'], true)) {
                $mode = 'set';
            }
            $normalized[] = [
                'op' => 'speed',
                'kind' => $speedKind,
                'value' => (int)($grant['value'] ?? 0),
                'mode' => $mode,
            ];
        }
    }

    return $normalized;
}

function af_kb_get_entry_data_json(int $entryId): string
{
    global $db;

    if ($entryId <= 0) {
        return '{}';
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . $entryId, ['limit' => 1]));
    if (!$entry) {
        return '{}';
    }

    $rules = af_kb_get_rules_by_entry_id($entryId);
    if (!is_array($rules) || empty($rules)) {
        return '{}';
    }

    $json = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return '{}';
    }

    return af_kb_normalize_rules_json($json);
}

function af_kb_get_entry_data_json_for_editor(array $entry): string
{
    $metaRules = af_kb_extract_rules_from_meta_json((string)($entry['meta_json'] ?? '{}'));
    if (is_array($metaRules)) {
        $json = json_encode($metaRules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            return af_kb_normalize_rules_json($json);
        }
    }

    $legacyCandidates = [];
    $legacyCandidates[] = trim((string)($entry['data_json'] ?? ''));

    $entryId = (int)($entry['id'] ?? 0);
    if ($entryId > 0) {
        $blocksMap = af_kb_migration_discover_block_columns();
        $found = af_kb_migration_find_rules_in_blocks($entryId, $blocksMap);
        $legacyCandidates[] = trim((string)($found['raw'] ?? ''));
    }

    foreach ($legacyCandidates as $candidate) {
        if ($candidate === '' || !af_kb_validate_json($candidate)) {
            continue;
        }
        $decoded = json_decode($candidate, true);
        if (!is_array($decoded)) {
            continue;
        }
        return af_kb_normalize_rules_json($candidate);
    }

    return '{}';
}

function af_kb_extract_rules_from_meta_json(string $metaJson): ?array
{
    $meta = af_kb_decode_json($metaJson);
    if (!is_array($meta)) {
        return null;
    }

    $rules = $meta['rules'] ?? null;
    if (!is_array($rules)) {
        return null;
    }

    if (!isset($rules['schema']) && !isset($rules['type_profile'])) {
        return null;
    }

    return $rules;
}

/** B3 data schemas, not a status/event/combat interpreter. No defaults on legacy rows. */
function af_kb_arpg_mechanics_contract(): array
{
    return [
        'stat_aliases' => ['status_resist'=>'status_resistance'],
        'schema' => 'af_kb.arpg.mechanic.v1', 'time_units' => ['own_turn', 'target_turn', 'round'],
        'events' => ['on_apply', 'on_turn_start', 'on_turn_end', 'on_round_end', 'on_expire'],
        'service_optional_fields' => ['condition_ref' => 'condition_ref?', 'effect_ref' => 'effect_ref', 'priority' => 'integer', 'limits' => 'counts', 'formula_refs' => 'formula_ref[]'],
        'services' => [
            'status_def' => ['type' => 'token', 'duration' => 'time', 'phase' => 'token', 'decrement' => 'counter', 'repeat_rule' => 'token', 'max_stacks' => 'positive_integer', 'removal_conditions' => 'condition_ref[]', 'expiry_conditions' => 'condition_ref[]', 'immunities' => 'scope[]', 'resistances' => 'resistance[]', 'periodic_effects' => 'periodic[]', 'formula_refs' => 'formula_ref[]', 'events' => 'events'],
            'trigger_template' => ['event' => 'token', 'condition_ref' => 'condition_ref?', 'effect_ref' => 'effect_ref', 'priority' => 'integer', 'limits' => 'counts', 'formula_refs' => 'formula_ref[]'],
            'condition_template' => ['predicate' => 'predicate'],
            'modifier_template' => ['modifier' => 'math_modifier'],
            'scaling_table' => ['input' => 'token', 'unit' => 'token', 'rows' => 'scaling_rows', 'interpolation' => 'token', 'out_of_range' => 'token', 'formula_refs' => 'formula_ref[]'],
            'action_def' => ['action' => 'acs_action'],
            'combat_template' => ['phases' => 'token[]', 'limits' => 'counts', 'formula_refs' => 'formula_ref[]'],
            'resource_def' => ['resource_key' => 'token', 'unit' => 'token'],
        ],
        'public_fields' => [
            'action_cost' => 'nonnegative_number', 'target_count' => 'target_count', 'application_conditions' => 'condition_ref[]', 'application_mode' => 'token', 'summon' => 'summon', 'usage_limits' => 'counts', 'timing' => 'timing', 'costs' => 'cost[]',
            'equip_requirements' => 'condition_ref[]', 'slot_restrictions' => 'slots', 'on_equip' => 'effects', 'on_unequip' => 'effects', 'consumption_type' => 'token', 'use_ability_ref' => 'ability_ref', 'formula_refs' => 'formula_ref[]',
        ],
    ];
}

/** Small structural validator. Ref/phase/unit tokens describe author choices, not rules. */
function af_kb_arpg_mechanics_value_errors($value, string $type, string $path, array &$errors, int $depth = 0): void
{
    if ($depth > 12) { $errors[] = $path . ': structure depth exceeded'; return; }
    if ($type === 'acs_action') {
        require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/ActionDefinition.php';
        try {
            new AF_ACS_ActionDefinition(is_array($value)?$value:[],af_kb_arpg_acs_fingerprint($value));
        } catch (RuntimeException|DomainException|TypeError) {
            $errors[] = $path . ': invalid ACS action definition';
        }
        return;
    }
    if (str_ends_with($type, '?')) {
        if ($value === null) return;
        $type = substr($type, 0, -1);
    }
    if (str_ends_with($type, '[]')) {
        if (!is_array($value) || !array_is_list($value) || count($value) > 128) { $errors[] = $path . ': list of at most 128 rows required'; return; }
        foreach ($value as $index => $item) af_kb_arpg_mechanics_value_errors($item, substr($type, 0, -2), $path . '.' . $index, $errors, $depth + 1);
        return;
    }
    if ($type === 'token' || $type === 'ability_ref') {
        if (!af_kb_arpg_math_token($value)) $errors[] = $path . ': token required';
        return;
    }
    if ($type === 'version') {
        if (!is_string($value) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D', $value) !== 1) $errors[] = $path . ': explicit version required';
        return;
    }
    if ($type === 'condition_ref') {
        if (!is_string($value) || !str_starts_with($value, 'condition_template:') || !af_kb_arpg_validate_ref_string($value)) $errors[] = $path . ': condition_template:key required';
        return;
    }
    if (in_array($type, ['number', 'integer', 'positive_integer', 'nonnegative_number'], true)) {
        if (($type === 'number' && !af_kb_arpg_math_number($value)) || ($type === 'nonnegative_number' && (!af_kb_arpg_math_number($value) || $value < 0)) || (in_array($type, ['integer', 'positive_integer'], true) && (!is_int($value) || ($type === 'positive_integer' && $value < 1)))) $errors[] = $path . ': invalid numeric value';
        return;
    }
    if ($type === 'math_modifier') {
        foreach (af_kb_arpg_math_modifier_errors($value) as $error) $errors[] = $path . ': ' . $error;
        return;
    }
    if (!is_array($value)) { $errors[] = $path . ': object required'; return; }
    $shapes = [
        'time' => ['value' => 'nonnegative_number', 'unit' => 'token'],
        'counter' => ['event' => 'token', 'amount' => 'nonnegative_number'],
        'formula_ref' => ['key' => 'token', 'version' => 'version'],
        'effect_ref' => ['type' => 'token', 'key' => 'token', 'effect_index' => 'integer'],
        'scope' => ['scope' => 'token', 'key' => 'token'],
        'resistance' => ['scope' => 'token', 'unit' => 'token', 'value' => 'number'],
        'periodic' => ['effect' => 'effect_ref', 'period' => 'time', 'phase' => 'token'],
        'target_count' => ['min' => 'integer', 'max' => 'integer'],
        'summon' => ['bestiary_key' => 'token', 'count' => 'positive_integer'],
        'slots' => ['allowed' => 'token[]', 'blocked' => 'token[]'],
    ];
    if (isset($shapes[$type])) {
        foreach ($shapes[$type] as $field => $fieldType) {
            if (!array_key_exists($field, $value)) $errors[] = $path . '.' . $field . ': required';
            else af_kb_arpg_mechanics_value_errors($value[$field], $fieldType, $path . '.' . $field, $errors, $depth + 1);
        }
    }
    if ($type === 'time' && !in_array($value['unit'] ?? null, af_kb_arpg_mechanics_contract()['time_units'], true)) $errors[] = $path . ': unknown time unit';
    if ($type === 'counter' && !in_array($value['event'] ?? null, af_kb_arpg_mechanics_contract()['events'], true)) $errors[] = $path . ': unknown counter event';
    if ($type === 'effect_ref' && (!in_array($value['type'] ?? null, ['arpg_ability', 'arpg_item', 'arpg_bestiary'], true) || !is_int($value['effect_index'] ?? null) || $value['effect_index'] < 0)) $errors[] = $path . ': invalid effect reference';
    if ($type === 'target_count' && (isset($value['min'], $value['max'])) && (!is_int($value['min']) || !is_int($value['max']) || $value['min'] < 0 || $value['min'] > $value['max'])) $errors[] = $path . ': invalid target bounds';
    if ($type === 'resistance') {
        foreach (['damage_type', 'element', 'status_key'] as $field) if (isset($value[$field])) af_kb_arpg_mechanics_value_errors($value[$field], 'token', $path . '.' . $field, $errors, $depth + 1);
    }
    if ($type === 'summon' && array_key_exists('duration', $value)) af_kb_arpg_mechanics_value_errors($value['duration'], 'time', $path . '.duration', $errors, $depth + 1);
    if ($type === 'counts') foreach ($value as $key => $limit) {
        if (!af_kb_arpg_math_token($key) || !is_int($limit) || $limit < 0) $errors[] = $path . ': named nonnegative integer limits required';
    }
    if ($type === 'events') foreach ($value as $event => $effects) {
        if (!in_array($event, af_kb_arpg_mechanics_contract()['events'], true)) $errors[] = $path . ': unknown status event';
        af_kb_arpg_mechanics_value_errors($effects, 'effect_ref[]', $path . '.' . $event, $errors, $depth + 1);
    }
    if ($type === 'timing') foreach ($value as $field => $time) {
        if (!in_array($field, ['cooldown', 'recharge', 'period', 'decrement'], true)) $errors[] = $path . ': unknown timing field';
        else af_kb_arpg_mechanics_value_errors($time, $field === 'decrement' ? 'counter' : 'time', $path . '.' . $field, $errors, $depth + 1);
    }
    if ($type === 'cost') {
        if (!in_array($value['kind'] ?? null, ['resource', 'item'], true) || !in_array($value['timing'] ?? null, ['use', 'sustain'], true)) $errors[] = $path . ': explicit cost kind/timing required';
        $field = ($value['kind'] ?? null) === 'item' ? 'item_key' : 'resource_key';
        af_kb_arpg_mechanics_value_errors($value[$field] ?? null, 'token', $path . '.' . $field, $errors, $depth + 1);
        af_kb_arpg_mechanics_value_errors($value['value'] ?? null, 'nonnegative_number', $path . '.value', $errors, $depth + 1);
        if (($value['kind'] ?? null) === 'item' && (!is_int($value['value'] ?? null))) $errors[] = $path . ': item count must be integer';
        if (($value['timing'] ?? null) === 'sustain' || array_key_exists('period', $value)) af_kb_arpg_mechanics_value_errors($value['period'] ?? null, 'time', $path . '.period', $errors, $depth + 1);
    }
    if ($type === 'scaling_rows') {
        if (!array_is_list($value) || count($value) > 128 || !$value) $errors[] = $path . ': nonempty ordered rows required';
        $previous = null;
        foreach ($value as $row) {
            if (!is_array($row) || !af_kb_arpg_math_number($row['at'] ?? null) || !af_kb_arpg_math_number($row['value'] ?? null)) { $errors[] = $path . ': numeric at/value required'; continue; }
            if ($previous !== null && $row['at'] <= $previous) $errors[] = $path . ': strictly ascending at values required';
            $previous = $row['at'];
        }
    }
    if ($type === 'predicate') {
        $op = $value['operator'] ?? null;
        if (in_array($op, ['all', 'any', 'not'], true)) {
            if (array_diff(array_keys($value), ['operator', 'conditions'])) $errors[] = $path . ': unknown predicate fields';
            if (!is_array($value['conditions'] ?? null) || !array_is_list($value['conditions']) || !count($value['conditions']) || count($value['conditions']) > 8 || ($op === 'not' && count($value['conditions']) !== 1)) { $errors[] = $path . ': invalid predicate arity'; return; }
            foreach ($value['conditions'] as $index => $child) af_kb_arpg_mechanics_value_errors($child, 'predicate', $path . '.' . $index, $errors, $depth + 1);
        } else {
            if (array_diff(array_keys($value), ['operator', 'input', 'value']) || !in_array($op, ['eq', 'neq', 'lt', 'lte', 'gt', 'gte'], true) || !af_kb_arpg_math_token($value['input'] ?? null) || !array_key_exists('value', $value) || (!is_string($value['value']) && !is_bool($value['value']) && !af_kb_arpg_math_number($value['value']))) $errors[] = $path . ': invalid comparison predicate';
        }
    }
}

function af_kb_arpg_service_mechanics_errors(string $kind, $entry): array
{
    $contract = af_kb_arpg_mechanics_contract();
    if (!is_array($entry) || ($entry['schema'] ?? null) !== $contract['schema']) return [];
    $errors = [];
    if (!isset($contract['services'][$kind])) return ['unsupported mechanic kind'];
    foreach (['key', 'version'] as $field) if (!is_string($entry[$field] ?? null) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D', $entry[$field]) !== 1) $errors[] = $field . ': explicit key/version required';
    foreach ($contract['services'][$kind] as $field => $type) {
        if (!array_key_exists($field, $entry)) $errors[] = $field . ': required';
        else af_kb_arpg_mechanics_value_errors($entry[$field], $type, $field, $errors);
    }
    foreach ($contract['service_optional_fields'] as $field => $type) if (!isset($contract['services'][$kind][$field]) && array_key_exists($field, $entry)) af_kb_arpg_mechanics_value_errors($entry[$field], $type, $field, $errors);
    af_kb_arpg_math_bounds($entry, $errors, $kind);
    if ($kind === 'scaling_table' && (!in_array($entry['interpolation'] ?? null, ['none', 'step', 'linear'], true) || !in_array($entry['out_of_range'] ?? null, ['error', 'clamp'], true))) $errors[] = 'scaling_table: unsupported explicit interpolation/boundary rule';
    return $errors;
}

/** Public additions are optional; validate only explicitly supplied fields. */
function af_kb_arpg_public_mechanics_errors(array $rules, int $depth = 0): array
{
    if ($depth > 4) return ['mechanics nesting limit exceeded'];
    $errors = [];
    foreach (af_kb_arpg_mechanics_contract()['public_fields'] as $field => $type) {
        if (!array_key_exists($field, $rules)) continue;
        if ($field === 'action_cost' && ($rules[$field] === '' || (is_string($rules[$field]) && is_numeric($rules[$field]) && is_finite((float)$rules[$field]) && (float)$rules[$field] >= 0))) continue;
        if ($type === 'effects') {
            if (!is_array($rules[$field]) || !array_is_list($rules[$field])) $errors[] = $field . ': effect list required';
            else {
                $issues = [];
                af_kb_arpg_acs_ability(['effects' => $rules[$field]], $field, $issues);
                foreach ($issues as $issue) if ($issue['severity'] === 'error') $errors[] = $field . ': ' . $issue['code'];
            }
            continue;
        }
        af_kb_arpg_mechanics_value_errors($rules[$field], $type, $field, $errors);
    }
    foreach (['character_abilities', 'ability_keys'] as $field) foreach (is_array($rules[$field] ?? null) ? $rules[$field] : [] as $index => $ability) {
        if (is_array($ability)) foreach (af_kb_arpg_public_mechanics_errors($ability, $depth + 1) as $error) $errors[] = $field . '.' . $index . ': ' . $error;
    }
    return $errors;
}

function af_kb_arpg_mechanics_reference(string $kind, array $reference, array $definition, string $path, array &$diagnostics): array
{
    if (($definition['schema'] ?? null) !== af_kb_arpg_mechanics_contract()['schema']) {
        // B2 math-modifier contracts already have their own validator.
        if ($kind === 'modifier_template' && ($definition['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) return $reference;
        af_kb_arpg_acs_diagnostic($diagnostics, 'mechanic_contract_missing', $path);
        return $reference + ['definition' => $definition, 'executable' => false];
    }
    $errors = af_kb_arpg_service_mechanics_errors($kind, $definition);
    foreach ($errors as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_mechanic_contract', 'path' => $path, 'detail' => $error];
    return array_merge($reference, ['resolved' => !$errors, 'definition' => $definition, 'definition_version' => ['version' => $definition['version'] ?? null, 'fingerprint' => af_kb_arpg_acs_fingerprint($definition)], 'executable' => false]);
}

/** B1 reference lookup, no recursive expansion and no event interpretation. */
function af_kb_arpg_mechanics_links($value, string $type, string $path, array &$diagnostics): array
{
    if ($value === null) return [];
    if (str_ends_with($type, '?')) $type = substr($type, 0, -1);
    $links = [];
    if (str_ends_with($type, '[]') && is_array($value)) {
        foreach ($value as $index => $item) $links[$index] = af_kb_arpg_mechanics_links($item, substr($type, 0, -2), $path . '.' . $index, $diagnostics);
    } elseif ($type === 'condition_ref' && is_string($value) && str_starts_with($value, 'condition_template:')) {
        $links = af_kb_arpg_acs_reference('condition_template', substr($value, 19), $path, $diagnostics);
    } elseif ($type === 'ability_ref' && is_string($value)) {
        $links = af_kb_arpg_acs_reference('arpg_ability', $value, $path, $diagnostics);
    } elseif ($type === 'formula_ref' && is_array($value) && is_string($value['key'] ?? null)) {
        $links = af_kb_arpg_acs_reference('formula_def', $value['key'], $path, $diagnostics);
        if (isset($links['formula']) && $links['formula']['version'] !== ($value['version'] ?? null)) { af_kb_arpg_acs_diagnostic($diagnostics, 'formula_version_mismatch', $path); $links['formula'] = null; }
    } elseif ($type === 'effect_ref' && is_array($value) && is_string($value['type'] ?? null) && is_string($value['key'] ?? null)) {
        $row = af_kb_arpg_acs_lookup($value['type'], $value['key']);
        $source = $row ? af_kb_arpg_acs_source($row, $diagnostics) : ['rules' => []];
        $index = $value['effect_index'] ?? null;
        if (!$row || (isset($row['active']) && !$row['active']) || !is_int($index) || !is_array($source['rules']['effects'][$index] ?? null)) af_kb_arpg_acs_diagnostic($diagnostics, 'effect_reference_unresolved', $path);
        else {
            $ability = $source['rules'];
            $ability['effects'] = [$source['rules']['effects'][$index]];
            $prepared = af_kb_arpg_acs_ability($ability, $path, $diagnostics);
            if (!$prepared['effects']) af_kb_arpg_acs_diagnostic($diagnostics, 'effect_reference_unresolved', $path);
            $links = ['source' => $value, 'effect' => $prepared['effects'][0] ?? null, 'fingerprint' => af_kb_arpg_acs_fingerprint($source['rules']['effects'][$index]), 'executable' => false];
        }
    } elseif ($type === 'events' && is_array($value)) {
        foreach ($value as $event => $effects) $links[$event] = af_kb_arpg_mechanics_links($effects, 'effect_ref[]', $path . '.' . $event, $diagnostics);
    } elseif ($type === 'periodic' && is_array($value)) {
        $links = af_kb_arpg_mechanics_links($value['effect'] ?? null, 'effect_ref', $path . '.effect', $diagnostics);
    } elseif ($type === 'cost' && is_array($value)) {
        $kind = ($value['kind'] ?? null) === 'item' ? 'arpg_item' : 'resource_def';
        $key = $value[($value['kind'] ?? null) === 'item' ? 'item_key' : 'resource_key'] ?? null;
        $links = af_kb_arpg_acs_reference($kind, $key, $path, $diagnostics);
    } elseif ($type === 'summon' && is_array($value)) {
        $links = af_kb_arpg_acs_reference('arpg_bestiary', $value['bestiary_key'] ?? null, $path, $diagnostics);
    } elseif ($type === 'math_modifier' && is_array($value)) {
        $links = af_kb_arpg_math_modifier_references(['math_modifiers' => [$value]], $path, $diagnostics);
    }
    return $links;
}

/** Additive projection of explicit B3 fields; all evaluation remains outside KB. */
function af_kb_arpg_normalize_mechanics_contracts(array $rules, array $normalized, array &$diagnostics): array
{
    foreach (af_kb_arpg_public_mechanics_errors($rules) as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_mechanic_field', 'path' => 'definition', 'detail' => $error];
    $contract = af_kb_arpg_mechanics_contract();
    foreach ($contract['public_fields'] as $field => $type) if (array_key_exists($field, $rules)) {
        $normalized[$field] = $rules[$field];
        if ($type === 'effects' && is_array($rules[$field])) $normalized[$field] = af_kb_arpg_acs_ability(['effects' => $rules[$field]], $field, $diagnostics)['effects'];
        else $normalized['mechanic_references'][$field] = af_kb_arpg_mechanics_links($rules[$field], $type, $field, $diagnostics);
    }
    $legacyCosts = [];
    foreach (is_array($rules['resources'] ?? null) ? $rules['resources'] : [] as $index => $resource) {
        if (is_array($resource) && ($resource['op'] ?? null) === 'spend') $legacyCosts[] = ['kind' => 'resource', 'resource_key' => $resource['resource_key'] ?? null, 'value' => $resource['value'] ?? null, 'legacy_per' => $resource['per'] ?? null, 'source' => 'resources.' . $index, 'raw' => $resource];
    }
    $hasSingleCost = array_key_exists('cost_value', $rules) && $rules['cost_value'] !== '' && $rules['cost_value'] !== null;
    if ($hasSingleCost && $legacyCosts) af_kb_arpg_acs_diagnostic($diagnostics, 'cost_source_conflict', 'costs');
    if ($hasSingleCost && !$legacyCosts) $legacyCosts[] = ['kind' => 'resource', 'resource_key' => $rules['cost_resource'] ?? null, 'value' => $rules['cost_value'], 'source' => 'cost_value'];
    if (array_key_exists('costs', $rules) && $legacyCosts) af_kb_arpg_acs_diagnostic($diagnostics, 'cost_source_conflict', 'costs');
    if (!array_key_exists('costs', $rules) && $legacyCosts) {
        $normalized['costs'] = $legacyCosts;
        af_kb_arpg_acs_diagnostic($diagnostics, 'legacy_cost_timing_unspecified', 'costs', 'warning');
    }
    foreach (['cooldown' => ['cooldown_value', 'cooldown', 'cooldown_unit'], 'duration' => ['duration_value', 'duration', 'duration_unit']] as $timer => $fields) {
        foreach (array_slice($fields, 0, 2) as $field) if (array_key_exists($field, $rules) && $rules[$field] !== '') {
            $normalized['legacy_timing'][$timer] = ['value' => $rules[$field], 'unit' => $rules[$fields[2]] ?? null, 'source' => $field];
            break;
        }
    }
    if (isset($rules['combat_stats']) && is_array($rules['effects'] ?? null)) $normalized['effects'] = af_kb_arpg_acs_ability($rules, 'bestiary', $diagnostics)['effects'];
    $kind = $rules['service_kind'] ?? null;
    $seen = [];
    if (is_string($kind) && isset($contract['services'][$kind])) foreach (is_array($rules['entries'] ?? null) ? $rules['entries'] : [] as $index => $definition) {
        if (!is_array($definition)) continue;
        if ($kind === 'modifier_template' && ($definition['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) continue;
        if (($definition['schema'] ?? null) === $contract['schema']) {
            if (!array_is_list($rules['entries']) || count($rules['entries']) > 128 || (is_string($definition['key'] ?? null) && isset($seen[$definition['key']]))) af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_mechanic_contract', 'entries.' . $index);
            if (is_string($definition['key'] ?? null)) $seen[$definition['key']] = true;
        }
        $reference = af_kb_arpg_mechanics_reference($kind, [], $definition, 'entries.' . $index, $diagnostics);
        foreach ($contract['services'][$kind] + $contract['service_optional_fields'] as $field => $type) if (isset($definition[$field])) $reference['references'][$field] = af_kb_arpg_mechanics_links($definition[$field], $type, 'entries.' . $index . '.' . $field, $diagnostics);
        $normalized['mechanics_definitions'][$index] = $reference;
    }
    return $normalized;
}

/** B2 describes mathematics; these helpers validate data and never evaluate it. */
function af_kb_arpg_math_contract(): array
{
    return [
        'formula_schema' => 'af_kb.arpg.formula.v1',
        'modifier_schema' => 'af_kb.arpg.math-modifier.v1',
        'input_types' => ['number', 'integer'],
        'rounding' => ['none', 'floor', 'ceil', 'truncate', 'half_up', 'half_even'],
        'ast_operators' => ['add' => [2, 2], 'subtract' => [2, 2], 'multiply' => [2, 2], 'divide' => [2, 2], 'negate' => [1, 1], 'min' => [2, 8], 'max' => [2, 8]],
        'modifier_operations' => ['add_flat', 'add_relative_percent', 'multiply', 'set', 'clamp_min', 'clamp_max'],
        'formula_fields' => ['key', 'version', 'inputs', 'expression', 'output_type', 'output_unit', 'rounding', 'min_value', 'max_value', 'notes', 'active'],
        'modifier_fields' => ['schema', 'stat_key', 'operation', 'value', 'unit', 'phase', 'priority', 'condition_ref', 'min_value', 'max_value'],
    ];
}

function af_kb_arpg_math_number($value): bool
{
    return (is_int($value) || is_float($value)) && is_finite((float)$value);
}

function af_kb_arpg_math_token($value): bool
{
    return is_string($value) && preg_match('/^[a-zA-Z][a-zA-Z0-9_.\/-]{0,63}$/D', $value) === 1;
}

function af_kb_arpg_math_bounds(array $row, array &$errors, string $path): void
{
    foreach (['min_value', 'max_value'] as $field) {
        if (array_key_exists($field, $row) && !af_kb_arpg_math_number($row[$field])) $errors[] = $path . '.' . $field . ': finite JSON number required';
    }
    if (isset($row['min_value'], $row['max_value']) && af_kb_arpg_math_number($row['min_value']) && af_kb_arpg_math_number($row['max_value']) && $row['min_value'] > $row['max_value']) $errors[] = $path . ': min_value exceeds max_value';
}

/** AST grammar only: bounded size/depth, exact node fields, declared numeric inputs. */
function af_kb_arpg_validate_formula_ast($node, array $inputs, array &$errors, int &$nodes, int $depth = 0): void
{
    if (++$nodes > 256 || $depth > 16) {
        $errors[] = 'expression: AST limit exceeded';
        return;
    }
    if (!is_array($node) || !isset($node['type']) || !is_string($node['type'])) {
        $errors[] = 'expression: typed AST object required (strings/PHP are not accepted)';
        return;
    }
    $fields = ['literal' => ['type', 'value'], 'input' => ['type', 'name'], 'operation' => ['type', 'operator', 'args']][$node['type']] ?? null;
    if ($fields === null || array_diff(array_keys($node), $fields) || array_diff($fields, array_keys($node))) {
        $errors[] = 'expression: unknown node type or fields';
        return;
    }
    if ($node['type'] === 'literal') {
        if (!af_kb_arpg_math_number($node['value'])) $errors[] = 'expression.literal: finite JSON number required';
    } elseif ($node['type'] === 'input') {
        if (!is_string($node['name']) || !array_key_exists($node['name'], $inputs)) $errors[] = 'expression.input: undeclared input';
    } else {
        $arity = is_string($node['operator']) ? (af_kb_arpg_math_contract()['ast_operators'][$node['operator']] ?? null) : null;
        if (!$arity || !is_array($node['args']) || !array_is_list($node['args']) || count($node['args']) < $arity[0] || count($node['args']) > $arity[1]) {
            $errors[] = 'expression.operation: unsupported operator or arity';
            return;
        }
        foreach ($node['args'] as $arg) {
            if ($nodes >= 256) { $errors[] = 'expression: AST limit exceeded'; break; }
            af_kb_arpg_validate_formula_ast($arg, $inputs, $errors, $nodes, $depth + 1);
        }
    }
}

function af_kb_arpg_formula_definition_errors($definition): array
{
    $errors = [];
    if (!is_array($definition)) return ['formula_def: object required'];
    $contract = af_kb_arpg_math_contract();
    if (array_diff(array_keys($definition), $contract['formula_fields'])) $errors[] = 'formula_def: unknown fields';
    foreach (['key', 'version', 'inputs', 'expression', 'output_type', 'output_unit', 'rounding', 'notes'] as $field) {
        if (!array_key_exists($field, $definition)) $errors[] = 'formula_def.' . $field . ': required';
    }
    if (!is_string($definition['key'] ?? null) || preg_match('/^[a-z][a-z0-9_-]{1,63}$/D', $definition['key']) !== 1) $errors[] = 'formula_def.key: invalid key';
    if (!is_string($definition['version'] ?? null) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/D', $definition['version']) !== 1) $errors[] = 'formula_def.version: explicit content version required';
    $inputs = $definition['inputs'] ?? null;
    if (!is_array($inputs) || ($inputs !== [] && array_is_list($inputs)) || count($inputs) > 64) {
        $errors[] = 'formula_def.inputs: map of at most 64 typed inputs required';
        $inputs = [];
    }
    foreach ($inputs as $name => $type) {
        if (!is_string($name) || preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $name) !== 1 || !in_array($type, $contract['input_types'], true)) $errors[] = 'formula_def.inputs: invalid name or numeric type';
    }
    $nodes = 0;
    af_kb_arpg_validate_formula_ast($definition['expression'] ?? null, $inputs, $errors, $nodes);
    if (!in_array($definition['output_type'] ?? null, $contract['input_types'], true)) $errors[] = 'formula_def.output_type: numeric type required';
    if (!af_kb_arpg_math_token($definition['output_unit'] ?? null)) $errors[] = 'formula_def.output_unit: explicit unit token required';
    if (!in_array($definition['rounding'] ?? null, $contract['rounding'], true)) $errors[] = 'formula_def.rounding: explicit supported rounding required';
    if (!is_string($definition['notes'] ?? null)) $errors[] = 'formula_def.notes: string required';
    if (array_key_exists('active', $definition) && !in_array($definition['active'], [true, false, 0, 1], true)) $errors[] = 'formula_def.active: boolean or 0/1 required';
    af_kb_arpg_math_bounds($definition, $errors, 'formula_def');
    return $errors;
}

/** Optional binding syntax only. Missing bindings remain valid legacy profile storage. */
function af_kb_arpg_formula_profile_errors(array $profile): array
{
    $errors = [];
    foreach (['formula_def_key', 'formula_def_version'] as $field) {
        if (array_key_exists($field, $profile) && !is_string($profile[$field])) $errors[] = 'formula_profile.' . $field . ': string required';
    }
    $key = $profile['formula_def_key'] ?? '';
    $version = $profile['formula_def_version'] ?? '';
    if (array_key_exists('output_stat_key', $profile) && $profile['output_stat_key'] !== 'ep') {
        $errors[] = 'formula_profile.output_stat_key: expected ep';
    }
    if ($key !== '' || $version !== '' || array_key_exists('output_stat_key', $profile)) {
        if (!is_string($key) || preg_match('/^[a-z][a-z0-9_-]{1,63}$/D', $key) !== 1) $errors[] = 'formula_profile.formula_def_key: invalid key';
        if (!is_string($version) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/D', $version) !== 1) $errors[] = 'formula_profile.formula_def_version: pinned version required';
    }
    if (array_key_exists('parameters', $profile)) {
        if (!is_array($profile['parameters']) || ($profile['parameters'] !== [] && array_is_list($profile['parameters']))) {
            $errors[] = 'formula_profile.parameters: named numeric map required';
        } else {
            foreach ($profile['parameters'] as $name => $value) {
                if (!is_string($name) || preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $name) !== 1 || !af_kb_arpg_math_number($value)) $errors[] = 'formula_profile.parameters: invalid name or finite numeric value';
            }
        }
    }
    return $errors;
}

function af_kb_arpg_math_modifier_errors($modifier): array
{
    if (!is_array($modifier)) return ['math_modifier: object required'];
    $errors = [];
    $contract = af_kb_arpg_math_contract();
    if (array_diff(array_keys($modifier), $contract['modifier_fields'])) $errors[] = 'math_modifier: unknown fields';
    if (($modifier['schema'] ?? null) !== $contract['modifier_schema']) $errors[] = 'math_modifier.schema: explicit opt-in required';
    if (!is_string($modifier['stat_key'] ?? null) || !array_key_exists(af_kb_arpg_storage_stat_key($modifier['stat_key']), af_kb_arpg_character_stat_registry(true))) $errors[] = 'math_modifier.stat_key: unknown stat';
    if (!in_array($modifier['operation'] ?? null, $contract['modifier_operations'], true)) $errors[] = 'math_modifier.operation: unsupported operation';
    if (!af_kb_arpg_math_number($modifier['value'] ?? null)) $errors[] = 'math_modifier.value: finite JSON number required';
    foreach (['unit', 'phase'] as $field) {
        if (!af_kb_arpg_math_token($modifier[$field] ?? null)) $errors[] = 'math_modifier.' . $field . ': explicit token required';
    }
    if (!is_int($modifier['priority'] ?? null)) $errors[] = 'math_modifier.priority: integer required';
    if (!array_key_exists('condition_ref', $modifier) || ($modifier['condition_ref'] !== null && (!is_string($modifier['condition_ref']) || !str_starts_with($modifier['condition_ref'], 'condition_template:') || !af_kb_arpg_validate_ref_string($modifier['condition_ref'])))) $errors[] = 'math_modifier.condition_ref: null or condition_template:key required';
    af_kb_arpg_math_bounds($modifier, $errors, 'math_modifier');
    if (($modifier['stat_key'] ?? null) === 'ep') {
        $unit = match ($modifier['operation'] ?? null) {
            'add_flat' => 'ep',
            'add_relative_percent' => 'percent',
            default => null,
        };
        if ($unit === null || ($modifier['unit'] ?? null) !== $unit) {
            $errors[] = 'math_modifier.ep: expected add_flat in ep or add_relative_percent in percent';
        }
        foreach (['value', 'min_value', 'max_value'] as $field) {
            if (af_kb_arpg_math_number($modifier[$field] ?? null) && abs($modifier[$field]) > 9007199254740991) {
                $errors[] = 'math_modifier.' . $field . ': outside ACS numeric range';
            }
        }
        if ($unit === 'percent' && (array_key_exists('min_value', $modifier) || array_key_exists('max_value', $modifier))) {
            $errors[] = 'math_modifier.ep: percent modifier cannot declare stat bounds';
        }
    }
    return $errors;
}

/** Validate opt-in containers only; never reinterpret legacy modifiers[]. */
function af_kb_arpg_validate_math_fields(array $rules, array &$errors, string $path = 'rules', int $depth = 0): void
{
    if ($depth > 4) { $errors[] = $path . ': math container depth exceeded'; return; }
    if (array_key_exists('math_modifiers', $rules)) {
        if ($depth > 0) $errors[] = $path . '.math_modifiers: nested opt-in containers are not supported; use a standalone ARPG definition';
        if (!is_array($rules['math_modifiers']) || !array_is_list($rules['math_modifiers'])) $errors[] = $path . '.math_modifiers: list required';
        else foreach ($rules['math_modifiers'] as $index => $modifier) {
            foreach (af_kb_arpg_math_modifier_errors($modifier) as $error) $errors[] = $path . '.math_modifiers.' . $index . ': ' . $error;
        }
    }
    // A tagged new modifier in the legacy bucket would be consumed as flat by CS.
    foreach (['modifiers', 'base_stats'] as $legacyBucket) {
        foreach (is_array($rules[$legacyBucket] ?? null) ? $rules[$legacyBucket] : [] as $modifier) {
            if (is_array($modifier) && ($modifier['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) $errors[] = $path . '.' . $legacyBucket . ': opt-in modifiers belong in math_modifiers';
        }
    }
    foreach (['character_abilities', 'ability_keys'] as $field) {
        foreach (is_array($rules[$field] ?? null) ? $rules[$field] : [] as $index => $ability) {
            if (is_array($ability)) af_kb_arpg_validate_math_fields($ability, $errors, $path . '.' . $field . '.' . $index, $depth + 1);
        }
    }
}

/** A validated definition snapshot; no executor and no inferred legacy formula. */
function af_kb_arpg_formula_snapshot(array $definition): array
{
    return ['schema' => af_kb_arpg_math_contract()['formula_schema'], 'key' => $definition['key'], 'version' => $definition['version'],
        'fingerprint' => af_kb_arpg_acs_fingerprint($definition), 'definition' => $definition, 'executable' => false];
}

function af_kb_arpg_math_modifier_references(array $rules, string $path, array &$diagnostics): array
{
    $references = [];
    foreach (is_array($rules['math_modifiers'] ?? null) ? $rules['math_modifiers'] : [] as $index => $modifier) {
        if (is_array($modifier) && is_string($modifier['condition_ref'] ?? null) && str_starts_with($modifier['condition_ref'], 'condition_template:')) {
            $references[$index] = af_kb_arpg_acs_reference('condition_template', substr($modifier['condition_ref'], strlen('condition_template:')), $path . '.math_modifiers.' . $index . '.condition_ref', $diagnostics);
        }
    }
    return $references;
}

function af_kb_arpg_formula_reference(string $kind, array $reference, string $path, array &$diagnostics): array
{
    $definition = $reference['definition'];
    $errors = $kind === 'formula_def' ? af_kb_arpg_formula_definition_errors($definition) : af_kb_arpg_formula_profile_errors($definition);
    foreach ($errors as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_formula_contract', 'path' => $path, 'detail' => $error];
    if ($errors) return array_merge($reference, ['resolved' => false]);
    if ($kind === 'formula_def') return array_merge($reference, ['formula' => af_kb_arpg_formula_snapshot($definition)]);
    if (empty($definition['formula_def_key'])) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'formula_binding_missing', $path . '.formula_def_key');
        return array_merge($reference, ['formula' => null]);
    }
    $formula = af_kb_arpg_acs_reference('formula_def', $definition['formula_def_key'], $path . '.formula_def_key', $diagnostics);
    $snapshot = $formula['formula'] ?? null;
    if ($snapshot !== null && $snapshot['version'] !== $definition['formula_def_version']) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'formula_version_mismatch', $path . '.formula_def_version');
        $snapshot = null;
    }
    if ($snapshot !== null && ($definition['output_stat_key'] ?? null) === 'ep'
        && $snapshot['definition']['output_unit'] !== 'ep') {
        af_kb_arpg_acs_diagnostic($diagnostics, 'formula_output_unit_mismatch', $path . '.output_stat_key');
        $snapshot = null;
    }
    $parametersMatch = true;
    if ($snapshot !== null) {
        foreach ($definition['parameters'] ?? [] as $name => $value) {
            $type = $snapshot['definition']['inputs'][$name] ?? null;
            if ($type === null || ($type === 'integer' && !is_int($value))) {
                $parametersMatch = false;
                af_kb_arpg_acs_diagnostic($diagnostics, 'formula_parameter_mismatch', $path . '.parameters.' . $name);
            }
        }
    }
    $binding = ['formula' => $snapshot, 'parameters' => $definition['parameters'] ?? []];
    if (isset($definition['output_stat_key'])) {
        $binding['output_stat_key'] = $definition['output_stat_key'];
        $binding['resolved'] = $snapshot !== null && $parametersMatch;
    }
    return array_merge($reference, $binding);
}

/** Additive B2 projection hook; the B1 source selector and normalization remain unchanged. */
function af_kb_arpg_normalize_math_contracts(array $rules, array $normalized, array &$diagnostics): array
{
    $errors = [];
    af_kb_arpg_validate_math_fields($rules, $errors);
    foreach ($errors as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_math_modifier', 'path' => 'math_modifiers', 'detail' => $error];
    if (array_key_exists('math_modifiers', $rules)) $normalized['math_modifiers'] = $rules['math_modifiers'];
    if (!empty($rules['math_modifiers'])) $normalized['math_modifier_conditions'] = af_kb_arpg_math_modifier_references($rules, 'rules', $diagnostics);
    if (!in_array($rules['service_kind'] ?? null, ['formula_def', 'formula_profile', 'modifier_template'], true)) return $normalized;
    if (($rules['service_kind'] ?? null) === 'formula_def' && (!is_array($rules['entries'] ?? null) || !array_is_list($rules['entries']) || count($rules['entries']) > 128)) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_formula_contract', 'entries');
        return $normalized;
    }
    $seen = [];
    foreach (is_array($rules['entries'] ?? null) ? $rules['entries'] : [] as $index => $entry) {
        $path = 'entries.' . $index;
        if (($rules['service_kind'] ?? null) === 'formula_def') {
            $errors = af_kb_arpg_formula_definition_errors($entry);
            if (is_array($entry) && is_string($entry['key'] ?? null)) {
                if (isset($seen[$entry['key']])) $errors[] = 'duplicate formula key';
                $seen[$entry['key']] = true;
            }
            foreach ($errors as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_formula_contract', 'path' => $path, 'detail' => $error];
            if (!$errors) $normalized['formula_definitions'][] = af_kb_arpg_formula_snapshot($entry);
        } elseif (($rules['service_kind'] ?? null) === 'formula_profile' && is_array($entry)) {
            $normalized['formula_bindings'][$index] = af_kb_arpg_formula_reference('formula_profile', ['definition' => $entry, 'resolved' => true], $path, $diagnostics);
        } elseif (is_array($entry) && ($entry['schema'] ?? null) === af_kb_arpg_math_contract()['modifier_schema']) {
            foreach (af_kb_arpg_math_modifier_errors($entry) as $error) $diagnostics[] = ['severity' => 'error', 'code' => 'invalid_math_modifier', 'path' => $path, 'detail' => $error];
        }
    }
    return $normalized;
}

/** Read-only ACS definition adapter. Never call save/migration or sheet helpers here. */
function af_kb_arpg_acs_diagnostic(array &$diagnostics, string $code, string $path, string $severity = 'error'): void
{
    $diagnostics[] = ['severity' => $severity, 'code' => $code, 'path' => $path];
}

/** Sort object keys only; list order, scalar types and explicit zero remain significant. */
function af_kb_arpg_acs_canonical($value)
{
    if (is_object($value)) {
        $fields = get_object_vars($value);
        ksort($fields, SORT_STRING);
        foreach ($fields as &$field) $field = af_kb_arpg_acs_canonical($field);
        return (object)$fields;
    }
    if (is_array($value)) {
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as &$field) $field = af_kb_arpg_acs_canonical($field);
    }
    return $value;
}

function af_kb_arpg_acs_fingerprint($value): string
{
    return 'sha256:' . hash('sha256', json_encode(af_kb_arpg_acs_canonical($value), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Select a whole projection, never merge competing projections. */
function af_kb_arpg_acs_source(array $entry, array &$diagnostics): array
{
    $candidates = [];
    $objects = [];
    foreach (['data_json', 'meta_json'] as $column) {
        $json = $entry[$column] ?? '';
        if ($json === '' || $json === null) continue;
        if (!is_string($json)) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_json', $column);
            continue;
        }
        try {
            $object = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
            // JSON numbers outside PHP's finite range must fail diagnostically,
            // before canonicalization or fingerprint encoding can throw.
            json_encode($object, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_json', $column);
            continue;
        }
        if (!is_object($object)) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'expected_json_object', $column);
            continue;
        }
        if ($column === 'meta_json') {
            if (!property_exists($object, 'rules')) continue;
            $object = $object->rules;
            $path = 'meta_json.rules';
        } elseif (!isset($object->schema) && !isset($object->type_profile) && !isset($object->rules) && isset($object->meta) && is_object($object->meta) && property_exists($object->meta, 'rules')) {
            $object = $object->meta->rules;
            $path = 'data_json.meta.rules';
        } else {
            $path = 'data_json';
        }
        if (!is_object($object)) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'expected_rules_object', $path);
            continue;
        }
        if (!get_object_vars($object)) continue;
        if (property_exists($object, 'mechanic') && $object->mechanic !== 'arpg') af_kb_arpg_acs_diagnostic($diagnostics, 'mechanic_mismatch', $path . '.mechanic');
        // Compare mechanical leaves, not presentation/envelope fields.
        $leaf = $object;
        if (property_exists($object, 'rules') && !is_object($object->rules)) af_kb_arpg_acs_diagnostic($diagnostics, 'expected_rules_object', $path . '.rules');
        for ($depth = 0; $depth < 4 && ($leaf->schema ?? null) !== AF_KB_ARPG_RULES_SCHEMA && isset($leaf->rules) && is_object($leaf->rules); $depth++) $leaf = $leaf->rules;
        if ($depth === 4 && ($leaf->schema ?? null) !== AF_KB_ARPG_RULES_SCHEMA && isset($leaf->rules) && is_object($leaf->rules)) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'rules_depth_exceeded', $path);
        }
        $objects[$path] = $leaf;
        $candidates[$path] = json_decode(json_encode($object, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
    $selected = array_key_first($candidates);
    if ($selected === null) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'rules_missing', 'source');
        return ['path' => null, 'rules' => [], 'candidates' => [], 'fingerprint' => null];
    }
    foreach ($objects as $path => $object) {
        if (af_kb_arpg_acs_fingerprint($object) !== af_kb_arpg_acs_fingerprint($objects[$selected])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'source_conflict', $path);
        }
    }
    return ['path' => $selected, 'rules' => af_kb_arpg_extract_rules_leaf($candidates[$selected]),
        'candidates' => $candidates, 'fingerprint' => af_kb_arpg_acs_fingerprint($objects[$selected])];
}

/** Raw row lookup: af_kb_get_entry() is a presentation projection without data_json/id. */
function af_kb_arpg_acs_lookup(string $type, string $key): ?array
{
    global $db;
    if ($key === '' || !isset($db) || !$db->table_exists('af_kb_entries')) return null;
    $row = $db->fetch_array($db->simple_select('af_kb_entries', '*', "type='" . $db->escape_string($type) . "' AND `key`='" . $db->escape_string($key) . "'", ['limit' => 1]));
    return is_array($row) ? $row : null;
}

/** Resolve a reference without executing or recursively expanding it. No seed fallback. */
function af_kb_arpg_acs_reference(string $kind, $key, string $path, array &$diagnostics): array
{
    $reference = ['kind' => $kind, 'key' => $key, 'resolved' => false];
    if (!is_string($key) || trim($key) === '') {
        af_kb_arpg_acs_diagnostic($diagnostics, 'reference_missing', $path);
        return $reference;
    }
    $key = trim($key);
    $publicReference = in_array($kind, ['arpg_ability', 'arpg_item', 'arpg_bestiary'], true);
    $row = af_kb_arpg_acs_lookup($publicReference ? $kind : 'arpg_mechanics', $key);
    $rows = $row ? [$row] : [];
    if (!$publicReference && $key !== $kind) {
        $aggregate = af_kb_arpg_acs_lookup('arpg_mechanics', $kind);
        if ($aggregate) $rows[] = $aggregate;
    }
    if (in_array($kind, ['formula_def', 'formula_profile'], true)) {
        $matchesCount = 0;
        foreach ($rows as $candidate) {
            $candidateIssues = [];
            $candidateRules = af_kb_arpg_acs_source($candidate, $candidateIssues)['rules'];
            if ($candidateIssues || ($candidateRules['service_kind'] ?? null) !== $kind) continue;
            if (empty($candidateRules['entries'])) $matchesCount += (($candidate['key'] ?? null) === $key) ? 1 : 0;
            else foreach ((array)$candidateRules['entries'] as $candidateDefinition) {
                if (is_array($candidateDefinition) && ($candidateDefinition['key'] ?? null) === $key) $matchesCount++;
            }
        }
        if ($matchesCount > 1) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'formula_key_ambiguous', $path);
            return $reference;
        }
    }
    foreach ($rows as $row) {
        $issues = [];
        $source = af_kb_arpg_acs_source($row, $issues);
        $rules = $source['rules'];
        if ($issues || (array_key_exists('active', $row) && !(bool)$row['active'])) continue;
        $definition = $rules;
        if (!$publicReference) {
            if (($rules['service_kind'] ?? null) !== $kind) continue;
            if (!empty($rules['entries'])) {
                $matches = array_values(array_filter((array)($rules['entries'] ?? []), static fn($item) => is_array($item) && ($item['key'] ?? null) === $key));
                if (count($matches) !== 1 || (isset($matches[0]['active']) && !$matches[0]['active']) || (isset($matches[0]['is_active']) && !$matches[0]['is_active'])) continue;
                $definition = $matches[0];
            } elseif (($row['key'] ?? '') !== $key) continue;
        }
        $resolved = array_merge($reference, ['resolved' => true, 'entry_id' => $row['id'] ?? null, 'entry_key' => $row['key'] ?? null, 'fingerprint' => $source['fingerprint'], 'definition_version' => ['revision'=>$row['revision'] ?? $rules['revision'] ?? null, 'declared_version'=>$rules['version'] ?? null, 'fingerprint'=>$source['fingerprint']]]);
        if (in_array($kind, ['formula_def', 'formula_profile'], true)) return af_kb_arpg_formula_reference($kind, $resolved + ['definition' => $definition], $path, $diagnostics);
        if (isset(af_kb_arpg_mechanics_contract()['services'][$kind])) return af_kb_arpg_mechanics_reference($kind, $resolved, $definition, $path, $diagnostics);
        return $resolved;
    }
    af_kb_arpg_acs_diagnostic($diagnostics, 'reference_unresolved', $path);
    return $reference;
}

/** Recheck the envelope and, for typed status/trigger pins, the selected definition. */
function af_kb_arpg_acs_reference_matches_row(array $reference, array $row, array &$issues): bool
{
    $source = af_kb_arpg_acs_source($row, $issues);
    if (!is_string($source['fingerprint']) || $source['fingerprint'] !== ($reference['fingerprint'] ?? null)) return false;
    $kind = $reference['kind'] ?? '';
    if (!in_array($kind, ['status_def', 'trigger_template'], true)
        || ($reference['definition']['schema'] ?? null) !== 'af_kb.arpg.mechanic.v1') {
        return true;
    }
    $rules = $source['rules'];
    if (($rules['service_kind'] ?? null) !== $kind || empty($row['active'])) return false;
    $definitions = !empty($rules['entries']) ? $rules['entries'] : [$rules];
    $matches = array_values(array_filter($definitions, static fn($entry): bool => is_array($entry)
        && ($entry['key'] ?? null) === ($reference['key'] ?? null)
        && (!isset($entry['active']) || !empty($entry['active']))
        && (!isset($entry['is_active']) || !empty($entry['is_active']))));
    $pin = $reference['definition_version'] ?? [];
    return count($matches) === 1 && is_string($pin['version'] ?? null)
        && ($matches[0]['version'] ?? null) === $pin['version']
        && af_kb_arpg_acs_fingerprint($matches[0]) === ($pin['fingerprint'] ?? null);
}

/** Aliases preserve original keys and report ambiguity instead of choosing silently. */
function af_kb_arpg_acs_aliases(array $row, array $aliases, string $path, array &$diagnostics): array
{
    foreach ($aliases as $canonical => $legacy) {
        if (!array_key_exists($legacy, $row)) continue;
        if (!array_key_exists($canonical, $row) || $row[$canonical] === '') {
            $row[$canonical] = $row[$legacy];
        } elseif ($row[$legacy] !== '' && $row[$canonical] !== $row[$legacy]) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'alias_conflict', $path . '.' . $canonical);
        }
    }
    return $row;
}

function af_kb_arpg_acs_numeric(array $row, array $keys, string $path, array &$diagnostics): void
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row) || $row[$key] === '') continue;
        if (!is_scalar($row[$key]) || is_bool($row[$key]) || !is_numeric($row[$key]) || !is_finite((float)$row[$key])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_number', $path . '.' . $key);
        }
    }
}

/** Damage category and element are independent. Unknown legacy values are never reclassified. */
function af_kb_arpg_acs_damage(array $row, string $path, array &$diagnostics): array
{
    $category = $row['damage_type'] ?? null;
    if ($category !== null && $category !== '' && !in_array($category, ['physical', 'elemental', 'true', 'healing', 'hybrid'], true)) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'ambiguous_damage_type', $path . '.damage_type');
        $category = null;
    }
    $elements = af_kb_arpg_element_damage($row, $path, $diagnostics);
    return ['category' => $category, 'element' => $elements['element'], 'source_element' => $elements['source_element'],
        'magic_direction' => $elements['magic_direction'], 'scope' => $row['scope'] ?? null];
}

function af_kb_arpg_acs_modifiers(array $rules, string $path, array &$diagnostics): void
{
    foreach (['base_stats', 'modifiers'] as $bucket) {
        if (isset($rules[$bucket]) && !is_array($rules[$bucket])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', $path . '.' . $bucket);
        }
        foreach (is_array($rules[$bucket] ?? null) ? $rules[$bucket] : [] as $index => $modifier) {
            $modifierPath = $path . '.' . $bucket . '.' . $index;
            if (!is_array($modifier)) {
                af_kb_arpg_acs_diagnostic($diagnostics, 'expected_modifier_object', $modifierPath);
                continue;
            }
            foreach (['mode', 'operation'] as $operation) {
                if (isset($modifier[$operation]) && !in_array($modifier[$operation], af_kb_arpg_origin_modifier_operations(), true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_operation', $modifierPath . '.' . $operation);
            }
            af_kb_arpg_acs_numeric($modifier, ['value'], $modifierPath, $diagnostics);
        }
    }
}

/** Shared path for KB abilities, inline character abilities and bestiary objects. */
/** Remove the legacy editor's bare zero, which represented an absent timer. */
function af_kb_arpg_omit_empty_ability_timing(array $rules): array
{
    foreach (['cooldown','duration'] as $key) {
        foreach ([$key,$key.'_value',$key.'_unit'] as $field) {
            if (array_key_exists($field,$rules)
                && ($rules[$field] === null || (is_string($rules[$field]) && trim($rules[$field]) === ''))) {
                unset($rules[$field]);
            }
        }
        if (($rules[$key.'_unit'] ?? '') === '') {
            unset($rules[$key.'_unit']);
            if (($rules[$key.'_value'] ?? '') === '') unset($rules[$key.'_value']);
        }
        $value = $rules[$key] ?? null;
        if (!isset($rules[$key.'_value']) && empty($rules[$key.'_unit'])
            && ($value === null || $value === '' || (is_numeric($value) && (float)$value === 0.0))) {
            unset($rules[$key]);
        }
    }
    return $rules;
}

function af_kb_arpg_acs_ability_timing(array $ability, string $path, array &$diagnostics): void
{
    foreach (['cooldown','duration'] as $field) {
        $value = $ability[$field.'_value'] ?? $ability[$field] ?? null;
        $unit = $ability[$field.'_unit'] ?? '';
        if ($value !== null && $value !== '') {
            if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_number', $path.'.'.$field.'_value');
            if ($unit === '') af_kb_arpg_acs_diagnostic($diagnostics, 'duration_unit_missing', $path.'.'.$field.'_unit');
        } elseif ($unit !== '') {
            af_kb_arpg_acs_diagnostic($diagnostics, 'required_field_missing', $path.'.'.$field.'_value');
        }
        if ($unit !== '' && !in_array($unit, ['own_turn','target_turn','round'], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_duration_unit', $path.'.'.$field.'_unit');
    }
}

function af_kb_arpg_acs_ability(array $ability, string $path, array &$diagnostics): array
{
    $ability = af_kb_arpg_acs_aliases(af_kb_arpg_omit_empty_ability_timing($ability), ['target' => 'targeting', 'duration_value' => 'duration', 'cooldown_value' => 'cooldown'], $path, $diagnostics);
    af_kb_arpg_acs_modifiers($ability, $path, $diagnostics);
    af_kb_arpg_acs_numeric($ability, ['cooldown', 'cooldown_value', 'cost_value', 'duration_value', 'damage_value', 'heal_value', 'shield_value'], $path, $diagnostics);
    $references = [];
    foreach (['formula_profile' => 'formula_profile', 'formula_ref' => 'formula_def', 'ability_kb_key' => 'arpg_ability', 'ability_key' => 'arpg_ability', 'cost_resource' => 'resource_def'] as $field => $kind) {
        if (isset($ability[$field]) && $ability[$field] !== '') $references[$field] = af_kb_arpg_acs_reference($kind, $ability[$field], $path . '.' . $field, $diagnostics);
    }
    if (!empty($ability['math_modifiers'])) $references['math_modifiers'] = af_kb_arpg_math_modifier_references($ability, $path, $diagnostics);
    af_kb_arpg_acs_ability_timing($ability, $path, $diagnostics);
    if (isset($ability['cost_value']) && $ability['cost_value'] !== '' && empty($ability['cost_resource'])) af_kb_arpg_acs_diagnostic($diagnostics, 'required_field_missing', $path . '.cost_resource');
    $effects = [];
    if (isset($ability['effects']) && !is_array($ability['effects'])) af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', $path . '.effects');
    foreach (is_array($ability['effects'] ?? null) ? $ability['effects'] : [] as $index => $original) {
        $effectPath = $path . '.effects.' . $index;
        $diagnosticStart = count($diagnostics);
        if (!is_array($original)) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'expected_effect_object', $effectPath);
            continue;
        }
        // Units, notes and default operation alone do not constitute an effect. Zero is meaningful.
        $meaningful = false;
        foreach ($original as $field => $value) {
            if (in_array($field, ['notes', 'duration', 'duration_value', 'duration_unit', 'target', 'targeting', 'damage_type', 'element', 'operation', 'value_mode', 'hit_count'], true)) continue;
            if ($value !== '' && $value !== null && $value !== []) $meaningful = true;
        }
        if (!$meaningful) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'empty_effect', $effectPath, 'warning');
            continue;
        }
        $effect = af_kb_arpg_acs_aliases(af_kb_arpg_omit_empty_ability_timing($original), ['effect_type' => 'kind', 'target' => 'targeting', 'duration_value' => 'duration'], $effectPath, $diagnostics);
        $inherited = [];
        foreach (['formula_profile', 'target', 'damage_type'] as $field) {
            if ((!array_key_exists($field, $effect) || $effect[$field] === '') && array_key_exists($field, $ability)) {
                $effect[$field] = $ability[$field];
                $inherited[] = $field;
            }
        }
        $type = $effect['effect_type'] ?? '';
        if (!in_array($type, ['damage', 'heal', 'shield', 'status', 'stat_modifier', 'resource', 'control', 'dispel', 'cleanse', 'movement', 'summon'], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_effect_type', $effectPath . '.effect_type');
        if (isset($effect['operation']) && $effect['operation'] !== '' && !in_array($effect['operation'], ['add', 'subtract', 'set', 'percent'], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_operation', $effectPath . '.operation');
        if (isset($effect['value_mode']) && !in_array($effect['value_mode'], ['flat', 'percent', 'text', ''], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_value_mode', $effectPath . '.value_mode');
        af_kb_arpg_acs_numeric($effect, ['value', 'coefficient', 'hit_count', 'duration_value'], $effectPath, $diagnostics);
        if (isset($effect['duration_value']) && $effect['duration_value'] !== '' && empty($effect['duration_unit'])) af_kb_arpg_acs_diagnostic($diagnostics, 'duration_unit_missing', $effectPath . '.duration_unit');
        if (isset($effect['duration_unit']) && $effect['duration_unit'] !== '' && !in_array($effect['duration_unit'], ['own_turn', 'target_turn', 'round'], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_duration_unit', $effectPath . '.duration_unit');
        $refs = [];
        foreach (['formula_profile' => 'formula_profile', 'formula_ref' => 'formula_def', 'status_key' => 'status_def', 'resource_key' => 'resource_def'] as $field => $kind) {
            if (isset($effect[$field]) && $effect[$field] !== '') $refs[$field] = af_kb_arpg_acs_reference($kind, $effect[$field], $effectPath . '.' . $field, $diagnostics);
        }
        foreach (['status' => 'status_key', 'resource' => 'resource_key', 'stat_modifier' => 'stat_key'] as $requiredType => $field) {
            if ($type === $requiredType && (!isset($effect[$field]) || $effect[$field] === '')) af_kb_arpg_acs_diagnostic($diagnostics, 'required_field_missing', $effectPath . '.' . $field);
        }
        if (in_array($type, ['stat_modifier', 'resource'], true)) {
            foreach (['operation', 'value'] as $field) {
                if (!array_key_exists($field, $effect) || $effect[$field] === '' || $effect[$field] === null) af_kb_arpg_acs_diagnostic($diagnostics, 'required_field_missing', $effectPath . '.' . $field);
            }
        }
        if ($type === 'stat_modifier' && isset($effect['stat_key']) && (!is_string($effect['stat_key']) || !array_key_exists(af_kb_arpg_storage_stat_key($effect['stat_key']), af_kb_arpg_character_stat_registry()))) af_kb_arpg_acs_diagnostic($diagnostics, 'unknown_stat', $effectPath . '.stat_key');
        if (in_array($type, ['damage', 'heal', 'shield'], true) && (!array_key_exists('value', $effect) || $effect['value'] === '' || $effect['value'] === null) && empty($effect['formula_profile']) && empty($effect['formula_ref'])) af_kb_arpg_acs_diagnostic($diagnostics, 'effect_value_missing', $effectPath);
        $damage = af_kb_arpg_acs_damage($effect, $effectPath, $diagnostics);
        $effects[] = ['source_index' => $index, 'parameters' => $effect, 'inherited' => $inherited,
            'damage' => $damage, 'references' => $refs, 'supported' => !array_filter(array_slice($diagnostics, $diagnosticStart), static fn($item) => $item['severity'] === 'error'), 'executable' => false, 'raw' => $original];
    }
    $result = ['parameters' => $ability, 'effects' => $effects, 'references' => $references,
        'damage' => af_kb_arpg_acs_damage($ability, $path, $diagnostics), 'executable' => false];
    // Embedded abilities have no outer entry projection of their own.
    if (str_starts_with($path, 'character_abilities.') || str_starts_with($path, 'ability_keys.')) $result = af_kb_arpg_normalize_mechanics_contracts($ability, $result, $diagnostics);
    return $result;
}

/** Preserve both map and object-row resistances, with no invented units/arithmetic. */
function af_kb_arpg_acs_resistances($values, string $path, array &$diagnostics): array
{
    if (!is_array($values)) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', $path);
        return [];
    }
    $rows = [];
    foreach ($values as $key => $value) {
        $row = is_array($value) ? $value : ['value' => $value];
        if (!is_array($value) && !is_int($key)) $row['legacy_key'] = $key;
        $resistanceElement = $row['damage_element'] ?? $row['element'] ?? $row['legacy_key'] ?? (!is_int($key) ? $key : null);
        $explicitElemental = ($row['scope'] ?? null) === 'elemental' || ($row['unit'] ?? '') === 'RES' || ($row['damage_type'] ?? null) === 'elemental' || isset($row['damage_element']);
        if ($explicitElemental || !is_int($key) || isset(af_kb_arpg_primary_elements()[is_string($resistanceElement) ? af_kb_arpg_canonical_element_key($resistanceElement) : ''])) {
            if (!str_contains($path, 'weakness')) {
                if (($row['unit'] ?? '') === 'RES' && isset($row['scope']) && $row['scope'] !== 'elemental') af_kb_arpg_acs_diagnostic($diagnostics, 'element_resistance_scope_invalid', $path . '.' . $key);
                if ($explicitElemental && isset($row['unit']) && $row['unit'] !== 'RES') af_kb_arpg_acs_diagnostic($diagnostics, 'element_resistance_unit_invalid', $path . '.' . $key);
            }
            $canonical = is_string($resistanceElement) ? af_kb_arpg_canonical_element_key($resistanceElement) : '';
            if (!isset(af_kb_arpg_primary_elements()[$canonical])) af_kb_arpg_acs_diagnostic($diagnostics, 'element_resistance_key_invalid', $path . '.' . $key);
            if (!is_numeric($row['value'] ?? null) || !is_finite((float)$row['value']) || (float)$row['value'] < 0) af_kb_arpg_acs_diagnostic($diagnostics, 'element_resistance_value_invalid', $path . '.' . $key);
            foreach ($rows as $previous) {
                if (($previous['canonical_element'] ?? null) === $canonical) af_kb_arpg_acs_diagnostic($diagnostics, 'element_resistance_alias_collision', $path . '.' . $key);
            }
            $row['canonical_element'] = $canonical;
        }
        $damage = af_kb_arpg_acs_damage($row, $path . '.' . $key, $diagnostics);
        if (!array_key_exists('scope', $row) || !array_key_exists('unit', $row)) af_kb_arpg_acs_diagnostic($diagnostics, 'resistance_semantics_unspecified', $path . '.' . $key, 'warning');
        af_kb_arpg_acs_numeric($row, ['value'], $path . '.' . $key, $diagnostics);
        $rows[] = ['source_index' => $key, 'canonical_element' => $row['canonical_element'] ?? null, 'parameters' => $row, 'damage' => $damage, 'unit' => $row['unit'] ?? null, 'raw' => $value];
    }
    return $rows;
}

/**
 * One public normalizer for stored ARPG rows. Character ability index is zero-based,
 * never slot_index. It reads the untouched character_abilities row, not the lossy UI adapter.
 */
function af_kb_talent_max_rank(array $rules): int
{
    $rank = $rules['max_rank'] ?? 1;
    return is_int($rank) && $rank >= 1 && $rank <= 32 ? $rank : 0;
}

function af_kb_arpg_normalize_entry(array $entry, ?int $abilityIndex = null): array
{
    $diagnostics = [];
    $source = af_kb_arpg_acs_source($entry, $diagnostics);
    $rules = $source['rules'];
    $type = $entry['type'] ?? '';
    $normalized = ['definition' => $rules];
    $baseEpField = af_kb_arpg_type_definition($type)['base_ep_field'] ?? null;
    if ($baseEpField !== null) {
        $key = $baseEpField['key'];
        if (array_key_exists($key, $rules) && !af_kb_arpg_number_meets_minimum($rules[$key], $baseEpField['min'])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_stat_value', $key);
        }
    }
    $accuracyPath = match ($type) {
        'arpg_origin', 'arpg_archetype' => 'accuracy_base',
        'arpg_bestiary' => 'combat_stats.accuracy',
        default => null,
    };
    if ($accuracyPath !== null) {
        $accuracyExists = false;
        $accuracy = af_kb_arpg_get_payload_path($rules, $accuracyPath, $accuracyExists);
        if (!$accuracyExists || $accuracy === null || $accuracy === '') {
            // Bestiary missing keys are reported by the registry check below.
            if ($type !== 'arpg_bestiary' || $accuracyExists) af_kb_arpg_acs_diagnostic($diagnostics, 'required_stat_missing', $accuracyPath);
        } elseif (!is_numeric($accuracy) || !is_finite((float)$accuracy) || (float)$accuracy < 0) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_stat_value', $accuracyPath);
        }
    }
    if (!in_array($type, ['arpg_ability', 'character', 'arpg_item', 'arpg_bestiary', 'arpg_mechanics', 'arpg_origin', 'arpg_archetype', 'arpg_element'], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_entry_type', 'source.type');
    if ($type !== 'character') {
        $expectedProfile = ['arpg_ability' => 'ability', 'arpg_item' => 'item', 'arpg_bestiary' => 'bestiary', 'arpg_mechanics' => 'service_mechanics', 'arpg_origin' => 'origin', 'arpg_archetype' => 'archetype', 'arpg_element' => 'element'][$type] ?? null;
        if (isset($rules['type_profile']) && $rules['type_profile'] !== $expectedProfile) af_kb_arpg_acs_diagnostic($diagnostics, 'type_profile_mismatch', 'definition.type_profile');
        if (isset($rules['schema']) && !in_array($rules['schema'], [AF_KB_ARPG_RULES_SCHEMA, AF_KB_ARPG_MECHANICS_SCHEMA], true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_rules_schema', 'definition.schema');
        if (!isset($rules['schema'])) af_kb_arpg_acs_diagnostic($diagnostics, 'legacy_schema_missing', 'definition.schema', 'warning');
        if (!array_intersect(['type_profile', 'effects', 'damage_value', 'heal_value', 'shield_value', 'item_kind', 'combat_stats', 'service_kind', 'formula_profile', 'formula_ref', 'accuracy_base', 'hp_base'], array_keys($rules))) af_kb_arpg_acs_diagnostic($diagnostics, 'unrecognized_definition', 'definition');
    }
    if ($type === 'arpg_element') {
        $element = af_kb_arpg_read_element((string)($entry['key'] ?? ''), null, $entry);
        $normalized['element_definition'] = $element;
        $diagnostics = array_merge($diagnostics, $element['diagnostics']);
    }
    if (isset($entry['active']) && !$entry['active']) af_kb_arpg_acs_diagnostic($diagnostics, 'inactive_definition', 'source.active');
    if ($type === 'character') {
        if (($rules['schema'] ?? null) !== AF_KB_CHARACTER_SCHEMA || ($rules['character_meta']['mechanic'] ?? null) !== 'arpg') af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_character_contract', 'definition.schema');
        $abilities = $rules['character_abilities'] ?? [];
        if ($abilityIndex === null || $abilityIndex < 0 || !is_array($abilities) || !isset($abilities[$abilityIndex]) || !is_array($abilities[$abilityIndex])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'character_ability_missing', 'character_abilities');
        } else {
            $normalized['ability_profile'] = af_kb_arpg_character_ability_profile($abilities[$abilityIndex], 'character_abilities.' . $abilityIndex, $diagnostics);
        }
    } elseif ($abilityIndex !== null) {
        af_kb_arpg_acs_diagnostic($diagnostics, 'unexpected_ability_index', 'source.ability_index');
    }
    if ($type === 'arpg_ability') $normalized['ability_profile'] = af_kb_arpg_acs_ability($rules, 'ability', $diagnostics);
    if ($type === 'arpg_item') {
        $normalized['item_profile'] = $rules;
        $normalized['effects'] = af_kb_arpg_acs_ability($rules, 'item', $diagnostics)['effects'];
    }
    foreach (['base_stats', 'modifiers', 'passive_effects', 'triggers', 'conditions', 'stacking', 'resources', 'immunities', 'grants'] as $field) {
        if (!array_key_exists($field, $rules)) continue;
        $normalized[$field] = $rules[$field];
        if (!is_array($rules[$field])) af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', $field);
    }
    if (!in_array($type, ['arpg_ability', 'arpg_item'], true)) af_kb_arpg_acs_modifiers($rules, 'definition', $diagnostics);
    foreach (['resists', 'resistances', 'weaknesses'] as $field) {
        if (array_key_exists($field, $rules)) $normalized[$field] = af_kb_arpg_acs_resistances($rules[$field], $field, $diagnostics);
    }
    if ($type === 'arpg_bestiary') {
        $normalized['classification'] = af_kb_arpg_element_damage($rules, 'bestiary', $diagnostics);
        $normalized['element_resistances'] = af_kb_arpg_bestiary_resistances($normalized['resists'] ?? [], $diagnostics);
        $normalized['combat_stats'] = $rules['combat_stats'] ?? [];
        if (is_array($normalized['combat_stats'])) {
            $status = af_kb_arpg_status_resistance($normalized['combat_stats'], 'combat_stats', $diagnostics);
            unset($normalized['combat_stats']['status_resist'], $normalized['combat_stats']['status_resistance']);
            if ($status['available']) $normalized['combat_stats']['status_resistance'] = $status['value'];
            $normalized['stat_provenance']['status_resistance'] = $status;
        }
        if (!is_array($normalized['combat_stats'])) {
            af_kb_arpg_acs_diagnostic($diagnostics, 'expected_object', 'combat_stats');
        } else {
            foreach (af_kb_arpg_character_stat_keys() as $key) {
                if ($key === 'status_resist') continue; // Alias helper diagnoses missing/conflicting values.
                if (!array_key_exists($key, $normalized['combat_stats'])) af_kb_arpg_acs_diagnostic($diagnostics, 'required_stat_missing', 'combat_stats.' . $key);
            }
            af_kb_arpg_acs_numeric($normalized['combat_stats'], array_keys($normalized['combat_stats']), 'combat_stats', $diagnostics);
            foreach (['hp','atk','def','speed','crit_rate','crit_dmg','status_hit'] as $stat) {
                if (isset($normalized['combat_stats'][$stat]) && is_numeric($normalized['combat_stats'][$stat]) && (float)$normalized['combat_stats'][$stat] < 0) af_kb_arpg_acs_diagnostic($diagnostics, 'invalid_stat_value', 'combat_stats.' . $stat);
            }
        }
        $normalized['ability_keys'] = [];
        if (isset($rules['ability_keys']) && !is_array($rules['ability_keys'])) af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', 'ability_keys');
        foreach (is_array($rules['ability_keys'] ?? null) ? $rules['ability_keys'] : [] as $index => $ability) {
            $row = is_string($ability) ? ['ability_kb_key' => $ability] : $ability;
            if (!is_array($row)) {
                af_kb_arpg_acs_diagnostic($diagnostics, 'expected_ability_object', 'ability_keys.' . $index);
                continue;
            }
            af_kb_arpg_bestiary_ability_pin($row, 'ability_keys.' . $index, $diagnostics);
            $normalized['ability_keys'][] = ['source_index' => $index, 'ability' => af_kb_arpg_acs_ability($row, 'ability_keys.' . $index, $diagnostics), 'raw' => $ability];
        }
    }
    if ($type === 'arpg_mechanics') {
        $normalized['service_kind'] = $rules['service_kind'] ?? null;
        $normalized['entries'] = $rules['entries'] ?? [];
        if (!in_array($normalized['service_kind'], af_kb_arpg_service_entity_kinds(), true)) af_kb_arpg_acs_diagnostic($diagnostics, 'unsupported_service_kind', 'service_kind');
        if (!is_array($normalized['entries'])) af_kb_arpg_acs_diagnostic($diagnostics, 'expected_array', 'entries');
    }
    $normalized = af_kb_arpg_normalize_math_contracts($rules, $normalized, $diagnostics);
    $normalized = af_kb_arpg_normalize_mechanics_contracts($rules, $normalized, $diagnostics);
    $key = $entry['key'] ?? null;
    if (in_array($type, ['arpg_origin','arpg_archetype'], true)) {
        $normalized['status_resistance_base'] = af_kb_arpg_status_resistance($rules, 'definition', $diagnostics, 'status_resistance_base', 'status_resist_base');
    }
    $normalized = af_kb_arpg_project_stat_identifiers($normalized);
    return ['schema' => AF_KB_ARPG_SHEET_NORMALIZED_SCHEMA,
        'source' => ['type' => $type, 'id' => $entry['id'] ?? null, 'key' => $key, 'projection' => $source['path'], 'ability_index' => $abilityIndex,
            'updated_at' => $entry['updated_at'] ?? null, 'origin' => $rules['character_meta']['source'] ?? 'knowledgebase'],
        'definition_key' => $type === 'character' && $abilityIndex !== null ? (string)$key . '#character_abilities/' . $abilityIndex : $key,
        'definition_version' => ['revision' => $entry['revision'] ?? $rules['revision'] ?? null, 'declared_version' => $rules['version'] ?? null, 'fingerprint' => $source['fingerprint']],
        'normalized' => $normalized, 'diagnostics' => $diagnostics,
        'supported' => !array_filter($diagnostics, static fn($item) => $item['severity'] === 'error'), 'executable' => false,
        'raw' => ['entry' => $entry, 'candidates' => $source['candidates']]];
}

/** Read one stored definition, including a character ability selected by zero-based index. */
function af_kb_arpg_read_definition(string $type, string $key, ?int $abilityIndex = null): array
{
    if ($type === 'arpg_element') {
        $element = af_kb_arpg_read_element($key);
        $row = af_kb_arpg_element_lookup($element['source_key']);
    } else {
        $row = af_kb_arpg_acs_lookup($type, $key);
    }
    $result = af_kb_arpg_normalize_entry($row ?? ['type' => $type, 'key' => $key], $abilityIndex);
    if ($row === null) {
        af_kb_arpg_acs_diagnostic($result['diagnostics'], 'definition_not_found', 'source');
        $result['supported'] = false;
    }
    return $result;
}

function af_kb_extract_rules_for_consumer($entry, string $consumer = 'generic'): array
{
    $consumer = strtolower(trim($consumer));
    if ($consumer === '') {
        $consumer = 'generic';
    }

    $result = [
        'consumer' => $consumer,
        'mechanic_key' => AF_KB_DEFAULT_MECHANIC_KEY,
        'schema' => '',
        'rules' => [],
        'supported' => false,
        'skip' => true,
        'status' => 'empty',
        'reason' => 'rules_not_found',
    ];

    if (!is_array($entry)) {
        $result['status'] = 'invalid_entry';
        $result['reason'] = 'entry_not_array';
        return $result;
    }

    $type = trim((string)($entry['type'] ?? ''));
    if ($type !== '' && function_exists('af_kb_get_type_mechanic_key')) {
        $result['mechanic_key'] = af_kb_get_type_mechanic_key($type);
    }

    $rules = af_kb_extract_rules_from_meta_json((string)($entry['meta_json'] ?? ''));
    if (!is_array($rules) || empty($rules)) {
        $payload = af_kb_decode_json((string)($entry['data_json'] ?? ''));
        if (is_array($payload) && is_array($payload['meta']['rules'] ?? null)) {
            $rules = (array)$payload['meta']['rules'];
        } else {
            $result['status'] = 'empty';
            $result['reason'] = 'rules_not_found';
            return $result;
        }
    }

    $schema = trim((string)($rules['schema'] ?? ''));
    if ($schema !== '') {
        $result['schema'] = $schema;
    }
    if (
        $result['mechanic_key'] === AF_KB_DEFAULT_MECHANIC_KEY
        && in_array($schema, [AF_KB_ARPG_RULES_SCHEMA, AF_KB_ARPG_META_SCHEMA, AF_KB_ARPG_MECHANICS_SCHEMA], true)
    ) {
        $result['mechanic_key'] = 'arpg';
    }

    if ($result['mechanic_key'] === 'dnd') {
        if ($schema !== '' && $schema !== AF_KB_RULES_SCHEMA) {
            $result['status'] = 'unsupported_schema';
            $result['reason'] = 'dnd_schema_mismatch';
            return $result;
        }

        $result['rules'] = $rules;
        $result['supported'] = true;
        $result['skip'] = false;
        $result['status'] = 'ok';
        $result['reason'] = '';
        return $result;
    }

    if ($result['mechanic_key'] === 'arpg') {
        $result['rules'] = $rules;
        if ($consumer === 'charactersheets' && function_exists('af_kb_arpg_extract_rules_leaf')) {
            $result['rules'] = af_kb_arpg_extract_rules_leaf((array)$rules);
        }
        $result['status'] = 'arpg_partial';
        $result['reason'] = 'arpg_partial_support';
        $result['supported'] = in_array($consumer, ['shop', 'inventory', 'generic', 'charactersheets'], true);
        $result['skip'] = !$result['supported'];
        return $result;
    }

    $result['status'] = 'unsupported_mechanic';
    $result['reason'] = 'unknown_mechanic';
    return $result;
}

function af_kb_get_normalized_item_profile($entry, string $consumer = 'generic'): array
{
    $extract = af_kb_extract_rules_for_consumer($entry, $consumer);
    $rules = is_array($extract['rules'] ?? null) ? (array)$extract['rules'] : [];
    $rulesNested = is_array($rules['rules'] ?? null) ? (array)$rules['rules'] : [];
    $item = is_array($rules['item'] ?? null) ? (array)$rules['item'] : [];
    $equip = is_array($item['equip'] ?? null) ? (array)$item['equip'] : [];
    $weapon = is_array($item['weapon'] ?? null) ? (array)$item['weapon'] : [];
    $armor = is_array($equip['armor'] ?? null) ? (array)$equip['armor'] : [];
    $tags = $rules['tags'] ?? ($item['tags'] ?? []);
    if (!is_array($tags)) {
        $tags = [];
    }

    $fallbackKind = '';
    if (is_array($entry)) {
        $fallbackKind = trim((string)($entry['item_kind'] ?? $entry['kind'] ?? ''));
    }

    $arpgItemKind = trim((string)($rules['item_kind'] ?? $rulesNested['item_kind'] ?? ''));

    $profile = [
        'consumer' => $consumer,
        'mechanic_key' => (string)($extract['mechanic_key'] ?? AF_KB_DEFAULT_MECHANIC_KEY),
        'supported' => (bool)($extract['supported'] ?? false),
        'skip' => (bool)($extract['skip'] ?? true),
        'status' => (string)($extract['status'] ?? 'empty'),
        'reason' => (string)($extract['reason'] ?? 'rules_not_found'),
        'item_kind' => trim((string)($item['item_kind'] ?? $item['kind'] ?? $arpgItemKind ?? $fallbackKind)),
        'slot' => trim((string)($item['slot'] ?? '')),
        'equip_slot' => trim((string)($equip['slot'] ?? $item['slot'] ?? '')),
        'rarity' => trim((string)($item['rarity'] ?? '')),
        'stack_max' => max(1, (int)($item['stack_max'] ?? 1)),
        'price' => max(0, (int)($item['price'] ?? 0)),
        'currency' => trim((string)($item['currency'] ?? 'credits')),
        'weapon_damage_bonus' => (int)($weapon['damage_bonus'] ?? 0),
        'weapon_damage_type' => trim((string)($weapon['damage_type'] ?? '')),
        'armor_ac_bonus' => max(0, (int)($armor['ac_bonus'] ?? 0)),
        'tags' => $tags,
        'raw_rules' => $rules,
    ];

    if ($profile['mechanic_key'] === 'arpg') {
        if ($profile['item_kind'] === '') {
            $profile['item_kind'] = trim((string)($arpgItemKind !== '' ? $arpgItemKind : $fallbackKind));
        }
        $profile['supported'] = !empty($rules) || $profile['item_kind'] !== '';
        $profile['skip'] = !$profile['supported'];
        if ($profile['status'] === 'empty' && $profile['item_kind'] !== '') {
            $profile['status'] = 'fallback_meta';
            $profile['reason'] = 'item_kind_from_meta_only';
            $profile['supported'] = true;
            $profile['skip'] = false;
        }
    }

    return $profile;
}

function af_kb_get_normalized_ability_profile($entry, string $consumer = 'generic'): array
{
    $extract = af_kb_extract_rules_for_consumer($entry, $consumer);
    $rules = is_array($extract['rules'] ?? null) ? (array)$extract['rules'] : [];
    $spell = is_array($rules['spell'] ?? null) ? (array)$rules['spell'] : [];
    $ritual = is_array($rules['ritual'] ?? null) ? (array)$rules['ritual'] : [];
    $base = !empty($spell) ? $spell : $ritual;

    return [
        'consumer' => $consumer,
        'mechanic_key' => (string)($extract['mechanic_key'] ?? AF_KB_DEFAULT_MECHANIC_KEY),
        'supported' => (bool)($extract['supported'] ?? false),
        'skip' => (bool)($extract['skip'] ?? true),
        'status' => (string)($extract['status'] ?? 'empty'),
        'reason' => (string)($extract['reason'] ?? 'rules_not_found'),
        'ability_type' => trim((string)($base['type'] ?? (empty($spell) ? 'ritual' : 'spell'))),
        'cost' => $base['cost'] ?? '',
        'cooldown' => $base['cooldown'] ?? '',
        'resource' => $base['resource'] ?? '',
        'rank' => $base['rank'] ?? '',
        'school' => $base['school'] ?? '',
        'tradition' => $base['tradition'] ?? '',
        'effects' => is_array($rules['effects'] ?? null) ? (array)$rules['effects'] : [],
        'requirements' => is_array($rules['requirements'] ?? null) ? (array)$rules['requirements'] : [],
        'raw_rules' => $rules,
    ];
}

function af_kb_get_rules_by_entry_id(int $entryId): ?array
{
    global $db;

    if ($entryId <= 0 || !$db->table_exists('af_kb_entries')) {
        return null;
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', 'meta_json', 'id=' . $entryId, ['limit' => 1]));
    if (!is_array($entry)) {
        return null;
    }

    return af_kb_extract_rules_from_meta_json((string)($entry['meta_json'] ?? ''));
}

function af_kb_detect_entry_data_json(array $entry): array
{
    $default = ['source' => 'none', 'json' => '{}'];

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!empty($meta['rules']) && is_array($meta['rules'])) {
        $json = json_encode($meta['rules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            return ['source' => 'entries.meta_json.rules', 'json' => $json];
        }
    }

    return $default;
}

function af_kb_render_data_table(string $json): string
{
    $decoded = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return '';
    }

    $rows = '';
    foreach ($decoded as $key => $value) {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $rows .= '<tr><th>' . htmlspecialchars_uni((string)$key) . '</th><td>'
            . htmlspecialchars_uni((string)$value) . '</td></tr>';
    }

    if ($rows === '') {
        return '';
    }

    return '<table class="af-kb-data-table">' . $rows . '</table>';
}

function af_kb_render_tech_details(string $label, string $json, string $copyLabel = '', bool $collapsible = true): string
{
    $json = trim($json);
    if ($json === '' || af_kb_is_empty_json($json)) {
        return '';
    }

    $table = af_kb_render_data_table($json);
    if ($table === '') {
        return '';
    }

    $copyButton = '';
    if ($copyLabel !== '') {
        $copyButton = '<button type="button" class="af-kb-copy-json" data-json="' . htmlspecialchars_uni($json) . '">'
            . htmlspecialchars_uni($copyLabel) . '</button>';
    }

    $content = $copyButton . $table;
    return $collapsible
        ? '<details class="af-kb-tech"><summary>' . htmlspecialchars_uni($label) . '</summary>' . $content . '</details>'
        : '<section class="af-kb-technical-section"><h4 class="af-section-heading">' . htmlspecialchars_uni($label) . '</h4>' . $content . '</section>';
}

function af_kb_get_entry_ui(array $entry): array
{
    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? ''));
    $ui = [];
    if (!empty($meta['ui']) && is_array($meta['ui'])) {
        $ui = $meta['ui'];
    }

    return [
        'icon_class' => (string)($ui['icon_class'] ?? $entry['icon_class'] ?? ''),
        'icon_url' => (string)($ui['icon_url'] ?? $entry['icon_url'] ?? ''),
        'background_url' => (string)($ui['background_url'] ?? $entry['bg_url'] ?? ''),
        'background_tab_url' => (string)($meta['background_tab_url'] ?? $ui['background_tab_url'] ?? ''),
    ];
}

function af_kb_get_entry_summary(string $type, string $key, bool $http = false): array
{
    $type = af_kb_resolve_requested_type($type);
    static $cache = [];
    $cacheKey = ($http ? 'http:' : '') . $type . ':' . $key;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    global $db;

    $where = "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'";
    if (!af_kb_can_edit()) {
        $where .= " AND active=1";
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', $where, ['limit' => 1]));
    if (!$entry || ($http && !af_kb_http_entry_visible($entry, 'catalog', af_kb_can_edit()))) {
        $cache[$cacheKey] = [];
        return [];
    }

    $ui = af_kb_get_entry_ui($entry);
    $title = af_kb_pick_text($entry, 'title') ?: $entry['key'];
    $techHint = af_kb_build_tech_hint(af_kb_pick_text($entry, 'tech'));

    $cache[$cacheKey] = [
        'title' => $title,
        'icon_url' => $ui['icon_url'],
        'icon_class' => $ui['icon_class'],
        'tech_hint' => $techHint,
    ];

    return $cache[$cacheKey];
}

/* -------------------- ATF UTILITIES -------------------- */

function af_kb_parse_atf_options(string $rawOptions): array
{
    $result = [];
    $lines = preg_split('/\r\n|\r|\n/', $rawOptions);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (strpos($line, '=') === false) {
            $result[$line] = $line;
            continue;
        }
        [$key, $label] = array_map('trim', explode('=', $line, 2));
        if ($key === '') {
            continue;
        }
        $result[$key] = $label === '' ? $key : $label;
    }

    return $result;
}

function af_kb_resolve_atf_select_label(string $fieldOptions, string $rawValue): string
{
    $map = af_kb_parse_atf_options($fieldOptions);
    return $map[$rawValue] ?? $rawValue;
}

/* -------------------- RUNTIME -------------------- */

function af_knowledgebase_init(): void
{
    global $plugins;

    $plugins->add_hook('misc_start', 'af_kb_misc_route', 10);
    $plugins->add_hook('pre_output_page', 'af_knowledgebase_pre_output', 10);
    $plugins->add_hook('parse_message_end', 'af_kb_parse_message_end', 10);
}

function af_kb_build_sceditor_assets_and_init(string $bburl, string $pageHtml): array
{
    // Возвращает ['assets' => '...', 'init' => '...']
    $assets = '';
    $init = '';

    $root = defined('MYBB_ROOT') ? MYBB_ROOT : '';
    if ($root === '') {
        return ['assets' => '', 'init' => ''];
    }

    // Проверяем наличие SCEditor файлов в ФС
    $sceditorBaseFs = rtrim($root, '/\\') . '/jscripts/sceditor/';
    $hasCore =
        is_file($sceditorBaseFs . 'jquery.sceditor.min.js') &&
        is_file($sceditorBaseFs . 'jquery.sceditor.bbcode.min.js');

    // mybb-адаптер и тема - опционально, но желательно
    $hasMybb = is_file($sceditorBaseFs . 'jquery.sceditor.mybb.min.js');
    $hasTheme = is_file($sceditorBaseFs . 'themes/default.min.css');
    $hasContentCss = is_file($sceditorBaseFs . 'themes/content.min.css') || is_file($sceditorBaseFs . 'themes/content.css');

    if (!$hasCore) {
        // SCEditor отсутствует — не подключаем, чтобы не было 404/ошибок.
        return ['assets' => '', 'init' => ''];
    }

    // Фолбэк jQuery: только если на странице нет упоминаний jquery.* в HTML
    $hasJqInHtml = (stripos($pageHtml, 'jscripts/jquery') !== false)
        || (stripos($pageHtml, 'jquery.min.js') !== false)
        || (stripos($pageHtml, 'jquery.js') !== false);

    if (!$hasJqInHtml) {
        // На всякий пожарный — подгружаем стандартный jQuery MyBB.
        // (Если он уже есть в headerinclude — этот блок не добавится.)
        if (is_file(rtrim($root, '/\\') . '/jscripts/jquery.js')) {
            $assets .= '<script src="'.$bburl.'/jscripts/jquery.js"></script>';
        }
        if (is_file(rtrim($root, '/\\') . '/jscripts/jquery.plugins.min.js')) {
            $assets .= '<script src="'.$bburl.'/jscripts/jquery.plugins.min.js"></script>';
        }
    }

    if ($hasTheme) {
        $assets .= '<link rel="stylesheet" type="text/css" href="'.$bburl.'/jscripts/sceditor/themes/default.min.css" />';
    }

    $assets .= '<script src="'.$bburl.'/jscripts/sceditor/jquery.sceditor.min.js"></script>';
    $assets .= '<script src="'.$bburl.'/jscripts/sceditor/jquery.sceditor.bbcode.min.js"></script>';

    if ($hasMybb) {
        $assets .= '<script src="'.$bburl.'/jscripts/sceditor/jquery.sceditor.mybb.min.js"></script>';
    }

    // content css (если есть) — улучшает вид редактора
    $contentCssUrl = '';
    if (is_file($sceditorBaseFs . 'themes/content.min.css')) {
        $contentCssUrl = $bburl.'/jscripts/sceditor/themes/content.min.css';
    } elseif (is_file($sceditorBaseFs . 'themes/content.css')) {
        $contentCssUrl = $bburl.'/jscripts/sceditor/themes/content.css';
    }

    // Инициализацию SCEditor выполняет knowledgebase.js.
    // Здесь пробрасываем style в глобальные опции, чтобы редактор применял content.css.
    if ($contentCssUrl !== '') {
        $init = '<script>(function(){window.sceditor_options=window.sceditor_options||{};window.sceditor_options.style='
            . json_encode($contentCssUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . ';})();</script>';
    }

    return ['assets' => $assets, 'init' => $init];
}

function af_knowledgebase_pre_output(string &$page = ''): void
{
    global $mybb, $lang;

    $action = $mybb->get_input('action');
    $thisScript = defined('THIS_SCRIPT') ? strtolower((string)THIS_SCRIPT) : '';
    $isKbScript = $thisScript === 'kb.php';
    if ($isKbScript && $action === '') {
        $action = 'kb';
    }
    $is_kb_page = in_array(
        $action,
        ['kb', 'view', 'kb_edit', 'kb_type_edit', 'kb_help', 'kb_manage_categories'],
        true
    );
    $isKbViewPage = in_array($action, ['kb', 'view'], true);
    $isKbEditorPage = in_array($action, ['kb_edit', 'kb_type_edit'], true);

    $enabled = !empty($mybb->settings['af_knowledgebase_enabled']);
    // Dedupe KB assets/markers regardless of source of injection.
    af_kb_strip_assets_from_html($page);

    // ATF-TS-11.1-C: mark the rendered KB page shell; DB-first template rows stay untouched.
    if (strpos($page, 'af-kb-page') !== false
        && strpos($page, 'data-atf-component="atf.kb.page"') === false) {
        $kbSurface = function_exists('af_atf_surface_attributes') ? af_atf_surface_attributes('atf.kb.page') : '';
        if ($kbSurface !== '') {
            $page = preg_replace('~<div\b([^>]*\baf-kb-page\b[^>]*)>~', '<div$1' . $kbSurface . '>', $page, 1);
        }
    }
    $hasKbChips = stripos($page, 'af-kb-chip') !== false;
    // Keep this response detection owner-local. Knowledge Base must declare
    // and authorize its editor integration rather than relying on an AF-core
    // exception for AdvancedEditor.
    $hasSupportedEditor = (bool)preg_match(
        '~<textarea\b(?=[^>]*(?:\bname=["\']message["\']|\bclass=["\'][^"\']*(?:\baf-kb-editor\b|\baf-atf-bbcode-editor\b)))[^>]*>~i',
        $page
    );
    $pageAssetsAllowed = $is_kb_page && af_kb_frontend_asset_allowed('page_runtime');
    $chipAssetsAllowed = $hasKbChips
        && af_kb_frontend_asset_allowed('chip_runtime', ['has_kb_chip' => true]);
    $editorAssetsAllowed = $hasSupportedEditor
        && af_kb_frontend_asset_allowed('editor_integration', ['has_supported_editor' => true]);
    if ($enabled && ($pageAssetsAllowed || $chipAssetsAllowed || $editorAssetsAllowed)) {
        $bburl = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
        if ($bburl !== '') {
            $assetsBase = $bburl . '/inc/plugins/advancedfunctionality/addons/' . AF_KB_ID . '/assets';

            $cssTag = '';
            $jsTag = '';
            $editorAssets = '';
            $editorInit = '';
            $bodyBgCss = '';
            $langTag = '';
            $endpointTag = '';
            $chipsJs = '';
            $insertJs = '';
            $runtimeModeTag = '';
            $kbUiCss = '';

            if ($pageAssetsAllowed || $chipAssetsAllowed || $editorAssetsAllowed) {
                // KB base css/js
                $cssTag .= af_kb_build_css_include_tag('assets/knowledgebase.css');
                $kbUiCss  = af_kb_build_css_include_tag('assets/knowledgebase_kbui.css');

                if ($isKbEditorPage) {
                    // Heavy editor runtime must stay only on KB edit/create paths.
                    $jsTag  .= '<script src="'.$assetsBase.'/knowledgebase.js?v='.af_kb_asset_version('knowledgebase.js').'"></script>';
                } elseif ($isKbViewPage) {
                    // Real KB view/list pages need the full view runtime for
                    // character filters, status modal and chip interaction.
                    $chipsJs  = '<script src="'.$assetsBase.'/knowledgebase_chips.js?v='.af_kb_asset_version('knowledgebase_chips.js').'"></script>';
                } elseif ($chipAssetsAllowed) {
                    // Embedded chips on showthread/member/forumdisplay/sheets
                    // get only the event bootstrap. The main chip runtime is
                    // fetched after the first real pointer/focus/click.
                    $chipsJs  = '<script src="'.$assetsBase.'/knowledgebase_chips_bootstrap.js?v='.af_kb_asset_version('knowledgebase_chips_bootstrap.js').'"></script>';
                }

                // ✅ ВАЖНО: фон для body — инжектим в конец <head>, с !important
                // и только для action=kb (витрина категории/записи)
                if ($isKbViewPage && strpos($page, '<!--af_kb_body_bg-->') === false) {
                    $bgUrl = af_kb_resolve_body_bg_for_request();
                    $bodyBgCss = af_kb_build_body_bg_style($bgUrl);
                }
            }

            // SCEditor только на страницах редактирования KB
            if ($isKbEditorPage && $pageAssetsAllowed
                && af_kb_frontend_asset_allowed('sceditor_stack')) {
                $bundle = af_kb_build_sceditor_assets_and_init($bburl, $page);
                $editorAssets = $bundle['assets'] ?? '';
                $editorInit   = $bundle['init'] ?? '';
            }

            if ($pageAssetsAllowed || $chipAssetsAllowed || $editorAssetsAllowed) {
                $runtimeModeTag = '<script>window.afKbRuntimeMode='
                    . json_encode($isKbEditorPage ? 'editor' : 'view', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    . ';</script>';

                $endpointTag = '<script>window.afKbEndpoints=' . json_encode([
                    'get' => af_kb_url(['action' => 'kb_get']),
                    'list' => af_kb_url(['action' => 'kb_list']),
                    'types' => af_kb_url(['action' => 'kb_types']),
                    'children' => af_kb_url(['action' => 'kb_children']),
                    'json_list' => af_kb_url(['action' => 'kb_json_list']),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>';

                if ($editorAssetsAllowed) {
                    af_knowledgebase_load_lang(false);
                    $langPayload = json_encode([
                        'kbInsertLabel'  => $lang->af_kb_kb_insert_label ?? 'KB',
                        'kbInsertTitle'  => $lang->af_kb_kb_insert_title ?? 'Insert KB',
                        'kbInsertSearch' => $lang->af_kb_kb_insert_search ?? 'Search...',
                        'kbInsertSelect' => $lang->af_kb_kb_insert_select ?? 'Select category',
                        'kbInsertEmpty'  => $lang->af_kb_kb_insert_empty ?? 'Nothing found',
                        'kbInsertHint'   => $lang->af_kb_kb_insert_hint ?? 'Select category or continue search',
                        'kbInsertButton' => $lang->af_kb_kb_insert_button ?? 'Insert',
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $langTag = $langPayload !== false ? '<script>window.afKbLang='.$langPayload.';</script>' : '';

                    // The picker needs only its lazy JSON endpoints and a
                    // mechanic default. Entries themselves remain unloaded
                    // until the user chooses a type or searches.
                    $endpointTag = '<script>window.afKbEndpoints=' . json_encode([
                        'get' => af_kb_url(['action' => 'kb_get']),
                        'list' => af_kb_url(['action' => 'kb_list', 'manage' => af_kb_can_edit() ? 1 : 0]),
                        'types' => af_kb_url(['action' => 'kb_types', 'manage' => af_kb_can_edit() ? 1 : 0]),
                        'children' => af_kb_url(['action' => 'kb_children']),
                        'json_list' => af_kb_url(['action' => 'kb_json_list']),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';window.afKbInsertMechanic='
                        . json_encode(af_kb_get_catalog_active_mechanic_key(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . ';</script>';

                    if (!empty($mybb->settings['af_advancededitor_enabled'])) {
                        $kbInsertRuntime = [
                            'activation' => 'editor-focus', 'requires' => [],
                            'js' => [$assetsBase.'/knowledgebase_insert.js?v='.af_kb_asset_version('knowledgebase_insert.js')],
                            'css' => [$assetsBase.'/knowledgebase_insert.css?v='.af_kb_asset_version('knowledgebase_insert.css')],
                        ];
                        $kbInsertButton = ['cmd' => 'af_kb_insert', 'label' => 'KB',
                            'icon' => function_exists('af_advancededitor_shell_icon_url') ? af_advancededitor_shell_icon_url('book.svg')
                                : rtrim((string)$mybb->settings['bburl'], '/') . '/inc/plugins/advancedfunctionality/addons/advancededitor/assets/img/book.svg',
                            'title' => $lang->af_kb_kb_insert_title ?? 'Insert KB',
                            'handler' => 'kb_insert', 'capability' => 'kb-insert'];
                        // Also share metadata with the later AdvancedEditor pre-output compiler.
                        $GLOBALS['af_ae_external_capabilities']['kb-insert'] = $kbInsertRuntime;
                        $GLOBALS['af_ae_external_buttons']['af_kb_insert'] = $kbInsertButton;
                        if (function_exists('af_advancededitor_shell_attach_button')) {
                            $page = af_advancededitor_shell_attach_button($page, $kbInsertButton);
                        }
                        $insertJs = '<script>window.afAeCapabilities=window.afAeCapabilities||{};window.afAeCapabilities["kb-insert"]='
                            .json_encode($kbInsertRuntime, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
                            .';window.afAeButtons=window.afAeButtons||[];window.afAeButtons.push('
                            .json_encode($kbInsertButton, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>';
                    } elseif ($isKbEditorPage) {
                        // Legacy/plain KB editor fallback stays local to KB
                        // edit/create pages. Ordinary showthread must never
                        // eager-load the insert integration.
                        $cssTag .= '<link rel="stylesheet" href="'.$assetsBase.'/knowledgebase_insert.css?v='.af_kb_asset_version('knowledgebase_insert.css').'" />';
                        $insertJs = '<script src="'.$assetsBase.'/knowledgebase_insert.js?v='.af_kb_asset_version('knowledgebase_insert.js').'"></script>';
                    }
                }

                if ($isKbEditorPage) {

                    $arpgMechanicsUiOptions = [
                        'ability_type' => af_kb_get_arpg_mechanics_options('ability_type'),
                        'ability_subtype' => af_kb_get_arpg_mechanics_options('ability_subtype'),
                        'ability_slot' => af_kb_get_arpg_mechanics_options('ability_slot'),
                        'ability_damage_type' => af_kb_get_arpg_mechanics_options('ability_damage_type'),
                        'ability_targeting' => af_kb_get_arpg_mechanics_options('ability_targeting'),
                        'formula_profile' => af_kb_get_arpg_mechanics_options('formula_profile'),
                        'ability_range' => af_kb_get_arpg_mechanics_options('ability_range'),
                        'combat_duration_unit' => af_kb_get_arpg_mechanics_options('combat_duration_unit'),
                        'ability_effect_type' => af_kb_get_arpg_mechanics_options('ability_effect_type'),
                        'ability_effect_operation' => af_kb_get_arpg_mechanics_options('ability_effect_operation'),
                        'ability_resource' => af_kb_get_arpg_mechanics_options('ability_resource'),
                        'status_def' => af_kb_get_arpg_mechanics_options('status_def'),
                        'resource_def' => af_kb_get_arpg_mechanics_options('resource_def'),
                        'character_stat' => array_map(static function ($key, $labels) { return ['key' => $key, 'label_ru' => (string)($labels['ru'] ?? $key), 'label_en' => (string)($labels['en'] ?? $key)]; }, array_keys(af_kb_character_stats_labels_dictionary()), array_values(af_kb_character_stats_labels_dictionary())),
                        'character_gender' => af_kb_get_arpg_mechanics_options('character_gender'),
                        'weapon_type' => af_kb_get_arpg_mechanics_options('weapon_type', 'weapon_type'),
                    ];
                    $arpgPublicTypeUiOptions = [
                        'arpg_element' => af_kb_get_public_type_options('arpg_element'),
                        'arpg_origin' => af_kb_get_public_type_options('arpg_origin'),
                        'arpg_archetype' => af_kb_get_public_type_options('arpg_archetype'),
                        'arpg_faction' => af_kb_get_public_type_options('arpg_faction'),
                    ];
                    $arpgElementReference = null;
                    if ($isKbEditorPage && af_kb_can_edit() && $mybb->get_input('type') === 'arpg_element') {
                        $elementInfo = af_kb_arpg_read_element((string)$mybb->get_input('key'));
                        if ($elementInfo['supported'] && $elementInfo['definition']) {
                            $arpgElementReference = array_intersect_key($elementInfo['definition'], array_flip(['key','kind','definition_version','fingerprint']));
                        }
                    }
                    $arpgOriginVariantUiOptions = [];
                    foreach ($arpgPublicTypeUiOptions['arpg_origin'] as $originOption) {
                        $originKey = trim((string)($originOption['key'] ?? $originOption['value'] ?? ''));
                        if ($originKey === '') {
                            continue;
                        }
                        $arpgOriginVariantUiOptions[$originKey] = [];
                        foreach (af_kb_get_origin_variants($originKey, true) as $relation) {
                            $variant = (array)($relation['variant'] ?? []);
                            $variantKey = trim((string)($variant['key'] ?? ''));
                            if ($variantKey === '') {
                                continue;
                            }
                            $arpgOriginVariantUiOptions[$originKey][] = [
                                'key' => $variantKey,
                                'label_ru' => (string)($variant['title_ru'] ?? $variantKey),
                                'label_en' => (string)($variant['title_en'] ?? $variant['title_ru'] ?? $variantKey),
                            ];
                        }
                    }
                    $endpointTag = '<script>window.afKbEndpoints=' . json_encode([
                        'get' => af_kb_url(['action' => 'kb_get']),
                        'list' => af_kb_url(['action' => 'kb_list']),
                        'types' => af_kb_url(['action' => 'kb_types']),
                        'children' => af_kb_url(['action' => 'kb_children']),
                        'json_list' => af_kb_url(['action' => 'kb_json_list']),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';window.afKbInsertMechanic='
                        . json_encode(af_kb_get_catalog_active_mechanic_key(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . ';window.afKbArpgMechanicsOptionSets='
                        . json_encode($arpgMechanicsUiOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . ';window.afKbArpgPublicTypeOptions='
                        . json_encode($arpgPublicTypeUiOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . ';window.afKbArpgElementReference=' . json_encode($arpgElementReference, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
                        . ';window.afKbArpgOriginVariantOptions='
                        . json_encode($arpgOriginVariantUiOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . ';</script>';

                    $chipsJs  = '<script src="'.$assetsBase.'/knowledgebase_chips.js?v='.af_kb_asset_version('knowledgebase_chips.js').'"></script>';
                }
            }

            // ✅ bodyBgCss ставим ближе к концу head, чтобы перебить тему
            $inject = $cssTag
                . $kbUiCss
                . $editorAssets
                . $jsTag
                . $chipsJs
                . $insertJs
                . $langTag
                . $endpointTag
                . $runtimeModeTag
                . $editorInit
                . $bodyBgCss
                . AF_KB_MARK;

            if (stripos($page, '</head>') !== false) {
                $page = str_ireplace('</head>', $inject . '</head>', $page);
            } else {
                $page .= $inject;
            }
        }
    }

    // Навлинк (оставляю твою логику как есть)
    if ($enabled && (int)af_kb_get_setting('af_kb_nav_link_enabled', 1) === 1 && af_kb_can_view()) {
        if (strpos($page, '<!--af_kb_nav-->') === false) {
            af_knowledgebase_load_lang(false);
            $linkText = $lang->af_knowledgebase_name ?? 'KB';
            $li = '<li class="af-kb-link"><a href="' . af_kb_url() . '">'.htmlspecialchars_uni($linkText).'</a></li><!--af_kb_nav-->';
            $patched = preg_replace(
                '~(<ul[^>]*class="[^"]*\bmenu\b[^"]*\btop_links\b[^"]*"[^>]*>)(.*?)(</ul>)~is',
                '$1$2'.$li.'$3',
                $page,
                1
            );
            if ($patched !== null) {
                $page = $patched;
            }
        }
    }

    if ($enabled && af_kb_alias_available()) {
        $page = af_kb_normalize_legacy_misc_kb_urls($page);
    }
}

function af_kb_normalize_legacy_misc_kb_urls(string $html): string
{
    return preg_replace_callback(
        '~misc\.php\?(?:[^"\'\s<>]*?)action=(kb(?:_[a-z0-9_]+)?)([^"\'\s<>]*)~i',
        static function (array $m): string {
            $action = strtolower((string)($m[1] ?? 'kb'));
            $tail = html_entity_decode((string)($m[2] ?? ''), ENT_QUOTES, 'UTF-8');
            $tail = ltrim($tail, '&');
            parse_str($tail, $params);
            if ($action !== 'kb') {
                $params = array_merge(['action' => $action], $params);
            }

            return af_kb_url($params);
        },
        $html
    ) ?? $html;
}

function af_kb_parse_message_end(&$message, &$options = null): void
{
    global $mybb;

    if (empty($mybb->settings['af_knowledgebase_enabled'])) {
        return;
    }

    if (!af_kb_can_view()) {
        return;
    }

    if (!is_string($message) || stripos($message, '[kb=') === false) {
        return;
    }

    $message = preg_replace_callback(
        '/\\[kb=([a-z0-9_-]{2,64}):([a-z0-9_-]{2,64})\\]/i',
        static function (array $matches): string {
            $type = strtolower($matches[1]);
            $key  = strtolower($matches[2]);

            $summary = af_kb_get_entry_summary($type, $key, true);
            if (!$summary) return $matches[0];
            $title   = $summary['title'] ?? ($type . ':' . $key);

            $iconHtml = af_kb_build_icon_html($summary['icon_url'] ?? '', $summary['icon_class'] ?? '');
            $iconWrap = $iconHtml !== '' ? '<span class="af-kb-chip-icon">' . $iconHtml . '</span>' : '';

            $techHint = $summary['tech_hint'] ?? '';

            $attrs = ' data-kb-type="' . htmlspecialchars_uni($type) . '" data-kb-key="' . htmlspecialchars_uni($key) . '"'
                   . ' data-kb-title="' . htmlspecialchars_uni($title) . '"';
            if ($techHint !== '') {
                $attrs .= ' data-tech-hint="' . htmlspecialchars_uni($techHint) . '"';
            }

            return '<span class="af-kb-chip"' . $attrs . '>' . $iconWrap
                 . '<span class="af-kb-chip-label">' . htmlspecialchars_uni($title) . '</span></span>';
        },
        $message
    );
}

function af_kb_find_type_row(string $typeKey): ?array
{
    global $db;

    $safeType = $db->escape_string($typeKey);
    $q = $db->simple_select('af_kb_types', '*', "(type='".$safeType."' OR type_key='".$safeType."')");
    $best = null;
    $bestScore = -1;
    while ($row = $db->fetch_array($q)) {
        $score = 0;
        if ((string)($row['type_key'] ?? '') === $typeKey) {
            $score += 100;
        }
        if ((string)($row['type'] ?? '') === $typeKey) {
            $score += 50;
        }
        if ((int)($row['active'] ?? 0) === 1) {
            $score += 10;
        }
        $score += 1;

        $rowId = (int)($row['id'] ?? 0);
        $bestId = (int)($best['id'] ?? 0);
        if ($best === null || $score > $bestScore || ($score === $bestScore && $rowId > $bestId)) {
            $best = $row;
            $bestScore = $score;
        }
    }

    return $best ?: null;
}

function af_kb_normalize_mechanic_key(string $mechanicKey): string
{
    $normalized = strtolower(trim($mechanicKey));
    return $normalized !== '' ? $normalized : AF_KB_DEFAULT_MECHANIC_KEY;
}

/**
 * @param array|string $typeDefOrKey
 */

function af_kb_resolve_type_alias(string $requestedType): string
{
    $type = strtolower(trim($requestedType));
    if ($type === '') {
        return '';
    }

    $aliases = [
        'origin' => 'arpg_origin',
        'provenance' => 'arpg_origin',
        'race_origin' => 'arpg_origin',
        'archetype' => 'arpg_archetype',
        'class_arpg' => 'arpg_archetype',
        'element' => 'arpg_element',
        'faction' => 'arpg_faction',
        'bestiary_arpg' => 'arpg_bestiary',
        'ability_arpg' => 'arpg_ability',
        'talent_arpg' => 'arpg_talent',
        'item_arpg' => 'arpg_item',
        'lore_arpg' => 'arpg_lore',
    ];

    foreach (af_kb_arpg_character_field_type_contract() as $fieldName => $typeKey) {
        $aliases[$fieldName] = $typeKey;
    }

    return (string)($aliases[$type] ?? $type);
}

function af_kb_resolve_requested_type(string $requestedType): string
{
    $type = af_kb_resolve_type_alias($requestedType);
    if ($type === '') {
        return '';
    }

    $typeRow = af_kb_find_type_row($type);
    if ($typeRow) {
        $resolved = trim((string)($typeRow['type_key'] ?? $typeRow['type'] ?? ''));
        if ($resolved !== '') {
            return $resolved;
        }
    }

    return $type;
}

function af_kb_get_type_mechanic_key($typeDefOrKey): string
{
    $typeDef = null;
    if (is_array($typeDefOrKey)) {
        $typeDef = $typeDefOrKey;
    } else {
        $typeKey = trim((string)$typeDefOrKey);
        if ($typeKey !== '') {
            $typeDef = af_kb_find_type_row($typeKey);
        }
    }

    $raw = '';
    if (is_array($typeDef)) {
        $raw = (string)($typeDef['mechanic_key'] ?? '');
    }

    if (trim($raw) !== '') {
        return af_kb_normalize_mechanic_key($raw);
    }

    return af_kb_get_default_mechanic_mode();
}

function af_kb_get_mechanic_profile(string $mechanicKey): array
{
    $normalized = af_kb_normalize_mechanic_key($mechanicKey);

    if ($normalized === 'arpg') {
        $typeProfileMap = [];
        foreach (af_kb_arpg_supported_types() as $supportedType) {
            $typeProfileMap[$supportedType] = $supportedType;
        }
        $typeProfileMap['character'] = 'arpg_character';

        return [
            'mechanic_key' => 'arpg',
            'status' => 'active',
            'enabled' => true,
            'rules_schema_ids' => [
                'default' => AF_KB_ARPG_META_SCHEMA,
                'meta' => AF_KB_ARPG_META_SCHEMA,
                'rules' => AF_KB_ARPG_RULES_SCHEMA,
                'mechanics' => AF_KB_ARPG_MECHANICS_SCHEMA,
                'sheet_normalized' => AF_KB_ARPG_SHEET_NORMALIZED_SCHEMA,
            ],
            'ui_profile_id' => 'arpg',
            'ui_config' => [
                'routing_mode' => 'mechanic_aware_arpg',
            ],
            'providers' => [
                'rules_config' => 'af_kb_default_type_rules_config_arpg',
                'type_profile' => 'af_kb_get_type_profile_definition_arpg',
                'schema' => 'af_kb_get_type_schema_arpg',
                'validator' => 'af_kb_validate_rules_json_by_type_arpg',
            ],
            'type_profile_map' => $typeProfileMap,
            'validator_hooks' => [
                'rules_json_by_type' => 'af_kb_validate_rules_json_by_type_arpg',
            ],
        ];
    }

    return [
        'mechanic_key' => AF_KB_DEFAULT_MECHANIC_KEY,
        'status' => 'active',
        'enabled' => true,
        'rules_schema_ids' => [
            'default' => AF_KB_RULES_SCHEMA,
            'item' => 'af_kb.item.v2',
        ],
        'ui_profile_id' => 'dnd',
        'ui_config' => [
            'routing_mode' => 'legacy_dnd',
        ],
        'providers' => [
            'rules_config' => 'af_kb_default_type_rules_config_dnd',
            'type_profile' => 'af_kb_get_type_profile_definition_dnd',
            'schema' => 'af_kb_get_type_schema_dnd',
            'validator' => 'af_kb_validate_rules_json_by_type_dnd',
        ],
        'type_profile_map' => [
            'race' => 'race',
            'race_variant' => 'race_variant',
            'class' => 'class',
            'theme' => 'theme',
            'skill' => 'skill',
            'knowledge' => 'knowledge',
            'language' => 'language',
            'item' => 'item',
            'spell' => 'spell',
            'condition' => 'condition',
            'perk' => 'perk',
            'faction' => 'faction',
            'lore' => 'lore',
        ],
        'validator_hooks' => [
            'rules_json_by_type' => 'af_kb_validate_rules_json_by_type_dnd',
        ],
    ];
}

function af_kb_find_item_kind_row(string $kindKey): ?array
{
    global $db;

    if ($kindKey === '' || !$db->table_exists('af_kb_item_kinds')) {
        return null;
    }

    $row = $db->fetch_array($db->simple_select('af_kb_item_kinds', '*', "kind_key='".$db->escape_string($kindKey)."'", ['limit' => 1]));
    return $row ?: null;
}


function kb_parse_rules(array $entry): array
{
    $candidates = [];
    if (!empty($entry['rules_json'])) {
        $candidates[] = af_kb_decode_json((string)$entry['rules_json']);
    }
    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (($meta['schema'] ?? '') === AF_KB_RULES_SCHEMA) {
        $candidates[] = $meta;
    }
    if (is_array($meta['rules'] ?? null)) {
        $candidates[] = (array)$meta['rules'];
    }
    if (is_array($entry['rules'] ?? null)) {
        $candidates[] = (array)$entry['rules'];
    }
    if (!empty($entry['data_json'])) {
        $dataRoot = af_kb_decode_json((string)$entry['data_json']);
        if (is_array($dataRoot) && $dataRoot) {
            $candidates[] = $dataRoot;
            if (is_array($dataRoot['rules'] ?? null)) {
                $candidates[] = (array)$dataRoot['rules'];
            }
        }
    }
    foreach ($candidates as $rules) {
        if (is_array($rules) && $rules) {
            return $rules;
        }
    }
    return [];
}

function af_kb_is_internal_service_type(string $typeKey, ?string $mechanicKey = null): bool
{
    if ($typeKey === '') {
        return false;
    }

    $normalizedMechanic = af_kb_normalize_mechanic_key((string)$mechanicKey);
    if ($normalizedMechanic !== '' && $normalizedMechanic !== 'arpg') {
        return false;
    }

    return in_array($typeKey, af_kb_arpg_internal_types(), true);
}

/** Catalog discovery excludes service types regardless of the editor's mechanic selection. */
function af_kb_catalog_service_keys_sql(): string
{
    global $db;
    return "'" . implode("','", array_map([$db, 'escape_string'], af_kb_arpg_internal_types())) . "'";
}

function af_kb_catalog_type_visibility_where(): string
{
    global $db;
    $keys = af_kb_catalog_service_keys_sql();
    // Releases that have not reactivated KB can still read the old schema.
    $visibility = $db->field_exists('show_in_catalog', 'af_kb_types') ? ' AND show_in_catalog=1' : '';
    return "active=1{$visibility} AND COALESCE(type,'') NOT IN ({$keys}) AND COALESCE(type_key,'') NOT IN ({$keys})";
}

function af_kb_catalog_type_is_public(?array $row): bool
{
    $internal = af_kb_arpg_internal_types();
    return !empty($row['active']) && (int)($row['show_in_catalog'] ?? 1) === 1
        && !in_array($row['type'] ?? '', $internal, true)
        && !in_array($row['type_key'] ?? '', $internal, true);
}

/** HTTP read policy only. Trusted PHP consumers retain their own checks. */
function af_kb_http_entry_visible(array $entry, string $context, bool $canEdit, ?array $typeRow = null): bool
{
    if ($canEdit) return true;
    return !empty($entry['active'])
        && af_kb_catalog_type_is_public($typeRow ?? af_kb_find_type_row((string)$entry['type']))
        && af_kb_entry_visible_in_context($entry, $context, false);
}

function af_kb_resolve_entry_visibility(array $entry): array
{
    $visibility = [
        'catalog' => true,
        'search' => true,
        'internal' => false,
    ];

    $type = (string)($entry['type'] ?? '');
    if ($type === AF_KB_COMPETENCY_TYPE) {
        $issues = [];
        $rules = af_kb_arpg_acs_source($entry, $issues)['rules'];
        if ($issues || af_kb_competency_rules_error($rules) !== null) {
            return ['catalog'=>false, 'search'=>false, 'internal'=>true];
        }
    } elseif ($type === AF_KB_SPECIALIZATION_TYPE) {
        $issues = [];
        $rules = af_kb_arpg_acs_source($entry, $issues)['rules'];
        if ($issues || af_kb_specialization_rules_diagnostics($rules, true)) {
            return ['catalog'=>false, 'search'=>false, 'internal'=>true];
        }
    } else {
        $rules = kb_parse_rules($entry);
    }
    if (isset($rules['visibility']) && is_array($rules['visibility'])) {
        foreach (['catalog', 'search', 'internal'] as $flag) {
            if (array_key_exists($flag, $rules['visibility'])) {
                $visibility[$flag] = !empty($rules['visibility'][$flag]);
            }
        }
    }

    $mechanicKey = af_kb_get_type_mechanic_key($type);
    if (af_kb_is_internal_service_type($type, $mechanicKey)) {
        $visibility['catalog'] = false;
        $visibility['search'] = false;
        $visibility['internal'] = true;
    }

    return $visibility;
}

function af_kb_entry_visible_in_context(array $entry, string $context, bool $canEdit): bool
{
    if ($canEdit) {
        return true;
    }

    if (($entry['type'] ?? null) === AF_KB_COMPETENCY_TYPE) {
        static $competencyCategories;
        $competencyCategories ??= af_kb_cat_get_flat(AF_KB_COMPETENCY_TYPE);
        $category = af_kb_entry_get_categories((int)($entry['id'] ?? 0))['primary'];
        if (!af_kb_competency_category_active($category, $competencyCategories)) return false;
    }
    $visibility = af_kb_resolve_entry_visibility($entry);
    if (!empty($visibility['internal'])) {
        return false;
    }

    if ($context === 'search') {
        return !empty($visibility['search']);
    }

    return !empty($visibility['catalog']);
}

function kb_collect_blocks(array $entry): array
{
    $out = [];
    foreach (['meta_json', 'data_json'] as $field) {
        $payload = af_kb_decode_json((string)($entry[$field] ?? '{}'));
        foreach ((array)($payload['blocks'] ?? $payload['blockdata'] ?? []) as $block) {
            if (!is_array($block)) continue;
            $key = (string)($block['block_key'] ?? '');
            if ($key !== '') $out[$key] = $block;
        }
        foreach ($payload as $k => $v) {
            if (strpos((string)$k, 'block_') === 0 && is_array($v)) {
                $out[substr((string)$k, 6)] = $v;
            }
        }
    }
    return $out;
}

function kb_resolve_ui_schema(array $typeRow, ?array $kindRow): array
{
    $typeKey = (string)($typeRow['type_key'] ?? $typeRow['type'] ?? '');
    $schema = af_kb_decode_json((string)($typeRow['ui_schema_json'] ?? ''));
    if (!$schema) {
        $schema = af_kb_default_ui_schema_for_type($typeKey);
    }
    if ($kindRow) {
        $schema = af_kb_apply_overlay_to_schema($schema, af_kb_decode_json((string)($kindRow['ui_schema_json'] ?? '{}')));
    }
    return $schema;
}

function kb_resolve_data_for_ui(array $rules, array $blocks, array $overlay): array
{
    $defaults = (array)($overlay['root_defaults'] ?? []);
    $resolved = array_replace_recursive($defaults, $rules);
    $equip = (array)($resolved['equip'] ?? []);
    return ['rules' => $resolved, 'blocks' => $blocks, 'equip' => $equip];
}

function af_kb_humanize_effect(array $effect, bool $isRu): string
{
    $op = (string)($effect['op'] ?? '');
    $skill = (string)($effect['skill'] ?? '');
    $scope = (string)($effect['scope'] ?? '');
    $value = (string)($effect['value'] ?? '');

    // нормальная сборка "skill/scope" без лишнего "/"
    $ss = trim($skill . ($scope !== '' ? '/' . $scope : ''));

    if ($op === 'stat_bonus') {
        $stat = af_kb_l10n_label('stats', (string)($effect['stat'] ?? ''), $isRu);
        return '+' . $value . ' ' . ($isRu ? 'к' : 'to') . ' ' . $stat;
    }

    $map = [
        // было: ': '.$skill.'/'.$scope.' '.$value
        'dc_modifier' => ($isRu ? 'Модификатор сложности' : 'DC modifier') . ': ' . $ss . ' ' . $value,

        'grant_skill_class' => ($isRu ? 'Навык ' : 'Skill ') . $skill . ($isRu ? ' становится классовым' : ' becomes class skill'),
        'skill_bonus_if_already_class' => ($isRu ? 'Если ' : 'If ') . $skill . ($isRu ? ' уже классовый: +' : ' already class: +') . $value,
        'penalty_reduction' => ($isRu ? 'Снижение штрафа' : 'Penalty reduction') . ': ' . $skill . ' ' . $value,
        'threshold_shift' => ($isRu ? 'Сдвиг порога' : 'Threshold shift') . ': ' . (string)($effect['check'] ?? '') . ' ' . (string)($effect['from'] ?? '') . '→' . (string)($effect['to'] ?? ''),
        'limited_triggered_restore' => (string)($effect['uses_per_day'] ?? '') . ($isRu ? '/день: при ' : '/day: on ') . (string)($effect['trigger'] ?? '') . ' ' . (string)($effect['restore'] ?? ''),
        'special_rule' => ($isRu ? 'Особое правило: ' : 'Special rule: ') . (string)($effect['id'] ?? ''),
        'choice_ref' => ($isRu ? 'Связано с выбором: ' : 'Linked choice: ') . (string)($effect['choice_id'] ?? ''),
    ];

    return $map[$op] ?? (($isRu ? 'Неизвестный эффект: op=' : 'Unknown effect: op=') . $op);
}

function af_kb_arpg_inline_enum_registry(): array
{
    return [
        'type' => [
            'active' => ['ru' => 'Активная', 'en' => 'Active'],
            'passive' => ['ru' => 'Пассивная', 'en' => 'Passive'],
            'ultimate' => ['ru' => 'Ультимейт', 'en' => 'Ultimate'],
            'support' => ['ru' => 'Поддержка', 'en' => 'Support'],
            'aura' => ['ru' => 'Аура', 'en' => 'Aura'],
            'toggle' => ['ru' => 'Переключаемая', 'en' => 'Toggle'],
            'summon' => ['ru' => 'Призыв', 'en' => 'Summon'],
            'reaction' => ['ru' => 'Реакция', 'en' => 'Reaction'],
            'movement' => ['ru' => 'Движение', 'en' => 'Movement'],
        ],
        'subtype' => [
            'active' => ['ru' => 'Активная', 'en' => 'Active'],
            'passive' => ['ru' => 'Пассивная', 'en' => 'Passive'],
            'ultimate' => ['ru' => 'Ультимейт', 'en' => 'Ultimate'],
            'support' => ['ru' => 'Поддержка', 'en' => 'Support'],
            'aura' => ['ru' => 'Аура', 'en' => 'Aura'],
            'toggle' => ['ru' => 'Переключаемая', 'en' => 'Toggle'],
            'summon' => ['ru' => 'Призыв', 'en' => 'Summon'],
            'reaction' => ['ru' => 'Реакция', 'en' => 'Reaction'],
            'movement' => ['ru' => 'Движение', 'en' => 'Movement'],
        ],
        'slot' => [
            'basic' => ['ru' => 'Базовый', 'en' => 'Basic'],
            'skill_1' => ['ru' => 'Навык 1', 'en' => 'Skill 1'],
            'skill_2' => ['ru' => 'Навык 2', 'en' => 'Skill 2'],
            'skill_3' => ['ru' => 'Навык 3', 'en' => 'Skill 3'],
            'support' => ['ru' => 'Слот поддержки', 'en' => 'Support slot'],
            'ultimate' => ['ru' => 'Слот ультимейта', 'en' => 'Ultimate slot'],
            'passive' => ['ru' => 'Пассивный слот', 'en' => 'Passive slot'],
            'custom' => ['ru' => 'Пользовательский', 'en' => 'Custom'],
        ],
        'damage_type' => [
            'physical' => ['ru' => 'Физический', 'en' => 'Physical'],
            'fire' => ['ru' => 'Огонь', 'en' => 'Fire'],
            'ice' => ['ru' => 'Лёд', 'en' => 'Ice'],
            'water' => ['ru' => 'Вода', 'en' => 'Water'],
            'electric' => ['ru' => 'Электричество', 'en' => 'Electric'],
            'wind' => ['ru' => 'Ветер', 'en' => 'Wind'],
            'earth' => ['ru' => 'Земля', 'en' => 'Earth'],
            'nature' => ['ru' => 'Природа', 'en' => 'Nature'],
            'light' => ['ru' => 'Свет', 'en' => 'Light'],
            'dark' => ['ru' => 'Тьма', 'en' => 'Dark'],
            'void' => ['ru' => 'Пустота', 'en' => 'Void'],
            'quantum' => ['ru' => 'Квантовый', 'en' => 'Quantum'],
            'imaginary' => ['ru' => 'Мнимый', 'en' => 'Imaginary'],
            'aether' => ['ru' => 'Эфир', 'en' => 'Aether'],
            'anomaly' => ['ru' => 'Аномалия', 'en' => 'Anomaly'],
            'ether' => ['ru' => 'Этер', 'en' => 'Ether'],
            'fusion' => ['ru' => 'Фьюжн', 'en' => 'Fusion'],
            'glacio' => ['ru' => 'Глацио', 'en' => 'Glacio'],
            'aero' => ['ru' => 'Аэро', 'en' => 'Aero'],
            'havoc' => ['ru' => 'Хаос', 'en' => 'Havoc'],
            'spectro' => ['ru' => 'Спектро', 'en' => 'Spectro'],
            'dendro' => ['ru' => 'Дендро', 'en' => 'Dendro'],
            'pyro' => ['ru' => 'Пиро', 'en' => 'Pyro'],
            'hydro' => ['ru' => 'Гидро', 'en' => 'Hydro'],
            'electro' => ['ru' => 'Электро', 'en' => 'Electro'],
            'cryo' => ['ru' => 'Крио', 'en' => 'Cryo'],
            'anemo' => ['ru' => 'Анемо', 'en' => 'Anemo'],
            'geo' => ['ru' => 'Гео', 'en' => 'Geo'],
            'lightning' => ['ru' => 'Молния', 'en' => 'Lightning'],
            'poison' => ['ru' => 'Яд', 'en' => 'Poison'],
            'acid' => ['ru' => 'Кислота', 'en' => 'Acid'],
            'bleed' => ['ru' => 'Кровотечение', 'en' => 'Bleed'],
            'arcane' => ['ru' => 'Тайная магия', 'en' => 'Arcane'],
            'holy' => ['ru' => 'Святой', 'en' => 'Holy'],
            'shadow' => ['ru' => 'Тень', 'en' => 'Shadow'],
            'slash' => ['ru' => 'Режущий', 'en' => 'Slash'],
            'pierce' => ['ru' => 'Колющий', 'en' => 'Pierce'],
            'blunt' => ['ru' => 'Дробящий', 'en' => 'Blunt'],
            'true' => ['ru' => 'Истинный', 'en' => 'True'],
            'kinetic' => ['ru' => 'Кинетический', 'en' => 'Kinetic'],
            'custom' => ['ru' => 'Пользовательский', 'en' => 'Custom'],
        ],
        'targeting' => [
            'self' => ['ru' => 'На себя', 'en' => 'Self'],
            'single_enemy' => ['ru' => 'Один враг', 'en' => 'Single enemy'],
            'single_ally' => ['ru' => 'Один союзник', 'en' => 'Single ally'],
            'line' => ['ru' => 'Линия', 'en' => 'Line'],
            'cone' => ['ru' => 'Конус', 'en' => 'Cone'],
            'aoe_ground' => ['ru' => 'Область на земле', 'en' => 'Ground AoE'],
            'aoe_around_self' => ['ru' => 'Область вокруг себя', 'en' => 'AoE around self'],
            'global' => ['ru' => 'Глобальная', 'en' => 'Global'],
            'custom' => ['ru' => 'Пользовательская', 'en' => 'Custom'],
        ],
        'effect_kind' => [
            'damage' => ['ru' => 'Урон', 'en' => 'Damage'],
            'heal' => ['ru' => 'Лечение', 'en' => 'Heal'],
            'shield' => ['ru' => 'Щит', 'en' => 'Shield'],
            'barrier' => ['ru' => 'Барьер', 'en' => 'Barrier'],
            'status' => ['ru' => 'Статус', 'en' => 'Status'],
            'proc' => ['ru' => 'Прок', 'en' => 'Proc'],
        ],
    ];
}

function af_kb_arpg_inline_label(string $dict, string $key, bool $isRu): string
{
    $cleanKey = trim((string)$key);
    if ($cleanKey === '') {
        return '';
    }

    $mechanicsMap = [
        'type' => 'ability_type',
        'subtype' => 'ability_subtype',
        'slot' => 'ability_slot',
        'damage_type' => 'ability_damage_type',
        'target' => 'ability_targeting',
        'targeting' => 'ability_targeting',
        'formula_profile' => 'formula_profile',
        'value_mode' => 'ability_value_mode',
        'range' => 'ability_range',
        'duration_unit' => 'combat_duration_unit',
        'resource' => 'ability_resource',
        'effect_type' => 'ability_effect_type',
    ];
    $setKey = (string)($mechanicsMap[$dict] ?? '');
    if ($setKey !== '') {
        $mechanicLabel = af_kb_get_arpg_mechanics_option_label($setKey, $cleanKey, $isRu);
        if ($mechanicLabel !== '' && $mechanicLabel !== $cleanKey) {
            return $mechanicLabel;
        }
    }

    $registry = af_kb_arpg_inline_enum_registry();
    $dictRows = (array)($registry[$dict] ?? []);
    $row = (array)($dictRows[$cleanKey] ?? []);
    $label = $isRu ? (string)($row['ru'] ?? '') : (string)($row['en'] ?? '');
    if ($label !== '') {
        return $label;
    }

    return $cleanKey;
}

function af_kb_arpg_inline_number($value): string
{
    if (!is_numeric($value)) {
        return '';
    }
    $num = (float)$value;
    if (abs($num - round($num)) < 0.00001) {
        return (string)(int)round($num);
    }
    return rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
}

function af_kb_render_inline_ability_effect_row(array $effect, bool $isRu): string
{
    $kindKey = (string)($effect['effect_type'] ?? $effect['kind'] ?? '');
    $kind = af_kb_get_arpg_mechanics_option_label('ability_effect_type', $kindKey, $isRu);
    $value = af_kb_arpg_inline_number($effect['value'] ?? '');
    $damageType = af_kb_arpg_inline_label('damage_type', (string)($effect['damage_type'] ?? ''), $isRu);
    $targeting = af_kb_arpg_inline_label('targeting', (string)($effect['target'] ?? $effect['targeting'] ?? ''), $isRu);
    $duration = af_kb_arpg_inline_number($effect['duration_value'] ?? $effect['duration'] ?? '');
    $durationUnit = af_kb_get_arpg_mechanics_option_label('combat_duration_unit', (string)($effect['duration_unit'] ?? ''), $isRu);
    $statusKey = af_kb_get_arpg_mechanics_option_label('status_def', (string)($effect['status_key'] ?? ''), $isRu);
    $rawStatKey = (string)($effect['stat_key'] ?? '');
    $statKey = isset(af_kb_arpg_character_stat_registry()[$rawStatKey])
        ? af_kb_arpg_character_stat_label($rawStatKey)
        : af_kb_character_stat_label($rawStatKey, $isRu);
    $resourceKey = af_kb_get_arpg_mechanics_option_label('ability_resource', (string)($effect['resource_key'] ?? ''), $isRu);
    $operation = af_kb_get_arpg_mechanics_option_label('ability_effect_operation', (string)($effect['operation'] ?? ''), $isRu);
    $element = af_kb_character_profile_resolved_value('character_element', (string)($effect['element'] ?? ''), $isRu);
    $formula = af_kb_get_arpg_mechanics_option_label('formula_profile', (string)($effect['formula_profile'] ?? $effect['formula_ref'] ?? ''), $isRu);
    $notes = trim((string)($effect['notes'] ?? ''));

    $parts = [];
    if ($value !== '') {
        $parts[] = $value;
    }
    if ($damageType !== '') {
        $parts[] = ($isRu ? 'тип: ' : 'type: ') . $damageType;
    }
    if ($targeting !== '') {
        $parts[] = ($isRu ? 'цель: ' : 'target: ') . $targeting;
    }
    if ($duration !== '' && (float)$duration > 0) {
        $parts[] = ($isRu ? 'длительность: ' : 'duration: ') . $duration . ($durationUnit !== '' ? ' · ' . $durationUnit : '');
    }
    if ($statusKey !== '') {
        $parts[] = ($isRu ? 'статус: ' : 'status: ') . $statusKey;
    }
    if ($statKey !== '') $parts[] = ($isRu ? 'характеристика: ' : 'stat: ') . $statKey;
    if ($resourceKey !== '') $parts[] = ($isRu ? 'ресурс: ' : 'resource: ') . $resourceKey;
    if ($operation !== '') $parts[] = ($isRu ? 'операция: ' : 'operation: ') . $operation;
    if ($element !== '') $parts[] = ($isRu ? 'стихия: ' : 'element: ') . $element;
    if ($formula !== '') {
        $parts[] = ($isRu ? 'схема расчёта: ' : 'formula: ') . $formula;
    }
    if ($notes !== '') {
        $parts[] = $notes;
    }

    if ($kind === '' && !$parts) {
        return '';
    }

    $title = $kind !== '' ? $kind : ($isRu ? 'Эффект' : 'Effect');
    return '<li><strong>' . htmlspecialchars_uni($title) . ':</strong> ' . htmlspecialchars_uni(implode(', ', $parts)) . '</li>';
}

function af_kb_render_inline_ability_card(array $ability, bool $isRu): string
{
    $row = af_kb_normalize_inline_ability_row($ability, (int)($ability['sortorder'] ?? 0));
    $kbRef = trim((string)($row['ability_kb_key'] ?? ''));
    $resolvedKbEntry = null;
    if ($kbRef !== '') {
        foreach (['arpg_ability', 'ability'] as $abilityType) {
            $candidate = af_kb_get_entry($abilityType, $kbRef);
            if (is_array($candidate) && $candidate) {
                $resolvedKbEntry = $candidate;
                break;
            }
        }
    }
    $name = trim((string)($row['ability_name'] ?? ''));
    if ($name === '' && is_array($resolvedKbEntry)) {
        $name = trim((string)af_kb_pick_text($resolvedKbEntry, 'title'));
    }
    if ($name === '') {
        $name = $isRu ? 'Способность' : 'Ability';
    }

    $iconHtml = '';
    $iconUrl = af_kb_sanitize_url((string)($row['icon_url'] ?? ''));
    if ($iconUrl === '' && is_array($resolvedKbEntry)) {
        $iconUrl = af_kb_sanitize_url((string)($resolvedKbEntry['icon_url'] ?? ''));
    }
    $iconClass = trim((string)($row['icon_class'] ?? ''));
    if ($iconUrl !== '') {
        $iconHtml = '<img src="' . htmlspecialchars_uni($iconUrl) . '" alt="" loading="lazy" />';
    } elseif ($iconClass !== '') {
        $iconHtml = '<i class="' . htmlspecialchars_uni($iconClass) . '" aria-hidden="true"></i>';
    } else {
        $iconHtml = '<span class="af-kb-char-ability__icon-fallback" aria-hidden="true">✦</span>';
    }

    $chips = [];
    $fieldMap = [
        'type' => $isRu ? 'Тип' : 'Type',
        'subtype' => $isRu ? 'Подтип' : 'Subtype',
        'slot' => $isRu ? 'Слот' : 'Slot',
        'damage_type' => $isRu ? 'Тип урона' : 'Damage type',
        'target' => $isRu ? 'Цель' : 'Target',
        'range' => $isRu ? 'Дальность' : 'Range',
        'formula_profile' => $isRu ? 'Схема расчёта' : 'Formula profile',
        'duration_value' => $isRu ? 'Длительность' : 'Duration',
    ];
    foreach ($fieldMap as $key => $label) {
        $rawValue = (string)($row[$key] ?? '');
        if ($key === 'target' && $rawValue === '') {
            $rawValue = (string)($row['targeting'] ?? '');
        }
        if ($key === 'range' && $rawValue === '') continue;
        $value = af_kb_arpg_inline_label($key, $rawValue, $isRu);
        if ($value !== '') {
            $chips[] = '<span class="af-kb-char-ability__chip"><strong>' . htmlspecialchars_uni($label) . ':</strong> ' . htmlspecialchars_uni($value) . '</span>';
        }
    }
    foreach ([['cooldown_value', 'cooldown_unit', $isRu ? 'Кулдаун' : 'Cooldown', 'combat_duration_unit'], ['cost_value', 'cost_resource', $isRu ? 'Стоимость' : 'Cost', 'ability_resource']] as $compound) {
        $value = trim((string)($row[$compound[0]] ?? ''));
        if ($value === '') continue;
        $unit = af_kb_get_arpg_mechanics_option_label($compound[3], (string)($row[$compound[1]] ?? ''), $isRu);
        $chips[] = '<span class="af-kb-char-ability__chip"><strong>' . htmlspecialchars_uni($compound[2]) . ':</strong> ' . htmlspecialchars_uni($value . ($unit !== '' ? ' · ' . $unit : '')) . '</span>';
    }

    $rows = [];
    $effectsRows = [];
    foreach ((array)($row['effects'] ?? []) as $effect) {
        if (!is_array($effect)) {
            continue;
        }
        $effectRowHtml = af_kb_render_inline_ability_effect_row($effect, $isRu);
        if ($effectRowHtml !== '') {
            $effectsRows[] = $effectRowHtml;
        }
    }
    if ($effectsRows) {
        $rows[] = '<li><strong>' . htmlspecialchars_uni($isRu ? 'Эффекты' : 'Effects') . ':</strong><ul>' . implode('', $effectsRows) . '</ul></li>';
    } elseif (!empty($row['effects'])) {
        $rows[] = '<li><strong>' . htmlspecialchars_uni($isRu ? 'Эффекты' : 'Effects') . ':</strong> ' . htmlspecialchars_uni((string)count((array)$row['effects'])) . '</li>';
    }

    $description = trim((string)($row['ability_description'] ?? $row['description'] ?? ''));
    if ($description === '' && is_array($resolvedKbEntry)) {
        $description = trim((string)af_kb_pick_text($resolvedKbEntry, 'description'));
    }
    $headerTitle = '#' . (int)($row['slot_index'] ?? 0) . ' ' . htmlspecialchars_uni($name);

    return '<article class="af-kb-char-ability">'
        . '<header class="af-kb-char-ability__header"><span class="af-kb-char-ability__icon">' . $iconHtml . '</span><div class="af-kb-char-ability__head-main"><strong class="af-kb-char-ability__title">' . $headerTitle . '</strong></div></header>'
        . ($description !== '' ? '<div class="af-kb-char-ability__description">' . af_kb_parse_message($description) . '</div>' : '')
        . (($chips || $rows) ? '<details class="af-ability-meta"><summary><span>' . htmlspecialchars_uni($isRu ? 'Параметры способности' : 'Ability details') . '</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></summary>' . ($chips ? '<div class="af-kb-char-ability__chips">' . implode('', $chips) . '</div>' : '') . ($rows ? '<ul class="af-kb-char-ability__meta">' . implode('', $rows) . '</ul>' : '') . '</details>' : '')
        . ($kbRef !== '' ? '<footer>arpg_ability: ' . htmlspecialchars_uni($kbRef) . '</footer>' : '')
        . '</article>';
}

function af_kb_render_ui_block(array $block, array $vm, array $entry, bool $isRu): string
{
    $source = (string)($block['source'] ?? '');
    $path = (string)($block['path'] ?? '');

    // Флаги рендера (прокидываем из vm)
    $noCardWrap = !empty($vm['__no_card_wrap']); // для lore/spell и других, если понадобится

    if ($source === 'entry') {
        if ($path === 'body') {
            $body = af_kb_pick_text($entry, 'body');
            if ($body === '') return '';
            $html = af_kb_parse_message($body);
            return $noCardWrap ? $html : '<div class="kb-card">'.$html.'</div>';
        }
        if ($path === 'short') {
            $short = af_kb_pick_text($entry, 'short');
            if ($short === '') return '';
            $html = af_kb_parse_message($short);
            return $noCardWrap ? $html : '<div class="kb-card">'.$html.'</div>';
        }
        if ($path === 'item_kind') {
            $kind = trim((string)($entry['item_kind'] ?? ''));
            return $kind !== '' ? '<div class="kb-chip">'.htmlspecialchars_uni($kind).'</div>' : '';
        }
    }

    if ($source === 'rules') {
        $v = af_kb_get_nested((array)$vm['rules'], $path);
        if ($v === null || $v === '' || $v === []) return '';

        if ($path === 'choices' && is_array($v)) {
            $cards = '';
            foreach ($v as $choice) {
                if (!is_array($choice)) continue;
                $type = (string)($choice['type'] ?? '');
                $pick = (int)($choice['pick'] ?? 1);
                $text = $type;

                if ($type === 'kb_pick') {
                    $text = ($isRu ? 'Выберите ' : 'Pick ') . $pick . ': ' . (string)($choice['kb_type'] ?? '');
                } elseif ($type === 'language_pick') {
                    $text = ($isRu ? 'Выберите ' : 'Pick ') . $pick . ($isRu ? ' язык' : ' language');
                } elseif ($type === 'stat_bonus') {
                    $text = ($isRu ? 'Выберите ' : 'Pick ') . $pick . ($isRu ? ' атрибут: +' : ' stat: +') . (string)($choice['value'] ?? '2');
                }

                $cards .= '<div class="kb-choice-card" id="choice-'.htmlspecialchars_uni((string)($choice['id'] ?? '')).'">'
                        . htmlspecialchars_uni($text)
                        . '</div>';
            }
            return $cards;
        }

        if ($path === 'traits' && is_array($v)) {
            $items = '';
            foreach ($v as $tr) {
                if (!is_array($tr)) continue;

                $title = $isRu
                    ? ((string)($tr['title']['ru'] ?? '') ?: (string)($tr['id'] ?? 'Trait'))
                    : ((string)($tr['title']['en'] ?? '') ?: (string)($tr['id'] ?? 'Trait'));
                $desc = $isRu ? (string)($tr['desc']['ru'] ?? '') : (string)($tr['desc']['en'] ?? '');

                $links = [];
                foreach ((array)($tr['effects'] ?? []) as $ef) {
                    if (is_array($ef) && ($ef['op'] ?? '') === 'choice_ref' && !empty($ef['choice_id'])) {
                        $cid = (string)$ef['choice_id'];
                        $links[] = '<a href="#choice-'.htmlspecialchars_uni($cid).'">'.htmlspecialchars_uni($cid).'</a>';
                    }
                }

                $items .= '<div class="kb-card"><strong>'.htmlspecialchars_uni($title).'</strong><div>'.af_kb_parse_message($desc).'</div>';
                if ($links) {
                    $items .= '<div class="kb-muted">'.($isRu ? 'Связано с выборами: ' : 'Linked choices: ').implode(', ', $links).'</div>';
                }
                $items .= '</div>';
            }
            return $items;
        }

        if ($path === 'fixed_bonuses.stats' && is_array($v)) {
            $cells = '';
            foreach (['str','dex','con','int','wis','cha'] as $k) {
                $val = (int)($v[$k] ?? 0);
                if ($val === 0) continue;
                $cells .= '<div class="kb-stat"><span>'
                       . htmlspecialchars_uni(af_kb_l10n_label('stats', $k, $isRu))
                       . '</span><strong>'.($val > 0 ? '+' : '').$val.'</strong></div>';
            }
            return $cells !== '' ? '<div class="kb-stats-grid">'.$cells.'</div>' : '';
        }

        if ($path === 'grants' && is_array($v)) {
            $lines = '';
            foreach ($v as $eff) {
                if (is_array($eff)) {
                    $lines .= '<div class="kb-effect-line">'.htmlspecialchars_uni(af_kb_humanize_effect($eff, $isRu)).'</div>';
                }
            }
            return $lines;
        }

        if ($path === 'ability_keys' && is_array($v)) {
            $cards = '';
            foreach ($v as $abilityRow) {
                if (!is_array($abilityRow)) {
                    continue;
                }
                $cards .= af_kb_render_inline_ability_card($abilityRow, $isRu);
            }
            return $cards !== '' ? '<div class="af-kb-char-abilities">' . $cards . '</div>' : '';
        }

        // дефолт: карточка со значением
        return '<div class="kb-card">'.af_kb_render_value_html($v, $isRu).'</div>';
    }

    if ($source === 'equip') {
        $v = af_kb_get_nested((array)$vm['equip'], $path);
        if ($v === null || $v === '') return '';
        $label = $path === 'slot'
            ? af_kb_l10n_label('equip_slots', (string)$v, $isRu)
            : (is_bool($v) ? ($v ? ($isRu?'Да':'Yes') : ($isRu?'Нет':'No')) : (string)$v);

        return '<div class="kb-card"><strong>'.htmlspecialchars_uni($path).':</strong> '.htmlspecialchars_uni((string)$label).'</div>';
    }

    if ($source === 'blocks') {
        $b = (array)($vm['blocks'][$path] ?? []);
        if (!$b) return '';

        $prog = (array)($b['progression'] ?? []);
        if (!$prog) {
            return '<div class="kb-card">'.htmlspecialchars_uni(json_encode($b, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '').'</div>';
        }

        $rows = [];
        foreach ($prog as $row) {
            if (!is_array($row)) continue;
            $lvl = (string)($row['level'] ?? '');
            $title = $isRu ? ((string)($row['title_ru'] ?? $row['title'] ?? '')) : ((string)($row['title_en'] ?? $row['title'] ?? ''));
            $effects = '';
            foreach ((array)($row['effects'] ?? []) as $eff) {
                if (is_array($eff)) {
                    $effects .= '<div class="kb-effect-line">'.htmlspecialchars_uni(af_kb_humanize_effect($eff, $isRu)).'</div>';
                }
            }
            $rows[] = '<div class="kb-level"><div class="kb-level-head">'
                . ($lvl !== '' ? ($isRu?'Уровень ':'Level ').htmlspecialchars_uni($lvl).': ' : '')
                . htmlspecialchars_uni($title)
                . '</div>'.$effects.'</div>';
        }

        return '<div class="kb-timeline">'.implode('', $rows).'</div>';
    }

    if ($source === 'raw') {
        $json = $path === 'rules_json' ? (array)$vm['rules'] : af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
        return '<details class="kb-raw"><summary>'.htmlspecialchars_uni($isRu ? 'Показать JSON' : 'Show JSON')
            . '</summary><pre>'.htmlspecialchars_uni(json_encode($json, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '{}')
            . '</pre></details>';
    }

    return '';
}

function af_kb_render_entry_ui(array $entry, array $typeRow, bool $isRu): string
{
    global $mybb;

    $typeKey = (string)($typeRow['type_key'] ?? $typeRow['type'] ?? $entry['type'] ?? '');

    // Определяем: это просмотр конкретной записи (есть key) или листинг типа.
    // Важно: без новых хелперов, только по входным данным misc.php.
    $isEntryView = false;
    if (isset($mybb) && is_object($mybb)) {
        $action = (string)($mybb->input['action'] ?? '');
        $key    = (string)($mybb->input['key'] ?? '');
        if ($action === 'kb' && $key !== '') {
            $isEntryView = true;
        }
    }

    /**
     * ЖЁСТКИЙ РЕЖИМ ДЛЯ theme:
     * - на странице записи: только body, без UI-секций, без заголовков, без raw JSON
     * - на листинге: по желанию можно short+body (или только short)
     */
    if ($typeKey === 'theme') {
        $body  = af_kb_pick_text($entry, 'body');
        $short = af_kb_pick_text($entry, 'short');

        if ($isEntryView) {
            // Страница записи: только body
            return $body !== '' ? trim(af_kb_parse_message($body)) : '';
        }

        // Листинг типа: short (+ опционально body)
        $html = '';
        if ($short !== '') {
            $html .= af_kb_parse_message($short);
        }
        if ($body !== '') {
            $html .= ($html !== '' ? "\n" : '') . af_kb_parse_message($body);
        }

        return trim($html);
    }

    // ЖЁСТКИЙ РЕЖИМ ДЛЯ spell: как у тебя было
    if ($typeKey === 'spell') {
        $body  = af_kb_pick_text($entry, 'body');
        $short = af_kb_pick_text($entry, 'short');

        $html = '';
        if ($short !== '') {
            $html .= af_kb_parse_message($short);
        }
        if ($body !== '') {
            $html .= ($html !== '' ? "\n" : '') . af_kb_parse_message($body);
        }

        return trim($html);
    }


    if ($typeKey === 'item') {
        $body = af_kb_pick_text($entry, 'body');
        if ($body === '') {
            return '';
        }

        // Для предметов на странице записи выводим только основное описание
        // без технических карточек Slot / Humanity / Modifiers / Effects / Grants
        return trim(af_kb_parse_message($body));
    }

    // ----- обычная логика для остальных типов -----

    $itemKind = trim((string)($entry['item_kind'] ?? ''));
    if ($itemKind === '') {
        $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
        $itemKind = trim((string)($meta['item_kind'] ?? ''));
    }

    $kindRow = af_kb_find_item_kind_row($itemKind);
    $schema  = kb_resolve_ui_schema($typeRow, $kindRow);
    $rules   = kb_parse_rules($entry);
    $blocks  = kb_collect_blocks($entry);

    $vm = kb_resolve_data_for_ui($rules, $blocks, $schema);

    // lore — как раньше: без kb-card для body/short и без kb-section при пустом заголовке
    if ($typeKey === 'lore') {
        $vm['__no_card_wrap'] = 1;
    }

    $html = '';
    foreach ((array)($schema['sections'] ?? []) as $section) {
        if (!is_array($section)) continue;

        $title  = $isRu ? (string)($section['title']['ru'] ?? '') : (string)($section['title']['en'] ?? '');
        $layout = (string)($section['layout'] ?? 'stack');

        $parts = '';
        foreach ((array)($section['blocks'] ?? []) as $block) {
            if (!is_array($block)) continue;
            $parts .= af_kb_render_ui_block($block, $vm, $entry, $isRu);
        }

        if (trim(strip_tags($parts)) === '') continue;

        $head = $title !== '' ? '<h3 class="af-section-heading">'.htmlspecialchars_uni($title).'</h3><span class="af-section-separator" aria-hidden="true"></span>' : '';

        if ($typeKey === 'lore' && $title === '') {
            $html .= $parts;
            continue;
        }

        $html .= '<section class="kb-section kb-section--'.htmlspecialchars_uni($layout).'">'.$head.$parts.'</section>';
    }

    return trim($html);
}

function af_kb_get_nested(array $data, string $path)
{
    if ($path === '') {
        return $data;
    }

    $cur = $data;
    foreach (explode('.', $path) as $part) {
        if (!is_array($cur) || !array_key_exists($part, $cur)) {
            return null;
        }
        $cur = $cur[$part];
    }

    return $cur;
}

function af_kb_render_value_html($value, bool $isRu, array $schema = []): string
{
    if ($value === null || $value === '') {
        return '';
    }
    if (is_bool($value)) {
        return $value ? ($isRu ? 'Да' : 'Yes') : ($isRu ? 'Нет' : 'No');
    }
    if (is_scalar($value)) {
        return htmlspecialchars_uni((string)$value);
    }
    if (!is_array($value)) {
        return '';
    }

    $statsDict = (array)($schema['dictionaries']['stats'] ?? []);

    if (array_key_exists('stats', $value) && is_array($value['stats'])) {
        $items = [];
        foreach ($value['stats'] as $statKey => $statVal) {
            $dict = (array)($statsDict[$statKey] ?? []);
            $label = $isRu ? ($dict['ru'] ?? strtoupper((string)$statKey)) : ($dict['en'] ?? strtoupper((string)$statKey));
            $items[] = '<li><strong>'.htmlspecialchars_uni((string)$label).':</strong> '.htmlspecialchars_uni((string)$statVal).'</li>';
        }
        if (isset($value['hp'])) {
            $items[] = '<li><strong>HP:</strong> '.htmlspecialchars_uni((string)$value['hp']).'</li>';
        }
        if (isset($value['ep'])) {
            $items[] = '<li><strong>EP:</strong> '.htmlspecialchars_uni((string)$value['ep']).'</li>';
        }
        return $items ? '<ul>'.implode('', $items).'</ul>' : '';
    }

    $items = [];
    foreach ($value as $k => $v) {
        if (is_array($v)) {
            $rendered = af_kb_render_value_html($v, $isRu, $schema);
            if ($rendered !== '') {
                $items[] = '<li><strong>'.htmlspecialchars_uni((string)$k).':</strong> '.$rendered.'</li>';
            }
            continue;
        }
        $items[] = '<li>'.htmlspecialchars_uni((string)$v).'</li>';
    }

    return $items ? '<ul>'.implode('', $items).'</ul>' : '';
}

function af_kb_build_resolved_ui_schema(array $typeRow, array $entry): array
{
    $typeKey = (string)($typeRow['type_key'] ?? $typeRow['type'] ?? $entry['type'] ?? '');
    $schema = af_kb_get_type_schema($typeKey);

    if ($typeKey === 'item') {
        $itemKind = trim((string)($entry['item_kind'] ?? ''));
        if ($itemKind === '') {
            $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
            $itemKind = trim((string)($meta['item_kind'] ?? ''));
        }
        $kindRow = af_kb_find_item_kind_row($itemKind);
        if ($kindRow) {
            $schema = af_kb_apply_overlay_to_schema($schema, af_kb_decode_json((string)($kindRow['ui_schema_json'] ?? '{}')));
        }
    }

    return $schema;
}

function af_kb_render_arpg_mechanics_reference(array $rules, bool $isRu): string
{
    $serviceKind = trim((string)($rules['service_kind'] ?? ''));
    $entries = is_array($rules['entries'] ?? null) ? $rules['entries'] : [];
    if ($entries === []) {
        return '';
    }

    if ($serviceKind === 'formula_profile') {
        $rows = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $title = trim((string)($entry['title'] ?? ''));
            $key = trim((string)($entry['key'] ?? ''));
            if ($title === '' && $key === '') {
                continue;
            }
            $group = trim((string)($entry['group'] ?? ''));
            $description = trim((string)($entry['description'] ?? ''));
            $uiHint = trim((string)($entry['ui_hint'] ?? ''));
            $rows[] = '<tr>'
                . '<td>' . htmlspecialchars_uni($title !== '' ? $title : $key) . '</td>'
                . '<td><code>' . htmlspecialchars_uni($key) . '</code></td>'
                . '<td>' . htmlspecialchars_uni($group) . '</td>'
                . '<td>' . htmlspecialchars_uni($description) . '</td>'
                . '<td>' . htmlspecialchars_uni($uiHint) . '</td>'
                . '</tr>';
        }
        if ($rows) {
            return '<section class="af-kb-rule-section"><h3 class="af-section-heading">'
                . htmlspecialchars_uni($isRu ? 'Справочник Formula Profile' : 'Formula Profile reference')
                . '</h3><div class="af-kb-table-wrap"><table class="tborder"><thead><tr><th>'
                . htmlspecialchars_uni($isRu ? 'Название' : 'Title')
                . '</th><th>key</th><th>group</th><th>'
                . htmlspecialchars_uni($isRu ? 'Описание' : 'Description')
                . '</th><th>ui_hint</th></tr></thead><tbody>'
                . implode('', $rows)
                . '</tbody></table></div></section>';
        }
    }

    if ($serviceKind === 'weapon_type') {
        $rows = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $title = trim((string)($entry['title'] ?? ''));
            $key = trim((string)($entry['key'] ?? ''));
            if ($title === '' && $key === '') {
                continue;
            }
            $description = trim((string)($entry['description'] ?? ''));
            $rangeProfile = trim((string)($entry['default_range_profile'] ?? ''));
            $rows[] = '<tr>'
                . '<td>' . htmlspecialchars_uni($title !== '' ? $title : $key) . '</td>'
                . '<td><code>' . htmlspecialchars_uni($key) . '</code></td>'
                . '<td>' . htmlspecialchars_uni($description) . '</td>'
                . '<td>' . htmlspecialchars_uni($rangeProfile) . '</td>'
                . '</tr>';
        }
        if ($rows) {
            return '<section class="af-kb-rule-section"><h3 class="af-section-heading">'
                . htmlspecialchars_uni($isRu ? 'Справочник Weapon Type' : 'Weapon Type reference')
                . '</h3><div class="af-kb-table-wrap"><table class="tborder"><thead><tr><th>'
                . htmlspecialchars_uni($isRu ? 'Название' : 'Title')
                . '</th><th>key</th><th>'
                . htmlspecialchars_uni($isRu ? 'Описание' : 'Description')
                . '</th><th>default_range_profile</th></tr></thead><tbody>'
                . implode('', $rows)
                . '</tbody></table></div></section>';
        }
    }

    return '';
}

function af_kb_render_structured_rules(array $entry, array $typeRow, bool $isRu): string
{
    $typeKey = (string)($typeRow['type_key'] ?? ($typeRow['id'] ?? ($typeRow['key'] ?? '')));
    if ($typeKey === 'theme') {
        return '';
    }

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    $rules = [];
    if (($meta['schema'] ?? '') === AF_KB_RULES_SCHEMA) {
        $rules = $meta;
    } elseif (is_array($meta['rules'] ?? null)) {
        $rules = $meta['rules'];
    }

    $schema = af_kb_build_resolved_ui_schema($typeRow, $entry);
    $defaults = (array)($schema['root_defaults'] ?? []);
    if ($rules) {
        $rules = array_replace_recursive($defaults, $rules);
    } else {
        $rules = $defaults;
    }

    $sections = (array)($schema['sections'] ?? []);
    $chunks = [];

    if ((string)($entry['type'] ?? '') === 'arpg_mechanics') {
        $mechanicsHtml = af_kb_render_arpg_mechanics_reference($rules, $isRu);
        if ($mechanicsHtml !== '') {
            $chunks[] = $mechanicsHtml;
        }
    }

    foreach ($sections as $section) {
        if (!is_array($section)) {
            continue;
        }

        $title = $isRu ? ((string)($section['title_ru'] ?? '')) : ((string)($section['title_en'] ?? ''));
        $blocks = (array)($section['blocks'] ?? []);
        $rows = [];

        foreach ($blocks as $blockPath) {
            $blockPath = (string)$blockPath;
            $label = $blockPath;
            $value = null;

            if ($blockPath === 'title') {
                $value = af_kb_pick_text($entry, 'title');
                $label = $isRu ? 'Название' : 'Title';
            } elseif ($blockPath === 'short') {
                $value = af_kb_pick_text($entry, 'short');
                $label = $isRu ? 'Кратко' : 'Summary';
            } elseif ($blockPath === 'body') {
                $value = af_kb_pick_text($entry, 'body');
                $label = $isRu ? 'Описание' : 'Description';

                if ($value !== '') {
                    $rows[] = '<div class="af-kb-rule-row af-kb-rule-row--body">'
                        . af_kb_parse_message((string)$value)
                        . '</div>';
                }
                continue;
            } elseif ($blockPath === 'tags') {
                $value = trim((string)($entry['tags'] ?? ''));
            } elseif (strpos($blockPath, 'rules.') === 0) {
                $value = af_kb_get_nested($rules, substr($blockPath, 6));
                $label = substr($blockPath, 6);
            } elseif (strpos($blockPath, 'equip.') === 0) {
                $value = af_kb_get_nested($rules, substr($blockPath, 5));
                $label = substr($blockPath, 5);
            }

            $rendered = af_kb_render_value_html($value, $isRu, $schema);
            if ($rendered === '') {
                continue;
            }

            $rows[] = '<div class="af-kb-rule-row"><strong>'
                . htmlspecialchars_uni($label)
                . ':</strong> '
                . $rendered
                . '</div>';
        }

        if (!$rows) {
            continue;
        }

        $chunks[] = '<section class="af-kb-rule-section"><h3 class="af-section-heading">'
            . htmlspecialchars_uni($title)
            . '</h3>'
            . implode('', $rows)
            . '</section>';
    }

    if (!$chunks && $rules) {
        foreach (['hp_base', 'speed', 'languages', 'fixed_bonuses', 'choices', 'traits'] as $path) {
            $v = af_kb_get_nested($rules, $path);
            $rendered = af_kb_render_value_html($v, $isRu, $schema);
            if ($rendered !== '') {
                $chunks[] = '<div class="af-kb-rule-row"><strong>'
                    . htmlspecialchars_uni($path)
                    . ':</strong> '
                    . $rendered
                    . '</div>';
            }
        }
    }

    $rawToggle = '';
    if ($rules) {
        $rawToggle = '<details class="af-kb-tech"><summary>'
            . htmlspecialchars_uni($isRu ? 'Показать исходный JSON' : 'Show source JSON')
            . '</summary><pre>'
            . htmlspecialchars_uni(json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            . '</pre></details>';
    }

    if (!$chunks && $rawToggle === '') {
        return '';
    }

    return '<div class="af-kb-structured-rules">' . implode('', $chunks) . $rawToggle . '</div>';
}



function af_kb_migration_table_columns(string $table): array
{
    global $db;

    $columns = [];
    $query = $db->write_query("SHOW COLUMNS FROM " . TABLE_PREFIX . $table);
    while ($row = $db->fetch_array($query)) {
        $name = (string)($row['Field'] ?? '');
        if ($name !== '') {
            $columns[$name] = $name;
        }
    }

    return $columns;
}

function af_kb_migration_discover_block_columns(): array
{
    $columns = af_kb_migration_table_columns('af_kb_blocks');

    $entryIdCol = '';
    foreach (['entry_id', 'kb_id', 'eid', 'entryid'] as $candidate) {
        if (isset($columns[$candidate])) {
            $entryIdCol = $candidate;
            break;
        }
    }

    $blockKeyCol = '';
    foreach (['block_key', 'code', 'name', 'slug', 'type'] as $candidate) {
        if (isset($columns[$candidate])) {
            $blockKeyCol = $candidate;
            break;
        }
    }

    $contentCol = '';
    foreach (['content', 'body', 'value', 'text', 'data_json'] as $candidate) {
        if (isset($columns[$candidate])) {
            $contentCol = $candidate;
            break;
        }
    }

    return [
        'all' => array_keys($columns),
        'entry_id' => $entryIdCol,
        'block_key' => $blockKeyCol,
        'content' => $contentCol,
    ];
}

function af_kb_migration_find_rules_in_blocks(int $entryId, array $mapping): array
{
    global $db;

    $entryCol = (string)($mapping['entry_id'] ?? '');
    $keyCol = (string)($mapping['block_key'] ?? '');
    $contentCol = (string)($mapping['content'] ?? '');
    if ($entryId <= 0 || $entryCol === '' || $contentCol === '') {
        return ['raw' => '', 'reason' => 'no block mapping'];
    }

    $fields = [$contentCol . ' AS payload'];
    if ($keyCol !== '') {
        $fields[] = $keyCol . ' AS block_key';
    }

    $where = $entryCol . '=' . $entryId;
    if ($db->field_exists('active', 'af_kb_blocks')) {
        $where .= ' AND active=1';
    }

    $priority = ['data_json', 'rules_json', 'rules', 'data', 'item_rules', 'payload_json'];
    if ($keyCol !== '') {
        foreach ($priority as $candidate) {
            $row = $db->fetch_array($db->simple_select('af_kb_blocks', implode(',', $fields), $where . " AND " . $keyCol . "='" . $db->escape_string($candidate) . "'", ['limit' => 1]));
            if (!is_array($row)) {
                continue;
            }
            $raw = trim((string)($row['payload'] ?? ''));
            if ($raw !== '') {
                return ['raw' => $raw, 'reason' => 'block:' . $candidate];
            }
        }
    }

    $query = $db->simple_select('af_kb_blocks', implode(',', $fields), $where, ['order_by' => 'id', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($query)) {
        $raw = trim((string)($row['payload'] ?? ''));
        if ($raw === '' || substr($raw, 0, 1) !== '{') {
            continue;
        }
        if (strpos($raw, '"schema":"af_kb.rules.v1"') !== false || strpos($raw, '"type_profile"') !== false) {
            return ['raw' => $raw, 'reason' => 'fallback-json-pattern'];
        }
    }

    return ['raw' => '', 'reason' => 'no blocks'];
}

function af_kb_migration_log(int $entryId, string $status, string $reason, array $extra = []): void
{
    global $db, $mybb;

    if (!$db->table_exists('af_kb_log')) {
        return;
    }

    $payload = array_merge([
        'entry_id' => $entryId,
        'status' => $status,
        'reason' => $reason,
    ], $extra);

    $db->insert_query('af_kb_log', [
        'uid' => (int)($mybb->user['uid'] ?? 0),
        'action' => 'migrate_rules',
        'type' => 'entry',
        'key' => (string)$entryId,
        'diff_json' => $db->escape_string(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
        'dateline' => TIME_NOW,
    ]);
}

function af_kb_migration_backup_tables(): array
{
    global $db;

    $suffix = date('Ymd_His');
    $created = [];
    foreach (['af_kb_entries', 'af_kb_blocks'] as $table) {
        if (!$db->table_exists($table)) {
            continue;
        }
        $backup = $table . '_bak_' . $suffix;
        $db->write_query('CREATE TABLE ' . TABLE_PREFIX . $backup . ' LIKE ' . TABLE_PREFIX . $table);
        $db->write_query('INSERT INTO ' . TABLE_PREFIX . $backup . ' SELECT * FROM ' . TABLE_PREFIX . $table);
        $created[] = $backup;
    }

    return $created;
}

function af_kb_handle_migrate_rules(): void
{
    global $db, $mybb;

    if (!af_kb_can_edit() || (int)($mybb->user['uid'] ?? 0) <= 0) {
        af_kb_render_json_error('No access', 403);
    }

    $dry = (int)$mybb->get_input('dry', MyBB::INPUT_INT) === 1;
    $limit = max(1, (int)$mybb->get_input('limit', MyBB::INPUT_INT));
    $limit = min($limit, 500);
    $offset = max(0, (int)$mybb->get_input('offset', MyBB::INPUT_INT));
    $onlyId = max(0, (int)$mybb->get_input('only_id', MyBB::INPUT_INT));

    $entriesCols = af_kb_migration_table_columns('af_kb_entries');
    $blocksMap = af_kb_migration_discover_block_columns();

    $where = '1=1';
    if ($onlyId > 0) {
        $where .= ' AND id=' . $onlyId;
    }

    $totalRow = $db->fetch_array($db->simple_select('af_kb_entries', 'COUNT(*) AS cnt', $where, ['limit' => 1]));
    $total = (int)($totalRow['cnt'] ?? 0);

    $query = $db->simple_select('af_kb_entries', '*', $where, ['order_by' => 'id', 'order_dir' => 'ASC', 'limit_start' => $offset, 'limit' => $limit]);

    $stats = [
        'total' => $total,
        'processed' => 0,
        'already_migrated' => 0,
        'found_rules_in_blocks' => 0,
        'migrated' => 0,
        'skipped_no_rules' => 0,
        'invalid_json' => 0,
    ];

    $updated = [];
    $backupTables = [];
    $backupDone = $dry;

    while ($entry = $db->fetch_array($query)) {
        $stats['processed']++;
        $entryId = (int)($entry['id'] ?? 0);
        $metaRaw = (string)($entry['meta_json'] ?? '');
        $meta = af_kb_decode_json($metaRaw);
        if (!is_array($meta)) {
            $meta = [];
        }

        $existingRules = is_array($meta['rules'] ?? null) ? $meta['rules'] : null;
        if (is_array($existingRules) && (isset($existingRules['schema']) || isset($existingRules['type_profile']))) {
            $stats['already_migrated']++;
            af_kb_migration_log($entryId, 'skip', 'already migrated');
            continue;
        }

        $found = af_kb_migration_find_rules_in_blocks($entryId, $blocksMap);
        $rawRules = trim((string)($found['raw'] ?? ''));
        if ($rawRules === '') {
            $stats['skipped_no_rules']++;
            af_kb_migration_log($entryId, 'skip', (string)($found['reason'] ?? 'no blocks'));
            continue;
        }

        $stats['found_rules_in_blocks']++;
        $rules = json_decode($rawRules, true);
        if (!is_array($rules)) {
            $stats['invalid_json']++;
            af_kb_migration_log($entryId, 'fail', 'invalid json', ['source' => (string)($found['reason'] ?? '')]);
            continue;
        }

        if (!is_array($meta['ui'] ?? null)) {
            $meta['ui'] = [];
        }

        foreach (['icon_url', 'bg_url', 'banner_url', 'icon_class'] as $field) {
            if (!isset($entriesCols[$field])) {
                continue;
            }
            if (!empty($meta['ui'][$field])) {
                continue;
            }
            $value = trim((string)($entry[$field] ?? ''));
            if ($value !== '') {
                $meta['ui'][$field] = $value;
            }
        }

        $meta['schema'] = 'af_kb.meta.v2';
        $meta['rules'] = $rules;

        if (!empty($entriesCols['item_kind']) && trim((string)($entry['item_kind'] ?? '')) === '') {
            $kind = trim((string)($rules['item']['item_kind'] ?? ''));
            if ($kind !== '') {
                $entry['item_kind'] = $kind;
            }
        }

        $update = [
            'meta_json' => $db->escape_string(json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"schema":"af_kb.meta.v2"}'),
            'updated_at' => TIME_NOW,
        ];

        if (!empty($entriesCols['item_kind']) && !empty($entry['item_kind'])) {
            $update['item_kind'] = $db->escape_string((string)$entry['item_kind']);
        }
        if (!empty($entriesCols['rarity'])) {
            $rarity = trim((string)($rules['item']['rarity'] ?? ''));
            if ($rarity !== '') {
                $update['rarity'] = $db->escape_string($rarity);
            }
        }

        if (!$dry) {
            if (!$backupDone) {
                $backupTables = af_kb_migration_backup_tables();
                $backupDone = true;
            }
            $db->update_query('af_kb_entries', $update, 'id=' . $entryId);
            $stats['migrated']++;
            $updated[] = $entryId;
            af_kb_migration_log($entryId, 'ok', 'migrated', ['source' => (string)($found['reason'] ?? '')]);
        }
    }

    af_kb_send_json([
        'success' => true,
        'dry_run' => $dry,
        'params' => ['limit' => $limit, 'offset' => $offset, 'only_id' => $onlyId],
        'diagnostics' => $stats,
        'blocks_mapping' => $blocksMap,
        'backup_tables' => $backupTables,
        'updated_ids' => $updated,
    ]);
}


/* -------------------- ROUTER -------------------- */

function af_kb_misc_route(): void
{
    global $mybb;

    $action = $mybb->get_input('action');
    if (!in_array($action, ['kb', 'kb_edit', 'kb_get', 'kb_list', 'kb_ability_catalog', 'kb_children', 'kb_race_variants', 'kb_type_edit', 'kb_type_delete', 'kb_help', 'kb_types', 'knowledgebase_entry', 'kb_debug_entry', 'kb_migrate_rules', 'kb_manage_categories', 'kb_manage_categories_save', 'kb_entry_categories_save', 'kb_debug_entry_cats', 'kb_character_apply', 'kb_character_reserve', 'kb_character_extend', 'kb_character_status_save'], true)) {
        return;
    }

    if (empty($mybb->settings['af_knowledgebase_enabled'])) {
        error_no_permission();
    }

    if (
        $action === 'kb'
        && af_kb_alias_available()
        && (defined('THIS_SCRIPT') ? THIS_SCRIPT : '') === 'misc.php'
        && strtoupper((string)($mybb->request_method ?? 'GET')) === 'GET'
    ) {
        $params = $mybb->input;
        unset($params['action']);
        redirect(af_kb_url($params), '', '', true);
    }

    af_kb_dispatch();
}

function af_kb_render_kb_page(): void
{
    global $mybb;

    if (empty($mybb->settings['af_knowledgebase_enabled'])) {
        error_no_permission();
    }

    af_knowledgebase_load_lang(false);
    af_kb_dispatch();
}

function af_kb_dispatch(): void
{
    global $mybb;

    $action = trim((string)$mybb->get_input('action'));
    if ($action === '' || $action === 'index' || $action === 'kb') {
        $action = 'view';
    }

    af_knowledgebase_load_lang(false);

    if ($action === 'kb_get') {
        af_kb_handle_json_get();
    }
    if ($action === 'kb_list') {
        af_kb_handle_json_list();
    }
    if ($action === 'kb_ability_catalog') {
        af_kb_handle_ability_catalog_json();
    }
    if ($action === 'kb_types') {
        af_kb_handle_json_types();
    }
    if ($action === 'kb_children') {
        af_kb_handle_json_children();
    }
    if ($action === 'kb_race_variants') {
        af_kb_handle_json_race_variants();
    }

    if ($action === 'kb_edit') {
        af_kb_handle_edit();
    }

    if ($action === 'kb_type_edit') {
        af_kb_handle_type_edit();
    }

    if ($action === 'kb_type_delete') {
        af_kb_handle_type_delete();
    }

    if ($action === 'kb_help') {
        af_kb_handle_help();
    }

    if ($action === 'kb_debug_entry') {
        af_kb_handle_debug_entry();
    }

    if ($action === 'kb_migrate_rules') {
        af_kb_handle_migrate_rules();
    }

    if ($action === 'kb_character_apply') {
        af_kb_handle_character_apply();
    }
    if ($action === 'kb_character_reserve') {
        af_kb_handle_character_reserve();
    }
    if ($action === 'kb_character_extend') {
        af_kb_handle_character_extend();
    }
    if ($action === 'kb_character_status_save') {
        af_kb_handle_character_status_save();
    }

    if ($action === 'knowledgebase_entry') {
        af_kb_handle_entry_modal();
    }


    if ($action === 'kb_manage_categories') {
        af_kb_handle_manage_categories();
    }

    if ($action === 'kb_manage_categories_save') {
        af_kb_handle_manage_categories_save();
    }

    if ($action === 'kb_entry_categories_save') {
        af_kb_handle_entry_categories_save();
    }

    if ($action === 'kb_debug_entry_cats') {
        af_kb_handle_debug_entry_categories();
    }

    af_kb_handle_view();
}


function af_kb_render_category_tree_html(array $nodes, string $type, string $activeKey = '', int $level = 0): string
{
    $html = '';
    foreach ($nodes as $node) {
        $catKey = (string)($node['key'] ?? '');
        $title = af_kb_pick_text($node, 'title');
        if ($title === '') {
            $title = $catKey;
        }
        $isActive = $activeKey !== '' && $activeKey === $catKey;
        $childHtml = !empty($node['children']) ? af_kb_render_category_tree_html((array)$node['children'], $type, $activeKey, $level + 1) : '';
        $toggle = $childHtml !== '' ? '<span class="af-kb-cat-toggle" aria-hidden="true">▾</span>' : '';
        $html .= '<li class="af-kb-cat-node level-' . (int)$level . ($isActive ? ' is-active' : '') . '">'
            . '<a href="misc.php?action=kb&type=' . urlencode($type) . '&cat=' . urlencode($catKey) . '">' . $toggle . htmlspecialchars_uni($title) . '</a>'
            . ($childHtml !== '' ? '<ul>' . $childHtml . '</ul>' : '')
            . '</li>';
    }
    return $html;
}

function af_kb_find_category_path_by_key(array $nodes, string $activeKey): array
{
    if ($activeKey === '') {
        return [];
    }
    foreach ($nodes as $node) {
        $nodeKey = (string)($node['key'] ?? '');
        if ($nodeKey === $activeKey) {
            return [$node];
        }
        $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : [];
        if (!empty($children)) {
            $childPath = af_kb_find_category_path_by_key($children, $activeKey);
            if (!empty($childPath)) {
                array_unshift($childPath, $node);
                return $childPath;
            }
        }
    }
    return [];
}

function af_kb_render_category_top_tabs_html(array $nodes, string $type, string $activeKey = ''): string
{
    if (empty($nodes)) {
        return '';
    }

    $path = af_kb_find_category_path_by_key($nodes, $activeKey);
    $activePathKeys = [];
    foreach ($path as $pathNode) {
        $pathKey = (string)($pathNode['key'] ?? '');
        if ($pathKey !== '') {
            $activePathKeys[$pathKey] = true;
        }
    }

    $rows = [];
    $rootRow = '<div class="af-kb-cat-tabs-row af-kb-cat-tabs-row--root"><ul class="af-kb-cat-tabs af-kb-cat-tabs--root">';
    $rootRow .= '<li class="af-kb-cat-tab-item' . ($activeKey === '' ? ' is-active' : '') . '"><a class="af-kb-cat-tab-link" href="misc.php?action=kb&type=' . urlencode($type) . '">All</a></li>';
    foreach ($nodes as $node) {
        $catKey = (string)($node['key'] ?? '');
        if ($catKey === '') {
            continue;
        }
        $title = af_kb_pick_text($node, 'title');
        if ($title === '') {
            $title = $catKey;
        }
        $isActive = isset($activePathKeys[$catKey]);
        $rootRow .= '<li class="af-kb-cat-tab-item' . ($isActive ? ' is-active' : '') . '">'
            . '<a class="af-kb-cat-tab-link" href="misc.php?action=kb&type=' . urlencode($type) . '&cat=' . urlencode($catKey) . '">' . htmlspecialchars_uni($title) . '</a>'
            . '</li>';
    }
    $rootRow .= '</ul></div>';
    $rows[] = $rootRow;

    for ($level = 0, $pathCount = count($path); $level < $pathCount; $level++) {
        $pathNode = $path[$level];
        $children = isset($pathNode['children']) && is_array($pathNode['children']) ? $pathNode['children'] : [];
        if (empty($children)) {
            continue;
        }
        $levelRow = '<div class="af-kb-cat-tabs-row af-kb-cat-tabs-row--sub af-kb-cat-tabs-row--level-' . ($level + 1) . '"><ul class="af-kb-cat-tabs af-kb-cat-tabs--sub">';
        foreach ($children as $childNode) {
            $childKey = (string)($childNode['key'] ?? '');
            if ($childKey === '') {
                continue;
            }
            $childTitle = af_kb_pick_text($childNode, 'title');
            if ($childTitle === '') {
                $childTitle = $childKey;
            }
            $childIsActive = isset($activePathKeys[$childKey]);
            $levelRow .= '<li class="af-kb-cat-tab-item' . ($childIsActive ? ' is-active' : '') . '">'
                . '<a class="af-kb-cat-tab-link" href="misc.php?action=kb&type=' . urlencode($type) . '&cat=' . urlencode($childKey) . '">' . htmlspecialchars_uni($childTitle) . '</a>'
                . '</li>';
        }
        $levelRow .= '</ul></div>';
        $rows[] = $levelRow;
    }

    return empty($rows) ? '' : '<nav class="af-kb-cat-tabs-nav" aria-label="Knowledge base categories">' . implode('', $rows) . '</nav>';
}

function af_kb_handle_manage_categories(): void
{
    global $mybb, $lang, $db;

    if (!af_kb_categories_enabled() || !af_kb_cat_can_manage()) {
        error_no_permission();
    }

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    if ($type === '') {
        error('Type is required');
    }

    $caption = static fn(string $key, string $fallback): string => htmlspecialchars_uni(
        $type === AF_KB_COMPETENCY_TYPE ? af_kb_competency_label($key) : $fallback);
    $editCatId = (int)$mybb->get_input('edit_cat_id', MyBB::INPUT_INT);

    $tree = af_kb_cat_get_tree($type, false);
    $flat = af_kb_cat_flatten_tree_with_level($tree);
    $flatById = [];
    foreach ($flat as $cat) {
        $flatById[(int)$cat['cat_id']] = $cat;
    }

    $editing = $editCatId > 0 && isset($flatById[$editCatId]) ? $flatById[$editCatId] : null;

    $rows = '';
    foreach ($flat as $cat) {
        $catId = (int)$cat['cat_id'];
        $title = af_kb_pick_text($cat, 'title') ?: (string)$cat['key'];
        $indent = max(0, (int)($cat['level'] ?? 0)) * 22;
        $rows .= '<tr>'
            . '<td>' . $catId . '</td>'
            . '<td>' . htmlspecialchars_uni((string)$cat['key']) . '</td>'
            . '<td style="padding-left:' . (4 + $indent) . 'px">' . ($indent > 0 ? '↳ ' : '') . htmlspecialchars_uni($title) . '</td>'
            . '<td>' . (int)$cat['sortorder'] . '</td>'
            . '<td>' . ((int)$cat['active'] === 1 ? $caption('active','Yes') : $caption('disabled','No')) . '</td>'
            . '<td>'
            . '<a class="af-kb-btn" href="misc.php?action=kb_manage_categories&type=' . urlencode($type) . '&edit_cat_id=' . $catId . '">'.$caption('edit','Edit').'</a> '
            . '<form method="post" action="misc.php?action=kb_manage_categories_save" style="display:inline">'
            . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '" />'
            . '<input type="hidden" name="type" value="' . htmlspecialchars_uni($type) . '" />'
            . '<input type="hidden" name="cat_id" value="' . $catId . '" />'
            . '<button class="af-kb-btn af-kb-btn--delete" name="mode" value="delete" onclick="return confirm(this.dataset.confirm);" data-confirm="'.$caption('delete_confirm','Delete category?').'">'.$caption('delete','Delete').'</button>'
            . '</form>'
            . '</td>'
            . '</tr>';
    }

    $opts = '<option value="0">—</option>';
    $excludeIds = [];
    if ($editing) {
        $excludeIds = af_kb_cat_collect_descendant_ids((int)$editing['cat_id'], $flat);
    }
    foreach ($flat as $cat) {
        $candidateId = (int)$cat['cat_id'];
        if (in_array($candidateId, $excludeIds, true)) {
            continue;
        }
        $level = max(0, (int)($cat['level'] ?? 0));
        $prefix = str_repeat('— ', $level);
        $selected = $editing && (int)$editing['parent_id'] === $candidateId ? ' selected="selected"' : '';
        $opts .= '<option value="' . $candidateId . '"' . $selected . '>' . htmlspecialchars_uni($prefix . (af_kb_pick_text($cat, 'title') ?: (string)$cat['key'])) . '</option>';
    }

    $formCatId = $editing ? (int)$editing['cat_id'] : 0;
    $formKey = $editing ? htmlspecialchars_uni((string)$editing['key']) : '';
    $formTitleRu = $editing ? htmlspecialchars_uni((string)$editing['title_ru']) : '';
    $formTitleEn = $editing ? htmlspecialchars_uni((string)$editing['title_en']) : '';
    $formDescriptionRu = $editing ? htmlspecialchars_uni((string)$editing['description_ru']) : '';
    $formDescriptionEn = $editing ? htmlspecialchars_uni((string)$editing['description_en']) : '';
    $formSortorder = $editing ? (int)$editing['sortorder'] : 0;
    $formActive = !$editing || (int)$editing['active'] === 1 ? 'checked="checked"' : '';

    $baseManageUrl = 'misc.php?action=kb_manage_categories&type=' . urlencode($type);
    $cancelEditLink = $editing ? '<a class="af-kb-btn" href="' . $baseManageUrl . '">'.$caption('cancel','Cancel edit').'</a>' : '';

    $content = '<div class="af-kb-header"><h1>'.$caption('manage_categories','Manage KB categories').' · ' . htmlspecialchars_uni($type) . '</h1></div>'
        . '<table class="tborder" cellspacing="1" cellpadding="6" width="100%"><tr><th>ID</th><th>'.$caption('key','Key').'</th><th>'.$caption('title','Title').'</th><th>'.$caption('order','Sort').'</th><th>'.$caption('active','Active').'</th><th></th></tr>' . $rows . '</table>'
        . '<form class="af-kb-form" method="post" action="misc.php?action=kb_manage_categories_save">'
        . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '" />'
        . '<input type="hidden" name="type" value="' . htmlspecialchars_uni($type) . '" />'
        . '<input type="hidden" name="cat_id" value="' . $formCatId . '" />'
        . '<h3>'.($editing ? $caption('edit','Edit') : $caption('category_create','Create')).'</h3>'
        . '<label>'.$caption('parent','Parent').'</label><select name="parent_id">' . $opts . '</select>'
        . '<label>'.$caption('key','Key').'</label><input type="text" name="key" value="' . $formKey . '" ' . ($editing ? 'readonly="readonly"' : '') . ' />'
        . '<label>'.$caption('title_ru','Title RU').'</label><input type="text" name="title_ru" value="' . $formTitleRu . '" />'
        . '<label>'.$caption('title_en','Title EN').'</label><input type="text" name="title_en" value="' . $formTitleEn . '" />'
        . '<label>'.$caption('description_ru','Description RU').'</label><textarea name="description_ru">' . $formDescriptionRu . '</textarea>'
        . '<label>'.$caption('description_en','Description EN').'</label><textarea name="description_en">' . $formDescriptionEn . '</textarea>'
        . '<label>'.$caption('order','Sortorder').'</label><input type="number" name="sortorder" value="' . $formSortorder . '" />'
        . '<label><input type="checkbox" name="active" value="1" ' . $formActive . ' /> '.$caption('active','Active').'</label>'
        . '<div><button class="af-kb-btn" name="mode" value="save">'.$caption('save','Save').'</button> ' . $cancelEditLink . '</div>'
        . '</form>';

    af_kb_render_fullpage($content, 'af_kb_edit_fullpage');
}

function af_kb_handle_manage_categories_save(): void
{
    global $mybb;

    if (!af_kb_categories_enabled() || !af_kb_cat_can_manage()) {
        error_no_permission();
    }

    if ($mybb->request_method !== 'post') {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $mode = trim((string)$mybb->get_input('mode'));
    $type = trim((string)$mybb->get_input('type'));
    $catId = (int)$mybb->get_input('cat_id', MyBB::INPUT_INT);
    $competencyCategories = $type === AF_KB_COMPETENCY_TYPE ? af_kb_cat_get_flat($type) : null;
    if ($competencyCategories !== null && $catId > 0 && !isset($competencyCategories[$catId])) {
        error(af_kb_competency_label('category_required'));
    }

    if ($mode === 'delete') {
        $res = af_kb_cat_delete($catId);
        if (empty($res['ok'])) {
            error((string)($res['error'] ?? 'Unable to delete category'));
        }
        redirect(af_kb_url(['action' => 'kb_manage_categories', 'type' => $type]), 'Category deleted');
    }

    if ($mode === 'edit') {
        redirect(af_kb_url(['action' => 'kb_manage_categories', 'type' => $type, 'edit_cat_id' => $catId]), 'Use the form below to update category data.');
    }

    $key = trim((string)$mybb->get_input('key'));
    if (!af_kb_cat_validate_key($key)) {
        error('Invalid category key');
    }

    $payload = [
        'parent_id' => (int)$mybb->get_input('parent_id', MyBB::INPUT_INT),
        'key' => $key,
        'title_ru' => trim((string)$mybb->get_input('title_ru')),
        'title_en' => trim((string)$mybb->get_input('title_en')),
        'description_ru' => trim((string)$mybb->get_input('description_ru')),
        'description_en' => trim((string)$mybb->get_input('description_en')),
        'sortorder' => (int)$mybb->get_input('sortorder', MyBB::INPUT_INT),
        'active' => (int)$mybb->get_input('active', MyBB::INPUT_INT) === 1 ? 1 : 0,
    ];

    if ($competencyCategories !== null) {
        if ($payload['parent_id'] > 0 && !isset($competencyCategories[$payload['parent_id']])) {
            error(af_kb_competency_label('category_required'));
        }
        if ($catId > 0) $payload['key'] = $key = $competencyCategories[$catId]['key'];
        if ($payload['title_ru'] === '' && $payload['title_en'] === '') error(af_kb_competency_label('title_required'));
        foreach ($competencyCategories as $id => $category) {
            if ($id !== $catId && $category['key'] === $key) {
                error(af_kb_competency_label('category_duplicate'));
            }
        }
    }
    if ($catId > 0) {
        $updateResult = af_kb_cat_update($catId, $payload);
        if (empty($updateResult['ok'])) {
            error((string)($updateResult['error'] ?? 'Unable to update category'));
        }
    } else {
        af_kb_cat_create($type, $payload['parent_id'], $payload['key'], $payload['title_ru'], $payload['title_en'], $payload['description_ru'], $payload['description_en'], $payload['sortorder'], $payload['active']);
    }

    redirect(af_kb_url(['action' => 'kb_manage_categories', 'type' => $type]), 'Saved');
}

function af_kb_handle_entry_categories_save(): void
{
    global $mybb, $db;

    if (!af_kb_categories_enabled() || !af_kb_can_edit()) {
        error_no_permission();
    }

    if ($mybb->request_method !== 'post') {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $entryId = (int)$mybb->get_input('entry_id', MyBB::INPUT_INT);
    $entry = $db->fetch_array($db->simple_select('af_kb_entries', 'id,type', 'id=' . $entryId, ['limit' => 1]));
    if (!$entry) {
        af_kb_send_json(['ok' => false, 'error' => 'Entry not found'], 404);
    }

    $type = trim((string)$mybb->get_input('type'));
    if ($type !== '' && $type !== (string)$entry['type']) {
        af_kb_send_json(['ok' => false, 'error' => 'Type mismatch'], 400);
    }

    $catIds = $mybb->get_input('cat_ids', MyBB::INPUT_ARRAY);
    $primary = (int)$mybb->get_input('primary_cat_id', MyBB::INPUT_INT);
    if (!is_array($catIds)) {
        $catIds = [];
    }

    $catIds = array_values(array_filter(array_map('intval', $catIds), static function (int $value): bool {
        return $value > 0;
    }));

    $saveResult = af_kb_entry_set_categories($entryId, $catIds, $primary);
    if (empty($saveResult['ok'])) {
        af_kb_send_json(['ok' => false, 'error' => (string)($saveResult['error'] ?? 'Unable to save categories')], 400);
    }

    af_kb_debug_entry_cats_store_last_post([
        'entry_id' => $entryId,
        'type' => (string)$entry['type'],
        'cat_ids' => $catIds,
        'primary_cat_id' => $primary,
        'saved_at' => TIME_NOW,
    ]);

    af_kb_send_json(['ok' => true, 'message' => 'Сохранено']);
}

function af_kb_handle_debug_entry_categories(): void
{
    global $mybb, $db;

    if (!af_kb_categories_enabled() || !af_kb_cat_can_manage()) {
        error_no_permission();
    }

    $entryId = (int)$mybb->get_input('entry_id', MyBB::INPUT_INT);
    if ($entryId <= 0) {
        af_kb_send_json(['ok' => false, 'error' => 'entry_id is required'], 400);
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', 'id,type,`key`', 'id=' . $entryId, ['limit' => 1]));
    if (!$entry) {
        af_kb_send_json(['ok' => false, 'error' => 'Entry not found'], 404);
    }

    $linked = af_kb_entry_get_categories($entryId);

    af_kb_send_json([
        'ok' => true,
        'entry' => [
            'id' => (int)$entry['id'],
            'type' => (string)$entry['type'],
            'key' => (string)$entry['key'],
        ],
        'linked_cat_ids' => array_values(array_map('intval', (array)($linked['cat_ids'] ?? []))),
        'primary_cat_id' => (int)($linked['primary'] ?? 0),
        'last_post_payload' => af_kb_debug_entry_cats_read_last_post(),
    ]);
}


/* -------------------- VIEW HANDLERS -------------------- */

function af_kb_handle_entry_modal(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_view()) {
        error($lang->af_kb_no_access ?? 'No access.');
    }

    $id = (int)$mybb->get_input('id', MyBB::INPUT_INT);
    if ($id <= 0) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . $id, ['limit' => 1]));
    if (!$entry || !af_kb_http_entry_visible($entry, 'catalog', af_kb_can_edit())) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $title = af_kb_pick_text($entry, 'title');
    if ($title === '') {
        $title = (string)($entry['key'] ?? ('#' . $id));
    }
    $short = af_kb_pick_text($entry, 'short');
    $body = af_kb_parse_message(af_kb_pick_text($entry, 'body'));

    if ((int)$mybb->get_input('ajax', MyBB::INPUT_INT) === 1) {
        echo '<div class="af-kb-modal-entry">'
            . '<h1>' . htmlspecialchars_uni($title) . '</h1>'
            . ($short !== '' ? '<p>' . af_kb_parse_message($short) . '</p>' : '')
            . '<div>' . $body . '</div>'
            . '</div>';
        exit;
    }

    redirect(af_kb_url(['type' => (string)$entry['type'], 'key' => (string)$entry['key']]));
}

function af_kb_back_url_from_referer(string $fallbackUrl, array $allowActions = ['kb']): string
{
    global $mybb;

    $fallbackUrl = trim($fallbackUrl);
    if ($fallbackUrl === '') {
        $fallbackUrl = af_kb_url();
    }

    $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($ref === '') {
        return $fallbackUrl;
    }

    $refParts = @parse_url($ref);
    if (!is_array($refParts) || empty($refParts['path'])) {
        return $fallbackUrl;
    }

    $bburlParts = @parse_url((string)($mybb->settings['bburl'] ?? ''));
    if (is_array($bburlParts) && !empty($bburlParts['host'])) {
        $sameHost = isset($refParts['host']) && strcasecmp((string)$refParts['host'], (string)$bburlParts['host']) === 0;
        if (!$sameHost) {
            return $fallbackUrl;
        }
    }

    $refPath = strtolower(trim((string)$refParts['path']));
    $isKbScript = preg_match('~(?:^|/)kb\.php$~', $refPath) === 1;
    $isMiscScript = preg_match('~(?:^|/)misc\.php$~', $refPath) === 1;
    if (!$isKbScript && !$isMiscScript) {
        return $fallbackUrl;
    }

    parse_str((string)($refParts['query'] ?? ''), $refQuery);
    $refAction = trim((string)($refQuery['action'] ?? ''));
    if ($isMiscScript && !in_array($refAction, $allowActions, true)) {
        return $fallbackUrl;
    }

    $requestUri = trim((string)($_SERVER['REQUEST_URI'] ?? ''));
    if ($requestUri !== '' && strpos($requestUri, '/') !== 0) {
        $requestUri = '/' . ltrim($requestUri, '/');
    }
    $refRelative = (string)($refParts['path'] ?? '');
    if (!empty($refParts['query'])) {
        $refRelative .= '?' . $refParts['query'];
    }
    if ($requestUri !== '' && $refRelative !== '' && strcasecmp($requestUri, $refRelative) === 0) {
        return $fallbackUrl;
    }

    return $ref;
}

function af_kb_back_link_html(string $fallbackUrl, array $allowActions = ['kb'], string $label = 'Назад'): string
{
    $url = af_kb_back_url_from_referer($fallbackUrl, $allowActions);
    return '<a class="af-kb-btn af-kb-btn--back" href="' . htmlspecialchars_uni($url) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>' . htmlspecialchars_uni($label) . '</span></a>';
}

function af_kb_arpg_to_float($value): float
{
    if ($value === null || $value === '') {
        return 0.0;
    }
    if (is_numeric($value)) {
        return (float)$value;
    }
    $normalized = str_replace(',', '.', trim((string)$value));
    return is_numeric($normalized) ? (float)$normalized : 0.0;
}

function af_kb_arpg_entry_rules_by_key(string $type, string $key): array
{
    $key = trim($key);
    if ($key === '') {
        return [];
    }

    $entry = af_kb_get_entry($type, $key);
    if (!is_array($entry)) {
        return [];
    }

    $meta = (array)($entry['meta'] ?? []);
    $rules = (array)($meta['rules'] ?? []);
    if (function_exists('af_kb_arpg_extract_rules_leaf')) {
        $rules = af_kb_arpg_extract_rules_leaf($rules);
    }
    return is_array($rules) ? $rules : [];
}

function af_kb_arpg_extract_rules_leaf(array $payload): array
{
    $cursor = $payload;

    for ($i = 0; $i < 4; $i++) {
        if (!is_array($cursor) || empty($cursor)) {
            return [];
        }

        if ((string)($cursor['schema'] ?? '') === AF_KB_ARPG_RULES_SCHEMA) {
            return $cursor;
        }

        $nestedRules = is_array($cursor['rules'] ?? null) ? (array)$cursor['rules'] : [];
        if (!$nestedRules) {
            break;
        }

        $nestedSchema = (string)($nestedRules['schema'] ?? '');
        if ($nestedSchema === AF_KB_ARPG_RULES_SCHEMA) {
            return $nestedRules;
        }

        $cursor = $nestedRules;
    }

    return is_array($cursor) ? $cursor : [];
}

function af_kb_arpg_pick_rule_number(array $rules, array $keys): float
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $rules)) {
            continue;
        }
        return af_kb_arpg_to_float($rules[$key]);
    }
    return 0.0;
}

function af_kb_build_arpg_character_stats(array $profile, array $manualStats = []): array
{
    $originKey = trim((string)($profile['character_origin'] ?? $profile['character_race'] ?? ''));
    $originVariantKey = trim((string)($profile['character_origin_variant'] ?? ''));
    $archetypeKey = trim((string)($profile['character_archetype'] ?? $profile['character_class'] ?? ''));

    $originRules = af_kb_arpg_entry_rules_by_key('arpg_origin', $originKey);
    $originVariantRules = af_kb_arpg_entry_rules_by_key('arpg_origin_variant', $originVariantKey);
    if ($originVariantKey !== '') {
        $variantParent = af_kb_get_origin_parent_for_variant($originVariantKey, true);
        if ((string)(($variantParent['origin'] ?? [])['key'] ?? '') !== $originKey) {
            $originVariantRules = [];
        }
    }
    $archetypeRules = af_kb_arpg_entry_rules_by_key('arpg_archetype', $archetypeKey);

    return af_kb_build_arpg_character_stats_from_sources($profile, $manualStats, $originRules, $originVariantRules, $archetypeRules);
}

/** Pure arithmetic over captured sources; no lookup/cache, writes or synchronization. */
function af_kb_build_arpg_character_stats_from_sources(array $profile, array $manualStats, array $originRules, array $originVariantRules, array $archetypeRules): array
{
    $level = max(1, (int)af_kb_arpg_to_float($profile['character_level'] ?? $profile['level'] ?? 1));
    $levelSteps = max(0, $level - 1);
    $buildValue = static function (string $stat) use ($originRules, $originVariantRules, $archetypeRules, $levelSteps): float {
        $baseMap = [
            'character_hp' => ['hp_base', 'base_hp'],
            'character_defense' => ['defense_base', 'base_defense'],
            'character_attack_power' => ['attack_power_base', 'base_damage'],
            'character_crit_rate' => ['crit_rate_base'],
            'character_crit_damage' => ['crit_damage_base'],
            'character_elemental_mastery' => ['elemental_mastery_base'],
            'character_element_damage_bonus' => ['elemental_damage_bonus_base'],
            'character_healing_bonus' => ['healing_bonus_base'],
            'character_shield_strength' => ['shield_bonus_base'],
            'character_healing_received_bonus' => ['healing_received_bonus_base'],
            'character_luck' => ['luck_base'],
            'character_status_hit' => ['status_hit_base'],
            'character_status_resist' => ['status_resistance_base', 'status_resist_base'],
        ];
        $growthMap = [
            'character_hp' => ['hp_per_level'],
            'character_defense' => ['defense_per_level'],
            'character_attack_power' => ['attack_power_per_level'],
            'character_elemental_mastery' => ['elemental_mastery_per_level'],
        ];

        $originBase = af_kb_arpg_pick_rule_number($originRules, (array)($baseMap[$stat] ?? []));
        $originBase += af_kb_arpg_pick_rule_number($originVariantRules, (array)($baseMap[$stat] ?? []));
        $archetypeBase = af_kb_arpg_pick_rule_number($archetypeRules, (array)($baseMap[$stat] ?? []));
        $originGrowth = af_kb_arpg_pick_rule_number($originRules, (array)($growthMap[$stat] ?? []));
        $originGrowth += af_kb_arpg_pick_rule_number($originVariantRules, (array)($growthMap[$stat] ?? []));
        $archetypeGrowth = af_kb_arpg_pick_rule_number($archetypeRules, (array)($growthMap[$stat] ?? []));

        if ($stat === 'character_defense') {
            $archetypeBase += af_kb_arpg_pick_rule_number($archetypeRules, ['base_defense_bonus']);
        }
        if ($stat === 'character_attack_power') {
            $archetypeBase += af_kb_arpg_pick_rule_number($archetypeRules, ['base_damage_bonus']);
        }

        return $originBase + $archetypeBase + (($originGrowth + $archetypeGrowth) * $levelSteps);
    };

    $stats = [
        'character_hp' => $buildValue('character_hp'),
        'character_defense' => $buildValue('character_defense'),
        'character_attack_power' => $buildValue('character_attack_power'),
        'character_crit_damage' => $buildValue('character_crit_damage'),
        'character_elemental_mastery' => $buildValue('character_elemental_mastery'),
        'character_element_damage_bonus' => $buildValue('character_element_damage_bonus'),
        'character_healing_bonus' => $buildValue('character_healing_bonus'),
        'character_shield_strength' => $buildValue('character_shield_strength'),
        'character_healing_received_bonus' => $buildValue('character_healing_received_bonus'),
        'character_luck' => $buildValue('character_luck'),
        'character_speed' => af_kb_arpg_pick_rule_number($originRules, ['movement_speed'])
            + af_kb_arpg_pick_rule_number($originVariantRules, ['movement_speed']),
        'character_crit_rate' => $buildValue('character_crit_rate'),
        'character_status_hit' => $buildValue('character_status_hit'),
        'character_status_resist' => $buildValue('character_status_resist'),
    ];

    foreach ([$originRules, $originVariantRules, $archetypeRules] as $accuracyRules) {
        if (is_numeric($accuracyRules['accuracy_base'] ?? null)) {
            $stats['character_accuracy'] = ($stats['character_accuracy'] ?? 0) + (float)$accuracyRules['accuracy_base'];
        }
    }

    $stats = af_kb_arpg_apply_origin_variant_modifiers($stats, $originVariantRules, $levelSteps);

    $manualMap = [
        'character_hp' => ['character_hp', 'hp', 'health'],
        'character_defense' => ['character_defense', 'defense', 'def'],
        'character_attack_power' => ['character_attack_power', 'attack_power', 'atk', 'attack'],
        'character_crit_rate' => ['character_crit_rate', 'crit_rate'],
        'character_crit_damage' => ['character_crit_damage', 'crit_damage', 'critical_damage'],
        'character_elemental_mastery' => ['character_elemental_mastery', 'elemental_mastery', 'mastery'],
        'character_element_damage_bonus' => ['character_element_damage_bonus', 'element_damage_bonus', 'elemental_damage_bonus'],
        'character_healing_bonus' => ['character_healing_bonus', 'healing_bonus'],
        'character_shield_strength' => ['character_shield_strength', 'shield_strength'],
        'character_healing_received_bonus' => ['character_healing_received_bonus', 'healing_received_bonus'],
        'character_accuracy' => ['character_accuracy', 'accuracy'],
        'character_luck' => ['character_luck', 'luck'],
        'character_status_hit' => ['character_status_hit', 'status_hit'],
        'character_status_resist' => ['character_status_resistance', 'character_status_resist', 'status_resist'],
    ];

    foreach ($manualMap as $target => $aliases) {
        foreach ($aliases as $alias) {
            if (!array_key_exists($alias, $manualStats)) {
                continue;
            }
            if ($target === 'character_accuracy') {
                // The application stores an explicit base total, not another bonus.
                // Preserve zero and avoid adding origin totals on every round-trip.
                if (is_numeric($manualStats[$alias])) $stats[$target] = (float)$manualStats[$alias];
                break;
            }
            $stats[$target] = ($stats[$target] ?? 0) + af_kb_arpg_to_float($manualStats[$alias]);
            break;
        }
    }

    return $stats;
}

function af_kb_extract_character_contract(array $entry): array
{
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) {
        $rules = [];
    }

    $defaults = (array)((af_kb_get_type_profile_definition('character', 'dnd')['defaults'] ?? []));
    $payload = array_replace_recursive($defaults, $rules);
    $profile = (array)($payload['character_profile'] ?? []);
    $isArpgCharacter = af_kb_is_arpg_character_payload($payload);
    $stats = $isArpgCharacter
        ? af_kb_build_arpg_character_stats($profile, (array)($payload['character_stats'] ?? []))
        : (array)($payload['character_stats'] ?? []);
    $abilities = af_kb_extract_character_abilities_from_payload($payload);

    usort($abilities, static function ($a, $b): int {
        $sa = (int)((is_array($a) ? ($a['sortorder'] ?? 0) : 0));
        $sb = (int)((is_array($b) ? ($b['sortorder'] ?? 0) : 0));
        return $sa === $sb
            ? (int)((is_array($a) ? ($a['slot_index'] ?? 0) : 0)) <=> (int)((is_array($b) ? ($b['slot_index'] ?? 0) : 0))
            : $sa <=> $sb;
    });

    return [
        'profile' => $profile,
        'stats' => $stats,
        'abilities' => array_slice($abilities, 0, 8),
        'meta' => (array)($payload['character_meta'] ?? []),
        'links' => (array)($payload['character_links'] ?? []),
    ];
}

/**
 * Batch projection for Chronology's accepted-application lookup.
 * The consumer must also prove the explicit Workflow link and native ACL.
 */
function af_kb_episode_characters(array $ids, ?int $viewerUid, ?array &$issues = null): array
{
    global $db, $mybb;

    $checkViewer = $viewerUid !== null;
    if ($checkViewer && $viewerUid === (int)($mybb->user['uid'] ?? 0)) {
        if (!af_kb_can_view()) {
            return [];
        }
    } elseif ($checkViewer && (int)af_kb_get_setting('af_kb_public_catalog', 1) !== 1) {
        $viewer = get_user($viewerUid);
        if (!$viewer || $viewerUid <= 0) {
            return [];
        }
        $groups = $viewer['usergroup'].','.($viewer['additionalgroups'] ?? '');
        $permissions = usergroup_permissions($groups);
        $editors = array_filter(array_map('intval', explode(',', (string)af_kb_get_setting('af_kb_editor_groups', ''))));
        if (empty($permissions['cancp']) && !array_intersect($editors, array_map('intval', explode(',', $groups)))) {
            return [];
        }
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !$db->table_exists('af_kb_entries')) {
        return [];
    }

    if ($issues !== null) {
        $issues = array_fill_keys($ids, 'identity_source_unavailable');
    }
    $type = $checkViewer ? af_kb_find_type_row('character') : null;
    $result = [];
    $query = $db->simple_select('af_kb_entries', '*',
        "type='character' AND active=1 AND id IN (".implode(',', $ids).')');
    while ($entry = $db->fetch_array($query)) {
        if ($checkViewer && !af_kb_http_entry_visible($entry, 'entry', false, $type)) {
            continue;
        }
        $rules = kb_parse_rules($entry);
        $meta = (array)($rules['character_meta'] ?? []);
        $owner = (int)($meta['availability']['owner_uid'] ?? 0);
        $tid = (int)($meta['source_tid'] ?? 0);
        $name = trim(af_kb_pick_text($entry, 'title'));
        if ($issues !== null) {
            $issues[(int)$entry['id']] = match (true) {
                $tid <= 0 => 'identity_missing_link',
                $owner <= 0 => 'identity_missing_owner',
                $name === '' => 'identity_source_unavailable',
                default => '',
            };
        }
        if ($owner > 0 && $tid > 0 && $name !== '') {
            $result[(int)$entry['id']] = ['application_tid' => $tid, 'account_uid' => $owner, 'name' => $name];
        }
    }
    return $result;
}

/** Bounded catalog search used by the authorized episode participant picker. */
function af_kb_episode_character_search(string $query): array
{
    global $db;

    $query = trim($query);
    if (my_strlen($query) < 2 || !af_kb_can_view() || !$db->table_exists('af_kb_entries')) {
        return [];
    }
    $escaped = $db->escape_string(strtr(my_substr($query, 0, 100), ['!' => '!!', '%' => '!%', '_' => '!_']));
    $result = $db->simple_select('af_kb_entries', 'id',
        "type='character' AND active=1 AND (title_ru LIKE '%$escaped%' ESCAPE '!' OR title_en LIKE '%$escaped%' ESCAPE '!')",
        ['order_by' => 'id', 'order_dir' => 'DESC', 'limit' => 25]);
    $ids = [];
    while ($row = $db->fetch_array($result)) {
        $ids[] = (int)$row['id'];
    }
    return af_kb_episode_characters($ids, (int)($GLOBALS['mybb']->user['uid'] ?? 0));
}

function af_kb_character_status_labels(bool $isRu): array
{
    return [
        'free' => $isRu ? 'Свободен' : 'Free',
        'application' => $isRu ? 'Анкета на рассмотрении' : 'Application pending',
        'occupied' => $isRu ? 'Занят' : 'Occupied',
        'reserved' => $isRu ? 'Придержан' : 'Reserved',
        'author' => $isRu ? 'Авторский' : 'Original',
    ];
}

/** Single source of truth for both public and manually-created reservations. */
function af_kb_character_reservation_duration(): int
{
    return 7 * 86400;
}

function af_kb_parse_hold_until_timestamp(string $raw): int
{
    $raw = trim($raw);
    if ($raw === '') {
        return 0;
    }
    if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $raw)) {
        $ts = strtotime($raw . ' 23:59:59 UTC');
        return $ts !== false ? (int)$ts : 0;
    }
    if (ctype_digit($raw)) {
        return (int)$raw;
    }
    $ts = strtotime($raw);
    return $ts !== false ? (int)$ts : 0;
}

function af_kb_get_character_availability_payload(array &$entry): array
{
    // The scheduled task is authoritative; this is a safe persistence fallback
    // for an entry opened between task runs.
    af_kb_release_expired_character_reservation($entry, defined('TIME_NOW') ? TIME_NOW : time());
    $character = af_kb_extract_character_contract($entry);
    $profile = (array)($character['profile'] ?? []);
    $meta = (array)($character['meta'] ?? []);
    $availability = (array)($meta['availability'] ?? []);

    $category = strtolower(trim((string)($profile['category'] ?? '')));
    $isAuthorCategory = in_array($category, ['originals', 'original', 'author', 'authors'], true);

    $storedStatus = strtolower(trim((string)($availability['status'] ?? 'free')));
    // Read the pre-lifecycle machine values so existing entries remain usable.
    $storedStatus = ['held' => 'reserved', 'pending' => 'application'][$storedStatus] ?? $storedStatus;
    if (!in_array($storedStatus, ['free', 'reserved', 'application', 'occupied'], true)) {
        $storedStatus = 'free';
    }

    $ownerUid = max(0, (int)($availability['owner_uid'] ?? 0));
    // Existing originals predate availability.owner_uid. Their durable owner
    // relation is the accepted Character sheet row linked by kb_entry_id (not
    // character_meta.source_uid, which is only import provenance).
    if ($isAuthorCategory && $ownerUid <= 0 && (int)($entry['id'] ?? 0) > 0) {
        global $db;
        if (is_object($db) && $db->table_exists('af_charactersheets_accept')) {
            $ownerUid = max(0, (int)$db->fetch_field($db->simple_select(
                'af_charactersheets_accept',
                'uid',
                'kb_entry_id=' . (int)$entry['id'],
                ['order_by' => 'accepted_at', 'order_dir' => 'DESC', 'limit' => 1]
            ), 'uid'));
        }
    }
    $reservedByUid = max(0, (int)($availability['reserved_by_uid'] ?? ($storedStatus === 'reserved' ? $ownerUid : 0)));
    $reservedByName = trim((string)($availability['reserved_by_name'] ?? ''));
    $linkUrl = af_kb_sanitize_url((string)($availability['link_url'] ?? ''));
    if ($ownerUid > 0) {
        $linkUrl = 'member.php?action=profile&uid=' . $ownerUid;
    }
    $holdUntilRaw = trim((string)($availability['reserved_until'] ?? ($availability['hold_until'] ?? '')));
    $holdUntilTs = af_kb_parse_hold_until_timestamp($holdUntilRaw);
    $reservationExtended = !empty($availability['reservation_extended']);

    $effectiveStatus = $storedStatus;
    if ($isAuthorCategory) {
        $effectiveStatus = 'author';
    } elseif ($storedStatus === 'reserved' && ($holdUntilTs <= 0 || $holdUntilTs < TIME_NOW)) {
        $effectiveStatus = 'free';
    }
    // A topic outside the configured pending/accepted forums is historical.
    // Archived topics therefore never block a subsequent application.
    $activeTid = (int)($meta['active_application_tid'] ?? 0);
    if ($activeTid > 0 && function_exists('af_cwf_is_allowed_forum')) {
        global $db;
        $activeThread = is_object($db) ? (array)$db->fetch_array($db->simple_select('threads', 'tid,fid', 'tid=' . $activeTid, ['limit' => 1])) : [];
        if (empty($activeThread) || !af_cwf_is_allowed_forum((int)($activeThread['fid'] ?? 0))) {
            $effectiveStatus = 'free';
        }
    }

    return [
        'is_author' => $isAuthorCategory,
        'stored_status' => $storedStatus,
        'effective_status' => $effectiveStatus,
        'link_url' => $linkUrl,
        'owner_uid' => $ownerUid,
        'reserved_by_uid' => $reservedByUid,
        'reserved_by_name' => $reservedByName,
        'hold_until' => $holdUntilRaw,
        'hold_until_ts' => $holdUntilTs,
        'reservation_extended' => $reservationExtended,
        'can_extend' => $category === 'canons' && $storedStatus === 'reserved'
            && $effectiveStatus === 'reserved' && $reservedByUid > 0
            && $reservedByUid === (int)($GLOBALS['mybb']->user['uid'] ?? 0)
            && $holdUntilTs >= TIME_NOW && !$reservationExtended
            && (int)($meta['active_application_tid'] ?? 0) <= 0,
        'can_apply' => $category === 'canons' && ($effectiveStatus === 'free'
            || ($effectiveStatus === 'reserved' && $reservedByUid > 0
                && $reservedByUid === (int)($GLOBALS['mybb']->user['uid'] ?? 0))),
    ];
}

function af_kb_render_character_status_badge(array $availability, bool $isRu): string
{
    $status = (string)($availability['effective_status'] ?? 'free');
    $labels = af_kb_character_status_labels($isRu);
    $title = $labels[$status] ?? $labels['free'];
    if ($status === 'reserved' && (int)($availability['hold_until_ts'] ?? 0) > 0) {
        $title .= ($isRu ? ' до: ' : ' until: ') . date('d.m.y', (int)$availability['hold_until_ts']);
    }
    return '<span class="af-kb-status-badge af-kb-status-badge--' . htmlspecialchars_uni($status) . '" data-character-status="' . htmlspecialchars_uni($status) . '">' . htmlspecialchars_uni($title) . '</span>';
}

function af_kb_render_character_status_link(array $availability, bool $isRu, string $context = 'entry'): string
{
    $status = (string)($availability['effective_status'] ?? 'free');
    $uid = $status === 'reserved' ? (int)($availability['reserved_by_uid'] ?? 0) : (int)($availability['owner_uid'] ?? 0);
    if ($uid > 0) {
        $title = $isRu ? 'Профиль' : 'Profile';
        return '<a class="af-kb-status-link af-kb-status-link--' . htmlspecialchars_uni($context) . '" data-character-status="' . htmlspecialchars_uni($status) . '" href="member.php?action=profile&amp;uid=' . $uid . '"><i class="fa-solid fa-user af-kb-status-link__icon" aria-hidden="true"></i><span>' . htmlspecialchars_uni($title) . '</span></a>';
    }
    $name = $status === 'reserved' ? trim((string)($availability['reserved_by_name'] ?? '')) : '';
    return $name !== '' ? '<span class="af-kb-status-link af-kb-status-link--' . htmlspecialchars_uni($context) . '" data-character-status="' . htmlspecialchars_uni($status) . '">' . htmlspecialchars_uni($isRu ? 'Придержал: ' : 'Reserved by: ') . htmlspecialchars_uni($name) . '</span>' : '';
}

function af_kb_catalog_entry_card(array $entry, array $typeRow, array $labels = [], string $linkLabel = ''): string
{
    global $lang;
    if (($entry['type'] ?? '') === 'character') {
        require_once dirname(__DIR__, 2) . '/presentation/character-catalog/catalog.php';
        return af_character_catalog_render_card('kb', af_kb_character_card_model($entry, $labels));
    }

    $title = trim((string)af_kb_pick_text($entry, 'title'));
    if ($title === '') $title = (string)($entry['key'] ?? 'character');
    $short = trim((string)af_kb_pick_text($entry, 'short'));
    $meta = [];
    $itemKind = trim((string)($entry['item_kind'] ?? ''));
    if ($itemKind !== '') $meta[] = $itemKind;
    $typeTitle = trim((string)af_kb_pick_text($typeRow, 'title'));
    if ($typeTitle !== '' && !$labels) $meta[] = $typeTitle;
    $entryUi = af_kb_get_entry_ui($entry);
    $cardImageUrl = af_kb_sanitize_url((string)($entry['banner_url'] ?? ''));
    if ($cardImageUrl === '') {
        $cardImageUrl = af_kb_sanitize_url((string)($entryUi['background_url'] ?? ''));
    }
    $kb_category_entry_image = $cardImageUrl !== ''
        ? '<img class="af-kb-entry-card__image" src="' . htmlspecialchars_uni($cardImageUrl) . '" alt="" loading="lazy" />'
        : '';
    $entryIconHtml = af_kb_build_icon_html(
        (string)($entryUi['icon_url'] ?? ''),
        (string)($entryUi['icon_class'] ?? '')
    );
    $kb_category_entry_icon = $entryIconHtml !== ''
        ? '<span class="af-kb-entry-card__icon" aria-hidden="true">' . $entryIconHtml . '</span>'
        : '';
    $kb_category_entry_title = htmlspecialchars_uni($title);
    $kb_category_entry_type = implode(' • ', array_map('htmlspecialchars_uni', array_merge($meta, $labels)));
    $kb_category_entry_short = $short !== '' ? af_kb_parse_message($short) : '';
    $kb_category_entry_url = htmlspecialchars_uni(af_kb_url(['type' => (string)$entry['type'], 'key' => (string)$entry['key']]));
    $kb_category_entry_label = htmlspecialchars_uni(
        $linkLabel !== '' ? $linkLabel : ($lang->af_kb_catalog_article ?? (af_kb_is_ru() ? 'Статья' : 'Article'))
    );

    eval("\$card = \"" . af_kb_get_template('knowledgebase_list_category_entry') . "\";");
    return $card;
}

function af_kb_character_card_model(array $entry, array $labels): array
{
    $isRu = af_kb_is_ru();
    $data = af_kb_extract_character_contract($entry);
    $profile = (array)($data['profile'] ?? []);
    $nameRu = trim((string)($profile['character_name_ru'] ?? ''));
    $nameEn = trim((string)($profile['character_name'] ?? ''));
    $title = $isRu ? ($nameRu ?: $nameEn) : ($nameEn ?: $nameRu);
    if ($title === '') $title = trim((string)af_kb_pick_text($entry, 'title')) ?: (string)$entry['key'];
    $subtitle = $isRu ? $nameEn : $nameRu;

    $profile['character_origin'] = trim((string)($profile['character_origin'] ?? '')) ?: (string)($profile['character_race'] ?? '');
    $profile['character_class'] = trim((string)($profile['character_archetype'] ?? '')) ?: (string)($profile['character_class'] ?? '');
    $chips = [];
    foreach (['character_gen', 'character_origin', 'character_origin_variant', 'character_class', 'character_faction', 'category'] as $field) {
        $value = trim((string)($profile[$field] ?? ''));
        if ($value !== '') $chips[] = af_kb_character_profile_resolved_value($field, $value, $isRu);
    }
    $element = trim((string)($profile['character_element'] ?? ''));
    $elementKey = $element !== '' && af_is_addon_enabled('advancedelementtheme') && function_exists('af_elementtheme_resolve_key')
        ? af_elementtheme_resolve_key($element) : '';
    $elementHtml = $element !== '' ? af_kb_render_character_element_value($element, $isRu) : '';
    $availability = af_kb_get_character_availability_payload($entry);
    $short = trim((string)af_kb_pick_text($entry, 'short'));
    $excerpt = $short !== '' ? trim(html_entity_decode(strip_tags(af_kb_parse_message($short)), ENT_QUOTES, 'UTF-8')) : '';

    return [
        'url' => af_kb_url(['type' => 'character', 'key' => (string)$entry['key']]),
        'title' => $title, 'subtitle' => $title !== $subtitle ? $subtitle : '', 'excerpt' => $excerpt,
        'image' => af_kb_sanitize_url((string)($profile['character_pic'] ?? '')),
        'elementKey' => $elementKey, 'elementHtml' => str_contains($elementHtml, '<img ') ? $elementHtml : '',
        'statusHtml' => af_kb_render_character_status_badge($availability, $isRu),
        'footerHtml' => af_kb_render_character_status_link($availability, $isRu, 'catalog'),
        'chips' => array_merge($chips, $labels),
    ];
}

function af_kb_character_catalog_card(array $entry, array $typeRow): string
{
    return af_kb_catalog_entry_card($entry, $typeRow);
}

function af_kb_render_character_entry(array $entry, array $typeRow, bool $isRu): string
{
    $data = af_kb_extract_character_contract($entry);
    $profile = is_array($data['profile'] ?? null) ? $data['profile'] : [];
    $abilities = is_array($data['abilities'] ?? null) ? $data['abilities'] : [];

    $pic = af_kb_sanitize_url((string)($profile['character_pic'] ?? ''));
    $bio = af_kb_pick_text($entry, 'body');
    if (trim($bio) === '') $bio = (string)($profile['character_app'] ?? '');

    $identityRows = '';
    $displayProfile = $profile;
    $displayProfile['character_origin'] = trim((string)($profile['character_origin'] ?? ''));
    if ($displayProfile['character_origin'] === '') {
        $displayProfile['character_origin'] = trim((string)($profile['character_race'] ?? ''));
    }
    $displayProfile['character_archetype'] = trim((string)($profile['character_archetype'] ?? ''));
    if ($displayProfile['character_archetype'] === '') {
        $displayProfile['character_archetype'] = trim((string)($profile['character_class'] ?? ''));
    }
    foreach ([
        'Имя персонажа [RU]' => 'character_name_ru',
        'Прототип' => 'character_prototype',
        'Прозвище' => 'character_nicknames',
        'Пол' => 'character_gen',
        'Происхождение' => 'character_origin',
        'Разновидность' => 'character_origin_variant',
        'Архетип' => 'character_archetype',
        'Фракция' => 'character_faction',
        'Тип оружия' => 'character_weapon',
        'Возраст' => 'character_age',
        'Рост' => 'character_height',
        'Вес' => 'character_weight',
        'Деятельность' => 'character_activity',
    ] as $label => $field) {
        $value = trim((string)($displayProfile[$field] ?? ''));
        if ($value === '') {
            continue;
        }

        $value = af_kb_character_profile_resolved_value((string)$field, $value, $isRu);
        if ($value !== '') {
            $identityRows .= '<div class="af-kb-char-profile__row"><i class="fa-solid ' . af_kb_character_info_icon($field) . '" aria-hidden="true"></i><span>' . htmlspecialchars_uni($label) . '</span><strong>' . htmlspecialchars_uni($value) . '</strong></div>';
        }
    }

    $abilitiesHtml = '';
    foreach ($abilities as $ability) {
        if (!is_array($ability)) {
            continue;
        }
        $abilitiesHtml .= af_kb_render_inline_ability_card($ability, $isRu);
    }

    $availability = af_kb_get_character_availability_payload($entry);
    $isCanon = trim((string)($profile['category'] ?? '')) === 'canons';
    $applyCtaHtml = '';
    if ($isCanon && !empty($availability['can_extend'])) {
        $applyCtaHtml .= '<form method="post" action="misc.php" class="af-kb-inline-form">'
            . '<input type="hidden" name="action" value="kb_character_extend" />'
            . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni((string)$GLOBALS['mybb']->post_code) . '" />'
            . '<input type="hidden" name="source_kb_id" value="' . (int)($entry['id'] ?? 0) . '" />'
            . '<button type="submit" class="af-kb-btn af-kb-btn--extend"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i><span>Продлить бронь</span></button></form>';
    }
    if ($isCanon && !empty($availability['can_apply'])) {
        if ((string)$availability['effective_status'] === 'free' && (int)($GLOBALS['mybb']->user['uid'] ?? 0) > 0) {
            $applyCtaHtml .= '<form method="post" action="misc.php" class="af-kb-inline-form">'
                . '<input type="hidden" name="action" value="kb_character_reserve" />'
                . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni((string)$GLOBALS['mybb']->post_code) . '" />'
                . '<input type="hidden" name="source_kb_id" value="' . (int)($entry['id'] ?? 0) . '" />'
                . '<button type="submit" class="af-kb-btn af-kb-btn--create"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i><span>Придержать</span></button></form> ';
        }
        $targetForumId = af_kb_resolve_character_application_forum_id();
        if ($targetForumId > 0) {
            $applyUrl = 'misc.php?action=kb_character_apply&source_kb_id=' . (int)($entry['id'] ?? 0);
            $applyCtaHtml .= '<a class="af-kb-btn af-kb-btn--create" href="' . htmlspecialchars_uni($applyUrl) . '"><i class="fa-solid fa-feather-pointed" aria-hidden="true"></i><span>Подать анкету</span></a>';
        } else {
            $applyCtaHtml .= '<button type="button" class="af-kb-btn" disabled title="Не настроен форум анкет (ATF group forums)."><i class="fa-solid fa-feather-pointed" aria-hidden="true"></i><span>Подать анкету</span></button>';
        }
    } elseif ($isCanon && (string)($availability['effective_status'] ?? '') === 'application') {
        $tid = (int)(($data['meta'] ?? [])['active_application_tid'] ?? 0);
        $applyCtaHtml = $tid > 0 ? '<a class="af-kb-btn af-kb-btn--profile" href="showthread.php?tid=' . $tid . '"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><span>Открыть анкету</span></a>' : '';
    }

    return '<div class="af-kb-char-profile">'
        . '<section class="af-kb-char-profile__head">'
        . ($pic !== '' ? '<div class="af-kb-char-profile__avatar"><img src="' . htmlspecialchars_uni($pic) . '" alt="" loading="lazy" /></div>' : '')
        . '<div class="af-kb-char-profile__sidebar"><div class="af-kb-char-profile__identity"><h3 class="af-section-heading">Ключевая информация</h3>' . $identityRows . '</div>' . ($applyCtaHtml !== '' ? '<div class="af-kb-char-profile__service">' . $applyCtaHtml . '</div>' : '') . '</div>'
        . '</section>'
        . ($bio !== '' ? '<section class="af-kb-char-profile__section"><h3 class="af-section-heading">О персонаже</h3><span class="af-section-separator" aria-hidden="true"></span><div>' . af_kb_parse_message($bio) . '</div></section>' : '')
        . '<section class="af-kb-char-profile__section"><h3 class="af-section-heading">Способности</h3><span class="af-section-separator" aria-hidden="true"></span><div class="af-kb-char-abilities">' . ($abilitiesHtml !== '' ? $abilitiesHtml : '<div class="af-kb-char-empty">No abilities yet.</div>') . '</div></section>'
        . '</div>';
}

function af_kb_resolve_character_application_forum_id(): int
{
    global $db;

    if (!is_object($db) || !$db->table_exists('af_atf_groups') || !$db->table_exists('af_atf_fields')) {
        return 0;
    }

    $query = $db->query(
        "SELECT g.gid, g.forums, g.sortorder,
            SUM(CASE WHEN f.name LIKE 'character\\_%' THEN 1 ELSE 0 END) AS character_fields,
            SUM(CASE WHEN f.name='character_abilities' THEN 1 ELSE 0 END) AS has_abilities
         FROM " . TABLE_PREFIX . "af_atf_groups g
         LEFT JOIN " . TABLE_PREFIX . "af_atf_fields f
            ON (f.groupid=g.gid AND f.active=1)
         WHERE g.active=1
         GROUP BY g.gid, g.forums, g.sortorder
         HAVING character_fields > 0
         ORDER BY has_abilities DESC, character_fields DESC, g.sortorder ASC, g.gid ASC"
    );

    while ($group = $db->fetch_array($query)) {
        $forumsRaw = trim((string)($group['forums'] ?? ''));
        if ($forumsRaw === '') {
            continue;
        }
        $forumIds = array_values(array_filter(array_map('intval', preg_split('~\s*,\s*~', $forumsRaw))));
        if (!empty($forumIds) && $forumIds[0] > 0) {
            return (int)$forumIds[0];
        }
    }

    return 0;
}

function af_kb_build_character_application_prefill(array $entry): array
{
    $data = af_kb_extract_character_contract($entry);
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) {
        $rules = [];
    }
    $isArpgCharacter = trim((string)(($data['meta'] ?? [])['mechanic'] ?? '')) === 'arpg';
    $profile = (array)($data['profile'] ?? []);
    $stats = (array)($rules['character_stats'] ?? []);
    if (empty($stats)) {
        $stats = (array)($data['stats'] ?? []);
    }
    if (empty($stats)) {
        $stats = (array)($profile['character_stats'] ?? []);
    }
    $abilities = af_kb_extract_character_abilities_from_payload([
        'character_abilities' => $rules['character_abilities'] ?? null,
        'character_profile' => $profile,
        'rules' => $rules,
        'abilities' => $data['abilities'] ?? null,
    ]);

    $prefill = [];
    $profileMap = af_kb_character_profile_field_contract();
    foreach ($profileMap as $targetField => $candidates) {
        foreach ($candidates as $candidate) {
            if (!array_key_exists($candidate, $profile)) {
                continue;
            }
            $value = is_scalar($profile[$candidate]) ? trim((string)$profile[$candidate]) : '';
            if ($value === '') {
                continue;
            }
            $prefill[$targetField] = $value;
            break;
        }
    }

    // Description contract: Russian KB body, English body, then legacy profile text.
    $description = trim((string)($entry['body_ru'] ?? ''));
    if ($description === '') $description = trim((string)($entry['body_en'] ?? ''));
    if ($description !== '') $prefill['character_app'] = $description;

    $statMap = [
        'character_hp' => ['character_hp', 'hp', 'health'],
        'character_defense' => ['character_defense', 'defense', 'def'],
        'character_element_damage_bonus' => ['character_element_damage_bonus', 'element_damage_bonus', 'elemental_damage_bonus'],
        'character_crit_damage' => ['character_crit_damage', 'crit_damage', 'critical_damage'],
        'character_healing_received_bonus' => ['character_healing_received_bonus', 'healing_received_bonus'],
        'character_attack_power' => ['character_attack_power', 'attack_power', 'atk', 'attack'],
        'character_elemental_mastery' => ['character_elemental_mastery', 'elemental_mastery', 'mastery'],
        'character_healing_bonus' => ['character_healing_bonus', 'healing_bonus'],
        'character_shield_strength' => ['character_shield_strength', 'shield_strength'],
        'character_accuracy' => ['character_accuracy', 'accuracy'],
        'character_luck' => ['character_luck', 'luck'],
    ];
    if (!$isArpgCharacter) {
        foreach ($statMap as $targetField => $candidates) {
            foreach ($candidates as $candidate) {
                if (!array_key_exists($candidate, $stats)) {
                    continue;
                }
                if (!is_scalar($stats[$candidate])) {
                    continue;
                }
                $prefill[$targetField] = trim((string)$stats[$candidate]);
                break;
            }
        }
        if (!isset($prefill['character_stats'])) {
            $statsCompact = [];
            foreach (array_keys($statMap) as $statKey) {
                if (array_key_exists($statKey, $prefill)) {
                    $statsCompact[$statKey] = $prefill[$statKey];
                }
            }
            if (!empty($statsCompact)) {
                $prefill['character_stats'] = json_encode($statsCompact, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
            }
        }
    }

    if ($isArpgCharacter && is_numeric($rules['character_stats']['character_accuracy'] ?? null)) {
        $prefill['character_accuracy'] = (string)$rules['character_stats']['character_accuracy'];
        $prefill['character_stats'] = json_encode(['character_accuracy' => $rules['character_stats']['character_accuracy']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $abilitiesNormalized = af_kb_reduce_embedded_abilities_to_application_dto($abilities);
    $prefill['character_abilities'] = json_encode($abilitiesNormalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

    $mechanic = trim((string)($data['meta']['mechanic'] ?? ''));
    if ($mechanic !== 'arpg' && $mechanic !== 'dnd') {
        $mechanic = af_kb_get_type_mechanic_key((string)($entry['type'] ?? 'character'));
        if ($mechanic !== 'arpg' && $mechanic !== 'dnd') {
            $mechanic = AF_KB_DEFAULT_MECHANIC_KEY;
        }
    }

    return [
        'source' => 'kb_character',
        'entry' => [
            'id' => (int)($entry['id'] ?? 0),
            'type' => (string)($entry['type'] ?? ''),
            'key' => (string)($entry['key'] ?? ''),
        ],
        'mechanic' => $mechanic,
        'values' => $prefill,
    ];
}

function af_kb_handle_character_apply(): void
{
    global $db, $mybb, $cache, $lang;

    if ((int)($mybb->user['uid'] ?? 0) <= 0) {
        error_no_permission();
    }

    $sourceKbId = (int)$mybb->get_input('source_kb_id', MyBB::INPUT_INT);
    if ($sourceKbId <= 0) {
        error($lang->af_kb_not_found ?? 'Entry not found.');
    }

    $where = 'id=' . $sourceKbId . " AND type='character' AND active=1";
    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', $where, ['limit' => 1]));
    if (!$entry || !af_kb_entry_visible_in_context($entry, 'catalog', af_kb_can_edit())) {
        error($lang->af_kb_not_found ?? 'Entry not found.');
    }

    $character = af_kb_extract_character_contract($entry);
    $category = trim((string)(($character['profile'] ?? [])['category'] ?? ''));
    if ($category !== 'canons') {
        error_no_permission();
    }
    $availability = af_kb_get_character_availability_payload($entry);
    if (empty($availability['can_apply'])) {
        error($lang->af_kb_no_access ?? 'Character is not available for application.');
    }
    $characterMeta = (array)($character['meta'] ?? []);
    $previousTid = (int)($characterMeta['active_application_tid'] ?? 0);
    if ($previousTid > 0 && (string)($availability['effective_status'] ?? '') === 'free'
        && function_exists('af_atf_bridge_update_canon_lifecycle')) {
        af_atf_bridge_update_canon_lifecycle((int)$entry['id'], $previousTid, (int)($characterMeta['source_uid'] ?? 0), 'archived');
        $entry = (array)$db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . (int)$entry['id'], ['limit' => 1]));
    }

    $forumId = af_kb_resolve_character_application_forum_id();
    if ($forumId <= 0) {
        error('ATF target forum is not configured.');
    }

    $token = bin2hex(random_bytes(16));
    $payload = af_kb_build_character_application_prefill($entry);
    $payload['uid'] = (int)($mybb->user['uid'] ?? 0);
    $payload['forum_id'] = $forumId;
    $payload['expires_at'] = TIME_NOW + 900;
    $payload['created_at'] = TIME_NOW;

    $stored = false;
    if (function_exists('af_atf_prefill_store_save')) {
        $stored = af_atf_prefill_store_save($token, $payload);
    }
    if (!$stored) {
        $cache->update('af_atf_prefill_' . $token, $payload);
    }

    redirect('newthread.php?fid=' . $forumId . '&af_atf_prefill_token=' . rawurlencode($token));
}

function af_kb_handle_character_reserve(): void
{
    global $db, $mybb, $lang;

    $uid = (int)($mybb->user['uid'] ?? 0);
    if ($uid <= 0 || strtoupper((string)$mybb->request_method) !== 'POST') error_no_permission();
    verify_post_check($mybb->get_input('my_post_key'));

    $entryId = (int)$mybb->get_input('source_kb_id', MyBB::INPUT_INT);
    $entry = (array)$db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . $entryId . " AND type='character' AND active=1", ['limit' => 1]));
    if (!$entry) error($lang->af_kb_not_found ?? 'Entry not found.');
    $character = af_kb_extract_character_contract($entry);
    if (trim((string)(($character['profile'] ?? [])['category'] ?? '')) !== 'canons'
        || (string)(af_kb_get_character_availability_payload($entry)['effective_status'] ?? '') !== 'free') {
        error($lang->af_kb_no_access ?? 'Character is not available for reservation.');
    }

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!is_array($meta)) $meta = [];
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) $rules = [];
    $characterMeta = (array)($rules['character_meta'] ?? []);
    $until = TIME_NOW + af_kb_character_reservation_duration();
    // effective_status may have released a stale/historical application in
    // memory. Persist that release too, otherwise the renderer turns the new
    // reservation straight back into "free" on the redirected request.
    $characterMeta['active_application_tid'] = 0;
    $characterMeta['availability'] = [
        'status' => 'reserved', 'owner_uid' => 0, 'link_url' => '',
        'reserved_by_uid' => $uid, 'reserved_by_name' => '', 'reserved_until' => $until,
        'reservation_extended' => 0,
        'updated_at' => TIME_NOW, 'updated_by' => $uid,
    ];
    $rules['character_meta'] = $characterMeta;
    $meta['rules'] = $rules;
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $dataJson = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($metaJson) || !is_string($dataJson)) error('Не удалось сохранить бронь.');
    $db->update_query('af_kb_entries', [
        'meta_json' => $db->escape_string($metaJson), 'data_json' => $db->escape_string($dataJson), 'updated_at' => TIME_NOW,
    ], 'id=' . $entryId);
    redirect('misc.php?action=kb&type=character&key=' . rawurlencode((string)$entry['key']), 'Персонаж придержан на 7 дней.');
}

/** Extend the current user's active reservation once, from its existing expiry. */
function af_kb_handle_character_extend(): void
{
    global $db, $mybb, $lang;

    $uid = (int)($mybb->user['uid'] ?? 0);
    if ($uid <= 0 || strtoupper((string)$mybb->request_method) !== 'POST') error_no_permission();
    verify_post_check($mybb->get_input('my_post_key'));

    $entryId = (int)$mybb->get_input('source_kb_id', MyBB::INPUT_INT);
    $entry = (array)$db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . $entryId . " AND type='character' AND active=1", ['limit' => 1]));
    if (!$entry) error($lang->af_kb_not_found ?? 'Entry not found.');

    $character = af_kb_extract_character_contract($entry);
    $availabilityPayload = af_kb_get_character_availability_payload($entry);
    if (trim((string)(($character['profile'] ?? [])['category'] ?? '')) !== 'canons'
        || empty($availabilityPayload['can_extend'])) {
        error($lang->af_kb_no_access ?? 'Reservation cannot be extended.');
    }

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!is_array($meta)) $meta = [];
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) $rules = [];
    $characterMeta = (array)($rules['character_meta'] ?? []);
    $availability = (array)($characterMeta['availability'] ?? []);
    $until = af_kb_parse_hold_until_timestamp((string)($availability['reserved_until'] ?? ($availability['hold_until'] ?? '')));

    // Recheck persisted values immediately before writing; never extend from now.
    if (strtolower(trim((string)($availability['status'] ?? ''))) !== 'reserved'
        || (int)($availability['reserved_by_uid'] ?? 0) !== $uid
        || $until < TIME_NOW || !empty($availability['reservation_extended'])
        || (int)($characterMeta['active_application_tid'] ?? 0) > 0) {
        error($lang->af_kb_no_access ?? 'Reservation cannot be extended.');
    }

    $availability['reserved_until'] = $until + af_kb_character_reservation_duration();
    unset($availability['hold_until']);
    $availability['reservation_extended'] = 1;
    $availability['updated_at'] = TIME_NOW;
    $availability['updated_by'] = $uid;
    $characterMeta['availability'] = $availability;
    $rules['character_meta'] = $characterMeta;
    $meta['rules'] = $rules;
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $dataJson = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($metaJson) || !is_string($dataJson)) error('Не удалось продлить бронь.');
    $db->update_query('af_kb_entries', [
        'meta_json' => $db->escape_string($metaJson), 'data_json' => $db->escape_string($dataJson), 'updated_at' => TIME_NOW,
    ], 'id=' . $entryId);
    redirect('misc.php?action=kb&type=character&key=' . rawurlencode((string)$entry['key']), 'Бронь продлена на 7 дней.');
}

/** Return an active application tid from either metadata or the workflow relation. */
function af_kb_character_active_application_tid(array $entry, array $characterMeta): int
{
    global $db;
    $tid = max(0, (int)($characterMeta['active_application_tid'] ?? 0));
    if ($tid > 0 || !is_object($db) || !$db->table_exists('af_character_workflow')) return $tid;

    $entryId = (int)($entry['id'] ?? 0);
    if ($entryId <= 0) return 0;
    return max(0, (int)$db->fetch_field($db->simple_select(
        'af_character_workflow',
        'tid',
        'kb_entry_id=' . $entryId . " AND state NOT IN ('archived','draft')",
        ['order_by' => 'updated_at', 'order_dir' => 'DESC', 'limit' => 1]
    ), 'tid'));
}

/** Persist one expired reservation release and update the caller's entry row. */
function af_kb_release_expired_character_reservation(array &$entry, int $now): bool
{
    global $db, $cache;
    if (!is_object($db) || (string)($entry['type'] ?? '') !== 'character') return false;
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) return false;
    $characterMeta = (array)($rules['character_meta'] ?? []);
    $availability = (array)($characterMeta['availability'] ?? []);
    $status = strtolower(trim((string)($availability['status'] ?? '')));
    if (!in_array($status, ['reserved', 'held'], true)
        || af_kb_character_active_application_tid($entry, $characterMeta) > 0) return false;
    $until = af_kb_parse_hold_until_timestamp((string)($availability['reserved_until'] ?? ($availability['hold_until'] ?? '')));
    if ($until <= 0 || $until >= $now) return false;

    $availability['status'] = 'free';
    $availability['owner_uid'] = 0;
    $availability['link_url'] = '';
    $availability['reserved_by_uid'] = 0;
    $availability['reserved_by_name'] = '';
    $availability['reserved_until'] = '';
    $availability['reservation_extended'] = 0;
    unset($availability['hold_until']);
    $availability['updated_at'] = $now;
    $availability['updated_by'] = 0;
    $characterMeta['availability'] = $availability;
    $rules['character_meta'] = $characterMeta;
    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!is_array($meta)) $meta = [];
    $meta['rules'] = $rules;
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $dataJson = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($metaJson) || !is_string($dataJson)) return false;
    $entry['meta_json'] = $metaJson;
    $entry['data_json'] = $dataJson;
    $entry['updated_at'] = $now;
    $db->update_query('af_kb_entries', [
        'meta_json' => $db->escape_string($metaJson),
        'data_json' => $db->escape_string($dataJson),
        'updated_at' => $now,
    ], 'id=' . (int)$entry['id']);
    if (is_object($cache)) $cache->delete('af_kb_entry_data_' . (int)$entry['id']);
    return true;
}

/** Persistently release expired reservations; safe to invoke from a MyBB task. */
function af_kb_cleanup_expired_reservations(int $now = 0): int
{
    global $db;
    if (!is_object($db)) return 0;
    $now = $now > 0 ? $now : TIME_NOW;
    $released = 0;
    $query = $db->simple_select('af_kb_entries', '*', "type='character' AND active=1");
    while ($entry = $db->fetch_array($query)) {
        if (af_kb_release_expired_character_reservation($entry, $now)) $released++;
    }
    return $released;
}

function af_kb_handle_character_status_save(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_edit()) {
        error_no_permission();
    }
    if (strtoupper((string)$mybb->request_method) !== 'POST') {
        error_no_permission();
    }
    verify_post_check($mybb->get_input('my_post_key'));

    $entryId = (int)$mybb->get_input('entry_id', MyBB::INPUT_INT);
    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    $key = trim((string)$mybb->get_input('key'));
    if ($entryId <= 0 || $type !== 'character' || $key === '') {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $entry = $db->fetch_array($db->simple_select(
        'af_kb_entries',
        '*',
        'id=' . $entryId . " AND type='character' AND `key`='" . $db->escape_string($key) . "'",
        ['limit' => 1]
    ));
    if (!$entry) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $character = af_kb_extract_character_contract($entry);
    $profile = (array)($character['profile'] ?? []);
    $characterContractMeta = (array)($character['meta'] ?? []);
    if (trim((string)($profile['category'] ?? '')) !== 'canons'
        || trim((string)($characterContractMeta['mechanic'] ?? '')) !== 'arpg') {
        error_no_permission();
    }

    $status = strtolower(trim((string)$mybb->get_input('character_status')));
    if (!in_array($status, ['free', 'reserved', 'application', 'occupied'], true)) {
        error('Некорректный статус.');
    }

    $ownerUid = max(0, (int)$mybb->get_input('owner_uid', MyBB::INPUT_INT));
    $reservedByUid = max(0, (int)$mybb->get_input('reserved_by_uid', MyBB::INPUT_INT));
    $reservedByName = trim((string)$mybb->get_input('reserved_by_name'));
    $linkUrl = '';
    if ($status === 'occupied' && $ownerUid <= 0) {
        error('Для статуса "Занят" требуется UID владельца.');
    }
    if ($ownerUid > 0 && !(int)$db->fetch_field($db->simple_select('users', 'uid', 'uid=' . $ownerUid, ['limit' => 1]), 'uid')) {
        error('Владелец с таким UID не найден.');
    }
    if ($status === 'occupied') {
        $linkUrl = 'member.php?action=profile&uid=' . $ownerUid;
    }
    $holdUntil = trim((string)$mybb->get_input('reserved_until'));
    if ($status === 'reserved' && $holdUntil === '') {
        $holdUntil = (string)(TIME_NOW + af_kb_character_reservation_duration());
    }
    if ($status === 'reserved' && af_kb_parse_hold_until_timestamp($holdUntil) <= TIME_NOW) {
        error('Дата брони должна быть в будущем.');
    }
    if ($status === 'reserved' && $reservedByUid <= 0 && $reservedByName === '') {
        error('Укажите UID или никнейм гостя.');
    }
    if ($reservedByUid > 0 && !(int)$db->fetch_field($db->simple_select('users', 'uid', 'uid=' . $reservedByUid, ['limit' => 1]), 'uid')) {
        error('Пользователь с таким UID не найден.');
    }
    if ($status !== 'reserved') {
        $holdUntil = '';
        $reservedByUid = 0;
        $reservedByName = '';
    }

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!is_array($meta)) {
        $meta = [];
    }
    // Use the same effective contract source as rendering (including data_json fallback).
    $rules = kb_parse_rules($entry);
    if (!is_array($rules)) $rules = [];
    $characterMeta = isset($rules['character_meta']) && is_array($rules['character_meta']) ? (array)$rules['character_meta'] : [];
    $previousAvailability = (array)($characterMeta['availability'] ?? []);
    $releaseMode = strtolower(trim((string)$mybb->get_input('release_mode')));
    if ($status === 'free') {
        $activeTid = (int)($characterMeta['active_application_tid'] ?? 0);
        if ($activeTid > 0 && function_exists('af_cwf_upsert_row')) {
            af_cwf_upsert_row($activeTid, ['state' => defined('AF_CWF_STATE_ARCHIVED') ? AF_CWF_STATE_ARCHIVED : 'archived']);
        }
        if ($releaseMode === 'restore') {
            $baseline = (array)($characterMeta['canon_baseline'] ?? []);
            if (empty($baseline)) error('BASELINE MISSING / MANUAL RECOVERY REQUIRED');
            foreach (['character_profile', 'character_abilities', 'character_links'] as $field) {
                if (array_key_exists($field, $baseline)) $rules[$field] = $baseline[$field];
            }
        }
        $characterMeta['active_application_tid'] = 0;
        $history = is_array($characterMeta['role_history'] ?? null) ? $characterMeta['role_history'] : [];
        foreach ($history as &$event) {
            if (is_array($event) && (int)($event['tid'] ?? 0) === $activeTid) {
                $event['status'] = 'archived';
                $event['archived_at'] = TIME_NOW;
            }
        }
        unset($event);
        $characterMeta['role_history'] = $history;
    }
    if ($status !== 'occupied') {
        $ownerUid = 0;
        $linkUrl = '';
    }
    $sameActiveReservation = $status === 'reserved'
        && strtolower(trim((string)($previousAvailability['status'] ?? ''))) === 'reserved'
        && (int)($previousAvailability['reserved_by_uid'] ?? 0) === $reservedByUid
        && trim((string)($previousAvailability['reserved_by_name'] ?? '')) === ($reservedByUid > 0 ? '' : $reservedByName);
    $characterMeta['availability'] = [
        'status' => $status,
        'owner_uid' => $ownerUid,
        'link_url' => $linkUrl,
        'reserved_by_uid' => $reservedByUid,
        'reserved_by_name' => $reservedByUid > 0 ? '' : $reservedByName,
        'reserved_until' => $holdUntil,
        'reservation_extended' => $sameActiveReservation && !empty($previousAvailability['reservation_extended']) ? 1 : 0,
        'updated_at' => TIME_NOW,
        'updated_by' => (int)($mybb->user['uid'] ?? 0),
    ];
    $rules['character_meta'] = $characterMeta;
    $meta['rules'] = $rules;

    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($metaJson === false || $metaJson === '') {
        error('Не удалось сохранить статус.');
    }

    $dataJson = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $payload = ['meta_json' => $db->escape_string($metaJson)];
    if (is_string($dataJson) && $dataJson !== '') {
        $payload['data_json'] = $db->escape_string($dataJson);
    }
    $db->update_query('af_kb_entries', $payload, 'id=' . (int)$entry['id']);
    redirect('misc.php?action=kb&type=character&key=' . rawurlencode($key), 'Статус персонажа обновлён.');
}

function af_kb_handle_view(): void
{
    global $mybb, $db, $lang, $headerinclude, $header, $footer, $theme, $templates;

    if (!af_kb_can_view()) {
        error($lang->af_kb_no_access ?? 'No access.');
    }

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    $key = trim((string)$mybb->get_input('key'));
    $query = trim((string)$mybb->get_input('q'));
    $catKey = trim((string)$mybb->get_input('cat'));
    $isAjax = (int)$mybb->get_input('ajax', MyBB::INPUT_INT) === 1;

    if ($type === '') {
        if (function_exists('add_breadcrumb')) {
            add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
        }

        $activeMechanicKey = af_kb_get_catalog_active_mechanic_key();
        $typesWhere = af_kb_catalog_type_visibility_where() . " AND type NOT IN ('" . $db->escape_string(AF_KB_TYPE_RACE_VARIANT) . "','" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "')";
        // Keep the Character type operational and directly addressable while
        // removing only its category card from the ordinary public catalog.
        if (!af_kb_can_edit()) {
            $typesWhere .= " AND COALESCE(NULLIF(type_key,''),type)<>'character'";
        }
        $mechanicFilter = af_kb_sql_mechanic_filter('mechanic_key', $activeMechanicKey);
        $typesWhere .= " AND ({$mechanicFilter} OR type='character' OR type_key='character')";
        if ($query !== '') {
            $safeQuery = $db->escape_string($query);
            $typesWhere .= " AND (title_ru LIKE '%{$safeQuery}%' OR title_en LIKE '%{$safeQuery}%')";
        }

        $page = max(1, (int)$mybb->get_input('page', MyBB::INPUT_INT));
        $perpage = AF_KB_PERPAGE;
        $total = (int)$db->fetch_field(
            $db->simple_select('af_kb_types', 'COUNT(*) AS cnt', $typesWhere),
            'cnt'
        );
        $start = ($page - 1) * $perpage;

        $types = [];
        $seenTypes = [];
        $q = $db->simple_select(
            'af_kb_types',
            '*',
            $typesWhere,
            [
                'order_by' => 'sortorder, type',
                'order_dir' => 'ASC',
                'limit' => $perpage,
                'limit_start' => $start,
            ]
        );
        while ($row = $db->fetch_array($q)) {
            $rowType = (string)($row['type_key'] ?? '');
            if ($rowType === '') {
                $rowType = (string)($row['type'] ?? '');
            }
            if ($rowType === '' || isset($seenTypes[$rowType])) {
                continue;
            }
            $rowMechanic = af_kb_get_type_mechanic_key($row);
            if (!af_kb_can_edit() && af_kb_is_internal_service_type($rowType, $rowMechanic)) {
                continue;
            }
            $row['type'] = $rowType;
            $seenTypes[$rowType] = true;
            $types[] = $row;
        }

        $rows = '';
        foreach ($types as $row) {
            $title = af_kb_pick_text($row, 'title');
            if ($title === '') {
                $title = $row['type'];
            }
            $desc = af_kb_pick_text($row, 'short');
            if ($desc === '') {
                $desc = af_kb_pick_text($row, 'description');
            }
            $iconHtml = af_kb_build_icon_html($row['icon_url'] ?? '', $row['icon_class'] ?? '');
            $iconWrap = $iconHtml !== '' ? '<span class="af-kb-icon">' . $iconHtml . '</span>' : '';
            $bgStyle = af_kb_build_bg_style($row['bg_tab_url'] ?? '');
            $styleAttr = $bgStyle !== '' ? ' style="' . $bgStyle . '"' : '';
            $bgClass = $bgStyle !== '' ? ' af-kb-tab--with-bg' : '';
            $descriptionHtml = trim($desc) !== ''
                ? '<span class="af-kb-tab-desc">' . af_kb_parse_message($desc) . '</span>'
                : '';
            $rows .= '<a class="af-kb-tab af-kb-category-card'.$bgClass.'"'.$styleAttr.' href="misc.php?action=kb&type='.htmlspecialchars_uni($row['type']).'">'
                . '<span class="af-kb-tab-content">'.$iconWrap
                . '<span class="af-kb-tab-title">'.htmlspecialchars_uni($title).'</span>'
                . $descriptionHtml
                . '</span>'
                . '<span class="af-kb-tab-footer"><span class="af-kb-tab-footer__label"><i class="fa-regular fa-file-lines" aria-hidden="true"></i>'.htmlspecialchars_uni($lang->af_kb_catalog_articles ?? 'Статьи').'</span><span class="af-kb-tab-footer__arrow" aria-hidden="true">&#8594;</span></span>'
                . '</a>';
        }

        $paginationUrl = 'misc.php?action=kb';
        if ($query !== '') {
            $paginationUrl .= '&q=' . urlencode($query);
        }
        $kb_pagination = $total > $perpage && function_exists('multipage')
            ? multipage($total, $perpage, $page, $paginationUrl)
            : '';

        $kb_page_title = $lang->af_kb_catalog_title ?? 'Knowledge Base';
        $kb_types_rows = $rows;
        $kb_query = htmlspecialchars_uni($query);
        $kb_back_link = af_kb_back_link_html(af_kb_url(), ['kb']);
        $kb_can_edit = af_kb_can_edit() ? '1' : '0';
        $kb_create_link = af_kb_can_manage_types()
            ? '<a class="af-kb-btn af-kb-btn--create af-kb-btn-create" href="misc.php?action=kb_type_edit"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>'.htmlspecialchars_uni($lang->af_kb_type_create ?? 'Create category').'</span></a>'
            : '';
        $kb_mechanics_link = af_kb_can_edit()
            ? '<a class="af-kb-btn" href="kb.php?type=arpg_mechanics"><i class="fa-solid fa-book-open" aria-hidden="true"></i><span>ARPG Mechanics</span></a>'
            : '';
        $kb_help_link = af_kb_can_edit()
            ? '<a class="af-kb-help-link" href="misc.php?action=kb_help" title="'.htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help').'"><i class="fa-regular fa-circle-question"></i></a>'
            : '';
        $kb_management_menu = af_kb_character_actions_menu($kb_create_link, 'af-kb-catalog-menu');
        if ($kb_management_menu !== '' && af_kb_frontend_asset_allowed('page_runtime')) $kb_management_menu .= af_kb_character_detail_menu_script();
        $kb_page_bg = '';
        $kb_body_style = '';
        $af_kb_content = '';
        eval("\$af_kb_content = \"" . af_kb_get_template('knowledgebase_catalog') . "\";");
        eval("\$page = \"" . af_kb_get_template('knowledgebase_page') . "\";");
        output_page($page);
        exit;
    }

    $typeRow = af_kb_find_type_row($type);
    if (!$typeRow || (!af_kb_can_edit() && !af_kb_catalog_type_is_public($typeRow))) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    if ($key === '' && $type === 'arpg_ability' && af_kb_catalog_type_is_public($typeRow)
        && !($mybb->get_input('manage') === '1' && af_kb_can_edit())) {
        af_kb_render_ability_catalog();
    }

    if ($key === '') {
        $escapedType = $db->escape_string($type);
        $where = "e.type='{$escapedType}'";
        if ($type === AF_KB_COMPETENCY_TYPE && !af_kb_can_edit()) {
            $categories = af_kb_cat_get_flat($type);
            $activeIds = array_filter(array_keys($categories), static fn(int $id): bool => af_kb_competency_category_active($id, $categories));
            $where .= ' AND EXISTS (SELECT 1 FROM '.TABLE_PREFIX.'af_kb_entry_categories pc'
                .' WHERE pc.entry_id=e.id AND pc.is_primary=1 AND pc.cat_id IN ('.implode(',', $activeIds ?: [0]).'))';
        }
        if ($type === 'arpg_element' && af_kb_arpg_element_lookup('air')) $where .= " AND e.`key`<>'wind'";
        if (!af_kb_can_edit()) {
            $where .= " AND e.active=1";
        }
        if ($query !== '') {
            $safeQuery = $db->escape_string($query);
            $where .= " AND (e.title_ru LIKE '%{$safeQuery}%' OR e.title_en LIKE '%{$safeQuery}%')";
        }

        $isCharacterList = $type === 'character';
        $characterOptionSets = [];
        $characterFilters = [];
        if ($isCharacterList) {
            $requestedOrigin = trim((string)$mybb->get_input('origin'));
            $characterOptionSets = [
                'gender' => af_kb_character_filter_options('gender', af_kb_is_ru()),
                'origin' => af_kb_character_filter_options('origin', af_kb_is_ru()),
                'variant' => af_kb_character_filter_options('variant', af_kb_is_ru(), $requestedOrigin),
                'element' => af_kb_character_filter_options('element', af_kb_is_ru()),
                'archetype' => af_kb_character_filter_options('archetype', af_kb_is_ru()),
                'faction' => af_kb_character_filter_options('faction', af_kb_is_ru()),
                'age' => af_kb_character_filter_options('age', af_kb_is_ru()),
            ];
            $characterFilters = af_kb_character_normalize_filters([
                'kind' => $mybb->get_input('kind'),
                'gender' => $mybb->get_input('gender'),
                'origin' => $mybb->get_input('origin'),
                'variant' => $mybb->get_input('variant'),
                'element' => $mybb->get_input('element'),
                'archetype' => $mybb->get_input('archetype'),
                'faction' => $mybb->get_input('faction'),
                'age' => $mybb->get_input('age'),
            ], $characterOptionSets);
        }

        $catFilterIds = [];
        $catTopTabsHtml = '';
        $catSidebarTreeHtml = '';
        $currentCatId = 0;
        // Character uses its contract-backed filters, not the generic category tree.
        // The latter is the source of the unrelated seeded "Roles" filter.
        if (af_kb_categories_enabled() && !$isCharacterList) {
            $onlyActiveCats = !af_kb_can_edit();
            $catFlat = af_kb_cat_get_flat($type, $onlyActiveCats);
            $catTreeNodes = af_kb_cat_get_tree($type, $onlyActiveCats);
            $catTopTabsHtml = af_kb_render_category_top_tabs_html($catTreeNodes, $type, $catKey);

            $sidebarNodes = $catTreeNodes;
            if ($catKey !== '') {
                $currentCat = null;
                foreach ($catFlat as $flatRow) {
                    if ((string)($flatRow['key'] ?? '') === $catKey) {
                        $currentCat = $flatRow;
                        break;
                    }
                }

                if ($currentCat) {
                    $currentCatId = (int)$currentCat['cat_id'];
                    $catFilterIds = af_kb_cat_collect_descendant_ids($currentCatId, $catFlat);

                    $parentId = (int)($currentCat['parent_id'] ?? 0);
                    $rootCatId = $parentId > 0 ? $parentId : $currentCatId;
                    if ($rootCatId > 0 && isset($catFlat[$rootCatId])) {
                        $rootNode = $catFlat[$rootCatId];
                        $rootNode['cat_id'] = $rootCatId;
                        $rootNode['parent_id'] = (int)($rootNode['parent_id'] ?? 0);
                        $rootNode['children'] = [];
                        foreach ($catFlat as $flatCatId => $flatCat) {
                            if ((int)($flatCat['parent_id'] ?? 0) === $rootCatId) {
                                $flatCat['cat_id'] = (int)$flatCatId;
                                $flatCat['parent_id'] = (int)($flatCat['parent_id'] ?? 0);
                                $flatCat['children'] = [];
                                $rootNode['children'][] = $flatCat;
                            }
                        }
                        if (!empty($rootNode['children'])) {
                            $sidebarNodes = [$rootNode];
                        }
                    }
                }
            }

            $sidebarBody = af_kb_render_category_tree_html($sidebarNodes, $type, $catKey);
            if ($sidebarBody !== '') {
                $catSidebarTreeHtml = '<ul class="af-kb-cat-tree">' . $sidebarBody . '</ul>';
            }
        }

        if (!empty($catFilterIds)) {
            $where .= ' AND ec.cat_id IN (' . implode(',', array_map('intval', $catFilterIds)) . ')';
        }

        $page = max(1, (int)$mybb->get_input('page', MyBB::INPUT_INT));
        $perpage = AF_KB_PERPAGE;
        $start = ($page - 1) * $perpage;

        $entries = [];
        $join = !empty($catFilterIds) ? ' LEFT JOIN ' . TABLE_PREFIX . 'af_kb_entry_categories ec ON ec.entry_id=e.id ' : '';
        $hasCharacterFilters = $isCharacterList && count(array_filter($characterFilters, static fn($value): bool => $value !== '')) > 0;
        // Match the result count to the same visibility checks as the visible cards.
        // Legacy visibility may be in several JSON sources, so count in the existing
        // row pass when SQL alone cannot give an authorized total.
        $canEditCatalog = af_kb_can_edit();
        $countVisibleCharacters = $isCharacterList && (!$canEditCatalog || $hasCharacterFilters);
        $visibleCount = 0;
        $limit = $countVisibleCharacters ? '' : ' LIMIT ' . $start . ',' . $perpage;
        $sql = 'SELECT DISTINCT e.* FROM ' . TABLE_PREFIX . 'af_kb_entries e' . $join . ' WHERE ' . $where . ' ORDER BY e.sortorder ASC, e.title_ru ASC, e.title_en ASC' . $limit;
        $q = $db->write_query($sql);
        while ($row = $db->fetch_array($q)) {
            if (!af_kb_entry_visible_in_context($row, $query !== '' ? 'search' : 'catalog', $canEditCatalog)) {
                continue;
            }
            if ($hasCharacterFilters && !af_kb_character_matches_filters($row, $characterFilters)) {
                continue;
            }
            if ($countVisibleCharacters) {
                $position = $visibleCount++;
                if ($position < $start || $position >= $start + $perpage) continue;
            }
            $entries[] = $row;
        }
        if ($countVisibleCharacters) {
            $total = $visibleCount;
        } else {
            $totalRow = $db->fetch_array($db->write_query('SELECT COUNT(DISTINCT e.id) AS cnt FROM ' . TABLE_PREFIX . 'af_kb_entries e' . $join . ' WHERE ' . $where));
            $total = (int)($totalRow['cnt'] ?? 0);
        }

        $typeTitle = $type;
        $typeDesc = '';
        if ($typeRow) {
            $typeTitle = af_kb_pick_text($typeRow, 'title') ?: $type;
            $typeDesc = af_kb_pick_text($typeRow, 'description');
        }

        $rows = '';
        foreach ($entries as $row) {
            $rows .= af_kb_catalog_entry_card($row, (array)$typeRow);
        }
        if ($rows === '' && !$isCharacterList) {
            $rows = '<div class="af-kb-empty">' . ($total === 0 ? 'Персонажи пока не добавлены.' : 'По выбранным фильтрам персонажи не найдены.') . '</div>';
        }

        if (function_exists('add_breadcrumb')) {
            add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
            add_breadcrumb($typeTitle, 'misc.php?action=kb&type=' . urlencode($type));
        }

        $typeIconHtml = $typeRow ? af_kb_build_icon_html($typeRow['icon_url'] ?? '', $typeRow['icon_class'] ?? '') : '';
        $kb_type_icon = $typeIconHtml !== '' ? '<span class="af-kb-icon">' . $typeIconHtml . '</span>' : '';
        $kb_page_title = htmlspecialchars_uni($typeTitle);
        if ($isCharacterList) {
            require_once dirname(__DIR__, 2) . '/presentation/character-catalog/catalog.php';
            $kb_page_title = htmlspecialchars_uni(af_character_catalog_text('characters'));
        }
        $kb_type_title = htmlspecialchars_uni($typeTitle);
        $kb_type_heading = '<h1>' . $kb_type_icon . $kb_type_title . '</h1>';
        $kb_type_description = af_kb_parse_message($typeDesc);
        $kb_type_value = htmlspecialchars_uni($type);
        $kb_query = htmlspecialchars_uni($query);
        $kb_entries_rows = $rows;
        $kb_entries_style = '';
        $kb_entries_class = '';
        $kb_categories_tree = $catTopTabsHtml ?? '';
        $kb_categories_tree_sidebar = $catSidebarTreeHtml;
        if ($type === 'arpg_ability' && $mybb->get_input('manage') === '1') {
            $kb_categories_tree = str_replace('&cat=', '&manage=1&cat=', $kb_categories_tree);
            $kb_categories_tree_sidebar = str_replace('&cat=', '&manage=1&cat=', $kb_categories_tree_sidebar);
        }
        $kb_categories_enabled = af_kb_categories_enabled() ? '1' : '0';
        $uiPositionRaw = (string)af_kb_get_setting('af_kb_categories_ui_position', af_kb_get_setting('af_kb_categories_ui', 'sidebar'));
        $kb_ui_position = $uiPositionRaw === 'top' ? 'top' : 'sidebar';

        $has_sidebar_tree = $kb_categories_tree_sidebar !== '';
        $has_top_tree = $kb_categories_tree !== '';
        $sidebar_enabled = $kb_ui_position === 'sidebar' && $has_sidebar_tree;
        $top_enabled = $kb_ui_position === 'top' && $has_top_tree;
        $kb_layout_class = 'af-kb-layout--full';
        if ($sidebar_enabled) {
            $kb_layout_class = 'af-kb-layout--sidebar';
        } elseif ($top_enabled) {
            $kb_layout_class = 'af-kb-layout--top';
        }
        $kb_sidebar_html = $sidebar_enabled ? '<aside class="af-kb-sidebar">' . $kb_categories_tree_sidebar . '</aside>' : '';
        $kb_topcats_html = $top_enabled ? '<div class="af-kb-topcats">' . $kb_categories_tree . '</div>' : '';
        if ($isCharacterList) {
            [$characterScript, $characterRoute] = af_kb_character_catalog_route();
            $paginationUrl = $characterScript . '?' . http_build_query($characterRoute);
        } else {
            $paginationUrl = 'misc.php?action=kb&type=' . urlencode($type);
        }
        $kb_category_search_extra = '';
        if ($type === 'arpg_ability' && $mybb->get_input('manage') === '1') {
            $paginationUrl .= '&manage=1';
            $kb_category_search_extra = '<input type="hidden" name="manage" value="1" />';
        }
        if ($query !== '') {
            $paginationUrl .= '&q=' . urlencode($query);
        }
        if ($catKey !== '') {
            $paginationUrl .= '&cat=' . urlencode($catKey);
        }
        if ($isCharacterList) {
            foreach (['kind', 'gender', 'origin', 'variant', 'element', 'archetype', 'faction', 'age'] as $filterName) {
                $filterValue = (string)($characterFilters[$filterName] ?? '');
                if ($filterValue === '') {
                    continue;
                }
                if ($filterName === 'kind') {
                    $filterValue = $filterValue === 'canons' ? 'canon' : 'original';
                }
                $paginationUrl .= '&' . $filterName . '=' . urlencode($filterValue);
            }
        }
        $kb_pagination = $total > $perpage && function_exists('multipage')
            ? multipage($total, $perpage, $page, $paginationUrl)
            : '';
        if ($isCharacterList) {
            $filtered = $hasCharacterFilters || $query !== '';
            $characterResults = af_character_catalog_render_results('kb', [
                'cardsHtml' => $entries ? $rows : '', 'count' => $total, 'paginationHtml' => $kb_pagination,
                'empty' => $filtered
                    ? af_character_catalog_text('no_matches')
                    : af_character_catalog_text('no_characters'),
            ]);
            if ($isAjax) {
                echo $characterResults;
                exit;
            }
        }
        $kb_can_edit = af_kb_can_edit() ? '1' : '0';
        $actions = [];
        $actions[] = af_kb_back_link_html(af_kb_url(), ['kb']);
        if (af_kb_can_edit()) {
            $actions[] = '<a class="af-kb-btn af-kb-btn--create af-kb-btn-create" href="misc.php?action=kb_edit&type='.htmlspecialchars_uni($type).'"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>'.htmlspecialchars_uni($lang->af_kb_create ?? 'Create').'</span></a>';
        }
        if ($type === AF_KB_TYPE_RACE) {
            $actions[] = '<a class="af-kb-btn" href="misc.php?action=kb&type=' . htmlspecialchars_uni(AF_KB_TYPE_RACE_VARIANT) . '"><i class="fa-solid fa-shapes" aria-hidden="true"></i><span>Разновидности рас</span></a>';
        } elseif ($type === AF_KB_TYPE_RACE_VARIANT) {
            $actions[] = '<a class="af-kb-btn" href="misc.php?action=kb&type=' . htmlspecialchars_uni(AF_KB_TYPE_RACE) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>К расам</span></a>';
        } elseif ($type === AF_KB_TYPE_ORIGIN) {
            $actions[] = '<a class="af-kb-btn" href="misc.php?action=kb&type=' . htmlspecialchars_uni(AF_KB_TYPE_ORIGIN_VARIANT) . '"><i class="fa-solid fa-shapes" aria-hidden="true"></i><span>Разновидности происхождений</span></a>';
        } elseif ($type === AF_KB_TYPE_ORIGIN_VARIANT) {
            $actions[] = '<a class="af-kb-btn" href="misc.php?action=kb&type=' . htmlspecialchars_uni(AF_KB_TYPE_ORIGIN) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>К происхождениям</span></a>';
        }
        if (af_kb_cat_can_manage() && af_kb_categories_enabled()) {
            $actions[] = '<a class="af-kb-btn" href="misc.php?action=kb_manage_categories&type=' . htmlspecialchars_uni($type) . '"><i class="fa-solid fa-folder-tree" aria-hidden="true"></i><span>Manage categories</span></a>';
        }
        if (af_kb_can_manage_types()) {
            $actions[] = '<a class="af-kb-btn af-kb-btn--edit af-kb-btn-edit" href="misc.php?action=kb_type_edit&type='.htmlspecialchars_uni($type).'"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>'.htmlspecialchars_uni($lang->af_kb_type_edit ?? 'Edit category').'</span></a>';
            $confirm = htmlspecialchars_uni($lang->af_kb_type_delete_confirm ?? 'Delete category?');
            $actions[] = '<a class="af-kb-btn af-kb-btn--delete af-kb-btn-delete" href="misc.php?action=kb_type_delete&type='.htmlspecialchars_uni($type).'&my_post_key='.htmlspecialchars_uni($mybb->post_code).'" onclick="return confirm(\''.$confirm.'\');"><i class="fa-regular fa-trash-can" aria-hidden="true"></i><span>'.htmlspecialchars_uni($lang->af_kb_type_delete ?? 'Delete category').'</span></a>';
        }
        $kb_help_link = af_kb_can_edit()
            ? '<a class="af-kb-help-link" href="misc.php?action=kb_help" title="'.htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help').'"><i class="fa-regular fa-circle-question"></i></a>'
            : '';
        $catalogBack = array_shift($actions);
        $managementActions = [];
        $navigationActions = [];
        foreach ($actions as $actionHtml) {
            if (strpos($actionHtml, 'action=kb_edit') !== false || strpos($actionHtml, 'action=kb_type_') !== false || strpos($actionHtml, 'action=kb_manage_categories') !== false) {
                $managementActions[] = $actionHtml;
            } else {
                $navigationActions[] = $actionHtml;
            }
        }
        $catalogMenu = af_kb_character_actions_menu(implode('', $managementActions), 'af-kb-category-menu');
        $kb_type_actions = $catalogBack . implode('', $navigationActions) . $catalogMenu;
        if ($catalogMenu !== '' && af_kb_frontend_asset_allowed('page_runtime')) $kb_type_actions .= af_kb_character_detail_menu_script();
        $kb_page_bg = '';
        $kb_body_style = af_kb_build_body_bg_style($typeRow ? ($typeRow['bg_url'] ?? '') : '');
        if ($isCharacterList) {
            af_character_catalog_assets();
            $af_kb_content = af_character_catalog_render('kb',
                af_kb_character_catalog_model($characterFilters, $characterOptionSets, $query) + [
                    'title' => af_character_catalog_text('characters'),
                    'actionsHtml' => '<div class="af-kb-actions">' . $kb_type_actions . $kb_help_link . '</div>',
                    'resultsHtml' => $characterResults, 'count' => $total,
                ]);
        } else {
            $af_kb_content = '';
            eval("\$af_kb_content = \"" . af_kb_get_template('knowledgebase_list') . "\";");
        }
        eval("\$page = \"" . af_kb_get_template('knowledgebase_page') . "\";");
        output_page($page);
        exit;
    }

    $escapedType = $db->escape_string($type);
    $escapedKey = $db->escape_string($key);
    $where = "type='{$escapedType}' AND `key`='{$escapedKey}'";
    if (!af_kb_can_edit()) {
        $where .= " AND active=1";
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', $where, ['limit' => 1]));
    if (!$entry) {
        error($lang->af_kb_not_found ?? 'Not found');
    }
    if (!af_kb_http_entry_visible($entry, 'catalog', af_kb_can_edit(), $typeRow)) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $typeTitle = af_kb_pick_text($typeRow, 'title') ?: $type;

    $entryLocalized = kb_entry_localize($entry);
    $title = $entryLocalized['title'];
    if ($title === '') {
        $title = $entry['key'];
    }

    $short = af_kb_parse_message($entryLocalized['short']);
    $isRu = af_kb_is_ru();
    $body = $type === 'character'
        ? af_kb_render_character_entry($entry, $typeRow, $isRu)
        : af_kb_render_entry_ui($entry, $typeRow, $isRu);
    if ($body === '') {
        $body = af_kb_parse_message($entryLocalized['body']);
    }

    if (function_exists('add_breadcrumb')) {
        add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
        add_breadcrumb($typeTitle, 'misc.php?action=kb&type=' . urlencode($type));
        add_breadcrumb($title, 'misc.php?action=kb&type=' . urlencode($type) . '&key=' . urlencode($key));
    }

    $blocks = [];
    $bq = $db->simple_select('af_kb_blocks', '*', 'entry_id='.(int)$entry['id'], ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($bq)) {
        if (!$row['active'] && !af_kb_can_edit()) {
            continue;
        }
        $blocks[] = $row;
    }

    $kb_blocks = '';
    foreach ($blocks as $block) {
        if (af_kb_is_technical_block($block)) {
            continue;
        }
        $blockIconHtml = af_kb_build_icon_html($block['icon_url'] ?? '', $block['icon_class'] ?? '');
        $block_icon = $blockIconHtml !== '' ? '<span class="af-kb-icon">' . $blockIconHtml . '</span>' : '';
        $block_title = htmlspecialchars_uni(af_kb_pick_text($block, 'title'));
        $block_content = af_kb_parse_message(af_kb_pick_text($block, 'content'));
        $block_data_table = '';
        $blockData = af_kb_decode_json((string)($block['data_json'] ?? '{}'));
        if ($type === 'theme' && (string)($block['block_key'] ?? '') === 'knowledges') {
            $timeline = [];
            $progression = isset($blockData['progression']) && is_array($blockData['progression']) ? $blockData['progression'] : [];
            foreach ($progression as $step) {
                if (!is_array($step)) { continue; }
                $lvl = (int)($step['level'] ?? 0);
                $stepTitle = (string)($step['title_ru'] ?? $step['title_en'] ?? '');
                $timeline[] = '<li><strong>Lv ' . $lvl . '</strong> ' . htmlspecialchars_uni($stepTitle) . '</li>';
            }
            if ($timeline) {
                $block_data_table = '<ul class="af-kb-timeline">' . implode('', $timeline) . '</ul>';
            }
        }
        if ((string)($block['block_key'] ?? '') === 'bonus' && isset($blockData['effects']) && is_array($blockData['effects'])) {
            $cards = [];
            foreach ($blockData['effects'] as $effect) {
                if (!is_array($effect)) { continue; }
                $cards[] = '<li>' . htmlspecialchars_uni((string)($effect['op'] ?? 'effect')) . ': ' . htmlspecialchars_uni((string)($effect['value'] ?? '')) . '</li>';
            }
            if ($cards) {
                $block_data_table .= '<ul class="af-kb-bonus-list">' . implode('', $cards) . '</ul>';
            }
        }
        eval("\$kb_blocks .= \"" . af_kb_get_template('knowledgebase_blocks_item') . "\";");
    }

    $relations = [];
    $rq = $db->simple_select('af_kb_relations', '*', "from_type='{$escapedType}' AND from_key='{$escapedKey}'", ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($rq)) {
        $relations[] = $row;
    }

    $grouped = [];
    foreach ($relations as $rel) {
        $grouped[$rel['rel_type']][] = $rel;
    }

    $kb_relations = '';
    foreach ($grouped as $relType => $items) {
        $kb_rel_items = '';
        foreach ($items as $rel) {
            $toTitle = $rel['to_key'];
            $rel_icon = '';
            $target = $db->fetch_array(
                $db->simple_select(
                    'af_kb_entries',
                    '*',
                    "type='".$db->escape_string($rel['to_type'])."' AND `key`='".$db->escape_string($rel['to_key'])."'",
                    ['limit' => 1]
                )
            );
            if (!af_kb_can_edit() && (!$target || !af_kb_http_entry_visible($target, 'catalog', false))) continue;
            if ($target) {
                $toTitle = af_kb_pick_text($target, 'title');
                if ($toTitle === '') {
                    $toTitle = $target['key'];
                }
                $targetUi = af_kb_get_entry_ui($target);
                $relIconHtml = af_kb_build_icon_html($targetUi['icon_url'], $targetUi['icon_class']);
                if ($relIconHtml !== '') {
                    $rel_icon = '<span class="af-kb-icon">' . $relIconHtml . '</span>';
                }
            }
            $rel_to_type = htmlspecialchars_uni($rel['to_type']);
            $rel_to_key = htmlspecialchars_uni($rel['to_key']);
            $rel_title = htmlspecialchars_uni($toTitle);
            $rel_meta_details = '';
            if (af_kb_is_staff_viewer() && !empty($rel['meta_json'])) {
                $rel_meta_details = af_kb_render_tech_details(
                    $lang->af_kb_technical_data ?? 'Technical data',
                    $rel['meta_json']
                );
            }
            eval("\$kb_rel_items .= \"" . af_kb_get_template('knowledgebase_rel_item') . "\";");
        }
        $relTypeLabel = af_kb_relation_type_label((string)$relType, $isRu);
        $kb_relations .= '<div class="af-kb-rel-group' . ($relType === AF_KB_REL_ORIGIN_HAS_VARIANT ? ' af-kb-origin-variants' : '') . '"><h4 class="af-section-heading">'.htmlspecialchars_uni($relTypeLabel).'</h4><span class="af-section-separator" aria-hidden="true"></span><ul>'.$kb_rel_items.'</ul></div>';
    }

    $entryUi = af_kb_get_entry_ui($entry);
    $entryIconHtml = af_kb_build_icon_html($entryUi['icon_url'], $entryUi['icon_class']);
    if ($entryIconHtml === '' && $type !== 'character') {
        $entryIconHtml = af_kb_build_icon_html(
            (string)($typeRow['icon_url'] ?? ''),
            (string)($typeRow['icon_class'] ?? '')
        );
    }
    $kb_entry_icon = $entryIconHtml !== '' ? '<span class="af-kb-icon">' . $entryIconHtml . '</span>' : '';
    $kb_page_title = htmlspecialchars_uni($title);
    $kb_title = htmlspecialchars_uni($title);
    $kb_status_badge = '';
    $kb_status_link = '';
    $kb_character_status_button = '';
    $kb_character_status_modal = '';
    if ($type === 'character') {
        $characterContract = af_kb_extract_character_contract($entry);
        $characterProfile = (array)($characterContract['profile'] ?? []);
        $characterMeta = (array)($characterContract['meta'] ?? []);
        $isArpgCanon = trim((string)($characterProfile['category'] ?? '')) === 'canons'
            && trim((string)($characterMeta['mechanic'] ?? '')) === 'arpg';
        $availability = af_kb_get_character_availability_payload($entry);
        $kb_status_badge = af_kb_render_character_status_badge($availability, $isRu);
        $kb_status_link = af_kb_render_character_status_link($availability, $isRu, 'entry');
        if (af_kb_can_edit() && $isArpgCanon) {
            $storedStatus = (string)($availability['stored_status'] ?? 'free');
            $statusSaveUrl = 'misc.php';
            $kb_character_status_button = '<button type="button" class="af-kb-btn af-kb-btn--edit" data-af-kb-status-open="1"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Изменить статус</span></button>';
            $kb_character_status_modal = '<div class="af-kb-modal-backdrop af-kb-status-modal" data-af-kb-status-modal="1" style="display:none;">'
                . '<div class="af-kb-modal"><div class="af-kb-modal-header"><h3>Статус персонажа</h3><button type="button" class="af-kb-modal-close" data-af-kb-status-close="1">&times;</button></div>'
                . '<div class="af-kb-modal-body"><form method="post" action="' . htmlspecialchars_uni($statusSaveUrl) . '" class="af-kb-status-form" data-af-kb-status-form="1">'
                . '<input type="hidden" name="action" value="kb_character_status_save" />'
                . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '" />'
                . '<input type="hidden" name="entry_id" value="' . (int)$entry['id'] . '" />'
                . '<input type="hidden" name="type" value="character" />'
                . '<input type="hidden" name="key" value="' . htmlspecialchars_uni($key) . '" />'
                . '<label>Статус<select name="character_status" data-af-kb-status-select="1">'
                . '<option value="free"' . ($storedStatus === 'free' ? ' selected="selected"' : '') . '>Свободен</option>'
                . '<option value="application"' . ($storedStatus === 'application' ? ' selected="selected"' : '') . '>Анкета на рассмотрении</option>'
                . '<option value="occupied"' . ($storedStatus === 'occupied' ? ' selected="selected"' : '') . '>Занят</option>'
                . '<option value="reserved"' . ($storedStatus === 'reserved' ? ' selected="selected"' : '') . '>Придержан</option>'
                . '</select></label>'
                . '<label data-af-kb-status-release-wrap="1">При освобождении<select name="release_mode"><option value="keep">Оставить текущую версию</option><option value="restore">Восстановить исходный канон</option></select></label>'
                . '<div data-af-kb-status-reservation-wrap="1"><label>Придержан до<input type="date" name="reserved_until" value="' . htmlspecialchars_uni(date('Y-m-d', (int)($availability['hold_until_ts'] ?? 0) > TIME_NOW ? (int)$availability['hold_until_ts'] : TIME_NOW + af_kb_character_reservation_duration())) . '" /></label>'
                . '<label>UID пользователя<input type="number" min="0" name="reserved_by_uid" value="' . (int)($availability['reserved_by_uid'] ?? 0) . '" /></label>'
                . '<label>Никнейм гостя<input type="text" name="reserved_by_name" value="' . htmlspecialchars_uni((string)($availability['reserved_by_name'] ?? '')) . '" /></label></div>'
                . '<label data-af-kb-status-owner-wrap="1">UID владельца<input type="number" min="1" name="owner_uid" value="' . (int)($availability['owner_uid'] ?? 0) . '" data-af-kb-status-owner="1" /></label>'
                . '<div class="af-kb-status-form__actions"><button type="submit" class="af-kb-btn af-kb-btn--create">Сохранить</button></div>'
                . '</form></div></div></div>';
        }
    }
    $kb_short = '';
    $kb_entry_body = $body;
    $bannerUrl = af_kb_sanitize_url((string)($entry['banner_url'] ?? ''));
    $kb_type_title = htmlspecialchars_uni($typeTitle);
    $kb_type_value = htmlspecialchars_uni($type);
    $kb_query = htmlspecialchars_uni($query);
    $kb_entry_description_label = htmlspecialchars_uni($isRu ? 'Описание' : 'Description');
    $kb_entry_heading = '<h1>' . $kb_entry_icon . $kb_title . '</h1>';
    if ($type !== 'character') {
        $kb_entry_hero_image = $bannerUrl !== ''
            ? '<img class="af-kb-entry-hero__image" src="' . htmlspecialchars_uni($bannerUrl) . '" alt="" loading="eager" />'
            : '';
        $kb_entry_heading = '<div class="af-kb-entry-hero">'
            . $kb_entry_hero_image
            . '<div class="af-kb-entry-hero__content">'
            . '<div class="af-kb-entry-hero__category"><span>' . $kb_type_title . '</span></div>'
            . '<h1>' . $kb_entry_icon . '<span class="af-kb-entry-hero__title">' . $kb_title . '</span></h1>'
            . '<span class="af-kb-entry-hero__divider af-section-separator" aria-hidden="true"></span>'
            . '</div></div>';
    } else {
        $characterPic = af_kb_sanitize_url((string)($characterProfile['character_pic'] ?? ''));
        $kb_character_detail_class = $characterPic === '' ? ' af-ac-character-detail--no-portrait' : '';
        $characterElement = trim((string)($characterProfile['character_element'] ?? ''));
        $characterElementKey = $characterElement !== '' && af_is_addon_enabled('advancedelementtheme') && function_exists('af_elementtheme_resolve_key')
            ? af_elementtheme_resolve_key($characterElement)
            : '';
        $kb_character_element_attr = $characterElementKey !== ''
            ? ' data-element="' . htmlspecialchars_uni($characterElementKey) . '"'
            : '';
        $englishTitle = trim((string)($characterProfile['character_name'] ?? ''));
        if ($englishTitle === '') $englishTitle = trim((string)($characterProfile['character_name_ru'] ?? '')) ?: $title;
        $kb_title = htmlspecialchars_uni($englishTitle);
        $kb_page_title = $kb_title;
        $kb_character_element_chip = $characterElement !== ''
            ? '<span class="af-ac-character-hero__element">' . af_kb_render_character_element_value($characterElement, $isRu) . '</span>'
            : '';
        $kb_entry_heading = '<div class="af-ac-character-hero">'
            . '<div class="af-ac-character-hero__content">'
            . '<div class="af-ac-character-hero__identity"><div class="af-ac-character-hero__name">' . $kb_character_element_chip . '<h1 class="af-ac-character-hero__title"><span>' . $kb_title . '</span></h1></div>'
            . '<div class="af-ac-character-hero__badges">' . $kb_status_badge . $kb_status_link . '</div></div>'
            . '<span class="af-ac-character-hero__divider af-section-separator" aria-hidden="true"></span>'
            . '</div></div>';
    }
    $kb_can_edit = af_kb_can_edit() ? '1' : '0';
    $kb_back_link = af_kb_back_link_html(af_kb_url(['type' => $type]), ['kb']);
    $kb_edit_link = '';
    if (af_kb_can_edit()) {
        $editLabel = htmlspecialchars_uni($lang->af_kb_edit ?? 'Edit');
        $editContent = '<i class="fa-solid fa-pen" aria-hidden="true"></i><span>' . $editLabel . '</span>';
        $kb_edit_link = '<a class="af-kb-btn af-kb-btn--edit af-kb-btn-edit" href="misc.php?action=kb_edit&type='
            . htmlspecialchars_uni($type) . '&key=' . htmlspecialchars_uni($key) . '">' . $editContent . '</a>';
    }
    if (af_kb_can_edit() && $type === AF_KB_TYPE_ORIGIN) {
        $kb_edit_link .= ' <a class="af-kb-btn af-kb-btn--create" href="misc.php?action=kb_edit&amp;type=' . htmlspecialchars_uni(AF_KB_TYPE_ORIGIN_VARIANT)
            . '&amp;origin_parent_key=' . htmlspecialchars_uni($key) . '"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Добавить разновидность</span></a>';
    }
    $kb_delete_form = '';
    if (af_kb_can_edit()) {
        $deleteLabel = $lang->af_kb_delete_entry ?? 'Delete entry';
        $kb_delete_form = '<form class="af-kb-delete-form" method="post" action="misc.php?action=kb_edit&amp;type='
            . htmlspecialchars_uni($type) . '&amp;key=' . htmlspecialchars_uni($key) . '">'
            . '<input type="hidden" name="my_post_key" value="' . htmlspecialchars_uni($mybb->post_code) . '" />'
            . '<button type="submit" name="kb_delete" value="1" class="af-kb-btn af-kb-btn--delete af-kb-btn-delete"'
            . ' onclick="return confirm(\'' . htmlspecialchars_uni($lang->af_kb_delete_confirm ?? 'Delete entry?') . '\');">'
            . ($type !== 'character'
                ? '<i class="fa-regular fa-trash-can" aria-hidden="true"></i><span>' . htmlspecialchars_uni($deleteLabel) . '</span>'
                : '<i class="fa-solid fa-trash" aria-hidden="true"></i><span>' . htmlspecialchars_uni($deleteLabel) . '</span>')
            . '</button></form>';
    }
    $kb_help_link = af_kb_can_edit()
        ? '<a class="af-kb-help-link" href="misc.php?action=kb_help" title="'.htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help').'"><i class="fa-regular fa-circle-question"></i></a>'
        : '';
    $kb_meta_details = '';
    if (af_kb_is_staff_viewer()) {
        $metaDetails = af_kb_render_tech_details(
            'Meta JSON',
            (string)($entry['meta_json'] ?? ''),
            ($lang->af_kb_copy_json ?? 'Copy JSON'),
            false
        );
        $kb_meta_details = $metaDetails;

        if (af_kb_is_admin() && af_kb_can_edit() && (int)$mybb->get_input('debug_rules', MyBB::INPUT_INT) === 1) {
            $rules = af_kb_extract_rules_from_meta_json((string)($entry['meta_json'] ?? ''));
            $rulesJson = is_array($rules) ? json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '{}';
            if ($rulesJson === false || $rulesJson === '') {
                $rulesJson = '{}';
            }
            $kb_meta_details .= af_kb_render_tech_details(
                'Data JSON (debug)',
                $rulesJson,
                ($lang->af_kb_copy_json ?? 'Copy JSON'),
                false
            );
        }
    }
    $kb_tech_details = '';
    if (af_kb_is_staff_viewer()) {
        $kb_tech_details = af_kb_render_tech_note_details(
            ($isRu ? 'Техническое описание' : 'Technical description'),
            af_kb_pick_text($entry, 'tech'),
            false
        );
    }
    $technicalContent = $kb_tech_details . $kb_meta_details;
    $kb_technical_information = $technicalContent !== ''
        ? '<details class="af-kb-tech af-kb-technical-information"><summary><span>' . ($isRu ? 'Техническая информация' : 'Technical information') . '</span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="af-kb-technical-body">' . $technicalContent . '</div></details>'
        : '';
    $kb_management_menu = af_kb_character_actions_menu($kb_edit_link . $kb_delete_form, 'af-kb-entry-menu-' . (int)$entry['id']);
    if ($type !== 'character' && $kb_management_menu !== '' && af_kb_frontend_asset_allowed('page_runtime')) $kb_management_menu .= af_kb_character_detail_menu_script();
    $kb_page_bg = '';
    $bodyBgUrl = $entryUi['background_url'] ?: ($typeRow ? ($typeRow['bg_url'] ?? '') : '');
    $kb_body_style = af_kb_build_body_bg_style($bodyBgUrl);
    $af_kb_content = '';
    if ($type === 'character') {
        $characterMenu = af_kb_character_actions_menu($kb_edit_link . $kb_delete_form, 'af-ac-character-menu-' . (int)$entry['id']);
        $characterTools = '<div class="af-ac-character-detail__toolbar af-kb-entry-actions">' . $kb_back_link . $kb_character_status_button . $characterMenu . '</div>';
        $kb_entry_heading = str_replace('<span class="af-ac-character-hero__divider af-section-separator"', $characterTools . '<span class="af-ac-character-hero__divider af-section-separator"', $kb_entry_heading);
        if ($characterMenu !== '' && af_kb_frontend_asset_allowed('page_runtime')) $kb_entry_heading .= af_kb_character_detail_menu_script();
    }
    $viewTemplate = $type === 'character' ? 'knowledgebase_view_character' : 'knowledgebase_view';
    eval("\$af_kb_content = \"" . af_kb_get_template($viewTemplate) . "\";");

    if ($isAjax) {
        echo $af_kb_content;
        exit;
    }

    eval("\$page = \"" . af_kb_get_template('knowledgebase_page') . "\";");
    output_page($page);
    exit;
}

function af_kb_handle_edit(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_edit()) {
        error_no_permission();
    }

    $type = trim((string)$mybb->get_input('type'));
    $key = trim((string)$mybb->get_input('key'));

    $entry = null;
    if ($type !== '' && $key !== '') {
        $entry = $db->fetch_array(
            $db->simple_select(
                'af_kb_entries',
                '*',
                "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'",
                ['limit' => 1]
            )
        );
    }

    $errors = [];

    if ($mybb->request_method === 'post') {
        verify_post_check($mybb->get_input('my_post_key'));

        $type = trim((string)$mybb->get_input('type'));
        $key = trim((string)$mybb->get_input('key'));
        $mechanicKey = af_kb_get_type_mechanic_key($type);

        if ((int)$mybb->get_input('kb_delete', MyBB::INPUT_INT) === 1) {
            if (($entry['type'] ?? '') === AF_KB_TYPE_ORIGIN_VARIANT
                && af_kb_origin_variant_legacy_modifiers((array)af_kb_decode_json(af_kb_get_entry_data_json_for_editor($entry)))) {
                error('Определение содержит сохранённый percent. Перед удалением используйте корректировку в ACP.');
            }
            if ($type === AF_KB_SPECIALIZATION_TYPE || ($entry['type'] ?? null) === AF_KB_SPECIALIZATION_TYPE) {
                error(af_kb_specialization_label('disable_instead'));
            }
            if ($type === AF_KB_COMPETENCY_TYPE || ($entry['type'] ?? null) === AF_KB_COMPETENCY_TYPE) {
                error(af_kb_competency_label('disable_instead'));
            }
            if ($type === '' || $key === '') {
                error($lang->af_kb_not_found ?? 'Not found');
            }
            $existing = $db->fetch_array(
                $db->simple_select(
                    'af_kb_entries',
                    '*',
                    "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'",
                    ['limit' => 1]
                )
            );
            if (!$existing) {
                error($lang->af_kb_not_found ?? 'Not found');
            }

            $taxonomyLock = $type === 'arpg_element' ? af_kb_arpg_element_lock() : false;
            if ($type === 'arpg_element' && !$taxonomyLock) error('element_edit_busy');
            try {
                if (af_kb_has_definition_history($type)) af_kb_retain_definition_version($existing);
                $db->delete_query('af_kb_blocks', 'entry_id='.(int)$existing['id']);
                $db->delete_query('af_kb_relations', "from_type='".$db->escape_string($type)."' AND from_key='".$db->escape_string($key)."'");
                $db->delete_query('af_kb_entries', 'id='.(int)$existing['id']);

                $db->insert_query('af_kb_log', [
                    'uid'      => (int)$mybb->user['uid'],
                    'action'   => $db->escape_string('delete'),
                    'type'     => $db->escape_string($type),
                    'key'      => $db->escape_string($key),
                    'diff_json'=> $db->escape_string('{}'),
                    'dateline' => TIME_NOW,
                ]);

            } finally {
                if ($taxonomyLock) af_kb_arpg_element_lock(true);
            }

            redirect(af_kb_url(['type' => $type]), 'Deleted');
        }

        if ($type === '') {
            $errors[] = 'Type is required.';
        }
        if ($key === '') {
            $errors[] = 'Key is required.';
        }
        if ($key !== '' && !preg_match(AF_KB_KEY_PATTERN, $key)) {
            $errors[] = $lang->af_kb_invalid_key ?? 'Invalid key.';
        }

        if (($entry['type'] ?? null) === AF_KB_COMPETENCY_TYPE
            && ($type !== $entry['type'] || $key !== $entry['key'])) {
            $errors[] = af_kb_competency_label('identity_locked');
        }
        if ($type === AF_KB_COMPETENCY_TYPE) {
            if (!preg_match(AF_KB_COMPETENCY_KEY_PATTERN, $key) && preg_match(AF_KB_KEY_PATTERN, $key)) {
                $errors[] = af_kb_competency_label('invalid_key');
            }
            if ($mechanicKey !== 'arpg' || !af_kb_find_type_row($type)) $errors[] = af_kb_competency_label('install_type');
            if (!af_kb_categories_enabled()) $errors[] = af_kb_competency_label('enable_categories');
            if (trim($mybb->get_input('title_ru')) === '' && trim($mybb->get_input('title_en')) === '') {
                $errors[] = af_kb_competency_label('title_required');
            }
            if (trim(strip_tags($mybb->get_input('short_ru').$mybb->get_input('short_en')
                .$mybb->get_input('body_ru').$mybb->get_input('body_en'))) === '') {
                $errors[] = af_kb_competency_label('description_required');
            }
        }

        if (($entry['type'] ?? null) === AF_KB_SPECIALIZATION_TYPE
            && ($type !== $entry['type'] || $key !== $entry['key'])) {
            $errors[] = af_kb_specialization_label('identity_locked');
        }
        if ($type === AF_KB_SPECIALIZATION_TYPE) {
            if ($mechanicKey !== 'arpg' || !af_kb_find_type_row($type)) $errors[] = af_kb_specialization_label('install_type');
            if (trim($mybb->get_input('title_ru')) === '' && trim($mybb->get_input('title_en')) === '') {
                $errors[] = af_kb_specialization_label('title_required');
            }
            if (trim(strip_tags($mybb->get_input('short_ru').$mybb->get_input('short_en')
                .$mybb->get_input('body_ru').$mybb->get_input('body_en'))) === '') {
                $errors[] = af_kb_specialization_label('description_required');
            }
        }

        $metaJson = trim((string)$mybb->get_input('meta_json'));
        $kbRulesJsonRaw = trim((string)$mybb->get_input('kb_rules_json'));
        $hasPostedRulesJson = ($kbRulesJsonRaw !== '');
        $postedRulesPayload = [];

        $entryIconClass = af_kb_sanitize_icon_class((string)$mybb->get_input('icon_class'));
        $entryIconUrl = af_kb_sanitize_url((string)$mybb->get_input('icon_url'));
        $entryBannerUrl = af_kb_sanitize_url((string)$mybb->get_input('banner_url'));
        $entryBgUrl = af_kb_sanitize_url((string)$mybb->get_input('background_url'));
        $entryBgTabUrl = af_kb_sanitize_url((string)$mybb->get_input('entry_background_tab_url'));
        if (!af_kb_validate_json($metaJson)) {
            $errors[] = $lang->af_kb_invalid_json ?? 'Invalid JSON.';
        }
        if ($hasPostedRulesJson) {
            if (!af_kb_validate_json($kbRulesJsonRaw)) {
                $errors[] = 'Invalid rules JSON.';
            } else {
                $postedRulesPayload = af_kb_decode_json($kbRulesJsonRaw);
            }
        }        

        $metaPayload = af_kb_decode_json($metaJson);
        $metaBeforeRaw = '';
        if (!empty($entry['id'])) {
            $metaBeforeRow = $db->fetch_array($db->simple_select('af_kb_entries', 'meta_json', 'id='.(int)$entry['id'], ['limit' => 1]));
            $metaBeforeRaw = (string)($metaBeforeRow['meta_json'] ?? '');
        }
        $metaBefore = af_kb_decode_json($metaBeforeRaw);
        if (!is_array($metaBefore)) {
            $metaBefore = [];
        }

        if (!is_array($metaPayload)) {
            $metaPayload = [];
        }

        $metaPayload = array_replace_recursive($metaBefore, $metaPayload);
        if (empty($metaPayload['schema']) || (string)$metaPayload['schema'] === 'af_kb.meta.v1') {
            $metaPayload['schema'] = 'af_kb.meta.v2';
        }
        $metaPayload = af_kb_cleanup_meta_payload($metaPayload);

        $entryRulesRaw = [];

        if ($hasPostedRulesJson) {
            $entryRulesRaw = is_array($postedRulesPayload) ? $postedRulesPayload : [];
            $metaPayload['rules'] = $entryRulesRaw;
        } elseif (is_array($metaPayload['rules'] ?? null)) {
            $entryRulesRaw = (array)$metaPayload['rules'];
        }

        if (af_kb_is_admin() && (int)$mybb->get_input('kb_debug_rules', MyBB::INPUT_INT) === 1) {
            $rawGrantsBeforeNormalize = isset($entryRulesRaw['grants']) && is_array($entryRulesRaw['grants'])
                ? $entryRulesRaw['grants']
                : [];
            error_log('[af_kb_rules_save_debug_raw_grants] ' . json_encode([
                'entry_id' => (int)($entry['id'] ?? 0),
                'type' => $type,
                'grants' => $rawGrantsBeforeNormalize,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $itemKind = af_kb_normalize_item_kind((string)($metaPayload['item_kind'] ?? $mybb->get_input('item_kind')));
        if ($type === 'item') {
            $preparedItem = af_kb_prepare_item_payload_for_save($metaPayload, $itemKind);
            $metaPayload = (array)($preparedItem['meta'] ?? $metaPayload);
            $entryRulesRaw = (array)($preparedItem['rules'] ?? []);
            $metaPayload['rules'] = $entryRulesRaw;
            $itemKind = (string)($preparedItem['item_kind'] ?? $itemKind);
        } elseif ($type === 'arpg_item') {
            $rulesRoot = is_array($metaPayload['rules'] ?? null) ? (array)$metaPayload['rules'] : [];
            $rulesNested = is_array($rulesRoot['rules'] ?? null) ? (array)$rulesRoot['rules'] : [];
            $arpgKind = af_kb_normalize_item_kind((string)($rulesRoot['item_kind'] ?? $rulesNested['item_kind'] ?? ''));
            if ($arpgKind !== '') {
                $itemKind = $arpgKind;
                $metaPayload['item_kind'] = $arpgKind;
            }
        }

        if (in_array($type, [AF_KB_COMPETENCY_TYPE, AF_KB_SPECIALIZATION_TYPE], true) && $entryRulesRaw === []) {
            $entryRulesRaw = af_kb_arpg_envelope_defaults($type);
        }
        $entryDataJsonNormalized = af_kb_normalize_json(
            json_encode($entryRulesRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'
        );

        if ($type === 'item') {
            if ($itemKind === '') {
                $itemKind = 'gear';
            }
            $metaPayload['item_kind'] = $itemKind;

            $schema = af_kb_get_type_schema('item', $mechanicKey);
            if ($itemKind !== '') {
                $schema = af_kb_apply_overlay_to_schema($schema, af_kb_get_item_kind_overlay($itemKind));
            }

            foreach ((array)($schema['fields'] ?? []) as $field) {
                if (empty($field['required']) || empty($field['path'])) {
                    continue;
                }

                if ((string)$field['path'] === 'item.equip.slot') {
                    continue;
                }

                $parts = explode('.', (string)$field['path']);
                $present = false;
                $cursor = null;

                foreach ([$metaPayload, (array)($metaPayload['rules'] ?? [])] as $candidateRoot) {
                    $cursorCandidate = $candidateRoot;
                    $candidatePresent = true;

                    foreach ($parts as $part) {
                        if (!is_array($cursorCandidate) || !array_key_exists($part, $cursorCandidate)) {
                            $candidatePresent = false;
                            break;
                        }
                        $cursorCandidate = $cursorCandidate[$part];
                    }

                    if ($candidatePresent) {
                        $present = true;
                        $cursor = $cursorCandidate;
                        break;
                    }
                }

                if (!$present || $cursor === '' || $cursor === null || (is_array($cursor) && $cursor === [])) {
                    $errors[] = 'Required meta field missing: ' . $field['path'];
                }
            }
        }

        $blocksInput = $mybb->get_input('blocks', MyBB::INPUT_ARRAY);
        $relationsInput = $mybb->get_input('relations', MyBB::INPUT_ARRAY);

        $parsedBlocks = [];
        if (is_array($blocksInput)) {
            foreach ($blocksInput as $block) {
                if (!is_array($block)) {
                    continue;
                }
                $blockKey = trim((string)($block['block_key'] ?? ''));
                if (strtolower($blockKey) === 'data') {
                    continue;
                }
                $titleRu = trim((string)($block['title_ru'] ?? ''));
                $titleEn = trim((string)($block['title_en'] ?? ''));
                $contentRu = trim((string)($block['content_ru'] ?? ''));
                $contentEn = trim((string)($block['content_en'] ?? ''));
                $dataJson = trim((string)($block['data_json'] ?? ''));
                $blockIconClass = af_kb_sanitize_icon_class((string)($block['icon_class'] ?? ''));
                $blockIconUrl = af_kb_sanitize_url((string)($block['icon_url'] ?? ''));
                $active = !empty($block['active']) ? 1 : 0;
                $sortorder = (int)($block['sortorder'] ?? 0);

                $dataJsonEmpty = af_kb_is_empty_json($dataJson);
                if ($blockKey === '' && $titleRu === '' && $titleEn === '' && $contentRu === '' && $contentEn === '' && $dataJsonEmpty) {
                    continue;
                }

                if (!$dataJsonEmpty && !af_kb_validate_json($dataJson)) {
                    $errors[] = $lang->af_kb_invalid_json ?? 'Invalid JSON.';
                    break;
                }

                $parsedBlocks[] = [
                    'block_key'   => $blockKey,
                    'title_ru'    => $titleRu,
                    'title_en'    => $titleEn,
                    'content_ru'  => $contentRu,
                    'content_en'  => $contentEn,
                    'data_json'   => af_kb_normalize_json($dataJson),
                    'icon_class'  => $blockIconClass,
                    'icon_url'    => $blockIconUrl,
                    'active'      => $active,
                    'sortorder'   => $sortorder,
                ];
            }
        }

        $parsedRelations = [];
        if (is_array($relationsInput)) {
            foreach ($relationsInput as $rel) {
                if (!is_array($rel)) {
                    continue;
                }
                $relType = trim((string)($rel['rel_type'] ?? ''));
                $toType = trim((string)($rel['to_type'] ?? ''));
                $toKey = trim((string)($rel['to_key'] ?? ''));
                $meta = trim((string)($rel['meta_json'] ?? ''));
                $sortorder = (int)($rel['sortorder'] ?? 0);

                $metaEmpty = af_kb_is_empty_json($meta);
                if ($relType === '' && $toType === '' && $toKey === '' && $metaEmpty) {
                    continue;
                }

                if ($toKey !== '' && !preg_match(AF_KB_KEY_PATTERN, $toKey)) {
                    $errors[] = $lang->af_kb_invalid_key ?? 'Invalid key.';
                    break;
                }

                if (!$metaEmpty && !af_kb_validate_json($meta)) {
                    $errors[] = $lang->af_kb_invalid_json ?? 'Invalid JSON.';
                    break;
                }

                if ($relType === '' || $toType === '' || $toKey === '') {
                    $errors[] = 'Relation requires rel_type, to_type, to_key.';
                    break;
                }

                $parsedRelations[] = [
                    'rel_type'  => $relType,
                    'to_type'   => $toType,
                    'to_key'    => $toKey,
                    'meta_json' => af_kb_normalize_json($meta),
                    'sortorder' => $sortorder,
                ];
            }
        }

        $raceParentKey = '';
        if ($type === AF_KB_TYPE_RACE_VARIANT) {
            $raceParentKey = trim((string)$mybb->get_input('race_parent_key'));
            if ($raceParentKey !== '' && !preg_match(AF_KB_KEY_PATTERN, $raceParentKey)) {
                $errors[] = $lang->af_kb_invalid_key ?? 'Invalid key.';
            }

            if (!$errors && $raceParentKey !== '') {
                $raceExists = $db->fetch_array(
                    $db->simple_select(
                        'af_kb_entries',
                        'id',
                        "type='" . $db->escape_string(AF_KB_TYPE_RACE) . "' AND `key`='" . $db->escape_string($raceParentKey) . "'",
                        ['limit' => 1]
                    )
                );
                if (!$raceExists) {
                    $errors[] = 'Selected parent race does not exist.';
                }
            }
        }

        $originParentKey = '';
        if ($type === AF_KB_TYPE_ORIGIN_VARIANT) {
            $originParentKey = trim((string)$mybb->get_input('origin_parent_key'));
            if ($originParentKey === '') {
                $errors[] = 'Parent origin is required.';
            } elseif (!preg_match(AF_KB_KEY_PATTERN, $originParentKey)) {
                $errors[] = $lang->af_kb_invalid_key ?? 'Invalid key.';
            }
            if (!$errors && $originParentKey !== '') {
                $originExists = $db->fetch_array($db->simple_select(
                    'af_kb_entries',
                    'id',
                    "type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "' AND `key`='" . $db->escape_string($originParentKey) . "'",
                    ['limit' => 1]
                ));
                if (!$originExists) {
                    $errors[] = 'Selected parent origin does not exist.';
                }
            }
        }

        $catIds = [];
        $primaryCatId = 0;
        if (af_kb_categories_enabled()) {
            $catIdsInput = $mybb->get_input('cat_ids', MyBB::INPUT_ARRAY);
            if (is_array($catIdsInput)) {
                $catIds = array_values(array_unique(array_filter(array_map('intval', $catIdsInput), static function (int $value): bool {
                    return $value > 0;
                })));
            }
            $primaryCatId = (int)$mybb->get_input('primary_cat_id', MyBB::INPUT_INT);
            if ($type === AF_KB_COMPETENCY_TYPE && ($primaryCatId <= 0 || !isset(af_kb_cat_get_flat($type)[$primaryCatId]))) {
                $errors[] = af_kb_competency_label('category_required');
            } elseif (af_kb_categories_require_primary() && $primaryCatId <= 0) {
                $errors[] = 'Primary category is required.';
            }
            if ($primaryCatId > 0 && !in_array($primaryCatId, $catIds, true)) {
                $catIds[] = $primaryCatId;
            }
        }

        if (!$errors) {
            $entryDataJsonNormalized = af_kb_validate_rules_json_by_type($type, $entryDataJsonNormalized, $errors, $mechanicKey);
        }
        if (!$errors && ($type === AF_KB_TYPE_ORIGIN_VARIANT || ($entry['type'] ?? '') === AF_KB_TYPE_ORIGIN_VARIANT)) {
            $sameIdentity = $entry && $type === $entry['type'] && $key === $entry['key'];
            $errors = array_merge($errors, af_kb_origin_variant_authoring_errors(
                (array)af_kb_decode_json($entryDataJsonNormalized), $sameIdentity ? $entry : null
            ));
            if (!$sameIdentity && ($entry['type'] ?? '') === AF_KB_TYPE_ORIGIN_VARIANT
                && af_kb_origin_variant_legacy_modifiers((array)af_kb_decode_json(af_kb_get_entry_data_json_for_editor($entry)))) {
                $errors[] = 'Нельзя менять тип или ключ разновидности с сохранёнными percent-модификаторами.';
            }
        }
        if (!$errors && $type === 'arpg_archetype') {
            $payload = af_kb_decode_json($entryDataJsonNormalized);
            if (array_key_exists('starting_competencies', $payload['rules'] ?? [])) {
                $payload['rules'] = af_kb_prepare_starting_competencies($payload['rules'], $errors);
                $entryDataJsonNormalized = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        if (!$errors && $type === AF_KB_SPECIALIZATION_TYPE) {
            $payload = af_kb_decode_json($entryDataJsonNormalized);
            $payload['rules'] = af_kb_specialization_prepare_save($key, $payload['rules'],
                (bool)$mybb->get_input('active', MyBB::INPUT_INT), $errors);
            $entryDataJsonNormalized = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if (!$errors) {
            $existing = $db->fetch_array(
                $db->simple_select(
                    'af_kb_entries',
                    '*',
                    "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'",
                    ['limit' => 1]
                )
            );

            if ($existing && (!$entry || (int)$existing['id'] !== (int)($entry['id'] ?? 0))) {
                $errors[] = 'Entry with this type/key already exists.';
            }
        }

        if (!$errors) {
            if (!isset($metaPayload['ui']) || !is_array($metaPayload['ui'])) {
                $metaPayload['ui'] = [];
            }
            $metaPayload['blocks'] = af_kb_merge_meta_blocks_for_save(
                is_array($metaPayload['blocks'] ?? null) ? $metaPayload['blocks'] : [],
                $parsedBlocks
            );
            $metaPayload['ui']['icon_class'] = $entryIconClass;
            $metaPayload['ui']['icon_url'] = $entryIconUrl;
            $metaPayload['ui']['background_url'] = $entryBgUrl;
            $metaPayload['ui']['background_tab_url'] = $entryBgTabUrl;

            $rulesObject = af_kb_decode_json($entryDataJsonNormalized);
            if (!is_array($rulesObject)) {
                $errors[] = 'Rules JSON must be an object.';
            } elseif ($type === 'character') {
                $expectedMechanic = $mechanicKey === 'arpg' ? 'arpg' : '';
                if (($rulesObject['type_profile'] ?? '') !== 'character'
                    || ($expectedMechanic !== '' && ($rulesObject['character_meta']['mechanic'] ?? '') !== $expectedMechanic)
                ) {
                    $errors[] = 'Character JSON must conform to ' . AF_KB_CHARACTER_SCHEMA . '.';
                }
            } elseif ($mechanicKey === 'arpg') {
                if (empty($rulesObject['schema']) || (($rulesObject['mechanic'] ?? '') !== 'arpg') || !is_array($rulesObject['rules'] ?? null)) {
                    $errors[] = 'ARPG JSON must contain schema, mechanic=arpg and rules object.';
                }
            } elseif (empty($rulesObject['schema']) || empty($rulesObject['type_profile'])) {
                $errors[] = 'Rules JSON must be an object with schema and type_profile.';
            }

            if (!$errors) {
                $metaPayload['rules'] = $rulesObject;
                $metaPayload = af_kb_cleanup_meta_payload($metaPayload);
                $metaJsonNormalized = json_encode($metaPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($metaJsonNormalized === false) {
                    $metaJsonNormalized = '{}';
                }

                if (af_kb_is_admin() && (int)$mybb->get_input('kb_debug_rules', MyBB::INPUT_INT) === 1) {
                    $rulesPreview = (string)json_encode($rulesObject, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($rulesPreview === '') {
                        $rulesPreview = '{}';
                    }
                    $debugPayload = [
                        'entry_id' => (int)($entry['id'] ?? 0),
                        'strlen(meta_json_before)' => strlen($metaBeforeRaw),
                        'has_rules_before' => (is_array($metaBefore['rules'] ?? null) ? 1 : 0),
                        'has_rules_after' => (is_array($metaPayload['rules'] ?? null) ? 1 : 0),
                        'rules_schema' => (string)($rulesObject['schema'] ?? ''),
                        'type_profile' => (string)($rulesObject['type_profile'] ?? ''),
                        'grants_after_normalize' => isset($rulesObject['grants']) && is_array($rulesObject['grants']) ? $rulesObject['grants'] : [],
                        'rules_preview_200' => substr($rulesPreview, 0, 200),
                    ];
                    error_log('[af_kb_rules_save_debug] ' . json_encode($debugPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }

                $data = [
                    'type'       => $db->escape_string($type),
                    'key'        => $db->escape_string($key),
                    'title_ru'   => $db->escape_string((string)$mybb->get_input('title_ru')),
                    'title_en'   => $db->escape_string((string)$mybb->get_input('title_en')),
                    'short_ru'   => $db->escape_string((string)$mybb->get_input('short_ru')),
                    'short_en'   => $db->escape_string((string)$mybb->get_input('short_en')),
                    'body_ru'    => $db->escape_string((string)$mybb->get_input('body_ru')),
                    'body_en'    => $db->escape_string((string)$mybb->get_input('body_en')),
                    'tech_ru'    => $db->escape_string((string)$mybb->get_input('tech_ru')),
                    'tech_en'    => $db->escape_string((string)$mybb->get_input('tech_en')),
                    'meta_json'  => $db->escape_string(af_kb_normalize_json($metaJsonNormalized)),
                    'data_json'  => $db->escape_string($entryDataJsonNormalized),
                    'icon_class' => $db->escape_string($entryIconClass),
                    'icon_url'   => $db->escape_string($entryIconUrl),
                    'banner_url' => $db->escape_string($entryBannerUrl),
                    'bg_url'     => $db->escape_string($entryBgUrl),
                    'active'     => (int)$mybb->get_input('active', MyBB::INPUT_INT) ? 1 : 0,
                    'sortorder'  => (int)$mybb->get_input('sortorder', MyBB::INPUT_INT),
                    'updated_at' => TIME_NOW,
                    'item_kind'  => $db->escape_string($itemKind ?? ''),
                ];

                $txStarted = false;
                if (method_exists($db, 'write_query')) {
                    $db->write_query('START TRANSACTION');
                    $txStarted = true;
                }

                $retainVersion = af_kb_has_definition_history($type);
                $elementLock = false;
                try {
                    if ($type === 'arpg_element') {
                        $elementLock = af_kb_arpg_element_lock();
                        if (!$elementLock) throw new RuntimeException('element_edit_busy');
                        if ($entry && (string)$entry['key'] !== $key) throw new RuntimeException('element_identity_immutable');
                        $current = af_kb_arpg_element_lookup($key);
                        if ($entry && !$current) throw new RuntimeException('element_definition_deleted');
                        if (!$entry && $current) throw new RuntimeException('element_duplicate_key');
                        $elementErrors = [];
                        $rulesObject['rules'] = af_kb_arpg_prepare_element($key, (array)$rulesObject['rules'], $current, $elementErrors, null, (bool)$data['active']);
                        if ($elementErrors) throw new RuntimeException(implode(', ', array_unique($elementErrors)));
                        $entryDataJsonNormalized = json_encode($rulesObject, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                        $metaPayload['rules'] = $rulesObject;
                        $data['data_json'] = $db->escape_string($entryDataJsonNormalized);
                        $data['meta_json'] = $db->escape_string(json_encode($metaPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                    }
                    if ($type === AF_KB_TYPE_ORIGIN_VARIANT && $entry) {
                        $currentQuery = $db->write_query('SELECT * FROM ' . TABLE_PREFIX . 'af_kb_entries WHERE id='
                            . (int)$entry['id'] . ' FOR UPDATE', true);
                        $currentVariant = $currentQuery ? $db->fetch_array($currentQuery) : null;
                        if (!$currentVariant || $currentVariant['meta_json'] !== $entry['meta_json']
                            || $currentVariant['data_json'] !== $entry['data_json']
                            || $currentVariant['type'] !== $entry['type'] || $currentVariant['key'] !== $entry['key']) {
                            throw new RuntimeException('Разновидность изменилась. Откройте актуальное определение и повторите сохранение.');
                        }
                    }
                    if ($retainVersion && $entry) {
                        $entryQuery = $db->write_query('SELECT * FROM '.TABLE_PREFIX.'af_kb_entries WHERE id='.(int)$entry['id'].' FOR UPDATE',true);
                        $before = $entryQuery ? $db->fetch_array($entryQuery) : null;
                        if (!$before || $before['type'] !== $type || $before['key'] !== $key
                            || $before['data_json'] !== $entry['data_json'] || $before['meta_json'] !== $entry['meta_json']
                            || (int)$before['active'] !== (int)$entry['active']) {
                            throw new RuntimeException('KB_DEFINITION_VERSION_CHANGED');
                        }
                        af_kb_retain_definition_version($before);
                    }
                    if ($entry) {
                        $db->update_query('af_kb_entries', $data, 'id=' . (int)$entry['id']);
                        $entryId = (int)$entry['id'];
                        $action = 'update';
                    } else {
                        $entryId = (int)$db->insert_query('af_kb_entries', $data);
                        $action = 'create';
                    }

                    if ($retainVersion) {
                        $entryQuery = $db->write_query('SELECT * FROM '.TABLE_PREFIX.'af_kb_entries WHERE id='.$entryId.' FOR UPDATE',true);
                        $published = $entryQuery ? $db->fetch_array($entryQuery) : null;
                        if (!$published) throw new RuntimeException('KB_DEFINITION_HISTORY_UNAVAILABLE');
                        af_kb_retain_definition_version($published);
                    }

                    $db->delete_query('af_kb_blocks', 'entry_id=' . $entryId);
                    foreach ($parsedBlocks as $block) {
                        $db->insert_query('af_kb_blocks', [
                            'entry_id'   => $entryId,
                            'block_key'  => $db->escape_string($block['block_key']),
                            'title_ru'   => $db->escape_string($block['title_ru']),
                            'title_en'   => $db->escape_string($block['title_en']),
                            'content_ru' => $db->escape_string($block['content_ru']),
                            'content_en' => $db->escape_string($block['content_en']),
                            'data_json'  => $db->escape_string($block['data_json']),
                            'icon_class' => $db->escape_string($block['icon_class']),
                            'icon_url'   => $db->escape_string($block['icon_url']),
                            'active'     => (int)$block['active'],
                            'sortorder'  => (int)$block['sortorder'],
                        ]);
                    }

                    $db->insert_query('af_kb_blocks', [
                        'entry_id'   => $entryId,
                        'block_key'  => 'data',
                        'title_ru'   => '',
                        'title_en'   => '',
                        'content_ru' => '',
                        'content_en' => '',
                        'data_json'  => $db->escape_string($entryDataJsonNormalized),
                        'icon_class' => '',
                        'icon_url'   => '',
                        'active'     => 1,
                        'sortorder'  => 9999,
                    ]);

                    $db->delete_query('af_kb_relations', "from_type='" . $db->escape_string($type) . "' AND from_key='" . $db->escape_string($key) . "'");
                    foreach ($parsedRelations as $rel) {
                        $db->insert_query('af_kb_relations', [
                            'from_type' => $db->escape_string($type),
                            'from_key'  => $db->escape_string($key),
                            'rel_type'  => $db->escape_string($rel['rel_type']),
                            'to_type'   => $db->escape_string($rel['to_type']),
                            'to_key'    => $db->escape_string($rel['to_key']),
                            'meta_json' => $db->escape_string($rel['meta_json']),
                            'sortorder' => (int)$rel['sortorder'],
                        ]);
                    }

                    if ($type === AF_KB_TYPE_RACE_VARIANT) {
                        $db->delete_query(
                            'af_kb_relations',
                            "to_type='" . $db->escape_string(AF_KB_TYPE_RACE_VARIANT) . "'"
                            . " AND to_key='" . $db->escape_string($key) . "'"
                            . " AND from_type='" . $db->escape_string(AF_KB_TYPE_RACE) . "'"
                            . " AND rel_type='" . $db->escape_string(AF_KB_REL_RACE_HAS_VARIANT) . "'"
                        );

                        if ($raceParentKey !== '') {
                            $db->insert_query('af_kb_relations', [
                                'from_type' => $db->escape_string(AF_KB_TYPE_RACE),
                                'from_key'  => $db->escape_string($raceParentKey),
                                'rel_type'  => $db->escape_string(AF_KB_REL_RACE_HAS_VARIANT),
                                'to_type'   => $db->escape_string(AF_KB_TYPE_RACE_VARIANT),
                                'to_key'    => $db->escape_string($key),
                                'meta_json' => $db->escape_string('{}'),
                                'sortorder' => 0,
                            ]);
                        }
                    }

                    if ($type === AF_KB_TYPE_ORIGIN_VARIANT) {
                        $db->delete_query(
                            'af_kb_relations',
                            "to_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "'"
                            . " AND to_key='" . $db->escape_string($key) . "'"
                            . " AND from_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "'"
                            . " AND rel_type='" . $db->escape_string(AF_KB_REL_ORIGIN_HAS_VARIANT) . "'"
                        );
                        if ($originParentKey !== '') {
                            $db->insert_query('af_kb_relations', [
                                'from_type' => $db->escape_string(AF_KB_TYPE_ORIGIN),
                                'from_key' => $db->escape_string($originParentKey),
                                'rel_type' => $db->escape_string(AF_KB_REL_ORIGIN_HAS_VARIANT),
                                'to_type' => $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT),
                                'to_key' => $db->escape_string($key),
                                'meta_json' => $db->escape_string('{}'),
                                'sortorder' => 0,
                            ]);
                        }
                    }

                    if (af_kb_categories_enabled()) {
                        $saveCategoriesResult = af_kb_entry_set_categories($entryId, $catIds, $primaryCatId);
                        if (empty($saveCategoriesResult['ok'])) {
                            throw new RuntimeException((string)($saveCategoriesResult['error'] ?? 'Unable to save categories'));
                        }
                    }

                    $db->insert_query('af_kb_log', [
                        'uid'      => (int)$mybb->user['uid'],
                        'action'   => $db->escape_string($action),
                        'type'     => $db->escape_string($type),
                        'key'      => $db->escape_string($key),
                        'diff_json'=> $db->escape_string('{}'),
                        'dateline' => TIME_NOW,
                    ]);

                    if ($txStarted) {
                        $db->write_query('COMMIT');
                    }

                    if ($elementLock) { af_kb_arpg_element_lock(true); $elementLock = false; }
                    redirect(af_kb_url(['type' => $type, 'key' => $key]), 'Saved');
                } catch (Throwable $e) {
                    if ($txStarted) {
                        $db->write_query('ROLLBACK');
                    }
                    $errors[] = $e->getMessage();
                } finally {
                    if ($elementLock) af_kb_arpg_element_lock(true);
                }
            }
        }
    }

    $entry = $entry ?: [
        'type'      => $type,
        'key'       => $key,
        'title_ru'  => '',
        'title_en'  => '',
        'short_ru'  => '',
        'short_en'  => '',
        'body_ru'   => '',
        'body_en'   => '',
        'tech_ru'   => '',
        'tech_en'   => '',
        'meta_json' => '{}',
        'item_kind' => '',
        'icon_class' => '',
        'icon_url' => '',
        'banner_url' => '',
        'bg_url' => '',
        'active'    => 1,
        'sortorder' => 0,
    ];

    $blocksRows = '';
    $blocks = [];
    if (!empty($entry['id'])) {
        $bq = $db->simple_select('af_kb_blocks', '*', 'entry_id='.(int)$entry['id'], ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
        while ($row = $db->fetch_array($bq)) {
            if (strtolower(trim((string)($row['block_key'] ?? ''))) === 'data') {
                continue;
            }
            $blocks[] = $row;
        }
    }

    if (!$blocks) {
        $metaBlocks = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
        if (isset($metaBlocks['blocks']) && is_array($metaBlocks['blocks'])) {
            foreach ($metaBlocks['blocks'] as $metaBlock) {
                if (!is_array($metaBlock)) {
                    continue;
                }
                $blocks[] = [
                    'block_key' => (string)($metaBlock['block_key'] ?? ''),
                    'title_ru' => (string)($metaBlock['title']['ru'] ?? ''),
                    'title_en' => (string)($metaBlock['title']['en'] ?? ''),
                    'content_ru' => '',
                    'content_en' => '',
                    'data_json' => json_encode($metaBlock['data'] ?? $metaBlock, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'icon_class' => '',
                    'icon_url' => '',
                    'active' => 1,
                    'sortorder' => 0,
                ];
            }
        }
    }

    if (!$blocks) {
        $blocks[] = [
            'block_key' => '',
            'title_ru' => '',
            'title_en' => '',
            'content_ru' => '',
            'content_en' => '',
            'data_json' => '',
            'icon_class' => '',
            'icon_url' => '',
            'active' => 1,
            'sortorder' => 0,
        ];
    }

    $blockIndex = 0;
    foreach ($blocks as $block) {
        $block_index = $blockIndex;
        $block_block_key = htmlspecialchars_uni($block['block_key']);
        $block_title_ru = htmlspecialchars_uni($block['title_ru']);
        $block_title_en = htmlspecialchars_uni($block['title_en']);
        $block_content_ru = htmlspecialchars_uni($block['content_ru']);
        $block_content_en = htmlspecialchars_uni($block['content_en']);
        $block_data_json = htmlspecialchars_uni($block['data_json'] ?? '');
        $block_icon_class = htmlspecialchars_uni($block['icon_class'] ?? '');
        $block_icon_url = htmlspecialchars_uni($block['icon_url'] ?? '');
        $block_active_checked = !empty($block['active']) ? 'checked="checked"' : '';
        $block_sortorder = (int)$block['sortorder'];
        eval("\$blocksRows .= \"" . af_kb_get_template('knowledgebase_blocks_edit_item') . "\";");
        $blockIndex++;
    }

    $relationsRows = '';
    $relations = [];
    if (!empty($entry['type']) && !empty($entry['key'])) {
        $rq = $db->simple_select(
            'af_kb_relations',
            '*',
            "from_type='".$db->escape_string($entry['type'])."' AND from_key='".$db->escape_string($entry['key'])."'",
            ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']
        );
        while ($row = $db->fetch_array($rq)) {
            $relations[] = $row;
        }
    }

    if (!$relations) {
        $relations[] = [
            'rel_type' => '',
            'to_type' => '',
            'to_key' => '',
            'meta_json' => '',
            'sortorder' => 0,
        ];
    }

    $relIndex = 0;
    foreach ($relations as $rel) {
        $rel_index = $relIndex;
        $rel_type = htmlspecialchars_uni($rel['rel_type']);
        $rel_to_type = htmlspecialchars_uni($rel['to_type']);
        $rel_to_key = htmlspecialchars_uni($rel['to_key']);
        $rel_meta_json = htmlspecialchars_uni($rel['meta_json'] ?? '');
        $rel_sortorder = (int)$rel['sortorder'];
        eval("\$relationsRows .= \"" . af_kb_get_template('knowledgebase_rel_edit_item') . "\";");
        $relIndex++;
    }

    $kb_errors = '';
    if ($errors) {
        $items = '';
        foreach ($errors as $error) {
            $items .= '<li>'.htmlspecialchars_uni(af_kb_arpg_element_error_message((string)$error)).'</li>';
        }
        $kb_errors = '<div class="af-kb-errors"><ul>'.$items.'</ul></div>';
    }

    $kb_page_title = htmlspecialchars_uni($entry['title_ru'] ?: $entry['title_en'] ?: ($entry['key'] ?: 'KB'));
    $kb_type_value = htmlspecialchars_uni($entry['type']);
    $kb_key_value = htmlspecialchars_uni($entry['key']);
    $kb_title_ru = htmlspecialchars_uni($entry['title_ru']);
    $kb_title_en = htmlspecialchars_uni($entry['title_en']);
    $kb_short_ru = htmlspecialchars_uni($entry['short_ru']);
    $kb_short_en = htmlspecialchars_uni($entry['short_en']);
    $kb_body_ru = htmlspecialchars_uni($entry['body_ru']);
    $kb_body_en = htmlspecialchars_uni($entry['body_en']);
    $kb_tech_ru = htmlspecialchars_uni($entry['tech_ru'] ?? '');
    $kb_tech_en = htmlspecialchars_uni($entry['tech_en'] ?? '');
    $kb_meta_json = htmlspecialchars_uni($entry['meta_json'] ?: '{}');
    $entryRulesJson = af_kb_get_entry_data_json_for_editor((array)$entry);
    $kb_rules_json = htmlspecialchars_uni($entryRulesJson);
    $kb_mechanic_raw = af_kb_get_type_mechanic_key($entry['type']);
    $kb_mechanic_key = htmlspecialchars_uni($kb_mechanic_raw);

    $typeSchema = af_kb_get_type_schema($entry['type'], $kb_mechanic_raw);
    // Catalog enumeration belongs only to this authorized edit form, never schema reads.
    if ($kb_mechanic_raw === 'arpg' && af_kb_can_edit()
        && !in_array($type, [AF_KB_COMPETENCY_TYPE, AF_KB_SPECIALIZATION_TYPE], true)) {
        $typeSchema['editor_choices'] = af_kb_arpg_editor_choices();
    }
    if ($type === AF_KB_COMPETENCY_TYPE) {
        foreach (['catalog','version','catalog_visible','search_visible','internal'] as $label) {
            $typeSchema['competency_labels'][$label] = af_kb_competency_label($label);
        }
    }
    if ($type === AF_KB_SPECIALIZATION_TYPE || $type === 'arpg_archetype') {
        foreach (['catalog','version','classes','incompatible_with','requirements','competencies','abilities','talent_access',
            'math_modifiers','editor_hint','class_limit','class_limit_help','starting_competencies','starting_competencies_help','catalog_visible','search_visible','internal'] as $label) {
            $typeSchema['specialization_labels'][$label] = af_kb_specialization_label($label);
        }
    }
    $typeSchema['new_definition'] = empty($entry['id']);
    if (in_array($entry['type'], ['arpg_origin','arpg_origin_variant','arpg_archetype'], true)) {
        $typeSchema['character_resistance_baseline'] = af_kb_arpg_character_resistance_baseline();
    }
    if ((string)($entry['type'] ?? '') === 'character') {
        $typeSchema = af_kb_strip_character_stats_from_schema($typeSchema);
    }
    $kb_type_schema = htmlspecialchars_uni(json_encode($typeSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $kb_item_kind_value = htmlspecialchars_uni((string)($entry['item_kind'] ?? ''));
    $itemKinds = [];
    if ($db->table_exists('af_kb_item_kinds')) {
        $qKinds = $db->simple_select('af_kb_item_kinds', 'kind_key,title_ru,title_en,is_active', 'is_active=1', ['order_by' => 'sortorder, kind_key']);
        while ($krow = $db->fetch_array($qKinds)) {
            $itemKinds[] = ['value' => (string)$krow['kind_key'], 'label_ru' => (string)$krow['title_ru'], 'label_en' => (string)$krow['title_en']];
        }
    }
    $kb_item_kinds_json = htmlspecialchars_uni(json_encode($itemKinds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $kb_categories_editor = '';
    if (af_kb_categories_enabled() && !empty($entry['type'])) {
        $flatCats = af_kb_cat_get_flat((string)$entry['type'], false);
        $links = !empty($entry['id']) ? af_kb_entry_get_categories((int)$entry['id']) : ['cat_ids' => [], 'primary' => 0];
        $selected = array_map('intval', (array)($links['cat_ids'] ?? []));
        if ($mybb->request_method === 'post') {
            $postedCatIds = $mybb->get_input('cat_ids', MyBB::INPUT_ARRAY);
            if (is_array($postedCatIds)) {
                $selected = array_values(array_unique(array_filter(array_map('intval', $postedCatIds), static function (int $value): bool {
                    return $value > 0;
                })));
            }
        }

        $primaryCat = (int)($links['primary'] ?? 0);
        if ($mybb->request_method === 'post') {
            $primaryCat = (int)$mybb->get_input('primary_cat_id', MyBB::INPUT_INT);
        }

        $itemsHtml = '';
        $primaryOptions = '<option value="0">—</option>';
        foreach ($flatCats as $cat) {
            $catId = (int)$cat['cat_id'];
            $title = af_kb_pick_text($cat, 'title') ?: (string)$cat['key'];
            $checked = in_array($catId, $selected, true) ? ' checked="checked"' : '';
            $itemsHtml .= '<label><input type="checkbox" name="cat_ids[]" value="' . $catId . '"' . $checked . ' /> ' . htmlspecialchars_uni($title) . '</label><br />';
            $primaryOptions .= '<option value="' . $catId . '"' . ($primaryCat === $catId ? ' selected="selected"' : '') . '>' . htmlspecialchars_uni($title) . '</option>';
        }

        $categoriesLabel = $type === AF_KB_COMPETENCY_TYPE ? af_kb_competency_label('manage_categories') : 'Categories';
        $primaryLabel = $type === AF_KB_COMPETENCY_TYPE ? af_kb_competency_label('category') : 'Primary category';
        $kb_categories_editor = '<section><h3>'.htmlspecialchars_uni($categoriesLabel).'</h3>'
            . '<div>' . $itemsHtml . '</div>'
            . '<label>'.htmlspecialchars_uni($primaryLabel).'</label><select name="primary_cat_id" data-af-kb-primary="1">' . $primaryOptions . '</select>'
            . '<script>(function(){'
            . 'var form=document.querySelector("form.af-kb-form");if(!form){return;}'
            . 'var primary=form.querySelector("select[name=\"primary_cat_id\"]");if(!primary){return;}'
            . 'function selectedCats(){return Array.prototype.slice.call(form.querySelectorAll("input[name=\"cat_ids[]\"]:checked")).map(function(el){return String(el.value||"0");});}'
            . 'function syncPrimary(){var selected=selectedCats();Array.prototype.forEach.call(primary.options,function(opt){if(opt.value==="0"){opt.hidden=false;return;}opt.hidden=selected.indexOf(String(opt.value))===-1;});if(primary.value!=="0"&&selected.indexOf(String(primary.value))===-1){primary.value="0";}}'
            . 'Array.prototype.forEach.call(form.querySelectorAll("input[name=\"cat_ids[]\"]"),function(cb){cb.addEventListener("change",syncPrimary);});syncPrimary();'
            . '})();</script>'
            . '</section>';
    }

    $raceParentEditor = '';
    if ($type === AF_KB_TYPE_RACE_VARIANT) {
        $selectedRaceParentKey = '';
        if ($mybb->request_method === 'post') {
            $selectedRaceParentKey = trim((string)$mybb->get_input('race_parent_key'));
        } elseif (!empty($entry['key'])) {
            $parentRelation = af_kb_get_race_parent_for_variant((string)$entry['key'], false);
            if (is_array($parentRelation['race'] ?? null)) {
                $selectedRaceParentKey = (string)($parentRelation['race']['key'] ?? '');
            }
        }

        $raceOptions = '<option value="">— Без родительской расы —</option>';
        $rq = $db->simple_select(
            'af_kb_entries',
            '`key`,title_ru,title_en',
            "type='" . $db->escape_string(AF_KB_TYPE_RACE) . "'",
            ['order_by' => 'sortorder, title_ru, title_en, `key`', 'order_dir' => 'ASC']
        );
        while ($raceRow = $db->fetch_array($rq)) {
            $raceKey = (string)($raceRow['key'] ?? '');
            $raceTitle = af_kb_pick_text($raceRow, 'title');
            if ($raceTitle === '') {
                $raceTitle = $raceKey;
            }
            $selectedAttr = ($raceKey !== '' && $raceKey === $selectedRaceParentKey) ? ' selected="selected"' : '';
            $raceOptions .= '<option value="' . htmlspecialchars_uni($raceKey) . '"' . $selectedAttr . '>' . htmlspecialchars_uni($raceTitle) . ' (' . htmlspecialchars_uni($raceKey) . ')</option>';
        }

        $raceParentEditor = '<section><h3>Родительская раса</h3>'
            . '<label>Parent race</label>'
            . '<select name="race_parent_key">' . $raceOptions . '</select>'
            . '<div class="af-kb-help">Для type=race_variant связь сохраняется в af_kb_relations как race → race_variant (rel_type=' . htmlspecialchars_uni(AF_KB_REL_RACE_HAS_VARIANT) . ').</div>'
            . '</section>';
    }
    if ($type === AF_KB_TYPE_ORIGIN_VARIANT) {
        $selectedOriginParentKey = trim((string)$mybb->get_input('origin_parent_key'));
        if ($selectedOriginParentKey === '' && !empty($entry['key'])) {
            $parentRelation = af_kb_get_origin_parent_for_variant((string)$entry['key'], false);
            if (is_array($parentRelation['origin'] ?? null)) {
                $selectedOriginParentKey = (string)($parentRelation['origin']['key'] ?? '');
            }
        }

        $originOptions = '<option value="">— Без родительского происхождения —</option>';
        $oq = $db->simple_select(
            'af_kb_entries',
            '`key`,title_ru,title_en',
            "type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "'",
            ['order_by' => 'sortorder, title_ru, title_en, `key`', 'order_dir' => 'ASC']
        );
        while ($originRow = $db->fetch_array($oq)) {
            $originKey = (string)($originRow['key'] ?? '');
            $originTitle = af_kb_pick_text($originRow, 'title') ?: $originKey;
            $selectedAttr = ($originKey !== '' && $originKey === $selectedOriginParentKey) ? ' selected="selected"' : '';
            $originOptions .= '<option value="' . htmlspecialchars_uni($originKey) . '"' . $selectedAttr . '>' . htmlspecialchars_uni($originTitle) . ' (' . htmlspecialchars_uni($originKey) . ')</option>';
        }
        $raceParentEditor = '<section><h3>Родительское происхождение</h3>'
            . '<label>Parent origin</label><select name="origin_parent_key" required="required">' . $originOptions . '</select>'
            . '<div class="af-kb-help">Связь сохраняется как arpg_origin → arpg_origin_variant (rel_type=' . htmlspecialchars_uni(AF_KB_REL_ORIGIN_HAS_VARIANT) . ').</div>'
            . '</section>';
    }
    $entryUi = af_kb_get_entry_ui($entry);
    $kb_icon_class = htmlspecialchars_uni($entryUi['icon_class'] ?? '');
    $kb_icon_url = htmlspecialchars_uni($entryUi['icon_url'] ?? '');
    $kb_banner_url = htmlspecialchars_uni($entry['banner_url'] ?? '');
    $kb_background_url = htmlspecialchars_uni($entryUi['background_url'] ?? '');
    $kb_background_tab_url = htmlspecialchars_uni($entryUi['background_tab_url'] ?? '');
    $kb_active_checked = !empty($entry['active']) ? 'checked="checked"' : '';
    $kb_sortorder = (int)$entry['sortorder'];
    $kb_blocks_rows = $blocksRows;
    $kb_relations_rows = $relationsRows;
    $kb_blocks_index = $blockIndex;
    $kb_relations_index = $relIndex;
    $kb_race_parent_editor = $raceParentEditor;

    $identityLocked = in_array($type, [AF_KB_COMPETENCY_TYPE, AF_KB_SPECIALIZATION_TYPE], true);
    $kb_competency_type_readonly = $identityLocked ? 'readonly="readonly"' : '';
    $kb_competency_key_readonly = $identityLocked && !empty($entry['id']) ? 'readonly="readonly"' : '';
    $kb_delete_button = !empty($entry['id']) && !$identityLocked ? '<button type="submit" name="kb_delete" value="1" class="af-kb-btn af-kb-btn--delete af-kb-btn-delete">'.$lang->af_kb_delete.'</button>' : '';
    $kb_help_link = af_kb_can_edit()
        ? '<a class="af-kb-help-link" href="misc.php?action=kb_help" title="'.htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help').'"><i class="fa-regular fa-circle-question"></i></a>'
        : '';
    $kb_tech_template_label = htmlspecialchars_uni($lang->af_kb_insert_template ?? 'Insert template');
    $kb_tech_template = htmlspecialchars_uni($lang->af_kb_tech_template_value ?? '[icon=URL_OR_CLASS] Short technical hint here (1–2 sentences).');
    $kb_page_bg = '';
    $kb_body_style = '';
    $kb_header_debug = '';
    if (af_kb_is_admin() && (int)$mybb->get_input('kb_debug', MyBB::INPUT_INT) === 1) {
        af_kb_ensure_header_bits();
        global $headerinclude;

        $markerPresent = strpos((string)$headerinclude, '<!-- af_kb_assets -->') !== false;
        $headerNotEmpty = trim((string)$headerinclude) !== '';

        $kb_header_debug = '<div class="af-kb-help"><strong>KB debug</strong>: headerinclude_non_empty='
            . ($headerNotEmpty ? 'yes' : 'no')
            . ', kb_assets_marker=' . ($markerPresent ? 'yes' : 'no')
            . '</div>';
    }


    if (function_exists('add_breadcrumb')) {
        add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
        if (!empty($entry['type'])) {
            $typeRow = $db->fetch_array(
                $db->simple_select('af_kb_types', '*', "type='".$db->escape_string($entry['type'])."'", ['limit' => 1])
            );
            $typeTitle = $typeRow ? af_kb_pick_text($typeRow, 'title') : $entry['type'];
            add_breadcrumb($typeTitle ?: $entry['type'], 'misc.php?action=kb&type=' . urlencode($entry['type']));
        }
        if (!empty($entry['key'])) {
            $entryTitle = $entry['title_ru'] ?: $entry['title_en'] ?: $entry['key'];
            add_breadcrumb($entryTitle, 'misc.php?action=kb&type=' . urlencode($entry['type']) . '&key=' . urlencode($entry['key']));
        }
        $editLabel = !empty($entry['id'])
            ? ($lang->af_kb_edit ?? 'Edit')
            : ($lang->af_kb_create ?? 'Create');
        add_breadcrumb($editLabel, 'misc.php?action=kb_edit&type=' . urlencode($entry['type']) . '&key=' . urlencode($entry['key']));
    }

    $kb_content = '';
    // страховка от фаталов в шаблонах (минимальный набор)
    $kb_can_edit = '1';
    $kb_page_bg = $kb_page_bg ?? '';
    $kb_body_style = $kb_body_style ?? '';
    $kb_help_link = $kb_help_link ?? '';
    $kb_errors = $kb_errors ?? '';
    eval("\$kb_content = \"" . af_kb_get_template('knowledgebase_edit') . "\";");
    af_kb_render_fullpage($kb_content, 'af_kb_edit_fullpage');
}

function af_kb_handle_type_edit(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_manage_types()) {
        error_no_permission();
    }

    $type = trim((string)$mybb->get_input('type'));
    $typeRow = null;
    if ($type !== '') {
        $typeRow = af_kb_find_type_row($type);
    }
    $isEditing = (bool)$typeRow;

    $errors = [];

    if ($mybb->request_method === 'post') {
        verify_post_check($mybb->get_input('my_post_key'));

        $type = trim((string)$mybb->get_input('type'));
        if ($type === '') {
            $errors[] = $lang->af_kb_type_required ?? 'Type is required.';
        }

        if ($typeRow && $type !== $typeRow['type']) {
            $errors[] = $lang->af_kb_type_locked ?? 'Type cannot be changed.';
        }

        $titleRu = trim((string)$mybb->get_input('title_ru'));
        $titleEn = trim((string)$mybb->get_input('title_en'));
        $mechanicKeyInput = trim((string)$mybb->get_input('mechanic_key'));
        $mechanicKey = $mechanicKeyInput !== ''
            ? af_kb_normalize_mechanic_key($mechanicKeyInput)
            : af_kb_get_default_mechanic_mode();
        if (!af_kb_is_allowed_mechanic_key($mechanicKey)) {
            $errors[] = 'Mechanic key is invalid.';
        }
        if ($type === AF_KB_COMPETENCY_TYPE && (!$typeRow || $mechanicKey !== 'arpg')) {
            $errors[] = af_kb_competency_label('install_type');
        }
        if ($type === AF_KB_SPECIALIZATION_TYPE && (!$typeRow || $mechanicKey !== 'arpg')) {
            $errors[] = af_kb_specialization_label('install_type');
        }
        if ($mechanicKey === 'arpg' && !af_kb_is_arpg_ready_type($type)) {
            $errors[] = 'Mechanic "arpg" is allowed only for ARPG-ready types.';
        }

        // NEW: короткое описание (только для табов)
        $shortRu = trim((string)$mybb->get_input('short_ru'));
        $shortEn = trim((string)$mybb->get_input('short_en'));

        // длинное описание
        $descRu = trim((string)$mybb->get_input('description_ru'));
        $descEn = trim((string)$mybb->get_input('description_en'));

        $iconClass = af_kb_sanitize_icon_class((string)$mybb->get_input('icon_class'));
        $iconUrl = af_kb_sanitize_url((string)$mybb->get_input('icon_url'));

        // NEW: баннер категории
        $bannerUrl = af_kb_sanitize_url((string)$mybb->get_input('banner_url'));

        $bgUrl = af_kb_sanitize_url((string)$mybb->get_input('bg_url'));
        $bgTabUrl = af_kb_sanitize_url((string)$mybb->get_input('bg_tab_url'));

        $sortorder = (int)$mybb->get_input('sortorder', MyBB::INPUT_INT);
        $active = (int)$mybb->get_input('active', MyBB::INPUT_INT) ? 1 : 0;

        if (!$db->field_exists('show_in_catalog', 'af_kb_types')) {
            $errors[] = $lang->af_kb_type_visibility_schema ?? 'Update the Knowledge Base schema by reactivating the addon.';
        }

        if (!$errors) {
            $existingType = $db->fetch_array(
                $db->simple_select('af_kb_types', '*', "type='".$db->escape_string($type)."'", ['limit' => 1])
            );

            if ($existingType && !$typeRow) {
                $errors[] = $lang->af_kb_type_exists ?? 'Type already exists.';
            }
        }

        if (!$errors) {
            $data = [
                'type'           => $db->escape_string($type),
                'mechanic_key'   => $db->escape_string($mechanicKey),
                'title_ru'       => $db->escape_string($titleRu),
                'title_en'       => $db->escape_string($titleEn),

                // NEW
                'short_ru'       => $db->escape_string($shortRu),
                'short_en'       => $db->escape_string($shortEn),

                'description_ru' => $db->escape_string($descRu),
                'description_en' => $db->escape_string($descEn),

                'icon_class'     => $db->escape_string($iconClass),
                'icon_url'       => $db->escape_string($iconUrl),

                // NEW
                'banner_url'     => $db->escape_string($bannerUrl),

                'bg_url'         => $db->escape_string($bgUrl),
                'bg_tab_url'     => $db->escape_string($bgTabUrl),

                'sortorder'      => $sortorder,
                'active'         => $active,
                'is_active'      => $active,
                'show_in_catalog'=> (int)$mybb->get_input('show_in_catalog', MyBB::INPUT_INT) === 1 ? 1 : 0,
            ];

            if ($typeRow) {
                $db->update_query('af_kb_types', $data, 'id='.(int)$typeRow['id']);
            } else {
                $db->insert_query('af_kb_types', $data);
            }

            redirect(af_kb_url(['type' => $type]), $lang->af_kb_type_saved ?? 'Category saved.');
        }
    }

    $typeRow = $typeRow ?: [
        'type'           => $type,
        'mechanic_key'   => af_kb_get_default_mechanic_mode(),
        'title_ru'       => '',
        'title_en'       => '',
        'short_ru'       => '',
        'short_en'       => '',
        'description_ru' => '',
        'description_en' => '',
        'icon_class'     => '',
        'icon_url'       => '',
        'banner_url'     => '',
        'bg_url'         => '',
        'bg_tab_url'     => '',
        'sortorder'      => 0,
        'active'         => 1,
    ];

    $kb_errors = '';
    if ($errors) {
        $items = '';
        foreach ($errors as $error) {
            $items .= '<li>'.htmlspecialchars_uni(af_kb_arpg_element_error_message((string)$error)).'</li>';
        }
        $kb_errors = '<div class="af-kb-errors"><ul>'.$items.'</ul></div>';
    }

    $kb_page_title = htmlspecialchars_uni($lang->af_kb_type_edit ?? 'Edit category');
    $kb_type_value = htmlspecialchars_uni($typeRow['type']);
    $typeMechanicKey = af_kb_get_type_mechanic_key($typeRow);
    if (!af_kb_is_allowed_mechanic_key($typeMechanicKey)) {
        $typeMechanicKey = af_kb_get_default_mechanic_mode();
    }
    $kb_type_mechanic_key = htmlspecialchars_uni($typeMechanicKey);
    $kb_type_mechanic_options = '';
    foreach (af_kb_get_mechanic_options() as $mechanicKey => $mechanicLabel) {
        $selected = $mechanicKey === $typeMechanicKey ? ' selected="selected"' : '';
        $kb_type_mechanic_options .= '<option value="' . htmlspecialchars_uni($mechanicKey) . '"' . $selected . '>'
            . htmlspecialchars_uni($mechanicLabel)
            . '</option>';
    }
    $kb_type_title_ru = htmlspecialchars_uni($typeRow['title_ru']);
    $kb_type_title_en = htmlspecialchars_uni($typeRow['title_en']);

    // NEW
    $kb_type_short_ru = htmlspecialchars_uni($typeRow['short_ru'] ?? '');
    $kb_type_short_en = htmlspecialchars_uni($typeRow['short_en'] ?? '');

    $kb_type_description_ru = htmlspecialchars_uni($typeRow['description_ru']);
    $kb_type_description_en = htmlspecialchars_uni($typeRow['description_en']);

    $kb_type_icon_class = htmlspecialchars_uni($typeRow['icon_class'] ?? '');
    $kb_type_icon_url = htmlspecialchars_uni($typeRow['icon_url'] ?? '');

    // NEW
    $kb_type_banner_url = htmlspecialchars_uni($typeRow['banner_url'] ?? '');

    $kb_type_bg_url = htmlspecialchars_uni($typeRow['bg_url'] ?? '');
    $kb_type_bg_tab_url = htmlspecialchars_uni($typeRow['bg_tab_url'] ?? '');

    $kb_type_sortorder = (int)$typeRow['sortorder'];
    $kb_type_active_checked = !empty($typeRow['active']) ? 'checked="checked"' : '';
    $kb_type_catalog_checked = !empty($typeRow['show_in_catalog'] ?? !in_array($type, af_kb_arpg_internal_types(), true)) ? 'checked="checked"' : '';
    $kb_type_readonly = $isEditing ? 'readonly="readonly"' : '';
    $kb_help_link = af_kb_can_edit()
        ? '<a class="af-kb-help-link" href="misc.php?action=kb_help" title="'.htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help').'"><i class="fa-regular fa-circle-question"></i></a>'
        : '';

    $cancelTarget = $typeRow['type'] !== '' ? 'misc.php?action=kb&type='.urlencode($typeRow['type']) : 'misc.php?action=kb';
    $kb_cancel_link = htmlspecialchars_uni($cancelTarget);

    $kb_type_delete_link = '';
    if (!empty($typeRow['type']) && $typeRow['type'] !== AF_KB_SPECIALIZATION_TYPE) {
        $confirm = htmlspecialchars_uni($lang->af_kb_type_delete_confirm ?? 'Delete category?');
        $kb_type_delete_link = '<a class="af-kb-btn af-kb-btn--delete af-kb-btn-delete" href="misc.php?action=kb_type_delete&type='.htmlspecialchars_uni($typeRow['type']).'&my_post_key='.htmlspecialchars_uni($mybb->post_code).'" onclick="return confirm(\''.$confirm.'\');">'.htmlspecialchars_uni($lang->af_kb_type_delete ?? 'Delete category').'</a>';
    }
    $kb_page_bg = '';
    $kb_body_style = '';
    $kb_header_debug = '';
    if (af_kb_is_admin() && (int)$mybb->get_input('kb_debug', MyBB::INPUT_INT) === 1) {
        af_kb_ensure_header_bits();
        global $headerinclude;

        $markerPresent = strpos((string)$headerinclude, '<!-- af_kb_assets -->') !== false;
        $headerNotEmpty = trim((string)$headerinclude) !== '';

        $kb_header_debug = '<div class="af-kb-help"><strong>KB debug</strong>: headerinclude_non_empty='
            . ($headerNotEmpty ? 'yes' : 'no')
            . ', kb_assets_marker=' . ($markerPresent ? 'yes' : 'no')
            . '</div>';
    }


    if (function_exists('add_breadcrumb')) {
        add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
        $categoriesLabel = $lang->af_kb_categories_label ?? 'Categories';
        add_breadcrumb($categoriesLabel, 'misc.php?action=kb');
        $editLabel = $isEditing
            ? ($lang->af_kb_type_edit ?? 'Edit category')
            : ($lang->af_kb_type_create ?? 'Create category');
        add_breadcrumb($editLabel, 'misc.php?action=kb_type_edit&type=' . urlencode($typeRow['type']));
    }

    $kb_content = '';
    eval("\$kb_content = \"" . af_kb_get_template('knowledgebase_type_edit') . "\";");
    af_kb_render_fullpage($kb_content, 'af_kb_edit_fullpage');
}

function af_kb_handle_type_delete(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_manage_types()) {
        error_no_permission();
    }

    verify_post_check($mybb->get_input('my_post_key'));

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    if ($type === '') {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    $typeRow = $db->fetch_array(
        $db->simple_select('af_kb_types', '*', "type='".$db->escape_string($type)."'", ['limit' => 1])
    );
    if (!$typeRow) {
        error($lang->af_kb_not_found ?? 'Not found');
    }

    if ($typeRow['type'] === AF_KB_COMPETENCY_TYPE) error(af_kb_competency_label('disable_instead'));
    if ($typeRow['type'] === AF_KB_SPECIALIZATION_TYPE) error(af_kb_specialization_label('disable_instead'));

    $entryIds = [];
    $q = $db->simple_select('af_kb_entries', 'id', "type='".$db->escape_string($type)."'");
    while ($row = $db->fetch_array($q)) {
        $entryIds[] = (int)$row['id'];
    }

    if (af_kb_has_definition_history($type)) {
        $definitions = $db->write_query('SELECT * FROM '.TABLE_PREFIX."af_kb_entries WHERE type='".$db->escape_string($type)."' AND active=1",true);
        if (!$definitions) error('KB_DEFINITION_HISTORY_UNAVAILABLE');
        while ($definition = $db->fetch_array($definitions)) af_kb_retain_definition_version($definition);
    }

    if ($entryIds) {
        $db->delete_query('af_kb_blocks', 'entry_id IN ('.implode(',', $entryIds).')');
    }

    $db->delete_query('af_kb_relations', "from_type='".$db->escape_string($type)."' OR to_type='".$db->escape_string($type)."'");
    $db->delete_query('af_kb_entries', "type='".$db->escape_string($type)."'");
    $db->delete_query('af_kb_log', "type='".$db->escape_string($type)."'");
    $db->delete_query('af_kb_types', 'id='.(int)$typeRow['id']);

    redirect(af_kb_url(), $lang->af_kb_type_deleted ?? 'Category deleted.');
}

function af_kb_handle_debug_entry(): void
{
    global $mybb, $db, $cache;

    if (!af_kb_is_admin() && !af_kb_can_edit()) {
        error_no_permission();
    }

    $entryId = (int)$mybb->get_input('entry_id', MyBB::INPUT_INT);
    if ($entryId <= 0) {
        af_kb_send_json(['success' => false, 'error' => 'Missing entry_id']);
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', 'id=' . $entryId, ['limit' => 1]));
    if (!$entry) {
        af_kb_send_json(['success' => false, 'error' => 'Entry not found']);
    }

    $entryRow = [
        'id' => (int)($entry['id'] ?? 0),
        'type' => (string)($entry['type'] ?? ''),
        'key' => (string)($entry['key'] ?? ''),
        'title_ru' => (string)($entry['title_ru'] ?? ''),
        'title_en' => (string)($entry['title_en'] ?? ''),
        'meta_json' => (string)($entry['meta_json'] ?? ''),
        'data_json' => (string)($entry['data_json'] ?? ''),
        'updated_at' => (int)($entry['updated_at'] ?? 0),
        'item_kind' => (string)($entry['item_kind'] ?? ''),
    ];

    $sources = [];
    $append = static function (string $source, string $json) use (&$sources): void {
        $sources[] = [
            'source' => $source,
            'len' => function_exists('mb_strlen') ? mb_strlen($json) : strlen($json),
            'preview' => (function_exists('mb_substr') ? mb_substr($json, 0, 200) : substr($json, 0, 200)),
        ];
    };

    if (!af_kb_is_empty_json((string)($entry['data_json'] ?? ''))) {
        $append('entries.data_json', (string)$entry['data_json']);
    }

    $meta = af_kb_decode_json((string)($entry['meta_json'] ?? '{}'));
    if (!empty($meta['rules']) && is_array($meta['rules'])) {
        $json = json_encode($meta['rules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $append('entries.meta_json.rules', $json);
    }

    $tablePrefix = TABLE_PREFIX . 'af_kb_';
    $like = $db->escape_string($tablePrefix . '%');
    $res = $db->query("SHOW TABLES LIKE '{$like}'");
    while ($tblRow = $db->fetch_array($res)) {
        $tableName = '';
        foreach ($tblRow as $v) { $tableName = (string)$v; break; }
        if ($tableName === '') {
            continue;
        }

        $cols = [];
        $colRes = $db->query('SHOW COLUMNS FROM ' . $tableName);
        while ($colRow = $db->fetch_array($colRes)) {
            $field = (string)($colRow['Field'] ?? '');
            if ($field !== '') {
                $cols[] = $field;
            }
        }

        $idCol = '';
        foreach (['entry_id', 'kb_id'] as $candidate) {
            if (in_array($candidate, $cols, true)) {
                $idCol = $candidate;
                break;
            }
        }
        if ($idCol === '') {
            continue;
        }

        $jsonCol = '';
        foreach (['data_json', 'rules_json', 'data', 'json'] as $candidate) {
            if (in_array($candidate, $cols, true)) {
                $jsonCol = $candidate;
                break;
            }
        }
        if ($jsonCol === '') {
            continue;
        }

        $row = $db->fetch_array($db->query('SELECT ' . $jsonCol . ' AS payload FROM ' . $tableName . ' WHERE ' . $idCol . '=' . $entryId . ' LIMIT 1'));
        if ($row && trim((string)($row['payload'] ?? '')) !== '') {
            $append($tableName . '.' . $jsonCol . ' via ' . $idCol, (string)$row['payload']);
        }
    }

    $cacheHit = null;
    if (is_object($cache)) {
        $cacheKey = 'af_kb_entry_data_' . $entryId;
        $cacheValue = $cache->read($cacheKey);
        if ($cacheValue !== null && $cacheValue !== false) {
            $raw = json_encode($cacheValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            if ($raw !== '') {
                $cacheHit = ['key' => $cacheKey, 'len' => strlen($raw)];
            }
        }
    }

    $final = af_kb_detect_entry_data_json((array)$entry);

    $charsheets = ['source' => 'unavailable', 'value' => '{}'];
    if (function_exists('af_cs_kb_get_data_rules_result')) {
        $result = af_cs_kb_get_data_rules_result((string)($entry['type'] ?? ''), (string)($entry['key'] ?? ''));
        $charsheets['source'] = (string)($result['data_source'] ?? $result['reason'] ?? 'unknown');
        $charsheets['value'] = json_encode((array)($result['rules'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    af_kb_send_json([
        'success' => true,
        'entry_row' => $entryRow,
        'detected_data_sources' => $sources,
        'cache_source' => $cacheHit,
        'final_data_json' => [
            'source' => (string)($final['source'] ?? 'none'),
            'value' => af_kb_normalize_rules_json((string)($final['json'] ?? '{}')),
        ],
        'charactersheets_current_source' => $charsheets,
    ]);
}

function af_kb_handle_help(): void
{
    global $lang, $headerinclude, $header, $footer, $templates;

    if (!af_kb_can_edit()) {
        error_no_permission();
    }

    $kb_page_title = htmlspecialchars_uni($lang->af_kb_help_title ?? 'KB help');
    $kb_page_bg = '';
    $kb_body_style = '';

    if (function_exists('add_breadcrumb')) {
        add_breadcrumb($lang->af_kb_catalog_title ?? 'Knowledge Base', 'misc.php?action=kb');
        add_breadcrumb($lang->af_kb_help_title ?? 'KB help', 'misc.php?action=kb_help');
    }

    $af_kb_content = '';
    eval("\$af_kb_content = \"" . af_kb_get_template('knowledgebase_help') . "\";");
    eval("\$page = \"" . af_kb_get_template('knowledgebase_page') . "\";");
    output_page($page);
    exit;
}

/* -------------------- JSON API -------------------- */

function af_kb_handle_json_get(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_view()) {
        af_kb_render_json_error($lang->af_kb_no_access ?? 'No access', 403);
    }

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    $key = trim((string)$mybb->get_input('key'));
    if ($type === '' || $key === '') {
        af_kb_render_json_error('Missing parameters', 400);
    }

    $where = "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'";
    if (!af_kb_can_edit()) {
        $where .= ' AND active=1';
    }

    $entry = $db->fetch_array($db->simple_select('af_kb_entries', '*', $where, ['limit' => 1]));
    if (!$entry) {
        af_kb_render_json_error($lang->af_kb_not_found ?? 'Not found', 404);
    }
    if (!af_kb_http_entry_visible($entry, 'catalog', af_kb_can_edit())) {
        af_kb_render_json_error($lang->af_kb_not_found ?? 'Not found', 404);
    }

    af_kb_send_json(['entry' => af_kb_build_entry_modal_payload($entry, af_kb_can_edit())]);
}

function af_kb_build_entry_modal_payload(array $entry, bool $canEdit): array
{
    global $db;

    $entryUi = af_kb_get_entry_ui($entry);
    $entryLocalized = kb_entry_localize($entry);
    $title = (string)($entryLocalized['title'] ?? '');
    if ($title === '') {
        $title = (string)($entry['key'] ?? '');
    }

    $shortRendered = af_kb_render_block((string)($entryLocalized['short'] ?? ''));
    $type = (string)($entry['type'] ?? '');
    $typeRow = af_kb_find_type_row($type);
    $isRu = af_kb_is_ru();
    $bodyRendered = '';
    if ($typeRow) {
        $bodyRendered = $type === 'character'
            ? af_kb_render_character_entry($entry, $typeRow, $isRu)
            : af_kb_render_entry_ui($entry, $typeRow, $isRu);
    }
    if ($bodyRendered === '') {
        $bodyRendered = af_kb_render_block((string)($entryLocalized['body'] ?? ''));
    }

    $sectionsHtml = [];
    if ($db->table_exists('af_kb_blocks')) {
        $bq = $db->simple_select('af_kb_blocks', '*', 'entry_id='.(int)($entry['id'] ?? 0), ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
        while ($row = $db->fetch_array($bq)) {
            if (!(int)($row['active'] ?? 0) && !$canEdit) {
                continue;
            }
            if (af_kb_is_technical_block($row)) {
                continue;
            }

            $blockTitle = af_kb_pick_text($row, 'title');
            $blockContent = af_kb_pick_text($row, 'content');
            $blockHtml = af_kb_render_block($blockContent);
            if ($blockTitle === '' && $blockHtml === '') {
                continue;
            }
            $sectionsHtml[] = [
                'label' => $blockTitle !== '' ? $blockTitle : (string)($row['block_key'] ?? ''),
                'html' => $blockHtml,
                'block_key' => (string)($row['block_key'] ?? ''),
            ];
        }
    }

    $entryTech = af_kb_pick_text($entry, 'tech');
    $tooltipText = af_kb_strip_tech_icon_tag($entryTech);
    $tooltipHtml = af_kb_render_block($tooltipText);

    return [
        'type' => (string)($entry['type'] ?? ''),
        'key' => (string)($entry['key'] ?? ''),
        'title' => $title,
        'short_html' => $shortRendered,
        'body_html' => $bodyRendered,
        'sections_html' => $sectionsHtml,
        // BC для старого ATF consumer.
        'blocks' => array_map(static function (array $block): array {
            return [
                'block_key' => (string)($block['block_key'] ?? ''),
                'title' => (string)($block['label'] ?? ''),
                'body_html' => (string)($block['html'] ?? ''),
            ];
        }, $sectionsHtml),
        'tech_hint' => af_kb_build_tech_hint(af_kb_pick_text($entry, 'tech')),
        'tooltip_html' => $tooltipHtml,
        'icon_url' => (string)($entryUi['icon_url'] ?? ''),
        'icon_class' => (string)($entryUi['icon_class'] ?? ''),
        'banner_url' => (string)($entry['banner_url'] ?? ''),
    ];
}

function af_kb_handle_json_list(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_view()) {
        af_kb_render_json_error($lang->af_kb_no_access ?? 'No access', 403);
    }

    $type = af_kb_resolve_requested_type((string)$mybb->get_input('type'));
    if ($type === '') {
        af_kb_render_json_error('Missing type', 400);
    }

    $query = trim((string)$mybb->get_input('q'));
    $manage = af_kb_can_edit() && $mybb->get_input('manage') === '1';
    $typeRow = af_kb_find_type_row($type);
    if (!$manage && !af_kb_catalog_type_is_public($typeRow)) {
        af_kb_send_json(['success' => true, 'items' => []]);
    }

    $catKey = trim((string)$mybb->get_input('cat'));
    $isAjax = (int)$mybb->get_input('ajax', MyBB::INPUT_INT) === 1;
    $where = "type='".$db->escape_string($type)."'";
    if ($type === 'arpg_element' && af_kb_arpg_element_lookup('air')) $where .= " AND `key`<>'wind'";
    if (!$manage) {
        $where .= ' AND active=1';
    }
    if ($query !== '') {
        $safeQuery = $db->escape_string($query);
        $where .= " AND (title_ru LIKE '%{$safeQuery}%' OR title_en LIKE '%{$safeQuery}%'"
            . " OR `key` LIKE '%{$safeQuery}%' OR tech_ru LIKE '%{$safeQuery}%' OR tech_en LIKE '%{$safeQuery}%')";
    }

    $items = [];
    $q = $db->simple_select('af_kb_entries', '*', $where, ['order_by' => 'sortorder, title_ru, title_en', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($q)) {
        if (!af_kb_entry_visible_in_context($row, $query !== '' ? 'search' : 'catalog', $manage)) {
            continue;
        }
        $entryUi = af_kb_get_entry_ui($row);
        $items[] = [
            'type'  => $row['type'],
            'key'   => $row['key'],
            'title' => af_kb_pick_text($row, 'title') ?: $row['key'],
            'tech' => af_kb_build_tech_hint(af_kb_pick_text($row, 'tech')),
            'icon_url' => $entryUi['icon_url'],
            'icon_class' => $entryUi['icon_class'],
            'banner_url' => $row['banner_url'] ?? '',
        ];
    }

    af_kb_send_json(['success' => true, 'items' => $items]);
}

function af_kb_handle_json_types(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_view()) {
        af_kb_render_json_error($lang->af_kb_no_access ?? 'No access', 403);
    }

    $manage = af_kb_can_edit() && $mybb->get_input('manage') === '1';
    $where = "type NOT IN ('" . $db->escape_string(AF_KB_TYPE_RACE_VARIANT) . "','" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "')";
    if (!$manage) $where .= ' AND ' . af_kb_catalog_type_visibility_where();

    $items = [];
    $seenTypes = [];
    $requestedMechanic = af_kb_normalize_mechanic_key(trim((string)$mybb->get_input('mechanic')));
    if (!af_kb_is_allowed_mechanic_key($requestedMechanic)) {
        $requestedMechanic = af_kb_get_catalog_active_mechanic_key();
    }
    $q = $db->simple_select('af_kb_types', '*', $where, ['order_by' => 'sortorder, type', 'order_dir' => 'ASC']);
    while ($row = $db->fetch_array($q)) {
        $rowType = (string)($row['type_key'] ?? '');
        if ($rowType === '') {
            $rowType = (string)($row['type'] ?? '');
        }
        if ($rowType === '' || isset($seenTypes[$rowType])) {
            continue;
        }
        $rowMechanic = af_kb_get_type_mechanic_key($row);
        if ($requestedMechanic !== '' && $rowMechanic !== $requestedMechanic && $rowType !== 'character') {
            continue;
        }
        if (!af_kb_can_edit() && af_kb_is_internal_service_type($rowType, $rowMechanic)) {
            continue;
        }
        $seenTypes[$rowType] = true;
        $items[] = [
            'type' => $rowType,
            'mechanic_key' => af_kb_get_type_mechanic_key($row),
            'title' => af_kb_pick_text($row, 'title') ?: $rowType,
            'icon_url' => $row['icon_url'],
            'icon_class' => $row['icon_class'],
            'background_tab_url' => $row['bg_tab_url'] ?? '',
        ];
    }

    af_kb_send_json(['success' => true, 'items' => $items]);
}

function af_kb_handle_json_children(): void
{
    global $mybb, $db, $lang;

    if (!af_kb_can_view()) {
        af_kb_render_json_error($lang->af_kb_no_access ?? 'No access', 403);
    }

    $fromType = trim((string)$mybb->get_input('from_type'));
    $fromKey = trim((string)$mybb->get_input('from_key'));
    $relType = trim((string)$mybb->get_input('rel_type'));

    if ($fromType === '' || $fromKey === '' || $relType === '') {
        af_kb_render_json_error('Missing parameters', 400);
    }

    $canEdit = af_kb_can_edit();
    $source = af_kb_arpg_acs_lookup($fromType, $fromKey);
    if (!$source || !af_kb_http_entry_visible($source, 'catalog', $canEdit)) {
        af_kb_send_json(['items' => []]);
    }

    $items = [];
    $rq = $db->simple_select(
        'af_kb_relations',
        '*',
        "from_type='".$db->escape_string($fromType)."' AND from_key='".$db->escape_string($fromKey)."' AND rel_type='".$db->escape_string($relType)."'",
        ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']
    );
    while ($row = $db->fetch_array($rq)) {
        $target = $db->fetch_array(
            $db->simple_select(
                'af_kb_entries',
                '*',
                "type='".$db->escape_string($row['to_type'])."' AND `key`='".$db->escape_string($row['to_key'])."'",
                ['limit' => 1]
            )
        );
        if (!$target || !af_kb_http_entry_visible($target, 'catalog', $canEdit)) continue;
        $title = af_kb_pick_text($target, 'title') ?: $target['key'];
        $items[] = [
            'to_type' => $row['to_type'],
            'to_key'  => $row['to_key'],
            'title'   => $title,
        ];
    }

    af_kb_send_json(['items' => $items]);
}

function af_kb_format_select_option(array $entry): array
{
    $value = (string)($entry['key'] ?? '');
    $label = af_kb_pick_text($entry, 'title');
    if ($label === '') {
        $label = $value;
    }

    return [
        'value' => $value,
        'label' => $label,
    ];
}

function af_kb_handle_json_race_variants(): void
{
    global $mybb, $lang;

    if (!af_kb_can_view()) {
        af_kb_render_json_error($lang->af_kb_no_access ?? 'No access', 403);
    }

    $raceKey = trim((string)$mybb->get_input('race'));
    if ($raceKey === '') {
        $raceKey = trim((string)$mybb->get_input('race_key'));
    }
    if ($raceKey === '') {
        af_kb_render_json_error('Missing race', 400);
    }

    if (!preg_match('/^[a-z0-9_-]{2,64}$/i', $raceKey)) {
        af_kb_render_json_error('Invalid race key', 400);
    }

    $canEdit = af_kb_can_edit();
    $race = af_kb_arpg_acs_lookup(AF_KB_TYPE_RACE, $raceKey);
    if (!$race || !af_kb_http_entry_visible($race, 'catalog', $canEdit)) {
        af_kb_render_json_error($lang->af_kb_not_found ?? 'Not found', 404);
    }
    $activeOnly = !$canEdit || (int)$mybb->get_input('include_inactive', MyBB::INPUT_INT) !== 1;
    $links = af_kb_get_race_variants($raceKey, $activeOnly);

    $items = [];
    foreach ($links as $link) {
        $entry = is_array($link['variant'] ?? null) ? $link['variant'] : [];
        if (empty($entry) || !af_kb_http_entry_visible($entry + ['type'=>AF_KB_TYPE_RACE_VARIANT], 'catalog', $canEdit)) {
            continue;
        }

        $option = af_kb_format_select_option($entry);
        $option['sortorder'] = (int)($link['sortorder'] ?? 0);
        $items[] = $option;
    }

    af_kb_send_json([
        'success' => true,
        'race' => $raceKey,
        'items' => $items,
        'select_contract' => [
            'value_key' => 'value',
            'label_key' => 'label',
        ],
    ]);
}

function af_kb_get_entry(string $type, string $key): ?array
{
    global $db;
    static $cache = [];
    $idx = $type . ':' . $key;
    if (array_key_exists($idx, $cache)) {
        return $cache[$idx];
    }

    $row = $db->fetch_array($db->simple_select('af_kb_entries', '*', "type='".$db->escape_string($type)."' AND `key`='".$db->escape_string($key)."'", ['limit' => 1]));
    if (!$row) {
        $cache[$idx] = null;
        return null;
    }

    $cache[$idx] = [
        'type' => (string)$row['type'],
        'key' => (string)$row['key'],
        'title_ru' => (string)$row['title_ru'],
        'title_en' => (string)$row['title_en'],
        'short_ru' => (string)$row['short_ru'],
        'short_en' => (string)$row['short_en'],
        'body_ru' => (string)$row['body_ru'],
        'body_en' => (string)$row['body_en'],
        'item_kind' => (string)($row['item_kind'] ?? ''),
        'meta' => af_kb_decode_json((string)($row['meta_json'] ?? '{}')),
    ];

    return $cache[$idx];
}


function af_kb_get_race_parent_for_variant(string $variantKey, bool $activeOnly = true): ?array
{
    global $db;

    $variantKey = trim($variantKey);
    if ($variantKey === '') {
        return null;
    }

    $where = "to_type='" . $db->escape_string(AF_KB_TYPE_RACE_VARIANT) . "'"
        . " AND to_key='" . $db->escape_string($variantKey) . "'"
        . " AND from_type='" . $db->escape_string(AF_KB_TYPE_RACE) . "'"
        . " AND rel_type='" . $db->escape_string(AF_KB_REL_RACE_HAS_VARIANT) . "'";

    $relation = $db->fetch_array(
        $db->simple_select('af_kb_relations', '*', $where, ['order_by' => 'sortorder, id', 'order_dir' => 'ASC', 'limit' => 1])
    );

    if (!$relation) {
        return null;
    }

    $entryWhere = "type='" . $db->escape_string((string)$relation['from_type']) . "'"
        . " AND `key`='" . $db->escape_string((string)$relation['from_key']) . "'";
    if ($activeOnly) {
        $entryWhere .= ' AND active=1';
    }

    $race = $db->fetch_array($db->simple_select('af_kb_entries', '*', $entryWhere, ['limit' => 1]));
    if (!$race) {
        return null;
    }

    return [
        'relation_id' => (int)($relation['id'] ?? 0),
        'rel_type' => (string)($relation['rel_type'] ?? ''),
        'sortorder' => (int)($relation['sortorder'] ?? 0),
        'race' => $race,
    ];
}

function af_kb_get_race_variants(string $raceKey, bool $activeOnly = true): array
{
    global $db;

    $raceKey = trim($raceKey);
    if ($raceKey === '') {
        return [];
    }

    $where = "from_type='" . $db->escape_string(AF_KB_TYPE_RACE) . "'"
        . " AND from_key='" . $db->escape_string($raceKey) . "'"
        . " AND to_type='" . $db->escape_string(AF_KB_TYPE_RACE_VARIANT) . "'"
        . " AND rel_type='" . $db->escape_string(AF_KB_REL_RACE_HAS_VARIANT) . "'";

    $rows = [];
    $query = $db->simple_select('af_kb_relations', '*', $where, ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
    while ($relation = $db->fetch_array($query)) {
        $entryWhere = "type='" . $db->escape_string((string)$relation['to_type']) . "'"
            . " AND `key`='" . $db->escape_string((string)$relation['to_key']) . "'";
        if ($activeOnly) {
            $entryWhere .= ' AND active=1';
        }

        $variant = $db->fetch_array($db->simple_select('af_kb_entries', '*', $entryWhere, ['limit' => 1]));
        if (!$variant) {
            continue;
        }

        $rows[] = [
            'relation_id' => (int)($relation['id'] ?? 0),
            'rel_type' => (string)($relation['rel_type'] ?? ''),
            'sortorder' => (int)($relation['sortorder'] ?? 0),
            'variant' => $variant,
        ];
    }

    return $rows;
}

function af_kb_get_origin_parent_for_variant(string $variantKey, bool $activeOnly = true): ?array
{
    global $db;
    $variantKey = trim($variantKey);
    if ($variantKey === '') {
        return null;
    }

    $where = "to_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "'"
        . " AND to_key='" . $db->escape_string($variantKey) . "'"
        . " AND from_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "'"
        . " AND rel_type='" . $db->escape_string(AF_KB_REL_ORIGIN_HAS_VARIANT) . "'";
    $relation = $db->fetch_array($db->simple_select(
        'af_kb_relations', '*', $where,
        ['order_by' => 'sortorder, id', 'order_dir' => 'ASC', 'limit' => 1]
    ));
    if (!$relation) {
        return null;
    }

    $entryWhere = "type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "'"
        . " AND `key`='" . $db->escape_string((string)$relation['from_key']) . "'";
    if ($activeOnly) {
        $entryWhere .= ' AND active=1';
    }
    $origin = $db->fetch_array($db->simple_select('af_kb_entries', '*', $entryWhere, ['limit' => 1]));
    if (!$origin) {
        return null;
    }
    return [
        'relation_id' => (int)($relation['id'] ?? 0),
        'rel_type' => (string)($relation['rel_type'] ?? ''),
        'sortorder' => (int)($relation['sortorder'] ?? 0),
        'origin' => $origin,
    ];
}

function af_kb_get_origin_variants(string $originKey, bool $activeOnly = true): array
{
    global $db;
    $originKey = trim($originKey);
    if ($originKey === '') {
        return [];
    }

    $where = "from_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN) . "'"
        . " AND from_key='" . $db->escape_string($originKey) . "'"
        . " AND to_type='" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "'"
        . " AND rel_type='" . $db->escape_string(AF_KB_REL_ORIGIN_HAS_VARIANT) . "'";
    $rows = [];
    $query = $db->simple_select('af_kb_relations', '*', $where, ['order_by' => 'sortorder, id', 'order_dir' => 'ASC']);
    while ($relation = $db->fetch_array($query)) {
        $entryWhere = "type='" . $db->escape_string(AF_KB_TYPE_ORIGIN_VARIANT) . "'"
            . " AND `key`='" . $db->escape_string((string)$relation['to_key']) . "'";
        if ($activeOnly) {
            $entryWhere .= ' AND active=1';
        }
        $variant = $db->fetch_array($db->simple_select('af_kb_entries', '*', $entryWhere, ['limit' => 1]));
        if ($variant) {
            $rows[] = [
                'relation_id' => (int)($relation['id'] ?? 0),
                'rel_type' => (string)($relation['rel_type'] ?? ''),
                'sortorder' => (int)($relation['sortorder'] ?? 0),
                'variant' => $variant,
            ];
        }
    }
    return $rows;
}

function af_kb_get_meta(string $type, string $key): array
{
    $entry = af_kb_get_entry($type, $key);
    return is_array($entry['meta'] ?? null) ? $entry['meta'] : [];
}

function af_kb_resolve_title(string $type, string $key, string $lang = 'ru'): string
{
    $entry = af_kb_get_entry($type, $key);
    if (!$entry) {
        return $key;
    }

    if ($lang === 'en' && !empty($entry['title_en'])) {
        return (string)$entry['title_en'];
    }

    return (string)($entry['title_ru'] ?: $entry['title_en'] ?: $key);
}

function af_kb_list(string $type, array $opts = []): array
{
    global $db;

    $page = max(1, (int)($opts['page'] ?? 1));
    $perpage = max(1, min(200, (int)($opts['perpage'] ?? 50)));
    $activeOnly = array_key_exists('active_only', $opts) ? (bool)$opts['active_only'] : true;

    $where = "type='".$db->escape_string($type)."'";
    if ($activeOnly) {
        $where .= " AND active=1";
    }

    if (!empty($opts['q'])) {
        $q = $db->escape_string((string)$opts['q']);
        $where .= " AND (`key` LIKE '%{$q}%' OR title_ru LIKE '%{$q}%' OR title_en LIKE '%{$q}%')";
    }

    $rows = [];
    $query = $db->simple_select('af_kb_entries', '*', $where, [
        'order_by' => 'sortorder, `key`',
        'order_dir' => 'ASC',
        'limit_start' => ($page - 1) * $perpage,
        'limit' => $perpage,
    ]);

    while ($row = $db->fetch_array($query)) {
        $rows[] = [
            'type' => (string)$row['type'],
            'key' => (string)$row['key'],
            'title_ru' => (string)$row['title_ru'],
            'title_en' => (string)$row['title_en'],
            'item_kind' => (string)($row['item_kind'] ?? ''),
            'meta' => af_kb_decode_json((string)($row['meta_json'] ?? '{}')),
        ];
    }

    return $rows;
}

/** Presentation mapping only; profile data and resolver contracts stay dynamic. */
function af_kb_character_info_icon(string $field): string
{
    $icons = ['character_name_ru'=>'fa-user','character_prototype'=>'fa-id-card','character_nicknames'=>'fa-user-tag','character_gen'=>'fa-venus-mars','character_origin'=>'fa-dna','character_origin_variant'=>'fa-layer-group','character_archetype'=>'fa-shield-halved','character_faction'=>'fa-users','character_weapon'=>'fa-khanda','character_age'=>'fa-calendar','character_height'=>'fa-ruler-vertical','character_weight'=>'fa-weight-scale','character_activity'=>'fa-briefcase'];
    return $icons[$field] ?? 'fa-tag';
}

/** KB management menus adapt the existing Wanted dossier mouse/keyboard contract. */
function af_kb_character_detail_menu_script(): string {
 return '<script>(function(){if(window.afCharacterDetailMenuBound)return;window.afCharacterDetailMenuBound=true;var selector=".af-ac-character-menu";function menuRoot(node){var panel=node.closest&&node.closest("[data-af-kb-dropdown]");return panel&&panel.afKbRoot||node.closest&&node.closest(selector);}function position(root){var button=root.querySelector(".af-ac-character-menu__toggle"),panel=root.afKbPanel;if(!button||!panel)return;var r=button.getBoundingClientRect();panel.style.maxHeight=Math.max(80,window.innerHeight-24)+"px";var p=panel.getBoundingClientRect(),top=r.bottom+6;if(top+p.height>window.innerHeight-12&&r.top-p.height-6>=12)top=r.top-p.height-6;top=Math.max(12,Math.min(top,window.innerHeight-92));panel.style.left=Math.max(12,Math.min(r.right-p.width,window.innerWidth-p.width-12))+"px";panel.style.top=top+"px";panel.style.maxHeight=Math.max(80,window.innerHeight-top-12)+"px";}function setOpen(root,open,focusFirst){if(!root)return;var button=root.querySelector(".af-ac-character-menu__toggle"),panel=root.afKbPanel||root.querySelector(".af-ac-character-menu__panel");if(!button||!panel)return;root.afKbPanel=panel;panel.afKbRoot=root;button.setAttribute("aria-expanded",open?"true":"false");if(open){if(panel.showPopover){panel.setAttribute("popover","manual");panel.hidden=false;if(!panel.matches(":popover-open"))panel.showPopover();}else{if(!root.afKbPlaceholder){root.afKbPlaceholder=document.createComment("kb-menu");panel.replaceWith(root.afKbPlaceholder);document.body.appendChild(panel);}panel.hidden=false;}position(root);}else{if(panel.hidePopover&&panel.matches(":popover-open"))panel.hidePopover();panel.hidden=true;if(root.afKbPlaceholder){root.afKbPlaceholder.replaceWith(panel);root.afKbPlaceholder=null;}}if(open&&focusFirst){var first=panel.querySelector("[role=menuitem]:not([disabled])");if(first)first.focus();}}function closeAll(except){document.querySelectorAll(selector).forEach(function(root){if(root!==except)setOpen(root,false,false);});}document.addEventListener("click",function(event){var button=event.target.closest&&event.target.closest(".af-ac-character-menu__toggle");if(button){var root=button.closest(selector),opening=button.getAttribute("aria-expanded")!=="true";closeAll(root);setOpen(root,opening,opening);return;}var item=event.target.closest&&event.target.closest(".af-ac-character-menu__item");if(item){var itemRoot=menuRoot(item);setOpen(itemRoot,false,false);if(event.defaultPrevented&&itemRoot)itemRoot.querySelector(".af-ac-character-menu__toggle").focus();return;}if(!(menuRoot(event.target)))closeAll(null);});document.addEventListener("keydown",function(event){var root=menuRoot(event.target);if(!root)return;var button=root.querySelector(".af-ac-character-menu__toggle"),panel=root.afKbPanel||root.querySelector(".af-ac-character-menu__panel"),items=panel?Array.prototype.slice.call(panel.querySelectorAll("[role=menuitem]:not([disabled])")):[],index=items.indexOf(event.target);if(event.key==="Escape"){event.preventDefault();setOpen(root,false,false);button.focus();return;}if((event.key==="ArrowDown"||event.key==="ArrowUp")&&event.target===button){event.preventDefault();setOpen(root,true,false);if(items.length)items[event.key==="ArrowDown"?0:items.length-1].focus();return;}if(index<0||!items.length)return;if(event.key==="ArrowDown"||event.key==="ArrowUp"){event.preventDefault();items[(index+(event.key==="ArrowDown"?1:items.length-1))%items.length].focus();}else if(event.key==="Home"){event.preventDefault();items[0].focus();}else if(event.key==="End"){event.preventDefault();items[items.length-1].focus();}});document.addEventListener("focusin",function(event){if(!(menuRoot(event.target)))closeAll(null);});window.addEventListener("resize",function(){closeAll(null);});document.addEventListener("scroll",function(event){if(event.target.closest&&event.target.closest("[data-af-kb-dropdown]"))return;document.querySelectorAll(selector).forEach(function(root){if(root.querySelector(".af-ac-character-menu__toggle").getAttribute("aria-expanded")==="true")position(root);});},true);})();</script>';
}

/** Shared Character view/menu markup; the caller supplies permission-checked actions. */
function af_kb_character_actions_menu(string $actions, string $id): string
{
    if (trim($actions) === '') return '';
    $actions = str_replace('class="af-kb-btn ', 'role="menuitem" class="af-ac-character-menu__item af-kb-btn ', $actions);
    $actions = str_replace('class="af-kb-btn"', 'role="menuitem" class="af-ac-character-menu__item af-kb-btn"', $actions);
    $actions = str_replace('class="af-kb-help-link"', 'role="menuitem" class="af-ac-character-menu__item af-kb-help-link"', $actions);
    $id = htmlspecialchars_uni($id);
    $menuLabel = htmlspecialchars_uni(af_kb_is_ru() ? 'Действия управления' : 'Management actions');
    return '<div class="af-ac-character-menu"><button class="af-ac-character-menu__toggle" id="' . $id . '-toggle" type="button" aria-label="' . $menuLabel . '" aria-haspopup="menu" aria-expanded="false" aria-controls="' . $id . '"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></button><div class="af-ac-character-menu__panel" data-af-kb-dropdown id="' . $id . '" role="menu" aria-labelledby="' . $id . '-toggle" hidden>' . $actions . '</div></div>';
}
