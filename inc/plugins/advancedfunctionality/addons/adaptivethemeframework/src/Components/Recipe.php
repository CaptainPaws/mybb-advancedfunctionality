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
        foreach (['duration'=>[200,10000],'delay'=>[0,5000],'intensity'=>[0,100],'iterations'=>[1,10]] as $key=>[$min,$max]) {
            if (!is_int($effect->$key ?? null) || $effect->$key < $min || $effect->$key > $max) {
                throw new DomainException('atf.effect_budget');
            }
        }
    }

    public static function apply(object $config, array $input): void
    {
        $name = $input['recipe'];
        $material = (object)array_intersect_key($input, array_flip(['mode','base','highlight','shadow']));
        $effect = (object)array_intersect_key($input, array_flip(['duration','delay','intensity','iterations','easing','direction','trigger']));
        self::validate($name, $material, $effect);
        $role = $input['frameRole'];
        if (!in_array($role, Geometry::ROLES, true)) throw new DomainException('atf.frame_role');
        if ($input['remove']) {
            unset($config->frames->$role);
            return;
        }
        $pieces = json_decode($input['pieces'], true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($pieces) || !array_is_list($pieces) || count($pieces) > 128) {
            throw new DomainException('atf.frame_pieces');
        }
        foreach ($pieces as $index=>$piece) {
            if (!is_array($piece) || array_diff(array_keys($piece),
                ['part','mode','layer','viewBox','bounds','anchors','thickness','phase'])) {
                throw new DomainException('atf.frame_fields');
            }
            $pieces[$index]['material'] = $name;
        }
        $passport = ['role'=>$role, 'safeInsets'=>$input['insets'], 'overflow'=>$input['overflow'], 'pieces'=>$pieces];
        Geometry::inspect($role, $input['family'], $passport, $input['width'], $input['height']);
        $config->materials->$name = $material;
        $config->animations->$name = $effect;
        $config->frames->$role = (object)['family'=>$input['family'],'width'=>$input['width'],'height'=>$input['height'],
            'recipe'=>$name, 'passport'=>(object)$passport];
    }

    public static function paint(object $material): string
    {
        return match ($material->mode) {
            'solid'=>$material->base,
            'metal'=>"linear-gradient(155deg,{$material->shadow},{$material->highlight} 35%,{$material->base} 48%,{$material->shadow})",
            'wood'=>"repeating-linear-gradient(5deg,{$material->base},{$material->shadow} 6px,{$material->highlight} 7px,{$material->base} 12px)",
        };
    }
}
