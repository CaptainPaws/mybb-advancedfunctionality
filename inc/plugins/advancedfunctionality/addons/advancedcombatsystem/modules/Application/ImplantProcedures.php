<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Domain/CyberneticLoad.php';

final class AF_ACS_ImplantSelection extends RuntimeException
{
    public function __construct(public readonly array $options)
    {
        parent::__construct('ACS_IMPLANT_SELECTION_REQUIRED');
    }
}

final class AF_ACS_ImplantProcedures
{
    public const EFFECTS = ['implant_install','implant_remove','implant_activate','implant_deactivate','implant_damage','implant_repair'];

    public function __construct(private AF_ACS_EncounterRepository $repo) {}

    /** Build a locked plan before the check rolls or spends any resources. */
    public function plan(AF_ACS_ActionDefinition $action, array $entity, string $actor, bool $locked = true, ?int $selectedItem = null, ?string $selectedSlot = null): array
    {
        $procedures = [];
        foreach ($action->data['consequences'] as $degree=>$effects) {
            foreach ($effects as $effect) {
                if (!in_array($effect['kind'],self::EFFECTS,true)) continue;
                if (isset($procedures[$degree])) throw new RuntimeException('ACS_CHECK_CAPABILITY');
                $procedures[$degree] = $effect;
            }
        }
        if (!$procedures) return [];
        // Cross-owner procedures need a separate durable patient consent grant.
        $published=$action->mode===AF_ACS_ExecutionMode::Post;
        if ((!$published && $action->mode !== AF_ACS_ExecutionMode::Immediate) || $action->data['target'] !== 'self'
            || !in_array($action->data['category'],['medical','technical'],true)
            || !in_array('inventory.implant',$action->data['capabilities'],true) || $actor !== $entity['owner_uid'] || !af_is_addon_enabled('advancedinventory')
            || !af_is_addon_enabled('knowledgebase') || !af_is_addon_enabled('charactersheets')) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
        if ($published) {
            foreach ($procedures as $effect) {
                if (!in_array($effect['kind'],['implant_damage','implant_deactivate','implant_repair'],true)) {
                    throw new RuntimeException('ACS_CHECK_CAPABILITY');
                }
            }
        }

        global $db;
        require_once AF_ADDONS.'advancedinventory/modules/Implants.php';
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        require_once AF_ADDONS.'charactersheets/charactersheets.php';
        af_charactersheets_require_modules(['combat_snapshot']);
        if (!af_advinv_implant_storage_ready()) throw new RuntimeException('INV_IMPLANT_SCHEMA_NOT_READY');
        $uid = (int)$entity['owner_uid'];
        $sheetId = (int)$entity['sheet_id'];
        if ($locked) {
            AF_ACS_TransactionManager::assertOwnedConnection($db->write_link);
            $this->repo->assertTalentLoadoutEditable($uid,$sheetId);
        }
        $prepare = static function ($writer) use ($uid,$sheetId,$actor,$action,$procedures,$locked,$selectedItem,$selectedSlot): array {
            $snapshot = af_charactersheets_prepare_combat_snapshot($sheetId,(int)$actor,['mechanical_projection'=>'acs-mechanical-properties.v1']);
            if (empty($snapshot['ready'])) throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
            $origin = null;
            $anatomy = null;
            foreach ($snapshot['sources'] as $source) {
                if ($source['type'] !== 'arpg_origin') continue;
                $origin = $source['key'];
                $anatomy = $snapshot['cybernetics']['anatomy'] ?? null;
                break;
            }
            $installed = af_advinv_installed_implants($uid,$sheetId,$locked);
            $loadBefore = AF_ACS_CyberneticLoad::project($installed,$anatomy);
            $suffix = $locked ? ' FOR UPDATE' : '';
            $plans = [];
            foreach ($procedures as $degree=>$effect) {
                $key = $effect['key'];
                $operation = substr($effect['kind'],8);
                $rows = $writer->rows('SELECT t.id,t.title,i.item_id AS installed_id FROM '.$writer->table('items').' t
                    LEFT JOIN '.$writer->table('implants')." i ON i.item_id=t.id
                    WHERE t.uid=? AND t.kb_type='arpg_item' AND t.kb_key=? AND t.subtype='implant'
                    AND t.qty=1 ORDER BY t.id".$suffix,[$uid,$key]);
                $eligible = [];
                foreach ($rows as $row) {
                    $id = (int)$row['id'];
                    if ($operation === 'install' ? $row['installed_id'] !== null : !isset($installed[$id])) continue;
                    $eligible[$id] = $row['title'];
                }
                if ($selectedItem !== null && !isset($eligible[$selectedItem])) throw new RuntimeException('ACS_IMPLANT_SELECTION_UNAVAILABLE');
                if (!$eligible) throw new RuntimeException('ACS_IMPLANT_SELECTION_UNAVAILABLE');
                if ($selectedItem === null && count($eligible) !== 1) {
                    $options = [];
                    foreach (array_slice($eligible,0,100,true) as $id=>$title) {
                        $options[] = ['value'=>(string)$id,'label'=>trim((string)$title).' · '.(count($options)+1)];
                    }
                    throw new AF_ACS_ImplantSelection(['items'=>$options]);
                }
                $id = $selectedItem ?? (int)array_key_first($eligible);
                $before = isset($installed[$id]) ? array_intersect_key($installed[$id],['slot'=>1,'active'=>1,'functional'=>1]) : null;
                $entry = af_kb_arpg_acs_lookup('arpg_item',$key);
                $definition = $entry ? af_kb_implant_definition($entry) : null;
                $rules = $definition['rules'] ?? [];
                if (($rules['procedures'][$operation] ?? null) !== $action->reference->key
                    || ($before !== null && ($installed[$id]['definition']['definition_version'] ?? null) !== $definition['definition_version'])) {
                    throw new RuntimeException('ACS_IMPLANT_PROCEDURE_UNAVAILABLE');
                }
                $slot = $effect['slot'] ?? $selectedSlot;
                if ($operation === 'install') {
                    if ($selectedSlot !== null && $selectedSlot !== $slot) throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
                    if ($slot === null) {
                        $choices = [];
                        foreach (array_keys($anatomy['slots'] ?? []) as $candidate) {
                            try {
                                self::compatible($key,$candidate,$origin,$rules,$anatomy,$installed);
                                $choices[$candidate] = $anatomy['slots'][$candidate]['name'][AF_ACS_CheckLabels::locale()];
                            } catch (RuntimeException $error) {
                                continue;
                            }
                        }
                        if (!$choices) throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
                        if (count($choices) !== 1) throw new AF_ACS_ImplantSelection(['slots'=>array_map(
                            static fn(string $value,string $label): array => compact('value','label'),array_keys($choices),array_values($choices))]);
                        $slot = array_key_first($choices);
                    }
                    self::compatible($key,$slot,$origin,$rules,$anatomy,$installed);
                } elseif ($selectedSlot !== null && $selectedSlot !== $before['slot']) {
                    throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
                }
                $after = match ($operation) {
                    'install'=>['slot'=>$slot,'active'=>true,'functional'=>true],
                    'remove'=>null,
                    'activate'=>array_replace($before,['active'=>true]),
                    'deactivate'=>array_replace($before,['active'=>false]),
                    'damage'=>array_replace($before,['active'=>false,'functional'=>false]),
                    'repair'=>array_replace($before,['functional'=>true]),
                };
                if ($before === $after || ($operation === 'activate' && !$before['functional'])) {
                    throw new RuntimeException('ACS_IMPLANT_PROCEDURE_UNAVAILABLE');
                }
                $updated = $installed;
                if ($after === null) unset($updated[$id]); else $updated[$id] = $after+['definition'=>$definition];
                $position = $after['slot'] ?? $before['slot'];
                $positionRule = $anatomy['slots'][$position] ?? null;
                $load = AF_ACS_CyberneticLoad::project($updated,$anatomy);
                if (in_array($operation,['install','activate'],true)) {
                    $policy = $anatomy['overload'] ?? [];
                    $permitted = $load['state'] !== 'unavailable' && $operation === 'install' && isset($policy['maximum_percent'])
                        && in_array($action->reference->key,$policy['actions'],true)
                        && (!empty($action->data['check']['minimum_rank']) || !empty($action->data['check']['requirements']))
                        && $load['used'] * 100 <= $load['capacity'] * $policy['maximum_percent'];
                    if ($load['state'] === 'unavailable' || ($load['state'] === 'critical' && !$permitted)) {
                        throw new RuntimeException('ACS_IMPLANT_CAPACITY_UNAVAILABLE');
                    }
                }
                $plans[$degree] = ['item_id'=>$id,'key'=>$key,'pin'=>$definition['definition_version'],
                    'before'=>$before,'after'=>$after,'anatomy_pins'=>$anatomy['pins'] ?? [],
                    'position'=>$position,'position_labels'=>$positionRule['name'] ?? [],
                    'position_capacity'=>$positionRule['capacity'] ?? null,
                    'position_used'=>$snapshot['cybernetics']['occupied'][$position] ?? 0,
                    'load_before'=>$loadBefore['used'],'load_after'=>$load['used'],'capacity'=>$load['capacity'],
                    'overload'=>$load['state'] === 'critical' && $operation==='install'];
            }
            return $plans;
        };
        $writer = af_advinv_writer();
        return $locked ? $writer->participateGrant($uid,$prepare) : $prepare($writer);
    }

    public static function fingerprint(array $plans): string
    {
        return hash('sha256',AF_ACS_Repository::json(['schema_version'=>1,'implants'=>$plans]));
    }

    private static function compatible(string $key, string $slotKey, ?string $origin, array $rules, ?array $anatomy, array $installed): void
    {
        $slot = $anatomy['slots'][$slotKey] ?? null;
        if (!$slot || !in_array($slotKey,$rules['slots'],true) || !in_array($rules['category'],$slot['categories'],true)
            || (!empty($rules['origins']) && !in_array($origin,$rules['origins'],true))) {
            throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
        }
        $occupied = 0;
        foreach ($installed as $other) {
            $definition = $other['definition']['rules'] ?? null;
            if (!$definition || in_array($other['key'],$rules['excludes'] ?? [],true)
                || in_array($key,$definition['excludes'] ?? [],true)) throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
            if ($other['slot'] === $slotKey) $occupied += $definition['size'];
        }
        if ($occupied + $rules['size'] > $slot['capacity']) throw new RuntimeException('ACS_IMPLANT_SLOT_UNAVAILABLE');
    }
}
