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
    public static function listing(int $page, string $focus = ''): array
    {
        if ($page < 1 || $page > 1000000) throw new DomainException('atf.font_page');
        $rows = AF_LocalFonts::rows();
        if (preg_match('/^[a-f0-9]{64}$/D', $focus)) {
            $position = 0;
            foreach ($rows as $row) {
                if (AF_LocalFonts::id($row['rel']) === $focus) {
                    $page = intdiv($position, 50) + 1;
                    break;
                }
                ++$position;
            }
        }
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

    /** Only the exact faces used by a protected preview. No public font release. */
    public static function previewCss(object $configured, array $roles): array
    {
        $wanted = array_intersect_key((array)$configured, array_flip($roles));
        if (!$wanted) return ['css'=>'','missing'=>false];
        $faces = $declarations = $files = [];
        foreach ($wanted as $role=>$font) {
            if (($font->provider ?? null) !== 'advancededitor' || !is_string($font->id ?? null)
                || !is_string($font->sha256 ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $font->sha256)) continue;
            $files[$font->id][] = $role;
        }
        foreach ($files ? AF_LocalFonts::rows() : [] as $row) {
            $id = AF_LocalFonts::id($row['rel']);
            if (!isset($files[$id]) || $row['size'] < 1 || $row['size'] > 2097152
                || !AF_LocalFonts::matchesHeader($row['abs'], $row['ext'])) continue;
            $bytes = file_get_contents($row['abs'], false, null, 0, 2097153);
            if ($bytes === false || strlen($bytes) !== $row['size']) continue;
            $hash = hash('sha256', $bytes);
            $alias = 'atf-preview-'.$id;
            foreach ($files[$id] as $role) {
                if (!hash_equals($wanted[$role]->sha256, $hash)) continue;
                $target = $role === 'heading' ? 'body.atf-active :is(h1,h2,h3,summary)' : 'body.atf-active';
                $declarations[$role] = $target.'{font-family:'.$alias.',system-ui;font-weight:'
                    .(int)$row['weight'].';font-style:'.$row['style'].'}';
            }
            if ($declarations && array_intersect(array_keys($declarations), $files[$id])) {
                $faces[$id] = '@font-face{font-family:'.$alias.';src:url(data:font/'.$row['ext'].';base64,'
                    .base64_encode($bytes).');font-weight:'.(int)$row['weight'].';font-style:'.$row['style'].';font-display:swap}';
            }
            if (count($declarations) === count($wanted)) break;
        }
        return ['css'=>implode('', $faces).implode('', $declarations), 'missing'=>count($declarations) !== count($wanted)];
    }

    public const FORMATS = ['woff'=>'woff', 'woff2'=>'woff2', 'ttf'=>'truetype', 'otf'=>'opentype'];
    public const MAX_BYTES = 2097152;

    /** Capture the exact AF_LocalFonts face, independent of subsequent filesystem changes. */
    public static function face(string $id, string $digest): array
    {
        foreach (AF_LocalFonts::rows() as $row) {
            if (AF_LocalFonts::id($row['rel']) !== $id) continue;
            if ($row['size'] < 1 || $row['size'] > self::MAX_BYTES || !AF_LocalFonts::matchesHeader($row['abs'], $row['ext'])) {
                throw new DomainException('atf.font_header');
            }
            $bytes = file_get_contents($row['abs'], false, null, 0, self::MAX_BYTES + 1);
            if ($bytes === false || strlen($bytes) !== $row['size'] || !hash_equals($digest, hash('sha256',$bytes))) {
                throw new DomainException('atf.font_changed');
            }
            return [['sha256'=>$digest, 'format'=>$row['ext'], 'style'=>$row['style'],
                'weight'=>$row['weight'], 'bytes'=>strlen($bytes)], $bytes];
        }
        throw new DomainException('atf.font_missing');
    }

    public static function filename(array $face): string
    {
        if (!is_string($face['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $face['sha256'])
            || !isset(self::FORMATS[$face['format'] ?? '']) || !in_array($face['style'] ?? null, ['normal','italic'], true)
            || !in_array($face['weight'] ?? null, range(100,900,100), true) || !is_int($face['bytes'] ?? null)
            || $face['bytes'] < 1 || $face['bytes'] > self::MAX_BYTES) throw new DomainException('atf.build_font');
        return $face['sha256'].'.'.$face['format'];
    }

    public static function publicCss(array $faces, string $root, bool $controlled): string
    {
        $rules = $declarations = [];
        foreach ($faces as $role=>$face) {
            $selector = match ($role) {
                'body'=>$root,
                'heading'=>$root.' :is(h1,h2,h3,h4,h5,h6,summary,.thead,.atf-forum-card__title)',
                default=>throw new DomainException('atf.build_font'),
            };
            $file = self::filename($face);
            $alias = 'atf-face-'.$face['sha256'].'-'.$face['format'].'-'.$face['weight'].'-'.$face['style'];
            $url = $controlled ? \ATF\Runtime\PublicAssets::reference($file) : $file;
            $attributes = 'font-weight:'.$face['weight'].';font-style:'.$face['style'].';';
            $rules[$alias] = '@font-face{font-family:'.$alias.';src:url("'.$url.'") format("'
                .self::FORMATS[$face['format']].'");'.$attributes.'font-display:swap}';
            $family = $alias.',var(--atf-font-'.($role === 'heading' ? 'heading' : 'body').',system-ui),sans-serif';
            $binding = $role === 'body' ? '--atf-font-family:'.$family.';' : '';
            $declarations[] = $selector.'{'.$binding.'font-family:'.$family.';'.$attributes.'}';
        }
        return implode("\n", array_merge($rules,$declarations))."\n";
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
