<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Domain/CompetencySource.php';

final class AF_ACS_StartingCompetencyPolicy
{
    public const LIMIT = 'af_acs_starting_competency_limit';
    public const RANKS = 'af_acs_starting_competency_ranks';
    public const MODE = 'af_acs_starting_competency_mode';
    public const CUTOFF = 'af_acs_starting_competency_cutoff';

    public function __construct(
        public readonly ?int $limit,
        public readonly array $ranks,
        public readonly bool $valid,
        public readonly ?int $cutoff,
    ) {}

    public static function integer(string $value): ?int
    {
        if (!preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value)) return null;
        $integer = (int)$value;
        return (string)$integer === $value ? $integer : null;
    }

    public static function fromSettings(array $settings): self
    {
        $limitText = (string)($settings[self::LIMIT] ?? '');
        $limit = self::integer($limitText);
        $cutoffText = (string)($settings[self::CUTOFF] ?? '');
        $cutoff = self::integer($cutoffText);
        $rankText = trim((string)($settings[self::RANKS] ?? ''));
        $ranks = [];
        foreach ($rankText === '' ? [] : explode(',', $rankText) as $text) {
            $value = self::integer(trim($text));
            $rank = $value === null ? null : AF_ACS_CompetenceRank::tryFrom($value);
            if ($rank === null || $rank === AF_ACS_CompetenceRank::Unlearned || isset($ranks[$value])) {
                return new self($limit, [], false, $cutoff);
            }
            $ranks[$value] = $value;
        }
        ksort($ranks, SORT_NUMERIC);
        return new self($limit, array_values($ranks),
            ($limitText === '' || $limit !== null) && ($cutoffText === '' || ($cutoff ?? 0) > 0), $cutoff);
    }

    public static function confirmationMode(array $settings): ?string
    {
        $mode = $settings[self::MODE] ?? null;
        return in_array($mode, ['auto','manual'], true) ? $mode : null;
    }

    public function version(): array
    {
        return ['declared_version'=>'1', 'fingerprint'=>af_kb_arpg_acs_fingerprint([$this->limit,$this->ranks])];
    }
}

final class AF_ACS_StartingCompetencyResult
{
    public function __construct(public readonly ?string $error, public readonly ?array $record = null) {}
}

final class AF_ACS_StartingCompetencies
{
    public const CONTRACT = 'af-atf.starting-competencies.v1';

    /**
     * The owner supplies the authorized class, the discoverable catalog, and any already learned ranks.
     * Choices are versioned references decoded by the owner from current form handles or stored data.
     */
    public function validate(string $class, ?array $definition, AF_ACS_StartingCompetencyPolicy $policy,
        array $catalog, array $choices, array $learned = [], bool $includeClassGrants = true): AF_ACS_StartingCompetencyResult
    {
        if (!$policy->valid) return new AF_ACS_StartingCompetencyResult('configuration');
        if (!$definition) return new AF_ACS_StartingCompetencyResult('class_required');
        if (af_kb_starting_competency_rules($definition['rules'], true) !== null) {
            return new AF_ACS_StartingCompetencyResult('configuration');
        }
        $rules = $definition['rules']['starting_competencies'] ?? [];
        $options = array_column($rules['options'] ?? [], null, 'key');
        $grants = $rules['grants'] ?? [];
        foreach (array_merge($grants, array_values($options)) as $row) {
            if (!self::current($row, $catalog)) return new AF_ACS_StartingCompetencyResult('configuration');
        }
        $blocked = array_fill_keys(array_column($grants, 'key'), true);
        $counts = ['general'=>0,'class'=>0];
        foreach ($choices as $choice) {
            if (!is_array($choice) || !self::current($choice, $catalog)) return new AF_ACS_StartingCompetencyResult('stale');
            $key = $choice['key'];
            $group = $choice['group'] ?? null;
            $rank = $choice['rank'] ?? null;
            if (isset($blocked[$key]) || ($learned[$key] ?? AF_ACS_CompetenceRank::Unlearned) !== AF_ACS_CompetenceRank::Unlearned) {
                return new AF_ACS_StartingCompetencyResult('known');
            }
            if ($group === 'general' && in_array($rank, $policy->ranks, true)) $limit = $policy->limit ?? 0;
            elseif ($group === 'class' && $rank === ($options[$key]['rank'] ?? false)) $limit = $rules['limit'] ?? 0;
            else return new AF_ACS_StartingCompetencyResult('stale');
            if (++$counts[$group] > $limit) return new AF_ACS_StartingCompetencyResult('limit');
            $blocked[$key] = true;
        }
        return new AF_ACS_StartingCompetencyResult(null, [
            'contract'=>self::CONTRACT, 'class'=>$class, 'class_version'=>$definition['definition_version'],
            'policy'=>$policy->version(), 'items'=>$choices, 'grants'=>$includeClassGrants ? $grants : [],
        ]);
    }

    private static function current(array $row, array $catalog): bool
    {
        $key = $row['key'] ?? null;
        $pin = $row['definition_version'] ?? null;
        $definition = is_string($key) ? ($catalog[$key] ?? null) : null;
        return !empty($definition['public']) && ($row['category'] ?? $definition['category_key']) === $definition['category_key']
            && af_kb_specialization_pin_valid($pin) && af_kb_specialization_same_pin($pin, $definition['definition_version']);
    }

    /** Construct sources from canonical server records for draft or accepted projection. */
    public static function sources(array $record, ?int $sheetId, ?string $ownerRef = null,
        string $prefix = 'starting-competencies'): array
    {
        $groups = ['grant'=>$record['grants'], 'general'=>[], 'class'=>[]];
        foreach ($record['items'] as $item) $groups[$item['group']][] = $item;
        $sources = [];
        foreach ($groups as $group => $rows) {
            if (!$rows) continue;
            $source = new AF_ACS_MechanicalSource(
                $group === 'general' ? AF_ACS_MechanicalSourceKind::StartingChoice : AF_ACS_MechanicalSourceKind::Archetype,
                $prefix.':'.$group,
                $group === 'general' ? $record['policy'] : $record['class_version'],
                conditions:['policy'=>$record['policy'], 'class'=>$record['class'], 'class_version'=>$record['class_version']],
            );
            $contributions = array_map(static fn(array $row): AF_ACS_CompetencyContribution =>
                new AF_ACS_CompetencyContribution($row['key'], $row['definition_version'], AF_ACS_CompetenceRank::from($row['rank'])), $rows);
            $sources[] = new AF_ACS_CompetencySource($sheetId, $source, $contributions, ownershipRef:$ownerRef);
        }
        return $sources;
    }
}
