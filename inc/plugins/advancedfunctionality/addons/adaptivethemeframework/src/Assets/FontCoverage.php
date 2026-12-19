<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

/** Bounded metadata inspection. Never renders a glyph or returns the source. */
final class FontCoverage
{
    private static function check(bool $ok): void
    {
        if (!$ok) throw new DomainException('atf.font_structure');
    }

    private static function uint(string $bytes, int $at, int $width = 2): int
    {
        self::check($at >= 0 && $at + $width <= strlen($bytes));
        return unpack($width === 2 ? 'n' : 'N', $bytes, $at)[1];
    }

    private static function read($handle, int $offset, int $length): string
    {
        self::check($length > 0 && $length <= 1048576 && fseek($handle, $offset) === 0);
        $bytes = fread($handle, $length);
        self::check(is_string($bytes) && strlen($bytes) === $length);
        return $bytes;
    }

    private static function tables($handle, bool $woff): array
    {
        $size = fstat($handle)['size'];
        $start = $woff ? 44 : 12;
        $stride = $woff ? 20 : 16;
        $count = self::uint(self::read($handle, 0, $start), $woff ? 12 : 4);
        self::check($count > 0 && $count <= 256);
        $directory = self::read($handle, $start, $count * $stride);
        $tables = [];
        for ($i = 0; $i < strlen($directory); $i += $stride) {
            $tag = substr($directory, $i, 4);
            if (!in_array($tag, ['cmap', 'maxp'], true)) continue;
            $offset = self::uint($directory, $i + ($woff ? 4 : 8), 4);
            $length = self::uint($directory, $i + 12, 4);
            $stored = $woff ? self::uint($directory, $i + 8, 4) : $length;
            self::check(!isset($tables[$tag]) && $stored > 0 && $stored <= $length && $length <= 1048576
                && $offset >= $start + strlen($directory) && $offset + $stored <= $size);
            $data = self::read($handle, $offset, $stored);
            if ($stored < $length) {
                if (!function_exists('gzuncompress')) throw new DomainException('atf.font_zlib');
                $data = @gzuncompress($data, $length);
                self::check(is_string($data) && strlen($data) === $length);
            }
            $tables[$tag] = $data;
        }
        self::check(isset($tables['maxp'], $tables['cmap']));
        return $tables;
    }

    private static function unicode(string $cmap): string
    {
        $count = self::uint($cmap, 2);
        self::check(self::uint($cmap, 0) === 0 && $count <= 128 && 4 + 8 * $count <= strlen($cmap));
        $best = 0;
        $selected = null;
        for ($i = 4; $i < 4 + 8 * $count; $i += 8) {
            $platform = self::uint($cmap, $i);
            $encoding = self::uint($cmap, $i + 2);
            if ($platform !== 0 && !($platform === 3 && in_array($encoding, [1, 10], true))) continue;
            $offset = self::uint($cmap, $i + 4, 4);
            self::check($offset >= 4 + 8 * $count);
            $format = self::uint($cmap, $offset);
            if (!in_array($format, [4, 12], true) || $format <= $best) continue;
            $length = $format === 12 ? self::uint($cmap, $offset + 4, 4) : self::uint($cmap, $offset + 2);
            self::check($length >= 16 && $offset + $length <= strlen($cmap));
            $selected = substr($cmap, $offset, $length);
            $best = $format;
        }
        return $selected ?? throw new DomainException('atf.font_cmap');
    }

    private static function letters(string $map, int $glyphs): array
    {
        $format = self::uint($map, 0);
        $length = strlen($map);
        if ($format === 12) {
            $count = self::uint($map, 12, 4);
            self::check(16 + 12 * $count === $length);
        } else {
            $twice = self::uint($map, 6);
            self::check($twice % 2 === 0 && 16 + 4 * $twice <= $length);
            $count = intdiv($twice, 2);
        }
        self::check($count > 0 && $count <= 8192 && $glyphs > 0);
        $points = array_merge(range(65, 90), range(97, 122), [1025], range(1040, 1103), [1105]);
        $cursor = 0;
        $found = [];
        $last = -1;
        for ($i = 0; $i < $count; ++$i) {
            if ($format === 12) {
                $at = 16 + $i * 12;
                $start = self::uint($map, $at, 4);
                $end = self::uint($map, $at + 4, 4);
                $first = self::uint($map, $at + 8, 4);
            } else {
                $end = self::uint($map, 14 + 2 * $i);
                $start = self::uint($map, 16 + 2 * $count + 2 * $i);
                $delta = self::uint($map, 16 + 4 * $count + 2 * $i);
                $at = 16 + 6 * $count + 2 * $i;
                $offset = self::uint($map, $at);
                self::check($offset === 0 || ($offset % 2 === 0 && $at + $offset >= 16 + 8 * $count
                    && $at + $offset + 2 * ($end - $start + 1) <= $length));
            }
            self::check($last < $start && $start <= $end && $end <= 0x10ffff);
            $last = $end;
            while (isset($points[$cursor]) && $points[$cursor] <= $end) {
                $cp = $points[$cursor++];
                if ($cp < $start) continue;
                if ($format === 12) {
                    $glyph = $first + $cp - $start;
                } elseif (!$offset) {
                    $glyph = ($cp + $delta) & 65535;
                } else {
                    $raw = self::uint($map, $at + $offset + 2 * ($cp - $start));
                    $glyph = $raw ? (($raw + $delta) & 65535) : 0;
                }
                self::check($glyph < $glyphs);
                if ($glyph !== 0) $found[] = $cp;
            }
        }
        return $found;
    }

    public static function inspect(string $id): array
    {
        require_once __DIR__.'/EditorFonts.php';
        require_once __DIR__.'/Media.php';
        foreach (\AF_LocalFonts::files() as $row) {
            if (\AF_LocalFonts::id($row['rel']) !== $id) continue;
            $unknown = ['status' => 'unknown', 'publishable' => false];
            if (!\AF_LocalFonts::matchesHeader($row['abs'], $row['ext'])) return $unknown + ['reason' => 'header'];
            if ($row['ext'] === 'woff2') return $unknown + ['reason' => 'woff2_decoder'];
            $handle = @fopen($row['abs'], 'rb');
            if (!$handle) return $unknown + ['reason' => 'read'];
            try {
                $tables = self::tables($handle, $row['ext'] === 'woff');
                $map = self::unicode($tables['cmap']);
                $letters = self::letters($map, self::uint($tables['maxp'], 4));
                return ['status' => 'inspected', 'format' => self::uint($map, 0),
                    'missing' => Media::coverage($letters), 'publishable' => false];
            } catch (DomainException $error) {
                return $unknown + ['reason' => $error->getMessage()];
            } finally {
                fclose($handle);
            }
        }
        throw new DomainException('atf.font_missing');
    }
}
