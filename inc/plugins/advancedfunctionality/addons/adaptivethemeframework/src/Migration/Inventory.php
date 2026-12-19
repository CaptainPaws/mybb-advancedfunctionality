<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Build\Compiler;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Build/Compiler.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class Inventory
{
    private const LIMIT = 16777216;

    public static function plan(?string $expected = null): array
    {
        $source = ['version' => 1, 'step' => 'M1'];
        $counts = $issues = [];
        foreach (['presets', 'backgrounds'] as $kind) {
            $state = af_atf_config_library($kind);
            if ($state['migration'] !== 'ready' || $state['issues']) $issues[] = $kind.'.unconfirmed';
            $source[$kind] = $state;
            $counts[$kind] = count($state['library']['records']);
        }
        require_once __DIR__.'/SystemSeeds.php';
        $backgrounds = $source['backgrounds']['library'];
        $images = $backgrounds['records'];
        if (!empty($backgrounds['stock']['image'])) $images['default'] = $backgrounds['stock'];
        foreach ($images as $key=>$record) {
            foreach (['image','thumbnail'] as $field) {
                if (empty($record[$field])) continue;
                $file = af_atf_background_file($record[$field]);
                if (!$file || !is_readable($file) || !($hash = hash_file('sha256', $file))) {
                    $issues[] = 'background.'.$field.'.missing';
                    continue;
                }
                $source['images'][$key][$field] = $hash;
            }
        }
        $source['profiles'] = SystemSeeds::profiles($issues);
        $source['publicPolicy'] = af_atf_family_public_policy();
        $counts['profiles'] = count($source['profiles']);
        $marker = af_atf_config_store('config')->read('migration-1', []);
        if ($marker['source'] !== 'current') $issues[] = 'migration.marker';
        $source['marker'] = $marker;
        $bytes = Compiler::canonicalJson($source);
        if (strlen($bytes) > self::LIMIT) $issues[] = 'migration.size';
        $digest = hash('sha256', $bytes);
        if ($expected !== null) {
            if ($issues || !hash_equals($digest, $expected)) throw new DomainException('atf.migration_stale');
            $storage = Storage::configured();
            $storage->archive($storage->stage($bytes, self::LIMIT), $digest);
            $storage->readPrivate($digest, self::LIMIT);
        }
        return ['step' => 'M1', 'sourceDigest' => $digest, 'bytes' => strlen($bytes),
            'counts' => $counts, 'blockers' => $issues, 'archived' => $expected !== null];
    }
}
