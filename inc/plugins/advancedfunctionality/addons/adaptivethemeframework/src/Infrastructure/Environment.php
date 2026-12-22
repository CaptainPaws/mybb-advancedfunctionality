<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Storage.php';

final class Environment
{
    private static function allowed(string $setting, string $constant): bool
    {
        global $mybb;
        return (!defined($constant) || constant($constant) === true)
            && (string)($mybb->settings['af_atf_studio_'.$setting] ?? '1') === '1';
    }

    public static function workerAllowed(): bool
    {
        return self::allowed('worker', 'ATF_STUDIO_WORKER_ENABLED');
    }

    public static function mediaAllowed(): bool
    {
        return self::allowed('media', 'ATF_MEDIA_ENABLED');
    }

    public static function mediaTypes(): array
    {
        if (!class_exists(\finfo::class)) return [];
        $types = [];
        if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
            foreach (['png','jpeg','webp','avif'] as $type) {
                if (function_exists('imagecreatefrom'.$type)) $types[] = 'image/'.$type;
            }
        }
        if (class_exists(\DOMDocument::class) && class_exists(\DOMXPath::class)) $types[] = 'image/svg+xml';
        return $types;
    }

    public static function inspect(): array
    {
        $extensions = [];
        foreach (['mysqli','json','hash','fileinfo','dom','libxml','gd','zip'] as $name) {
            $extensions[$name] = extension_loaded($name);
        }
        $codecs = [];
        foreach (['png','jpeg','webp','avif'] as $name) {
            $codecs[$name] = function_exists('imagecreatefrom'.$name);
        }
        return [
            'php'=>PHP_VERSION, 'sapi'=>PHP_SAPI, 'extensions'=>$extensions, 'codecs'=>$codecs,
            'limits'=>array_map('ini_get', ['memory_limit','max_execution_time','upload_max_filesize','post_max_size']),
            'storage'=>Storage::inspect(), 'mediaTypes'=>self::mediaTypes(), 'workerAllowed'=>self::workerAllowed(),
        ];
    }
}
