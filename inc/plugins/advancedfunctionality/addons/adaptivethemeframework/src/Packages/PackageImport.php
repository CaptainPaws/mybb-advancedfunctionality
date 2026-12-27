<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Assets\Catalog;
use ATF\Build\Compiler;
use ATF\Infrastructure\FamilyStore;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class PackageImport
{
    public static function type(array $manifest, object $payload): void
    {
        foreach (['families','resources','matrix','collections'] as $key) {
            if (!(($payload->$key ?? null) instanceof \stdClass)) throw new DomainException('atf.package_payload');
        }
        if (!is_array($payload->roots ?? null) || !array_is_list($payload->roots)
            || array_diff(array_keys((array)$payload),['families','resources','matrix','collections','roots','backupSettings'])
            || count((array)$payload->resources) > 220
            || count((array)$payload->families) > 128 || count((array)$payload->collections) > 2048) {
            throw new DomainException('atf.package_size');
        }
        $type = $manifest['type'];
        if (isset($payload->backupSettings)) {
            $settings = $payload->backupSettings;
            if ($type !== 'backup' || !$settings instanceof \stdClass || ($settings->version ?? null) !== 1
                || !($settings->libraries ?? null) instanceof \stdClass || !is_array($settings->imports ?? null)
                || array_diff(array_keys((array)$settings->libraries),['presets','backgrounds'])
                || count($settings->imports)>128 || strlen(Compiler::canonicalJson($settings))>524288) {
                throw new DomainException('atf.backup_format');
            }
        }
        if (in_array($type,['family','backup'],true)) {
            if (!(array)$payload->families && !(array)$payload->resources) throw new DomainException('atf.package_payload');
            if ($type === 'family' && !(array)$payload->families) throw new DomainException('atf.package_payload');
            return;
        }
        if ($type === 'extension' && (array)$payload->families && !$payload->roots) return;
        if (!$payload->roots || (array)$payload->families) throw new DomainException('atf.package_payload');
        $types = match ($type) {
            'asset'=>Catalog::TYPES,
            'extension'=>['effect','animation','css','javascript'],
            default=>[$type],
        };
        foreach ($payload->roots as $ref) {
            if (!PortableGraph::reference($ref) || !in_array($payload->resources->$ref->type ?? null,$types,true)) {
                throw new DomainException('atf.package_type');
            }
        }
    }

    public static function installed(object $db, object $node): ?int
    {
        if (!PortableGraph::reference($node->ref ?? null) || !is_string($node->digest ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D',$node->digest)
            || !in_array($node->type ?? '',Catalog::TYPES,true)) throw new DomainException('atf.package_link');
        [$uuid,$number] = explode('@',$node->ref,2);
        $p = TABLE_PREFIX.'af_atf_';
        $historical = $node->historicalStatus ?? null;
        if ($historical !== null) {
            if (!in_array($historical,['archived','quarantined','deprecated'],true)) throw new DomainException('atf.package_payload');
            $query = PortableGraph::query($db,"SELECT v.id FROM {$p}resource_revisions v
                JOIN {$p}resources r ON r.id=v.resource_id
                WHERE r.portable_id='{$uuid}' AND r.type='{$node->type}' AND v.revision_no={$number}
                AND v.digest='{$node->digest}' AND v.status='{$historical}'");
            $row = $db->fetch_array($query);
            return $row ? (int)$row['id'] : null;
        }
        $content = self::fingerprint($node);
        $matchContent = isset($node->passport) ? " AND m.payload_digest='{$content}'" : '';
        $query = PortableGraph::query($db,"SELECT v.id,v.passport_json,m.revision_id AS mapped FROM {$p}resource_revisions v
            JOIN {$p}resources r ON r.id=v.resource_id
            LEFT JOIN {$p}package_resources m ON m.revision_id=v.id AND m.source_ref='{$node->ref}' AND m.source_digest='{$node->digest}'{$matchContent}
            WHERE r.type='{$node->type}' AND (m.revision_id IS NOT NULL OR
                (r.portable_id='{$uuid}' AND v.revision_no={$number} AND v.digest='{$node->digest}'))
            AND v.status IN ('available','validated') AND r.state NOT IN ('archived','quarantined')
            ORDER BY (m.revision_id IS NULL) DESC,v.id LIMIT 32");
        $catalog = new Catalog($db);
        while ($row=$db->fetch_array($query)) {
            if (isset($node->passport) && !$row['mapped']) {
                $stored = PortableGraph::passport(json_decode($row['passport_json'],false,64,JSON_THROW_ON_ERROR));
                $local = PortableGraph::references($stored,static function (mixed $id) use ($catalog): string {
                    if (!is_int($id) || $id < 1) throw new DomainException('atf.package_link');
                    $reference = $catalog->revision($id);
                    return $reference['portable_id'].'@'.$reference['revision_no'];
                });
                if ($node->type === 'background' && isset($local->legacyRecord->effects)) {
                    $local->legacyRecord = (object)['effects'=>$local->legacyRecord->effects];
                }
                if (Compiler::canonicalJson($local) !== Compiler::canonicalJson($node->passport)) continue;
            }
            if ($catalog->eligible((int)$row['id'],true)) return (int)$row['id'];
        }
        return null;
    }

    private static function fingerprint(object $node): string
    {
        return hash('sha256',Compiler::canonicalJson($node->passport ?? null));
    }

    private static function target(object $db,object $node): ?array
    {
        [$uuid] = explode('@',$node->ref,2);
        $p = TABLE_PREFIX.'af_atf_';
        $query = PortableGraph::query($db,"SELECT r.id,r.origin,r.owner,r.state,r.type,r.slug,
            COALESCE(MAX(v.revision_no),0) AS version,COUNT(m.revision_id) AS imports FROM {$p}resources r
            LEFT JOIN {$p}resource_revisions v ON v.resource_id=r.id
            LEFT JOIN {$p}package_resources m ON m.revision_id=v.id AND m.source_ref LIKE '{$uuid}@%'
            WHERE r.portable_id='{$uuid}' GROUP BY r.id,r.origin,r.owner,r.state,r.type,r.slug");
        return $db->fetch_array($query) ?: null;
    }

    private static function binary(array $files,mixed $digest,array &$used): string
    {
        if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new DomainException('atf.package_integrity');
        $key = 'blobs/'.$digest.'.bin';
        if (!isset($files[$key])) throw new DomainException('atf.package_dependency');
        $used[$key] = true;
        return $files[$key];
    }

    private static function media(object $passport,array $files,array &$used,int $pixels, float $deadline): void
    {
        $facts = $passport->media ?? null;
        if (!$facts instanceof \stdClass || !in_array($facts->mime ?? '', ['image/svg+xml','image/png','image/webp'],true)) {
            throw new DomainException('atf.unverified_derivative');
        }
        $derivative = self::binary($files,$facts->sha256 ?? null,$used);
        $original = self::binary($files,$facts->source ?? null,$used);
        if (strlen($derivative) !== ($facts->bytes ?? null)) throw new DomainException('atf.derivative_size');
        if ($facts->mime === 'image/svg+xml') {
            require_once dirname(__DIR__).'/Assets/SvgInspector.php';
            $policy = $facts->policy ?? '';
            if (!in_array($policy, ['atf-local-svg-v5', 'atf-local-svg-v6', \ATF\Assets\Media::SVG_POLICY], true)) {
                throw new DomainException('atf.svg_policy');
            }
            $removed = $detail = [];
            $stage = '';
            $clean = \ATF\Assets\SvgInspector::derivative($original, $facts->source, $removed, $detail, $deadline, $stage);
            if ($policy === 'atf-local-svg-v5' && isset($removed['doctype'])) throw new DomainException('atf.svg_policy');
            if ($clean['markup'] !== $derivative) throw new DomainException('atf.svg_policy');
            unset($clean['markup']);
            $reported = $facts->geometry ?? null;
            $viewBox = $reported->viewBox ?? null;
            if (!$reported instanceof \stdClass || !is_array($viewBox) || count($viewBox) !== 4
                || array_filter($viewBox, static fn(mixed $coordinate): bool => !is_float($coordinate) && !is_int($coordinate))) {
                throw new DomainException('atf.svg_policy');
            }
            // The media record can round-trip whole coordinates as JSON integers.
            $reported = clone $reported;
            $reported->viewBox = array_map('floatval', $viewBox);
            if (Compiler::canonicalJson($clean) !== Compiler::canonicalJson($reported)) {
                throw new DomainException('atf.svg_policy');
            }
        } else {
            foreach ([$original,$derivative] as $bytes) {
                $image = @getimagesizefromstring($bytes);
                if (!$image || !in_array($image['mime'],['image/png','image/webp','image/jpeg','image/avif'],true)
                    || $image[0] < 1 || $image[1] < 1 || $image[0] > intdiv($pixels,$image[1])) {
                    throw new DomainException('atf.derivative_dimensions');
                }
            }
            if ($image['mime'] !== $facts->mime || $image[0] !== ($facts->width ?? null)
                || $image[1] !== ($facts->height ?? null)) throw new DomainException('atf.derivative_dimensions');
        }
    }

    public static function plan(object $db,array $manifest,object $payload,array $files,float $deadline): array
    {
        self::type($manifest,$payload);
        PortableGraph::dataPolicy($payload);
        $queue = new \ATF\Infrastructure\Operations($db);
        $used = $resources = $required = $families = $headers = $fonts = $forumSources = [];
        foreach ($payload->roots as $root) {
            if (!PortableGraph::reference($root) || !isset($payload->resources->$root)) throw new DomainException('atf.package_link');
            $required[$root] = true;
        }
        $require = static function (mixed $ref) use ($payload,&$required): string {
            if (!PortableGraph::reference($ref) || !isset($payload->resources->$ref)) throw new DomainException('atf.package_link');
            $required[$ref] = true;
            return $ref;
        };
        foreach ($payload->resources as $ref=>$node) {
            if (microtime(true) >= $deadline || !$node instanceof \stdClass || $ref !== ($node->ref ?? null)
                || !is_array($node->edges ?? null) || count($node->edges) > 220
                || !is_string($node->slug ?? null) || !preg_match('/^[a-z][a-z0-9._-]{0,95}$/D',$node->slug)
                || !is_string($node->owner ?? null) || !is_string($node->origin ?? null)) throw new DomainException('atf.package_graph');
            $historical = $node->historicalStatus ?? null;
            if ($historical !== null && ($manifest['type'] !== 'backup'
                || !in_array($historical,['archived','quarantined','deprecated'],true)
                || ($historical === 'quarantined' && (isset($node->passport->media) || isset($node->passport->code))))) {
                throw new DomainException('atf.package_payload');
            }
            $installed = self::installed($db,$node);
            foreach ($node->edges as $edge) {
                if (!PortableGraph::reference($edge->ref ?? null) || !isset($payload->resources->{$edge->ref})
                    || !is_bool($edge->required ?? null) || !is_string($edge->role ?? null)
                    || !preg_match('/^[a-z][a-z0-9._-]{0,95}$/D',$edge->role)) throw new DomainException('atf.package_link');
                if ($edge->required) $required[$edge->ref] = true;
            }
            if (isset($node->passport)) {
                if (!$node->passport instanceof \stdClass) throw new DomainException('atf.package_provider');
                if ($node->owner !== 'adaptivethemeframework' && $historical === null) PortableProvider::import($node);
                if ($node->type === 'header' && is_string($node->passport->afnRevision ?? null)) {
                    $headers[$node->passport->afnRevision] = true;
                }
                if (($historical === null || isset($node->passport->code)) && in_array($node->type,['css','javascript'],true)) {
                    $bytes = self::binary($files,$node->passport->code->sha256 ?? null,$used);
                    $allowed = $node->type === 'css' ? $manifest['capabilities']['customCss'] : $manifest['capabilities']['privateScripts'];
                    if (!$allowed || !PortableGraph::redistributable($node->passport->license ?? null)
                        || strlen($bytes) !== ($node->passport->code->bytes ?? null) || strlen($bytes) > 32768
                        || !preg_match('//u',$bytes) || str_contains($bytes,"\0")) throw new DomainException('atf.package_extension');
                    if ($node->type === 'css') {
                        require_once dirname(__DIR__).'/Expert/CssModules.php';
                        \ATF\Expert\CssModules::compile([(object)['id'=>'catalog','source'=>$bytes]],'import',
                            \ATF\Components\VisualContract::catalog());
                    }
                }
                if (Compiler::canonicalJson(PortableGraph::passport($node->passport)) !== Compiler::canonicalJson($node->passport)
                    || (($node->type === 'header' || $node->type === 'template') && isset($node->passport->legacyRecord))) {
                    throw new DomainException('atf.package_payload');
                }
                if (in_array($node->type,Catalog::MEDIA_TYPES,true) && !PortableGraph::redistributable($node->passport->license ?? null)) {
                    throw new DomainException('atf.package_license');
                }
                PortableGraph::references($node->passport,$require);
                if ($node->type === 'typography') self::font($node->passport->font,$files,$used,$fonts);
                if (in_array($node->type,Catalog::MEDIA_TYPES,true)) {
                    if ($historical === null || isset($node->passport->media)) self::media($node->passport,$files,$used,$queue->limit('pixels'),$deadline);
                } elseif (isset($node->passport->media)) throw new DomainException('atf.media_type');
            }
            $existing = self::target($db,$node);
            $resources[$ref] = ['name'=>$node->passport->name ?? $node->slug,'license'=>$node->passport->license ?? '',
                'type'=>$node->type,'installed'=>$installed,'bundled'=>isset($node->passport),'target'=>$existing];
        }
        $seen = [];
        foreach ($payload->resources as $ref=>$node) self::order($ref,$payload->resources,$seen);
        $contract = \ATF\Components\VisualContract::catalog();
        $parentNodes = $parentAliases = [];
        foreach ($payload->families as $ref=>$entry) {
            if (microtime(true) >= $deadline || !PortableGraph::reference($ref) || ($entry->ref ?? null) !== $ref
                || !(($entry->config ?? null) instanceof \stdClass) || !in_array($entry->state ?? '',['draft','snapshot'],true)) {
                throw new DomainException('atf.package_payload');
            }
            [$uuid,$number] = explode('@',$ref,2);
            $config = $entry->config;
            $forumRules = (array)($config->defaults->forumVisual ?? []);
            if (count($forumRules) > 200) throw new DomainException('atf.package_size');
            if ($forumRules && $manifest['type'] !== 'backup') {
                require_once dirname(__DIR__).'/Families/VisualPolicy.php';
                $labels = (array)($entry->forumLabels ?? []);
                if (array_diff_key($labels,$forumRules) || array_diff_key($forumRules,$labels)) {
                    throw new DomainException('atf.package_payload');
                }
                foreach ($labels as $key=>$label) {
                    if (!\ATF\Families\VisualPolicy::forumKey($key) || !is_string($label) || $label === ''
                        || mb_strlen($label) > 512 || preg_match('/[[:cntrl:]]/u',$label)) throw new DomainException('atf.package_payload');
                    if (isset($forumSources[$key]) && $forumSources[$key] !== $label) throw new DomainException('atf.package_conflict');
                    $forumSources[$key] = $label;
                }
                if (count($forumSources) > 200) throw new DomainException('atf.package_size');
            }
            if (($config->portableId ?? '') !== $uuid || !is_string($config->id ?? null)) throw new DomainException('atf.invalid_identity');
            \ATF\Families\Family::restore(1,(int)$number,1,false,Compiler::canonicalJson($config));
            $alias = $config->id.'@'.$number;
            if (isset($parentAliases[$alias])) throw new DomainException('atf.package_conflict');
            $parentAliases[$alias] = $ref;
            $parentNodes[$ref] = (object)['edges'=>[]];
            PortableGraph::references($config,$require);
            foreach ((array)($config->defaults->headerVisual ?? []) as $rule) {
                if (is_string($rule->revision ?? null)) $headers[$rule->revision] = true;
            }
            foreach ((array)($config->defaults->fonts ?? []) as $font) self::font($font,$files,$used,$fonts);
            require_once dirname(__DIR__).'/Expert/CssModules.php';
            if (!is_array($config->extensions->css ?? null) || !is_array($config->extensions->javascript ?? null)
                || ($config->extensions->css && !$manifest['capabilities']['customCss'])
                || ($config->extensions->javascript && !$manifest['capabilities']['privateScripts'])) {
                throw new DomainException('atf.invalid_extensions');
            }
            \ATF\Expert\CssModules::compile($config->extensions->css,$config->id,$contract);
            foreach ($config->extensions->javascript as $script) {
                $source = self::binary($files,$script->digest ?? null,$used);
                if (!is_string($script->id ?? null) || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$script->id)
                    || strlen($source) > 32768 || !preg_match('//u',$source) || str_contains($source,"\0")) {
                    throw new DomainException('atf.script_module');
                }
            }
            $families[$ref] = ['name'=>$config->name ?? '', 'slug'=>$config->id,'state'=>$entry->state];
        }
        foreach ($payload->families as $ref=>$entry) {
            $parent = $entry->config->extends;
            if ($parent !== null) {
                $target = $parentAliases[$parent->family.'@'.$parent->revision] ?? null;
                if (!$target || $payload->families->$target->state === 'draft') throw new DomainException('atf.invalid_parent');
                $parentNodes[$ref]->edges[] = (object)['ref'=>$target];
            }
        }
        $visited = [];
        foreach ($parentNodes as $ref=>$_) self::order($ref,(object)$parentNodes,$visited);
        foreach ($payload->matrix as $graph) {
            if (!$graph instanceof \stdClass) throw new DomainException('atf.package_payload');
            foreach ($graph as $ref=>$review) {
                $require($ref);
                $order = $review->order ?? 1000;
                if (!is_bool($review->technical ?? null) || !is_bool($review->enabled ?? null)
                    || !is_int($order) || $order < 0 || $order > 4294967295
                    || !in_array($review->artistic ?? null,['unreviewed','compatible','incompatible'],true)) {
                    throw new DomainException('atf.package_payload');
                }
            }
        }
        if (array_diff_key($files,$used)) throw new DomainException('atf.package_integrity');
        $missing = array_keys($fonts);
        foreach ($resources as $ref=>$item) {
            if (!$item['bundled'] && !$item['installed']) {
                if (isset($required[$ref])) $missing[] = $ref;
                $resources[$ref]['optionalMissing'] = !isset($required[$ref]);
            }
        }
        $addons = ['required'=>[],'optional'=>[]];
        foreach ($addons as $scope=>$_) {
            $keys = $manifest['requirements'][$scope.'Addons'] ?? [];
            if (!is_array($keys) || !array_is_list($keys) || count($keys)>24) throw new DomainException('atf.package_metadata');
            foreach ($keys as $key) {
                if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$key)) throw new DomainException('atf.package_metadata');
                if (!af_is_addon_enabled($key)) $addons[$scope][] = $key;
            }
        }
        $afn = ['source'=>array_keys($headers),'target'=>null];
        if ($headers) {
            require_once dirname(__DIR__).'/Assets/HeaderAppearance.php';
            $published = \ATF\Assets\HeaderAppearance::published();
            if (($published['source'] ?? '') === 'current') $afn['target'] = $published['revision'] ?? null;
        }
        $backup = isset($payload->backupSettings) ? [
            'libraries'=>array_keys((array)$payload->backupSettings->libraries),
            'imports'=>count($payload->backupSettings->imports),
        ] : [];
        $report = compact('resources','families','missing','addons','required','afn','backup');
        if ($forumSources) {
            $report['forums'] = ['source'=>$forumSources,'destination'=>
                array_map(static fn($row)=>$row['path'],\ATF\Families\VisualPolicy::forumTargets())];
        }
        return $report;
    }

    private static function font(object $font,array $files,array &$used,array &$missing): void
    {
        if (($font->provider ?? null) !== 'advancededitor' || !is_string($font->id ?? null)
            || !is_string($font->sha256 ?? null)) throw new DomainException('atf.package_dependency');
        if (isset($font->portableFont)) {
            PortableFonts::validate($font,self::binary($files,$font->sha256,$used));
            return;
        }
        try {
            \ATF\Assets\EditorFonts::reference($font->id,$font->sha256);
        } catch (DomainException $error) {
            $missing[$font->id] = true;
        }
    }

    private static function order(string $ref,object $nodes,array &$seen): void
    {
        if (($seen[$ref] ?? null) === false) throw new DomainException('atf.package_graph');
        if (($seen[$ref] ?? null) === true) return;
        $seen[$ref] = false;
        foreach ($nodes->$ref->edges as $edge) self::order($edge->ref,$nodes,$seen);
        unset($seen[$ref]);
        $seen[$ref] = true;
    }

    public static function apply(object $db,Storage $storage,array $manifest,object $payload,array $files,array $request,
        int $actor,int $operation,string $archive,float $deadline): void
    {
        \AF_LocalFonts::locked($db,static function () use ($db,$storage,$manifest,$payload,$files,$request,$actor,$operation,$archive,$deadline): void {
            self::applyTransaction($db,$storage,$manifest,$payload,$files,$request,$actor,$operation,$archive,$deadline);
        });
    }

    private static function applyTransaction(object $db,Storage $storage,array $manifest,object $payload,array $files,array $request,
        int $actor,int $operation,string $archive,float $deadline): void
    {
        $query = static fn(string $sql): mixed => PortableGraph::query($db,$sql);
        $p = TABLE_PREFIX.'af_atf_';
        $createdFonts = [];
        $committing = false;
        $query('START TRANSACTION');
        try {
            $plan = self::plan($db,$manifest,$payload,$files,$deadline);
            if ($plan['missing'] || $plan['addons']['required'] || !hash_equals($request['planHash'],hash('sha256',Compiler::canonicalJson($plan)))) {
                throw new DomainException('atf.package_plan_changed');
            }
            self::mapForums($payload,$plan['forums'] ?? [],$request['forumMap'] ?? []);
            if (!in_array($request['strategy'],['reuse','copy','revision'],true)) throw new DomainException('atf.package_conflict');
            $resourceChoices = $request['resourceChoices'] ?? [];
            foreach ($resourceChoices as $uuid=>$choice) {
                if (!isset($plan['resources'][$uuid]) || !in_array($choice,['','reuse','copy','revision'],true)) {
                    throw new DomainException('atf.package_conflict');
                }
            }
            $request['inactiveProviders'] = $plan['addons']['optional'];
            $afn = $request['afnRevision'] ?? '';
            if ($afn !== '' && $afn !== $plan['afn']['target']) throw new DomainException('atf.package_plan_changed');
            $mergeRefs = [];
            if (!empty($request['updateOf'])) {
                require_once __DIR__.'/PackageMerge.php';
                $merged = PackageMerge::prepare($db,$storage,new \ATF\Infrastructure\Operations($db),$manifest,$payload,
                    $request,$actor,$deadline,true);
                $mergeRefs = $merged['localRefs'];
                $request['localParents'] = $merged['localParents'];
                $files += $merged['previousFiles'];
            }
            $locked = array_values(array_filter(array_column($plan['resources'],'installed')));
            if ($locked) {
                $selected = implode(',',array_map('intval',$locked));
                $query("SELECT v.id FROM {$p}resource_revisions v JOIN {$p}resources r ON r.id=v.resource_id
                    WHERE v.id IN ({$selected}) FOR UPDATE");
                foreach ($plan['resources'] as $ref=>$item) {
                    if ($item['installed'] && self::installed($db,$payload->resources->$ref) !== $item['installed']) {
                        throw new DomainException('atf.package_plan_changed');
                    }
                }
            }
            $map = $identities = $order = [];
            foreach ($payload->resources as $ref=>$node) self::order($ref,$payload->resources,$order);
            foreach ($files as $name=>$bytes) {
                if (microtime(true) >= $deadline) throw new DomainException('atf.package_size');
                PackageJobs::archive($storage,$bytes,4194304);
            }
            $catalog = new Catalog($db);
            $translate = static function (mixed $ref) use (&$map): int {
                if (!is_string($ref) || !isset($map[$ref])) throw new DomainException('atf.package_link');
                return $map[$ref];
            };
            foreach ($order as $ref=>$_) {
                if (microtime(true) >= $deadline) throw new DomainException('atf.package_size');
                $node = $payload->resources->$ref;
                $item = $plan['resources'][$ref];
                [$uuid] = explode('@',$ref,2);
                $strategy = ($resourceChoices[$ref] ?? '') ?: $request['strategy'];
                $historical = $node->historicalStatus ?? null;
                if ($historical !== null && $item['target'] && !$item['installed']) $strategy = 'copy';
                $rebind = $afn !== '' && $node->type === 'header' && $item['bundled'] && ($node->passport->afnRevision ?? '') !== $afn;
                if ($rebind) $strategy = 'copy';
                if ($item['installed'] && ($strategy !== 'copy' || !$item['bundled'])) {
                    $map[$ref] = $item['installed'];
                    continue;
                }
                if (!$item['bundled']) {
                    if (!empty($item['optionalMissing'])) continue;
                    throw new DomainException('atf.package_link');
                }
                $existing = $item['target'];
                $identity = $uuid.'@'.$strategy;
                if (!isset($identities[$identity])) {
                    $portableId = $uuid;
                    $version = 0;
                    if ($existing && $strategy === 'revision' && (int)$existing['imports'] > 0
                        && $existing['origin'] === 'custom' && $existing['owner'] === $node->owner
                        && $existing['type'] === $node->type && !in_array($existing['state'],['archived','quarantined'],true)) {
                        $resource = (int)$existing['id'];
                        $version = (int)$existing['version'];
                    } else {
                        if ($existing && $strategy !== 'copy') throw new DomainException('atf.package_conflict');
                        if ($strategy === 'copy') $portableId = PortableGraph::uuid();
                        $slug = substr($node->slug,0,62).'-'.str_replace('-','',$portableId);
                        $resource = $catalog->create($portableId,$slug,$node->type,$node->owner);
                    }
                    $identities[$identity] = [$resource,$version];
                }
                [$resource,$version] = $identities[$identity];
                $passport = json_decode(Compiler::canonicalJson(PortableGraph::references($node->passport,$translate)),true,64,JSON_THROW_ON_ERROR);
                if ($rebind) $passport['afnRevision'] = $afn;
                if ($node->type === 'typography' && $historical === null) $passport['font'] = (array)PortableFonts::localize($db,$node->passport->font,$files,$createdFonts);
                $passport['dependencies'] = [];
                foreach ($node->edges as $edge) {
                    if (!isset($map[$edge->ref]) && !$edge->required) continue;
                    $passport['dependencies'][] = ['revisionId'=>$translate($edge->ref),'role'=>$edge->role,'required'=>$edge->required];
                }
                $revision = $catalog->appendPortable($resource,$version,$passport,$node->type,$historical);
                $map[$ref] = $revision;
                $identities[$identity][1]++;
                $content = self::fingerprint($node);
                $query("INSERT INTO {$p}package_resources (source_ref,source_digest,payload_digest,operation_id,revision_id)
                    VALUES ('{$ref}','{$node->digest}','{$content}',{$operation},{$revision})");
            }
            foreach ($map as $ref=>$revision) {
                if (isset($payload->resources->$ref->historicalStatus)) $catalog->pinHistorical('backup',$operation,$revision);
                else $catalog->pin($manifest['type'] === 'backup' ? 'backup' : 'package',$operation,$revision,'portable',true);
            }
            foreach ($payload->families as $entry) {
                foreach ((array)($entry->config->defaults->fonts ?? []) as $role=>$font) {
                    $entry->config->defaults->fonts->$role = PortableFonts::localize($db,$font,$files,$createdFonts);
                }
            }
            $installed = (new FamilyStore($db))->installPortable($payload,$map + $mergeRefs,$request,$actor,$operation,$manifest,$deadline);
            self::collections($catalog,$payload,$map);
            PackageJobs::result($db,$operation,$archive,$installed + ['manifest'=>$manifest,'resources'=>$map,
                'updatedFrom'=>(int)($request['updateOf'] ?? 0),'backupSettings'=>$payload->backupSettings ?? null]);
            $committing = true;
            $query('COMMIT');
        } catch (\Throwable $error) {
            $rolledBack = $db->write_query('ROLLBACK',true);
            if ($rolledBack && !$committing) {
                foreach ($createdFonts as $name=>$digest) {
                    $path = \AF_LocalFonts::directory().$name;
                    if (is_link($path) || !is_file($path) || hash_file('sha256',$path) !== $digest) continue;
                    try {
                        \AF_LocalFonts::remove($db,$name);
                    } catch (\Throwable $cleanupError) {
                        // Fail closed when the owner cannot confirm that the new face is unreferenced.
                        error_log('[ATF] Package operation '.$operation.' font cleanup: '.$cleanupError::class);
                    }
                }
            }
            throw $error;
        }
    }

    public static function mapForums(object $payload,array $plan,array $mapping): void
    {
        $sources = $plan['source'] ?? [];
        $targets = $plan['destination'] ?? [];
        if (!$sources && !$mapping) return;
        if (array_diff_key($sources,$mapping) || array_diff_key($mapping,$sources)) {
            throw new DomainException('atf.package_forum_mapping');
        }
        $used = [];
        foreach ($mapping as $source=>$target) {
            if ($target === 'skip') continue;
            if (!is_string($target) || !isset($targets[$target]) || isset($used[$target])
                || strstr($target,':',true) !== strstr($source,':',true)) {
                throw new DomainException('atf.package_forum_mapping');
            }
            $used[$target] = true;
        }
        foreach ($payload->families as $entry) {
            if (!isset($entry->config->defaults->forumVisual)) continue;
            $rules = new \stdClass();
            foreach ($entry->config->defaults->forumVisual as $key=>$rule) {
                if (($mapping[$key] ?? 'skip') !== 'skip') $rules->{$mapping[$key]} = $rule;
            }
            $entry->config->defaults->forumVisual = $rules;
            unset($entry->forumLabels);
        }
    }

    private static function collections(Catalog $catalog,object $payload,array $map): void
    {
        $resources = [];
        foreach ($map as $ref=>$revision) {
            [$uuid] = explode('@',$ref,2);
            $resources[$uuid] = (int)$catalog->revision($revision)['resource_id'];
        }
        foreach ($payload->collections as $group) {
            if (!is_string($group->name ?? null) || !is_array($group->members ?? null)) throw new DomainException('atf.package_payload');
            $id = $catalog->collection(PortableGraph::uuid(),$group->name);
            foreach (array_unique($group->members) as $member) {
                if (!is_string($member) || !isset($resources[$member])) throw new DomainException('atf.package_link');
                $catalog->collect($id,$resources[$member]);
            }
        }
    }
}
