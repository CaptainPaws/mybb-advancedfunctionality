<?php
declare(strict_types=1);

namespace ATF\Migration;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

/** Copy only ATF style choices. Global values and other owners stay in the shared table. */
final class Preferences
{
    public static function batch(object $db, int $cursor): array
    {
        if ($cursor < 0 || !\ATF\Application\StudioV1::allowed('security')) {
            throw new \DomainException('atf.preference_cursor');
        }
        $query = static fn(string $sql) => $db->write_query($sql, true) ?: throw new \RuntimeException('atf.preference_store');
        $p = TABLE_PREFIX;
        $fallback = af_atf_default_visual_family();
        $query('START TRANSACTION');
        try {
            $families = $resources = [];
            $result = $query("SELECT id,slug FROM {$p}af_atf_families WHERE origin='system'");
            while ($row = $db->fetch_array($result)) $families[$row['slug']] = (int)$row['id'];
            $rows = $query("SELECT s.uid,s.preference_value AS style,f.preference_value AS family
                FROM {$p}af_presentation_preferences s LEFT JOIN {$p}af_presentation_preferences f
                ON f.uid=s.uid AND f.preference_key='visual_family'
                WHERE s.preference_key='forum_style' AND s.uid>{$cursor} ORDER BY s.uid LIMIT 100 FOR UPDATE");
            $batch = $keys = [];
            while ($row = $db->fetch_array($rows)) {
                $style = json_decode($row['style'], true, 8);
                $choices = [];
                foreach (['accent'=>'palette','background'=>'background'] as $field => $role) {
                    $key = $style[$field] ?? null;
                    if (is_string($key) && preg_match('/^[a-z0-9_-]{1,96}$/D', $key) && $key !== 'default') {
                        $key = 'legacy.'.$role.'.'.$key;
                        $choices[$role] = $key;
                        $keys[$key] = "'{$key}'";
                    }
                }
                $batch[] = [$row, $choices];
            }
            if ($keys) {
                $list = implode(',', $keys);
                $result = $query("SELECT type,slug,portable_id FROM {$p}af_atf_resources
                    WHERE origin='system' AND slug IN ({$list})");
                while ($resource = $db->fetch_array($result)) {
                    $resources[$resource['type']][$resource['slug']] = $resource['portable_id'];
                }
            }
            $inserted = $unmapped = 0;
            foreach ($batch as [$row, $choices]) {
                $cursor = (int)$row['uid'];
                $slug = ($row['family'] ?? '') === '' ? $fallback : $row['family'];
                if (!isset($families[$slug])) throw new \DomainException('atf.missing_migration_family');
                $family = $families[$slug];
                $saved = ['legacyStyle'=>$row['style'], 'legacyFamily'=>$row['family'], 'resources'=>[]];
                foreach ($choices as $role => $key) {
                    if (isset($resources[$role][$key])) $saved['resources'][$role] = $resources[$role][$key];
                    else ++$unmapped;
                }
                $json = $db->escape_string(json_encode($saved, JSON_THROW_ON_ERROR));
                $query("INSERT INTO {$p}af_atf_user_family_preferences
                    (uid,family_id,schema_version,edit_version,preferences)
                    VALUES ({$cursor},{$family},1,1,'{$json}') ON DUPLICATE KEY UPDATE uid=uid");
                if ($db->affected_rows() === 1) ++$inserted;
            }
            $query('COMMIT');
            return ['cursor'=>$cursor, 'inserted'=>$inserted, 'unmapped'=>$unmapped, 'done'=>count($batch)<100];
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK', true);
            throw $error;
        }
    }
}
