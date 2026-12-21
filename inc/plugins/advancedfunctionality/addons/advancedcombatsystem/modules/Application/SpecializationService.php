<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Domain/MechanicalProperties.php';

final class AF_ACS_SpecializationContext
{
    /** @param array<string, AF_ACS_CompetenceRank> $learned */
    public function __construct(
        public readonly string $classKey,
        public readonly int $level,
        public readonly array $learned,
        public readonly ?array $classVersion = null,
    ) {
        if ($level < 1) throw new AF_ACS_FormulaError('specialization_context_invalid', 'specializations.level');
        foreach ($learned as $rank) {
            if (!$rank instanceof AF_ACS_CompetenceRank) {
                throw new AF_ACS_FormulaError('specialization_context_invalid', 'specializations.learned_rank');
            }
        }
    }
}

final class AF_ACS_SpecializationResult implements JsonSerializable
{
    public const CONTRACT = 'acs-specialization-selection.v1';

    /** @param list<AF_ACS_MechanicalInput> $inputs @param list<AF_ACS_MechanicalPolicy> $policies */
    public function __construct(
        public readonly array $diagnostics,
        public readonly array $inputs = [],
        public readonly array $policies = [],
        public readonly ?array $classVersion = null,
        public readonly array $definitions = [],
    ) {}

    public function ready(): bool { return !$this->diagnostics; }

    /** Keys, pins, requirements and mechanical contributions remain on the server. */
    public function jsonSerialize(): array
    {
        return ['contract_id'=>self::CONTRACT, 'ready'=>$this->ready()];
    }
}

/** The caller supplies owner-verified class, level and ranks from before the proposed selection. */
final class AF_ACS_SpecializationService
{
    public function validate(AF_ACS_SpecializationContext $context, array $selection): AF_ACS_SpecializationResult
    {
        global $mybb;
        if (!function_exists('af_is_addon_enabled') || !af_is_addon_enabled('knowledgebase')
            || !af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])) {
            return self::refusal('dependency_unavailable', 'catalog');
        }
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        if (empty($mybb->user['uid']) || !af_kb_can_view()) return self::refusal('access_denied', 'catalog');
        if (!array_is_list($selection)) return self::refusal('selection_invalid', 'selection');
        $class = af_kb_specialization_key($context->classKey)
            ? af_kb_specialization_owner_definition('arpg_archetype', $context->classKey, false) : null;
        if ($class === null) return self::refusal('class_unavailable', 'class');
        $classVersion = $class['definition_version'];
        if ($context->classVersion !== null && !af_kb_specialization_same_pin($context->classVersion, $classVersion)) {
            return self::refusal('class_version_mismatch', 'class');
        }
        $limit = $class['rules']['specialization_limit'] ?? null;
        if ($selection && !af_kb_specialization_limit_valid($limit)) return self::refusal('class_limit_unconfigured', 'class');
        $overLimit = $selection && count($selection) > $limit;

        $issues = $byKey = $keys = $seen = [];
        foreach ($selection as $index => $candidate) {
            $path = 'selection.'.$index;
            if (!is_array($candidate) || array_diff(array_keys($candidate), ['key','definition_version'])
                || !af_kb_specialization_key($candidate['key'] ?? null) || !af_kb_specialization_pin_valid($candidate['definition_version'] ?? null)) {
                $issues[] = self::issue('selection_invalid', $path);
                continue;
            }
            $key = $candidate['key'];
            if (isset($seen[$key])) {
                $issues[] = self::issue('selection_duplicate', $path);
                continue;
            }
            $seen[$key] = true;
            if ($overLimit) continue;
            $definition = af_kb_specialization_owner_definition(AF_KB_SPECIALIZATION_TYPE, $key, false);
            if ($definition === null) {
                $issues[] = self::issue('selection_unavailable', $path);
                continue;
            }
            $rules = $definition['rules'];
            $definitionIssues = af_kb_specialization_rules_diagnostics($rules, true);
            foreach ($definitionIssues as $issue) {
                $issues[] = self::issue($issue['code'], $path.'.'.$issue['path']);
            }
            if ($definitionIssues) continue;
            if (!af_kb_specialization_same_pin($candidate['definition_version'], $definition['definition_version'])) {
                $issues[] = self::issue('selection_version_mismatch', $path);
            } elseif (!in_array($context->classKey, $rules['classes'], true)) {
                $issues[] = self::issue('class_ineligible', $path);
            } elseif ($context->level < ($rules['requirements']['minimum_level'] ?? 1)) {
                $issues[] = self::issue('minimum_level_unmet', $path.'.requirements.minimum_level');
            }
            $definition['selection_path'] = $path;
            $byKey[$key] = $definition;
            af_kb_specialization_collect_targets($rules, $keys);
        }
        if ($overLimit) $issues[] = self::issue('limit_exceeded', 'selection');
        if ($issues) return new AF_ACS_SpecializationResult($issues, classVersion:$classVersion);

        $targets = af_kb_specialization_targets($keys, false);
        foreach ($byKey as $definition) {
            $rules = $definition['rules'];
            $path = $definition['selection_path'];
            foreach ($rules['incompatible_with'] ?? [] as $other) {
                if (isset($seen[$other])) $issues[] = self::issue('incompatible', $path.'.incompatible_with');
            }
            foreach (af_kb_specialization_reference_groups($rules) as $field => $group) {
                foreach ($group['rows'] as $idx => $row) {
                    $referencePath = $path.'.'.$field.'.'.$idx;
                    $current = $targets[$group['type']][$row['key']]['definition_version'] ?? null;
                    if ($current === null) {
                        $issues[] = self::issue('reference_unavailable', $referencePath);
                    } elseif (!af_kb_specialization_same_pin($row['definition_version'], $current)) {
                        $issues[] = self::issue('reference_stale', $referencePath);
                    } elseif ($field === 'requirements.learned_ranks'
                        && ($context->learned[$row['key']] ?? AF_ACS_CompetenceRank::Unlearned)->value < $row['rank']) {
                        $issues[] = self::issue('learned_rank_unmet', $referencePath);
                    }
                }
            }
        }
        if ($issues) return new AF_ACS_SpecializationResult($issues, classVersion:$classVersion);

        try {
            $inputs = $policies = $pins = [];
            foreach ($byKey as $key => $definition) {
                $inputs[] = self::mechanicalInput((string)$key, $definition, $targets, $context->classKey, $policies);
                $pins[$key] = $definition['definition_version'];
            }
            return new AF_ACS_SpecializationResult([], $inputs, array_values($policies), $classVersion, $pins);
        } catch (DomainException $error) {
            return self::refusal('modifier_invalid', $error instanceof AF_ACS_FormulaError ? $error->path : 'modifiers');
        }
    }

    private static function mechanicalInput(string $key, array $definition, array $targets, string $classKey, array &$policies): AF_ACS_MechanicalInput
    {
        $rules = $definition['rules'];
        $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Specialization, 'specialization:'.$key,
            $definition['definition_version'], AF_ACS_MechanicalScope::Build, null,
            ['class'=>$classKey,'requirements'=>$rules['requirements'] ?? []]);
        $contributions = $evidence = [];
        foreach ($rules['competencies'] ?? [] as $row) {
            $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::LearnedRank, $row['key']);
            $contributions[] = new AF_ACS_MechanicalGrant($property, AF_ACS_CompetenceRank::from($row['rank']));
            $evidence[$property->id()] = new AF_ACS_MechanicalDefinitionEvidence(['key'=>$row['key']] + $row['definition_version']);
        }
        foreach ($rules['abilities'] ?? [] as $row) {
            $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Ability, 'kb:'.$row['key']);
            $contributions[] = new AF_ACS_MechanicalGrant($property, ['availability'=>'listed',
                'definition_version'=>$row['definition_version'],'definition'=>$targets['arpg_ability'][$row['key']]['ability_profile']]);
            $evidence[$property->id()] = new AF_ACS_MechanicalDefinitionEvidence(['key'=>$row['key']] + $row['definition_version']);
        }
        foreach ($rules['talent_access'] ?? [] as $row) {
            $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Permission, 'talent_access:'.$row['key']);
            $contributions[] = new AF_ACS_MechanicalGrant($property, ['talent_key'=>$row['key'],
                'definition_version'=>$row['definition_version'],'permission'=>'prerequisite_met']);
            $evidence[$property->id()] = new AF_ACS_MechanicalDefinitionEvidence(['key'=>$row['key']] + $row['definition_version']);
        }
        foreach ($rules['math_modifiers'] ?? [] as $idx => $row) {
            $target = af_kb_specialization_modifier_target($row);
            $property = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::from($target['category']), $target['key']);
            $row['stat_key'] = $target['key'];
            $contributions[] = AF_ACS_MechanicalModifier::fromKb($property, $row, 'specialization', 'math_modifiers.'.$idx);
            $energy = $property->id() === 'maximum.ep';
            $policies[$property->id()] ??= new AF_ACS_MechanicalPolicy($property, 'acs-specialization-stage.v1', $target['phase'],
                $target['unit'], 'percent', 'factor', $energy ? 'half_up' : 'none', $energy ? 'integer' : 'number',
                min:$property->kind === AF_ACS_MechanicalPropertyKind::Maximum ? 0 : null);
        }
        return new AF_ACS_MechanicalInput($source, $contributions, definitionEvidence:$evidence);
    }

    private static function refusal(string $code, string $path): AF_ACS_SpecializationResult
    {
        return new AF_ACS_SpecializationResult([self::issue($code, $path)]);
    }

    private static function issue(string $code, string $path): array
    {
        return ['severity'=>'error','code'=>'specialization_'.$code,'path'=>$path];
    }
}
