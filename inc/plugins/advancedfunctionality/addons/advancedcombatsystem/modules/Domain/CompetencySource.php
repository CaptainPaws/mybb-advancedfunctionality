<?php
declare(strict_types=1);
require_once __DIR__.'/MechanicalProperties.php';

/** One competency reference from a trusted owner. The source pin is supplied separately. */
final class AF_ACS_CompetencyContribution
{
    public readonly AF_ACS_MechanicalGrant|AF_ACS_MechanicalModifier $mechanical;

    public function __construct(
        public readonly string $key,
        public readonly array $definitionVersion,
        AF_ACS_CompetenceRank|AF_ACS_MechanicalModifier $value,
        ?string $conditionRef = null,
        public readonly bool $publicModifierPresence = false,
    ) {
        if (!preg_match('/\A[a-z0-9][a-z0-9_-]{1,63}\z/D', $key)
            || !is_string($definitionVersion['declared_version'] ?? null)
            || !is_string($definitionVersion['fingerprint'] ?? null)
            || !preg_match('/\Asha256:[a-f0-9]{64}\z/D', $definitionVersion['fingerprint'])) {
            throw new AF_ACS_FormulaError('competency_reference_invalid', 'competence');
        }
        if ($value instanceof AF_ACS_CompetenceRank) {
            if ($value === AF_ACS_CompetenceRank::Unlearned) {
                throw new AF_ACS_FormulaError('competency_grant_rank_invalid', 'learned_rank.'.$key);
            }
            $this->mechanical = new AF_ACS_MechanicalGrant(
                new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::LearnedRank, $key), $value, $conditionRef);
        } else {
            if ($value->property->kind !== AF_ACS_MechanicalPropertyKind::Competence || $value->property->key !== $key
                || $conditionRef !== null) {
                throw new AF_ACS_FormulaError('competency_modifier_target_invalid', 'competence.'.$key);
            }
            $this->mechanical = $value;
        }
    }
}

/** Trusted source. A null sheet is reserved for transient starting-competency previews. */
final class AF_ACS_CompetencySource
{
    /** @param list<AF_ACS_CompetencyContribution> $contributions */
    public function __construct(
        public readonly ?int $sheetId,
        public readonly AF_ACS_MechanicalSource $source,
        public readonly array $contributions,
        public readonly ?AF_ACS_ImplantMechanicalState $implant = null,
        public readonly ?string $ownershipRef = null,
    ) {
        if (($sheetId !== null && $sheetId <= 0) || ($sheetId === null && ($ownershipRef !== null
            || !in_array($source->kind, [AF_ACS_MechanicalSourceKind::StartingChoice, AF_ACS_MechanicalSourceKind::Archetype], true))) || $ownershipRef === '' || !array_is_list($contributions)
            || ($source->kind === AF_ACS_MechanicalSourceKind::Implant) !== ($implant !== null)) {
            throw new AF_ACS_FormulaError('competency_source_invalid', 'competence');
        }
        foreach ($contributions as $contribution) {
            if (!$contribution instanceof AF_ACS_CompetencyContribution) {
                throw new AF_ACS_FormulaError('competency_source_invalid', 'competence');
            }
            if ($contribution->mechanical instanceof AF_ACS_MechanicalGrant
                && !in_array($source->kind, [
                    AF_ACS_MechanicalSourceKind::StartingChoice, AF_ACS_MechanicalSourceKind::Origin,
                    AF_ACS_MechanicalSourceKind::OriginVariant, AF_ACS_MechanicalSourceKind::Archetype,
                    AF_ACS_MechanicalSourceKind::Specialization, AF_ACS_MechanicalSourceKind::ShopPurchase,
                    AF_ACS_MechanicalSourceKind::Training, AF_ACS_MechanicalSourceKind::Story,
                    AF_ACS_MechanicalSourceKind::Achievement, AF_ACS_MechanicalSourceKind::GmGrant,
                ], true)) {
                throw new AF_ACS_FormulaError('competency_rank_source_unsupported', 'learned_rank.'.$contribution->key);
            }
        }
    }

    public function mechanicalInput(array $definitions, array $diagnostics): AF_ACS_MechanicalInput
    {
        $contributions = $evidence = [];
        foreach ($this->contributions as $contribution) {
            $key = $contribution->key;
            $mechanical = $contribution->mechanical;
            $pin = $contribution->definitionVersion;
            $current = $definitions[$key]['definition_version'] ?? null;
            $reason = $current === null ? ($diagnostics[$key] ?? 'competency_definition_unknown') : null;
            if ($current !== null && ($pin['fingerprint'] !== $current['fingerprint']
                || $pin['declared_version'] !== $current['declared_version'])) $reason = 'competency_version_mismatch';
            $target = $mechanical->property->id();
            $definition = new AF_ACS_MechanicalDefinitionEvidence(['key'=>$key] + $pin, $reason,
                $contribution->publicModifierPresence && $mechanical instanceof AF_ACS_MechanicalModifier);
            if (isset($evidence[$target]) && $evidence[$target] != $definition) {
                throw new AF_ACS_FormulaError('competency_pin_conflict', $target);
            }
            $evidence[$target] = $definition;
            $contributions[] = $mechanical;
        }
        $source = $this->source;
        if ($this->ownershipRef !== null) {
            $source = new AF_ACS_MechanicalSource($source->kind, $source->id, $source->version, $source->scope,
                $source->excludedReason, ['ownership_ref'=>$this->ownershipRef] + $source->conditions);
        }
        return new AF_ACS_MechanicalInput($source, $contributions, $this->implant, $evidence);
    }
}
