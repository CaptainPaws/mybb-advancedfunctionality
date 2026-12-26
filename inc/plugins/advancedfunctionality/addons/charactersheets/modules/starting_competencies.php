<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedthreadfields/modules/specializations.php';

/** The caller has verified access to the sheet and its source application. */
function af_cs_starting_competency_sources(int $tid, int $sheetId, ?string $classKey = null): array
{
    if (!af_is_addon_enabled('advancedthreadfields') || empty(af_charactersheets_get_accept_row($tid)['accepted'])) return [];
    $raw = af_atf_cmp_stored($tid);
    if ($raw === '') return [];
    $record = af_atf_cmp_decode($raw);
    if ($record === null || ($classKey !== null && $classKey !== $record['class'])) {
        throw new AF_ACS_FormulaError('starting_competency_record_invalid','competence');
    }
    return AF_ACS_StartingCompetencies::sources($record, $sheetId, 'accepted-application:'.$tid);
}

/** Read-only eligibility. No account or sheet recreation can mint a second application identity. */
function af_cs_legacy_starting_status(array $sheet): string
{
    global $mybb;
    $uid = (int)($mybb->user['uid'] ?? 0);
    $tid = (int)($sheet['tid'] ?? 0);
    if ($tid < 1 || $uid < 1 || $uid !== (int)$sheet['uid'] || !af_atf_spec_boot()) return 'undetermined';

    $policy = AF_ACS_StartingCompetencyPolicy::fromSettings($mybb->settings);
    if (!$policy->valid || $policy->cutoff === null) return 'undetermined';
    $thread = af_cs_snapshot_source_thread($sheet,$uid);
    $accepted = af_charactersheets_get_accept_row($tid);
    if (!$thread || empty($accepted['accepted']) || $uid !== (int)$thread['uid']
        || $uid !== (int)($accepted['uid'] ?? 0)) return 'undetermined';
    if (af_atf_cmp_stored($tid) !== '') return 'application_selection';
    $acceptedAt = (int)($accepted['accepted_at'] ?? 0);
    if ($acceptedAt <= 0) return 'undetermined';
    if ($acceptedAt >= $policy->cutoff) return 'ineligible';

    $workflow = af_cwf_get_row($tid);
    if (!in_array($workflow['state'] ?? '', ['approved','accepted','transferred'], true)) return 'undetermined';
    $workflowAcceptedAt = (int)($workflow['accepted_at'] ?? 0);
    if ($workflowAcceptedAt > 0 && $workflowAcceptedAt !== $acceptedAt) return 'undetermined';
    // CharacterWorkflow currently authorizes application acceptance. It has no approved grant action for an accepted character.
    return 'approval_contract_required';
}

/** Read-only preview for a previously accepted application. The route has already verified CSRF. */
function af_cs_legacy_starting_preview(int $sheetId, string $raw): ?array
{
    global $db, $mybb;
    if (!$db->table_exists(AF_CS_SHEETS_TABLE)) return null;
    $sheet = $db->fetch_array($db->simple_select(AF_CS_SHEETS_TABLE,'*','id='.$sheetId,['limit'=>1]));
    if (!$sheet || af_cs_legacy_starting_status($sheet) !== 'approval_contract_required') return null;

    $uid = (int)$mybb->user['uid'];
    $snapshot = AF_ACS_MechanicalSnapshot::read($sheetId,$uid);
    $unavailable = ['limit'=>0,'items'=>[],'error'=>af_atf_cmp_label('configuration')];
    if (empty($snapshot['ready'])) return $unavailable;
    $class = null;
    foreach ($snapshot['sources'] as $definition) {
        if (($definition['type'] ?? null) === 'arpg_archetype') {
            $class = $definition;
            break;
        }
    }
    if ($class === null) return $unavailable;

    $specRaw = af_atf_spec_stored((int)$sheet['tid']);
    $saved = $specRaw === '' ? ['class'=>$class['key'],'items'=>[]] : af_atf_spec_decode($specRaw);
    if (!$saved || $saved['class'] !== $class['key']) return $unavailable;
    $service = new AF_ACS_SpecializationService();
    $specs = $service->validate(new AF_ACS_SpecializationContext($class['key'],
        (int)$snapshot['stat_provenance']['level']['value'], [], $class['version']), $saved['items']);
    if (!$specs->ready()) return $unavailable;
    $mechanics = new AF_ACS_MechanicalPropertiesService();
    $baseline = $mechanics->readSnapshot($snapshot,$specs->inputs,$specs->policies);
    if (!$baseline->jsonSerialize()['ready']) return $unavailable;
    $learned = [];
    $base = $baseline->serverData()['properties'];
    foreach ($base as $key=>$value) {
        if (str_starts_with($key,'learned_rank.') && $value['value'] > 0) $learned[substr($key,13)] = AF_ACS_CompetenceRank::from($value['value']);
    }

    $context = af_atf_cmp_context($class['key']);
    $health = af_atf_cmp_validate($context,[],learned:$learned);
    $handles = $health->error === null ? af_atf_cmp_handles($context,-$sheetId) : [];
    $tokens = af_atf_spec_tokens($raw);
    $items = $tokens === null ? null : af_atf_cmp_selection($tokens,$handles);
    $result = $health->error !== null ? $health : ($items === null ? new AF_ACS_StartingCompetencyResult('stale')
        : af_atf_cmp_validate($context,$items,learned:$learned));
    $starting = af_atf_cmp_public($context,$handles,$result->error,$learned);
    $starting['previous'] = af_atf_spec_public_grants($base)['competencies'];
    $preview = null;
    if ($result->error === null) {
        $inputs = af_atf_cmp_inputs($result->record,$context['catalog']);
        $candidate = $mechanics->readSnapshot($snapshot,[...$specs->inputs,...$inputs],$specs->policies);
        if ($candidate->jsonSerialize()['ready']) $preview = af_atf_spec_present_preview($base,$candidate->serverData());
        else $starting['error'] = af_atf_cmp_label('configuration');
    }
    return ['limit'=>0,'items'=>[], 'starting'=>$starting, 'preview'=>$preview];
}

function af_cs_starting_competencies_html(array $sheet): string
{
    global $mybb;
    if (!af_is_addon_enabled('advancedthreadfields') || !af_is_addon_enabled('advancedcombatsystem')
        || (int)($mybb->user['uid'] ?? 0) !== (int)$sheet['uid']) return '';

    $tid = (int)$sheet['tid'];
    if (af_atf_cmp_stored($tid) !== '' && !empty(af_charactersheets_get_accept_row($tid)['accepted'])) {
        $projection = af_charactersheets_read_competencies((int)$sheet['id'], (int)$mybb->user['uid'])->jsonSerialize();
        if (af_atf_spec_stored($tid) !== '') {
            $combined = af_charactersheets_preview_specializations((int)$sheet['id'], (int)$mybb->user['uid']);
            if ($combined->jsonSerialize()['ready']) {
                $data = $combined->serverData()['mechanics'];
                $public = af_atf_spec_present_preview(null,$data)['competencies'];
                $projection = ['ready'=>true,'competencies'=>array_map(static fn(array $row): array =>
                    $row + ['learned_rank'=>$row['rank']],$public)];
            }
        }
        if (!$projection['ready'] || !$projection['competencies']) return '';
        $html = '<section class="af-cs-arpg-panel"><h2>'.htmlspecialchars_uni(af_atf_cmp_label('title')).'</h2><ul>';
        foreach ($projection['competencies'] as $item) {
            $summary = [$item['title'],$item['category'],$item['learned_rank'],...($item['sources'] ?? [])];
            $html .= '<li><strong>'.htmlspecialchars_uni(implode(' · ', $summary)).'</strong><p>'
                .htmlspecialchars_uni($item['description']).'</p></li>';
        }
        return $html.'</ul></section>';
    }
    if (af_cs_legacy_starting_status($sheet) !== 'approval_contract_required') return '';
    $form = '<form><input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
        .af_atf_cmp_controls(af_atf_spec_form_attributes(0,0,0,af_atf_cmp_form_labels())
            .' data-legacy-sheet="'.(int)$sheet['id'].'"', 'starting', []).'</form>';
    return '<section class="af-cs-arpg-panel">'.af_atf_spec_asset_tags().'<details><summary>'
        .htmlspecialchars_uni(af_atf_cmp_label('title')).'</summary><p>'
        .htmlspecialchars_uni(af_atf_cmp_label('legacy_pending')).'</p>'.$form.'</details></section>';
}
