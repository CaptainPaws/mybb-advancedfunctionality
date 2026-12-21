<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Layout;
use ATF\Frames\Geometry;
use ATF\Tokens\Resolver;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Frames/Geometry.php';

final class ComponentCoverage
{
    public static function render(object $db, array $entries, array $view, array $matrix, bool $matrixAvailable): void
    {
        global $lang;
        $text = static fn(string $key): string => UI::e($lang->{'atf_studio_workspace_coverage_'.$key});
        $config = $view['resolved'] ?? null;
        $schema = Resolver::core();
        echo '<details id="atf-studio-coverage" class="af-acp-panel"><summary>'
            .$text('title').'</summary><p>'.$text('acceptance').'</p><p>'.$text('record_count').' '.count($entries).'.</p><p><a href="#atf-studio-visual-diagnostics">'
            .$text('computed').'</a></p>';
        ksort($entries,SORT_STRING);
        $leases = self::templateLeases($db,$entries);
        foreach ($entries as $id=>$entry) {
            $contract = $entry['contract'];
            $shared = $entry['nativeShared'] ?? null;
            $native = $contract['criticality'] === 'protected';
            $status = match (true) {
                !$entry['active'] => 'inactive',
                $shared !== null => 'projected',
                $native => 'native',
                $entry['preview'] => 'preview',
                default => 'registered',
            };
            $missing = array_diff(array_values($contract['tokens']),array_keys($schema));
            $source = $entry['source'] ?? ('src/Components/VisualContract.php · '.$entry['slot']);
            $route = $entry['route'] ?? '';
            $template = self::templateName($source);
            $ruleId = $shared ?? $id;
            $issues = $config ? self::issues($ruleId, $config, $entries, $native ? $contract : null, $matrix) : [];
            echo '<details><summary>'.UI::e($id).' · '.$text($status).'</summary><dl>';
            foreach ([
                'owner'=>UI::e($contract['owner']),
                'source'=>UI::e($source),
                'route'=>$route === '*' ? $text('sitewide') : ($route === '' ? $text('no_route') : UI::e($route)),
                'contract'=>'V'.(int)$contract['version'].($shared === null ? '' : ' · '.UI::e($shared)),
                'responses'=>UI::e(implode(', ',$entry['responseModes'])),
                'variants'=>UI::e(implode(', ',$contract['variants'])),
                'sizes'=>UI::e(implode(', ',$contract['sizes'])),
                'states'=>UI::e(implode(', ',$contract['states'])),
                'tokens'=>$missing ? UI::e(implode(', ',$missing)) : $text('none_found'),
                'resources'=>!$matrixAvailable ? $text('unchecked')
                    : (empty($issues['resources']) ? $text('none_found') : UI::e(implode(', ',$issues['resources']))),
                'conflicts'=>!$config ? $text('unchecked') : (empty($issues['rules']) ? $text('none_found') : UI::e(implode(', ',$issues['rules']))),
            ] as $label=>$value) {
                echo '<dt>'.$text($label).'</dt><dd>'.$value.'</dd>';
            }
            if ($template !== null) {
                echo '<dt>'.$text('template').'</dt><dd>';
                if (!isset($leases[$template])) echo $text('unchecked');
                foreach ($leases[$template] ?? [] as $sid=>$states) {
                    echo '<div>SID '.(int)$sid.' · '.implode(' · ',array_map($text,$states)).'</div>';
                }
                echo '</dd>';
            }
            if ($native) {
                echo '<dt>'.$text('limits').'</dt><dd>'.$text($shared === null ? 'metadata_only' : 'protected')
                    .(empty($issues['limits']) ? '' : ' '.UI::e(implode(', ',$issues['limits']))).'</dd>';
            }
            echo '</dl>';
            if ($shared !== null) {
                echo '<p><a href="#atf-component-'.UI::e($shared).'">'.$text('edit_shared').'</a></p>';
            }
            echo '</details>';
        }
        echo '</details>';
    }

    private static function templateName(string $source): ?string
    {
        return preg_match('~^adaptivethemeframework/templates/([a-z0-9_]+)\.html$~D',$source,$matches)
            ? $matches[1] : null;
    }

    /** Check leased templates without changing ownership or exposing template text. */
    private static function templateLeases(object $db, array $entries): array
    {
        $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
        if (!$db->table_exists($table)) return [];
        $names = [];
        $seeds = af_adaptivethemeframework_template_seeds();
        foreach ($entries as $entry) {
            $name = self::templateName($entry['source'] ?? '');
            if ($name !== null && isset($seeds[$name])) $names[$name] = $seeds[$name];
        }
        if (!$names) return [];
        $list = "'".implode("','",array_keys($names))."'";
        $prefix = TABLE_PREFIX;
        $query = $db->write_query("SELECT l.template_name,l.template_sid,l.ownership_state,l.atf_seed_checksum,
            l.atf_installed_checksum,t.template
            FROM {$prefix}{$table} l LEFT JOIN {$prefix}templates t ON t.tid=l.template_tid
                AND t.sid=l.template_sid AND t.title=l.template_name
            WHERE l.template_name IN ({$list}) AND l.ownership_state<>'restored'
            ORDER BY l.template_name,l.template_sid LIMIT 257",true);
        if (!$query) return [];
        $leases = $checksums = [];
        $count = 0;
        while ($row = $db->fetch_array($query)) {
            if (++$count > 256) return [];
            $name = $row['template_name'];
            $checksum = $checksums[$name] ??= (is_readable($names[$name]) ? hash_file('sha256',$names[$name]) : false);
            $states = [];
            if (!is_string($row['template'])) $states[] = 'template_missing';
            elseif ($row['ownership_state'] !== 'owned' || !hash_equals((string)$row['atf_installed_checksum'],
                af_adaptivethemeframework_checksum($row['template']))) $states[] = 'template_modified';
            if ($checksum === false || !hash_equals((string)$row['atf_seed_checksum'],$checksum)) $states[] = 'template_seed';
            $leases[$name][(int)$row['template_sid']] = $states ?: ['template_matched'];
        }
        return $leases;
    }

    private static function issues(string $id, object $config, array $entries, ?array $native, array $matrix): array
    {
        $issues = ['rules'=>[], 'resources'=>[], 'limits'=>[]];
        $contract = $entries[$id]['contract'];
        foreach ((array)($config->components->$id->visual ?? []) as $scope=>$rule) {
            try {
                $parts = explode(':',$scope);
                if (count($parts) !== 5 || !$rule instanceof \stdClass) throw new DomainException('atf.layout_target');
                Layout::address($parts,$contract);
                $values = Layout::properties($id,(array)$rule,$entries,$config);
                if ($native !== null && ($parts[1] !== 'default' || $parts[2] !== 'default'
                    || !in_array($parts[3],$native['states'],true)
                    || ($parts[4] !== '' && !in_array($parts[4],$native['states'],true))
                    || array_diff(array_keys($values),Layout::nativeFields($native['role'])))) {
                    $issues['limits'][] = $scope;
                }
                $material = $values['material'] ?? $values['recipe'] ?? null;
                $pins = [];
                if ($material !== null) {
                    $definition = $config->materials->$material;
                    $pins = [$definition->resourceRevisionId ?? null, $definition->texture->resourceRevisionId ?? null,
                        $definition->color->resourceRevisionId ?? null, $config->animations->$material->resourceRevisionId ?? null];
                }
                if (isset($values['frame'])) {
                    $passport = json_decode(json_encode($config->frames->{$values['frame']}->passport,JSON_THROW_ON_ERROR),
                        true,32,JSON_THROW_ON_ERROR);
                    $pins = array_merge($pins,Geometry::libraryIds($passport));
                }
                foreach (array_filter($pins,'is_int') as $pin) {
                    if (empty($matrix[$pin]['selectable'])) $issues['resources'][$pin] = '#'.$pin;
                }
            } catch (DomainException $error) {
                $issues['rules'][] = $scope.' · '.StudioText::raw($error->getMessage());
            }
        }
        return $issues;
    }
}
