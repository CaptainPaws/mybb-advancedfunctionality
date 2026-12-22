<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\HeaderAppearance;
use ATF\Components\Recipe;
use ATF\Components\VisualContract;
use ATF\Families\VisualPolicy;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Families/VisualPolicy.php';
require_once __DIR__.'/StudioText.php';

final class PolicyEditor
{
    public static function input(object $request): array
    {
        $kind = $request->get_input('policyKind');
        $owner = ['header'=>'fastnews','personal'=>'advancedappearance','element'=>'advancedelementtheme'][$kind] ?? null;
        if ($owner !== null && !af_is_addon_enabled($owner)) throw new \DomainException('atf.policy_target');
        $target = $request->get_input('policyTarget');
        if ($kind === 'animation' && $target === '') $target = $request->get_input('effectComponent');
        $reset = $request->get_input('resetPolicy') === '1';
        $values = [];
        if (!$reset) {
            $strings = match ($kind) {
                'animation'=>['type','trigger','direction','easing','state'],
                'personal'=>['mode','accent','frame','material','motion'],
                'element'=>['accent','frame','material','motion','icon'],
                'header'=>$target === 'appearance' ? ['frame','material','typography','fit'] : [],
                default=>throw new \DomainException('atf.policy_target'),
            };
            $numbers = match ($kind) {
                'animation'=>['duration','delay','intensity','iterations'],
                'element'=>['effectBudget'],
                'header'=>$target === 'appearance' ? ['height'] : [],
                default=>[],
            };
            foreach ($strings as $key) {
                $value = $request->get_input($key === 'motion' ? 'policy_motion' : $key);
                if ($value !== '') $values[$key] = $value;
            }
            foreach ($numbers as $key) {
                $number = self::integer($request->get_input('policy_'.$key));
                if ($number !== null) $values[$key] = $number;
            }
            if ($kind === 'personal') $values['overrides'] = array_values($request->get_input('overrides',\MyBB::INPUT_ARRAY));
            if ($kind === 'element') $values['chip'] = $request->get_input('chip') === '1';
            if ($kind === 'header') {
                $values['revision'] = $request->get_input('afnRevision');
                if ($target !== 'appearance') {
                    $patch = [];
                    foreach (['zone','position','style','text_align','anchor'] as $key) {
                        $value = $request->get_input($key);
                        if ($value !== '') $patch[$key] = $value;
                    }
                    foreach (['width','padding','order','max_width'] as $key) {
                        $value = $request->get_input('policy_'.$key);
                        $number = $key === 'width' && $value === 'auto' ? 'auto' : self::integer($value);
                        if ($number !== null) $patch[$key] = $number;
                    }
                    $values['patch'] = (object)$patch;
                }
            }
            $mediaField = $kind === 'header' && $target === 'appearance' ? 'image'
                : (in_array($kind,['element','personal'],true) ? 'ornament' : '');
            if ($mediaField !== '') {
                $revision = self::integer($request->get_input($mediaField));
                if ($revision) {
                    if (!StudioV1::allowed('assets')) throw new \DomainException('atf.build_missing_resource');
                    $values[$mediaField] = (object)['resourceRevisionId'=>$revision];
                }
            }
        }
        return compact('kind','target','values','reset');
    }

    private static function integer(string $value): ?int
    {
        if ($value === '') return null;
        if (!ctype_digit($value) || strlen($value) > 18) throw new \DomainException('atf.policy_target');
        return (int)$value;
    }

    private static function select(string $key,array $options,mixed $current = '',bool $optional = true): string
    {
        $t = [StudioText::class,'label'];
        $html = '<label>'.$t('policy_'.$key).' <select name="'.UI::e(in_array($key,['motion','width'],true) ? 'policy_'.$key : $key).'">'.($optional ? '<option value="">—</option>' : '');
        foreach ($options as $value=>$label) {
            $html .= '<option value="'.UI::e((string)$value).'"'.((string)$value === (string)$current ? ' selected' : '').'>'
                .UI::e($label).'</option>';
        }
        return $html.'</select></label> ';
    }

    private static function choices(array $values): array
    {
        return array_combine($values,$values);
    }

    private static function number(string $key,int $min,int $max,mixed $value): string
    {
        return '<label>'.StudioText::label('policy_'.$key).' <input type="number" name="policy_'.UI::e($key).'" min="'.$min
            .'" max="'.$max.'" value="'.UI::e((string)$value).'"></label> ';
    }

    private static function start(string $kind,string $target,string $form,string $hidden): void
    {
        echo $form.' data-atf-advanced-policy>'.$hidden.'<input type="hidden" name="policyKind" value="'.UI::e($kind).'">'
            .'<input type="hidden" name="policyTarget" value="'.UI::e($target).'">';
    }

    private static function end(): void
    {
        $t = [StudioText::class,'label'];
        echo '<label><input type="checkbox" name="resetPolicy" value="1"> '.$t('visual_reset').'</label> '
            .'<button name="studio_action" value="families.policy">'.$t('visual_save').'</button> ';
        if (StudioV1::allowed('preview')) echo '<button type="button" data-atf-visual-preview>'.$t('visual_preview').'</button>';
        echo '<output aria-live="polite"></output></form>';
    }

    public static function render(array $view,array $matrix,string $form,string $hidden): void
    {
        $t = [StudioText::class,'label'];
        $config = $view['resolved'];
        $materials = self::choices(array_values(array_intersect(array_keys((array)$config->materials),array_keys((array)$config->animations))));
        $art = [];
        foreach ($matrix as $id=>$entry) {
            if (!$entry['selectable']) continue;
            if (in_array($entry['role'],['image','svg','ornament','background','texture'],true)) $art[$id] = $entry['slug'].' · #'.$id;
        }
        echo '<section id="atf-studio-policies" data-atf-area="policies" data-atf-workspace-mode="advanced" tabindex="-1"><h2>'.$t('policy_title').'</h2>'
            .'<details><summary>'.$t('policy_animation').'</summary>';
        $catalog = VisualContract::catalog();
        require_once __DIR__.'/ComponentEditor.php';
        $targets = [];
        foreach ($catalog as $id=>$entry) {
            if ($entry['active'] && $entry['contract']['criticality'] === 'presentation') {
                $targets[$id] = ComponentEditor::name($id,$entry['contract']);
            }
        }
        $effects = [];
        foreach (VisualPolicy::EFFECTS as $type) $effects[$type] = StudioText::raw('effect_'.$type);
        echo '<p>'.$t('effect_limits').'</p>';
        $existing = (array)($config->animations->{'atf.managed'} ?? []);
        foreach ([''=>null] + $existing as $id=>$effect) {
            self::start('animation',$id,$form,$hidden);
            if ($id === '') {
                echo self::select('effectComponent',$targets,'atf.studio.card',false);
            } else echo '<strong>'.UI::e($targets[$id] ?? $id).'</strong> ';
            foreach (['type'=>[VisualPolicy::EFFECTS,'lift'],'trigger'=>[VisualPolicy::TRIGGERS,'hover'],
                'direction'=>[['normal','reverse','alternate'],'normal'],'easing'=>[Recipe::EASING,'ease-out']] as $key=>[$options,$fallback]) {
                echo self::select($key,$key === 'type' ? $effects : self::choices($options),$effect->$key ?? $fallback,false);
            }
            $states = $catalog[$id]['contract']['states'] ?? ['default','hover','focus','selected','invalid','loading'];
            echo self::select('state',self::choices($states),$effect->state ?? 'default',false);
            foreach (['duration'=>[200,10000,900],'delay'=>[0,5000,0],'iterations'=>[1,10,1],'intensity'=>[0,100,50]]
                as $key=>[$min,$max,$fallback]) echo self::number($key,$min,$max,$effect->$key ?? $fallback);
            self::end();
        }
        echo '</details>';
        foreach (['personal'=>['advancedappearance',VisualPolicy::PERSONAL,'personalAppearance'],
            'element'=>['advancedelementtheme',VisualPolicy::ELEMENT,'elementTheme']] as $kind=>[$owner,$surfaces,$section]) {
            echo '<details><summary>'.$t('policy_'.$kind).'</summary>';
            if (!af_is_addon_enabled($owner)) {
                echo '<p>'.$t('policy_disabled').'</p></details>';
                continue;
            }
            foreach ($surfaces as $surface) {
                $rule = $config->policies->$section->$surface ?? new \stdClass();
                $local = $kind === 'element' && in_array($surface,['postbit','profile'],true);
                echo '<fieldset><legend>'.$t('policy_surface_'.$surface).'</legend>';
                self::start($kind,$surface,$form,$hidden);
                if ($kind === 'personal') echo self::select('mode',self::choices(['adaptive','personal']),$rule->mode ?? 'adaptive',false);
                echo '<label>'.$t('policy_accent').' <input name="accent" pattern="#[a-fA-F0-9]{6}" maxlength="7" value="'
                    .UI::e($rule->accent ?? '').'"></label> ';
                if (!$local) {
                    $roles = $kind === 'personal' ? ['avatar','card','post'] : ['card','page'];
                    $frames = self::choices(array_values(array_intersect($roles,array_keys((array)$config->frames))));
                    echo self::select('frame',$frames,$rule->frame ?? '').self::select('material',$materials,$rule->material ?? '');
                }
                if ($art) echo self::select('ornament',$art,$rule->ornament->resourceRevisionId ?? '');
                echo self::select('motion',self::choices($local ? ['minimal'] : VisualPolicy::MOTION),$rule->motion ?? 'minimal',false);
                if ($kind === 'element') {
                    echo self::select('icon',self::choices(VisualPolicy::ICONS),$rule->icon ?? '');
                    if (!$local) echo self::number('effectBudget',0,100,$rule->effectBudget ?? 50);
                    echo '<label><input name="chip" type="checkbox" value="1"'.(!empty($rule->chip) ? ' checked' : '').'>'.$t('policy_chip').'</label>';
                } else {
                    foreach (['accent','frame','ornament','background','motion'] as $field) {
                        echo '<label><input type="checkbox" name="overrides[]" value="'.$field.'"'
                            .(in_array($field,$rule->overrides ?? [],true) ? ' checked' : '').'>'.$t('policy_'.$field).'</label> ';
                    }
                }
                self::end();
                echo '</fieldset>';
            }
            echo '</details>';
        }
        echo '<details><summary>'.$t('policy_header').'</summary>';
        self::headerEditor($config,$materials,$art,$form,$hidden);
        echo '</details></section>';
    }

    private static function headerEditor(object $config,array $materials,array $art,string $form,string $hidden): void
    {
        $t = [StudioText::class,'label'];
        $record = HeaderAppearance::published();
        if (($record['source'] ?? '') !== 'current') {
            echo '<p>'.$t('policy_afn_snapshot').'</p>';
            return;
        }
        require_once AF_ADDONS.'fastnews/header-composition.php';
        $header = $config->defaults->headerVisual ?? new \stdClass();
        $hidden .= '<input name="afnRevision" type="hidden" value="'.UI::e($record['revision']).'">';
        $rule = $header->appearance ?? new \stdClass();
        self::start('header','appearance',$form,$hidden);
        echo self::select('material',$materials,$rule->material ?? '')
            .self::select('frame',isset($config->frames->header) ? ['header'=>'header'] : [],$rule->frame ?? '')
            .self::select('typography',HeaderAppearance::FONTS,$rule->typography ?? '')
            .self::select('fit',self::choices(['cover','contain','fill']),$rule->fit ?? '')
            .self::number('height',100,800,$rule->height ?? '');
        if ($art) echo self::select('image',$art,$rule->image->resourceRevisionId ?? '');
        self::end();
        foreach ($record['data']['header']['panel']['blocks'] ?? [] as $id=>$block) {
            echo '<details><summary>'.UI::e($block['title'] ?: $id).' · '.UI::e($id).'</summary>';
            foreach (VisualPolicy::HEADER_MODES as $device) {
                $key = $device.':'.$id;
                $patch = $header->$key->patch ?? new \stdClass();
                echo '<fieldset><legend>'.UI::e($device).'</legend>';
                self::start('header',$key,$form,$hidden);
                foreach (['zone'=>['hero','panel','below'],'width'=>['auto',...range(1,12)],'position'=>['flow','row'],
                    'style'=>['default','plain','surface','transparent','separator','glass','card','framed'],
                    'text_align'=>['start','center','end'],'anchor'=>['flow',...AF_FASTNEWS_HERO_ANCHORS]] as $name=>$choices) {
                    echo self::select($name,self::choices($choices),$patch->$name ?? '');
                }
                foreach (['padding'=>64,'order'=>999,'max_width'=>1200] as $name=>$max) {
                    echo self::number($name,0,$max,$patch->$name ?? '');
                }
                self::end();
                echo '</fieldset>';
            }
            echo '</details>';
        }
    }
}
