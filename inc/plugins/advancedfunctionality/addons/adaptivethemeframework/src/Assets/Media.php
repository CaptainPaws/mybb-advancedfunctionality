<?php
declare(strict_types=1);

namespace ATF\Assets;

use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Media
{
    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml',
    ];

    public function __construct(private readonly Storage $storage, private readonly Operations $queue,
        private readonly object $db) {}

    public static function configured(object $db): self
    {
        if (!defined('ATF_MEDIA_ENABLED') || ATF_MEDIA_ENABLED !== true
            || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true
            || !$db->table_exists('af_atf_media')) {
            throw new DomainException('atf.media_disabled');
        }
        require_once dirname(__DIR__).'/Infrastructure/Operations.php';
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        return new self(Storage::configured(), new Operations($db,
            defined('ATF_STUDIO_LIMITS') ? ATF_STUDIO_LIMITS : []), $db);
    }

    public static function verifiedDerivative(Storage $storage, array $record): array
    {
        $derivative = json_decode($record['derivative'], true, 32, JSON_THROW_ON_ERROR);
        $mime = $derivative['mime'] ?? null;
        if (($derivative['source'] ?? null) !== $record['original_hash']
            || !in_array($mime, ['image/svg+xml', 'image/webp', 'image/png'], true)
            || ($record['mime'] === 'image/svg+xml') !== ($mime === 'image/svg+xml')
            || !is_string($derivative['sha256'] ?? null)
            || !is_int($derivative['bytes'] ?? null)) {
            throw new DomainException('atf.unverified_derivative');
        }
        $bytes = $storage->readPrivate($derivative['sha256'], 4194304);
        if (strlen($bytes) !== $derivative['bytes']) throw new DomainException('atf.derivative_size');
        if ($mime === 'image/svg+xml') {
            if (!in_array($derivative['policy'] ?? null, ['atf-gradient-svg-v2','atf-local-svg-v3'], true)) {
                throw new DomainException('atf.svg_policy');
            }
            require_once __DIR__.'/SvgInspector.php';
            SvgInspector::inspect($bytes);
        } else {
            $image = @getimagesizefromstring($bytes);
            if (!$image || $image['mime'] !== $mime || $image[0] !== ($derivative['width'] ?? null)
                || $image[1] !== ($derivative['height'] ?? null)) {
                throw new DomainException('atf.derivative_dimensions');
            }
        }
        return [$derivative, $bytes];
    }

    public function inspect(int $id, int $actor): array
    {
        if (!\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.media_denied');
        $table = TABLE_PREFIX.'af_atf_media';
        $result = $this->db->write_query("SELECT original_hash,mime,derivative FROM {$table}
            WHERE id={$id} AND actor={$actor} AND state='review'", true);
        $record = $result ? $this->db->fetch_array($result) : null;
        if (!$record) throw new DomainException('atf.media_state');
        return self::verifiedDerivative($this->storage, $record);
    }

    public function submit(array $file): array
    {
        return $this->schedule($this->quarantine($file));
    }

    public function submitSvgSource(string $bytes): array
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('assets')
            || !\ATF\Application\StudioV1::allowed('templates')
            || strlen($bytes) > min(524288, $this->queue->limit('upload')) || !class_exists(\finfo::class)
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'image/svg+xml') {
            throw new DomainException('atf.svg_source');
        }
        $digest = hash('sha256', $bytes);
        $this->storage->archive($this->storage->stage($bytes, 524288), $digest);
        return $this->schedule(['sha256'=>$digest, 'mime'=>'image/svg+xml', 'bytes'=>strlen($bytes)]);
    }

    public function migrateBackground(string $relative, string $digest): array
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('security')
            || !\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.upload_denied');
        $file = af_atf_background_file($relative) ?? throw new DomainException('atf.missing_background');
        $source = $this->isolate($file, strtolower(pathinfo($relative, PATHINFO_EXTENSION)));
        if (!hash_equals($digest, $source['sha256'])) throw new DomainException('atf.migration_stale');
        return $this->schedule($source);
    }

    private function schedule(array $source): array
    {
        $actor = (int)$GLOBALS['mybb']->user['uid'];
        $table = TABLE_PREFIX.'af_atf_media';
        $hash = $source['sha256'];
        $mime = $source['mime'];
        $size = (int)$source['bytes'];
        if (!$this->db->write_query("INSERT INTO {$table} (actor,original_hash,mime,bytes,state,created_at)
            VALUES ({$actor},'{$hash}','{$mime}',{$size},'quarantined',UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)", true)) {
            throw new \RuntimeException('atf.media_record');
        }
        $id = (int)$this->db->insert_id();
        $job = null;
        if ($mime === 'image/svg+xml') {
            $job = $this->queue->enqueue('svg_inspect', $actor, $id, $hash, 'svg-inspect-v3');
        } elseif (in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/avif'], true)) {
            $job = $this->queue->enqueue('raster', $actor, $id, $hash, 'raster-v1');
        }
        return ['mediaId' => $id, 'operationId' => $job, 'public' => false];
    }

    public function reprocessSvg(int $id): array
    {
        $actor = (int)$GLOBALS['mybb']->user['uid'];
        $table = TABLE_PREFIX.'af_atf_media';
        $row = $this->db->fetch_array($this->db->write_query("SELECT original_hash FROM {$table}
            WHERE id={$id} AND actor={$actor} AND mime='image/svg+xml' AND state IN ('isolated','quarantined')"));
        if (!$row) throw new DomainException('atf.media_state');
        $job = $this->queue->enqueue('svg_inspect', $actor, $id, $row['original_hash'], 'svg-inspect-v3');
        return ['mediaId' => $id, 'operationId' => $job, 'public' => false];
    }

    public function process(array $job, float $deadline): int
    {
        $id = (int)$job['target'];
        $actor = (int)$job['actor'];
        $table = TABLE_PREFIX.'af_atf_media';
        $row = $this->db->fetch_array($this->db->write_query(
            "SELECT * FROM {$table} WHERE id={$id} AND actor={$actor}"));
        if (!$row || $row['original_hash'] !== $job['input_digest']) {
            throw new DomainException('atf.media_mismatch');
        }
        if ($row['state'] === 'review') {
            return 100;
        }
        if ($row['state'] !== 'quarantined'
            && !($row['state'] === 'isolated' && $job['kind'] === 'svg_inspect')) {
            throw new DomainException('atf.media_state');
        }
        if ($job['kind'] === 'svg_inspect' && $row['mime'] === 'image/svg+xml') {
            require_once __DIR__.'/SvgInspector.php';
            require_once dirname(__DIR__, 4).'/svg-sanitize.php';
            $originalBytes = $this->storage->readPrivate($row['original_hash'], 524288);
            SvgInspector::inspect($originalBytes);
            $clean = af_sanitize_svg($originalBytes);
            $geometry = SvgInspector::inspect($clean, 'atf-'.substr($row['original_hash'], 0, 16).'-');
            $clean = $geometry['markup'];
            unset($geometry['markup']);
            SvgInspector::inspect($clean);
            if (microtime(true) >= $deadline) {
                throw new DomainException('atf.svg_deadline');
            }
            $digest = hash('sha256', $clean);
            $this->storage->archive($this->storage->stage($clean, 524288), $digest);
            $result = ['source' => $row['original_hash'], 'sha256' => $digest,
                'bytes' => strlen($clean), 'mime' => 'image/svg+xml',
                'policy' => 'atf-local-svg-v3', 'geometry' => $geometry];
            $state = 'review';
        } elseif ($job['kind'] === 'raster') {
            $result = $this->raster($row['original_hash'], $deadline);
            $state = 'review';
        } else {
            throw new DomainException('atf.invalid_media_job');
        }
        $json = $this->db->escape_string(json_encode($result, JSON_THROW_ON_ERROR));
        $original = $this->db->escape_string($row['original_hash']);
        $previous = $row['state'] === 'isolated' ? 'isolated' : 'quarantined';
        $this->db->write_query("UPDATE {$table} SET derivative='{$json}',state='{$state}'
            WHERE id={$id} AND state='{$previous}' AND original_hash='{$original}'");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.media_conflict');
        }
        return 100;
    }

    /** ACP only. The original is always private and never returned as a URL. */
    public function quarantine(array $file): array
    {
        global $mybb;
        if (!defined('IN_ADMINCP') || $mybb->request_method !== 'post'
            || !\ATF\Application\StudioV1::allowed('assets')
            || !verify_post_check($mybb->get_input('my_post_key'), true)) {
            throw new DomainException('atf.upload_denied');
        }
        $tmp = $file['tmp_name'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || !is_string($file['name'] ?? null)
            || !preg_match('/^[\p{L}\p{N}_ -]{1,120}\.([a-z0-9]{2,5})$/iuD', $file['name'], $match)) {
            throw new DomainException('atf.upload_name');
        }
        return $this->isolate($tmp, strtolower($match[1]));
    }

    private function isolate(string $tmp, string $ext): array
    {
        $mime = self::TYPES[$ext] ?? throw new DomainException('atf.upload_type');
        $limit = min($this->queue->limit('upload'), match ($ext) {
            'svg' => 524288, default => 4194304,
        });
        $size = filesize($tmp);
        if (!$size || $size > $limit || !class_exists(\finfo::class)
            || (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $mime) {
            throw new DomainException('atf.upload_content');
        }
        $bytes = file_get_contents($tmp, false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) !== $size) {
            throw new DomainException('atf.incomplete_upload');
        }
        $digest = hash('sha256', $bytes);
        $this->storage->archive($this->storage->stage($bytes, $limit), $digest);
        return ['sha256' => $digest, 'bytes' => $size, 'mime' => $mime, 'status' => 'quarantined'];
    }

    /** Worker only. This output still needs publication review and a public storage gate. */
    public function raster(string $digest, float $deadline): array
    {
        if (!defined('ATF_STUDIO_WORKER_ENABLED') || ATF_STUDIO_WORKER_ENABLED !== true
            || !function_exists('imagecreatefromstring') || !function_exists('imagepng')
            || !class_exists(\finfo::class) || microtime(true) >= $deadline) {
            throw new DomainException('atf.codec_unavailable');
        }
        $bytes = $this->storage->readPrivate($digest, $this->queue->limit('upload'));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true)
            || $info['mime'] !== $mime || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 4096
            || $info[0] * $info[1] > $this->queue->limit('pixels')
            || $info[0] * $info[1] * 12 + strlen($bytes) * 2 > $this->queue->limit('bytes')) {
            throw new DomainException('atf.invalid_raster');
        }
        $failed = false;
        set_error_handler(static function () use (&$failed): bool {
            $failed = true;
            return true;
        }, E_WARNING);
        try {
            $image = imagecreatefromstring($bytes);
            if (!$image || $failed || imagesx($image) !== $info[0] || imagesy($image) !== $info[1]) {
                throw new DomainException('atf.decode');
            }
            imagesavealpha($image, true);
            $webp = function_exists('imagewebp') && function_exists('imagepalettetotruecolor');
            if ($webp && !imageistruecolor($image)) {
                $webp = imagepalettetotruecolor($image);
            }
            ob_start();
            try {
                $ok = $webp ? imagewebp($image, null, 88) : imagepng($image, null, 6);
                $encoded = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        } finally {
            restore_error_handler();
        }
        $type = $webp ? 'image/webp' : 'image/png';
        $check = $encoded ? @getimagesizefromstring($encoded) : false;
        if (!$ok || $failed || !$check || $check['mime'] !== $type || $check[0] !== $info[0]
            || $check[1] !== $info[1] || microtime(true) >= $deadline) {
            throw new DomainException('atf.encode');
        }
        $hash = hash('sha256', $encoded);
        $key = $this->storage->stage($encoded, $this->queue->limit('upload'));
        $this->storage->archive($key, $hash);
        return ['source' => $digest, 'sha256' => $hash, 'bytes' => strlen($encoded),
            'mime' => $type, 'width' => $check[0], 'height' => $check[1]];
    }

    /** For codepoints extracted by an approved font parser, never client declarations. */
    public static function coverage(array $codepoints): array
    {
        $set = array_fill_keys($codepoints, true);
        $ranges = ['ru' => array_merge(range(1040, 1103), [1025, 1105]),
            'en' => array_merge(range(65, 90), range(97, 122))];
        $missing = [];
        foreach ($ranges as $locale => $letters) {
            $missing[$locale] = array_values(array_diff($letters, array_keys($set)));
        }
        return $missing;
    }
}
