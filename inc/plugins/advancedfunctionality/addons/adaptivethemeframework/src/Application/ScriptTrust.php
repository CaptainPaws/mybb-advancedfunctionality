<?php
declare(strict_types=1);

namespace ATF\Application;

use ATF\Build\ArtifactVerifier;
use ATF\Expert\ScriptEffects;
use ATF\Expert\ScriptModules;
use ATF\Infrastructure\Storage;
use ATF\Runtime\Safety;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Runtime/Safety.php';
require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';

final class ScriptTrust
{
    public const PREVIEW_BLOCKED = 'ATF_PREVIEW_NOT_ISOLATED';

    public static function previewStatus(): array
    {
        global $mybb;
        $flags = defined('ATF_STUDIO_FLAGS') ? ATF_STUDIO_FLAGS : [];
        $conditions = [
            'storageVerified' => Storage::inspect()['verified'],
            'safeModeNormal' => Safety::mode() === 'normal',
            'ownerPermission' => is_array($flags) && ($flags['trusted_preview_enabled'] ?? true) === true
                && (string)($mybb->settings['af_atf_studio_script_preview'] ?? '1') === '1',
            'previewAssets' => is_readable(dirname(__DIR__,2).'/assets/script-effects.js'),
        ];
        $available = !in_array(false, $conditions, true);
        return ['available'=>$available, 'reason'=>$available ? '' : self::PREVIEW_BLOCKED,
            'storageVerified'=>$conditions['storageVerified'], 'conditions'=>$conditions, 'origin'=>null];
    }

    public static function preview(object $request, array $view): array
    {
        if (!self::previewStatus()['available']) throw new \DomainException('atf.trust_disabled');
        require_once dirname(__DIR__).'/Expert/ScriptModules.php';
        require_once dirname(__DIR__).'/Expert/ScriptEffects.php';
        require_once __DIR__.'/Playground.php';
        // Forum scenarios also render native components outside the component playground.
        $components = array_filter(\ATF\Components\VisualContract::catalog(),
            static fn(array $entry): bool => $entry['active']);
        $scenario = $request->get_input('scenario');
        $page = match ($scenario) {
            'index-grid','index-full','statistics','header' => 'index',
            'forum-display' => 'forumdisplay',
            'thread','editor','application' => 'showthread',
            'profile','profile-long' => 'member',
            default => null,
        };
        $storage = Storage::configured();
        $operations = $modules = [];
        $demo = $request->get_input('scriptDemo') === '1';
        if ($demo) {
            $target = $scenario === 'component' ? 'atf.studio.card' : 'atf.index.forum-card';
            $operations = ScriptEffects::parse(
                'ATFVisual.effect("'.$target.'", "fade", "load", 900);'."\n"
                .'ATFVisual.log("ATF Visual API");', $components);
        }
        foreach ($demo ? [] : $view['resolved']->extensions->javascript as $module) {
            $scope = $module->page ?? 'all';
            $issue = '';
            try {
                if ($scope === 'disabled' || ($page !== null && $scope !== 'all' && $scope !== $page)) {
                    $issue = StudioText::raw('script_inactive');
                } else {
                    $bytes = ScriptModules::source($storage, $module);
                    $operations = array_merge($operations, ScriptEffects::parse($bytes, $components));
                }
            } catch (\DomainException $error) {
                if (preg_match('/^atf.script_preview_operation:([0-9]+)$/D',$error->getMessage(),$line)) {
                    $issue = sprintf(StudioText::raw('script_operation_error'),(int)$line[1]);
                } else {
                    $issue = StudioText::raw('script_error');
                }
            }
            $modules[] = ['id'=>$module->id,'digest'=>$module->digest,'version'=>$module->version,'issue'=>$issue];
        }
        $view['scriptEffects'] = $operations;
        return Playground::request($request, $view) + ['modules'=>$modules];
    }

    public static function decide(object $db, object $request, bool $grant): array
    {
        $actor = (int)$request->user['uid'];
        $revision = $request->get_input('revisionId', \MyBB::INPUT_INT);
        $digest = $request->get_input('digest');
        $build = $request->get_input('buildHash');
        $module = $request->get_input('moduleVersion');
        if ($actor < 1 || $revision < 1 || !StudioV1::allowed('security')
            || !preg_match('/^[a-f0-9]{64}$/D', $digest) || !preg_match('/^[a-f0-9]{64}$/D', $build)
            || ($module !== '' && !preg_match('/^[a-f0-9]{32}$/D', $module))) {
            throw new \DomainException('atf.trust_input');
        }
        $p = TABLE_PREFIX.'af_atf_';
        if ($grant) {
            if (!StudioV1::allowed('publish_trusted') || Safety::mode() !== 'normal'
                || $module === '' || $request->get_input('confirmTrusted') !== '1'
                || !hash_equals($digest, $request->get_input('confirmDigest'))) {
                throw new \DomainException('atf.trust_disabled');
            }
            $operation = $request->get_input('operationId', \MyBB::INPUT_INT);
            $query = $db->write_query("SELECT a.* FROM {$p}build_artifacts a
                JOIN {$p}build_acceptances c ON c.operation_id=a.operation_id AND c.build_hash=a.build_hash
                JOIN {$p}operations o ON o.id=a.operation_id AND o.state='done' AND o.kind='compile_snapshot'
                WHERE a.operation_id={$operation} AND a.build_hash='{$build}' AND a.snapshot_id={$revision}", true);
            if (!$query || !($row = $db->fetch_array($query))) throw new \DomainException('atf.trust_build');
            $storage = Storage::configured();
            $verified = (new ArtifactVerifier($storage))->verify($row);
            $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
            $found = false;
            foreach ($manifest['definitions']['scriptModules'] ?? [] as $entry) {
                if ($entry['version'] === $module && $entry['digest'] === $digest) $found = true;
            }
            if (!$found) throw new \DomainException('atf.trust_resource');
            $storage->readPrivate($digest, 32768);
        }
        $allowed = (int)$grant;
        if (!$db->write_query("INSERT INTO {$p}script_trust (revision_id,digest,build_hash,module_version,allowed,actor,created_at)
            VALUES ({$revision},'{$digest}','{$build}','{$module}',{$allowed},{$actor},UNIX_TIMESTAMP())", true)) {
            throw new \RuntimeException('atf.trust_write');
        }
        return ['revisionId'=>$revision, 'authorized'=>$grant];
    }
}
