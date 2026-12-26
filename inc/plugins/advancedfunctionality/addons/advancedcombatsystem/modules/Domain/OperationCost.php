<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

enum AF_ACS_CostKind: string
{
    case Ap = 'ap';
    case Ep = 'ep';
    case Item = 'item';
    case Token = 'token';
    case Reaction = 'reaction_right';
    case Quota = 'quota';
    case Tool = 'tool';
    case Time = 'time';
    case Resource = 'resource';
    case Hp = 'hp';
}

enum AF_ACS_CostOperation: string
{
    case Availability = 'availability';
    case Require = 'require';
    case Reserve = 'reserve';
    case Spend = 'spend';
    case Refund = 'refund';
    case Recover = 'recover';
}

final class AF_ACS_OperationCost
{
    public function __construct(
        public readonly AF_ACS_CostKind $kind,
        public readonly AF_ACS_CostOperation $operation,
        public readonly string $owner,
        public readonly int $amount,
        public readonly ?string $resource = null,
    ) {
        if ($amount < 0) throw new InvalidArgumentException('ACS_COST_INVALID');
    }

    public static function fromCombat(array $cost, bool $sessionEnergy=false): self
    {
        $kind=AF_ACS_CostKind::from($cost['kind']);
        $resource=$cost['resource']??null;
        if ($sessionEnergy && $kind===AF_ACS_CostKind::Resource && $resource==='ep') {
            $kind=AF_ACS_CostKind::Ep;
            $resource=null;
        }
        return new self($kind,AF_ACS_CostOperation::Spend,'acs',$cost['amount'],$resource);
    }

    /** Accounting evidence such as owner receipts is linked separately at commit. */
    public function record(): array
    {
        return ['kind'=>$this->kind->value, 'operation'=>$this->operation->value, 'owner'=>$this->owner,
            'amount'=>$this->amount, 'resource'=>$this->resource];
    }

    public static function assertEnergyBinding(array $costPlan, ?array $current): void
    {
        $energy=$costPlan['energy']??null;
        if ($energy===null) return;
        $initial=$energy['initial']??[];
        $fields=['sheet_id'=>true,'source_snapshot_id'=>true,'version'=>true,'maximum'=>true];
        if ($current===null || array_intersect_key($current,$fields)!==array_intersect_key($initial,$fields)
            || !is_int($energy['spend']??null) || $energy['spend']<1 || !is_int($initial['current']??null)
            || $energy['spend']>$initial['current'] || $energy['remaining']!==$initial['current']-$energy['spend']) {
            throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
        }
    }

    public static function plan(array $costs, array $definition, ?array $energy=null, bool $sessionEnergy=false): array
    {
        $records = array_map(static fn(array $cost) => self::fromCombat($cost,$sessionEnergy)->record(), $costs);
        if (($definition['item_action']['operation'] ?? null) === 'consume') {
            $records[] = (new self(AF_ACS_CostKind::Item, AF_ACS_CostOperation::Spend, 'advancedinventory', 1))->record();
        }
        if ($tool = $definition['object_interaction']['tool'] ?? null) {
            $mode = $tool['mode'] === 'consumes' ? AF_ACS_CostOperation::Spend : AF_ACS_CostOperation::Require;
            $records[] = (new self(AF_ACS_CostKind::Tool, $mode, 'advancedinventory', 1))->record();
        }
        $plan=['schema_version'=>1, 'state'=>'virtual', 'entries'=>$records];
        $spent=0;
        foreach ($records as $entry) if ($entry['kind']==='ep') $spent+=$entry['amount'];
        if ($spent>0) {
            if ($energy===null || $spent>$energy['current']) throw new RuntimeException('ACS_ENERGY_UNAVAILABLE');
            $plan['energy']=['initial'=>$energy,'spend'=>$spent,'remaining'=>$energy['current']-$spent];
        }
        return $plan;
    }
}
