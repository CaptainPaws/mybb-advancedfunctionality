<?php
declare(strict_types=1);

namespace ATF\Tokens;

use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }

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
        return $schema;
    }

    /** Editor metadata for a known token. Never accepts schema from the request. */
    public function definitions(): array
    {
        return $this->schema;
    }

    /** $lineage is Family::lineage(). Each overlay is an ID => literal/reference map. */
    public function resolve(array $lineage, array $overlays = []): array
    {
        if (array_diff(array_keys($overlays), self::SCOPES)) {
            throw new DomainException('atf.unknown_scope');
        }
        $values = $origins = $dependents = $result = $visiting = $palette = $provenance = [];
        foreach ($this->schema as $id => $rule) {
            $values[$id] = $this->assignment($id, $rule['default']);
            $origins[$id] = 'base';
        }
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
        }
        foreach (self::SCOPES as $scope) {
            if (array_key_exists($scope, $overlays) && !is_array($overlays[$scope])) {
                throw new DomainException('atf.invalid_scope');
            }
            foreach ($overlays[$scope] ?? [] as $id => $value) {
                $rule = $this->schema[$id] ?? throw new DomainException('atf.unknown_token');
                if (!in_array($scope, $rule['scopes'], true) || ($scope === 'palette' && empty($rule['palette']))) {
                    throw new DomainException('atf.forbidden_scope');
                }
                $values[$id] = $this->assignment($id, $value);
                $origins[$id] = $scope;
            }
        }
        $visit = function (string $id) use (&$visit, &$result, &$visiting, &$dependents, &$palette, &$provenance, $values, $origins) {
            if (array_key_exists($id, $result)) {
                return $result[$id];
            }
            if (isset($visiting[$id]) || count($visiting) >= 64) {
                throw new DomainException('atf.token_cycle_or_depth');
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
                    throw new DomainException('atf.palette_leak');
                }
            }
            if (!self::valid($rule, $value)) {
                throw new DomainException('atf.invalid_literal');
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
                || self::LEVELS[$this->schema[$ref]['level']] > self::LEVELS[$rule['level']]) {
                throw new DomainException('atf.invalid_reference');
            }
        } elseif (!self::valid($rule, $value)) {
            throw new DomainException('atf.invalid_literal');
        }
        return $value;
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
