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

    public static function save(object $db, object $request): array
    {
        $catalog = new Catalog($db);
        $action = $request->get_input('studio_action');
        if (in_array($action, ['collection.add','collection.remove','collection.rename'], true)) {
            $collection = $request->get_input('collectionId', \MyBB::INPUT_INT);
            $resource = $request->get_input('resourceId', \MyBB::INPUT_INT);
            match ($action) {
                'collection.add' => $catalog->collect($collection, $resource),
                'collection.remove' => $catalog->uncollect($collection, $resource),
                'collection.rename' => $catalog->renameCollection($collection, $request->get_input('name')),
            };
            return ['collectionId'=>$collection, 'resourceId'=>$resource];
        }
        if ($action === 'asset.copy' || $action === 'asset.tags') {
            $selection = $action === 'asset.copy' ? [$request->get_input('revisionId', \MyBB::INPUT_INT)]
                : $request->get_input('tagRevisions', \MyBB::INPUT_ARRAY);
            $ids = [];
            foreach ($selection as $value) {
                if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,17}$/D',(string)$value)) {
                    throw new DomainException('atf.missing_resource');
                }
                $ids[(int)$value] = (int)$value;
            }
            $tags = preg_split('/\s*,\s*/', trim($request->get_input('tags')), -1, PREG_SPLIT_NO_EMPTY);
            $new = $catalog->adjustRevisions(array_values($ids), $tags,
                $action === 'asset.copy' ? $request->get_input('slug') : null, StudioV1::allowed('templates'));
            $resource = array_key_first($new);
            return ['resourceId'=>$resource,'revisionId'=>$new[$resource], 'revisions'=>$new];
        }
        if ($action === 'asset.cleanup') {
            $revision = $request->get_input('revisionId', \MyBB::INPUT_INT);
            $record = $catalog->revision($revision);
            $requestId = $request->get_input('request');
            if ($record['status'] !== 'archived' || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
                throw new DomainException('atf.cleanup_not_archived');
            }
            require_once dirname(__DIR__).'/Infrastructure/Operations.php';
            $job = (new \ATF\Infrastructure\Operations($db))->enqueue('inspect_cleanup',
                (int)$request->user['uid'], $revision, $record['digest'], $requestId);
            return ['operationId'=>$job,'resourceId'=>(int)$record['resource_id'],'revisionId'=>$revision];
        }
        if ($action === 'asset.retire') {
            $revision = $request->get_input('revisionId', \MyBB::INPUT_INT);
            $state = $request->get_input('state');
            if ($request->get_input('confirmRetire') !== '1'
                || !StudioV1::allowed($state === 'quarantined' ? 'security' : 'delete')) {
                throw new DomainException('atf.protected_resource');
            }
            $catalog->retire($revision, $state);
            return ['revisionId'=>$revision,'status'=>$state];
        }
        $type = $request->get_input('type');
        if ($action !== 'collection.create' && !in_array($type, Catalog::TYPES, true)) {
            throw new DomainException('atf.resource_role');
        }
        if (in_array($type, ['css','javascript'], true) || ($type === 'template' && !StudioV1::allowed('templates'))) {
            throw new DomainException('atf.expert_disabled');
        }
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
        $row = $db->fetch_array($db->write_query("SELECT r.type,v.passport_json FROM {$p}af_atf_resources r LEFT JOIN {$p}af_atf_resource_revisions v
            ON v.resource_id=r.id AND v.revision_no={$version} WHERE r.id={$id}"));
        if (!$row || $row['type'] !== $type) throw new DomainException('atf.resource_role');
        $passport = ['schemaVersion'=>1, 'description'=>$request->get_input('description'), 'tags'=>[], 'dependencies'=>[]];
        foreach (['name','author','license','source'] as $key) $passport[$key] = $request->get_input('asset_'.$key);
        $tags = explode(',', $request->get_input('tags'));
        $passport['tags'] = array_values(array_unique(array_filter(array_map('trim', $tags), 'strlen')));
        $dependencies = $request->get_input('structuredDependencies') === '1'
            ? $request->get_input('dependencyRevisions', \MyBB::INPUT_ARRAY)
            : preg_split('/[\s,]+/', trim($request->get_input('dependencies')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($dependencies) > 256) throw new DomainException('atf.invalid_dependency');
        $old = json_decode($row['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
        $oldEdges = [];
        foreach ($old['dependencies'] ?? [] as $edge) $oldEdges[$edge['revisionId']][] = $edge;
        foreach (array_unique($dependencies) as $target) {
            if (!is_string($target) || !ctype_digit($target) || strlen($target) > 18) throw new DomainException('atf.invalid_dependency');
            foreach ($oldEdges[(int)$target] ?? [['revisionId'=>(int)$target,'role'=>'part','required'=>true]] as $edge) {
                $passport['dependencies'][] = $edge;
            }
        }
        if ($type === 'background') {
            $palette = $request->get_input('recommendedPalette', \MyBB::INPUT_INT);
            if ($palette > 0) {
                $catalog->verifyPaletteRecommendation($palette);
                $passport['recommendedPaletteRevision'] = $palette;
            }
        }
        if (in_array($type, Catalog::MEDIA_TYPES, true)) {
            if (!defined('ATF_MEDIA_ENABLED') || ATF_MEDIA_ENABLED !== true) throw new DomainException('atf.media_disabled');
            $revision = $catalog->admitMedia($id, $version, $request->get_input('mediaId', \MyBB::INPUT_INT),
                (int)$request->user['uid'], $passport);
        } else {
            if ($type === 'header') {
                $live = HeaderAppearance::published();
                $passport['afnRevision'] = $live['revision'] ?? '';
                HeaderAppearance::project($live, $passport['afnRevision']);
                $passport['design'] = HeaderAppearance::design(['material'=>$request->get_input('headerMaterial'),
                    'typography'=>$request->get_input('headerTypography')]);
            } elseif ($type === 'palette') {
                foreach (Resolver::core() as $key=>$rule) {
                    if (in_array('palette', $rule['scopes'], true)) {
                        $passport['colors'][$key] = $request->get_input(str_replace('.', '_', $key));
                    }
                }
                require_once dirname(__DIR__).'/Assets/Compatibility.php';
                \ATF\Assets\Compatibility::palette($passport['colors'], [], 0);
            } elseif ($type === 'color') {
                $color = strtolower($request->get_input('value'));
                if (!preg_match('/^#[a-f0-9]{6}$/D', $color)) throw new DomainException('atf.invalid_palette');
                $passport['value'] = $color;
            } elseif ($type === 'frame') {
                require_once dirname(__DIR__).'/Frames/Renderer.php';
                $family = $request->get_input('frameFamily');
                $role = $request->get_input('frameRole');
                if (!isset(af_atf_previewable_visual_families()[$family])
                    || !in_array($role, \ATF\Frames\Geometry::ROLES, true)) throw new DomainException('atf.frame_bounds');
                $passport['visual'] = ['family'=>$family,'role'=>$role];
            } elseif (in_array($type, ['material','effect','animation','recipe'], true)) {
                require_once dirname(__DIR__).'/Components/Recipe.php';
                $material = [];
                foreach (['mode','base','highlight','shadow'] as $key) $material[$key] = $request->get_input($key);
                $material += \ATF\Components\Recipe::surface($request);
                $texture = $request->get_input('textureRevision', \MyBB::INPUT_INT);
                if ($texture > 0) {
                    $entry = $catalog->revision($texture);
                    if ($entry['type'] !== 'texture' || !$catalog->eligible($texture,true)) {
                        throw new DomainException('atf.unverified_derivative');
                    }
                    $material['texture'] = ['resourceRevisionId'=>$texture];
                    if (!in_array($texture, array_column($passport['dependencies'],'revisionId'),true)) {
                        $passport['dependencies'][] = ['revisionId'=>$texture,'role'=>'texture','required'=>true];
                    }
                }
                $effect = [];
                foreach (['easing','direction','trigger'] as $key) $effect[$key] = $request->get_input($key);
                foreach (['duration','delay','intensity','iterations'] as $key) {
                    $effect[$key] = $request->get_input($key, \MyBB::INPUT_INT);
                }
                \ATF\Components\Recipe::validate('catalog', (object)$material, (object)$effect);
                $passport['material'] = $material;
                if ($type === 'recipe' && $request->get_input('compositionRole') !== '') {
                    require_once dirname(__DIR__).'/Frames/Geometry.php';
                    $role = $request->get_input('compositionRole');
                    $available = self::draftCompositions($db,$request->get_input('compositionSnapshot', \MyBB::INPUT_INT));
                    $frame = $available[$role] ?? throw new DomainException('atf.frame_role');
                    $fingerprint = hash('sha256',json_encode($frame,JSON_THROW_ON_ERROR));
                    if (!hash_equals($fingerprint,$request->get_input('compositionDigest'))) {
                        throw new DomainException('atf.immutable_or_stale');
                    }
                    $passport['composition'] = $frame;
                    foreach (\ATF\Frames\Geometry::libraryIds($frame['passport']) as $revision) {
                        if (!in_array($revision,array_column($passport['dependencies'],'revisionId'),true)) {
                            $passport['dependencies'][] = ['revisionId'=>$revision,'role'=>'ornament','required'=>true];
                        }
                    }
                } elseif ($type === 'recipe' && !empty($old['composition'])) {
                    $passport['composition'] = $old['composition'];
                    foreach ($old['dependencies'] as $edge) {
                        if ($edge['role'] === 'ornament' && !in_array($edge['revisionId'],
                            array_column($passport['dependencies'],'revisionId'),true)) $passport['dependencies'][] = $edge;
                    }
                }
                $passport['effect'] = $effect;
            } elseif ($type === 'template') {
                if (!StudioV1::allowed('templates')) throw new DomainException('atf.expert_disabled');
                require_once dirname(__DIR__).'/Components/Layout.php';
                $component = $request->get_input('templateComponent');
                $slots = preg_split('/[\s,]+/', trim($request->get_input('templateSlots')), -1, PREG_SPLIT_NO_EMPTY);
                \ATF\Components\Layout::slots($component, $slots, \ATF\Components\VisualContract::catalog());
                $passport['template'] = compact('component','slots');
            } elseif ($type === 'typography') {
                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                $passport['font'] = \ATF\Assets\EditorFonts::reference($request->get_input('fontId'));
            } elseif (!$passport['dependencies']) {
                throw new DomainException('atf.invalid_dependency');
            }
            $revision = $catalog->append($id, $version, $passport);
        }
        return ['resourceId'=>$id,'revisionId'=>$revision];
    }

    private static function draftCompositions(object $db, int $snapshot): array
    {
        if ($snapshot < 1 || !StudioV1::allowed('edit')) return [];
        $p = TABLE_PREFIX;
        $row = $db->fetch_array($db->write_query("SELECT r.config_json FROM {$p}af_atf_family_revisions r
            JOIN {$p}af_atf_families f ON f.id=r.family_id AND f.origin='custom'
            WHERE r.id={$snapshot} AND r.state='draft'"));
        if (!$row) return [];
        return json_decode($row['config_json'],true,64,JSON_THROW_ON_ERROR)['frames'] ?? [];
    }

    public static function thumbnail(object $db, int $revision): ?string
    {
        $record = (new Catalog($db))->revision($revision);
        if (!in_array($record['status'],['validated','available'],true) || !is_string($record['blob_hash'])) return null;
        $passport = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR);
        $media = $passport['media'] ?? [];
        if (empty($media['bytes']) || $media['bytes'] > 262144
            || !in_array($media['mime'] ?? '',['image/png','image/jpeg','image/webp','image/avif','image/svg+xml'],true)
            || !hash_equals($record['blob_hash'],$media['sha256'] ?? '')) return null;
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        require_once dirname(__DIR__).'/Assets/Media.php';
        [$facts,$bytes] = \ATF\Assets\Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), [
            'mime'=>$media['mime'],'original_hash'=>$media['source'],'derivative'=>json_encode($media,JSON_THROW_ON_ERROR),
        ]);
        return 'data:'.$facts['mime'].';base64,'.base64_encode($bytes);
    }

    public static function render(object $db, object $request, int $family, string $form): void
    {
        $t = [StudioText::class, 'label'];
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">';
        $p = TABLE_PREFIX;
        $actor = (int)$request->user['uid'];
        echo '<section class="atf-studio-resource-library"><details id="atf-catalog-create"><summary>'.$t('asset_create').'</summary>'
            .$form.'>'.$token.'
            <label>'.$t('asset_id').' <input name="slug" required></label><select name="type" aria-label="'.$t('asset_type').'">';
        foreach (array_diff(Catalog::TYPES, StudioV1::allowed('templates') ? ['css','javascript'] : ['css','javascript','template']) as $type) {
            echo '<option value="'.$type.'">'.self::typeLabel($type).'</option>';
        }
        echo '</select><button name="studio_action" value="asset.create">'.$t('asset_create').'</button></form></details>';
        if (defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true) {
            echo '<details><summary>'.$t('asset_quarantine').'</summary>'.$form.' enctype="multipart/form-data">'.$token.'
                <label>'.$t('asset_upload_file').' <input type="file" name="media" required accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml"></label>
                <details><summary>'.$t('asset_cropping').'</summary>
                <p>'.$t('asset_crop_help').'</p>
                <label>'.$t('asset_width').' <input name="cropWidth" type="number" min="0" max="4096" value="0" required></label>
                <label>'.$t('asset_height').' <input name="cropHeight" type="number" min="0" max="4096" value="0" required></label>
                <label>X <input name="focusX" type="number" min="0" max="100" value="50" required></label>
                <label>Y <input name="focusY" type="number" min="0" max="100" value="50" required></label>
                <label>'.$t('asset_quality').' <input name="quality" type="number" min="30" max="100" value="88" required></label></details>
                <button name="studio_action" value="media.submit">'.$t('asset_quarantine').'</button></form></details>';
        } else {
            $blocked = [$t('asset_block_flag')];
            if (!$db->table_exists('af_atf_media')) $blocked[] = $t('asset_block_table');
            echo '<details open><summary>'.$t('asset_upload_blocked').'</summary><ul><li>'
                .implode('</li><li>', $blocked).'</li></ul><p>'.$t('asset_disabled').'</p><p>'.$t('asset_upload_available').'</p></details>';
        }
        $jobs = $db->write_query("SELECT id,target,state,diagnostic_id FROM {$p}af_atf_operations
            WHERE actor={$actor} AND kind IN ('raster','svg_inspect') ORDER BY id DESC LIMIT 20", true);
        while ($jobs && ($job = $db->fetch_array($jobs))) {
            echo '<p>'.$t('asset_upload_number').(int)$job['target'].' · '.$t('asset_operation').(int)$job['id'].' · '.UI::e(StudioText::state($job['state']))
                .' · '.UI::e($job['diagnostic_id']).'</p>';
        }
        require_once dirname(__DIR__).'/Assets/Media.php';
        $svgOptions = [];
        $svg = $db->write_query("SELECT id,state,JSON_UNQUOTE(JSON_EXTRACT(derivative,'$.policy')) AS policy FROM {$p}af_atf_media WHERE actor={$actor}
            AND mime='image/svg+xml' ORDER BY id DESC LIMIT 30", true);
        while ($svg && ($row = $db->fetch_array($svg))) {
            $id = (int)$row['id'];
            if ($row['state'] === 'review') {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_media', ['mediaId'=>$id]), 'SVG #'.$id);
                if (StudioV1::allowed('templates')) {
                    $snapshot = $request->get_input('snapshot', \MyBB::INPUT_INT);
                    if ($snapshot > 0) echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',
                        ['snapshot'=>$snapshot,'editSvg'=>$id]), $t('expert_source'));
                }
                $svgOptions[] = '<option value="'.$id.'">SVG #'.$id.'</option>';
            }
            if (in_array($row['state'], ['isolated','quarantined'], true) || ($row['state'] === 'review'
                && $row['policy'] !== \ATF\Assets\Media::SVG_POLICY)) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$id.'">
                    <button name="studio_action" value="media.reprocess_svg">'.$t('asset_recheck').$id.'</button></form>';
            }
        }
        $media = $db->write_query("SELECT id FROM {$p}af_atf_media WHERE actor={$actor} AND state='review'
            AND mime<>'image/svg+xml' ORDER BY id DESC LIMIT 50", true);
        $options = implode('', $svgOptions);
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
        $params = ['studio_area'=>'library', 'snapshot'=>$request->get_input('snapshot', \MyBB::INPUT_INT)];
        echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params), $t('asset_all'));
        while ($collections && ($collection = $db->fetch_array($collections))) {
            $id = (int)$collection['id'];
            $choices .= '<option value="'.$id.'">'.UI::e($collection['name']).'</option>';
            if ($filter === $id) {
                echo $form.'>'.$token.'<input type="hidden" name="collectionId" value="'.$id.'">
                    <label>'.$t('asset_name').' <input name="name" required maxlength="191" value="'.UI::e($collection['name']).'"></label>
                    <button name="studio_action" value="collection.rename">'.$t('catalog_rename').'</button></form>';
            }
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['collectionId'=>$id]),
                $collection['name'].' ('.$collection['members'].')');
        }
        echo '</details>';
        $scope = $filter ? " AND EXISTS (SELECT 1 FROM {$p}af_atf_collection_items ci
            WHERE ci.resource_id=r.id AND ci.collection_id={$filter})" : '';
        $catalog = new Catalog($db);
        $filters = [
            'search'=>$request->get_input('search'), 'tag'=>$request->get_input('tag'),
            'resourceType'=>$request->get_input('resourceType'), 'resourceState'=>$request->get_input('resourceState'),
            'collectionId'=>$filter,
            'resourceView'=>$request->get_input('resourceView') === 'table' ? 'table' : 'cards',
            'resourceSort'=>$request->get_input('resourceSort'),
            'compatibleOnly'=>$family > 0 && $request->get_input('compatibleOnly') === '1' ? '1' : '',
        ];
        echo '<form method="get" class="atf-catalog-toolbar">';
        foreach (['module'=>'advancedfunctionality','af_view'=>'adaptivethemeframework','atf_tab'=>'studio'] + $params as $key=>$value) {
            echo '<input type="hidden" name="'.$key.'" value="'.UI::e((string)$value).'">';
        }
        echo '<fieldset class="atf-catalog-group"><legend>'.$t('catalog_group_filters').'</legend>';
        echo '<label>'.$t('catalog_search').' <input name="search" maxlength="120" value="'.UI::e($filters['search']).'"></label>'
            .'<label>'.$t('catalog_tags').' <input name="tag" maxlength="120" value="'.UI::e($filters['tag']).'"></label>';
        foreach (['resourceType'=>Catalog::TYPES,'resourceState'=>['draft','validated','available','deprecated','archived','quarantined']] as $name=>$values) {
            echo '<label>'.$t('catalog_'.$name).' <select name="'.$name.'"><option value="">'.$t('asset_all').'</option>';
            foreach ($values as $value) {
                echo '<option value="'.$value.'"'.($filters[$name] === $value ? ' selected' : '').'>'
                    .($name === 'resourceType' ? self::typeLabel($value) : UI::e(StudioText::state($value))).'</option>';
            }
            echo '</select></label>';
        }
        echo '<label><input type="checkbox" name="compatibleOnly" value="1"'
            .($filters['compatibleOnly'] === '1' ? ' checked' : '').($family > 0 ? '' : ' disabled')
            .'>'.$t('catalog_compatible_only').'</label>';
        if ($family < 1) echo '<p>'.$t('catalog_compatible_family').'</p>';
        echo '</fieldset>';
        echo '<fieldset class="atf-catalog-group"><legend>'.$t('catalog_group_view').'</legend>';
        foreach (['resourceView'=>['cards','table'],'resourceSort'=>['newest','oldest','name']] as $field=>$options) {
            echo '<label>'.$t('catalog_'.$field).' <select name="'.$field.'">';
            foreach ($options as $option) echo '<option value="'.$option.'"'.($option === $filters[$field] ? ' selected' : '')
                .'>'.$t('catalog_'.$option).'</option>';
            echo '</select></label> ';
        }
        echo '</fieldset><input type="hidden" name="collectionId" value="'.$filter.'"><button>'.$t('catalog_search').'</button></form>';
        $compatible = null;
        if ($filters['compatibleOnly'] === '1') {
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            $compatible = $family > 0 ? array_keys(array_filter(
                (new \ATF\Assets\Compatibility($catalog))->matrix($family,true),
                static fn(array $entry): bool => $entry['selectable'])) : [];
        }
        $resources = $catalog->listing($filters['resourceType'], $filters['resourceState'], $filters['search'],
            $filters['tag'], $filter, $request->get_input('resourceBefore', \MyBB::INPUT_INT), $filters['resourceSort'],$compatible);
        echo $form.' id="atf-catalog-tags">'.$token.'<label>'.$t('catalog_tags').' <input name="tags" required maxlength="512"></label>
            <button name="studio_action" value="asset.tags">'.$t('catalog_batch_tags').'</button></form>';
        if ($filters['resourceView'] === 'table') {
            echo '<div class="atf-studio-table-scroll"><table class="general"><thead><tr>';
            foreach (['catalog_select','asset_name','asset_type','catalog_resourceState'] as $key) echo '<th>'.$t($key).'</th>';
            echo '</tr></thead><tbody>';
            foreach (array_slice($resources,0,50) as $row) {
                echo '<tr><td>'.self::tagCheckbox($row).'</td><td>'.UI::link(
                    \AF_Admin_Adaptivethemeframework::url('studio',$params+$filters+['resource'=>(int)$row['id']]),
                    $row['slug']).'</td><td>'.self::typeLabel($row['type']).'</td><td>'
                    .UI::e(StudioText::state($row['status'] ?? $row['state'])).'</td></tr>';
            }
            echo '</tbody></table></div>';
        } else {
            echo '<div class="atf-asset-cards">';
        }
        $draftId = $request->get_input('snapshot', \MyBB::INPUT_INT);
        $candidates = array_filter($catalog->listing('','','','',0,0), static fn(array $row): bool =>
            in_array($row['status'],['validated','available'],true));
        $compositions = self::draftCompositions($db,$draftId);
        foreach (array_slice($resources, 0, 50) as $row) {
            $id = (int)$row['id'];
            $type = $row['type'];
            $passport = json_decode($row['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
            if ($filters['resourceView'] === 'table' && $id !== $request->get_input('resource', \MyBB::INPUT_INT)) continue;
            if ($filters['resourceView'] !== 'table') {
                echo '<article class="af-acp-panel atf-studio-resource-card"><h3>'.UI::e($passport['name'] ?? $row['slug']).'</h3>'
                    .'<p>'.self::typeLabel($type).' · '.UI::e(StudioText::state($row['status'] ?? $row['state']))
                    .($row['revision_no'] ? ' · #'.(int)$row['revision_no'] : '').'</p>'.self::tagCheckbox($row);
                if (!empty($passport['media']['bytes']) && $passport['media']['bytes'] <= 262144
                    && in_array($row['status'],['available','validated'],true)) {
                    echo '<img hidden class="atf-asset-thumbnail" alt="" data-atf-thumbnail="'.UI::e(
                        \AF_Admin_Adaptivethemeframework::url('studio_v1',['studio_action'=>'asset.thumbnail',
                            'revisionId'=>(int)$row['revision_id']])).'">';
                }
                foreach (array_slice($passport['colors'] ?? (isset($passport['value']) ? [$passport['value']] : []),0,6) as $color) {
                    if (!is_string($color) || !preg_match('/^#[a-f0-9]{6}$/iD',$color)) continue;
                    echo '<span class="atf-asset-swatch" aria-hidden="true" style="background:'.$color.'"></span>';
                }
            }
            echo '<details'.($id === $request->get_input('resource', \MyBB::INPUT_INT) ? ' open' : '').'><summary>'
                .($filters['resourceView'] === 'table' ? UI::e($passport['name'] ?? $row['slug']).' · ' : '')
                .$t('catalog_resource_actions').'</summary>';
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+$filters+['resource'=>$id]),
                StudioText::raw('catalog_history'));
            if ($id === $request->get_input('resource', \MyBB::INPUT_INT)) {
                self::history($catalog, $request, $params+$filters+['resource'=>$id], $form, $token, $id);
            }
            if (isset($passport['legacyKey']) && in_array($type, ['palette','background'], true)) {
                $isPalette = $type === 'palette';
                echo '<p>'.$t('library_legacy_revision').'</p>'
                    .UI::link(\AF_Admin_Adaptivethemeframework::libraryProviderUrl($isPalette ? 'presets' : 'backgrounds',
                        [$isPalette ? 'atf_preset' : 'atf_background'=>$passport['legacyKey']]), StudioText::raw('library_legacy_source'));
            }
            if ($choices !== '') {
                echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                    <select name="collectionId">'.$choices.'</select>
                    <button name="studio_action" value="collection.add">'.$t('asset_collect').'</button></form>';
            }
            if ($filter) {
                echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                    <input type="hidden" name="collectionId" value="'.$filter.'">
                    <button name="studio_action" value="collection.remove">'.$t('catalog_uncollect').'</button></form>';
            }
            if ($row['origin'] !== 'system' && !in_array($type, ['css','javascript'], true)
                && ($type !== 'template' || StudioV1::allowed('templates'))
                && (!in_array($type, Catalog::MEDIA_TYPES, true) || $options !== '')) {
                echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                    <input type="hidden" name="resourceVersion" value="'.(int)$row['revision_no'].'">
                    <input type="hidden" name="type" value="'.UI::e($type).'">';
                foreach (['name','author','license','source'] as $key) {
                    echo '<label>'.$t('asset_'.$key).' <input name="asset_'.$key.'" maxlength="191" required value="'
                        .UI::e($passport[$key] ?? '').'"></label> ';
                }
                echo '<label>'.$t('catalog_description').' <textarea name="description" maxlength="4096">'
                    .UI::e($passport['description'] ?? '').'</textarea></label>';
                echo '<label>'.$t('catalog_tags').' <input name="tags" value="'.UI::e(implode(', ', $passport['tags'] ?? [])).'"></label>';
                if (!empty($passport['dependencies'])) {
                    echo '<p>'.$t('catalog_fork_edges').'</p>';
                }
                $dependencies = array_unique(array_column($passport['dependencies'] ?? [],'revisionId'));
                echo '<input type="hidden" name="structuredDependencies" value="1"><label>'.$t('catalog_parts')
                    .' <select name="dependencyRevisions[]" multiple>';
                $seen = [];
                foreach ($candidates as $candidate) {
                    if ((int)$candidate['id'] === $id) continue;
                    $revision = (int)$candidate['revision_id'];
                    $seen[$revision] = true;
                    echo '<option value="'.$revision.'"'.(in_array($revision,$dependencies,true) ? ' selected' : '').'>'
                        .UI::e($candidate['slug'].' · #'.$revision).'</option>';
                }
                foreach ($dependencies as $revision) {
                    if (!isset($seen[$revision])) echo '<option selected value="'.(int)$revision.'">#'.(int)$revision.'</option>';
                }
                echo '</select></label>';
                if ($type === 'recipe' && $compositions) {
                    echo '<input type="hidden" name="compositionSnapshot" value="'.$draftId.'">
                        <input type="hidden" name="compositionDigest"><label>'.$t('recipe_frame').'
                        <select name="compositionRole" data-atf-composition><option value="">'.$t('catalog_none').'</option>';
                    foreach ($compositions as $role=>$frame) {
                        echo '<option value="'.UI::e($role).'" data-digest="'.hash('sha256',json_encode($frame,JSON_THROW_ON_ERROR)).'">'
                            .UI::e($role).'</option>';
                    }
                    echo '</select></label>';
                }
                self::fields($type, $passport, $options, $catalog);
                echo '<button name="studio_action" value="asset.append">'.$t('asset_append').'</button></form>';
            }
            if (!empty($row['revision_id']) && !isset($passport['packagedPath'])
                && !in_array($type,['css','javascript'], true)
                && ($type !== 'template' || StudioV1::allowed('templates'))
                && !in_array($row['status'],['archived','quarantined'], true)) {
                echo $form.'>'.$token.'<input type="hidden" name="revisionId" value="'.(int)$row['revision_id'].'">
                    <label>'.$t('asset_id').' <input name="slug" required maxlength="96"></label>
                    <button name="studio_action" value="asset.copy">'.$t('catalog_copy').'</button></form>';
            }
            echo '</details>';
            if ($filters['resourceView'] !== 'table') echo '</article>';
        }
        if ($filters['resourceView'] !== 'table') echo '</div>';
        if (!$resources) {
            echo '<p class="af-acp-panel" role="status">'.$t('catalog_empty').' '
                .UI::link(\AF_Admin_Adaptivethemeframework::url('studio',$params), StudioText::raw('asset_all')).'</p>';
        }
        if (count($resources) > 50) {
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+$filters+['resourceBefore'=>(int)$resources[49]['id']]),
                StudioText::raw('catalog_more'));
        }
        $reviewFamily = $request->get_input('reviewFamily', \MyBB::INPUT_INT) ?: $family;
        $families = $db->write_query("SELECT id,slug,name FROM {$p}af_atf_families
            ORDER BY (origin='system') DESC,slug LIMIT 100", true);
        echo '<details open><summary>'.$t('catalog_compatibility').'</summary>';
        while ($families && ($item = $db->fetch_array($families))) {
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+$filters+[
                'reviewFamily'=>(int)$item['id'],'resource'=>$request->get_input('resource', \MyBB::INPUT_INT),
                'inspectRevision'=>$request->get_input('inspectRevision', \MyBB::INPUT_INT),
            ]), $item['name'].' · '.$item['slug'], (int)$item['id'] === $reviewFamily).' ';
        }
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        if ($reviewFamily < 1) {
            echo '<p>'.$t('catalog_compatible_family').'</p></details></section>';
            return;
        }
        $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix($reviewFamily, true);
        $revisionFilter = max(0, $request->get_input('inspectRevision', \MyBB::INPUT_INT));
        $rows = $db->write_query("SELECT v.id,r.slug,r.type,c.technical,c.reason,c.overrides,c.artistic,c.edit_version
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_compatibility c ON c.resource_revision_id=v.id AND c.family_id={$reviewFamily}
            WHERE v.status IN ('draft','validated','available') AND r.state NOT IN ('archived','quarantined')
            ".($revisionFilter ? "AND v.id={$revisionFilter}" : '')."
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
                <input type="hidden" name="familyId" value="'.$reviewFamily.'">
                <input type="hidden" name="revisionId" value="'.(int)$row['id'].'">';
            $recommendation = \ATF\Assets\Compatibility::recommendation($matrix, $revision);
            if ($recommendation !== null) echo '<p>'.$t('catalog_recommendation').' #'.$recommendation.'</p>';
            if ($row['edit_version'] === null) {
                echo '<button name="studio_action" value="compatibility.prepare">'.$t('asset_test').'</button>';
            } else {
                if ($row['type'] === 'palette') {
                    $overrides = json_decode($row['overrides'], true, 4, JSON_THROW_ON_ERROR);
                    echo '<fieldset><legend>'.$t('catalog_palette_patch').'</legend>'
                        .'<input type="hidden" name="structuredPatch" value="1">';
                    foreach (Resolver::core() as $key=>$rule) {
                        if (!in_array('palette', $rule['scopes'], true)) continue;
                        $value = isset($overrides[$key]) && is_string($overrides[$key]) ? $overrides[$key] : '';
                        echo '<label>'.UI::e($key).' <input name="paletteColors['.UI::e($key).']" value="'.UI::e($value)
                            .'" pattern="#[0-9a-fA-F]{6}" maxlength="7" placeholder="#8fb7ff"></label> ';
                    }
                    echo '</fieldset>';
                }
                $technical = ($matrix[$revision]['technical'] ?? false) ? 'tech_ready' : 'tech_blocked';
                echo ' · '.$t('catalog_'.$technical).' · '.UI::e(StudioText::state($row['artistic']).' · '.$row['reason']).'
                    <input type="hidden" name="expectedVersion" value="'.(int)$row['edit_version'].'">
                    <select name="artistic" required aria-label="'.$t('asset_artistic').'"><option value="">'.$t('asset_choose').'</option>
                    <option value="compatible"'.($row['artistic'] === 'compatible' ? ' selected' : '').'>'.UI::e(StudioText::state('compatible')).'</option>
                    <option value="incompatible"'.($row['artistic'] === 'incompatible' ? ' selected' : '').'>'.UI::e(StudioText::state('incompatible')).'</option>
                    <option value="unreviewed"'.($row['artistic'] === 'unreviewed' ? ' selected' : '').'>'.UI::e(StudioText::state('unreviewed')).'</option></select>
                    <label>'.$t('asset_reason').' <input name="reason" required maxlength="191"></label>
                    <button name="studio_action" value="compatibility.review">'.$t('asset_review').'</button>';
            }
            echo '</form>';
        }
        echo '</details></section>';
    }
    private static function tagCheckbox(array $row): string
    {
        if ($row['origin'] === 'system' || empty($row['revision_id']) || in_array($row['type'],['css','javascript'],true)
            || ($row['type'] === 'template' && !StudioV1::allowed('templates'))
            || in_array($row['status'],['archived','quarantined'],true)) return '';
        return '<input type="checkbox" form="atf-catalog-tags" name="tagRevisions[]" value="'.(int)$row['revision_id']
            .'" aria-label="'.UI::e(StudioText::raw('catalog_select').' '.$row['slug']).'">';
    }

    private static function typeLabel(string $type): string
    {
        return in_array($type, ['palette','background','header'], true)
            ? StudioText::label('asset_'.$type) : StudioText::label('catalog_type_'.str_replace('-', '_', $type));
    }

    private static function fields(string $type, array $passport, string $mediaOptions, Catalog $catalog): void
    {
        $t = [StudioText::class, 'label'];
        if ($type === 'palette') {
            foreach (Resolver::core() as $key=>$rule) {
                if (!in_array('palette', $rule['scopes'], true)) continue;
                echo '<label>'.UI::e($key).' <input type="color" name="'.str_replace('.', '_', $key)
                    .'" value="'.UI::e(Resolver::display($passport['colors'][$key] ?? $rule['default'])).'"></label>';
            }
        } elseif (in_array($type, Catalog::MEDIA_TYPES, true)) {
            echo '<label>'.$t('asset_upload').' <select name="mediaId" required>'.$mediaOptions.'</select></label>';
            if ($type === 'background') {
                echo '<label>'.$t('catalog_recommendation').' <input name="recommendedPalette" type="number" min="1" value="'
                    .UI::e((string)($passport['recommendedPaletteRevision'] ?? '')).'"></label>';
            }
        } elseif ($type === 'header') {
            echo '<p>'.$t('asset_pinned').'</p><label>'.$t('recipe_mode')
                .' <input name="headerMaterial" maxlength="7" pattern="#[a-fA-F0-9]{6}" value="'
                .UI::e($passport['design']['material'] ?? '').'"></label>';
            echo '<label>'.$t('catalog_type_typography').' <select name="headerTypography"><option value="">'.$t('catalog_none').'</option>';
            foreach (HeaderAppearance::FONTS as $id=>$name) {
                echo '<option value="'.$id.'"'.(($passport['design']['typography'] ?? '') === $id ? ' selected' : '').'>'.UI::e($name).'</option>';
            }
            echo '</select></label>';
        } elseif ($type === 'color') {
            echo '<label>'.$t('catalog_type_color').' <input name="value" type="color" value="'.UI::e($passport['value'] ?? '#43546a').'"></label>';
        } elseif (in_array($type, ['material','effect','animation','recipe'], true)) {
            require_once dirname(__DIR__).'/Components/Recipe.php';
            foreach (['mode'=>\ATF\Components\Recipe::MODES,'trigger'=>\ATF\Components\Recipe::TRIGGERS,
                'easing'=>\ATF\Components\Recipe::EASING,'direction'=>['normal','reverse','alternate']] as $key=>$values) {
                $selected = $passport['material'][$key] ?? $passport['effect'][$key] ?? '';
                echo '<label>'.$t('recipe_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) echo '<option'.($value === $selected ? ' selected' : '').'>'.UI::e($value).'</option>';
                echo '</select></label> ';
            }
            foreach (['base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'] as $key=>$default) {
                echo '<label>'.$t('recipe_'.$key).' <input name="'.$key.'" type="color" value="'
                    .UI::e($passport['material'][$key] ?? $default).'"></label> ';
            }
            require_once __DIR__.'/RecipeEditor.php';
            RecipeEditor::surfaceFields((object)($passport['material'] ?? []));
            $chosen = $passport['material']['texture']['resourceRevisionId'] ?? 0;
            echo '<label>'.$t('catalog_type_texture').' <select name="textureRevision"><option value="0">'.$t('catalog_none').'</option>';
            $found = [];
            foreach ($catalog->listing('texture','','','',0,0) as $row) {
                if (!in_array($row['status'],['available','validated'],true)) continue;
                $id = (int)$row['revision_id'];
                $found[$id] = true;
                echo '<option value="'.$id.'"'.($id === $chosen ? ' selected' : '').'>'.UI::e($row['slug']).' · #'.$id.'</option>';
            }
            if ($chosen && !isset($found[$chosen])) echo '<option selected value="'.(int)$chosen.'">#'.(int)$chosen.'</option>';
            echo '</select></label>';
            echo '<div class="atf-material-sample" data-atf-material-sample="'.UI::e(
                \AF_Admin_Adaptivethemeframework::url('studio_v1',['studio_action'=>'asset.thumbnail'])).'">'
                .'<span>'.$t('recipe_preview').'</span></div>';
            foreach (['duration'=>[1800,200,10000],'delay'=>[0,0,5000],'intensity'=>[0,0,100],'iterations'=>[1,1,10]] as $key=>[$default,$min,$max]) {
                echo '<label>'.$t('recipe_'.$key).' <input name="'.$key.'" type="number" required min="'.$min.'" max="'.$max
                    .'" value="'.(int)($passport['effect'][$key] ?? $default).'"></label> ';
            }
        } elseif ($type === 'template' && StudioV1::allowed('templates')) {
            require_once dirname(__DIR__).'/Components/Layout.php';
            echo '<label>'.$t('catalog_component').' <select name="templateComponent">';
            foreach (\ATF\Components\VisualContract::catalog() as $id=>$entry) {
                $contract = $entry['contract'];
                if (!$entry['active'] || $contract['criticality'] !== 'presentation' || $contract['type'] === 'primitive') continue;
                echo '<option'.(($passport['template']['component'] ?? null) === $id ? ' selected' : '').'>'.UI::e($id).'</option>';
            }
            echo '</select></label><label>'.$t('expert_slots').' <input name="templateSlots" required maxlength="512" value="'
                .UI::e(implode(', ', $passport['template']['slots'] ?? [])).'"></label>';
        } elseif ($type === 'typography') {
            echo '<label>'.$t('catalog_font_id').' <input name="fontId" required pattern="[a-f0-9]{64}" value="'
                .UI::e($passport['font']['id'] ?? '').'"></label> ';
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_fonts'), StudioText::raw('catalog_fonts'));
        } elseif ($type === 'frame') {
            require_once dirname(__DIR__).'/Frames/Renderer.php';
            foreach (['frameFamily'=>array_keys(af_atf_previewable_visual_families()),'frameRole'=>\ATF\Frames\Geometry::ROLES] as $key=>$values) {
                $selected = $passport['visual'][$key === 'frameFamily' ? 'family' : 'role'] ?? '';
                echo '<label>'.$t('catalog_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) echo '<option'.($selected === $value ? ' selected' : '').'>'.UI::e($value).'</option>';
                echo '</select></label>';
            }
        }
    }

    private static function history(Catalog $catalog, object $request, array $params, string $form, string $token, int $resource): void
    {
        $t = [StudioText::class, 'label'];
        $history = $catalog->history($resource, $request->get_input('historyBefore', \MyBB::INPUT_INT));
        $selected = $request->get_input('inspectRevision', \MyBB::INPUT_INT);
        foreach (array_slice($history, 0, 50) as $row) {
            $id = (int)$row['id'];
            echo '<p>'.UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['inspectRevision'=>$id]),
                '#'.$id.' · v'.$row['revision_no'].' · '.StudioText::state($row['status'])).' '
                .UI::e(gmdate('Y-m-d H:i', (int)$row['created_at']).' UTC').'</p>';
        }
        if (count($history) > 50) {
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['historyBefore'=>(int)$history[49]['id']]),
                StudioText::raw('catalog_more'));
        }
        if ($selected < 1) return;
        $revision = $catalog->revision($selected);
        if ((int)$revision['resource_id'] !== $resource) return;
        $passport = json_decode($revision['passport_json'], true, 64, JSON_THROW_ON_ERROR);
        echo '<dl>';
        foreach (['name','author','license','source','description','tags'] as $key) {
            $value = $passport[$key] ?? '';
            echo '<dt>'.$t(in_array($key, ['description','tags'], true) ? 'catalog_'.$key : 'asset_'.$key)
                .'</dt><dd>'.UI::e(is_array($value) ? implode(', ', $value) : (string)$value).'</dd>';
        }
        foreach (['portable_id','slug','owner','origin','digest','blob_hash'] as $key) {
            echo '<dt>'.$t('catalog_'.$key).'</dt><dd>'.UI::e((string)$revision[$key]).'</dd>';
        }
        echo '</dl>';
        if (!in_array($revision['status'], ['quarantined','archived'], true)
            && StudioV1::allowed('preview')) {
            self::preview($revision, $passport);
        }
        $graphPage = max(1, min(10000, $request->get_input('graphPage', \MyBB::INPUT_INT)));
        $graph = $catalog->usage($selected, $graphPage);
        echo '<h4>'.$t('catalog_graph').'</h4><ul>';
        foreach (array_slice($graph['edges'], 0, 256) as $edge) {
            echo '<li>'.UI::e($edge['source_slug'].' #'.$edge['resource_revision_id'].' → '.$edge['target_slug']
                .' #'.$edge['target_revision_id'].' · '.$edge['role']).'</li>';
        }
        foreach (array_slice($graph['refs'], 0, 256) as $ref) {
            echo '<li>'.UI::e($ref['scope'].' #'.$ref['source_id'].' · '.($ref['family'] ?? '—').' · '.$ref['role']).'</li>';
        }
        echo '</ul>';
        if ($graphPage > 1) echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',
            $params+['inspectRevision'=>$selected,'graphPage'=>$graphPage-1]), StudioText::raw('catalog_back'));
        if ($graphPage < 10000 && (count($graph['edges']) > 256 || count($graph['refs']) > 256)) {
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',
                $params+['inspectRevision'=>$selected,'graphPage'=>$graphPage+1]), StudioText::raw('catalog_more'));
        }
        if (StudioV1::allowed('delete')) {
            $impact = $catalog->cleanupImpact($selected);
            echo '<details><summary>'.$t('catalog_cleanup').'</summary><p>'.$t('catalog_cleanup_hold').'</p><dl>';
            foreach (['dependents'=>'dependents','pins'=>'pins','collections'=>'membership','shared'=>'shared'] as $key=>$label) {
                echo '<dt>'.$t('asset_'.$label).'</dt><dd>'.(int)$impact[$key].'</dd>';
            }
            foreach (['backups','media','artifacts'] as $key) {
                echo '<dt>'.$t('catalog_cleanup_'.$key).'</dt><dd>'.(int)$impact[$key].'</dd>';
            }
            echo '</dl>';
            if ($revision['status'] === 'archived') {
                echo $form.'>'.$token.'<input type="hidden" name="revisionId" value="'.$selected.'">'
                    .'<input type="hidden" name="request" value="'.bin2hex(random_bytes(16)).'">'
                    .'<button name="studio_action" value="asset.cleanup">'.$t('catalog_cleanup_queue').'</button></form>';
            }
            echo '</details>';
        }
        if ($revision['status'] === 'quarantined') return;
        $choices = StudioV1::allowed('security') ? ['quarantined'] : [];
        if ($revision['origin'] !== 'system' && StudioV1::allowed('delete')) {
            $choices[] = 'archived';
            if ($revision['status'] === 'available') $choices[] = 'deprecated';
        }
        if ($choices) {
            echo $form.'>'.$token.'<input type="hidden" name="revisionId" value="'.$selected.'">'
                .'<label>'.$t('catalog_resourceState').' <select name="state">';
            foreach ($choices as $state) echo '<option value="'.$state.'">'.UI::e(StudioText::state($state)).'</option>';
            echo '</select></label><label><input type="checkbox" name="confirmRetire" value="1" required> '
                .$t('catalog_confirm').'</label> <button name="studio_action" value="asset.retire">'
                .$t('catalog_retire').'</button></form>';
        }
    }

    private static function preview(array $revision, array $passport): void
    {
        $t = [StudioText::class, 'label'];
        try {
            if (isset($passport['media']) && is_array($passport['media'])) {
                require_once dirname(__DIR__).'/Infrastructure/Storage.php';
                $media = $passport['media'];
                if (!hash_equals((string)$revision['blob_hash'], $media['sha256'] ?? '')) {
                    throw new DomainException('atf.unverified_derivative');
                }
                [$facts,$bytes] = \ATF\Assets\Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), [
                    'mime'=>$media['mime'], 'original_hash'=>$media['source'], 'derivative'=>json_encode($media, JSON_THROW_ON_ERROR),
                ]);
                if ($facts['mime'] === 'image/svg+xml') {
                    $bytes = \ATF\Assets\SvgInspector::instance($bytes);
                }
                echo '<figure><img alt="'.UI::e($passport['name'] ?? $revision['slug']).'" style="max-width:100%;max-height:480px" src="data:'
                    .$facts['mime'].';base64,'.base64_encode($bytes).'"><figcaption>'.UI::e($facts['mime'].' · '
                        .(isset($facts['geometry']['viewBox']) ? implode(' ', $facts['geometry']['viewBox'])
                            : $facts['width'].' × '.$facts['height']).' · '.$facts['bytes']).'</figcaption></figure>';
            } elseif ($revision['type'] === 'frame' && isset($passport['visual'])) {
                require_once dirname(__DIR__).'/Frames/Renderer.php';
                $family = $passport['visual']['family'];
                $role = $passport['visual']['role'];
                $sprite = \ATF\Frames\Geometry::sprite($family);
                $markup = \ATF\Frames\Renderer::preset($role, $family, '<p>'.$t('recipe_content').'</p>');
                $document = '<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;">'
                    .'<style>'.\ATF\Frames\Renderer::presetCss($family).'</style><body class="atf-active">'
                    .$sprite['markup'].$markup.'</body>';
                echo '<iframe sandbox="" loading="lazy" width="100%" height="240" title="'.$t('recipe_frame_geometry')
                    .'" srcdoc="'.UI::e($document).'"></iframe>';
                foreach (\ATF\Frames\Geometry::resources($family) as $part=>$facts) {
                    echo '<p>'.UI::e($part.' · '.implode(' ', $facts['viewBox'])).'</p>';
                }
            } elseif (isset($passport['material'],$passport['effect'])) {
                require_once dirname(__DIR__).'/Components/Recipe.php';
                $material = (object)$passport['material'];
                \ATF\Components\Recipe::validate('catalog', $material, (object)$passport['effect']);
                echo '<p style="padding:1em;background:'.UI::e(\ATF\Components\Recipe::paint($material).';'.\ATF\Components\Recipe::decoration($material)).'">'
                    .'<span style="background:#fff;color:#111">'.UI::e($passport['name']).'</span></p><p>'
                    .UI::e($passport['effect']['trigger'].' · '.$passport['effect']['duration'].' ms · '.$passport['effect']['easing']).'</p>';
            } elseif (isset($passport['template']['component'],$passport['template']['slots'])) {
                require_once dirname(__DIR__).'/Components/Layout.php';
                $id = $passport['template']['component'];
                $slots = \ATF\Components\Layout::slots($id, $passport['template']['slots'], \ATF\Components\VisualContract::catalog());
                $body = \ATF\Components\VisualContract::preview($id, 'default', 'default', 'default');
                if ($body === '') throw new DomainException('atf.template_contract');
                $document = '<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;">'
                    .'<style>[data-atf-component]{display:flex;flex-direction:column}'.$slots.'</style>'.$body;
                echo '<iframe sandbox="" loading="lazy" width="100%" height="240" title="'.$t('catalog_component')
                    .'" srcdoc="'.UI::e($document).'"></iframe>';
            } elseif ($revision['type'] === 'typography' && isset($passport['font']['id'])) {
                $url = \AF_Admin_Adaptivethemeframework::url('studio_fonts', ['fontId'=>$passport['font']['id']]);
                echo UI::link($url, StudioText::raw('catalog_fonts'));
            } elseif (isset($passport['colors']) || isset($passport['value'])) {
                foreach ($passport['colors'] ?? [''=> $passport['value']] as $name=>$color) {
                    if (!is_string($color) || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) continue;
                    echo '<p><span aria-hidden="true" style="background:'.$color.';display:inline-block;width:2em;height:1em"></span> '
                        .UI::e($name.' '.$color).'</p>';
                }
            } elseif ($revision['type'] === 'header' && isset($passport['afnRevision'])) {
                $view = HeaderAppearance::project(HeaderAppearance::published(), $passport['afnRevision']);
                echo '<p>'.UI::e($passport['afnRevision']).'</p><pre>'.UI::e(json_encode($view, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</pre>';
            }
        } catch (\Throwable $error) {
            echo '<p role="alert">'.$t('catalog_preview_failed').'</p>';
        }
    }
}
