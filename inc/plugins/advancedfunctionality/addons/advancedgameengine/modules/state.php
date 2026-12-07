<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/runtime_paths.php';

final class AF_AGE_State
{
    public static function paths(?array $placement = null): array
    {
        return [
            'mybb_root' => rtrim(MYBB_ROOT, '/\\'),
            'af_root' => rtrim(AF_BASE, '/\\'),
            'age_root' => AF_BASE.'addons/advancedgameengine',
            'runtime_root' => $placement['effective']['path'] ?? AF_AGE_RuntimePaths::embedded(),
        ];
    }

    public static function pathInfo(array $paths, ?array $placement = null): array
    {
        $root = function_exists('realpath') ? @realpath($paths['mybb_root']) : false;
        $expected = $root === false ? null : rtrim(str_replace('\\', '/', $root), '/').'/inc/plugins/advancedfunctionality';
        $checks = [];
        foreach ($paths as $key => $path) {
            if ($key === 'runtime_root' && ($placement['effective']['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
                $candidate = $placement['effective'];
                $checks[$key] = [
                    'kind' => $candidate['presence'] === 'MISSING' ? 'MISSING' : 'UNKNOWN',
                    'uid' => null, 'gid' => null,
                ];
                continue;
            }
            $parent = match ($key) {
                'af_root' => 'mybb_root',
                'age_root', 'runtime_root' => 'af_root',
                default => null,
            };
            if ($parent !== null && $checks[$parent]['kind'] !== 'PRESENT') {
                $checks[$key] = ['kind' => 'UNKNOWN', 'uid' => null, 'gid' => null];
                continue;
            }
            $metadata = function_exists('lstat') ? @lstat($path) : false;
            $link = $metadata !== false && ($metadata['mode'] & 0170000) === 0120000;
            $directory = $metadata !== false && ($metadata['mode'] & 0170000) === 0040000;
            $canonical = $directory && function_exists('realpath') ? @realpath($path) : false;
            $wanted = match ($key) {
                'af_root' => $expected,
                'age_root' => $expected === null ? null : $expected.'/addons/advancedgameengine',
                'runtime_root' => $expected === null ? null : AF_AGE_RuntimePaths::embedded(),
                default => null,
            };
            $unsafe = $link || ($metadata !== false && !$directory)
                || ($canonical !== false && $wanted !== null && str_replace('\\', '/', $canonical) !== $wanted);
            $verified = !$unsafe && $canonical !== false && ($key === 'mybb_root' || $wanted !== null);
            $checks[$key] = [
                'kind' => $unsafe ? 'UNSAFE' : ($verified ? 'PRESENT' : 'UNKNOWN'),
                'uid' => $verified ? $metadata['uid'] : null,
                'gid' => $verified ? $metadata['gid'] : null,
            ];
        }
        if ($checks['runtime_root']['kind'] === 'UNKNOWN' && $checks['af_root']['kind'] === 'PRESENT'
            && self::missingRuntimeEntry($paths['af_root'])) {
            $checks['runtime_root']['kind'] = 'MISSING';
        }
        return $checks;
    }

    private static function missingRuntimeEntry(string $parent): bool
    {
        // lstat(false) alone cannot distinguish absence from open_basedir or a permissions error.
        if (!function_exists('opendir') || !function_exists('readdir') || !function_exists('closedir')) {
            return false;
        }
        $directory = @opendir($parent);
        if ($directory === false) {
            return false;
        }
        try {
            for ($index = 0; $index < 128; $index++) {
                $entry = readdir($directory);
                if ($entry === false) {
                    return true;
                }
                if ($entry === 'engine') {
                    return false;
                }
            }
            return false;
        } finally {
            closedir($directory);
        }
    }

    public static function afActive(): bool
    {
        global $cache;

        $plugins = isset($cache) ? $cache->read('plugins') : null;
        return isset($plugins['active']['advancedfunctionality']);
    }

    public static function snapshot(array $paths): array
    {
        return [
            'af' => self::afActive() ? 'ENABLED' : 'DISABLED',
            'age' => af_is_addon_enabled('advancedgameengine') ? 'ENABLED' : 'DISABLED',
            'instance_id' => AF_AGE_Configuration::instanceId(),
            'mode' => AF_AGE_Configuration::mode(),
            'rust' => match ($paths['runtime_root']['kind']) {
                'MISSING' => 'NOT_INSTALLED',
                'PRESENT' => 'NOT_VERIFIED',
                default => 'UNKNOWN',
            },
            'environment' => 'NOT_READY',
            'runtime' => 'NOT_READY',
            'operations' => 'UNAVAILABLE',
            'modes' => [
                AF_AGE_Configuration::DISABLED => 'AVAILABLE',
                AF_AGE_Configuration::PORTABLE => 'UNAVAILABLE',
                AF_AGE_Configuration::SERVICE => 'UNAVAILABLE',
            ],
        ];
    }
}
