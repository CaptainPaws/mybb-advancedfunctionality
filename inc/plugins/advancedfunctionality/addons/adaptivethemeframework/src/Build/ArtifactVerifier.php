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

    public function verify(array $record): array
    {
        $manifestBytes = $this->storage->readPrivate($record['manifest_digest'], 2097152);
        $manifest = json_decode($manifestBytes, false, 64, JSON_THROW_ON_ERROR);
        if (!$manifest instanceof \stdClass || ($manifest->compilerVersion ?? null) !== Compiler::VERSION
            || !is_string($manifest->buildHash ?? null)) {
            throw new DomainException('atf.invalid_manifest');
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
        $css = $this->storage->readPrivate($record['css_digest'], 1048576);
        if (strlen($css) !== ($artifact->bytes ?? null)) {
            throw new DomainException('atf.invalid_artifact_size');
        }
        return ['hash' => $buildHash, 'manifest' => $manifestBytes, 'css' => $css];
    }
}
