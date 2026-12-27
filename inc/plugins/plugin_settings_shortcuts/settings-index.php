<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    exit;
}

function pss_settings_key(string $value): string
{
    $value = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', strip_tags($value));
    return trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($value)), '_');
}

function pss_settings_prefixes(string $name): array
{
    $parts = explode('_', $name);
    $prefixes = [$name];
    while (count($parts) > 1) {
        array_pop($parts);
        $prefixes[] = implode('_', $parts);
    }
    return $prefixes;
}

/** Index settings and groups once per ACP request. */
function pss_settings_index(): array
{
    global $db;
    static $index;
    if ($index !== null) {
        return $index;
    }
    $index = ['groups' => [], 'names' => [], 'titles' => [], 'settings' => [], 'totals' => []];
    foreach (plugin_settings_shortcuts_groups() as $groups) {
        foreach ($groups as $group) {
            $gid = (int)$group['gid'];
            $key = pss_settings_key($group['name']);
            $title = pss_settings_key($group['title']);
            $index['groups'][$gid] = $group;
            foreach (pss_settings_prefixes($key) as $prefix) {
                $index['names'][$prefix][$gid] = $prefix === $key ? 2 : 1;
            }
            $index['names'][str_replace('_', '', $key)][$gid] = 2;
            if ($title !== '') {
                $index['titles'][$title][$gid] = true;
                $index['titles'][str_replace('_', '', $title)][$gid] = true;
            }
        }
    }
    $query = $db->simple_select('settings', 'gid,name');
    while ($setting = $db->fetch_array($query)) {
        $gid = (int)$setting['gid'];
        $index['totals'][$gid] = ($index['totals'][$gid] ?? 0) + 1;
        $key = strtolower($setting['name']);
        foreach (array_slice(pss_settings_prefixes($key), 1) as $prefix) {
            $index['settings'][$prefix][$gid] = ($index['settings'][$prefix][$gid] ?? 0) + 1;
        }
    }
    return $index;
}

function pss_settings_matches(string $id, string $title, array $identities): array
{
    $index = pss_settings_index();
    $canonical = array_unique([$id, pss_settings_key($id), str_replace('_', '', $id)]);
    $aliases = [pss_settings_key($title), str_replace('_', '', pss_settings_key($title))];
    if (preg_match('/^(?:dvz|ougc|mybbstuff|frostschutz|mybb|my|xf)_(.+)$/', $id, $match)) {
        $aliases[] = $match[1];
    }
    if ($id === 'advancedfunctionality') {
        $canonical[] = 'af_core';
    }
    $scores = $families = [];
    foreach (array_unique(array_merge($canonical, $aliases)) as $name) {
        $strong = in_array($name, $canonical, true);
        if ($name === '' || (!$strong && (strlen($name) < 4 || isset($identities[$name])))) {
            continue;
        }
        $names = $index['names'][$name] ?? [];
        $titles = $index['titles'][$name] ?? [];
        $settings = $index['settings'][$name] ?? [];
        foreach ($names + $titles + $settings as $gid => $_) {
            $group = $index['groups'][$gid] ?? null;
            if (!$group) {
                continue;
            }
            // A longer native codename owns its own namespace.
            $owner = '';
            foreach (pss_settings_prefixes(strtolower($group['name'])) as $prefix) {
                if (isset($identities[$prefix])) {
                    $owner = $identities[$prefix];
                    break;
                }
            }
            if ($owner !== '' && $owner !== $id) {
                continue;
            }
            $named = $names[$gid] ?? 0;
            $titled = isset($titles[$gid]);
            $settingCount = $settings[$gid] ?? 0;
            $majority = $settingCount >= 2 && $settingCount * 2 > ($index['totals'][$gid] ?? 0);
            $score = match (true) {
                $strong && $named === 2 => 100,
                $strong && $named === 1 => 90,
                $strong && $majority => 80,
                $named === 2 && ($titled || $majority) => 75,
                $named > 0 && $majority => 70,
                $titled && $settingCount > 0 => 65,
                default => 20,
            };
            $scores[$gid] = max($scores[$gid] ?? 0, $score);
            if ($score >= 80) {
                $families[$gid] = true;
            }
        }
    }
    arsort($scores);
    $top = reset($scores) ?: 0;
    $supported = array_filter($scores, static fn(int $score): bool => $score >= 65);
    $best = array_filter($supported, static fn(int $score): bool => $score === $top);
    // Keep a shared, proven namespace as a group of routes. For inferred ownership,
    // require a single winner and never break an equal score by database order.
    $selected = $families ? array_intersect_key($scores, $families)
        : (count($best) === 1 ? $best : []);
    $descriptors = $candidates = [];
    foreach ($selected as $gid => $_) {
        $group = $index['groups'][$gid];
        $descriptors[] = ['group' => $group['name']];
    }
    if (!$selected && $scores) {
        foreach (array_slice(array_keys($scores), 0, 8) as $gid) {
            $group = $index['groups'][$gid];
            $candidates[] = $group['title'].' ('.$group['name'].')';
        }
    }
    return [$descriptors, $candidates];
}
