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
    public const FINISHES = ['metal','brass','wood','stone','glass','fabric','neon','matte'];
    public const COLORS = ['color.surface','color.surface-raised','color.accent','color.border'];
    public const BLENDS = ['normal','multiply','screen','overlay','soft-light'];
    public const FAMILY_MATERIAL = 'family.surface';
    public const LIBRARY_MATERIAL = 'library.material-';
    public const FILL = ['classic','solid','linear','radial'];
    public const FINISH_NUMBERS = ['focusX'=>50,'focusY'=>50,'textureX'=>50,'textureY'=>50,
        'innerShadow'=>0,'outerShadow'=>0,'glow'=>0];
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
        $source = $request->get_input('materialFinish');
        if ($source !== '') {
            if (strlen($source) > 8192) throw new DomainException('atf.material_surface');
            try {
                $finish = json_decode($source,false,8,JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new DomainException('atf.material_surface');
            }
            if (!$finish instanceof \stdClass) throw new DomainException('atf.material_surface');
            $surface['finish'] = $finish;
        }
        self::validateSurface((object)$surface);
        return $surface;
    }

    public static function record(object $material): object
    {
        $finish = $material->finish ?? null;
        if (!is_array($finish) && !($finish instanceof \stdClass && ($finish->colors ?? null) === [])) return $material;
        $copy = clone $material;
        // Associative decoding of catalog passports can turn an empty color map into a JSON list.
        $copy->finish = is_array($finish) ? (object)$finish : clone $finish;
        if (isset($copy->finish->colors) && is_array($copy->finish->colors)) $copy->finish->colors = (object)$copy->finish->colors;
        if (is_array($copy->finish->stops ?? null)) {
            $copy->finish->stops = array_map(static fn(mixed $stop): mixed => is_array($stop) ? (object)$stop : $stop,$copy->finish->stops);
        }
        return $copy;
    }

    private static function validateSurface(object $material): void
    {
        if (property_exists($material,'finish')) self::validateFinish(self::record($material)->finish);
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

    public static function defaults(): array
    {
        return ['easing'=>'linear','direction'=>'normal','trigger'=>'visible','duration'=>1800,
            'delay'=>0,'intensity'=>0,'iterations'=>1];
    }

    public static function presets(): array
    {
        $specs = [
            'metal'=>['metal','#445263','#dae5eb','#151e2c',55,8,30,0],
            'brass'=>['metal','#8b6635','#e7c986','#392619',55,35,60,0],
            'wood'=>['wood','#593924','#ba8756','#2b1914',8,38,25,0],
            'stone'=>['solid','#675e59','#ada299','#302e34',12,48,32,0],
            'glass'=>['solid','#274b63','#aee6f8','#142735',58,0,15,0],
            'fabric'=>['solid','#554565','#9986a9','#2b2233',6,42,28,0],
            'neon'=>['solid','#142340','#5ffbe0','#031624',28,8,30,58],
            'matte'=>['solid','#454953','#969ea8','#252a31',0,18,14,0],
        ];
        $presets = [];
        foreach ($specs as $name=>[$mode,$base,$highlight,$shadow,$gloss,$roughness,$depth,$glow]) {
            $finish = self::finishDefaults();
            $finish['glow'] = $glow;
            if (in_array($name,['glass','stone','fabric','neon'],true)) {
                $finish['fill'] = $name === 'stone' || $name === 'neon' ? 'radial' : 'linear';
                $finish['stops'] = [['at'=>0,'color'=>$highlight,'source'=>'literal'],
                    ['at'=>38,'color'=>$base,'source'=>'literal'],['at'=>100,'color'=>$shadow,'source'=>'literal']];
            }
            $presets[$name] = compact('mode','base','highlight','shadow','gloss','roughness','depth','finish')
                + ['opacity'=>$name === 'glass' ? 64 : 100, 'noise'=>in_array($name,['stone','fabric','brass'],true) ? 30 : 0,
                    'gradient'=>$name === 'fabric' ? 45 : 155,'textureScale'=>100,'textureRepeat'=>'repeat'];
        }
        return $presets;
    }

    public static function finishDefaults(): array
    {
        return ['fill'=>'classic','blend'=>'normal','stops'=>[
            ['at'=>0,'color'=>'#293545','source'=>'literal'],['at'=>100,'color'=>'#101d2d','source'=>'literal'],
        ],'colors'=>(object)[]] + self::FINISH_NUMBERS;
    }

    private static function colorSource(mixed $source): bool
    {
        if ($source === 'literal') return true;
        if (!is_string($source)) return false;
        [$scope,$token] = array_pad(explode(':',$source,2),2,'');
        return in_array($scope,['family','preset'],true) && in_array($token,self::COLORS,true);
    }

    private static function validateFinish(mixed $finish): void
    {
        if (!$finish instanceof \stdClass || array_diff_key((array)$finish,self::finishDefaults())
            || !in_array($finish->fill ?? null,self::FILL,true)
            || !in_array($finish->blend ?? null,self::BLENDS,true)
            || !is_array($finish->stops ?? null) || !array_is_list($finish->stops)
            || count($finish->stops) < 2 || count($finish->stops) > 8
            || !($finish->colors ?? null) instanceof \stdClass
            || array_diff(array_keys((array)$finish->colors),['base','highlight','shadow'])) {
            throw new DomainException('atf.material_surface');
        }
        foreach ($finish->colors as $source) {
            if (!self::colorSource($source)) throw new DomainException('atf.material_surface');
        }
        foreach ($finish->stops as $stop) {
            if (!$stop instanceof \stdClass || count((array)$stop) !== 3
                || !is_int($stop->at ?? null) || $stop->at < 0 || $stop->at > 100
                || !is_string($stop->color ?? null) || !preg_match('/^#[a-f0-9]{6}$/iD',$stop->color)
                || !self::colorSource($stop->source ?? null)) throw new DomainException('atf.material_surface');
        }
        foreach (self::FINISH_NUMBERS as $field=>$_) {
            if (!is_int($finish->$field ?? null) || $finish->$field < 0 || $finish->$field > 100) {
                throw new DomainException('atf.material_surface');
            }
        }
    }

    private static function color(string $fallback,string $source = 'literal',int $alpha = 100): string
    {
        if (!preg_match('/^#[a-f0-9]{6}$/iD',$fallback) || !self::colorSource($source)) {
            throw new DomainException('atf.material_color');
        }
        $color = $fallback;
        if ($source !== 'literal') {
            [$scope,$token] = explode(':',$source,2);
            $variable = $scope === 'family' ? '--atf-material-family-'.substr($token,6) : '--atf-'.str_replace('.','-',$token);
            $color = 'var('.$variable.','.$fallback.')';
        }
        return $alpha === 100 ? $color : 'color-mix(in srgb,'.$color.' '.$alpha.'%,transparent)';
    }

    public static function channel(object $material,string $key): string
    {
        $material = self::record($material);
        return self::color($material->$key,$material->finish->colors->$key ?? 'literal');
    }

    public static function validate(string $name, object $material, object $effect): void
    {
        if ((!preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $name) && $name !== self::FAMILY_MATERIAL
                && !preg_match('/^library\.material-[1-9][0-9]{0,18}$/D',$name))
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
        if (isset($input['materialSlot'])) {
            if (!\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.build_missing_resource');
            $id = $input['materialRevision'];
            if ($id === 0 && $input['materialSlot'] === 'family') return $input;
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            $catalog = new \ATF\Assets\Catalog($db);
            $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix($family,true,[$id]);
            if (empty($matrix[$id]['selectable']) || $matrix[$id]['role'] !== 'material') {
                throw new DomainException('atf.build_missing_resource');
            }
            $passport = json_decode($catalog->revision($id)['passport_json'],false,64,JSON_THROW_ON_ERROR);
            $material = clone $passport->material;
            $material->resourceRevisionId = $id;
            $material->displayName = $passport->name;
            $texture = $material->texture->resourceRevisionId ?? 0;
            if ($texture) {
                $checked = (new \ATF\Assets\Compatibility($catalog))->matrix($family,true,[$texture]);
                if (empty($checked[$texture]['selectable']) || $checked[$texture]['role'] !== 'texture') {
                    throw new DomainException('atf.build_missing_resource');
                }
            }
            return $input + ['material'=>$material, 'effect'=>$passport->effect];
        }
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
        if (isset($input['materialSlot'])) {
            if (!$input['materialRevision']) {
                unset($config->materials->$name,$config->animations->$name);
                return;
            }
            self::validate($name,$input['material'],$input['effect']);
            $config->materials->$name = $input['material'];
            $config->animations->$name = $input['effect'];
            return;
        }
        $material = (object)array_intersect_key($input, array_flip(array_merge(['mode','base','highlight','shadow','textureRepeat','finish'], self::SURFACE)));
        if (isset($input['materialReference'])) {
            $material = self::record((object)$input['materialReference']);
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

    public static function paint(object $material, string $texture = ''): string
    {
        $material = self::record($material);
        self::validateSurface($material);
        $finish = $material->finish ?? null;
        $alpha = $finish ? ($material->opacity ?? 100) : 100;
        $colors = [];
        foreach (['base','highlight','shadow'] as $key) {
            $colors[$key] = self::color($material->$key,$finish->colors->$key ?? 'literal',$alpha);
        }
        ['base'=>$base,'highlight'=>$highlight,'shadow'=>$shadow] = $colors;
        $angle = $material->gradient ?? 155;
        $fallback = match ($finish->fill ?? 'classic') {
            'solid'=>$base,
            'linear','radial'=>self::gradient($finish,$angle,$alpha),
            default=>match ($material->mode) {
                'solid'=>$base,
                'metal'=>"linear-gradient(155deg,$shadow,$highlight 35%,$base 48%,$shadow)",
                'wood'=>"repeating-linear-gradient(5deg,$base,$shadow 6px,$highlight 7px,$base 12px)",
                default=>throw new DomainException('atf.material_mode'),
            },
        };
        $layers = [];
        if ($material->gloss ?? 0) {
            $gloss = self::color($material->highlight,$finish->colors->highlight ?? 'literal',(int)round($material->gloss*$alpha/100));
            $layers[] = "linear-gradient({$angle}deg,transparent,$gloss,transparent)";
        }
        if ($material->noise ?? 0) {
            $noise = self::color($material->shadow,$finish->colors->shadow ?? 'literal',(int)round($material->noise*$alpha/200));
            $unit = max(2,(int)round(($material->textureScale ?? 100)/40)).'px';
            $layers[] = "repeating-conic-gradient($noise 0% 25%,transparent 0% 50%) 0 0 / $unit $unit";
        }
        if ($material->roughness ?? 0) {
            $roughness = self::color($material->shadow,$finish->colors->shadow ?? 'literal',(int)round($material->roughness*$alpha/200));
            $layers[] = "repeating-linear-gradient({$angle}deg,transparent 0 4px,$roughness 4px 5px)";
        }
        if ($texture !== '' && $alpha > 0) {
            $x = $finish->textureX ?? 50;
            $y = $finish->textureY ?? 50;
            $scale = $material->textureScale ?? 100;
            $repeat = $material->textureRepeat ?? 'repeat';
            if ($finish && $alpha < 100) $texture = "-webkit-cross-fade($texture,linear-gradient(transparent,transparent),".(100-$alpha)."%)";
            $layers[] = "$texture $x% $y% / $scale% auto $repeat";
        }
        return implode(',', [...$layers,$fallback]);
    }

    private static function gradient(object $finish,int $angle,int $alpha): string
    {
        $stops = $finish->stops;
        usort($stops,static fn(object $a,object $b): int => $a->at <=> $b->at);
        $values = array_map(static fn(object $stop): string => self::color($stop->color,$stop->source,$alpha).' '.$stop->at.'%', $stops);
        $prefix = $finish->fill === 'radial' ? "radial-gradient(at {$finish->focusX}% {$finish->focusY}%," : "linear-gradient({$angle}deg,";
        return $prefix.implode(',',$values).')';
    }

    public static function decoration(object $material,string $edge = ''): string
    {
        $material = self::record($material);
        self::validateSurface($material);
        $depth = $material->depth ?? 0;
        $shadows = $edge === '' ? [] : ['inset 0 0 0 2px '.self::color($edge)];
        if (!isset($material->finish)) {
            $shadows[] = 'inset 0 '.round($depth/8,2).'px '.round($depth/3,2).'px '.self::channel($material,'shadow');
            return 'opacity:'.(($material->opacity ?? 100)/100).';box-shadow:'.implode(',',$shadows).';';
        }
        $finish = $material->finish;
        $dark = self::channel($material,'shadow');
        if ($finish->innerShadow || $depth) {
            $size = max($finish->innerShadow,$depth);
            $shadows[] = 'inset 0 '.round($size/8,2).'px '.round($size/3,2).'px '.$dark;
        }
        if ($finish->outerShadow) $shadows[] = '0 '.round($finish->outerShadow/8,2).'px '.round($finish->outerShadow/3,2).'px '.$dark;
        if ($finish->glow) $shadows[] = '0 0 '.round($finish->glow/3,2).'px '.self::channel($material,'highlight');
        return 'box-shadow:'.($shadows ? implode(',',$shadows) : 'none').';';
    }

    /** Texture references come from the build manifest or a verified ACP derivative. */
    public static function appearance(object $material,string $texture = '',bool $backing = true,string $edge = ''): string
    {
        $material = self::record($material);
        $image = $texture === '' ? '' : af_atf_background_css_url($texture);
        $blend = $material->finish->blend ?? 'normal';
        // The texture is immediately above the fill. Reverse overlying effect counts into the CSS layer list.
        $effects = count(array_filter([$material->gloss ?? 0,$material->noise ?? 0,$material->roughness ?? 0]));
        $modes = $image !== '' ? [...array_fill(0,$effects,'normal'),$blend,'normal'] : ['normal'];
        $decl = self::decoration($material,$edge);
        if (!$backing && !isset($material->finish)) $decl = substr($decl,strpos($decl,';')+1);
        $fallback = $image !== '' && ($material->opacity ?? 100) < 100 ? 'background:'.self::paint($material).';' : '';
        $css = $fallback.'background:'.self::paint($material,$image).';background-blend-mode:'.implode(',',$modes).';'.$decl;
        return $css;
    }

    public static function familyStyles(object $config,string $root,array $textures = []): string
    {
        $material = $config->materials->{self::FAMILY_MATERIAL} ?? null;
        if (!$material) return '';
        $texture = $textures[$material->texture->resourceRevisionId ?? 0] ?? '';
        return $root.'{--atf-frame-background:'.self::paint($material).';}'
            .$root.' .atf-forum-card::before,'.$root.' .atf-forum-card > .atf-forum-card__art{'.self::appearance($material,$texture).'}';
    }
}
