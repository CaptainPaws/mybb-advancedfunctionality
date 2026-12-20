<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\Catalog;
use ATF\Assets\HeaderAppearance;
use ATF\Tokens\Resolver;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Tokens/Resolver.php';

require_once __DIR__.'/StudioText.php';

final class AssetManager
{
    private const TYPES = ['palette'=>'palette', 'background'=>'background', 'header'=>'header'];

    public static function save(object $db, object $request): array
    {
        $catalog = new Catalog($db);
        $action = $request->get_input('studio_action');
        if ($action === 'collection.add') {
            $collection = $request->get_input('collectionId', \MyBB::INPUT_INT);
            $catalog->collect($collection, $request->get_input('resourceId', \MyBB::INPUT_INT));
            return ['collectionId'=>$collection];
        }
        $type = $request->get_input('type');
        if ($action !== 'collection.create' && !isset(self::TYPES[$type])) throw new DomainException('atf.resource_role');
        if ($action === 'asset.create' || $action === 'collection.create') {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            if ($action === 'collection.create') {
                return ['collectionId'=>$catalog->collection($uuid, $request->get_input('name'))];
            }
            return ['resourceId'=>$catalog->create($uuid, $request->get_input('slug'), $type, 'adaptivethemeframework')];
        }
        $id = $request->get_input('resourceId', \MyBB::INPUT_INT);
        $version = $request->get_input('resourceVersion', \MyBB::INPUT_INT);
        $p = TABLE_PREFIX;
        $row = $db->fetch_array($db->write_query("SELECT type FROM {$p}af_atf_resources WHERE id={$id}"));
        if (!$row || $row['type'] !== $type) throw new DomainException('atf.resource_role');
        $passport = ['schemaVersion'=>1, 'description'=>$request->get_input('description'), 'tags'=>[], 'dependencies'=>[]];
        foreach (['name','author','license','source'] as $key) $passport[$key] = $request->get_input('asset_'.$key);
        if ($type === 'background') {
            if (!defined('ATF_MEDIA_ENABLED') || ATF_MEDIA_ENABLED !== true) throw new DomainException('atf.media_disabled');
            $revision = $catalog->admitMedia($id, $version, $request->get_input('mediaId', \MyBB::INPUT_INT),
                (int)$request->user['uid'], $passport);
        } else {
            if ($type === 'header') {
                $live = HeaderAppearance::published();
                $passport['afnRevision'] = $live['revision'] ?? '';
                HeaderAppearance::project($live, $passport['afnRevision']);
            } else {
                foreach (Resolver::core() as $key=>$rule) {
                    if (in_array('palette', $rule['scopes'], true)) {
                        $passport['colors'][$key] = $request->get_input(str_replace('.', '_', $key));
                    }
                }
                require_once dirname(__DIR__).'/Assets/Compatibility.php';
                \ATF\Assets\Compatibility::palette($passport['colors'], [], 0);
            }
            $revision = $catalog->append($id, $version, $passport);
        }
        return ['resourceId'=>$id,'revisionId'=>$revision];
    }

    public static function render(object $db, object $request, int $family, string $form): void
    {
        $t = [StudioText::class, 'label'];
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">';
        $p = TABLE_PREFIX;
        $actor = (int)$request->user['uid'];
        echo '<details><summary>'.$t('asset_catalog').'</summary>'.$form.'>'.$token.'
            <label>'.$t('asset_id').' <input name="slug" required></label><select name="type" aria-label="'.$t('asset_type').'">';
        foreach (self::TYPES as $type=>$label) echo '<option value="'.$type.'">'.$t('asset_'.$label).'</option>';
        echo '</select><button name="studio_action" value="asset.create">'.$t('asset_create').'</button></form>';
        if (defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true) {
            echo $form.' enctype="multipart/form-data">'.$token.'
                <input type="file" name="media" required accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml">
                <details><summary>'.$t('asset_cropping').'</summary>
                <p>'.$t('asset_crop_help').'</p>
                <label>'.$t('asset_width').' <input name="cropWidth" type="number" min="0" max="4096" value="0" required></label>
                <label>'.$t('asset_height').' <input name="cropHeight" type="number" min="0" max="4096" value="0" required></label>
                <label>X <input name="focusX" type="number" min="0" max="100" value="50" required></label>
                <label>Y <input name="focusY" type="number" min="0" max="100" value="50" required></label>
                <label>'.$t('asset_quality').' <input name="quality" type="number" min="30" max="100" value="88" required></label></details>
                <button name="studio_action" value="media.submit">'.$t('asset_quarantine').'</button></form>';
        } else {
            echo '<p>'.$t('asset_disabled').'</p>';
        }
        $jobs = $db->write_query("SELECT id,target,state,diagnostic_id FROM {$p}af_atf_operations
            WHERE actor={$actor} AND kind IN ('raster','svg_inspect') ORDER BY id DESC LIMIT 20", true);
        while ($jobs && ($job = $db->fetch_array($jobs))) {
            echo '<p>'.$t('asset_upload_number').(int)$job['target'].' · '.$t('asset_operation').(int)$job['id'].' · '.UI::e(StudioText::state($job['state']))
                .' · '.UI::e($job['diagnostic_id']).'</p>';
        }
        $svg = $db->write_query("SELECT id,state FROM {$p}af_atf_media WHERE actor={$actor}
            AND mime='image/svg+xml' ORDER BY id DESC LIMIT 30", true);
        while ($svg && ($row = $db->fetch_array($svg))) {
            $id = (int)$row['id'];
            if ($row['state'] === 'review') {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_media', ['mediaId'=>$id]), 'SVG #'.$id);
            } elseif (in_array($row['state'], ['isolated','quarantined'], true)) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$id.'">
                    <button name="studio_action" value="media.reprocess_svg">'.$t('asset_recheck').$id.'</button></form>';
            }
        }
        $media = $db->write_query("SELECT id FROM {$p}af_atf_media WHERE actor={$actor} AND state='review'
            AND mime<>'image/svg+xml' ORDER BY id DESC LIMIT 50", true);
        $options = '';
        while ($media && ($row = $db->fetch_array($media))) {
            $id = (int)$row['id'];
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_media', ['mediaId'=>$id]), $t('asset_image').$id);
            $options .= '<option value="'.$id.'">#'.$id.'</option>';
        }
        echo '<details><summary>'.$t('asset_collections').'</summary>'.$form.'>'.$token.'
            <label>'.$t('asset_name').' <input name="name" required maxlength="191"></label>
            <button name="studio_action" value="collection.create">'.$t('asset_collection_create').'</button></form>';
        $collections = $db->write_query("SELECT c.id,c.name,COUNT(i.resource_id) AS members
            FROM {$p}af_atf_collections c LEFT JOIN {$p}af_atf_collection_items i ON i.collection_id=c.id
            GROUP BY c.id,c.name ORDER BY c.id DESC LIMIT 100", true);
        $choices = '';
        $filter = max(0, $request->get_input('collectionId', \MyBB::INPUT_INT));
        $params = ['snapshot'=>$request->get_input('snapshot', \MyBB::INPUT_INT)];
        echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params), $t('asset_all'));
        while ($collections && ($collection = $db->fetch_array($collections))) {
            $id = (int)$collection['id'];
            $choices .= '<option value="'.$id.'">'.UI::e($collection['name']).'</option>';
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['collectionId'=>$id]),
                $collection['name'].' ('.$collection['members'].')');
        }
        echo '</details>';
        $scope = $filter ? " AND EXISTS (SELECT 1 FROM {$p}af_atf_collection_items ci
            WHERE ci.resource_id=r.id AND ci.collection_id={$filter})" : '';
        $resources = $db->write_query("SELECT r.id,r.slug,r.type,r.origin,MAX(v.revision_no) AS version
            FROM {$p}af_atf_resources r LEFT JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
            WHERE r.state NOT IN ('archived','quarantined') AND r.type IN ('palette','background','header')
            {$scope} GROUP BY r.id,r.slug,r.type,r.origin ORDER BY r.id DESC LIMIT 100", true);
        while ($resources && ($row = $db->fetch_array($resources))) {
            if ($choices !== '') {
                echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.(int)$row['id'].'">
                    <label>'.UI::e($row['slug']).' <select name="collectionId">'.$choices.'</select></label>
                    <button name="studio_action" value="collection.add">'.$t('asset_collect').'</button></form>';
            }
            if ($row['origin'] === 'system') continue;
            $type = $row['type'];
            if ($type === 'background' && (!defined('ATF_MEDIA_ENABLED') || ATF_MEDIA_ENABLED !== true)) continue;
            echo '<details><summary>'.$t('asset_'.self::TYPES[$type]).' · '.UI::e($row['slug']).'</summary>'.$form.'>'.$token.'
                <input type="hidden" name="resourceId" value="'.(int)$row['id'].'">
                <input type="hidden" name="resourceVersion" value="'.(int)$row['version'].'">
                <input type="hidden" name="type" value="'.$type.'">';
            foreach (['name','author','license','source'] as $key) {
                echo '<label>'.$t('asset_'.$key).' <input name="asset_'.$key.'" maxlength="191" required></label> ';
            }
            if ($type === 'palette') {
                foreach (Resolver::core() as $key=>$rule) {
                    if (!in_array('palette', $rule['scopes'], true)) continue;
                    echo '<label>'.$key.' <input type="color" name="'.str_replace('.', '_', $key).'" value="'.$rule['default'].'"></label>';
                }
            } elseif ($type === 'background') {
                echo '<label>'.$t('asset_upload').' <select name="mediaId" required>'.$options.'</select></label>';
            } else echo '<p>'.$t('asset_pinned').'</p>';
            echo '<button name="studio_action" value="asset.append">'.$t('asset_append').'</button></form></details>';
        }
        $rows = $db->write_query("SELECT v.id,r.slug,r.type,c.technical,c.reason,c.overrides,c.artistic,c.edit_version FROM {$p}af_atf_resource_revisions v
            JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_compatibility c ON c.resource_revision_id=v.id AND c.family_id={$family}
            WHERE r.type IN ('palette','background','header') AND v.status IN ('draft','validated','available')
            {$scope} ORDER BY v.id DESC LIMIT 100", true);
        while ($rows && ($row = $db->fetch_array($rows))) {
            $revision = (int)$row['id'];
            if ($request->get_input('impact', \MyBB::INPUT_INT) === $revision) {
                $impact = (new Catalog($db))->impact($revision);
                echo '<p>'.$t('asset_revision').$revision.' · '.UI::e(StudioText::state($impact['status'])).' · '.$t('asset_dependents').' '.(int)$impact['dependents']
                    .' · '.$t('asset_pins').' '.(int)$impact['pins'].' · '.$t('asset_membership').' '.(int)$impact['collections']
                    .' · '.$t('asset_shared').' '.(int)$impact['shared'].'</p>';
            } else {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['impact'=>$revision,'collectionId'=>$filter]),
                    $t('asset_links').$revision);
            }
            echo $form.'>'.$token.UI::e($row['slug']).' · #'.(int)$row['id'].'
                <input type="hidden" name="familyId" value="'.$family.'">
                <input type="hidden" name="revisionId" value="'.(int)$row['id'].'">';
            if ($row['edit_version'] === null) {
                echo '<button name="studio_action" value="compatibility.prepare">'.$t('asset_test').'</button>';
            } else {
                if ($row['type'] === 'palette') {
                    echo '<label>'.$t('asset_overrides').'
                        <textarea required name="palettePatch" maxlength="2048">'.UI::e($row['overrides']).'</textarea></label>';
                }
                echo ' · '.UI::e($row['technical'].' · '.StudioText::state($row['artistic']).' · '.$row['reason']).'
                    <input type="hidden" name="expectedVersion" value="'.(int)$row['edit_version'].'">
                    <select name="artistic" required aria-label="'.$t('asset_artistic').'"><option value="">'.$t('asset_choose').'</option>
                    <option value="compatible">'.UI::e(StudioText::state('compatible')).'</option>
                    <option value="incompatible">'.UI::e(StudioText::state('incompatible')).'</option>
                    <option value="unreviewed">'.UI::e(StudioText::state('unreviewed')).'</option></select>
                    <label>'.$t('asset_reason').' <input name="reason" required maxlength="191"></label>
                    <button name="studio_action" value="compatibility.review">'.$t('asset_review').'</button>';
            }
            echo '</form>';
        }
        echo '</details>';
    }
}
