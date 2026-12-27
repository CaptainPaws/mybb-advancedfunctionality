<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Application\StudioV1;
use ATF\Infrastructure\Storage;
use DomainException;
use RuntimeException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/BuildJob.php';

/** The last committed journal entry is the pointer generation. Serialize on the family. */
final class Publication
{
    public function __construct(private readonly object $db) {}

    private function query(string $sql): mixed
    {
        $result = $this->db->write_query($sql, true);
        if (!$result) {
            if (in_array((int)$this->db->error_number(),[1205,1213],true)) throw new DomainException('atf.pointer_conflict');
            throw new RuntimeException('atf.publication_database');
        }
        return $result;
    }

    public function switchBuild(bool $rollback, int $operation, string $hash, int $generation, int $actor): array
    {
        $action = $rollback ? 'rollback' : 'publish';
        if (!StudioV1::allowed($action) || $actor < 1 || $generation < 0 || $operation < 1
            || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new DomainException('atf.publication_input');
        }
        $p = TABLE_PREFIX.'af_atf_';
        $journal = $p.'publications';
        $request = substr(hash('sha256', implode(':', [$action,$operation,$hash,$generation,$actor])), 0, 24);
        $prior = $this->committed($journal, $request);
        if ($prior !== null) {
            self::invalidate($prior['familyId']);
            return $prior;
        }
        $this->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->query('START TRANSACTION');
        try {
            $record = $this->db->fetch_array($this->query("SELECT a.*,r.revision_no,f.portable_id,r.family_id,r.digest,r.edit_version,r.state AS snapshot_state,
                f.active_revision_id,f.origin,f.status AS family_status FROM {$p}build_artifacts a
                JOIN {$p}build_acceptances c ON c.operation_id=a.operation_id AND c.build_hash=a.build_hash
                JOIN {$p}operations o ON o.id=a.operation_id AND o.state='done' AND o.kind='compile_snapshot'
                    AND o.input_digest=a.input_digest AND o.target=a.snapshot_id
                JOIN {$p}family_revisions r ON r.id=a.snapshot_id
                JOIN {$p}families f ON f.id=r.family_id
                WHERE a.operation_id={$operation} AND a.build_hash='{$hash}' FOR UPDATE"));
            if (!$record || !in_array($record['family_status'],['active','draft'],true)) throw new DomainException('atf.publication_unaccepted');
            $family = (int)$record['family_id'];
            $snapshot = (int)$record['snapshot_id'];
            $last = $this->db->fetch_array($this->query("SELECT * FROM {$journal}
                WHERE family_id={$family} ORDER BY generation DESC LIMIT 1 FOR UPDATE"));
            $old = (int)($last['operation_id'] ?? 0);
            $previous = (int)($last['snapshot_id'] ?? 0);
            if ((int)($last['generation'] ?? 0) !== $generation || $previous !== (int)$record['active_revision_id']
                || $old === $operation) {
                throw new DomainException('atf.pointer_conflict');
            }
            if (!$rollback) {
                $draft = $this->db->fetch_array($this->query("SELECT digest,edit_version FROM {$p}family_revisions
                    WHERE family_id={$family} AND state='draft' ORDER BY revision_no DESC LIMIT 1 FOR UPDATE"));
                if ($draft) {
                    if ($draft['digest'] !== $record['digest'] || $draft['edit_version'] !== $record['edit_version']) {
                        throw new DomainException('atf.publication_stale');
                    }
                } elseif ($record['origin'] === 'system') {
                    $latest = $this->db->fetch_array($this->query("SELECT id FROM {$p}family_revisions
                        WHERE family_id={$family} AND revision_no>1 ORDER BY revision_no DESC LIMIT 1 FOR UPDATE"));
                    if (!$latest || (int)$latest['id'] !== $snapshot) throw new DomainException('atf.publication_stale');
                } else {
                    throw new DomainException('atf.publication_stale');
                }
            }
            if ($rollback) {
                $priorPublication = $this->db->fetch_array($this->query("SELECT generation FROM {$journal}
                    WHERE family_id={$family} AND operation_id={$operation} AND generation<{$generation}
                    ORDER BY generation DESC LIMIT 1"));
                if (!$priorPublication || $record['snapshot_state'] !== 'historical') {
                    throw new DomainException('atf.rollback_unverified');
                }
            } else {
                if ($record['snapshot_state'] !== 'snapshot') throw new DomainException('atf.publication_stale');
                (new BuildJob($this->db))->assertCurrent($snapshot, $record['input_digest']);
            }
            $controlled = Storage::usesDatabase();
            $forum = realpath(MYBB_ROOT);
            $public = defined('ATF_STORAGE_ROOTS') ? (ATF_STORAGE_ROOTS['public'] ?? '') : '';
            if (!$controlled && (!$forum || !is_string($public) || realpath($public) !== $public || !str_starts_with($public, $forum.'/'))) {
                throw new DomainException('atf.publication_path');
            }
            $storage = Storage::configured();
            $verifier = new ArtifactVerifier($storage);
            $verified = $verifier->verify($record);
            $verifier->verifyResources($verified, (new \ATF\Infrastructure\Operations($this->db))->limit('bytes'));
            $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
            if (($manifest['capabilities']['previewOnly'] ?? null) !== false) {
                throw new DomainException('atf.artifact_scope');
            }
            $scripts = $manifest['definitions']['scriptModules'] ?? [];
            if ($scripts && !$rollback) {
                require_once dirname(__DIR__).'/Runtime/Safety.php';
                if (!\ATF\Application\StudioV1::allowed('publish_trusted')
                    || \ATF\Runtime\Safety::mode() !== 'normal') throw new DomainException('atf.trust_disabled');
                foreach ($scripts as $module) {
                    if (!\ATF\Runtime\Safety::scriptApproved($this->db,$snapshot,$module['digest'],$hash,$module['version'])) {
                        throw new DomainException('atf.trust_resource');
                    }
                }
            }
            if ((($manifest['definitions']['delivery'] ?? null) === 'mybb') !== $controlled) {
                throw new DomainException('atf.publication_rebuild');
            }
            require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
            $resourceIds = array_keys($manifest['resources']);
            $available = (new \ATF\Assets\Catalog($this->db))->eligibility($resourceIds, true);
            if ((!$resourceIds && empty($manifest['definitions']['stockPresentation'])) || count($resourceIds) !== count($available) || in_array(false, $available, true)) {
                throw new DomainException('atf.publication_resources');
            }
            if ($rollback) {
                $matrix = (new \ATF\Assets\Compatibility(new \ATF\Assets\Catalog($this->db)))->matrix($family, true);
                foreach ($manifest['definitions']['selection'] ?? [] as $revision=>$entry) {
                    if (empty($matrix[$revision]['selectable']) || $matrix[$revision]['role'] !== $entry['role']) {
                        throw new DomainException('atf.rollback_unverified');
                    }
                }
            }
            $mediaFiles = [];
            foreach ($manifest['resources'] as $id=>$resource) {
                if ($resource['blob'] === null) continue;
                if (($resource['media']['sha256'] ?? null) !== $resource['blob']) {
                    throw new DomainException('atf.publication_media');
                }
                if ($controlled) {
                    $media = $resource['media'];
                    $ext = match ($media['mime']) {
                        'image/png'=>'png', 'image/webp'=>'webp', 'image/svg+xml'=>'svg',
                        default=>throw new DomainException('atf.publication_media'),
                    };
                    $mediaFiles[$id] = $media['sha256'].'.'.$ext;
                    \ATF\Runtime\PublicAssets::prepare($this->db,$storage,$operation,$mediaFiles[$id],
                        $storage->readPrivate($media['sha256'],4194304));
                } else {
                    $mediaFiles[$id] = $storage->publishDerivative($resource['media']);
                }
            }
            foreach ($manifest['definitions']['publicFonts'] ?? [] as $face) {
                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                if ($controlled) {
                    \ATF\Runtime\PublicAssets::prepare($this->db,$storage,$operation,\ATF\Assets\EditorFonts::filename($face),
                        $storage->readPrivate($face['sha256'],$face['bytes']));
                } else {
                    $storage->publishFont($face);
                }
            }
            if ($controlled) {
                \ATF\Runtime\PublicAssets::prepare($this->db,$storage,$operation,$record['css_digest'].'.css',$verified['css']);
            } else {
                $storage->publishCss($verified['css'], $record['css_digest']);
            }
            $ids = implode(',', array_map('intval', array_keys($manifest['resources'])));
            if ($ids !== '') {
                $this->query("UPDATE {$p}resource_revisions SET status='available'
                    WHERE id IN ({$ids}) AND status='validated'");
            }
            $this->query("UPDATE {$p}family_revisions SET state='historical'
                WHERE id={$previous} AND family_id={$family} AND state='active'");
            $this->query("UPDATE {$p}family_revisions SET state='active'
                WHERE id={$snapshot} AND family_id={$family} AND state IN ('historical','snapshot')");
            if ($this->db->affected_rows() !== 1) throw new DomainException('atf.pointer_conflict');
            if ($ids !== '') {
                $this->query("INSERT INTO {$p}resource_refs (scope,source_id,resource_revision_id,role)
                    SELECT 'build',{$operation},v.id,r.type FROM {$p}resource_revisions v
                    JOIN {$p}resources r ON r.id=v.resource_id WHERE v.id IN ({$ids})
                    ON DUPLICATE KEY UPDATE source_id={$operation}");
            }
            $headers = [];
            foreach ($manifest['definitions']['selection'] as $revision=>$entry) {
                if ($entry['role'] !== 'header') continue;
                $projection = $manifest['resources'][$revision]['appearance'] ?? null;
                if (is_array($projection)) $headers[$revision] = $projection;
            }
            if (!$last) {
                $this->query("INSERT INTO {$p}activation(family_id,enabled,version) VALUES ({$family},0,1)
                    ON DUPLICATE KEY UPDATE family_id=family_id");
            }
            $decorations = [];
            foreach ($manifest['definitions']['frames'] ?? [] as $role=>$frame) {
                $plan = $frame['base'];
                $artwork = [];
                if (!empty($frame['adaptive'])) {
                    foreach ($frame['library'] ?? [] as $revision=>$resource) {
                        if (!isset($mediaFiles[$revision])) throw new DomainException('atf.build_missing_resource');
                        $artwork[$revision] = $resource['decoration'] ?? [];
                    }
                    $texture = $manifest['definitions']['recipes'][$role]['texture']['resourceRevisionId'] ?? 0;
                    if ($texture && isset($mediaFiles[$texture])) $artwork[$texture] = [];
                    $recipe = $manifest['definitions']['recipes'][$role] ?? [];
                    $decorations[$role] = ['adaptive'=>$frame['adaptive'],'artwork'=>$artwork,'recipe'=>$recipe];
                    continue;
                }
                foreach ($plan['pieces'] as $piece) {
                    $revision = $piece['resourceRevisionId'] ?? 0;
                    $settings = $frame['library'][$revision]['decoration'] ?? null;
                    if ($settings && isset($mediaFiles[$revision])) $artwork[$revision] = $settings;
                }
                if ($artwork) {
                    $plan['pieces'] = array_values(array_filter($plan['pieces'],static fn(array $piece): bool =>
                        isset($artwork[$piece['resourceRevisionId'] ?? 0])));
                    $decorations[$role] = ['plan'=>$plan,'artwork'=>$artwork];
                }
            }
            $projection = ['profile'=>$manifest['definitions']['legacyVisualFamily'] ?? null,
                'stockPresentation'=>$manifest['definitions']['stockPresentation'] ?? false, 'delivery'=>$controlled ? 'mybb' : 'static', 'id'=>$family, 'matrix'=>$manifest['definitions']['selection'], 'defaults'=>$manifest['defaults'], 'media'=>$mediaFiles,'headers'=>$headers,
                'animations'=>$manifest['definitions']['visualPolicies']['animations'] ?? [],
                'policies'=>array_intersect_key($manifest['definitions']['visualPolicies'] ?? [], ['personal'=>true,'element'=>true,'forum'=>true]),
                'decorations'=>$decorations];
            if ($scripts) $projection['scriptModules'] = $scripts;
            $json = $this->db->escape_string(Compiler::canonicalJson($projection));
            $this->query("INSERT INTO {$p}appearance_index (operation_id,build_hash,choices)
                VALUES ({$operation},'{$hash}','{$json}') ON DUPLICATE KEY UPDATE choices='{$json}'");
            $next = $generation + 1;
            $this->query("INSERT INTO {$journal}
                (family_id,generation,operation_id,snapshot_id,previous_operation,action,actor,request_id,created_at)
                VALUES ({$family},{$next},{$operation},{$snapshot},{$old},'{$action}',{$actor},'{$request}',UNIX_TIMESTAMP())");
            $this->query("UPDATE {$p}families SET active_revision_id={$snapshot},status='active',updated_at=UNIX_TIMESTAMP()
                WHERE id={$family} AND COALESCE(active_revision_id,0)={$previous}");
            if ($previous !== $snapshot && $this->db->affected_rows() !== 1) {
                throw new DomainException('atf.pointer_conflict');
            }
            $this->query('COMMIT');
        } catch (\Throwable $error) {
            $this->db->write_query('ROLLBACK', true);
            $committed = $this->committed($journal, $request);
            if ($committed === null) throw $error;
            $family = $committed['familyId'];
            $next = $committed['generation'];
        }
        self::invalidate($family);
        $result = ['familyId' => $family, 'generation' => $next, 'operationId' => $operation];
        require_once dirname(__DIR__).'/Runtime/Events.php';
        \ATF\Runtime\Events::notify($rollback ? 'family.rolled_back' : 'family.published', $result);
        return $result;
    }

    private static function invalidate(int $family): void
    {
        global $cache;
        if (isset($cache)) $cache->delete('af_atf_pointer_'.$family);
    }

    private function committed(string $journal, string $request): ?array
    {
        $record = $this->db->fetch_array($this->query("SELECT family_id,generation,operation_id
            FROM {$journal} WHERE request_id='{$request}'"));
        return $record ? ['familyId'=>(int)$record['family_id'],'generation'=>(int)$record['generation'],
            'operationId'=>(int)$record['operation_id']] : null;
    }
}
