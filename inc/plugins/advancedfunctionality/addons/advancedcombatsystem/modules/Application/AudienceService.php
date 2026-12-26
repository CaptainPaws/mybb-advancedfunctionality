<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/SessionService.php';
require_once __DIR__.'/../Infrastructure/EncounterRepository.php';
require_once __DIR__.'/../Domain/GameplayEvent.php';

/** One current server audience policy. No public DTO cache and no detection during reads. */
final class AF_ACS_AudienceService
{
    private array $rows,$subjects,$statuses,$permissions=[],$temporaryActors=[],$actors=[],$audiences=['actor'=>[],'control_group'=>[],'side'=>[],'encounter'=>[]];
    private bool $gm;private array $spatial;
    public function __construct(private AF_ACS_EncounterRepository $repo,private AF_ACS_SessionAccess $access,private string $sid,private string $eid)
    {
        $this->spatial=$repo->spatialProjection($sid,$eid);
        $view=(new AF_ACS_SessionService($repo,$access))->view($sid);$this->gm=$view['can_manage']||$view['can_audit'];
        $this->rows=$repo->awarenessProjection($sid,$eid);$this->subjects=$repo->perceptionSubjects($sid,$eid);$this->statuses=$repo->statusProjection($sid)['instances'];$this->audiences['encounter']=[$eid];
        $participationConfigured=isset(json_decode($repo->encounter($sid,$eid)['config_json'],true)['participation_policy']);
        foreach($repo->participants($eid,'0',201) as $m)if($m['participation']==='engaged'||$participationConfigured&&in_array($m['participation'],['surrendered','captured'],true)){
            $this->permissions[$m['entity_id']]=json_decode($m['visibility_json'],true,16,JSON_THROW_ON_ERROR)['scope']??null;
            if($m['participation']!=='engaged')continue;
            $control=$repo->controllerFor($sid,$m['entity_id'],$access->uid());
            if(!$control)continue;
            $actor=['entity_id'=>$m['entity_id'],'group_id'=>$m['control_group_id'],'side_id'=>$m['side_id'],'encounter_id'=>$eid];if(isset($control['control_overlay'])){if(($this->permissions[$m['entity_id']]??null)==='participants'&&AF_ACS_Awareness::known($this->rows,'entity',$m['entity_id'],AF_ACS_Awareness::audiences($actor))['level']==='identified'){$this->actors[$m['entity_id']]=$actor;$this->temporaryActors[$m['entity_id']]=true;$this->audiences['actor'][]=$m['entity_id'];}continue;}$this->actors[$m['entity_id']]=$actor;
            foreach(AF_ACS_Awareness::audiences($actor) as $kind=>$ids)$this->audiences[$kind]=array_values(array_unique([...$this->audiences[$kind],...$ids]));
        }
    }
    public function knowledge(string $kind,string $id,?string $actor=null):array
    {
        if($kind==='prepared_action'&&!isset($this->subjects['prepared_action:'.$id]))return ['level'=>'unknown','details'=>[],'version'=>0];
        if($this->gm||$kind==='prepared_action'&&$this->managesPrepared($id)||$kind==='entity'&&isset($this->actors[$id]))return ['level'=>'identified','details'=>[],'version'=>0];
        if($kind==='entity'&&($this->permissions[$id]??null)!=='participants')return ['level'=>'unknown','details'=>[],'version'=>0];
        $audiences=$actor!==null&&isset($this->temporaryActors[$actor])?['actor'=>[$actor],'encounter'=>[$this->eid]]:($actor!==null?(isset($this->actors[$actor])?AF_ACS_Awareness::audiences($this->actors[$actor]):[]):$this->audiences);
        return AF_ACS_Awareness::known($this->rows,$kind,$id,$audiences);
    }
    /** Combat delegation alone does not disclose somebody else's hidden commitment. */
    public function managesPrepared(string $id):bool
    {
        $s=$this->subjects['prepared_action:'.$id]??null;
        return $this->gm||$s!==null&&in_array($this->access->uid(),[$s['owner_uid'],$s['originating_uid']],true);
    }
    public function canTarget(string $id,?string $actor=null):bool
    {
        if($id===$actor&&($this->gm||isset($this->actors[$id])))return true;
        if($actor!==null&&$actor!==$id&&!AF_ACS_Spatial::disclosed($this->spatial,$actor,$this->gm))return false;
        if(!AF_ACS_Spatial::disclosed($this->spatial,$id,$this->gm))return false;
        $known=$this->knowledge('entity',$id,$actor);$base=$this->subjects['entity:'.$id]['perception']['stealth']??null;
        return AF_ACS_Awareness::targetable($known['level'],$base,$this->statuses,$id);
    }
    public function name(string $id,string $native):string
    {return $this->gm||isset($this->actors[$id])?$native:($this->knowledge('entity',$id)['details']['name']??'Участник');}
    public function notices():array
    {
        $out=[];foreach($this->subjects as $subject){if($subject['kind']==='entity'&&$subject['perception']===null&&!array_filter($this->rows,static fn($r)=>$r['subject_kind']==='entity'&&$r['subject_id']===$subject['id']))continue;$v=$this->knowledge($subject['kind'],$subject['id']);if($v['level']==='unknown')continue;
            $entry=['level'=>$v['level'],'details'=>$v['details']];if($v['level']==='identified')$entry+=['subject_kind'=>$subject['kind'],'subject_id'=>$subject['id']];
            if($this->gm)$entry+=['gm_only'=>true,'awareness'=>array_values(array_filter($this->rows,static fn($r)=>$r['subject_kind']===$subject['kind']&&$r['subject_id']===$subject['id']))];$out[]=$entry;
        }return $out;
    }
    /** Called only after the journal reader verifies event scope, integrity and native access. */
    public function gameplayEvent(array $record): ?array
    {
        if (($record['session_id'] ?? null) !== $this->sid || ($record['encounter_id'] ?? null) !== $this->eid) return null;
        return self::eventMetadata($record, $this->access->uid(), $this->gm, $this->audiences['control_group']);
    }

    /** Journal callers supply current permissions from their authorized session and native context. */
    public static function eventMetadata(array $record, string $uid, bool $gm, array $groupIds = []): ?array
    {
        return self::permits($record['audience'] ?? null, $record['audience_ids'] ?? [], $uid, $gm, $groupIds)
            ? AF_ACS_GameplayEvent::metadata($record) : null;
    }

    public function allows(AF_ACS_EventAudience $audience, array $ids): bool
    {
        return self::permits($audience->value,$ids,$this->access->uid(),$this->gm,$this->audiences['control_group']);
    }

    public static function permits(mixed $audience, mixed $ids, string $uid, bool $gm, array $groupIds = []): bool
    {
        return match ($audience) {
            AF_ACS_EventAudience::Public->value => true,
            AF_ACS_EventAudience::Personal->value => is_array($ids) && in_array($uid, $ids, true),
            AF_ACS_EventAudience::Group->value => is_array($ids) && (bool)array_intersect($ids, $groupIds),
            AF_ACS_EventAudience::Gm->value => $gm,
            default => false,
        };
    }

    /** The receipt proves commit. Outcome is separately projected through the live audience. */
    public static function publishedCheck(array $receipt,string $uid,bool $gm,?self $encounter=null): ?array
    {
        $check=$receipt['check']??null;
        if (!is_array($check)) return null;
        $audience=AF_ACS_EventAudience::tryFrom($check['audience']??'');
        $ids=$check['audience_ids']??[];
        $allowed=$audience===AF_ACS_EventAudience::Group?$encounter?->allows($audience,$ids)
            :self::permits($audience?->value,$ids,$uid,$gm);
        return $allowed?array_intersect_key($check,['degree'=>true,'outcome'=>true,'retry_operation_key'=>true]):null;
    }

    public static function turnlessReceipt(array $receipt,array $row,AF_ACS_EncounterRepository $repo,AF_ACS_SessionAccess $access): array
    {
        $uid=$access->uid();
        $gm=false;$audience=null;
        if ($row['session_id']!==null) {
            $session=$repo->session($row['session_id']);
            $gm=$session && AF_ACS_AuthorizationService::sessionGm($session,$repo->roles($row['session_id'],$uid),$uid);
            if (($receipt['check']['audience']??null)===AF_ACS_EventAudience::Group->value && $row['encounter_id']!==null) {
                $audience=new self($repo,$access,$row['session_id'],$row['encounter_id']);
            }
        } else {
            $topic=$access->thread($row['tid']);
            $gm=$access->canCreate() && is_moderator((int)$topic['fid'],'caneditposts',(int)$uid);
        }
        $check=self::publishedCheck($receipt,$uid,$gm,$audience);
        unset($receipt['owner_receipts'],$receipt['check']);
        if ($check!==null) $receipt['check']=$check;
        return $receipt;
    }

    /** Projection only: stored receipts/results and their verification hashes remain immutable. */
    public function receipt(array $receipt):array
    {
        unset($receipt['owner_receipts'], $receipt['owner_effects']);
        if($this->gm)return $receipt;
        if(isset($receipt['spawns'])){
            $visible=[];foreach($receipt['spawns'] as $spawn){$kind=$spawn['kind']==='spawn_object'?'object':'entity';if($this->knowledge($kind,$spawn['entity_id'])['level']!=='identified')continue;$visible[]=array_intersect_key($spawn,array_flip(['entity_id','kind','source_event_id','spawn_index','control_group_id']));}
            unset($receipt['spawns']);if($visible)$receipt['spawns']=$visible;
        }return $receipt;
    }
    public function stamp():string
    {return hash('sha256',serialize([$this->access->uid(),$this->eid,$this->gm,$this->audiences,$this->actors,$this->temporaryActors,$this->permissions,$this->rows,$this->statuses,$this->subjects]));}
}
