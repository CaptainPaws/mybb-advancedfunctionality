<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Recipe;
use ATF\Frames\Geometry;
use ATF\Frames\Renderer;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Frames/Renderer.php';

require_once __DIR__.'/StudioText.php';

final class RecipeEditor
{
    private const SCENES = [
        'header'=>['header','header'], 'forum'=>['index-grid','forum'], 'category'=>['index-grid','category'],
        'post'=>['thread','post'], 'profile'=>['profile','profile'], 'modal'=>['modal','modal'],
        'navigation'=>['navigation','navigation'], 'mobile'=>['index-grid','forum'],
    ];

    public static function input(object $request): array
    {
        $slot = $request->get_input('materialSlot');
        if ($slot !== '') {
            $revision = $request->get_input('materialRevision', \MyBB::INPUT_INT);
            if (!in_array($slot,['library','family'],true) || $revision < 0 || (!$revision && $slot === 'library')) {
                throw new \DomainException('atf.material_surface');
            }
            return ['materialSlot'=>$slot,'materialRevision'=>$revision,'frameRole'=>'',
                'recipe'=>$slot === 'family' ? Recipe::FAMILY_MATERIAL : Recipe::LIBRARY_MATERIAL.$revision];
        }
        $data = [];
        foreach (['frameRole','family','recipe','mode','base','highlight','shadow','trigger','easing','direction','pieces','geometry'] as $key) {
            $data[$key] = $request->get_input($key);
        }
        if ($data['recipe'] === '' && in_array($data['frameRole'],Geometry::ROLES,true)) {
            $data['recipe'] = $data['frameRole'].'-frame';
        }
        if (strlen($data['pieces']) + strlen($data['geometry']) > 131072) throw new \DomainException('atf.frame_limit');
        foreach (['width','height','duration','delay','intensity','iterations','materialRevision','recipeRevision','textureRevision','accentRevision','frameRevision','frameLoaded'] as $key) {
            $data[$key] = $request->get_input($key, \MyBB::INPUT_INT);
        }
        foreach (['insets','overflow'] as $field) {
            foreach (['top','right','bottom','left'] as $side) {
                $value = $request->get_input($field.'_'.$side);
                if (!preg_match('/^\d+(?:\.\d+)?$/D', $value)) throw new \DomainException('atf.frame_bounds');
                $data[$field][] = (float)$value;
            }
        }
        $data['remove'] = $request->get_input('remove') === '1';
        return $data + Recipe::surface($request);
    }

    public static function labels(): array
    {
        $labels = [];
        foreach (['piece','add_piece','remove_piece','material_mode','shape','x','y','width','height',
            'thickness','rotation','mirror','scale','anchor_x','anchor_y','phase','layer','link','preview_invalid',
            'preview_width','builder','inspector','parent','children','join','join_add','join_remove','parts','import','import_replace',
            'load','copy','flip','up','down','narrow','base','remove_rule','rule_390','rule_834','custom_width','add_rule','rule_bounds','insets','overflow','scene','position','north_west',
            'north_east','south_west','south_east','top','right','bottom','left','center','middle_left','middle_right',
            'floating','pendant','inner','outer','mode_fixed','mode_stretch_x','mode_stretch_y','mode_repeat_x','mode_repeat_y',
            'mode_fit','layer_rear','layer_edge','layer_ornament','anchor_start','anchor_end','anchor_center','anchor_fill',
            'mirror_none','mirror_x','mirror_y','mirror_both','minimum','maximum','thickness_global','position_help',
            'geometry_mode','ready'] as $key) {
            $labels[$key] = StudioText::raw('builder_'.$key);
        }
        $labels['coat'] = StudioText::raw('material_apply_to_piece');
        return $labels;
    }

    public static function surfaceFields(?object $material): void
    {
        $t = [StudioText::class, 'label'];
        foreach (Recipe::SURFACE as $key) {
            [$min,$max,$fallback] = match ($key) {
                'gradient'=>[0,360,155], 'textureScale'=>[10,400,100], 'opacity'=>[0,100,100],
                default=>[0,100,0],
            };
            $value = (int)($material->$key ?? $fallback);
            echo '<label>'.$t('material_'.$key).' <input type="range" name="'.$key.'" data-atf-material
                min="'.$min.'" max="'.$max.'" value="'.$value.'"><output>'.$value.'</output></label> ';
        }
            $field = 'textureRepeat';
        echo '<label>'.$t('material_repeat').' <select name="'.$field.'">';
        foreach (Recipe::REPEAT as $repeat) {
            echo '<option value="'.$repeat.'"'.(($material?->$field ?? 'repeat') === $repeat ? ' selected' : '')
                .'>'.$t('material_repeat_'.str_replace('-','_',$repeat)).'</option>';
        }
        echo '</select></label>';
    }

    public static function preview(object $db, object $request): array
    {
        require_once __DIR__.'/ForumPreview.php';
        $input = self::input($request);
        $store = new \ATF\Infrastructure\FamilyStore($db);
        $view = $store->inspect($request->get_input('source'), $request->get_input('revision', \MyBB::INPUT_INT),
            $request->get_input('expectedVersion', \MyBB::INPUT_INT));
        $role = $input['frameRole'];
        $input['remove'] = false;
        $input = Recipe::resolveResources($db, $view['familyId'], $input);
        $config = $view['resolved'];
        Recipe::apply($config,$input);
        $frame = $config->frames->$role;
        $name = $frame->recipe;
        $scene = $request->get_input('sampleScene');
        if ($scene !== '') {
            [$scenario,$target] = self::SCENES[$scene] ?? throw new \DomainException('atf.frame_role');
            require_once __DIR__.'/ForumPreview.php';
            $width = $scene === 'mobile' ? min(390,$request->get_input('sampleWidth', \MyBB::INPUT_INT) ?: 320)
                : ($request->get_input('sampleWidth', \MyBB::INPUT_INT) ?: $frame->width);
            if ($width < 1 || $width > 1920) throw new \DomainException('atf.frame_bounds');
            $candidate = clone $frame;
            $candidate->passport = clone $frame->passport;
            $candidate->passport->role = $target;
            $config->frames->$target = $candidate;
            $forum = new ForumPreview($view,$frame->family,$width,$width);
            $preview = $forum->render($scenario);
            $managed = \ATF\Runtime\VisualAssets::preview($frame->family);
            $policy = $managed ? '; script-src '.$managed['csp'] : '';
            $css = $preview['css'].'html,body{margin:0}'.file_get_contents(dirname(__DIR__,2).'/assets/studio-visual.css')
                .\ATF\Tokens\Styles::rules('body.atf-active',$preview['tokens'] ?? $view['tokens'],null,null,false,$view['tokens']);
            $sample = '<!doctype html><html data-atf-visual-family="'.UI::e($frame->family)
                .'"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; style-src &apos;unsafe-inline&apos;'
                .UI::e($policy).'"><style>'.$css.'</style><body class="atf-active '.UI::e($preview['classes'])
                .'" data-atf-frame-preview-focus="'.$target.'">'
                .$preview['html'].($managed['source'] ?? '').'</body>';
            return ['sample'=>$sample,'channel'=>$managed['channel'] ?? '', 'issues'=>array_map(
                static fn(string $issue): string => preg_replace('/(?: · | \()atf\.[a-z_]+\)?$/D','',$issue),$preview['issues'])];
        }
        $catalog = \ATF\Components\VisualContract::catalog();
        $body = '';
        foreach ($catalog as $id=>$entry) {
            if (($entry['contract']['frameRole'] ?? null) !== $role || !$entry['active'] || !$entry['preview']) continue;
            $body = \ATF\Components\VisualContract::preview($id, 'default', 'default', 'default');
            if ($body !== '') break;
        }
        if ($body === '') {
            $body = \ATF\Components\VisualContract::preview('atf.studio.card','default','default','default');
        }
        $width = $request->get_input('sampleWidth', \MyBB::INPUT_INT);
        $size = $width > 0 ? [$width,$frame->height] : null;
        $material = $config->materials->$name;
        $texture = '';
        $library = $input['library'] ?? [];
        if ($library || isset($material->texture->resourceRevisionId)) {
            require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        }
        if ($library) {
            $catalog = new \ATF\Assets\Catalog($db);
            $media = [];
            foreach (array_keys($library) as $id) {
                $record = $catalog->revision($id);
                $media[$id] = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR)['media'];
            }
            $library = Renderer::artwork($library,$media,\ATF\Infrastructure\Storage::configured());
        }
        if (isset($material->texture->resourceRevisionId)) {
            $revision = (new \ATF\Assets\Catalog($db))->revision($material->texture->resourceRevisionId);
            $passport = json_decode($revision['passport_json'],true,64,JSON_THROW_ON_ERROR);
            $texture = Renderer::texture($passport['media'], \ATF\Infrastructure\Storage::configured());
        }
        $html = Renderer::frame($role,$frame,$body,$material,$config->animations->$name,$size,true,$texture,$library);
        $managed = \ATF\Runtime\VisualAssets::preview($frame->family);
        $policy = $managed ? '; script-src '.$managed['csp'] : '';
        $sprite = Geometry::sprite($frame->family)['markup'];
        $css = 'html,body{margin:0}'.file_get_contents(dirname(__DIR__,2).'/assets/studio-visual.css').Renderer::presetCss($frame->family);
        $css .= \ATF\Tokens\Styles::rules('body.atf-active', ForumPreview::tokens($view),null,null,false,$view['tokens']);
        $sample = '<!doctype html><html data-atf-visual-family="'.UI::e($frame->family)
            .'"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; form-action &apos;none&apos;; img-src data:; '
            .'style-src &apos;unsafe-inline&apos;'.UI::e($policy).'"><style>'.$css.'</style>'
            .'<body class="atf-active" data-atf-preview-inspect>'.$sprite.$html.($managed['source'] ?? '').'</body>';
        return ['sample'=>$sample,'channel'=>$managed['channel'] ?? ''];
    }

    private static function inspect(string $role, object $frame, ?object $material, ?object $effect, int $width): void
    {
        $t = [StudioText::class, 'label'];
        $size = ($frame->passport->version ?? 1) === 2 && $width > 0 ? [$width,$frame->height] : null;
        $body = Renderer::frame($role,$frame,'<button type="button">'.$t('recipe_content').'</button>',
            $material,$effect,$size,true);
        $sprite = Geometry::sprite($frame->family)['markup'];
        $actual = $size[0] ?? $frame->width;
        echo '<details data-geometry><summary>'.$t('recipe_geometry').' '.(int)$actual.' × '.(int)$frame->height.'</summary>
            <p>'.$t('recipe_geometry_help').'</p>';
        foreach ([1,1.25,1.5,2,4] as $scale) {
            echo '<button type="button" data-scale="'.$scale.'">'.($scale*100).'%</button>';
        }
        $html = '<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;">'
            .'<body class="atf-active" style="zoom:1">'.$sprite.$body.'</body>';
        echo '<iframe sandbox="" title="'.$t('recipe_frame_geometry').'" width="100%" height="350" loading="lazy" srcdoc="'
            .htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></iframe></details>';
    }

    private static function roleLabel(string $role): string
    {
        return StudioText::raw('builder_role_'.str_replace('-','_',$role));
    }

    public static function render(object $config, string $form, string $hidden, array $matrix, ?\ATF\Assets\Catalog $catalog, int $width = 0, int $snapshot = 0, int $pickedDecoration = 0): void
    {
        $t = [StudioText::class, 'label'];
        $families = array_keys(af_atf_previewable_visual_families());
        $library = $saved = [];
        foreach ($catalog ? $matrix : [] as $revision=>$entry) {
            if ($entry['selectable'] && $entry['role'] === 'frame') {
                $record = $catalog->revision($revision);
                $passport = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR);
                if (!empty($passport['composition'])) $saved[$revision] = array_intersect_key($passport,
                    array_flip(['name','composition','material','effect'])) + ['resourceId'=>(int)$record['resource_id']];
            }
            if (!$entry['selectable'] || !in_array($entry['role'],['svg','ornament','image','icon'],true)) continue;
            $record = $catalog->revision($revision);
            $passport = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR);
            if (!isset($passport['media'])) continue;
            $library['library-'.$revision] = Geometry::libraryResource($revision,$passport['media'],$passport['decoration'] ?? []) + ['name'=>$entry['name'] ?? $entry['slug'],
                    'thumbnail'=>\AF_Admin_Adaptivethemeframework::url('studio_v1',
                        ['studio_action'=>'asset.thumbnail','revisionId'=>(int)$revision,'image'=>1])];
        }
        if ($catalog) {
            require_once __DIR__.'/MaterialEditor.php';
            MaterialEditor::assignments($config,$form,$hidden,$matrix,$snapshot);
        }
        $parts = [];
        $sprites = [];
        foreach ($families as $family) {
            $parts[$family] = Geometry::resources($family) + $library;
            $sprite = Geometry::sprite($family);
            $sprites[$sprite['prefix']] = $sprite['markup'];
        }
        echo implode('', $sprites);
        echo '<datalist id="atf-frame-widths"><option value="320"><option value="390"><option value="834"><option value="1440"></datalist>';
        echo '<div data-atf-builder-resources="'.UI::e(json_encode($parts,JSON_THROW_ON_ERROR))
            .'" data-atf-saved-frames="'.UI::e(json_encode((object)$saved,JSON_THROW_ON_ERROR)).'"></div>';
        foreach (array_merge([''], array_keys((array)$config->frames)) as $role) {
            $frame = $config->frames->$role ?? null;
            $name = $frame->recipe ?? '';
            $material = $config->materials->$name ?? null;
            $effect = $config->animations->$name ?? null;
            echo $form.' data-atf-recipe-editor data-atf-picked-decoration="'.(isset($library['library-'.$pickedDecoration]) ? $pickedDecoration : 0)
                .'" data-atf-add-decoration="'.$t('svg_add_piece').'">'.$hidden.'<input type="hidden" name="editorRole" value="'.UI::e($role).'"><details><summary>'.$t('recipe_frame').' · '.UI::e($role ? self::roleLabel($role) : StudioText::raw('recipe_new_role')).'</summary>
                <div data-atf-workspace-mode="expert"><label>'.$t('recipe_name').' <input name="recipe" pattern="[a-z][a-z0-9-]{0,47}" value="'.UI::e($name).'"></label></div>';
            echo '<fieldset><legend>'.$t('recipe_frame_geometry').'</legend>';
            foreach (['frameRole'=>[$role ? [$role] : Geometry::ROLES,$role],
                'family'=>[$families,$frame->family ?? '']] as $key=>[$values,$active]) {
                echo '<label>'.$t('recipe_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) {
                    $label = $key === 'frameRole' ? self::roleLabel($value) : af_atf_visual_family_label($value);
                    echo '<option value="'.UI::e($value).'"'.($active === $value ? ' selected' : '').'>'.UI::e($label).'</option>';
                }
                echo '</select></label> ';
            }
            foreach (['width'=>[$frame->width ?? 320,1,32768],'height'=>[$frame->height ?? 160,1,32768]] as $key=>[$value,$min,$max]) {
                echo '<label>'.$t('recipe_'.$key).' <input type="number" required name="'.$key.'" min="'.$min.'" max="'.$max.'" value="'.(int)$value.'"></label>';
            }
            $source = (int)($frame->resourceRevisionId ?? $effect->resourceRevisionId ?? 0);
            if (!isset($saved[$source]) && !isset($frame->resourceRevisionId)) $source = 0;
            echo '</fieldset><fieldset><legend>'.$t('builder_geometry_mode').'</legend>'
                .'<label>'.$t('builder_import').' <select data-atf-import-svg><option value="">'.$t('catalog_none').'</option>';
            foreach ($library as $id=>$resource) {
                if (in_array('fit',$resource['modes'],true)) echo '<option value="'.$id.'">'.UI::e($resource['name']).'</option>';
            }
            echo '</select></label>';
            if ($snapshot && $catalog) {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',['studio_area'=>'library','resource_group'=>'frames',
                    'resource_new'=>'svg','snapshot'=>$snapshot]),StudioText::raw('svg_upload'));
            }
            echo '<label>'.$t('builder_load').' <select name="frameRevision"><option value="0">'.$t('catalog_none').'</option>';
            if ($source && !isset($saved[$source])) echo '<option selected value="'.$source.'">'.$t('forum_preview_missing_resource').'</option>';
            foreach ($saved as $revision=>$item) echo '<option value="'.$revision.'"'.($source === $revision ? ' selected' : '').'>'.UI::e($item['name']).'</option>';
            echo '</select></label><input type="hidden" name="frameLoaded" data-atf-draft-value value="'.($source ? 1 : 0).'">';
            if ($snapshot && $frame && $catalog) {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',['studio_area'=>'library','resource_new'=>'frame',
                    'snapshot'=>$snapshot,'exportFrame'=>$role]),StudioText::raw('builder_export'));
                if (isset($saved[$source])) {
                    echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',['studio_area'=>'library',
                        'resource'=>$saved[$source]['resourceId'],'snapshot'=>$snapshot,'exportFrame'=>$role]),
                        StudioText::raw('builder_update_revision'));
                }
            }
            echo '</fieldset><fieldset><legend>'.$t('catalog_type_material').'</legend>';
            echo '<label>'.$t('recipe_mode').' <select name="mode">';
            foreach (Recipe::MODES as $mode) {
                echo '<option value="'.$mode.'"'.(($material->mode ?? '') === $mode ? ' selected' : '').'>'.$t('material_mode_'.$mode).'</option>';
            }
            echo '</select></label> ';
            foreach (['base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'] as $key=>$color) {
                echo '<label>'.$t('recipe_'.$key).' <input type="color" name="'.$key.'" value="'.UI::e($material->$key ?? $color).'"></label>';
            }
            foreach (['material'=>'materialRevision','recipe'=>'recipeRevision','texture'=>'textureRevision','color'=>'accentRevision'] as $type=>$field) {
                if (!$catalog) continue;
                $chosen = (int)match ($type) {
                    'recipe'=>$effect->resourceRevisionId ?? 0,
                    'material'=>($material->resourceRevisionId ?? 0) !== ($effect->resourceRevisionId ?? 0)
                        ? ($material->resourceRevisionId ?? 0) : 0,
                    default=>$material->$type->resourceRevisionId ?? 0,
                };
                echo '<label>'.$t('catalog_type_'.$type).' <select name="'.$field.'"><option value="0">'
                    .$t('catalog_none').'</option>';
                // Preserve an unavailable selection so saving still goes through strict validation.
                if ($chosen && empty($matrix[$chosen]['selectable'])) {
                    echo '<option value="'.(int)$chosen.'" selected>'.$t('forum_preview_missing_resource').'</option>';
                }
                foreach ($matrix as $revision=>$entry) {
                    if (!$entry['selectable'] || $entry['role'] !== $type) continue;
                    echo '<option value="'.$revision.'"'.($chosen === $revision ? ' selected' : '').'>'
                        .UI::e($entry['name'] ?? $entry['slug']).'</option>';
                }
                echo '</select></label>';
                if ($snapshot) {
                    require_once __DIR__.'/AssetManager.php';
                    echo AssetManager::pickerLink($snapshot,$type,$field);
                }
            }
            self::surfaceFields($material);
            require_once __DIR__.'/MaterialEditor.php';
            MaterialEditor::controls($material);
            echo '</fieldset><details><summary>'.$t('recipe_glow').'</summary>';
            foreach (['trigger'=>[Recipe::TRIGGERS,$effect->trigger ?? ''], 'easing'=>[Recipe::EASING,$effect->easing ?? ''],
                'direction'=>[['normal','reverse','alternate'],$effect->direction ?? '']] as $key=>[$values,$active]) {
                echo '<label'.($key === 'trigger' ? '' : ' data-atf-workspace-mode="advanced"')
                    .'>'.$t('recipe_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) {
                    $label = 'animation_'.$key.'_'.str_replace('-','_',$value);
                    echo '<option value="'.UI::e($value).'"'.($active === $value ? ' selected' : '').'>'.$t($label).'</option>';
                }
                echo '</select></label> ';
            }
            foreach (['duration'=>[$effect->duration ?? 1800,200,10000],'delay'=>[$effect->delay ?? 0,0,5000],
                'iterations'=>[$effect->iterations ?? 1,1,10],'intensity'=>[$effect->intensity ?? 0,0,100]] as $key=>[$value,$min,$max]) {
                echo '<label'.(in_array($key,['duration','intensity'],true) ? '' : ' data-atf-workspace-mode="advanced"')
                    .'>'.$t('recipe_'.$key).' <input type="number" required name="'.$key.'" min="'.$min.'" max="'.$max.'" value="'.(int)$value.'"></label>';
            }
            echo '<fieldset data-motion><legend>'.$t('recipe_glow').'</legend>
                <button type="button" data-play>'.$t('recipe_preview').'</button>
                <button type="button" data-stop>'.$t('recipe_stop').'</button>
                <button type="button" data-sample aria-label="'.$t('recipe_sample').'"><span aria-hidden="true">◆ ◆ ◆</span></button>
                <output aria-live="polite"></output></fieldset></details>';
            foreach (['insets'=>'safeInsets','overflow'=>'overflow'] as $field=>$key) {
                echo '<fieldset data-atf-workspace-mode="advanced"><legend>'.$t('recipe_'.$key).' · px</legend>';
                foreach (['top','right','bottom','left'] as $i=>$side) {
                    $value = (float)($frame->passport->$key[$i] ?? 0);
                    echo '<label>'.$t('recipe_'.$side).' <input type="number" required min="0" max="32768" step="any" name="'.$field.'_'.$side.'" value="'.$value.'"></label>';
                }
                echo '</fieldset>';
            }
            if ($frame && !Geometry::libraryIds(json_decode(json_encode($frame->passport, JSON_THROW_ON_ERROR), true, 32,
                JSON_THROW_ON_ERROR)) && StudioV1::allowed('preview')) {
                try {
                    self::inspect($role,$frame,$material,$effect,$width);
                } catch (\DomainException $error) {
                    echo '<p role="alert">'.$t('recipe_check').' · '.UI::e(Renderer::diagnostic($error->getMessage())).'</p>';
                }
            }
            $pieces = $frame->passport->pieces ?? [];
            $settings = array_intersect_key((array)($frame->passport ?? null), array_flip(['version','minSize','maxSize','responsive']));
            echo '<div data-atf-workspace-mode="expert"><label>'.$t('recipe_passport').'
                <textarea rows="4" cols="65" name="geometry">'.UI::e($settings
                    ? json_encode((object)$settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) : '').'</textarea></label></div>';
            echo '<div data-atf-frame-builder data-atf-workspace-mode="advanced"></div>';
            echo '<div data-atf-workspace-mode="expert"><label>'.$t('recipe_json').' <textarea rows="5" cols="65" name="pieces">'
                .UI::e(json_encode($pieces, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</textarea></label></div>';
            if (StudioV1::allowed('preview')) {
                echo '<div class="atf-frame-preview-controls"><label>'.$t('builder_scene').' <select data-atf-frame-scene><option value="">'.$t('builder_builder').'</option>';
                foreach (self::SCENES as $scene=>[$scenario]) {
                    echo '<option value="'.$scene.'">'.$t('builder_scene_'.$scene).'</option>';
                }
                echo '</select></label><label>'.$t('builder_preview_width').' <input type="number" min="1" max="1920" data-atf-frame-width list="atf-frame-widths"></label>';
                foreach ([1440,834,390,320] as $size) echo ' <button type="button" data-atf-frame-viewport="'.$size.'">'.$size.' px</button>';
                echo '<button type="button" data-atf-recipe-preview>'.$t('recipe_preview').'</button>'
                    .'<output data-atf-recipe-status aria-live="polite"></output></div><div class="atf-frame-preview-scroll"><iframe hidden sandbox="allow-scripts"
                        data-atf-recipe-sample title="'.$t('recipe_frame_geometry').'" width="100%" height="350"></iframe></div>';
            }
            if ($frame) echo '<label><input type="checkbox" name="remove" value="1"> '.$t('recipe_inherit').'</label>';
            echo '<button name="studio_action" value="families.recipe">'.$t('recipe_save').'</button></details></form>';
        }
    }
}
