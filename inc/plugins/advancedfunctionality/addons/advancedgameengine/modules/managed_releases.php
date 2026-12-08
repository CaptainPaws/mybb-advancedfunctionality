<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/portable_release.php';
require_once __DIR__.'/installer_files.php';

final class AF_AGE_ManagedReleases
{
    private const FILES = ['manifest.json' => AF_AGE_ReleaseManifest::MAX_JSON, 'manifest.sig' => 64,
        'bin/af-engine' => AF_AGE_ReleaseManifest::MAX_BINARY];

    public static function channel(string $id): string
    {
        foreach (['production', 'dev'] as $channel) {
            if (strlen($id) <= 255 && AF_AGE_ReleaseManifest::matches($id, AF_AGE_ReleaseManifest::releaseIdPattern($channel))) {
                return $channel;
            }
        }
        throw new RuntimeException('MANAGEMENT_RELEASE_UNSAFE');
    }

    public static function active(AF_AGE_InstallerFiles $files, string $root): ?array
    {
        $state = $root.'/state';
        if ($files->missing($state)) {
            return null;
        }
        $files->directory($state);
        AF_AGE_ReleaseManifest::require($files->missing($state.'/update-journal.json'), 'MANAGEMENT_RECOVERY');
        $path = $state.'/active-release';
        if ($files->missing($path)) {
            return null;
        }
        $pointer = $files->read($path, 256, [0400, 0600]);
        $id = str_ends_with($pointer, "\n") ? substr($pointer, 0, -1) : $pointer;
        self::channel($id);
        return ['id' => $id, 'pointer' => $pointer, 'identity' => self::fileIdentity($files->node($path, 0100000, [0400, 0600]))];
    }

    public static function snapshot(AF_AGE_InstallerFiles $files, string $root, string $id): array
    {
        $channel = self::channel($id);
        $base = $root.'/releases';
        $path = $base.'/'.$id;
        $releaseBase = AF_AGE_RuntimePaths::identity($files->directory($base));
        $tree = AF_AGE_RuntimePaths::identity($files->directory($path));
        $bin = AF_AGE_RuntimePaths::identity($files->directory($path.'/bin'));
        self::entries($path, ['manifest.json', 'manifest.sig', 'bin']);
        self::entries($path.'/bin', ['af-engine']);
        $states = [];
        // Closed manifest, exact content and the owned tree prove the scope of deletion.
        $manifestBytes = $files->read($path.'/manifest.json', self::FILES['manifest.json'], [0400, 0600]);
        $manifest = AF_AGE_ReleaseManifest::parse($manifestBytes, $channel);
        $signature = $files->read($path.'/manifest.sig', 64, [0400, 0600]);
        $binary = $files->read($path.'/bin/af-engine', self::FILES['bin/af-engine'], [0500]);
        AF_AGE_ReleaseManifest::require($manifest['release_id'] === $id && strlen($signature) === 64
            && $manifest['files'][0]['size'] === strlen($binary)
            && hash_equals($manifest['files'][0]['sha256'], hash('sha256', $binary)), 'MANAGEMENT_RELEASE_UNSAFE');
        foreach (['manifest.json' => $manifestBytes, 'manifest.sig' => $signature, 'bin/af-engine' => $binary] as $name => $bytes) {
            $file = $files->node($path.'/'.$name, 0100000, $name === 'bin/af-engine' ? [0500] : [0400, 0600]);
            $states[$name] = ['identity' => self::fileIdentity($file), 'sha256' => hash('sha256', $bytes)];
        }
        return ['release_base' => $releaseBase, 'tree' => $tree, 'bin' => $bin, 'files' => $states];
    }

    public static function erase(AF_AGE_InstallerFiles $files, string $root, string $id, array $expected): void
    {
        self::channel($id);
        $base = $root.'/releases';
        $path = $base.'/'.$id;
        AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($base)) === $expected['release_base'],
            'MANAGEMENT_RECOVERY');
        if ($files->missing($path)) {
            return;
        }
        AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($path)) === $expected['tree'],
            'MANAGEMENT_RECOVERY');
        self::entries($path, ['manifest.json', 'manifest.sig', 'bin']);
        $bin = $path.'/bin';
        if (!$files->missing($bin)) {
            AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($bin)) === $expected['bin'],
                'MANAGEMENT_RECOVERY');
            self::entries($bin, ['af-engine']);
        }
        $present = [];
        foreach (self::FILES as $name => $limit) {
            if (($name === 'bin/af-engine' && $files->missing($bin)) || $files->missing($path.'/'.$name)) {
                continue;
            }
            $modes = $name === 'bin/af-engine' ? [0500] : [0400, 0600];
            $file = $files->node($path.'/'.$name, 0100000, $modes);
            AF_AGE_ReleaseManifest::require(self::fileIdentity($file) === $expected['files'][$name]['identity']
                && hash_equals($expected['files'][$name]['sha256'], hash('sha256', $files->read($path.'/'.$name, $limit, $modes))),
                'MANAGEMENT_RECOVERY');
            $present[] = $name;
        }
        foreach ($present as $name) {
            AF_AGE_ReleaseManifest::require(@unlink($path.'/'.$name), 'MANAGEMENT_RECOVERY');
        }
        if (!$files->missing($bin)) {
            AF_AGE_ReleaseManifest::require(@rmdir($bin), 'MANAGEMENT_RECOVERY');
        }
        AF_AGE_ReleaseManifest::require(@rmdir($path), 'MANAGEMENT_RECOVERY');
    }

    private static function entries(string $path, array $allowed): void
    {
        $directory = @opendir($path);
        AF_AGE_ReleaseManifest::require(is_resource($directory), 'MANAGEMENT_RELEASE_UNSAFE');
        try {
            while (($name = readdir($directory)) !== false) {
                AF_AGE_ReleaseManifest::require(in_array($name, ['.', '..', ...$allowed], true), 'MANAGEMENT_RELEASE_UNSAFE');
            }
        } finally {
            closedir($directory);
        }
    }

    private static function fileIdentity(array $stat): array
    {
        return AF_AGE_RuntimePaths::identity($stat) + array_intersect_key($stat, array_flip(['size', 'mtime', 'ctime', 'nlink']));
    }
}
