<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Intent.php';
require_once __DIR__.'/CompetenceRank.php';
require_once __DIR__.'/Formula.php';

enum AF_ACS_CheckDifficulty: int
{
    case Elementary = 0;
    case Simple = 25;
    case Ordinary = 50;
    case Difficult = 75;
    case Extreme = 100;
    case Exceptional = 125;

    public function labelKey(): string
    {
        return 'difficulty_'.strtolower($this->name);
    }
}

enum AF_ACS_CheckRequirementKind: string
{
    case Condition = 'condition';
    case Tool = 'tool';
    case State = 'state';
}

/** Facts are supplied by the server entry point after action, state and owner checks. */
final class AF_ACS_CheckFacts
{
    public function __construct(
        public readonly AF_ACS_ActionDefinitionRef $definition,
        public readonly bool $actionAvailable,
        public readonly array $requirements = [],
    ) {}
}

final class AF_ACS_CheckCompetence
{
    public function __construct(
        public readonly AF_ACS_ActionDefinitionRef $definition,
        public readonly AF_ACS_CompetenceRank $learnedRank,
        public readonly int|float $effective,
    ) {}
}

final class AF_ACS_CheckPolicy
{
    public const VERSION = 'acs.check.policy.v1';
    private const BANDS = [
        'extremely_unlikely'=>5, 'unlikely'=>20, 'uncertain'=>40, 'likely'=>60, 'almost_certain'=>80,
    ];
    private const SUCCESS = 'success';
    private const FAILURE = 'failure';
    private readonly array $bands;
    private readonly array $qualityLabels;
    private static ?AF_ACS_Formula $compiled = null;

    /** Named lower edges form a partition of [5,95]. Configuration is server-owned. */
    public function __construct(public readonly string $version = self::VERSION, ?array $bands = null, array $qualityLabels = [])
    {
        if ($version !== self::VERSION) self::fail('ACS_CHECK_POLICY_UNSUPPORTED');
        $bands ??= self::BANDS;
        if (array_diff_key($bands,self::BANDS) || array_diff_key(self::BANDS,$bands)) self::fail('ACS_CHECK_BANDS_INVALID');
        $ordered = [];
        $previous = null;
        foreach (self::BANDS as $key=>$_) {
            $edge = self::number($bands[$key], 'ACS_CHECK_BANDS_INVALID');
            if ($previous === null ? $edge != 5 : ($edge <= $previous || $edge >= 95)) self::fail('ACS_CHECK_BANDS_INVALID');
            $ordered[$key] = $edge;
            $previous = $edge;
        }
        foreach ($qualityLabels as $key=>$labels) {
            if (!isset(self::BANDS[$key]) || !self::labels($labels)) self::fail('ACS_CHECK_BANDS_INVALID');
        }
        $this->bands = $ordered;
        $this->qualityLabels = $qualityLabels;
    }

    public static function fromConfiguration(?array $config): self
    {
        $config ??= ['version'=>self::VERSION];
        if (!is_string($config['version'] ?? null)) self::fail('ACS_CHECK_POLICY_UNSUPPORTED');
        if (array_diff_key($config,['version'=>1,'bands'=>1,'labels'=>1])
            || (array_key_exists('bands',$config) && !is_array($config['bands']))
            || (array_key_exists('labels',$config) && !is_array($config['labels']))) self::fail('ACS_CHECK_BANDS_INVALID');
        return new self($config['version'],$config['bands'] ?? null,$config['labels'] ?? []);
    }

    /** Load a closed data contract supplied by a trusted, versioned action reader. */
    public function definition(array $record, AF_ACS_ActionDefinitionRef $action): AF_ACS_CheckDefinition
    {
        $fields = ['schema'=>1,'kind'=>1,'gameplay_policy_version'=>1,'policy_version'=>1,'competency'=>1,
            'minimum_rank'=>1,'allow_unlearned'=>1,'difficulty'=>1,'requirements'=>1,'degrees'=>1,'audience'=>1];
        if (($record['schema'] ?? null) !== 'acs.check.definition.v1' || array_diff_key($record,$fields)) {
            self::fail('ACS_CHECK_DEFINITION_UNAVAILABLE');
        }
        $kind = is_string($record['kind'] ?? null) ? AF_ACS_CheckKind::tryFrom($record['kind']) : null;
        if ($kind === null) self::fail('ACS_CHECK_KIND_UNSUPPORTED');
        if (($record['policy_version'] ?? null) !== $this->version) self::fail('ACS_CHECK_POLICY_UNSUPPORTED');
        $gameplay = AF_ACS_GameplayPolicy::executable($record);
        $pin = $record['competency'] ?? null;
        $competency = null;
        if ($pin !== null) {
            if (!is_array($pin) || array_diff_key($pin,['key'=>1,'version'=>1,'fingerprint'=>1])
                || !is_string($pin['key'] ?? null) || !is_string($pin['version'] ?? null) || !is_string($pin['fingerprint'] ?? null)) {
                self::fail('ACS_CHECK_COMPETENCY_UNAVAILABLE');
            }
            $competency = new AF_ACS_ActionDefinitionRef('arpg_competency',$pin['key'],$pin['version'],$pin['fingerprint']);
        }
        $rank = $record['minimum_rank'] ?? null;
        $difficulty = $record['difficulty'] ?? null;
        $allow = $record['allow_unlearned'] ?? false;
        $requirements = $record['requirements'] ?? [];
        $degrees = $record['degrees'] ?? [];
        $audience = is_string($record['audience'] ?? null) ? AF_ACS_EventAudience::tryFrom($record['audience']) : null;
        if (($rank !== null && !is_int($rank)) || !is_bool($allow)
            || !is_array($requirements) || !array_is_list($requirements) || count($requirements)>32
            || !is_array($degrees) || $audience === null) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
        if ($difficulty !== null && !is_int($difficulty)) self::fail('ACS_CHECK_DIFFICULTY_INVALID');
        foreach ($requirements as &$row) {
            if (!is_array($row) || !is_string($row['kind'] ?? null)) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
            $row['kind'] = AF_ACS_CheckRequirementKind::tryFrom($row['kind']);
        }
        unset($row);
        $check = new AF_ACS_CheckDefinition($kind,$action,$gameplay,$competency?->key,$rank,$difficulty,
            $requirements,$this->version,$allow,$competency,$degrees,$audience);
        $this->validateDefinition($check);
        return $check;
    }

    /** IC-KB formula snapshot. The approved definition is built in and has no editable coefficients. */
    public static function formulaSnapshot(): array
    {
        $literal = static fn(int|float $value)=>['type'=>'literal','value'=>$value];
        $input = static fn(string $name)=>['name'=>$name,'type'=>'input'];
        $operation = static fn(string $operator,array $args)=>['args'=>$args,'operator'=>$operator,'type'=>'operation'];
        // Sorted keys at each object match the existing KB formula fingerprint encoding.
        $definition = [
            'expression'=>$operation('add',[$literal(65),$operation('multiply',[
                $literal(0.6),$operation('subtract',[$input('competence'),$input('difficulty')]),
            ])]),
            'inputs'=>['competence'=>'number','difficulty'=>'integer'],
            'key'=>'noncombat_check_probability','max_value'=>95,'min_value'=>5,'notes'=>'',
            'output_type'=>'number','output_unit'=>'percent','rounding'=>'none','version'=>'1',
        ];
        $pin = ['key'=>$definition['key'],'version'=>$definition['version'],
            'fingerprint'=>'sha256:'.hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION))];
        return ['schema'=>AF_ACS_Formula::SCHEMA,'definition'=>$definition,'executable'=>false]+$pin;
    }

    public function probability(mixed $effective, AF_ACS_CheckDifficulty $difficulty): int|float
    {
        $effective = self::number($effective, 'ACS_CHECK_COMPETENCE_INVALID');
        if (self::$compiled === null) {
            $formula = self::formulaSnapshot();
            self::$compiled = AF_ACS_Formula::compile($formula,$formula,'percent');
        }
        try {
            return self::$compiled->evaluate(['competence'=>$effective,'difficulty'=>$difficulty->value])->serverResult()->clamped;
        } catch (AF_ACS_FormulaError) {
            self::fail('ACS_CHECK_COMPETENCE_INVALID');
        }
    }

    public function quality(mixed $probability): string
    {
        $probability = self::number($probability,'ACS_CHECK_PROBABILITY_INVALID');
        if ($probability < 5 || $probability > 95) self::fail('ACS_CHECK_PROBABILITY_INVALID');
        $result = array_key_first($this->bands);
        foreach ($this->bands as $label=>$lower) {
            if ($probability < $lower) break;
            $result = $label;
        }
        return $result;
    }

    public function preview(AF_ACS_CheckDefinition $check, AF_ACS_CheckFacts $facts, ?AF_ACS_CheckCompetence $competence,
        AF_ACS_EventAudience $audience, array $gameplayPin, array $stateRevision = []): AF_ACS_CheckResult
    {
        $rank = $effective = $probability = $quality = null;
        try {
            $difficulty = $this->validateDefinition($check);
            if ($check->audience !== null && $check->audience !== $audience) self::fail('ACS_CHECK_ACCESS_DENIED');
            AF_ACS_GameplayPolicy::assertPinned($gameplayPin,$check->gameplayPolicyVersion,rulesRevision:$gameplayPin['rules_revision'] ?? null);
            if ($check->definition->record() !== $facts->definition->record()) self::fail('ACS_CHECK_DEFINITION_STALE');
            if (!$facts->actionAvailable) self::fail('ACS_CHECK_ACTION_UNAVAILABLE');
            foreach ($check->requirements as $requirement) {
                $satisfied = $facts->requirements[$requirement['key']] ?? null;
                if (!is_bool($satisfied)) self::fail('ACS_CHECK_CONTEXT_UNAVAILABLE');
                if (!$satisfied) self::fail('ACS_CHECK_REQUIREMENT_UNMET');
            }
            if ($check->competencyKey !== null) {
                if ($competence === null) self::fail('ACS_CHECK_COMPETENCY_UNAVAILABLE');
                if ($check->competencyDefinition->record() !== $competence->definition->record()) self::fail('ACS_CHECK_DEFINITION_STALE');
                $rank = $competence->learnedRank->value;
                if (($rank === 0 && !$check->allowUnlearned) || $rank < ($check->minimumRank ?? 0)) {
                    self::fail('ACS_CHECK_RANK_TOO_LOW');
                }
                $effective = self::number($competence->effective,'ACS_CHECK_COMPETENCE_INVALID');
            }
            if ($difficulty !== null) {
                $probability = $this->probability($effective,$difficulty);
                $quality = $this->quality($probability);
            }
            return new AF_ACS_CheckResult($check,AF_ACS_OutcomeKind::Eligible,$rank,$effective,null,null,$audience,
                $probability,$quality,$gameplayPin,$stateRevision,$quality === null ? [] : ($this->qualityLabels[$quality] ?? []));
        } catch (RuntimeException|AF_ACS_FormulaError $error) {
            return new AF_ACS_CheckResult($check,AF_ACS_OutcomeKind::Ineligible,$rank,$effective,null,$error->getMessage(),$audience,
                null,null,$gameplayPin,$stateRevision);
        }
    }

    /** One authoritative quantile from a future trusted executor. Pure classification, no RNG. */
    public function classify(AF_ACS_CheckResult $prepared, mixed $quantile): string
    {
        $this->validateDefinition($prepared->definition);
        if ($prepared->outcome !== AF_ACS_OutcomeKind::Eligible || $prepared->probability === null
            || $prepared->definition->kind !== AF_ACS_CheckKind::Probabilistic) self::fail('ACS_CHECK_ACTION_UNAVAILABLE');
        $p = $prepared->probability;
        $this->quality($p);
        $u = self::number($quantile,'ACS_CHECK_SAMPLE_INVALID');
        if ($u < 0 || $u >= 1) self::fail('ACS_CHECK_SAMPLE_INVALID');
        $percent = $u * 100;
        $success = $percent < $p;
        $outcome = $success ? self::SUCCESS : self::FAILURE;
        foreach ($prepared->definition->degrees as $degree) {
            if ($degree['outcome'] !== $outcome) continue;
            $share = $degree['threshold'];
            if ($success ? $percent < $p*$share : $percent >= 100-(100-$p)*$share) return $degree['key'];
        }
        return $outcome;
    }

    private function validateDefinition(AF_ACS_CheckDefinition $check): ?AF_ACS_CheckDifficulty
    {
        if ($check->policyVersion !== $this->version) self::fail('ACS_CHECK_POLICY_UNSUPPORTED');
        self::assertRef($check->definition);
        $keys = [];
        if (!array_is_list($check->requirements) || count($check->requirements)>32) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
        foreach ($check->requirements as $row) {
            if (!is_array($row) || array_diff_key($row,['key'=>1,'kind'=>1,'public'=>1])
                || !self::key($row['key'] ?? null) || !(($row['kind'] ?? null) instanceof AF_ACS_CheckRequirementKind)
                || !is_bool($row['public'] ?? null) || isset($keys[$row['key']])) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
            $keys[$row['key']] = true;
        }
        if ($check->competencyKey === null) {
            if ($check->minimumRank !== null || $check->competencyDefinition !== null || $check->allowUnlearned
                || $check->kind === AF_ACS_CheckKind::Probabilistic) self::fail('ACS_CHECK_COMPETENCY_UNAVAILABLE');
        } else {
            $pin = $check->competencyDefinition;
            if ($pin === null || $pin->type !== 'arpg_competency' || $pin->key !== $check->competencyKey) self::fail('ACS_CHECK_COMPETENCY_UNAVAILABLE');
            self::assertRef($pin);
            if (($check->minimumRank !== null && AF_ACS_CompetenceRank::tryFrom($check->minimumRank) === null)
                || ($check->allowUnlearned && ($check->minimumRank ?? 0)>0)) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
        }
        if ($check->kind !== AF_ACS_CheckKind::Probabilistic) {
            if ($check->difficulty !== null || $check->degrees !== []) self::fail('ACS_CHECK_REQUIREMENTS_INVALID');
            return null;
        }
        $difficulty = is_int($check->difficulty) ? AF_ACS_CheckDifficulty::tryFrom($check->difficulty) : null;
        if ($difficulty === null) self::fail('ACS_CHECK_DIFFICULTY_INVALID');
        self::validateDegrees($check->degrees);
        return $difficulty;
    }

    private static function validateDegrees(array $degrees): void
    {
        $seen = [self::SUCCESS=>true,self::FAILURE=>true];
        $last = [self::SUCCESS=>0,self::FAILURE=>0];
        if (!array_is_list($degrees) || count($degrees)>16) self::fail('ACS_CHECK_DEGREES_INVALID');
        foreach ($degrees as $row) {
            if (!is_array($row) || array_diff_key($row,['key'=>1,'outcome'=>1,'threshold'=>1,'labels'=>1,'consequence_ref'=>1])
                || !self::key($row['key'] ?? null) || isset($seen[$row['key']])
                || !in_array($row['outcome'] ?? null,[self::SUCCESS,self::FAILURE],true)
                || !self::labels($row['labels'] ?? null)
                || (($row['consequence_ref'] ?? null) !== null && !self::key($row['consequence_ref']))) self::fail('ACS_CHECK_DEGREES_INVALID');
            $threshold = self::number($row['threshold'] ?? null,'ACS_CHECK_DEGREES_INVALID');
            if ($threshold <= $last[$row['outcome']] || $threshold >= 1) self::fail('ACS_CHECK_DEGREES_INVALID');
            $last[$row['outcome']] = $threshold;
            $seen[$row['key']] = true;
        }
    }

    public static function labels(mixed $map): bool
    {
        if (!is_array($map) || count($map) !== 2) return false;
        foreach (['ru','en'] as $locale) {
            $value = $map[$locale] ?? null;
            if (!is_string($value) || trim($value)==='' || strlen($value)>400 || !preg_match('/\A[^<>\p{C}]+\z/uD',$value)) return false;
        }
        return true;
    }

    private static function assertRef(AF_ACS_ActionDefinitionRef $ref): void
    {
        if (!self::key($ref->type) || !self::key($ref->key)
            || !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}\z/D',$ref->version)
            || !is_string($ref->fingerprint) || !preg_match('/\Asha256:[a-f0-9]{64}\z/D',$ref->fingerprint)) self::fail('ACS_CHECK_DEFINITION_UNAVAILABLE');
    }

    private static function key(mixed $key): bool
    {
        return is_string($key) && preg_match('/\A[a-z0-9][a-z0-9_.:-]{0,95}\z/D',$key) === 1;
    }

    private static function number(mixed $value, string $reason): int|float
    {
        try { return AF_ACS_Numeric::number($value); }
        catch (DomainException) { self::fail($reason); }
    }

    private static function fail(string $reason): never
    {
        throw new RuntimeException($reason);
    }
}
