<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Storage
{
    private array $roots = [];

    /** Precreated, operator-controlled directories. No path comes from an upload. */
    public function __construct(string $webroot, string $private, string $temporary, string $public)
    {
        self::requireVerified();
        $this->roots = self::validate($webroot, $private, $temporary, $public);
    }

    private static function requireVerified(): void
    {
        if (!defined('ATF_STORAGE_VERIFIED') || ATF_STORAGE_VERIFIED !== true) {
            throw new \RuntimeException('atf.storage_disabled');
        }
    }

    private static function validate(string $webroot, string $private, string $temporary, string $public): array
    {
        $roots = [];
        $forum = realpath(MYBB_ROOT);
        if (!$forum || !str_starts_with($forum.'/', $webroot.'/')) {
            throw new \DomainException('atf.storage_webroot');
        }
        foreach (compact('webroot', 'private', 'temporary', 'public') as $key => $path) {
            if (!str_starts_with($path, '/') || $path === '/' || realpath($path) !== $path || !is_dir($path)) {
                throw new \DomainException('atf.invalid_root');
            }
            foreach ($roots as $other => $root) {
                if ($other === 'webroot' && $key === 'public' && str_starts_with($path, $root.'/')) {
                    continue;
                }
                if (str_starts_with($path.'/', $root.'/') || str_starts_with($root.'/', $path.'/')) {
                    throw new \DomainException('atf.overlap');
                }
            }
            if ($key !== 'webroot' && (!is_writable($path) || (fileperms($path) & 0002))) {
                throw new \DomainException('atf.storage_permissions');
            }
            $roots[$key] = $path;
        }
        $temporaryDevice = @stat($temporary)['dev'] ?? null;
        if ($temporaryDevice === null || $temporaryDevice !== (@stat($private)['dev'] ?? null)
            || $temporaryDevice !== (@stat($public)['dev'] ?? null)) {
            throw new \DomainException('atf.cross_device');
        }
        return $roots;
    }

    private static function configuration(): array
    {
        if (!defined('ATF_STORAGE_ROOTS') || !is_array(ATF_STORAGE_ROOTS)) {
            throw new \DomainException('atf.storage_roots');
        }
        if (!function_exists('fsync') || !function_exists('link')) {
            throw new \DomainException('atf.storage_functions');
        }
        $paths = [];
        foreach (['webroot', 'private', 'temporary', 'public'] as $key) {
            if (!is_string(ATF_STORAGE_ROOTS[$key] ?? null)) {
                throw new \DomainException('atf.invalid_root');
            }
            $paths[] = ATF_STORAGE_ROOTS[$key];
        }
        return $paths;
    }

    public static function configured(): self
    {
        self::requireVerified();
        return new self(...self::configuration());
    }

    /** Read-only checks. A matching device number does not prove hard-link or web ACL behavior. */
    public static function inspect(): array
    {
        $verified = defined('ATF_STORAGE_VERIFIED') && ATF_STORAGE_VERIFIED === true;
        try {
            $roots = self::validate(...self::configuration());
            $areas = [];
            foreach (['private','temporary','public'] as $area) {
                $total = @disk_total_space($roots[$area]);
                $free = @disk_free_space($roots[$area]);
                $areas[$area] = ['totalBytes'=>$total ?: null, 'freeBytes'=>$free === false ? null : $free];
            }
            return ['verified'=>$verified, 'reason'=>'', 'areas'=>$areas];
        } catch (\DomainException $error) {
            return ['verified'=>$verified, 'reason'=>$error->getMessage(), 'areas'=>[]];
        }
    }

    public function readPrivate(string $digest, int $limit): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest) || $limit < 1 || $limit > 67108864) {
            throw new \DomainException('atf.storage_key');
        }
        $path = $this->roots['private'].'/'.$digest;
        if (!is_file($path) || is_link($path) || filesize($path) > $limit) {
            throw new \DomainException('atf.storage_file');
        }
        $bytes = file_get_contents($path, false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) > $limit || hash('sha256', $bytes) !== $digest) {
            throw new \DomainException('atf.storage_digest');
        }
        return $bytes;
    }

    public function stage(string $bytes, int $limit): string
    {
        if ($bytes === '' || strlen($bytes) > min(67108864, $limit)) {
            throw new \DomainException('atf.size');
        }
        $key = bin2hex(random_bytes(16));
        $path = $this->roots['temporary'].'/'.$key;
        $stream = fopen($path, 'xb');
        if (!$stream) {
            throw new \RuntimeException('atf.stage');
        }
        try {
            if (!chmod($path, 0600) || fwrite($stream, $bytes) !== strlen($bytes) || !fflush($stream)
                || !fsync($stream)) {
                throw new \RuntimeException('atf.write');
            }
        } catch (\Throwable $error) {
            fclose($stream);
            @unlink($path);
            throw $error;
        }
        fclose($stream);
        return $key;
    }

    /** Only the verified compiler stylesheet may cross the storage boundary. */
    public function publishCss(string $css, string $digest): void
    {
        $this->promote($css, $digest, 'css', 1048576);
    }

    public function publishDerivative(array $media): string
    {
        require_once dirname(__DIR__).'/Assets/Media.php';
        $ext = match ($media['mime'] ?? null) {
            'image/png'=>'png', 'image/webp'=>'webp', 'image/svg+xml'=>'svg',
            default=>throw new \DomainException('atf.media_type'),
        };
        if (!is_string($media['source'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $media['source'])) {
            throw new \DomainException('atf.media_source');
        }
        [, $bytes] = \ATF\Assets\Media::verifiedDerivative($this, [
            'mime'=>$media['mime'], 'original_hash'=>$media['source'],
            'derivative'=>json_encode($media, JSON_THROW_ON_ERROR),
        ]);
        $this->promote($bytes, $media['sha256'], $ext, 4194304);
        return $media['sha256'].'.'.$ext;
    }

    private function promote(string $bytes, string $digest, string $extension, int $limit): void
    {
        if (!hash_equals(hash('sha256', $bytes), $digest)) throw new \DomainException('atf.artifact_digest');
        $target = $this->roots['public'].'/'.$digest.'.'.$extension;
        if (!file_exists($target)) {
            $file = $this->roots['temporary'].'/'.$this->stage($bytes, $limit);
            try {
                if (!chmod($file, 0644) || (!@link($file, $target) && !file_exists($target))) {
                    throw new \RuntimeException('atf.artifact_promote');
                }
            } finally {
                @unlink($file);
            }
        }
        if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $digest) {
            throw new \DomainException('atf.artifact_integrity');
        }
    }

    /** Private originals only. Public promotion requires the later build verifier. */
    public function archive(string $key, string $digest): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw new \DomainException('atf.storage_key');
        }
        $from = $this->roots['temporary'].'/'.$key;
        $to = $this->roots['private'].'/'.$digest;
        if (is_file($to) && !is_link($to) && hash_file('sha256', $to) === $digest) {
            if (is_file($from) && !is_link($from) && hash_file('sha256', $from) === $digest) @unlink($from);
            return;
        }
        if (!is_file($from) || is_link($from) || hash_file('sha256', $from) !== $digest || (!@link($from, $to) && (is_link($to) || !is_file($to) || hash_file('sha256', $to) !== $digest))) {
            throw new \RuntimeException('atf.archive');
        }
        @unlink($from);
    }
}
