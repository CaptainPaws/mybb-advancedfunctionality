<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');
require_once dirname(__DIR__, 2).'/forum-header.php';
af_forum_header_require('adaptivethemeframework/visual-families.php');

function af_atf_background_upload_limit(): int
{
    $limit = 8 * 1024 * 1024;
    foreach (['upload_max_filesize','post_max_size'] as $key) {
        $configured = ini_parse_quantity((string)ini_get($key));
        if ($configured > 0) $limit = min($limit, $configured);
    }
    return $limit;
}

function af_atf_background_codecs(): array
{
    $codecs = [
        'image/jpeg'=>['jpg','imagecreatefromjpeg','imagejpeg',88],
        'image/png'=>['png','imagecreatefrompng','imagepng',4],
        'image/webp'=>['webp','imagecreatefromwebp','imagewebp',88],
        'image/avif'=>['avif','imagecreatefromavif','imageavif',80],
    ];
    return array_filter($codecs, static fn(array $codec): bool => function_exists($codec[1]) && function_exists($codec[2]));
}

/** Only files created by the current failed write may be physically removed. */
function af_atf_background_discard_upload(array $files): void
{
    foreach ($files as $file) {
        if (is_string($file) && preg_match('~^uploads/(?:af_atf_backgrounds|af_atf_forum_images)/(?:[a-f0-9]{32}(?:-thumb)?\.(?:jpg|png|webp|avif)|\.originals/[a-f0-9]{32}\.original)$~D', $file)) {
            @unlink(MYBB_ROOT.$file);
        }
    }
}

function af_atf_background_upload(array $file, bool $forum = false): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(in_array($error, [UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE], true)
            ? af_atf_header_lang('upload_limit') : af_atf_header_lang('upload_incomplete'));
    }
    $tmp = $file['tmp_name'] ?? null;
    if (!is_string($tmp) || !is_uploaded_file($tmp)) throw new RuntimeException(af_atf_header_lang('upload_invalid'));
    $bytes = filesize($tmp);
    if (!$bytes || $bytes > af_atf_background_upload_limit()) throw new RuntimeException(af_atf_header_lang('upload_size'));
    if (!class_exists('finfo')) throw new RuntimeException(af_atf_header_lang('upload_fileinfo'));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $codecs = af_atf_background_codecs();
    if (!is_string($mime) || !isset($codecs[$mime])) {
        throw new RuntimeException(af_atf_header_lang('upload_format'));
    }
    $size = @getimagesize($tmp);
    if (!$size || $size['mime'] !== $mime) throw new RuntimeException(af_atf_header_lang('upload_structure'));
    [$width,$height] = $size;
    if ($width < 1 || $height < 1 || max($width, $height) > 4096 || $width * $height > 12000000) {
        throw new RuntimeException(af_atf_header_lang('upload_dimensions'));
    }
    $orientation = 1;
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp, 'IFD0');
        $orientation = (int)($exif['Orientation'] ?? 1);
    }
    $rotation = match ($orientation) {
        3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
    };
    $memoryLimit = ini_parse_quantity((string)ini_get('memory_limit'));
    if ($memoryLimit > 0 && memory_get_usage(true) + $width * $height * ($rotation === 0 ? 6 : 10) + 33554432 > $memoryLimit) {
        throw new RuntimeException(af_atf_header_lang('upload_memory'));
    }

    [$ext,$decode,$encode,$quality] = $codecs[$mime];
    $failed = false;
    set_error_handler(static function () use (&$failed): bool { $failed = true; return true; }, E_WARNING);
    try {
        $image = $decode($tmp);
    } finally {
        restore_error_handler();
    }
    if ($failed || !$image) throw new RuntimeException(af_atf_header_lang('upload_decode'));

    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
    }
    if ($rotation !== 0) {
        $image = imagerotate($image, $rotation, 0);
        if (!$image) throw new RuntimeException(af_atf_header_lang('upload_orientation'));
        $width = imagesx($image);
        $height = imagesy($image);
    }

    $root = realpath(MYBB_ROOT);
    $prefix = $forum ? 'uploads/af_atf_forum_images/' : 'uploads/af_atf_backgrounds/';
    $directory = $root.DIRECTORY_SEPARATOR.rtrim($prefix, '/');
    if (!$root || realpath($root.'/uploads') !== $root.'/uploads'
        || (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory))
        || realpath($directory) !== $directory || !is_writable($directory)) {
        throw new RuntimeException(af_atf_header_lang('upload_directory'));
    }

    $originals = $directory.'/.originals';
    if ((!is_dir($originals) && !@mkdir($originals, 0700) && !is_dir($originals))
        || realpath($originals) !== $originals || !is_writable($originals)) {
        throw new RuntimeException(af_atf_header_lang('upload_original_directory'));
    }

    require_once MYBB_ROOT.'inc/functions_image.php';
    $name = bin2hex(random_bytes(16));
    $files = [
        'image'=>$prefix.$name.'.'.$ext,
        'thumbnail'=>$prefix.$name.'-thumb.'.$ext,
        'original'=>$prefix.'.originals/'.bin2hex(random_bytes(16)).'.original',
    ];
    $complete = false;
    try {
        if ($forum && max($width, $height) > 1440) {
            $ratio = 1440 / max($width, $height);
            $width = max(1, (int)round($width * $ratio));
            $height = max(1, (int)round($height * $ratio));
            $image = imagescale($image, $width, $height);
            if (!$image) throw new RuntimeException(af_atf_header_lang('upload_resize'));
        }
        imagesavealpha($image, true);
        if (!@$encode($image, MYBB_ROOT.$files['image'], $quality) || !is_file(MYBB_ROOT.$files['image'])) {
            throw new RuntimeException(af_atf_header_lang('upload_save'));
        }
        if (filesize(MYBB_ROOT.$files['image']) > 24 * 1024 * 1024) {
            throw new RuntimeException(af_atf_header_lang('upload_output_size'));
        }
        $scaled = scale_image($width, $height, 420, 280);
        $thumb = imagecreatetruecolor($scaled['width'], $scaled['height']);
        if (!$thumb) throw new RuntimeException(af_atf_header_lang('upload_thumb_prepare'));
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        if (!imagecopyresampled($thumb, $image, 0, 0, 0, 0, $scaled['width'], $scaled['height'], $width, $height)
            || !@$encode($thumb, MYBB_ROOT.$files['thumbnail'], $quality) || !is_file(MYBB_ROOT.$files['thumbnail'])) {
            throw new RuntimeException(af_atf_header_lang('upload_thumb_save'));
        }
        // Only encoded raster derivatives have a public image URL. Keep the upload byte-for-byte.
        if (!move_uploaded_file($tmp, MYBB_ROOT.$files['original']) || !@chmod(MYBB_ROOT.$files['original'], 0600)) {
            throw new RuntimeException(af_atf_header_lang('upload_original_save'));
        }
        $complete = true;
        return $files;
    } finally {
        if (!$complete) af_atf_background_discard_upload($files);
    }
}

/** Shared markup for the ACP upload and client-side draft. */
function af_atf_background_upload_control(string $label, bool $required = false): string
{
    $e = 'af_atf_header_escape';
    $caps = af_atf_background_codecs();
    $limit = af_atf_background_upload_limit();
    $unavailable = match (true) {
        !filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN) => af_atf_header_lang('upload_disabled'),
        !class_exists('finfo') => af_atf_header_lang('upload_format_check'),
        !$caps => af_atf_header_lang('upload_codecs'),
        default => '',
    };
    $formats = array_map(static fn(array $codec): string => $codec[0] === 'jpg' ? 'JPEG' : strtoupper($codec[0]), $caps);
    $messages = [];
    foreach (['limit', 'format', 'prepare', 'kb', 'read', 'cancelled', 'one', 'no_drop', 'wait', 'processing'] as $key) {
        $messages[$key] = af_atf_header_lang('js_upload_'.$key);
    }
    $messages['dimensions'] = af_atf_header_lang('upload_dimensions');
    return '<div class="atf-acp-bg-drop" data-atf-drop data-atf-upload-limit="'.$limit.'" data-atf-upload-messages="'.$e(json_encode($messages)).'"><label><strong>'.$e($label).'</strong>'
        .'<input type="file" name="atf_background_file" accept="'.$e(implode(',', array_keys($caps))).'"'
        .($required ? ' required' : '').($unavailable !== '' ? ' disabled' : '').'></label>'
        .'<small>'.$e(af_atf_header_lang('upload_hint', (string)round($limit / 1024 / 1024, 1)))
        .($formats ? ' · '.implode(', ', $formats) : '').'</small>'
        .($unavailable !== '' ? '<p class="error" role="alert">'.$e($unavailable).'</p>' : '')
        .'<button class="button" type="button" data-atf-cancel-file hidden>'.htmlspecialchars_uni(af_atf_header_lang('upload_cancel')).'</button>'
        .'<p role="status" aria-live="polite" data-atf-file-status></p><progress aria-label="'.htmlspecialchars_uni(af_atf_header_lang('upload_progress')).'" hidden></progress></div>';
}


/** Shared range control for the global and forum image editors. */
function af_atf_image_admin_range(string $name, string $label, int $min, int $max, int $value,
    string $output, array $attributes, string $actions): string
{
    $e = 'af_atf_header_escape';
    $data = '';
    foreach ($attributes as $key => $text) {
        if (preg_match('/^data-[a-z-]+$/D', $key)) $data .= ' '.$key.'="'.$e($text).'"';
    }
    return '<div class="atf-acp-bg-control"><label class="atf-acp-range">'.$e($label).' <output>'.$e($output).'</output>'
        .'<input type="range" min="'.$min.'" max="'.$max.'" name="'.$e($name).'" value="'.$value.'"'.$data.'></label>'
        .$actions.'</div>';
}
