<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

/** Resolve the typed stage once, after legacy sources. EP keeps its dedicated finalizer. */
function af_cs_apply_development_modifiers(array $stats, array $developmentSources, array $specializations): array
{
    $base = $fields = $policies = $inputs = [];
    $invalid = false;
    foreach ($specializations as $input) {
        $numeric = array_values(array_filter($input->contributions,static fn($row): bool =>
            $row instanceof AF_ACS_MechanicalModifier && $row->property->id() !== 'maximum.ep'));
        if ($numeric) $inputs[] = new AF_ACS_MechanicalInput($input->source,$numeric);
    }
    foreach ($developmentSources as $source) {
        $rows = $source['rules']['math_modifiers'] ?? [];
        if (!$rows || !is_array($rows)) continue;
        require_once AF_ADDONS.'knowledgebase/modules/arpg_specialization.php';
        require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';
        $kind = match ($source['kind']) {
            'implant'=>AF_ACS_MechanicalSourceKind::Implant,
            'rules'=>AF_ACS_MechanicalSourceKind::Rules,
            default=>AF_ACS_MechanicalSourceKind::Talent,
        };
        $implant = $kind === AF_ACS_MechanicalSourceKind::Implant ? new AF_ACS_ImplantMechanicalState(true,true,true) : null;
        $modifiers = [];
        foreach ($rows as $index=>$row) {
            $target = is_array($row) ? af_kb_specialization_modifier_target($row) : null;
            if ($target === null) {
                $invalid = true;
                continue;
            }
            if ($target['key'] === 'ep') continue;
            try {
                $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::from($target['category']),$target['key']);
                $row['stat_key'] = $target['key'];
                $modifiers[] = AF_ACS_MechanicalModifier::fromKb($property,$row,$kind->value,'math_modifiers.'.$index);
            } catch (DomainException $error) {
                $invalid = true;
            }
        }
        if ($modifiers) $inputs[] = new AF_ACS_MechanicalInput(
            new AF_ACS_MechanicalSource($kind,$source['id'],$source['version']),$modifiers,$implant);
    }
    if (!$inputs) return ['stats'=>$stats,'trace'=>[],'invalid'=>$invalid];

    foreach (af_kb_arpg_character_stat_registry() as $key=>$definition) {
        $property = $key === 'hp' ? 'maximum.hp' : 'combat.'.($definition['acs_key'] ?? $key);
        $field = $definition['vm_field'];
        if (!array_key_exists($field,$stats)) continue;
        $fields[$property] = $field;
        $base[$property] = $stats[$field];
    }
    foreach ($inputs as $index=>$input) {
        $rows = [];
        foreach ($input->contributions as $modifier) {
            $property = $modifier->property->id();
            if (!isset($fields[$property])) {
                $invalid = true;
                continue;
            }
            $policies[$property] ??= new AF_ACS_MechanicalPolicy($modifier->property,'acs-development-stat.v1','stat',
                'stat_points','percent','factor','none','number',min:0);
            $rows[] = $modifier;
        }
        $inputs[$index] = new AF_ACS_MechanicalInput($input->source,$rows,$input->implant);
    }
    $result = (new AF_ACS_MechanicalPropertiesService())->readDraft($base,$inputs,array_values($policies));
    if (!$result->jsonSerialize()['ready']) return ['stats'=>$stats,'trace'=>[],'invalid'=>true];
    $data = $result->serverData();
    $trace = [];
    foreach ($data['properties'] as $property=>$value) {
        if (!isset($policies[$property])) continue;
        $stats[$fields[$property]] = $value;
        $trace[$property] = ['before'=>$base[$property],'after'=>$value,'provenance'=>$data['provenance'][$property] ?? []];
    }
    return ['stats'=>$stats,'trace'=>$trace,'invalid'=>$invalid];
}

/** Keep specialization EP in the same retained calculation as equipment and talents. */
function af_cs_specialization_ep_sources(array $inputs): array
{
    $sources = [];
    foreach ($inputs as $input) {
        $rows = [];
        foreach ($input->contributions as $modifier) {
            if (!$modifier instanceof AF_ACS_MechanicalModifier || $modifier->property->id() !== 'maximum.ep') continue;
            $row = $modifier->resolverRow('ep');
            $row['condition_ref'] = $modifier->conditionRef;
            $rows[] = $row;
        }
        if ($rows) $sources[] = ['id'=>$input->source->id,'kind'=>'specialization','key'=>substr($input->source->id,15),
            'version'=>$input->source->version,'rules'=>['math_modifiers'=>$rows]];
    }
    return $sources;
}
