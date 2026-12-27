<?php
declare(strict_types=1);

namespace ATF\Assets;

use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Media
{
    public const SVG_POLICY = 'atf-local-svg-v7';

    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml',
    ];

    public function __construct(private readonly Storage $storage, private readonly Operations $queue,
        private readonly object $db) {}

    public static function configured(object $db): self
    {
        require_once dirname(__DIR__).'/Infrastructure/Environment.php';
        if (!\ATF\Infrastructure\Environment::mediaAllowed()
            || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true
            || !$db->table_exists('af_atf_media')) {
            throw new DomainException('atf.media_disabled');
        }
        require_once dirname(__DIR__).'/Infrastructure/Operations.php';
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        return new self(Storage::configured(), new Operations($db), $db);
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
            if (!in_array($derivative['policy'] ?? null, ['atf-gradient-svg-v2','atf-local-svg-v3','atf-local-svg-v4','atf-local-svg-v5','atf-local-svg-v6',self::SVG_POLICY], true)) {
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
        unset($derivative['acceptance'], $derivative['acceptanceFailure'], $derivative['admitted']);
        return [$derivative, $bytes];
    }

    public function inspect(int $id, int $actor): array
    {
        if (!\ATF\Application\StudioV1::allowed('assets')) throw new DomainException('atf.media_denied');
        $table = TABLE_PREFIX.'af_atf_media';
        $result = $this->db->write_query("SELECT original_hash,mime,derivative FROM {$table}
            WHERE id={$id} AND actor={$actor} AND state IN ('review','accepted')", true);
        $record = $result ? $this->db->fetch_array($result) : null;
        if (!$record) throw new DomainException('atf.media_state');
        return self::verifiedDerivative($this->storage, $record);
    }

    public function submit(array $file, bool $svgOnly = false, bool $catalogUpload = false): array
    {
        global $mybb;
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
        \ATF\Infrastructure\QueueReadiness::ensure($this->db);
        $plan = [];
        foreach (['cropWidth'=>0,'cropHeight'=>0,'focusX'=>50,'focusY'=>50,'quality'=>88] as $key=>$default) {
            $value = $mybb->get_input($key);
            if ($value !== '' && (!ctype_digit($value) || strlen($value)>4)) throw new DomainException('atf.crop');
            $plan[$key] = $value === '' ? $default : (int)$value;
        }
        self::checkPlan($plan);
        $source = $this->quarantine($file,$svgOnly);
        return $this->schedule($source, $source['mime'] === 'image/svg+xml' ? [] : $plan, $catalogUpload);
    }

    public function submitSvgSource(string $bytes): array
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('assets')
            || !\ATF\Application\StudioV1::allowed('templates')
            || $bytes === '') {
            throw new DomainException('atf.svg_source');
        }
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
        \ATF\Infrastructure\QueueReadiness::ensure($this->db);
        require_once __DIR__.'/SvgInspector.php';
        $limit = min(SvgInspector::MAX_BYTES, $this->storage->maximumBytes(), $this->queue->limit('upload'));
        if (strlen($bytes) > $limit) throw new DomainException('atf.svg_size');
        self::checkSvgMime($bytes);
        $digest = hash('sha256', $bytes);
        $this->storage->archive($this->storage->stage($bytes, $limit), $digest);
        return $this->schedule(['sha256'=>$digest, 'mime'=>'image/svg+xml', 'bytes'=>strlen($bytes)], [], true);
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

    private static function checkPlan(array $plan): void
    {
        foreach (['cropWidth'=>4096,'cropHeight'=>4096,'focusX'=>100,'focusY'=>100,'quality'=>100] as $k=>$max) {
            if (!is_int($plan[$k] ?? null) || $plan[$k]<0 || $plan[$k]>$max) throw new DomainException('atf.crop');
        }
        if (($plan['cropWidth'] === 0) !== ($plan['cropHeight'] === 0) || $plan['quality'] < 30) {
            throw new DomainException('atf.crop');
        }
    }

    private function schedule(array $source, array $plan = [], bool $catalogUpload = false): array
    {
        $actor = (int)$GLOBALS['mybb']->user['uid'];
        $table = TABLE_PREFIX.'af_atf_media';
        $hash = $source['sha256'];
        $mime = $source['mime'];
        $size = (int)$source['bytes'];
        $acceptance = [];
        if ($catalogUpload) {
            require_once __DIR__.'/MediaAcceptance.php';
            $acceptance = MediaAcceptance::intent($this->db, $mime);
        }
        $pending = $this->db->escape_string(json_encode(['plan'=>$plan, 'acceptance'=>$acceptance], JSON_THROW_ON_ERROR));
        if (!$this->db->write_query("INSERT INTO {$table} (actor,original_hash,mime,bytes,state,derivative,created_at)
            VALUES ({$actor},'{$hash}','{$mime}',{$size},'quarantined','{$pending}',UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)", true)) {
            throw new \RuntimeException('atf.media_record');
        }
        $id = (int)$this->db->insert_id();
        if ($plan) {
            $saved = $this->db->fetch_array($this->db->write_query("SELECT derivative FROM {$table} WHERE id={$id} AND actor={$actor}"));
            $stored = json_decode($saved['derivative'] ?? '{}', true, 32, JSON_THROW_ON_ERROR)['plan'] ?? [];
            if (!$stored) $stored = ['cropWidth'=>0,'cropHeight'=>0,'focusX'=>50,'focusY'=>50,'quality'=>88];
            if ($stored != $plan) throw new DomainException('atf.original_already_processed');
        }
        $job = null;
        if ($mime === 'image/svg+xml') {
            $job = $this->queue->enqueue('svg_inspect', $actor, $id, $hash, self::SVG_POLICY);
        } elseif (in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/avif'], true)) {
            $job = $this->queue->enqueue('raster', $actor, $id, $hash, 'raster-v1');
        }
        return ['mediaId' => $id, 'operationId' => $job, 'public' => false];
    }

    public function reject(int $id, int $actor): void
    {
        $table = TABLE_PREFIX.'af_atf_media';
        if ($id < 1 || $actor < 1 || !$this->db->write_query("UPDATE {$table} SET state='rejected'
            WHERE id={$id} AND actor={$actor} AND state='review'", true) || $this->db->affected_rows() !== 1) {
            throw new DomainException('atf.media_state');
        }
    }

    public function reprocessSvg(int $id): array
    {
        $actor = (int)$GLOBALS['mybb']->user['uid'];
        $table = TABLE_PREFIX.'af_atf_media';
        $row = $this->db->fetch_array($this->db->write_query("SELECT original_hash FROM {$table}
            WHERE id={$id} AND actor={$actor} AND mime='image/svg+xml' AND (state IN ('isolated','quarantined') OR
                (state='review' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(derivative,'$.policy')),'')<>'".self::SVG_POLICY."'))"));
        if (!$row) throw new DomainException('atf.media_state');
        $job = $this->queue->enqueue('svg_inspect', $actor, $id, $row['original_hash'], self::SVG_POLICY);
        $this->queue->retry($job, $actor, 'svg_inspect');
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
        $svgJob = $job['kind'] === 'svg_inspect' && $row['mime'] === 'image/svg+xml';
        $stored = json_decode($row['derivative'] ?? '{}', true, 32, JSON_THROW_ON_ERROR);
        if ($row['state'] === 'accepted') return 100;
        if ($row['state'] === 'review' && (!$svgJob || ($stored['policy'] ?? null) === self::SVG_POLICY)) {
            require_once __DIR__.'/MediaAcceptance.php';
            MediaAcceptance::apply($this->db, $id, $actor, $stored);
            return 100;
        }
        if ($row['state'] !== 'quarantined' && !($svgJob && in_array($row['state'], ['isolated','review'], true))) {
            throw new DomainException('atf.media_state');
        }
        if ($svgJob) {
            require_once __DIR__.'/SvgInspector.php';
            $removed = $detail = [];
            $stage = 'read_original';
            try {
                $originalBytes = $this->storage->readPrivate($row['original_hash'], SvgInspector::MAX_BYTES);
                $geometry = SvgInspector::derivative($originalBytes, $row['original_hash'], $removed, $detail,
                    $deadline, $stage);
                $clean = $geometry['markup'];
                unset($geometry['markup']);
                $stage = 'store_derivative';
                $digest = hash('sha256', $clean);
                $this->storage->archive($this->storage->stage($clean, SvgInspector::MAX_BYTES), $digest);
            } catch (\Throwable $error) {
                $code = $error instanceof DomainException ? $error->getMessage() : 'atf.svg_processing';
                $report = $this->db->escape_string(json_encode(['error'=>$code,'stage'=>$stage,'detail'=>$detail,
                    'removed'=>$removed] + array_intersect_key($stored, ['acceptance'=>true]), JSON_THROW_ON_ERROR));
                $this->db->write_query("UPDATE {$table} SET derivative='{$report}' WHERE id={$id}
                    AND original_hash='{$row['original_hash']}' AND state IN ('quarantined','isolated')",true);
                throw $error;
            }
            $result = ['source' => $row['original_hash'], 'sha256' => $digest,
                'bytes' => strlen($clean), 'mime' => 'image/svg+xml',
                'policy' => self::SVG_POLICY, 'geometry' => $geometry, 'removed'=>$removed];
            $state = 'review';
        } elseif ($job['kind'] === 'raster') {
            $plan = $stored['plan'] ?? [];
            $result = $this->raster($row['original_hash'], $deadline, $plan);
            $state = 'review';
        } else {
            throw new DomainException('atf.invalid_media_job');
        }
        if (!empty($stored['acceptance'])) $result['acceptance'] = $stored['acceptance'];
        $json = $this->db->escape_string(json_encode($result, JSON_THROW_ON_ERROR));
        $original = $this->db->escape_string($row['original_hash']);
        $previous = $row['state'];
        $this->db->write_query("UPDATE {$table} SET derivative='{$json}',state='{$state}'
            WHERE id={$id} AND state='{$previous}' AND original_hash='{$original}'");
        if ($this->db->affected_rows() !== 1) {
            throw new DomainException('atf.media_conflict');
        }
        require_once __DIR__.'/MediaAcceptance.php';
        MediaAcceptance::apply($this->db, $id, $actor, $result);
        return 100;
    }

    /** ACP only. The original is always private and never returned as a URL. */
    public function quarantine(array $file, bool $svgOnly = false): array
    {
        global $mybb;
        if (!defined('IN_ADMINCP') || $mybb->request_method !== 'post'
            || !\ATF\Application\StudioV1::allowed('assets')
            || !verify_post_check($mybb->get_input('my_post_key'), true)) {
            throw new DomainException('atf.upload_denied');
        }
        $tmp = $file['tmp_name'] ?? null;
        if ($svgOnly && in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new DomainException('atf.svg_size');
        }
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || !is_string($file['name'] ?? null)
            || !preg_match('/^[\p{L}\p{N}_ -]{1,120}\.([a-z0-9]{2,5})$/iuD', $file['name'], $match)) {
            throw new DomainException('atf.upload_name');
        }
        $extension = strtolower($match[1]);
        if ($svgOnly && $extension !== 'svg') throw new DomainException('atf.svg_source');
        return $this->isolate($tmp, $extension);
    }

    private function isolate(string $tmp, string $ext): array
    {
        $mime = self::TYPES[$ext] ?? throw new DomainException('atf.upload_type');
        if (!in_array($mime, \ATF\Infrastructure\Environment::mediaTypes(), true)) {
            throw new DomainException('atf.codec_unavailable');
        }
        $limit = min($this->storage->maximumBytes(), $this->queue->limit('upload'), match ($ext) {
            'svg' => 524288, default => 4194304,
        });
        $size = filesize($tmp);
        if ($ext === 'svg' && $size > $limit) throw new DomainException('atf.svg_size');
        if (!$size || $size > $limit || !class_exists(\finfo::class)
            || ($ext !== 'svg' && (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $mime)) {
            throw new DomainException('atf.upload_content');
        }
        $bytes = file_get_contents($tmp, false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) !== $size) {
            throw new DomainException('atf.incomplete_upload');
        }
        if ($ext === 'svg') self::checkSvgMime($bytes);
        $digest = hash('sha256', $bytes);
        $this->storage->archive($this->storage->stage($bytes, $limit), $digest);
        return ['sha256' => $digest, 'bytes' => $size, 'mime' => $mime, 'status' => 'quarantined'];
    }

    private static function checkSvgMime(string $bytes): void
    {
        // libmagic can classify SVG with a prolog as generic XML or text. Only the worker
        // parses these private bytes and it requires a safe SVG root and derivative.
        if (!class_exists(\finfo::class) || !preg_match('//u', $bytes) || str_contains($bytes, "\0")
            || !preg_match('/^\s*</', str_starts_with($bytes, "\xEF\xBB\xBF") ? substr($bytes,3) : $bytes)
            || !in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes),
                ['image/svg+xml','application/xml','text/xml','text/plain'], true)) {
            throw new DomainException('atf.svg_source');
        }
    }

    /** Worker only. This output still needs publication review and a public storage gate. */
    public function raster(string $digest, float $deadline, array $plan = []): array
    {
        if (!\ATF\Infrastructure\Environment::workerAllowed()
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
        if ($plan) self::checkPlan($plan);
        $width = ($plan['cropWidth'] ?? 0) ?: $info[0];
        $height = ($plan['cropHeight'] ?? 0) ?: $info[1];
        if ($width > $info[0] || $height > $info[1]) throw new DomainException('atf.crop_upscale');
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
            if ($width !== $info[0] || $height !== $info[1]) {
                $factor = min($info[0]/$width, $info[1]/$height);
                $w = (int)round($width*$factor);
                $h = (int)round($height*$factor);
                $x = max(0, min($info[0]-$w, (int)round($info[0]*$plan['focusX']/100-$w/2)));
                $y = max(0, min($info[1]-$h, (int)round($info[1]*$plan['focusY']/100-$h/2)));
                $canvas = imagecreatetruecolor($width, $height);
                if (!$canvas || !imagealphablending($canvas, false)
                    || !imagecopyresampled($canvas,$image,0,0,$x,$y,$width,$height,$w,$h)) {
                    throw new DomainException('atf.crop_failed');
                }
                $image = $canvas;
            }
            imagesavealpha($image, true);
            $webp = function_exists('imagewebp') && function_exists('imagepalettetotruecolor');
            if ($webp && !imageistruecolor($image)) {
                $webp = imagepalettetotruecolor($image);
            }
            ob_start();
            try {
                $ok = $webp ? imagewebp($image, null, $plan['quality'] ?? 88) : imagepng($image, null, 6);
                $encoded = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        } finally {
            restore_error_handler();
        }
        $type = $webp ? 'image/webp' : 'image/png';
        $check = $encoded ? @getimagesizefromstring($encoded) : false;
        if (!$ok || $failed || !$check || $check['mime'] !== $type || $check[0] !== $width
            || $check[1] !== $height || microtime(true) >= $deadline) {
            throw new DomainException('atf.encode');
        }
        $hash = hash('sha256', $encoded);
        $key = $this->storage->stage($encoded, $this->queue->limit('upload'));
        $this->storage->archive($key, $hash);
        return ['source' => $digest, 'sha256' => $hash, 'bytes' => strlen($encoded),
            'plan'=>$plan, 'mime' => $type, 'width' => $check[0], 'height' => $check[1]];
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
