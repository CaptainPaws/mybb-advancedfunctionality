<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/GameplayPolicy.php';
require_once __DIR__.'/EventAudience.php';

enum AF_ACS_IntentSource: string
{
    case Player = 'player';
    case Gm = 'gm';
    case Npc = 'npc';
    case Builder = 'builder';
    case Trigger = 'trigger';
    case Reaction = 'reaction';
    case Owner = 'owner';
    case System = 'system';
}

enum AF_ACS_ExecutionMode: string
{
    case Post = 'post_publication';
    case Gm = 'gm_confirmation';
    case Immediate = 'immediate';

    /** Server-selected mode for existing entry points. No dispatch from payload. */
    public static function forOperation(string $operation): self
    {
        return match ($operation) {
            'combat.primary' => self::Post,
            'encounter.ambush_start', 'encounter.rules_migrate' => self::Gm,
            'inventory.transfer', 'inventory.grant' => self::Immediate,
            default => throw new RuntimeException('ACS_INTENT_MODE_UNAVAILABLE'),
        };
    }
}

enum AF_ACS_CheckKind: string
{
    case Guaranteed = 'guaranteed';
    case Requirements = 'requirements';
    case Probabilistic = 'probabilistic';
}

enum AF_ACS_OutcomeKind: string
{
    case Ineligible = 'ineligible';
    case Eligible = 'eligible';
    case Failed = 'failed';
    case Succeeded = 'succeeded';
    case Partial = 'partial';
    case InfrastructureFailure = 'infrastructure_failure';
    case OwnerUnknown = 'owner_unknown';
}

/** Versioned definition reference. Parameter and requirement schemas come from the pinned server definition. */
final class AF_ACS_ActionDefinitionRef
{
    public function __construct(
        public readonly string $type,
        public readonly string $key,
        public readonly string $version,
        public readonly ?string $fingerprint,
    ) {}

    public function record(): array
    {
        return ['type'=>$this->type, 'key'=>$this->key, 'version'=>$this->version, 'fingerprint'=>$this->fingerprint];
    }
}

final class AF_ACS_CheckDefinition
{
    public function __construct(
        public readonly AF_ACS_CheckKind $kind,
        public readonly AF_ACS_ActionDefinitionRef $definition,
        public readonly string $gameplayPolicyVersion,
        public readonly ?string $competencyKey,
        public readonly ?int $minimumRank,
        public readonly int|float|null $difficulty,
        public readonly array $requirements,
        public readonly string $policyVersion = 'acs.check.policy.v1',
        public readonly bool $allowUnlearned = false,
        public readonly ?AF_ACS_ActionDefinitionRef $competencyDefinition = null,
        public readonly array $degrees = [],
        public readonly ?AF_ACS_EventAudience $audience = null,
    ) {}
}

final class AF_ACS_CheckResult implements JsonSerializable
{
    public function __construct(
        public readonly AF_ACS_CheckDefinition $definition,
        public readonly AF_ACS_OutcomeKind $outcome,
        public readonly ?int $learnedRank,
        public readonly int|float|null $effectiveValue,
        public readonly ?string $degree,
        public readonly ?string $reason,
        public readonly AF_ACS_EventAudience $audience,
        public readonly int|float|null $probability = null,
        public readonly ?string $quality = null,
        public readonly array $gameplayPin = [],
        public readonly array $stateRevision = [],
        public readonly array $qualityLabels = [],
    ) {}

    public function jsonSerialize(): array
    {
        return ['schema_version'=>1,'persistent'=>false,'executable'=>false];
    }
}

/** Built after the entry point verifies ACL, controller, target and current state. */
final class AF_ACS_OperationContext
{
    public function __construct(
        public readonly string $uid,
        public readonly string $entityId,
        public readonly ?string $ownerUid,
        public readonly bool $canManage,
        public readonly ?string $sessionId,
        public readonly ?string $encounterId,
        public readonly ?string $sceneId,
        public readonly array $gameplayPin,
        public readonly array $stateRevision,
        public readonly array $capabilities,
        public readonly string $controlProof,
    ) {}
}

final class AF_ACS_Intent
{
    public const SCHEMA = 1;

    public function __construct(
        public readonly string $id,
        public readonly AF_ACS_IntentSource $source,
        public readonly string $type,
        public readonly ?AF_ACS_ExecutionMode $mode,
        public readonly AF_ACS_OperationContext $context,
        public readonly AF_ACS_ActionDefinitionRef $definition,
        public readonly array $targets,
        public readonly array $parameters,
        public readonly ?string $causeEventId = null,
    ) {}

    public static function draftId(string $draftId, int $position): string
    {
        return 'draft:'.$draftId.':action:'.$position;
    }

    /** Server journal only. Context authorization and private parameters never form a browser DTO. */
    public function record(string $attemptKey): array
    {
        return [
            'schema_version'=>self::SCHEMA, 'intent_id'=>$this->id, 'attempt_key'=>$attemptKey,
            'source'=>$this->source->value, 'type'=>$this->type, 'execution_mode'=>$this->mode?->value,
            'initiator_uid'=>$this->context->uid, 'entity_id'=>$this->context->entityId,
            'session_id'=>$this->context->sessionId, 'encounter_id'=>$this->context->encounterId,
            'scene_id'=>$this->context->sceneId, 'definition'=>$this->definition->record(), 'targets'=>$this->targets,
            'parameters'=>$this->parameters, 'gameplay_pin'=>$this->context->gameplayPin,
            'state_revision'=>$this->context->stateRevision, 'cause_event_id'=>$this->causeEventId,
        ];
    }
}
