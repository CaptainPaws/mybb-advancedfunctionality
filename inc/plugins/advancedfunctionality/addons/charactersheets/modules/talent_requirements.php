<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

/** Evaluate from an owner inventory view, assigned slots and canonical KB rules. */
final class AF_CS_TalentRequirements
{
    private array $assigned;
    private array $visiting = [];
    private array $resolved = [];
    private array $exclusions = [];
    private array $invalidSlots = [];

    public function __construct(private array $rules, private array $ownedRanks, array $slots, private array $facts = [])
    {
        $this->assigned = array_fill_keys(array_values(array_filter($slots,'is_string')),true);
        foreach ($slots as $slot=>$key) {
            if (!is_string($key) || !isset($rules[$key])) continue;
            if (!in_array((string)$slot,af_cs_talent_slots($rules[$key]),true)) $this->invalidSlots[$key] = true;
        }
        foreach ($this->assigned as $key=>$_) {
            $exclusives = $rules[$key]['mutual_exclusives'] ?? [];
            foreach (is_array($exclusives) ? $exclusives : [] as $row) {
                $other = is_array($row) ? ($row['key'] ?? $row['talent_key'] ?? null) : $row;
                if (is_string($other) && isset($this->assigned[$other])) {
                    $this->exclusions[$key] = $this->exclusions[$other] = true;
                }
            }
        }
    }

    public function reason(string $key, bool $active = true, int $rank = 1): ?string
    {
        if (isset($this->visiting[$key])) return 'talent_prerequisite_cycle';
        $cache = $key.':'.(int)$active.':'.$rank;
        if (array_key_exists($cache,$this->resolved)) return $this->resolved[$cache];
        if (count($this->visiting) >= 128) return 'talent_requirement_unsupported';
        $this->visiting[$key] = true;
        try {
            return $this->resolved[$cache] = $this->check($key,$active,$rank);
        } finally {
            unset($this->visiting[$key]);
        }
    }

    private function check(string $key, bool $active, int $rank): ?string
    {
        if (!isset($this->rules[$key])) return 'talent_definition_unavailable';
        $ownedRank = $this->ownedRanks[$key] ?? 0;
        $maximum = function_exists('af_kb_talent_max_rank') ? af_kb_talent_max_rank($this->rules[$key]) : 1;
        if ($ownedRank < $rank || $ownedRank > $maximum) return 'talent_rank_unavailable';
        if ($active && !isset($this->assigned[$key])) return 'talent_inactive';
        if ($active && isset($this->invalidSlots[$key])) return 'talent_slot_unavailable';
        if ($active && isset($this->exclusions[$key])) return 'talent_mutual_exclusion';
        $rules = $this->rules[$key];
        $requirements = $rules['requirements'] ?? [];
        if (!is_array($requirements) || !array_is_list($requirements)
            || !is_array($rules['mutual_exclusives'] ?? [])) return 'talent_requirement_unsupported';
        foreach ($requirements as $row) {
            if (is_string($row)) $row = ['key'=>$row];
            if (!is_array($row)) return 'talent_requirement_unsupported';
            $kind = $row['type'] ?? $row['kind'] ?? 'talent';
            $required = $row['talent_key'] ?? $row['key'] ?? $row['id'] ?? null;
            if (in_array($kind,['','talent','prerequisite'],true)) {
                $mode = $row['mode'] ?? 'active';
                $minRank = $row['minimum_rank'] ?? 1;
                if (!is_string($required) || !preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/D',$required)
                    || !in_array($mode,['owned','active'],true) || !is_int($minRank) || $minRank < 1
                    || array_diff(array_keys($row),['type','kind','talent_key','key','id','mode','minimum_rank'])) {
                    return 'talent_requirement_unsupported';
                }
                $reason = $this->reason($required,$mode === 'active',$minRank);
                if ($reason !== null) {
                    return $reason === 'talent_prerequisite_cycle' ? $reason : 'talent_prerequisite_unavailable';
                }
            } else {
                $satisfied = match ($kind) {
                    'race','class' => is_string($required) && ($this->facts[$kind] ?? null) === $required,
                    'level' => is_int($row['minimum'] ?? null) && $row['minimum'] >= 1
                        && ($this->facts['level'] ?? 0) >= $row['minimum'],
                    'competency' => is_string($required) && in_array($row['minimum_rank'] ?? null,[25,50,75,100],true)
                        && ($this->facts['learned_ranks'][$required] ?? 0) >= $row['minimum_rank'],
                    'specialization' => is_string($required) && isset($this->facts['talent_access'][$key])
                        && in_array($required,$this->facts['talent_access'][$key],true),
                    default => null,
                };
                if ($satisfied !== true) return $satisfied === null ? 'talent_requirement_unsupported' : 'talent_requirement_unmet';
            }
        }
        return null;
    }
}

/** Stable positions. An unspecified type keeps its historical single slot. */
function af_cs_talent_slots(array $rules): array
{
    global $mybb;
    $type = trim((string)($rules['slot_type'] ?? 'passive')) ?: 'passive';
    $capacities = json_decode((string)($mybb->settings['af_cs_talent_slot_capacity'] ?? '{}'),true);
    $count = is_array($capacities) ? ($capacities[$type] ?? 1) : 1;
    if (!is_int($count) || $count < 0 || $count > 32) return [$type];
    $slots = [];
    for ($position = 1; $position <= $count; $position++) {
        $slots[] = $position === 1 ? $type : $type.'.'.$position;
    }
    return $slots;
}

function af_cs_talent_slot_revision(array $slots): string
{
    ksort($slots,SORT_STRING);
    return hash('sha256',json_encode($slots,JSON_THROW_ON_ERROR));
}

function af_cs_talent_label(string $key): string
{
    global $lang;
    $name = 'af_cs_talent_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    static $languages;
    $languages ??= (require __DIR__.'/../manifest.php')['lang'];
    $locale = ($lang->language ?? '') === 'russian' ? 'russian' : 'english';
    return $languages[$locale]['front'][$name] ?? $languages[$locale]['front']['af_cs_talent_requirement'];
}

/** Resolve extension facts only for a candidate that declares a dependent requirement. */
function af_cs_talent_build_facts(array $facts, array $rulesByKey, bool $includeSpecializations = false): array
{
    $needsRanks = $includeSpecializations;
    foreach ($rulesByKey as $rules) {
        foreach ((array)($rules['requirements'] ?? []) as $row) {
            if (is_array($row) && in_array($row['type'] ?? $row['kind'] ?? null,['competency','specialization'],true)) {
                $needsRanks = true;
                break 2;
            }
        }
    }
    if (!$needsRanks || empty($facts['class']) || empty($facts['tid']) || empty($facts['sheet_id'])
        || !af_is_addon_enabled('advancedthreadfields') || !af_is_addon_enabled('advancedcombatsystem')
        || !af_is_addon_enabled('characterworkflow')) return $facts;
    af_charactersheets_require_modules(['starting_competencies']);
    require_once AF_ADDONS.'characterworkflow/modules/specialization_changes.php';
    require_once AF_ADDONS.'advancedcombatsystem/modules/Application/SpecializationService.php';
    require_once AF_ADDONS.'advancedcombatsystem/modules/Application/MechanicalPropertiesService.php';
    try {
        $sources = af_cs_starting_competency_sources($facts['tid'],$facts['sheet_id'],$facts['class']);
        $keys = [];
        foreach ($sources as $source) {
            foreach ($source->contributions as $grant) $keys[] = $grant->key;
        }
        $catalog = $keys ? af_kb_read_competencies($keys,true) : ['definitions'=>[],'diagnostics'=>[],'error'=>null];
        if ($catalog['error'] !== null) return $facts;
        $diagnostics = array_column($catalog['diagnostics'],'code','key');
        $inputs = array_map(static fn(AF_ACS_CompetencySource $source): AF_ACS_MechanicalInput =>
            $source->mechanicalInput($catalog['definitions'],$diagnostics),$sources);
        $resolver = new AF_ACS_MechanicalPropertiesService();
        $base = $resolver->resolveCompetencies(array_map('strval',array_keys($catalog['definitions'])),$inputs);
        if (!$base->jsonSerialize()['ready']) return $facts;
        $learned = [];
        foreach ($base->serverData()['properties'] as $key=>$value) {
            if (str_starts_with($key,'learned_rank.')) $learned[substr($key,13)] = AF_ACS_CompetenceRank::from($value['value']);
        }
        $facts['learned_ranks'] = array_map(static fn(AF_ACS_CompetenceRank $rank): int => $rank->value,$learned);
        $accepted = $facts['proposed_specializations'] ?? af_cwf_current_specializations($facts['tid'],$facts['sheet_id']);
        if ($accepted === null || $accepted['class'] !== $facts['class']) return $facts;
        $specs = (new AF_ACS_SpecializationService())->validate(
            new AF_ACS_SpecializationContext($facts['class'],$facts['level'],$learned,$facts['class_version'] ?? null),
            $accepted['items']);
        if (!$specs->ready()) return $facts;
        $access = $specAbilities = [];
        $allKeys = array_keys($catalog['definitions']);
        foreach ($specs->inputs as $input) {
            $ranks = [];
            foreach ($input->contributions as $grant) {
                if ($grant->property->kind === AF_ACS_MechanicalPropertyKind::LearnedRank) {
                    $ranks[] = $grant;
                    $allKeys[] = $grant->property->key;
                } elseif ($grant->property->kind === AF_ACS_MechanicalPropertyKind::Ability
                    && str_starts_with($grant->property->key,'kb:')) {
                    $specAbilities[] = ['key'=>substr($grant->property->key,3),'definition_version'=>$grant->value['definition_version'],
                        'source_id'=>$input->source->id,'source_version'=>$input->source->version];
                } elseif ($grant->property->kind === AF_ACS_MechanicalPropertyKind::Permission
                    && str_starts_with($grant->property->key,'talent_access:')) {
                    $access[substr($grant->property->key,14)][] = substr($input->source->id,15);
                }
            }
            if ($ranks) $inputs[] = new AF_ACS_MechanicalInput($input->source,$ranks,definitionEvidence:$input->definitionEvidence);
        }
        $result = $resolver->resolveCompetencies(array_unique(array_map('strval',$allKeys)),$inputs);
        if ($result->jsonSerialize()['ready']) {
            foreach ($result->serverData()['properties'] as $key=>$value) {
                if (str_starts_with($key,'learned_rank.')) $facts['learned_ranks'][substr($key,13)] = $value['value'];
            }
            $facts['talent_access'] = $access;
            $facts['specialization_abilities'] = $specAbilities;
            $facts['specialization_inputs'] = $specs->inputs;
        }
    } catch (RuntimeException|DomainException $error) {
        // Missing authoritative facts keep the dependent talent suspended.
    }
    return $facts;
}

function af_cs_talent_snapshot_facts(array $snapshot): array
{
    if (empty($snapshot['ready'])) return [];
    $facts = ['level'=>(int)$snapshot['stat_provenance']['level']['value'],
        'tid'=>(int)$snapshot['identity']['tid'],'sheet_id'=>(int)$snapshot['identity']['sheet_id']];
    foreach ($snapshot['sources'] as $source) {
        if ($source['type'] === 'arpg_origin') $facts['race'] = $source['key'];
        if ($source['type'] === 'arpg_archetype') {
            $facts['class'] = $source['key'];
            $facts['class_version'] = $source['version'];
        }
    }
    return $facts;
}
