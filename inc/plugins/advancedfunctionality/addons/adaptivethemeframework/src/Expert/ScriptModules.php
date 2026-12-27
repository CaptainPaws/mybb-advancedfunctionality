<?php
declare(strict_types=1);

namespace ATF\Expert;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class ScriptModules
{
    public const MAX_SOURCE = 32768;
    public const MAX_MODULES = 8;
    public const PAGES = ['all','index','forumdisplay','showthread','member','disabled'];

    public static function save(Storage $storage, array $previous, array $ids, array $sources,
        array $pages = [], array $purposes = [], array $titles = []): array
    {
        if (count($ids) > self::MAX_MODULES || array_keys($ids) !== array_keys($sources)) {
            throw new DomainException('atf.script_limit');
        }
        $byId = [];
        foreach ($previous as $module) $byId[$module->id] = $module;
        $pending = $seen = [];
        foreach ($ids as $key=>$id) {
            $source = $sources[$key];
            if ($id === '' && $source === '') continue;
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $id) || isset($seen[$id])
                || !is_string($source) || $source === '' || str_contains($source, "\0")
                || !preg_match('//u', $source) || strlen($source) > self::MAX_SOURCE) {
                throw new DomainException('atf.script_module');
            }
            $page = $pages[$key] ?? ($byId[$id]->page ?? 'all');
            $purpose = $purposes[$key] ?? ($byId[$id]->purpose ?? '');
            $title = $titles[$key] ?? ($byId[$id]->title ?? '');
            if (!in_array($page,self::PAGES,true) || !self::validLabel($purpose,191) || !self::validLabel($title,96)) {
                throw new DomainException('atf.script_module');
            }
            $seen[$id] = true;
            $pending[$id] = [$source,$page,$purpose,$title];
        }
        $modules = [];
        foreach ($pending as $id=>[$source,$page,$purpose,$title]) {
            $digest = hash('sha256',$source);
            if (($byId[$id]->digest ?? null) === $digest && ($byId[$id]->page ?? 'all') === $page
                && ($byId[$id]->purpose ?? '') === $purpose && ($byId[$id]->title ?? '') === $title) {
                $modules[] = $byId[$id];
                continue;
            }
            $storage->archive($storage->stage($source,self::MAX_SOURCE),$digest);
            $modules[] = (object)['id'=>$id,'digest'=>$digest,'version'=>bin2hex(random_bytes(16)),
                'page'=>$page,'purpose'=>$purpose,'title'=>$title];
        }
        return $modules;
    }

    public static function renew(Storage $storage, array $modules): array
    {
        foreach ($modules as $index=>$module) {
            $module = clone $module;
            $module->version = bin2hex(random_bytes(16));
            self::source($storage,$module);
            $modules[$index] = $module;
        }
        return $modules;
    }

    public static function source(Storage $storage, object $module): string
    {
        if (array_diff_key((array)$module, ['id'=>true,'digest'=>true,'version'=>true,'page'=>true,'purpose'=>true,'title'=>true])
            || !in_array($module->page ?? 'all',self::PAGES,true)
            || !self::validLabel($module->purpose ?? '',191) || !self::validLabel($module->title ?? '',96)
            || !is_string($module->id ?? null)
            || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$module->id) || !is_string($module->digest ?? null)
            || !is_string($module->version ?? null) || !preg_match('/^[a-f0-9]{32}$/D',$module->version)) {
            throw new DomainException('atf.script_module');
        }
        return $storage->readPrivate($module->digest,self::MAX_SOURCE);
    }

    private static function validLabel(mixed $value, int $maximum): bool
    {
        return is_string($value) && !str_contains($value,"\0") && preg_match('//u',$value) === 1
            && mb_strlen($value,'UTF-8') <= $maximum;
    }
}
