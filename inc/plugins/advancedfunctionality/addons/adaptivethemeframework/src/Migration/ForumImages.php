<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Application\PolicyEditor;
use ATF\Assets\Catalog;
use ATF\Assets\Compatibility;
use ATF\Assets\Media;
use ATF\Infrastructure\FamilyStore;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Assets/Compatibility.php';
require_once dirname(__DIR__).'/Assets/Media.php';
require_once dirname(__DIR__).'/Application/PolicyEditor.php';

/** Import a copy through the normal media worker, retaining the original MyBB field. */
final class ForumImages
{
    public static function assign(object $db,object $request,string $diagnostic): array
    {
        if (!check_admin_permissions(['module'=>'forum','action'=>'management'],false)) {
            throw new DomainException('atf.policy_target');
        }
        $source = $request->get_input('source');
        $revision = $request->get_input('revision',\MyBB::INPUT_INT);
        $version = $request->get_input('expectedVersion',\MyBB::INPUT_INT);
        $target = $request->get_input('policyTarget');
        if (!preg_match('/^forum:([1-9][0-9]{0,9})$/D',$target,$match)) throw new DomainException('atf.policy_target');
        $fid = (int)$match[1];
        $record = af_atf_forum_legacy_record($fid);
        if (!$record) throw new DomainException('atf.policy_target');
        $store = new FamilyStore($db);
        $family = $store->inspect($source,$revision,$version);
        $actor = (int)$request->user['uid'];
        $input = PolicyEditor::input($request);
        $input['reset'] = false;
        $input['copy'] = '';
        $old = (array)($family['config']->defaults->forumVisual->$target ?? []);
        // Replace only migrated fields. Empty legacy values for intensity inherit from the family.
        $input['values'] = array_filter($record['effects'], 'is_int')
            + array_diff_key($old, $record['effects'] + ['background'=>true]);
        unset($input['animationRevision']);
        if ($record['cleared'] || !$record['enabled']) {
            $input['values']['background'] = 'none';
        } elseif ($record['image'] !== '') {
            $path = af_atf_background_file($record['image']);
            if ($path === null) throw new DomainException('atf.missing_background');
            if (strtolower(pathinfo($path,PATHINFO_EXTENSION)) === 'gif') {
                throw new DomainException('atf.migration_animated_gif');
            }
            $digest = hash_file('sha256',$path);
            if (!$digest) throw new DomainException('atf.missing_background');
            $job = Media::configured($db)->migrateBackground($record['image'],$digest);
            $id = (int)$job['mediaId'];
            $operation = (int)$job['operationId'];
            $p = TABLE_PREFIX.'af_atf_';
            $row = $db->fetch_array($db->write_query("SELECT m.state,m.derivative,o.state job_state
                FROM {$p}media m JOIN {$p}operations o ON o.target=m.id AND o.actor=m.actor
                WHERE m.id={$id} AND m.actor={$actor} AND o.id={$operation}"));
            if (!$row || in_array($row['job_state'],['failed','cancelled'],true)) throw new DomainException('atf.migration_media_failed');
            if ($row['job_state'] !== 'done') return ['pending'=>true,'operationId'=>$operation];
            $derivative = json_decode($row['derivative'] ?? '{}',true,32,JSON_THROW_ON_ERROR);
            if (!empty($derivative['plan']['cropWidth'])) throw new DomainException('atf.migration_crop_conflict');
            $catalog = new Catalog($db);
            $key = 'forum-'.$fid.'-'.substr($digest,0,20);
            $name = \ATF\Families\VisualPolicy::forumTargets()[$target]['name'];
            $asset = $catalog->seedLegacy('background',$key,[
                'schemaVersion'=>1,'name'=>mb_substr($name,0,120),'license'=>'legacy-review-required',
                'author'=>'MyBB','source'=>'MyBB forum appearance','description'=>'','tags'=>[],'dependencies'=>[],
                'legacyKey'=>$key,'sourceDigest'=>hash('sha256',$fid.':'.$digest),
            ],[$id,$actor]);
            $familyId = (int)$family['familyId'];
            $matrix = new Compatibility($catalog);
            $review = $matrix->matrix($familyId,true,[$asset])[$asset] ?? [];
            if (!$review) {
                $catalog->prepareCompatibility($familyId,$asset,$actor);
                $review = $matrix->matrix($familyId,true,[$asset])[$asset] ?? [];
            }
            if (($review['artistic'] ?? '') !== 'compatible' || empty($review['enabled'])) {
                $catalog->review($familyId,$asset,(int)$review['editVersion'],'compatible','MyBB forum appearance',
                    $actor,$diagnostic,null,true);
            }
            $input['values']['background'] = (object)['resourceRevisionId'=>$asset];
        }
        if ($old == $input['values']) return ['pending'=>false,'editVersion'=>$version];
        $saved = $store->save('families.policy','','',$source,$revision,$version,$actor,$diagnostic,'','',$input);
        return ['pending'=>false,'editVersion'=>$saved['editVersion']];
    }
}
