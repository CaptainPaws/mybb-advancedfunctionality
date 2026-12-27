<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

/** Permanent pets share the ACS writer and use immutable entity registration snapshots. */
trait AF_ACS_PermanentPetPersistence
{
    public function permanentPets(string $sid, string $eid, ?string $character = null, bool $lock = false): array
    {
        $from = ' FROM '.$this->table('entities').' e JOIN '.$this->table('entity_states').' s ON s.entity_id=e.id'
            .' LEFT JOIN '.$this->table('participants').' p ON p.entity_id=e.id AND p.encounter_id=?';
        $where = " WHERE e.session_id=? AND e.kind='pet' AND e.spawn_key LIKE 'pet-battle:%'"
            ." AND JSON_UNQUOTE(JSON_EXTRACT(e.definition_json,'$.permanent_pet.encounter_id'))=?"
            ." AND JSON_UNQUOTE(JSON_EXTRACT(e.definition_json,'$.permanent_pet.phase')) IN ('pending','active')";
        $params = [$eid,$sid,$eid];
        if ($character !== null) {
            $where .= ' AND e.source_entity_id=?';
            $params[] = $character;
        }
        $rows = $this->sql('SELECT e.id,e.name,e.owner_uid,e.entity_version,e.definition_json,s.hp,s.life_state,'
            .'p.id AS participant_id,p.participation,p.participant_version'.$from.$where.' ORDER BY e.id'.($lock?' FOR UPDATE':''), $params)['rows'];
        $result = [];
        foreach ($rows as $row) {
            $definition = json_decode($row['definition_json'], true, 64, JSON_THROW_ON_ERROR);
            $pet = $definition['permanent_pet'];
            if ($pet['contract_id'] !== 'acs.pet-integration.v1' || $pet['owner_uid'] !== (int)$row['owner_uid']) {
                throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
            }
            $result[] = ['entity_id'=>(string)$row['id'], 'definition'=>$definition] + $pet + $row;
        }
        return $result;
    }

    public function permanentPetOwner(array $entity, string $eid, bool $lock = false): ?array
    {
        if (!str_starts_with($entity['spawn_key'] ?? '', 'pet-battle:')) return null;
        $binding = json_decode($entity['definition_json'],true,64,JSON_THROW_ON_ERROR)['permanent_pet'];
        if ($binding['phase'] !== 'active' || $binding['encounter_id'] !== $eid
            || $binding['character_entity_id'] !== (string)$entity['source_entity_id']) return null;
        $owner = $this->entity($entity['session_id'],$binding['character_entity_id']);
        if (!$owner || $owner['kind'] !== 'character' || (string)$owner['sheet_id'] !== $binding['character_key']
            || $owner['owner_uid'] !== $entity['owner_uid'] || $owner['control_group_id'] !== $entity['control_group_id']) return null;
        $this->assertEpisodeCharacterOwner($owner,$lock);
        return $owner;
    }

    protected function bindPermanentPet(array $row, array $encounter, array $spec, array $definition, string $event, int $index, int $now): array
    {
        $this->transactions->assertInternalBoundary();
        $sid = (string)$row['session_id'];
        $eid = (string)$row['encounter_id'];
        $actor = $spec['character_entity_id'];
        $owner = $spec['owner_uid'];
        $character = $this->sql('SELECT e.*,s.life_state,s.hp,g.kind AS group_kind,g.owner_uid AS group_owner,p.side_id,p.participation'
            .' FROM '.$this->table('entities').' e JOIN '.$this->table('entity_states').' s ON s.entity_id=e.id'
            .' JOIN '.$this->table('control_groups').' g ON g.id=e.control_group_id AND g.session_id=e.session_id'
            .' JOIN '.$this->table('participants').' p ON p.entity_id=e.id AND p.encounter_id=?'
            .' WHERE e.session_id=? AND e.id=? FOR UPDATE',[$eid,$sid,$actor])['rows'][0] ?? null;
        if (!$character || $character['kind'] !== 'character' || (int)$row['author_uid'] !== $owner
            || (int)$character['owner_uid'] !== $owner || (int)$character['group_owner'] !== $owner || $character['group_kind'] !== 'player'
            || (string)$character['sheet_id'] !== $spec['character_key'] || (string)$character['control_group_id'] !== $spec['group_id']
            || (string)$character['side_id'] !== $spec['side_id'] || (int)$encounter['round_number'] !== $spec['round']
            || $spec['session_id'] !== $sid || $spec['encounter_id'] !== $eid || $character['participation'] !== 'engaged'
            || $character['life_state'] !== 'active' || (float)$character['hp'] <= 0) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
        $this->assertEpisodeCharacterOwner($character, true);
        $collection = AF_ACS_PermanentPetService::collection();
        $key = 'pet-battle:'.$event.':'.$index;
        $reserve = $collection->reserveBattle($owner,$spec['pet_id'],$spec['instance_version'],$key,
            $spec['character_key'],$sid,$eid,$spec['round']);
        $source = $definition['source_snapshot'];
        $pet = $reserve['snapshot'];
        if (!af_kb_specialization_same_pin($source['identity']['definition_version'], $pet['species_version'])
            || $source['identity']['bestiary']['key'] !== $pet['bestiary']['key']
            || !af_kb_specialization_same_pin($source['bestiary_definition_version'], $pet['bestiary']['definition_version'])
            || $pet['max_hp'] !== $source['resources']['hp']['maximum'] || $spec['eligible_round'] !== $pet['eligible_round']
            || $source['identity']['progress'] !== $pet['progress']) {
            throw new RuntimeException('ACS_SEAL_PIN_CHANGED');
        }

        $visibility = $this->sql('SELECT visibility_json FROM '.$this->table('participants').' WHERE encounter_id=? AND entity_id=?',
            [$eid,$actor])['rows'][0]['visibility_json'];
        $binding = $spec + ['reservation'=>$key,'battle_version'=>2,'phase'=>'pending','summon_event'=>$event,
            'visibility'=>json_decode($visibility,true,32,JSON_THROW_ON_ERROR)];
        $hp = intdiv($pet['hp_units'] + intdiv(AF_Pets_Collection::RECOVERY_SECONDS,2), AF_Pets_Collection::RECOVERY_SECONDS);
        $maximum = $pet['max_hp'];
        $source['resources']['hp']['current'] = $hp;
        unset($source['fingerprint']);
        $source['fingerprint'] = af_kb_arpg_acs_fingerprint($source);
        $snapshotPayload = ['schema_version'=>1,'contract_id'=>'IC-ACS.entity-registration.v1','contract_version'=>'1',
            'numeric_policy'=>AF_ACS_Numeric::POLICY,'engine_version'=>'acs-registration-1','source_snapshot'=>$source,
            'equipment_policy'=>'already_included_do_not_reapply','pinned_abilities'=>$definition['pinned_abilities'],
            'initial_resources'=>['hp'=>['current'=>$hp,'maximum'=>$maximum,'source'=>'owner_contract']], 'permanent_pet'=>$binding,
            'gameplay_pin'=>json_decode($row['sealed_json'],true,64,JSON_THROW_ON_ERROR)['gameplay_pin']];
        $snapshot = $this->insertSnapshot($sid, ['source_system'=>'advancedpets','source_key'=>(string)$spec['pet_id'],
            'contract_id'=>'acs.pet-integration.v1','contract_version'=>'1'], $snapshotPayload);
        $id = $this->insertEntityIdentity(['session_id'=>$sid,'control_group_id'=>$spec['group_id'],'kind'=>'pet','owner_uid'=>$owner,
            'sheet_id'=>null,'template_snapshot_id'=>$snapshot,'source_entity_id'=>$actor,'spawn_key'=>$key,'name'=>$pet['name'],
            'definition'=>['schema_version'=>1,'permanent_pet'=>$binding]]);
        $this->sql('INSERT INTO '.$this->table('entity_states').' (entity_id,life_state,hp,hp_max,state_version,stats_json,layers_json) VALUES (?,?,?,?,1,?,?)',
            [$id,$hp>0?'active':'incapacitated',$hp,$maximum,self::json(['schema_version'=>1,'values'=>$source['characteristics']]),self::json(['schema_version'=>1,'layers'=>[]])]);
        $this->sql('INSERT INTO '.$this->table('resources').' (entity_id,resource_key,current_value,maximum_value,is_integer,resource_version,definition_json) VALUES (?,?,?,?,1,1,?)',
            [$id,'hp',$hp,$maximum,self::json(['schema_version'=>1,'source'=>'advancedpets'])]);
        $this->sql('INSERT INTO '.$this->table('controllers').' (session_id,entity_id,controller_uid,mode,status,assignment_version,valid_from,valid_until,permissions_json) VALUES (?,?,?,?,?,1,?,NULL,?)',
            [$sid,$id,$owner,'exclusive','active',$now,self::json(['schema_version'=>1,'scope'=>'permanent_pet_assignment','combat_operations_enabled'=>true])]);
        $confirmed = $collection->confirmBattle($owner,$spec['pet_id'],$reserve['battle_version'],$key,$key.':confirm',$id,$event);
        if ($confirmed['battle_version'] !== $binding['battle_version']) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
        return ['pet_id'=>$spec['pet_id'],'entity_id'=>$id,'snapshot_id'=>$snapshot,'event_id'=>$event,'eligible_round'=>$spec['eligible_round'],
            'reservation'=>$reserve['operation_key'],'confirmation'=>$confirmed['operation_key']];
    }

    private function updatePermanentPet(array $pet, array $binding): void
    {
        $definition = array_replace($pet['definition'], ['permanent_pet'=>$binding]);
        if ($this->sql('UPDATE '.$this->table('entities').' SET definition_json=?,entity_version=entity_version+1 WHERE id=? AND entity_version=?',
            [self::json($definition),$pet['entity_id'],$pet['entity_version']])['affected'] !== 1) throw new RuntimeException('ACS_VERSION_CONFLICT');
    }

    protected function admitPermanentPets(array $session, array $encounter, int $round): array
    {
        $this->transactions->assertInternalBoundary();
        if ((AF_ACS_GameplayPolicy::configuration($encounter)[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? null) !== AF_ACS_GameplayPolicy::CLASSIC_PETS) return [];
        $results = [];
        foreach ($this->permanentPets($session['id'],$encounter['id'],lock:true) as $pet) {
            if ($pet['phase'] !== 'pending' || $round < $pet['eligible_round']) continue;
            if ($pet['participant_id'] !== null) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
            require_once __DIR__.'/../Application/PermanentPetService.php';
            $key = $pet['reservation'].':admit';
            $result = AF_ACS_PermanentPetService::collection()->activateBattle($pet['owner_uid'],$pet['pet_id'],$pet['battle_version'],
                $pet['reservation'],$key,$pet['entity_id'],$round);
            $this->sql('INSERT INTO '.$this->table('participants').' (encounter_id,entity_id,side_id,participation,registered_sequence,participant_version,visibility_json) VALUES (?,?,?,?,?,1,?)',
                [$encounter['id'],$pet['entity_id'],$pet['side_id'],'engaged',$encounter['next_event_sequence'],self::json($pet['visibility'])]);
            $this->updatePermanentPet($pet, array_replace($pet['definition']['permanent_pet'],
                ['phase'=>'active','battle_version'=>$result['battle_version'],'active_round'=>$round]));
            $results[] = ['pet_id'=>$pet['pet_id'],'entity_id'=>$pet['entity_id'],'round'=>$round,'receipt'=>$result['operation_key']];
        }
        return $results;
    }

    public function settlePermanentPets(array $encounter, string $event, int $time, bool $terminal, array $recalls = [], array $exitRounds = []): array
    {
        $this->transactions->assertInternalBoundary();
        if ((AF_ACS_GameplayPolicy::configuration($encounter)[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? null) !== AF_ACS_GameplayPolicy::CLASSIC_PETS) return [];
        $results = [];
        foreach ($this->permanentPets($encounter['session_id'],$encounter['id'],lock:true) as $pet) {
            $id = $pet['entity_id'];
            $recall = $recalls[$id] ?? null;
            if ($recall !== null && ($recall['reservation'] !== $pet['reservation'] || $recall['owner_uid'] !== $pet['owner_uid']
                || $recall['character_entity_id'] !== $pet['character_entity_id'])) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
            $reason = match (true) {
                $pet['life_state'] === 'dead' => 'confirmed_death',
                $terminal => 'encounter_ended',
                $recall !== null => 'recalled',
                (float)$pet['hp'] <= 0 => 'defeated',
                $pet['phase'] === 'active' && $pet['participation'] !== 'engaged' => 'participation_ended',
                default => null,
            };
            if ($reason === null) continue;
            unset($recalls[$id]);
            require_once __DIR__.'/../Application/PermanentPetService.php';
            $repo = $this instanceof AF_ACS_EncounterRepository ? $this : new AF_ACS_EncounterRepository($this->connection);
            $repo->clearPetCombatEffects($encounter,$id);
            $this->sql('UPDATE '.$this->table('reactions')." SET status='cancelled',reaction_version=reaction_version+1"
                ." WHERE encounter_id=? AND entity_id=? AND status='active'",[$encounter['id'],$id]);
            $preparations = [];
            foreach ($repo->preparedRows($encounter['session_id'],$encounter['id'],$id) as $prepared) {
                if ($prepared['status'] !== 'active') continue;
                if ($this->sql('UPDATE '.$this->table('prepared_actions')." SET status='cancelled',prepared_version=prepared_version+1,terminal_boundary=?"
                    ." WHERE id=? AND prepared_version=? AND status='active'",['event:'.$event,$prepared['id'],$prepared['prepared_version']])['affected'] !== 1) {
                    throw new RuntimeException('ACS_VERSION_CONFLICT');
                }
                $preparations[] = ['id'=>$prepared['id'],'receipts'=>$repo->settlePreparedItemsInCombat($prepared)];
            }
            $receipt = AF_ACS_PermanentPetService::collection()->returnBattle($pet['owner_uid'],$pet['pet_id'],$pet['battle_version'],
                $pet['reservation'],'pet-return:'.$event.':'.$id,$id,$exitRounds[$id]??(int)$encounter['round_number'],$time,(float)$pet['hp'],$reason==='confirmed_death');
            if ($pet['participant_id'] !== null && $pet['participation'] !== 'despawned') {
                if ($this->sql('UPDATE '.$this->table('participants').' SET participation=?,participant_version=participant_version+1 WHERE id=? AND participant_version=?',
                    ['despawned',$pet['participant_id'],$pet['participant_version']])['affected'] !== 1) throw new RuntimeException('ACS_VERSION_CONFLICT');
            }
            $this->sql('UPDATE '.$this->table('controllers').' SET status=?,valid_until=? WHERE entity_id=? AND status=?',
                ['superseded',$time,$id,'active']);
            $this->updatePermanentPet($pet, array_replace($pet['definition']['permanent_pet'],
                ['phase'=>'returned','return_event'=>$event,'return_reason'=>$reason,'return_receipt'=>$receipt['operation_key']]));
            $results[] = ['entity_id'=>$id,'reason'=>$reason,'event_id'=>$event,'receipt'=>$receipt,'closed_preparations'=>$preparations];
        }
        if ($recalls) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
        return $results;
    }

    public function settlePetsAtEncounterEvent(array $session, string $event): array
    {
        $result = &$session['_command_result'];
        $encounter = $this->encounter($session['id'],$result['encounter_id']);
        if ((AF_ACS_GameplayPolicy::configuration($encounter)[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? null) !== AF_ACS_GameplayPolicy::CLASSIC_PETS) return $session;
        $time = $this->sql('SELECT created_at FROM '.$this->table('events').' WHERE id=? AND session_id=? AND encounter_id=?',
            [$event,$session['id'],$encounter['id']])['rows'][0]['created_at'] ?? null;
        if ($time === null) throw new RuntimeException('ACS_PET_BINDING_CONFLICT');
        $exitRounds = [];
        foreach ($result['end_statuses']['entities'] ?? [] as $change) {
            if ($change['after']['hp'] === 0) $exitRounds[$change['entity_id']] = (int)$encounter['round_number']-1;
        }
        $receipts = $this->settlePermanentPets($encounter,$event,(int)$time,
            in_array($encounter['status'],['completed','terminated'],true),exitRounds:$exitRounds);
        if ($receipts) $result['pet_returns'] = $receipts;
        return $session;
    }
}
