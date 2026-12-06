<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/acl.php';

final class AF_Admin_Advancedgameengine
{
    private const BASE_URL = 'index.php?module=advancedfunctionality&af_view=advancedgameengine';

    public static function dispatch(): void
    {
        global $mybb;

        $locale = 'english';
        foreach (af_lang_get_candidates(true) as $candidate) {
            if (in_array($candidate, ['russian', 'english'], true)) {
                $locale = $candidate;
                break;
            }
        }
        $labels = require __DIR__.'/languages/'.$locale.'.php';
        if (!AF_AGE_Acl::allows('engine.view')) {
            AF_AGE_View::notice($labels['access_denied']);
            return;
        }

        $tab = $mybb->get_input('do');
        $tab = $tab === '' ? 'overview' : $tab;
        if ($mybb->request_method !== 'get' || !in_array($tab, ['overview', 'diagnostics', 'installation'], true)) {
            AF_AGE_View::notice($labels['invalid_request']);
            return;
        }
        if ($tab === 'diagnostics' && !AF_AGE_Acl::allows('engine.diagnostics')) {
            AF_AGE_View::notice($labels['access_denied']);
            return;
        }

        require_once __DIR__.'/configuration.php';
        require_once __DIR__.'/state.php';
        if (!AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')) {
            AF_AGE_View::notice($labels['addon_inactive']);
            return;
        }

        $paths = AF_AGE_State::paths();
        $checks = AF_AGE_State::pathInfo($paths);
        $state = AF_AGE_State::snapshot($checks);
        AF_AGE_View::navigation(self::BASE_URL, $tab, $labels);
        if ($tab === 'diagnostics') {
            require_once __DIR__.'/diagnostics.php';
            AF_AGE_View::diagnostics(AF_AGE_Diagnostics::collect($paths, $checks, $state), $labels);
        } elseif ($tab === 'installation') {
            AF_AGE_View::installation($state, $labels);
        } else {
            $manifest = require __DIR__.'/manifest.php';
            AF_AGE_View::overview($manifest['version'], $state, $checks, $labels);
        }
    }
}

require_once __DIR__.'/view.php';
