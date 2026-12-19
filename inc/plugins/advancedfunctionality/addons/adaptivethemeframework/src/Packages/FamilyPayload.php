<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Components\Layout;
use ATF\Components\Recipe;
use ATF\Components\VisualContract;
use ATF\Families\Family;
use ATF\Tokens\Resolver;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/Layout.php';
require_once dirname(__DIR__).'/Components/Recipe.php';

final class FamilyPayload
{
    public static function export(object $db, array $view): array
    {
        $config = $view['resolved'];
        if ($config->extensions->css || $config->extensions->javascript || (array)$config->templates
            || isset($config->defaults->fonts) || (array)$config->responsive
            || (array)$config->policies->personalAppearance || (array)$config->policies->elementTheme) {
            throw new DomainException('atf.package_unsupported_fields');
        }
        $dependencies = [];
        foreach (['palette','background','header'] as $role) {
            if (!isset($config->defaults->$role)) continue;
            $id = (int)$config->defaults->$role;
            $p = TABLE_PREFIX;
            $row = $db->fetch_array($db->write_query("SELECT r.portable_id,v.digest FROM {$p}af_atf_resource_revisions v
                JOIN {$p}af_atf_resources r ON v.resource_id=r.id WHERE v.id={$id} AND r.type='{$role}'
                AND v.status IN ('validated','available') AND r.state NOT IN ('archived','quarantined')"));
            if (!$row) throw new DomainException('atf.package_dependency');
            $dependencies[] = ['role'=>$role,'id'=>$row['portable_id'],'digest'=>$row['digest'],'required'=>true];
        }
        $data = (object)['tokens'=>$view['tokens']['values'], 'materials'=>$config->materials,
            'frames'=>$config->frames, 'animations'=>$config->animations, 'components'=>$config->components];
        $payload = \ATF\Build\Compiler::canonicalJson($data);
        self::validate(json_decode($payload, false, 32, JSON_THROW_ON_ERROR));
        return [$payload,$dependencies];
    }

    public static function validate(object $data): void
    {
        if (count((array)$data) !== 5) throw new DomainException('atf.family_sections');
        foreach (['tokens','materials','frames','animations','components'] as $section) {
            if (!(($data->$section ?? null) instanceof \stdClass)) throw new DomainException('atf.family_section');
        }
        $schema = Resolver::core();
        if (count((array)$data->tokens) !== count($schema)) throw new DomainException('atf.package_tokens');
        foreach ($schema as $key=>$rule) {
            if (!is_string($data->tokens->$key ?? null) || !preg_match('/^#[a-f0-9]{6}(?:[a-f0-9]{2})?$/iD', $data->tokens->$key)) {
                throw new DomainException('atf.package_token');
            }
        }
        if (count((array)$data->materials) !== count((array)$data->animations)) throw new DomainException('atf.package_recipes');
        foreach ($data->materials as $name=>$material) {
            $effect = $data->animations->$name ?? throw new DomainException('atf.package_effect');
            if (count((array)$material) !== 4 || count((array)$effect) !== 7) throw new DomainException('atf.package_recipe');
            Recipe::validate($name, $material, $effect);
        }
        foreach ($data->frames as $role=>$frame) {
            if (!is_string($frame->recipe ?? null) || !isset($data->materials->{$frame->recipe})
                || !is_int($frame->width ?? null) || !is_int($frame->height ?? null)
                || count((array)$frame) !== 5 || count((array)$frame->passport) !== 4) {
                throw new DomainException('atf.package_frame');
            }
            $passport = json_decode(json_encode($frame->passport, JSON_THROW_ON_ERROR), true, 12, JSON_THROW_ON_ERROR);
            foreach ($passport['pieces'] ?? [] as $piece) {
                if (!is_array($piece) || ($piece['material'] ?? null) !== $frame->recipe
                    || array_diff(array_keys($piece), ['part','mode','layer','viewBox','bounds','anchors','thickness','phase','material'])) {
                    throw new DomainException('atf.package_piece');
                }
            }
            \ATF\Frames\Geometry::inspect($role, $frame->family, $passport, $frame->width, $frame->height);
        }
        $catalog = VisualContract::catalog();
        foreach ($data->components as $id=>$component) {
            if (!isset($component->layout) || count((array)$component) !== 1) throw new DomainException('atf.package_layout');
            Layout::css('import', $id, $component->layout, $catalog);
        }
    }

    public static function dependencies(object $db, array $dependencies): array
    {
        if (!array_is_list($dependencies) || count($dependencies) > 3) throw new DomainException('atf.package_links');
        $links = [];
        foreach ($dependencies as $dependency) {
            $role = $dependency['role'] ?? '';
            $uuid = $dependency['id'] ?? '';
            $digest = $dependency['digest'] ?? '';
            if (!in_array($role, ['palette','background','header'], true) || isset($links[$role])
                || !is_string($uuid) || !preg_match('/^[a-f0-9-]{36}$/D', $uuid)
                || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)
                || count($dependency) !== 4 || ($dependency['required'] ?? false) !== true) {
                throw new DomainException('atf.package_link');
            }
            $p = TABLE_PREFIX;
            $row = $db->fetch_array($db->write_query("SELECT v.id FROM {$p}af_atf_resource_revisions v
                JOIN {$p}af_atf_resources r ON v.resource_id=r.id WHERE r.portable_id='{$uuid}' AND r.type='{$role}'
                AND v.digest='{$digest}' AND v.status='available' AND r.state NOT IN ('archived','quarantined') LIMIT 1"));
            if (!$row) throw new DomainException('atf.package_missing_dependency');
            $links[$role] = (int)$row['id'];
        }
        return $links;
    }
}
