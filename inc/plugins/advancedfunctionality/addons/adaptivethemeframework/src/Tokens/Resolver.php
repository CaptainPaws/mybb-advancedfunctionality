<?php
declare(strict_types=1);

namespace ATF\Tokens;

use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/Recipe.php';

final class TokenException extends DomainException
{
    public function __construct(string $reason, public readonly array $tokens)
    {
        parent::__construct($reason);
    }
}

final class Resolver
{
    public const LAYERS = ['reset', 'base', 'family', 'palette', 'components', 'personal', 'extensions', 'protected'];
    private const LEVELS = ['foundation' => 0, 'semantic' => 1, 'components' => 2, 'context' => 3];
    private const SCOPES = ['palette', 'background', 'header', 'personal', 'element', 'variant', 'state', 'context'];

    /** Trusted definitions only. User values cannot declare permissions. */
    public function __construct(private readonly array $schema) {}

    public static function core(): array
    {
        $schema = [];
        foreach (['surface' => '#101d2d', 'surface-raised' => '#293545', 'text' => '#dfe2ea',
            'text-muted' => '#aab2c0', 'accent' => '#8fb7ff', 'accent-contrast' => '#101722',
            'border' => '#3a485b', 'border-strong' => '#607089'] as $name => $color) {
            $editable = in_array($name, ['accent', 'accent-contrast', 'surface', 'surface-raised'], true);
            $schema['color.'.$name] = ['type' => 'color', 'level' => 'semantic', 'default' => $color,
                'css' => '--atf-color-'.$name, 'scopes' => $editable ? ['palette'] : [],
                'references' => [], 'palette' => $editable];
        }
        $schema['button.surface'] = ['type' => 'color', 'level' => 'components',
            'default' => (object)['ref' => 'color.accent'], 'css' => '--atf-family-button-surface',
            'references' => ['color.accent', 'color.surface'], 'scopes' => [], 'palette' => true];
        $schema['color.surface']['references'] = ['color.surface-raised'];
        $schema['color.surface-raised']['references'] = ['color.surface'];

        // These nine keys are required by existing format-1 family packages.
        foreach ($schema as &$rule) $rule['legacyRequired'] = true;
        unset($rule);

        $color = ['type'=>'color', 'scopes'=>[], 'references'=>[], 'palette'=>false];
        foreach ([
            'color.page'=>['#060c15', '--atf-color-page'],
            'color.page-subtle'=>['#0b1422', '--atf-color-page-subtle'],
            'status.error'=>['#b33a3a', '--atf-status-error'],
            'status.error-text'=>['#ffffff', '--atf-status-error-text'],
            'status.success'=>['#39885f', '--atf-status-success'],
            'status.warning'=>['#ad7529', '--atf-status-warning'],
        ] as $id=>[$default, $css]) {
            $schema[$id] = compact('default', 'css') + ['level'=>'semantic'] + $color;
        }
        $schema['color.link'] = ['default'=>(object)['ref'=>'color.accent'], 'css'=>'--atf-color-link',
            'level'=>'semantic', 'references'=>['color.accent'], 'palette'=>true] + $color;
        foreach ([
            'material.frame.base'=>['#0a101b', '--atf-frame-background'],
            'material.frame.highlight'=>['#a8a0fa', '--atf-frame-edge'],
            'material.frame.shadow'=>['#5561a0', '--atf-frame-edge-soft'],
        ] as $id=>[$default, $css]) {
            $schema[$id] = compact('default', 'css') + ['level'=>'foundation'] + $color;
        }
        $schema['material.frame.mode'] = ['type'=>'material', 'level'=>'foundation', 'default'=>'solid',
            'approvedIds'=>\ATF\Components\Recipe::MODES, 'css'=>null, 'scopes'=>[], 'references'=>[], 'palette'=>false];

        $dimension = ['type'=>'dimension', 'scopes'=>[], 'references'=>[], 'palette'=>false];
        foreach ([
            'radius.sm'=>[0.25,'rem',64], 'radius.md'=>[0.5,'rem',64], 'radius.lg'=>[0.875,'rem',64],
            'radius.pill'=>[999,'px',999], 'space.1'=>[0.25,'rem',96], 'space.2'=>[0.5,'rem',96],
            'space.3'=>[0.75,'rem',96], 'space.4'=>[1,'rem',96], 'space.5'=>[1.5,'rem',96],
            'space.6'=>[2,'rem',96], 'frame.cut'=>[6,'px',48], 'frame.ornament-size'=>[37,'px',128],
            'frame.ornament-inset'=>[10,'px',64],
            'font-size.sm'=>[0.875,'rem',48], 'font-size.md'=>[1,'rem',48], 'font-size.lg'=>[1.25,'rem',64],
            'control.height'=>[2.5,'rem',96], 'control.padding-inline'=>[1,'rem',64],
            'control.border-width'=>[1,'px',8],
        ] as $id=>[$value, $unit, $max]) {
            $schema[$id] = ['level'=>'foundation', 'default'=>(object)compact('value', 'unit'),
                'css'=>'--atf-'.str_replace('.', '-', $id), 'units'=>[$unit],
                'min'=>str_starts_with($id, 'font-size.') ? 0.625 : ($id === 'control.height' ? 1.5 : 0),
                'max'=>$unit === 'rem' ? $max / 16 : $max] + $dimension;
        }
        foreach ([
            'button.radius'=>['radius.sm', 'radius.md', '--atf-family-button-radius'],
            'card.radius'=>['radius.lg', 'radius.md', '--atf-family-card-radius'],
            'component.gap'=>['space.4', 'space.3', '--atf-component-gap'],
        ] as $id=>[$ref, $alternative, $css]) {
            $schema[$id] = ['level'=>'components', 'default'=>(object)['ref'=>$ref], 'css'=>$css,
                'references'=>[$ref, $alternative], 'units'=>['rem'], 'min'=>0, 'max'=>6] + $dimension;
        }
        $schema['button.text'] = ['level'=>'components', 'default'=>(object)['ref'=>'color.accent-contrast'],
            'css'=>'--atf-family-button-text', 'references'=>['color.accent-contrast','color.text'], 'palette'=>true] + $color;
        $schema['typography.line-height'] = ['level'=>'semantic', 'type'=>'number', 'default'=>1.5,
            'css'=>'--atf-line-height', 'min'=>1, 'max'=>2.5, 'scopes'=>[], 'references'=>[], 'palette'=>false];
        $schema['control.disabled-opacity'] = ['level'=>'components', 'type'=>'number', 'default'=>0.6,
            'css'=>'--atf-ui-disabled-opacity', 'min'=>0.35, 'max'=>1, 'scopes'=>[], 'references'=>[], 'palette'=>false];

        // Context targets are trusted selectors, never identifiers from the patch or the package.
        foreach ([
            'background.tint'=>['background', '.atf-background-layer', 'color.surface', '--atf-bg-tint'],
            'header.accent'=>['header', '.atf-header-zones', 'color.accent', '--atf-theme-accent'],
            'personal.accent'=>['personal', '[data-atf-token-scope="personal"]', 'color.accent', '--atf-color-accent'],
            'element.accent'=>['element', '[data-atf-token-scope="element"][data-element][data-element-surface]',
                'color.accent', '--atf-color-accent'],
            'modal.surface'=>['context', '.modal', 'color.surface-raised', '--atf-color-surface'],
            'button.accent'=>['variant', '[data-atf-component].atf-button--accent', 'color.accent', '--atf-family-button-surface'],
            'button.hover'=>['state', '[data-atf-component].atf-button:is(:hover,[data-atf-state~="hover"])',
                'color.surface-raised', '--atf-family-button-surface'],
        ] as $id=>[$scope, $target, $ref, $css]) {
            $schema['context.'.$id] = ['level'=>'context', 'default'=>(object)['ref'=>$ref],
                'target'=>$target, 'css'=>$css, 'references'=>[$ref], 'scopes'=>[$scope], 'palette'=>true] + $color;
        }
        return $schema;
    }

    /** Editor metadata for a known token. Never accepts schema from the request. */
    public function definitions(): array
    {
        return $this->schema;
    }

    /** Convert values from the ACP text fields or a typed JSON patch, then validate the assignment. */
    public function editValue(string $id, mixed $value): mixed
    {
        $rule = $this->schema[$id] ?? throw new DomainException('atf.unknown_token');
        if (is_array($value)) $value = (object)$value;
        if (isset($rule['target']) && $value === 'disable') return (object)['$op'=>'disable'];
        if ($value instanceof stdClass && ($value->{'$op'} ?? null) === 'disable'
            && count((array)$value) === 1 && isset($rule['target'])) return $value;
        if (is_string($value)) {
            if (in_array($value, $rule['references'], true)) {
                $value = (object)['ref'=>$value];
            } elseif ($rule['type'] === 'dimension'
                && preg_match('/^([0-9]+(?:\.[0-9]+)?)([a-z]+)$/D', $value, $match)) {
                $value = (object)['value'=>(float)$match[1], 'unit'=>$match[2]];
            } elseif ($rule['type'] === 'boolean' && in_array($value, ['true','false'], true)) {
                $value = $value === 'true';
            } elseif ($rule['type'] === 'number' && preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D', $value)) {
                $value = (float)$value;
            }
        }
        return $this->assignment($id, $value);
    }

    /** Package payloads hold resolved literals, never references or operations. */
    public function validatePackage(stdClass $tokens): void
    {
        foreach ($this->schema as $id=>$rule) {
            if (!empty($rule['legacyRequired']) && !property_exists($tokens, $id)) {
                throw new DomainException('atf.package_tokens');
            }
        }
        foreach ($tokens as $id=>$value) {
            $rule = $this->schema[$id] ?? throw new DomainException('atf.package_token');
            if (!$this->validResolved($rule, $value)) throw new DomainException('atf.package_token');
        }
    }

    public static function display(mixed $value): string
    {
        if ($value instanceof stdClass) {
            if (($value->{'$op'} ?? null) === 'disable') return 'disable';
            return $value->ref ?? (isset($value->unit, $value->value)
                ? json_encode($value->value, JSON_THROW_ON_ERROR).$value->unit : '');
        }
        return is_bool($value) || is_float($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string)$value;
    }

    public static function source(array $provenance): string
    {
        return $provenance['reference'] === null ? $provenance['source']
            : $provenance['source'].' → '.$provenance['reference'].' → '.$provenance['valueSource'];
    }

    /** $lineage is Family::lineage(). Each overlay is an ID => literal/reference map. */
    public function resolve(array $lineage, array $overlays = []): array
    {
        if (array_diff(array_keys($overlays), self::SCOPES)) {
            throw new DomainException('atf.unknown_scope');
        }
        $values = $origins = [];
        foreach ($this->schema as $id => $rule) {
            $values[$id] = $this->assignment($id, $rule['default']);
            $origins[$id] = 'base';
        }
        $resolved = null;
        foreach ($lineage as $family) {
            $config = $family->config();
            $prior = $values;
            $sources = $origins;
            foreach (['foundation', 'semantic', 'family', 'components', 'context'] as $group) {
                $entries = $config->tokens->$group;
                foreach ($entries as $id => $value) {
                    $rule = $this->schema[$id] ?? throw new DomainException('atf.unknown_token');
                    if ($group !== $rule['level'] && !($group === 'family'
                        && in_array($rule['level'], ['foundation', 'semantic'], true))) {
                        throw new DomainException('atf.token_level');
                    }
                    if ($value instanceof stdClass && property_exists($value, '$op')) {
                        $op = $value->{'$op'};
                        if (in_array($op, ['inherit', 'reset'], true) && count((array)$value) === 1) {
                            $values[$id] = $prior[$id];
                            $origins[$id] = $sources[$id];
                            continue;
                        }
                        if ($op === 'disable' && count((array)$value) === 1 && isset($rule['target'])) {
                            $values[$id] = null;
                            $origins[$id] = $config->id.'@'.$family->revision;
                            continue;
                        }
                        if (!in_array($op, ['override', 'replace'], true) || !property_exists($value, 'value')
                            || count((array)$value) !== 2) {
                            throw new DomainException('atf.token_operation');
                        }
                        $value = $value->value;
                    }
                    $values[$id] = $this->assignment($id, $value);
                    $origins[$id] = $config->id.'@'.$family->revision;
                }
            }
            // Every revision must be valid on its own, before further overrides.
            $resolved = $this->resolveValues($values, $origins);
        }
        $hasOverlay = false;
        foreach (self::SCOPES as $scope) {
            if (array_key_exists($scope, $overlays) && !is_array($overlays[$scope])) {
                throw new DomainException('atf.invalid_scope');
            }
            foreach ($overlays[$scope] ?? [] as $id => $value) {
                $rule = $this->schema[$id] ?? throw new DomainException('atf.unknown_token');
                if (!in_array($scope, $rule['scopes'], true) || ($scope === 'palette' && (empty($rule['palette']) || !is_string($value)))) {
                    throw new DomainException('atf.forbidden_scope');
                }
                $values[$id] = $this->assignment($id, $value);
                $origins[$id] = $scope;
                $hasOverlay = true;
            }
        }
        return !$hasOverlay && $resolved !== null ? $resolved : $this->resolveValues($values, $origins);
    }

    private function resolveValues(array $values, array $origins): array
    {
        $dependents = $result = $visiting = $palette = $provenance = [];
        $visit = function (string $id) use (&$visit, &$result, &$visiting, &$dependents, &$palette, &$provenance, $values, $origins) {
            if (array_key_exists($id, $result)) {
                return $result[$id];
            }
            if (isset($visiting[$id]) || count($visiting) >= 64) {
                throw new TokenException('atf.token_cycle_or_depth', array_keys($visiting));
            }
            $visiting[$id] = true;
            $rule = $this->schema[$id];
            $value = $values[$id];
            $palette[$id] = $origins[$id] === 'palette';
            $provenance[$id] = ['source' => $origins[$id], 'reference' => null, 'valueSource' => $origins[$id]];
            if ($value instanceof stdClass && property_exists($value, 'ref')) {
                $ref = $value->ref;
                $value = $visit($ref);
                $dependents[$ref][] = $id;
                $provenance[$id]['reference'] = $ref;
                $provenance[$id]['valueSource'] = $provenance[$ref]['valueSource'];
                $palette[$id] = $palette[$id] || $palette[$ref];
                if ($palette[$id] && empty($rule['palette'])) {
                    throw new TokenException('atf.palette_leak', [$id,$ref]);
                }
            }
            if (!$this->validResolved($rule, $value)) {
                throw new TokenException('atf.invalid_literal', [$id]);
            }
            unset($visiting[$id]);
            return $result[$id] = $value;
        };
        foreach (array_keys($values) as $id) {
            $visit($id);
        }
        ksort($result);
        ksort($provenance);
        return ['values' => $result, 'origins' => $origins, 'dependents' => $dependents, 'provenance' => $provenance];
    }

    private function assignment(string $id, mixed $value): mixed
    {
        $rule = $this->schema[$id];
        if ($value instanceof stdClass && property_exists($value, 'ref')) {
            $ref = $value->ref;
            if (!is_string($ref) || count((array)$value) !== 1 || !isset($this->schema[$ref])
                || !in_array($ref, $rule['references'], true) || $this->schema[$ref]['type'] !== $rule['type']
                || self::LEVELS[$this->schema[$ref]['level']] > self::LEVELS[$rule['level']]
                || (isset($this->schema[$ref]['target'])
                    && $this->schema[$ref]['target'] !== ($rule['target'] ?? null))) {
                throw new TokenException('atf.invalid_reference', [$id]);
            }
        } elseif (!self::valid($rule, $value)) {
            throw new TokenException('atf.invalid_literal', [$id]);
        }
        return $value;
    }

    private function validResolved(array $rule, mixed $value): bool
    {
        return ($value === null && isset($rule['target'])) || self::valid($rule, $value);
    }

    private static function valid(array $rule, mixed $value): bool
    {
        return match ($rule['type']) {
            'color' => is_string($value) && preg_match('/^#[a-f0-9]{6}(?:[a-f0-9]{2})?$/iD', $value) === 1,
            'boolean' => is_bool($value),
            'number' => (is_int($value) || is_float($value)) && is_finite($value)
                && $value >= $rule['min'] && $value <= $rule['max'],
            'dimension' => $value instanceof stdClass && count((array)$value) === 2
                && in_array($value->unit ?? null, $rule['units'], true)
                && self::valid(['type' => 'number'] + $rule, $value->value ?? null),
            'asset', 'material', 'typography', 'border', 'shadow', 'gradient', 'motion', 'composite' =>
                is_string($value) && in_array($value, $rule['approvedIds'], true),
            default => false,
        };
    }
}
