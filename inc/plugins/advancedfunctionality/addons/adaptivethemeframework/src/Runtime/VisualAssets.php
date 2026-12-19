<?php
declare(strict_types=1);

namespace ATF\Runtime;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class VisualAssets
{
    /** Call after an eligible slot rendered. Fragments only advertise dependencies to the host. */
    public static function collect(string $family, string $response, array $rendered): array
    {
        require_once __DIR__.'/Safety.php';
        if (Safety::mode() !== 'normal' || !defined('ATF_VISUAL_API_ENABLED') || ATF_VISUAL_API_ENABLED !== true
            || defined('IN_ADMINCP') || !function_exists('af_frontend_asset_allowed')
            || !in_array($response, ['document', 'fragment', 'modal'], true)
            || !$rendered || $family !== af_atf_active_visual_family()) {
            return [];
        }
        $active = [];
        foreach ($rendered as $identity) {
            $component = $GLOBALS['af_adaptivethemeframework_components'][$identity] ?? null;
            if (isset($component['atf_visual_v1']) && af_adaptivethemeframework_owner_is_enabled($component['owner'])) {
                $active[] = $component['atf_visual_v1']['id'];
            }
        }
        if (!$active) {
            return [];
        }
        $facts = ['components' => array_unique($active), 'family' => $family, 'response' => $response];
        $assets = [];
        foreach (['css', 'js'] as $extension) {
            $path = 'assets/studio-visual.'.$extension;
            if (!af_frontend_asset_allowed('adaptivethemeframework', $path, null, $facts)) {
                return [];
            }
            $url = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/'.$path);
            if ($url === '') {
                return [];
            }
            $assets[$extension] = $url;
        }
        return $assets;
    }

    public static function document(string $family, array $rendered): string
    {
        static $sent = false;
        if ($sent || !($assets = self::collect($family, 'document', $rendered))) {
            return '';
        }
        $sent = true;
        return '<link rel="stylesheet" href="'.htmlspecialchars_uni($assets['css']).'">'
            .'<script defer src="'.htmlspecialchars_uni($assets['js']).'"></script>';
    }
}
