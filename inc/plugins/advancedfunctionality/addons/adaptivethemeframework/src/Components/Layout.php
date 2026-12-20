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

    public static function slots(string $id, array $slots, array $catalog): string
    {
        $entry = $catalog[$id] ?? null;
        $contract = $entry['contract'] ?? [];
        if (empty($entry['active']) || $contract['criticality'] !== 'presentation'
            || $contract['type'] === 'primitive' || !array_is_list($slots)) {
            throw new DomainException('atf.template_contract');
        }
        $remaining = $contract['slots'];
        // Existing v1 card layouts saved only the three original content slots.
        if ($id === 'atf.studio.card' && count($slots) === 3 && !in_array('actions', $slots, true)) {
            $slots[] = 'actions';
        }
        if (count($slots) !== count($remaining)) throw new DomainException('atf.template_contract');
        $original = array_keys($remaining);
        $css = '';
        foreach ($slots as $order=>$slot) {
            if (!is_string($slot) || !isset($remaining[$slot])
                || (!empty($remaining[$slot]['protected']) && $original[$order] !== $slot)) {
                throw new DomainException('atf.template_slot');
            }
            unset($remaining[$slot]);
            $css .= '[data-atf-component="'.$id.'"] > [data-atf-slot="'.$slot.'"]{order:'.$order.'}';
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
            $selector = $target.'.atf-'.$contract['role'].'--'.$rule->variant.'[data-atf-state~="'.$rule->state.'"]';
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
}
