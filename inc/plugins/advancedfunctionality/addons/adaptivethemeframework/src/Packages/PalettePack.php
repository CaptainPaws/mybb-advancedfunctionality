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
