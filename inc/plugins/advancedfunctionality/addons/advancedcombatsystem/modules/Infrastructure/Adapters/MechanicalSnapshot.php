<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/CharacterSheetAdapter.php';
require_once __DIR__.'/../../Domain/MechanicalProperties.php';

/** Translate the owner projection without re-evaluating legacy stats, RES or maximum EP. */
final class AF_ACS_MechanicalSnapshot
{
    public static function read(int $sheetId, int $actorUid): array
    {
        return (new AF_ACS_CharacterSheetAdapter())->createSnapshot($sheetId, $actorUid, [
            'mechanical_projection'=>AF_ACS_MechanicalResult::VERSION,
        ]);
    }

    public static function project(array $snapshot): array
    {
        if (($snapshot['mechanical_projection'] ?? null) !== AF_ACS_MechanicalResult::VERSION
            || ($snapshot['calculation_policy'] ?? null) !== 'cs-arpg-legacy-additive-v1'
            || ($snapshot['numeric_policy'] ?? null) !== AF_ACS_Numeric::POLICY) {
            throw new AF_ACS_FormulaError('mechanical_projection_unsupported', 'mechanics.snapshot');
        }

        $properties = $sources = $provenance = [];
        foreach ($snapshot['base_characteristics'] as $key => $value) $properties['base.'.$key] = $value;
        foreach ($snapshot['characteristics'] as $key => $value) $properties['combat.'.$key] = $value;
        $properties['maximum.hp'] = $snapshot['resources']['hp']['maximum'];
        $properties['derived.level'] = (int)$snapshot['stat_provenance']['level']['value'];

        $character = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Character,
            'character:'.$snapshot['identity']['kb_key'], $snapshot['identity']['definition_version']);
        $sources[$character->id] = $character->reference();
        $level = $snapshot['stat_provenance']['level'];
        $levelSource = self::levelSource($snapshot, $character);
        $sources[$levelSource->id] = $levelSource->reference();
        $provenance['derived.level'][] = self::entry($levelSource->reference(), 'derived.level', 'owner_projection',
            $properties['derived.level'], $level['source']);

        foreach ($snapshot['equipment'] as $item) {
            $source = new AF_ACS_MechanicalSource(
                $item['subtype'] === 'weapon' || str_starts_with($item['slot'], 'weapon_')
                    ? AF_ACS_MechanicalSourceKind::Weapon : AF_ACS_MechanicalSourceKind::Equipment,
                'inventory:'.$item['item_id'], $item['kb_ref']['version']);
            $sources[$source->id] = $source->reference() + ['definition_key'=>$item['kb_ref']['key'], 'slot'=>$item['slot'],
                'instance_fingerprint'=>$item['instance_fingerprint']];
        }
        foreach ($snapshot['talent_states'] as $key => $state) {
            if ($state['version'] === null) continue;
            $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Talent, 'talent:'.$key, $state['version']);
            $sources[$source->id] = $source->reference() + ['conditions'=>$state['availability']['requirements'],
                'applicable'=>$state['availability']['reason'] === null, 'exclusion_reason'=>$state['availability']['reason']];
        }

        $statKeys = [];
        foreach (af_kb_arpg_character_stat_registry() as $key => $entry) $statKeys[$entry['vm_field']] = $entry['acs_key'] ?? $key;
        foreach ($snapshot['source_breakdown'] as $index => $row) {
            $id = $row['source_id'];
            if (!isset($sources[$id])) {
                $kind = AF_ACS_MechanicalSourceKind::tryFrom($row['source_type']);
                if ($kind === null) throw new AF_ACS_FormulaError('mechanical_source_unsupported', 'mechanics.snapshot');
                $sources[$id] = (new AF_ACS_MechanicalSource($kind, $id, $row['source_version']))->reference();
            }
            $isBase = !isset($row['source_path']);
            $reason = $row['availability']['reason'] ?? null;
            $contributions = isset($row['contributions'])
                ? array_intersect_key($row['contributions'], $statKeys) : [$row['stat_key']=>$row['value']];
            foreach ($contributions as $key => $value) {
                $stat = $statKeys[$key] ?? $key;
                $excluded = $reason;
                if (!$row['included_in_total']) $excluded ??= 'value_not_provided';
                if ($stat === 'accuracy' && ($row['accuracy_included_in_total'] ?? true) === false) $excluded = 'explicit_accuracy_total';
                $conditions = array_filter([
                    'active_talent_requirements'=>$row['availability']['requirements'] ?? [],
                    'condition_text'=>$row['condition_text'] ?? null,
                    'requires_no_explicit_accuracy'=>$stat === 'accuracy' && isset($row['accuracy_included_in_total']),
                ]);
                $targets = $isBase ? ['base.'.$stat, 'combat.'.$stat] : ['combat.'.$stat];
                if ($stat === 'hp') $targets[] = 'maximum.hp';
                foreach ($targets as $property) {
                    $provenance[$property][] = self::entry($sources[$id], $property, $row['operation'], $value,
                        $row['source_path'] ?? 'source_breakdown.'.$index, $excluded,
                        ['conditions'=>$conditions] + array_intersect_key($row, ['before'=>true,'after'=>true]));
                }
            }
        }

        $resBaseline = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Rules, 'kb:character-res-baseline-v1', [
            'version'=>$snapshot['element_registry_version'], 'alias_policy'=>$snapshot['element_alias_policy'],
            'fingerprint'=>af_kb_arpg_acs_fingerprint(af_kb_arpg_character_resistance_baseline()),
        ]);
        $sources[$resBaseline->id] = $resBaseline->reference();
        foreach ($snapshot['resistances'] as $key => $resistance) {
            $property = 'resistance.'.$key;
            $properties[$property] = $resistance['value'];
            foreach ($resistance['provenance'] as $row) {
                $source = $sources[$row['source']] ?? null;
                if ($source === null) throw new AF_ACS_FormulaError('mechanical_resistance_source_missing', 'mechanics.snapshot');
                $provenance[$property][] = self::entry($source, $property, 'owner_resistance_add', $row['value'],
                    isset($row['bucket']) ? $row['bucket'].'.'.$row['index'] : 'baseline', null,
                    ['policy_version'=>$snapshot['element_registry_version']]);
            }
        }

        foreach ($snapshot['abilities'] as $row) {
            $definition = $row['definition'];
            if (!is_array($definition)) throw new AF_ACS_FormulaError('mechanical_ability_definition_missing', 'mechanics.snapshot');
            $reference = $definition['references']['ability_kb_key'] ?? null;
            $key = ($reference['resolved'] ?? false) ? 'kb:'.$reference['entry_key'] : $character->id.':'.$row['index'];
            $property = (new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Ability, $key))->id();
            $grant = ['definition_version'=>$row['version'], 'definition'=>$definition,
                'availability'=>'listed', 'conditions'=>array_intersect_key($definition['parameters'] ?? [],
                    ['conditions'=>true, 'application_conditions'=>true, 'requirements'=>true]),
                'constraints'=>array_intersect_key($definition['parameters'] ?? [], array_flip([
                    'weapon_types','applicability','targeting','target','range','cooldown','cost_resource','cost_value','timing',
                ])),
                'modifiers_in_character_total'=>$row['modifiers_in_character_total']];
            $properties[$property][] = $grant;
            $provenance[$property][] = self::entry($character->reference(), $property, 'grant', $grant, 'character_abilities.'.$row['index'], null,
                ['conditions'=>$grant['conditions']]);
        }

        foreach ($snapshot['cybernetics']['installed'] ?? [] as $implant) {
            if (!$implant['definition']) continue;
            $id = 'implant:'.$implant['id'];
            $sources[$id] = (new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Implant,$id,
                $implant['definition']['definition_version']))->reference();
        }

        $energy = $snapshot['energy'] ?? null;
        if ($energy !== null) self::energy($energy, $character, $sources, $properties, $provenance);
        foreach ($snapshot['excluded_talent_sources'] as $source) {
            self::excludedTalent($source, $sources[$source['id']], $provenance);
        }
        foreach ($snapshot['development_modifiers'] ?? [] as $property=>$trace) {
            $provenance[$property] = [...($provenance[$property] ?? []),...$trace['provenance']];
        }
        return ['properties'=>$properties, 'provenance'=>$provenance, 'sources'=>$sources, 'talents'=>$snapshot['talent_states'],
            'baseline_fingerprint'=>$snapshot['fingerprint'], 'baseline_policy'=>$snapshot['calculation_policy'],
            'energy_status'=>$energy['status'] ?? 'not_configured', 'diagnostics'=>$snapshot['diagnostics']];
    }

    private static function levelSource(array $snapshot, AF_ACS_MechanicalSource $character): AF_ACS_MechanicalSource
    {
        $levelSource = $snapshot['stat_provenance']['level']['source'];
        if ($levelSource === 'character.profile') return $character;
        [$table, $predicate, $id] = match ($levelSource) {
            'sheet.progress'=>[AF_CS_SHEETS_TABLE, 'id='.$snapshot['identity']['sheet_id'], 'sheet:'.$snapshot['identity']['sheet_id']],
            'balance.exp'=>[AF_BALANCE_TABLE, 'uid='.$snapshot['identity']['owner_uid'], 'balance:'.$snapshot['identity']['owner_uid']],
            default=>throw new AF_ACS_FormulaError('mechanical_level_source_unknown', 'mechanics.snapshot'),
        };
        foreach ($snapshot['read_set'] as $read) {
            if ($read['table'] === $table && $read['where'] === $predicate) {
                return new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Progression, $id,
                    ['fingerprint'=>$read['hash'], 'version'=>$snapshot['builder_version']]);
            }
        }
        throw new AF_ACS_FormulaError('mechanical_level_source_missing', 'mechanics.snapshot');
    }

    private static function excludedTalent(array $source, array $reference, array &$provenance): void
    {
        $issues = [];
        $details = ['conditions'=>['active_talent_requirements'=>$source['availability']['requirements']]];
        $reason = $source['availability']['reason'];
        // Use KB's normalization for the excluded candidate evidence too.
        foreach (af_kb_arpg_character_resistances([$source], $issues) as $key => $resistance) {
            foreach ($resistance['provenance'] as $row) {
                if ($row['source'] !== $source['id']) continue;
                $property = 'resistance.'.$key;
                $provenance[$property][] = self::entry($reference, $property, 'owner_resistance_add', $row['value'],
                    $row['bucket'].'.'.$row['index'], $reason, $details);
            }
        }
        $modifiers = $source['rules']['math_modifiers'] ?? [];
        foreach (is_array($modifiers) ? $modifiers : [] as $index => $row) {
            if (!is_array($row) || ($row['stat_key'] ?? null) !== 'ep' || af_kb_arpg_math_modifier_errors($row)) continue;
            $provenance['maximum.ep'][] = self::entry($reference, 'maximum.ep', $row['operation'], $row['value'],
                'math_modifiers.'.$index, $reason, ['conditions'=>$details['conditions'] + ['condition_ref'=>$row['condition_ref']]]);
        }
    }

    private static function energy(array $energy, AF_ACS_MechanicalSource $character, array $sources, array &$properties, array &$provenance): void
    {
        $property = 'maximum.ep';
        $ready = $energy['status'] === 'ready';
        if ($ready) $properties[$property] = $energy['ep_max'];
        $reason = $ready ? null : 'ep_calculation_blocked';
        foreach (array_merge(array_values($energy['base']), $energy['modifiers']) as $row) {
            $id = match ($row['kind']) {
                'origin', 'origin_variant', 'archetype' => 'arpg_'.$row['kind'].':'.$row['key'],
                default => $row['id'],
            };
            $source = $sources[$id] ?? null;
            if ($source === null) throw new AF_ACS_FormulaError('mechanical_energy_source_missing', 'mechanics.snapshot');
            $modifier = $row['definition'] ?? null;
            $operation = $modifier['operation'] ?? ($energy['formula'] !== null ? 'formula_input' : 'owner_base_ep_add');
            $provenance[$property][] = self::entry($source, $property, $operation, $modifier['value'] ?? $row['value'] ?? null,
                $row['source_path'] ?? 'base_ep', $reason, ['policy_version'=>$energy['contract_version'],
                    'conditions'=>['condition_ref'=>$modifier['condition_ref'] ?? null], 'definition'=>$modifier]);
        }
        if ($energy['formula'] !== null) {
            $formula = $energy['formula'];
            $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Rules,
                'formula_def:'.$formula['pin']['key'], $formula['pin']);
            $provenance[$property][] = self::entry($source->reference(), $property, 'formula_base', $formula['value'],
                'ep_formula', $reason, ['policy_version'=>$energy['contract_version'],
                    'binding'=>$character->reference(), 'references'=>$formula['references']]);
        }
    }

    private static function entry(array $source, string $property, string $operation, mixed $value, string $path,
        ?string $reason = null, array $details = []): array
    {
        unset($source['conditions'], $source['applicable'], $source['exclusion_reason']);
        return $source + $details + ['property'=>$property, 'operation'=>$operation, 'value'=>$value, 'source_path'=>$path,
            'conditions'=>[], 'applicable'=>$reason === null, 'exclusion_reason'=>$reason, 'policy_version'=>'cs-arpg-legacy-additive-v1'];
    }
}
