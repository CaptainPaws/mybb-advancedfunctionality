<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Assets\Catalog;
use ATF\Assets\Compatibility;
use ATF\Families\Family;
use ATF\Families\Inheritance;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/Environment.php';
require_once __DIR__.'/Compiler.php';
require_once __DIR__.'/ArtifactVerifier.php';
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Assets/Compatibility.php';
require_once dirname(__DIR__).'/Infrastructure/Operations.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class BuildJob
{
    public function __construct(private readonly object $db) {}

    private function query(string $sql): mixed
    {
        $result = $this->db->write_query($sql, true);
        if (!$result) throw new RuntimeException('atf.build_database');
        return $result;
    }

    private function family(string $condition): array
    {
        $p = TABLE_PREFIX;
        $row = $this->db->fetch_array($this->query("SELECT r.id,r.family_id,r.revision_no,r.edit_version,r.config_json
            FROM {$p}af_atf_family_revisions r JOIN {$p}af_atf_families f ON f.id=r.family_id
            WHERE r.state IN ('snapshot','active','historical') AND ({$condition}) LIMIT 1"));
        if (!$row) throw new DomainException('atf.build_snapshot');
        return [Family::restore((int)$row['family_id'], (int)$row['revision_no'],
            (int)$row['edit_version'], false, $row['config_json']), (int)$row['id']];
    }

    /** Explicit references are revision IDs, never mutable slugs or filesystem paths. */
    private static function resourceRoots(mixed $value, array &$roots): void
    {
        if (!is_array($value) && !is_object($value)) return;
        foreach ($value as $key => $child) {
            if ($key === 'resourceRevisionId') {
                if (!is_int($child) || $child < 1) throw new DomainException('atf.build_resource_reference');
                $roots[$child] = $child;
                if (count($roots) > 256) throw new DomainException('atf.build_resource_limit');
            } else {
                self::resourceRoots($child, $roots);
            }
        }
    }

    private function resources(\stdClass $config, int $familyId, bool $previewOnly = false, bool $packaged = false): array
    {
        $catalog = new Catalog($this->db);
        $compatibility = new Compatibility($catalog);
        $matrix = $compatibility->matrix($familyId, true);
        $defaults = $previewOnly ? [] : Compatibility::resolve($familyId, $matrix, (array)$config->defaults, [], false, $packaged)['effective'];
        // Prefer the exact default over a newer revision of that same logical resource.
        $choices = [];
        foreach ($matrix as $revision=>$entry) {
            if ($previewOnly || !$entry['selectable'] || !in_array($entry['role'], Compatibility::ROLES, true)) continue;
            $uuid = $entry['portableId'];
            if (!isset($choices[$uuid]) || $choices[$uuid] !== ($defaults[$entry['role']] ?? null)) $choices[$uuid] = $revision;
        }
        if (count($choices) > 256) throw new DomainException('atf.build_resource_limit');
        $roots = [];
        $selection = [];
        foreach ($choices as $id) {
            $roots[$id] = $id;
            $selection[$id] = array_diff_key($matrix[$id], array_flip(
                ['reason','recommendedPalette','resourceId','accent','editVersion','enabled']));
        }
        $explicit = [];
        self::resourceRoots($config, $explicit);
        foreach ($explicit as $id) {
            if (empty($matrix[$id]['selectable'])) throw new DomainException('atf.build_missing_resource');
            $roots[$id] = $id;
        }
        $choiceOnly = array_diff_key($selection,$explicit);
        if (!$roots) return [$defaults,[],[],[]];
        $ids = implode(',', $roots);
        $p = TABLE_PREFIX;
        $result = $this->query("WITH RECURSIVE graph(id) AS (
            SELECT id FROM {$p}af_atf_resource_revisions WHERE id IN ({$ids})
            UNION DISTINCT SELECT d.target_revision_id FROM graph
            JOIN {$p}af_atf_resource_dependencies d ON d.resource_revision_id=graph.id
        ) SELECT g.id,v.digest,v.blob_hash,v.passport_json,v.status,r.type,r.state,r.portable_id,
            b.status AS blob_status,b.bytes AS blob_bytes,b.mime AS blob_mime
            FROM graph g LEFT JOIN {$p}af_atf_resource_revisions v ON v.id=g.id
            LEFT JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_asset_blobs b ON b.sha256=v.blob_hash ORDER BY g.id LIMIT 1025");
        $resources = $palette = [];
        while ($row = $this->db->fetch_array($result)) {
            if (count($resources) >= 1024 || !in_array($row['status'], ['validated','available'], true)
                || $row['state'] === null || in_array($row['state'], ['archived','quarantined'], true)
                || ($row['blob_hash'] !== null && $row['blob_status'] !== 'validated')) {
                throw new DomainException('atf.build_dependency');
            }
            $revision = (int)$row['id'];
            $resources[$revision] = ['role' => $row['type'], 'digest' => $row['digest'], 'blob' => $row['blob_hash']];
            $resources[$revision]['portableId'] = $row['portable_id'];
            if ($row['blob_hash'] !== null) {
                $passport = json_decode($row['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                $media = $passport['media'] ?? [];
                if (($media['sha256'] ?? null) !== $row['blob_hash'] || ($media['mime'] ?? null) !== $row['blob_mime']
                    || ($media['bytes'] ?? null) !== (int)$row['blob_bytes']) {
                    throw new DomainException('atf.build_media_metadata');
                }
                $resources[$revision]['media'] = $media;
                if (isset($passport['decoration'])) $resources[$revision]['decoration'] = $passport['decoration'];
            }
            if (isset($explicit[$revision]) && !array_key_exists($row['type'], $defaults)) {
                $passport = json_decode($row['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                $resources[$revision]['definition'] = array_intersect_key($passport,
                    array_flip(['value','visual','font','material','effect','template']));
            }
            if (isset($selection[$revision]) && $row['type'] === 'background') {
                $effects = $passport['legacyRecord']['effects'] ?? [];
                $resources[$revision]['effects'] = af_atf_background_effects($effects, true)
                    ?? throw new DomainException('atf.background_effects');
            }
            if (isset($selection[$revision]) && $row['type'] === 'palette') {
                $passport = json_decode($row['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                $colors = Compatibility::palette($passport['colors'], $passport['overrides'] ?? [], $familyId);
                $colors = Compatibility::palette($colors, [$familyId=>$selection[$revision]['palettePatch']], $familyId);
                $resources[$revision]['colors'] = $colors;
                if (isset($passport['legacyRecord'])) {
                    $theme = af_atf_preset_theme($passport['legacyRecord'], true);
                    $resources[$revision]['legacyAppearance'] = $theme['tokens'];
                }
                if ($revision === ($defaults['palette'] ?? null)) $palette = $colors;
            }
            if (isset($selection[$revision]) && $row['type'] === 'header') {
                $passport = json_decode($row['passport_json'], true, 64, JSON_THROW_ON_ERROR);
                $resources[$revision]['appearance'] = \ATF\Assets\HeaderAppearance::project(
                    $published ??= \ATF\Assets\HeaderAppearance::published(), $passport['afnRevision'] ?? '', $config->id);
                if (!empty($passport['design'])) {
                    $resources[$revision]['appearance']['design'] = \ATF\Assets\HeaderAppearance::design($passport['design']);
                }
            }
        }
        if (array_diff_key($roots, $resources)) throw new DomainException('atf.build_missing_resource');
        $nodes = implode(',', array_keys($resources));
        $edges = $this->query("SELECT resource_revision_id,target_revision_id,role,required
            FROM {$p}af_atf_resource_dependencies WHERE resource_revision_id IN ({$nodes})
            ORDER BY resource_revision_id,target_revision_id,role LIMIT 8193");
        $count = 0;
        while ($edge = $this->db->fetch_array($edges)) {
            if (++$count > 8192) throw new DomainException('atf.build_edge_budget');
            unset($choiceOnly[(int)$edge['target_revision_id']]);
            $resources[(int)$edge['resource_revision_id']]['dependencies'][] = [
                'target' => (int)$edge['target_revision_id'], 'role' => $edge['role'],
                'required' => (bool)$edge['required'],
            ];
        }
        foreach ($choiceOnly as $revision=>$_) $selection[$revision]['choiceOnly'] = true;
        return [$defaults, $resources, $palette, $selection];
    }

    private function inputs(int $id): array
    {
        [$family] = $this->family("r.id={$id}");
        $lookup = function (string $slug, int $revision): Family {
            $key = $this->db->escape_string($slug);
            return $this->family("f.slug='{$key}' AND r.revision_no={$revision}")[0];
        };
        return $this->inputsFor($family,$lookup);
    }

    public function validateDraft(Family $family, callable $lookup, bool $includeReadiness = false): array
    {
        if (!$family->draft) throw new DomainException('atf.immutable_or_stale');
        $inputs = $this->inputsFor($family,$lookup);
        $lineage = $family->lineage($lookup);
        $config = Inheritance::flatten($lineage);
        $catalog = $inputs[5]['components'];
        (new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core()))->resolve($lineage,['palette'=>$inputs[4]]);
        require_once dirname(__DIR__).'/Components/Layout.php';
        require_once dirname(__DIR__).'/Expert/CssModules.php';
        \ATF\Expert\CssModules::compile($config->extensions->css,$config->id,$catalog);
        foreach ($config->components as $component) {
            if (!$component instanceof \stdClass || array_diff(array_keys((array)$component), ['layout','visual'])) {
                throw new DomainException('atf.layout_rule');
            }
        }
        \ATF\Components\Layout::styles($config,$catalog);
        foreach ($config->templates as $id=>$entry) {
            $keys = array_keys((array)$entry);
            sort($keys);
            if (($entry->version ?? null) !== 1 || !is_array($entry->slots ?? null)
                || ($keys !== ['slots','version'] && $keys !== ['decoration','slots','version'])) {
                throw new DomainException('atf.template_schema');
            }
            \ATF\Components\Layout::slots($id,$entry->slots,$catalog);
            if (isset($entry->decoration)) {
                require_once dirname(__DIR__).'/Components/DecorMarkup.php';
                if (\ATF\Components\DecorMarkup::validate($id,$entry->decoration,$catalog) !== $entry->slots) {
                    throw new DomainException('atf.decor_order');
                }
            }
        }
        require_once dirname(__DIR__).'/Components/Recipe.php';
        $resources = $inputs[3];
        foreach ($config->materials as $name=>$material) {
            $effect = $config->animations->$name ?? null;
            if (!$material instanceof \stdClass || !$effect instanceof \stdClass) throw new DomainException('atf.recipe');
            \ATF\Components\Recipe::validate($name,$material,$effect);
            foreach (['color','texture'] as $role) {
                if (!property_exists($material,$role)) continue;
                $id = $material->$role->resourceRevisionId ?? null;
                if (!is_int($id) || ($resources[$id]['role'] ?? null) !== $role) {
                    throw new DomainException('atf.build_missing_resource');
                }
                if ($role === 'color' && (!isset($material->$role->value)
                    || $material->$role->value !== ($resources[$id]['definition']['value'] ?? null))) {
                    throw new DomainException('atf.invalid_palette');
                }
                if ($role === 'texture' && !in_array($resources[$id]['media']['mime'] ?? null,
                    ['image/png','image/jpeg','image/webp','image/avif'],true)) {
                    throw new DomainException('atf.build_media_metadata');
                }
            }
            if (isset($material->resourceRevisionId)
                && !in_array($resources[$material->resourceRevisionId]['role'] ?? null,['material','recipe','frame'],true)) {
                throw new DomainException('atf.build_missing_resource');
            }
            if (isset($effect->resourceRevisionId) && !in_array($resources[$effect->resourceRevisionId]['role'] ?? null,['recipe','frame'],true)) {
                throw new DomainException('atf.build_missing_resource');
            }
        }
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        foreach (\ATF\Families\VisualPolicy::animationResources($config) as $revision) {
            if (!in_array($resources[$revision]['role'] ?? '',['animation','effect'],true)) {
                throw new DomainException('atf.build_missing_resource');
            }
        }
        foreach ($config->animations as $name=>$effect) {
            if ($name !== 'atf.managed' && !isset($config->materials->$name)) throw new DomainException('atf.effect_missing');
        }
        $explicit = [];
        self::resourceRoots($config,$explicit);
        if ($includeReadiness) return ['publishable'=>empty($inputs[5]['previewOnly'])];
        return $explicit;
    }

    private function inputsFor(Family $family, callable $lookup): array
    {
        $lineage = $family->lineage($lookup);
        $config = Inheritance::flatten($lineage);
        $roles = array_intersect_key((array)$config->defaults, array_flip(['palette','background','header']));
        require_once dirname(__DIR__).'/Families/SystemProfile.php';
        $profile = \ATF\Families\SystemProfile::source($config,$lineage);
        $stock = $profile !== null;
        $preview = !$roles && !$stock;
        if ($family->revision === 1 && $family->config()->type === 'system') $preview = true;
        $explicit = [];
        if ($preview) self::resourceRoots($config,$explicit);
        if ($preview && !$explicit && !$roles) {
            $defaults = $resources = $palette = $selection = [];
        } else {
            [$defaults,$resources,$palette,$selection] = $this->resources($config,(int)$family->internalId,$preview && !$roles,$stock);
        }
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        $contracts = \ATF\Components\VisualContract::catalog();
        ksort($contracts, SORT_STRING);
        $definitions = ['components' => $contracts, 'policyVersion' => 2, 'selection' => $selection];
        if (Storage::usesDatabase()) $definitions['delivery'] = 'mybb';
        if ($preview) $definitions['previewOnly'] = true;
        if (!$preview && $config->extensions->javascript) {
            require_once dirname(__DIR__).'/Expert/ScriptModules.php';
            $storage = Storage::configured();
            foreach ($config->extensions->javascript as $module) {
                if (($module->page ?? 'all') === 'disabled') continue;
                $bytes = \ATF\Expert\ScriptModules::source($storage,$module);
                $definitions['scriptModules'][] = (array)$module + ['bytes'=>strlen($bytes)];
            }
        }
        if ($profile !== null) {
            $registry = af_atf_visual_family_registry();
            $source = $registry[$profile] ?? throw new DomainException('atf.seed_missing');
            $definitions['legacyVisualFamily'] = $profile;
            $definitions['stockPresentation'] = $stock;
            $definitions['systemFiles'] = isset($config->compatibility->legacyProfileDigest)
                ? \ATF\Families\SystemProfile::files($config->compatibility->legacyProfileDigest)
                : \ATF\Families\SystemProfile::packagedFiles($source,true);
            if ($preview && $roles) $definitions['previewWithDefaults'] = true;
        }
        if (isset($config->defaults->fonts)) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            if (!$config->defaults->fonts instanceof \stdClass) throw new DomainException('atf.font_map');
            $verified = [];
            foreach ($config->defaults->fonts as $role=>$font) {
                if (!in_array($role, ['body','heading','decorative','mono','game'], true)
                    || ($font->provider ?? null) !== 'advancededitor' || !is_string($font->id ?? null)
                    || !is_string($font->sha256 ?? null)) throw new DomainException('atf.build_font');
                $verified[$font->id] ??= \ATF\Assets\EditorFonts::reference($font->id, $font->sha256);
                if (!hash_equals($verified[$font->id]['sha256'], $font->sha256)) throw new DomainException('atf.font_changed');
                $definitions['fonts'][$role] = $verified[$font->id];
            }
        }
        foreach ((array)$config->components as $component => $override) {
            if (empty($contracts[$component]['active'])) {
                throw new DomainException('atf.build_component_unavailable');
            }
        }
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        $policies = \ATF\Families\VisualPolicy::validate($config,$contracts);
        if ($policies) {
            foreach (\ATF\Families\VisualPolicy::resources($config) as $revision) {
                if (empty($resources[$revision]['media'])) throw new DomainException('atf.build_missing_resource');
            }
            foreach ($policies['forum'] ?? [] as $rule) {
                $id = $rule->background->resourceRevisionId ?? null;
                if ($id && !in_array($resources[$id]['media']['mime'] ?? '',['image/png','image/webp'],true)) {
                    throw new DomainException('atf.invalid_background');
                }
            }
            if (isset($policies['header'])) {
                $policies['headerProjection'] = \ATF\Families\VisualPolicy::header($config,
                    \ATF\Assets\HeaderAppearance::published(),$config->id);
            }
            $definitions['visualPolicies'] = $policies;
        }
        foreach ($config->components as $id=>$component) {
            if (isset($component->visual)) $definitions['componentAppearance'][$id] = $component->visual;
        }
        require_once dirname(__DIR__).'/Frames/Renderer.php';
        foreach ((array)$config->frames as $role => $frame) {
            if (!$frame instanceof \stdClass || !is_string($frame->family ?? null)
                || !is_numeric($frame->width ?? null) || !is_numeric($frame->height ?? null)
                || !(($frame->passport ?? null) instanceof \stdClass)) {
                throw new DomainException('atf.build_frame');
            }
            $passport = json_decode(json_encode($frame->passport, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
            if (isset($frame->recipe)) {
                $name = $frame->recipe;
                $material = $config->materials->$name ?? throw new DomainException('atf.material_missing');
                $effect = $config->animations->$name ?? throw new DomainException('atf.effect_missing');
                \ATF\Frames\Geometry::bindMaterial($passport, $name, true);
                $definitions['recipes'][$role] = ['name'=>$name, 'motion'=>$effect]
                    + \ATF\Frames\Renderer::material($name,$material,$effect);
            }
            $library = [];
            foreach (\ATF\Frames\Geometry::libraryIds($passport) as $revision) {
                $resource = $resources[$revision] ?? [];
                if (!in_array($resource['role'] ?? '', ['ornament','svg','image','icon'],true) || empty($resource['media'])) {
                    throw new DomainException('atf.build_missing_resource');
                }
                $library[$revision] = \ATF\Frames\Geometry::libraryResource($revision,$resource['media'],$resource['decoration'] ?? []);
            }
            $definitions['frames'][$role] = \ATF\Frames\Geometry::plans(
                $role, $frame->family, $passport, (float)$frame->width, (float)$frame->height,$library)
                + ($library ? ['library'=>$library] : []) + [
                    'adaptive'=>\ATF\Frames\Geometry::adaptive($role,$frame->family,$passport,(float)$frame->width,(float)$frame->height,$library),
                    'passport'=>$passport, 'spriteDigest'=>hash('sha256', \ATF\Frames\Geometry::sprite($frame->family)['markup'])];
        }
        $entries = array_map(static fn(Family $entry): array => [
            'id'=>$entry->internalId,'revision'=>$entry->revision,'editVersion'=>$entry->editVersion,
            'config'=>Compiler::canonicalJson($entry->config()),
        ], array_values($lineage));
        return [Compiler::VERSION,$entries,$defaults,$resources,$palette,$definitions];
    }

    private function frozenInput(string $digest, int $snapshot): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) throw new DomainException('atf.build_inputs_changed');
        $table = TABLE_PREFIX.'af_atf_build_inputs';
        $record = $this->db->fetch_array($this->query("SELECT payload FROM {$table} WHERE input_digest='{$digest}'"));
        $bytes = json_decode($record['payload'] ?? 'null', true, 64, JSON_THROW_ON_ERROR);
        if (!is_string($bytes) || !hash_equals($digest, hash('sha256', $bytes))) {
            throw new DomainException('atf.build_inputs_missing');
        }
        [$version,$entries,$defaults,$resources,$palette,$definitions] = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        if (!in_array($version, [Compiler::PUBLIC_SCOPED_CSS_VERSION, Compiler::VERSION], true) || !$entries) throw new DomainException('atf.build_inputs_missing');
        $frozen = [];
        foreach ($entries as $entry) {
            $family = Family::restore($entry['id'],$entry['revision'],$entry['editVersion'],false,$entry['config']);
            $frozen[$family->config()->id][$family->revision] = $family;
        }
        [$saved] = $this->family("r.id={$snapshot}");
        if ($family->internalId !== $saved->internalId || $family->revision !== $saved->revision
            || Compiler::canonicalJson($family->config()) !== Compiler::canonicalJson($saved->config())) {
            throw new DomainException('atf.build_snapshot');
        }
        $lookup = static fn(string $slug, int $revision): ?Family => $frozen[$slug][$revision] ?? null;
        // Canonical JSON sorts object keys. The unchanged registered contract supplies
        // the original positions used to validate protected slots in a frozen layout.
        $config = Inheritance::flatten($family->lineage($lookup));
        $catalog = \ATF\Components\VisualContract::catalog();
        foreach ((array)$config->templates + (array)$config->components as $id=>$_) {
            $slots = $definitions['components'][$id]['contract']['slots'] ?? [];
            if (!array_filter($slots,static fn(array $slot): bool => !empty($slot['protected']))) continue;
            $registered = $catalog[$id]['contract']['slots'] ?? [];
            if (Compiler::canonicalJson($registered) !== Compiler::canonicalJson($slots)) {
                throw new DomainException('atf.build_inputs_changed');
            }
            $definitions['components'][$id]['contract']['slots'] = $registered;
        }
        $definitions['inputDigest'] = $digest;
        return [$family,$lookup,$defaults,$resources,$palette,$definitions,$version];
    }

    public function assertCurrent(int $snapshot, string $digest): void
    {
        $inputs = $this->inputs($snapshot);
        foreach ([Compiler::VERSION, Compiler::PUBLIC_SCOPED_CSS_VERSION] as $version) {
            $inputs[0] = $version;
            if (hash_equals($digest, hash('sha256', Compiler::canonicalJson($inputs)))) return;
        }
        throw new DomainException('atf.build_inputs_changed');
    }

    /** Migration-only. Never mutate the protected seed or accept arbitrary system configuration. */
    public function previewSystem(int $snapshot, int $actor): array
    {
        if ($snapshot < 1 || !\ATF\Application\StudioV1::allowed('security')
            || !\ATF\Application\StudioV1::allowed('preview')) throw new DomainException('atf.system_denied');
        [$family] = $this->family("r.id={$snapshot} AND f.origin='system' AND r.revision_no=1");
        return ['snapshotId'=>$snapshot,'revision'=>$family->revision,'operationId'=>$this->enqueue($snapshot, $actor)];
    }

    public function freezeSystem(string $slug, int $expected, array $defaults, int $actor): array
    {
        if ($actor < 1 || !in_array($slug, Family::SYSTEM, true)
            || !\ATF\Application\StudioV1::allowed('security') || !\ATF\Application\StudioV1::allowed('assets')) {
            throw new DomainException('atf.system_denied');
        }
        $p = TABLE_PREFIX.'af_atf_';
        $this->query('START TRANSACTION');
        try {
            $row = $this->db->fetch_array($this->query("SELECT f.id,r.config_json,r.revision_no FROM {$p}families f
                JOIN {$p}family_revisions r ON f.id=r.family_id WHERE f.slug='{$slug}' AND f.origin='system'
                ORDER BY r.revision_no DESC LIMIT 1 FOR UPDATE"));
            if (!$row || $expected !== (int)$row['revision_no']) throw new DomainException('atf.immutable_or_stale');
            $family = (int)$row['id'];
            $data = json_decode($row['config_json'], false, 64, JSON_THROW_ON_ERROR);
            $profile = $data->compatibility->legacyProfileDigest ?? '';
            Storage::configured()->readPrivate($profile, 1048576);
            $data->defaults = (object)(new Compatibility(new Catalog($this->db)))->verifyDefaults($family, $defaults);
            $number = $expected + 1;
            $seed = Family::restore($family, $number, 1, false, json_encode($data, JSON_THROW_ON_ERROR));
            $json = $this->db->escape_string($seed->json);
            $hash = hash('sha256', $seed->json);
            $this->query("INSERT INTO {$p}family_revisions
                (family_id,revision_no,schema_version,config_json,digest,state,edit_version,author,created_at,updated_at)
                VALUES ({$family},{$number},{$data->schemaVersion},'{$json}','{$hash}','snapshot',1,{$actor},UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
            $snapshot = (int)$this->db->insert_id();
            (new Catalog($this->db))->pinDefaults($snapshot, (array)$data->defaults);
            $operation = $this->enqueue($snapshot, $actor);
            $this->query('COMMIT');
            return ['snapshotId'=>$snapshot, 'operationId'=>$operation, 'revision'=>$number];
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK', true);
            throw $error;
        }
    }

    public function freezeDraft(string $slug, int $revision, int $version, int $actor, bool $compile = true): array
    {
        if ($actor < 1 || $version < 1 || $revision < 1) throw new DomainException('atf.build_input');
        $p = TABLE_PREFIX;
        $key = $this->db->escape_string($slug);
        $this->query('START TRANSACTION');
        try {
            $family = $this->db->fetch_array($this->query("SELECT id,origin FROM {$p}af_atf_families
                WHERE slug='{$key}' AND status IN ('draft','active') FOR UPDATE"));
            if (!$family) throw new DomainException('atf.build_family');
            if ($family['origin'] === 'system' && !\ATF\Application\StudioV1::allowed('security')) {
                throw new DomainException('atf.system_denied');
            }
            $familyId = (int)$family['id'];
            $draft = $this->db->fetch_array($this->query("SELECT * FROM {$p}af_atf_family_revisions
                WHERE family_id={$familyId} AND revision_no={$revision} AND state='draft' FOR UPDATE"));
            if (!$draft || (int)$draft['edit_version'] !== $version) {
                throw new DomainException('atf.immutable_or_stale');
            }
            $last = $this->db->fetch_array($this->query("SELECT MAX(revision_no) AS n
                FROM {$p}af_atf_family_revisions WHERE family_id={$familyId}"));
            $number = (int)$last['n'] + 1;
            $draftId = (int)$draft['id'];
            $this->query("INSERT INTO {$p}af_atf_family_revisions
                (family_id,revision_no,schema_version,config_json,digest,parent_revision_id,
                state,edit_version,author,created_at,updated_at)
                SELECT family_id,{$number},schema_version,config_json,digest,parent_revision_id,
                'snapshot',edit_version,{$actor},UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
                FROM {$p}af_atf_family_revisions WHERE id={$draftId}");
            $snapshot = (int)$this->db->insert_id();
            if (defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
                $config = json_decode($draft['config_json'], true, 64, JSON_THROW_ON_ERROR);
                $catalog = new Catalog($this->db);
                $catalog->pinDefaults($snapshot, $config['defaults'] ?? []);
                if (!$compile) {
                    $resources = [];
                    self::resourceRoots($config,$resources);
                    foreach ($resources as $id) $catalog->pin('snapshot',$snapshot,$id,'checkpoint',true);
                }
            }
            $operation = $this->enqueue($snapshot, $actor);
            $this->query('COMMIT');
            return ['draftId'=>$draftId, 'snapshotId' => $snapshot, 'revision' => $number, 'operationId' => $operation];
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK', true);
            throw $error;
        }
    }

    public function enqueue(int $snapshot, int $actor): int
    {
        if ($actor < 1 || !\ATF\Infrastructure\Environment::workerAllowed()
            || !$this->db->table_exists('af_atf_build_artifacts')) {
            throw new DomainException('atf.build_unavailable');
        }
        $inputs = $this->inputs($snapshot);
        $bytes = Compiler::canonicalJson($inputs);
        if (strlen($bytes) > min(8388608, (new Operations($this->db))->limit('bytes'))) {
            throw new DomainException('atf.build_input_budget');
        }
        $digest = hash('sha256', $bytes);
        // An encoded JSON string preserves the canonical bytes across MySQL JSON round trips.
        $payload = $this->db->escape_string(json_encode($bytes, JSON_THROW_ON_ERROR));
        $table = TABLE_PREFIX.'af_atf_build_inputs';
        $this->query("INSERT INTO {$table} (input_digest,payload) VALUES ('{$digest}','{$payload}')
            ON DUPLICATE KEY UPDATE input_digest=input_digest");
        $kind = !empty($inputs[5]['previewOnly']) ? 'compile_preview' : 'compile_snapshot';
        $operation = (new Operations($this->db))->enqueue($kind, $actor, $snapshot, $digest, 'compiler-v'.Compiler::VERSION);
        if ($inputs[3]) {
            $p = TABLE_PREFIX.'af_atf_';
            $ids = implode(',', array_keys($inputs[3]));
            $this->query("INSERT INTO {$p}resource_refs (scope,source_id,resource_revision_id,role)
                SELECT 'lease',{$operation},v.id,r.type FROM {$p}resource_revisions v
                JOIN {$p}resources r ON r.id=v.resource_id WHERE v.id IN ({$ids})
                ON DUPLICATE KEY UPDATE source_id={$operation}");
        }
        return $operation;
    }

    public function process(array $job, float $deadline, int $limit): int
    {
        $snapshot = (int)$job['target'];
        $digest = $job['input_digest'];
        [$family, $lookup, $defaults, $resources, $palette, $definitions, $version] = $this->frozenInput($digest, $snapshot);
        if (($job['kind'] === 'compile_preview') !== !empty($definitions['previewOnly'])) {
            throw new DomainException('atf.build_kind');
        }
        if (!empty($definitions['fonts'])) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $checked = $captured = [];
            $storage = Storage::configured();
            foreach ($definitions['fonts'] as $role=>$face) {
                $checked[$face['id']] ??= \ATF\Assets\EditorFonts::reference($face['id'], $face['sha256']);
                if (!hash_equals($checked[$face['id']]['sha256'], $face['sha256'])) throw new DomainException('atf.font_changed');
                if ($version < Compiler::VERSION || !empty($definitions['previewOnly']) || !in_array($role, ['body','heading'], true)) continue;
                if (microtime(true) >= $deadline) throw new DomainException('atf.build_deadline');
                if (!isset($captured[$face['id']])) {
                    [$captured[$face['id']],$bytes] = \ATF\Assets\EditorFonts::face($face['id'], $face['sha256']);
                    $storage->archive($storage->stage($bytes, \ATF\Assets\EditorFonts::MAX_BYTES), $face['sha256']);
                }
                $definitions['publicFonts'][$role] = $captured[$face['id']];
            }
        }
        if (isset($definitions['systemFiles'])) {
            require_once dirname(__DIR__).'/Families/SystemProfile.php';
            \ATF\Families\SystemProfile::verify($definitions['systemFiles']);
        }
        $compiled = Compiler::compile($family, $lookup, $defaults, $resources, $palette, $definitions, $version);
        $storage = Storage::configured();
        $remaining = $limit - strlen($compiled['manifest']) - strlen($compiled['css']);
        $availability = $resources ? (new Catalog($this->db))->eligibility(array_keys($resources), true) : [];
        if (count($availability) !== count($resources) || in_array(false, $availability, true)) {
            throw new DomainException('atf.build_inputs_changed');
        }
        $verifier = new ArtifactVerifier($storage);
        $verifier->verifyResources($compiled, $limit, $deadline);
        $files = [];
        foreach (['manifest', 'css'] as $key) {
            if (microtime(true) >= $deadline) throw new DomainException('atf.build_deadline');
            $bytes = $compiled[$key];
            $files[$key] = hash('sha256', $bytes);
            if ($remaining < 0 || strlen($bytes) > ($key === 'manifest' ? 2097152 : 1048576)) {
                throw new DomainException('atf.build_output_budget');
            }
            $storage->archive($storage->stage($bytes, $limit), $files[$key]);
        }
        $id = (int)$job['id'];
        $table = TABLE_PREFIX.'af_atf_build_artifacts';
        $this->query("INSERT INTO {$table} (operation_id,snapshot_id,input_digest,build_hash,manifest_digest,css_digest)
            VALUES ({$id},{$snapshot},'{$digest}','{$compiled['hash']}','{$files['manifest']}','{$files['css']}')
            ON DUPLICATE KEY UPDATE operation_id=operation_id");
        $row = $this->db->fetch_array($this->query("SELECT snapshot_id,build_hash,input_digest,manifest_digest,css_digest FROM {$table} WHERE operation_id={$id}"));
        if (!$row || (int)$row['snapshot_id'] !== $snapshot || $row['input_digest'] !== $digest || $row['build_hash'] !== $compiled['hash']) {
            throw new DomainException('atf.build_conflict');
        }
        $verifier->verify($row + [
            'kind'=>$job['kind'], 'portable_id'=>$family->config()->portableId, 'revision_no'=>$family->revision,
        ]);
        if ($resources) {
            $prefix = TABLE_PREFIX.'af_atf_';
            $ids = implode(',', array_keys($resources));
            $this->query("INSERT INTO {$prefix}resource_refs (scope,source_id,resource_revision_id,role)
                SELECT 'build',{$id},v.id,r.type FROM {$prefix}resource_revisions v
                JOIN {$prefix}resources r ON r.id=v.resource_id WHERE v.id IN ({$ids})
                ON DUPLICATE KEY UPDATE source_id={$id}");
        }
        if ($resources) $this->query("DELETE FROM ".TABLE_PREFIX."af_atf_resource_refs WHERE scope='lease' AND source_id={$id}");
        return 100;
    }
}
