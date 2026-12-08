<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('IN_MYBB', true);
require_once __DIR__.'/../../inc/plugins/advancedfunctionality/addons/advancedgameengine/modules/release_trust.php';

try {
    $read = static function (string $path): string {
        $bytes = file_get_contents($path, false, null, 0, AF_AGE_ProductionPolicy::LIMIT + 1);
        AF_AGE_ReleaseManifest::require(is_string($bytes) && strlen($bytes) <= AF_AGE_ProductionPolicy::LIMIT);
        return $bytes;
    };
    $now = time();
    if (($argv[1] ?? '') === 'source' && $argc === 6) {
        $signature = static function (string $value): string {
            $raw = base64_decode(trim($value), true);
            AF_AGE_ReleaseManifest::require(is_string($raw));
            return $raw;
        };
        $policy = AF_AGE_ProductionRenewal::source($read($argv[2]), $signature($read($argv[3])),
            $read($argv[4]), $signature($read($argv[5])), $now);
        $policy['revision'] = $policy['start'] = $now;
        $policy['expires'] = min($policy['authority_expires'], $now + AF_AGE_ProductionTrust::INSTALLED_WINDOW);
        $policy['digest'] = '';
    } elseif (($argv[1] ?? '') === 'publish' && ($argc === 3 || $argc === 4)) {
        $policy = AF_AGE_ProductionPolicy::verify($read($argv[2]), $now);
        if ($argc === 4) {
            $prior = AF_AGE_ProductionPolicy::verify($read($argv[3]), $now);
            AF_AGE_ProductionPolicy::after($policy, $prior);
        }
    } else {
        throw new RuntimeException('INVALID_ARGUMENTS');
    }
    AF_AGE_ProductionPolicy::after($policy, AF_AGE_ReleaseTrust::bundledProductionPolicy());
    AF_AGE_ReleaseManifest::require($policy['expires'] >= $now, 'RELEASE_POLICY_STALE');
    if ($argv[1] === 'source') {
        unset($policy['delegate']);
        echo json_encode($policy, JSON_THROW_ON_ERROR), PHP_EOL;
    } else {
        echo isset($prior) && $prior['revision'] === $policy['revision'] ? 'unchanged' : 'new';
    }
} catch (Throwable) {
    fwrite(STDERR, "Production policy validation failed. Check the root signature, dates, scope and revision.\n");
    exit(1);
}
