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

    public static function project(array $record, string $expected): array
    {
        $header = $record['data']['header'] ?? null;
        if (($record['source'] ?? null) !== 'current' || !is_array($header) || $expected === ''
            || ($record['revision'] ?? null) !== $expected) {
            throw new \DomainException('atf.invalid_header_snapshot');
        }
        $visual = array_intersect_key($header, array_flip(['banner_position','banner_fit','banner_shade',
            'banner_height','banner_fade','banner_focus','banner_effects']));
        return ['version'=>1, 'revision'=>$expected, 'visual'=>$visual,
            'digest'=>hash('sha256', json_encode($record['data'], JSON_THROW_ON_ERROR))];
    }
}
