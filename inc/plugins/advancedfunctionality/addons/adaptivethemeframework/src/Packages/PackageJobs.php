<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use ATF\Infrastructure\FamilyStore;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/ArchiveV2.php';
require_once __DIR__.'/PortableGraph.php';
require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';

final class PackageJobs
{
    public static function archive(Storage $storage, string $bytes, int $limit): string
    {
        $digest = hash('sha256',$bytes);
        $storage->archive($storage->stage($bytes,$limit),$digest);
        return $digest;
    }

    public static function schedule(object $db, string $kind, int $actor, array $input): array
    {
        $queue = new Operations($db);
        $storage = Storage::configured();
        $bytes = Compiler::canonicalJson($input);
        $digest = self::archive($storage,$bytes,262144);
        return ['packageJob'=>$queue->enqueue($kind,$actor,$actor,$digest,'portable-v2')];
    }

    public static function upload(object $db, array $upload, int $actor): array
    {
        $queue = new Operations($db);
        $path = $upload['tmp_name'] ?? null;
        $limit = $queue->limit('archive');
        if (!is_string($path) || !is_uploaded_file($path) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($upload['name'] ?? null) || !str_ends_with(strtolower($upload['name']),'.atftheme')) {
            throw new DomainException('atf.package_upload');
        }
        $bytes = file_get_contents($path,false,null,0,$limit+1);
        if (!$bytes || strlen($bytes)>$limit || !str_starts_with($bytes,"PK\x03\x04")) throw new DomainException('atf.package_size');
        return self::schedule($db,'package_inspect',$actor,['archive'=>self::archive(Storage::configured(),$bytes,$limit)]);
    }

    public static function process(object $db,array $job,float $deadline,int $limit): int
    {
        $id = (int)$job['id'];
        $actor = (int)$job['actor'];
        $p = TABLE_PREFIX.'af_atf_';
        $query = static fn(string $sql): mixed => PortableGraph::query($db,$sql);
        $existing = $db->fetch_array($query("SELECT result_digest FROM {$p}package_results WHERE operation_id={$id}"));
        $storage = Storage::configured();
        if ($existing) {
            if ($existing['result_digest']) $storage->readPrivate($existing['result_digest'], $limit);
            return 100;
        }
        $queue = new Operations($db);
        $request = json_decode($storage->readPrivate($job['input_digest'],262144),true,64,JSON_THROW_ON_ERROR);
        if (in_array($job['kind'],['package_prepare_export','package_export'],true)) {
            $prepared = null;
            if ($job['kind'] === 'package_export') {
                $prepared = self::info($db,(int)$request['preparation'],$actor,'package_prepare_export');
                $request = json_decode($storage->readPrivate($prepared['input_digest'],262144),true,64,JSON_THROW_ON_ERROR);
            }
            [$meta,$payload,$blobs] = self::export($db,$storage,$request,$deadline,min($limit,$queue->limit('archive')));
            $files = [];
            foreach ($blobs as $digest=>$blob) $files['blobs/'.$digest.'.bin'] = $blob;
            PackageImport::plan($db,$meta,$payload,$files,$deadline);
            $hash = hash('sha256',Compiler::canonicalJson([$meta,$payload,array_keys($blobs),$request['sign'] ?? false]));
            if ($prepared) {
                $plan = json_decode($prepared['summary'],true,32,JSON_THROW_ON_ERROR);
                if (!hash_equals($plan['graphHash'],$hash)) throw new DomainException('atf.package_plan_changed');
                [$meta,$bytes] = ArchiveV2::write($storage,$queue,$meta,$payload,$blobs,$deadline,$request['sign'] ?? false);
                $summary = $meta + ['bytes'=>strlen($bytes)];
                $digest = self::archive($storage,$bytes,$queue->limit('archive'));
            } else {
                $digest = null;
                $dependencies = [];
                foreach ($payload->resources as $ref=>$node) {
                    $dependencies[$ref] = ['type'=>$node->type,'owner'=>$node->owner,
                        'license'=>$node->passport->license ?? '', 'bundled'=>isset($node->passport)];
                }
                $summary = ['manifest'=>$meta,'sign'=>$request['sign'] ?? false,'graphHash'=>$hash,'dependencies'=>$dependencies,
                    'bytes'=>strlen(Compiler::canonicalJson($payload))+array_sum(array_map('strlen',$blobs))];
            }
            $query('START TRANSACTION');
            try {
                $catalog = new \ATF\Assets\Catalog($db);
                foreach ($payload->resources as $node) {
                    $revision = PackageImport::installed($db,$node);
                    if ($revision && isset($node->historicalStatus)) $catalog->pinHistorical('backup',$id,$revision);
                    elseif ($revision) $catalog->pin(!$prepared ? 'lease' : ($meta['type'] === 'backup' ? 'backup' : 'package'),
                        $id,$revision,'portable',true);
                }
                self::result($db,$id,$digest,$summary);
                $query('COMMIT');
            } catch (\Throwable $error) {
                $db->write_query('ROLLBACK',true);
                throw $error;
            }
        } elseif ($job['kind'] === 'package_inspect') {
            [$manifest,$payload,$files,$signature] = self::read($storage,$queue,$request['archive'],$deadline);
            $signature = PublisherSignature::status($db,$manifest,$signature);
            $report = PackageImport::plan($db,$manifest,$payload,$files,$deadline);
            $catalog = new \ATF\Assets\Catalog($db);
            $query('START TRANSACTION');
            try {
                foreach ($report['resources'] as $ref=>$item) {
                    if (!$item['installed']) continue;
                    if (isset($payload->resources->$ref->historicalStatus)) $catalog->pinHistorical('backup',$id,$item['installed']);
                    else $catalog->pin('lease',$id,$item['installed'],'portable-plan',true);
                }
                self::result($db,$id,$request['archive'],['manifest'=>$manifest,'signature'=>$signature,'plan'=>$report,
                    'planHash'=>hash('sha256',Compiler::canonicalJson($report))]);
                $query('COMMIT');
            } catch (\Throwable $error) {
                $db->write_query('ROLLBACK',true);
                throw $error;
            }
        } elseif ($job['kind'] === 'package_compare') {
            $inspected = self::info($db,(int)$request['inspection'],$actor,'package_inspect');
            [$manifest,$payload,$files] = self::read($storage,$queue,$inspected['result_digest'],$deadline);
            $inspection = json_decode($inspected['summary'],true,64,JSON_THROW_ON_ERROR);
            $plan = PackageImport::plan($db,$manifest,$payload,$files,$deadline);
            if ($plan['missing'] || $plan['addons']['required']
                || !hash_equals($inspection['planHash'],hash('sha256',Compiler::canonicalJson($plan)))) {
                throw new DomainException('atf.package_plan_changed');
            }
            PackageImport::mapForums($payload,$plan['forums'] ?? [],$request['forumMap'] ?? []);
            require_once __DIR__.'/PackageMerge.php';
            $merge = PackageMerge::prepare($db,$storage,$queue,$manifest,$payload,$request,$actor,$deadline);
            unset($merge['localRefs'],$merge['localParents']);
            foreach ($merge['conflicts'] as $entry) {
                if (array_slice($entry['path'],-2) !== ['extensions','javascript']) continue;
                foreach ((array)$entry['incoming'] as $script) {
                    $name = 'blobs/'.$script->digest.'.bin';
                    if (!isset($files[$name])) throw new DomainException('atf.package_integrity');
                    self::archive($storage,$files[$name],32768);
                }
            }
            self::result($db,$id,$inspected['result_digest'],$merge + ['inspection'=>$request['inspection'],'updateOf'=>$request['updateOf'],'forumMap'=>$request['forumMap'] ?? []]);
        } elseif (in_array($job['kind'],['library_restore_plan','library_restore_apply'],true)) {
            require_once __DIR__.'/LibraryRestore.php';
            $legacy = (int)($request['legacy'] ?? 0);
            if ($legacy) {
                require_once __DIR__.'/Backup.php';
                $data = Backup::stored($db,$legacy);
                $saved = $data['libraries'];
                $digests = $data['legacyFileDigests'] ?? [];
            } else {
                $installed = self::info($db,(int)$request['installation'],$actor,'package_install');
                $summary = json_decode($installed['summary'],true,64,JSON_THROW_ON_ERROR);
                $saved = $summary['backupSettings']['libraries'] ?? [];
                $digests = $summary['backupSettings']['legacyFileDigests'] ?? [];
                if (($summary['manifest']['type'] ?? null) !== 'backup' || !$saved) throw new DomainException('atf.backup_library');
            }
            if ($job['kind'] === 'library_restore_plan') {
                $plan = LibraryRestore::plan($saved,$digests);
                unset($plan['states']);
                self::result($db,$id,null,$plan + ['installation'=>$request['installation'],'legacy'=>$legacy]);
            } else {
                LibraryRestore::apply($db,$id,$saved,$digests,$request['hash'],$request['selection']);
            }
        } elseif ($job['kind'] === 'backup_reindex') {
            require_once __DIR__.'/Backup.php';
            Backup::reindex($db,(int)$request['legacy'],$id,$deadline);
        } elseif ($job['kind'] === 'package_install') {
            $inspected = self::info($db,(int)$request['inspection'],$actor,'package_inspect');
            [$manifest,$payload,$files] = self::read($storage,$queue,$inspected['result_digest'],$deadline);
            PackageImport::apply($db,$storage,$manifest,$payload,$files,$request,$actor,$id,
                $inspected['result_digest'],$deadline);
        } else throw new DomainException('atf.unknown_job');
        return 100;
    }

    public static function read(Storage $storage,Operations $queue,string $hash,float $deadline): array
    {
        require_once __DIR__.'/PackageImport.php';
        return ArchiveV2::read($storage,$queue,$storage->readPrivate($hash,$queue->limit('archive')),$deadline);
    }

    private static function export(object $db,Storage $storage,array $request,float $deadline,int $limit): array
    {
        require_once __DIR__.'/PackageImport.php';
        $type = $request['type'];
        $mode = $request['mode'];
        $store = new FamilyStore($db);
        $families = [];
        $resources = $request['resources'];
        if ($type === 'backup' && $request['all']) {
            $p = TABLE_PREFIX.'af_atf_';
            $query = PortableGraph::query($db,"SELECT f.slug,r.revision_no,r.edit_version
                FROM {$p}families f JOIN {$p}family_revisions r ON r.family_id=f.id
                ORDER BY f.id,r.revision_no LIMIT 129");
            while ($row = $db->fetch_array($query)) {
                if (count($families) >= 128 || microtime(true)>=$deadline) throw new DomainException('atf.package_size');
                foreach ($store->inspect($row['slug'],(int)$row['revision_no'],(int)$row['edit_version'])['lineage'] as $family) {
                    $families[$family->internalId.':'.$family->revision] = $family;
                }
            }
            $query = PortableGraph::query($db,"SELECT v.id FROM {$p}resource_revisions v JOIN {$p}resources r ON r.id=v.resource_id
                WHERE v.status IN ('validated','available','deprecated','archived','quarantined') ORDER BY v.id LIMIT 221");
            while ($row=$db->fetch_array($query)) $resources[] = (int)$row['id'];
        } elseif (in_array($type,['family','backup'],true) || ($type === 'extension' && !$resources)) {
            $families = $store->inspect($request['source'],$request['revision'],$request['expected'])['lineage'];
            if ($type === 'backup' || ($type === 'family' && !empty($request['history']))) {
                $p = TABLE_PREFIX.'af_atf_';
                $through = $type === 'family' ? ' AND r.revision_no<='.(int)$request['revision'] : '';
                $id = (int)end($families)->internalId;
                $rows = PortableGraph::query($db,"SELECT r.revision_no,r.edit_version,f.slug
                    FROM {$p}family_revisions r JOIN {$p}families f ON f.id=r.family_id
                    WHERE f.id={$id}{$through} ORDER BY r.revision_no LIMIT 129");
                $families = [];
                while ($r=$db->fetch_array($rows)) {
                    if (count($families) >= 128 || microtime(true)>=$deadline) throw new DomainException('atf.package_size');
                    foreach ($store->inspect($r['slug'],(int)$r['revision_no'],(int)$r['edit_version'])['lineage'] as $family) {
                        $families[$family->internalId.':'.$family->revision]=$family;
                    }
                }
            }
        }
        if (!$families && !$resources) throw new DomainException('atf.package_payload');
        if ($type === 'extension' && !$resources) {
            // Extensions of a family preserve their component and token context in the same graph.
            $leaf = end($families)->config();
            if (!$leaf->extensions->css && !$leaf->extensions->javascript) throw new DomainException('atf.package_payload');
        }
        $graph = new PortableGraph($db,$storage,$deadline,$limit,$mode === 'standalone',$type === 'backup');
        [$payload,$blobs] = $graph->export($families,$resources,$request['css'],$request['scripts'],true,$type === 'family');
        if ($type === 'backup') {
            require_once __DIR__.'/Backup.php';
            $payload->backupSettings = Backup::portableSettings($db,$families,$request['all']);
        }
        $leaf = $families ? end($families)->config() : null;
        $optional = ['advancedappearance'=>true,'advancedelementtheme'=>true,'fastnews'=>true];
        $contracts = \ATF\Components\VisualContract::catalog();
        foreach ($payload->families as $entry) {
            $config = $entry->config;
            $rules = (array)$config->components + (array)$config->templates + (array)($config->animations->{'atf.managed'} ?? []);
            foreach ($rules as $component=>$_) {
                $owner = $contracts[$component]['contract']['owner'] ?? null;
                if ($owner !== null && !in_array($owner,['mybb','adaptivethemeframework'],true)) $optional[$owner] = true;
            }
        }
        ksort($optional,SORT_STRING);
        $meta = ['type'=>$type,'mode'=>$mode,'id'=>$request['id'] ?: ($leaf->portableId ?? throw new DomainException('atf.package_metadata')),
            'name'=>$request['name'],'author'=>$request['author'],'license'=>$request['license'],'version'=>$request['version'],
            'requirements'=>['schemaVersion'=>1,'componentContract'=>2,'atf'=>['minVersion'=>AF_ADAPTIVETHEMEFRAMEWORK_VERSION],
                'requiredAddons'=>[],
                'optionalAddons'=>array_keys($optional)],
            'capabilities'=>['customCss'=>$request['css'],'privateScripts'=>$request['scripts'],'trustedJavaScript'=>false]];
        PackageImport::type($meta,$payload);
        return [$meta,$payload,$blobs];
    }

    public static function result(object $db,int $id,?string $digest,array $summary): void
    {
        $p = TABLE_PREFIX.'af_atf_';
        $safe = $db->escape_string(Compiler::canonicalJson($summary));
        $hash = $digest === null ? 'NULL' : "'".$db->escape_string($digest)."'";
        PortableGraph::query($db,"INSERT INTO {$p}package_results (operation_id,result_digest,summary)
            VALUES ({$id},{$hash},'{$safe}')");
    }

    public static function info(object $db,int $id,int $actor,string $kind): array
    {
        $p = TABLE_PREFIX.'af_atf_';
        $safe = $db->escape_string($kind);
        $query = PortableGraph::query($db,"SELECT r.*,o.updated_at,o.input_digest FROM {$p}package_results r
            JOIN {$p}operations o ON o.id=r.operation_id AND o.kind='{$safe}' AND o.actor={$actor} AND o.state='done'
            WHERE o.id={$id}");
        return $db->fetch_array($query) ?: throw new DomainException('atf.package_not_ready');
    }
}
require_once __DIR__.'/PackageImport.php';
