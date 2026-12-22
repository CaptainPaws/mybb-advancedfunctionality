<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Assets\Catalog;
use ATF\Assets\Media;
use ATF\Build\Compiler;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/Inventory.php';
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Assets/Media.php';

final class Library
{
    public static function palettePassport(string $key, array $record): array
    {
        $accent = af_atf_preset_theme($record, false)['main'];
        if (!af_atf_preset_hex($accent)) throw new DomainException('atf.invalid_palette');
        return ['schemaVersion'=>1, 'name'=>$record['name'] ?: ($record['label'] ?? $key),
            'license'=>'legacy-review-required', 'author'=>'legacy-unknown', 'source'=>'AF_Config_Store',
            'description'=>'', 'tags'=>[], 'dependencies'=>[], 'legacyKey'=>$key, 'legacyRecord'=>$record,
            'sourceDigest'=>hash('sha256', Compiler::canonicalJson([$record, []])),
            'colors'=>['color.accent'=>$accent]];
    }

    public static function step(object $db, string $digest, int $cursor, int $actor): array
    {
        if ($cursor < 0 || $actor < 1 || !\ATF\Application\StudioV1::allowed('assets')) {
            throw new DomainException('atf.migration_input');
        }
        $snapshot = Inventory::checked($digest);
        $presets = $snapshot['presets']['library']['records'];
        $backgrounds = $snapshot['backgrounds']['library'];
        $images = $backgrounds['records'];
        if (!empty($backgrounds['stock']['image'])) $images['default'] = $backgrounds['stock'];
        $palette = $cursor < count($presets);
        $type = $palette ? 'palette' : 'background';
        $records = $palette ? $presets : $images;
        $key = array_keys($records)[$palette ? $cursor : $cursor-count($presets)] ?? null;
        $total = count($presets)+count($images);
        $header = $snapshot['headerAppearance'] ?? null;
        if ($key === null) {
            if (!$header || $cursor !== $total) return ['cursor'=>$cursor, 'done'=>true];
            $key = 'afn-'.substr(hash('sha256', $header['revision']), 0, 24);
            $passport = ['schemaVersion'=>1,'name'=>'FastNews','license'=>'provider-owned','author'=>'Advanced FastNews',
                'source'=>'Advanced FastNews published snapshot','description'=>'','tags'=>[],'dependencies'=>[],
                'legacyKey'=>$key,'sourceDigest'=>hash('sha256', Compiler::canonicalJson($header)),
                'afnRevision'=>$header['revision']];
            $revision = (new Catalog($db))->seedLegacy('header', $key, $passport, null);
            return ['revisionId'=>$revision,'cursor'=>$cursor+1,'done'=>true];
        }
        $record = $records[$key];
        if ($palette) {
            $revision = (new Catalog($db))->seedLegacy('palette', $key, self::palettePassport($key, $record), null);
            return ['revisionId'=>$revision, 'cursor'=>$cursor+1, 'done'=>$cursor+1 === $total && !$header];
        }
        $passport = ['schemaVersion'=>1, 'name'=>($record['name'] ?? '') ?: ($record['label'] ?? $key),
            'license'=>'legacy-review-required', 'author'=>'legacy-unknown', 'source'=>'AF_Config_Store',
            'description'=>'', 'tags'=>[], 'dependencies'=>[], 'legacyKey'=>$key, 'legacyRecord'=>$record,
            'sourceDigest'=>hash('sha256', Compiler::canonicalJson([$record, $snapshot['images'][$key]]))];
        $media = null;
        if (strtolower(pathinfo($record['image'], PATHINFO_EXTENSION)) === 'gif') {
            // Preserve the existing animated original without silently flattening it.
            $passport['migrationStatus'] = 'legacy-only';
            $passport['migrationReason'] = 'atf.migration_animated_gif';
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
        return ['revisionId'=>$revision, 'cursor'=>$cursor+1, 'done'=>$cursor+1 === $total && !$header] + (isset($passport['migrationReason']) ? ['notice'=>$passport['migrationReason']] : []);
    }
}
