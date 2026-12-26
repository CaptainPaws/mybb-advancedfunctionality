<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\HeaderAppearance;
use ATF\Families\VisualPolicy;
use ATF\Families\Inheritance;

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
                'forum'=>['accent','text','frame','material','font','weight','motion'],
                'element'=>['accent','frame','material','motion','icon'],
                'header'=>$target === 'appearance' ? ['frame','material','typography','fit'] : [],
                default=>throw new \DomainException('atf.policy_target'),
            };
            $numbers = match ($kind) {
                'animation'=>['duration','delay','intensity','iterations'],
                'element'=>['effectBudget'],
                'forum'=>array_keys(VisualPolicy::FORUM_NUMBERS),
                'header'=>$target === 'appearance' ? ['height'] : [],
                default=>[],
            };
            foreach ($strings as $key) {
                $value = $kind === 'animation' && $key === 'type' ? ($request->get_input('effectType') ?: $request->get_input('type'))
                    : $request->get_input($key === 'motion' ? 'policy_motion' : $key);
                if ($value !== '') $values[$key] = $value;
            }
            foreach ($numbers as $key) {
                $number = self::integer($request->get_input('policy_'.$key));
                if ($number !== null) $values[$key] = $number;
            }
            if ($kind === 'personal' && $request->get_input('policyOverrideMode') !== 'inherit') $values['overrides'] = array_values($request->get_input('overrides',\MyBB::INPUT_ARRAY));
            if ($kind === 'element' && $request->get_input('chip') !== 'inherit') $values['chip'] = $request->get_input('chip') === '1';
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
        $result = compact('kind','target','values','reset');
        if ($kind === 'forum' && !$reset) {
            $result['copy'] = $request->get_input('forumCopy');
            foreach (['background','ornament','animation'] as $field) {
                $raw = $request->get_input($field);
                if ($raw === '') continue;
                if ($raw === 'none') {
                    $result['values'][$field] = 'none';
                    continue;
                }
                $id = self::integer($raw);
                if (!$id || !StudioV1::allowed('assets')) throw new \DomainException('atf.build_missing_resource');
                if ($field === 'animation') $result['animationRevision'] = $id;
                else $result['values'][$field] = (object)['resourceRevisionId'=>$id];
            }
        }
        if ($kind === 'animation') {
            $mode = $request->get_input('animationAssignment');
            if ($mode !== '' && !in_array($mode,['local','inherit','disabled'],true)) throw new \DomainException('atf.policy_target');
            $result['reset'] = $reset || $mode === 'inherit';
            $result['disable'] = $mode === 'disabled';
            $result['animationRevision'] = self::integer($request->get_input('animationRevision')) ?? 0;
        }
        return $result;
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
        $html = '<label>'.$t('policy_'.$key).' <select name="'.UI::e(in_array($key,['motion','width'],true) ? 'policy_'.$key : $key).'">'.($optional ? '<option value="">'.$t('policy_inherit_setting').'</option>' : '');
        foreach ($options as $value=>$label) {
            $html .= '<option value="'.UI::e((string)$value).'"'.((string)$value === (string)$current ? ' selected' : '').'>'
                .UI::e((string)$label).'</option>';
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

    private static function start(string $kind,string $target,string $form,string $hidden,bool $editor = false): void
    {
        echo $form.' data-atf-advanced-policy'.($editor ? ' data-atf-policy-editor' : '').'>'.$hidden.'<input type="hidden" name="policyKind" value="'.UI::e($kind).'">'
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

    private static function translated(array $values,string $prefix = 'policy_value_'): array
    {
        $labels = [];
        foreach ($values as $value) $labels[$value] = StudioText::raw($prefix.$value);
        return $labels;
    }

    private static function describe(mixed $value,array $labels): string
    {
        if (is_object($value)) return $labels[$value->resourceRevisionId ?? 0] ?? StudioText::raw('policy_resource');
        if (is_array($value)) {
            return $value ? implode(', ',array_map(static fn($key)=>StudioText::raw('policy_'.$key),$value)) : StudioText::raw('policy_none');
        }
        if (is_bool($value)) return StudioText::raw($value ? 'policy_value_on' : 'policy_value_off');
        return $labels[$value] ?? (string)$value;
    }

    private static function sources(array $view,array $parents,string $section,string $surface,array $labels): void
    {
        $t = [StudioText::class,'label'];
        $rule = (array)($view['resolved']->policies->$section->$surface ?? []);
        $inherited = (array)($parents ? Inheritance::flatten($parents)->policies->$section->$surface ?? [] : []);
        $lineage = array_reverse($view['lineage']);
        echo '<div data-atf-policy-sources><table><thead><tr><th>'.$t('policy_setting').'</th><th>'.$t('policy_effective')
            .'</th><th>'.$t('policy_inherited').'</th><th>'.$t('policy_source').'</th></tr></thead><tbody>';
        if (!$rule) echo '<tr><td colspan="4">'.$t('policy_defaults').'</td></tr>';
        foreach ($rule as $field=>$value) {
            $source = $t('policy_defaults');
            $inheritedSource = '';
            foreach ($lineage as $index=>$family) {
                $config = $family->config();
                if (!isset($config->policies->$section->$surface->$field)) continue;
                if ($index === 0) {
                    $source = $t('policy_this_family');
                } else {
                    $inheritedSource = UI::e($config->name);
                    if ($source === $t('policy_defaults')) $source = $inheritedSource;
                    break;
                }
            }
            echo '<tr><th scope="row">'.$t('policy_'.$field).'</th><td>'.UI::e(self::describe($value,$labels[$field] ?? []))
                .'</td><td>'.(array_key_exists($field,$inherited) ? UI::e(self::describe($inherited[$field],$labels[$field] ?? [])).' <small>'.$inheritedSource.'</small>' : $t('policy_default_value'))
                .'</td><td>'.$source.'</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function render(array $view,array $matrix,string $form,string $hidden): void
    {
        $t = [StudioText::class,'label'];
        $config = $view['resolved'];
        $parents = array_slice($view['lineage'],0,-1);
        $materials = [];
        foreach (array_intersect(array_keys((array)$config->materials),array_keys((array)$config->animations)) as $id) {
            $materials[$id] = $config->materials->$id->label ?? $config->materials->$id->name ?? $id;
        }
        $art = [];
        foreach ($matrix as $id=>$entry) {
            if ($entry['selectable'] && in_array($entry['role'],['image','svg','ornament','background','texture'],true)) {
                $art[$id] = $entry['name'] ?? $entry['slug'];
            }
        }
        echo '<section id="atf-studio-policies" data-atf-area="policies" data-atf-workspace-mode="advanced" tabindex="-1"><h2>'.$t('policy_title').'</h2>'
            .'<p>'.$t('policy_intro').'</p>';
        foreach (['personal'=>['advancedappearance',VisualPolicy::PERSONAL,'personalAppearance'],
            'element'=>['advancedelementtheme',VisualPolicy::ELEMENT,'elementTheme']] as $kind=>[$owner,$surfaces,$section]) {
            echo '<h3>'.$t('policy_'.$kind).'</h3><p>'.$t('policy_help_'.$kind).'</p>';
            if (!af_is_addon_enabled($owner)) {
                echo '<p>'.$t('policy_disabled').'</p>';
                continue;
            }
            foreach ($surfaces as $surface) {
                $local = $view['config']->policies->$section->$surface ?? new \stdClass();
                $effective = $config->policies->$section->$surface ?? new \stdClass();
                $localOnly = $kind === 'element' && in_array($surface,['postbit','profile'],true);
                $frameRoles = array_values(array_intersect(VisualPolicy::frameRoles($kind,$surface),array_keys((array)$config->frames)));
                $labels = [
                    'mode'=>self::translated(['adaptive','personal']), 'motion'=>self::translated(VisualPolicy::MOTION),
                    'icon'=>self::translated(VisualPolicy::ICONS), 'ornament'=>$art, 'material'=>$materials,
                    'frame'=>self::translated($frameRoles,'policy_role_'),
                ];
                echo '<details name="atf-policy" class="atf-policy-card"><summary>'.$t('policy_surface_'.$surface)
                    .'<small data-atf-policy-badge>'.((array)$local ? $t('policy_this_family') : $t('policy_inherited')).'</small></summary>'
                    .'<p>'.$t('policy_affects_'.$surface).'</p>';
                self::sources($view,$parents,$section,$surface,$labels);
                self::start($kind,$surface,$form,$hidden,true);
                echo '<div class="atf-policy-controls">';
                if ($kind === 'personal') {
                    echo '<fieldset class="atf-policy-modes"><legend>'.$t('policy_mode').'</legend>';
                    foreach ([''=> 'policy_inherit_setting','adaptive'=>'policy_value_adaptive','personal'=>'policy_value_personal'] as $value=>$label) {
                        $checked = ($local->mode ?? '') === $value ? ' checked' : '';
                        echo '<label><input type="radio" name="mode" value="'.$value.'"'.$checked.'> '.$t($label).'</label>';
                    }
                    echo '</fieldset>';
                }
                $accent = $local->accent ?? '';
                echo '<label class="atf-policy-color">'.$t('policy_accent').' <input type="color" data-atf-policy-color aria-label="'
                    .$t('policy_accent').'" value="'.UI::e($effective->accent ?? '#789abc').'"><input name="accent" pattern="#[a-fA-F0-9]{6}" maxlength="7" placeholder="'
                    .$t('policy_inherit_setting').'" value="'.UI::e($accent).'"> <button type="button" data-atf-policy-clear>'.$t('policy_inherit_setting').'</button></label>';
                if ($frameRoles) echo self::select('frame',$labels['frame'],$local->frame ?? '');
                if (!$localOnly && $materials) echo self::select('material',$materials,$local->material ?? '');
                if ($art) echo self::select('ornament',$art,$local->ornament->resourceRevisionId ?? '');
                echo self::select('motion',array_intersect_key($labels['motion'],array_fill_keys($localOnly ? ['minimal'] : VisualPolicy::MOTION,true)),
                    $local->motion ?? '');
                if ($kind === 'element') {
                    echo self::select('icon',$labels['icon'],$local->icon ?? '');
                    echo self::select('chip',['inherit'=>$t('policy_inherit_setting')]+self::translated(['1','0']),
                        isset($local->chip) ? (string)(int)$local->chip : 'inherit',false);
                    if (!$localOnly) echo self::number('effectBudget',0,100,$local->effectBudget ?? '');
                } else {
                    echo '<fieldset><legend>'.$t('policy_overrides').'</legend>'
                        .self::select('policyOverrideMode',['inherit'=>$t('policy_inherit_setting'),'local'=>$t('policy_this_family')],
                            isset($local->overrides) ? 'local' : 'inherit',false).'<div data-atf-policy-permissions>';
                    foreach (['accent','frame','ornament','background','motion'] as $field) {
                        echo '<label><input type="checkbox" name="overrides[]" value="'.$field.'"'
                            .(in_array($field,$local->overrides ?? $effective->overrides ?? [],true) ? ' checked' : '').'>'.$t('policy_'.$field).'</label> ';
                    }
                    echo '</div></fieldset>';
                }
                echo '</div>';
                $scenarios = ['postbit'=>'thread','thread'=>'thread','theme'=>'index-grid','profile'=>'profile','application'=>'application','character-sheet'=>'sheet'];
                self::actions($scenarios[$surface]);
                echo '</details>';
            }
        }
        self::forumEditor($view,$parents,$materials,$matrix,$form,$hidden);
        echo '<details name="atf-policy" class="atf-policy-card"><summary>'.$t('policy_header').'</summary>';
        self::headerEditor($config,$materials,$art,$form,$hidden);
        echo '</details></section>';
    }

    private static function actions(string $scenario, bool $forum = false): void
    {
        $t = [StudioText::class,'label'];
        echo '<div class="atf-policy-actions"><button name="studio_action" value="families.policy">'.$t('visual_save').'</button> '
            .'<label><input type="checkbox" name="resetPolicy" value="1"> '.$t('visual_reset').'</label>';
        if ($forum) {
            echo '<label>'.$t('forum_style_preview_layout').' <select data-atf-preview-only data-atf-forum-preview-layout>';
            foreach (['grid','full','mobile','page'] as $layout) {
                echo '<option value="'.$layout.'">'.$t('forum_style_'.$layout).'</option>';
            }
            echo '</select></label>';
        }
        if (StudioV1::allowed('preview') && ForumPreview::active($scenario)) {
            echo '<button type="button" data-atf-policy-compare data-scenario="'.$scenario.'" data-fallback="'
                .$t('policy_preview_error').'">'.$t('policy_compare').'</button>';
        }
        echo '</div><output data-atf-policy-status aria-live="polite"></output>'
            .'<div class="atf-policy-comparison" data-atf-policy-comparison hidden>';
        foreach (['before','after'] as $side) {
            $label = $t('policy_'.$side);
            echo '<figure><figcaption>'.$label.'</figcaption><iframe title="'.$label.'" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe></figure>';
        }
        echo '</div></form>';
    }

    private static function forumEditor(array $view,array $parents,array $materials,array $matrix,string $form,string $hidden): void
    {
        global $mybb;
        $targets = VisualPolicy::forumTargets();
        if (!$targets) return;
        $t = [StudioText::class,'label'];
        $target = $mybb->get_input('forum_policy');
        $isSelected = isset($targets[$target]);
        if (!$isSelected) $target = array_key_first($targets);
        $frames = self::translated(['category','forum','card'],'policy_role_');
        $assets = [];
        foreach (['background'=>['background','image','texture'],'ornament'=>['ornament','svg','image'],'animation'=>['animation','effect']] as $field=>$roles) {
            $assets[$field] = ['none'=>$t('policy_none')];
            foreach ($matrix as $id=>$entry) {
                if ($entry['selectable'] && in_array($entry['role'],$roles,true)) $assets[$field][$id] = $entry['name'] ?? $entry['slug'];
            }
        }
        $labels = $assets + ['frame'=>$frames,'material'=>$materials,
            'font'=>self::translated(array_keys(VisualPolicy::FORUM_FONTS),'forum_style_font_'),
            'motion'=>self::translated(VisualPolicy::MOTION)];
        $rules = (array)($view['resolved']->defaults->forumVisual ?? []);
        $local = $view['config']->defaults->forumVisual->$target ?? new \stdClass();
        $ancestorRules = (array)($parents ? Inheritance::flatten($parents)->defaults->forumVisual ?? [] : []);
        $effective = VisualPolicy::forumRule($rules,$target,$targets);
        $inherited = VisualPolicy::forumRule(array_replace($rules,[$target=>$ancestorRules[$target] ?? []]),$target,$targets);
        echo '<details name="atf-policy" class="atf-policy-card"'.($isSelected ? ' open' : '').'><summary>'.$t('policy_forums').'</summary>'
            .'<p>'.$t('policy_affects_forums').'</p><form method="get" action="index.php#atf-studio-policies">'
            .'<input type="hidden" name="module" value="advancedfunctionality"><input type="hidden" name="af_view" value="adaptivethemeframework">'
            .'<input type="hidden" name="atf_tab" value="studio"><input type="hidden" name="studio_area" value="families">'
            .'<input type="hidden" name="snapshot" value="'.$mybb->get_input('snapshot',\MyBB::INPUT_INT).'">'
            .'<label>'.$t('policy_forums').'<select name="forum_policy">';
        foreach ($targets as $key=>$entry) {
            $label = $t(str_starts_with($key,'category:') ? 'policy_role_category' : 'policy_role_forum');
            echo '<option value="'.UI::e($key).'"'.($key === $target ? ' selected' : '').'>'.$label.' · '.UI::e($entry['path']).'</option>';
        }
        echo '</select></label> <button>'.$t('policy_open').'</button></form>';
        echo '<div data-atf-policy-sources><table><thead><tr><th>'.$t('policy_setting').'</th><th>'.$t('policy_effective')
            .'</th><th>'.$t('policy_inherited').'</th><th>'.$t('policy_source').'</th></tr></thead><tbody>';
        foreach (VisualPolicy::FORUM_FIELDS as $field) {
            $source = $t('policy_defaults');
            foreach (array_reverse([...$targets[$target]['ancestors'],$target]) as $key) {
                if (!isset(((array)($rules[$key] ?? []))[$field])) continue;
                $source = $key !== $target ? UI::e($targets[$key]['name']) : $t('policy_this_family');
                if ($key === $target && !isset($local->$field)) {
                    foreach (array_reverse($parents) as $family) {
                        $ancestor = $family->config();
                        if (isset($ancestor->defaults->forumVisual->$target->$field)) { $source = UI::e($ancestor->name); break; }
                    }
                }
                break;
            }
            echo '<tr><th scope="row">'.$t('policy_'.$field).'</th><td>'.(isset($effective[$field]) ? UI::e(self::describe($effective[$field],$labels[$field] ?? [])) : $t('policy_default_value'))
                .'</td><td>'.(isset($inherited[$field]) ? UI::e(self::describe($inherited[$field],$labels[$field] ?? [])) : $t('policy_default_value'))
                .'</td><td>'.$source.'</td></tr>';
        }
        echo '</tbody></table></div>';
        self::start('forum',$target,$form,$hidden,true);
        echo '<div class="atf-policy-controls"><label class="atf-policy-color">'.$t('policy_accent').' <input type="color" data-atf-policy-color aria-label="'
            .$t('policy_accent').'" value="'.UI::e($effective['accent'] ?? '#789abc').'"><input name="accent" pattern="#[a-fA-F0-9]{6}" maxlength="7" placeholder="'
            .$t('policy_inherit_setting').'" value="'.UI::e($local->accent ?? '').'"> <button type="button" data-atf-policy-clear>'.$t('policy_inherit_setting').'</button></label>'
            .'<label>'.$t('policy_text').' <input name="text" pattern="#[a-fA-F0-9]{6}" maxlength="7" value="'.UI::e($local->text ?? '').'"></label>'
            .self::select('frame',$frames,$local->frame ?? '').self::select('material',$materials,$local->material ?? '');
        foreach ($assets as $field=>$choices) {
            $current = $local->$field ?? '';
            if (is_object($current)) $current = $current->resourceRevisionId ?? '';
            echo self::select($field,$choices,$current);
        }
        echo self::select('font',$labels['font'],$local->font ?? '')
            .self::select('weight',['400'=>$t('forum_style_regular'),'600'=>$t('forum_style_semibold'),'700'=>$t('forum_style_bold')],$local->weight ?? '')
            .self::select('motion',$labels['motion'],$local->motion ?? '');
        $copy = [];
        foreach ($targets as $key=>$entry) {
            if ($key !== $target && VisualPolicy::forumRule($rules,$key,$targets)) $copy[$key] = $entry['path'];
        }
        if ($copy) echo self::select('forumCopy',$copy);
        echo '<details data-atf-workspace-mode="advanced"><summary>'.$t('forum_style_geometry').'</summary>';
        foreach (VisualPolicy::FORUM_NUMBERS as $field=>[$min,$max]) echo self::number($field,$min,$max,$local->$field ?? '').'<small>'.$t('policy_effective').' · '
                .UI::e((string)($effective[$field] ?? $t('policy_default_value'))).'</small> ';
        echo '</details></div>';
        if (str_starts_with($target,'forum:') && StudioV1::allowed('security') && StudioV1::allowed('assets')
            && check_admin_permissions(['module'=>'forum','action'=>'management'],false)
            && \af_atf_forum_legacy_record((int)substr($target,6))) {
            echo '<p><button type="button" data-atf-forum-migrate data-pending="'.$t('forum_style_migrate_pending')
                .'" data-complete="'.$t('forum_style_migrate_saved').'" data-error="'.$t('forum_style_migrate_error').'">'.$t('forum_style_migrate').'</button></p>';
        }
        self::actions('index-grid',true);
        echo '</details>';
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
            echo '<details><summary>'.UI::e((string)(($block['title'] ?? '') ?: $id))
                .' · '.UI::e((string)$id).'</summary>';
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
