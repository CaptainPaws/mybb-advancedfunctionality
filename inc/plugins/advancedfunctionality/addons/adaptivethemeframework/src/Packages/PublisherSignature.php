<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class PublisherSignature
{
    public const ENTRY = 'signature/signature.bin';

    private static function message(array $manifest): string
    {
        return "ATF-THEME-PACKAGE-ED25519-V1\n".Compiler::canonicalJson($manifest)
            ."\n".Compiler::canonicalJson($manifest['entries']);
    }

    public static function available(): bool
    {
        return extension_loaded('sodium') && function_exists('sodium_crypto_sign_verify_detached')
            && function_exists('sodium_crypto_sign_detached') && function_exists('sodium_crypto_sign_publickey_from_secretkey');
    }

    public static function verify(array $manifest, ?string $signature): string
    {
        if (!array_key_exists('signature',$manifest) && $signature === null) return 'unsigned';
        $meta = $manifest['signature'] ?? null;
        if (!is_array($meta) || count($meta) !== 4 || ($meta['version'] ?? null) !== 1
            || ($meta['algorithm'] ?? null) !== 'Ed25519' || ($meta['entry'] ?? null) !== self::ENTRY
            || !is_string($meta['publicKey'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$meta['publicKey'])
            || $signature === null || strlen($signature) !== 64) {
            throw new DomainException('atf.package_signature_invalid');
        }
        if (!self::available()) throw new DomainException('atf.package_sodium');
        if (!sodium_crypto_sign_verify_detached($signature,self::message($manifest),hex2bin($meta['publicKey']))) {
            throw new DomainException('atf.package_signature_invalid');
        }
        return 'valid';
    }

    /** Owner-provisioned secret file. The worker never creates, transmits or logs it. */
    public static function sign(array &$manifest): string
    {
        if (!self::available()) throw new DomainException('atf.package_sodium');
        $path = defined('ATF_PACKAGE_SIGNING_KEY_FILE') ? ATF_PACKAGE_SIGNING_KEY_FILE : null;
        $private = ATF_STORAGE_ROOTS['private'] ?? null;
        if (!is_string($path) || !is_string($private) || !str_starts_with($path,rtrim($private,'/').'/')
            || realpath($path) !== $path || is_link($path) || !is_file($path) || (fileperms($path) & 077) !== 0) {
            throw new DomainException('atf.package_signing_key');
        }
        $key = @file_get_contents($path,false,null,0,65);
        if (!is_string($key) || strlen($key) !== 64) {
            if (is_string($key) && $key !== '') sodium_memzero($key);
            throw new DomainException('atf.package_signing_key');
        }
        try {
            $manifest['signature'] = ['version'=>1,'algorithm'=>'Ed25519','entry'=>self::ENTRY,
                'publicKey'=>bin2hex(sodium_crypto_sign_publickey_from_secretkey($key))];
            return sodium_crypto_sign_detached(self::message($manifest),$key);
        } finally {
            sodium_memzero($key);
        }
    }

    public static function status(object $db, array $manifest, string $verified): string
    {
        if ($verified !== 'valid') return $verified;
        $key = $manifest['signature']['publicKey'];
        $p = TABLE_PREFIX.'af_atf_package_publishers';
        $query = PortableGraph::query($db,"SELECT trusted FROM {$p} WHERE public_key='{$key}'");
        $row = $db->fetch_array($query);
        if (!$row) return 'unknown_publisher';
        return (int)$row['trusted'] === 1 ? 'trusted_publisher' : 'valid';
    }

    public static function record(object $db, string $key, string $label, string $decision): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$key) || !in_array($decision,['record','trust','revoke'],true)) {
            throw new DomainException('atf.package_signature_invalid');
        }
        $p = TABLE_PREFIX.'af_atf_package_publishers';
        if ($decision !== 'record') {
            $trusted = (int)($decision === 'trust');
            PortableGraph::query($db,"UPDATE {$p} SET trusted={$trusted} WHERE public_key='{$key}'");
            return;
        }
        if (trim($label) === '' || !preg_match('/^[^\p{Cc}]{1,120}$/uD',$label)) {
            throw new DomainException('atf.package_metadata');
        }
        $label = $db->escape_string($label);
        PortableGraph::query($db,"INSERT INTO {$p} (public_key,label,trusted) VALUES ('{$key}','{$label}',0)
            ON DUPLICATE KEY UPDATE label='{$label}'");
    }
}
