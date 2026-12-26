<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/EncounterService.php';
require_once __DIR__.'/EntityService.php';
require_once __DIR__.'/ItemActionService.php';
require_once __DIR__.'/../Domain/GameplayEvent.php';

final class AF_ACS_EpisodeRulesService
{
    private const COMMAND = 'encounter.rules_migrate';

    public function __construct(private AF_ACS_EncounterRepository $repo, private AF_ACS_SessionAccess $access) {}

    private function context(string $sid, string $eid, string $tid): array
    {
        $session = (new AF_ACS_EncounterService($this->repo, $this->access))->context($sid, $tid);
        if (!AF_ACS_AuthorizationService::sessionGm($session, $this->repo->roles($sid, $this->access->uid()), $this->access->uid())) {
            throw new RuntimeException('ACS_GM_REQUIRED');
        }
        return [$session, $this->repo->encounter($sid, $eid) ?? throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE')];
    }

    /**
     * Owner reads only. Active loadout/custody remain runtime inputs. A new baseline may not
     * change resource caps or import a different external loadout into a running encounter.
     */
    public function externalSource(array $encounter, array $entity, bool $lockInventory): array
    {
        $stored = $this->repo->episodeRegistration($entity, $encounter);
        $registration = af_advancedcombatsystem_entities()->episodeSource($entity, $lockInventory);
        // When the accepted pin is unchanged, a KB edit cannot erase the retained content.
        if (isset($stored['registration']['accepted_specializations'],$registration['accepted_specializations'])) {
            $old = array_column($stored['registration']['accepted_specializations']['items'],null,'key');
            foreach ($registration['accepted_specializations']['items'] as &$item) {
                $previous = $old[$item['key']] ?? null;
                if ($item['definition'] === null && $previous !== null && $previous['definition_version'] === $item['definition_version']) {
                    $item = $previous;
                }
            }
            unset($item);
        }
        if (isset($registration['accepted_specializations'])) {
            $registration['pinned_competencies']=$stored['registration']['pinned_competencies']??null;
            if ($registration['accepted_specializations']!==($stored['registration']['accepted_specializations']??null)
                || $registration['pinned_competencies']===null) {
                $registration['pinned_competencies']=af_advancedcombatsystem_entities()->episodeCompetencies(
                    (int)$entity['sheet_id'],$registration['accepted_specializations']);
            }
        }
        if (AF_ACS_EpisodeRules::equipment($registration) !== AF_ACS_EpisodeRules::equipment($stored['registration'])) {
            throw new RuntimeException('ACS_RULESET_INCOMPATIBLE');
        }
        return [$stored, $registration];
    }

    private function candidate(array $session, array $encounter, string $id, bool $locked): array
    {
        $pin = AF_ACS_GameplayPolicy::pin($session, $encounter);
        if (!isset($pin['rules_revision'])) throw new RuntimeException('ACS_RULESET_LEGACY');
        if (!$this->repo->participantExists($encounter['id'], $id)) throw new RuntimeException('ACS_PARTICIPANT_UNAVAILABLE');
        $entity = $this->repo->entity($session['id'], $id) ?? throw new RuntimeException('ACS_ENTITY_UNAVAILABLE');
        [$stored, $registration] = $this->externalSource($encounter, $entity, $locked);
        $before = AF_ACS_EpisodeRules::mechanics($stored['registration']);
        $after = AF_ACS_EpisodeRules::mechanics($registration);
        // Use CharacterSheets owner projections and the existing ACS loadout calculation for actual totals.
        $oldStats = AF_ACS_ItemActionService::loadoutStats($this->repo, $session['id'], $id, $stored['registration'], $before['characteristics'],true);
        $newStats = AF_ACS_ItemActionService::loadoutStats($this->repo, $session['id'], $id, $registration, $after['characteristics'],true);
        $definitionChanges = [];
        foreach (array_unique(array_merge(array_keys($before['definitions']), array_keys($after['definitions']))) as $key) {
            $old = $before['definitions'][$key] ?? null;
            $new = $after['definitions'][$key] ?? null;
            if ($old !== $new) $definitionChanges[$key] = ['before'=>$old,'after'=>$new];
        }
        $properties = [];
        foreach (array_unique(array_merge(array_keys($oldStats), array_keys($newStats))) as $key) {
            $old = $oldStats[$key] ?? null;
            $new = $newStats[$key] ?? null;
            if ($old !== $new) $properties[$key] = ['before'=>$old,'after'=>$new];
        }
        foreach (array_unique(array_merge(array_keys($before['competencies']??[]),array_keys($after['competencies']??[]))) as $key) {
            $old=$before['competencies'][$key]??null;
            $new=$after['competencies'][$key]??null;
            if ($old!==$new) $properties[$key]=['before'=>$old,'after'=>$new];
        }
        $changed = $before !== $after;
        $token = hash('sha256', AF_ACS_Repository::json([
            'schema_version'=>1,'actor_uid'=>$this->access->uid(),'session_id'=>$session['id'],'encounter_id'=>$encounter['id'],
            'entity_id'=>$id,'pin'=>$pin,'entity_version'=>$entity['entity_version'],'state_version'=>$entity['state_version'],
            'from'=>$stored['content_hash'],'candidate'=>$after,'effective_properties'=>$newStats,
        ]));
        return [
            'entity_id'=>$id,'rules_revision'=>$pin['rules_revision'],'source_snapshot_id'=>$stored['id'],
            'proposed_revision'=>(string)((int)AF_ACS_Repository::integer($pin['rules_revision'], '2147483646')+1),
            'source_changed'=>$changed,'definition_changes'=>$definitionChanges,'property_changes'=>$properties,
            'preview_token'=>$token,'registration'=>$registration,
        ];
    }

    public function status(string $sid, string $eid, string $tid): array
    {
        [$session,$encounter] = $this->context($sid,$eid,$tid);
        $reason = null;
        try {
            AF_ACS_GameplayPolicy::pin($session,$encounter);
            $this->repo->assertRulesMigrationBoundary($session,$encounter);
        } catch (RuntimeException $error) {
            $reason = self::reason($error);
        }
        return [
            'rules'=>AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($encounter)),
            'configuration'=>$encounter['config_snapshot_id'],'reason'=>$reason,
            'history'=>$this->repo->rulesHistory($sid,$eid),
        ];
    }

    public function preview(string $sid, string $eid, string $tid, string $entityId): array
    {
        [$session,$encounter] = $this->context($sid,$eid,$tid);
        try {
            $candidate = $this->candidate($session,$encounter,AF_ACS_Repository::integer($entityId),false);
            unset($candidate['registration']);
        } catch (RuntimeException $error) {
            return ['reason'=>self::reason($error),'source_changed'=>null];
        }
        try {
            $this->repo->assertRulesMigrationBoundary($session,$encounter);
            $reason = $candidate['source_changed'] ? null : 'ACS_RULESET_NO_CHANGE';
        } catch (RuntimeException $error) {
            $reason = self::reason($error);
        }
        $latest=$this->repo->encounter($sid,$eid);
        if (!$latest || $latest['encounter_version']!==$encounter['encounter_version']) throw new RuntimeException('ACS_VERSION_CONFLICT');
        return $candidate+['reason'=>$reason];
    }

    public function confirm(string $sid, string $eid, string $tid, array $input): array
    {
        $this->access->csrf();
        $this->context($sid,$eid,$tid);
        $uid = $this->access->uid();
        $key = $input['operation_key'] ?? '';
        $reason = trim($input['reason'] ?? '');
        $token = $input['preview_token'] ?? '';
        if (($input['confirm'] ?? '') !== '1' || !preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D', $key)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $token) || $reason === '' || !mb_check_encoding($reason,'UTF-8')
            || mb_strlen($reason) > 1000 || str_contains($reason,"\0")) throw new RuntimeException('ACS_RULESET_INPUT_INVALID');
        $request = [
            'schema_version'=>1, 'session_id'=>$sid, 'encounter_id'=>$eid, 'actor_uid'=>$uid,
            'entity_id'=>AF_ACS_Repository::integer($input['entity_id'] ?? null),
            'expected_version'=>AF_ACS_Repository::integer($input['expected_version'] ?? null),
            'encounter_version'=>AF_ACS_Repository::integer($input['encounter_version'] ?? null),
            'rules_revision'=>AF_ACS_Repository::integer($input['rules_revision'] ?? null),
            'preview_token'=>$token, 'reason'=>$reason,
            'execution_mode'=>AF_ACS_ExecutionMode::forOperation(self::COMMAND)->value,
        ];
        $operation = 'session:'.$uid.':rules:'.$key;
        return $this->repo->command($operation,self::COMMAND,$request,
            fn()=>$this->context($sid,$eid,$tid),
            function(array $session) use ($request): array {
                $encounter = $this->repo->encounter($session['id'],$request['encounter_id'],true)
                    ?? throw new RuntimeException('ACS_ENCOUNTER_UNAVAILABLE');
                if ($encounter['encounter_version'] !== $request['encounter_version']) throw new RuntimeException('ACS_VERSION_CONFLICT');
                $this->repo->assertRulesMigrationBoundary($session,$encounter);
                $candidate = $this->candidate($session,$encounter,$request['entity_id'],true);
                if (!$candidate['source_changed'] || $candidate['rules_revision'] !== $request['rules_revision']
                    || !hash_equals($candidate['preview_token'],$request['preview_token'])) {
                    throw new RuntimeException('ACS_RULESET_CONFLICT');
                }
                if (!AF_ACS_AuthorizationService::sessionGm($session,$this->repo->roles($session['id'],$request['actor_uid']),$request['actor_uid'])) {
                    throw new RuntimeException('ACS_GM_REQUIRED');
                }
                return $this->repo->migrateRules($session,$encounter,$request['entity_id'],$candidate['registration']);
            },
            static function(array $session, string $event) use ($request,$operation): array {
                $result = &$session['_command_result'];
                $eventRecord = new AF_ACS_GameplayEvent($event,AF_ACS_GameplayEventKind::RulesMigrated,$operation,
                    $request['session_id'],$request['encounter_id'],null,$request['actor_uid'],[$request['entity_id']],
                    $result[AF_ACS_GameplayPolicy::FIELD],['session_version'=>$request['expected_version'],'encounter_version'=>$request['encounter_version']],
                    $result+['reason'=>$request['reason']],[],AF_ACS_EventAudience::Gm,time(),
                    intentId:$operation,rulesRevision:$result['rules_revision']);
                $session['_gameplay_event'] = $eventRecord->record();
                $result['reason'] = $request['reason'];
                return $session;
            });
    }

    public static function reason(Throwable $error): string
    {
        return match ($error->getMessage()) {
            'ACS_RULESET_INPUT_INVALID','ACS_INVALID_INTEGER','ACS_INTEGER_RANGE','ACS_CSRF_REQUIRED','ACS_POST_REQUIRED' => 'ACS_RULESET_INPUT_INVALID',
            'ACS_PENDING_TURNS_REMAIN','ACS_CLOCK_BOUNDARY_STATE','ACS_ROUND_STATE_CONFLICT' => 'ACS_RULESET_BOUNDARY',
            'ACS_PUBLICATION_UNRESOLVED','ACS_ROUND_OBLIGATIONS_BLOCKED','ACS_INVENTORY_RECOVERY_REQUIRED' => 'ACS_RULESET_OBLIGATIONS',
            'ACS_RULESET_BOUNDARY','ACS_RULESET_LEGACY','ACS_RULESET_OBLIGATIONS','ACS_RULESET_CAPABILITY','ACS_RULESET_INCOMPATIBLE',
            'ACS_RULESET_CONFLICT','ACS_RULESET_SOURCE_UNAVAILABLE','ACS_VERSION_CONFLICT',
            'ACS_GAMEPLAY_POLICY_UNKNOWN','ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE','ACS_GM_REQUIRED' => $error->getMessage(),
            default => 'ACS_RULESET_UNAVAILABLE',
        };
    }
}
