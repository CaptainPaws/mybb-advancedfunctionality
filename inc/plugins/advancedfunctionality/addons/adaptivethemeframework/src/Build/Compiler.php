<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Families\Family;
use ATF\Families\Inheritance;
use ATF\Tokens\Resolver;
use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Families/Family.php';
require_once dirname(__DIR__).'/Families/Inheritance.php';
require_once dirname(__DIR__).'/Tokens/Resolver.php';

/** Deterministic compilation core. Call only from the Studio build path. */
final class Compiler
{
    public const VERSION = 6;

    public static function compile(Family $snapshot, callable $lookup, array $defaults,
        array $resources, array $palette = [], array $definitions = []): array
    {
        if ($snapshot->draft) throw new DomainException('atf.build_requires_snapshot');
        $lineage = $snapshot->lineage($lookup);
        $config = Inheritance::flatten($lineage);
        $preview = ($definitions['previewOnly'] ?? false) === true;
        if ($preview && ($config->type !== 'custom' || $defaults || $resources || $palette
            || array_intersect_key((array)$config->defaults, array_flip(['palette','background','header'])))) {
            throw new DomainException('atf.preview_resources');
        }
        foreach ($preview ? [] : ['palette', 'background', 'header'] as $role) {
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
        if ($config->extensions->css || $config->extensions->javascript) {
            throw new DomainException('atf.build_extension_disabled');
        }

        $schema = Resolver::core();
        $resolver = new Resolver($schema);
        $values = $resolver->resolve($lineage, ['palette' => $palette])['values'];
        $properties = [];
        foreach ($values as $id => $value) {
            $key = $schema[$id]['css'];
            if (!preg_match('/^--atf-[a-z0-9-]+$/D', $key) || !is_string($value)
                || !preg_match('/^#[a-f0-9]{6}(?:[a-f0-9]{2})?$/iD', $value)) {
                throw new DomainException('atf.build_css_value');
            }
            $properties[$key] = strtolower($value);
        }
        ksort($properties, SORT_STRING);
        $css = '@layer '.implode(', ', Resolver::LAYERS).";\n";
        $css .= '@layer family { html[data-atf-build-family="'.$config->id.'"] > body.atf-active {'. "\n";
        foreach ($properties as $key => $value) $css .= "  {$key}: {$value};\n";
        $css .= "} }\n";

        $scope = 'html[data-atf-build-family="'.$config->id.'"]';
        foreach ($definitions['selection'] ?? [] as $revision=>$entry) {
            $resource = $resources[$revision] ?? throw new DomainException('atf.build_missing_resource');
            $role = $entry['role'];
            if ($role === 'header') continue;
            if (!in_array($role, ['palette','background'], true) || !is_int($revision)
                || !$entry['selectable'] || $resource['role'] !== $role) throw new DomainException('atf.build_choice');
            $selector = $scope.'[data-atf-'.$role.'="'.$revision.'"] > body.atf-active';
            if ($role === 'palette') {
                $declarations = '';
                $resolved = $resolver->resolve($lineage, ['palette'=>$resource['colors']])['values'];
                foreach ($resolved as $token=>$value) {
                    if (!preg_match('/^#[a-f0-9]{6}(?:[a-f0-9]{2})?$/iD', $value)) throw new DomainException('atf.build_css_value');
                    $declarations .= $schema[$token]['css'].':'.strtolower($value).';';
                }
            } else {
                $extension = match ($resource['media']['mime'] ?? null) {
                    'image/png'=>'png', 'image/webp'=>'webp', default=>throw new DomainException('atf.background_type'),
                };
                if (!preg_match('/^[a-f0-9]{64}$/D', $resource['blob'])) throw new DomainException('atf.background_blob');
                $effects = af_atf_background_effects($resource['effects'], true) ?? throw new DomainException('atf.background_effects');
                $declarations = af_atf_background_tokens($effects, $resource['blob'].'.'.$extension);
            }
            $css .= '@layer palette {'.$selector.'{'.$declarations."}}\n";
        }
        require_once dirname(__DIR__).'/Components/Layout.php';
        foreach ($config->templates as $id=>$template) {
            if (($template->version ?? null) !== 1 || !is_array($template->slots ?? null)
                || count((array)$template) !== 2) throw new DomainException('atf.template_schema');
            $order = \ATF\Components\Layout::slots($id, $template->slots, $definitions['components']);
            $css .= '@layer components { @scope ('.$scope.' > body.atf-active) {'.$order."}}\n";
        }
        foreach ($config->components as $id=>$component) {
            if (isset($component->layout)) {
                $css .= '@layer components {'.\ATF\Components\Layout::css($config->id, $id,
                    $component->layout, $definitions['components'])."}\n";
            }
        }
        $manifest = [
            'inputDigest'=>$definitions['inputDigest'] ?? throw new DomainException('atf.build_digest_missing'),
            'capabilities'=>['previewOnly'=>$preview,'trustedJavaScript'=>false,'customCss'=>false],
            'compilerVersion' => self::VERSION,
            'family' => $config->portableId,
            'schemaVersion' => $config->schemaVersion,
            'revision' => $snapshot->revision,
            'configDigest' => hash('sha256', self::canonicalJson($config)),
            'definitions' => $definitions,
            'defaults' => $defaults,
            'resources' => $resources,
            'artifacts' => ['family.css' => ['mime' => 'text/css', 'bytes' => strlen($css),
                'sha256' => hash('sha256', $css)]],
        ];
        $manifest['buildHash'] = hash('sha256', self::canonicalJson($manifest));
        return ['manifest' => self::canonicalJson($manifest), 'css' => $css, 'hash' => $manifest['buildHash']];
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
