<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Domain/GameplayEvent.php';

trait AF_ACS_EpisodeRulesPersistence
{
    /** Identity and live state stay on the entity. Only the mechanical input selects a different snapshot. */
    public function episodeRegistration(array $entity, ?array $encounter): array
    {
        $snapshot = ['id'=>(string)$entity['template_snapshot_id'], 'content_hash'=>$entity['content_hash'], 'payload_json'=>$entity['payload_json']];
        $rules = $encounter === null ? null : AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($encounter));
        $ref = $rules['sources'][$entity['id']] ?? null;
        if ($ref !== null) {
            if ($encounter['session_id'] !== (string)$entity['session_id']) throw new RuntimeException('ACS_RULESET_UNAVAILABLE');
            $snapshot = $this->configSnapshot($encounter['session_id'], $ref['snapshot_id']);
            if (!$snapshot || !hash_equals($ref['content_hash'], $snapshot['content_hash'])) {
                throw new RuntimeException('ACS_RULESET_SOURCE_UNAVAILABLE');
            }
            $snapshot['id'] = $ref['snapshot_id'];
        }
        if (!hash_equals($snapshot['content_hash'], hash('sha256', $snapshot['payload_json']))) {
            throw new RuntimeException('ACS_RULESET_SOURCE_UNAVAILABLE');
        }
        $snapshot['registration'] = self::registrationView(json_decode($snapshot['payload_json'], true, 64, JSON_THROW_ON_ERROR));
        if ($ref !== null && ($snapshot['registration']['episode_source'] ?? null) !== ['encounter_id'=>$encounter['id'], 'entity_id'=>(string)$entity['id']]) {
            throw new RuntimeException('ACS_RULESET_SOURCE_UNAVAILABLE');
        }
        return $snapshot;
    }

    /** The same terminal turn/Clock boundary already used by the next-round command. */
    public function assertRulesMigrationBoundary(array $session, array $encounter): void
    {
        if ($session['status'] !== 'active') throw new RuntimeException('ACS_RULESET_BOUNDARY');
        if (AF_ACS_EpisodeRules::fromConfiguration(AF_ACS_GameplayPolicy::configuration($encounter)) === null) {
            throw new RuntimeException('ACS_RULESET_LEGACY');
        }
        if ($encounter['status'] === 'preparation' && $encounter['round_number'] === '0' && $encounter['start_operation_id'] === null
            && !$this->firstRound($encounter['id'])) {
            // Before the first round, keep ordinary drafts but exclude any frozen or published attempt.
        } elseif (in_array($encounter['status'], ['active','paused'], true) && ($round = $this->currentRound($encounter)) && $round['status'] === 'open') {
            $this->assertRoundTurnsComplete($session['id'], $round['id']);
        } else {
            throw new RuntimeException('ACS_RULESET_BOUNDARY');
        }
        $this->assertNoPendingPublication($session['id']);
        $this->assertNoObligations($session['id'], $encounter['id'], allowOpenDrafts:true);
        $this->assertInventorySettled($session['id']);
        if ($this->sql('SELECT id FROM '.$this->table('prepared_actions')." WHERE encounter_id=? AND (status='active' OR cost_state='recovery_required') LIMIT 1", [$encounter['id']])['rows']) {
            throw new RuntimeException('ACS_RULESET_OBLIGATIONS');
        }
    }

    /** Compare the effective config with the immutable predecessor before replacing the pointer. */
    private function rulesConfiguration(array $encounter): array
    {
        $stored = $this->configSnapshot($encounter['session_id'], $encounter['config_snapshot_id']);
        $current = AF_ACS_GameplayPolicy::configuration($encounter);
        if (!$stored || !hash_equals($stored['content_hash'], hash('sha256', $stored['payload_json']))
            || (json_decode($stored['payload_json'], true, 64, JSON_THROW_ON_ERROR)['config'] ?? null) !== $current) {
            throw new RuntimeException('ACS_RULESET_UNAVAILABLE');
        }
        return $current;
    }

    private function writeEpisodeSource(array $encounter, string $entityId, array $registration, array $config): array
    {
        if (count($config[AF_ACS_EpisodeRules::FIELD]['sources']) >= 200
            && !isset($config[AF_ACS_EpisodeRules::FIELD]['sources'][$entityId])) throw new RuntimeException('ACS_REQUEST_TOO_LARGE');
        $registration['episode_source'] = ['encounter_id'=>$encounter['id'], 'entity_id'=>$entityId];
        $id = $this->insertSnapshot($encounter['session_id'], [
            'source_system'=>'acs', 'source_key'=>'episode:'.$encounter['id'].':entity:'.$entityId,
            'contract_id'=>'ic-acs.episode-source.v1','contract_version'=>'1',
        ], $registration);
        $config[AF_ACS_EpisodeRules::FIELD]['sources'][$entityId] = [
            'snapshot_id'=>$id, 'content_hash'=>hash('sha256', self::json($registration)),
        ];
        $snapshot = $this->insertSnapshot($encounter['session_id'], [
            'source_system'=>'acs','source_key'=>'encounter:'.$encounter['id'].':rules',
            'contract_id'=>'ic-acs.encounter-config.v1','contract_version'=>'1',
        ], ['schema_version'=>1,'numeric_policy'=>'binary64-half_up-v1','engine_version'=>'acs-encounters-1','config'=>$config]);
        if ($this->sql('UPDATE '.$this->table('encounters').' SET config_json=?,config_snapshot_id=? WHERE id=? AND session_id=? AND encounter_version=? AND config_snapshot_id=?',
            [self::json($config),$snapshot,$encounter['id'],$encounter['session_id'],$encounter['encounter_version'],$encounter['config_snapshot_id']])['affected'] !== 1) {
            throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        return ['config_snapshot_id'=>$snapshot, 'source_snapshot_id'=>$id];
    }

    public function pinAdmittedSource(array $encounter, string $entityId, array $registration): array
    {
        $this->commandWrite();
        $config = $this->rulesConfiguration($encounter);
        $rules = AF_ACS_EpisodeRules::fromConfiguration($config);
        if ($rules === null || isset($rules['sources'][$entityId])) throw new RuntimeException('ACS_RULESET_CONFLICT');
        return $this->writeEpisodeSource($encounter, $entityId, $registration, $config);
    }

    public function migrateRules(array $session, array $encounter, string $entityId, array $registration): array
    {
        $this->commandWrite();
        $config = $this->rulesConfiguration($encounter);
        $previous = AF_ACS_EpisodeRules::fromConfiguration($config) ?? throw new RuntimeException('ACS_RULESET_LEGACY');
        $revision = (string)((int)self::integer($previous['revision'], '2147483646')+1);
        $config[AF_ACS_EpisodeRules::FIELD]['revision'] = $revision;
        $config[AF_ACS_EpisodeRules::FIELD]['previous_snapshot_id'] = $encounter['config_snapshot_id'];
        $refs = $this->writeEpisodeSource($encounter, $entityId, $registration, $config);
        $session = $this->change($session, $encounter, 'rules_migrate', []);
        $session['_command_result'] += [
            'rules_revision'=>$revision, 'previous_rules_revision'=>$previous['revision'], 'entity_id'=>$entityId,
            'previous_snapshot_id'=>$encounter['config_snapshot_id'], 'snapshot_id'=>$refs['config_snapshot_id'],
            'source_snapshot_id'=>$refs['source_snapshot_id'], AF_ACS_GameplayPolicy::FIELD=>AF_ACS_GameplayPolicy::version($config),
        ];
        return $session;
    }

    public function pinnedAction(array $encounter, string $key, bool $allowMissing=false): ?array
    {
        $config=$this->rulesConfiguration($encounter);
        $ref=$config[AF_ACS_EpisodeRules::FIELD]['actions'][$key]??null;
        if ($ref===null && $allowMissing) return null;
        if ($ref===null) throw new RuntimeException('ACS_ACTION_DEFINITION_UNAVAILABLE');
        $snapshot=$this->configSnapshot($encounter['session_id'],$ref['snapshot_id']);
        if (!$snapshot || !hash_equals($ref['content_hash'],hash('sha256',$snapshot['payload_json']))) {
            throw new RuntimeException('ACS_ACTION_DEFINITION_UNAVAILABLE');
        }
        $record=json_decode($snapshot['payload_json'],true,64,JSON_THROW_ON_ERROR);
        if (($record['encounter_id']??null)!==$encounter['id'] || ($record['definition']['key']??null)!==$key) {
            throw new RuntimeException('ACS_ACTION_DEFINITION_UNAVAILABLE');
        }
        return $record;
    }

    public function pinActionDefinition(array $session,array $encounter,array $definition,string $fingerprint,string $owner,?AF_ACS_ActionDefinitionRef $source): array
    {
        $this->commandWrite();
        $this->assertRulesMigrationBoundary($session,$encounter);
        $config=$this->rulesConfiguration($encounter);
        $rules=&$config[AF_ACS_EpisodeRules::FIELD];
        $key=$definition['key'];
        if (count($rules['actions']??[])>=100 && !isset($rules['actions'][$key])) throw new RuntimeException('ACS_REQUEST_TOO_LARGE');
        $payload=['schema_version'=>1,'engine_version'=>AF_ACS_Resolver::VERSION,'numeric_policy'=>AF_ACS_Numeric::POLICY,
            'encounter_id'=>$encounter['id'],'owner_uid'=>$owner,'definition'=>$definition,
            'fingerprint'=>$fingerprint,'template'=>$source?->record()];
        $snapshot=$this->insertSnapshot($session['id'],['source_system'=>'acs','source_key'=>'action:'.$encounter['id'].':'.$key,
            'contract_id'=>'ic-acs.episode-action.v1','contract_version'=>'1'],$payload);
        $rules['actions'][$key]=['snapshot_id'=>$snapshot,'content_hash'=>hash('sha256',self::json($payload))];
        $rules['previous_snapshot_id']=$encounter['config_snapshot_id'];
        $rules['revision']=(string)(1+(int)self::integer($rules['revision'],'2147483646'));
        $configSnapshot=$this->insertSnapshot($session['id'],['source_system'=>'acs','source_key'=>'encounter:'.$encounter['id'].':rules',
            'contract_id'=>'ic-acs.encounter-config.v1','contract_version'=>'1'],
            ['schema_version'=>1,'numeric_policy'=>'binary64-half_up-v1','engine_version'=>'acs-encounters-1','config'=>$config]);
        if ($this->sql('UPDATE '.$this->table('encounters')
            .' SET config_json=?,config_snapshot_id=?,encounter_version=encounter_version+1,next_event_sequence=next_event_sequence+1'
            .' WHERE id=? AND session_id=? AND encounter_version=? AND config_snapshot_id=?',
            [self::json($config),$configSnapshot,$encounter['id'],$session['id'],$encounter['encounter_version'],$encounter['config_snapshot_id']])['affected']!==1) {
            throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        $session['_command_result']=['encounter_id'=>$encounter['id'],'encounter_sequence'=>$encounter['next_event_sequence'],
            'snapshot_id'=>$snapshot,'definition_key'=>$key,'definition_version'=>$definition['version'],'rules_revision'=>$rules['revision']];
        return $session;
    }

    public function rulesHistory(string $sid, string $eid): array
    {
        $rows=$this->sql('SELECT e.id,e.created_at,d.payload_json,d.visibility_json,d.content_hash,o.result_json FROM '
            .$this->table('events').' e JOIN '.$this->table('event_details').' d ON d.event_id=e.id JOIN '.$this->table('operations')
            ." o ON o.operation_key=e.operation_key AND o.session_id=e.session_id AND o.encounter_id=e.encounter_id AND o.status='committed'"
            ." WHERE e.session_id=? AND e.encounter_id=? AND e.event_type='encounter.rules_migrate' ORDER BY e.id DESC LIMIT 20", [$sid,$eid])['rows'];
        foreach ($rows as &$row) {
            if (!hash_equals($row['content_hash'],hash('sha256',$row['payload_json']."\n".$row['visibility_json']))) {
                throw new RuntimeException('ACS_RULESET_UNAVAILABLE');
            }
            $record=json_decode($row['payload_json'],true,64,JSON_THROW_ON_ERROR)['gameplay_event']??[];
            $summary=json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR);
            if (($record['event_id']??null)!==(string)$row['id'] || ($summary['event_id']??null)!==(string)$row['id']
                || ($record['rules_revision']??null)!==($summary['rules_revision']??null)) {
                throw new RuntimeException('ACS_RULESET_UNAVAILABLE');
            }
            $row=array_intersect_key($row,['id'=>true,'created_at'=>true,'result_json'=>true]);
        }
        unset($row);
        return $rows;
    }
}
