<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/arpg_stats.php';
require_once __DIR__.'/calculator.php';
require_once __DIR__.'/experience.php';
require_once AF_ADDONS.'advancedcombatsystem/modules/Application/SpecializationService.php';
require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';

/** Server-only context for a new application, before applying proposed specializations. */
function af_cs_specialization_draft_context(string $classKey, array $inputs = []): AF_ACS_SpecializationContext
{
    $learned = [];
    if ($inputs) {
        $baseline = (new AF_ACS_MechanicalPropertiesService())->readDraft([], $inputs, []);
        foreach ($baseline->serverData()['properties'] ?? [] as $key => $value) {
            if (str_starts_with($key,'learned_rank.')) $learned[substr($key,13)] = AF_ACS_CompetenceRank::from($value['value']);
        }
    }
    return new AF_ACS_SpecializationContext($classKey, af_charactersheets_compute_level(0)['level'], $learned);
}

/** The ATF caller verifies the form ACL before submitting KB choices to this read-only projection. */
function af_cs_specialization_draft_base(string $originKey, string $variantKey, string $classKey, int $level): ?array
{
    $class = af_kb_specialization_owner_definition('arpg_archetype', $classKey, false);
    $origin = $originKey !== '' ? af_kb_specialization_owner_definition('arpg_origin', $originKey, false) : null;
    $variant = $variantKey !== '' ? af_kb_specialization_owner_definition('arpg_origin_variant', $variantKey, false) : null;
    if (!$class || !$origin || ($variantKey !== '' && (!$variant
        || (af_kb_get_origin_parent_for_variant($variantKey, true)['origin']['key'] ?? null) !== $originKey))) return null;

    $rules = [$origin['rules'], $variant['rules'] ?? [], $class['rules']];
    $projection = af_charactersheets_arpg_base_projection(['character_level'=>$level], [], ...$rules);
    $base = $projection['stats'];
    $properties = [];
    $modifierTargets = af_kb_arpg_origin_modifier_stat_definitions();
    foreach (af_kb_arpg_character_stat_registry() as $key => $entry) {
        $field = $entry['vm_field'];
        if (!isset($base[$field]) || !is_finite((float)$base[$field]) || $base[$field] < 0) continue;
        $ownerField = $key === 'speed' ? 'movement_speed' : ($modifierTargets[$key]['origin_field'] ?? '');
        $provided = $key === 'accuracy' || $key === 'status_resist';
        foreach ($key === 'speed' ? array_slice($rules, 0, 2) : $rules as $rule) {
            $provided = $provided || ($ownerField !== '' && is_numeric($rule[$ownerField] ?? null));
        }
        if ($provided) $properties['combat.'.($entry['acs_key'] ?? $key)] = $base[$field];
    }
    if (isset($properties['combat.hp'])) $properties['maximum.hp'] = $properties['combat.hp'];
    // Only compute an EP maximum when the origin or class actually declares base EP.
    if (isset($rules[0]['base_ep']) || isset($rules[2]['base_ep'])) {
        $sources = [];
        foreach (['origin'=>$origin,'origin_variant'=>$variant,'archetype'=>$class] as $kind=>$definition) {
            if ($definition !== null) $sources[] = ['kind'=>$kind,'id'=>$kind.':'.$definition['entry']['key'],
                'version'=>$definition['definition_version'],'rules'=>$definition['rules']];
        }
        $energy = af_charactersheets_calculate_max_ep($sources);
        if ($energy['status'] === 'ready') $properties['maximum.ep'] = $energy['ep_max'];
    }
    return $properties;
}

/** Output is trusted server data. The form owner applies its own allowlisted presentation. */
function af_cs_specialization_draft_preview(?array $base, AF_ACS_SpecializationResult $selection, array $inputs = []): ?array
{
    if (!$selection->ready()) return null;
    foreach ($selection->inputs as $input) {
        $evidence = $input->definitionEvidence;
        foreach ($input->contributions as $row) {
            $property = $row->property->id();
            // Competence always has a derived base evaluated by the resolver after learned grants.
            if ($row instanceof AF_ACS_MechanicalModifier && $row->property->kind !== AF_ACS_MechanicalPropertyKind::Competence
                && !array_key_exists($property, $base ?? [])) {
                $evidence[$property] = new AF_ACS_MechanicalDefinitionEvidence($input->source->version, 'draft_base_unavailable');
            }
        }
        $inputs[] = new AF_ACS_MechanicalInput($input->source, $input->contributions, $input->implant, $evidence);
    }
    $result = (new AF_ACS_MechanicalPropertiesService())->readDraft($base ?? [], $inputs, $selection->policies);
    return $result->jsonSerialize()['ready'] ? $result->serverData() : null;
}
