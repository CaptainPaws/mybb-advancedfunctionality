<?php
declare(strict_types=1);

namespace ATF\Migration;

use ATF\Build\Compiler;
use ATF\Families\Family;
use ATF\Families\SystemProfile;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/Inventory.php';
require_once dirname(__DIR__).'/Families/Family.php';
require_once dirname(__DIR__).'/Families/SystemProfile.php';

final class SystemSeeds
{
    public static function profiles(array &$issues): array
    {
        $registry = af_atf_visual_family_registry();
        $profiles = [];
        foreach (Family::SYSTEM as $slug) {
            $profile = $registry[$slug] ?? throw new DomainException('atf.seed_missing');
            unset($profile['label']);
            try {
                $files = SystemProfile::packagedFiles($profile, true);
                if ($files) $profile['files'] = $files;
            } catch (DomainException $error) {
                $issues[] = $slug.'.missing_asset';
            }
            $profiles[$slug] = $profile;
        }
        return $profiles;
    }

    public static function register(object $db, string $digest, int $actor): array
    {
        if ($actor < 1 || !\ATF\Application\StudioV1::allowed('security')
            || !\ATF\Application\StudioV1::allowed('create')) throw new DomainException('atf.seed_denied');
        $snapshot = Inventory::checked($digest);
        $storage = Storage::configured();
        $query = static fn(string $sql) => $db->write_query($sql, true) ?: throw new \RuntimeException('atf.seed_write');
        $p = TABLE_PREFIX.'af_atf_';
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        $catalog = new \ATF\Assets\Catalog($db);
        $created = 0;
        $query('START TRANSACTION');
        try {
            foreach (Family::SYSTEM as $slug) {
                $profile = Compiler::canonicalJson($snapshot['profiles'][$slug]);
                $hash = hash('sha256', $profile);
                $row = $db->fetch_array($query("SELECT f.origin,r.config_json,r.id AS snapshot_id FROM {$p}families f
                    LEFT JOIN {$p}family_revisions r ON r.family_id=f.id AND r.revision_no=1
                    WHERE f.slug='{$slug}' FOR UPDATE"));
                if ($row) {
                    $existing = json_decode($row['config_json'] ?? '{}', true, 64, JSON_THROW_ON_ERROR);
                    if ($row['origin'] !== 'system' || ($existing['compatibility']['legacyProfileDigest'] ?? null) !== $hash) {
                        throw new DomainException('atf.seed_conflict');
                    }
                    $snapshotId = (int)$row['snapshot_id'];
                    foreach ($snapshot['profiles'][$slug]['files'] as $path=>$fileDigest) $catalog->seedPackaged($path, $fileDigest, $snapshotId);
                    continue;
                }
                $storage->archive($storage->stage($profile, 1048576), $hash);
                $seed = Family::systemSeed($slug, $hash);
                $config = $seed->config();
                $json = $db->escape_string($seed->json);
                $checksum = hash('sha256', $seed->json);
                $query("INSERT INTO {$p}families (portable_id,slug,origin,name,status,created_at,updated_at)
                    VALUES ('{$config->portableId}','{$slug}','system','{$config->name}','draft',UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                $id = (int)$db->insert_id();
                $query("INSERT INTO {$p}family_revisions (family_id,revision_no,schema_version,config_json,
                    digest,state,edit_version,author,created_at,updated_at)
                    VALUES ({$id},1,{$config->schemaVersion},'{$json}','{$checksum}','snapshot',1,{$actor},UNIX_TIMESTAMP(),UNIX_TIMESTAMP())");
                $snapshotId = (int)$db->insert_id();
                foreach ($snapshot['profiles'][$slug]['files'] as $path=>$fileDigest) $catalog->seedPackaged($path, $fileDigest, $snapshotId);
                ++$created;
            }
            $query('COMMIT');
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK', true);
            throw $error;
        }
        if (\ATF\Application\StudioV1::allowed('edit')) {
            require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
            $store = new \ATF\Infrastructure\FamilyStore($db);
            $rows = $query("SELECT COALESCE(f.active_revision_id,r.id) AS source_id FROM {$p}families f
                JOIN {$p}family_revisions r ON r.family_id=f.id AND r.revision_no=1 WHERE f.origin='system'");
            while ($row = $db->fetch_array($rows)) $store->systemDraft((int)$row['source_id'],$actor);
        }
        return ['created' => $created, 'reused' => count(Family::SYSTEM) - $created];
    }
}
