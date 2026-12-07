<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_ReleaseElf
{
    private array $loads = [];

    private function __construct(private readonly string $bytes)
    {
    }

    public static function verify(string $binary, array $abi): void
    {
        (new self($binary))->inspect($abi);
    }

    private function inspect(array $abi): void
    {
        self::require(PHP_INT_SIZE === 8 && strlen($this->bytes) >= 64
            && substr($this->bytes, 0, 7) === "\x7fELF\x02\x01\x01"
            && in_array($this->u16(16), [2, 3], true) && $this->u16(18) === 62
            && $this->u32(20) === 1 && $this->u16(52) === 64 && $this->u16(54) === 56);
        $offset = $this->u64(32);
        $count = $this->u16(56);
        self::require($offset >= 64 && $count > 0 && $count <= 128);
        $this->bounds($offset, $count * 56);
        $interp = null;
        $dynamic = null;
        for ($index = 0; $index < $count; ++$index) {
            $at = $offset + $index * 56;
            $type = $this->u32($at);
            $start = $this->u64($at + 8);
            $address = $this->u64($at + 16);
            $size = $this->u64($at + 32);
            $this->bounds($start, $size);
            if ($type === 1) { // PT_LOAD
                self::require($size <= $this->u64($at + 40));
                $this->loads[] = [$address, $start, $size];
            } elseif ($type === 2) { // PT_DYNAMIC
                self::require($dynamic === null && $size >= 16 && $size <= 65536 && $size % 16 === 0);
                $dynamic = [$start, $size, $address];
            } elseif ($type === 3) { // PT_INTERP
                self::require($interp === null && $size === strlen(AF_AGE_ReleaseManifest::LOADER) + 1);
                $interp = substr($this->bytes, $start, $size);
            } elseif ($type === 0x6474e553) { // PT_GNU_PROPERTY
                $this->properties($start, $size);
            }
        }
        self::require($dynamic !== null && $interp === AF_AGE_ReleaseManifest::LOADER."\0");
        [$start, $size, $address] = $dynamic;
        self::require($this->mapped($address, $size) === $start);
        [$tags, $needed] = $this->dynamic($start, $size);
        foreach ([5, 10, 0x6ffffffe, 0x6fffffff] as $tag) {
            self::require(isset($tags[$tag]));
        }
        $length = $tags[10]; // DT_STRSZ
        self::require($length > 0 && $length <= 1048576);
        $strings = $this->mapped($tags[5], $length);
        $libraries = [];
        foreach ($needed as $name) {
            $libraries[] = $this->name($strings, $length, $name);
        }
        sort($libraries, SORT_STRING);
        self::require($libraries === $abi['dynamic_libraries']);

        $versions = $this->versions($tags[0x6ffffffe], $tags[0x6fffffff], $strings, $length, $libraries);
        self::require($versions === $abi['symbol_versions']);
    }

    private function dynamic(int $start, int $size): array
    {
        $tags = [];
        $needed = [];
        $closed = false;
        for ($at = $start; $at < $start + $size; $at += 16) {
            $tag = $this->u64($at);
            $value = $this->u64($at + 8);
            if ($tag === 0) {
                $closed = true;
                self::require($value === 0);
                continue;
            }
            // DT_RPATH/RUNPATH, DT_AUDIT/DEPAUDIT, DT_FILTER/AUXILIARY.
            self::require(!$closed && !in_array($tag, [15, 29, 0x6ffffefb, 0x6ffffefc, 0x7fffffff, 0x7ffffffd], true));
            if ($tag === 1) {
                self::require(count($needed) < 16);
                $needed[] = $value;
            } elseif (in_array($tag, [5, 10, 0x6ffffffe, 0x6fffffff], true)) {
                self::require(!isset($tags[$tag]));
                $tags[$tag] = $value;
            }
        }
        self::require($closed);
        return [$tags, $needed];
    }

    private function versions(int $address, int $count, int $strings, int $length, array $libraries): array
    {
        self::require($address <= 0xffffffff && $count > 0 && $count <= 16);
        $versions = [];
        for ($index = 0; $index < $count; ++$index) {
            $at = $this->mapped($address, 16);
            $auxCount = $this->u16($at + 2);
            $auxDelta = $this->u32($at + 8);
            $next = $this->u32($at + 12);
            self::require($this->u16($at) === 1 && $auxCount > 0 && $auxCount <= 256 && $auxDelta >= 16
                && in_array($this->name($strings, $length, $this->u32($at + 4)), $libraries, true));
            $aux = $address + $auxDelta;
            for ($n = 0; $n < $auxCount; ++$n) {
                $entry = $this->mapped($aux, 16);
                $version = $this->name($strings, $length, $this->u32($entry + 8));
                $versions[$version] = true;
                $delta = $this->u32($entry + 12);
                self::require($n + 1 === $auxCount ? $delta === 0 : $delta >= 16);
                $aux += $delta;
            }
            self::require($index + 1 === $count ? $next === 0 : $next >= 16);
            $address += $next;
        }
        $result = array_keys($versions);
        sort($result, SORT_STRING);
        return $result;
    }

    private function properties(int $start, int $size): void
    {
        self::require($size >= 16 && $size <= 4096 && $this->u32($start) === 4
            && $this->u32($start + 4) === $size - 16 && $this->u32($start + 8) === 5
            && substr($this->bytes, $start + 12, 4) === "GNU\0");
        $end = $start + $size;
        for ($at = $start + 16; $at < $end;) {
            self::require($end - $at >= 8);
            $type = $this->u32($at);
            $length = $this->u32($at + 4);
            $value = $at + 8;
            $at = $value + intdiv($length + 7, 8) * 8;
            self::require($at <= $end);
            if ($type === 0xc0008002 || $type === 0xc0010002) { // ISA needed / used
                self::require($length === 4 && ($this->u32($value) & ~1) === 0);
            }
        }
    }

    private function name(int $strings, int $length, int $offset): string
    {
        self::require($offset < $length);
        $slice = substr($this->bytes, $strings + $offset, min(256, $length - $offset));
        $end = strpos($slice, "\0");
        self::require($end !== false && $end > 0);
        return substr($slice, 0, $end);
    }

    private function mapped(int $address, int $size): int
    {
        $result = null;
        foreach ($this->loads as [$base, $offset, $length]) {
            if ($address >= $base && $size <= $length && $address - $base <= $length - $size) {
                self::require($result === null);
                $result = $offset + ($address - $base);
            }
        }
        self::require($result !== null);
        return $result;
    }

    private function bounds(int $offset, int $size): void
    {
        self::require($offset >= 0 && $size >= 0 && $offset <= strlen($this->bytes) && $size <= strlen($this->bytes) - $offset);
    }

    private function u16(int $offset): int
    {
        return unpack('v', $this->bytes, $offset)[1];
    }

    private function u32(int $offset): int
    {
        return unpack('V', $this->bytes, $offset)[1];
    }

    private function u64(int $offset): int
    {
        // ELF offsets and virtual addresses used by this profile fit in signed PHP integers.
        $parts = unpack('Vlow/Vhigh', $this->bytes, $offset);
        self::require($parts['high'] <= 0x7fffffff);
        return ($parts['high'] << 32) | $parts['low'];
    }

    private static function require(bool $condition): void
    {
        AF_AGE_ReleaseManifest::require($condition, 'RELEASE_ELF_INCOMPATIBLE');
    }
}
