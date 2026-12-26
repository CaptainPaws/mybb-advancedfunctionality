<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';
require_once AF_ADDONS.'advancedcombatsystem/modules/Application/SpecializationService.php';

final class AF_CS_SpecializationPreview implements JsonSerializable
{
    public function __construct(
        private readonly AF_ACS_SpecializationResult $validation,
        private readonly ?AF_ACS_MechanicalResult $mechanics = null,
    ) {}

    public function serverData(): array
    {
        $data = $this->mechanics?->serverData() ?? [];
        return ['class_version'=>$this->validation->classVersion, 'specialization_versions'=>$this->validation->definitions,
            'mechanics'=>$data, 'diagnostics'=>array_merge($this->validation->diagnostics, $data['diagnostics'] ?? [])];
    }

    public function jsonSerialize(): array
    {
        return ['contract_id'=>AF_ACS_SpecializationResult::CONTRACT,
            'ready'=>$this->validation->ready() && ($this->mechanics?->jsonSerialize()['ready'] ?? false)];
    }
}

function af_cs_preview_specializations(int $sheetId, int $actorUid, ?array $selection, array $ownerInputs,
    array $policies, array $facts, array $scopes): AF_CS_SpecializationPreview
{
    $blocked = static fn(array $issues): AF_CS_SpecializationPreview =>
        new AF_CS_SpecializationPreview(new AF_ACS_SpecializationResult($issues));
    $snapshot = AF_ACS_MechanicalSnapshot::read($sheetId, $actorUid);
    if (($snapshot['ready'] ?? false) !== true) return $blocked($snapshot['diagnostics'] ?? [['code'=>'specialization_source_unavailable']]);
    foreach ($ownerInputs as $input) {
        if (!$input instanceof AF_ACS_MechanicalInput || $input->source->kind === AF_ACS_MechanicalSourceKind::Specialization) {
            return $blocked([['code'=>'specialization_baseline_source_invalid','path'=>'sources']]);
        }
    }

    $class = null;
    foreach ($snapshot['sources'] as $source) {
        if (($source['type'] ?? null) === 'arpg_archetype') {
            $class = $source;
            break;
        }
    }
    if ($class === null) return $blocked([['code'=>'specialization_class_unavailable','path'=>'class']]);

    if ($selection === null) {
        $selection = [];
        $tid = (int)$snapshot['identity']['tid'];
        require_once AF_ADDONS.'advancedthreadfields/modules/specializations.php';
        $stored = af_atf_spec_stored($tid);
        if ($stored !== '' && !empty(af_charactersheets_get_accept_row($tid)['accepted'])) {
            $record = af_atf_spec_decode($stored);
            if (!$record || $record['class'] !== $class['key']) {
                return $blocked([['code'=>'specialization_stored_selection_invalid','path'=>'selection']]);
            }
            if (!af_atf_spec_boot()) return $blocked([['code'=>'dependency_unavailable','path'=>'selection']]);
            $selection = $record['items'];
        }
    }
    try {
        $sources = af_cs_starting_competency_sources((int)$snapshot['identity']['tid'], $sheetId, $class['key']);
        if ($sources) {
            $keys = [];
            foreach ($sources as $source) {
                foreach ($source->contributions as $contribution) $keys[] = $contribution->key;
            }
            $catalog = af_kb_read_competencies($keys, true);
            if ($catalog['error'] !== null) return $blocked([['code'=>$catalog['error'],'path'=>'competence']]);
            $diagnostics = array_column($catalog['diagnostics'],'code','key');
            foreach ($sources as $source) $ownerInputs[] = $source->mechanicalInput($catalog['definitions'],$diagnostics);
        }
    } catch (AF_ACS_FormulaError $error) {
        return $blocked([$error->diagnostic()]);
    }
    $mechanics = new AF_ACS_MechanicalPropertiesService();
    $baseline = $mechanics->readSnapshot($snapshot, $ownerInputs, $policies, $facts, $scopes);
    if (!$baseline->jsonSerialize()['ready']) return $blocked($baseline->serverData()['diagnostics']);
    $learned = [];
    foreach ($baseline->serverData()['properties'] as $property => $value) {
        if (str_starts_with($property, 'learned_rank.')) {
            $learned[substr($property, strlen('learned_rank.'))] = AF_ACS_CompetenceRank::from($value['value']);
        }
    }
    $context = new AF_ACS_SpecializationContext($class['key'], (int)$snapshot['stat_provenance']['level']['value'],
        $learned, $class['version']);
    $validated = (new AF_ACS_SpecializationService())->validate($context, $selection);
    if (!$validated->ready()) return new AF_CS_SpecializationPreview($validated);
    if (!$validated->inputs) return new AF_CS_SpecializationPreview($validated, $baseline);

    // Explicit caller policies take precedence; every row still has to match the common resolver policy.
    $byProperty = [];
    foreach ($policies as $policy) $byProperty[$policy->property->id()] = $policy;
    foreach ($validated->policies as $policy) $byProperty[$policy->property->id()] ??= $policy;
    $result = $mechanics->readSnapshot($snapshot, array_merge($ownerInputs, $validated->inputs),
        array_values($byProperty), $facts, $scopes);
    return new AF_CS_SpecializationPreview($validated, $result);
}
