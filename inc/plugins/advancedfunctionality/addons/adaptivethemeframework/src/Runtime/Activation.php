<?php
declare(strict_types=1);

namespace ATF\Runtime;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Activation
{
    public static function override(): ?bool
    {
        $flags = defined('ATF_STUDIO_FLAGS') ? ATF_STUDIO_FLAGS : [];
        if (!is_array($flags)) return false;
        return array_key_exists('runtime_v2_enabled',$flags) ? $flags['runtime_v2_enabled'] === true : null;
    }

    public static function state(object $db, int $family): array
    {
        $p = TABLE_PREFIX.'af_atf_';
        $query = $db->write_query("SELECT * FROM {$p}activation WHERE family_id={$family}",true);
        $row = $query ? $db->fetch_array($query) : null;
        // Existing externally published families keep their existing eligibility until explicitly managed.
        return ['enabled'=>$row ? (int)$row['enabled'] === 1 : $family > 0, 'version'=>(int)($row['version'] ?? 0), 'defaultFamily'=>(int)($row['default_family_id'] ?? 0)];
    }

    public static function setDefault(object $db,int $family,int $expected): array
    {
        if (!defined('IN_ADMINCP') || $family < 1 || $expected < 0
            || !\ATF\Application\StudioV1::allowed('security')) throw new DomainException('atf.activation_denied');
        $p = TABLE_PREFIX.'af_atf_';
        $db->write_query('START TRANSACTION');
        try {
            $query = $db->write_query("SELECT f.id FROM {$p}families f JOIN {$p}publications j
                ON j.family_id=f.id AND j.snapshot_id=f.active_revision_id
                JOIN {$p}appearance_index i ON i.operation_id=j.operation_id
                JOIN {$p}build_acceptances c ON c.operation_id=i.operation_id AND c.build_hash=i.build_hash
                LEFT JOIN {$p}activation a ON a.family_id=f.id
                WHERE f.id={$family} AND f.status='active' AND COALESCE(a.enabled,1)=1 LIMIT 1 FOR UPDATE",true);
            if (!$query || !$db->fetch_array($query)) throw new DomainException('atf.activation_unpublished');
            $result = $expected === 0
                ? $db->write_query("INSERT INTO {$p}activation(family_id,enabled,version,default_family_id)
                    VALUES (0,0,1,{$family}) ON DUPLICATE KEY UPDATE family_id=family_id",true)
                : $db->write_query("UPDATE {$p}activation SET default_family_id={$family},version=version+1
                    WHERE family_id=0 AND version={$expected}",true);
            if (!$result || $db->affected_rows() !== 1) throw new DomainException('atf.activation_conflict');
            if (!$db->write_query('COMMIT',true)) throw new DomainException('atf.activation_conflict');
            return ['familyId'=>$family,'version'=>$expected+1];
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK',true);
            throw $error;
        }
    }

    public static function hasPublishedAppearance(object $db, int $family = 0): ?bool
    {
        $p = TABLE_PREFIX.'af_atf_';
        $target = $family ? "AND f.id={$family}" : '';
        $query = $db->write_query("SELECT 1 FROM {$p}families f JOIN {$p}publications j
            ON j.family_id=f.id AND j.snapshot_id=f.active_revision_id
            JOIN {$p}appearance_index i ON i.operation_id=j.operation_id
            JOIN {$p}build_acceptances a ON a.operation_id=j.operation_id AND a.build_hash=i.build_hash
            WHERE f.status='active' {$target} LIMIT 1",true);
        return $query ? (bool)$db->fetch_array($query) : null;
    }

    public static function change(object $db, int $family, int $expected, bool $enabled): array
    {
        if (!defined('IN_ADMINCP') || $family < 0 || $expected < 0
            || !\ATF\Application\StudioV1::granted($family ? 'publish' : 'security')
            || ($family === 0 && self::override() !== null)) throw new DomainException('atf.activation_denied');
        $p = TABLE_PREFIX.'af_atf_';
        if (($enabled || $family) && !self::hasPublishedAppearance($db, $family)) {
            throw new DomainException('atf.activation_unpublished');
        }
        if ($family === 0 && $enabled) {
            require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
            \ATF\Infrastructure\QueueReadiness::ensure($db);
            if (Safety::mode() === 'base') throw new DomainException('atf.activation_denied');
        }
        $value = (int)$enabled;
        if ($expected === 0) {
            $result = $db->write_query("INSERT INTO {$p}activation(family_id,enabled,version)
                VALUES ({$family},{$value},1) ON DUPLICATE KEY UPDATE family_id=family_id",true);
        } else {
            $result = $db->write_query("UPDATE {$p}activation SET enabled={$value},version=version+1
                WHERE family_id={$family} AND version={$expected}",true);
        }
        if (!$result || $db->affected_rows() !== 1) throw new DomainException('atf.activation_conflict');
        return ['familyId'=>$family,'enabled'=>$enabled,'version'=>$expected+1];
    }
}
