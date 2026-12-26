<?php
declare(strict_types=1);

namespace ATF\Runtime;

use ATF\Assets\Compatibility;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/Compatibility.php';

/** View model input is a verified build index, never request-supplied choices. */
final class Appearance
{
    public static function resolve(array $index, string $default, ?array $account, array $guest, bool $reduced): array
    {
        $saved = $account ?? $guest;
        $requested = $saved['selected'] ?? null;
        $slug = is_string($requested) && isset($index[$requested]) ? $requested : $default;
        $family = $index[$slug] ?? throw new DomainException('atf.missing_base');
        $preferences = $saved['families'][$slug] ?? [];
        $matrix = $family['matrix'];
        $choices = $ids = $legacy = [];
        foreach ($matrix as $id => $row) {
            if ($row['familyId'] !== $family['id'] || !$row['selectable'] || !$row['technical']
                || $row['artistic'] !== 'compatible') continue;
            $role = $row['role'];
            $uuid = $row['portableId'];
            if (isset($choices[$role][$uuid])) throw new DomainException('atf.ambiguous_choice');
            $choices[$role][$uuid] = $id;
            if (is_string($row['legacyKey'] ?? null)) $legacy[$role]['legacy.'.$role.'.'.$row['legacyKey']] = $id;
        }
        if (!empty($family['allowNoBackground'])) $choices['background']['none'] = null;
        $resources = $preferences['resources'] ?? [];
        foreach (['palette','background','header'] as $role) {
            if (!is_array($resources) || !array_key_exists($role, $resources)) {
                $key = $preferences['pendingLegacyResources'][$role] ?? null;
                if (is_string($key)) $ids[$role] = $legacy[$role][$key] ?? -1;
                continue;
            }
            $uuid = $resources[$role];
            if ($role === 'background' && ($uuid === 'none' || $uuid === null)) {
                $ids[$role] = null;
            } else {
                $ids[$role] = is_string($uuid) ? ($choices[$role][$uuid] ?? -1) : -1;
            }
        }
        $resolved = Compatibility::resolve($family['id'], $matrix, $family['defaults'], $ids,
            $family['allowNoBackground'] ?? false, !empty($family['stockPresentation']));
        $motion = $saved['global']['motion'] ?? 'moderate';
        if ($reduced || !in_array($motion, ['full','moderate','minimal'], true)) $motion = 'minimal';
        return ['family'=>$slug, 'choices'=>$choices, 'saved'=>$saved, 'motion'=>$motion,
            'effective'=>$resolved['effective'], 'fallbacks'=>$resolved['fallbacks']];
    }
}
