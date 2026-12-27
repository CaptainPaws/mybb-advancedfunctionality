<?php
declare(strict_types=1);

namespace ATF\Runtime;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Safety
{
    public const MODES = ['normal','extensions_off','previous','base'];
    private const CACHE_KEY = 'af_atf_safety';
    private static ?string $effective = null;

    public static function mode(): string
    {
        if (defined('ATF_SAFE_MODE')) {
            return in_array(ATF_SAFE_MODE, self::MODES, true) ? ATF_SAFE_MODE : 'base';
        }
        if (self::$effective !== null) return self::$effective;
        global $cache;
        $saved = isset($cache) ? $cache->read(self::CACHE_KEY) : null;
        if (!$saved) return self::$effective = 'normal';
        $mode = $saved['mode'] ?? null;
        return self::$effective = in_array($mode, self::MODES, true) ? $mode : 'base';
    }

    public static function change(string $mode, string $expected, int $actor): void
    {
        global $cache, $db;
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('security') || $actor < 1
            || defined('ATF_SAFE_MODE') || !in_array($mode, self::MODES, true) || !isset($cache, $db)) {
            throw new \DomainException('atf.safety_locked');
        }
        $lock = hash('sha256', TABLE_PREFIX.self::CACHE_KEY);
        $query = $db->write_query("SELECT GET_LOCK('{$lock}',0) AS acquired", true);
        if (!$query || (int)($db->fetch_array($query)['acquired'] ?? 0) !== 1) throw new \DomainException('atf.safety_conflict');
        try {
            // Compare against the shared backing record, rather than an ACP request-local cache.
            $query = $db->write_query("SELECT cache FROM ".TABLE_PREFIX."datacache WHERE title='".self::CACHE_KEY."'", true);
            if (!$query) throw new \RuntimeException('atf.safety_write');
            $row = $db->fetch_array($query);
            $stored = $row ? @unserialize($row['cache'], ['allowed_classes'=>false]) : ['mode'=>'normal'];
            $previous = in_array($stored['mode'] ?? null, self::MODES, true) ? $stored['mode'] : 'base';
            if ($previous !== $expected) throw new \DomainException('atf.safety_conflict');
            $cache->update(self::CACHE_KEY, ['mode'=>$mode,'actor'=>$actor,'time'=>time()]);
            $query = $db->write_query("SELECT cache FROM ".TABLE_PREFIX."datacache WHERE title='".self::CACHE_KEY."'", true);
            $row = $query ? $db->fetch_array($query) : null;
            $stored = $row ? @unserialize($row['cache'], ['allowed_classes'=>false]) : null;
            if (($stored['mode'] ?? null) !== $mode) throw new \RuntimeException('atf.safety_write');
        } finally {
            $db->write_query("SELECT RELEASE_LOCK('{$lock}')", true);
        }
        self::$effective = $mode;
        if ($previous !== $mode) {
            require_once __DIR__.'/Events.php';
            Events::notify('safe_mode.changed', compact('previous','mode'));
        }
    }

    public static function publicScriptsEnabled(): bool
    {
        global $mybb;
        $flags = defined('ATF_STUDIO_FLAGS') ? ATF_STUDIO_FLAGS : [];
        return is_array($flags) && ($flags['trusted_js_enabled'] ?? true) === true
            && (string)($mybb->settings['af_atf_studio_trusted_js'] ?? '0') === '1';
    }

    public static function scriptApproved(object $db, int $snapshot, string $digest, string $build, string $version): bool
    {
        if ($snapshot < 1 || !preg_match('/^[a-f0-9]{64}$/D', $digest) || !preg_match('/^[a-f0-9]{64}$/D', $build)
            || !preg_match('/^[a-f0-9]{32}$/D', $version)) return false;
        $table = TABLE_PREFIX.'af_atf_script_trust';
        $query = $db->write_query("SELECT allowed FROM {$table} WHERE revision_id={$snapshot}
            AND digest='{$digest}' AND build_hash='{$build}' AND module_version='{$version}' ORDER BY id DESC LIMIT 1", true);
        return $query && (int)($db->fetch_array($query)['allowed'] ?? 0) === 1;
    }

    public static function trusted(object $db, int $revision, string $digest, string $build): bool
    {
        if (self::mode() !== 'normal' || !defined('ATF_TRUSTED_JS_VERIFIED') || ATF_TRUSTED_JS_VERIFIED !== true
            || !defined('ATF_STUDIO_FLAGS') || (ATF_STUDIO_FLAGS['trusted_js_enabled'] ?? false) !== true
            || (ATF_STUDIO_FLAGS['runtime_v2_enabled'] ?? false) !== true || $revision < 1
            || !preg_match('/^[a-f0-9]{64}$/D', $digest) || !preg_match('/^[a-f0-9]{64}$/D', $build)) return false;
        $p = TABLE_PREFIX.'af_atf_';
        try {
            $result = $db->write_query("SELECT t.allowed FROM {$p}script_trust t
                JOIN {$p}resource_revisions v ON v.id=t.revision_id AND v.status='available'
                JOIN {$p}resources r ON r.id=v.resource_id AND r.type='javascript' AND r.state='available'
                JOIN {$p}asset_blobs b ON b.sha256=v.blob_hash AND b.status='validated'
                WHERE t.revision_id={$revision} AND t.digest='{$digest}' AND t.digest=b.sha256
                AND t.build_hash='{$build}' AND t.module_version='' ORDER BY t.id DESC LIMIT 1", true);
            return $result && (int)($db->fetch_array($result)['allowed'] ?? 0) === 1;
        } catch (\Throwable $error) {
            return false;
        }
    }
}
