<?php
declare(strict_types=1);

namespace ATF\Components;

if (!defined('IN_MYBB')) { die('No direct access'); }

/**
 * ATF-TS-11.1-F: per-integration coverage records (ATF_COMPONENT_CONTRACTS §7).
 * Status is recorded per integration, never as a CSS percentage. Only the owner
 * may mark a surface Verified after manual acceptance; this class never does so.
 */
final class ComponentCoverage
{
    public const VERSION = 1;

    /** Deliberately unmarked render modes, counted in the denominator as exclusions. */
    private const EXCLUSIONS = [
        ['surface'=>'atf.fastnews.block', 'owner'=>'fastnews', 'route'=>'index.php', 'mode'=>'content-only', 'reason'=>'coverage_ex_fastnews'],
        ['surface'=>'atf.kb.page', 'owner'=>'knowledgebase', 'route'=>'kb.php', 'mode'=>'content-only', 'reason'=>'coverage_ex_kb_echo'],
        ['surface'=>'atf.charactersheet.page', 'owner'=>'charactersheets', 'route'=>'member.php', 'mode'=>'AJAX', 'reason'=>'coverage_ex_cs_embed'],
        ['surface'=>'atf.inventory.page', 'owner'=>'advancedinventory', 'route'=>'inventory.php', 'mode'=>'AJAX', 'reason'=>'coverage_ex_inv_modes'],
        ['surface'=>'atf.acs.thread', 'owner'=>'advancedcombatsystem', 'route'=>'misc.php', 'mode'=>'modal', 'reason'=>'coverage_ex_acs_misc'],
    ];

    public static function records(): array
    {
        require_once __DIR__.'/VisualContract.php';
        $adapters = [];
        foreach (VisualContract::catalog() as $id=>$entry) {
            if ($entry['source'] === null) {
                continue;
            }
            $record = [
                'surface'=>$id,
                'owner'=>$entry['contract']['owner'],
                'route'=>(string)$entry['route'],
                'version'=>(int)$entry['contract']['version'],
                'source'=>$entry['source'],
                'mode'=>'full',
                'status'=>'Adapter',
                'reason'=>'coverage_adapter_note',
                'active'=>(bool)$entry['active'],
            ];
            $adapters[] = $record;
            if ($id === 'atf.kb.catalog.surface') {
                $adapters[] = array_replace($record, ['route'=>'characters.php',
                    'active'=>$record['active'] && af_adaptivethemeframework_owner_is_enabled('advancedcharacters')]);
                $adapters[] = array_replace($record, ['route'=>'misc.php?action=kb&type=character']);
            }
        }
        $exclusions = [];
        foreach (self::EXCLUSIONS as $row) {
            $exclusions[] = $row + ['version'=>VisualContract::VERSION, 'source'=>null, 'status'=>'Legacy', 'active'=>true];
        }
        return [
            'adapters'=>$adapters,
            'exclusions'=>$exclusions,
            'denominator'=>count($adapters) + count($exclusions),
        ];
    }
}