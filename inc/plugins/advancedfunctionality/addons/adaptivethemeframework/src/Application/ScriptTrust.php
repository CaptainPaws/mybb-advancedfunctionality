<?php
declare(strict_types=1);

namespace ATF\Application;

use ATF\Infrastructure\Storage;
use ATF\Runtime\Safety;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Runtime/Safety.php';
require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';

final class ScriptTrust
{
    public const PREVIEW_BLOCKED = 'ATF_PREVIEW_NOT_ISOLATED';

    /** The managed Playground carries no trusted code or credentials to another origin. */
    public static function previewStatus(): array
    {
        $origin = self::isolatedOrigin();
        $conditions = [
            'storageVerified' => defined('ATF_STORAGE_VERIFIED') && ATF_STORAGE_VERIFIED === true,
            'safeModeNormal' => Safety::mode() === 'normal',
            'ownerPermission' => defined('ATF_STUDIO_FLAGS') && is_array(ATF_STUDIO_FLAGS)
                && (ATF_STUDIO_FLAGS['trusted_preview_enabled'] ?? null) === true,
            'isolatedOrigin' => $origin !== null,
            'deploymentVerified' => defined('ATF_TRUSTED_PREVIEW_VERIFIED') && ATF_TRUSTED_PREVIEW_VERIFIED === true,
            'trustedJsVerified' => defined('ATF_TRUSTED_JS_VERIFIED') && ATF_TRUSTED_JS_VERIFIED === true,
        ];
        $available = !in_array(false, $conditions, true);
        return ['available'=>$available, 'reason'=>$available ? '' : self::PREVIEW_BLOCKED,
            'storageVerified'=>$conditions['storageVerified'], 'conditions'=>$conditions, 'origin'=>$origin];
    }

    /**
     * Structural check of the dedicated preview origin (D-09). Cookie domains, CSP headers
     * and DNS can only be confirmed in the deployment, hence ATF_TRUSTED_PREVIEW_VERIFIED.
     */
    private static function isolatedOrigin(): ?string
    {
        global $mybb;
        if (!defined('ATF_TRUSTED_PREVIEW_ORIGIN') || !is_string(ATF_TRUSTED_PREVIEW_ORIGIN)) return null;
        $parts = parse_url(ATF_TRUSTED_PREVIEW_ORIGIN);
        $forum = parse_url((string)($mybb->settings['bburl'] ?? ''));
        if (!is_array($parts) || !is_array($forum) || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host']) || empty($forum['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }
        $port = $parts['port'] ?? null;
        if ($port !== null && ($port < 1 || $port > 65535)) return null;
        $host = strtolower($parts['host']);
        $forumHost = strtolower($forum['host']);
        // Cookies ignore ports and may span subdomains, so a related host can never isolate the session.
        if ($host === $forumHost || str_ends_with($host, '.'.$forumHost) || str_ends_with($forumHost, '.'.$host)) {
            return null;
        }
        return 'https://'.$host.($port !== null ? ':'.$port : '');
    }

    public static function decide(object $db, object $request, bool $grant): array
    {
        $actor = (int)$request->user['uid'];
        $revision = $request->get_input('revisionId', \MyBB::INPUT_INT);
        $digest = $request->get_input('digest');
        $build = $request->get_input('buildHash');
        if ($actor < 1 || $revision < 1 || !StudioV1::allowed('security')
            || !preg_match('/^[a-f0-9]{64}$/D', $digest) || !preg_match('/^[a-f0-9]{64}$/D', $build)) {
            throw new \DomainException('atf.trust_input');
        }
        $p = TABLE_PREFIX.'af_atf_';
        if ($grant) {
            if (!self::previewStatus()['available'] || Safety::mode() !== 'normal' || !StudioV1::allowed('publish_trusted')
                || !defined('ATF_TRUSTED_JS_VERIFIED') || ATF_TRUSTED_JS_VERIFIED !== true
                || !hash_equals($digest, $request->get_input('confirmDigest'))) {
                throw new \DomainException('atf.trust_disabled');
            }
            $query = $db->write_query("SELECT a.* FROM {$p}build_artifacts a
                JOIN {$p}build_acceptances c ON c.operation_id=a.operation_id AND c.build_hash=a.build_hash
                WHERE a.build_hash='{$build}' LIMIT 1", true);
            if (!$query || !($row = $db->fetch_array($query))) throw new \DomainException('atf.trust_build');
            $storage = Storage::configured();
            $verified = (new \ATF\Build\ArtifactVerifier($storage))->verify($row);
            $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
            $resource = $manifest['resources'][$revision] ?? [];
            if (($resource['role'] ?? null) !== 'javascript' || ($resource['blob'] ?? null) !== $digest) {
                throw new \DomainException('atf.trust_resource');
            }
            $storage->readPrivate($digest, 4194304);
        }
        $allowed = (int)$grant;
        if (!$db->write_query("INSERT INTO {$p}script_trust (revision_id,digest,build_hash,allowed,actor,created_at)
            VALUES ({$revision},'{$digest}','{$build}',{$allowed},{$actor},UNIX_TIMESTAMP())", true)) {
            throw new \RuntimeException('atf.trust_write');
        }
        return ['revisionId'=>$revision, 'authorized'=>$grant];
    }
}
