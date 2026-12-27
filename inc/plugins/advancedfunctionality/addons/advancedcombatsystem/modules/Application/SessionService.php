<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Infrastructure/SessionRepository.php';
require_once __DIR__.'/../Infrastructure/Adapters/SessionAccess.php';

final class AF_ACS_SessionService
{
    public function __construct(private AF_ACS_SessionRepository $repository, private AF_ACS_SessionAccess $access) {}
    public function view(string $id,bool $withObligations=false): array
    {
        $session=$this->repository->session(AF_ACS_Repository::integer($id));
        $this->authorize($session,false);$gm=$this->lifecycleGm($session);
        return ['session'=>$session,'members'=>$this->repository->members($id),'can_manage'=>$this->canManage($session),'can_audit'=>$gm,'can_register_characters'=>$session['status']==='active' && $gm,'can_request_close'=>$session['status']==='active'&&$gm,'can_close'=>$session['status']==='pending_close'&&$gm,'can_archive'=>$session['status']==='closed'&&$gm,'can_reopen'=>$session['status']==='closed'&&$gm,'outstanding_obligations'=>$withObligations&&$gm?$this->repository->obligations($id):null,'can_register_own'=>$session['status']==='active' && (bool)array_intersect(array_column($this->repository->roles($id,$this->access->uid()),'role'),['owner','gm','assistant_gm','player'])];
    }
    public const PLAYING_ROLES = ['owner','gm','assistant_gm','player'];

    /** Minimal public profile and the active roles, scoped to the authorized session. */
    public function memberProfile(string $sid,string $uid): ?array
    {
        $session=$this->repository->session(AF_ACS_Repository::integer($sid));
        $this->authorize($session,false);
        $uid=AF_ACS_Repository::integer($uid,'4294967295');
        return $this->publicMember($uid,array_column($this->repository->roles($sid,$uid),'role'),
            $session,$this->canManage($session),$this->canManagePrivilegedRoles($session));
    }

    public function listedMemberProfiles(array $view): array
    {
        $roles=[];
        $now=time();
        foreach ($view['members'] as $row) {
            if ($row['expires_at']===null || (int)$row['expires_at']>$now) $roles[$row['uid']][]=$row['role'];
        }
        $profiles=[];
        $privileged=$this->canManagePrivilegedRoles($view['session']);
        foreach ($roles as $uid=>$active) {
            $profile=$this->publicMember((string)$uid,$active,$view['session'],$view['can_manage'],$privileged);
            if ($profile!==null) $profiles[]=$profile;
        }
        return $profiles;
    }

    private function canManagePrivilegedRoles(array $session): bool
    {
        $actor=$this->access->uid();
        return $this->access->administrator() || (string)$session['owner_uid']===$actor
            && in_array('owner',array_column($this->repository->roles((string)$session['id'],$actor),'role'),true);
    }

    private function publicMember(string $uid,array $roles,array $session,bool $canManage,bool $privileged): ?array
    {
        $user=get_user((int)$uid);
        if (!$user) return null;
        $editable=$canManage && $uid!==(string)$session['owner_uid']
            && ($privileged || !array_intersect($roles,['gm','assistant_gm']));
        return ['uid'=>$uid,'username'=>$user['username'],'roles'=>$roles,'editable'=>$editable,'privileged'=>$privileged];
    }

    public function searchMembers(string $sid,string $query): array
    {
        $session=$this->repository->session(AF_ACS_Repository::integer($sid));
        $this->authorize($session,true);
        $query=ltrim(trim($query),'#');
        if ($query==='' || mb_strlen($query)>80 || !mb_check_encoding($query,'UTF-8')) return [];
        $results=[];
        $privileged=$this->canManagePrivilegedRoles($session);
        foreach ($this->repository->memberSearch($query) as $uid) {
            try {
                $this->access->thread((string)$session['tid'],(string)$uid);
            } catch (RuntimeException $error) {
                if ($error->getMessage()!=='ACS_THREAD_UNAVAILABLE') throw $error;
                continue;
            }
            $profile=$this->publicMember((string)$uid,array_column($this->repository->roles($sid,(string)$uid),'role'),$session,true,$privileged);
            if ($profile!==null) $results[]=$profile;
        }
        return $results;
    }

    private function lifecycleGm(array $session): bool
    {
        return AF_ACS_AuthorizationService::sessionGm($session,$this->repository->roles($session['id'],$this->access->uid()),$this->access->uid());
    }
    private function canManage(array $session,bool $lifecycle=false): bool
    {
        if(!$lifecycle && $session['status']!=='active')return false;
        if($this->access->administrator())return true;
        $roles=array_column($this->repository->roles((string)$session['id'],$this->access->uid()),'role');
        return in_array('gm',$roles,true) || (in_array('owner',$roles,true) && (string)$session['owner_uid']===$this->access->uid());
    }
    private function authorize(?array $session, bool $manage,bool $lifecycle=false): array
    {
        if(!$session)throw new RuntimeException('ACS_SESSION_UNAVAILABLE');
        $thread=$this->access->thread((string)$session['tid']);
        $roles=$this->repository->roles((string)$session['id'],$this->access->uid());
        if(!$this->access->administrator() && (!$roles || ($manage && !$this->canManage($session,$lifecycle))))throw new RuntimeException('ACS_SESSION_UNAVAILABLE');
        return $thread;
    }
    public function list(string $after='0',?string $tid=null): array
    {
        $uid=$this->access->uid();$rows=$this->repository->candidates($uid,$this->access->administrator(),$after,$tid);$visible=[];
        foreach($rows as $row) {
            try {$thread=$this->authorize($row,false);$visible[]=['session'=>$row,'subject'=>(string)$thread['subject']];}
            catch(RuntimeException $error) {if(!in_array($error->getMessage(),['ACS_SESSION_UNAVAILABLE','ACS_THREAD_UNAVAILABLE'],true))throw $error;}
        }
        return ['items'=>$visible,'next_after'=>count($rows)===100?(string)end($rows)['id']:null];
    }
    /** No actor_uid, global permission, owner role or config accepted from client. */
    public function command(string $operation,array $input,bool $firstForTopic=false,?string &$phase=null): array
    {
        $lifecycle=in_array($operation,['request_close','close','reopen','reopen_session','archive'],true);
        if ($phase!==null) $phase=$lifecycle?'lifecycle_input':'role_input';
        $this->access->csrf();$actor=$this->access->uid();
        if($operation==='reopen_session')$operation='reopen'; // A1.40 public command; one canonical receipt/event identity.
        if(!in_array($operation,['create','set_role','remove_member','transfer_owner','request_close','close','reopen','archive'],true))throw new RuntimeException('ACS_SESSION_TRANSITION_BLOCKED');
        $key=(string)($input['operation_key']??'');if(!preg_match('/\A[a-z0-9][a-z0-9_.-]{15,95}\z/D',$key))throw new RuntimeException('ACS_OPERATION_KEY_REQUIRED');
        $reason=trim((string)($input['reason']??''));if($reason==='' || mb_strlen($reason)>1000)throw new RuntimeException('ACS_REASON_REQUIRED');
        $request=['schema_version'=>1,'actor_uid'=>$actor,'reason'=>$reason];
        if($operation==='create') {
            $request['tid']=AF_ACS_Repository::integer($input['tid']??null,'4294967295');
            $request['owner_uid']=AF_ACS_Repository::integer($input['owner_uid']??$actor,'4294967295');
            $runtime = $input[AF_ACS_GameplayPolicy::RUNTIME_FIELD] ?? '';
            if ($runtime !== '') {
                if ($runtime !== AF_ACS_GameplayPolicy::CLASSIC_PETS || !AF_ACS_GameplayPolicy::classicPetsAvailable()) {
                    throw new RuntimeException('ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE');
                }
                $request[AF_ACS_GameplayPolicy::RUNTIME_FIELD] = $runtime;
            }
        } else {
            $request['session_id']=AF_ACS_Repository::integer($input['session_id']??null);
            $request['expected_version']=AF_ACS_Repository::integer($input['expected_version']??null,'18446744073709551614');
            if (!in_array($operation,['request_close','close','reopen','archive'],true)) $request['uid']=AF_ACS_Repository::integer($input['uid']??null,'4294967295');
            if($operation==='set_role') {
                $role=AF_ACS_Role::tryFrom((string)($input['role']??''));
                if(!$role || $role===AF_ACS_Role::Owner)throw new RuntimeException('ACS_ROLE_INVALID');$request['role']=$role->value;
            }
        }
        if ($phase!==null) $phase=$lifecycle?'lifecycle_transaction':'role_transaction';
        return $this->repository->command('session:'.$actor.':'.$key,'session.'.$operation,$request,
            function(?array $session) use($operation,$request,$actor) {
                if($operation==='create') {
                    if(!$this->access->canCreate() || ($request['owner_uid']!==$actor && !$this->access->administrator()))throw new RuntimeException('ACS_CREATE_DENIED');
                    $this->access->thread($request['tid']);$this->access->user($request['owner_uid']);$this->access->thread($request['tid'],$request['owner_uid']);
                    if($session)$this->authorize($session,false);
                } else {
                    $this->authorize($session,true,in_array($operation,['request_close','close','reopen','archive'],true));
                    if(in_array($operation,['request_close','close','reopen','archive'],true)&&!$this->lifecycleGm($session))throw new RuntimeException('ACS_SESSION_UNAVAILABLE');
                    if(!in_array($operation,['request_close','close','reopen','archive'],true) && $session['status']!=='active')throw new RuntimeException('ACS_SESSION_TRANSITION_BLOCKED');
                    if($operation==='transfer_owner')(new AF_ACS_AuthorizationService)->requirePermission('session.owner.transfer',(string)$session['id']);
                }
            },
            function(?array $session) use($operation,$request,$firstForTopic,&$phase) {
                if ($operation === 'create') {
                    if ($firstForTopic && $this->repository->hasTopicSession($request['tid'])) {
                        throw new RuntimeException('ACS_ATF_SESSION_EXISTS');
                    }
                    $config = $this->access->defaults() + array_intersect_key($request, [AF_ACS_GameplayPolicy::RUNTIME_FIELD=>true]);
                    return $this->repository->insertSession($request['tid'],$request['owner_uid'],$config);
                }
                if (in_array($operation,['request_close','close','reopen','archive'],true)) return $this->repository->lifecycle($session,$operation,$phase);
                $id=(string)$session['id'];$uid=$request['uid'];
                if ($phase!==null) $phase='role_user';
                $this->access->user($uid);
                if($operation==='transfer_owner') {
                    if($uid===(string)$session['owner_uid'])throw new RuntimeException('ACS_OWNER_UNCHANGED');
                    $this->access->thread((string)$session['tid'],$uid);
                    $this->repository->assign($id,(string)$session['owner_uid'],'gm');$this->repository->assign($id,$uid,'owner');$this->repository->owner($id,$uid);
                } else {
                    if($uid===(string)$session['owner_uid'])throw new RuntimeException('ACS_OWNER_PROTECTED');
                    // Only owner/admin can promote or remove other masters. GM manages players/observers.
                    $actorRoles=array_column($this->repository->roles($id,$this->access->uid()),'role');
                    $targetRoles=array_column($this->repository->roles($id,$uid),'role');
                    if(!$this->access->administrator() && !in_array('owner',$actorRoles,true) && (array_intersect($targetRoles,['gm','assistant_gm']) || in_array($request['role']??'', ['gm','assistant_gm'],true)))throw new RuntimeException('ACS_ROLE_ESCALATION_DENIED');
                    if($operation==='remove_member')$this->repository->remove($id,$uid);
                    else {
                        if ($phase!==null) $phase='role_topic_access';
                        $this->access->thread((string)$session['tid'],$uid);
                        if ($phase!==null) $phase='role_assign';
                        $this->repository->assign($id,$uid,$request['role']);
                    }
                }
                return $session;
            },phase:$phase);
    }
}
