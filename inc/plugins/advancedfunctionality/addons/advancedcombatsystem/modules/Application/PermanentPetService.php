<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/QueryService.php';
require_once __DIR__.'/../Infrastructure/Adapters/RegistrationSource.php';

/** Read-only preparation for the two permanent-pet actions carried by a combat Seal. */
final class AF_ACS_PermanentPetService
{
    public const CONTRACT = 'acs.pet-integration.v1';

    public function __construct(private AF_ACS_EncounterRepository $repo, private AF_ACS_SessionAccess $access) {}

    public static function action(string $key): ?array
    {
        return preg_match('/\Apet:(summon|recall):([1-9][0-9]{0,9})\z/D', $key, $match)
            && (int)$match[2] <= 4294967295 ? [$match[1], (int)$match[2]] : null;
    }

    public static function collection(): AF_Pets_Collection
    {
        if (!af_is_addon_enabled('advancedpets')) throw new RuntimeException('permanent_pet_source_unavailable');
        require_once AF_ADDONS.'advancedpets/advancedpets.php';
        return af_advancedpets_collection();
    }

    private static function source(): AF_Pets_PermanentPetSource
    {
        require_once AF_ADDONS.'advancedpets/modules/PermanentPetSource.php';
        return new AF_Pets_PermanentPetSource();
    }

    private function character(string $sid, string $actor): ?array
    {
        $entity = $this->repo->entity($sid, $actor);
        if (!$entity || $entity['kind'] !== 'character' || $entity['owner_uid'] !== $this->access->uid()
            || $entity['sheet_id'] === null || $entity['group_owner'] !== $entity['owner_uid']
            || $entity['group_kind'] !== 'player' || $entity['life_state'] !== 'active' || (float)$entity['hp'] <= 0) return null;
        $grant = $this->repo->controllerFor($sid, $actor, $this->access->uid());
        if (!$grant || isset($grant['delegation_id']) || isset($grant['control_overlay'])) return null;
        $this->repo->assertEpisodeCharacterOwner($entity);
        return $entity;
    }

    public function catalog(array $encounter, string $actor): array
    {
        $config = AF_ACS_GameplayPolicy::configuration($encounter);
        if (($config[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? null) !== AF_ACS_GameplayPolicy::CLASSIC_PETS
            || !AF_ACS_GameplayPolicy::classicPetsAvailable() || !af_is_addon_enabled('advancedpets')
            || $encounter['status'] !== 'active' || !($entity = $this->character($encounter['session_id'], $actor))) return [];

        $owner = (int)$entity['owner_uid'];
        $collection = self::collection();
        $bound = array_column($this->repo->permanentPets($encounter['session_id'], $encounter['id'], $actor), null, 'pet_id');
        $items = [];
        foreach (self::source()->choices($owner, 0)['items'] as $pet) {
            $id = $pet['key'];
            $reason = $pet['state'] === 'unchecked'
                ? $collection->battleAvailability($owner, (int)$id, (string)$entity['sheet_id'], $encounter['id'], (int)$encounter['round_number'])
                : $pet['state'];
            $items[] = self::choice('summon', $id, $pet['label'], $reason, (int)$encounter['round_number']+1);
        }
        foreach ($bound as $pet) $items[] = self::choice('recall', (string)$pet['pet_id'], $pet['name'], null);
        return $items;
    }

    private static function choice(string $kind, string $id, string $name, ?string $reason, ?int $round = null): array
    {
        $russian = ($GLOBALS['mybb']->settings['bblanguage'] ?? '') === 'russian';
        $label = $kind === 'summon' ? ($russian ? 'Призвать' : 'Summon') : ($russian ? 'Отозвать' : 'Recall');
        return ['key'=>"pet:{$kind}:{$id}", 'label'=>$label.' · '.$name, 'supported'=>$reason === null, 'reason'=>$reason,
            'target_policy'=>['kind'=>'self_only'], 'target'=>'self', 'ap_cost'=>$kind === 'summon' ? 1 : 0,
            'requirements'=>$round === null ? [] : [sprintf($russian ? 'Вступление не раньше раунда %d.' : 'Enters in round %d at the earliest.',$round)]];
    }

    public function prepare(array $encounter, array $gameplayPin, string $actor, string $key, array $targets, ?string $draft): array
    {
        $sid = $encounter['session_id'];
        $eid = $encounter['id'];
        $action = self::action($key);
        if ($action === null || $targets !== [$actor] || $encounter['status'] !== 'active'
            || ($gameplayPin[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? null) !== AF_ACS_GameplayPolicy::CLASSIC_PETS
            || !($entity = $this->character($sid, $actor))) throw new RuntimeException('pet_combat_unavailable');
        [$kind, $id] = $action;
        $owner = (int)$entity['owner_uid'];
        $round = (int)$encounter['round_number'];
        $collection = self::collection();
        $query = new AF_ACS_QueryService($this->repo, $this->access);
        $p = $query->inspect($sid, $eid, $actor, $actor, $draft, true, participation:$kind==='recall');
        $member = array_column($p['selection']['members'], null, 'entity_id')[$actor] ?? null;
        if (!$member || $member['participation'] !== 'engaged' || $member['side_id'] === null) {
            throw new RuntimeException('pet_combat_unavailable');
        }
        $spec = ['contract_id'=>self::CONTRACT, 'operation'=>$kind, 'pet_id'=>$id, 'owner_uid'=>$owner,
            'character_key'=>(string)$entity['sheet_id'], 'character_entity_id'=>$actor, 'group_id'=>$entity['control_group_id'],
            'side_id'=>$member['side_id'], 'session_id'=>$sid, 'encounter_id'=>$eid, 'round'=>$round];
        $profile = [];
        if ($kind === 'summon') {
            $reason = $collection->battleAvailability($owner, $id, (string)$entity['sheet_id'], $eid, $round);
            if ($reason !== null) throw new RuntimeException($reason);
            $source = new AF_ACS_RegistrationSource(self::source());
            $pet = $source->read('pet', (string)$id, $owner);
            if (empty($pet['ready']) || ($pet['permanent_pet_binding']['provider'] ?? null) !== 'advancedpets'
                || ($pet['permanent_pet_binding']['contract_id'] ?? null) !== self::CONTRACT) {
                throw new RuntimeException($pet['diagnostics'][0]['code'] ?? 'pet_combat_unavailable');
            }
            $spec += ['instance_version'=>$pet['identity']['instance_version'], 'eligible_round'=>$round+1];
            // Admission uses HP materialized by the owner inside the publication transaction.
            $pet['resources']['hp']['current'] = null;
            unset($pet['fingerprint']);
            $pet['fingerprint'] = af_kb_arpg_acs_fingerprint($pet);
            $profile = ['source_snapshot'=>$pet, 'pinned_abilities'=>$source->definitions($pet, $owner)];
        } else {
            $bound = array_column($this->repo->permanentPets($sid, $eid, $actor), null, 'pet_id')[$id] ?? null;
            if ($bound === null) throw new RuntimeException('pet_combat_unavailable');
            $spec += ['pet_entity_id'=>$bound['entity_id'], 'reservation'=>$bound['reservation']];
        }
        $definition = ['schema_version'=>1,'permanent_pet_action'=>$spec] + $profile;
        $pin = ['declared_version'=>'1', 'fingerprint'=>'sha256:'.hash('sha256', AF_ACS_Repository::json($definition))];
        $definition['definition_version'] = $pin;
        $ability = ['source_ref'=>['key'=>$key,'version'=>'1','fingerprint'=>$pin['fingerprint']], 'components'=>[],
            'costs'=>[['kind'=>'ap','amount'=>$kind === 'summon' ? 1 : 0]], 'target_policy'=>['kind'=>'self_only'],
            'permanent_pet_action'=>$spec, 'no_random'=>true];
        $p['context']['abilities'][$actor][$key] = $ability;
        $p['choices'][$key] = ['supported'=>true];
        $p['versions']['permanent_pet_action'] = $pin['fingerprint'];
        return ['inspection'=>$p, 'ability'=>$ability, 'definition'=>$definition];
    }
}
