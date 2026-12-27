<?php
declare(strict_types=1);

namespace ATF\Build;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Compiler.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';

/** Offline verification before a build can be presented for publication approval. */
final class ArtifactVerifier
{
    public function __construct(private readonly Storage $storage) {}

    public function verify(array $record, int $budget = 3145728): array
    {
        $manifestBytes = $this->storage->readPrivate($record['manifest_digest'], min(2097152, $budget));
        $manifest = json_decode($manifestBytes, false, 64, JSON_THROW_ON_ERROR);
        if (!$manifest instanceof \stdClass || !in_array($manifest->compilerVersion ?? null, [5, 6, 7, 8, 9, 10, 11, 12, 18, 19, Compiler::VERSION], true)
            || !is_string($manifest->buildHash ?? null)) {
            throw new DomainException('atf.invalid_manifest');
        }
        $preview = ($record['kind'] ?? 'compile_snapshot') === 'compile_preview';
        if (($preview && $manifest->compilerVersion === 5)
            || (isset($record['portable_id']) && ($manifest->family ?? null) !== $record['portable_id'])
            || (isset($record['revision_no']) && ($manifest->revision ?? null) !== (int)$record['revision_no'])) {
            throw new DomainException('atf.artifact_identity');
        }
        $scripts = $manifest->definitions->scriptModules ?? [];
        $trustedJavaScript = (bool)$scripts;
        if (!is_array($scripts) || count($scripts) > 8 || ($trustedJavaScript && $preview)) {
            throw new DomainException('atf.artifact_scope');
        }
        $versions = [];
        foreach ($scripts as $script) {
            if (!$script instanceof \stdClass || !is_string($script->version ?? null)
                || !preg_match('/^[a-f0-9]{32}$/D', $script->version) || isset($versions[$script->version])
                || !is_string($script->digest ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $script->digest)
                || !is_int($script->bytes ?? null) || $script->bytes < 1 || $script->bytes > 32768) {
                throw new DomainException('atf.invalid_artifact');
            }
            $versions[$script->version] = true;
        }
        $customCss = $manifest->capabilities->customCss ?? null;
        $scopedCssAllowed = $customCss === true
            && ($preview ? $manifest->compilerVersion >= 10 : $manifest->compilerVersion >= Compiler::PUBLIC_SCOPED_CSS_VERSION);
        if ($manifest->compilerVersion >= 6
            && (!isset($record['input_digest']) || ($manifest->inputDigest ?? null) !== $record['input_digest']
                || ($manifest->capabilities->previewOnly ?? null) !== $preview
                || ($manifest->capabilities->trustedJavaScript ?? null) !== $trustedJavaScript
                || ($customCss !== false && !$scopedCssAllowed))) {
            throw new DomainException('atf.artifact_scope');
        }
        $buildHash = $manifest->buildHash;
        unset($manifest->buildHash);
        if (!hash_equals($record['build_hash'], $buildHash)
            || !hash_equals($buildHash, hash('sha256', Compiler::canonicalJson($manifest)))) {
            throw new DomainException('atf.invalid_build_hash');
        }
        $artifact = $manifest->artifacts->{'family.css'} ?? null;
        if (!$artifact instanceof \stdClass || ($artifact->mime ?? null) !== 'text/css'
            || ($artifact->sha256 ?? null) !== $record['css_digest']) {
            throw new DomainException('atf.invalid_artifact');
        }
        $css = $this->storage->readPrivate($record['css_digest'], min(1048576, $budget - strlen($manifestBytes)));
        if (strlen($css) !== ($artifact->bytes ?? null)) {
            throw new DomainException('atf.invalid_artifact_size');
        }
        return ['hash' => $buildHash, 'manifest' => $manifestBytes, 'css' => $css];
    }
    /** Verify the entire media set from an authenticated manifest, within the operation budget. */
    public function verifyResources(array $verified, int $budget, ?float $deadline = null): void
    {
        require_once dirname(__DIR__).'/Assets/Media.php';
        $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
        if (isset($manifest['definitions']['systemFiles'])) {
            require_once dirname(__DIR__).'/Families/SystemProfile.php';
            \ATF\Families\SystemProfile::verify($manifest['definitions']['systemFiles']);
        }
        $remaining = $budget - strlen($verified['manifest']) - strlen($verified['css']);
        foreach ($manifest['definitions']['scriptModules'] ?? [] as $script) {
            if ($script['bytes'] > $remaining || ($deadline !== null && microtime(true) >= $deadline)) {
                throw new DomainException('atf.integrity_budget');
            }
            if (strlen($this->storage->readPrivate($script['digest'], $script['bytes'])) !== $script['bytes']) {
                throw new DomainException('atf.invalid_artifact_size');
            }
            $remaining -= $script['bytes'];
        }
        $seen = [];
        foreach ($manifest['definitions']['publicFonts'] ?? [] as $face) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $file = \ATF\Assets\EditorFonts::filename($face);
            if (isset($seen[$file])) continue;
            if ($face['bytes'] > $remaining || ($deadline !== null && microtime(true) >= $deadline)) {
                throw new DomainException('atf.integrity_budget');
            }
            $bytes = $this->storage->readPrivate($face['sha256'],$face['bytes']);
            if (strlen($bytes) !== $face['bytes']) throw new DomainException('atf.invalid_artifact_size');
            $remaining -= strlen($bytes);
            $seen[$file] = true;
        }
        foreach ($manifest['resources'] as $resource) {
            $blob = $resource['blob'] ?? null;
            if ($blob === null) continue;
            $media = $resource['media'] ?? [];
            if (($media['sha256'] ?? null) !== $blob || !is_int($media['bytes'] ?? null)) {
                throw new DomainException('atf.build_media_metadata');
            }
            $passport = Compiler::canonicalJson($media);
            $key = hash('sha256', $passport);
            if (isset($seen[$key])) continue;
            if ($media['bytes'] > $remaining || ($deadline !== null && microtime(true) >= $deadline)) {
                throw new DomainException('atf.integrity_budget');
            }
            [, $bytes] = \ATF\Assets\Media::verifiedDerivative($this->storage, [
                'mime'=>$media['mime'],'original_hash'=>$media['source'],'derivative'=>$passport,
            ]);
            $remaining -= strlen($bytes);
            $seen[$key] = true;
        }
    }
}
