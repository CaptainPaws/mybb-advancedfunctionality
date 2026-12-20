<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Assets\Catalog;
use ATF\Assets\Media;
use ATF\Build\Compiler;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/Inventory.php';
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Assets/Media.php';

final class Library
{
    public static function step(object $db, string $digest, int $cursor, int $actor): array
    {
        if ($cursor < 0 || $actor < 1 || !\ATF\Application\StudioV1::allowed('assets')) {
            throw new DomainException('atf.migration_input');
        }
        $snapshot = json_decode(Storage::configured()->readPrivate($digest, 16777216), true, 64, JSON_THROW_ON_ERROR);
        $plan = Inventory::plan();
        if ($plan['blockers'] || ($snapshot['step'] ?? null) !== 'M1' || ($snapshot['version'] ?? null) !== 1
            || !hash_equals($plan['sourceDigest'], $digest)) throw new DomainException('atf.migration_stale');
        $presets = $snapshot['presets']['library']['records'];
        $backgrounds = $snapshot['backgrounds']['library'];
        $images = $backgrounds['records'];
        if (!empty($backgrounds['stock']['image'])) $images['default'] = $backgrounds['stock'];
        $palette = $cursor < count($presets);
        $type = $palette ? 'palette' : 'background';
        $records = $palette ? $presets : $images;
        $key = array_keys($records)[$palette ? $cursor : $cursor-count($presets)] ?? null;
        if ($key === null) return ['cursor'=>$cursor, 'done'=>true];
        $record = $records[$key];
        $passport = ['schemaVersion'=>1, 'name'=>($record['name'] ?? '') ?: ($record['label'] ?? $key),
            'license'=>'legacy-review-required', 'author'=>'legacy-unknown', 'source'=>'AF_Config_Store',
            'description'=>'', 'tags'=>[], 'dependencies'=>[], 'legacyKey'=>$key, 'legacyRecord'=>$record,
            'sourceDigest'=>hash('sha256', Compiler::canonicalJson([$record, $palette ? [] : $snapshot['images'][$key]]))];
        $media = null;
        if ($palette) {
            $accent = $record['mode'] === 'advanced' ? ($record['colors']['crystal'] ?? $record['main']) : $record['main'];
            if (!af_atf_preset_hex($accent)) throw new DomainException('atf.invalid_palette');
            $passport['colors'] = ['color.accent'=>$accent];
        } else {
            $job = Media::configured($db)->migrateBackground($record['image'], $snapshot['images'][$key]['image']);
            $id = (int)$job['mediaId'];
            $p = TABLE_PREFIX;
            $operation = (int)$job['operationId'];
            $row = $db->fetch_array($db->write_query("SELECT m.state,o.state AS job_state,m.derivative
                FROM {$p}af_atf_media m JOIN {$p}af_atf_operations o ON o.target=m.id AND o.actor=m.actor
                WHERE m.id={$id} AND m.actor={$actor} AND o.id={$operation}"));
            if (!$row || in_array($row['job_state'], ['failed','cancelled'], true)) throw new DomainException('atf.migration_media_failed');
            if ($row['job_state'] !== 'done') return $job + ['cursor'=>$cursor, 'done'=>false, 'state'=>$row['job_state']];
            $derivative = json_decode($row['derivative'] ?? '{}', true, 32, JSON_THROW_ON_ERROR);
            if (!empty($derivative['plan']['cropWidth'])) throw new DomainException('atf.migration_crop_conflict');
            if (($row['state'] ?? null) !== 'review') {
                return $job + ['cursor'=>$cursor, 'done'=>false, 'state'=>$row['state'] ?? 'missing'];
            }
            $media = [$id,$actor];
        }
        $revision = (new Catalog($db))->seedLegacy($type, $key, $passport, $media);
        return ['revisionId'=>$revision, 'cursor'=>$cursor+1, 'done'=>$cursor+1 === count($presets)+count($images)];
    }
}
