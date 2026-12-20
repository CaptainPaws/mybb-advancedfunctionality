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

    public static function save(Storage $storage, array $previous, array $ids, array $sources): array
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
            $seen[$id] = true;
            $pending[$id] = $source;
        }
        $modules = [];
        foreach ($pending as $id=>$source) {
            $digest = hash('sha256',$source);
            if (($byId[$id]->digest ?? null) === $digest) {
                $modules[] = $byId[$id];
                continue;
            }
            $storage->archive($storage->stage($source,self::MAX_SOURCE),$digest);
            $modules[] = (object)['id'=>$id,'digest'=>$digest,'version'=>bin2hex(random_bytes(16))];
        }
        return $modules;
    }

    public static function source(Storage $storage, object $module): string
    {
        if (count((array)$module) !== 3 || !is_string($module->id ?? null)
            || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$module->id) || !is_string($module->digest ?? null)
            || !is_string($module->version ?? null) || !preg_match('/^[a-f0-9]{32}$/D',$module->version)) {
            throw new DomainException('atf.script_module');
        }
        return $storage->readPrivate($module->digest,self::MAX_SOURCE);
    }
}
