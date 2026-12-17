<?php
if (!defined('IN_MYBB')) die('No direct access');

const AF_FASTNEWS_COMPOSITION_ZONES = ['hero', 'panel', 'below'];
require_once dirname(__DIR__).'/adaptivethemeframework/visual-families.php';
const AF_FASTNEWS_HERO_ANCHORS = [
    'top-left', 'top-center', 'top-right',
    'middle-left', 'middle-center', 'middle-right',
    'bottom-left', 'bottom-center', 'bottom-right',
];
const AF_FASTNEWS_COMPOSITION_BREAKPOINTS = ['mobile', 'tablet', 'desktop'];

/** Validate a sparse patch so absent fields continue to inherit. */
function af_fastnews_normalize_display_patch(mixed $input, bool $allowResponsive = true): ?array
{
    if (!is_array($input)) return null;

    $patch = [];
    foreach ($input as $key => $value) {
        if ($key === 'responsive' && $allowResponsive && is_array($value)) {
            $responsive = [];
            foreach ($value as $breakpoint => $override) {
                if (!in_array($breakpoint, AF_FASTNEWS_COMPOSITION_BREAKPOINTS, true)) return null;
                $normalized = af_fastnews_normalize_display_patch($override, false);
                if ($normalized === null) return null;
                if ($normalized !== []) $responsive[$breakpoint] = $normalized;
            }
            if ($responsive !== []) {
                ksort($responsive);
                $patch[$key] = $responsive;
            }
            continue;
        }

        $valid = match ($key) {
            'zone' => in_array($value, AF_FASTNEWS_COMPOSITION_ZONES, true),
            'order' => is_int($value) && $value >= 0 && $value <= 999,
            'position' => in_array($value, ['flow', 'row'], true),
            'width' => $value === 'auto' || (is_int($value) && $value >= 1 && $value <= 12),
            'anchor' => $value === 'flow' || in_array($value, AF_FASTNEWS_HERO_ANCHORS, true),
            'max_width' => is_int($value) && $value >= 0 && $value <= 1200,
            'text_align' => in_array($value, ['start', 'center', 'end'], true),
            'hide_title' => is_bool($value),
            'padding' => is_int($value) && $value >= 0 && $value <= 64,
            'style' => in_array($value, ['default', 'plain', 'surface', 'transparent', 'separator', 'glass', 'card', 'framed'], true),
            'layer' => is_int($value) && $value >= 0 && $value <= 100,
            'visible' => is_bool($value),
            default => false,
        };
        if (!$valid) return null;
        $patch[$key] = $value;
    }
    ksort($patch);
    return $patch;
}

function af_fastnews_normalize_composition(mixed $input, array $blocks): ?array
{
    if (!is_array($input) || array_diff_key($input, ['base'=>true, 'families'=>true])) return null;

    $input += ['base'=>[], 'families'=>[]];
    $maps = ['base'=>$input['base']];
    $families = $input['families'];
    if (!is_array($families)) return null;
    $registry = af_atf_visual_family_registry();
    foreach ($families as $family => $patches) {
        if (!isset($registry[$family])) return null;
        $maps[$family] = $patches;
    }

    $composition = [];
    foreach ($maps as $name => $patches) {
        if (!is_array($patches)) return null;
        foreach ($patches as $id => $patch) {
            // Deleting a block through the existing editor also removes its overrides.
            if (!isset($blocks[$id])) continue;
            $normalized = af_fastnews_normalize_display_patch($patch);
            if ($normalized === null) return null;
            if ($normalized === []) continue;
            if ($name === 'base') $composition['base'][$id] = $normalized;
            else $composition['families'][$name][$id] = $normalized;
        }
    }
    if (isset($composition['base'])) ksort($composition['base']);
    if (isset($composition['families'])) {
        foreach ($composition['families'] as &$entries) ksort($entries);
        unset($entries);
        ksort($composition['families']);
    }
    ksort($composition);
    return $composition;
}

/** Resolve display metadata for a validated panel. Content and access checks stay with the provider. */
function af_fastnews_resolve_composition(array $panel, ?string $family = null, ?string $breakpoint = null, bool $preview = false): array
{
    $zones = array_fill_keys(AF_FASTNEWS_COMPOSITION_ZONES, []);
    $base = $panel['composition']['base'] ?? [];
    $profile = af_atf_resolve_visual_family($family);
    $recommendations = $profile['header']['composition'];
    $commonRecommendation = af_fastnews_normalize_display_patch($recommendations['base'] ?? [], false) ?? [];
    $typeRecommendations = [];
    foreach ($recommendations['types'] ?? [] as $type => $patch) {
        $typeRecommendations[$type] = af_fastnews_normalize_display_patch($patch, false) ?? [];
    }
    $id = $preview && $family !== null && isset(af_atf_visual_family_registry()[$family]) ? $family : $profile['id'];
    $overrides = $preview && $family === '' ? [] : ($panel['composition']['families'][$id] ?? []);
    $breakpoint ??= '';
    $index = 0;
    foreach ($panel['blocks'] as $id => $block) {
        $bare = $block['type'] === 'links' || ($block['type'] === 'text' && !empty($block['params']['welcome']));
        $defaults = [
            'zone'=>'panel', 'order'=>$index++, 'position'=>'flow', 'width'=>12,
            'style'=>$bare ? 'transparent' : 'default', 'layer'=>0, 'visible'=>true,
        ];
        $common = $base[$id] ?? [];
        $preset = $overrides[$id] ?? [];
        $blockLayout = array_intersect_key($block, ['width'=>true, 'position'=>true]);
        $display = array_replace($defaults, $commonRecommendation, $typeRecommendations[$block['type']] ?? [],
            $blockLayout, $common, $preset);
        if (!$preview || $breakpoint !== 'base') {
            $display = array_replace($display, $common['responsive']['desktop'] ?? [], $preset['responsive']['desktop'] ?? []);
        }
        if ($breakpoint === 'mobile') {
            $display = array_replace($display, ['width'=>12, 'anchor'=>'flow']);
        }
        if ($breakpoint === 'tablet' && $display['width'] !== 'auto') {
            $display['width'] = $display['width'] <= 6 ? 6 : 12;
        }
        if (in_array($breakpoint, ['tablet', 'mobile'], true)) {
            $display = array_replace($display, $common['responsive'][$breakpoint] ?? [], $preset['responsive'][$breakpoint] ?? []);
        }
        unset($display['responsive']);
        $zones[$display['zone']][$id] = $display;
    }

    foreach ($zones as &$zone) {
        // PHP's stable sort preserves the stored block order for ties.
        uasort($zone, static fn(array $first, array $second): int => $first['order'] <=> $second['order']);
    }
    return $zones;
}
