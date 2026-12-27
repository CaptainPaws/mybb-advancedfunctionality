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
        global $lang;
        $queue = \ATF\Infrastructure\QueueReadiness::inspect($db);
        $plan['queueIssues'] = array_keys($queue['issues']);
        $plan['queueMessages'] = array_map(
            static fn(string $issue): string => $lang->{'atf_studio_reason_'.substr($issue, 4)} ?? $issue,
            array_values($queue['issues'])
        );
        $plan['targets'] = [];
        foreach (['systemFamilies'=>"SELECT slug,origin,status FROM {$p}af_atf_families WHERE origin='system'
            OR slug IN ('gothic','grimdark','fantasy','cyberpunk','astral','minimal') ORDER BY slug",
            'resourceMappings'=>"SELECT kind,source_key,resource_id FROM {$p}af_atf_source_map
                WHERE owner='adaptivethemeframework' ORDER BY kind,source_key LIMIT 501"] as $label=>$sql) {
            $result = $db->write_query($sql, true);
            if (!$result) {
                $plan['prerequisites'][] = $label.'.unavailable';
                continue;
            }
            while ($row = $db->fetch_array($result)) {
                $plan['targets'][$label][] = $row;
                if (($row['origin'] ?? 'system') !== 'system') $plan['blockers'][] = $row['slug'].'.conflict';
            }
        }
        $prefs = $db->write_query("SELECT preference_key,COUNT(*) AS total FROM {$p}af_presentation_preferences
            GROUP BY preference_key ORDER BY preference_key", true);
        while ($prefs && ($row = $db->fetch_array($prefs))) {
            $plan['preferences'][] = ['key'=>$row['preference_key'],'count'=>(int)$row['total']];
        }
        $status = $db->write_query("SELECT step,state,position_id,updated_at FROM {$p}af_atf_migrations
            WHERE source_digest='".$plan['sourceDigest']."' AND version=1 ORDER BY step", true);
        while ($status && ($row = $db->fetch_array($status))) $plan['progress'][] = $row;
        $plan['mediaEnabled'] = \ATF\Application\StudioV1::mediaEnabled();
        return $plan;
    }

    public static function plan(?string $expected = null, int $version = 2): array
    {
        global $db;
        $fileBytes = $notices = [];
        $source = ['version' => $version, 'step' => 'M1'];
        $counts = $issues = $revisions = [];
        foreach (['presets', 'backgrounds'] as $kind) {
            $state = af_atf_config_library($kind);
            if ($state['migration'] !== 'ready' || $state['issues']) $issues[] = $kind.'.unconfirmed';
            $source[$kind] = $state;
            $revisions[$kind] = $state['revision'];
            $counts[$kind] = count($state['library']['records']);
        }
        require_once __DIR__.'/SystemSeeds.php';
        $backgrounds = $source['backgrounds']['library'];
        $images = $backgrounds['records'];
        if (!empty($backgrounds['stock']['image'])) $images['default'] = $backgrounds['stock'];
        foreach ($images as $key=>$record) {
            foreach ($version >= 2 ? ['image','thumbnail','original'] : ['image','thumbnail'] as $field) {
                if (empty($record[$field])) continue;
                $file = self::imageFile($field, $record[$field]);
                if (!$file || !is_readable($file) || !($hash = hash_file('sha256', $file))) {
                    $issue = 'background.'.$key.'.'.$field.'.missing';
                    if ($version >= 2 && $field !== 'image') $notices[] = $issue;
                    else $issues[] = $issue;
                    continue;
                }
                $fileBytes[$hash] = filesize($file);
                $source['images'][$key][$field] = $hash;
            }
        }
        $source['profiles'] = SystemSeeds::profiles($issues);
        $source['publicPolicy'] = af_atf_family_public_policy();
        $counts['profiles'] = count($source['profiles']);
        foreach ($images as $key=>$record) {
            if (strtolower(pathinfo($record['image'] ?? '', PATHINFO_EXTENSION)) === 'gif') {
                $notices[] = 'background.'.$key.'.legacy_only';
            }
        }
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
        if ($version >= 2) {
            require_once dirname(__DIR__).'/Assets/HeaderAppearance.php';
            $header = \ATF\Assets\HeaderAppearance::published();
            if (($header['source'] ?? null) === 'current') {
                $source['headerAppearance'] = \ATF\Assets\HeaderAppearance::project($header, $header['revision']);
                // The compatibility adapter keeps only visual metadata and a reference to AFN's own record.
            }
            foreach (['af_atf_visual_family_default','af_atf_visual_family_public','af_adaptivethemeframework_enabled'] as $key) {
                $source['deploymentContext'][$key] = (string)($GLOBALS['mybb']->settings[$key] ?? '');
            }
        }
        $source['marker'] = $marker;
        $bytes = Compiler::canonicalJson($source);
        if (strlen($bytes) > self::LIMIT) $issues[] = 'migration.size';
        $digest = hash('sha256', $bytes);
        if ($expected !== null) {
            if ($version === 2 && !$issues && !hash_equals($digest, $expected)) return self::plan($expected, 1);
            if ($issues || !hash_equals($digest, $expected)) throw new DomainException('atf.migration_stale');
            $storage = Storage::configured();
            $storage->archive($storage->stage($bytes, self::LIMIT), $digest);
            $storage->readPrivate($digest, self::LIMIT);
        }
        return ['step' => 'M1', 'sourceDigest' => $digest, 'bytes' => strlen($bytes),
            'uniqueOriginalBytes'=>array_sum($fileBytes), 'originalFiles'=>count($fileBytes),
            'counts' => $counts, 'revisions'=>$revisions, 'blockers' => $issues, 'notices'=>$notices, 'archived' => $expected !== null];
    }

    public static function checked(string $digest): array
    {
        $snapshot = json_decode(Storage::configured()->readPrivate($digest, self::LIMIT), true, 64, JSON_THROW_ON_ERROR);
        if (($snapshot['step'] ?? null) !== 'M1' || !in_array($snapshot['version'] ?? null, [1,2], true)) {
            throw new DomainException('atf.migration_stale');
        }
        $plan = self::plan(null, $snapshot['version']);
        if ($plan['blockers'] || !hash_equals($plan['sourceDigest'], $digest)) {
            throw new DomainException('atf.migration_stale');
        }
        return $snapshot;
    }

    public static function imageFile(string $field, string $path): ?string
    {
        if ($field !== 'original') return af_atf_background_file($path);
        if ($path === '' || !af_atf_background_original_path($path)) return null;
        $root = realpath(MYBB_ROOT);
        if (!$root) return null;
        $target = realpath($root.'/'.$path);
        return $target === $root.'/'.$path && is_file($target) ? $target : null;
    }
}
