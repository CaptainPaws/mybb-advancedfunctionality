<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/CompetencySource.php';
require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';

final class AF_CS_CompetencyProjection implements JsonSerializable
{
    public function __construct(private readonly bool $ready, private readonly array $public,
        private readonly array $server) {}

    public function serverData(): array { return $this->server; }

    public function jsonSerialize(): array
    {
        return ['ready'=>$this->ready, 'competencies'=>$this->public];
    }
}

/** The caller supplies only versioned inputs from authorized owners, never a submitted client build. */
function af_cs_read_competencies(int $sheetId, int $actorUid, array $keys, array $sources, array $policies,
    array $conditionFacts, array $scopes): AF_CS_CompetencyProjection
{
    global $db, $mybb;
    $blocked = static fn(string $code): AF_CS_CompetencyProjection =>
        new AF_CS_CompetencyProjection(false, [], ['diagnostics'=>[['code'=>$code]]]);
    if ($sheetId < 1 || $actorUid < 1 || $actorUid !== (int)($mybb->user['uid'] ?? 0)) return $blocked('access_denied');
    foreach (['charactersheets','knowledgebase','advancedcombatsystem'] as $addon) {
        if (!function_exists('af_is_addon_enabled') || !af_is_addon_enabled($addon)) {
            return $blocked('dependency_unavailable');
        }
    }
    if (!is_object($db) || !$db->table_exists(AF_CS_SHEETS_TABLE)) return $blocked('access_denied');
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    $sheet = $db->fetch_array($db->simple_select(AF_CS_SHEETS_TABLE, '*', 'id='.$sheetId, ['limit'=>1]));
    if (!is_array($sheet) || !af_cs_snapshot_source_thread($sheet, $actorUid)) return $blocked('access_denied');

    try {
        $sources = [...$sources, ...af_cs_starting_competency_sources((int)$sheet['tid'], $sheetId)];
    } catch (AF_ACS_FormulaError $error) {
        return new AF_CS_CompetencyProjection(false, [], ['diagnostics'=>[$error->diagnostic()]]);
    }
    require_once __DIR__.'/implants.php';
    if (af_is_addon_enabled('advancedinventory') && af_advinv_implant_storage_ready()
        && af_advinv_installed_implants((int)$sheet['uid'],$sheetId)) {
        $snapshot = af_cs_snapshot_read($sheet,['mechanical_projection'=>AF_ACS_MechanicalResult::VERSION]);
        if (empty($snapshot['ready'])) return $blocked('implant_context_unavailable');
        [$implants,$implantPolicies] = af_cs_implant_competencies($sheetId,$snapshot['cybernetics']['installed'] ?? []);
        $sources = [...$sources,...$implants];
        $existingPolicies = array_map(static fn(AF_ACS_MechanicalPolicy $policy): string => $policy->property->id(),$policies);
        $policies = [...$policies,...array_values(array_diff_key($implantPolicies,array_fill_keys($existingPolicies,true)))];
    }
    foreach ($sources as $source) {
        if (!$source instanceof AF_ACS_CompetencySource || $source->sheetId !== $sheetId) {
            return $blocked('competency_source_binding_invalid');
        }
        foreach ($source->contributions as $contribution) $keys[] = $contribution->key;
    }
    $catalog = af_kb_read_competencies($keys, true);
    $definitions = $catalog['definitions'];
    if ($catalog['error'] !== null) return $blocked($catalog['error']);

    $byKey = [];
    foreach ($catalog['diagnostics'] as $diagnostic) {
        if (isset($diagnostic['key'])) $byKey[$diagnostic['key']] = $diagnostic['code'];
    }
    try {
        $inputs = [];
        foreach ($sources as $source) $inputs[] = $source->mechanicalInput($definitions, $byKey);
        $result = (new AF_ACS_MechanicalPropertiesService())->resolveCompetencies(
            array_map('strval', array_keys($definitions)), $inputs, $policies, $conditionFacts, $scopes);
    } catch (AF_ACS_FormulaError $error) {
        return new AF_CS_CompetencyProjection(false, [], ['diagnostics'=>[$error->diagnostic()]]);
    }
    $data = $result->serverData();
    if (!$result->jsonSerialize()['ready']) return new AF_CS_CompetencyProjection(false, [], $data);

    $public = [];
    foreach ($definitions as $key => $definition) {
        if (!$definition['public']) continue;
        $rank = $data['properties']['learned_rank.'.$key]['rank'];
        $row = ['title'=>$definition['title'], 'category'=>$definition['category'],
            'description'=>trim(strip_tags($definition['description'])),
            'learned_rank'=>af_kb_competency_label('rank_'.strtolower($rank))];
        $labels = [];
        foreach ($data['provenance']['learned_rank.'.$key] ?? [] as $contribution) {
            if (!$contribution['applicable'] && $contribution['exclusion_reason'] !== 'rank_not_selected') continue;
            $label = match ($contribution['source_id']) {
                'starting-competencies:general','legacy-starting-competencies:general'=>'general',
                'starting-competencies:class','legacy-starting-competencies:class'=>'class',
                'starting-competencies:grant','legacy-starting-competencies:grant'=>'grant',
                default=>($contribution['source_type'] === 'specialization' ? 'specialization' : 'previous'),
            };
            $labels[$label] = af_atf_cmp_label($label);
        }
        if ($labels) $row['sources'] = array_values($labels);
        foreach ($data['provenance']['competence.'.$key] ?? [] as $contribution) {
            if ($contribution['applicable'] && isset($contribution['group']) && !empty($contribution['public_modifier_presence'])) {
                $row['has_modifiers'] = true;
                break;
            }
        }
        $public[] = $row;
    }
    return new AF_CS_CompetencyProjection(true, $public, $data + [
        'definitions'=>$definitions, 'diagnostics'=>$catalog['diagnostics'],
    ]);
}
