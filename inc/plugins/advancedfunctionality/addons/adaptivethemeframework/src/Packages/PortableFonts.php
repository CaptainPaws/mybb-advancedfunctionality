<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Assets\EditorFonts;
use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/EditorFonts.php';

final class PortableFonts
{
    public static function descriptor(object $font): ?array
    {
        $reference = EditorFonts::reference($font->id,$font->sha256);
        $grants = defined('ATF_PACKAGE_FONT_LICENSES') && is_array(ATF_PACKAGE_FONT_LICENSES) ? ATF_PACKAGE_FONT_LICENSES : [];
        $license = $grants[$reference['sha256']] ?? null;
        if (!PortableGraph::redistributable($license)) return null;
        foreach (\AF_LocalFonts::rows() as $row) {
            if (\AF_LocalFonts::id($row['rel']) !== $reference['id']) continue;
            if (!self::validName($row['name'])) throw new DomainException('atf.package_font_name');
            $bytes = file_get_contents($row['abs'],false,null,0,2097153);
            if (!$bytes || strlen($bytes)>2097152 || hash('sha256',$bytes) !== $reference['sha256']) {
                throw new DomainException('atf.font_changed');
            }
            return [(object)['name'=>$row['name'],'license'=>$license,'bytes'=>strlen($bytes)],$bytes];
        }
        throw new DomainException('atf.font_missing');
    }

    private static function validName(mixed $name): bool
    {
        return is_string($name) && (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,95}\.(woff2?|ttf|otf)$/D',$name);
    }

    public static function validate(Storage $storage, object $font, string $bytes): void
    {
        $metadata = $font->portableFont;
        if (!$metadata instanceof \stdClass || count((array)$metadata) !== 3 || !self::validName($metadata->name ?? null)
            || !PortableGraph::redistributable($metadata->license ?? null)
            || strlen($bytes) !== ($metadata->bytes ?? null) || strlen($bytes) > 2097152
            || hash('sha256',$bytes) !== ($font->sha256 ?? null)) throw new DomainException('atf.package_font_name');
        $key = $storage->stage($bytes,2097152);
        $path = ATF_STORAGE_ROOTS['temporary'].'/'.$key;
        try {
            if (!\AF_LocalFonts::matchesHeader($path,pathinfo($metadata->name,PATHINFO_EXTENSION))) {
                throw new DomainException('atf.font_header');
            }
        } finally {
            unlink($path);
        }
    }

    public static function localize(object $db, object $font, array $files): object
    {
        if (!isset($font->portableFont)) return (object)EditorFonts::reference($font->id,$font->sha256);
        $blob = $files['blobs/'.$font->sha256.'.bin'] ?? null;
        if (!is_string($blob)) throw new DomainException('atf.font_missing');
        $name = $font->portableFont->name;
        $id = \AF_LocalFonts::installPortable($db,$name,$blob,$font->sha256);
        return (object)EditorFonts::reference($id,$font->sha256);
    }
}
