<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\Storage;
use DomainException;
use ZipArchive;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Build/Compiler.php';
require_once dirname(__DIR__).'/Infrastructure/Operations.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

require_once __DIR__.'/PublisherSignature.php';

final class ArchiveV2
{
    public const TYPES = ['family','asset','frame','material','palette','background','header','template','recipe','extension'];

    private static function entry(string $name): bool
    {
        return in_array($name,['manifest.json','payload.json','checksums.json','signature/signature.bin'],true)
            || preg_match('~^blobs/[a-f0-9]{64}\.bin$~D',$name);
    }

    private static function metadata(array $manifest): void
    {
        if (($manifest['packageFormat'] ?? '') !== 'atftheme' || ($manifest['formatVersion'] ?? 0) !== 2
            || !in_array($manifest['type'] ?? '', [...self::TYPES,'backup'],true)
            || !in_array($manifest['mode'] ?? '', ['standalone','linked'],true)
            || !is_string($manifest['id'] ?? null)
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$manifest['id'])
            || !is_string($manifest['version'] ?? null) || !preg_match('/^\d{1,8}\.\d{1,8}\.\d{1,8}$/D',$manifest['version'])) {
            throw new DomainException('atf.package_metadata');
        }
        foreach (['name','author','license'] as $key) {
            if (!is_string($manifest[$key] ?? null) || trim($manifest[$key]) === ''
                || !preg_match('/^[^\p{Cc}]{1,191}$/uD',$manifest[$key])) throw new DomainException('atf.package_metadata');
        }
        $minimum = $manifest['requirements']['atf']['minVersion'] ?? null;
        if (!is_string($minimum) || !preg_match('/^\d+(?:\.\d+){1,3}$/D',$minimum)
            || !defined('AF_ADAPTIVETHEMEFRAMEWORK_VERSION') || version_compare(AF_ADAPTIVETHEMEFRAMEWORK_VERSION,$minimum,'<')
            || ($manifest['requirements']['schemaVersion'] ?? null) !== 1
            || ($manifest['requirements']['componentContract'] ?? null) !== 2
            || ($manifest['capabilities']['trustedJavaScript'] ?? null) !== false
            || !is_bool($manifest['capabilities']['customCss'] ?? null)
            || !is_bool($manifest['capabilities']['privateScripts'] ?? null)
            || array_diff(array_keys($manifest), ['packageFormat','formatVersion','type','mode','id','version','name',
                'author','license','requirements','capabilities','entries','signature'])) {
            throw new DomainException('atf.package_version');
        }
    }

    public static function write(Storage $storage, Operations $queue, array $meta, object $payload, array $blobs, float $deadline, bool $sign = false): array
    {
        $data = ['payload.json'=>Compiler::canonicalJson($payload)];
        foreach ($blobs as $digest=>$bytes) {
            if (hash('sha256',$bytes) !== $digest) throw new DomainException('atf.package_integrity');
            $data['blobs/'.$digest.'.bin'] = $bytes;
        }
        ksort($data,SORT_STRING);
        $manifest = ['packageFormat'=>'atftheme','formatVersion'=>2] + $meta;
        self::metadata($manifest);
        $manifest['entries'] = array_map(static fn(string $bytes): array =>
            ['bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)],$data);
        if ($sign) $data[PublisherSignature::ENTRY] = PublisherSignature::sign($manifest);
        $data = ['manifest.json'=>Compiler::canonicalJson($manifest),
            'checksums.json'=>Compiler::canonicalJson($manifest['entries'])] + $data;
        if (count($data) > $queue->limit('entries') || array_sum(array_map('strlen',$data)) > $queue->limit('archive')) {
            throw new DomainException('atf.package_size');
        }
        [$path,$scratch] = self::temporary($storage);
        $zip = new ZipArchive();
        $opened = false;
        try {
            if ($zip->open($path,ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new DomainException('atf.zip_create');
            $opened = true;
            foreach ($data as $name=>$bytes) {
                if (microtime(true) >= $deadline || !$zip->addFromString($name,$bytes)
                    || !$zip->setCompressionName($name,ZipArchive::CM_STORE)
                    || !$zip->setMtimeName($name,315532800)) throw new DomainException('atf.zip_entry');
            }
            $closed = $zip->close();
            $opened = false;
            if (!$closed || !chmod($path,0600)) throw new DomainException('atf.zip_close');
            $archive = file_get_contents($path,false,null,0,$queue->limit('archive')+1);
            if (!$archive || strlen($archive) > $queue->limit('archive')) throw new DomainException('atf.package_size');
            return [$manifest,$archive];
        } finally {
            if ($opened) $zip->close();
            if (is_file($path)) unlink($path);
            if (is_resource($scratch)) fclose($scratch);
        }
    }

    public static function read(Storage $storage, Operations $queue, string $archive, float $deadline): array
    {
        if (strlen($archive) > $queue->limit('archive') || !str_starts_with($archive,"PK\x03\x04")) {
            throw new DomainException('atf.package_header');
        }
        [$path,$scratch] = self::temporary($storage,$archive);
        $zip = new ZipArchive();
        $opened = false;
        try {
            if ($zip->open($path,ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) throw new DomainException('atf.package_container');
            $opened = true;
            if ($zip->numFiles < 3 || $zip->numFiles > $queue->limit('entries')) throw new DomainException('atf.package_container');
            $index = $seen = [];
            $remaining = min($queue->limit('archive'),intdiv($queue->limit('bytes'),4));
            for ($i=0; $i<$zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'] ?? '';
                if (!self::entry($name) || isset($seen[strtolower($name)]) || !$zip->getExternalAttributesIndex($i,$os,$attributes)
                    || ($os === 3 && !in_array(($attributes >> 16) & 0170000,[0,0100000],true))
                    || ($attributes & 0x10) || ($entry['encryption_method'] ?? -1) !== 0
                    || !in_array($entry['comp_method'] ?? -1,[ZipArchive::CM_STORE,ZipArchive::CM_DEFLATE],true)
                    || $entry['size'] < 1 || $entry['size'] > 4194304
                    || $entry['size'] > max(1,$entry['comp_size'])*$queue->limit('ratio')
                    || ($remaining -= $entry['size']) < 0 || microtime(true) >= $deadline) {
                    throw new DomainException('atf.package_entry');
                }
                $seen[strtolower($name)] = true;
                $index[$name] = $entry['size'];
            }
            foreach (['manifest.json','checksums.json','payload.json'] as $name) {
                if (!isset($index[$name])) throw new DomainException('atf.package_payload');
            }
            $manifestBytes = self::content($zip,'manifest.json',$index['manifest.json'],$deadline);
            $manifest = json_decode($manifestBytes,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($manifest)) throw new DomainException('atf.package_metadata');
            self::metadata($manifest);
            $entries = $manifest['entries'] ?? null;
            if (!is_array($entries) || $manifestBytes !== Compiler::canonicalJson($manifest)
                || self::content($zip,'checksums.json',$index['checksums.json'],$deadline) !== Compiler::canonicalJson($entries)
                || array_diff_key($index,$entries,['manifest.json'=>true,'checksums.json'=>true,PublisherSignature::ENTRY=>true])
                || array_diff_key($entries,$index)) throw new DomainException('atf.package_integrity');
            $files = [];
            foreach ($entries as $name=>$declaration) {
                if (($declaration['bytes'] ?? null) !== $index[$name] || !is_string($declaration['sha256'] ?? null)
                    || count((array)$declaration) !== 2 || in_array($name,['manifest.json','checksums.json',PublisherSignature::ENTRY],true)) {
                    throw new DomainException('atf.package_integrity');
                }
                $files[$name] = self::content($zip,$name,$index[$name],$deadline);
                if (!hash_equals($declaration['sha256'],hash('sha256',$files[$name]))
                    || (str_starts_with($name,'blobs/') && substr($name,6,64) !== $declaration['sha256'])) {
                    throw new DomainException('atf.package_integrity');
                }
            }
            $entry = PublisherSignature::ENTRY;
            if (isset($index[$entry]) && $index[$entry] !== 64) throw new DomainException('atf.package_signature_invalid');
            $signature = PublisherSignature::verify($manifest,isset($index[$entry])
                ? self::content($zip,$entry,$index[$entry],$deadline) : null);
            $payload = json_decode($files['payload.json'],false,64,JSON_THROW_ON_ERROR);
            if (!$payload instanceof \stdClass || Compiler::canonicalJson($payload) !== $files['payload.json']) {
                throw new DomainException('atf.package_payload');
            }
            unset($files['payload.json']);
            return [$manifest,$payload,$files,$signature];
        } finally {
            if ($opened) $zip->close();
            if (is_file($path)) unlink($path);
            if (is_resource($scratch)) fclose($scratch);
        }
    }

    /** Allocate a private seekable ZIP path on either storage backend. */
    public static function temporary(Storage $storage, string $bytes = 'ATF'): array
    {
        if (!class_exists(ZipArchive::class)) throw new DomainException('atf.zip_unavailable');
        if (!Storage::usesDatabase()) return [$storage->temporaryDirectory().'/'.$storage->stage($bytes,16777216),null];
        if (strlen($bytes) > 16777216) throw new DomainException('atf.package_size');
        // ZipArchive needs a path. Database deployments use PHP's private temporary file for this job only.
        $file = tmpfile();
        if ($file === false) throw new DomainException('atf.zip_create');
        $path = stream_get_meta_data($file)['uri'];
        if (fwrite($file,$bytes) !== strlen($bytes) || !fflush($file)) {
            fclose($file);
            throw new DomainException('atf.zip_create');
        }
        return [$path,$file];
    }

    private static function content(ZipArchive $zip, string $name, int $size, float $deadline): string
    {
        $stream = $zip->getStream($name);
        if (!$stream) throw new DomainException('atf.package_bytes');
        try {
            $content = '';
            while (!feof($stream) && strlen($content) <= $size) {
                $part = fread($stream,min(65536,$size-strlen($content)+1));
                if ($part === false || ($part === '' && !feof($stream)) || microtime(true) >= $deadline) {
                    throw new DomainException('atf.package_bytes');
                }
                $content .= $part;
            }
            if (strlen($content) !== $size) throw new DomainException('atf.package_bytes');
            return $content;
        } finally {
            fclose($stream);
        }
    }
}
