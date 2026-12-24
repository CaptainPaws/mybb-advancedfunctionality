<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\Catalog;
use ATF\Components\Recipe;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/StudioText.php';
require_once dirname(__DIR__).'/Components/Recipe.php';

final class MaterialEditor
{
    private static function select(string $name,string $value,array $choices,string $attribute = ''): string
    {
        $html = '<select name="'.UI::e($name).'"'.$attribute.'>';
        foreach ($choices as $id=>$label) {
            $html .= '<option value="'.UI::e((string)$id).'"'.((string)$id === $value ? ' selected' : '').'>'.UI::e($label).'</option>';
        }
        return $html.'</select>';
    }

    private static function labels(string $prefix,array $keys): array
    {
        $result = [];
        foreach ($keys as $key) $result[$key] = StudioText::raw('material_'.$prefix.str_replace(['-','.'],'_',$key));
        return $result;
    }

    public static function controls(?object $material,int $snapshot = 0): void
    {
        $t = [StudioText::class,'label'];
        if ($material) $material = Recipe::record($material);
        $finish = $material->finish ?? (object)Recipe::finishDefaults();
        $presets = Recipe::presets();
        $sources = ['literal'=>StudioText::raw('material_literal')];
        foreach (['family','preset'] as $scope) {
            foreach (self::labels('token_',Recipe::COLORS) as $token=>$label) {
                $sources[$scope.':'.$token] = StudioText::raw('material_'.$scope).' · '.$label;
            }
        }
        echo '<fieldset class="atf-material-editor" data-atf-material-editor data-atf-material-error="'.$t('material_invalid').'" data-atf-material-presets="'
            .UI::e(json_encode($presets,JSON_THROW_ON_ERROR)).'"><legend>'.$t('material_finish').'</legend>'
            .'<input type="hidden" name="materialFinish" data-atf-draft-value value="'.UI::e(isset($material->finish)
                ? json_encode($material->finish,JSON_THROW_ON_ERROR) : '').'">'
            .'<div class="atf-material-presets">';
        foreach (self::labels('preset_',Recipe::FINISHES) as $id=>$label) {
            $preset = json_decode(json_encode($presets[$id],JSON_THROW_ON_ERROR),false,24,JSON_THROW_ON_ERROR);
            echo '<button type="button" data-atf-finish-preset="'.$id.'"><span aria-hidden="true" style="'
                .UI::e(Recipe::appearance($preset)).'"></span>'.UI::e($label).'</button>';
        }
        echo '</div><label>'.$t('material_fill').' '.self::select('finishFill',$finish->fill,
            self::labels('fill_',Recipe::FILL),' data-atf-preview-only data-atf-finish="fill"').'</label> ';
        foreach (['base','highlight','shadow'] as $channel) {
            echo '<label data-atf-workspace-mode="advanced">'.$t('recipe_'.$channel).' · '.$t('material_color_source').' '.self::select('source_'.$channel,
                $finish->colors->$channel ?? 'literal',$sources,' data-atf-preview-only data-atf-finish-source="'.$channel.'"').'</label> ';
        }
        if ($snapshot) echo '<input type="hidden" name="materialSnapshot" value="'.$snapshot.'">';
        echo '<div data-atf-gradient data-atf-workspace-mode="advanced"><div data-atf-gradient-stops></div><button type="button" data-atf-stop-add>'
            .$t('material_stop_add').'</button><template data-atf-stop-template><div class="atf-material-stop">'
            .'<label>'.$t('material_stop_position').' <input type="range" min="0" max="100" data-atf-stop-position></label><output></output>'
            .'<label>'.$t('material_stop_color').' <input type="color" data-atf-stop-color></label>'
            .'<label>'.$t('material_color_source').' '.self::select('stopSource','literal',$sources,' data-atf-stop-source').'</label>'
            .'<button type="button" data-atf-stop-remove>'.$t('material_stop_remove').'</button></div></template></div>';
        echo '<label data-atf-workspace-mode="advanced">'.$t('material_blend').' '.self::select('finishBlend',$finish->blend,self::labels('blend_',Recipe::BLENDS),
            ' data-atf-preview-only data-atf-finish="blend"').'</label> ';
        foreach (Recipe::FINISH_NUMBERS as $field=>$default) {
            $range = '<input type="range" min="0" max="100" data-atf-material data-atf-finish="'.$field.'" value="'
                .(int)($finish->$field ?? $default).'">';
            echo '<label'.(str_starts_with($field,'focus') ? ' data-atf-radial' : '')
                .($field === 'opacity' ? '' : ' data-atf-workspace-mode="advanced"').'>'.$t('material_'.$field).' '
                .$range.'<output>'.(int)($finish->$field ?? $default).'</output></label> ';
        }
        if (StudioV1::allowed('preview') && StudioV1::allowed('assets')) {
            $url = \AF_Admin_Adaptivethemeframework::url('studio_v1');
            echo '<div class="atf-material-preview-controls"><label>'.$t('material_preview_background').' '
                .self::select('materialBackdrop','checker',self::labels('backdrop_',['checker','light','dark']),' data-atf-preview-only data-atf-material-backdrop')
                .'</label> <label>'.$t('material_preview_shape').' '.self::select('materialShape','surface',
                    self::labels('sample_',['surface','frame','ornament']),' data-atf-preview-only data-atf-material-shape').'</label></div>'
                .'<div class="atf-material-preview" data-atf-material-sample="'.UI::e($url).'" data-background="checker" data-shape="surface">'
                .'<div data-atf-material-paint></div><span>'.$t('recipe_preview').'</span></div>'
                .'<output aria-live="polite" data-atf-material-status></output>';
        }
        echo '</fieldset>';
    }

    public static function assignments(object $config,string $form,string $hidden,array $matrix,int $snapshot): void
    {
        $t = [StudioText::class,'label'];
        $choices = [];
        foreach ($matrix as $rev=>$entry) {
            if ($entry['selectable'] && $entry['role'] === 'material') $choices[$rev] = $entry['name'] ?? $entry['slug'];
        }
        $current = (int)($config->materials->{Recipe::FAMILY_MATERIAL}->resourceRevisionId ?? 0);
        if (!$choices && !$current) return;
        echo '<details><summary>'.$t('material_assignments').'</summary>';
        foreach (['library','family'] as $slot) {
            $options = $choices;
            if ($slot === 'family') $options = [0=>StudioText::raw('material_inherit')] + $choices;
            if ($current && !isset($options[$current]) && $slot === 'family') $options[$current] = StudioText::raw('forum_preview_missing_resource');
            echo $form.'>'.$hidden.'<input name="materialSlot" type="hidden" value="'.$slot.'"><label>'
                .$t('material_assign_'.$slot).' '.self::select('materialRevision',$slot === 'family' ? (string)$current : '',$options)
                .'</label> <button name="studio_action" value="families.recipe">'.$t('recipe_save').'</button>';
            if ($snapshot) echo ' '.UI::link(\AF_Admin_Adaptivethemeframework::url('studio',[
                'studio_area'=>'library','snapshot'=>$snapshot,'resource_group'=>'materials']),StudioText::raw('catalog_type_material'));
            echo '</form>';
        }
        echo '</details>';
    }

    private static function texture(Catalog $catalog,int $id): string
    {
        if ($id === 0) return '';
        $revision = $catalog->revision($id);
        if ($revision['type'] !== 'texture' || !$catalog->eligible($id,true)) throw new DomainException('atf.material_surface');
        return \AF_Admin_Adaptivethemeframework::url('studio_v1',[
            'studio_action'=>'asset.thumbnail','revisionId'=>$id,'image'=>1,
        ]);
    }

    public static function preview(object $db,object $request): array
    {
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Tokens/Styles.php';
        require_once dirname(__DIR__).'/Families/Family.php';
        $catalog = new Catalog($db);
        $material = (object)(['mode'=>$request->get_input('mode'),'base'=>$request->get_input('base'),
            'highlight'=>$request->get_input('highlight'),'shadow'=>$request->get_input('shadow')] + Recipe::surface($request));
        $texture = $request->get_input('textureRevision', \MyBB::INPUT_INT);
        $revision = $request->get_input('materialRevision', \MyBB::INPUT_INT);
        if ($revision > 0) {
            $row = $catalog->revision($revision);
            if ($row['type'] !== 'material' || !$catalog->eligible($revision,true)) throw new DomainException('atf.material_surface');
            $passport = json_decode($row['passport_json'],false,64,JSON_THROW_ON_ERROR);
            $material = $passport->material;
            $texture = $texture ?: ($material->texture->resourceRevisionId ?? 0);
        }
        Recipe::validate('preview',$material,(object)Recipe::defaults());
        $source = $request->get_input('source');
        $number = $request->get_input('revision', \MyBB::INPUT_INT);
        $expected = $request->get_input('expectedVersion', \MyBB::INPUT_INT);
        $snapshot = $request->get_input('materialSnapshot', \MyBB::INPUT_INT);
        if ($source === '' && $snapshot > 0) {
            $p = TABLE_PREFIX;
            $record = $db->fetch_array($db->write_query("SELECT f.slug,r.revision_no,r.edit_version FROM {$p}af_atf_family_revisions r
                JOIN {$p}af_atf_families f ON f.id=r.family_id WHERE r.id={$snapshot} AND f.status NOT IN ('deleted','archived')"));
            if ($record) {
                $source = $record['slug'];
                $number = (int)$record['revision_no'];
                $expected = (int)$record['edit_version'];
            }
        }
        if ($source !== '') {
            require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
            require_once __DIR__.'/ForumPreview.php';
            $view = (new \ATF\Infrastructure\FamilyStore($db))->inspect($source,$number,$expected);
            $base = $view['tokens'];
            $effective = ForumPreview::tokens($view);
        } else {
            $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
            $base = $effective = $resolver->resolve([\ATF\Families\Family::create('material-preview','Material Preview')]);
        }
        $tokens = [];
        foreach (Recipe::COLORS as $token) {
            $name = substr($token,6);
            $tokens['--atf-material-family-'.$name] = $base['values'][$token];
            $tokens['--atf-color-'.$name] = $effective['values'][$token];
        }
        return ['style'=>Recipe::appearance($material,self::texture($catalog,$texture)), 'tokens'=>$tokens];
    }
}
