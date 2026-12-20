<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class PackageMerge
{
    /** Keep JSON objects mergeable by registered field. Ordered lists remain atomic. */
    private static function walk(bool $hasBase,mixed $base,bool $hasLocal,mixed $local,bool $hasIncoming,mixed $incoming,
        array $path,array $choices,array &$conflicts): array
    {
        $b = $hasBase ? Compiler::canonicalJson($base) : '';
        $l = $hasLocal ? Compiler::canonicalJson($local) : '';
        $r = $hasIncoming ? Compiler::canonicalJson($incoming) : '';
        if ($l === $r || $r === $b) return [$hasLocal,$local];
        if ($l === $b) return [$hasIncoming,$incoming];
        if ($local instanceof \stdClass && $incoming instanceof \stdClass && (!$hasBase || $base instanceof \stdClass)) {
            $value = new \stdClass();
            foreach (array_keys((array)$local + (array)$incoming + (array)$base) as $key) {
                [$has,$child] = self::walk($base instanceof \stdClass && property_exists($base,$key),$base->$key ?? null,
                    property_exists($local,$key),$local->$key ?? null,property_exists($incoming,$key),$incoming->$key ?? null,
                    [...$path,$key],$choices,$conflicts);
                if ($has) $value->$key = $child;
            }
            return [true,$value];
        }
        $id = hash('sha256',Compiler::canonicalJson($path));
        $conflicts[$id] = ['field'=>implode(' / ',$path),'path'=>$path,
            'base'=>$hasBase ? $base : null,'local'=>$hasLocal ? $local : null,'incoming'=>$hasIncoming ? $incoming : null,
            'present'=>[$hasBase,$hasLocal,$hasIncoming]];
        return match ($choices[$id] ?? '') {
            'local'=>[$hasLocal,$local], 'incoming'=>[$hasIncoming,$incoming], 'base'=>[$hasBase,$base],
            default=>[$hasLocal,$local],
        };
    }

    /** Compare against the original archive of the chosen local installation. */
    public static function prepare(object $db,Storage $storage,Operations $queue,array $manifest,object $payload,
        array $request,int $actor,float $deadline,bool $commit = false): array
    {
        $prior = PackageJobs::info($db,(int)$request['updateOf'],$actor,'package_install');
        $installed = json_decode($prior['summary'],true,64,JSON_THROW_ON_ERROR);
        [$old,$base] = PackageJobs::read($storage,$queue,$prior['result_digest'],$deadline);
        if ($old['id'] !== $manifest['id'] || $old['type'] !== 'family' || $manifest['type'] !== 'family'
            || !version_compare($manifest['version'],$old['version'],'>') || count($installed['drafts']) !== 1) {
            throw new DomainException('atf.package_merge_scope');
        }
        $previous = reset($installed['drafts']);
        $sourceRef = array_key_first($installed['drafts']);
        $oldEntry = $base->families->$sourceRef ?? null;
        $incoming = null;
        foreach ($payload->families as $entry) {
            if ($entry->config->portableId !== ($oldEntry->config->portableId ?? null)) continue;
            if ($incoming !== null) throw new DomainException('atf.package_merge_scope');
            $incoming = $entry;
        }
        if ($incoming === null) throw new DomainException('atf.package_merge_scope');
        $id = (int)$previous['id'];
        $p = TABLE_PREFIX.'af_atf_';
        $query = PortableGraph::query($db,"SELECT r.config_json,r.digest,r.edit_version FROM {$p}family_revisions r
            JOIN {$p}families f ON f.id=r.family_id AND f.origin='custom' WHERE r.id={$id} AND r.state='draft'"
            .($commit ? ' FOR UPDATE' : ''));
        $row = $db->fetch_array($query);
        if (!$row) throw new DomainException('atf.immutable_or_stale');
        $local = json_decode($row['config_json'],false,64,JSON_THROW_ON_ERROR);
        if ($local->extends !== null) {
            $matched = false;
            foreach ($installed['familyRevisions'] ?? [] as $ref=>$revision) {
                if ($revision['slug'] !== $local->extends->family || (int)substr(strrchr($ref,'@'),1) !== $local->extends->revision) continue;
                $parent = $base->families->$ref ?? null;
                if (!$parent) throw new DomainException('atf.package_merge_scope');
                $local->extends->family = $parent->config->id;
                $matched = true;
                break;
            }
            if (!$matched) throw new DomainException('atf.package_merge_scope');
        }
        $priorMap = array_flip($installed['resources']);
        $localRefs = [];
        $local = PortableGraph::references($local,static function (mixed $id) use ($priorMap,&$localRefs): string {
            if (!is_int($id) || $id < 1) throw new DomainException('atf.invalid_dependency');
            $ref = $priorMap[$id] ?? 'local:'.$id;
            $localRefs[$ref] = $id;
            return $ref;
        });
        foreach ([$oldEntry->config,$local,$incoming->config] as $config) {
            $config->id = $incoming->config->id;
            $config->type = $incoming->config->type;
            $config->portableId = $incoming->config->portableId;
            foreach ($config->extensions->javascript as $script) unset($script->version);
        }
        $conflicts = [];
        $choices = $commit ? ($request['mergeSide'] ?? []) : [];
        [, $merged] = self::walk(true,$oldEntry->config,true,$local,true,$incoming->config,[],$choices,$conflicts);
        $hash = hash('sha256',Compiler::canonicalJson([$row['digest'],$row['edit_version'],$conflicts,$manifest['entries']]));
        if ($commit) {
            if (!hash_equals($hash,$request['mergeHash'] ?? '') || array_diff_key($conflicts,$choices)
                || array_diff_key($choices,$conflicts) || array_diff($choices,['base','local','incoming'])) {
                throw new DomainException('atf.package_plan_changed');
            }
            $payload->families->{$incoming->ref}->config = $merged;
            $pin = $merged->extends;
            $seen = [];
            while ($pin !== null) {
                $identity = $pin->family.'@'.$pin->revision;
                if (isset($seen[$identity]) || count($seen) >= 32) throw new DomainException('atf.invalid_parent');
                $seen[$identity] = true;
                $candidate = null;
                foreach ($payload->families as $ref=>$entry) {
                    if ($entry->config->id === $pin->family && (int)substr(strrchr($ref,'@'),1) === $pin->revision) {
                        $candidate = $entry;
                        break;
                    }
                }
                if (!$candidate) {
                    foreach ($base->families as $ref=>$entry) {
                        if ($entry->config->id === $pin->family && (int)substr(strrchr($ref,'@'),1) === $pin->revision) {
                            $candidate = $payload->families->$ref = $entry;
                            break;
                        }
                    }
                }
                if (!$candidate) throw new DomainException('atf.invalid_parent');
                $pin = $candidate->config->extends;
            }
        }
        $localRefs += $installed['resources'];
        return compact('conflicts','hash','localRefs');
    }
}
