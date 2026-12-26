<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Assets\Catalog;
use ATF\Assets\Media;
use ATF\Build\Compiler;
use ATF\Families\Family;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Assets/Media.php';

require_once __DIR__.'/PortableProvider.php';
require_once __DIR__.'/PortableFonts.php';

final class PortableGraph
{
    private const PASSPORT = ['schemaVersion','name','license','author','source','description','tags','value','colors',
        'legacyRecord','effects','afnRevision','design','visual','font','material','effect','template','composition',
        'recommendedPaletteRevision','geometry','decoration','media','packagedPath','sha256','code'];

    private array $nodes = [];
    private array $local = [];
    private array $visiting = [];
    private array $blobs = [];
    private int $remaining;

    public function __construct(private readonly object $db, private readonly Storage $storage,
        private readonly float $deadline, int $budget, private readonly bool $standalone, private readonly bool $backup = false)
    {
        $this->remaining = $budget;
    }

    public static function query(object $db, string $sql): mixed
    {
        return $db->write_query($sql,true) ?: throw new \RuntimeException('atf.package_database');
    }

    public static function uuid(): string
    {
        $rand = bin2hex(random_bytes(16));
        return substr($rand,0,8).'-'.substr($rand,8,4).'-4'.substr($rand,13,3).'-8'.substr($rand,17,3).'-'.substr($rand,20);
    }

    public static function reference(mixed $ref): bool
    {
        return is_string($ref) && (bool)preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}@[1-9]\d{0,8}$/D',$ref);
    }

    /** Translate only schema-defined reference fields; preserve objects, lists and literal values. */
    public static function references(mixed $value, callable $translate, bool $defaults = false): mixed
    {
        if (!is_object($value) && !is_array($value)) return $value;
        $result = is_object($value) ? new \stdClass() : [];
        foreach ($value as $key=>$child) {
            $reference = in_array($key,['resourceRevisionId','recommendedPaletteRevision'],true)
                || ($defaults && in_array($key,['palette','background','header'],true));
            $next = $reference && $child !== null ? $translate($child)
                : self::references($child,$translate,$key === 'defaults');
            if (is_array($result)) $result[$key] = $next;
            else $result->$key = $next;
        }
        return $result;
    }

    public static function passport(object $passport): object
    {
        $result = (object)array_intersect_key((array)$passport,array_flip(self::PASSPORT));
        if (isset($result->legacyRecord) && $result->legacyRecord instanceof \stdClass) {
            $result->legacyRecord = (object)array_intersect_key((array)$result->legacyRecord,
                array_flip(['name','label','mode','main','colors','effects']));
        }
        return $result;
    }

    public static function dataPolicy(mixed $value, int $depth = 0): void
    {
        if ($depth > 48) throw new DomainException('atf.package_payload');
        if (!is_object($value) && !is_array($value)) return;
        foreach ($value as $key=>$child) {
            if (is_string($key) && in_array(strtolower($key),['uid','userid','user_id','actor','email','password',
                'administrator','session','secret','dbhost','dbuser','dbpassword','dbconfig','abspath','serverkey',
                'news','announcements','scripttrust','trustedjavascript'],true)) {
                throw new DomainException('atf.package_scope');
            }
            if (is_string($key) && in_array(strtolower($key),['path','file','source','packagedpath','image'],true)
                && is_string($child) && (str_starts_with($child,'/') || str_starts_with($child,chr(92))
                    || preg_match('/^[a-z]:[\/]/i',str_replace(chr(92),'/',$child)))) {
                throw new DomainException('atf.package_scope');
            }
            self::dataPolicy($child,$depth+1);
        }
    }

    public static function redistributable(mixed $license): bool
    {
        return is_string($license) && preg_match(
            '/^(?:CC0-1\.0|CC-BY-4\.0|CC-BY-SA-4\.0|MIT|OFL-1\.1|Apache-2\.0|BSD-[23]-Clause)$/D',$license);
    }

    private function blob(string $digest): void
    {
        if (isset($this->blobs[$digest])) return;
        if ($this->remaining < 1 || microtime(true) >= $this->deadline) throw new DomainException('atf.package_size');
        $bytes = $this->storage->readPrivate($digest,min($this->remaining,4194304));
        $this->remaining -= strlen($bytes);
        $this->blobs[$digest] = $bytes;
    }

    private function font(object $font): void
    {
        if (!$this->standalone) return;
        $entry = PortableFonts::descriptor($font);
        if ($entry === null) throw new DomainException('atf.package_license');
        [$metadata,$bytes] = $entry;
        if (!isset($this->blobs[$font->sha256])) {
            if (($this->remaining -= strlen($bytes)) < 0) throw new DomainException('atf.package_size');
            $this->blobs[$font->sha256] = $bytes;
        }
        $font->portableFont = $metadata;
    }

    private function resource(mixed $id, bool $root = false): string
    {
        if (!is_int($id) || $id < 1 || isset($this->visiting[$id])
            || microtime(true) >= $this->deadline) {
            throw new DomainException('atf.package_graph');
        }
        if (isset($this->local[$id]) && (!$root || isset($this->nodes[$this->local[$id]]->passport))) return $this->local[$id];
        if (!isset($this->local[$id]) && count($this->nodes)+count($this->visiting) >= 220) {
            throw new DomainException('atf.package_graph');
        }
        $catalog = new Catalog($this->db);
        $row = $catalog->revision($id);
        $historical = $this->backup && in_array($row['status'],['archived','quarantined','deprecated'],true);
        if (!$historical && !$catalog->eligible($id,true)) throw new DomainException('atf.package_dependency');
        $ref = $row['portable_id'].'@'.$row['revision_no'];
        if (!self::reference($ref)) throw new DomainException('atf.package_link');
        $this->visiting[$id] = true;
        $this->local[$id] = $ref;
        $node = (object)['ref'=>$ref,'digest'=>$row['digest'],'type'=>$row['type'],
            'origin'=>$row['origin'],'owner'=>$row['owner'],'slug'=>$row['slug'],'edges'=>[]];
        $passport = json_decode($row['passport_json'],false,64,JSON_THROW_ON_ERROR);
        if ($historical) $node->historicalStatus = $row['status'];
        $p = TABLE_PREFIX.'af_atf_';
        $edges = self::query($this->db,"SELECT target_revision_id,required,role FROM {$p}resource_dependencies
            WHERE resource_revision_id={$id} ORDER BY target_revision_id,role");
        while ($edge = $this->db->fetch_array($edges)) {
            $target = (int)$edge['target_revision_id'];
            if (!$this->backup && !(int)$edge['required'] && !$catalog->eligible($target,true)) {
                $optional = $catalog->revision($target);
                $optionalRef = $optional['portable_id'].'@'.$optional['revision_no'];
                $this->nodes[$optionalRef] ??= (object)['ref'=>$optionalRef,'digest'=>$optional['digest'],
                    'type'=>$optional['type'],'origin'=>$optional['origin'],'owner'=>$optional['owner'],
                    'slug'=>$optional['slug'],'edges'=>[]];
                $targetRef = $optionalRef;
            } else {
                $targetRef = $this->resource($target);
            }
            $node->edges[] = (object)['ref'=>$targetRef,'role'=>$edge['role'],'required'=>(bool)$edge['required']];
        }
        if ($historical && $row['owner'] !== 'adaptivethemeframework') {
            // Historic vendor resources are links until the provider explicitly licenses these revisions.
            if ($this->standalone) throw new DomainException('atf.package_license');
        } elseif ($historical && $row['status'] === 'quarantined') {
            // Preserve catalog identity and metadata. Quarantined or third-party bytes stay outside portable storage.
            $node->passport = self::references(self::passport($passport),fn(mixed $target): string => $this->resource($target));
            unset($node->passport->media,$node->passport->code);
        } elseif ($this->standalone || $root || $historical) {
            $external = $row['owner'] !== 'adaptivethemeframework';
            $provider = $external ? PortableProvider::export($row,$passport) : null;
            if ($external && $provider === null) {
                if ($this->standalone) throw new DomainException('atf.package_license');
            } elseif (isset($passport->packagedPath)) {
                // A distribution asset resolves against its exact locally installed revision.
            } else {
                $node->passport = self::references(self::passport($passport),
                    fn(mixed $target): string => $this->resource($target));
                // Artistic overrides are installation scoped and exported as a separate matrix.
                unset($node->passport->overrides);
                if ($node->type === 'background' && isset($passport->legacyRecord->effects)) {
                    $node->passport->legacyRecord = (object)['effects'=>$passport->legacyRecord->effects];
                }
                self::dataPolicy($node->passport);
                if ($provider !== null) $node->providerVersion = $provider;
                if ($node->type === 'typography') $this->font($node->passport->font);
                if (in_array($node->type,['css','javascript'],true)) {
                    $digest = $passport->code->sha256 ?? null;
                    if (!is_string($digest) || !self::redistributable($passport->license ?? null)) {
                        throw new DomainException('atf.package_license');
                    }
                    $this->blob($digest);
                }
                if (isset($passport->media)) {
                    if (!self::redistributable($passport->license ?? null)) {
                        if ($historical) unset($node->passport->media);
                        elseif ($this->standalone) throw new DomainException('atf.package_license');
                        else unset($node->passport);
                    } else {
                        $facts = (array)$passport->media;
                        Media::verifiedDerivative($this->storage, ['mime'=>$facts['mime'],'original_hash'=>$facts['source'],
                            'derivative'=>Compiler::canonicalJson($facts)]);
                        $this->blob($facts['sha256']);
                        $this->blob($facts['source']);
                    }
                }
            }
        }
        unset($this->visiting[$id]);
        $this->nodes[$ref] = $node;
        return $ref;
    }

    public function export(array $families, array $selected, bool $css, bool $scripts, bool $collections = true, bool $includeChoices = false): array
    {
        $familyEntries = $forumAliases = $familyIds = [];
        if (!$this->backup) {
            foreach ($families as $family) {
                if (!$family instanceof Family || microtime(true) >= $this->deadline) throw new DomainException('atf.package_size');
                foreach ((array)($family->config()->defaults->forumVisual ?? []) as $key=>$_) $forumAliases[$key] = '';
            }
            if (count($forumAliases) > 200) throw new DomainException('atf.package_size');
            ksort($forumAliases,SORT_STRING);
            $number = 0;
            foreach ($forumAliases as $key=>$_) $forumAliases[$key] = strstr($key,':',true).':'.(++$number);
        }
        foreach ($families as $family) {
            if (!$family instanceof Family || microtime(true) >= $this->deadline) throw new DomainException('atf.package_size');
            $config = $family->config();
            $forumLabels = [];
            if (!$this->backup && !empty((array)($config->defaults->forumVisual ?? []))) {
                require_once dirname(__DIR__).'/Families/VisualPolicy.php';
                $forumTargets ??= \ATF\Families\VisualPolicy::forumTargets();
                $rules = new \stdClass();
                foreach ($config->defaults->forumVisual as $key=>$rule) {
                    if (!isset($forumTargets[$key])) throw new DomainException('atf.package_forum_mapping');
                    $alias = $forumAliases[$key];
                    $forumLabels[$alias] = mb_substr($forumTargets[$key]['path'],0,512);
                    $rules->$alias = $rule;
                }
                $config->defaults->forumVisual = $rules;
            }
            $ref = $config->portableId.'@'.$family->revision;
            if (!$css && $config->extensions->css) throw new DomainException('atf.package_css_selection');
            if (!$scripts && $config->extensions->javascript) throw new DomainException('atf.package_js_selection');
            foreach ($config->extensions->javascript as $script) {
                require_once dirname(__DIR__).'/Expert/ScriptModules.php';
                \ATF\Expert\ScriptModules::source($this->storage,$script);
                $this->blob($script->digest);
            }
            if ($config->extensions->css) {
                require_once dirname(__DIR__).'/Expert/CssModules.php';
                \ATF\Expert\CssModules::compile($config->extensions->css,$config->id,\ATF\Components\VisualContract::catalog());
            }
            foreach ((array)($config->defaults->fonts ?? []) as $font) $this->font($font);
            $familyEntries[$ref] = (object)['ref'=>$ref,'state'=>$family->draft ? 'draft' : 'snapshot',
                'config'=>self::references($config,fn(mixed $id): string => $this->resource($id))];
            if ($forumLabels) $familyEntries[$ref]->forumLabels = (object)$forumLabels;
            $familyIds[$family->internalId] = $config->portableId;
        }
        $roots = array_map(fn(int $id): string => $this->resource($id,true),$selected);
        $p = TABLE_PREFIX.'af_atf_';
        $matrix = $groups = [];
        if ($includeChoices && $familyIds) {
            $familiesSql = implode(',',array_map('intval',array_keys($familyIds)));
            $query = self::query($this->db,"SELECT DISTINCT c.resource_revision_id FROM {$p}compatibility c
                JOIN {$p}resource_revisions v ON v.id=c.resource_revision_id
                JOIN {$p}resources r ON r.id=v.resource_id
                WHERE c.family_id IN ({$familiesSql}) AND c.technical='valid' AND c.artistic='compatible' AND c.enabled=1
                AND v.status IN ('available','validated')
                AND r.state NOT IN ('archived','quarantined') ORDER BY c.resource_revision_id LIMIT 221");
            $choices = [];
            while ($row = $this->db->fetch_array($query)) $choices[] = (int)$row['resource_revision_id'];
            if (count($choices) > 220) throw new DomainException('atf.package_size');
            $eligible = (new Catalog($this->db))->eligibility($choices,true);
            foreach ($choices as $id) {
                if ($eligible[$id] ?? false) $this->resource($id);
            }
        }
        if ($this->local) {
            $ids = implode(',',array_keys($this->local));
            foreach ($familyIds as $id=>$uuid) {
                $id = (int)$id;
                $query = self::query($this->db,"SELECT resource_revision_id,technical,artistic,enabled,choice_order,overrides
                    FROM {$p}compatibility WHERE family_id={$id} AND resource_revision_id IN ({$ids})
                    ORDER BY resource_revision_id");
                while ($entry = $this->db->fetch_array($query)) {
                    $matrix[$uuid][$this->local[(int)$entry['resource_revision_id']]] = (object)[
                        'technical'=>$entry['technical'] === 'valid','artistic'=>$entry['artistic'],'enabled'=>(bool)$entry['enabled'],
                        'order'=>(int)$entry['choice_order'],
                        'overrides'=>json_decode($entry['overrides'] ?? '{}',false,32,JSON_THROW_ON_ERROR)];
                }
            }
            if ($collections) {
                $query = self::query($this->db,"SELECT DISTINCT c.portable_id,c.name,r.portable_id AS member
                    FROM {$p}collections c JOIN {$p}collection_items i ON i.collection_id=c.id
                    JOIN {$p}resources r ON r.id=i.resource_id JOIN {$p}resource_revisions v ON v.resource_id=r.id
                    WHERE v.id IN ({$ids}) ORDER BY c.portable_id,r.portable_id LIMIT 4097");
                while ($row = $this->db->fetch_array($query)) {
                    if (count($groups) >= 2048) throw new DomainException('atf.package_size');
                    $groups[$row['portable_id']] ??= (object)['name'=>$row['name'],'members'=>[]];
                    $groups[$row['portable_id']]->members[] = $row['member'];
                }
            }
        }
        return [(object)['families'=>(object)$familyEntries,'resources'=>(object)$this->nodes,'roots'=>array_values(array_unique($roots)),
            'matrix'=>(object)array_map(static fn(array $reviews): object => (object)$reviews,$matrix),'collections'=>(object)$groups],$this->blobs];
    }
}
