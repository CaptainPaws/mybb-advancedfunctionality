<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../Application/CheckExecutionService.php';
require_once __DIR__.'/../Application/OutsideCheckService.php';

/** Turnless result handling inside the existing Stage 4 Writer and journal transaction. */
trait AF_ACS_NoncombatCommitPersistence
{
    private function outsidePublicationModerator(string $tid): bool
    {
        $topic=$this->access->thread($tid);
        return $this->access->canCreate() && is_moderator((int)$topic['fid'],'caneditposts',(int)$this->access->uid());
    }

    private function turnlessSeal(array $row): array
    {
        $snapshot=json_decode($row['sealed_json'],true,64,JSON_THROW_ON_ERROR);
        $request=json_decode($row['request_json'],true,32,JSON_THROW_ON_ERROR);
        $draft=$this->preparation->draft($row['draft_id'],$row['author_uid']);
        if (!hash_equals($row['request_hash'],hash('sha256',$row['request_json'])) || !$draft
            || ($request['submission_id']??null)!==$row['submission_id'] || ($request['draft_id']??null)!==$draft['id']
            || ($request['author_uid']??null)!==$row['author_uid']
            || ($request['confirmation_hash']??null)!==$draft['confirmation_hash']
            || $draft['status']!=='publishing' || $draft['pid']!==null || $draft['turn_id']!==null
            || (string)((int)$snapshot['draft_version']+1)!==$draft['draft_version']
            || $draft['session_id']!==$row['session_id'] || $draft['encounter_id']!==$row['encounter_id']
            || $draft['publication_context']['tid']!==$row['tid']
            || $snapshot['dependency_json']!==$draft['dependency_json'] || $snapshot['mechanics_json']!==$draft['mechanics_json']
            || $snapshot['prose']!==$draft['prose'] || $snapshot['confirmation_hash']!==$draft['confirmation_hash']) {
            throw new RuntimeException('ACS_COMBAT_FROZEN_INVALID');
        }
        $seal=$this->preparation->noncombatPublicationSeal($draft);
        if ($snapshot['seals']!==[$seal]) throw new RuntimeException('ACS_COMBAT_FROZEN_INVALID');
        return [$seal,$draft];
    }

    private function evaluateTurnless(array $row,array $seal,bool $apply): array
    {
        if ($row['session_id']===null) {
            $operations=new AF_ACS_OperationStore($this->connection);
            return (new AF_ACS_OutsideCheckService($operations,$this->preparation,$this->access))->publication($row,$seal,$apply);
        }
        return $this->preparation->withPublicationCheck($row,fn(array $session)=>
            (new AF_ACS_CheckExecutionService($this->preparation,$this->access))->publication($session,$row,$seal,$apply));
    }

    private function validateTurnlessPublication(array $row): array
    {
        return $this->transactions->run(function () use ($row): array {
            $this->writable();
            if ($this->submissions->submission($row['submission_id'])!==$row) throw new RuntimeException('ACS_VERSION_CONFLICT');
            [$seal,$draft]=$this->turnlessSeal($row);
            $this->evaluateTurnless($row,$seal,false);
            return json_decode($draft['dependency_json'],true,64,JSON_THROW_ON_ERROR)['seal']+['confirmation_hash'=>$draft['confirmation_hash']];
        });
    }

    private function commitTurnlessPublication(array $row,array $topic): array
    {
        return $this->transactions->run(function () use ($row,$topic): array {
            $this->writable();
            if ($row['session_id']!==null) $this->lockSession($row['session_id']);
            $current=$this->submissions->submission($row['submission_id']);
            if ($old=$this->terminal($current)) return $old;
            if ($current!==$row) throw new RuntimeException('ACS_VERSION_CONFLICT');
            [$seal,$draft]=$this->turnlessSeal($row);
            $fid=$draft['publication_context']['fid'];
            $identity=json_decode($row['evidence_json'],true,32,JSON_THROW_ON_ERROR);
            $post=$this->sql('SELECT p.uid,p.tid,p.fid,p.visible,p.message,t.fid AS thread_fid,t.closed,t.visible AS thread_visible,f.open AS forum_open,f.type AS forum_type'
                .' FROM `'.$this->prefix.'posts` p JOIN `'.$this->prefix.'threads` t ON t.tid=p.tid JOIN `'.$this->prefix.'forums` f ON f.fid=t.fid'
                .' WHERE p.pid=? FOR UPDATE',[$row['pid']])['rows'][0]??null;
            if (!$post || ($identity['fid']??null)!==$fid || (string)$topic['fid']!==$fid
                || (string)$post['uid']!==$row['author_uid'] || (string)$post['tid']!==$row['tid']
                || (string)$post['fid']!==$fid || (string)$post['thread_fid']!==$fid
                || (string)$post['visible']!=='1' || (string)$post['thread_visible']!=='1'
                || (string)$post['closed']!==(string)($topic['closed']??'0') || (string)$post['forum_open']!=='1' || $post['forum_type']!=='f'
                || self::publicationProse($post['message'])!==self::publicationProse($draft['prose'])) {
                throw new RuntimeException('ACS_COMBAT_POST_INVALID');
            }
            $row=$this->phase($row,'committing',['schema_version'=>1,'pid'=>$row['pid'],'fid'=>$fid]);
            $resolved=$this->evaluateTurnless($row,$seal,true);
            return $this->finishTurnlessPublication($row,$fid,$seal,$resolved);
        });
    }

    private static function publicationProse(string $prose): string
    {
        return trim(str_replace(["\r\n","\r"],"\n",$prose));
    }

    private function finishTurnlessPublication(array $row,string $fid,array $seal,array $resolved): array
    {
        $now=time();$id=$row['submission_id'];$operation='publication:'.$id.':check';
        $check=$resolved['_check_evidence'];
        $audience=$resolved['_command_result'];
        $intent=$check['intent'];
        $event=null;
        if ($row['session_id']!==null) {
            $event=$this->sql('INSERT INTO '.$this->table('events')
                .' (session_id,session_sequence,encounter_id,event_sequence,operation_key,event_type,actor_uid,engine_version,submission_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$row['session_id'],$resolved['next_sequence'],$row['encounter_id'],$audience['encounter_sequence']??null,
                    $operation,'check.published',$row['author_uid'],AF_ACS_Resolver::VERSION,$id,$now])['id'];
        }
        $gameplay=(new AF_ACS_GameplayEvent($event??$operation,AF_ACS_GameplayEventKind::Check,$operation,$row['session_id'],$row['encounter_id'],
            $row['session_id']===null?$row['tid']:null,$row['author_uid'],$row['session_id']===null?[]:array_values(array_unique([$intent['entity_id'],...$intent['targets']])),
            $intent['gameplay_pin'][AF_ACS_GameplayPolicy::FIELD],$intent['state_revision'],$check,$check['owner_receipts'],
            AF_ACS_EventAudience::from($audience['audience']),$now,intentId:$intent['intent_id'],
            executorId:$row['session_id']===null?null:$intent['entity_id'],definition:new AF_ACS_ActionDefinitionRef(...$intent['definition']),
            audienceIds:$audience['audience_ids'],rulesRevision:$intent['gameplay_pin']['rules_revision']??null))->record();
        $result=self::json(['schema_version'=>1,'publication_kind'=>'noncombat','gameplay_event'=>$gameplay,
            'submission_id'=>$id,'pid'=>$row['pid'],'seal_id'=>$seal['id']]);
        $hash=hash('sha256',$result);
        if ($event!==null) {
            $visibility=self::json(['schema_version'=>1,'scope'=>'session_management']);
            $this->sql('INSERT INTO '.$this->table('event_details')
                .' (event_id,schema_version,numeric_policy,payload_json,visibility_json,content_hash) VALUES (?,1,?,?,?,?)',
                [$event,AF_ACS_Numeric::POLICY,$result,$visibility,hash('sha256',$result."\n".$visibility)]);
            if ($this->sql('UPDATE '.$this->table('sessions').' SET session_version=session_version+1,next_sequence=next_sequence+1,updated_at=? WHERE id=? AND session_version=?',
                [$now,$row['session_id'],$resolved['session_version']])['affected']!==1) throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        $link=$this->sql('INSERT INTO '.$this->table('post_links')
            .' (submission_id,session_id,encounter_id,turn_id,pid,tid,fid,author_uid,created_at) VALUES (?,?,?,NULL,?,?,?,?,?)',
            [$id,$row['session_id'],$row['encounter_id'],$row['pid'],$row['tid'],$fid,$row['author_uid'],$now])['id'];
        $this->sql('INSERT INTO '.$this->table('combat_results')
            .' (submission_id,turn_id,event_id,engine_version,result_hash,payload_json,created_at) VALUES (?,NULL,?,?,?,?,?)',
            [$id,$event,AF_ACS_Resolver::VERSION,$hash,$result,$now]);
        if ($this->sql('UPDATE '.$this->table('drafts')." SET status='published',pid=?,draft_version=draft_version+1,updated_at=? WHERE id=? AND status='publishing'",
            [$row['pid'],$now,$row['draft_id']])['affected']!==1
            || $this->sql('UPDATE '.$this->table('sealed_actions')." SET status='published' WHERE id=? AND draft_id=? AND status='sealed'",
                [$seal['id'],$row['draft_id']])['affected']!==1) throw new RuntimeException('ACS_COMBAT_FROZEN_INVALID');
        $row=$this->phase($row,'committed',['schema_version'=>1,'pid'=>$row['pid'],'event_id'=>$event,'result_hash'=>$hash]);
        $receipt=['schema_version'=>1,'publication_kind'=>'noncombat','status'=>'COMMITTED','submission_id'=>$id,'turn_id'=>null,
            'session_id'=>$row['session_id'],'pid'=>$row['pid'],'fid'=>$fid,'post_link_id'=>$link,'event_id'=>$event,
            'state_version'=>$row['state_version'],'result_hash'=>$hash,'owner_receipts'=>$check['owner_receipts'],
            'check'=>['audience'=>$audience['audience'],'audience_ids'=>$audience['audience_ids'],'degree'=>$check['degree'],'outcome'=>$check['outcome'],'retry_operation_key'=>$row['session_id']===null?$operation:null]];
        $json=self::json($receipt);
        $this->sql('INSERT INTO '.$this->table('combat_receipts')
            .' (submission_id,turn_id,pid,request_hash,sealed_hash,receipt_hash,receipt_json,created_at) VALUES (?,NULL,?,?,?,?,?,?)',
            [$id,$row['pid'],$row['request_hash'],hash('sha256',$row['sealed_json']),hash('sha256',$json),$json,$now]);
        $this->sql('UPDATE '.$this->table('submissions').' SET result_json=? WHERE submission_id=?',[$json,$id]);
        $this->operation($row,$operation,'check.published',['submission_id'=>$id,'request_hash'=>$row['request_hash']],
            $receipt+['gameplay_event'=>$gameplay]+array_intersect_key($audience,['audience'=>true,'audience_ids'=>true,'degree'=>true,'succeeded'=>true,'encounter_id'=>true]));
        return $receipt;
    }
}
