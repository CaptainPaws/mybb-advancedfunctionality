<?php
if (!defined('IN_MYBB')) die('No direct access');

/** Split HERO into ordered bands. Each anchor group reserves its widest column interval. */
function af_atf_header_grid_bands(array $entries): array
{
    $bands = ['top'=>[], 'middle'=>[], 'bottom'=>[], 'flow'=>[]];
    $groups = [];
    foreach ($entries as $id => $display) {
        if (($display['anchor'] ?? 'flow') === 'flow') {
            $bands['flow'][$id] = $display;
            continue;
        }
        [$band, $align] = explode('-', $display['anchor'], 2);
        $groups[$band][$align][$id] = $display;
    }

    foreach ($groups as $band => $anchors) {
        $rows = [];
        foreach (['left', 'center', 'right'] as $align) {
            if (!isset($anchors[$align])) continue;
            $group = $anchors[$align];
            $widths = array_map(static fn(array $display): int => $display['width'] === 'auto' ? 4 : $display['width'], $group);
            $width = max($widths);
            $start = af_atf_header_grid_column($align, $width);
            $last = $start + $width - 1;
            $firstRow = 0;
            // Groups can share rows when their column intervals are disjoint.
            foreach ($rows as $occupied) {
                if ($start <= $occupied['last'] && $last >= $occupied['start']) {
                    $firstRow = max($firstRow, $occupied['endRow']);
                }
            }
            $rows[] = ['start'=>$start, 'last'=>$last, 'endRow'=>$firstRow + count($group)];
            foreach ($group as $id => $display) {
                $display['column'] = af_atf_header_grid_column($align, $widths[$id]);
                $display['row'] = ++$firstRow;
                $display['justify'] = $align;
                $bands[$band][$id] = $display;
            }
        }
    }
    $bands['flow'] = af_atf_header_grid_flow($bands['flow']);
    return array_filter($bands);
}

/** A new-row directive starts an occupied row, including after filtering blocks. */
function af_atf_header_grid_flow(array $entries): array
{
    $row = 1;
    $column = 1;
    foreach ($entries as &$display) {
        $span = $display['width'] === 'auto' ? 4 : $display['width'];
        if ($column > 1 && (($display['position'] ?? '') === 'row' || $column + $span > 13)) {
            ++$row;
            $column = 1;
        }
        $display['row'] = $row;
        $display['column'] = $column;
        $column += $span;
    }
    unset($display);
    return $entries;
}

function af_atf_header_grid_column(string $align, int $width): int
{
    return match ($align) {
        'left' => 1,
        'right' => 13 - $width,
        default => intdiv(12 - $width, 2) + 1,
    };
}

function af_atf_header_grid_properties(array $display): string
{
    $width = $display['width'] ?? 12;
    $properties = '--atf-hero-span:'.($width === 'auto' ? 4 : $width).';--afn-layer:'.($display['layer'] ?? 0).';';
    foreach (['column'=>'column', 'row'=>'row', 'padding'=>'padding', 'max_width'=>'max-width', 'text_align'=>'text-align', 'justify'=>'justify'] as $key => $property) {
        if (!isset($display[$key]) || ($key === 'max_width' && $display[$key] === 0)) continue;
        $unit = in_array($key, ['max_width', 'padding'], true) ? 'px' : '';
        $properties .= '--afn-'.$property.':'.$display[$key].$unit.';';
    }
    return $properties;
}

/** Serialize the same attributes for initial HTML and updates to existing DOM nodes. */
function af_atf_header_grid_attributes(array $display): array
{
    return [
        'css'=>af_atf_header_grid_properties($display),
        'style'=>$display['style'] ?? 'default',
        'auto'=>($display['width'] ?? null) === 'auto',
        'hide_title'=>$display['hide_title'] ?? false,
    ];
}
