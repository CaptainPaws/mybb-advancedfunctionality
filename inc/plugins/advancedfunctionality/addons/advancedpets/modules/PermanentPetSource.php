<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../../advancedcombatsystem/modules/Infrastructure/Adapters/RegistrationSource.php';

final class AF_Pets_PermanentPetSource implements AF_ACS_PermanentPetSource
{
    public function read(string $sourceKey, int $actorUid): array
    {
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$sourceKey) || (int)$sourceKey > 4294967295) {
            return self::blocked('registration_ownership_required');
        }
        try {
            $pet = af_advancedpets_collection()->read($actorUid,(int)$sourceKey);
        } catch (Throwable) {
            return self::blocked('permanent_pet_source_unavailable');
        }
        if (!$pet) return self::blocked('registration_ownership_required');
        $reason = self::unavailable($pet);
        if ($reason !== null) return self::blocked($reason);
        $pin = $pet['species'];
        $species = AF_Pets_Collection::species($pin['key'], $pin['definition_version']);
        if (!$species || $species['max_hp'] !== $pet['max_hp'] || empty($species['rules']['combat_allowed'])) {
            return self::blocked('pet_species_version_unavailable');
        }
        $reference = $species['rules']['bestiary'];
        // Use the existing ACS Bestiary reader and its ACL, characteristic and RES checks.
        $bestiary = (new AF_ACS_RegistrationSource())->bestiary($reference['key'],$actorUid,$reference['definition_version']);
        if (empty($bestiary['ready'])) return $bestiary;
        if (!af_kb_specialization_same_pin($reference['definition_version'],$bestiary['definition_version'])) {
            return self::blocked('pet_bestiary_version_unavailable');
        }

        $identity = ['source_type'=>'permanent_pet','source_key'=>$sourceKey,'owner_uid'=>$actorUid,
            'definition_version'=>$species['definition_version'],'instance_version'=>$pet['version'],
            'character_name'=>$pet['name'],'bestiary'=>$reference,'progress'=>$pet['progress']];
        $identity['source_fingerprint'] = af_kb_arpg_acs_fingerprint($identity);
        $dto = [
            'schema_version'=>1,'contract_id'=>'IC-ACS.permanent-pet-preparation.v1',
            'ready'=>true,'executable'=>false,'persistent'=>false,'identity'=>$identity,
            'permanent_pet_binding'=>['contract_id'=>'acs.pet-integration.v1','provider'=>'advancedpets'],
            'resources'=>['hp'=>['current'=>$pet['hp'],'maximum'=>$pet['max_hp']]],
            'bestiary_definition_version'=>$bestiary['definition_version'],
        ] + array_intersect_key($bestiary,array_flip([
            'characteristics','resistances','equipment_policy','source_breakdown','data','capabilities',
        ]));
        return $dto + ['fingerprint'=>af_kb_arpg_acs_fingerprint($dto)];
    }

    public function choices(int $actorUid, int $after): array
    {
        try {
            $page = af_advancedpets_collection()->page($actorUid,$after);
        } catch (Throwable) {
            return ['items'=>[],'next_after'=>null,'reason'=>'permanent_pet_source_unavailable'];
        }
        return ['items'=>array_map(static fn(array $pet): array => [
            'key'=>(string)$pet['pet_id'],'label'=>$pet['name'],'state'=>self::unavailable($pet) ?? 'unchecked',
        ],$page['items']),'next_after'=>$page['next_after']];
    }

    private static function unavailable(array $pet): ?string
    {
        if ($pet['phase'] !== 'kennel') return 'pet_battle_busy';
        if ($pet['life_state'] !== 'alive' || !empty($pet['progress']) || empty($pet['species']['rules']['combat_allowed'])
            || $pet['max_hp'] < 1) return 'pet_combat_unavailable';
        if (!$pet['meets_hp_threshold']) return 'pet_hp_below_threshold';
        return null;
    }

    private static function blocked(string $code): array
    {
        return ['ready'=>false,'diagnostics'=>[['code'=>$code,'path'=>'source','severity'=>'error']]];
    }
}
