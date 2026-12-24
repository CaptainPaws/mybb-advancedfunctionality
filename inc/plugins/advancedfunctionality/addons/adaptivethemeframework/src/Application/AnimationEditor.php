<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Recipe;
use ATF\Components\VisualContract;
use ATF\Families\VisualPolicy;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/StudioText.php';
require_once dirname(__DIR__).'/Families/VisualPolicy.php';

final class AnimationEditor
{
    private const RANGES = [
        'duration'=>[200,10000,900],'delay'=>[0,5000,0],'intensity'=>[0,100,50],'iterations'=>[1,10,1],
    ];

    public static function input(object $request): array
    {
        $rule = [];
        foreach (['trigger','state','easing','direction'] as $key) $rule[$key] = $request->get_input($key);
        $rule['type'] = $request->get_input('effectType') ?: $request->get_input('type');
        foreach (self::RANGES as $key=>$_) {
            $value = $request->get_input('policy_'.$key);
            if (!ctype_digit($value) || strlen($value) > 5) throw new DomainException('atf.effect_budget');
            $rule[$key] = (int)$value;
        }
        VisualPolicy::effect((object)$rule);
        return $rule;
    }

    private static function select(string $name,string $caption,array $choices,string $current): string
    {
        $attrs = $name === 'auditionMotion' ? ' data-atf-preview-only' : '';
        $html = '<label>'.StudioText::label($caption).' <select name="'.UI::e($name).'"'.$attrs.'>';
        foreach ($choices as $key=>$label) $html .= '<option value="'.UI::e((string)$key).'"'
            .((string)$key === $current ? ' selected' : '').'>'.UI::e($label).'</option>';
        return $html.'</select></label>';
    }

    private static function choices(string $prefix,array $keys): array
    {
        $items = [];
        foreach ($keys as $key) {
            $label = $prefix.str_replace('-','_',$key);
            $text = StudioText::raw($label);
            $items[$key] = $text === $label ? ucfirst(str_replace('-',' ',$key)) : $text;
        }
        return $items;
    }

    public static function controls(array $rule,array $states = [],array $library = []): void
    {
        $t = [StudioText::class,'label'];
        $rule += ['type'=>'lift','trigger'=>'hover','direction'=>'normal','easing'=>'ease-out','state'=>'default'];
        $effects = self::choices('effect_',VisualPolicy::EFFECTS);
        $messages = ['unavailable'=>StudioText::raw('animation_unavailable')];
        echo '<section data-atf-animation-editor data-atf-animation-messages="'.UI::e(json_encode($messages,JSON_THROW_ON_ERROR)).'"
            data-atf-animation-assets="'.UI::e(json_encode((object)$library,JSON_THROW_ON_ERROR)).'">';
        if ($library) {
            $names = ['0'=>StudioText::raw('animation_custom')];
            foreach ($library as $revision=>$entry) $names[$revision] = $entry['name'];
            echo self::select('animationRevision','animation_asset',$names,(string)($rule['resourceRevisionId'] ?? 0))
                .'<button type="button" data-atf-animation-copy>'.$t('animation_customize').'</button>';
        }
        echo '<div class="atf-animation-cards" role="group" aria-label="'.$t('policy_type').'">';
        $glyphs = ['▱','◧','↑','→','⤢','◯','✦','◒','◈','□','❖','∿','✧','⇄'];
        foreach ($effects as $type=>$name) {
            echo '<button type="button" data-atf-animation-type="'.$type.'" aria-pressed="'.($rule['type'] === $type ? 'true' : 'false')
                .'"><span aria-hidden="true">'.$glyphs[array_search($type,VisualPolicy::EFFECTS,true)].'</span>'.UI::e($name).'</button>';
        }
        echo '</div><input type="hidden" name="effectType" data-atf-draft-value value="'.UI::e($rule['type']).'">';
        echo '<div class="atf-animation-controls">'.self::select('trigger','policy_trigger',self::choices('animation_trigger_',VisualPolicy::TRIGGERS),$rule['trigger'])
            .self::select('state','policy_state',self::choices('animation_state_',$states ?: self::states()),$rule['state']);
        foreach (['duration','intensity'] as $name) self::range($name,$rule);
        echo '</div><details data-atf-workspace-mode="advanced"><summary>'.$t('animation_advanced').'</summary><div class="atf-animation-controls">';
        foreach (['delay','iterations'] as $name) self::range($name,$rule);
        echo self::select('direction','policy_direction',self::choices('animation_direction_',['normal','reverse','alternate']),$rule['direction'])
            .self::select('easing','policy_easing',self::choices('animation_easing_',Recipe::EASING),$rule['easing']).'</div></details>';
        if (StudioV1::allowed('preview')) {
            echo '<div class="atf-animation-audition" data-atf-animation-audition="'.UI::e(\AF_Admin_Adaptivethemeframework::url('studio_v1')).'">'
                .self::select('auditionMotion','animation_motion',self::choices('animation_motion_',['full','moderate','minimal']),'moderate')
                .'<button type="button" data-atf-animation-preview>'.$t('animation_open_preview').'</button>'
                .'<output aria-live="polite" data-atf-animation-status></output><iframe hidden sandbox="allow-scripts" title="'
                .$t('animation_open_preview').'"></iframe></div>';
        }
        echo '</section>';
    }

    private static function range(string $key,array $rule): void
    {
        [$min,$max,$default] = self::RANGES[$key];
        $value = (int)($rule[$key] ?? $default);
        echo '<label>'.StudioText::label('policy_'.$key).' <input type="range" name="policy_'.$key.'" min="'.$min.'" max="'
            .$max.'" step="1" value="'.$value.'" data-atf-animation-range><output>'.$value.'</output></label>';
    }

    private static function states(): array
    {
        $states = ['default','hover','focus','focus-visible','active','pressed','disabled','loading','invalid','error','expanded','collapsed','selected','success','open','checked'];
        foreach (VisualContract::catalog() as $entry) array_push($states,...$entry['contract']['states']);
        return array_values(array_unique($states));
    }

    public static function render(array $view,array $matrix,string $form,string $hidden): void
    {
        global $db;
        require_once __DIR__.'/ComponentEditor.php';
        $catalog = VisualContract::catalog();
        $targets = $states = $assets = [];
        foreach ($catalog as $id=>$entry) {
            if (!$entry['active'] || $entry['contract']['criticality'] !== 'presentation') continue;
            $targets[$id] = ComponentEditor::name($id,$entry['contract']);
            $states[$id] = self::choices('animation_state_',$entry['contract']['states']);
        }
        if (!$targets) {
            echo '<p>'.StudioText::label('animation_unavailable').'</p>';
            return;
        }
        if ($matrix && StudioV1::allowed('assets')) {
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            $resources = new \ATF\Assets\Catalog($db);
            foreach ($matrix as $revision=>$entry) {
                if (!$entry['selectable'] || !in_array($entry['role'],['animation','effect'],true)) continue;
                try {
                    $record = $resources->revision($revision);
                    $passport = json_decode($record['passport_json'],true,64,JSON_THROW_ON_ERROR);
                    $assets[$revision] = ['name'=>$passport['name'].' · '.StudioText::raw('animation_revision').' '
                        .(int)$record['revision_no'],'rule'=>VisualPolicy::fromAsset($passport)];
                } catch (DomainException) { /* An invalid resource is not selectable in Studio. */ }
            }
        }
        $t = [StudioText::class,'label'];
        $existing = (array)($view['resolved']->animations->{'atf.managed'} ?? []);
        $local = (array)($view['config']->animations->{'atf.managed'} ?? []);
        echo '<p>'.$t('effect_limits').'</p>';
        if (StudioV1::allowed('assets')) echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio',[
            'studio_area'=>'library','resource_group'=>'effects']),StudioText::raw('library_group_effects'));
        foreach ([''=>null] + array_intersect_key($existing,$targets) as $id=>$rule) {
            $target = $id ?: (isset($targets['atf.studio.card']) ? 'atf.studio.card' : array_key_first($targets));
            $mode = $id === '' || isset($local[$id]) ? (empty($rule->disabled) ? 'local' : 'disabled') : 'inherit';
            echo '<details data-atf-animation-rule><summary>'.($id === '' ? $t('animation_new') : UI::e($targets[$id])
                .' · '.$t('animation_assignment_'.$mode)).'</summary>'.$form.' data-atf-advanced-policy data-atf-animation-states="'
                .UI::e(json_encode($states,JSON_THROW_ON_ERROR)).'">'.$hidden
                .'<input type="hidden" name="policyKind" value="animation"><input type="hidden" name="policyTarget" value="'.UI::e($id).'">';
            if ($id === '') echo self::select('effectComponent','policy_effectComponent',$targets,$target);
            echo self::select('animationAssignment','animation_assignment',self::choices('animation_assignment_',['local','inherit','disabled']),$mode);
            $options = $assets;
            if (isset($rule->resourceRevisionId) && !isset($options[$rule->resourceRevisionId])) {
                $options[$rule->resourceRevisionId] = ['name'=>StudioText::raw('forum_preview_missing_resource'),'rule'=>(array)$rule];
            }
            self::controls((array)$rule,array_keys($states[$target]),$options);
            echo '<button name="studio_action" value="families.policy">'.$t('visual_save').'</button> ';
            if (StudioV1::allowed('preview')) echo '<button type="button" data-atf-visual-preview>'.$t('animation_component_preview').'</button>';
            echo '<output aria-live="polite"></output></form></details>';
        }
    }

    public static function preview(object $request): array
    {
        $rule = self::input($request);
        $motion = $request->get_input('auditionMotion');
        if (!in_array($motion,VisualPolicy::MOTION,true)) $motion = 'moderate';
        require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
        $managed = \ATF\Runtime\VisualAssets::preview('gothic',false,['atf.studio.card'=>$rule],$motion,true);
        if (!$managed) throw new DomainException('atf.preview_channel');
        $t = [StudioText::class,'label'];
        $sample = '<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; '
            .'style-src &apos;unsafe-inline&apos;; script-src '.UI::e($managed['csp']).'">'
            .'<style>body{font:15px system-ui;margin:1rem;color:#dee7f2;background:#141b26}.sample{margin:1rem auto;max-width:21rem;'
            .'position:relative;padding:1.5rem;background:#24354d;border:1px solid #60799d;border-radius:.6rem}'
            .'button{background:#d1e2fc;color:#102039;border:0;border-radius:.3rem;padding:.45rem .8rem;margin:.3rem}'
            .file_get_contents(dirname(__DIR__,2).'/assets/studio-visual.css').'</style>'
            .'<body><div class="sample" data-atf-component="atf.studio.card" data-atf-state="'.UI::e($rule['state'] ?: 'default')
            .'"><strong>'.$t('effect_'.str_replace('-','_',$rule['type'])).'</strong><p>'.$t('animation_sample').'</p></div>'
            .'<button data-atf-preview-play-effects>'.$t('animation_play').'</button> <button data-atf-preview-pause-effects aria-pressed="false">'
            .$t('animation_pause').'</button> <button data-atf-preview-stop-effects>'
            .$t('animation_stop').'</button> <button data-atf-preview-play-effects>'.$t('animation_replay').'</button>'
            .'<output data-atf-preview-effect-status aria-live="polite" data-playing="'.$t('effect_playing').'" data-idle="'
            .$t('effect_idle').'" data-paused="'.$t('animation_paused').'" data-reduced="'.$t('effect_reduced').'">'.$t('effect_idle').'</output>'.$managed['source'].'</body>';
        return ['sample'=>$sample,'channel'=>$managed['channel']];
    }
}
