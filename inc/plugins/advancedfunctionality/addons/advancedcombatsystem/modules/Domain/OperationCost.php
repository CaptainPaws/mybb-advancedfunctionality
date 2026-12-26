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

    public static function fromCombat(array $cost): self
    {
        return new self(AF_ACS_CostKind::from($cost['kind']), AF_ACS_CostOperation::Spend,
            'acs', $cost['amount'], $cost['resource'] ?? null);
    }

    /** Accounting evidence such as owner receipts is linked separately at commit. */
    public function record(): array
    {
        return ['kind'=>$this->kind->value, 'operation'=>$this->operation->value, 'owner'=>$this->owner,
            'amount'=>$this->amount, 'resource'=>$this->resource];
    }

    public static function plan(array $costs, array $definition): array
    {
        $records = array_map(static fn(array $cost) => self::fromCombat($cost)->record(), $costs);
        if (($definition['item_action']['operation'] ?? null) === 'consume') {
            $records[] = (new self(AF_ACS_CostKind::Item, AF_ACS_CostOperation::Spend, 'advancedinventory', 1))->record();
        }
        if ($tool = $definition['object_interaction']['tool'] ?? null) {
            $mode = $tool['mode'] === 'consumes' ? AF_ACS_CostOperation::Spend : AF_ACS_CostOperation::Require;
            $records[] = (new self(AF_ACS_CostKind::Tool, $mode, 'advancedinventory', 1))->record();
        }
        return ['schema_version'=>1, 'state'=>'virtual', 'entries'=>$records];
    }
}
