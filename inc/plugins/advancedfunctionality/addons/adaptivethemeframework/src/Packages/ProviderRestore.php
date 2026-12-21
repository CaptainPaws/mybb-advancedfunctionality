<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use ATF\Infrastructure\FamilyStore;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class ProviderRestore
{
    public static function candidate(object $db,int $actor,int $operation,int $draftId,int $expected): array
    {
        $installation = PackageJobs::info($db,$operation,$actor,'package_install');
        $summary = json_decode($installation['summary'],true,64,JSON_THROW_ON_ERROR);
        $source = null;
        foreach ($summary['drafts'] as $ref=>$draft) {
            if ((int)$draft['id'] === $draftId) {
                $source = $ref;
                break;
            }
        }
        if ($source === null) throw new DomainException('atf.package_provider');
        [, $payload] = PackageJobs::read(Storage::configured(),new Operations($db),$installation['result_digest'],microtime(true)+5);
        $original = $payload->families->$source->config ?? null;
        if (!$original instanceof \stdClass) throw new DomainException('atf.package_provider');
        $aliases = [];
        foreach ($payload->families as $ref=>$entry) {
            $aliases[$entry->config->id.substr(strrchr($ref,'@'),0)] = $ref;
        }
        $inactive = $seen = [];
        $ref = $source;
        while ($ref !== null) {
            if (isset($seen[$ref]) || count($seen)>=32) throw new DomainException('atf.package_graph');
            $seen[$ref] = true;
            $data = $payload->families->$ref->config;
            foreach (($summary['inactiveComponents'][$ref] ?? []) as $section=>$ids) {
                $rules = $section === 'animations' ? ($data->animations->{'atf.managed'} ?? null) : ($data->$section ?? null);
                foreach ($ids as $id) $inactive[$section][$id] ??= $rules->$id ?? null;
            }
            $pin = $data->extends;
            $ref = $pin ? ($aliases[$pin->family.'@'.$pin->revision] ?? null) : null;
        }
        if (!$inactive) throw new DomainException('atf.package_provider');
        $store = new FamilyStore($db);
        $slug = $draft['slug'];
        $revision = (int)$draft['revision'];
        $current = $store->inspect($slug,$revision,$expected);
        if (!end($current['lineage'])->draft) throw new DomainException('atf.immutable_or_stale');
        $config = $current['config'];
        $contracts = \ATF\Components\VisualContract::catalog();
        $active = $pending = $resources = [];
        $catalog = new \ATF\Assets\Catalog($db);
        $translate = static function (mixed $ref) use ($db,$summary,$payload,$catalog,&$resources): int {
            if (!PortableGraph::reference($ref) || !isset($payload->resources->$ref)) throw new DomainException('atf.package_link');
            $revision = $summary['resources'][$ref] ?? PackageImport::installed($db,$payload->resources->$ref);
            if (!is_int($revision) || !$catalog->eligible($revision,true)) throw new DomainException('atf.package_dependency');
            $resources[$ref] = $revision;
            return $revision;
        };
        foreach ($inactive as $section=>$rules) {
            if (!in_array($section,['components','templates','animations'],true)) throw new DomainException('atf.package_provider');
            foreach ($rules as $id=>$rule) {
                $entry = $contracts[$id] ?? [];
                if (empty($entry['active']) || !in_array($entry['contract']['version'] ?? null,[1,2],true)
                    || !$rule instanceof \stdClass) {
                    $pending[] = $id;
                    continue;
                }
                $target = $section === 'animations' ? ($config->animations->{'atf.managed'} ??= new \stdClass()) : $config->$section;
                try {
                    $rule = PortableGraph::references($rule,$translate);
                } catch (DomainException $error) {
                    $pending[] = $id;
                    continue;
                }
                if (isset($target->$id)) continue;
                $target->$id = $rule;
                $active[] = $id.' · v'.$entry['contract']['version'];
            }
        }
        if (!$active) throw new DomainException('atf.package_provider');
        $hash = hash('sha256',Compiler::canonicalJson([$draftId,$expected,$config,$resources,$active,$pending]));
        $view = $store->previewSchema($slug,$revision,$expected,$config);
        return compact('view','config','slug','revision','hash','active','pending','resources');
    }
}
