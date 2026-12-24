<?php
declare(strict_types=1);

namespace ATF\Families;

use ATF\Contracts\SchemaRegistry;
use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Contracts/SchemaRegistry.php';

/** Immutable JSON snapshot. Persistence supplies IDs and enforces CAS under lock. */
final class Family
{
    public const SYSTEM = ['gothic', 'grimdark', 'fantasy', 'cyberpunk', 'astral', 'minimal'];
    private const MAPS = ['materials', 'frames', 'components', 'templates', 'animations',
        'responsive', 'compatibility', 'defaults'];
    private const GROUPS = [
        'tokens' => ['foundation', 'semantic', 'family', 'components', 'context'],
        'policies' => ['personalAppearance', 'elementTheme'],
    ];

    private function __construct(
        public readonly ?int $internalId,
        public readonly int $revision,
        public readonly int $editVersion,
        public readonly bool $draft,
        public readonly string $json
    ) {}

    public function config(): stdClass
    {
        return json_decode($this->json, false, 64, JSON_THROW_ON_ERROR);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function create(string $slug, string $name): self
    {
        return self::initial($slug, $name, false);
    }

    public static function importPack(string $slug, string $name, stdClass $payload): self
    {
        \ATF\Packages\FamilyPayload::validate($payload);
        $data = self::create($slug, $name)->config();
        foreach (\ATF\Tokens\Resolver::core() as $key=>$rule) {
            $group = $rule['level'] === 'semantic' ? 'family' : $rule['level'];
            if (property_exists($payload->tokens, $key)) {
                $data->tokens->$group->$key = $payload->tokens->$key ?? (object)['$op'=>'disable'];
            }
        }
        foreach (['materials','frames','animations','components'] as $key) $data->$key = $payload->$key;
        return self::snapshot($data, null, 1, 1, true);
    }

    public static function copySystemProfile(string $source, string $slug, string $name): self
    {
        if (!in_array($source, self::SYSTEM, true) || !isset(af_atf_previewable_visual_families()[$source])) {
            throw new DomainException('atf.unavailable_parent');
        }
        $draft = self::create($slug, $name);
        $data = $draft->config();
        $data->compatibility->legacyVisualFamily = $source;
        return self::snapshot($data, null, 1, 1, true);
    }

    public static function systemSeed(string $slug, string $digest): self
    {
        if (!in_array($slug, self::SYSTEM, true) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw new DomainException('atf.invalid_seed');
        }
        return self::initial($slug, ucfirst($slug), true, $digest);
    }

    private static function initial(string $slug, string $name, bool $system, string $digest = ''): self
    {
        $data = (object)[
            'schemaVersion' => SchemaRegistry::version('family'),
            'id' => $slug, 'portableId' => self::uuid(), 'type' => $system ? 'system' : 'custom',
            'name' => trim($name), 'extends' => null,
            'extensions' => (object)['css' => [], 'javascript' => []],
        ];
        foreach (self::MAPS as $key) {
            $data->$key = new stdClass();
        }
        foreach (self::GROUPS as $key => $fields) {
            $data->$key = new stdClass();
            foreach ($fields as $field) {
                $data->{$key}->{$field} = new stdClass();
            }
        }
        if ($system) $data->compatibility->legacyProfileDigest = $digest;
        return self::snapshot($data, null, 1, 1, !$system);
    }

    /** Only for trusted repository rows, never request parameters. */
    public static function restore(int $id, int $revision, int $version, bool $draft, string $json): self
    {
        if ($id < 1 || $revision < 1 || $version < 1 || strlen($json) > 262144) {
            throw new DomainException('atf.invalid_record');
        }
        $data = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        if (!$data instanceof stdClass) {
            throw new DomainException('atf.invalid_config');
        }
        return self::snapshot($data, $id, $revision, $version, $draft);
    }

    private static function fields(mixed $value, array $keys): void
    {
        if (!$value instanceof stdClass || count((array)$value) !== count($keys)
            || array_diff(array_keys((array)$value), $keys)) {
            throw new DomainException('atf.invalid_fields');
        }
    }

    private static function slug(mixed $value): void
    {
        if (!is_string($value) || strlen($value) > 96 || !preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $value)) {
            throw new DomainException('atf.invalid_slug');
        }
    }

    private static function snapshot(stdClass $data, ?int $id, int $revision, int $version, bool $draft): self
    {
        self::fields($data, array_merge(self::MAPS, array_keys(self::GROUPS),
            ['schemaVersion', 'id', 'portableId', 'type', 'name', 'extends', 'extensions']));
        SchemaRegistry::assertCurrent('family', $data->schemaVersion);
        self::slug($data->id);
        $system = in_array($data->id, self::SYSTEM, true);
        if ($data->type !== ($system ? 'system' : 'custom') || ($system && $draft && $revision === 1)
            || !is_string($data->portableId)
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $data->portableId)
            || !is_string($data->name) || trim($data->name) === ''
            || !preg_match('/^[^\p{Cc}]{1,191}$/uD', $data->name)) {
            throw new DomainException('atf.invalid_identity');
        }
        if (isset($data->compatibility->legacyVisualFamily)
            && !in_array($data->compatibility->legacyVisualFamily, self::SYSTEM, true)) {
            throw new DomainException('atf.invalid_seed');
        }
        if ($data->extends !== null) {
            $pin = $data->extends;
            self::fields($pin, ['family', 'revision']);
            self::slug($pin->family);
            if ($pin->family === $data->id || !is_int($pin->revision) || $pin->revision < 1) {
                throw new DomainException('atf.invalid_parent');
            }
        }
        foreach (self::MAPS as $key) {
            if (!($data->$key instanceof stdClass)) {
                throw new DomainException('atf.invalid_section');
            }
        }
        foreach (self::GROUPS as $key => $fields) {
            self::fields($data->$key, $fields);
            foreach ($fields as $field) {
                if (!($data->{$key}->{$field} instanceof stdClass)) {
                    throw new DomainException('atf.invalid_group');
                }
            }
        }
        self::fields($data->extensions, ['css', 'javascript']);
        foreach ($data->extensions as $list) {
            if (!is_array($list) || !array_is_list($list)) {
                throw new DomainException('atf.invalid_extensions');
            }
        }
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION, 64);
        if (strlen($json) > 262144) {
            throw new DomainException('atf.config_limit');
        }
        return new self($id, $revision, $version, $draft, $json);
    }

    public function systemDraft(int $revision): self
    {
        $data = $this->config();
        if ($this->draft || $this->internalId === null || $data->type !== 'system' || $revision <= $this->revision) {
            throw new DomainException('atf.system_denied');
        }
        return self::snapshot($data,$this->internalId,$revision,1,true);
    }

    public function withResourceDefaults(array $defaults, int $expectedVersion, bool $replace = false, bool $patch = false): self
    {
        if (!$this->draft || $expectedVersion !== $this->editVersion) {
            throw new DomainException('atf.immutable_or_stale');
        }
        $data = $this->config();
        $roles = ['palette','background','header'];
        if (!$replace && !$patch && array_keys($defaults) !== ['palette'] && array_diff($roles, array_keys($defaults))) {
            throw new DomainException('atf.invalid_default');
        }
        if ($replace) $defaults += array_fill_keys($roles,0);
        foreach (array_intersect_key($defaults, array_flip($roles)) as $role=>$revision) {
            if (($replace || $patch) && $revision === 0) {
                if ($data->extends === null) unset($data->defaults->$role);
                else $data->defaults->$role = null;
            } else {
                $data->defaults->$role = $revision;
            }
        }
        return self::snapshot($data, $this->internalId, $this->revision, $this->internalId === null ? 1 : $expectedVersion + 1, true);
    }

    public function withFont(string $role, ?array $reference, int $expectedVersion): self
    {
        if (!$this->draft || $expectedVersion !== $this->editVersion) {
            throw new DomainException('atf.immutable_or_stale');
        }
        if (!in_array($role, ['body', 'heading', 'decorative', 'mono', 'game'], true)) {
            throw new DomainException('atf.font_role');
        }
        $data = $this->config();
        $fonts = $data->defaults->fonts ?? new stdClass();
        if (!$fonts instanceof stdClass) throw new DomainException('atf.font_map');
        if ($reference === null) {
            unset($fonts->$role);
        } else {
            $fonts->$role = (object)$reference;
        }
        $data->defaults->fonts = $fonts;
        return self::snapshot($data, $this->internalId, $this->revision, $expectedVersion + 1, true);
    }

    public function configure(stdClass $data, int $expected): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        $current = $this->config();
        foreach (['schemaVersion','id','portableId','type'] as $key) {
            if (($data->$key ?? null) !== $current->$key) throw new DomainException('atf.invalid_identity');
        }
        require_once dirname(__DIR__).'/Build/Compiler.php';
        if (\ATF\Build\Compiler::canonicalJson($data->extensions ?? null) !== \ATF\Build\Compiler::canonicalJson($current->extensions)
            || \ATF\Build\Compiler::canonicalJson($data->responsive ?? null) !== \ATF\Build\Compiler::canonicalJson($current->responsive)) {
            throw new DomainException('atf.schema_scope');
        }
        if (array_diff(array_keys((array)($data->defaults ?? null)), ['palette','background','header','fonts','headerVisual','forumVisual'])) {
            throw new DomainException('atf.schema_scope');
        }
        if (isset($data->compatibility->description) && (!is_string($data->compatibility->description)
                || strlen($data->compatibility->description) > 1024
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $data->compatibility->description))) {
            throw new DomainException('atf.schema_scope');
        }
        $oldFacts = (array)$current->compatibility;
        $newFacts = (array)($data->compatibility ?? null);
        unset($oldFacts['description'],$newFacts['description']);
        if ($oldFacts != $newFacts) throw new DomainException('atf.schema_scope');
        $data->extensions = $current->extensions;
        return self::snapshot($data,$this->internalId,$this->revision,$expected+1,true);
    }

    public function modules(string $kind, array $modules, int $expected): self
    {
        if (!$this->draft || $this->editVersion !== $expected || !in_array($kind, ['css','javascript'], true)) {
            throw new DomainException('atf.immutable_or_stale');
        }
        $data = $this->config();
        $data->extensions->$kind = $modules;
        return self::snapshot($data, $this->internalId, $this->revision, $expected + 1, true);
    }

    public function template(array $input, int $expected): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once dirname(__DIR__).'/Components/Layout.php';
        $data = $this->config();
        $id = $input['component'];
        $slots = $input['slots'];
        \ATF\Components\Layout::slots($id, $slots, \ATF\Components\VisualContract::catalog());
        $record = (object)['version'=>1, 'slots'=>$slots];
        if (isset($input['decoration'])) {
            require_once dirname(__DIR__).'/Components/DecorMarkup.php';
            $order = \ATF\Components\DecorMarkup::validate($id, $input['decoration'],
                \ATF\Components\VisualContract::catalog());
            if ($order !== $slots) throw new DomainException('atf.decor_order');
            $record->decoration = $input['decoration'];
        }
        $data->templates->$id = $record;
        return self::snapshot($data, $this->internalId, $this->revision, $expected + 1, true);
    }

    public function recipe(array $input, int $expected): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once dirname(__DIR__).'/Components/Recipe.php';
        $data = $this->config();
        \ATF\Components\Recipe::apply($data, $input);
        return self::snapshot($data, $this->internalId, $this->revision, $expected + 1, true);
    }

    public function layout(array $input, int $expected): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once dirname(__DIR__).'/Components/Layout.php';
        $data = $this->config();
        $id = $input['component'];
        $width = $input['width'];
        $catalog = \ATF\Components\VisualContract::catalog();
        if (empty($catalog[$id]['active']) || !in_array($width, \ATF\Components\Layout::WIDTHS, true)) {
            throw new DomainException('atf.layout_target');
        }
        unset($input['component'], $input['width']);
        $data->components->$id ??= new stdClass();
        $rules = $data->components->$id->layout ??= new stdClass();
        if ($input['mode'] === 'reset') unset($rules->$width);
        else $rules->$width = (object)$input;
        \ATF\Components\Layout::css($data->id, $id, $rules, $catalog);
        return self::snapshot($data, $this->internalId, $this->revision, $expected + 1, true);
    }

    public function visual(array $input,int $expected,callable $lookup): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once dirname(__DIR__).'/Components/Layout.php';
        $catalog = \ATF\Components\VisualContract::catalog();
        $id = $input['component'];
        if (empty($catalog[$id]['active'])) throw new DomainException('atf.layout_target');
        $data = $this->config();
        $data->components->$id ??= new stdClass();
        if (!empty($input['resetComponent'])) {
            unset($data->components->$id->visual);
        } else {
            $key = \ATF\Components\Layout::address($input['scope'],$catalog[$id]['contract']);
            $rules = $data->components->$id->visual ??= new stdClass();
            if ($input['reset'] || !$input['properties']) unset($rules->$key);
            else $rules->$key = (object)$input['properties'];
            if (!(array)$rules) unset($data->components->$id->visual);
        }
        if (!(array)$data->components->$id) unset($data->components->$id);
        $draft = self::snapshot($data,$this->internalId,$this->revision,$expected+1,true);
        $config = Inheritance::flatten($draft->lineage($lookup));
        \ATF\Components\Layout::properties($id,$input['properties'],$catalog,$config);
        // Validate the affected component on draft save. Builds still verify every component.
        $config->components = (object)array_intersect_key((array)$config->components,[$id=>true]);
        \ATF\Components\Layout::styles($config,$catalog);
        return $draft;
    }

    public function policy(array $input,int $expected,callable $lookup): self
    {
        if (!$this->draft || $this->editVersion !== $expected) throw new DomainException('atf.immutable_or_stale');
        require_once __DIR__.'/VisualPolicy.php';
        $data = $this->config();
        VisualPolicy::apply($data,$input);
        $draft = self::snapshot($data,$this->internalId,$this->revision,$expected+1,true);
        VisualPolicy::validate(Inheritance::flatten($draft->lineage($lookup)),\ATF\Components\VisualContract::catalog());
        return $draft;
    }

    public function editTokens(string $name, array $patch, int $expected, callable $lookup, ?array &$resolved = null): self
    {
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        $schema = $resolver->definitions();
        $data = $this->rename($name, $expected)->config();
        foreach ($patch as $key => $value) {
            $rule = $schema[$key] ?? throw new DomainException('atf.unknown_token');
            $group = $rule['level'] === 'semantic' ? 'family' : $rule['level'];
            if ($group === 'foundation') unset($data->tokens->family->{$key});
            if ($value === null) {
                unset($data->tokens->{$group}->{$key});
                if ($group === 'family') unset($data->tokens->semantic->{$key});
            } else {
                $data->tokens->{$group}->{$key} = $resolver->editValue($key, $value);
            }
        }
        $draft = self::snapshot($data, $this->internalId, $this->revision, $expected + 1, true);
        $resolved = $resolver->resolve($draft->lineage($lookup));
        return $draft;
    }

    public function rename(string $name, int $expectedVersion): self
    {
        if (!$this->draft || $this->editVersion !== $expectedVersion) {
            throw new DomainException('atf.immutable_or_stale');
        }
        $data = $this->config();
        $data->name = trim($name);
        return self::snapshot($data, $this->internalId, $this->revision, $expectedVersion + 1, true);
    }

    /** Repository lookup by stable slug and exact revision. Returns base first. */
    public function lineage(callable $lookup): array
    {
        $chain = [];
        $current = $this;
        while (true) {
            $data = $current->config();
            if (isset($chain[$data->id]) || count($chain) >= 32) {
                throw new DomainException('atf.cycle_or_depth');
            }
            $chain[$data->id] = $current;
            $pin = $data->extends;
            if ($pin === null) {
                return array_reverse($chain);
            }
            $current = $lookup($pin->family, $pin->revision);
            if (!$current instanceof self || $current->draft || $current->revision !== $pin->revision
                || $current->config()->id !== $pin->family) {
                throw new DomainException('atf.unavailable_parent');
            }
        }
    }

    public function describe(string $description): self
    {
        if (!$this->draft || strlen($description) > 4096 || !preg_match('//u', $description)
            || str_contains($description, "\0")) throw new DomainException('atf.invalid_description');
        $config = $this->config();
        $config->compatibility->description = $description;
        return self::snapshot($config, $this->internalId, $this->revision, $this->editVersion, true);
    }

    public function inherit(string $slug, string $name, callable $lookup): self
    {
        if ($this->draft) {
            throw new DomainException('atf.mutable_parent');
        }
        $data = self::create($slug, $name)->config();
        $data->extends = (object)['family' => $this->config()->id, 'revision' => $this->revision];
        $child = self::snapshot($data, null, 1, 1, true);
        $child->lineage($lookup);
        return $child;
    }

    /** Resolver materializes inherited overrides while retaining resource revision refs. */
    public function duplicate(string $slug, string $name, callable $lookup, callable $resolve): self
    {
        $identity = self::create($slug, $name)->config();
        $data = $this->config();
        if ($data->extends !== null) {
            $data = $resolve($this->lineage($lookup));
            if (!$data instanceof stdClass || ($data->extends ?? null) !== null) {
                throw new DomainException('atf.unresolved_clone');
            }
        }
        if ($data->type === 'system') {
            $data->compatibility->legacyVisualFamily = $data->id;
        } elseif (isset($data->compatibility->legacyProfileDigest) && !isset($data->compatibility->legacyVisualFamily)) {
            $root = array_values($this->lineage($lookup))[0]->config();
            $data->compatibility->legacyVisualFamily = $root->compatibility->legacyVisualFamily ?? $root->id;
        }
        // Private script references and trust never transfer to another identity.
        $data->extensions->javascript = [];
        foreach (['id', 'name', 'portableId', 'type'] as $key) {
            $data->$key = $identity->$key;
        }
        return self::snapshot($data, null, 1, 1, true);
    }
}
