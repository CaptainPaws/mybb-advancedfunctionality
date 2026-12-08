<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/trust_http.php';

final class AF_AGE_InstallerSource
{
    public const LIMITS = ['manifest.json' => AF_AGE_ReleaseManifest::MAX_JSON, 'manifest.sig' => 64,
        'payload.tar.gz' => AF_AGE_ReleaseManifest::MAX_PAYLOAD];
    private const REPO = 'CaptainPaws/mybb-advancedfunctionality';
    public const ZIP_LIMIT = AF_AGE_ReleaseManifest::MAX_PAYLOAD + 131072;

    public static function releases(): array
    {
        $result = AF_AGE_TrustHttp::requestUrl('https://api.github.com/repos/'.self::REPO.'/releases?per_page=20',
            'api.github.com', hrtime(true) + 20_000_000_000, 524288);
        self::requireSuccess($result);
        $documents = json_decode($result['body'], true, 32);
        AF_AGE_ReleaseManifest::require(is_array($documents) && array_is_list($documents), 'INSTALL_SOURCE');
        $listed = [];
        $minimum = AF_AGE_ReleaseTrust::currentProductionPolicy(new AF_AGE_GuardStorage(), time())['minimum'];
        foreach ($documents as $item) {
            $tag = $item['tag_name'] ?? null;
            if (($item['draft'] ?? null) !== false || ($item['prerelease'] ?? null) !== false
                || !is_string($tag) || !str_starts_with($tag, 'v') || strlen($tag) > 65
                || !AF_AGE_ReleaseManifest::engineVersion(substr($tag, 1))
                || AF_AGE_ReleaseManifest::compareVersions(substr($tag, 1), $minimum) < 0) {
                continue;
            }
            $assets = [];
            $invalid = isset($listed[$tag]);
            foreach (($item['assets'] ?? []) as $asset) {
                $name = $asset['name'] ?? '';
                if (!is_string($name) || !isset(self::LIMITS[$name])) {
                    continue;
                }
                $size = $asset['size'] ?? null;
                if (isset($assets[$name]) || ($asset['state'] ?? null) !== 'uploaded'
                    || !is_int($size) || $size < 1 || $size > self::LIMITS[$name] || ($name === 'manifest.sig' && $size !== 64)) {
                    $invalid = true;
                    break;
                }
                $assets[$name] = $size;
            }
            $listed[$tag] = ['tag' => $tag, 'assets' => !$invalid && count($assets) === 3 ? $assets : []];
        }
        uksort($listed, static fn (string $a, string $b): int => -AF_AGE_ReleaseManifest::compareVersions(substr($a, 1), substr($b, 1)));
        return $listed;
    }

    public static function download(string $tag, string $name, $file, int $expected): void
    {
        AF_AGE_ReleaseManifest::require(isset(self::LIMITS[$name]) && str_starts_with($tag, 'v')
            && AF_AGE_ReleaseManifest::engineVersion(substr($tag, 1))
            && $expected > 0 && $expected <= self::LIMITS[$name], 'INSTALL_SOURCE');
        $url = 'https://github.com/'.self::REPO.'/releases/download/'.$tag.'/'.$name;
        $host = 'github.com';
        $deadline = hrtime(true) + 20_000_000_000;
        $bodyBudget = $expected + 16384;
        for ($hop = 0; $hop <= 2; ++$hop) {
            $result = AF_AGE_TrustHttp::requestUrl($url, $host, $deadline, $expected, $file, true, $bodyBudget);
            if ($result['code'] !== 'INSTALL_REDIRECT') {
                self::requireSuccess($result);
                AF_AGE_ReleaseManifest::require($result['size'] === $expected, 'INSTALL_ASSETS');
                return;
            }
            $url = $result['location'];
            AF_AGE_ReleaseManifest::require(strlen($url) <= 8192 && preg_match(
                '~\Ahttps://(release-assets\.githubusercontent\.com|objects\.githubusercontent\.com)/github-production-release-asset(?:/|-[a-f0-9]+/)[^#]*\z~D',
                $url, $parts) === 1, 'INSTALL_SOURCE');
            $host = $parts[1];
        }
        throw new RuntimeException('INSTALL_SOURCE');
    }

    public static function uploadPath(array $upload): string
    {
        $tmp = $upload['tmp_name'] ?? null;
        AF_AGE_ReleaseManifest::require(($upload['error'] ?? null) === UPLOAD_ERR_OK && is_string($tmp)
            && is_uploaded_file($tmp), 'INSTALL_UPLOAD');
        $size = filesize($tmp);
        AF_AGE_ReleaseManifest::require(is_int($size) && $size > 0 && $size <= self::ZIP_LIMIT, 'INSTALL_UPLOAD');
        // PHP enforces upload_max_filesize and post_max_size before exposing a successful upload.
        return $tmp;
    }

    public static function import(array $upload, callable $write): void
    {
        $tmp = self::uploadPath($upload);
        $zip = new ZipArchive();
        AF_AGE_ReleaseManifest::require($zip->open($tmp, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true, 'INSTALL_ZIP');
        try {
            AF_AGE_ReleaseManifest::require($zip->numFiles === 3, 'INSTALL_ZIP');
            $entries = [];
            for ($index = 0; $index < 3; ++$index) {
                $meta = $zip->statIndex($index);
                $name = $meta['name'] ?? '';
                AF_AGE_ReleaseManifest::require(isset(self::LIMITS[$name]) && !isset($entries[$name])
                    && $meta['size'] > 0 && $meta['size'] <= self::LIMITS[$name]
                    && ($name !== 'manifest.sig' || $meta['size'] === 64)
                    && in_array($meta['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                    && ($meta['encryption_method'] ?? null) === ZipArchive::EM_NONE
                    && $zip->getExternalAttributesIndex($index, $os, $attributes)
                    && ($attributes & 0x18) === 0
                    && in_array(($attributes >> 16) & 0170000, [0, 0100000], true),
                    'INSTALL_ZIP');
                $entries[$name] = $meta;
            }
            foreach ($entries as $name => $meta) {
                $stream = $zip->getStream($name);
                AF_AGE_ReleaseManifest::require(is_resource($stream), 'INSTALL_ZIP');
                try {
                    $write($name, $stream, $meta['size']);
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }

    private static function requireSuccess(array $result): void
    {
        $code = $result['code'] === 'TRUST_HTTP_403' && !empty($result['rate_limited'])
            ? 'INSTALL_RATE_LIMIT' : $result['code'];
        AF_AGE_ReleaseManifest::require($code === 'TRUST_REFRESH_OK', $code);
    }
}
