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
    if (($argv[1] ?? '') === 'source' && $argc === 4) {
        $source = $read($argv[2]);
        $signature = base64_decode(trim($read($argv[3])), true);
        AF_AGE_ReleaseManifest::require(is_string($signature));
        $policy = AF_AGE_ProductionPolicy::validateSource($source, $signature, $now);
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
        echo $policy['signer'], PHP_EOL;
    } else {
        echo isset($prior) && $prior['revision'] === $policy['revision'] ? 'unchanged' : 'new';
    }
} catch (Throwable) {
    fwrite(STDERR, "Production policy validation failed. Check the root signature, dates, scope and revision.\n");
    exit(1);
}
