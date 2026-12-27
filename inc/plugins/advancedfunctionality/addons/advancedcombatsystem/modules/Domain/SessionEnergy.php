<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/Numeric.php';

final class AF_ACS_SessionEnergy
{
    public const VERSIONS = ['cs-arpg-max-ep-base.v1', 'cs-arpg-max-ep-b2.v1'];

    /** Shared pools require a verified permanent-pet binding or an active dependent summon. */
    public static function poolOwner(array $state, string $actor): ?string
    {
        if (isset($state['session_energy'][$actor])) return $actor;
        $owner = $state['permanent_pet_owners'][$actor] ?? null;
        if ($owner === null) {
            $summon=$state['summons'][$actor]??null;
            if (!$summon || $summon['status']!=='active' || $summon['independent'] || $summon['pending_independent']) return null;
            $owner=$summon['source_entity_id'];
        }
        if (!isset($state['session_energy'][$owner]) || ($state['entities'][$owner]['life_state']??null)!=='active'
            || isset($state['permanent_pet_owners'][$actor]) && ($state['participants'][$owner]['participation']??null)!=='engaged'
            || ($state['entities'][$actor]['group_id']??null)!==($state['entities'][$owner]['group_id']??null)) return null;
        return $owner;
    }

    public static function equipmentModifiers(array $rules,int $item,string $slot,string $key,array $version): array
    {
        $results=[];
        foreach ($rules['math_modifiers']??[] as $index=>$modifier) {
            if (($modifier['stat_key']??null)!=='ep') continue;
            if (!function_exists('af_kb_arpg_math_modifier_errors') || af_kb_arpg_math_modifier_errors($modifier)
                || ($modifier['condition_ref']??null)!==null) throw new RuntimeException('ACS_ENERGY_MODIFIER_UNAVAILABLE');
            $results[]=['kind'=>'equipment','id'=>'inventory:'.$item,'key'=>$key,'version'=>$version,'slot'=>$slot,
                'modifier_index'=>$index,'source_path'=>'math_modifiers.'.$index,'definition'=>$modifier];
        }
        return $results;
    }

    /** Accept the CharacterSheets value and preserve its provenance in the registration snapshot. */
    public static function maximum(array $character): array
    {
        if (($character['contract_id']??null)!=='IC-CS.combat-preparation.v1'
            || ($character['schema_version']??null)!==1 || ($character['builder_version']??null)!=='cs-readonly-1') {
            return ['status'=>'unsupported_source'];
        }
        if (($character['ready']??null)!==true) return ['status'=>'source_unavailable'];
        if (!array_key_exists('energy',$character)) return ['status'=>'maximum_absent'];
        $energy=$character['energy'];
        if (!is_array($energy) || !in_array($energy['contract_version']??null,self::VERSIONS,true)
            || ($energy['stat_key']??null)!=='ep') return ['status'=>'unsupported_maximum'];
        if (($energy['status']??null)==='not_configured') return ['status'=>'maximum_not_configured'];
        if (($energy['status']??null)!=='ready' || ($energy['blockers']??null)!==[]
            || !is_array($energy['base']??null) || !is_array($energy['modifiers']??null)) {
            return ['status'=>'maximum_unavailable'];
        }
        try {
            $maximum=AF_ACS_Numeric::integer($energy['ep_max']??null);
        } catch (DomainException) {
            return ['status'=>'maximum_unavailable'];
        }
        return ['status'=>'ready','maximum'=>$maximum,'source_policy'=>$energy['contract_version']];
    }
}
