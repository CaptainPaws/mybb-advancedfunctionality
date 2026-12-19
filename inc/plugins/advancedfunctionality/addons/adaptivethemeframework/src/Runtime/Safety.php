<?php
declare(strict_types=1);

namespace ATF\Runtime;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Safety
{
    public static function mode(): string
    {
        if (!defined('ATF_SAFE_MODE')) return 'normal';
        return in_array(ATF_SAFE_MODE, ['normal','extensions_off','previous','base'], true)
            ? ATF_SAFE_MODE : 'base';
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
                AND t.build_hash='{$build}' ORDER BY t.id DESC LIMIT 1", true);
            return $result && (int)($db->fetch_array($result)['allowed'] ?? 0) === 1;
        } catch (\Throwable $error) {
            return false;
        }
    }
}
