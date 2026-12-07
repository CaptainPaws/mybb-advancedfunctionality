<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/admin_ui.php';
require_once __DIR__.'/first_run_summary.php';

final class AF_AGE_View
{
    private static function escape(string $value): string
    {
        return htmlspecialchars_uni($value);
    }

    private static function label(array $labels, string $key): string
    {
        return self::escape($labels[$key] ?? $key);
    }

    public static function notice(string $message): void
    {
        echo '<p class="error af-age-alert" role="alert">'.self::escape($message).'</p>';
    }

    public static function open(array $labels): void
    {
        global $mybb;

        $asset = rtrim((string)$mybb->settings['bburl'], '/').'/inc/plugins/advancedfunctionality/addons/advancedgameengine/assets/';
        echo '<link rel="stylesheet" href="'.self::escape($asset.'age-admin.css?v=3').'">'
            .'<script defer src="'.self::escape($asset.'age-admin.js?v=3').'"></script>'
            .'<div class="af-age-root" data-copied="'.self::label($labels, 'ui_copied')
            .'" data-copy-manually="'.self::label($labels, 'ui_copy_manually').'">';
    }

    public static function close(): void
    {
        echo '<div aria-live="polite" class="af-age-copy-feedback"></div></div>';
    }

    public static function navigation(string $base, string $active, string $version, array $labels): void
    {
        echo '<nav class="af-age-tabs" aria-label="'.self::label($labels, 'ui_navigation').'">';
        foreach (['overview', 'diagnostics', 'security', 'installation'] as $tab) {
            if (in_array($tab, ['diagnostics', 'security'], true) && !AF_AGE_Acl::allows('engine.diagnostics')) {
                continue;
            }
            echo '<a'.($active === $tab ? ' aria-current="page"' : '').' href="'
                .self::escape($base.($tab === 'overview' ? '' : '&do='.$tab)).'">'
                .AF_AGE_AdminUI::icon($tab).self::label($labels, $tab).'</a>';
        }
        echo '<span class="af-age-brand"><strong>AdvancedGameEngine</strong><code>'.self::escape($version).'</code>'
            .AF_AGE_AdminUI::badge($labels, 'ENABLED').'</span></nav>';
    }

    public static function heading(string $tab, string $subtitle, array $labels): void
    {
        echo '<header class="af-age-pagehead"><span class="af-age-iconbox">'.AF_AGE_AdminUI::icon($tab).'</span><div><h2>'
            .self::label($labels, $tab).'</h2><p>'.self::label($labels, $subtitle).'</p></div></header>';
    }

    public static function overview(string $version, array $state, array $checks, array $labels): void
    {
        self::heading('overview', 'workflow_overview_note', $labels);
        $workflow = $state['workflow'];
        $candidate = $workflow['candidate'];
        $maintenance = AF_AGE_Maintenance::summary($state['instance_id']);
        $last = $maintenance['record']['last_run'] ?? null;
        $cli = AF_AGE_MaintenanceView::cliStatus($maintenance);
        $reason = $workflow['admission']['reason'];
        $security = 'index.php?module=advancedfunctionality&af_view=advancedgameengine&do=security';
        $canDiagnose = AF_AGE_Acl::allows('engine.diagnostics');
        $action = $canDiagnose ? AF_AGE_AdminUI::link($security, $labels['workflow_open_security']) : '';
        echo '<div class="af-age-grid">';
        $engine = $labels[$state['rust']];
        $firstRun = AF_AGE_FirstRunSummary::read($state['instance_id']);
        if ($firstRun !== null && isset($firstRun['release']['engine_version'])) {
            $engine .= ' · '.$labels['ui_last_observed'].' '.$firstRun['release']['engine_version'];
        }
        AF_AGE_AdminUI::card($labels, 'installation', 'rust_status', $engine, $state['rust'], $labels[$state['mode']['effective']]);
        AF_AGE_AdminUI::card($labels, 'security', 'security', $labels[$state['guard']], $state['guard'],
            $labels['guard_'.$reason] ?? $labels[$reason] ?? $labels['workflow_desc_'.$workflow['step']], $action);
        AF_AGE_AdminUI::card($labels, 'filesystem', 'ui_placement', $labels[$candidate['profile'] ?? 'UNKNOWN'],
            empty($candidate['prepared']) ? 'PENDING' : 'VERIFIED', $labels['workflow_desc_'.$workflow['step']]);
        $maintenanceInfo = $labels['cron_'.$cli].($last ? ' · '.gmdate('Y-m-d H:i', $last).' UTC' : '');
        $notice = $maintenance['record']['notice'] ?? '';
        if (isset($labels['maintenance_notice_'.$notice])) {
            $maintenanceInfo .= ' · '.$labels['maintenance_notice_'.$notice];
        }
        AF_AGE_AdminUI::card($labels, 'maintenance', 'maintenance_heading', $labels['maintenance_'.$maintenance['status']],
            $maintenance['status'], $maintenanceInfo);
        echo '</div>';
        AF_AGE_AdminUI::panel($labels, 'ui_preparation', 'installation');
        AF_AGE_AdminUI::stepper($workflow, $labels, true);
        echo '<div class="af-age-actions"><p>'.self::label($labels, 'workflow_desc_'.$workflow['step']).'</p>';
        if ($canDiagnose) {
            echo $workflow['step'] === 'verified'
                ? AF_AGE_AdminUI::link('index.php?module=advancedfunctionality&af_view=advancedgameengine&do=installation', $labels['installation'], true)
                : AF_AGE_AdminUI::link($security, $labels['workflow_open_security'], true);
        }
        echo '</div></section><details><summary>'.self::label($labels, 'workflow_advanced').'</summary>';
        $details = [
            'age_version' => self::escape($version),
            'instance_id' => $state['instance_id'] === null ? self::label($labels, 'UNKNOWN') : AF_AGE_AdminUI::path($state['instance_id'], $labels),
            'af_status' => self::label($labels, $state['af']),
            'age_status' => self::label($labels, $state['age']),
            'selected_mode' => self::label($labels, $state['mode']['selected']),
            'game_operations' => self::label($labels, $state['operations']),
            'runtime_status' => self::label($labels, $state['runtime']),
            'TARGET_PROFILE' => '<code>linux-x86_64-gnu</code>',
            'RUNTIME_ROOT' => isset($candidate['path']) ? AF_AGE_AdminUI::path($candidate['path'], $labels) : self::label($labels, 'UNKNOWN'),
        ];
        foreach ($state['modes'] as $mode => $availability) {
            $details['mode_'.$mode] = self::label($labels, $availability);
        }
        AF_AGE_AdminUI::values($labels, $details);
        if ($checks['runtime_root']['kind'] === 'UNSAFE') {
            self::notice($labels['detail_path_unsafe'].' '.$labels['recommend_check_paths']);
        }
        echo '</details>';
    }

    public static function installation(array $state, array $labels): void
    {
        self::heading('installation', 'ui_installation_intro', $labels);
        $workflow = $state['workflow'];
        $release = AF_AGE_FirstRunSummary::read($state['instance_id']);
        $version = $release['release']['engine_version'] ?? null;
        $profile = $workflow['candidate']['profile'] ?? 'UNKNOWN';
        echo '<div class="af-age-grid">';
        AF_AGE_AdminUI::card($labels, 'installation', 'first_engine_version', $version ?? $labels[$state['rust']],
            $state['rust'], $version === null ? '' : $labels['ui_last_observed']);
        AF_AGE_AdminUI::card($labels, 'platform', 'ui_preparation', $labels['workflow_title_'.$workflow['step']],
            $workflow['step'] === 'verified' ? 'PASS' : 'PENDING');
        AF_AGE_AdminUI::card($labels, 'security', 'security', $labels[$state['guard']], $state['guard']);
        AF_AGE_AdminUI::card($labels, 'filesystem', 'ui_placement_profile', $labels[$profile],
            empty($workflow['candidate']['prepared']) ? 'PENDING' : 'VERIFIED');
        echo '</div>';

        AF_AGE_AdminUI::panel($labels, 'ui_preparation', 'installation');
        AF_AGE_AdminUI::stepper($state['workflow'], $labels, true);
        echo '<div class="af-age-actions"><p>'.self::label($labels, $state['guard'] === 'VERIFIED'
            ? 'workflow_installer_future' : 'workflow_installer_pending').'</p>';
        if ($state['guard'] !== 'VERIFIED' && AF_AGE_Acl::allows('engine.diagnostics')) {
            echo AF_AGE_AdminUI::link('index.php?module=advancedfunctionality&af_view=advancedgameengine&do=security',
                $labels['workflow_open_security'], true);
        }
        echo '</div></section>';
    }

    public static function placement(array $workflow, array $labels): void
    {
        $candidate = $workflow['candidate'];
        $owner = $candidate['owner'] ?? [];
        $binding = $workflow['record']['prepared']['identity'] ?? [];
        AF_AGE_AdminUI::panel($labels, 'ui_placement', 'filesystem');
        AF_AGE_AdminUI::values($labels, [
            'ui_placement_profile' => self::label($labels, $candidate['profile'] ?? 'UNKNOWN'),
            'effective_mode' => self::label($labels, AF_AGE_Configuration::mode()['effective']),
            'RUNTIME_ROOT' => isset($candidate['path']) ? AF_AGE_AdminUI::path($candidate['path'], $labels) : self::label($labels, 'UNKNOWN'),
            'workflow_mode_bits' => isset($binding['mode']) && !empty($candidate['prepared']) ? '<code>'.decoct($binding['mode'] & 07777).'</code>' : self::label($labels, 'UNKNOWN'),
            'ui_owner' => isset($owner['uid'], $owner['gid']) ? self::escape(sprintf('UID %d / GID %d', $owner['uid'], $owner['gid'])) : self::label($labels, 'UNKNOWN'),
            'AF_DISK_FREE' => isset($candidate['free']) ? self::escape(number_format((float)$candidate['free'], 0, '.', ' ')).' '.self::label($labels, 'ui_bytes') : self::label($labels, 'UNKNOWN'),
        ]);
        echo '</section>';
    }

    public static function guardCard(array $workflow, array $labels): void
    {
        $reason = $workflow['admission']['reason'];
        $proof = match ($workflow['candidate']['profile'] ?? null) {
            AF_AGE_RuntimePaths::PRIVATE_RUNTIME => $workflow['record']['protection']['expires'] ?? null,
            AF_AGE_RuntimePaths::EMBEDDED_RUNTIME => $workflow['guard']['record']['evidence_until'] ?? null,
            default => null,
        };
        AF_AGE_AdminUI::panel($labels, 'ui_guard', 'security');
        AF_AGE_AdminUI::values($labels, [
            'guard_admission' => AF_AGE_AdminUI::badge($labels, $workflow['admission']['status']),
            'ui_placement_profile' => self::label($labels, $workflow['candidate']['profile'] ?? 'UNKNOWN'),
            'workflow_external_until' => $proof ? self::escape(gmdate('Y-m-d H:i', $proof).' UTC')
                : self::label($labels, ($workflow['admission']['evidence_source'] ?? null) === AF_AGE_AdmissionPolicy::PERSISTENT_SOURCE
                    ? 'persistent_until_event' : 'empty_value'),
            'effective_mode' => self::label($labels, AF_AGE_Configuration::mode()['effective']),
        ]);
        echo '<p>'.self::escape($labels['guard_'.$reason] ?? $labels[$reason] ?? $labels['workflow_desc_'.$workflow['step']]).'</p></section>';
    }

    public static function diagnosticDashboard(array $state, array $groups, string $url, array $labels): void
    {
        self::heading('diagnostics', 'diagnostics_intro', $labels);
        $rows = array_column(array_merge(...array_values($groups)), null, 'code');
        $platform = $rows['PLATFORM'];
        $crypto = $rows['ED25519_OPERATION'];
        $process = $rows['FN_PROC_OPEN'];
        $filesystem = $rows['RUNTIME_ROOT'];
        $guard = $rows['ENGINE_ADMISSION'];
        echo '<div class="af-age-grid af-age-grid-six">';
        AF_AGE_AdminUI::card($labels, 'platform', 'ui_platform', (string)$platform['value'], $platform['status'], $labels['detail_abi']);
        AF_AGE_AdminUI::card($labels, 'php', 'ui_php', $rows['PHP_VERSION']['value'].' ('.$rows['PHP_SAPI']['value'].')', $rows['PHP_VERSION']['status'],
            $labels['detail_'.$rows['PHP_VERSION']['detail']]);
        AF_AGE_AdminUI::card($labels, 'security', 'ui_crypto', 'Ed25519', $crypto['status'],
            $labels['detail_'.$crypto['detail']]);
        AF_AGE_AdminUI::card($labels, 'filesystem', 'group_filesystem', $labels[$filesystem['status']], $filesystem['status'], $labels['detail_writable']);
        AF_AGE_AdminUI::card($labels, 'process', 'group_process', $labels[$process['status']], $process['status'] === 'PASS' ? 'NOT_VERIFIED' : $process['status'], $labels['detail_process']);
        AF_AGE_AdminUI::card($labels, 'security', 'security', $labels[$state['guard']], $guard['status'], $labels['detail_'.$guard['detail']]);
        echo '</div><div class="af-age-columns">';
        self::guardCard($state['workflow'], $labels);
        self::placement($state['workflow'], $labels);
        echo '</div><div class="af-age-columns">';
        AF_AGE_AdminUI::panel($labels, 'ui_environment_checks', 'diagnostics');
        self::diagnostics(['platform' => $groups['platform']], $labels, true);
        echo '</section>';
        AF_AGE_MaintenanceView::render($state['instance_id'], $labels);
        echo '</div><div class="af-age-actions">'.AF_AGE_AdminUI::link($url.'&do=security', $labels['workflow_open_security'], true)
            .AF_AGE_AdminUI::link($url.'&do=diagnostics', $labels['ui_refresh']).'</div>';
    }

    public static function diagnosticBlockers(array $groups, array $labels): void
    {
        $shown = ['PLATFORM', 'INSTANCE_ID', 'OWNER_MODEL', 'PHP_EUID', 'AF_ROOT', 'HTTP_GUARD'];
        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                if ($row['status'] === 'BLOCKED' && in_array($row['code'], $shown, true)) {
                    echo '<p>'.self::label($labels, $row['code']).' · '.self::label($labels, 'detail_'.$row['detail'])
                        .($row['recommendation'] === null ? '' : ' '.self::label($labels, 'recommend_'.$row['recommendation'])).'</p>';
                }
            }
        }
    }

    public static function diagnostics(array $groups, array $labels, bool $inline = false): void
    {
        foreach ($groups as $group => $rows) {
            $blocked = in_array('BLOCKED', array_column($rows, 'status'), true);
            if (!$inline) {
                echo '<details><summary>'.self::label($labels, 'group_'.$group)
                    .($blocked ? ' · '.self::label($labels, 'BLOCKED') : '').'</summary>';
            }
            echo '<div class="af-age-table-wrap af-age-diagnostic-table">';
            $table = new Table;
            foreach (['check', 'value', 'status', 'explanation'] as $column) {
                $table->construct_header(self::label($labels, $column));
            }
            foreach ($rows as $row) {
                $code = $row['code'];
                $name = str_starts_with($code, 'FN_') ? 'function_check' : (str_starts_with($code, 'EXT_') ? 'extension_check' : $code);
                $table->construct_cell(self::label($labels, $name).'<br><code>'.self::escape($code).'</code>');
                $value = $row['value'];
                $table->construct_cell(match (true) {
                    $value === null => self::label($labels, 'empty_value'),
                    is_bool($value) => self::label($labels, $value ? 'yes' : 'no'),
                    default => self::escape((string)$value),
                });
                $badge = $code === 'ED25519_OPERATION' && in_array($row['status'], ['BLOCKED', 'ERROR'], true)
                    ? $row['detail'] : null;
                $table->construct_cell(AF_AGE_AdminUI::badge($labels, $row['status'], $badge));
                $detail = self::label($labels, str_starts_with($code, 'EXT_') && $row['status'] === 'WARNING'
                    ? 'env_unloaded' : 'detail_'.$row['detail']);
                if (in_array($row['status'], ['WARNING', 'BLOCKED', 'ERROR'], true)) {
                    $component = AF_AGE_EnvironmentRequirements::component($code);
                    if ($component !== null) {
                        $detail .= ' <a href="#age-env-'.$component.'">'.self::label($labels, 'env_fix').'</a>';
                    }
                }
                if ($row['recommendation'] !== null) {
                    $detail .= '<br><strong>'.self::label($labels, 'recommend_'.$row['recommendation']).'</strong>';
                }
                $table->construct_cell($detail);
                $table->construct_row();
            }
            $table->output($inline ? '' : self::label($labels, 'group_'.$group));
            echo $inline ? '</div>' : '</div></details>';
        }
    }
}
