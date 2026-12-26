<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use AF_Admin_Adaptivethemeframework as Admin;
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
    public const GROUPS = [
        'palettes'=>['library_presets','process',['palette','color']],
        'backgrounds'=>['library_backgrounds','installation',['background','header']],
        'fonts'=>['library_fonts','php',['typography']],
        'frames'=>['library_group_frames','security',['frame','recipe','svg','ornament']],
        'images'=>['library_group_images','copy',['image','texture','icon','icon-set']],
        'materials'=>['catalog_type_material','platform',['material']],
        'effects'=>['library_group_effects','diagnostics',['effect','animation']],
        'other'=>['library_group_other','overview',['template','css','javascript']],
    ];

    public static function pickerLink(int $snapshot, string $type, string $field): string
    {
        $url = Admin::url('studio',['studio_area'=>'library','snapshot'=>$snapshot,'pickType'=>$type]);
        $label = StudioText::label('library_pick');
        return '<a class="af-acp-button" href="'.UI::e($url).'" data-atf-library-picker="'.UI::e($field).'" data-atf-picker-close="'.StudioText::label('library_pick_close').'">'.$label.'</a>';
    }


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
        if (in_array($action,['asset.archive','asset.restore','asset.delete'],true)) {
            if ($request->get_input('confirmLifecycle') !== '1' || !StudioV1::allowed('delete')) {
                throw new DomainException('atf.protected_resource');
            }
            $resource = $request->get_input('resourceId', \MyBB::INPUT_INT);
            $catalog->lifecycle($resource,$request->get_input('resourceVersion', \MyBB::INPUT_INT),substr($action,6));
            return $action === 'asset.delete' ? ['deleted'=>true] : ['resourceId'=>$resource];
        }
        if ($action === 'asset.retire') {
            $revision = $request->get_input('revisionId', \MyBB::INPUT_INT);
            $state = $request->get_input('state');
            if ($request->get_input('confirmRetire') !== '1'
                || !StudioV1::allowed($state === 'quarantined' ? 'security' : 'delete')) {
                throw new DomainException('atf.protected_resource');
            }
            $catalog->retire($revision, $state);
            return ['resourceId'=>(int)$catalog->revision($revision)['resource_id'],'revisionId'=>$revision,'status'=>$state];
        }
        $type = $request->get_input('type');
        if ($action !== 'collection.create' && !in_array($type, Catalog::TYPES, true)) {
            throw new DomainException('atf.resource_role');
        }
        if (in_array($type, ['css','javascript'], true) || ($type === 'template' && !StudioV1::allowed('templates'))) {
            throw new DomainException('atf.expert_disabled');
        }
        $creating = $action === 'asset.create';
        if ($creating || $action === 'collection.create') {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            if ($action === 'collection.create') {
                return ['collectionId'=>$catalog->collection($uuid, $request->get_input('name'))];
            }
            if ($request->get_input('asset_name') === '' && $request->get_input('createWithContent') !== '1') {
                return ['resourceId'=>$catalog->create($uuid, $request->get_input('slug'), $type, 'adaptivethemeframework')];
            }
        }
        $id = $creating ? 0 : $request->get_input('resourceId', \MyBB::INPUT_INT);
        $version = $creating ? 0 : $request->get_input('resourceVersion', \MyBB::INPUT_INT);
        $row = $creating ? null : $catalog->resource($id);
        if (!$creating && (!$row || $row['type'] !== $type)) throw new DomainException('atf.resource_role');
        if (!$creating && (int)$row['revision_no'] !== $version) throw new DomainException('atf.resource_conflict');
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
        if ($request->get_input('library_view') === 'svg_studio') {
            if ($type !== 'ornament' && $type !== 'svg' && $type !== 'icon') throw new DomainException('atf.resource_role');
            require_once dirname(__DIR__).'/Assets/Decoration.php';
            $passport['decoration'] = \ATF\Assets\Decoration::input($request);
            $passport['dependencies'] = $old['dependencies'] ?? [];
        } elseif (isset($old['decoration'])) {
            $passport['decoration'] = $old['decoration'];
        }
        $media = null;
        if (in_array($type, Catalog::MEDIA_TYPES, true)) {
            $mediaId = $request->get_input('mediaId', \MyBB::INPUT_INT);
            if ($mediaId === 0 && !$creating && !empty($old['media'])) {
                return ['resourceId'=>$id,'revisionId'=>$catalog->appendWithExistingMedia($id,$version,$passport,(int)$row['revision_id'])];
            }
            if (!StudioV1::mediaEnabled()) throw new DomainException('atf.media_disabled');
            $media = [$mediaId, (int)$request->user['uid']];
        } else {
            if ($type === 'header') {
                $live = HeaderAppearance::published();
                $passport['afnRevision'] = $live['revision'] ?? '';
                HeaderAppearance::project($live, $passport['afnRevision']);
                $passport['design'] = HeaderAppearance::design(['material'=>$request->get_input('headerMaterial'),
                    'typography'=>$request->get_input('headerTypography')]);
            } elseif ($type === 'palette') {
                $selected = $request->get_input('paletteSelection') === '1'
                    ? $request->get_input('paletteOverride', \MyBB::INPUT_ARRAY) : null;
                $colors = [];
                foreach (Resolver::core() as $key=>$rule) {
                    if (in_array('palette', $rule['scopes'], true)
                        && ($selected === null || in_array($key, $selected, true))) {
                        $colors[$key] = $request->get_input(str_replace('.', '_', $key));
                    }
                }
                $appearance = $request->get_input('atf_preset_data', \MyBB::INPUT_ARRAY);
                if ($appearance) {
                    $seed = self::paletteRecord($old);
                    $appearance['name'] = $passport['name'];
                    $record = af_atf_preset_validate($appearance, $seed, true);
                    if ($record === null) throw new DomainException('atf.invalid_palette');
                    $passport['legacyRecord'] = $record;
                } elseif (isset($old['legacyRecord'])) {
                    $passport['legacyRecord'] = $old['legacyRecord'];
                }
                if (isset($passport['legacyRecord'])) {
                    $colors['color.accent'] = af_atf_preset_theme($passport['legacyRecord'], true)['main'];
                }
                if (!$colors) throw new DomainException('atf.invalid_palette');
                require_once dirname(__DIR__).'/Assets/Compatibility.php';
                $passport['colors'] = \ATF\Assets\Compatibility::palette($colors, [], 0);
                if (isset($old['overrides'])) $passport['overrides'] = $old['overrides'];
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
                $composition = $request->get_input('compositionRole');
                if ($composition !== '') {
                    $snapshot = $request->get_input('compositionSnapshot', \MyBB::INPUT_INT);
                    $config = self::draftConfiguration($db,$snapshot);
                    $frame = $config['frames'][$composition] ?? throw new DomainException('atf.frame_role');
                    if (!hash_equals(self::frameDigest($config,$frame), $request->get_input('compositionDigest'))) {
                        throw new DomainException('atf.immutable_or_stale');
                    }
                    $name = $frame['recipe'];
                    $passport['composition'] = $frame;
                    $passport['material'] = $config['materials'][$name] ?? throw new DomainException('atf.material_missing');
                    $passport['effect'] = $config['animations'][$name] ?? throw new DomainException('atf.effect_missing');
                    unset($passport['material']['resourceRevisionId'],$passport['effect']['resourceRevisionId']);
                    $family = $frame['family'];
                    $role = $composition;
                    $ids = \ATF\Frames\Geometry::libraryIds($frame['passport']);
                    foreach (['texture','color'] as $part) {
                        if (isset($passport['material'][$part]['resourceRevisionId'])) $ids[] = $passport['material'][$part]['resourceRevisionId'];
                    }
                    foreach (array_unique($ids) as $revision) {
                        if (!in_array($revision,array_column($passport['dependencies'],'revisionId'),true)) {
                            $passport['dependencies'][] = ['revisionId'=>$revision,'role'=>'frame-part','required'=>true];
                        }
                    }
                } elseif (isset($old['composition'])) {
                    foreach (['composition','material','effect'] as $field) $passport[$field] = $old[$field];
                    $passport['dependencies'] = $old['dependencies'];
                    ['family'=>$family,'role'=>$role] = $old['visual'];
                }
                $passport['visual'] = ['family'=>$family,'role'=>$role];
            } elseif (in_array($type,['effect','animation'],true) && $request->get_input('managedEffect') === '1') {
                require_once __DIR__.'/AnimationEditor.php';
                $rule = AnimationEditor::input($request);
                $passport['material'] = $old['material'] ?? ['mode'=>'solid','base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'];
                $legacy = $old['effect'] ?? \ATF\Components\Recipe::defaults();
                $passport['effect'] = array_replace($legacy,['managed'=>$rule]);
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
                if (in_array($type,['effect','animation'],true) && $request->get_input('mode') === '') {
                    $material = $old['material'] ?? ['mode'=>\ATF\Components\Recipe::MODES[0],
                        'base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'];
                }
                if ($type === 'material' && $request->get_input('easing') === '') {
                    $effect = $old['effect'] ?? \ATF\Components\Recipe::defaults();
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
                $slots = $request->get_input('structuredSlots') === '1'
                    ? $request->get_input('templateSequence',\MyBB::INPUT_ARRAY)
                    : preg_split('/[\s,]+/', trim($request->get_input('templateSlots')), -1, PREG_SPLIT_NO_EMPTY);
                \ATF\Components\Layout::slots($component, $slots, \ATF\Components\VisualContract::catalog());
                $passport['template'] = compact('component','slots');
            } elseif ($type === 'typography') {
                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                $passport['font'] = \ATF\Assets\EditorFonts::reference($request->get_input('fontId'));
            } elseif (!$passport['dependencies']) {
                throw new DomainException('atf.invalid_dependency');
            }
        }
        if ($creating) return $catalog->createWithRevision($uuid, $request->get_input('slug'), $type, $passport, $media);
        $revision = $media === null ? $catalog->append($id, $version, $passport)
            : $catalog->admitMedia($id, $version, $media[0], $media[1], $passport);
        return ['resourceId'=>$id,'revisionId'=>$revision];
    }

    private static function draftCompositions(object $db, int $snapshot): array
    {
        return self::draftConfiguration($db,$snapshot)['frames'] ?? [];
    }

    private static function draftConfiguration(object $db, int $snapshot): array
    {
        if ($snapshot < 1 || !StudioV1::allowed('edit')) return [];
        $p = TABLE_PREFIX;
        $origin = StudioV1::allowed('security') ? '' : " AND f.origin='custom'";
        $row = $db->fetch_array($db->write_query("SELECT r.config_json FROM {$p}af_atf_family_revisions r
            JOIN {$p}af_atf_families f ON f.id=r.family_id
            WHERE r.id={$snapshot} AND r.state='draft'{$origin}"));
        if (!$row) return [];
        return json_decode($row['config_json'],true,64,JSON_THROW_ON_ERROR);
    }

    private static function frameDigest(array $config, array $frame): string
    {
        $name = $frame['recipe'];
        return hash('sha256',json_encode([$frame,$config['materials'][$name] ?? [],$config['animations'][$name] ?? []],JSON_THROW_ON_ERROR));
    }

    public static function thumbnail(object $db, int $revision): ?string
    {
        $record = (new Catalog($db))->revision($revision);
        if (!in_array($record['status'],['validated','available'],true) || !is_string($record['blob_hash'])) return null;
        $passport = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR);
        $media = $passport['media'] ?? [];
        if (empty($media['bytes']) || $media['bytes'] > 4194304
            || !in_array($media['mime'] ?? '',['image/png','image/jpeg','image/webp','image/avif','image/svg+xml'],true)
            || !hash_equals($record['blob_hash'],$media['sha256'] ?? '')) return null;
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        require_once dirname(__DIR__).'/Assets/Media.php';
        [$facts,$bytes] = \ATF\Assets\Media::verifiedDerivative(\ATF\Infrastructure\Storage::configured(), [
            'mime'=>$media['mime'],'original_hash'=>$media['source'],'derivative'=>json_encode($media,JSON_THROW_ON_ERROR),
        ]);
        return 'data:'.$facts['mime'].';base64,'.base64_encode($bytes);
    }

    public static function choiceFields(bool $enabled, int $order): string
    {
        return '<input type="hidden" name="choicePolicy" value="1"><label><input type="checkbox" name="selectable" value="1"'
            .($enabled ? ' checked' : '').'> '.StudioText::label('choice_allowed').'</label> <label>'
            .StudioText::label('choice_order').' <input type="number" name="choiceOrder" min="0" max="9999" required value="'.$order.'"></label> ';
    }

    public static function render(object $db, object $request, int $family): void
    {
        $t = [StudioText::class, 'label'];
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">';
        $p = TABLE_PREFIX;
        $actor = (int)$request->user['uid'];
        $params = ['studio_area'=>'library'];
        $snapshot = $request->get_input('snapshot', \MyBB::INPUT_INT);
        if ($snapshot > 0) $params['snapshot'] = $snapshot;
        $group = $request->get_input('resource_group');
        $group = $group === 'svg' ? 'frames' : (isset(self::GROUPS[$group]) ? $group : '');
        $types = self::GROUPS[$group][2] ?? Catalog::TYPES;
        $pick = $request->get_input('pickType');
        $pick = $family > 0 && $snapshot > 0 && in_array($pick,Catalog::TYPES,true) ? $pick : '';
        if ($pick !== '') {
            $params['pickType'] = $pick;
            $types = [$pick];
        }
        $view = $request->get_input('library_view');
        $decorRole = $request->get_input('decorRole');
        if ($group === 'frames') require_once dirname(__DIR__).'/Assets/Decoration.php';
        if ($group !== 'frames' || !in_array($decorRole,\ATF\Assets\Decoration::ROLES,true)) $decorRole = '';

        $id = max(0, $request->get_input('resource', \MyBB::INPUT_INT));
        $newType = $request->get_input('resource_new');
        $catalog = new Catalog($db);
        $canUpload = StudioV1::mediaEnabled();
        $creatable = array_diff($types, StudioV1::allowed('templates')
            ? ['css','javascript'] : ['css','javascript','template']);
        $collectionFilter = max(0, $request->get_input('collectionId', \MyBB::INPUT_INT));
        $params += ['resource_group'=>$group, 'collectionId'=>$collectionFilter];
        $listingContext = [];
        foreach (['resourceType','resourceState','resourceView','resourceSort','search','tag','compatibleOnly','resourceBefore','decorRole'] as $key) {
            $value = $request->get_input($key);
            if ($value !== '') $listingContext[$key] = $value;
        }
        $form = '<form class="af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1',
            $params+$listingContext+['library_view'=>$view,'resource'=>$id,'reviewFamily'=>$request->get_input('reviewFamily', \MyBB::INPUT_INT) ?: $family,
                'resourceType'=>$request->get_input('resourceType')])).'"';
        echo '<section class="atf-studio-resource-library"><div class="atf-library-toolbar af-acp-actions">'
            .UI::link(Admin::url('studio', $params+['library_view'=>'create']), StudioText::raw('asset_create'), true)
            .UI::link(Admin::url('studio', $params+['library_view'=>'upload']), StudioText::raw('asset_upload'))
            .UI::link(Admin::url('studio', $params+['library_view'=>'collections']), StudioText::raw('asset_collections'))
            .UI::link(Admin::url('studio', $params+['library_view'=>'compatibility']), StudioText::raw('catalog_compatibility')).'</div>';
        if ($pick === '' && in_array($group,['palettes','backgrounds','fonts'],true)) {
            $provider = $group === 'palettes' ? 'presets' : $group;
            echo UI::link(Admin::libraryProviderUrl($provider),StudioText::raw('library_source_editor'));
            if ($group === 'backgrounds') {
                echo ' '.UI::link(Admin::url('backgrounds',['atf_new'=>'1']),StudioText::raw('library_background_upload'));
            }
        }
        if ($pick === '' && $group === 'frames') {
            echo '<nav class="af-acp-actions" aria-label="'.$t('library_group_frames').'">';
            foreach (['frame'=>'catalog_type_frame', 'ornament'=>'catalog_type_ornament', 'svg'=>'library_group_svg'] as $type=>$label) {
                echo UI::link(Admin::url('studio', $params+['resourceType'=>$type]), StudioText::raw($label)).' ';
            }
            echo UI::link(Admin::url('studio',$params+['library_view'=>'frame_parts']),StudioText::raw('library_frame_parts')).' '
                .UI::link(Admin::url('studio',$params+['library_view'=>'svg_studio']),StudioText::raw('svg_studio')).'</nav>';
        }
        if ($pick !== '') {
            echo '<p role="status">'.$t('library_pick_help').' · '.self::typeLabel($pick).'</p>';
        }
        if ($snapshot && $view === 'compatibility') {
            echo UI::link(Admin::url('studio',['studio_area'=>'families','snapshot'=>$snapshot]).'#atf-family-assignments',
                StudioText::raw('choice_back'));
        }
        if ($view !== '' || $id || $newType !== '') {
            echo UI::link(Admin::url('studio', $params+$listingContext), StudioText::raw('catalog_return'));
        }
        if (($view === 'create' || $newType !== '') && !in_array($newType, $creatable, true)) {
            echo '<h3>'.$t('asset_create').'</h3><ul class="atf-library-types">';
            foreach ($creatable as $type) {
                if (in_array($type, Catalog::MEDIA_TYPES, true) && !$canUpload) {
                    echo '<li>'.self::typeLabel($type).' · '.$t('asset_upload_blocked').'</li>';
                } else {
                    echo '<li>'.UI::link(Admin::url('studio', $params+['resource_new'=>$type]), self::typeName($type)).'</li>';
                }
            }
            echo '</ul>';
            if (array_intersect($types,['css','javascript'])) {
                echo '<p>'.$t('library_expert_types').'</p>';
                if ($snapshot && (StudioV1::allowed('css') || StudioV1::allowed('templates'))) {
                    echo UI::link(Admin::url('studio',['studio_area'=>'families','snapshot'=>$snapshot]).'#atf-studio-expert',
                        StudioText::raw('library_open_expert'));
                }
            }
            echo '</section>';
            return;
        }
        if ($view === 'frame_parts' && $pick === '') {
            self::frameParts($request, $params);
            echo '</section>';
            return;
        }
        if ($view === 'upload') self::uploadForm($db, $form, $token, $canUpload);
        $preferred = max(0, $request->get_input('mediaId', \MyBB::INPUT_INT));
        $jobs = $view === 'upload' ? $db->write_query("SELECT o.id,o.target,o.state,o.diagnostic_id,m.state AS media_state,m.mime,m.derivative
            FROM {$p}af_atf_operations o JOIN {$p}af_atf_media m ON m.id=o.target AND m.actor=o.actor
            WHERE o.actor={$actor} AND o.kind IN ('raster','svg_inspect') AND o.id=(
                SELECT MAX(j.id) FROM {$p}af_atf_operations j
                WHERE j.actor=m.actor AND j.target=m.id AND j.kind IN ('raster','svg_inspect'))
            ORDER BY o.id DESC LIMIT 20", true) : null;
        while ($jobs && ($job = $db->fetch_array($jobs))) {
            $target = (int)$job['target'];
            $svg = $job['mime'] === 'image/svg+xml';
            $operation = StudioText::raw('asset_operation').(int)$job['id'];
            echo '<p>'.$t('asset_upload_number').$target.' · '.(StudioV1::allowed('security')
                ? UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'audit']).'#atf-recent-operations', $operation)
                : UI::e($operation)).' · ';
            if ($job['media_state'] === 'rejected') {
                echo $t('media_review_rejected');
            } elseif ($job['media_state'] === 'accepted') {
                self::acceptedMedia($job['derivative'], $snapshot);
            } elseif ($job['media_state'] === 'review') {
                $review = $svg ? Admin::url('studio',$params+['library_view'=>'svg_studio','mediaId'=>$target])
                    : Admin::url('studio_media',['mediaId'=>$target]);
                echo UI::link($review, StudioText::raw('media_review_ready'));
            } else {
                echo UI::e(StudioText::state($job['state']));
                if ($svg) echo ' '.UI::link(Admin::url('studio',
                    $params+['library_view'=>'svg_studio','mediaId'=>$target]), StudioText::raw('media_review_status'));
            }
            echo '</p>';
        }
        require_once dirname(__DIR__).'/Assets/Media.php';
        $svgOptions = [];
        $needsMedia = $view === 'upload' || $id > 0 || in_array($newType,Catalog::MEDIA_TYPES,true);
        $svg = $needsMedia ? $db->write_query("SELECT id,state,JSON_UNQUOTE(JSON_EXTRACT(derivative,'$.policy')) AS policy FROM {$p}af_atf_media WHERE actor={$actor}
            AND mime='image/svg+xml' ORDER BY (id={$preferred}) DESC, id DESC LIMIT 30", true) : null;
        while ($svg && ($row = $db->fetch_array($svg))) {
            $mediaId = (int)$row['id'];
            if ($row['state'] === 'review') {
                if ($view === 'upload' && StudioV1::allowed('templates')) {
                    $snapshot = $request->get_input('snapshot', \MyBB::INPUT_INT);
                    if ($snapshot > 0) echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',
                        ['snapshot'=>$snapshot,'editSvg'=>$mediaId]), $t('expert_source'));
                }
                $svgOptions[] = '<option value="'.$mediaId.'"'.($mediaId === $preferred ? ' selected' : '').'>SVG #'.$mediaId.'</option>';
            }
            if ($view === 'upload' && $canUpload && (in_array($row['state'], ['isolated','quarantined'], true)
                || ($row['state'] === 'review' && $row['policy'] !== \ATF\Assets\Media::SVG_POLICY))) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$mediaId.'">
                    <button name="studio_action" value="media.reprocess_svg">'.$t('asset_recheck').$mediaId.'</button></form>';
            }
        }
        $media = $needsMedia ? $db->write_query("SELECT id FROM {$p}af_atf_media WHERE actor={$actor} AND state='review'
            AND mime<>'image/svg+xml' ORDER BY (id={$preferred}) DESC, id DESC LIMIT 50", true) : null;
        $rasterOptions = '';
        while ($media && ($row = $db->fetch_array($media))) {
            $mediaId = (int)$row['id'];
            $rasterOptions .= '<option value="'.$mediaId.'"'.($mediaId === $preferred ? ' selected' : '').'>#'.$mediaId.'</option>';
        }

        if ($view === 'upload') {
            echo '</section>';
            return;
        }
        if ($view === 'collections') {
            echo '<h3>'.$t('asset_collections').'</h3>'.$form.'>'.$token.'
                <label>'.$t('asset_name').' <input name="name" required maxlength="191"></label>
                <button name="studio_action" value="collection.create">'.$t('asset_collection_create').'</button></form>';
        }
        $collections = $db->write_query("SELECT c.id,c.name,COUNT(i.resource_id) AS members
            FROM {$p}af_atf_collections c LEFT JOIN {$p}af_atf_collection_items i ON i.collection_id=c.id
            GROUP BY c.id,c.name ORDER BY c.id DESC LIMIT 100", true);
        $choices = '';
        $filter = $collectionFilter;
        while ($collections && ($collection = $db->fetch_array($collections))) {
            $collectionId = (int)$collection['id'];
            $choices .= '<option value="'.$collectionId.'"'.($filter === $collectionId ? ' selected' : '').'>'.UI::e($collection['name']).'</option>';
            if ($view !== 'collections') continue;
            $collectionUrl = Admin::url('studio', ['collectionId'=>$collectionId] + $params);
            echo '<p>'.UI::link($collectionUrl, $collection['name'].' ('.$collection['members'].')').'</p>';
            if ($filter === $collectionId) {
                echo $form.'>'.$token.'<input type="hidden" name="collectionId" value="'.$collectionId.'">
                    <label>'.$t('asset_name').' <input name="name" required maxlength="191" value="'.UI::e($collection['name']).'"></label>
                    <button name="studio_action" value="collection.rename">'.$t('catalog_rename').'</button></form>';
            }
        }
        if ($view === 'collections') {
            echo '</section>';
            return;
        }
        $row = $id ? $catalog->resource($id) : null;
        if (!$row && $id) {
            echo '<p role="status" data-atf-empty>'.$t('catalog_empty').'</p></section>';
            return;
        }
        if ($row || in_array($newType, $creatable, true)) {
            $type = $row['type'] ?? $newType;
            $options = match ($type) {
                'svg'=>implode('', $svgOptions), 'background','texture','image'=>$rasterOptions,
                default=>$rasterOptions.implode('', $svgOptions),
            };
            $row ??= ['id'=>0,'type'=>$type,'slug'=>'','origin'=>'custom','state'=>'draft',
                'revision_id'=>null,'revision_no'=>null,'status'=>null,'passport_json'=>null];
            $editParams = $params+$listingContext+($id ? ['resource'=>$id] : ['resource_new'=>$newType]);
            $editForm = '<form class="atf-resource-editor af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1', $editParams)).'"';
            self::resourceEditor($db,$request,$catalog,$row,$options,$choices,$filter,$editParams,$editForm,$token);
            if ($view !== 'compatibility' && !$request->get_input('impact', \MyBB::INPUT_INT)) {
                echo '</section>';
                return;
            }
        }
        $scope = $filter ? " AND EXISTS (SELECT 1 FROM {$p}af_atf_collection_items ci
            WHERE ci.resource_id=r.id AND ci.collection_id={$filter})" : '';
        $filters = [
            'search'=>$request->get_input('search'), 'tag'=>$request->get_input('tag'),
            'resourceType'=>$pick ?: $request->get_input('resourceType'), 'resourceState'=>$request->get_input('resourceState'),
            'collectionId'=>$filter,
            'resourceView'=>$request->get_input('resourceView') === 'table' ? 'table' : 'cards',
            'resourceSort'=>$request->get_input('resourceSort'),
            'compatibleOnly'=>$family > 0 && $request->get_input('compatibleOnly') === '1' ? '1' : '',
        ];
        if ($view !== 'compatibility' && !$request->get_input('reviewFamily', \MyBB::INPUT_INT)
            && !$request->get_input('impact', \MyBB::INPUT_INT)) {
            echo '<div class="atf-library-results">';
            echo '<form method="get" class="atf-catalog-toolbar">';
            foreach (['module'=>'advancedfunctionality','af_view'=>'adaptivethemeframework','atf_tab'=>'studio'] + $params as $key=>$value) {
                if ($key !== 'collectionId') echo '<input type="hidden" name="'.$key.'" value="'.UI::e((string)$value).'">';
            }
            echo '<fieldset class="atf-catalog-group"><legend>'.$t('catalog_group_filters').'</legend>';
            echo '<label>'.$t('catalog_search').' <input name="search" maxlength="120" value="'.UI::e($filters['search']).'"></label>'
                .'<label>'.$t('catalog_tags').' <input name="tag" maxlength="120" value="'.UI::e($filters['tag']).'"></label>';
            foreach (['resourceType'=>$types,'resourceState'=>['draft','validated','available','deprecated','archived','quarantined']] as $name=>$values) {
                echo '<label>'.$t('catalog_'.$name).' <select name="'.$name.'"><option value="">'.$t('asset_all').'</option>';
                foreach ($values as $value) {
                    echo '<option value="'.$value.'"'.($filters[$name] === $value ? ' selected' : '').'>'
                        .($name === 'resourceType' ? self::typeLabel($value) : UI::e(StudioText::state($value))).'</option>';
                }
                echo '</select></label>';
            }
            if ($choices !== '') {
                echo '<label>'.$t('asset_collections').' <select name="collectionId"><option value="0">'
                    .$t('asset_all').'</option>'.$choices.'</select></label>';
            }
            if ($group === 'frames') {
                echo '<label>'.$t('svg_role').' <select name="decorRole"><option value="">'.$t('asset_all').'</option>';
                foreach (\ATF\Assets\Decoration::ROLES as $role) {
                    echo '<option value="'.$role.'"'.($decorRole === $role ? ' selected' : '').'>'.$t('svg_role_'.$role).'</option>';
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
            echo '</fieldset><button>'.$t('catalog_search').'</button> '.UI::link(Admin::url('studio',['collectionId'=>0]+$params),StudioText::raw('library_clear_filters')).'</form>';
            $compatible = null;
            if ($pick !== '' || $filters['compatibleOnly'] === '1') {
                require_once dirname(__DIR__).'/Assets/Compatibility.php';
                $compatible = $family > 0 ? array_keys(array_filter(
                    (new \ATF\Assets\Compatibility($catalog))->matrix($family,true),
                    static fn(array $entry): bool => $pick !== '' ? $entry['selectable'] : ($entry['technical'] && $entry['artistic'] === 'compatible'))) : [];
            }
            $resources = $catalog->listing($filters['resourceType'], $filters['resourceState'], $filters['search'],
                $filters['tag'], $filter, $request->get_input('resourceBefore', \MyBB::INPUT_INT), $filters['resourceSort'],$compatible,$types,$decorRole);
            echo $form.' id="atf-catalog-tags">'.$token.'<label>'.$t('catalog_tags').' <input name="tags" required maxlength="512"></label>
                <button name="studio_action" value="asset.tags">'.$t('catalog_batch_tags').'</button></form>';
            $table = $filters['resourceView'] === 'table';
            if ($table) {
                echo '<div class="atf-studio-table-scroll" role="region" tabindex="0" aria-label="'
                    .UI::e($GLOBALS['lang']->atf_studio_catalog_library).'"><table class="general"><thead><tr>';
                foreach (['catalog_select','asset_name','asset_type','catalog_resourceState','catalog_history'] as $key) echo '<th>'.$t($key).'</th>';
                echo '</tr></thead><tbody>';
            } else {
                echo '<div class="atf-asset-cards">';
            }
            foreach (array_slice($resources, 0, 50) as $row) {
                $passport = json_decode($row['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
                $name = $passport['name'] ?? $row['slug'];
                $type = self::typeLabel($row['type']);
                $state = UI::e(StudioText::state($row['status'] ?? $row['state']));
                $version = $row['revision_no'] ? 'v'.(int)$row['revision_no'] : $t('catalog_no_revision');
                $url = Admin::url('studio', $params+$filters+['resource'=>(int)$row['id'],'inspectRevision'=>(int)$row['revision_id'],'decorRole'=>$decorRole]);
                $select = $pick === '' ? '' : '<button type="button" data-atf-pick-revision="'.(int)$row['revision_id'].'">'.$t('asset_choose').'</button>';
                $editUrl = $row['type'] === 'palette' && isset($passport['legacyKey'])
                    ? Admin::libraryProviderUrl('presets', ['atf_preset'=>$passport['legacyKey']]) : $url;
                $edit = $row['origin'] !== 'system' || $editUrl !== $url
                    ? UI::link($editUrl, StudioText::raw('catalog_edit_resource'), true) : '';
                if ($table) {
                    echo '<tr><td>'.self::tagCheckbox($row).'</td><td>'.UI::link($url, $name).$edit.$select.'</td><td>'
                        .$type.'</td><td>'.$state.'</td><td>'.$version.'</td></tr>';
                    continue;
                }
                echo '<article class="af-acp-panel atf-studio-resource-card">';
                self::thumbnailCard($row,$passport);
                echo '<h3>'.UI::e($name).'</h3><p>'.$type.' · '.$state.' · '.$version.'</p><div class="af-acp-actions">'
                    .($edit ?: UI::link($url, StudioText::raw('catalog_history'), true))
                     . $select.self::tagCheckbox($row).'</div></article>';
            }
            $providerCount = 0;
            if ($pick === '' && $compatible === null && !$filter && !$filters['tag']
                && !$request->get_input('resourceBefore', \MyBB::INPUT_INT)) {
                $providerCount = self::legacyRows($catalog,$types,$filters,$table);
            }
            echo $table ? '</tbody></table></div>' : '</div>';
            if (!$resources && !$providerCount) echo '<p role="status" data-atf-empty>'.$t('catalog_empty').'</p>';
            if (count($resources) > 50) {
                echo UI::link(Admin::url('studio', $params+$filters+['resourceBefore'=>(int)$resources[49]['id'],'decorRole'=>$decorRole]),
                    StudioText::raw('catalog_more'));
            }
            echo '</div>';
            if ($pick === '' && $group === 'fonts') {
                Admin::renderLibraryProvider('fonts');
            }
            echo '</section>';
            return;
        }
        $reviewFamily = $request->get_input('reviewFamily', \MyBB::INPUT_INT) ?: $family;
        $paletteReview = $filters['resourceType'] === 'palette';
        $revisionFilter = max(0, $request->get_input('inspectRevision', \MyBB::INPUT_INT));
        $families = $db->write_query("SELECT f.id,f.slug,f.origin,f.name,c.artistic,c.enabled FROM {$p}af_atf_families f
            LEFT JOIN {$p}af_atf_compatibility c ON c.family_id=f.id AND c.resource_revision_id={$revisionFilter}
            WHERE f.status IN ('draft','active') ORDER BY (f.origin='system') DESC,f.name LIMIT 100", true);
        echo '<details open><summary>'.$t('catalog_compatibility').'</summary><div class="af-acp-actions">';
        $seeded = [];
        while ($families && ($item = $db->fetch_array($families))) {
            if ($item['origin'] === 'system') $seeded[$item['slug']] = true;
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+$filters+[
                'library_view'=>'compatibility','reviewFamily'=>(int)$item['id'],'resource'=>$request->get_input('resource', \MyBB::INPUT_INT),
                'inspectRevision'=>$request->get_input('inspectRevision', \MyBB::INPUT_INT),
            ]), $item['name'].($revisionFilter ? ' · '.StudioText::state($item['artistic'] ?? 'unreviewed').' · '
                .StudioText::raw(!empty($item['enabled']) ? 'choice_allowed' : 'choice_hidden') : ''), (int)$item['id'] === $reviewFamily).' ';
        }
        echo '</div>';
        if ($families) {
            $missing = array_diff_key(af_atf_visual_family_registry(), $seeded);
            if ($missing) {
                echo '<p>'.$t('compatibility_migration_pending').'</p><ul>';
                foreach ($missing as $profile) echo '<li>'.UI::e($profile['label']).'</li>';
                echo '</ul>';
                if (StudioV1::allowed('security') && StudioV1::allowed('create')) {
                    echo UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'migration']),
                        StudioText::raw('compatibility_migration_open'));
                }
            }
        }
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        if ($reviewFamily < 1) {
            echo '<p>'.$t('catalog_compatible_family').'</p></details></section>';
            return;
        }
        if ($paletteReview && !$request->get_input('inspectRevision', \MyBB::INPUT_INT)) {
            $mapped = $catalog->legacyPaletteRevisions();
            foreach (af_atf_config_library('presets')['library']['records'] as $key=>$record) {
                if (isset($mapped[$key])) continue;
                $facts = af_atf_preset_theme($record,false);
                echo $form.'>'.$token.'<span class="atf-asset-swatch" aria-hidden="true" style="background:'.UI::e($facts['main']).'"></span>'
                    .UI::e($facts['label']).'<input type="hidden" name="familyId" value="'.$reviewFamily.'">'
                    .'<input type="hidden" name="legacyPreset" value="'.UI::e($key).'">'
                    .'<button name="studio_action" value="compatibility.prepare">'.$t('asset_test').'</button></form>';
            }
        }
        $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix($reviewFamily, true);
        $typeFilter = in_array($filters['resourceType'],Catalog::TYPES,true) ? $filters['resourceType'] : '';
        $term = $db->escape_string($filters['search']);
        echo '<form method="get" action="index.php">';
        foreach (['module'=>'advancedfunctionality','af_view'=>'adaptivethemeframework','atf_tab'=>'studio',
                'studio_area'=>'library','library_view'=>'compatibility','reviewFamily'=>$reviewFamily,
                'resource'=>$id,'inspectRevision'=>$revisionFilter,'snapshot'=>$snapshot,'resourceType'=>$typeFilter] as $key=>$value) {
            echo '<input type="hidden" name="'.$key.'" value="'.UI::e((string)$value).'">';
        }
        echo '<label>'.$t('catalog_search').' <input name="search" value="'.UI::e($filters['search']).'"></label> '
            .'<button type="submit">'.$t('catalog_search').'</button></form>';
        $rows = $db->write_query("SELECT v.id,v.passport_json,r.slug,r.type,c.technical,c.reason,c.overrides,c.artistic,c.edit_version,c.enabled,c.choice_order
            FROM {$p}af_atf_resource_revisions v JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_compatibility c ON c.resource_revision_id=v.id AND c.family_id={$reviewFamily}
            WHERE v.status IN ('draft','validated','available') AND r.state NOT IN ('archived','quarantined')
            ".($revisionFilter ? "AND v.id={$revisionFilter}" : '')."
            ".($id ? "AND r.id={$id}" : '')." ".($typeFilter !== '' ? "AND r.type='{$typeFilter}'" : '')."
            ".($term !== '' ? "AND (r.slug LIKE '%{$term}%' OR JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.name')) LIKE '%{$term}%')" : '')."
            {$scope} ORDER BY v.id DESC LIMIT 100", true);
        while ($rows && ($row = $db->fetch_array($rows))) {
            $revision = (int)$row['id'];
            if ($request->get_input('impact', \MyBB::INPUT_INT) === $revision) {
                $impact = (new Catalog($db))->impact($revision);
                echo '<p>'.$t('asset_revision').$revision.' · '.UI::e(StudioText::state($impact['status'])).' · '.$t('asset_dependents').' '.(int)$impact['dependents']
                    .' · '.$t('asset_pins').' '.(int)$impact['pins'].' · '.$t('asset_membership').' '.(int)$impact['collections']
                    .' · '.$t('asset_shared').' '.(int)$impact['shared'].'</p>';
            } else {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['library_view'=>'compatibility','impact'=>$revision,'reviewFamily'=>$reviewFamily]),
                    $t('asset_links').$revision);
            }
            $passport = json_decode($row['passport_json'],true,64,JSON_THROW_ON_ERROR);
            $accent = $passport['colors']['color.accent'] ?? '';
            echo $form.'>'.$token.(af_atf_preset_hex($accent)
                ? '<span class="atf-asset-swatch" aria-hidden="true" style="background:'.UI::e($accent).'"></span>' : '')
                .UI::e($passport['name'] ?? $row['slug']).' · #'.(int)$row['id'].'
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
                    <label>'.$t('asset_reason').' <input name="reason" required maxlength="191" value="'.UI::e($row['reason']).'"></label>'
                    .(in_array($row['type'],\ATF\Assets\Compatibility::ROLES,true) ? self::choiceFields((bool)$row['enabled'],(int)$row['choice_order']) : '').'
                    <button name="studio_action" value="compatibility.review">'.$t('asset_review').'</button>';
            }
            echo '</form>';
        }
        echo '</details></section>';
    }
    private static function legacyRows(Catalog $catalog, array $types, array $filters, bool $table): int
    {
        $items = [];
        foreach (['palette'=>'presets','background'=>'backgrounds'] as $kind=>$provider) {
            if (!in_array($kind,$types,true) || ($filters['resourceType'] !== '' && $filters['resourceType'] !== $kind)) continue;
            $mapped = $catalog->legacyChoiceRevisions($kind);
            $records = af_atf_config_library($provider)['library']['records'] ?? [];
            foreach ($records as $key=>$record) {
                if (isset($mapped[$key])) continue;
                $enabled = !empty($record['enabled']);
                if ($filters['resourceState'] !== '' && ($filters['resourceState'] !== 'available' || !$enabled)) continue;
                $preview = '';
                if ($kind === 'palette') {
                    $preset = af_atf_preset_theme($record,af_atf_style_policy()['english']);
                    $name = $preset['label'];
                    $preview = '<div class="atf-resource-swatches" aria-hidden="true">';
                    foreach (['main','light','dark'] as $color) {
                        if (af_atf_preset_hex($preset[$color])) $preview .= '<span style="background:'.UI::e($preset[$color]).'"></span>';
                    }
                    $preview .= '</div>';
                } else {
                    $name = $record['label'];
                    $image = $record['thumbnail'] ?: $record['image'];
                    if (af_atf_background_file($image)) {
                        $preview = '<img class="atf-asset-thumbnail" loading="lazy" alt="" src="'.UI::e(af_atf_style_url($image)).'">';
                    }
                }
                $term = $filters['search'];
                if ($term !== '' && mb_stripos($name.' '.$key,$term) === false) continue;
                if ($preview === '') $preview = '<span class="atf-asset-type-icon">'.UI::icon(self::typeIcon($kind)).'</span>';
                $url = Admin::libraryProviderUrl($provider,[$kind === 'palette' ? 'atf_preset' : 'atf_background'=>$key]);
                $items[] = compact('name','preview','url','kind','enabled');
            }
        }
        if ($filters['resourceSort'] === 'name') {
            usort($items, static fn(array $a,array $b): int => strcasecmp($a['name'],$b['name']));
        } elseif ($filters['resourceSort'] === 'newest') {
            $items = array_reverse($items);
        }
        foreach ($items as $row) {
            $label = StudioText::label($row['enabled'] ? 'library_source_active' : 'library_source_disabled');
            $type = self::typeLabel($row['kind']);
            $edit = UI::link($row['url'],StudioText::raw('catalog_edit_resource'));
            $link = UI::link($row['url'],$row['name']).$edit;
            if ($table) {
                echo '<tr><td>'.$row['preview'].'</td><td>'.$link.'</td><td>'.$type.'</td><td>'.$label.'</td><td>'
                    .StudioText::label('library_source_record').'</td></tr>';
            } else {
                echo '<article class="af-acp-panel atf-studio-resource-card">'.$row['preview'].'<h3>'.UI::e($row['name']).'</h3>'
                    .'<p>'.$type.' · '.$label.'</p>'.$edit.'</article>';
            }
        }
        return count($items);
    }

    private static function thumbnailCard(array $row, array $passport): void
    {
        if (!empty($passport['media']['bytes']) && $passport['media']['bytes'] <= 4194304 && in_array($row['status'],['available','validated'],true)) {
            echo '<img class="atf-asset-thumbnail" loading="lazy" decoding="async" alt="" src="'.UI::e(
                Admin::url('studio_v1',['studio_action'=>'asset.thumbnail','revisionId'=>(int)$row['revision_id'],'image'=>1])).'">';
            return;
        }
        if ($row['type'] === 'material' && isset($passport['material'],$passport['effect'])) {
            require_once dirname(__DIR__).'/Components/Recipe.php';
            try {
                $material = (object)$passport['material'];
                \ATF\Components\Recipe::validate('catalog',$material,(object)$passport['effect']);
                $texture = $material->texture->resourceRevisionId ?? 0;
                $url = $texture ? Admin::url('studio_v1',['studio_action'=>'asset.thumbnail','revisionId'=>$texture,'image'=>1]) : '';
                echo '<span class="atf-library-material-sample" aria-hidden="true" style="'
                    .UI::e(\ATF\Components\Recipe::appearance($material,$url)).'"></span>';
                return;
            } catch (DomainException) {
                // Older resources still have their stored colour swatches.
            }
        }
        $colors = $passport['colors'] ?? (isset($passport['material'])
            ? array_intersect_key($passport['material'], ['base'=>1,'highlight'=>1,'shadow'=>1])
            : (isset($passport['value']) ? [$passport['value']] : []));
        $colors = array_filter($colors, static fn($color): bool => is_string($color) && preg_match('/^#[a-f0-9]{6}$/iD',$color));
        if ($colors) {
            echo '<div class="atf-resource-swatches" aria-hidden="true">';
            foreach (array_slice($colors,0,6) as $color) echo '<span style="background-color:'.$color.'"></span>';
            echo '</div>';
        } elseif (isset($passport['font']['family'])) {
            echo '<p class="atf-library-font-sample">'.UI::e($passport['font']['family']).'</p>';
        } elseif (isset($passport['visual']['family'])) {
            echo af_atf_family_thumbnail($passport['visual']['family']);
        } else {
            echo '<span class="atf-asset-type-icon">'.UI::icon(self::typeIcon($row['type'])).'</span>';
        }
    }

    private static function frameParts(object $request, array $params): void
    {
        require_once dirname(__DIR__).'/Frames/Geometry.php';
        $t = [StudioText::class,'label'];
        $families = af_atf_previewable_visual_families();
        $family = $request->get_input('partsFamily');
        if (!isset($families[$family])) $family = array_key_first($families);
        if ($family === null) return;
        $types = ['corner','horizontal','vertical','center','separator','ornament'];
        $kind = $request->get_input('partsKind');
        echo '<form class="af-acp-actions" method="get">';
        foreach (['module'=>'advancedfunctionality','af_view'=>'adaptivethemeframework','atf_tab'=>'studio',
            'library_view'=>'frame_parts']+$params as $key=>$value) {
            echo '<input type="hidden" name="'.UI::e($key).'" value="'.UI::e((string)$value).'">';
        }
        echo '<label>'.$t('recipe_family').' <select name="partsFamily">';
        foreach ($families as $slug=>$entry) {
            echo '<option value="'.UI::e($slug).'"'.($slug === $family ? ' selected' : '').'>'
                .UI::e($entry['label']).'</option>';
        }
        echo '</select></label> <label>'.$t('svg_role').' <select name="partsKind"><option value="">'.$t('asset_all').'</option>';
        foreach ($types as $type) {
            $name = match ($type) {
                'separator' => 'frame_parts_separator',
                'ornament' => 'catalog_type_ornament',
                default => 'svg_role_'.$type,
            };
            echo '<option value="'.$type.'"'.($type === $kind ? ' selected' : '').'>'.$t($name).'</option>';
        }
        echo '</select></label> <button>'.$t('catalog_search').'</button></form>';
        echo \ATF\Frames\Geometry::sprite($family)['markup'].'<div class="atf-asset-cards atf-bundled-frame-parts">';
        foreach (\ATF\Frames\Geometry::resources($family) as $part=>$entry) {
            if (in_array($kind, $types, true) && $entry['kind'] !== $kind) continue;
            echo '<figure class="af-acp-panel"><svg aria-hidden="true" viewBox="'.UI::e(implode(' ',$entry['viewBox']))
                .'"><use href="#'.UI::e($entry['symbol']).'"></use></svg><figcaption>'.UI::e($part).'</figcaption></figure>';
        }
        echo '</div>';
    }

    private static function uploadForm(object $db, string $form, string $token, bool $enabled, string $type = ''): void
    {
        $t = [StudioText::class, 'label'];
        $queue = $enabled ? \ATF\Infrastructure\QueueReadiness::inspect($db) : null;
        if (!$enabled || $queue['issues']) {
            echo '<p role="status">'.$t('asset_upload_blocked').' '.$t('asset_upload_available').'</p>';
            if (StudioV1::allowed('security')) {
                echo UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'readiness']), StudioText::raw('diag_recheck'));
            }
            return;
        }
        $formats = \ATF\Infrastructure\Environment::mediaTypes();
        if (is_array($queue['environment']['mediaTypes'] ?? null)) {
            $formats = array_intersect($formats, $queue['environment']['mediaTypes']);
        }
        $formats = match ($type) {
            'svg' => array_intersect($formats, ['image/svg+xml']),
            'background','image','texture' => array_diff($formats, ['image/svg+xml']),
            default => $formats,
        };
        if (!$formats) {
            echo '<p role="status">'.$t('diag_media_codecs').'</p>';
            return;
        }
            echo '<details><summary>'.$t('asset_quarantine').'</summary>'.$form.' enctype="multipart/form-data">'.$token.'
            <label>'.$t('asset_upload_file').' <input type="file" name="media" required accept="'.UI::e(implode(',', $formats)).'"></label>
            <details><summary>'.$t('asset_cropping').'</summary>
            <p>'.$t('asset_crop_help').'</p>
            <label>'.$t('asset_width').' <input name="cropWidth" type="number" min="0" max="4096" value="0" required></label>
            <label>'.$t('asset_height').' <input name="cropHeight" type="number" min="0" max="4096" value="0" required></label>
            <label>X <input name="focusX" type="number" min="0" max="100" value="50" required></label>
            <label>Y <input name="focusY" type="number" min="0" max="100" value="50" required></label>
            <label>'.$t('asset_quality').' <input name="quality" type="number" min="30" max="100" value="88" required></label></details>
            <button name="studio_action" value="media.submit">'.$t('asset_quarantine').'</button></form></details>';
    }

    public static function acceptedMedia(string $derivative, int $snapshot = 0): void
    {
        $accepted = json_decode($derivative, true, 32, JSON_THROW_ON_ERROR)['admitted'] ?? [];
        if (!empty($accepted['resourceId'])) {
            echo UI::link(Admin::url('studio', ['studio_area'=>'library', 'snapshot'=>$snapshot,
                'resource'=>(int)$accepted['resourceId'], 'inspectRevision'=>(int)($accepted['revisionId'] ?? 0)]),
                StudioText::raw('media_auto_accepted'));
        }
    }

    public static function mediaPreview(array $facts, string $bytes): void
    {
        $t = [StudioText::class, 'label'];
        echo '<figure class="atf-reviewed-media"><fieldset aria-label="'.$t('recipe_preview').'">';
        foreach (['light','dark','transparent'] as $mode) {
            echo '<label><input type="radio" name="preview_background" value="'.$mode.'"'
                .($mode === 'transparent' ? ' checked' : '').'> '.$t('media_preview_'.$mode).'</label> ';
        }
        echo '</fieldset><fieldset aria-label="'.$t('zoom_scale').'">';
        foreach ([50,100,200] as $size) {
            echo '<label><input type="radio" name="preview_scale" value="'.$size.'"'
                .($size === 100 ? ' checked' : '').'> '.$size.'%</label> ';
        }
        echo '</fieldset><div class="atf-reviewed-media-viewport"><img alt="" src="'.UI::e(
            'data:'.$facts['mime'].';base64,'.base64_encode($bytes)).'"></div><figcaption>'
            .UI::e($facts['mime']).' · '.(int)($facts['width'] ?? 0).' × '.(int)($facts['height'] ?? 0)
            .'<details><summary>'.$t('catalog_technical').'</summary><pre>'.UI::e(json_encode(
                $facts, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</pre></details></figcaption></figure>';
    }

    private static function resourceEditor(object $db, object $request, Catalog $catalog, array $row, string $options,
        string $choices, int $filter, array $params, string $form, string $token): void
    {
        $t = [StudioText::class, 'label'];
        $id = (int)$row['id'];
        $type = $row['type'];
        $passport = json_decode($row['passport_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
        echo '<h3>'.($id ? UI::e($passport['name'] ?? $row['slug']) : $t('asset_create')).' · '.self::typeLabel($type).'</h3>';
        if ($id && !$row['revision_no']) echo '<p role="status">'.$t('catalog_no_revision').'</p>';
        if ($id && (($passport['media']['mime'] ?? '') === 'image/svg+xml'
            || (!$row['revision_no'] && in_array($type, ['svg','ornament','icon'], true)))) {
            echo UI::link(Admin::url('studio',$params+['library_view'=>'svg_studio']),StudioText::raw('svg_studio'));
        }
        if ($id && in_array($type,Catalog::MEDIA_TYPES,true)) {
            $p = TABLE_PREFIX;
            $binding = $db->write_query("SELECT id,parent_id FROM {$p}af_atf_files WHERE resource_id={$id} ORDER BY id LIMIT 1",true);
            if ($binding && ($file = $db->fetch_array($binding))) {
                echo UI::link(Admin::url('studio',['studio_area'=>'library','library_view'=>'files','fileEntry'=>(int)$file['id'],
                    'fileFolder'=>(int)$file['parent_id']]+array_intersect_key($params,['snapshot'=>true])),StudioText::raw('files_title'));
            }
        }
        if ($id && $row['revision_id'] && !in_array($type, ['css','javascript'], true)) {
            echo UI::link(Admin::url('studio',$params+['library_view'=>'compatibility','inspectRevision'=>(int)$row['revision_id']]),
                StudioText::raw('choice_families'));
        }
        if (isset($passport['legacyKey']) && in_array($type, ['palette','background'], true)) {
            $isPalette = $type === 'palette';
            echo '<p>'.$t('library_legacy_revision').'</p>'
                .UI::link(Admin::libraryProviderUrl($isPalette ? 'presets' : 'backgrounds',
                    [$isPalette ? 'atf_preset' : 'atf_background'=>$passport['legacyKey']]), StudioText::raw('library_legacy_source'));
        }
        if ($id && $row['origin'] === 'custom' && StudioV1::allowed('delete')) {
            $archived = $row['state'] === 'archived';
            echo $form.'><input type="hidden" name="resourceId" value="'.$id.'">'
                .'<input type="hidden" name="resourceVersion" value="'.(int)$row['revision_no'].'">'.$token
                .'<label><input type="checkbox" name="confirmLifecycle" value="1" required> '.$t('catalog_confirm').'</label> ';
            foreach ($archived ? ['restore','delete'] : ['archive'] as $action) {
                echo '<button name="studio_action" value="asset.'.$action.'">'.$t('library_'.$action).'</button> ';
            }
            echo '</form>';
        }
        $canEdit = $row['origin'] !== 'system' && !in_array($type, ['css','javascript'], true)
            && !in_array($row['state'], ['archived','quarantined'], true)
            && ($type !== 'template' || StudioV1::allowed('templates'));
        $draftId = $request->get_input('snapshot', \MyBB::INPUT_INT);
        $draftConfig = in_array($type,['frame','recipe'],true) ? self::draftConfiguration($db,$draftId) : [];
        $compositions = $draftConfig['frames'] ?? [];
        if ($canEdit && in_array($type, Catalog::MEDIA_TYPES, true)) {
            $upload = '<form method="post" class="af-acp-panel" action="'.UI::e(Admin::url('studio_v1',
                $params + ['media_context'=>'resource'])).'"';
            self::uploadForm($db, $upload, $token, StudioV1::mediaEnabled(), $type);
            $preferred = max(0, $request->get_input('mediaId', \MyBB::INPUT_INT));
            if ($preferred) {
                $p = TABLE_PREFIX;
                $actor = (int)$request->user['uid'];
                $result = $db->write_query("SELECT o.state,o.diagnostic_id,m.state AS media_state,m.derivative
                    FROM {$p}af_atf_operations o JOIN {$p}af_atf_media m ON m.id=o.target AND m.actor=o.actor
                    WHERE o.actor={$actor} AND o.target={$preferred} AND o.kind IN ('raster','svg_inspect')
                    ORDER BY o.id DESC LIMIT 1", true);
                $job = $result ? $db->fetch_array($result) : null;
                if ($job) {
                    echo '<p role="status">#'.$preferred.' · '.UI::e(StudioText::state($job['state']))
                        .' · '.UI::e($job['diagnostic_id']).' '
                        .UI::link(Admin::url('studio', $params + ['mediaId'=>$preferred]), StudioText::raw('media_preview_refresh')).'</p>';
                    if ($job['media_state'] === 'accepted') self::acceptedMedia($job['derivative'], $draftId);
                    if ($job['media_state'] === 'review' && str_contains($options, 'value="'.$preferred.'" selected')) {
                        try {
                            [$facts,$bytes] = \ATF\Assets\Media::configured($db)->inspect($preferred,$actor);
                            self::mediaPreview($facts,$bytes);
                        } catch (\Throwable) {
                            echo '<p role="status">'.$t('catalog_media_choose').'</p>';
                        }
                    }
                }
            }
            if (!empty($row['revision_id']) && !empty($passport['media'])) self::thumbnailCard($row,$passport);
        }
        if ($canEdit && in_array($type, Catalog::MEDIA_TYPES, true)
            && empty($passport['media']) && (!StudioV1::mediaEnabled() || $options === '')) {
            echo '<p role="status">'.$t(StudioV1::mediaEnabled() ? 'catalog_media_choose' : 'asset_upload_blocked').'</p>';
            $canEdit = false;
        }
        if ($canEdit) {
            echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                <input type="hidden" name="resourceVersion" value="'.(int)$row['revision_no'].'">
                <input type="hidden" name="type" value="'.UI::e($type).'">';
            if (!$id) {
                echo '<input type="hidden" name="createWithContent" value="1">';
            }
            echo '<fieldset><legend>'.$t('catalog_content').'</legend><label>'.$t('asset_name')
                .' <input name="asset_name" maxlength="191" required value="'.UI::e($passport['name'] ?? $row['slug']).'"></label>';
            if (!$id) {
                echo '<label>'.$t('asset_id').' <input name="slug" required maxlength="96" pattern="[a-z][a-z0-9._\x2d]{0,95}"'
                    .' aria-describedby="atf-resource-slug"></label><small id="atf-resource-slug">'.$t('catalog_slug_hint').'</small>';
            }
            self::fields($type, $passport, $options, $catalog,$draftId);
            echo '</fieldset><details'.($type === 'icon-set' ? ' open' : '').'><summary>'.$t('catalog_properties').'</summary>';
            echo '<label>'.$t('catalog_description').' <textarea name="description" maxlength="4096">'
                .UI::e($passport['description'] ?? '').'</textarea></label>';
            echo '<label>'.$t('catalog_tags').' <input name="tags" value="'.UI::e(implode(', ', $passport['tags'] ?? [])).'"></label>';
            if (!empty($passport['dependencies'])) {
                echo '<p>'.$t('catalog_fork_edges').'</p>';
            }
            $dependencies = array_unique(array_column($passport['dependencies'] ?? [],'revisionId'));
            echo '<input type="hidden" name="structuredDependencies" value="1"><label>'.$t('catalog_parts')
                .' <select name="dependencyRevisions[]" multiple>';
            $candidates = array_filter($catalog->listing($type === 'icon-set' ? 'icon' : '','','','',0,0),
                static fn(array $row): bool => in_array($row['status'],['validated','available'],true));
            $seen = [];
            foreach ($candidates as $candidate) {
                if ((int)$candidate['id'] === $id) continue;
                $revision = (int)$candidate['revision_id'];
                $seen[$revision] = true;
                echo '<option value="'.$revision.'"'.(in_array($revision,$dependencies,true) ? ' selected' : '').'>'
                    .UI::e(json_decode($candidate['passport_json'] ?? '{}',true,64,JSON_THROW_ON_ERROR)['name'] ?? $candidate['slug']).'</option>';
            }
            foreach ($dependencies as $revision) {
                if (!isset($seen[$revision])) echo '<option selected value="'.(int)$revision.'">#'.(int)$revision.'</option>';
            }
            echo '</select></label>';
            if ($compositions) {
                echo '<input type="hidden" name="compositionSnapshot" value="'.$draftId.'">
                    <input type="hidden" name="compositionDigest"><label>'.$t('recipe_frame').'
                    <select name="compositionRole" data-atf-composition><option value="">'.$t('catalog_none').'</option>';
                foreach ($compositions as $role=>$frame) {
                    $selected = $request->get_input('exportFrame') === $role;
                    echo '<option value="'.UI::e($role).'"'.($selected ? ' selected' : '')
                        .' data-digest="'.($type === 'frame' ? self::frameDigest($draftConfig,$frame)
                            : hash('sha256',json_encode($frame,JSON_THROW_ON_ERROR))).'">'
                        .UI::e($role).'</option>';
                }
                echo '</select></label>';
            }
            echo '</details><details'.(in_array($type, Catalog::MEDIA_TYPES, true) ? ' open' : '').'><summary>'.$t('asset_license').'</summary>';
            foreach (['author','license','source'] as $key) {
                echo '<label>'.$t('asset_'.$key).' <input name="asset_'.$key.'" maxlength="191" required value="'
                    .UI::e($passport[$key] ?? ($key === 'license' ? 'unreviewed' : StudioText::raw('catalog_unspecified'))).'"></label>';
            }
            echo '</details><button name="studio_action" value="'.($id ? 'asset.append' : 'asset.create').'">'
                .$t($id ? 'asset_append' : 'asset_create').'</button></form>';
        }

        if (!$id) return;
        echo '<details'.($request->get_input('inspectRevision', \MyBB::INPUT_INT) ? ' open' : '').'><summary>'.$t('catalog_history').'</summary>';
        self::history($catalog,$request,$params,$form,$token,$id);
        echo '</details><details><summary>'.$t('catalog_resource_actions').'</summary>';
        if ($choices !== '') {
            echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                <select name="collectionId" aria-label="'.$t('asset_collections').'">'.$choices.'</select>
                <button name="studio_action" value="collection.add">'.$t('asset_collect').'</button></form>';
        }
        if ($filter) {
            echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.$id.'">
                <input type="hidden" name="collectionId" value="'.$filter.'">
                <button name="studio_action" value="collection.remove">'.$t('catalog_uncollect').'</button></form>';
        }
        if ($row['revision_id']
            && !isset($passport['packagedPath']) && ($type === 'palette' || !isset($passport['legacyKey']))
            && !in_array($type,['css','javascript'], true) && ($type !== 'template' || StudioV1::allowed('templates'))
            && !in_array($row['status'],['archived','quarantined'], true)) {
            echo $form.'>'.$token.'<input type="hidden" name="revisionId" value="'.(int)$row['revision_id'].'">
                <label>'.$t('asset_id').' <input name="slug" required maxlength="96" pattern="[a-z][a-z0-9._\x2d]{0,95}"></label>
                <button name="studio_action" value="asset.copy">'.$t('catalog_copy').'</button></form>';
        }
        echo '</details>';
    }

    private static function tagCheckbox(array $row): string
    {
        if ($row['origin'] === 'system' || empty($row['revision_id']) || in_array($row['type'],['css','javascript'],true)
            || ($row['type'] === 'template' && !StudioV1::allowed('templates'))
            || in_array($row['status'],['archived','quarantined'],true)) return '';
        return '<input type="checkbox" form="atf-catalog-tags" name="tagRevisions[]" value="'.(int)$row['revision_id']
            .'" aria-label="'.UI::e(StudioText::raw('catalog_select').' '.$row['slug']).'">';
    }

    private static function typeIcon(string $type): string
    {
        foreach (self::GROUPS as [,$icon,$types]) {
            if (in_array($type,$types,true)) return $icon;
        }
        return 'overview';
    }

    private static function typeLabel(string $type): string
    {
        return UI::e(self::typeName($type));
    }

    public static function typeName(string $type): string
    {
        return StudioText::raw(in_array($type, ['palette','background','header'], true)
            ? 'asset_'.$type : 'catalog_type_'.str_replace('-', '_', $type));
    }

    private static function paletteRecord(array $passport): array
    {
        $seed = af_atf_preset_custom_seed();
        $accent = $passport['colors']['color.accent'] ?? null;
        if (af_atf_preset_hex($accent)) $seed['main'] = strtoupper($accent);
        $record = $passport['legacyRecord'] ?? [];
        foreach (['seed_main','seed_light','seed_dark'] as $field) {
            if (af_atf_preset_hex($record[$field] ?? null)) $seed[$field] = strtoupper($record[$field]);
        }
        return af_atf_preset_validate($record, $seed) ?? $seed;
    }

    private static function fields(string $type, array $passport, string $mediaOptions, Catalog $catalog,int $snapshot): void
    {
        $t = [StudioText::class, 'label'];
        if ($type === 'palette') {
            $colors = $passport['colors'] ?? ['color.accent'=>Resolver::core()['color.accent']['default']];
            require_once dirname(__DIR__, 2).'/admin-presets.php';
            Admin::asset('admin.css');
            $record = self::paletteRecord($passport);
            $advanced = '';
            foreach (Resolver::core() as $key=>$rule) {
                if ($key === 'color.accent' || !in_array('palette', $rule['scopes'], true)) continue;
                $label = 'atf_studio_workspace_label_'.str_replace(['.','-'],'_',$key);
                $field = '<div data-atf-palette-color><label>'.UI::e($GLOBALS['lang']->{$label} ?? $key)
                    .' <input type="color" name="'.str_replace('.', '_', $key).'" data-default="'.$rule['default']
                    .'" value="'.UI::e(Resolver::display($colors[$key] ?? $rule['default'])).'"></label> '
                    .'<label><input type="checkbox" name="paletteOverride[]" value="'.$key.'"'
                    .(isset($colors[$key]) ? ' checked' : '').'> '.$t('palette_use_color').'</label></div>';
                $advanced .= $field;
            }
            echo '<div data-atf-palette-editor><fieldset'.\AF_ATF_Admin_Presets::appearanceAttributes($record).'><legend>'.$t('palette_basic').'</legend>'
                .'<input type="hidden" name="paletteSelection" value="1">';
            \AF_ATF_Admin_Presets::appearanceFields($record);
            \AF_ATF_Admin_Presets::preview(af_atf_preset_theme($record, true));
            echo '</fieldset><details><summary>'.$t('palette_advanced').'</summary>'.$advanced.'</details>'
                .'<p>'.$t('palette_inherit_help').'</p></div>';
        } elseif (in_array($type, Catalog::MEDIA_TYPES, true)) {
            $existing = !empty($passport['media']);
            echo '<label>'.$t('asset_upload').' <select name="mediaId"'.($existing ? '' : ' required').'><option value="">'
                .$t($existing ? 'catalog_existing_media' : 'asset_choose').'</option>'.$mediaOptions.'</select></label>';
            if ($type === 'background') {
                $selected = (int)($passport['recommendedPaletteRevision'] ?? 0);
                echo '<label>'.$t('catalog_recommendation').' <select name="recommendedPalette"><option value="">'.$t('catalog_none').'</option>';
                $seen = false;
                foreach ($catalog->listing('palette','','','',0,0) as $row) {
                    $revision = (int)$row['revision_id'];
                    if (!$revision || !$catalog->eligible($revision,true)) continue;
                    $seen = $seen || $selected === $revision;
                    echo '<option value="'.$revision.'"'.($revision === $selected ? ' selected' : '').'>'
                        .UI::e($row['slug'].' · v'.$row['revision_no']).'</option>';
                }
                if ($selected && !$seen) echo '<option value="'.$selected.'" selected>#'.$selected.'</option>';
                echo '</select></label>';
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
        } elseif (in_array($type,['effect','animation'],true)) {
            require_once __DIR__.'/AnimationEditor.php';
            echo '<input type="hidden" name="managedEffect" value="1">';
            $effect = isset($passport['effect']) ? \ATF\Families\VisualPolicy::fromAsset($passport) : [];
            AnimationEditor::controls($effect);
        } elseif (in_array($type, ['material','recipe'], true)) {
            require_once dirname(__DIR__).'/Components/Recipe.php';
            $options = [];
            if ($type !== 'material') $options = ['trigger'=>\ATF\Components\Recipe::TRIGGERS,
                'easing'=>\ATF\Components\Recipe::EASING,'direction'=>['normal','reverse','alternate']];
            if (in_array($type,['material','recipe'],true)) $options = ['mode'=>\ATF\Components\Recipe::MODES]+$options;
            foreach ($options as $key=>$values) {
                $selected = $passport['material'][$key] ?? $passport['effect'][$key] ?? '';
                echo '<label>'.$t('recipe_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) echo '<option value="'.UI::e($value).'"'.($value === $selected ? ' selected' : '').'>'
                    .($key === 'mode' ? $t('material_mode_'.$value) : UI::e($value)).'</option>';
                echo '</select></label> ';
            }
            if (in_array($type,['material','recipe'],true)) {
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
                    $texturePassport = json_decode($row['passport_json'] ?? '{}',true,64,JSON_THROW_ON_ERROR);
                    echo '<option value="'.$id.'"'.($id === $chosen ? ' selected' : '').'>'.UI::e($texturePassport['name'] ?? $row['slug']).'</option>';
                }
                if ($chosen && !isset($found[$chosen])) echo '<option selected value="'.(int)$chosen.'">#'.(int)$chosen.'</option>';
                echo '</select></label>';
                require_once __DIR__.'/MaterialEditor.php';
                MaterialEditor::controls((object)($passport['material'] ?? []),$snapshot);
            }
            if ($type !== 'material') {
                foreach (['duration'=>[1800,200,10000],'delay'=>[0,0,5000],'intensity'=>[0,0,100],'iterations'=>[1,1,10]] as $key=>[$default,$min,$max]) {
                    echo '<label>'.$t('recipe_'.$key).' <input name="'.$key.'" type="number" required min="'.$min.'" max="'.$max
                        .'" value="'.(int)($passport['effect'][$key] ?? $default).'"></label> ';
                }
            }
        } elseif ($type === 'template' && StudioV1::allowed('templates')) {
            require_once dirname(__DIR__).'/Components/Layout.php';
            require_once __DIR__.'/ComponentEditor.php';
            $components = [];
            foreach (\ATF\Components\VisualContract::catalog() as $id=>$entry) {
                $contract = $entry['contract'];
                if ($entry['active'] && $contract['criticality'] === 'presentation' && $contract['type'] !== 'primitive') {
                    $components[$id] = $contract;
                }
            }
            $preferred = $passport['template']['component'] ?? '';
            $current = isset($components[$preferred]) ? $preferred : array_key_first($components);
            echo '<input type="hidden" name="structuredSlots" value="1">'
                .'<label>'.$t('catalog_component').' <select name="templateComponent" data-atf-library-template>';
            foreach ($components as $id=>$contract) {
                echo '<option value="'.UI::e($id).'"'.($current === $id ? ' selected' : '').'>'
                    .UI::e(ComponentEditor::name($id,$contract)).'</option>';
            }
            echo '</select></label>';
            foreach ($components as $id=>$contract) {
                $slots = array_keys($contract['slots']);
                $positions = $preferred === $id ? ($passport['template']['slots'] ?? $slots) : $slots;
                $movable = array_diff_key($contract['slots'],array_filter($contract['slots'],static fn(array $slot): bool => !empty($slot['protected'])));
                echo '<fieldset data-atf-library-slots="'.UI::e($id).'"'.($current !== $id ? ' hidden disabled' : '').'>'
                    .'<legend>'.$t('expert_slots').'</legend>';
                foreach ($slots as $position=>$slot) {
                    if (!empty($contract['slots'][$slot]['protected'])) {
                        echo '<input type="hidden" name="templateSequence[]" value="'.UI::e($slot).'">';
                        continue;
                    }
                    echo '<label>'.($position+1).' <select name="templateSequence[]">';
                    foreach ($movable as $name=>$_) {
                        $key = 'atf_studio_panel_library_slot_'.str_replace('-','_',$name);
                        echo '<option value="'.UI::e($name).'"'.($name === ($positions[$position] ?? $slot) ? ' selected' : '').'>'
                            .UI::e($GLOBALS['lang']->{$key} ?? ucfirst(str_replace(['-','_'],' ',$name))).'</option>';
                    }
                    echo '</select></label> ';
                }
                echo '</fieldset>';
            }
        } elseif ($type === 'typography') {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $selected = $passport['font']['id'] ?? '';
            $fonts = \AF_LocalFonts::rows();
            echo '<label>'.$t('catalog_fonts').' <select name="fontId" required><option value="">'.$t('asset_choose').'</option>';
            foreach ($fonts as $font) {
                if (!\AF_LocalFonts::matchesHeader($font['abs'],$font['ext'])) continue;
                $id = \AF_LocalFonts::id($font['rel']);
                echo '<option value="'.UI::e($id).'"'.($selected === $id ? ' selected' : '').'>'
                    .UI::e($font['rel']).'</option>';
            }
            echo '</select></label>';
            echo UI::link(Admin::libraryProviderUrl('fonts'), StudioText::raw('catalog_fonts'));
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
        echo '</dl><details><summary>'.$t('catalog_technical').'</summary><dl>';
        foreach (['portable_id','slug','owner','origin','digest','blob_hash'] as $key) {
            echo '<dt>'.$t('catalog_'.$key).'</dt><dd>'.UI::e((string)$revision[$key]).'</dd>';
        }
        echo '</dl></details>';
        if (!in_array($revision['status'], ['quarantined','archived'], true)
            && StudioV1::allowed('preview')) {
            self::preview($catalog, $revision, $passport);
        }
        $graphPage = max(1, min(10000, $request->get_input('graphPage', \MyBB::INPUT_INT)));
        $graph = $catalog->usage($selected, $graphPage);
        echo '<details><summary>'.$t('catalog_graph').'</summary><ul>';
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
        echo '</details>';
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

    private static function preview(Catalog $catalog, array $revision, array $passport): void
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
                $body = '<p>'.$t('recipe_content').'</p>';
                if (isset($passport['composition'])) {
                    $frame = json_decode(json_encode($passport['composition'],JSON_THROW_ON_ERROR),false,64,JSON_THROW_ON_ERROR);
                    $library = $media = [];
                    foreach (\ATF\Frames\Geometry::libraryIds($passport['composition']['passport']) as $id) {
                        $part = json_decode($catalog->revision($id)['passport_json'],true,64,JSON_THROW_ON_ERROR);
                        $media[$id] = $part['media'];
                        $library[$id] = \ATF\Frames\Geometry::libraryResource($id,$part['media'],$part['decoration'] ?? []);
                    }
                    if ($library) {
                        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
                        $library = \ATF\Frames\Renderer::artwork($library,$media,\ATF\Infrastructure\Storage::configured());
                    }
                    $markup = \ATF\Frames\Renderer::frame($role,$frame,$body,(object)$passport['material'],(object)$passport['effect'],null,false,'',$library);
                } else {
                    $markup = \ATF\Frames\Renderer::preset($role,$family,$body);
                }
                $document = '<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; style-src &apos;unsafe-inline&apos;">'
                    .'<style>'.\ATF\Frames\Renderer::presetCss($family).'</style><body class="atf-active">'
                    .$sprite['markup'].$markup.'</body>';
                echo '<iframe sandbox="" loading="lazy" width="100%" height="240" title="'.$t('recipe_frame_geometry')
                    .'" srcdoc="'.UI::e($document).'"></iframe>';
                foreach (\ATF\Frames\Geometry::resources($family) as $part=>$facts) {
                    echo '<p>'.UI::e($part.' · '.implode(' ', $facts['viewBox'])).'</p>';
                }
            } elseif (in_array($revision['type'],['animation','effect'],true) && isset($passport['effect'])) {
                require_once dirname(__DIR__).'/Families/VisualPolicy.php';
                $rule = \ATF\Families\VisualPolicy::fromAsset($passport);
                echo '<p>'.$t('effect_'.str_replace('-','_',$rule['type'])).' · '.(int)$rule['duration'].' ms</p>';
            } elseif (isset($passport['material'],$passport['effect'])) {
                require_once dirname(__DIR__).'/Components/Recipe.php';
                $material = (object)$passport['material'];
                \ATF\Components\Recipe::validate('catalog', $material, (object)$passport['effect']);
                $texture = $material->texture->resourceRevisionId ?? 0;
                $url = $texture ? Admin::url('studio_v1',['studio_action'=>'asset.thumbnail','revisionId'=>$texture,'image'=>1]) : '';
                echo '<p style="padding:1em;'.UI::e(\ATF\Components\Recipe::appearance($material,$url,false)).'">'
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
                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                $font = \ATF\Assets\EditorFonts::previewCss((object)['body'=>(object)$passport['font']], ['body']);
                if (!$font['missing']) {
                    $sample = '<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;; font-src data:">'
                        .'<style>'.$font['css'].'body{font-size:24px;margin:12px}</style><body class="atf-active">'.$t('library_font_sample').'</body>';
                    echo '<iframe sandbox="" loading="lazy" width="100%" height="105" title="'.$t('catalog_fonts').'" srcdoc="'.UI::e($sample).'"></iframe>';
                }
                echo UI::link(Admin::libraryProviderUrl('fonts',['fontId'=>$passport['font']['id']]),StudioText::raw('library_font_files'));
            } elseif (isset($passport['colors']) || isset($passport['value'])) {
                foreach ($passport['colors'] ?? [''=> $passport['value']] as $name=>$color) {
                    if (!is_string($color) || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) continue;
                    echo '<p><span aria-hidden="true" style="background:'.$color.';display:inline-block;width:2em;height:1em"></span> '
                        .UI::e($name.' '.$color).'</p>';
                }
            } elseif ($revision['type'] === 'header' && isset($passport['afnRevision'])) {
                $view = HeaderAppearance::project(HeaderAppearance::published(), $passport['afnRevision']);
                echo '<p>'.$t('header_resource_source').'</p><details><summary>'.$t('catalog_technical')
                    .'</summary><pre>'.UI::e(json_encode($view, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</pre></details>';
            }
        } catch (\Throwable $error) {
            echo '<p role="alert">'.$t('catalog_preview_failed').'</p>';
        }
    }
}
