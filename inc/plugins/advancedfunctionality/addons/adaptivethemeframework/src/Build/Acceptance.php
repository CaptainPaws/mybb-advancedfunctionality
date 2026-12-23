<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Infrastructure\Storage;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/ArtifactVerifier.php';

final class Acceptance
{
    public function __construct(private readonly object $db) {}

    public function record(int $operation, string $hash, int $actor): array
    {
        if (!\ATF\Application\StudioV1::allowed('accept') || $operation < 1 || $actor < 1
            || !preg_match('/^[0-9a-f]{64}$/D', $hash)) {
            throw new DomainException('atf.build_accept_input');
        }
        $p = TABLE_PREFIX;
        $result = $this->db->write_query("SELECT a.*,f.portable_id,s.revision_no FROM {$p}af_atf_build_artifacts a
            JOIN {$p}af_atf_operations o ON o.id=a.operation_id
            JOIN {$p}af_atf_family_revisions s ON s.id=a.snapshot_id AND s.state='snapshot'
            JOIN {$p}af_atf_families f ON f.id=s.family_id
            LEFT JOIN {$p}af_atf_family_revisions d ON d.family_id=s.family_id AND d.state='draft'
                AND d.digest=s.digest AND d.edit_version=s.edit_version
            WHERE f.status IN ('draft','active') AND (d.id IS NOT NULL OR (f.origin='system' AND s.revision_no>1
                AND NOT EXISTS (SELECT 1 FROM {$p}af_atf_family_revisions n WHERE n.family_id=f.id AND n.revision_no>s.revision_no)))
            AND o.target=s.id AND a.input_digest=o.input_digest AND a.operation_id={$operation} AND o.state='done' AND o.kind='compile_snapshot'", true);
        $record = $result ? $this->db->fetch_array($result) : null;
        if (!$record || !hash_equals($record['build_hash'], $hash)) {
            throw new DomainException('atf.build_accept_stale');
        }
        require_once __DIR__.'/BuildJob.php';
        (new BuildJob($this->db))->assertCurrent((int)$record['snapshot_id'], $record['input_digest']);
        $verifier = new ArtifactVerifier(Storage::configured());
        $verified = $verifier->verify($record);
        require_once dirname(__DIR__).'/Infrastructure/Operations.php';
        $verifier->verifyResources($verified, (new \ATF\Infrastructure\Operations($this->db))->limit('bytes'));
        $table = $p.'af_atf_build_acceptances';
        if (!$this->db->write_query("INSERT INTO {$table} (operation_id,build_hash,actor,accepted_at)
            VALUES ({$operation},'{$hash}',{$actor},UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE operation_id=operation_id", true)) {
            throw new RuntimeException('atf.build_accept_write');
        }
        $query = $this->db->write_query("SELECT * FROM {$table} WHERE operation_id={$operation}", true);
        $accepted = $query ? $this->db->fetch_array($query) : null;
        if (!$accepted || !hash_equals($accepted['build_hash'], $hash)) {
            throw new DomainException('atf.build_accept_conflict');
        }
        return ['operationId' => $operation, 'buildHash' => $hash, 'acceptedBy' => (int)$accepted['actor']];
    }
}
