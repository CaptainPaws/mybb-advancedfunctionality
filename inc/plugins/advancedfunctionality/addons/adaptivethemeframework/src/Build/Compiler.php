<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Families\Family;
use ATF\Families\Inheritance;
use ATF\Tokens\Resolver;
use ATF\Tokens\Styles;
use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Families/Family.php';
require_once dirname(__DIR__).'/Families/Inheritance.php';
require_once dirname(__DIR__).'/Tokens/Styles.php';

/** Deterministic compilation core. Call only from the Studio build path. */
final class Compiler
{
    public const VERSION = 20;
    public const PUBLIC_SCOPED_CSS_VERSION = 19;

    public static function compile(Family $snapshot, callable $lookup, array $defaults,
        array $resources, array $palette = [], array $definitions = [], int $version = self::VERSION): array
    {
        if ($snapshot->draft) throw new DomainException('atf.build_requires_snapshot');
        $lineage = $snapshot->lineage($lookup);
        $config = Inheritance::flatten($lineage);
        $preview = ($definitions['previewOnly'] ?? false) === true;
        $stock = ($definitions['stockPresentation'] ?? false) === true;
        $barePreview = $preview && empty($definitions['previewWithDefaults']);
        if ($barePreview && (($config->type !== 'custom' && empty($definitions['systemFiles'])) || $defaults || $palette
            || array_intersect_key((array)$config->defaults, array_flip(['palette','background','header'])))) {
            throw new DomainException('atf.preview_resources');
        }
        foreach ($barePreview ? [] : ['palette', 'background', 'header'] as $role) {
            if ($stock && !isset($config->defaults->$role)) continue;
            $id = $defaults[$role] ?? null;
            if (!is_int($id) || $id < 1 || ($config->defaults->$role ?? null) !== $id
                || ($resources[$id]['role'] ?? null) !== $role) {
                throw new DomainException('atf.build_default');
            }
        }
        foreach ($resources as $id => $resource) {
            if (!is_int($id) || $id < 1 || !is_string($resource['digest'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $resource['digest'])) {
                throw new DomainException('atf.build_resource');
            }
        }
        $heights = $visiting = [];
        foreach (array_keys($resources) as $id) {
            self::height($resources, $id, $heights, $visiting);
        }
        if (!$preview && empty($definitions['scriptModules']) && array_filter($config->extensions->javascript,
            static fn(object $module): bool => ($module->page ?? 'all') !== 'disabled')) {
            throw new DomainException('atf.build_extension_disabled');
        }
        $custom = [];
        if ($config->extensions->css) {
            require_once dirname(__DIR__).'/Expert/CssModules.php';
            $custom = \ATF\Expert\CssModules::compile($config->extensions->css, $config->id, $definitions['components'] ?? []);
        }

        $resolver = new Resolver(Resolver::core());
        $base = $resolver->resolve($lineage);
        $effective = !empty($definitions['selection']) ? $base : $resolver->resolve($lineage, ['palette'=>$palette]);
        $scope = 'html[data-atf-build-family="'.$config->id.'"]';
        $root = $scope.' > body.atf-active';
        $css = '@layer '.implode(', ', Resolver::LAYERS).";\n";
        $baseline = $stock
            ? $resolver->resolve([Family::create('atf-stock-base','ATF Base')])
            : null;
        $css .= Styles::rules($root, $base, $baseline, 'family', true);
        $css .= Styles::rules($root, $effective, $base, 'palette', true);

        if ($version >= self::VERSION) {
            $defaultPalette = $defaults['palette'] ?? 0;
            $css .= self::legacyPaletteRules($scope.':not([data-atf-palette]) > body.atf-active,'
                .$scope.'[data-atf-palette="'.$defaultPalette.'"] > body.atf-active',
                $resources[$defaultPalette]['legacyAppearance'] ?? []);
        }
        foreach ($definitions['selection'] ?? [] as $revision=>$entry) {
            $resource = $resources[$revision] ?? throw new DomainException('atf.build_missing_resource');
            $role = $entry['role'];
            if ($role === 'header') continue;
            if (!in_array($role, ['palette','background'], true) || !is_int($revision)
                || !$entry['selectable'] || $resource['role'] !== $role) throw new DomainException('atf.build_choice');
            $selector = $scope.'[data-atf-'.$role.'="'.$revision.'"] > body.atf-active';
            if ($role === 'palette') {
                $choice = $resolver->resolve($lineage, ['palette'=>$resource['colors']]);
                $previous = $effective;
                foreach ($resource['colors'] as $token=>$_) $previous['values'][$token] = null;
                $css .= Styles::rules($selector, $choice, $previous, 'palette', true);
                $css .= self::legacyPaletteRules($selector, $resource['legacyAppearance'] ?? []);
                continue;
            }
            $extension = match ($resource['media']['mime'] ?? null) {
                'image/png'=>'png', 'image/webp'=>'webp', default=>throw new DomainException('atf.background_type'),
            };
            if (!preg_match('/^[a-f0-9]{64}$/D', $resource['blob'])) throw new DomainException('atf.background_blob');
            $effects = af_atf_background_effects($resource['effects'], true) ?? throw new DomainException('atf.background_effects');
            $file = $resource['blob'].'.'.$extension;
            if (($definitions['delivery'] ?? null) === 'mybb') {
                require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
                $file = \ATF\Runtime\PublicAssets::reference($file);
            }
            $declarations = af_atf_background_tokens($effects, '');
            $image = af_atf_background_css_url($file);
            // The selected preset takes precedence over the family fallback on this local surface.
            $css .= $selector.'{'.$declarations.'}'
                .$selector.' .atf-background-layer{--atf-bg-tint:'.$effects['tint'].';}'
                .$selector.' > .atf-background-layer--page::before{background-image:'.$image.";}\n";
        }
        require_once dirname(__DIR__).'/Components/Layout.php';
        $bindings = \ATF\Components\VisualContract::tokenCss($definitions['components'] ?? [], $root);
        if ($bindings !== '') $css .= '@layer components {'.$bindings."}\n";
        foreach ($config->templates as $id=>$template) {
            $keys = array_keys((array)$template);
            sort($keys);
            if (($template->version ?? null) !== 1 || !is_array($template->slots ?? null)
                || ($keys !== ['slots','version'] && $keys !== ['decoration','slots','version'])) {
                throw new DomainException('atf.template_schema');
            }
            $order = \ATF\Components\Layout::slots($id, $template->slots, $definitions['components']);
            if (isset($template->decoration)) {
                require_once dirname(__DIR__).'/Components/DecorMarkup.php';
                if (\ATF\Components\DecorMarkup::validate($id, $template->decoration, $definitions['components'])
                    !== $template->slots) throw new DomainException('atf.decor_order');
                // Decorated compositions render in tree order; flat permutation rules would
                // conflict with slots nested inside decorative wrappers.
                continue;
            }
            $css .= '@layer components { @scope ('.$scope.' > body.atf-active) {'.$order."}}\n";
        }
        $textures = [];
        foreach ($resources as $revision=>$asset) {
            if (($asset['role'] ?? '') !== 'texture') continue;
            $extension = match ($asset['media']['mime'] ?? null) {
                'image/png'=>'png', 'image/webp'=>'webp', default=>throw new DomainException('atf.build_media_metadata'),
            };
            if (!preg_match('/^[a-f0-9]{64}$/D',$asset['blob'] ?? '')) throw new DomainException('atf.build_media_metadata');
            $file = $asset['blob'].'.'.$extension;
            if (($definitions['delivery'] ?? null) === 'mybb') {
                require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
                $file = \ATF\Runtime\PublicAssets::reference($file);
            }
            $textures[$revision] = $file;
        }
        $css .= \ATF\Components\Recipe::familyStyles($config,$root,$textures);
        $css .= \ATF\Components\Layout::styles($config,$definitions['components'] ?? [],$textures,true);
        if (!empty($definitions['visualPolicies'])) {
            require_once dirname(__DIR__).'/Families/VisualPolicy.php';
            $policies = $definitions['visualPolicies'];
            $visualCss = \ATF\Families\VisualPolicy::css($config,$policies,$textures);
            if ($visualCss !== '') $css .= $visualCss."\n";
        }
        foreach ($definitions['frames'] ?? [] as $role=>$frame) {
            if (!in_array($role, \ATF\Frames\Geometry::ROLES, true)) throw new DomainException('atf.frame_role');
            $css .= '@layer components {'.$root.' .atf-composed-frame[data-atf-frame-role="'.$role.'"]{';
            foreach (array_combine(['top','right','bottom','left'], $frame['base']['safeInsets']) as $side=>$inset) {
                $css .= '--atf-frame-safe-'.$side.':'.json_encode($inset, JSON_THROW_ON_ERROR).'px;';
            }
            $css .= "}}\n";
        }
        if (!$preview && !empty($definitions['publicFonts'])) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
            $css .= \ATF\Assets\EditorFonts::publicCss($definitions['publicFonts'],$root,
                ($definitions['delivery'] ?? null) === 'mybb');
        }
        $css .= implode('', $custom);
        $manifest = [
            'inputDigest'=>$definitions['inputDigest'] ?? throw new DomainException('atf.build_digest_missing'),
            'capabilities'=>['previewOnly'=>$preview,'trustedJavaScript'=>!empty($definitions['scriptModules']),'customCss'=>(bool)$custom],
            'compilerVersion' => $version,
            'family' => $config->portableId,
            'schemaVersion' => $config->schemaVersion,
            'revision' => $snapshot->revision,
            'configDigest' => hash('sha256', self::canonicalJson($config)),
            'definitions' => $definitions,
            'tokens' => $effective['values'],
            'tokenOrigins' => $effective['provenance'],
            'defaults' => $defaults,
            'resources' => $resources,
            'artifacts' => ['family.css' => ['mime' => 'text/css', 'bytes' => strlen($css),
                'sha256' => hash('sha256', $css)]],
        ];
        $manifest['buildHash'] = hash('sha256', self::canonicalJson($manifest));
        return ['manifest' => self::canonicalJson($manifest), 'css' => $css, 'hash' => $manifest['buildHash']];
    }

    private static function legacyPaletteRules(string $selector, array $appearance): string
    {
        $legacy = '';
        foreach ($appearance as $property=>$value) {
            if (!preg_match('/^--atf-[a-z0-9-]+$/D', $property) || !is_string($value)
                || !preg_match('/^[#a-z0-9.%(), +\/-]+$/iD', $value) || stripos($value, 'url(') !== false) {
                throw new DomainException('atf.invalid_palette');
            }
            $legacy .= $property.':'.$value.';';
        }
        return $legacy === '' ? '' : $selector.'{'.$legacy."}\n";
    }

    private static function height(array $graph, int $id, array &$memo, array &$visiting): int
    {
        if (!isset($graph[$id]) || isset($visiting[$id]) || count($visiting) >= 64) {
            throw new DomainException('atf.build_graph');
        }
        if (isset($memo[$id])) return $memo[$id];
        $visiting[$id] = true;
        $height = 1;
        foreach ($graph[$id]['dependencies'] ?? [] as $edge) {
            $height = max($height, 1 + self::height($graph, $edge['target'], $memo, $visiting));
        }
        unset($visiting[$id]);
        if ($height > 64) throw new DomainException('atf.build_graph_depth');
        return $memo[$id] = $height;
    }

    public static function canonicalJson(mixed $input): string
    {
        return json_encode(self::ordered($input), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION, 64);
    }

    private static function ordered(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);
            return (object)array_map([self::class, 'ordered'], $fields);
        }
        if (is_array($value)) {
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            return array_map([self::class, 'ordered'], $value);
        }
        return $value;
    }
}
