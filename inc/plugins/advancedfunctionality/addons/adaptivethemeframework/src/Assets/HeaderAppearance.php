<?php
declare(strict_types=1);

namespace ATF\Assets;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** AFN owns content, publishing, visibility and asset URLs. */
final class HeaderAppearance
{
    public static function published(): array
    {
        if (!af_is_addon_enabled('fastnews')) return [];
        if (!function_exists('af_fastnews_header_store')) {
            $file = dirname(__DIR__, 3).'/fastnews/header-content.php';
            if (!is_file($file)) return [];
            require_once $file;
        }
        return af_fastnews_header_store()->read('published', [], true);
    }

    public static function packageDependencies(array $resource): ?int
    {
        if ($resource['type'] !== 'header') return null;
        $passport = json_decode($resource['passport_json'],true,64,JSON_THROW_ON_ERROR);
        $revision = $passport['afnRevision'] ?? null;
        $published = self::published();
        if (!is_string($revision) || ($published['source'] ?? '') !== 'current') return null;
        return hash_equals($revision,(string)$published['revision']) ? 1 : null;
    }

    public const FONTS = ['system'=>'system-ui', 'serif'=>'serif', 'mono'=>'monospace'];

    public static function design(array $preset): array
    {
        $result = [];
        if (($preset['material'] ?? '') !== '') {
            $color = $preset['material'];
            if (!is_string($color) || !preg_match('/^#[a-f0-9]{6}$/iD', $color)) throw new \DomainException('atf.header_material');
            $result['material'] = strtolower($color);
        }
        if (($preset['typography'] ?? '') !== '') {
            $font = $preset['typography'];
            if (!is_string($font) || !isset(self::FONTS[$font])) throw new \DomainException('atf.header_typography');
            $result['typography'] = $font;
        }
        return $result;
    }

    public static function project(array $record, string $expected, ?string $family = null): array
    {
        $header = $record['data']['header'] ?? null;
        if (($record['source'] ?? null) !== 'current' || !is_array($header) || $expected === ''
            || ($record['revision'] ?? null) !== $expected) {
            throw new \DomainException('atf.invalid_header_snapshot');
        }
        $visual = array_intersect_key($header, array_flip(['banner_position','banner_fit','banner_shade',
            'banner_height','banner_fade','banner_focus','banner_effects']));
        $layout = [];
        if ($family !== null && isset($header['panel']['blocks'])) {
            $keys = array_flip(['position','width','anchor','max_width','text_align','padding','style','layer','order','hide_title']);
            // Resolve with identical preview rules in ACP and scheduled builds.
            af_atf_with_family_render_mode(true, static function () use (&$layout, $header, $family, $keys): void {
                foreach (AF_FASTNEWS_COMPOSITION_BREAKPOINTS as $size) {
                    foreach (af_fastnews_resolve_composition($header['panel'], $family, $size, true) as $zone=>$blocks) {
                        foreach ($blocks as $id=>$display) {
                            $layout[$size][$zone][(string)$id] = array_intersect_key($display, $keys);
                        }
                    }
                }
            });
        }
        return ['version'=>1, 'layout'=>$layout, 'revision'=>$expected, 'visual'=>$visual,
            'digest'=>hash('sha256', json_encode($record['data'], JSON_THROW_ON_ERROR))];
    }
}
