<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/AudienceService.php';
require_once __DIR__.'/../Domain/CheckPolicy.php';
require_once __DIR__.'/../Presentation/CheckLabels.php';

/** Explicit server read. Callers bind a resolved action and owner-verified facts before entry. */
final class AF_ACS_CheckPreviewService
{
    public function __construct(private AF_ACS_EncounterRepository $repo, private AF_ACS_SessionAccess $access) {}

    /**
     * CharacterSheets owns this live read. Inputs/scopes are typed owner evidence supplied by server code.
     * A registered ACS character inside an episode uses episode(), never this path.
     */
    public function outside(int $sheetId, AF_ACS_CheckDefinition $check, AF_ACS_CheckFacts $facts, array $labels,
        AF_ACS_EventAudience $audience = AF_ACS_EventAudience::Personal, array $sources = [], array $policies = [],
        array $conditions = [], array $scopes = [], ?array $configuration = null): array
    {
        try {
            self::capability(true);
            $uid = $this->access->uid();
        } catch (RuntimeException) {
            return ['view'=>null];
        }
        if (!AF_ACS_AudienceService::permits($audience->value, [$uid], $uid, false)) return ['view'=>null];
        $result=$this->outsideResult($sheetId,$check,$facts,$audience,$sources,$policies,$conditions,$scopes,$configuration);
        return $this->reply($result,$labels,false);
    }

    /** Trusted server presentation/execution boundary. The caller verifies scope and audience first. */
    public function outsideResult(int $sheetId, AF_ACS_CheckDefinition $check, AF_ACS_CheckFacts $facts, AF_ACS_EventAudience $audience,
        array $sources=[],array $policies=[],array $conditions=[],array $scopes=[],?array $configuration=null): AF_ACS_CheckResult
    {
        self::capability(true);
        $uid=$this->access->uid();
        $pin = [AF_ACS_GameplayPolicy::FIELD=>AF_ACS_GameplayPolicy::LEGACY];
        return $this->guard($check,$audience,$pin,[],function() use ($sheetId,$check,$facts,$uid,$sources,$policies,$conditions,$scopes,$configuration,$audience,$pin) {
            require_once AF_ADDONS.'charactersheets/charactersheets.php';
            $owner = af_charactersheets_read_competencies($sheetId,(int)$uid,
                $check->competencyKey === null ? [] : [$check->competencyKey],$sources,$policies,$conditions,$scopes);
            $data = $owner->serverData();
            if (!$owner->jsonSerialize()['ready']) {
                $code = $data['diagnostics'][0]['code'] ?? '';
                if ($code === 'access_denied') throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
                if ($code === 'dependency_unavailable') throw new RuntimeException('ACS_CHECK_CAPABILITY');
                throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
            }
            $competence = $check->competencyKey === null ? null : self::competence($check,$data);
            return AF_ACS_CheckPolicy::fromConfiguration($configuration)->preview($check,$facts,$competence,$audience,$pin);
        });
    }

    /**
     * The intent's action ref and revision originate at the authorized action reader. No live CS fallback.
     * A null encounter ID stays null for noncombat checks within a session.
     */
    public function episode(AF_ACS_Intent $intent, AF_ACS_CheckDefinition $check, AF_ACS_CheckFacts $facts,
        array $labels, AF_ACS_EventAudience $audience, array $audienceIds = [], bool $diagnostic = false): array
    {
        $context = $intent->context;
        $pin = $context->gameplayPin;
        $revision = $context->stateRevision;
        $inspect = false;
        try {
            self::capability(false);
            $uid = $this->access->uid();
            if ($uid !== $context->uid) throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            $view = (new AF_ACS_SessionService($this->repo,$this->access))->view($context->sessionId);
            $session = $view['session'];
            $gm = AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($session['id'],$uid),$uid);
            $inspect = $gm && $diagnostic && in_array('noncombat.check.diagnose',$context->capabilities,true);
            $encounter = $context->encounterId === null ? null : ($this->repo->encounter($session['id'],$context->encounterId)
                ?? throw new RuntimeException('ACS_CHECK_ACCESS_DENIED'));
            if ($audience === AF_ACS_EventAudience::Group) {
                if ($encounter === null || !(new AF_ACS_AudienceService($this->repo,$this->access,$session['id'],$encounter['id']))
                    ->allows(AF_ACS_EventAudience::Group,$audienceIds)) return ['view'=>null];
            } elseif (!AF_ACS_AudienceService::permits($audience->value,$audienceIds,$uid,$gm)) {
                return ['view'=>null];
            }
            $entity = $this->repo->entity($session['id'],$context->entityId) ?? throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            $grant = $this->repo->controllerFor($session['id'],$context->entityId,$uid);
            if ((!$grant && !$inspect) || ($grant && AF_ACS_AuthorizationService::controlProof($grant) !== $context->controlProof)
                || $entity['owner_uid'] !== $context->ownerUid
                || ($encounter !== null && !$this->repo->participantExists($encounter['id'],$context->entityId))) {
                throw new RuntimeException('ACS_CHECK_ACCESS_DENIED');
            }
            $this->repo->assertEpisodeCharacterOwner($entity);
            $livePin = AF_ACS_GameplayPolicy::pin($session,$encounter);
            $liveRevision = ['entity_version'=>$entity['entity_version'],'state_version'=>$entity['state_version']];
            if ($livePin !== $pin || ($revision['entity_version'] ?? null) !== $liveRevision['entity_version']
                || ($revision['state_version'] ?? null) !== $liveRevision['state_version']
                || $intent->definition->record() !== $check->definition->record()) {
                throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
            }
            if ($session['status'] !== 'active' || ($this->repo->episodeMode($session['tid'])['mode'] ?? null) === 'normal'
                || $entity['life_state'] !== 'active'
                || ($encounter !== null && !in_array($encounter['status'],['preparation','active'],true))) {
                throw new RuntimeException('ACS_CHECK_ACTION_UNAVAILABLE');
            }
            $config = AF_ACS_GameplayPolicy::configuration($encounter ?? $session);
            $competence = $this->episodeCompetence($check,$entity,$encounter);
            if (array_key_exists('check_policy',$config) && !is_array($config['check_policy'])) {
                throw new RuntimeException('ACS_CHECK_POLICY_UNSUPPORTED');
            }
            $policy = AF_ACS_CheckPolicy::fromConfiguration($config['check_policy'] ?? null);
            $result = $policy->preview($check,$facts,$competence,$audience,$pin,$revision);
            $currentEntity = $this->repo->entity($session['id'],$context->entityId);
            if (($this->repo->session($session['id'])['session_version'] ?? null) !== $session['session_version']
                || ($currentEntity['entity_version'] ?? null) !== $liveRevision['entity_version']
                || ($currentEntity['state_version'] ?? null) !== $liveRevision['state_version']) {
                throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
            }
            return $this->reply($result,$labels,$inspect);
        } catch (RuntimeException|JsonException|DomainException $error) {
            if (in_array($error->getMessage(),['ACS_CHECK_ACCESS_DENIED','ACS_THREAD_UNAVAILABLE','ACS_SESSION_UNAVAILABLE','ACS_LOGIN_REQUIRED','ACS_COMBAT_CONTROL_DENIED'],true)) {
                return ['view'=>null];
            }
            // Audience must already have been established before even an unavailable projection can be shown.
            if (!isset($entity)) return ['view'=>null];
            return $this->reply($this->unavailable($check,$audience,$pin,$revision,$error),$labels,$inspect);
        }
    }

    public function episodeCompetence(AF_ACS_CheckDefinition $check, array $entity, ?array $encounter): ?AF_ACS_CheckCompetence
    {
        if ($check->competencyKey === null) return null;
        if (!af_is_addon_enabled('knowledgebase')) throw new RuntimeException('ACS_CHECK_CAPABILITY');
        $registration = $this->repo->episodeRegistration($entity,$encounter)['registration'];
        $saved = $registration['pinned_competencies'] ?? [];
        if (($saved['ready'] ?? false) !== true) throw new RuntimeException('ACS_CHECK_CONTEXT_UNAVAILABLE');
        return self::competence($check,$saved['projection']+[
            'definitions'=>$saved['definitions'] ?? [],
            'complete_base'=>$saved['complete_base'] ?? false,
            'missing'=>$saved['missing'] ?? [],
        ], true);
    }

    private static function capability(bool $live): void
    {
        if (!af_is_addon_enabled('advancedcombatsystem') || !empty($GLOBALS['af_acs_deactivated'])
            || ($live && (!af_is_addon_enabled('charactersheets') || !af_is_addon_enabled('knowledgebase')))) {
            throw new RuntimeException('ACS_CHECK_CAPABILITY');
        }
    }

    private static function competence(AF_ACS_CheckDefinition $check, array $data, bool $retained = false): AF_ACS_CheckCompetence
    {
        $key = $check->competencyKey;
        $property = 'learned_rank.'.$key;
        $rank = $data['properties'][$property]['value'] ?? null;
        $value = $data['properties']['competence.'.$key] ?? null;
        $pin = $data['definitions'][$key]['definition_version'] ?? null;
        // FOUND-03 stored exact KB refs in contribution provenance before the optional catalog map.
        $expected = $check->competencyDefinition;
        foreach ($data['provenance'][$property] ?? [] as $row) {
            if (($row['definition_exclusion_reason'] ?? null) !== null) {
                throw new RuntimeException('ACS_CHECK_COMPETENCY_UNAVAILABLE');
            }
            if ($retained && $pin === null && ($row['target_definition']['key'] ?? null) === $key) {
                $pin = $row['target_definition'];
            }
        }
        if ($retained && $rank === null && ($data['complete_base'] ?? false) === true && $expected !== null
            && !in_array($key,$data['missing'] ?? [],true) && !isset($data['provenance'][$property])) {
            // The exact competency reference belongs to the already-pinned action definition.
            return new AF_ACS_CheckCompetence($expected,AF_ACS_CompetenceRank::Unlearned,0);
        }
        if ($pin === null || !is_int($rank) || AF_ACS_CompetenceRank::tryFrom($rank) === null) {
            throw new RuntimeException('ACS_CHECK_COMPETENCY_UNAVAILABLE');
        }
        if ($expected === null || ($pin['fingerprint'] ?? null) !== $expected->fingerprint
            || ($pin['declared_version'] ?? null) !== $expected->version) throw new RuntimeException('ACS_CHECK_DEFINITION_STALE');
        if (!is_int($value) && !is_float($value)) throw new RuntimeException('ACS_CHECK_COMPETENCE_INVALID');
        return new AF_ACS_CheckCompetence($expected,AF_ACS_CompetenceRank::from($rank),$value);
    }

    private function guard(AF_ACS_CheckDefinition $check, AF_ACS_EventAudience $audience, array $pin, array $revision, Closure $read): AF_ACS_CheckResult
    {
        try { return $read(); }
        catch (RuntimeException|JsonException|DomainException $error) {
            return $this->unavailable($check,$audience,$pin,$revision,$error);
        }
    }

    private function unavailable(AF_ACS_CheckDefinition $check, AF_ACS_EventAudience $audience, array $pin, array $revision, Throwable $error): AF_ACS_CheckResult
    {
        $reason = AF_ACS_CheckLabels::diagnostic($error->getMessage());
        return new AF_ACS_CheckResult($check,AF_ACS_OutcomeKind::Ineligible,null,null,null,$reason,$audience,
            gameplayPin:$pin,stateRevision:$revision);
    }

    private function reply(AF_ACS_CheckResult $result, array $labels, bool $inspect): array
    {
        if ($result->reason === 'ACS_CHECK_ACCESS_DENIED') return ['view'=>null];
        $check = $result->definition;
        $available = $result->outcome === AF_ACS_OutcomeKind::Eligible;
        $view = [
            'title'=>AF_ACS_CheckPolicy::labels($labels) ? $labels[AF_ACS_CheckLabels::locale()] : AF_ACS_CheckLabels::text('title'),
            'available'=>$available,'kind'=>AF_ACS_CheckLabels::text($check->kind->value),'persistent'=>false,
        ];
        if ($available) {
            $visible = [];
            foreach ($check->requirements as $requirement) {
                if ($requirement['public']) $visible[$requirement['kind']->value] = AF_ACS_CheckLabels::text('requires_'.$requirement['kind']->value);
            }
            $view['requirements'] = array_values($visible);
            if ($result->quality !== null) {
                $view['quality'] = $result->qualityLabels[AF_ACS_CheckLabels::locale()] ?? AF_ACS_CheckLabels::text($result->quality);
            }
        } else {
            // Even distinct rank/tool/condition failures can reveal a private requirement.
            $view['reason'] = AF_ACS_CheckLabels::text('unavailable');
        }
        if ($inspect) {
            $view['diagnostic'] = [
                'reason'=>$result->reason === null ? null : AF_ACS_CheckLabels::text($result->reason),
                'probability'=>$result->probability,'policy_version'=>$check->policyVersion,
            ];
            if ($result->probability !== null) {
                $view['diagnostic']['difficulty'] = AF_ACS_CheckLabels::text(AF_ACS_CheckDifficulty::from($check->difficulty)->labelKey());
                $view['diagnostic']['degrees'] = [AF_ACS_CheckLabels::text('success'),AF_ACS_CheckLabels::text('failure')];
                foreach ($check->degrees as $degree) {
                    $view['diagnostic']['degrees'][] = $degree['labels'][AF_ACS_CheckLabels::locale()];
                }
            }
        }
        return ['view'=>$view,'server_result'=>$result];
    }
}
