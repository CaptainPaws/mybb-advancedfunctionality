<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

use ATF\Families\Family;
use DomainException;

if (!defined('IN_MYBB') || (!defined('IN_ADMINCP') && !defined('IN_TASK'))) { die('No direct access'); }
require_once dirname(__DIR__).'/Families/Family.php';
require_once dirname(__DIR__).'/Families/Inheritance.php';

final class FamilyStore
{
    public function __construct(private readonly object $db) {}

    private function quote(string $value): string
    {
        return "'".$this->db->escape_string($value)."'";
    }

    private function write(string $sql): mixed
    {
        $result = $this->db->write_query($sql, true);
        if ($result === false) {
            throw new \RuntimeException('atf.database');
        }
        return $result;
    }

    private function load(string $slug, int $revision): Family
    {
        $prefix = TABLE_PREFIX;
        $query = $this->write("SELECT f.id,f.origin,f.portable_id,r.revision_no,r.edit_version,
            r.state,r.config_json FROM {$prefix}af_atf_families f
            JOIN {$prefix}af_atf_family_revisions r ON f.id=r.family_id
            WHERE f.slug=".$this->quote($slug)." AND r.revision_no={$revision} AND f.status<>'deleted' FOR UPDATE");
        $row = $this->db->fetch_array($query);
        if (!$row || !in_array($row['state'], ['draft', 'snapshot', 'active', 'historical'], true)) {
            throw new DomainException('atf.unavailable_parent');
        }
        $family = Family::restore((int)$row['id'], $revision, (int)$row['edit_version'],
            $row['state'] === 'draft', $row['config_json']);
        $data = $family->config();
        if ($data->id !== $slug || $data->portableId !== $row['portable_id'] || $data->type !== $row['origin']) {
            throw new DomainException('atf.identity_mismatch');
        }
        return $family;
    }

    /** Create an editable successor without replacing the system seed or current publication. */
    public function systemDraft(int $source, int $actor): array
    {
        $p = TABLE_PREFIX.'af_atf_';
        $this->write('START TRANSACTION');
        try {
            $row = $this->db->fetch_array($this->write("SELECT f.id,f.slug,r.revision_no FROM {$p}family_revisions r
                JOIN {$p}families f ON f.id=r.family_id WHERE r.id={$source}
                AND f.origin='system' AND r.state IN ('snapshot','active','historical') FOR UPDATE"));
            if (!$row) throw new DomainException('atf.system_denied');
            $id = (int)$row['id'];
            $existing = $this->db->fetch_array($this->write("SELECT id FROM {$p}family_revisions
                WHERE family_id={$id} AND state='draft' ORDER BY revision_no DESC LIMIT 1"));
            if ($existing) {
                $this->write('COMMIT');
                return ['familyId'=>$id,'draftId'=>(int)$existing['id']];
            }
            $latest = $this->db->fetch_array($this->write("SELECT MAX(revision_no) AS revision
                FROM {$p}family_revisions WHERE family_id={$id}"));
            $number = (int)$latest['revision'] + 1;
            $draft = $this->load($row['slug'],(int)$row['revision_no'])->systemDraft($number);
            $json = $this->quote($draft->json);
            $digest = hash('sha256',$draft->json);
            $this->write("INSERT INTO {$p}family_revisions (family_id,revision_no,schema_version,config_json,digest,
                state,edit_version,author,created_at,updated_at) VALUES ({$id},{$number},1,{$json},'{$digest}',
                'draft',1,{$actor},UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
            $draftId = (int)$this->db->insert_id();
            $this->write('COMMIT');
            return ['familyId'=>$id,'draftId'=>$draftId,'revision'=>$number];
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK',true);
            throw $error;
        }
    }

    /** Unlist a custom family while retaining immutable builds and preference identities. */
    public function lifecycle(int $id, string $action, string $expected): array
    {
        $p = TABLE_PREFIX.'af_atf_';
        $this->write('START TRANSACTION');
        try {
            $family = $this->db->fetch_array($this->write("SELECT status,active_revision_id FROM {$p}families
                WHERE id={$id} AND origin='custom' FOR UPDATE"));
            if (!$family || $family['status'] !== $expected) throw new DomainException('atf.family_state_conflict');
            $next = match ($action) {
                'archive' => in_array($expected,['draft','active'],true) ? 'archived' : null,
                'unarchive' => $expected === 'archived' ? ((int)$family['active_revision_id'] ? 'active' : 'draft') : null,
                'delete' => $expected === 'archived' ? 'deleted' : null,
                default => null,
            };
            if ($next === null) throw new DomainException('atf.family_state_conflict');
            if ($next === 'deleted' && $this->db->fetch_array($this->write("SELECT child.id
                FROM {$p}family_revisions parent JOIN {$p}family_revisions child ON child.parent_revision_id=parent.id
                JOIN {$p}families other ON other.id=child.family_id
                WHERE parent.family_id={$id} AND other.id<>{$id} AND other.status<>'deleted' LIMIT 1"))) {
                throw new DomainException('atf.family_in_use');
            }
            $this->write("UPDATE {$p}families SET status='{$next}',updated_at=UNIX_TIMESTAMP() WHERE id={$id}");
            $this->write("INSERT INTO {$p}activation(family_id,enabled,version) VALUES ({$id},0,1)
                ON DUPLICATE KEY UPDATE enabled=0,version=version+1");
            $this->write('COMMIT');
            return ['familyId'=>$id,'status'=>$next];
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK',true);
            throw $error;
        }
    }

    public function checkDraft(string $slug, int $revision, int $version): array
    {
        require_once dirname(__DIR__).'/Build/BuildJob.php';
        $this->write('START TRANSACTION');
        try {
            $draft = $this->load($slug,$revision);
            if ($draft->editVersion !== $version) throw new DomainException('atf.immutable_or_stale');
            $result = (new \ATF\Build\BuildJob($this->db))->validateDraft($draft,
                fn(string $family,int $number): Family => $this->load($family,$number),true);
            $this->write('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK',true);
            throw $error;
        }
    }

    /** Register a portable graph in the enclosing package transaction. Active revisions stay untouched. */
    public function installPortable(object $payload,array $resources,array $request,int $actor,int $operation,
        array $manifest,float $deadline): array
    {
        if (!(array)$payload->families) return ['drafts'=>[],'familyRevisions'=>[],'inactiveComponents'=>[]];
        require_once dirname(__DIR__).'/Packages/PortableGraph.php';
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        require_once dirname(__DIR__).'/Components/Layout.php';
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        require_once dirname(__DIR__).'/Expert/ScriptModules.php';
        require_once dirname(__DIR__).'/Assets/EditorFonts.php';
        $p = TABLE_PREFIX.'af_atf_';
        $identities = $revisions = $greatest = $used = $drafts = $sourceDraft = $parents = $inactive = [];
        $remaining = (array)$payload->families;
        foreach ($remaining as $ref=>$entry) {
            [$uuid,$number] = explode('@',$ref,2);
            $original = $entry->config->id;
            if (!is_string($original) || !preg_match('/^[a-z][a-z0-9-]{0,95}$/D',$original)
                || (isset($used[$original]) && $used[$original] !== $uuid)) throw new DomainException('atf.package_conflict');
            $used[$original] = $uuid;
            $greatest[$uuid] = max((int)$number,$greatest[$uuid] ?? 0);
            if ($entry->state === 'draft') $sourceDraft[$uuid] = max((int)$number,$sourceDraft[$uuid] ?? 0);
        }
        foreach ($remaining as $entry) {
            if ($entry->config->extends === null) continue;
            $parentUuid = $used[$entry->config->extends->family ?? ''] ?? '';
            $parents[$parentUuid.'@'.($entry->config->extends->revision ?? 0)] = true;
        }
        $catalog = new \ATF\Assets\Catalog($this->db);
        $contracts = \ATF\Components\VisualContract::catalog();
        $storage = Storage::configured();
        $translate = static function (mixed $ref) use ($resources): int {
            if (!is_string($ref) || !isset($resources[$ref])) throw new DomainException('atf.package_link');
            return $resources[$ref];
        };
        while ($remaining) {
            $progress = false;
            foreach ($remaining as $ref=>$entry) {
                if (microtime(true) >= $deadline) throw new DomainException('atf.package_size');
                [$uuid,$number] = explode('@',$ref,2);
                $number = (int)$number;
                $data = \ATF\Packages\PortableGraph::references($entry->config,$translate);
                $parentId = 'NULL';
                if ($data->extends !== null) {
                    $pin = $data->extends;
                    $localParent = $request['localParents'][$pin->family.'@'.$pin->revision] ?? null;
                    if ($localParent) {
                        $originalParent = $this->load($localParent['family'],$localParent['revision']);
                        if ($originalParent->draft) throw new DomainException('atf.invalid_parent');
                        $slugSql = $this->quote($localParent['family']);
                        $revision = (int)$localParent['revision'];
                        $parentRow = $this->db->fetch_array($this->write("SELECT r.id FROM {$p}family_revisions r
                            JOIN {$p}families f ON f.id=r.family_id WHERE f.slug={$slugSql} AND r.revision_no={$revision} FOR UPDATE"));
                        if (!$parentRow) throw new DomainException('atf.invalid_parent');
                        $parentId = (int)$parentRow['id'];
                        $data->extends = (object)$localParent;
                    } else {
                        $parentUuid = $used[$data->extends->family ?? ''] ?? '';
                        $parentRef = $parentUuid.'@'.($data->extends->revision ?? 0);
                        if (!isset($revisions[$parentRef])) continue;
                        $parent = $revisions[$parentRef];
                        if ($parent['state'] === 'draft') throw new DomainException('atf.invalid_parent');
                        $parentId = $parent['row'];
                        $data->extends->family = $parent['slug'];
                    }
                }
                $original = $data->id;
                if (!isset($identities[$uuid])) {
                    $newUuid = \ATF\Packages\PortableGraph::uuid();
                    $slug = substr(rtrim($original,'-'),0,48).'-'.substr(str_replace('-','',$newUuid),0,20);
                    $slug = preg_replace('/-+/', '-', $slug);
                    if (count($greatest) === 1 && ($request['slug'] ?? '') !== '') $slug = $request['slug'];
                    if (in_array($slug,Family::SYSTEM,true)) throw new DomainException('atf.protected_resource');
                    $identity = Family::create($slug,$data->name);
                    $qslug = $this->quote($slug);
                    if ($this->db->fetch_array($this->write("SELECT id FROM {$p}families WHERE slug={$qslug} FOR UPDATE"))) {
                        throw new DomainException('atf.slug_taken');
                    }
                    $label = $this->quote($identity->config()->name);
                    $this->write("INSERT INTO {$p}families (portable_id,slug,origin,name,status,created_at,updated_at)
                        VALUES ('{$newUuid}',{$qslug},'custom',{$label},'draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                    $id = (int)$this->db->insert_id();
                    $identities[$uuid] = [$id,$slug,$newUuid];
                    foreach ((array)($payload->matrix->$uuid ?? []) as $target=>$row) {
                        $revision = $translate($target);
                        if (!in_array($row->artistic ?? null,['compatible','incompatible','unreviewed'],true)
                            || !is_bool($row->technical ?? null) || !is_bool($row->enabled ?? null)) {
                            throw new DomainException('atf.package_payload');
                        }
                        $technical = $row->technical ? 'valid' : 'invalid';
                        $artist = $row->artistic;
                        $enabled = (int)($row->technical && $row->enabled && $artist === 'compatible');
                        $patch = $this->quote(\ATF\Build\Compiler::canonicalJson($row->overrides ?? new \stdClass()));
                        $order = (int)($row->order ?? 1000);
                        $this->write("INSERT INTO {$p}compatibility
                            (family_id,resource_revision_id,technical,artistic,enabled,choice_order,reason,overrides,actor,updated_at)
                            VALUES ({$id},{$revision},'{$technical}','{$artist}',{$enabled},{$order},'package.import',{$patch},{$actor},UNIX_TIMESTAMP())");
                    }
                }
                [$id,$slug,$newUuid] = $identities[$uuid];
                $data->id = $slug;
                $data->portableId = $newUuid;
                $data->type = 'custom';
                if (($request['afnRevision'] ?? '') !== '') {
                    foreach ((array)($data->defaults->headerVisual ?? []) as $rule) {
                        $rule->revision = $request['afnRevision'];
                    }
                }
                $data->extensions->javascript = \ATF\Expert\ScriptModules::renew($storage,$data->extensions->javascript);
                if (!empty($request['inactiveProviders'])) {
                    $inactive[$ref] = self::inactivePackageRules($data,$contracts);
                    if (!$inactive[$ref]) unset($inactive[$ref]);
                }
                $state = !isset($parents[$ref]) && $number === ($sourceDraft[$uuid] ?? $greatest[$uuid]) ? 'draft' : 'snapshot';
                $candidate = Family::restore($id,$number,1,$state === 'draft',
                    \ATF\Build\Compiler::canonicalJson($data));
                $lineage = $candidate->lineage(fn(string $key,int $version): Family => $this->load($key,$version));
                (new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core()))->resolve($lineage);
                $config = \ATF\Families\Inheritance::flatten($lineage);
                \ATF\Components\Layout::styles($config,$contracts);
                foreach ($config->templates as $component=>$template) {
                    if (($template->version ?? null) !== 1 || !is_array($template->slots ?? null)) {
                        throw new DomainException('atf.template_schema');
                    }
                    \ATF\Components\Layout::slots($component,$template->slots,$contracts);
                    if (isset($template->decoration)) {
                        require_once dirname(__DIR__).'/Components/DecorMarkup.php';
                        if (\ATF\Components\DecorMarkup::validate($component,$template->decoration,$contracts)
                            !== $template->slots) {
                            throw new DomainException('atf.decor_order');
                        }
                    }
                }
                foreach ((array)($config->defaults->fonts ?? []) as $font) {
                    \ATF\Assets\EditorFonts::reference($font->id,$font->sha256);
                }
                // AFN availability and exact content revision are checked again by the existing build path.
                if (($request['afnRevision'] ?? '') === '') unset($config->defaults->headerVisual);
                \ATF\Families\VisualPolicy::validate($config,$contracts);
                $json = $this->quote($candidate->json);
                $digest = $this->quote(hash('sha256',$candidate->json));
                $this->write("INSERT INTO {$p}family_revisions (family_id,revision_no,schema_version,config_json,digest,
                    parent_revision_id,state,edit_version,author,created_at,updated_at)
                    VALUES ({$id},{$number},1,{$json},{$digest},{$parentId},'{$state}',1,{$actor},UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                $row = (int)$this->db->insert_id();
                \ATF\Packages\PortableGraph::references($data,function (mixed $id) use ($catalog,$row,$manifest): int {
                    if (!is_int($id) || $id < 1) throw new DomainException('atf.package_link');
                    if ($manifest['type'] === 'backup' && !$catalog->eligible($id,true)) $catalog->pinHistorical('snapshot',$row,$id);
                    else $catalog->pin('snapshot',$row,$id,'portable',true);
                    return $id;
                });
                $revisions[$ref] = compact('row','slug','state');
                if ($state === 'draft') {
                    $drafts[$ref] = ['id'=>$row,'familyId'=>$id,'slug'=>$slug,'revision'=>$number];
                    $meta = $this->quote(\ATF\Build\Compiler::canonicalJson($manifest + ['operation'=>$operation,'sourceRef'=>$ref]));
                    $package = $this->quote($manifest['id']);
                    $this->write("INSERT INTO {$p}family_imports (family_id,package_id,digest,manifest,actor,created_at)
                        VALUES ({$id},{$package},{$digest},{$meta},{$actor},UNIX_TIMESTAMP())");
                }
                unset($remaining[$ref]);
                $progress = true;
            }
            if (!$progress) throw new DomainException('atf.invalid_parent');
        }
        return ['drafts'=>$drafts,'familyRevisions'=>$revisions,'inactiveComponents'=>$inactive];
    }

    private static function inactivePackageRules(object $data,array $contracts): array
    {
        $suspended = [];
        $maps = ['components'=>$data->components,'templates'=>$data->templates];
        if (isset($data->animations->{'atf.managed'})) {
            $maps['animations'] = $data->animations->{'atf.managed'};
        }
        foreach ($maps as $section=>$map) {
            if (!$map instanceof \stdClass) throw new DomainException('atf.package_payload');
            foreach ($map as $id=>$rule) {
                if (!empty($contracts[$id]['active'])) continue;
                if (!preg_match('/^[a-z][a-z0-9_.-]{0,95}$/D',$id) || !$rule instanceof \stdClass) {
                    throw new DomainException('atf.package_payload');
                }
                // The original revision stays in the verified private archive. Never interpret an absent contract.
                $suspended[$section][] = $id;
                unset($map->$id);
            }
        }
        return $suspended;
    }

    public function inspectDraft(string $slug, int $revision, int $expected): array
    {
        if (!$this->load($slug,$revision)->draft) throw new DomainException('atf.immutable_or_stale');
        return $this->inspect($slug,$revision,$expected);
    }

    public function inspect(string $slug, int $revision, int $expected): array
    {
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $family = $this->load($slug, $revision);
        if ($family->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        $lineage = $family->lineage(fn(string $key, int $number): Family => $this->load($key, $number));
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        return ['familyId'=>$family->internalId,'lineage'=>$lineage,'config'=>$family->config(), 'resolved'=>\ATF\Families\Inheritance::flatten($lineage),
            'tokens'=>$resolver->resolve($lineage), 'tokenDefinitions'=>$resolver->definitions()];
    }

    public function previewComposition(string $slug, int $revision, int $expected, array $commands): array
    {
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $families = [];
        $lookup = function (string $key, int $number) use (&$families): Family {
            return $families[$key][$number] ??= $this->load($key,$number);
        };
        $candidate = $lookup($slug,$revision);
        if (!$candidate->draft || $candidate->editVersion !== $expected) {
            throw new DomainException('atf.immutable_or_stale');
        }
        foreach ($commands as $command) {
            $input = $command['input'];
            $version = $candidate->editVersion;
            $candidate = $command['action'] === 'families.edit'
                ? $candidate->editTokens($candidate->config()->name,$input,$version,$lookup)
                : $this->applyVisualDraft($candidate,$command['action'],$input,$version,$lookup);
        }
        $lineage = $candidate->lineage($lookup);
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        return ['familyId'=>$candidate->internalId,'lineage'=>$lineage,'config'=>$candidate->config(),
            'resolved'=>\ATF\Families\Inheritance::flatten($lineage),'tokens'=>$resolver->resolve($lineage),
            'tokenDefinitions'=>$resolver->definitions()];
    }

    private function applyVisualDraft(Family $base, string $action, array $input, int $expected, callable $lookup): Family
    {
        return match ($action) {
            'families.defaults' => $this->resourceDefaults($base,$input,$expected),
            'families.template' => $base->template($input,$expected),
            'families.css' => $this->cssDraft($base,$input,$expected),
            'families.schema' => $this->schemaDraft($base,$input['config'],$expected,$lookup),
            'families.recipe' => $base->recipe(\ATF\Components\Recipe::resolveResources(
                $this->db,(int)$base->internalId,$input),$expected),
            'families.layout' => $base->layout($input,$expected),
            'families.visual' => $base->visual($input,$expected,$lookup),
            'families.policy' => $base->policy($this->resolvedPolicy($base,$input),$expected,$lookup),
        };
    }

    public function previewTokens(string $slug, int $revision, int $expected, array $patch): array
    {
        $lookup = fn(string $family,int $version): Family => $this->load($family,$version);
        $base = $lookup($slug,$revision);
        $candidate = $base->editTokens($base->config()->name,$patch,$expected,$lookup);
        $lineage = $candidate->lineage($lookup);
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        return ['familyId'=>$base->internalId,'lineage'=>$lineage,'resolved'=>\ATF\Families\Inheritance::flatten($lineage),
            'tokens'=>$resolver->resolve($lineage)];
    }

    private function resolvedPolicy(Family $base,array $input): array
    {
        if ($input['reset'] || !empty($input['disable'])) return $input;
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        if ($input['kind'] === 'forum' && !empty($input['copy'])) {
            $lineage = $base->lineage(fn(string $key,int $version): Family=>$this->load($key,$version));
            $config = \ATF\Families\Inheritance::flatten($lineage);
            $input['copyRule'] = \ATF\Families\VisualPolicy::forumRule((array)($config->defaults->forumVisual ?? []),
                $input['copy'],\ATF\Families\VisualPolicy::forumTargets());
            if (!\ATF\Application\StudioV1::allowed('assets')
                && array_intersect_key($input['copyRule'],['animation'=>true,'background'=>true,'ornament'=>true])) {
                throw new DomainException('atf.build_missing_resource');
            }
            return $input;
        }
        $id = $input['animationRevision'] ?? 0;
        if (!in_array($input['kind'],['animation','forum'],true) || !$id) return $input;
        if (!\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.build_missing_resource');
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        $catalog = new \ATF\Assets\Catalog($this->db);
        $entry = (new \ATF\Assets\Compatibility($catalog))->matrix((int)$base->internalId,true,[$id])[$id] ?? [];
        if (empty($entry['selectable']) || !in_array($entry['role'],['animation','effect'],true)) {
            throw new DomainException('atf.build_missing_resource');
        }
        $passport = json_decode($catalog->revision($id)['passport_json'],true,64,JSON_THROW_ON_ERROR);
        $values = \ATF\Families\VisualPolicy::fromAsset($passport) + ['resourceRevisionId'=>$id];
        if ($input['kind'] === 'forum') $input['values']['animation'] = (object)$values;
        else $input['values'] = $values;
        return $input;
    }

    public function previewVisual(string $slug,int $revision,int $expected,array $input,bool $policy = false): array
    {
        $lookup = fn(string $family,int $version): Family => $this->load($family,$version);
        $base = $lookup($slug,$revision);
        $candidate = $policy ? $base->policy($this->resolvedPolicy($base,$input),$expected,$lookup) : $base->visual($input,$expected,$lookup);
        $lineage = $candidate->lineage($lookup);
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        return ['familyId'=>$candidate->internalId,'lineage'=>$lineage,'resolved'=>\ATF\Families\Inheritance::flatten($lineage),
            'tokens'=>$resolver->resolve($lineage)];
    }

    public function previewTemplate(string $slug, int $revision, int $expected, array $input): array
    {
        $view = $this->inspect($slug,$revision,$expected);
        $candidate = $this->load($slug,$revision)->template($input,$expected);
        $view['lineage'] = $candidate->lineage(fn(string $key,int $number): Family => $this->load($key,$number));
        $view['resolved'] = \ATF\Families\Inheritance::flatten($view['lineage']);
        return $view;
    }

    public function previewCss(string $slug, int $revision, int $expected, array $modules): array
    {
        $view = $this->inspect($slug, $revision, $expected);
        $draft = $this->cssDraft($this->load($slug,$revision), ['modules'=>$modules], $expected);
        $view['lineage'] = $draft->lineage(fn(string $key, int $number): Family => $this->load($key,$number));
        $view['resolved'] = \ATF\Families\Inheritance::flatten($view['lineage']);
        return $view;
    }

    public const HISTORY_ACTIONS = ['families.edit','families.rename','families.defaults',
        'families.recipe','families.layout','families.visual','families.policy','families.template','families.css','families.javascript','families.schema','fonts.assign','fonts.reset',
        'families.restore','backup.restore'];

    /** A browser checkpoint must match the exact recorded write and its opposite state. */
    private function restoreCheckpoint(Family $base, array $input, int $actor, callable $lookup): Family
    {
        $audit = TABLE_PREFIX.'af_atf_audit_log';
        $source = $this->quote($input['action']);
        $reference = $this->quote($input['reference']);
        $row = $this->db->fetch_array($this->write("SELECT before_digest,after_digest FROM {$audit}
            WHERE actor={$actor} AND target={$base->internalId} AND revision={$base->revision}
              AND outcome='saved' AND action={$source} AND correlation_id={$reference} LIMIT 1"));
        $undo = $input['direction'] === 'undo';
        if (!$base->draft || !$row || !is_string($row['before_digest']) || !is_string($row['after_digest'])
            || !hash_equals($row[$undo ? 'before_digest' : 'after_digest'], hash('sha256', $input['config']))) {
            throw new DomainException('atf.invalid_checkpoint');
        }
        if (!hash_equals($row[$undo ? 'after_digest' : 'before_digest'], hash('sha256', $base->json))) {
            throw new DomainException('atf.immutable_or_stale');
        }
        if ($input['action'] === 'families.schema') {
            return $this->schemaDraft($base,json_decode($input['config'],false,64,JSON_THROW_ON_ERROR),$base->editVersion,$lookup);
        }
        return $this->restoreBackup($base, ['family_id'=>$base->internalId,'config_json'=>$input['config']],
            $lookup, $input['action']);
    }

    public function save(string $action, string $slug, string $name, string $source,
        int $revision, int $expected, int $actor, string $correlation, string $role = '', string $fontId = '', array $defaults = []): array
    {
        $operation = fn() => $this->persist($action, $slug, $name, $source, $revision, $expected,
            $actor, $correlation, $role, $fontId, $defaults);
        if (in_array($action, ['fonts.assign', 'fonts.reset', 'families.clone', 'backup.restore', 'families.restore', 'draft.history'], true)) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $saved = \AF_LocalFonts::locked($this->db, $operation);
        } else {
            $saved = $operation();
        }
        require_once dirname(__DIR__).'/Runtime/Events.php';
        $facts = ['familyId'=>$saved['id'], 'revision'=>$saved['revision']];
        if (in_array($action, ['families.create','families.clone','families.inherit','package.family'], true)) {
            \ATF\Runtime\Events::notify('family.created', $facts);
        }
        \ATF\Runtime\Events::notify('draft.saved', $facts + ['editVersion'=>$saved['editVersion']]);
        return $saved;
    }

    /** Lock the draft before reading provenance. A different author package starts a new import. */
    private function importPalette(Family $base, array $pack, int $expected, int $actor, callable $lookup): Family
    {
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $table = TABLE_PREFIX.'af_atf_palette_imports';
        $id = (int)$base->internalId;
        $last = $this->db->fetch_array($this->write("SELECT package_id,colors FROM {$table}
            WHERE family_id={$id} AND revision_no={$base->revision} ORDER BY edit_version DESC LIMIT 1 FOR UPDATE"));
        $package = $pack['manifest']['id'];
        $incoming = $pack['colors'];
        $patch = $incoming;
        if ($last && $last['package_id'] === $package) {
            $prior = json_decode($last['colors'], true, 8, JSON_THROW_ON_ERROR);
            $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
            $local = $resolver->resolve($base->lineage($lookup))['values'];
            foreach ($incoming as $key=>$value) {
                if ($local[$key] === $value || $value === ($prior[$key] ?? null)) {
                    unset($patch[$key]);
                } elseif ($local[$key] !== ($prior[$key] ?? null)) {
                    throw new DomainException('atf.palette_merge_conflict');
                }
            }
        }
        $draft = $base->editTokens($base->config()->name, $patch, $expected, $lookup);
        $metadata = $this->quote(json_encode($pack['manifest'], JSON_THROW_ON_ERROR));
        $colors = $this->quote(json_encode($incoming, JSON_THROW_ON_ERROR));
        $this->write("INSERT INTO {$table} (family_id,revision_no,edit_version,package_id,digest,manifest,colors,actor,created_at)
            VALUES ({$id},{$draft->revision},{$draft->editVersion},".$this->quote($package).",".
            $this->quote($pack['digest']).",{$metadata},{$colors},{$actor},UNIX_TIMESTAMP())");
        return $draft;
    }

    private function restoreRevision(Family $base, Family $previous, callable $lookup): Family
    {
        if ($previous->draft || $previous->internalId !== $base->internalId) {
            throw new DomainException('atf.backup_identity');
        }
        $restore = $previous->config();
        $current = $base->config();
        foreach (['extensions','extends','compatibility'] as $key) $restore->$key = $current->$key;
        $description = $previous->config()->compatibility->description ?? null;
        if ($description === null) unset($restore->compatibility->description);
        else $restore->compatibility->description = $description;
        return $this->restoreBackup($base, ['family_id'=>$base->internalId,
            'config_json'=>json_encode($restore, JSON_THROW_ON_ERROR)], $lookup,'families.template');
    }

    private function restoreBackup(Family $base, array $row, callable $lookup, string $action = ''): Family
    {
        if (!$base->draft || (int)$row['family_id'] !== $base->internalId) throw new DomainException('atf.backup_identity');
        $draft = Family::restore($base->internalId, $base->revision, $base->editVersion+1, true, $row['config_json']);
        $old = $draft->config();
        $current = $base->config();
        $template = $action === 'families.template';
        $oldExtensions = clone $old->extensions;
        $currentExtensions = clone $current->extensions;
        if ($action === 'families.css') {
            require_once dirname(__DIR__).'/Expert/CssModules.php';
            require_once dirname(__DIR__).'/Components/VisualContract.php';
            \ATF\Expert\CssModules::compile($oldExtensions->css, $old->id, \ATF\Components\VisualContract::catalog());
            unset($oldExtensions->css,$currentExtensions->css);
        }
        if ($action === 'backup.restore' && $oldExtensions->javascript != $currentExtensions->javascript) {
            if (!\ATF\Application\StudioV1::allowed('javascript')) throw new DomainException('atf.backup_scope');
            require_once dirname(__DIR__).'/Expert/ScriptModules.php';
            $old->extensions->javascript = \ATF\Expert\ScriptModules::renew(Storage::configured(),$oldExtensions->javascript);
            $draft = Family::restore($base->internalId,$base->revision,$base->editVersion+1,true,
                \ATF\Build\Compiler::canonicalJson($old));
            unset($oldExtensions->javascript,$currentExtensions->javascript);
        }
        if ($action === 'families.javascript') {
            require_once dirname(__DIR__).'/Expert/ScriptModules.php';
            $storage = Storage::configured();
            foreach ($oldExtensions->javascript as $module) \ATF\Expert\ScriptModules::source($storage,$module);
            unset($oldExtensions->javascript,$currentExtensions->javascript);
        }
        if ($old->portableId !== $current->portableId || $old->id !== $current->id || $old->extends != $current->extends
            || $oldExtensions != $currentExtensions || (!$template && $old->templates != $current->templates)) {
            throw new DomainException('atf.backup_scope');
        }
        if ($template) {
            require_once dirname(__DIR__).'/Components/Layout.php';
            foreach ($old->templates as $id=>$entry) {
                if ($entry != ($current->templates->$id ?? null)) {
                    \ATF\Components\Layout::slots($id, $entry->slots, \ATF\Components\VisualContract::catalog());
                }
            }
        }
        foreach (($old->defaults->fonts ?? []) as $font) {
            \ATF\Assets\EditorFonts::reference($font->id, $font->sha256);
        }
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        (new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core()))->resolve($draft->lineage($lookup));
        $defaults = array_intersect_key(array_filter((array)$old->defaults),array_flip(['palette','background','header']));
        if ($defaults) {
            require_once dirname(__DIR__).'/Families/SystemProfile.php';
            $packaged = \ATF\Families\SystemProfile::source($old,$draft->lineage($lookup)) !== null;
            $this->resourceDefaults($draft, $defaults+($packaged ? ['replace'=>true] : []), $draft->editVersion);
        }
        return $draft;
    }

    private function schemaDraft(Family $base, object $config, int $expected, callable $lookup): Family
    {
        require_once dirname(__DIR__).'/Build/BuildJob.php';
        $candidate = $base->configure($config,$expected);
        (new \ATF\Build\BuildJob($this->db))->validateDraft($candidate,$lookup);
        return $candidate;
    }

    public function previewSchema(string $slug, int $revision, int $expected, object $config): array
    {
        $lookup = fn(string $id, int $number): Family => $this->load($id,$number);
        $draft = $this->schemaDraft($lookup($slug,$revision),$config,$expected,$lookup);
        $lineage = $draft->lineage($lookup);
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        return ['familyId'=>$draft->internalId,'lineage'=>$lineage,'config'=>$config,
            'resolved'=>\ATF\Families\Inheritance::flatten($lineage),'tokens'=>$resolver->resolve($lineage)];
    }

    private function restoreScripts(Family $base, Family $previous, int $expected): Family
    {
        if ($previous->draft || $previous->internalId !== $base->internalId) throw new DomainException('atf.backup_identity');
        require_once dirname(__DIR__).'/Expert/ScriptModules.php';
        return $base->modules('javascript',
            \ATF\Expert\ScriptModules::renew(Storage::configured(),$previous->config()->extensions->javascript),$expected);
    }

    private function scriptDraft(Family $base, array $input, int $expected): Family
    {
        if (!$base->draft || $base->internalId === null) throw new DomainException('atf.immutable_or_stale');
        $row = $this->db->fetch_array($this->write('SELECT edit_version FROM '.TABLE_PREFIX."af_atf_family_revisions
            WHERE family_id={$base->internalId} AND revision_no={$base->revision} AND state='draft' FOR UPDATE"));
        if (!$row || (int)$row['edit_version'] !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once dirname(__DIR__).'/Expert/ScriptModules.php';
        $modules = \ATF\Expert\ScriptModules::save(Storage::configured(),$base->config()->extensions->javascript,
            $input['ids'],$input['sources'],$input['pages'] ?? [],$input['purposes'] ?? [],$input['titles'] ?? []);
        return $base->modules('javascript',$modules,$expected);
    }

    private function cssDraft(Family $base, array $input, int $expected): Family
    {
        require_once dirname(__DIR__).'/Expert/CssModules.php';
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        $modules = $input['modules'];
        \ATF\Expert\CssModules::compile($modules, $base->config()->id, \ATF\Components\VisualContract::catalog());
        return $base->modules('css', $modules, $expected);
    }

    private function resourceDefaults(Family $family, array $defaults, int $expected): Family
    {
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        $catalog = new \ATF\Assets\Catalog($this->db);
        $compatibility = new \ATF\Assets\Compatibility($catalog);
        if (isset($defaults['patch'])) {
            unset($defaults['patch']);
            $revisions = array_filter($defaults,static fn(int $id): bool => $id > 0);
            $matrix = $revisions ? $compatibility->matrix((int)$family->internalId,true,array_values($revisions)) : [];
            foreach ($revisions as $role=>$revision) {
                $entry = $matrix[$revision] ?? [];
                if (empty($entry['selectable']) || $entry['role'] !== $role) {
                    throw new DomainException('atf.invalid_default.'.$role);
                }
            }
            return $family->withResourceDefaults($defaults,$expected,patch: true);
        }
        if (isset($defaults['replace'])) {
            require_once dirname(__DIR__).'/Families/SystemProfile.php';
            unset($defaults['replace']);
            $packaged = \ATF\Families\SystemProfile::source($family->config(),
                $family->lineage(fn(string $slug,int $revision): Family => $this->load($slug,$revision))) !== null;
            $defaults = array_filter($defaults, static fn(int $id): bool => $id !== 0);
            $matrix = $compatibility->matrix((int)$family->internalId,true);
            $values = \ATF\Assets\Compatibility::resolve((int)$family->internalId,$matrix,$defaults,[],false,$packaged);
            return $family->withResourceDefaults($values['effective'],$expected,true);
        }
        if (array_keys($defaults) === ['palette']) {
            $revision = $defaults['palette'];
            $entry = $revision > 0 ? ($compatibility->matrix((int)$family->internalId, true, [$revision])[$revision] ?? []) : [];
            if (empty($entry['selectable']) || $entry['role'] !== 'palette') {
                throw new DomainException('atf.invalid_default.palette');
            }
            return $family->withResourceDefaults($defaults, $expected);
        }
        return $family->withResourceDefaults($compatibility->verifyDefaults((int)$family->internalId, $defaults), $expected);
    }

    private function pinRecipeResources(int $draftId, object $data): void
    {
        $pins = [];
        foreach (['materials','animations'] as $section) {
            foreach ($data->$section as $recipe) {
                foreach ([$recipe,$recipe->texture ?? null,$recipe->color ?? null] as $reference) {
                    if (isset($reference->resourceRevisionId)) $pins[(int)$reference->resourceRevisionId] = true;
                }
            }
        }
        require_once dirname(__DIR__).'/Frames/Geometry.php';
        foreach ($data->frames as $frame) {
            if (isset($frame->resourceRevisionId)) $pins[(int)$frame->resourceRevisionId] = true;
            $passport = json_decode(json_encode($frame->passport,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
            foreach (\ATF\Frames\Geometry::libraryIds($passport) as $id) $pins[$id] = true;
        }
        if (!$pins) return;
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        $catalog = new \ATF\Assets\Catalog($this->db);
        foreach (array_keys($pins) as $id) $catalog->pin('snapshot', $draftId, $id, 'recipe', true);
    }

    private function persist(string $action, string $slug, string $name, string $source,
        int $revision, int $expected, int $actor, string $correlation, string $role, string $fontId, array $defaults): array
    {
        $families = TABLE_PREFIX.'af_atf_families';
        $revisions = TABLE_PREFIX.'af_atf_family_revisions';
        $now = time();
        $this->write('START TRANSACTION');
        try {
            $parent = 'NULL';
            $editedTokens = null;
            if ($action === 'package.family') {
                $draft = Family::importPack($slug, $name, $defaults['family']);
            } elseif ($action === 'families.create') {
                $draft = empty($defaults['legacyVisualFamily']) ? Family::create($slug, $name)
                    : Family::copySystemProfile($defaults['legacyVisualFamily'], $slug, $name);
            } else {
                $base = $this->load($source, $revision);
                $origin = $base->config()->type;
                $familyId = (int)$base->internalId;
                $lifecycle = $this->db->fetch_array($this->write("SELECT status FROM {$families} WHERE id={$familyId} FOR UPDATE"));
                if (in_array($lifecycle['status'],['archived','deleted'],true) && !in_array($action,['families.clone','families.inherit'],true)) {
                    throw new DomainException('atf.family_state_conflict');
                }
                if ($origin === 'system' && !in_array($action,['families.clone','families.inherit'],true)
                    && !\ATF\Application\StudioV1::allowed('security')) throw new DomainException('atf.system_denied');

                if ($base->editVersion !== $expected) {
                    throw new DomainException('atf.immutable_or_stale');
                }
                $lookup = fn(string $key, int $number): Family => $this->load($key, $number);
                $draft = match ($action) {
                    'fonts.assign' => $base->withFont($role, \ATF\Assets\EditorFonts::reference($fontId), $expected),
                    'fonts.reset' => $base->withFont($role, null, $expected),
                    'families.restore' => $this->restoreRevision($base, $lookup($source, $defaults['revision']), $lookup),
                    'backup.restore' => $this->restoreBackup($base, $defaults, $lookup, $action),
                    'draft.history' => $this->restoreCheckpoint($base, $defaults, $actor, $lookup),
                    'package.apply' => $this->importPalette($base, $defaults, $expected, $actor, $lookup),
                    'families.defaults','families.template','families.css','families.schema','families.recipe',
                    'families.layout','families.visual','families.policy' => $this->applyVisualDraft($base,$action,$defaults,$expected,$lookup),
                    'script.restore' => $this->restoreScripts($base,$lookup($source,$defaults['revision']),$expected),
                    'families.javascript' => $this->scriptDraft($base, $defaults, $expected),
                    'families.edit' => $base->editTokens($name, $defaults, $expected, $lookup, $editedTokens),
                    'families.rename' => $base->rename($name, $expected),
                    'families.inherit' => $base->inherit($slug, $name, $lookup),
                    'families.clone' => $base->duplicate($slug, $name, $lookup,
                        [\ATF\Families\Inheritance::class, 'flatten']),
                    default => throw new DomainException('atf.invalid_action'),
                };
                if ($action === 'families.inherit') {
                    $row = $this->db->fetch_array($this->write("SELECT id FROM {$revisions}
                        WHERE family_id={$base->internalId} AND revision_no={$revision} FOR UPDATE"));
                    if (!$row) {
                        throw new DomainException('atf.unavailable_parent');
                    }
                    $parent = (int)$row['id'];
                }
            }
            if (in_array($action, ['families.create','families.clone','families.inherit'], true)
                && ($defaults['description'] ?? '') !== '') {
                $draft = $draft->describe($defaults['description']);
            }
            if ($action === 'families.rename' && array_key_exists('description',$defaults)) {
                $draft = $draft->describe($defaults['description']);
            }
            if (isset($defaults['initial'])) {
                $draft = $draft->withResourceDefaults($defaults['initial'], $draft->editVersion);
            }
            $data = $draft->config();
            $label = $this->quote($data->name);
            $json = $this->quote($draft->json);
            $hash = $this->quote(hash('sha256', $draft->json));
            $id = $draft->internalId;
            if ($id === null) {
                $key = $this->quote($data->id);
                if ($this->db->fetch_array($this->write("SELECT id FROM {$families} WHERE slug={$key} FOR UPDATE"))) {
                    throw new DomainException('atf.slug_taken');
                }
                $this->write("INSERT INTO {$families}
                    (portable_id,slug,origin,name,status,created_at,updated_at)
                    VALUES ('{$data->portableId}',{$key},'custom',{$label},'draft',{$now},{$now})");
                $id = (int)$this->db->insert_id();
                if ($id < 1) {
                    throw new \RuntimeException('atf.insert');
                }
                if (isset($defaults['initial'])) {
                    require_once dirname(__DIR__).'/Assets/Catalog.php';
                    (new \ATF\Assets\Catalog($this->db))->confirmCreationDefaults($id,
                        $defaults['referenceFamily'], $defaults['initial'], $actor);
                }
                if (!empty($defaults['confirmSourceDefaults']) && isset($base)
                    && in_array($action,['families.clone','families.inherit'],true) && !isset($defaults['initial'])) {
                    $from = \ATF\Families\Inheritance::flatten($base->lineage($lookup));
                    $sourceDefaults = array_intersect_key(array_filter((array)$from->defaults),array_flip(['palette','background','header']));
                    require_once dirname(__DIR__).'/Families/SystemProfile.php';
                    $packaged = \ATF\Families\SystemProfile::source($from,$base->lineage($lookup)) !== null;
                    if (count($sourceDefaults) === 3 || ($packaged && $sourceDefaults)) {
                        require_once dirname(__DIR__).'/Assets/Catalog.php';
                        (new \ATF\Assets\Catalog($this->db))->confirmCreationDefaults($id,
                            (int)$base->internalId,$sourceDefaults,$actor,$packaged);
                    }
                }
                $this->write("INSERT INTO {$revisions}
                    (family_id,revision_no,schema_version,config_json,digest,parent_revision_id,
                    state,edit_version,author,created_at,updated_at)
                    VALUES ({$id},1,1,{$json},{$hash},{$parent},'draft',1,{$actor},{$now},{$now})");
            } else {
                $schemaEdit = $action === 'families.schema' || ($action === 'draft.history'
                    && ($defaults['action'] ?? '') === 'families.schema');
                $parentUpdate = '';
                if ($schemaEdit) {
                    if ($data->extends !== null) {
                        $slug = $this->quote($data->extends->family);
                        $number = (int)$data->extends->revision;
                        $row = $this->db->fetch_array($this->write("SELECT r.id FROM {$revisions} r
                            JOIN {$families} f ON f.id=r.family_id
                            WHERE f.slug={$slug} AND r.revision_no={$number} AND r.state<>'draft' FOR UPDATE"));
                        if (!$row) throw new DomainException('atf.unavailable_parent');
                        $parent = (int)$row['id'];
                    }
                    $parentUpdate = "parent_revision_id={$parent},";
                }
                $this->write("UPDATE {$revisions} SET {$parentUpdate}config_json={$json},digest={$hash},
                    edit_version=edit_version+1,updated_at={$now},author={$actor}
                    WHERE family_id={$id} AND revision_no={$revision} AND state='draft' AND edit_version={$expected}");
                if ($this->db->affected_rows() !== 1) {
                    throw new DomainException('atf.immutable_or_stale');
                }
                $this->write("UPDATE {$families} SET name={$label},updated_at={$now}
                    WHERE id={$id} AND origin='custom' AND active_revision_id IS NULL");
            }
            if ($action === 'package.family') {
                require_once dirname(__DIR__).'/Assets/Catalog.php';
                $catalog = new \ATF\Assets\Catalog($this->db);
                foreach ($defaults['links'] as $role=>$target) $catalog->pin('draft', $id, $target, $role);
                $metadata = $this->quote(json_encode($defaults['manifest'], JSON_THROW_ON_ERROR));
                $this->write('INSERT INTO '.TABLE_PREFIX.'af_atf_family_imports
                    (family_id,package_id,digest,manifest,actor,created_at) VALUES ('.$id.','.
                    $this->quote($defaults['manifest']['id']).','.$this->quote($defaults['digest']).",{$metadata},{$actor},UNIX_TIMESTAMP())");
            }
            $saved = $this->db->fetch_array($this->write("SELECT id,config_json FROM {$revisions}
                WHERE family_id={$id} AND revision_no={$draft->revision} AND state='draft'"));
            if (!$saved) throw new \RuntimeException('atf.draft_missing');
            // MySQL normalizes JSON key order when persisting the draft.
            $stored = Family::restore($id, $draft->revision, $draft->editVersion, true, $saved['config_json']);
            $before = isset($base) ? $this->quote(hash('sha256', $base->json)) : 'NULL';
            $after = $this->quote(hash('sha256', $stored->json));
            $this->write('INSERT INTO '.TABLE_PREFIX.'af_atf_audit_log
                (actor,action,target,revision,before_digest,after_digest,outcome,correlation_id,created_at) VALUES ('
                .$actor.','.$this->quote($action).','.$id.','.$draft->revision.','.$before.','.$after.",'saved',"
                .$this->quote($correlation).','.$now.')');
            if (defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true
                && (isset($data->defaults->palette) || isset($data->defaults->background) || isset($data->defaults->header))) {
                require_once dirname(__DIR__).'/Assets/Catalog.php';
                (new \ATF\Assets\Catalog($this->db))->pinDefaults((int)$saved['id'], (array)$data->defaults);
            }
            if (!empty($schemaEdit)) {
                require_once dirname(__DIR__).'/Assets/Catalog.php';
                $catalog = new \ATF\Assets\Catalog($this->db);
                foreach ((new \ATF\Build\BuildJob($this->db))->validateDraft($stored,$lookup) as $pin) {
                    $catalog->pin('snapshot',(int)$saved['id'],$pin,'editor-reference',true);
                }
            }
            if ($action === 'families.policy' || $action === 'draft.history') {
                require_once dirname(__DIR__).'/Families/VisualPolicy.php';
                $animationPins = \ATF\Families\VisualPolicy::animationResources($data);
                $pins = array_unique([...\ATF\Families\VisualPolicy::resources($data),...$animationPins]);
                if ($pins) {
                    require_once dirname(__DIR__).'/Assets/Catalog.php';
                    require_once dirname(__DIR__).'/Assets/Compatibility.php';
                    $catalog = new \ATF\Assets\Catalog($this->db);
                    $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix($id,true,$pins);
                    foreach ($pins as $pin) {
                        if (empty($matrix[$pin]['selectable']) || !in_array($matrix[$pin]['role'],in_array($pin,$animationPins,true)
                            ? ['animation','effect'] : ['image','texture','ornament','background','svg'],true)) {
                            throw new DomainException('atf.build_missing_resource');
                        }
                        $catalog->pin('snapshot',(int)$saved['id'],$pin,'policy',true);
                    }
                }
            }
            if ($action === 'families.recipe' || $action === 'draft.history') {
                $this->pinRecipeResources((int)$saved['id'], $data);
            }
            $preview = [];
            if ($editedTokens !== null) {
                require_once dirname(__DIR__).'/Tokens/Styles.php';
                $preview['tokenCss'] = \ATF\Tokens\Styles::rules('body.atf-active', $editedTokens);
                $preview['tokens'] = $editedTokens;
            }
            if (isset($base) && $base->draft && in_array($action, self::HISTORY_ACTIONS, true)
                && $base->json !== $stored->json) {
                $preview['checkpoint'] = ['reference'=>$correlation, 'action'=>$action,
                    'before'=>$base->json, 'after'=>$stored->json];
            }
            $this->write('COMMIT');
            return ['draftId'=>(int)$saved['id'], 'id' => $id, 'slug' => $data->id, 'portableId' => $data->portableId,
                'revision' => $draft->revision, 'editVersion' => $draft->editVersion] + $preview;
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK', true);
            throw $error;
        }
    }
}
