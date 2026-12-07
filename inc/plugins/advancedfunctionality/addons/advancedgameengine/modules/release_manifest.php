<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_ReleaseManifest
{
    public const MAX_JSON = 16384;
    public const MAX_BINARY = 16777216;
    public const MAX_PAYLOAD = self::MAX_BINARY + 65536;
    public const OFFLINE = 7 * 86400;
    public const LOADER = '/lib64/ld-linux-x86-64.so.2';
    public const KEY_ID = 'ed25519-[0-9a-f]{64}';
    private const VERSION = '(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){2}';
    private const LIBRARIES = ['libc.so.6', 'libgcc_s.so.1', 'libm.so.6', 'libpthread.so.0',
        'libdl.so.2', 'librt.so.1', 'ld-linux-x86-64.so.2'];

    public static function require(bool $condition, string $code = 'RELEASE_MANIFEST_INVALID'): void
    {
        if (!$condition) {
            throw new RuntimeException($code);
        }
    }

    public static function matches(mixed $value, string $pattern): bool
    {
        return is_string($value) && preg_match('~\A'.$pattern.'\z~D', $value) === 1;
    }

    public static function json(string $bytes, string $code, int $depth = 15): stdClass
    {
        self::require(strlen($bytes) <= self::MAX_JSON, $code);
        $document = json_decode($bytes, false, $depth + 1);
        self::require($document instanceof stdClass && json_last_error() === JSON_ERROR_NONE, $code);

        // JSON decoding establishes syntax first. Walk strings and structure to
        // detect duplicate decoded member names before using its object values.
        $matched = preg_match_all('~"(?:[^"\\\\]++|\\\\.)*"|[{}\[\]:]~s', $bytes, $matches);
        self::require($matched !== false, $code);
        $tokens = $matches[0];
        $objects = [];
        foreach ($tokens as $index => $token) {
            if ($token === '{' || $token === '[') {
                $objects[] = [];
            } elseif ($token === '}' || $token === ']') {
                array_pop($objects);
            } elseif ($token[0] === '"' && ($tokens[$index + 1] ?? '') === ':') {
                $last = count($objects) - 1;
                $key = json_decode($token);
                self::require(!isset($objects[$last][$key]), $code);
                $objects[$last][$key] = true;
            }
        }
        return $document;
    }

    public static function fields(mixed $object, array $keys, string $code = 'RELEASE_MANIFEST_INVALID'): array
    {
        self::require($object instanceof stdClass, $code);
        $fields = get_object_vars($object);
        self::require(count($fields) === count($keys) && !array_diff($keys, array_keys($fields)), $code);
        return $fields;
    }

    public static function time(mixed $value, string $code = 'RELEASE_MANIFEST_INVALID'): int
    {
        self::require(self::matches($value, '[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z'), $code);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        self::require($date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value, $code);
        return $date->getTimestamp();
    }

    // Components can be wider than PHP integers. Compare normalized digits.
    public static function compareVersions(string $left, string $right): int
    {
        $a = explode('.', $left);
        $b = explode('.', $right);
        foreach ($a as $index => $part) {
            if (!isset($b[$index])) {
                return 1;
            }
            $other = ltrim($b[$index], '0');
            $part = ltrim($part, '0');
            $cmp = (strlen($part) <=> strlen($other)) ?: strcmp($part, $other);
            if ($cmp !== 0) {
                return $cmp;
            }
        }
        return count($a) <=> count($b);
    }

    public static function engineVersion(mixed $value): bool
    {
        return self::matches($value, self::VERSION);
    }

    public static function releaseIdPattern(string $channel): string
    {
        self::require(in_array($channel, ['dev', 'production'], true));
        return $channel.'-[0-9a-f]{40}-[1-9][0-9]*\.[1-9][0-9]*';
    }

    public static function parse(string $bytes, string $channel = 'dev'): array
    {
        $manifest = self::fields(self::json($bytes, 'RELEASE_MANIFEST_INVALID'), [
            'manifest_version', 'product', 'channel', 'engine_version', 'source_commit', 'release_id',
            'platform', 'target', 'issued_at', 'build', 'abi', 'compatibility', 'payload', 'files', 'key_id',
        ]);
        $idPattern = self::releaseIdPattern($channel);
        self::require($manifest['channel'] === $channel, 'RELEASE_CHANNEL_MISMATCH');
        self::require($manifest['manifest_version'] === 1 && $manifest['product'] === 'afe'
            && $manifest['platform'] === 'linux-x86_64-gnu' && $manifest['target'] === 'x86_64-unknown-linux-gnu'
            && self::engineVersion($manifest['engine_version']) && self::matches($manifest['source_commit'], '[0-9a-f]{40}')
            && self::matches($manifest['key_id'], self::KEY_ID));
        self::time($manifest['issued_at']);
        $build = self::fields($manifest['build'], ['repository', 'ref', 'run_id', 'run_attempt', 'rust_toolchain', 'build_image', 'runtime_image']);
        self::require($build['repository'] === 'CaptainPaws/mybb-advancedfunctionality' && ($channel === 'dev' ? $build['ref'] === 'refs/heads/main'
                : $build['ref'] === 'refs/tags/v'.$manifest['engine_version'])
            && $build['rust_toolchain'] === '1.85.1' && self::matches($build['run_id'], '[1-9][0-9]*')
            && self::matches($build['run_attempt'], '[1-9][0-9]*')
            && self::matches($build['build_image'], 'docker\.io/library/rust:1\.85\.1-bullseye@sha256:[0-9a-f]{64}')
            && self::matches($build['runtime_image'], 'docker\.io/library/ubuntu:22\.04@sha256:[0-9a-f]{64}')
            && self::matches($manifest['release_id'], $idPattern) && strlen($manifest['release_id']) <= 255
            && $manifest['release_id'] === $channel.'-'.$manifest['source_commit'].'-'.$build['run_id'].'.'.$build['run_attempt']);
        $compatibility = self::fields($manifest['compatibility'], ['protocol_versions', 'scope', 'integration_stage']);
        self::require($compatibility['protocol_versions'] === [1] && $compatibility['scope'] === 'infrastructure_diagnostics'
            && $compatibility['integration_stage'] === 'AFE-2.05', 'RELEASE_INCOMPATIBLE');
        $payload = self::fields($manifest['payload'], ['name', 'format', 'size', 'sha256']);
        self::require($payload['name'] === 'payload.tar.gz' && $payload['format'] === 'tar.gz');
        self::require(is_array($manifest['files']) && count($manifest['files']) === 1);
        $file = self::fields($manifest['files'][0], ['path', 'type', 'mode', 'size', 'sha256']);
        self::require($file['path'] === 'bin/af-engine' && $file['type'] === 'file' && $file['mode'] === '0755');
        foreach ([[$file, self::MAX_BINARY], [$payload, self::MAX_PAYLOAD]] as [$part, $limit]) {
            self::require(is_int($part['size']) && $part['size'] > 0 && $part['size'] <= $limit
                && self::matches($part['sha256'], '[0-9a-f]{64}'));
        }
        return array_replace($manifest, ['abi' => self::abi($manifest['abi']), 'payload' => $payload,
            'build' => $build, 'files' => [$file], 'compatibility' => $compatibility]);
    }

    private static function abi(mixed $object): array
    {
        $abi = self::fields($object, ['format', 'class_bits', 'endianness', 'architecture', 'interpreter',
            'dynamic_libraries', 'symbol_versions', 'max_glibc', 'tested_os', 'tested_glibc', 'smoke_commands']);
        self::require($abi['format'] === 'ELF' && $abi['class_bits'] === 64 && $abi['endianness'] === 'little'
            && $abi['architecture'] === 'x86_64' && $abi['interpreter'] === self::LOADER
            && $abi['tested_os'] === 'ubuntu-22.04' && $abi['tested_glibc'] === '2.35'
            && $abi['smoke_commands'] === ['version', 'capabilities']
            && is_array($abi['dynamic_libraries']) && is_array($abi['symbol_versions']), 'RELEASE_INCOMPATIBLE');
        $maximum = null;
        $previous = '';
        foreach ($abi['symbol_versions'] as $version) {
            self::require(self::matches($version, '(?:GLIBC|GCC)_[0-9]+(?:\.[0-9]+)+') && strcmp($version, $previous) > 0, 'RELEASE_INCOMPATIBLE');
            $previous = $version;
            if (str_starts_with($version, 'GLIBC_')) {
                $numeric = implode('.', array_map(static fn (string $part): string => ltrim($part, '0') ?: '0', explode('.', substr($version, 6))));
                if ($maximum === null || self::compareVersions($numeric, $maximum) > 0) {
                    $maximum = $numeric;
                }
            }
        }
        $previous = '';
        foreach ($abi['dynamic_libraries'] as $library) {
            self::require(in_array($library, self::LIBRARIES, true) && strcmp($library, $previous) > 0, 'RELEASE_INCOMPATIBLE');
            $previous = $library;
        }
        self::require($maximum !== null && $abi['max_glibc'] === $maximum && self::compareVersions($maximum, '2.35') <= 0
            && in_array('libc.so.6', $abi['dynamic_libraries'], true), 'RELEASE_INCOMPATIBLE');
        return $abi;
    }
}
