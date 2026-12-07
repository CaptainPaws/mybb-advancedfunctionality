<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_ReleasePayload
{
    public static function binary(string $payload, array $manifest): string
    {
        $expected = $manifest['payload'];
        AF_AGE_ReleaseManifest::require(strlen($payload) === $expected['size']
            && hash_equals($expected['sha256'], hash('sha256', $payload)), 'RELEASE_PAYLOAD_MISMATCH');
        $file = $manifest['files'][0];
        $size = $file['size'];
        // tarfile pads the member to a 512-byte block, adds two end blocks
        // and pads the complete archive to a 10240-byte record.
        $padded = intdiv($size + 511, 512) * 512;
        $limit = intdiv(512 + $padded + 1024 + 10239, 10240) * 10240;
        $archive = self::inflate($payload, $limit);
        $header = str_pad('bin/af-engine', 100, "\0")."0000755\0"."0000000\0"."0000000\0"
            .sprintf('%011o', $size)."\0"."00000000000\0".'        '.'0'.str_repeat("\0", 100)."ustar\x00"."00";
        $header = str_pad($header, 512, "\0");
        $header = substr_replace($header, sprintf('%06o', array_sum(unpack('C*', $header)))."\0 ", 148, 8);
        AF_AGE_ReleaseManifest::require(substr($archive, 0, 512) === $header
            && strspn($archive, "\0", 512 + $size) === $limit - 512 - $size, 'RELEASE_ARCHIVE_INVALID');
        $binary = substr($archive, 512, $size);
        AF_AGE_ReleaseManifest::require(hash_equals($file['sha256'], hash('sha256', $binary)), 'RELEASE_BINARY_MISMATCH');
        return $binary;
    }

    private static function inflate(string $payload, int $limit): string
    {
        foreach (['inflate_init', 'inflate_add', 'inflate_get_status', 'inflate_get_read_len'] as $function) {
            AF_AGE_ReleaseManifest::require(function_exists($function), 'RELEASE_ZLIB_REQUIRED');
        }
        $context = inflate_init(ZLIB_ENCODING_GZIP);
        AF_AGE_ReleaseManifest::require($context !== false, 'RELEASE_ARCHIVE_INVALID');
        $archive = '';
        $length = strlen($payload);
        for ($offset = 0; $offset < $length; $offset += 1024) {
            $chunk = @inflate_add($context, substr($payload, $offset, 1024));
            AF_AGE_ReleaseManifest::require(is_string($chunk) && strlen($chunk) <= $limit - strlen($archive), 'RELEASE_ARCHIVE_INVALID');
            $archive .= $chunk;
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                AF_AGE_ReleaseManifest::require(inflate_get_read_len($context) === $length && strlen($archive) === $limit,
                    'RELEASE_ARCHIVE_INVALID');
                return $archive;
            }
        }
        throw new RuntimeException('RELEASE_ARCHIVE_INVALID');
    }
}
