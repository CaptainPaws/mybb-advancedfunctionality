<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Layout;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/Layout.php';
require_once __DIR__.'/StudioText.php';

final class ComponentEditor
{
    public static function input(object $request): array
    {
        $scope = [];
        foreach (['context','variant','size','state','secondary'] as $key) $scope[] = $request->get_input($key);
        $resetComponent = $request->get_input('resetComponent') === '1';
        $reset = $resetComponent || $request->get_input('resetRule') === '1';
        $properties = [];
        if (!$reset) {
            foreach (Layout::NUMERIC as $key=>$_) {
                $value = $request->get_input('visual_'.$key);
                if ($value === '') continue;
                if (!ctype_digit($value) || strlen($value) > 4) throw new \DomainException('atf.layout_rule');
                $properties[$key] = (int)$value;
            }
            foreach (array_merge(array_keys(Layout::CHOICES),['surface','text','border','material','frame','recipe']) as $key) {
                $value = $request->get_input($key);
                if ($value !== '') $properties[$key] = $value;
            }
            $slot = $request->get_input('styledSlot');
            if ($slot !== '') {
                $slotStyle = ['slot'=>$slot];
                foreach (['padding','width'] as $key) {
                    $value = $request->get_input('slot_'.$key);
                    if ($value === '') continue;
                    if (!ctype_digit($value) || strlen($value) > 4) throw new \DomainException('atf.layout_rule');
                    $slotStyle[$key] = (int)$value;
                }
                $properties['slotStyle'] = (object)$slotStyle;
            }
            if ($request->get_input('editOrder') === '1') {
                $properties['order'] = array_values($request->get_input('slotOrder',\MyBB::INPUT_ARRAY));
            }
        }
        return ['component'=>$request->get_input('visualComponent'),'scope'=>$scope,'properties'=>$properties,'reset'=>$reset,'resetComponent'=>$resetComponent];
    }

    private static function select(string $name,array $options,string $current,bool $empty = true,array $labels = []): string
    {
        $html = '<select name="'.UI::e($name).'">'.($empty ? '<option value="">—</option>' : '');
        foreach ($options as $value) {
            $html .= '<option value="'.UI::e($value).'"'.($current === $value ? ' selected' : '').'>'.UI::e($labels[$value] ?? $value).'</option>';
        }
        return $html.'</select>';
    }

    public static function name(string $id, array $contract): string
    {
        $label = match ($id) {
            'atf.thread.editor'=>'visual_thread_editor','atf.index.statistics'=>'visual_statistics',
            'atf.index.forum-card'=>'visual_forum_card', 'atf.index.category'=>'native_category',
            'atf.menu.rail'=>'native_menu_rail', 'atf.menu.navigation'=>'native_menu_shell',
            'atf.forum.topic-card'=>'native_topic_card', 'atf.header.panel'=>'native_header','atf.thread.breadcrumbs'=>'native_breadcrumbs',
            'atf.postbit.composition'=>'native_postbit','atf.fastnews.block'=>'native_fastnews',
            'atf.charactersheet.page'=>'native_sheet','atf.charactersheet.application'=>'policy_surface_application',
            'atf.inventory.page'=>'native_inventory',
            'atf.shop.page'=>'native_shop','atf.acs.thread','atf.acs.combat-result'=>'native_combat','atf.modal.host'=>'native_modal',
            default=>null,
        };
        if ($label !== null) return StudioText::raw($label);
        return StudioText::raw('visual_role_'.$contract['role']);
    }

    private static function scopeLabel(string $axis,string $value): string
    {
        if ($axis === 'context') {
            if ($value === 'base') return StudioText::raw('visual_all_widths');
            [$kind,$width] = explode('-',$value,2);
            return StudioText::raw('visual_width_'.$kind).' ≤ '.$width.' px';
        }
        if ($axis === 'state' || $axis === 'secondary') {
            $key = 'animation_state_'.str_replace('-','_',$value);
        } else {
            $key = 'visual_option_'.str_replace('-','_',$value);
        }
        $label = StudioText::raw($key);
        return $label === $key ? $value : $label;
    }

    public static function render(string $id,array $contract,array $view,string $form,string $hidden): void
    {
        $resolved = $view['resolved'];
        $draft = $view['config'];
        $parent = count($view['lineage']) > 1
            ? \ATF\Families\Inheritance::flatten(array_slice($view['lineage'],0,-1)) : null;
        $rules = (array)($resolved->components->$id->visual ?? []);
        $catalog = [$id=>['active'=>true,'contract'=>$contract]];
        foreach ($rules as $key=>$rule) {
            $scope = explode(':',(string)$key);
            if (count($scope) !== 5 || !$rule instanceof \stdClass) throw new \DomainException('atf.layout_target');
            Layout::address($scope,$contract);
            Layout::properties($id,(array)$rule,$catalog,$resolved);
        }
        $t = [StudioText::class,'label'];
        $base = 'base:default:default:default:';
        $examples = [''=>new \stdClass()];
        $frameRole = match (\ATF\Components\VisualContract::nativePresentation($id)) {
            'forum'=>'forum','card'=>'card','postbit'=>'post','category'=>'category',
            'editor'=>'thread-editor','statistics'=>'statistics','header'=>'header','rail'=>'navigation',
            default=>$contract['frameRole'] ?? 'none',
        };
        echo '<nav class="atf-studio-toolbar" aria-label="'.$t('workspace_inspector_tools').'">'
            .'<a href="#atf-studio-recipes" data-atf-area-link data-atf-recipe-role="'.UI::e($frameRole).'">'.$t('workspace_frame_ornament').'</a>'
            .'<a href="#atf-studio-recipes" data-atf-area-link>'.$t('material_assignments').'</a>'
            .'<a href="#atf-studio-animation" data-atf-area-link data-atf-effect-component="'.UI::e($id).'">'.$t('policy_animation').'</a>'
            .'<a href="#atf-studio-policies" data-atf-area-link data-atf-workspace-mode="advanced">'.$t('policy_title').'</a></nav>';
        foreach ([$base=>$rules[$base] ?? new \stdClass()] + $examples + $rules as $key=>$properties) {
            [$context,$variant,$size,$state,$secondary] = $key === '' ? ['base','default','default','default',''] : explode(':',$key);
            $own = $draft->components->$id->visual->$key ?? null;
            $local = $own ?? new \stdClass();
            if ($own) $properties = $parent->components->$id->visual->$key ?? new \stdClass();
            $axes = ['context'=>[Layout::CONTEXTS,$context], 'variant'=>[$contract['variants'],$variant],
                'size'=>[$contract['sizes'],$size],'state'=>[$contract['states'],$state],
                'secondary'=>[array_values(array_intersect($contract['states'],['hover','active','focus','focus-visible'])),$secondary]];
            $legend = $t('visual_new_rule');
            if ($key !== '') {
                $scopeLabels = [];
                foreach ($axes as $axis=>[$options,$value]) {
                    if ($value !== '') $scopeLabels[] = self::scopeLabel($axis,$value);
                }
                $legend = UI::e(implode(' · ',$scopeLabels)).' · '.$t($own ? 'visual_local' : 'visual_inherited');
            }
            echo '<details'.($key === $base ? ' open' : ' data-atf-workspace-mode="advanced"')
                .'><summary>'.($key === $base ? $t('visual_base_properties') : $legend).'</summary>'.$form
                .' data-atf-component-rule'.($key === $base ? ' data-atf-base-rule' : '')
                .(\ATF\Components\VisualContract::nativePresentation($id) !== null ? ' data-atf-native-rule' : '').'>'.$hidden
                .'<input type="hidden" name="visualComponent" value="'.UI::e($id).'">'
                .'<input type="hidden" name="visualEditorKey" value="'.UI::e($key).'">';
            foreach ($axes as $axis=>[$options,$value]) {
                if ($key !== '') echo '<input type="hidden" name="'.$axis.'" value="'.UI::e($value).'">';
                else {
                    $labels = array_map(static fn(string $option): string => self::scopeLabel($axis,$option),$options);
                    echo '<label>'.$t('visual_'.$axis).' '.self::select($axis,$options,$value,$axis === 'secondary',
                        array_combine($options,$labels)).'</label> ';
                }
            }
            if ($key !== '' && (array)($rules[$key] ?? [])) {
                echo '<dl class="atf-studio-property-sources" data-atf-workspace-mode="advanced">';
                foreach ((array)$rules[$key] as $name=>$value) {
                    if (!is_scalar($value)) continue;
                    $origin = $t('visual_inherited');
                    foreach (array_reverse($view['lineage']) as $index=>$family) {
                        $source = $family->config();
                        if (!isset($source->components->$id->visual->$key->$name)) continue;
                        $origin = $index === 0 ? $t('visual_local') : UI::e($source->name);
                        break;
                    }
                    echo '<dt>'.$t('visual_'.$name).'</dt><dd>'.UI::e((string)$value).' · '.$origin.'</dd>';
                }
                echo '</dl>';
            }
            $native = \ATF\Components\VisualContract::nativeNumbers($id);
            $geometry = $native !== [];
            if ($geometry) echo '<fieldset><legend>'.$t('visual_geometry').'</legend>';
            foreach (Layout::CHOICES as $name=>$choices) {
                if ($native !== null || $contract['type'] === 'primitive') continue;
                if ($name === 'mode' && count($contract['slots']) !== 1) $choices = array_values(array_diff($choices,['overlay']));
                echo '<label data-atf-workspace-mode="advanced">'.$t('visual_'.$name).' '
                    .self::select($name,$choices,(string)($local->$name ?? '')).'</label> ';
            }
            $simple = ['radius','padding','width','minHeight','height','fontSize'];
            $numbers = $native === null ? Layout::NUMERIC : array_intersect_key(Layout::NUMERIC,array_flip($native));
            foreach ($numbers as $name=>[$min,$max]) {
                if ($contract['type'] === 'primitive' && in_array($name,['gap','columns'],true)) continue;
                echo '<label'.(in_array($name,$simple,true) ? '' : ' data-atf-workspace-mode="advanced"')
                    .'>'.$t('visual_'.$name).' <input type="number" name="visual_'.$name.'" min="'.$min.'" max="'.$max
                    .'" value="'.UI::e((string)($local->$name ?? '')).'" placeholder="'.UI::e((string)($properties->$name ?? '')).'"></label> ';
            }
            echo ($geometry ? '</fieldset>' : '').'<fieldset><legend>'.$t('visual_surface').'</legend>';
            foreach (['surface','text','border'] as $property) {
                if (!isset($contract['tokens'][$property])) continue;
                $fallback = $properties->$property ?? $view['tokens']['values'][$contract['tokens'][$property]] ?? '#808080';
                if (!is_string($fallback) || !preg_match('/^#[0-9a-f]{6}$/iD',$fallback)) $fallback = '#808080';
                echo '<div class="atf-studio-color-property"><label data-atf-workspace-mode="expert">'.$t('visual_'.$property)
                    .' <input name="'.$property.'" pattern="#[a-fA-F0-9]{6}" maxlength="7" value="'
                    .UI::e((string)($local->$property ?? '')).'" placeholder="'.UI::e($fallback).'"></label>'
                    .'<label>'.$t('visual_'.$property).' <input type="color" data-atf-component-color="'.$property
                    .'" value="'.UI::e((string)($local->$property ?? $fallback)).'"></label>'
                    .'<button type="button" data-atf-reset-component-color="'.$property.'">'.$t('visual_color_inherit')
                    .'</button></div>';
            }
            $names = array_values(array_intersect(array_keys((array)$resolved->materials),array_keys((array)$resolved->animations)));
            require_once dirname(__DIR__).'/Components/Recipe.php';
            $names = array_values(array_diff($names,[\ATF\Components\Recipe::FAMILY_MATERIAL]));
            $materialNames = [];
            foreach ($resolved->materials as $key=>$material) $materialNames[$key] = (string)($material->displayName ?? $key);
            if (isset($contract['tokens']['surface']) && $names
                && ($native === null || \ATF\Components\VisualContract::allowsNativeMaterial($id))) {
                foreach (['material','recipe'] as $name) echo '<label>'.$t('visual_'.$name).' '
                    .self::select($name,$names,(string)($local->$name ?? ''),true,$materialNames).'</label> ';
            }
            if (isset($contract['tokens']['surface']) && ($native === null || \ATF\Components\VisualContract::allowsNativeMaterial($id))) {
                echo ' <a href="#atf-studio-recipes" data-atf-area-link>'.$t('material_assignments').'</a>';
            }
            $role = $contract['frameRole'] ?? 'none';
            if ($native === null && isset($resolved->frames->$role)) echo '<label>'.$t('visual_frame').' '
                .self::select('frame',[$role],(string)($local->frame ?? '')).'</label> ';
            echo '</fieldset>';
            if ($native === null && $contract['type'] !== 'primitive') {
                $slots = $contract['slots'];
                $order = $local->order ?? $resolved->templates->$id->slots ?? array_keys($slots);
                if (!is_array($order)) throw new \DomainException('atf.template_slot');
                $order = Layout::normalizeSlots($id,$order);
                if (!array_is_list($order) || count($order) !== count($slots)) $order = array_keys($slots);
                echo '<fieldset data-atf-workspace-mode="advanced"><legend>'.$t('visual_order').'</legend><label><input type="checkbox" name="editOrder" value="1"'
                    .(isset($local->order) ? ' checked' : '').'>'.$t('visual_override_order').'</label><ol>';
                $original = array_keys($slots);
                $movable = array_keys(array_filter($slots,static fn(array $slot): bool => empty($slot['protected'])));
                foreach ($order as $position=>$slot) {
                    $fixed = !empty($slots[$original[$position]]['protected']);
                    echo '<li>'.($fixed
                        ? UI::e($original[$position]).' · '.$t('visual_protected').'<input type="hidden" name="slotOrder[]" value="'.UI::e($original[$position]).'">'
                        : self::select('slotOrder[]',$movable,$slot,false)).'</li>';
                }
                echo '</ol><label>'.$t('visual_styled_slot').' '
                    .self::select('styledSlot',$movable,$local->slotStyle->slot ?? '').'</label> ';
                foreach (['padding'=>64,'width'=>2560] as $measure=>$max) {
                    echo '<label>'.$t('visual_'.$measure).' <input type="number" name="slot_'.$measure.'" min="0" max="'.$max.'" value="'
                        .UI::e((string)($local->slotStyle->$measure ?? '')).'"></label> ';
                }
                echo '</fieldset>';
            }
            echo '<p>'.$t('visual_inherit_empty').'</p><label data-atf-workspace-mode="advanced"><input type="checkbox" name="resetRule" value="1"> '
                .$t('visual_reset').'</label> '
                .'<button name="studio_action" value="families.visual"'.($key === $base ? ' hidden' : '').'>'.$t('visual_save').'</button> ';
            if (StudioV1::allowed('preview')) echo '<button type="button" data-atf-visual-preview>'.$t('visual_preview').'</button>';
            echo '<output aria-live="polite"></output></form></details>';
        }
    }
}
