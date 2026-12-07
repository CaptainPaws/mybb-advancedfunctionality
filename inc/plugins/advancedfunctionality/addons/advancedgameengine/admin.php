<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/modules/acl.php';

final class AF_Admin_Advancedgameengine
{
    private const BASE_URL = 'index.php?module=advancedfunctionality&af_view=advancedgameengine';

    public static function dispatch(): void
    {
        global $mybb, $lang;

        $manifest = require __DIR__.'/manifest.php';
        af_sync_addon_languages($manifest, false);
        af_load_addon_lang($manifest['id'], true, 'english');
        af_load_addon_lang($manifest['id'], true);

        // Adapt AF language properties to the view's existing label keys.
        $prefix = 'af_advancedgameengine_';
        $labels = [];
        foreach (get_object_vars($lang) as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $labels[substr($key, strlen($prefix))] = $value;
            }
        }
        if (!AF_AGE_Acl::allows('engine.view')) {
            AF_AGE_View::notice($labels['access_denied']);
            return;
        }

        $tab = $mybb->get_input('do');
        $tab = $tab === '' ? 'overview' : $tab;
        if (!in_array($tab, ['overview', 'diagnostics', 'installation', 'security'], true)
            || ($mybb->request_method !== 'get' && !(in_array($tab, ['security', 'diagnostics'], true) && $mybb->request_method === 'post'))) {
            AF_AGE_View::notice($labels['invalid_request']);
            return;
        }
        if (in_array($tab, ['diagnostics', 'security'], true) && !AF_AGE_Acl::allows('engine.diagnostics')) {
            AF_AGE_View::notice($labels['access_denied']);
            return;
        }

        require_once __DIR__.'/modules/configuration.php';
        require_once __DIR__.'/modules/state.php';
        if (!AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')) {
            AF_AGE_View::notice($labels['addon_inactive']);
            return;
        }

        AF_AGE_View::navigation(self::BASE_URL, $tab, $labels);
        if ($tab === 'security') {
            require_once __DIR__.'/modules/security_guard.php';
            require_once __DIR__.'/modules/guard_admin.php';
            AF_AGE_GuardAdmin::render(self::BASE_URL.'&do=security', AF_AGE_Configuration::instanceId(), $labels);
            return;
        }

        $placement = null;
        if (in_array($tab, ['diagnostics', 'installation'], true)) {
            require_once __DIR__.'/modules/security_guard.php';
            $instance = AF_AGE_Configuration::instanceId();
            if ($tab === 'diagnostics') {
                require_once __DIR__.'/modules/placement_admin.php';
                AF_AGE_PlacementAdmin::handle($instance, $labels);
            }
            $placement = AF_AGE_RuntimePlacement::discover($instance);
        }
        $paths = AF_AGE_State::paths($placement);
        $checks = AF_AGE_State::pathInfo($paths, $placement);
        $state = AF_AGE_State::snapshot($checks);
        if (in_array($tab, ['diagnostics', 'installation'], true)) {
            if (AF_AGE_RuntimeProtection::preparedOnly($state['instance_id'], $placement['effective'] ?? [])) {
                $state['rust'] = 'NOT_INSTALLED';
            }
            $state['guard'] = AF_AGE_SecurityGuard::placementStatus($state['instance_id'], $placement)['status'];
        }
        if ($tab === 'diagnostics') {
            AF_AGE_PlacementAdmin::render(self::BASE_URL.'&do=diagnostics', $placement, $state['instance_id'], $labels);
            require_once __DIR__.'/modules/diagnostics.php';
            AF_AGE_View::diagnostics(AF_AGE_Diagnostics::collect($paths, $checks, $state), $labels);
        } elseif ($tab === 'installation') {
            AF_AGE_View::installation($state, $labels);
        } else {
            AF_AGE_View::overview($manifest['version'], $state, $checks, $labels);
        }
    }
}

require_once __DIR__.'/modules/view.php';
