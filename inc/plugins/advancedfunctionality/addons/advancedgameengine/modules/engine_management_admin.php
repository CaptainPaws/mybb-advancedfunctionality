<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/engine_management.php';
require_once __DIR__.'/installer_admin.php';

final class AF_AGE_EngineManagementAdmin
{
    public static function render(string $url, array $state, array $labels): void
    {
        global $mybb;

        AF_AGE_View::heading('overview', 'management_intro', $labels, 'installer_tab_management');
        $instance = $state['instance_id'];
        if ($instance === null) {
            AF_AGE_View::notice($labels['MANAGEMENT_DENIED']);
            return;
        }
        $limit = function_exists('ini_parse_quantity') ? ini_parse_quantity((string)ini_get('post_max_size')) : 0;
        $overflow = $_POST === [] && $limit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit;
        $installerPost = $mybb->request_method === 'post' && (isset($_POST['installer_action']) || $overflow);
        $update = $installerPost ? AF_AGE_InstallerAdmin::handle(true) : [];
        $action = $_POST['management_action'] ?? null;
        $changed = !$installerPost && $mybb->request_method === 'post' && is_string($action);
        $run = null;
        $code = $changed ? AF_AGE_EngineManagement::perform($instance, $action, $_POST) : null;
        if (!$installerPost && !$changed && isset($_POST['age_first_run']) && AF_AGE_Acl::allows('engine.diagnostics')) {
            require_once __DIR__.'/first_run_admin.php';
            $run = AF_AGE_FirstRunAdmin::handle();
        }
        if ($code !== null) {
            AF_AGE_View::notice($labels[$code] ?? $labels['MANAGEMENT_UNAVAILABLE']);
        }
        try {
            $snapshot = AF_AGE_EngineManagement::inspect($instance, $mybb->get_input('release_page', MyBB::INPUT_INT));
        } catch (Throwable) {
            AF_AGE_View::notice($labels['MANAGEMENT_UNAVAILABLE']);
            return;
        }
        $ready = $snapshot['ready']['status'] === 'READY';
        $effective = $ready && $snapshot['mode'] === 'PORTABLE' ? 'PORTABLE' : 'DISABLED';
        $active = $snapshot['active'];
        echo '<div data-installer-management><div class="af-age-grid af-age-management-cards">';
        AF_AGE_AdminUI::card($labels, 'installation', 'first_engine_version', $snapshot['active_version'] ?? '',
            isset($snapshot['ready']['release']) ? 'PASS' : 'NOT_VERIFIED');
        AF_AGE_AdminUI::card($labels, 'platform', 'effective_mode', $labels[$effective], $effective === 'PORTABLE' ? 'PASS' : 'DISABLED');
        AF_AGE_AdminUI::card($labels, 'security', 'guard_admission', '', $snapshot['admission']['guard']);
        AF_AGE_AdminUI::card($labels, 'filesystem', 'management_runtime', '', $snapshot['runtime'] ? 'PASS' : 'NOT_VERIFIED');
        AF_AGE_AdminUI::card($labels, 'filesystem', 'management_active', '',
            $active === null ? 'NOT_VERIFIED' : 'PASS');
        AF_AGE_AdminUI::card($labels, 'diagnostics', 'first_process', $labels[$snapshot['diagnostic']],
            $snapshot['diagnostic'] === 'MANAGEMENT_RUN_OK' ? 'PASS' : 'NOT_VERIFIED');
        echo '</div><div class="af-age-stack">';

        AF_AGE_InstallerAdmin::renderUpdate($url, $labels, $snapshot, $instance, $update);
        AF_AGE_AdminUI::panel($labels, 'management_modes', 'platform');
        AF_AGE_AdminUI::values($labels, [
            'management_addon' => self::t($labels, $state['age']),
            'selected_mode' => self::t($labels, $snapshot['mode']),
            'effective_mode' => self::t($labels, $effective),
            'management_portable_ready' => self::t($labels, $ready ? 'PASS' : ($snapshot['ready']['code'] ?? 'NOT_VERIFIED')),
            'SERVICE' => self::t($labels, 'management_service_future'),
        ]);
        echo '<p>'.self::t($labels, 'management_mode_explanation').'</p>';
        if ($snapshot['can_configure'] && AF_AGE_Acl::allows('engine.configure')) {
            echo '<div class="af-age-actions">';
            if ($ready && $effective !== 'PORTABLE') {
                self::form($url, $labels, $snapshot, 'portable', 'management_portable_action');
            }
            if ($snapshot['mode'] !== 'DISABLED' || $effective === 'PORTABLE') {
                self::form($url, $labels, $snapshot, 'disable', 'management_disable_action');
            }
            echo '</div>';
        }
        if ($snapshot['slot'] !== null && $snapshot['slot'] !== ['state' => 'IDLE']) {
            echo '<p class="af-age-alert">'.self::t($labels, 'UNKNOWN_DELIVERY_OUTCOME').'</p>';
        }
        echo '</section>';

        AF_AGE_AdminUI::panel($labels, 'management_releases', 'installation');
        if ($snapshot['inventory_error'] !== null) {
            echo '<p>'.self::t($labels, $snapshot['inventory_error']).'</p>';
            if ($snapshot['inventory_error'] === 'SECURITY_ADMISSION_DENIED' && AF_AGE_Acl::allows('engine.diagnostics')) {
                echo AF_AGE_AdminUI::link($url.'&do=security', $labels['workflow_open_security']);
            }
        } elseif ($snapshot['releases'] === []) {
            echo '<p>'.self::t($labels, 'ENGINE_NOT_INSTALLED').'</p>';
        }
        if ($snapshot['retained_count'] > 2) {
            echo '<p>'.self::t($labels, 'updater_retention').'</p>';
        }
        foreach ($snapshot['releases'] as $entry) {
            $title = $entry['active'] ? 'management_active' : 'management_inactive';
            echo '<details'.($entry['active'] ? ' open' : '').'><summary>'.self::t($labels, $title).' · '
                .AF_AGE_AdminUI::e($entry['version'] ?? ($entry['channel'] ?? $labels['UNKNOWN'])).'</summary>';
            AF_AGE_AdminUI::values($labels, [
                'first_release_id' => AF_AGE_AdminUI::e($entry['id']),
                'management_channel' => AF_AGE_AdminUI::e($entry['channel'] ?? $labels['UNKNOWN']),
                'management_files' => self::t($labels, $entry['files']),
                'first_release_trust' => self::t($labels, $entry['trust']),
            ]);
            if (!empty($entry['rollback']) && $active !== null && is_string($snapshot['active_version'])
                && AF_AGE_ReleaseManifest::compareVersions($entry['version'], $snapshot['active_version']) < 0
                && AF_AGE_Acl::allows('engine.rollback')) {
                AF_AGE_InstallerAdmin::rollbackForm($url, $labels, $instance, $active, $entry, $snapshot['active_version']);
            }
            if (!$entry['active'] && $entry['token'] !== null && AF_AGE_Acl::allows('engine.uninstall')) {
                self::form($url, $labels, $snapshot, 'delete_release', 'management_remove_release', $entry);
            }
            echo '</details>';
        }
        if ($snapshot['pages'] > 1) {
            echo '<div class="af-age-actions">';
            if ($snapshot['page'] > 0) {
                echo AF_AGE_AdminUI::link($url.'&release_page='.($snapshot['page'] - 1), $labels['management_previous']);
            }
            if ($snapshot['page'] + 1 < $snapshot['pages']) {
                echo AF_AGE_AdminUI::link($url.'&release_page='.($snapshot['page'] + 1), $labels['management_next']);
            }
            echo '</div>';
        }
        echo '<p>'.self::t($labels, 'management_inventory_limit').'</p></section>';

        if (($active !== null || $run !== null) && $snapshot['can_configure'] && AF_AGE_Acl::allows('engine.diagnostics')) {
            require_once __DIR__.'/first_run_admin.php';
            AF_AGE_FirstRunAdmin::render($url, $state, $labels, $run);
        }
        self::history($snapshot['history'], $instance, $labels);
        self::removal($url, $labels, $snapshot);
        echo '</div></div>';
    }

    private static function history(array $history, string $instance, array $labels): void
    {
        echo '<details><summary>'.self::t($labels, 'management_history').'</summary>';
        foreach (array_reverse($history) as $event) {
            if (($event['instance'] ?? null) !== $instance) {
                continue;
            }
            echo '<p>'.AF_AGE_AdminUI::e(gmdate('Y-m-d H:i:s', $event['time']).' UTC').' · '
                .self::t($labels, 'management_action_'.$event['action']).' · '.self::t($labels, $event['code'])
                .' · '.self::t($labels, 'management_actor').' '.(int)$event['actor'].'</p>';
            if (is_string($event['release'] ?? null)) {
                echo '<code>'.AF_AGE_AdminUI::e($event['release']).'</code>';
            }
        }
        echo '</details>';
    }

    private static function removal(string $url, array $labels, array $snapshot): void
    {
        AF_AGE_AdminUI::panel($labels, 'management_uninstall', 'security');
        echo '<p>'.self::t($labels, 'management_preserved').'</p>';
        if ($snapshot['journal'] !== null) {
            echo '<p class="af-age-alert">'.self::t($labels, 'MANAGEMENT_RECOVERY').'</p>';
            echo '<details><summary>'.self::t($labels, 'workflow_advanced').'</summary><code>'
                .AF_AGE_AdminUI::e($snapshot['journal']['phase'].' · '.$snapshot['journal']['id']
                    .' · '.($snapshot['journal']['error'] ?? 'MANAGEMENT_PENDING')).'</code></details>';
            if (AF_AGE_Acl::allows('engine.uninstall') && $snapshot['admission']['install']
                && in_array($snapshot['slot'], [null, ['state' => 'IDLE']], true)) {
                self::form($url, $labels, $snapshot, 'recover', 'management_resume');
            }
        } elseif (AF_AGE_Acl::allows('engine.uninstall')) {
            foreach ($snapshot['releases'] as $entry) {
                if ($entry['active'] && $entry['token'] !== null) {
                    self::form($url, $labels, $snapshot, 'uninstall', 'management_uninstall', $entry);
                    break;
                }
            }
        }
        if ($snapshot['active'] === null && $snapshot['can_configure']) {
            echo AF_AGE_AdminUI::link($url.'&do=installation', $labels['installer_tab_installation']);
        }
        echo '</section>';
    }

    private static function form(string $url, array $labels, array $snapshot, string $action, string $button,
        ?array $entry = null): void
    {
        global $mybb;

        echo '<form method="post" action="'.AF_AGE_AdminUI::e($url).'">';
        $fields = ['my_post_key' => $mybb->post_code, 'management_action' => $action,
            'management_revision' => $snapshot['revision']];
        if ($entry !== null) {
            $fields += ['management_release' => $entry['id'], 'management_target' => $entry['token']];
        }
        if ($action === 'recover') {
            $fields['management_operation'] = $snapshot['journal']['id'];
        }
        foreach ($fields as $key => $value) {
            echo '<input type="hidden" name="'.$key.'" value="'.AF_AGE_AdminUI::e($value).'">';
        }
        $confirm = $entry !== null || $action === 'recover';
        if ($confirm) {
            echo '<label><input type="checkbox" name="management_confirm" value="1" required> '
                .self::t($labels, 'management_confirm').'</label> ';
        }
        echo '<button class="af-age-button'.($confirm ? ' af-age-danger' : '').'" type="submit">'
            .self::t($labels, $button).'</button></form>';
    }

    private static function t(array $labels, string $key): string
    {
        return AF_AGE_AdminUI::t($labels, isset($labels[$key]) ? $key : 'MANAGEMENT_UNAVAILABLE');
    }
}
