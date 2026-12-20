<?php
declare(strict_types=1);

namespace ATF\Infrastructure;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Storage.php';

final class Environment
{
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
            'storage'=>Storage::inspect(),
        ];
    }
}
