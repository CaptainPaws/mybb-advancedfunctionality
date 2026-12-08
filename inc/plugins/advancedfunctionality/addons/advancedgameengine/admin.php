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
            || ($mybb->request_method !== 'get' && !(in_array($tab, ['security', 'diagnostics', 'installation'], true) && $mybb->request_method === 'post'))) {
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

        AF_AGE_View::open($labels);
        try {
            AF_AGE_View::navigation(self::BASE_URL, $tab, $manifest['version'], $labels);
            if ($tab === 'security') {
                require_once __DIR__.'/modules/security_guard.php';
                require_once __DIR__.'/modules/guard_admin.php';
                AF_AGE_GuardAdmin::render(self::BASE_URL.'&do=security', AF_AGE_Configuration::instanceId(), $labels);
                return;
            }

            require_once __DIR__.'/modules/security_guard.php';
            require_once __DIR__.'/modules/guard_workflow.php';
            $instance = AF_AGE_Configuration::instanceId();
            if ($tab === 'diagnostics') {
                require_once __DIR__.'/modules/placement_admin.php';
                AF_AGE_PlacementAdmin::handle($instance, $labels);
            }
            $workflow = AF_AGE_GuardWorkflow::inspect($instance, (int)($mybb->user['uid'] ?? 0));
            $placement = $workflow['placement'];
            $paths = AF_AGE_State::paths($placement);
            $checks = AF_AGE_State::pathInfo($paths, $placement);
            $state = AF_AGE_State::snapshot($checks);
            if (AF_AGE_RuntimeProtection::preparedOnly($state['instance_id'], $placement['effective'] ?? [])) {
                $state['rust'] = 'NOT_INSTALLED';
            }
            $state['guard'] = $workflow['admission']['status'];
            $state['workflow'] = $workflow;
            if ($tab === 'diagnostics') {
                require_once __DIR__.'/modules/diagnostics.php';
                $checksByGroup = AF_AGE_Diagnostics::collect($paths, $checks, $state, true);
                require_once __DIR__.'/modules/maintenance_view.php';
                AF_AGE_View::diagnosticDashboard($state, $checksByGroup, self::BASE_URL, $labels);
                AF_AGE_View::diagnosticBlockers($checksByGroup, $labels);
                require_once __DIR__.'/modules/environment_help.php';
                AF_AGE_EnvironmentHelp::render($checksByGroup, $instance, self::BASE_URL, $labels);
                echo '<details><summary>'.htmlspecialchars_uni($labels['workflow_advanced']).'</summary>';
                AF_AGE_PlacementAdmin::render(self::BASE_URL.'&do=diagnostics', $placement, $state['instance_id'], $labels);
                AF_AGE_View::diagnostics(array_diff_key($checksByGroup, ['platform' => true]), $labels);
                echo '</details>';
            } elseif ($tab === 'installation') {
                AF_AGE_View::installation($state, $labels);
                if (AF_AGE_Acl::allows('engine.diagnostics')) {
                    require_once __DIR__.'/modules/diagnostics.php';
                    require_once __DIR__.'/modules/environment_help.php';
                    $requirements = AF_AGE_Diagnostics::collect($paths, $checks, $state, true);
                    AF_AGE_EnvironmentHelp::render($requirements, $instance, self::BASE_URL, $labels, true);
                }
                echo '<div class="af-age-columns"><div class="af-age-stack">';
                AF_AGE_View::placement($workflow, $labels);
                $postLimit = function_exists('ini_parse_quantity') && function_exists('ini_get')
                    ? ini_parse_quantity((string)ini_get('post_max_size')) : 0;
                $uploadOverflow = $mybb->request_method === 'post' && $_POST === [] && $postLimit > 0
                    && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit;
                $installerPost = $mybb->request_method === 'post' && (isset($_POST['installer_action']) || $uploadOverflow);
                require_once __DIR__.'/modules/installer_admin.php';
                AF_AGE_InstallerAdmin::render(self::BASE_URL.'&do=installation', $labels, $installerPost);
                require_once __DIR__.'/modules/maintenance_view.php';
                AF_AGE_MaintenanceView::render($instance, $labels);
                echo '</div><div class="af-age-stack">';
                if (!$installerPost && AF_AGE_Acl::allows('engine.diagnostics')) {
                    require_once __DIR__.'/modules/first_run_admin.php';
                    AF_AGE_FirstRunAdmin::render(self::BASE_URL.'&do=installation', $state, $labels);
                } elseif (!$installerPost && $mybb->request_method === 'post') {
                    AF_AGE_View::notice($labels['access_denied']);
                }
                echo '</div></div>';
            } else {
                require_once __DIR__.'/modules/maintenance_view.php';
                AF_AGE_View::overview($manifest['version'], $state, $checks, $labels);
            }
        } finally {
            AF_AGE_View::close();
        }
    }
}

require_once __DIR__.'/modules/view.php';
