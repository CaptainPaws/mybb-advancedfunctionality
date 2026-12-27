<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedthreadfields/modules/specializations.php';
require_once AF_ADDONS.'characterworkflow/modules/legacy_competencies.php';

/** The caller has verified access to the sheet and its source application. */
function af_cs_starting_competency_sources(int $tid, int $sheetId, ?string $classKey = null): array
{
    if (!af_is_addon_enabled('advancedthreadfields') || empty(af_charactersheets_get_accept_row($tid)['accepted'])) return [];
    $raw = af_atf_cmp_stored($tid);
    $sources = [];
    if ($raw !== '') {
        $record = af_atf_cmp_decode($raw);
        if ($record === null || ($classKey !== null && $classKey !== $record['class'])) {
            throw new AF_ACS_FormulaError('starting_competency_record_invalid','competence');
        }
        $sources = AF_ACS_StartingCompetencies::sources($record,$sheetId,'accepted-application:'.$tid);
    }
    try {
        require_once AF_ADDONS.'characterworkflow/modules/competency_development.php';
        return [...$sources,...AF_CWF_LegacyCompetencies::sources($tid,$sheetId),...AF_CWF_CompetencyDevelopment::sources($tid,$sheetId)];
    } catch (RuntimeException $error) {
        throw new AF_ACS_FormulaError('legacy_starting_operation_unavailable','competence');
    }
}

/** The workflow verified the owning character and the authenticated viewer before entering this read. */
function af_cs_legacy_starting_context(array $sheet, ?AF_ACS_StartingCompetencyPolicy $historicalPolicy = null): ?array
{
    if (!af_is_addon_enabled('advancedinventory')) return null;
    $phase = null;
    $snapshot = af_cs_snapshot_read($sheet,['mechanical_projection'=>AF_ACS_MechanicalResult::VERSION],null,$phase);
    if (empty($snapshot['ready'])) return null;
    $class = null;
    foreach ($snapshot['sources'] as $definition) {
        if (($definition['type'] ?? null) === 'arpg_archetype') {
            $class = $definition;
            break;
        }
    }
    if ($class === null) return null;

    $specRaw = af_atf_spec_stored((int)$sheet['tid']);
    $saved = $specRaw === '' ? ['class'=>$class['key'],'items'=>[]] : af_atf_spec_decode($specRaw);
    if (!$saved || $saved['class'] !== $class['key']) return null;
    $service = new AF_ACS_SpecializationService();
    $specs = $service->validate(new AF_ACS_SpecializationContext($class['key'],
        (int)$snapshot['stat_provenance']['level']['value'], [], $class['version']), $saved['items']);
    if (!$specs->ready()) return null;
    $mechanics = new AF_ACS_MechanicalPropertiesService();
    $baseline = $mechanics->readSnapshot($snapshot,$specs->inputs,$specs->policies);
    if (!$baseline->jsonSerialize()['ready']) return null;
    $learned = [];
    $base = $baseline->serverData()['properties'];
    foreach ($base as $key=>$value) {
        if (str_starts_with($key,'learned_rank.') && $value['value'] > 0) $learned[substr($key,13)] = AF_ACS_CompetenceRank::from($value['value']);
    }

    $context = af_atf_cmp_context($class['key'],$historicalPolicy);
    if (!isset($context['definition']['definition_version'])
        || !af_kb_specialization_same_pin($class['version'],$context['definition']['definition_version'])) return null;
    return ['snapshot'=>$snapshot,'specializations'=>$specs,'catalog_context'=>$context,'base'=>$base,'learned'=>$learned];
}

/** Project only public descriptions and resolved ranks after the owner evaluator validated the proposal. */
function af_cs_legacy_starting_public(array $context, array $handles, AF_ACS_StartingCompetencyResult $result): array
{
    $catalog = $context['catalog_context'];
    $base = $context['base'];
    $learned = $context['learned'];
    $starting = af_atf_cmp_public($catalog,$handles,$result->error,$learned);
    $starting['previous'] = af_atf_spec_public_grants($base)['competencies'];
    $candidate = $result->record === null ? null : af_cs_legacy_starting_result($context,$result->record);
    $preview = $candidate === null ? null : af_atf_spec_present_preview($base,$candidate);
    if ($result->record !== null && $candidate === null) $starting['error'] = af_atf_cmp_label('configuration');
    return ['limit'=>0,'items'=>[], 'starting'=>$starting, 'preview'=>$preview];
}

function af_cs_legacy_starting_result(array $context, array $record): ?array
{
    $specs = $context['specializations'];
    $inputs = af_atf_cmp_inputs($record,$context['catalog_context']['catalog']);
    $candidate = (new AF_ACS_MechanicalPropertiesService())->readSnapshot($context['snapshot'],
        [...$specs->inputs,...$inputs],$specs->policies);
    return $candidate->jsonSerialize()['ready'] ? $candidate->serverData() : null;
}

function af_cs_starting_competencies_html(array $sheet): string
{
    global $mybb;
    if (!af_is_addon_enabled('advancedthreadfields') || !af_is_addon_enabled('advancedcombatsystem')
        || (int)($mybb->user['uid'] ?? 0) !== (int)$sheet['uid']) return '';

    $tid = (int)$sheet['tid'];
    $status = '';
    $operation = null;
    $available = false;
    $original = af_atf_cmp_stored($tid) !== '' && !empty(af_charactersheets_get_accept_row($tid)['accepted']);
    if (!$original && AF_CWF_LegacyCompetencies::enabled()) {
        try {
            $policy = AF_ACS_StartingCompetencyPolicy::fromSettings($mybb->settings);
            $ready = AF_CWF_CharacterOperationStore::ready();
            if ($ready || $policy->cutoff !== null) {
                $subject = AF_CWF_LegacyCompetencies::subject($tid,false);
                if ($subject) {
                    if ($ready) $operation = AF_CWF_LegacyCompetencies::read($tid);
                    $status = $operation?->state->value ?? '';
                    if ($operation?->action === AF_CWF_CharacterOperationAction::Correct) $status = 'corrected';
                    if ($status !== 'completed' && $status !== 'corrected' && $status !== 'pending'
                        && AF_CWF_LegacyCompetencies::eligible($subject,$policy)) {
                        $available = $ready && AF_CWF_LegacyCompetencies::mode() !== null;
                        if (!$available && $status === '') $status = 'operation_configuration';
                        if ($available && $status === '') $status = 'available';
                    }
                }
            }
        } catch (Throwable $error) {
            $status = 'operation_recovery_required';
        }
    }

    require_once AF_ADDONS.'characterworkflow/modules/competency_development.php';
    try {
        $developed = (bool)AF_CWF_CompetencyDevelopment::sources($tid,(int)$sheet['id']);
    } catch (RuntimeException $error) {
        $developed = false;
        $status = 'operation_recovery_required';
    }
    if (!$original && $status === '' && !$developed) return '';
    $html = '<section class="af-cs-arpg-panel"><h2>'.htmlspecialchars_uni(af_atf_cmp_label('title')).'</h2>';
    if ($status !== '') {
        require_once AF_ADDONS.'characterworkflow/modules/legacy_competencies_frontend.php';
        $html .= '<p role="status">'.htmlspecialchars_uni(af_cwf_cmp_label($status)).'</p>';
    }
    if ($original || $developed || $operation?->state === AF_CWF_CharacterOperationState::Completed) {
        $html .= af_cs_starting_competencies_summary($sheet,(int)$mybb->user['uid']);
    }
    if ($available) {
        $html .= af_cwf_cmp_picker((int)$sheet['id'],$tid);
    }
    return $html.'</section>';
}

function af_cs_starting_competencies_summary(array $sheet, int $uid): string
{
    $projection = null;
    require_once AF_ADDONS.'characterworkflow/modules/specialization_changes.php';
    try {
        $specializations = af_cwf_current_specializations((int)$sheet['tid'],(int)$sheet['id']);
    } catch (RuntimeException $error) {
        return '';
    }
    if ($specializations !== null) {
        $combined = af_charactersheets_preview_specializations((int)$sheet['id'],$uid);
        if ($combined->jsonSerialize()['ready']) {
            $public = af_atf_spec_present_preview(null,$combined->serverData()['mechanics'])['competencies'];
            $projection = ['ready'=>true,'competencies'=>array_map(static fn(array $row): array =>
                $row + ['learned_rank'=>$row['rank']],$public)];
        }
    }
    $projection ??= af_charactersheets_read_competencies((int)$sheet['id'],$uid)->jsonSerialize();
    if (!$projection['ready'] || !$projection['competencies']) return '';
    $html = '<ul>';
    foreach ($projection['competencies'] as $item) {
        $summary = [$item['title'],$item['category'],$item['learned_rank'],...($item['sources'] ?? [])];
        $html .= '<li><strong>'.htmlspecialchars_uni(implode(' · ', $summary)).'</strong><p>'
            .htmlspecialchars_uni($item['description']).'</p></li>';
    }
    return $html.'</ul>';
}
