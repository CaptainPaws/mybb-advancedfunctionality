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

require_once __DIR__.'/FamilyPayload.php';
require_once __DIR__.'/ArchiveV2.php';

final class ThemePack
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
        $family = ($meta['type'] ?? 'palette') === 'family';
        $links = $family ? $meta['dependencies'] : [];
        $file = $family ? 'family.json' : self::FILE;
        return [
            'packageFormat'=>'atftheme', 'formatVersion'=>1, 'type'=>$family ? 'family' : 'palette', 'mode'=>$links ? 'linked' : 'standalone',
            'id'=>$meta['id'], 'name'=>$meta['name'], 'version'=>$meta['version'],
            'author'=>$meta['author'], 'license'=>$meta['license'],
            'requirements'=>['atf'=>['minVersion'=>'1.0.0'], 'componentContract'=>1, 'schemaVersion'=>1,
                'requiredAddons'=>[], 'optionalAddons'=>[]],
            'capabilities'=>['customCss'=>false, 'trustedJavaScript'=>false],
            'dependencies'=>$links, 'entries'=>[$file=>['bytes'=>strlen($bytes),'sha256'=>hash('sha256', $bytes)]],
        ];
    }

    /** Strict three-entry format. Never extract filesystem paths or accept executable capabilities. */
    public static function inspect(array $upload, object $db): array
    {
        $path = $upload['tmp_name'] ?? '';
        if (!class_exists(ZipArchive::class) || !is_string($path) || !is_uploaded_file($path)
            || ($upload['error'] ?? null) !== UPLOAD_ERR_OK || filesize($path) > 524288
            || !is_string($upload['name']) || !str_ends_with(strtolower($upload['name']), '.atftheme')) {
            throw new DomainException('atf.package_upload');
        }
        $storage = Storage::configured();
        $bytes = file_get_contents($path);
        if (!$bytes || !str_starts_with($bytes, "PK\x03\x04")) throw new DomainException('atf.package_header');
        [$path,$scratch] = ArchiveV2::temporary($storage,$bytes);
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true || $zip->numFiles !== 3) {
                throw new DomainException('atf.package_container');
            }
            $entries = [];
            for ($i = 0; $i < 3; ++$i) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'] ?? '';
                if (!in_array($name, ['manifest.json','checksums.json',self::FILE,'family.json'], true) || isset($entries[$name])
                    || $entry['size'] < 1 || $entry['size'] > ($name === 'family.json' ? 262144 : 8192) || $entry['comp_method'] !== ZipArchive::CM_STORE
                    || $entry['comp_size'] !== $entry['size'] || ($entry['encryption_method'] ?? -1) !== 0
                    || !$zip->getExternalAttributesIndex($i, $os, $attributes)
                    || ($os === 3 && !in_array(($attributes >> 16) & 0170000, [0,0100000], true))) {
                    throw new DomainException('atf.package_entry');
                }
                $content = $zip->getFromIndex($i, 262145);
                if (!is_string($content) || strlen($content) !== $entry['size']) throw new DomainException('atf.package_bytes');
                $entries[$name] = $content;
            }
            $zip->close();
        } finally {
            unset($zip);
            if (is_file($path)) unlink($path);
            if (is_resource($scratch)) fclose($scratch);
        }
        $meta = json_decode($entries['manifest.json'], true, 12, JSON_THROW_ON_ERROR);
        $payload = $entries[($meta['type'] ?? '') === 'family' ? 'family.json' : self::FILE]
            ?? throw new DomainException('atf.package_payload');
        $manifest = self::manifest($meta, $payload);
        if ($manifest['type'] === 'family') {
            $family = json_decode($payload, false, 32, JSON_THROW_ON_ERROR);
            if (!$family instanceof \stdClass || $entries['manifest.json'] !== Compiler::canonicalJson($manifest)
                || $entries['checksums.json'] !== Compiler::canonicalJson($manifest['entries'])
                || $payload !== Compiler::canonicalJson($family)) throw new DomainException('atf.package_integrity');
            FamilyPayload::validate($family);
            $links = FamilyPayload::dependencies($db, $manifest['dependencies']);
            return compact('manifest','family','links') + ['digest'=>hash('sha256', $bytes), 'signature'=>'unsigned'];
        }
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

    public static function export(FamilyStore $store, object $request, object $db): array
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
        $file = self::FILE;
        if ($request->get_input('packageType') === 'family') {
            $file = 'family.json';
            $meta['type'] = 'family';
            [$payload,$meta['dependencies']] = FamilyPayload::export($db, $view);
            if (strlen($payload) > 262144) throw new DomainException('atf.package_size');
        }
        $manifest = self::manifest($meta, $payload);
        [$path,$scratch] = ArchiveV2::temporary(Storage::configured());
        $zip = new ZipArchive();
        try {
            if ($zip->open($path,ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new DomainException('atf.zip_create');
            }
            $entries = ['manifest.json'=>Compiler::canonicalJson($manifest), $file=>$payload,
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
            if (is_resource($scratch)) fclose($scratch);
        }
    }
}
