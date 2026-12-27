<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedinventory/modules/Implants.php';
require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/CyberneticLoad.php';

/** Call only after checking access to the sheet and its source. */
function af_cs_implant_projection(int $uid, int $sheetId, ?array $origin, array $baseStats = []): ?array
{
    if ($uid < 1 || $sheetId < 1 || !af_is_addon_enabled('advancedinventory') || !af_is_addon_enabled('knowledgebase')
        || !af_advinv_implant_storage_ready()) return null;
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    $installed = af_advinv_installed_implants($uid,$sheetId);
    $anatomy = $origin ? af_kb_anatomy_resolve($origin['key'],$origin['rules'],$origin['version']) : null;
    if (!$installed && $anatomy === null) return null;
    if (!empty($anatomy['capacity_stats'])) $anatomy = af_cs_implant_capacity($anatomy,$baseStats);
    $occupied = [];
    foreach ($installed as $implant) {
        $size = $implant['definition']['rules']['size'] ?? null;
        if ($size === null || (array_key_exists($implant['slot'],$occupied) && $occupied[$implant['slot']] === null)) {
            $occupied[$implant['slot']] = null;
        } else {
            $occupied[$implant['slot']] = ($occupied[$implant['slot']] ?? 0) + $size;
        }
    }
    foreach ($installed as $id=>&$implant) {
        $rules = $implant['definition']['rules'] ?? null;
        $slot = $anatomy['slots'][$implant['slot']] ?? null;
        $valid = $rules && $slot && isset($occupied[$implant['slot']]) && $occupied[$implant['slot']] <= $slot['capacity']
            && in_array($implant['slot'],$rules['slots'],true) && in_array($rules['category'],$slot['categories'],true)
            && (empty($rules['origins']) || in_array($origin['key'],$rules['origins'],true));
        if ($valid) {
            foreach ($installed as $otherId=>$other) {
                if ($id === $otherId) continue;
                if (in_array($other['key'],$rules['excludes'] ?? [],true)
                    || in_array($implant['key'],$other['definition']['rules']['excludes'] ?? [],true)) {
                    $valid = false;
                    break;
                }
            }
        }
        $implant['eligible'] = (bool)$valid;
    }
    unset($implant);
    return ['anatomy'=>$anatomy,'installed'=>$installed,'occupied'=>$occupied,'load'=>AF_ACS_CyberneticLoad::project($installed,$anatomy)];
}

/** Capacity terms read only the verified pre-loadout base, so an implant cannot increase its own allowance. */
function af_cs_implant_capacity(array $anatomy, array $baseStats): array
{
    require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';
    $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Maximum,'implant_capacity');
    $policy = new AF_ACS_MechanicalPolicy($property,'acs-implant-capacity.v1','load','load_units','percent','factor',
        'half_up','integer',min:0,max:2147483647);
    $rows = [];
    $registry = af_kb_arpg_character_stat_registry();
    try {
        foreach ($anatomy['capacity_stats'] as $key=>$factor) {
            $field = $registry[$key]['vm_field'];
            $value = AF_ACS_Numeric::number($baseStats[$field] ?? null);
            $rows[] = new AF_ACS_MechanicalModifier($property,AF_ACS_MechanicalOperation::Flat,$value*$factor,
                'load_units','load',0,'anatomy','capacity_stats.'.$key);
        }
        $base = AF_ACS_Numeric::number($anatomy['capacity'] ?? null);
        $pin = ['declared_version'=>'1','fingerprint'=>af_kb_arpg_acs_fingerprint($anatomy['pins'])];
        $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Origin,'anatomy:capacity',$pin);
        $input = new AF_ACS_MechanicalInput($source,$rows);
        $result = (new AF_ACS_MechanicalPropertiesService())->readDraft([$property->id()=>$base],[$input],[$policy])->serverData();
        $anatomy['capacity'] = $result['properties'][$property->id()] ?? null;
        $anatomy['capacity_provenance'] = $result['provenance'][$property->id()] ?? [];
    } catch (DomainException $error) {
        $anatomy['capacity'] = null;
    }
    return $anatomy;
}

function af_cs_active_implant_sources(array $installed): array
{
    $sources = [];
    foreach ($installed as $implant) {
        if (!$implant['eligible'] || !$implant['active'] || !$implant['functional'] || !$implant['definition']) continue;
        $definition = $implant['definition'];
        $sources[] = ['id'=>'implant:'.$implant['id'],'kind'=>'implant','key'=>$definition['key'],
            'version'=>$definition['definition_version'],'rules'=>$definition['mechanics']];
    }
    return $sources;
}

function af_cs_implant_competencies(int $sheetId, array $installed): array
{
    require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/CompetencySource.php';
    $sources = $policies = [];
    foreach ($installed as $implant) {
        $definition = $implant['definition'];
        if (!$definition || empty($definition['rules']['competencies'])) continue;
        $contributions = [];
        foreach ($definition['rules']['competencies'] as $bonus) {
            $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Competence,$bonus['key']);
            $policies[$property->id()] ??= new AF_ACS_MechanicalPolicy($property,'acs-implant-competence.v1','check',
                'competence_points','percent','factor','none','number',min:0);
            $contributions[] = new AF_ACS_CompetencyContribution($bonus['key'],$bonus['definition_version'],
                new AF_ACS_MechanicalModifier($property,AF_ACS_MechanicalOperation::Flat,$bonus['amount'],'competence_points',
                    'check',0,'implant','competencies.'.$bonus['key']),publicModifierPresence:true);
        }
        $reason = !$implant['eligible'] ? 'implant_requirements_unmet' : (!$implant['active'] ? 'implant_inactive'
            : (!$implant['functional'] ? 'implant_damaged' : null));
        $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Implant,'implant:'.$implant['id'],
            $definition['definition_version'],excludedReason:$reason);
        $sources[] = new AF_ACS_CompetencySource($sheetId,$source,$contributions,
            new AF_ACS_ImplantMechanicalState(true,$implant['active'],$implant['functional']));
    }
    return [$sources,$policies];
}

function af_cs_cybernetic_label(string $key): string
{
    global $lang;
    static $labels;
    $labels ??= (require __DIR__.'/../manifest.php')['lang'];
    $locale = ($lang->language ?? '') === 'russian' ? 'russian' : 'english';
    return $labels[$locale]['front']['af_cs_cybernetic_'.$key];
}

/** Private summary in the existing ARPG panel. The KB chip uses the canonical modal. */
function af_cs_cybernetic_panel(array $sheet, array $profile): string
{
    if (!af_is_addon_enabled('advancedinventory') || !af_is_addon_enabled('knowledgebase')
        || !af_advinv_implant_storage_ready()) return '';
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    $key = af_charactersheets_arpg_profile_choice($profile,'character_origin','character_race');
    $definition = is_string($key) && $key !== '' ? af_kb_specialization_owner_definition('arpg_origin',$key,false) : null;
    $origin = $definition ? ['key'=>$key,'rules'=>$definition['rules'],'version'=>$definition['definition_version']] : null;
    $anatomy = $origin ? af_kb_anatomy_resolve($origin['key'],$origin['rules'],$origin['version']) : null;
    if (!empty($anatomy['capacity_stats'])) {
        af_charactersheets_require_modules(['combat_snapshot']);
        $snapshot = af_charactersheets_prepare_combat_snapshot((int)$sheet['id'],(int)$sheet['uid']);
        $view = $snapshot['cybernetics'] ?? null;
    } else {
        $view = af_cs_implant_projection((int)$sheet['uid'],(int)$sheet['id'],$origin);
    }
    if ($view === null) return '';

    $escape = 'htmlspecialchars_uni';
    $locale = af_kb_is_ru() ? 'ru' : 'en';
    $label = static fn(string $key): string => htmlspecialchars_uni(af_cs_cybernetic_label($key));
    $load = $view['load'];
    $html = '<section class="af-cs-arpg-panel"><h2>'.$label('title').'</h2><p>'.$label($load['state']);
    if ($load['percent'] !== null) {
        $html .= ' · '.$load['used'].' / '.$load['capacity'].' · '.number_format($load['percent'],1).' %'
            .' · '.implode(' / ',$load['thresholds']).' %';
    }
    $html .= '</p>';
    $groups = [];
    foreach ($view['anatomy']['slots'] ?? [] as $slot=>$definition) {
        $groups[$definition['area']][$slot] = $definition;
    }
    $bySlot = [];
    foreach ($view['installed'] as $implant) $bySlot[$implant['slot']][] = $implant;
    foreach ($groups as $slots) {
        $html .= '<ul>';
        foreach ($slots as $slot=>$definition) {
            $used = array_key_exists($slot,$view['occupied']) ? $view['occupied'][$slot] : 0;
            $html .= '<li>'.$escape($definition['name'][$locale]).' · '.($used ?? '—').' / '.$definition['capacity'];
            if (!empty($bySlot[$slot])) {
                $html .= '<ul>';
                foreach ($bySlot[$slot] as $implant) $html .= af_cs_cybernetic_item_html($implant,$load);
                $html .= '</ul>';
                unset($bySlot[$slot]);
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
    }
    if ($bySlot) {
        $html .= '<h3>'.$label('unavailable_slot').'</h3><ul>';
        foreach ($bySlot as $items) {
            foreach ($items as $implant) $html .= af_cs_cybernetic_item_html($implant,$load);
        }
        $html .= '</ul>';
    }
    return $html.'</section>';
}

function af_cs_cybernetic_item_html(array $implant, array $load): string
{
    $label = static fn(string $key): string => htmlspecialchars_uni(af_cs_cybernetic_label($key));
    $key = $implant['key'];
    $title = $implant['title'] ? '<a class="af-kb-chip" data-kb-type="arpg_item" data-kb-key="'.htmlspecialchars_uni($key)
        .'" href="'.htmlspecialchars_uni(af_kb_url(['type'=>'arpg_item','key'=>$key])).'">'.htmlspecialchars_uni($implant['title']).'</a>'
        : $label('unavailable_item');
    $activity = $label($implant['active'] ? 'active' : 'inactive');
    $health = $label($implant['functional'] ? 'functional' : 'damaged');
    $units = $load['contributions'][$implant['id']] ?? null;
    return '<li>'.$title.' · '.$activity.' · '.$health.($implant['eligible'] ? '' : ' · '.$label('unavailable'))
        .($units !== null ? ' · '.$label('load').' '.$units : '').'</li>';
}
