<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use ATF\Infrastructure\FamilyStore;
use ATF\Infrastructure\Storage;
use ATF\Tokens\Resolver;
use DomainException;
use ZipArchive;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Build/Compiler.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

final class PalettePack
{
    private const FILE = 'palettes/colors.json';

    private static function manifest(array $meta, string $bytes): array
    {
        foreach (['id','name','author','license','version'] as $key) {
            if (!is_string($meta[$key] ?? null) || trim($meta[$key]) === ''
                || !preg_match('/^[^\p{Cc}]{1,191}$/uD', $meta[$key])) throw new DomainException('atf.package_metadata');
        }
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $meta['id'])
            || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $meta['version'])) throw new DomainException('atf.package_version');
        return [
            'packageFormat'=>'atftheme', 'formatVersion'=>1, 'type'=>'palette', 'mode'=>'standalone',
            'id'=>$meta['id'], 'name'=>$meta['name'], 'version'=>$meta['version'],
            'author'=>$meta['author'], 'license'=>$meta['license'],
            'requirements'=>['atf'=>['minVersion'=>'1.0.0'], 'componentContract'=>1, 'schemaVersion'=>1,
                'requiredAddons'=>[], 'optionalAddons'=>[]],
            'capabilities'=>['customCss'=>false, 'trustedJavaScript'=>false],
            'dependencies'=>[], 'entries'=>[self::FILE=>['bytes'=>strlen($bytes),'sha256'=>hash('sha256', $bytes)]],
        ];
    }

    /** Strict three-entry format. Never extract filesystem paths or accept executable capabilities. */
    public static function inspect(array $upload): array
    {
        $path = $upload['tmp_name'] ?? '';
        if (!class_exists(ZipArchive::class) || !is_string($path) || !is_uploaded_file($path)
            || ($upload['error'] ?? null) !== UPLOAD_ERR_OK || filesize($path) > 65536
            || !is_string($upload['name']) || !str_ends_with(strtolower($upload['name']), '.atftheme')) {
            throw new DomainException('atf.package_upload');
        }
        $storage = Storage::configured();
        $bytes = file_get_contents($path);
        if (!$bytes || !str_starts_with($bytes, "PK\x03\x04")) throw new DomainException('atf.package_header');
        $key = $storage->stage($bytes, 65536);
        $path = ATF_STORAGE_ROOTS['temporary'].'/'.$key;
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true || $zip->numFiles !== 3) {
                throw new DomainException('atf.package_container');
            }
            $entries = [];
            for ($i = 0; $i < 3; ++$i) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'] ?? '';
                if (!in_array($name, ['manifest.json','checksums.json',self::FILE], true) || isset($entries[$name])
                    || $entry['size'] < 1 || $entry['size'] > 8192 || $entry['comp_method'] !== ZipArchive::CM_STORE
                    || $entry['comp_size'] !== $entry['size'] || ($entry['encryption_method'] ?? -1) !== 0
                    || !$zip->getExternalAttributesIndex($i, $os, $attributes)
                    || ($os === 3 && !in_array(($attributes >> 16) & 0170000, [0,0100000], true))) {
                    throw new DomainException('atf.package_entry');
                }
                $content = $zip->getFromIndex($i, 8193);
                if (!is_string($content) || strlen($content) !== $entry['size']) throw new DomainException('atf.package_bytes');
                $entries[$name] = $content;
            }
            $zip->close();
        } finally {
            unset($zip);
            if (is_file($path)) unlink($path);
        }
        $meta = json_decode($entries['manifest.json'], true, 12, JSON_THROW_ON_ERROR);
        $payload = $entries[self::FILE];
        $manifest = self::manifest($meta, $payload);
        $colors = json_decode($payload, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($colors) || $entries['manifest.json'] !== Compiler::canonicalJson($manifest)
            || $entries['checksums.json'] !== Compiler::canonicalJson($manifest['entries'])
            || $payload !== Compiler::canonicalJson($colors)) throw new DomainException('atf.package_integrity');
        $schema = Resolver::core();
        $allowed = array_filter($schema, static fn(array $rule): bool => in_array('palette', $rule['scopes'], true));
        if (array_diff_key($allowed, $colors) || array_diff_key($colors, $allowed)) throw new DomainException('atf.package_scope');
        foreach ($colors as $color) {
            if (!is_string($color) || !preg_match('/^#[a-f0-9]{6}(?:[a-f0-9]{2})?$/iD', $color)) {
                throw new DomainException('atf.package_color');
            }
        }
        return ['digest'=>hash('sha256', $bytes), 'manifest'=>$manifest, 'colors'=>$colors, 'signature'=>'unsigned'];
    }

    public static function export(FamilyStore $store, object $request): array
    {
        if (!class_exists(ZipArchive::class)) throw new DomainException('atf.zip_unavailable');
        $view = $store->inspect($request->get_input('source'), $request->get_input('revision', \MyBB::INPUT_INT),
            $request->get_input('expectedVersion', \MyBB::INPUT_INT));
        $colors = [];
        foreach (Resolver::core() as $key=>$rule) {
            if (in_array('palette', $rule['scopes'], true)) $colors[$key] = $view['tokens']['values'][$key];
        }
        $payload = Compiler::canonicalJson($colors);
        $meta = ['id'=>$view['config']->portableId, 'name'=>$view['config']->name,
            'author'=>$request->get_input('author'), 'license'=>$request->get_input('license'),
            'version'=>$request->get_input('version')];
        $manifest = self::manifest($meta, $payload);
        Storage::configured();
        $path = ATF_STORAGE_ROOTS['temporary'].'/'.bin2hex(random_bytes(16));
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new DomainException('atf.zip_create');
        try {
            $entries = ['manifest.json'=>Compiler::canonicalJson($manifest), self::FILE=>$payload,
                'checksums.json'=>Compiler::canonicalJson($manifest['entries'])];
            foreach ($entries as $file=>$content) {
                if (!$zip->addFromString($file, $content) || !$zip->setCompressionName($file, ZipArchive::CM_STORE)) {
                    throw new DomainException('atf.zip_entry');
                }
            }
            if (!$zip->close() || !chmod($path, 0600) || !($bytes = file_get_contents($path))) {
                throw new DomainException('atf.zip_close');
            }
            return ['package'=>base64_encode($bytes), 'digest'=>hash('sha256', $bytes)];
        } finally {
            unset($zip);
            if (is_file($path)) unlink($path);
        }
    }
}
