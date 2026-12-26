<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Intent.php';
require_once __DIR__.'/OperationCost.php';

enum AF_ACS_GameplayEventKind: string
{
    case Action = 'action_executed';
    case Check = 'check_result';
    case Resource = 'resource_spent';
    case Effect = 'effect_applied';
    case Object = 'object_changed';
    case Disclosure = 'information_revealed';
    case Progress = 'progress_changed';
    case Owner = 'owner_issued';
    case Movement = 'movement';
    case Reaction = 'reaction';
    case GmConfirmation = 'gm_confirmed';
    case Correction = 'correction';
    case RulesMigrated = 'rules_migrated';
}

/** Server record stored inside the already-confirmed journal payload. */
final class AF_ACS_GameplayEvent
{
    public const SCHEMA = 1;

    public function __construct(
        public readonly string $id,
        public readonly AF_ACS_GameplayEventKind $kind,
        public readonly string $operationKey,
        public readonly ?string $sessionId,
        public readonly ?string $encounterId,
        public readonly ?string $sceneId,
        public readonly string $initiatorUid,
        public readonly array $affectedEntities,
        public readonly string $policyVersion,
        public readonly array $stateRevision,
        public readonly array $result,
        public readonly array $ownerEffects,
        public readonly AF_ACS_EventAudience $audience,
        public readonly int $recordedAt,
        public readonly ?string $causeEventId = null,
        public readonly ?string $intentId = null,
        public readonly ?string $executorId = null,
        public readonly ?AF_ACS_ActionDefinitionRef $definition = null,
        public readonly array $audienceIds = [],
        public readonly ?string $rulesRevision = null,
    ) {}

    public function record(): array
    {
        return [
            'schema_version'=>self::SCHEMA,'event_id'=>$this->id,'type'=>$this->kind->value,
            'operation_key'=>$this->operationKey,'intent_id'=>$this->intentId,'cause_event_id'=>$this->causeEventId,
            'session_id'=>$this->sessionId,'encounter_id'=>$this->encounterId,'scene_id'=>$this->sceneId,
            'initiator_uid'=>$this->initiatorUid,'executor_id'=>$this->executorId,'affected_entities'=>$this->affectedEntities,
            AF_ACS_GameplayPolicy::FIELD=>$this->policyVersion,'state_revision'=>$this->stateRevision,
            'definition'=>$this->definition?->record(),'result'=>$this->result,'owner_effects'=>$this->ownerEffects,
            'audience'=>$this->audience->value,'audience_ids'=>$this->audienceIds,'recorded_at'=>$this->recordedAt,
        ] + ($this->rulesRevision === null ? [] : ['rules_revision'=>$this->rulesRevision]);
    }

    public static function combatActions(string $eventId, array $draft, array $seals, array $steps): array
    {
        $actions = [];
        foreach ($steps as $index => $step) {
            $seal = $seals[$index];
            $intent = $seal['payload']['intent'] ?? [];
            $scenario = $step['scenario'];
            $outcome = match ($scenario) {
                'miss', 'failure' => AF_ACS_OutcomeKind::Failed,
                'partial_success' => AF_ACS_OutcomeKind::Partial,
                'multiple' => self::multiple($step['strikes']),
                default => AF_ACS_OutcomeKind::Succeeded,
            };
            if (isset($step['participation'])) {
                $failed = count(array_filter($step['participation'], static fn(array $entry) => in_array($entry['result'], ['failed', 'remains'], true)));
                if ($failed > 0) $outcome = $failed === count($step['participation']) ? AF_ACS_OutcomeKind::Failed : AF_ACS_OutcomeKind::Partial;
            }
            $actions[] = [
                'action_id'=>$eventId.':action:'.$index,
                'cause_event_id'=>$intent['cause_event_id'] ?? $eventId,
                'intent_id'=>$intent['intent_id'] ?? AF_ACS_Intent::draftId($draft['draft_id'], $index),
                'attempt_key'=>$intent['attempt_key'] ?? null,
                'seal_id'=>$seal['id'],
                'entity_id'=>$step['actor_id'],
                'targets'=>$step['targets'],
                'definition'=>$intent['definition'] ?? $seal['payload']['pin'],
                'outcome'=>$outcome->value,
                'degree'=>$scenario,
                'costs'=>array_map(static fn(array $cost) => AF_ACS_OperationCost::fromCombat($cost)->record(), $step['costs']),
            ];
        }
        return $actions;
    }

    private static function multiple(array $strikes): AF_ACS_OutcomeKind
    {
        $misses = count(array_filter($strikes, static fn(array $strike) => $strike['scenario'] === 'miss'));
        if ($misses === 0) return AF_ACS_OutcomeKind::Succeeded;
        return $misses === count($strikes) ? AF_ACS_OutcomeKind::Failed : AF_ACS_OutcomeKind::Partial;
    }

    /** Even an authorized viewer gets metadata only. The host projects specific mechanics under its own ACL. */
    public static function metadata(array $record): ?array
    {
        if (($record['schema_version'] ?? null) !== self::SCHEMA || !is_string($record['type'] ?? null)
            || AF_ACS_GameplayEventKind::tryFrom($record['type']) === null) return null;
        return [
            'schema_version'=>self::SCHEMA,'event_id'=>(string)$record['event_id'],'type'=>$record['type'],
            AF_ACS_GameplayPolicy::FIELD=>$record[AF_ACS_GameplayPolicy::FIELD],
            'recorded_at'=>(int)$record['recorded_at'],
        ] + array_intersect_key($record, ['rules_revision'=>true]);
    }
}
