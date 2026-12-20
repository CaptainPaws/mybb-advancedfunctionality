<?php
declare(strict_types=1);

namespace ATF\Migration;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

/** Copy only ATF style choices. Global values and other owners stay in the shared table. */
final class Preferences
{
    public static function batch(object $db, int $cursor, string $digest): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest) || $cursor < 0 || !\ATF\Application\StudioV1::allowed('security')) {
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
            $fields = "'visual_family','forum_style','forum_layout','postbit_sidebar_hidden','atf_motion','atf_hide_personal'";
            $users = $query("SELECT DISTINCT uid FROM {$p}af_presentation_preferences
                WHERE uid>{$cursor} AND preference_key IN ({$fields}) ORDER BY uid LIMIT 100");
            $ids = [];
            while ($row = $db->fetch_array($users)) $ids[] = (int)$row['uid'];
            $grouped = [];
            if ($ids) {
                $list = implode(',', $ids);
                $rows = $query("SELECT uid,preference_key,preference_value FROM {$p}af_presentation_preferences
                    WHERE uid IN ({$list}) AND preference_key IN ({$fields}) ORDER BY uid,preference_key FOR UPDATE");
                while ($row = $db->fetch_array($rows)) {
                    $grouped[(int)$row['uid']][$row['preference_key']] = $row['preference_value'];
                }
                $pendingRows = $query("SELECT uid,original FROM {$p}af_atf_pending_preferences
                    WHERE source_digest='{$digest}' AND uid IN ({$list}) FOR UPDATE");
                while ($row = $db->fetch_array($pendingRows)) $pendingByUid[(int)$row['uid']] = $row['original'];
            }
            $batch = $keys = [];
            foreach ($ids as $uid) {
                $values = $grouped[$uid] ?? [];
                $style = json_decode($values['forum_style'] ?? '{}', true, 8);
                $choices = [];
                foreach (['accent'=>'palette','background'=>'background'] as $field => $role) {
                    $key = $style[$field] ?? null;
                    if (is_string($key) && preg_match('/^[a-z0-9_-]{1,96}$/D', $key) && $key !== '') {
                        $key = 'legacy.'.$role.'.'.$key;
                        $choices[$role] = $key;
                        $keys[$key] = "'{$key}'";
                    }
                }
                $row = ['uid'=>$uid,'style'=>$values['forum_style'] ?? null,'family'=>$values['visual_family'] ?? null,
                    'original'=>$pendingByUid[$uid] ?? null,'globals'=>array_diff_key($values, ['forum_style'=>true,'visual_family'=>true])];
                $batch[] = [$row, $choices];
            }
            if ($keys) {
                $list = implode(',', $keys);
                $result = $query("SELECT r.type,r.slug,r.portable_id FROM {$p}af_atf_resources r
                    JOIN {$p}af_atf_source_map m ON m.resource_id=r.id AND m.kind=r.type
                    AND m.owner='adaptivethemeframework' AND r.slug=CONCAT('legacy.',m.kind,'.',m.source_key)
                    WHERE r.origin='system' AND r.slug IN ({$list})");
                while ($resource = $db->fetch_array($result)) {
                    $resources[$resource['type']][$resource['slug']] = $resource['portable_id'];
                }
            }
            $inserted = $unmapped = $conflicts = 0;
            foreach ($batch as [$row, $choices]) {
                $cursor = (int)$row['uid'];
                $slug = ($row['family'] ?? '') === '' ? $fallback : $row['family'];
                $pending = "{$p}af_atf_pending_preferences";
                $where = "source_digest='{$digest}' AND uid={$cursor}";
                $prior = $row['original'];
                if ($prior) {
                    $raw = json_decode($prior, true, 8, JSON_THROW_ON_ERROR);
                    // A later user edit requires an explicit reconciliation decision.
                    if (($raw['style'] ?? null) !== $row['style'] || ($raw['family'] ?? null) !== $row['family']) {
                        ++$conflicts;
                        continue;
                    }
                }
                if (!isset($families[$slug])) {
                    if (!$prior) {
                        $json = $db->escape_string(json_encode(['style'=>$row['style'], 'family'=>$row['family']], JSON_THROW_ON_ERROR));
                        $query("INSERT INTO {$pending} (source_digest,uid,original) VALUES ('{$digest}',{$cursor},'{$json}')");
                    }
                    continue;
                }
                if (!$row['style']) continue; // Global-only settings are already in their canonical store.
                $family = $families[$slug];
                $saved = ['legacyStyle'=>$row['style'], 'legacyFamily'=>$row['family'],
                    'legacyGlobals'=>$row['globals'], 'resources'=>[]];
                foreach ($choices as $role => $key) {
                    if (isset($resources[$role][$key])) $saved['resources'][$role] = $resources[$role][$key];
                    else {
                        $saved['pendingLegacyResources'][$role] = $key;
                        ++$unmapped;
                    }
                }
                $json = $db->escape_string(json_encode($saved, JSON_THROW_ON_ERROR));
                $query("INSERT INTO {$p}af_atf_user_family_preferences
                    (uid,family_id,schema_version,edit_version,preferences)
                    VALUES ({$cursor},{$family},1,1,'{$json}') ON DUPLICATE KEY UPDATE uid=uid");
                if ($db->affected_rows() === 1) ++$inserted;
                if ($prior) $query("DELETE FROM {$pending} WHERE {$where}");
            }
            $end = count($batch) < 100;
            $remaining = $end ? (int)$db->fetch_array($query("SELECT COUNT(*) AS n
                FROM {$p}af_atf_pending_preferences WHERE source_digest='{$digest}'"))['n'] : null;
            $query('COMMIT');
            return ['cursor'=>$remaining ? 0 : $cursor, 'pendingFamilies'=>$remaining, 'inserted'=>$inserted, 'unmapped'=>$unmapped, 'conflicts'=>$conflicts, 'done'=>$end && !$remaining];
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK', true);
            throw $error;
        }
    }
}
