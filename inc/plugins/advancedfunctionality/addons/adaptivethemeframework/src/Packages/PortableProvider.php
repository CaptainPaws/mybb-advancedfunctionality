<?php
declare(strict_types=1);

namespace ATF\Packages;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Providers register through their installed addon bootstrap. The archive cannot register a callback. */
final class PortableProvider
{
    private static array $providers = [];
    private static array $dependencyReaders = [];

    public static function registerDependencies(string $owner,int $version,callable $references): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$owner) || $version !== 1
            || !af_is_addon_enabled($owner) || isset(self::$dependencyReaders[$owner])) {
            throw new DomainException('atf.package_provider');
        }
        self::$dependencyReaders[$owner] = $references;
    }

    /** Version 1 returns a count of confirmed references, or null for an incomplete answer. */
    public static function dependencies(array $resource): array
    {
        require_once dirname(__DIR__).'/Assets/HeaderAppearance.php';
        $readers = self::$dependencyReaders;
        if (af_is_addon_enabled('fastnews')) {
            $readers['fastnews'] ??= [\ATF\Assets\HeaderAppearance::class,'packageDependencies'];
        }
        // Disabling AFN leaves historical header configuration in its owner store.
        $result = ['provider_references'=>0,'provider_unknown'=>
            !isset($readers['fastnews']) && $resource['type'] === 'header' ? 1 : 0];
        foreach ($readers as $owner=>$reader) {
            if (!af_is_addon_enabled($owner)) {
                $result['provider_unknown']++;
                continue;
            }
            try { $count = $reader($resource); }
            catch (\Throwable $error) { $count = null; }
            if (!is_int($count) || $count < 0) $result['provider_unknown']++;
            else $result['provider_references'] += $count;
        }
        if ($resource['owner'] !== 'adaptivethemeframework' && !isset($readers[$resource['owner']])) {
            $result['provider_unknown']++;
        }
        return $result;
    }

    public static function register(string $owner, int $version, callable $export, callable $import): void
    {
        if ($owner === 'adaptivethemeframework' || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$owner)
            || $version < 1 || !af_is_addon_enabled($owner) || isset(self::$providers[$owner][$version])) {
            throw new DomainException('atf.package_provider');
        }
        self::$providers[$owner][$version] = [$export,$import];
    }

    public static function export(array $resource, object $passport): ?int
    {
        $owner = $resource['owner'];
        foreach (self::$providers[$owner] ?? [] as $version=>[$allow]) {
            if (af_is_addon_enabled($owner) && $allow($resource,$passport) === true) return $version;
        }
        return null;
    }

    public static function import(object $node): void
    {
        $version = $node->providerVersion ?? null;
        $handler = is_int($version) ? (self::$providers[$node->owner][$version][1] ?? null) : null;
        if (!$handler || !af_is_addon_enabled($node->owner) || $handler($node->type,$node->passport) !== true) {
            throw new DomainException('atf.package_provider');
        }
    }
}
