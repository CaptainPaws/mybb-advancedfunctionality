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

    public static function dryRun(object $db): array
    {
        $plan = self::plan();
        $p = TABLE_PREFIX;
        $counts = [
            'savedStyles'=>"SELECT COUNT(*) AS n FROM {$p}af_presentation_preferences WHERE preference_key='forum_style'",
            'savedFamilies'=>"SELECT COUNT(*) AS n FROM {$p}af_presentation_preferences WHERE preference_key='visual_family'",
            'perFamily'=>"SELECT COUNT(*) AS n FROM {$p}af_atf_user_family_preferences",
            'unreviewed'=>"SELECT COUNT(*) AS n FROM {$p}af_atf_compatibility WHERE artistic='unreviewed'",
            'systemFamilies'=>"SELECT COUNT(*) AS n FROM {$p}af_atf_families WHERE origin='system'",
            'activePointers'=>"SELECT COUNT(*) AS n FROM {$p}af_atf_families WHERE active_revision_id IS NOT NULL",
        ];
        foreach ($counts as $key=>$sql) {
            $result = $db->write_query($sql, true);
            $row = $result ? $db->fetch_array($result) : null;
            $plan['counts'][$key] = $row ? (int)$row['n'] : null;
            if (!$row) $plan['prerequisites'][] = $key.'.unavailable';
        }
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
        $plan['queueIssues'] = array_keys(\ATF\Infrastructure\QueueReadiness::inspect($db)['issues']);
        $plan['mediaEnabled'] = defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true;
        return $plan;
    }

    public static function plan(?string $expected = null): array
    {
        global $db;
        $fileBytes = [];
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
                $fileBytes[$hash] = filesize($file);
                $source['images'][$key][$field] = $hash;
            }
        }
        $source['profiles'] = SystemSeeds::profiles($issues);
        $source['publicPolicy'] = af_atf_family_public_policy();
        $counts['profiles'] = count($source['profiles']);
        $marker = af_atf_config_store('config')->read('migration-1', []);
        if ($marker['source'] !== 'current') $issues[] = 'migration.marker';
        $counts['archives'] = 0;
        foreach ($marker['data']['legacy'] ?? [] as $name=>$backup) {
            $archive = \AF_Config_Store::legacyBackup($db, $backup['archive_id']);
            if (($archive['source'] ?? null) !== 'current' || ($archive['data']['setting'] ?? null) !== $name
                || ($archive['data']['sha256'] ?? null) !== $backup['sha256']) {
                $issues[] = 'migration.archive';
            } else ++$counts['archives'];
        }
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
            'uniqueOriginalBytes'=>array_sum($fileBytes), 'originalFiles'=>count($fileBytes),
            'counts' => $counts, 'blockers' => $issues, 'archived' => $expected !== null];
    }
}
