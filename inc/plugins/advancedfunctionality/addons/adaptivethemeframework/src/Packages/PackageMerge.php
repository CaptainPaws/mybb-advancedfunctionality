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
        [$old,$base,$previousFiles] = PackageJobs::read($storage,$queue,$prior['result_digest'],$deadline);
        if ($old['id'] !== $manifest['id'] || $old['type'] !== 'family' || $manifest['type'] !== 'family'
            || !version_compare($manifest['version'],$old['version'],'>') || !$installed['drafts']) {
            throw new DomainException('atf.package_merge_scope');
        }
        // Read the confirmed choices from the original installation, including older v2 imports.
        $previousRequest = json_decode($storage->readPrivate($prior['input_digest'],262144),true,64,JSON_THROW_ON_ERROR);
        $previousMapping = $previousRequest['forumMap'] ?? [];
        $previousSources = [];
        foreach ($base->families as $entry) $previousSources += (array)($entry->forumLabels ?? []);
        $previousTargets = array_fill_keys(array_values($previousMapping),true);
        PackageImport::mapForums($base,['source'=>$previousSources,'destination'=>$previousTargets],$previousMapping);
        $incoming = [];
        foreach ($payload->families as $entry) {
            $uuid = $entry->config->portableId;
            $current = $incoming[$uuid] ?? null;
            if (!$current || self::leafOrder($entry) > self::leafOrder($current)) $incoming[$uuid] = $entry;
        }
        $conflicts = $versions = $selected = $localParents = [];
        $choices = $commit ? ($request['mergeSide'] ?? []) : [];
        $priorMap = array_flip($installed['resources']);
        $localRefs = $installed['resources'];
        $drafts = $installed['drafts'];
        ksort($drafts,SORT_STRING);
        $p = TABLE_PREFIX.'af_atf_';
        foreach ($drafts as $sourceRef=>$previous) {
            if (microtime(true) >= $deadline) throw new DomainException('atf.package_size');
            $oldEntry = $base->families->$sourceRef ?? null;
            if (!$oldEntry) throw new DomainException('atf.package_merge_scope');
            $uuid = $oldEntry->config->portableId;
            $target = $incoming[$uuid] ?? null;
            $id = (int)$previous['id'];
            $query = PortableGraph::query($db,"SELECT r.config_json,r.digest,r.edit_version FROM {$p}family_revisions r
                JOIN {$p}families f ON f.id=r.family_id AND f.origin='custom' WHERE r.id={$id} AND r.state='draft'"
                .($commit ? ' FOR UPDATE' : ''));
            $row = $db->fetch_array($query);
            if (!$row) throw new DomainException('atf.immutable_or_stale');
            $versions[$sourceRef] = [$id,$row['digest'],$row['edit_version']];
            $local = json_decode($row['config_json'],false,64,JSON_THROW_ON_ERROR);
            if ($local->extends !== null) {
                $matched = false;
                foreach ($installed['familyRevisions'] ?? [] as $ref=>$revision) {
                    if ($revision['slug'] !== $local->extends->family
                        || (int)substr(strrchr($ref,'@'),1) !== $local->extends->revision) continue;
                    $parent = $base->families->$ref ?? null;
                    if (!$parent) throw new DomainException('atf.package_merge_scope');
                    $local->extends->family = $parent->config->id;
                    $matched = true;
                    break;
                }
                if (!$matched) {
                    $pin = $local->extends;
                    if (!is_int($pin->revision) || $pin->revision < 1 || !preg_match('/^[a-z][a-z0-9-]{0,95}$/D',$pin->family)) {
                        throw new DomainException('atf.invalid_parent');
                    }
                    $code = 'local-'.substr(hash('sha256',$pin->family.'@'.$pin->revision),0,40);
                    $localParents[$code.'@'.$pin->revision] = ['family'=>$pin->family,'revision'=>$pin->revision];
                    $pin->family = $code;
                }
            }
            $local = PortableGraph::references($local,static function (mixed $resource) use ($priorMap,&$localRefs): string {
                if (!is_int($resource) || $resource < 1) throw new DomainException('atf.invalid_dependency');
                $ref = $priorMap[$resource] ?? 'local:'.$resource;
                $localRefs[$ref] = $resource;
                return $ref;
            });
            foreach ((array)($oldEntry->config->defaults->fonts ?? []) as $role=>$font) {
                $current = $local->defaults->fonts->$role ?? null;
                if ($current && isset($font->portableFont) && ($current->sha256 ?? null) === $font->sha256
                    && ($current->id ?? null) === \AF_LocalFonts::id($font->portableFont->name)) {
                    $local->defaults->fonts->$role = $font;
                }
            }
            $identity = $target->config ?? $oldEntry->config;
            foreach (array_filter([$oldEntry->config,$local,$target->config ?? null]) as $config) {
                $config->id = $identity->id;
                $config->type = $identity->type;
                $config->portableId = $identity->portableId;
                foreach ($config->extensions->javascript as $script) unset($script->version);
            }
            [$keep,$merged] = self::walk(true,$oldEntry->config,true,$local,$target !== null,$target->config ?? null,
                [$uuid],$choices,$conflicts);
            if ($keep) $selected[$target->ref ?? $sourceRef] = (object)[
                'ref'=>$target->ref ?? $sourceRef,'state'=>'draft','config'=>$merged
            ];
            elseif ($target !== null) unset($payload->families->{$target->ref});
        }
        $hash = hash('sha256',Compiler::canonicalJson([$versions,$localParents,$conflicts,$manifest['entries'],$request['forumMap'] ?? []]));
        if ($commit) {
            if (!hash_equals($hash,$request['mergeHash'] ?? '') || array_diff_key($conflicts,$choices)
                || array_diff_key($choices,$conflicts) || array_diff($choices,['base','local','incoming'])) {
                throw new DomainException('atf.package_plan_changed');
            }
            foreach ($selected as $ref=>$entry) $payload->families->$ref = $entry;
            foreach ($selected as $entry) {
                self::retainParents($entry->config->extends,$payload,$base,$localParents);
            }
        }
        return compact('conflicts','hash','localRefs','localParents') + ($commit ? ['previousFiles'=>$previousFiles] : []);
    }

    private static function leafOrder(object $entry): array
    {
        return [(int)($entry->state === 'draft'),(int)substr(strrchr($entry->ref,'@'),1)];
    }

    private static function retainParents(?object $pin, object $payload, object $base, array $localParents): void
    {
        $seen = [];
        while ($pin !== null) {
            $identity = $pin->family.'@'.$pin->revision;
            if (isset($localParents[$identity])) return;
            if (isset($seen[$identity]) || count($seen) >= 32) throw new DomainException('atf.invalid_parent');
            $seen[$identity] = true;
            $candidate = null;
            foreach ([$payload->families,$base->families] as $families) {
                foreach ($families as $ref=>$entry) {
                    if ($entry->config->id === $pin->family && (int)substr(strrchr($ref,'@'),1) === $pin->revision) {
                        $candidate = $payload->families->$ref = $entry;
                        break 2;
                    }
                }
            }
            if (!$candidate || $candidate->state === 'draft') throw new DomainException('atf.invalid_parent');
            $pin = $candidate->config->extends;
        }
    }
}
