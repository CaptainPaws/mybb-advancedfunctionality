<?php
declare(strict_types=1);

namespace ATF\Contracts;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class SchemaRegistry
{
    private const CURRENT = [
        'family' => 1, 'component' => 1, 'asset' => 1, 'template' => 1,
        'package' => 1, 'preferences' => 1, 'runtime' => 1, 'compiler' => 1,
    ];

    public static function version(string $contract): int
    {
        return self::CURRENT[$contract] ?? throw new \DomainException('atf.unknown_contract');
    }

    public static function assertCurrent(string $contract, mixed $version): void
    {
        if ($version !== self::version($contract)) {
            throw new \DomainException('atf.incompatible_schema');
        }
    }
}
