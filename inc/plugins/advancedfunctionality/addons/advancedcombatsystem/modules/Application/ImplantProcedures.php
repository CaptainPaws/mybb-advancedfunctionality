<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Domain/CyberneticLoad.php';

final class AF_ACS_ImplantProcedures
{
    public const EFFECTS = ['implant_install','implant_remove','implant_activate','implant_deactivate','implant_damage','implant_repair'];

    public function __construct(private AF_ACS_EncounterRepository $repo) {}

    /** Build a locked plan before the check rolls or spends any resources. */
    public function plan(AF_ACS_ActionDefinition $action, array $entity, string $actor): array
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
        if ($action->mode !== AF_ACS_ExecutionMode::Immediate || $action->data['target'] !== 'self'
            || !in_array($action->data['category'],['medical','technical'],true)
            || $actor !== $entity['owner_uid'] || !af_is_addon_enabled('advancedinventory')
            || !af_is_addon_enabled('knowledgebase') || !af_is_addon_enabled('charactersheets')) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }

        global $db;
        require_once AF_ADDONS.'advancedinventory/modules/Implants.php';
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        require_once AF_ADDONS.'charactersheets/charactersheets.php';
        af_charactersheets_require_modules(['combat_snapshot']);
        if (!af_advinv_implant_storage_ready()) throw new RuntimeException('INV_IMPLANT_SCHEMA_NOT_READY');
        $uid = (int)$entity['owner_uid'];
        $sheetId = (int)$entity['sheet_id'];
        $this->repo->assertTalentLoadoutEditable($uid,$sheetId);
        return af_advinv_writer()->participateGrant($uid,function ($writer) use ($uid,$sheetId,$actor,$action,$procedures): array {
            $snapshot = af_charactersheets_prepare_combat_snapshot($sheetId,(int)$actor,['mechanical_projection'=>'acs-mechanical-properties.v1']);
            if (empty($snapshot['ready'])) throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
            $origin = null;
            $anatomy = null;
            foreach ($snapshot['sources'] as $source) {
                if ($source['type'] !== 'arpg_origin') continue;
                $origin = $source['key'];
                $anatomy = af_kb_anatomy_resolve($origin,$source['rules'],$source['version']);
                break;
            }
            $installed = af_advinv_installed_implants($uid,$sheetId,true);
            $plans = [];
            foreach ($procedures as $degree=>$effect) {
                $key = $effect['key'];
                $operation = substr($effect['kind'],8);
                $rows = $writer->rows('SELECT id FROM '.$writer->table('items')." WHERE uid=? AND kb_type='arpg_item'
                    AND kb_key=? AND subtype='implant' AND qty=1 ORDER BY id FOR UPDATE",[$uid,$key]);
                $eligible = [];
                foreach ($rows as $row) {
                    $id = (int)$row['id'];
                    if (isset($installed[$id]) !== ($operation !== 'install')) continue;
                    if ($operation === 'install') {
                        $bound = $writer->rows('SELECT item_id FROM '.$writer->table('implants').' WHERE item_id=? FOR UPDATE',[$id]);
                        if ($bound) continue;
                    }
                    $eligible[] = $id;
                    if (count($eligible) > 1) break;
                }
                if (count($eligible) !== 1) throw new RuntimeException('ACS_IMPLANT_SELECTION_UNAVAILABLE');
                $id = $eligible[0];
                $before = isset($installed[$id]) ? array_intersect_key($installed[$id],['slot'=>1,'active'=>1,'functional'=>1]) : null;
                $entry = af_kb_arpg_acs_lookup('arpg_item',$key);
                $definition = $entry ? af_kb_implant_definition($entry) : null;
                $rules = $definition['rules'] ?? [];
                if (($rules['procedures'][$operation] ?? null) !== $action->reference->key
                    || ($before !== null && ($installed[$id]['definition']['definition_version'] ?? null) !== $definition['definition_version'])) {
                    throw new RuntimeException('ACS_IMPLANT_PROCEDURE_UNAVAILABLE');
                }
                $after = match ($operation) {
                    'install'=>['slot'=>$effect['slot'],'active'=>true,'functional'=>true],
                    'remove'=>null,
                    'activate'=>array_replace($before,['active'=>true]),
                    'deactivate'=>array_replace($before,['active'=>false]),
                    'damage'=>array_replace($before,['active'=>false,'functional'=>false]),
                    'repair'=>array_replace($before,['functional'=>true]),
                };
                if ($before === $after || ($operation === 'activate' && !$before['functional'])) {
                    throw new RuntimeException('ACS_IMPLANT_PROCEDURE_UNAVAILABLE');
                }
                if ($operation === 'install') self::compatible($key,$effect['slot'],$origin,$rules,$anatomy,$installed);
                if ($operation === 'install' || $operation === 'activate') {
                    $load = AF_ACS_CyberneticLoad::project(array_replace($installed,[$id=>$after+['definition'=>$definition]]),$anatomy);
                    if (in_array($load['state'],['unavailable','critical'],true)) throw new RuntimeException('ACS_IMPLANT_CAPACITY_UNAVAILABLE');
                }
                $plans[$degree] = ['item_id'=>$id,'key'=>$key,'pin'=>$definition['definition_version'],
                    'before'=>$before,'after'=>$after,'anatomy_pins'=>$anatomy['pins'] ?? []];
            }
            return $plans;
        });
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
