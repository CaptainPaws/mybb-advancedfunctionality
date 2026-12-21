<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../../Domain/MechanicalProperties.php';
require_once __DIR__.'/../../Domain/Effects.php';

/** Project already-authorized ACS records supplied by a server caller. No owner operation is started here. */
final class AF_ACS_MechanicalCombatSources
{
    /** Input is a prepared IC-INV/ACS consume spec for the selected owner, never an Inventory catalog row. */
    public static function consumable(array $spec, int $ownerUid): AF_ACS_MechanicalInput
    {
        if ($ownerUid < 1 || ($spec['owner_uid'] ?? null) !== $ownerUid || ($spec['schema_version'] ?? null) !== 1
            || ($spec['operation'] ?? null) !== 'consume' || ($spec['subtype'] ?? null) !== 'consumable'
            || ($spec['qty'] ?? null) !== 1 || !is_int($spec['item_id'] ?? null) || $spec['item_id'] < 1
            || !is_array($spec['pin'] ?? null) || !is_array($spec['effects'] ?? null)
            || !array_is_list($spec['effects']) || !$spec['effects']) {
            throw new AF_ACS_FormulaError('mechanical_consumable_unsupported', 'mechanics.consumable');
        }
        foreach ($spec['effects'] as $effect) {
            if (!is_array($effect) || array_diff(array_keys($effect), ['op','value']) || ($effect['op'] ?? null) !== 'add_hp'
                || !is_int($effect['value'] ?? null) || $effect['value'] < 1) {
                throw new AF_ACS_FormulaError('mechanical_consumable_unsupported', 'mechanics.consumable');
            }
        }
        $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::Consumable, 'consumable:'.$spec['item_id'],
            $spec['pin'], AF_ACS_MechanicalScope::Encounter, null, ['owner_revalidation_required'=>true]);
        return new AF_ACS_MechanicalInput($source, [new AF_ACS_MechanicalGrant(
            new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Action, 'consume:'.$spec['item_id']),
            ['operation'=>'consume', 'definition_version'=>$spec['pin'], 'effects'=>$spec['effects'], 'qty'=>$spec['qty']],
        )]);
    }

    /** Only the existing ordinary-action restriction is projected from a retained status. */
    public static function status(array $row, array $statusInstances, string $sessionId, string $encounterId, string $entityId): AF_ACS_MechanicalInput
    {
        if (($row['schema_version'] ?? null) !== 1 || ($row['target_entity_id'] ?? null) !== $entityId
            || ($row['session_id'] ?? null) !== $sessionId || ($row['encounter_id'] ?? null) !== $encounterId
            || !in_array($row['status'] ?? null, ['active','removed'], true) || !is_string($row['id'] ?? null)
            || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $row['id']) || ($statusInstances[$row['id']] ?? null) !== $row || !is_array($row['spec'] ?? null)
            || !is_array($row['status_definition_ref'] ?? null)) {
            throw new AF_ACS_FormulaError('mechanical_status_unsupported', 'mechanics.status');
        }
        $spec = $row['spec'];
        AF_ACS_Effects::statusSpec($spec);
        $stacks = AF_ACS_Numeric::integer($row['stacks'] ?? null, 0, $spec['stack_max']);
        $remaining = AF_ACS_Numeric::integer($row['remaining_duration'] ?? null, 0, 2147483647);
        if (($row['status'] === 'active') !== ($stacks > 0) || ($row['duration_unit'] ?? null) !== $spec['duration']['unit']) {
            throw new AF_ACS_FormulaError('mechanical_status_invalid', 'mechanics.status');
        }
        $scope = match ($spec['scope']) {
            'combat'=>AF_ACS_MechanicalScope::Encounter, 'session'=>AF_ACS_MechanicalScope::Session,
            'persistent'=>AF_ACS_MechanicalScope::Persistent,
        };
        $reason = $row['status'] === 'active' ? null : 'status_removed';
        if ($reason === null && !AF_ACS_FormLayers::enabled($statusInstances, $row)) $reason = 'status_suppressed';
        $source = new AF_ACS_MechanicalSource(AF_ACS_MechanicalSourceKind::TemporaryEffect, 'status:'.$row['id'],
            $row['status_definition_ref'], $scope, $reason,
            ['status'=>$row['status'], 'stacks'=>$stacks, 'remaining_duration'=>$remaining, 'stack_max'=>$spec['stack_max'],
                'repeat_rule'=>$spec['repeat_rule'], 'effect_policy'=>AF_ACS_Effects::VERSION]);
        $grants = [];
        if (($spec['mechanical_parameters']['blocks_ordinary_actions'] ?? false) === true) {
            $grants[] = new AF_ACS_MechanicalGrant(
                new AF_ACS_MechanicalProperty(AF_ACS_MechanicalPropertyKind::Restriction, 'ordinary_actions'),
                ['blocks'=>true, 'definition_version'=>$row['status_definition_ref']],
            );
        }
        return new AF_ACS_MechanicalInput($source, $grants);
    }
}
