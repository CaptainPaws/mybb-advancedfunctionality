<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Compile/ACP only. Decisions are bound to an exact family and resource revision. */
final class Compatibility
{
    public const ROLES = ['palette', 'background', 'header'];

    public function __construct(private readonly Catalog $catalog) {}

    public static function compareChoices(array $a, array $b): int
    {
        return ($a['choiceOrder'] ?? 1000) <=> ($b['choiceOrder'] ?? 1000)
            ?: strcasecmp($a['name'] ?? $a['slug'], $b['name'] ?? $b['slug'])
            ?: strcmp($a['slug'], $b['slug']);
    }

    /** Input rows are server-owned validation and administrative review records. */
    public function matrix(int $family, bool $forBuild = false, ?array $revisions = null): array
    {
        if ($family < 1) {
            throw new DomainException('atf.family_id');
        }
        $result = [];
        $reviews = $this->catalog->reviews($family,$revisions);
        $roots = array_filter($reviews, static fn(array $row): bool => $row['technical'] === 'valid');
        $eligible = $this->catalog->eligibility(array_column($roots, 'revisionId'), $forBuild);
        foreach ($reviews as $row) {
            if (($row['familyId'] ?? null) !== $family) {
                continue;
            }
            $id = $row['revisionId'] ?? null;
            $role = $row['role'] ?? null;
            if (!is_int($id) || $id < 1 || !in_array($role, Catalog::TYPES, true) || isset($result[$id])) {
                throw new DomainException('atf.compatibility_record');
            }
            $technical = ($row['technical'] ?? null) === 'valid' && ($eligible[$id] ?? false);
            $art = $row['artistic'] ?? 'unreviewed';
            if (!in_array($art, ['compatible', 'incompatible', 'unreviewed'], true)) {
                throw new DomainException('atf.artistic_status');
            }
            $result[$id] = ['familyId' => $family, 'role' => $role, 'slug' => $row['slug'], 'portableId' => $row['portableId'], 'technical' => $technical,
                'name'=>$row['name'], 'choiceOrder'=>$row['order'],
                'legacyKey'=>$row['legacyKey'], 'recommendedPalette'=>$row['recommendedPalette'], 'palettePatch'=>$row['palettePatch'], 'artistic' => $art, 'reason' => $row['reason'] ?? null,
                'selectable' => $technical && $art === 'compatible' && ($row['enabled'] ?? false) === true];
            $result[$id] += array_intersect_key($row, array_flip(['resourceId','accent','editVersion','enabled']));
        }
        return $result;
    }

    public static function recommendation(array $matrix, int $background): ?int
    {
        $id = $matrix[$background]['recommendedPalette'] ?? 0;
        $palette = $matrix[$id] ?? [];
        return ($matrix[$background]['role'] ?? null) === 'background'
            && ($matrix[$background]['selectable'] ?? false)
            && ($palette['role'] ?? null) === 'palette' && ($palette['selectable'] ?? false) ? $id : null;
    }

    public function verifyDefaults(int $family, array $defaults, bool $allowNoBackground = false, bool $packaged = false): array
    {
        return self::resolve($family, $this->matrix($family, true), $defaults, [], $allowNoBackground, $packaged)['effective'];
    }

    /** Runtime input must be a trusted, precomputed family matrix, never HTTP data. */
    public static function resolve(int $family, array $matrix, array $defaults, array $saved,
        bool $allowNoBackground = false, bool $packaged = false): array
    {
        $effective = $fallbacks = [];
        foreach (self::ROLES as $role) {
            $allowed = static function (mixed $id) use ($role, $family, $matrix, $allowNoBackground): bool {
                if ($id === null) {
                    return $role === 'background' && $allowNoBackground;
                }
                if (!is_int($id) || $id < 1 || !isset($matrix[$id])) {
                    return false;
                }
                $entry = $matrix[$id];
                return $entry['familyId'] === $family && $entry['role'] === $role
                    && $entry['technical'] === true && $entry['artistic'] === 'compatible'
                    && $entry['selectable'] === true;
            };
            if ($packaged && !isset($defaults[$role])) unset($defaults[$role]);
            if ((!array_key_exists($role, $defaults) && !$packaged)
                || (array_key_exists($role, $defaults) && !$allowed($defaults[$role]))) {
                throw new DomainException('atf.invalid_default.'.$role);
            }
            if (array_key_exists($role, $defaults)) $effective[$role] = $defaults[$role];
            if (array_key_exists($role, $saved)) {
                if ($allowed($saved[$role])) {
                    $effective[$role] = $saved[$role];
                } else {
                    $fallbacks[$role] = 'atf.preference_unavailable';
                }
            }
        }
        return ['saved' => $saved, 'effective' => $effective, 'fallbacks' => $fallbacks];
    }

    public static function palette(array $shared, array $overrides, int $family): array
    {
        $patch = $overrides[$family] ?? [];
        if (!is_array($patch)) {
            throw new DomainException('atf.palette_patch');
        }
        $merged = array_replace($shared, $patch);
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $resolver = new \ATF\Tokens\Resolver(\ATF\Tokens\Resolver::core());
        $resolved = $resolver->resolve([], ['palette' => $merged]);
        return array_intersect_key($resolved['values'], $merged);
    }

    /** Adapter reference only. The AFN provider retains content, links, visibility and ordering. */
    public static function headerReference(int $appearance, int $snapshot, string $digest): array
    {
        if ($appearance < 1 || $snapshot < 1 || !preg_match('/^[0-9a-f]{64}$/D', $digest)) {
            throw new DomainException('atf.header_reference');
        }
        return ['appearanceRevision' => $appearance, 'afnSnapshot' => $snapshot, 'afnDigest' => $digest];
    }
}
