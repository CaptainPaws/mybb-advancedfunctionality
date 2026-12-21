<?php
declare(strict_types=1);
require_once __DIR__.'/Modifiers.php';
require_once __DIR__.'/CompetenceRank.php';

enum AF_ACS_MechanicalSourceKind: string
{
    case Character = 'character';
    case Origin = 'origin';
    case OriginVariant = 'origin_variant';
    case Archetype = 'archetype';
    case Equipment = 'equipment';
    case Weapon = 'weapon';
    case Talent = 'talent';
    case Specialization = 'specialization';
    case Competence = 'competence';
    case Implant = 'implant';
    case Consumable = 'consumable';
    case TemporaryEffect = 'temporary_effect';
    case Rules = 'rules';
    case Progression = 'progression';
    case StartingChoice = 'starting_choice';
    case ShopPurchase = 'shop_purchase';
    case Training = 'training';
    case Story = 'story';
    case Achievement = 'achievement';
    case GmGrant = 'gm_grant';
}

enum AF_ACS_MechanicalPropertyKind: string
{
    case Base = 'base';
    case Derived = 'derived';
    case Combat = 'combat';
    case Maximum = 'maximum';
    case LearnedRank = 'learned_rank';
    case Competence = 'competence';
    case Ability = 'ability';
    case Resistance = 'resistance';
    case Immunity = 'immunity';
    case Permission = 'permission';
    case Restriction = 'restriction';
    case Action = 'action';
}

enum AF_ACS_MechanicalOperation: string
{
    case Flat = 'add_flat';
    case RelativePercent = 'add_relative_percent';
    case Multiply = 'multiply';
    case Set = 'set';
    case ClampMin = 'clamp_min';
    case ClampMax = 'clamp_max';
}

enum AF_ACS_MechanicalScope: string
{
    case Build = 'build';
    case Encounter = 'encounter';
    case Session = 'session';
    case Persistent = 'persistent';
}

final class AF_ACS_MechanicalProperty
{
    public function __construct(public readonly AF_ACS_MechanicalPropertyKind $kind, public readonly string $key)
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9_.:-]{0,190}\z/D', $key)) {
            throw new AF_ACS_FormulaError('mechanical_property_key_invalid', 'mechanics.property');
        }
    }

    public function id(): string
    {
        return $this->kind->value.'.'.$this->key;
    }

    public function numeric(): bool
    {
        return match ($this->kind) {
            AF_ACS_MechanicalPropertyKind::Base, AF_ACS_MechanicalPropertyKind::Derived,
            AF_ACS_MechanicalPropertyKind::Combat, AF_ACS_MechanicalPropertyKind::Maximum,
            AF_ACS_MechanicalPropertyKind::Competence, AF_ACS_MechanicalPropertyKind::Resistance => true,
            default => false,
        };
    }
}

/** Definition versions use the owner-issued pin. A schema or declared version alone is insufficient. */
final class AF_ACS_MechanicalSource
{
    public function __construct(
        public readonly AF_ACS_MechanicalSourceKind $kind,
        public readonly string $id,
        public readonly array $version,
        public readonly AF_ACS_MechanicalScope $scope = AF_ACS_MechanicalScope::Build,
        public readonly ?string $excludedReason = null,
        public readonly array $conditions = [],
    ) {
        if ($id === '' || !is_string($version['fingerprint'] ?? null)
            || !preg_match('/\Asha256:[a-f0-9]{64}\z/D', $version['fingerprint'])) {
            throw new AF_ACS_FormulaError('mechanical_source_invalid', 'mechanics.source');
        }
    }

    public function reference(): array
    {
        return ['source_type'=>$this->kind->value, 'source_id'=>$this->id, 'definition_version'=>$this->version,
            'scope'=>$this->scope->value];
    }
}

/** A contribution from a trusted owner adapter, before admission to the numeric resolver. */
final class AF_ACS_MechanicalModifier
{
    public function __construct(
        public readonly AF_ACS_MechanicalProperty $property,
        public readonly AF_ACS_MechanicalOperation $operation,
        public readonly int|float $value,
        public readonly string $unit,
        public readonly string $phase,
        public readonly int $priority,
        public readonly string $group,
        public readonly string $key,
        public readonly ?string $conditionRef = null,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
    ) {
        if (!$property->numeric() || $group === '' || $key === ''
            || ($conditionRef !== null && !preg_match('/\Acondition_template:[a-z][a-z0-9_-]{1,63}\z/D', $conditionRef))) {
            throw new AF_ACS_FormulaError('mechanical_modifier_invalid', 'mechanics.modifier');
        }
        AF_ACS_Numeric::number($value);
        AF_ACS_Numeric::number($priority);
        if ($min !== null) AF_ACS_Numeric::number($min);
        if ($max !== null) AF_ACS_Numeric::number($max);
        if (($min !== null && $max !== null && $min > $max)
            || (in_array($operation, [AF_ACS_MechanicalOperation::RelativePercent, AF_ACS_MechanicalOperation::Multiply], true)
                && ($min !== null || $max !== null))) {
            throw new AF_ACS_FormulaError('mechanical_modifier_bounds_invalid', 'mechanics.modifier');
        }
    }

    /** Legacy flat/percent must never be fed into this factory. */
    public static function fromKb(AF_ACS_MechanicalProperty $property, array $row, string $group, string $key): self
    {
        $operation = is_string($row['operation'] ?? null) ? AF_ACS_MechanicalOperation::tryFrom($row['operation']) : null;
        if ($operation === null) throw new AF_ACS_FormulaError('mechanical_operation_unsupported', 'mechanics.modifier');
        if (!function_exists('af_kb_arpg_math_modifier_errors') || af_kb_arpg_math_modifier_errors($row)
            || ($row['stat_key'] ?? null) !== $property->key) {
            throw new AF_ACS_FormulaError('mechanical_kb_modifier_invalid', 'mechanics.modifier');
        }
        return new self($property, $operation, $row['value'], $row['unit'], $row['phase'], $row['priority'], $group,
            $key, $row['condition_ref'], $row['min_value'] ?? null, $row['max_value'] ?? null);
    }

    public function resolverRow(string $stat): array
    {
        $row = ['schema'=>AF_ACS_Modifiers::SCHEMA,'stat_key'=>$stat,'operation'=>$this->operation->value,
            'value'=>$this->value,'unit'=>$this->unit,'phase'=>$this->phase,'priority'=>$this->priority,'condition_ref'=>null];
        if ($this->min !== null) $row['min_value'] = $this->min;
        if ($this->max !== null) $row['max_value'] = $this->max;
        return $row;
    }
}

/** Pins the one supported stage per property. Group limits are opt-in and reject excess contributions. */
final class AF_ACS_MechanicalPolicy
{
    public function __construct(
        public readonly AF_ACS_MechanicalProperty $property,
        public readonly string $version,
        public readonly string $phase,
        public readonly string $unit,
        public readonly string $percentUnit,
        public readonly string $factorUnit,
        public readonly string $rounding,
        public readonly string $outputType,
        public readonly array $groupLimits = [],
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
    ) {
        if (!$property->numeric() || $version === '' || !in_array($rounding, AF_ACS_Numeric::ROUNDING, true)
            || !in_array($outputType, ['number','integer'], true)) {
            throw new AF_ACS_FormulaError('mechanical_policy_invalid', 'mechanics.policy');
        }
        foreach ([$phase, $unit, $percentUnit, $factorUnit] as $token) {
            if (!preg_match('/\A[a-zA-Z][a-zA-Z0-9_.\/-]{0,63}\z/D', $token)) {
                throw new AF_ACS_FormulaError('mechanical_policy_invalid', 'mechanics.policy');
            }
        }
        foreach ([$min, $max] as $bound) {
            if ($bound === null) continue;
            AF_ACS_Numeric::number($bound);
            if ($outputType === 'integer' && floor((float)$bound) !== (float)$bound) {
                throw new AF_ACS_FormulaError('mechanical_policy_bounds_invalid', 'mechanics.policy');
            }
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new AF_ACS_FormulaError('mechanical_policy_bounds_invalid', 'mechanics.policy');
        }
        foreach ($groupLimits as $group => $limit) {
            if (!is_string($group) || $group === '' || !is_int($limit) || $limit < 1) {
                throw new AF_ACS_FormulaError('mechanical_group_limit_invalid', 'mechanics.policy');
            }
        }
    }

    public function resolverPolicy(string $stat): array
    {
        $policy = ['stat_keys'=>[$stat],'phases'=>[$this->phase],'unit'=>$this->unit,'percent_unit'=>$this->percentUnit,
            'factor_unit'=>$this->factorUnit,'rounding'=>$this->rounding,'output_type'=>$this->outputType];
        if ($this->min !== null) $policy['min_value'] = $this->min;
        if ($this->max !== null) $policy['max_value'] = $this->max;
        return $policy;
    }
}

/** Typed grant; the value is a versioned owner descriptor for abilities, actions and rights. */
final class AF_ACS_MechanicalGrant
{
    public function __construct(
        public readonly AF_ACS_MechanicalProperty $property,
        public readonly AF_ACS_CompetenceRank|array $value,
        public readonly ?string $conditionRef = null,
    ) {
        if ($property->numeric() || ($property->kind === AF_ACS_MechanicalPropertyKind::LearnedRank)
            !== ($value instanceof AF_ACS_CompetenceRank)
            || ($conditionRef !== null && !preg_match('/\Acondition_template:[a-z][a-z0-9_-]{1,63}\z/D', $conditionRef))) {
            throw new AF_ACS_FormulaError('mechanical_grant_invalid', 'mechanics.grant');
        }
    }
}

/** Independent implant facts. Future owner rules decide eligibility and body load. */
final class AF_ACS_ImplantMechanicalState
{
    public function __construct(
        public readonly bool $installed,
        public readonly bool $active,
        public readonly bool $functional,
    ) {}
}

/** Optional target pin and its admission outcome, independent of the source definition version. */
final class AF_ACS_MechanicalDefinitionEvidence
{
    public function __construct(
        public readonly array $pin,
        public readonly ?string $excludedReason = null,
        public readonly bool $publicModifierPresence = false,
    ) {}
}

final class AF_ACS_MechanicalInput
{
    /** @param list<AF_ACS_MechanicalModifier|AF_ACS_MechanicalGrant> $contributions */
    public function __construct(
        public readonly AF_ACS_MechanicalSource $source,
        public readonly array $contributions,
        public readonly ?AF_ACS_ImplantMechanicalState $implant = null,
        public readonly array $definitionEvidence = [],
    ) {
        if (!array_is_list($contributions) || ($source->kind === AF_ACS_MechanicalSourceKind::Implant) !== ($implant !== null)) {
            throw new AF_ACS_FormulaError('mechanical_input_invalid', 'mechanics.source');
        }
        foreach ($definitionEvidence as $property => $evidence) {
            if (!is_string($property) || !$evidence instanceof AF_ACS_MechanicalDefinitionEvidence) {
                throw new AF_ACS_FormulaError('mechanical_definition_evidence_invalid', 'mechanics.source');
            }
        }
        foreach ($contributions as $contribution) {
            if (!$contribution instanceof AF_ACS_MechanicalModifier && !$contribution instanceof AF_ACS_MechanicalGrant) {
                throw new AF_ACS_FormulaError('mechanical_contribution_unsupported', 'mechanics.source');
            }
            if ($implant !== null && $contribution->property->kind === AF_ACS_MechanicalPropertyKind::LearnedRank) {
                throw new AF_ACS_FormulaError('mechanical_implant_rank_unsupported', 'mechanics.source');
            }
        }
    }
}

final class AF_ACS_MechanicalResult implements JsonSerializable
{
    public const VERSION = 'acs-mechanical-properties.v1';

    public function __construct(private readonly bool $ready, private readonly array $data) {}
    public function serverData(): array { return $this->data; }
    public function jsonSerialize(): array
    {
        return ['contract_id'=>self::VERSION, 'ready'=>$this->ready, 'persistent'=>false, 'executable'=>false];
    }
}
