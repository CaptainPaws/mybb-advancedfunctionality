<?php
declare(strict_types=1);

namespace ATF\Packages;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Providers register through their installed addon bootstrap. The archive cannot register a callback. */
final class PortableProvider
{
    private static array $providers = [];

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
