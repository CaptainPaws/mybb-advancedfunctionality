<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/GameplayPolicy.php';
require_once __DIR__.'/Numeric.php';

final class AF_ACS_IndividualAP
{
    public const DEFAULT_BUDGET = 3;
    public const PERMANENT_PET_BUDGET = 1;

    public static function configuredBudget(mixed $value): int
    {
        return AF_ACS_Numeric::integer($value, 0, 2147483647);
    }

    public static function fromConfiguration(array $configuration): ?int
    {
        if (AF_ACS_GameplayPolicy::version($configuration) !== AF_ACS_GameplayPolicy::R3) {
            return null;
        }
        return self::configuredBudget($configuration['character_ap_budget'] ?? self::DEFAULT_BUDGET);
    }

    public static function openingBudget(int $characterBudget, string $kind, bool $permanentPetConfirmed = false): ?int
    {
        return match ($kind) {
            'character' => $characterBudget,
            'pet' => $permanentPetConfirmed ? self::PERMANENT_PET_BUDGET : null,
            default => null,
        };
    }

    public static function payer(array $state, string $actor): ?string
    {
        if (isset($state['individual_ap'][$actor])) return $actor;
        $summon = $state['summons'][$actor] ?? null;
        if (!$summon || $summon['status'] !== 'active' || $summon['independent'] || $summon['pending_independent']) return null;
        $owner = $summon['source_entity_id'];
        if (!isset($state['individual_ap'][$owner]) || ($state['entities'][$owner]['life_state'] ?? null) !== 'active'
            || ($state['entities'][$actor]['group_id'] ?? null) !== ($state['entities'][$owner]['group_id'] ?? null)) return null;
        return $owner;
    }

    public static function delta(array $before, array $after): int
    {
        $spent = $before['ap']['current'] - $after['ap']['current'];
        if ($spent < 0 || $after['ap']['current'] < 0 || $after['ap']['maximum'] !== $before['ap']['maximum']
            || $after['version'] <= $before['version'] || $spent === 0) {
            throw new RuntimeException('ACS_AP_STATE_INVALID');
        }
        return $spent;
    }
}
