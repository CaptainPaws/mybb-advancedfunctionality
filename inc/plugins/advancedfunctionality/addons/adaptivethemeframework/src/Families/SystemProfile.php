<?php
declare(strict_types=1);

namespace ATF\Families;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class SystemProfile
{
    /** Hash the packaged surfaces of an existing profile. */
    public static function packagedFiles(array $profile, bool $includeBaseline = false): array
    {
        $files = [];
        foreach ([$profile, $includeBaseline ? ($profile['baseline'] ?? null) : null] as $variant) {
            if (!$variant) continue;
            $design = $variant['design'];
            $paths = $design['css'] ?? [];
            if (empty($design['css_only'])) $paths[] = 'assets/frames/'.$design['sprite']['file'];
            foreach ($paths as $path) {
                $file = dirname(__DIR__, 2).'/'.$path;
                if (realpath($file) !== $file || !is_file($file) || !is_readable($file)
                    || !filesize($file) || !($digest = hash_file('sha256',$file))) {
                    throw new DomainException('atf.seed_asset_changed');
                }
                $files[$path] = $digest;
            }
        }
        return $files;
    }

    public static function source(object $config, array $lineage): ?string
    {
        $source = $config->compatibility->legacyVisualFamily ?? null;
        if ($source === null && isset($config->compatibility->legacyProfileDigest)) {
            $root = reset($lineage)->config();
            $source = $root->type === 'system' ? $root->id : null;
        }
        return is_string($source) && in_array($source, Family::SYSTEM, true) ? $source : null;
    }

    public static function files(string $digest): array
    {
        $data = json_decode(Storage::configured()->readPrivate($digest, 1048576), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data['files'] ?? null) || !$data['files'] || count($data['files']) > 32) {
            throw new DomainException('atf.seed_profile');
        }
        self::verify($data['files']);
        return $data['files'];
    }

    public static function verify(array $files): void
    {
        $root = dirname(__DIR__, 2).'/';
        foreach ($files as $path=>$digest) {
            if (!preg_match('~^assets/(?:frames/)?[a-z0-9_-]+\.(?:css|svg)$~D', $path)
                || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)
                || realpath($root.$path) !== $root.$path || !is_file($root.$path)
                || !hash_equals($digest, hash_file('sha256', $root.$path) ?: '')) {
                throw new DomainException('atf.seed_asset_changed');
            }
        }
    }
}
