<?php
declare(strict_types=1);

namespace ATF\Runtime;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

/** Immutable, publication-owned delivery through MyBB. There is no user-controlled filesystem path. */
final class PublicAssets
{
    public const ACTION = 'atf_studio_asset';
    private const FOLDER = 'd-00b1c4d36b3a47c38b10a892479e5b32';
    private const TYPES = ['css'=>'text/css', 'png'=>'image/png', 'webp'=>'image/webp', 'svg'=>'image/svg+xml',
        'woff'=>'font/woff','woff2'=>'font/woff2','ttf'=>'font/ttf','otf'=>'font/otf'];

    private static function identity(string $name): array
    {
        if (!preg_match('/^([a-f0-9]{64})\.([a-z0-9]{3,5})$/D',$name,$match) || !isset(self::TYPES[$match[2]])) {
            throw new DomainException('atf.publication_media');
        }
        return [$match[1],$match[2],substr(hash('sha256','atf-public-v1:'.$name),0,32)];
    }

    public static function reference(string $name): string
    {
        self::identity($name);
        return '?action='.self::ACTION.'&file='.$name;
    }

    public static function url(string $name): string
    {
        return af_atf_style_url('misc.php'.self::reference($name));
    }

    public static function prepare(object $db, Storage $storage, int $operation, string $name, string $bytes): void
    {
        [$digest,$ext,$key] = self::identity($name);
        $size = strlen($bytes);
        if ($operation < 1 || $size < 1 || $size > ($ext === 'css' ? 1048576 : 4194304)
            || !hash_equals($digest,hash('sha256',$bytes))) throw new DomainException('atf.artifact_digest');
        // Safe delivery does not depend on the upload mount or a server-side MIME rule.
        // Verify the private fallback before approving any public reference.
        $storage->readPrivate($digest,$size);
        try {
            $storage->uploadsDirectory(self::FOLDER,true);
            $path = $storage->managedPath(self::FOLDER,$key);
            if (!file_exists($path) && !is_link($path)) $storage->storeManaged(self::FOLDER,$key,$digest,$bytes);
            $storage->readManaged(self::FOLDER,$key,$digest,$size);
        } catch (DomainException) {
            // A missing or corrupt disk copy is safe to serve only through the registry below.
        }
        $table = TABLE_PREFIX.'af_atf_public_assets';
        if (!$db->write_query("INSERT INTO {$table}(operation_id,file_name,bytes,file_key)
            VALUES ({$operation},'{$name}',{$size},'{$key}')
            ON DUPLICATE KEY UPDATE operation_id=operation_id",true)) {
            throw new DomainException('atf.publication_database');
        }
        $result = $db->write_query("SELECT bytes,file_key FROM {$table}
            WHERE operation_id={$operation} AND file_name='{$name}'",true);
        $row = $result ? $db->fetch_array($result) : null;
        if (!$row || (int)$row['bytes'] !== $size || $row['file_key'] !== $key) {
            throw new DomainException('atf.artifact_identity');
        }
    }

    public static function available(object $db, int $operation, string $name): bool
    {
        [$digest] = self::identity($name);
        $p = TABLE_PREFIX.'af_atf_';
        $query = $db->write_query("SELECT 1 FROM {$p}public_assets a
            JOIN {$p}storage_objects o ON o.object_key='{$digest}'
            WHERE a.operation_id={$operation} AND a.file_name='{$name}'",true);
        return $query && (bool)$db->fetch_array($query);
    }

    /** GET and HEAD use an indexed lookup of the committed publication's approved object. */
    public static function respond(object $db, string $name, string $method): never
    {
        // AF's misc.php shutdown buffer must preserve the exact accepted bytes.
        $GLOBALS['af_disable_pre_output'] = true;
        if (!in_array($method,['get','head'],true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            exit;
        }
        try {
            [$digest,$ext,$key] = self::identity($name);
            $p = TABLE_PREFIX.'af_atf_';
            $query = $db->write_query("SELECT a.bytes,a.file_key FROM {$p}public_assets a
                JOIN {$p}build_artifacts b ON b.operation_id=a.operation_id
                JOIN {$p}family_revisions r ON r.id=b.snapshot_id
                WHERE a.file_name='{$name}' AND EXISTS (SELECT 1 FROM {$p}publications j
                    WHERE j.family_id=r.family_id AND j.operation_id=a.operation_id)
                LIMIT 1",true);
            $row = $query ? $db->fetch_array($query) : null;
            $size = (int)($row['bytes'] ?? 0);
            if ($size < 1 || $size > ($ext === 'css' ? 1048576 : 4194304) || $row['file_key'] !== $key) {
                throw new DomainException('atf.artifact_identity');
            }
            $storage = Storage::configured();
            try {
                $bytes = $storage->readManaged(self::FOLDER,$key,$digest,$size);
            } catch (DomainException) {
                $bytes = $storage->readPrivate($digest,$size);
            }
            if (strlen($bytes) !== $size) throw new DomainException('atf.invalid_artifact_size');
        } catch (\Throwable) {
            header('Cache-Control: no-store');
            http_response_code(404);
            exit;
        }
        header_remove('Set-Cookie');
        header('Content-Type: '.self::TYPES[$ext].($ext === 'css' ? '; charset=UTF-8' : ''));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Cache-Control: public, max-age=31536000, immutable');
        $etag = '"'.$digest.'"';
        header('ETag: '.$etag);
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            exit;
        }
        header('Content-Length: '.$size);
        if ($method === 'get') echo $bytes;
        exit;
    }

    /** Reclaim interrupted promotions. Keep every registered published or rollback derivative. */
    public static function cleanup(object $db, float $deadline): int
    {
        $storage = Storage::configured();
        try {
            $root = $storage->uploadsDirectory();
            if (!file_exists($root.'/'.self::FOLDER) && !is_link($root.'/'.self::FOLDER)) return 100;
            $dir = $storage->uploadsDirectory(self::FOLDER);
        } catch (DomainException $error) {
            if ($error->getMessage() === 'atf.files_new') return 100;
            throw $error;
        }
        $table = TABLE_PREFIX.'af_atf_public_assets';
        foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (microtime(true) >= $deadline) throw new DomainException('atf.build_deadline');
            if ($entry->isLink() || !$entry->isFile() || $entry->getMTime() > time()-86400
                || !preg_match('/^f-([a-f0-9]{32})\.atf$/D',$entry->getFilename(),$match)) continue;
            $result = $db->write_query("SELECT 1 FROM {$table} WHERE file_key='{$match[1]}' LIMIT 1",true);
            if (!$result) throw new DomainException('atf.publication_database');
            if (!$db->fetch_array($result) && !@unlink($entry->getPathname())) {
                throw new DomainException('atf.files_storage');
            }
        }
        return 100;
    }
}
