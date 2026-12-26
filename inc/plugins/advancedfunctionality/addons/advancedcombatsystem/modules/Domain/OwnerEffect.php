<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

enum AF_ACS_OwnerCapability: string
{
    case Inventory = 'inventory.operations.v1';
    case InventoryPreparedUse = 'inventory.prepared_use.v1';
    case BalanceCredit = 'balance.credit.v1';
    case BalanceDebit = 'balance.debit';
    case BalanceRefund = 'balance.refund';
    case CharacterWorkflow = 'characterworkflow.accepted_character';
    case CharacterSheets = 'charactersheets.durable_sync';
    case Effects = 'acs.effects';
    case Resources = 'acs.resources';
    case ObjectInteraction = 'acs.object_interaction';
    case Progress = 'acs.progress';
}

/** Reference to native owner evidence. Adapters still verify the original receipt against their authorized input. */
final class AF_ACS_OwnerEffect
{
    private function __construct(
        public readonly string $owner,
        public readonly AF_ACS_OwnerCapability $capability,
        public readonly string $operation,
        public readonly string $operationKey,
        public readonly string $status,
        public readonly string $resultHash,
    ) {}

    public static function inventory(array $receipt): self
    {
        $operation = $receipt['operation_type'] ?? null;
        if (!in_array($operation, ['reserve','release','consume','transfer','grant'], true)) {
            throw new RuntimeException('ACS_INVENTORY_OPERATION_INTEGRITY');
        }
        return new self('advancedinventory', AF_ACS_OwnerCapability::Inventory, $operation,
            $receipt['operation_key'], $receipt['status'], $receipt['result_hash']);
    }

    public static function balanceCredit(array $receipt): self
    {
        return new self('balance', AF_ACS_OwnerCapability::BalanceCredit, 'credit',
            $receipt['operation_key'], $receipt['status'], $receipt['result_hash']);
    }

    public static function balanceToken(array $receipt): self
    {
        $operation=$receipt['operation']??null;
        $capability=match ($operation) {
            'debit'=>AF_ACS_OwnerCapability::BalanceDebit,
            'refund'=>AF_ACS_OwnerCapability::BalanceRefund,
            default=>throw new RuntimeException('ACS_BALANCE_OPERATION_INTEGRITY'),
        };
        if (($receipt['kind']??null)!=='ability_tokens' || ($receipt['status']??null)!=='committed'
            || !is_string($receipt['operation_key']??null) || !is_string($receipt['result_hash']??null)
            || !preg_match('/\A[0-9a-f]{64}\z/D',$receipt['result_hash'])) throw new RuntimeException('ACS_BALANCE_OPERATION_INTEGRITY');
        return new self('balance',$capability,$operation,$receipt['operation_key'],$receipt['status'],$receipt['result_hash']);
    }

    public function reference(): array
    {
        return ['schema_version'=>1, 'owner'=>$this->owner, 'capability'=>$this->capability->value,
            'operation'=>$this->operation, 'operation_key'=>$this->operationKey, 'status'=>$this->status,
            'result_hash'=>$this->resultHash];
    }
}
