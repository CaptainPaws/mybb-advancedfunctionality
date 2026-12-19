<?php
declare(strict_types=1);

namespace ATF\Assets;

use AF_LocalFonts;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__, 4).'/local-fonts.php';

/** Live view over AE files, for ACP and build preparation only. No shadow records. */
final class EditorFonts
{
    public static function listing(int $page): array
    {
        if ($page < 1 || $page > 1000000) throw new DomainException('atf.font_page');
        $rows = AF_LocalFonts::rows();
        $items = [];
        foreach (array_slice($rows, ($page - 1) * 50, 50) as $row) {
            $items[] = [
                'provider' => 'advancededitor', 'id' => AF_LocalFonts::id($row['rel']),
                'family' => $row['family'], 'file' => $row['name'], 'format' => $row['ext'],
                'weight' => $row['weight'], 'style' => $row['style'], 'metadata' => 'filename',
                'bytes' => $row['size'], 'modified' => $row['mtime'],
                'header' => AF_LocalFonts::matchesHeader($row['abs'], $row['ext']),
                'coverage' => 'unknown', 'license' => 'unreviewed', 'publishable' => false,
            ];
        }
        return ['items' => $items, 'page' => $page, 'total' => count($rows)];
    }

    public static function reference(string $id, ?string $expectedDigest = null): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) throw new DomainException('atf.font_id');
        foreach (AF_LocalFonts::rows() as $row) {
            if (AF_LocalFonts::id($row['rel']) !== $id) continue;
            if (!AF_LocalFonts::matchesHeader($row['abs'], $row['ext'])) {
                throw new DomainException('atf.font_header');
            }
            $digest = hash_file('sha256', $row['abs']);
            if (!$digest || ($expectedDigest !== null && !hash_equals($expectedDigest, $digest))) {
                throw new DomainException('atf.font_changed');
            }
            return ['provider' => 'advancededitor', 'id' => $id, 'sha256' => $digest];
        }
        throw new DomainException('atf.font_missing');
    }
}
