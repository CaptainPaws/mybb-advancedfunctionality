<?php
declare(strict_types=1);

namespace ATF\Components;

use ATF\Frames\Geometry;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Frames/Geometry.php';

final class Recipe
{
    public const EASING = ['linear','ease','ease-in','ease-out','ease-in-out'];
    public const MODES = ['solid','metal','wood'];
    public const TRIGGERS = ['visible','hover','focus'];

    public const SURFACE = ['gloss','roughness','depth','opacity','noise','gradient','textureScale'];
    public const REPEAT = ['repeat','repeat-x','repeat-y','no-repeat'];

    public static function surface(object $request): array
    {
        $surface = [];
        foreach (self::SURFACE as $key) {
            $raw = $request->get_input($key);
            if ($raw === '') continue;
            if (!ctype_digit($raw) || strlen($raw) > 3) throw new DomainException('atf.material_surface');
            $surface[$key] = (int)$raw;
        }
        $repeat = $request->get_input('textureRepeat');
        if ($repeat !== '') $surface['textureRepeat'] = $repeat;
        self::validateSurface((object)$surface);
        return $surface;
    }

    private static function validateSurface(object $material): void
    {
        if (isset($material->textureRepeat) && !in_array($material->textureRepeat,self::REPEAT,true)) {
            throw new DomainException('atf.material_surface');
        }
        foreach (self::SURFACE as $key) {
            if (!property_exists($material, $key)) continue;
            $range = match ($key) {
                'gradient'=>[0,360], 'textureScale'=>[10,400], default=>[0,100],
            };
            if (!is_int($material->$key) || $material->$key < $range[0] || $material->$key > $range[1]) {
                throw new DomainException('atf.material_surface');
            }
        }
    }

    public static function validate(string $name, object $material, object $effect): void
    {
        if (!preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $name)
            || !in_array($material->mode ?? null, self::MODES, true)
            || !in_array($effect->easing ?? null, self::EASING, true)
            || !in_array($effect->trigger ?? null, self::TRIGGERS, true)
            || !in_array($effect->direction ?? null, ['normal','reverse','alternate'], true)) {
            throw new DomainException('atf.recipe');
        }
        foreach (['base','highlight','shadow'] as $key) {
            if (!is_string($material->$key ?? null) || !preg_match('/^#[a-f0-9]{6}$/iD', $material->$key)) {
                throw new DomainException('atf.material_color');
            }
        }
        self::validateSurface($material);
        foreach (['duration'=>[200,10000],'delay'=>[0,5000],'intensity'=>[0,100],'iterations'=>[1,10]] as $key=>[$min,$max]) {
            if (!is_int($effect->$key ?? null) || $effect->$key < $min || $effect->$key > $max) {
                throw new DomainException('atf.effect_budget');
            }
        }
    }

    /** Resolve exact reviewed revisions before changing a draft or rendering its candidate. */
    public static function resolveResources(object $db, int $family, array $input): array
    {
        if ($input['remove']) return $input;
        $references = array_filter(array_intersect_key($input, ['materialRevision'=>true,'recipeRevision'=>true,'frameRevision'=>true,'textureRevision'=>true,'accentRevision'=>true]));
        $pieces = json_decode($input['pieces'],true,24,JSON_THROW_ON_ERROR);
        $geometry = $input['geometry'] === '' ? [] : json_decode($input['geometry'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($geometry) || !is_array($pieces)) throw new DomainException('atf.frame_fields');
        $ornaments = Geometry::libraryIds(['pieces'=>$pieces] + $geometry);
        if (!$references && !$ornaments) return $input;
        if (!\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.build_missing_resource');
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        $catalog = new \ATF\Assets\Catalog($db);
        $compatibility = new \ATF\Assets\Compatibility($catalog);
        $matrix = $compatibility->matrix($family,true,array_values(array_unique([...$references,...$ornaments])));
        foreach (['frameRevision'=>'frame','recipeRevision'=>'recipe','materialRevision'=>'material'] as $key=>$role) {
            if (!isset($references[$key])) continue;
            $id = $references[$key];
            if (empty($matrix[$id]['selectable']) || $matrix[$id]['role'] !== $role) {
                throw new DomainException('atf.build_missing_resource');
            }
            $resource = $catalog->revision($id);
            $passport = json_decode($resource['passport_json'], true, 64, JSON_THROW_ON_ERROR);
            if ($role === 'frame') {
                if (!isset($passport['composition'])) throw new DomainException('atf.frame_fields');
                $input['frameSource'] = $id;
                if (!empty($input['frameLoaded'])) continue;
            }
            $input['materialReference'] = (array)($passport['material'] ?? []) + ['resourceRevisionId'=>$id];
            if ($role !== 'material') {
                $input['effectReference'] = (array)($passport['effect'] ?? []) + ['resourceRevisionId'=>$id];
                if (isset($passport['composition'])) {
                    $frame = $passport['composition'];
                    $map = $frame['passport'];
                    $input['family'] = $frame['family'];
                    $input['width'] = $frame['width'];
                    $input['height'] = $frame['height'];
                    $input['pieces'] = json_encode($map['pieces'],JSON_THROW_ON_ERROR);
                    $input['geometry'] = json_encode(array_intersect_key($map,
                        array_flip(['version','minSize','maxSize','responsive'])),JSON_THROW_ON_ERROR);
                    $input['insets'] = $map['safeInsets'];
                    $input['overflow'] = $map['overflow'];
                    $ornaments = Geometry::libraryIds($map);
                }
            }
        }
        $derived = $ornaments;
        foreach (['texture','color'] as $role) {
            $id = $input['materialReference'][$role]['resourceRevisionId'] ?? 0;
            if ($id) $derived[] = $id;
        }
        $missing = array_diff(array_unique($derived),array_keys($matrix));
        if ($missing) $matrix += $compatibility->matrix($family,true,array_values($missing));
        foreach (['textureRevision'=>'texture','accentRevision'=>'color'] as $key=>$role) {
            $id = $references[$key] ?? $input['materialReference'][$role]['resourceRevisionId'] ?? 0;
            if (!$id) continue;
            if (empty($matrix[$id]['selectable']) || $matrix[$id]['role'] !== $role) {
                throw new DomainException('atf.build_missing_resource');
            }
            $resource = $catalog->revision($id);
            if ($role === 'texture') {
                $input['texture'] = (object)['resourceRevisionId'=>$id];
            } else {
                $passport = json_decode($resource['passport_json'],true,64,JSON_THROW_ON_ERROR);
                $input['color'] = (object)['resourceRevisionId'=>$id,'value'=>$passport['value']];
            }
        }
        foreach ($ornaments as $id) {
            if (empty($matrix[$id]['selectable']) || !in_array($matrix[$id]['role'], ['ornament','svg','image','icon'],true)) {
                throw new DomainException('atf.build_missing_resource');
            }
            $row = $catalog->revision($id);
            $passport = json_decode($row['passport_json'],true,64,JSON_THROW_ON_ERROR);
            $input['library'][$id] = Geometry::libraryResource($id,$passport['media'] ?? [],$passport['decoration'] ?? []);
        }
        return $input;
    }

    public static function apply(object $config, array $input): void
    {
        $name = $input['recipe'];
        $material = (object)array_intersect_key($input, array_flip(array_merge(['mode','base','highlight','shadow','textureRepeat'], self::SURFACE)));
        if (isset($input['materialReference'])) {
            $material = (object)$input['materialReference'];
        }
        if (isset($input['texture'])) $material->texture = $input['texture'];
        if (isset($input['color'])) $material->color = $input['color'];
        $effect = (object)array_intersect_key($input, array_flip(['duration','delay','intensity','iterations','easing','direction','trigger']));
        if (isset($input['effectReference'])) $effect = (object)$input['effectReference'];
        self::validate($name, $material, $effect);
        $role = $input['frameRole'];
        if (!in_array($role, Geometry::ROLES, true)) throw new DomainException('atf.frame_role');
        if ($input['remove']) {
            unset($config->frames->$role);
            return;
        }
        $pieces = json_decode($input['pieces'], true, 24, JSON_THROW_ON_ERROR);
        $raw = $input['geometry'] ?? '';
        $geometry = $raw === '' ? [] : json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($geometry) || array_diff(array_keys($geometry), ['version','minSize','maxSize','responsive'])) {
            throw new DomainException('atf.frame_fields');
        }
        $passport = Geometry::bindMaterial($geometry + ['role'=>$role, 'safeInsets'=>$input['insets'],
            'overflow'=>$input['overflow'], 'pieces'=>$pieces], $name);
        Geometry::plans($role, $input['family'], $passport, $input['width'], $input['height'], $input['library'] ?? []);
        $config->materials->$name = $material;
        $config->animations->$name = $effect;
        $config->frames->$role = (object)(['family'=>$input['family'],'width'=>$input['width'],'height'=>$input['height'],
            'recipe'=>$name, 'passport'=>(object)$passport]
            + (!empty($input['frameSource']) ? ['resourceRevisionId'=>$input['frameSource']] : []));
    }

    public static function paint(object $material): string
    {
        self::validateSurface($material);
        $fallback = match ($material->mode) {
            'solid'=>$material->base,
            'metal'=>"linear-gradient(155deg,{$material->shadow},{$material->highlight} 35%,{$material->base} 48%,{$material->shadow})",
            'wood'=>"repeating-linear-gradient(5deg,{$material->base},{$material->shadow} 6px,{$material->highlight} 7px,{$material->base} 12px)",
        };
        if (!array_intersect(self::SURFACE, array_keys((array)$material))) return $fallback;
        $layers = [];
        $gloss = $material->gloss ?? 0;
        $noise = $material->noise ?? 0;
        $roughness = $material->roughness ?? 0;
        $gradient = $material->gradient ?? 155;
        if ($gloss) $layers[] = 'linear-gradient('.$gradient.'deg,transparent,'.$material->highlight
            .sprintf('%02x',(int)round($gloss*2.55)).',transparent)';
        if ($noise) $layers[] = 'repeating-conic-gradient('.$material->shadow.sprintf('%02x',(int)round($noise*1.28))
            .' 0% 25%,transparent 0% 50%) 0 0 / '.max(2,(int)round(($material->textureScale ?? 100)/40)).'px '
            .max(2,(int)round(($material->textureScale ?? 100)/40)).'px';
        if ($roughness) $layers[] = 'repeating-linear-gradient('.$gradient.'deg,transparent 0 4px,'.$material->shadow
            .sprintf('%02x',(int)round($roughness*1.28)).' 4px 5px)';
        return implode(',', [...$layers,$fallback]);
    }

    public static function decoration(object $material): string
    {
        self::validateSurface($material);
        $depth = $material->depth ?? 0;
        return 'opacity:'.(($material->opacity ?? 100)/100).';box-shadow:inset 0 '.round($depth/8,2).'px '
            .round($depth/3,2).'px '.$material->shadow.';';
    }
}
