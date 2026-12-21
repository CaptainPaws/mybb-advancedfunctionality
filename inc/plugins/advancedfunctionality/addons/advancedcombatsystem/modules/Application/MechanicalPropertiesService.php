<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Infrastructure/Adapters/MechanicalSnapshot.php';

/** Explicit server read for extension work. This service has no combat or persistence entry point. */
final class AF_ACS_MechanicalPropertiesService
{
    public const STACKING_VERSION = 'acs-mechanical-stacking.v1';

    /**
     * Extra inputs and condition outcomes must come from the selected character's trusted owner
     * adapters, after their ACL/context checks. No HTTP data, callbacks or derived-property lookups.
     *
     * @param list<AF_ACS_MechanicalInput> $inputs
     * @param list<AF_ACS_MechanicalPolicy> $policies
     * @param array<string, array<string,bool>> $conditionsBySource
     * @param list<AF_ACS_MechanicalScope> $scopes Additional scopes verified by the caller.
     */
    public function read(int $sheetId, int $actorUid, array $inputs = [], array $policies = [],
        array $conditionsBySource = [], array $scopes = []): AF_ACS_MechanicalResult
    {
        return $this->readSnapshot(AF_ACS_MechanicalSnapshot::read($sheetId, $actorUid), $inputs, $policies, $conditionsBySource, $scopes);
    }

    /** Evaluate the existing, already-authorized CS mechanical snapshot without another owner read. */
    public function readSnapshot(array $snapshot, array $inputs = [], array $policies = [],
        array $conditionsBySource = [], array $scopes = []): AF_ACS_MechanicalResult
    {
        if (($snapshot['ready'] ?? false) !== true) {
            return new AF_ACS_MechanicalResult(false, ['diagnostics'=>$snapshot['diagnostics']]);
        }
        try {
            return $this->evaluate(AF_ACS_MechanicalSnapshot::project($snapshot), $inputs, $policies, $conditionsBySource, $scopes);
        } catch (DomainException $error) {
            return self::refusal($error);
        }
    }

    /** Evaluate a transient CS draft base. The caller owns authorization and verified KB inputs. */
    public function readDraft(array $properties, array $inputs, array $policies): AF_ACS_MechanicalResult
    {
        $view = ['properties'=>$properties,'sources'=>[],'provenance'=>[]];
        try {
            return $this->evaluate($view, $inputs, $policies, [], []);
        } catch (DomainException $error) {
            return self::refusal($error);
        }
    }

    /** Pure extension path over authorized catalog keys and owner inputs. No combat snapshot required. */
    public function resolveCompetencies(array $keys, array $inputs, array $policies = [], array $conditionsBySource = [],
        array $scopes = []): AF_ACS_MechanicalResult
    {
        $view = ['properties'=>[], 'provenance'=>[], 'sources'=>[]];
        try {
            foreach ($keys as $key) {
                if (!is_string($key)) self::fail('mechanical_property_key_invalid', 'competence');
                $rank = new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::LearnedRank, $key);
                $view['properties'][$rank->id()] = ['rank'=>AF_ACS_CompetenceRank::Unlearned->name,
                    'value'=>AF_ACS_CompetenceRank::Unlearned->value];
                $view['properties']['competence.'.$key] = AF_ACS_CompetenceRank::Unlearned->value;
            }
            foreach ($inputs as $input) {
                if (!$input instanceof AF_ACS_MechanicalInput) self::fail('mechanical_source_unsupported', 'source');
                foreach ($input->contributions as $contribution) {
                    $property = $contribution->property;
                    if (!in_array($property->kind, [AF_ACS_MechanicalPropertyKind::LearnedRank, AF_ACS_MechanicalPropertyKind::Competence], true)
                        || !isset($input->definitionEvidence[$property->id()])) {
                        self::fail('mechanical_competency_input_invalid', $property->id());
                    }
                }
            }
            return $this->evaluate($view, $inputs, $policies, $conditionsBySource, $scopes, true);
        } catch (DomainException $error) {
            return self::refusal($error);
        }
    }

    private function evaluate(array $view, array $inputs, array $policies, array $facts, array $scopes, bool $competenciesOnly = false): AF_ACS_MechanicalResult
    {
        $this->resolve($view, $inputs, $policies, $facts, $scopes, $competenciesOnly);
        return new AF_ACS_MechanicalResult(true, $view + [
            'contract_id'=>AF_ACS_MechanicalResult::VERSION, 'stacking_version'=>self::STACKING_VERSION,
            'modifier_version'=>AF_ACS_Modifiers::VERSION, 'numeric_policy'=>AF_ACS_Numeric::POLICY,
        ]);
    }

    private static function refusal(DomainException $error): AF_ACS_MechanicalResult
    {
        return new AF_ACS_MechanicalResult(false, ['diagnostics'=>[
            $error instanceof AF_ACS_FormulaError ? $error->diagnostic()
                : ['severity'=>'error', 'code'=>$error->getMessage(), 'path'=>'mechanics'],
        ]]);
    }

    private function resolve(array &$view, array $inputs, array $policies, array $facts, array $scopes, bool $competenciesOnly): void
    {
        $policyByProperty = $modifiers = $ranks = [];
        foreach ($policies as $policy) {
            if (!$policy instanceof AF_ACS_MechanicalPolicy || isset($policyByProperty[$policy->property->id()])) {
                self::fail('mechanical_policy_invalid', 'policy');
            }
            $policyByProperty[$policy->property->id()] = $policy;
        }
        $allowedScopes = [AF_ACS_MechanicalScope::Build->value=>true];
        foreach ($scopes as $scope) {
            if (!$scope instanceof AF_ACS_MechanicalScope) self::fail('mechanical_scope_unsupported', 'scope');
            $allowedScopes[$scope->value] = true;
        }

        $byId = [];
        foreach ($inputs as $input) {
            if (!$input instanceof AF_ACS_MechanicalInput) self::fail('mechanical_source_unsupported', 'source');
            $id = $input->source->id;
            if (isset($byId[$id]) || isset($view['sources'][$id])
                || (str_starts_with($id, 'talent:') && isset($view['talents'][substr($id, strlen('talent:'))]))) {
                self::fail('mechanical_source_duplicate', 'source');
            }
            $byId[$id] = $input;
        }
        ksort($byId, SORT_STRING);
        foreach ($byId as $input) {
            $source = $input->source;
            $id = $source->id;
            $sourceReason = $source->excludedReason;
            if (!isset($allowedScopes[$source->scope->value])) $sourceReason ??= 'scope_not_available';
            if ($input->implant !== null && !$input->implant->installed) $sourceReason ??= 'implant_not_installed';
            $view['sources'][$id] = $source->reference() + ['conditions'=>$source->conditions,
                'applicable'=>$sourceReason === null, 'exclusion_reason'=>$sourceReason];
            if ($input->implant !== null) {
                $view['sources'][$id]['implant'] = [
                    'installed'=>$input->implant->installed, 'active'=>$input->implant->active, 'functional'=>$input->implant->functional,
                ];
            }
            $seen = [];
            foreach ($input->contributions as $contribution) {
                $property = $contribution->property->id();
                $fact = $facts[$id][$contribution->conditionRef ?? ''] ?? null;
                $evidence = $input->definitionEvidence[$property] ?? null;
                $reason = $sourceReason ?? $evidence?->excludedReason;
                if ($reason === null && $contribution->conditionRef !== null) {
                    $reason = match ($fact) { true=>null, false=>'condition_false', default=>'condition_unresolved' };
                }
                $key = $contribution instanceof AF_ACS_MechanicalModifier ? $contribution->key : 'grant';
                if (isset($seen[$property][$key])) self::fail('mechanical_contribution_duplicate', 'source');
                $seen[$property][$key] = true;
                $row = $source->reference() + ['property'=>$property, 'operation'=>'grant',
                    'value'=>$contribution->value instanceof AF_ACS_CompetenceRank ? $contribution->value->value : $contribution->value,
                    'source_path'=>$key, 'conditions'=>['source'=>$source->conditions, 'condition_ref'=>$contribution->conditionRef],
                    'applicable'=>$reason === null, 'exclusion_reason'=>$reason, 'policy_version'=>self::STACKING_VERSION];
                if ($evidence !== null) {
                    $row['target_definition'] = $evidence->pin;
                    $row['definition_exclusion_reason'] = $evidence->excludedReason;
                    $row['public_modifier_presence'] = $evidence->publicModifierPresence;
                }
                if ($contribution instanceof AF_ACS_MechanicalModifier) {
                    $policy = $policyByProperty[$property] ?? null;
                    if ($policy === null) self::fail('mechanical_modifier_policy_missing', $property);
                    $this->validateModifier($contribution, $policy);
                    $row['operation'] = $contribution->operation->value;
                    $row['policy_version'] = $policy->version;
                    $row['group'] = $contribution->group;
                    $row['phase'] = $contribution->phase;
                    $row['priority'] = $contribution->priority;
                    $row['limits'] = ['min'=>$contribution->min, 'max'=>$contribution->max,
                        'group_max_sources'=>$policy->groupLimits[$contribution->group] ?? null];
                    $modifiers[$property][$id][$key] = $contribution;
                } elseif ($contribution->value instanceof AF_ACS_CompetenceRank) {
                    $row['operation'] = 'max_learned_rank';
                    $ranks[$property][$id] = $contribution->value;
                } elseif ($reason === null) {
                    $view['properties'][$property][] = $contribution->value;
                }
                $view['provenance'][$property][] = $row;
            }
        }
        foreach ($ranks as $property => $grants) {
            if (!$competenciesOnly || isset($view['properties'][$property])) $this->resolveRank($view, $property, $grants);
        }
        ksort($modifiers, SORT_STRING);
        foreach ($modifiers as $property => $bySource) {
            $this->resolveStage($view, $policyByProperty[$property], $bySource);
        }
        ksort($view['properties'], SORT_STRING);
        ksort($view['provenance'], SORT_STRING);
        ksort($view['sources'], SORT_STRING);
    }

    private function validateModifier(AF_ACS_MechanicalModifier $modifier, AF_ACS_MechanicalPolicy $policy): void
    {
        $unit = match ($modifier->operation) {
            AF_ACS_MechanicalOperation::RelativePercent => $policy->percentUnit,
            AF_ACS_MechanicalOperation::Multiply => $policy->factorUnit,
            default => $policy->unit,
        };
        if ($modifier->phase !== $policy->phase || $modifier->unit !== $unit) {
            self::fail('mechanical_modifier_scope_mismatch', $modifier->property->id());
        }
        if ($modifier->property->id() === 'combat.hp') self::fail('mechanical_use_maximum_hp', 'combat.hp');
    }

    private function resolveRank(array &$view, string $property, array $grants): void
    {
        $rank = AF_ACS_CompetenceRank::Unlearned;
        $winner = null;
        foreach ($view['provenance'][$property] as $row) {
            $id = $row['source_id'];
            if ($row['applicable'] && $grants[$id]->value > $rank->value) {
                $rank = $grants[$id];
                $winner = $id;
            }
        }
        foreach ($view['provenance'][$property] as &$row) {
            if ($row['applicable'] && $row['source_id'] !== $winner) {
                $row['applicable'] = false;
                $row['exclusion_reason'] = 'rank_not_selected';
            }
        }
        unset($row);
        $competence = 'competence.'.substr($property, strlen('learned_rank.'));
        $view['properties'][$property] = ['rank'=>$rank->name, 'value'=>$rank->value];
        $view['properties'][$competence] = $rank->value;
        $rankProvenance = array_map(static function (array $row) use ($competence): array {
            $row['property'] = $competence;
            return $row;
        }, $view['provenance'][$property]);
        $view['provenance'][$competence] = array_merge($rankProvenance, $view['provenance'][$competence] ?? []);
    }

    private function resolveStage(array &$view, AF_ACS_MechanicalPolicy $policy, array $bySource): void
    {
        $property = $policy->property->id();
        $base = $view['properties'][$property] ?? null;
        $unlearned = $policy->property->kind === AF_ACS_MechanicalPropertyKind::Competence && ($base === null || $base === 0);
        $rows = &$view['provenance'][$property];
        $selected = $groups = [];
        foreach ($rows as $index => &$row) {
            $id = $row['source_id'];
            $modifier = $bySource[$id][$row['source_path']] ?? null;
            if (!isset($row['group']) || $modifier === null || !$row['applicable']) continue;
            if ($unlearned) {
                $row['applicable'] = false;
                $row['exclusion_reason'] = 'competence_unlearned';
                continue;
            }
            if ($base === null) self::fail('mechanical_modifier_base_missing', $property);
            if (in_array($row['source_type'], ['equipment','weapon'], true) || str_starts_with((string)$id, 'inventory:')) {
                self::fail('mechanical_equipment_requires_owner_projection', $property);
            }
            $groups[$modifier->group][$id] = true;
            $selected[$id][$modifier->key] = $index;
        }
        unset($row);
        if (!$selected) return;
        foreach ($groups as $group => $sources) {
            if (isset($policy->groupLimits[$group]) && count($sources) > $policy->groupLimits[$group]) {
                self::fail('mechanical_group_limit_exceeded', $property);
            }
        }

        $sources = $indexes = [];
        ksort($selected, SORT_STRING);
        foreach ($selected as $id => $indices) {
            ksort($indices, SORT_STRING);
            $snapshotId = (string)(count($sources) + 1);
            $definitions = [];
            foreach ($indices as $key => $index) {
                $indexes[$snapshotId][] = $index;
                $definitions[] = $bySource[$id][$key]->resolverRow('value');
            }
            $reference = $rows[reset($indices)];
            $sources[] = ['snapshot_id'=>$snapshotId, 'source_id'=>(string)$id, 'source_type'=>$reference['source_type'],
                'source_version'=>$reference['definition_version'], 'modifiers'=>$definitions];
        }

        $evaluation = AF_ACS_Modifiers::stage($base, 'value', $policy->phase, $sources, $policy->resolverPolicy('value'));
        $trace = $evaluation->serverTrace();
        $winner = $trace['set_source'];
        foreach ($trace['ordered_sources'] as $order => $entry) {
            $location = [$entry['source_snapshot_id'], $entry['modifier_index']];
            $index = $indexes[$location[0]][$location[1]];
            $rows[$index]['order'] = $order;
            if ($winner !== null && $location !== $winner) {
                // A losing set still contributes any bounds, as prescribed by the resolver.
                $rows[$index]['value_overridden'] = !in_array($entry['operation'], ['clamp_min','clamp_max'], true);
            }
        }
        $view['properties'][$property] = $evaluation->serverResult()->clamped;
        if ($property === 'maximum.hp') {
            $view['properties']['combat.hp'] = $view['properties'][$property];
            $view['provenance']['combat.hp'] = array_map(static function (array $row): array {
                $row['property'] = 'combat.hp';
                return $row;
            }, $rows);
        }
    }

    private static function fail(string $code, string $path): never
    {
        throw new AF_ACS_FormulaError($code, 'mechanics.'.$path);
    }
}
