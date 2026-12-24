<?php
declare(strict_types=1);

namespace ATF\Components;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/VisualContract.php';

/** No markup, URLs or arbitrary selectors in layout rules. */
final class Layout
{
    public const MODES = ['grid','flex','stack','inline','container','overlay'];
    public const WIDTHS = ['base','834','390','320'];

    public static function normalizeSlots(string $id,array $slots): array
    {
        // The first Studio card contract had three slots. Its new action slot is last and protected.
        if ($id === 'atf.studio.card' && count($slots) === 3 && !in_array('actions',$slots,true)) $slots[] = 'actions';
        return $slots;
    }

    public static function slots(string $id, array $slots, array $catalog, ?string $selector = null): string
    {
        $entry = $catalog[$id] ?? null;
        $contract = $entry['contract'] ?? [];
        if (empty($entry['active']) || $contract['criticality'] !== 'presentation'
            || $contract['type'] === 'primitive' || !array_is_list($slots)) {
            throw new DomainException('atf.template_contract');
        }
        $remaining = $contract['slots'];
        $slots = self::normalizeSlots($id,$slots);
        if (count($slots) !== count($remaining)) throw new DomainException('atf.template_contract');
        $original = array_keys($remaining);
        $css = '';
        $selector ??= '[data-atf-component="'.$id.'"]';
        foreach ($slots as $order=>$slot) {
            if (!is_string($slot) || !isset($remaining[$slot])
                || (!empty($remaining[$slot]['protected']) && $original[$order] !== $slot)) {
                throw new DomainException('atf.template_slot');
            }
            unset($remaining[$slot]);
            $css .= $selector.' > [data-atf-slot="'.$slot.'"]{order:'.$order.'}';
        }
        return $css;
    }

    public static function css(string $family, string $id, object $rules, array $catalog): string
    {
        if (empty($catalog[$id]['active']) || !preg_match('/^[a-z][a-z0-9_.-]{0,95}$/D', $id)
            || !preg_match('/^[a-z][a-z0-9_-]{0,95}$/D', $family)) throw new DomainException('atf.layout_component');
        $contract = $catalog[$id]['contract'];
        if ($contract['criticality'] !== 'presentation') throw new DomainException('atf.layout_protected');
        $target = 'html[data-atf-build-family="'.$family.'"] > body.atf-active [data-atf-component="'.$id.'"]';
        $css = '';
        if (array_diff(array_keys((array)$rules), self::WIDTHS)) throw new DomainException('atf.layout_width');
        foreach (self::WIDTHS as $width) {
            if (!property_exists($rules, $width)) continue;
            $rule = $rules->$width;
            if (!$rule instanceof \stdClass || count((array)$rule) !== 5
                || !in_array($rule->variant ?? null, $contract['variants'], true)
                || !in_array($rule->state ?? null, $contract['states'], true)
                || !in_array($rule->mode ?? null, self::MODES, true)
                || !is_int($rule->gap ?? null) || $rule->gap < 0 || $rule->gap > 64
                || !is_int($rule->columns ?? null) || $rule->columns < 1 || $rule->columns > 6
                || $contract['type'] === 'primitive') throw new DomainException('atf.layout_rule');
            $selector = $target.'[class~="atf-'.$contract['role'].'--'.$rule->variant.'"][data-atf-state~="'.$rule->state.'"]';
            $declarations = match ($rule->mode) {
                'grid'=>'display:grid;grid-template-columns:repeat('.$rule->columns.',minmax(0,1fr))',
                'flex'=>'display:flex;flex-flow:row wrap',
                'stack'=>'display:flex;flex-flow:column nowrap',
                'inline'=>'display:inline-flex;flex-flow:row wrap',
                'container'=>'display:block;container-type:inline-size',
                'overlay'=>'display:grid;grid-template-columns:minmax(0,1fr)',
            };
            $block = $selector.'{'.$declarations.';gap:'.$rule->gap.'px}';
            if ($rule->mode === 'overlay') {
                if (count($contract['slots']) !== 1 || !empty(reset($contract['slots'])['protected'])) {
                    throw new DomainException('atf.layout_overlap');
                }
                $block .= $selector.' > [data-atf-slot]{grid-area:1/1}';
            }
            $css .= ($width === 'base' ? $block : '@media(max-width:'.$width.'px){'.$block.'}')."\n";
        }
        return $css;
    }

    public const CONTEXTS = ['base','viewport-1200','viewport-834','viewport-768','viewport-480','viewport-390','viewport-320',
        'container-834','container-480','container-390','container-320'];

    public const NUMERIC = [
        'columns'=>[1,6], 'gap'=>[0,64], 'padding'=>[0,64], 'margin'=>[0,64],
        'width'=>[1,2560], 'height'=>[1,2560], 'minWidth'=>[0,2560], 'maxWidth'=>[1,2560],
        'minHeight'=>[0,2560], 'maxHeight'=>[1,2560], 'fluidWidth'=>[1,100],
        'radius'=>[0,64], 'fontSize'=>[12,64],
    ];

    public const CHOICES = [
        'mode'=>self::MODES, 'direction'=>['row','column'], 'align'=>['start','center','end','stretch','baseline'],
        'justify'=>['start','center','end','space-between','space-around','space-evenly'],
    ];

    /** The key identifies only a registered presentation and a known adaptive query. */
    public static function address(array $scope,array $contract): string
    {
        [$context,$variant,$size,$state,$secondary] = $scope;
        if ($contract['criticality'] !== 'presentation' || !in_array($context,self::CONTEXTS,true)
            || !in_array($variant,$contract['variants'],true) || !in_array($size,$contract['sizes'],true)
            || !in_array($state,$contract['states'],true) || ($secondary !== ''
                && !($state !== $secondary && $state !== 'default'
                    && in_array($state,['selected','invalid','error','expanded','success'],true)
                    && in_array($secondary,['hover','active','focus','focus-visible'],true)
                    && in_array($secondary,$contract['states'],true)))) {
            throw new DomainException('atf.layout_target');
        }
        return implode(':',$scope);
    }

    public static function properties(string $id,array $values,array $catalog,object $config): array
    {
        $contract = $catalog[$id]['contract'] ?? throw new DomainException('atf.layout_target');
        $result = [];
        $native = VisualContract::nativeNumbers($id);
        if ($native !== null && array_diff(array_keys($values), [
            ...$native, ...array_intersect(['surface','text','border'],array_keys($contract['tokens'])),
            ...(VisualContract::allowsNativeMaterial($id) ? ['material','recipe'] : []),
        ])) {
            throw new DomainException('atf.layout_rule');
        }
        foreach ($values as $field=>$value) {
            if (isset(self::NUMERIC[$field])) {
                [$min,$max] = self::NUMERIC[$field];
                if (!is_int($value) || $value < $min || $value > $max) throw new DomainException('atf.layout_rule');
            } elseif (isset(self::CHOICES[$field])) {
                if (!in_array($value,self::CHOICES[$field],true)
                    || ($field === 'mode' && ($contract['type'] === 'primitive'
                        || ($value === 'overlay' && (count($contract['slots']) !== 1
                            || !empty(reset($contract['slots'])['protected'])))))) {
                    throw new DomainException('atf.layout_rule');
                }
            } elseif (in_array($field,['surface','text','border'],true)) {
                if (!is_string($value) || !isset($contract['tokens'][$field]) || !preg_match('/^#[0-9a-f]{6}$/iD',$value)) {
                    throw new DomainException('atf.layout_rule');
                }
            } elseif ($field === 'order') {
                if (!is_array($value)) throw new DomainException('atf.template_slot');
                self::slots($id,$value,$catalog);
            } elseif ($field === 'slotStyle') {
                $slot = $value->slot ?? '';
                if (!$value instanceof \stdClass || !isset($contract['slots'][$slot])
                    || !empty($contract['slots'][$slot]['protected']) || array_diff(array_keys((array)$value),['slot','padding','width'])) {
                    throw new DomainException('atf.template_slot');
                }
                foreach (['padding'=>64,'width'=>2560] as $measure=>$max) {
                    if (isset($value->$measure) && (!is_int($value->$measure) || $value->$measure < 0 || $value->$measure > $max)) {
                        throw new DomainException('atf.layout_rule');
                    }
                }
            } elseif ($field === 'frame') {
                if (!is_string($value) || $value !== ($contract['frameRole'] ?? 'none') || !isset($config->frames->$value)) {
                    throw new DomainException('atf.frame_role');
                }
            } elseif ($field === 'material' || $field === 'recipe') {
                require_once __DIR__.'/Recipe.php';
                if (!is_string($value) || $value === Recipe::FAMILY_MATERIAL || !isset($config->materials->$value,$config->animations->$value)
                    || !isset($contract['tokens']['surface'])) throw new DomainException('atf.material_missing');
                Recipe::validate($value,$config->materials->$value,$config->animations->$value);
            } else {
                throw new DomainException('atf.layout_rule');
            }
            $result[$field] = $value;
        }
        foreach ([['minWidth','maxWidth'],['minHeight','maxHeight']] as [$min,$max]) {
            if (isset($result[$min],$result[$max]) && $result[$min] > $result[$max]) throw new DomainException('atf.layout_rule');
        }
        return $result;
    }

    private static function stateSelector(string $state): string
    {
        if ($state === 'default') return '';
        $declared = '[data-atf-state~="'.$state.'"]';
        return match ($state) {
            'hover'=>':is(:hover,'.$declared.')',
            'active'=>':is(:active,'.$declared.')',
            'focus','focus-visible'=>':is(:focus-visible,:has(:focus-visible),'.$declared.')',
            'disabled'=>':is(:disabled,[aria-disabled="true"],'.$declared.')',
            'loading'=>':is([aria-busy="true"],'.$declared.')',
            default=>$declared,
        };
    }

    /** One compiler path for live candidates and frozen family builds. */
    public static function styles(object $config,array $catalog,array $textures = [],bool $layered = false,?callable $onInvalid = null): string
    {
        $css = $surfaces = '';
        foreach ($config->components as $id=>$component) {
            try {
                $legacy = isset($component->layout) ? self::css($config->id,$id,$component->layout,$catalog) : '';
                if (!isset($component->visual)) {
                    $css .= $legacy;
                    continue;
                }
                if (!$component->visual instanceof \stdClass || count((array)$component->visual) > 96 || empty($catalog[$id]['active'])) {
                    throw new DomainException('atf.layout_component');
                }
                $contract = $catalog[$id]['contract'];
                $byContext = $bySurface = [];
                foreach ($component->visual as $key=>$rule) {
                    $scope = explode(':',$key);
                    if (count($scope) !== 5 || !$rule instanceof \stdClass) throw new DomainException('atf.layout_target');
                    self::address($scope,$contract);
                    [$context,$variant,$size,$state,$secondary] = $scope;
                    $values = self::properties($id,(array)$rule,$catalog,$config);
                    $selector = 'html[data-atf-build-family="'.$config->id.'"] > body.atf-active [data-atf-component="'.$id.'"]'
                        .(VisualContract::nativePresentation($id) !== null ? '' : '[class~="atf-'.$contract['role'].'--'.$variant.'"]')
                        .'[data-atf-size="'.$size.'"]'.self::stateSelector($state)
                        .($secondary === '' ? '' : self::stateSelector($secondary));
                    $native = VisualContract::nativePresentation($id);
                    $target = match ($native) {
                        'category'=>$selector.' > .atf-forum-category__header',
                        'header'=>$selector.' > .atf-header-zones__frame',
                        'breadcrumbs'=>$selector.' > .atf-breadcrumbs__list',
                        default=>$selector,
                    };
                    $material = $values['material'] ?? $values['recipe'] ?? null;
                    if ($material !== null) {
                        $paintTarget = match ($id) {
                            VisualContract::FORUM_CARD=>$target.'::before,'.$target.' > .atf-forum-card__art',
                            VisualContract::CATEGORY=>$target.'::after',
                            default=>$target,
                        };
                        $backing = in_array($id,[VisualContract::FORUM_CARD,VisualContract::CATEGORY],true);
                        $record = $config->materials->$material;
                        $texture = $textures[$record->texture->resourceRevisionId ?? 0] ?? '';
                        $bySurface[$context][$key] = $paintTarget.'{'.Recipe::appearance(
                            $record,$texture,$backing,$native !== null ? ($values['border'] ?? '') : '').'}';
                    }
                    if ($id === VisualContract::FORUM_CARD) {
                        $byContext[$context][$key] = self::forumCardStyles($selector,$values,$config,$textures);
                        continue;
                    }
                    $block = self::declarations($values);
                    if ($native !== null && isset($values['border'])) {
                        $block .= 'box-shadow:inset 0 0 0 2px '.$values['border'].';';
                    }
                    if ($id === VisualContract::CATEGORY && $material === null && isset($values['surface'])) {
                        $byContext[$context][$key] = $target.'{'.$block.'}'.$target.'::after{background:'.$values['surface'].';}';
                        continue;
                    }
                    $order = isset($values['order']) ? self::slots($id,$values['order'],$catalog,$selector) : '';
                    if (isset($values['slotStyle'])) {
                        $slot = $values['slotStyle'];
                        $order .= $selector.' > [data-atf-slot="'.$slot->slot.'"]{'
                            .(isset($slot->padding) ? 'padding:'.$slot->padding.'px;' : '')
                            .(isset($slot->width) ? 'inline-size:'.$slot->width.'px;max-inline-size:100%;' : '').'}';
                    }
                    if (($values['mode'] ?? '') === 'overlay') $order .= $selector.' > [data-atf-slot]{grid-area:1/1}';
                    $byContext[$context][$key] = ($block !== '' ? $target.'{'.$block.'}' : '').$order;
                }
                $css .= $legacy.self::responsiveCss($byContext);
                $surfaces .= self::responsiveCss($bySurface);
            } catch (DomainException|\TypeError|\ValueError $error) {
                if ($onInvalid === null) throw $error;
                $onInvalid((string)$id,$error);
            }
        }
        // The site already declares native paint outside cascade layers. Scoped material rules also
        // supply the backing paint outside the layer so they can override the family surface.
        if ($layered && $css !== '') $css = '@layer components {'.$css."}\n";
        return $css.$surfaces;
    }

    private static function responsiveCss(array $contexts): string
    {
        $css = '';
        foreach (self::CONTEXTS as $context) {
            if (empty($contexts[$context])) continue;
            $rules = $contexts[$context];
            uksort($rules,static fn(string $a,string $b): int =>
                (str_ends_with($b,':default:') <=> str_ends_with($a,':default:')) ?: strcmp($a,$b));
            $block = implode('',$rules);
            if ($context !== 'base') {
                [$kind,$width] = explode('-',$context);
                $block = ($kind === 'container' ? '@container' : '@media').' (max-width:'.$width.'px){'.$block.'}';
            }
            $css .= $block."\n";
        }
        return $css;
    }

    /** Paint the existing Index panel and art layer without touching slots, images or their actions. */
    private static function forumCardStyles(string $selector,array $values,object $config,array $textures): string
    {
        $base = array_diff_key($values,array_flip(['surface','border','radius','material','recipe']));
        $paint = self::declarations($base);
        $material = $values['material'] ?? $values['recipe'] ?? null;
        if ($material !== null) {
            $record = $config->materials->$material;
            $texture = $textures[$record->texture->resourceRevisionId ?? 0] ?? '';
            $image = $texture === '' ? '' : af_atf_background_css_url($texture);
            $paint .= '--atf-index-panel:'.Recipe::paint($record,$image).';';
        } elseif (isset($values['surface'])) {
            $paint .= '--atf-index-panel:'.$values['surface'].';';
        }
        if (isset($values['radius'])) $paint .= '--atf-surface-frame-radius:'.$values['radius'].'px;';
        $css = $paint === '' ? '' : $selector.'{'.$paint.'}';
        if (isset($values['border'])) {
            $css .= $selector.'::before,'.$selector.' > .atf-forum-card__art{box-shadow:inset 0 0 0 2px '.$values['border'].';}';
        }
        return $css;
    }

    private static function declarations(array $values): string
    {
        $css = match ($values['mode'] ?? '') {
            'grid'=>'display:grid;grid-template-columns:repeat('.($values['columns'] ?? 'var(--atf-editor-columns,1)').',minmax(0,1fr));',
            'flex'=>'display:flex;flex-wrap:wrap;', 'stack'=>'display:flex;flex-direction:column;',
            'inline'=>'display:inline-flex;flex-wrap:wrap;', 'container'=>'display:block;container-type:inline-size;',
            'overlay'=>'display:grid;grid-template-columns:minmax(0,1fr);isolation:isolate;', default=>'',
        };
        foreach ([
            'gap'=>'gap','padding'=>'padding','margin'=>'margin','width'=>'inline-size','height'=>'block-size',
            'minWidth'=>'min-inline-size','maxWidth'=>'max-inline-size','minHeight'=>'min-block-size','maxHeight'=>'max-block-size',
            'radius'=>'border-radius','fontSize'=>'font-size',
        ] as $key=>$property) {
            if (isset($values[$key])) $css .= $property.':'.$values[$key].'px;';
        }
        foreach (['align'=>'align-items','justify'=>'justify-content','direction'=>'flex-direction',
            'text'=>'color','border'=>'border-color','surface'=>'background-color'] as $key=>$property) {
            if (isset($values[$key])) $css .= $property.':'.$values[$key].';';
        }
        if (isset($values['columns'])) $css .= '--atf-editor-columns:'.$values['columns'].';';
        if (isset($values['fluidWidth'])) $css .= 'inline-size:'.$values['fluidWidth'].'%;';
        return $css;
    }

    /** Resolve stored assignments in the same order as the stylesheet selectors. */
    public static function effective(object $config,string $id,string $variant,string $size,array $states,int $viewport,int $container): array
    {
        $rules = (array)($config->components->$id->visual ?? []);
        $result = [];
        uksort($rules,static fn(string $a,string $b): int =>
            (str_ends_with($b,':default:') <=> str_ends_with($a,':default:')) ?: strcmp($a,$b));
        foreach (self::CONTEXTS as $context) {
            if ($context !== 'base') {
                [$kind,$width] = explode('-',$context);
                if (($kind === 'container' ? $container : $viewport) > (int)$width) continue;
            }
            foreach ($rules as $key=>$entry) {
                $address = explode(':',(string)$key);
                if (count($address) !== 5 || !$entry instanceof \stdClass) throw new \DomainException('atf.visual_rule');
                [$scope,$kind,$scale,$state,$secondary] = $address;
                if ($scope === $context && $kind === $variant && $scale === $size
                    && ($state === 'default' || in_array($state,$states,true))
                    && ($secondary === '' || in_array($secondary,$states,true))) $result = array_replace($result,(array)$entry);
            }
        }
        return $result;
    }
}
