<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/protection_admin.php';
require_once __DIR__.'/workflow_admin.php';
require_once __DIR__.'/maintenance_view.php';

final class AF_AGE_GuardAdmin
{
    private const ACTIONS = ['start', 'probe', 'finish', 'cleanup', 'invalidate', 'exposure'];

    public static function render(string $url, ?string $instance, array $labels): void
    {
        global $mybb;

        require_once __DIR__.'/trust_refresh_admin.php';
        $error = null;
        $actor = (int)($mybb->user['uid'] ?? 0);
        $run = ['left' => 0, 'previous' => null];
        if ($mybb->request_method === 'post' && isset($_POST['trust_refresh'])) {
            AF_AGE_TrustRefreshAdmin::handle($labels);
        } elseif ($mybb->request_method === 'post' && isset($_POST['cron_configure'])) {
            AF_AGE_MaintenanceView::configureCron($instance, $labels);
        } elseif ($mybb->request_method === 'post' && isset($_POST['maintenance_register'])) {
            AF_AGE_MaintenanceView::register($labels);
        } elseif ($mybb->request_method === 'post' && isset($_POST['workflow_action'])) {
            $run = AF_AGE_WorkflowAdmin::handle($instance, $actor, $labels);
        } elseif ($mybb->request_method === 'post' && isset($_POST['protection_action'])) {
            AF_AGE_ProtectionAdmin::handle($instance, $labels);
        } elseif ($mybb->request_method === 'post') {
            $action = $_POST['guard_action'] ?? null;
            $revision = $_POST['guard_revision'] ?? null;
            $csrf = $_POST['my_post_key'] ?? null;
            if (!AF_AGE_Acl::allows('engine.configure') || !in_array($action, self::ACTIONS, true)
                || !is_string($revision) || preg_match('/\A(?:new|[0-9a-f]{32})\z/D', $revision) !== 1 || !is_string($csrf) || !verify_post_check($csrf, true)) {
                AF_AGE_View::notice($labels['guard_request_denied']);
                return;
            }
            $input = [];
            foreach (['profile', 'source', 'reference', 'persistence', 'coverage', 'apache_rule', 'nginx_rule', 'routes', 'observations'] as $key) {
                $input[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            }
            foreach (AF_AGE_SecurityGuard::ROLES as $role) {
                $input['inventory'][$role] = is_string($_POST['role_'.$role] ?? null) ? $_POST['role_'.$role] : '';
            }
            try {
                AF_AGE_SecurityGuard::change($action, $revision, $instance, (int)$mybb->user['uid'], $input);
            } catch (Throwable $failure) {
                $code = $failure instanceof RuntimeException ? $failure->getMessage() : '';
                $error = $labels['guard_'.$code] ?? $labels[$code] ?? $labels['guard_OPERATION_FAILED'];
            }
        }

        if ($error !== null) {
            AF_AGE_View::notice($error);
        }
        $state = AF_AGE_GuardWorkflow::inspect($instance, $actor);
        AF_AGE_View::heading('security', 'ui_security_intro', $labels);
        $candidate = $state['candidate'];
        $status = $state['admission']['status'];
        $prepared = !empty($candidate['prepared']);
        $write = AF_AGE_RuntimeProtection::probeValid($state['record']['results'][$candidate['profile'] ?? ''] ?? [], $candidate);
        echo '<div class="af-age-grid af-age-security-cards">';
        AF_AGE_AdminUI::card($labels, 'filesystem', 'ui_placement', $labels[$candidate['profile'] ?? 'UNKNOWN'],
            $prepared ? 'VERIFIED' : 'PENDING', '', '', false);
        AF_AGE_AdminUI::card($labels, 'installation', 'ui_file_protection', $labels[$prepared ? 'workflow_done' : 'workflow_waiting'],
            $prepared ? 'PASS' : 'PENDING', $write ? $labels['ui_write_complete'] : '', '', false);
        $inventory = AF_AGE_SecurityEvidence::inventory($state);
        $http = ($state['admission']['reason'] ?? null) === 'HTTP_EXPOSURE'
            ? 'BLOCKED' : ($prepared ? ($inventory['http']['status'] ?? $inventory['external']['status']) : 'NOT_VERIFIED');
        AF_AGE_AdminUI::card($labels, 'security', 'ui_http', '', $http);
        AF_AGE_AdminUI::card($labels, 'security', 'guard_admission', '', $status);
        echo '</div><div class="af-age-columns af-age-security-columns"><div class="af-age-stack">';
        AF_AGE_WorkflowAdmin::render($url, $state, $labels, $run);
        AF_AGE_ProtectionAdmin::render($url, $state, $labels);
        $embedded = ($state['candidate']['profile'] ?? null) === AF_AGE_RuntimePaths::EMBEDDED_RUNTIME;
        echo '<details id="afe-guard-advanced"'.($state['step'] === 'routes' ? ' open' : '').'><summary>'
            .self::text($labels, 'workflow_advanced').'</summary>';
        AF_AGE_ProtectionAdmin::technical($url, $state, $labels);
        if ($embedded) {
            self::embedded($url, $state['guard'], $state['admission'], $instance, $labels, $state['step']);
        }
        echo '</details></div><aside class="af-age-stack">';
        AF_AGE_View::guardCard($state, $labels);
        AF_AGE_View::placement($state, $labels);
        AF_AGE_AdminUI::panel($labels, 'ui_keys_releases', 'installation');
        require_once __DIR__.'/release_trust.php';
        echo '<p>'.self::text($labels, AF_AGE_ReleaseTrust::backendStatus()).'</p>';
        $observed = AF_AGE_FirstRunSummary::read($instance);
        if ($observed !== null) {
            AF_AGE_AdminUI::values($labels, ['ui_last_observed' => self::escape($observed['release']['engine_version'])]);
        }
        echo '</section>';
        AF_AGE_TrustRefreshAdmin::render($url, $labels);
        AF_AGE_MaintenanceView::render($instance, $labels, $url);
        $record = $state['record'] ?? [];
        $verified = match ($candidate['profile'] ?? null) {
            AF_AGE_RuntimePaths::PRIVATE_RUNTIME => $record['protection']['verified'] ?? null,
            AF_AGE_RuntimePaths::EMBEDDED_RUNTIME => $state['guard']['record']['verified'] ?? null,
            default => null,
        };
        $events = array_filter([
            'workflow_stage_protection' => $verified,
            'workflow_stage_write' => $record['results'][$candidate['profile'] ?? '']['checked'] ?? null,
        ], 'is_int');
        if ($events !== []) {
            arsort($events);
            AF_AGE_AdminUI::panel($labels, 'ui_recent_checks', 'diagnostics');
            $dates = array_map(static fn (int $time): string => AF_AGE_AdminUI::e(gmdate('Y-m-d H:i', $time).' UTC'), $events);
            AF_AGE_AdminUI::values($labels, $dates);
            echo '</section>';
        }
        echo '</aside></div>';
    }

    private static function embedded(string $url, array $current, array $admission, ?string $instance, array $labels, string $step): void
    {
        $record = $current['record'];
        $primary = null;
        try {
            $primary = AF_AGE_SecurityGuard::primary();
        } catch (RuntimeException) {
            // Display unknown primary without attempting discovery over the network.
        }

        echo '<h2>'.self::text($labels, 'security').'</h2><p>'.self::text($labels, 'placement_guard_scope').'</p>';
        $table = new Table;
        foreach ([
            ['status', self::statusLabel($labels, $current['status'])],
            ['explanation', self::text($labels, 'guard_'.$current['reason'])],
            ['RUNTIME_ROOT', self::escape(AF_AGE_RuntimePaths::embedded().'/')],
            ['guard_primary', self::escape($primary ?? '')],
            ['guard_runtime_url', self::escape($primary !== null ? $primary.AF_AGE_RuntimePaths::EMBEDDED_URL : '')],
            ['guard_profile', self::statusLabel($labels, $record['evidence']['profile'] ?? 'UNKNOWN')],
            ['guard_admission', self::statusLabel($labels, $admission['status'] === 'VERIFIED' ? 'PASS' : 'BLOCKED')
                .' · '.self::statusLabel($labels, $admission['reason'])],
            ['guard_verified_at', !empty($record['verified']) ? gmdate('Y-m-d H:i:s', $record['verified']).' UTC' : '—'],
            ['guard_expires_at', !empty($record['expires']) ? gmdate('Y-m-d H:i:s', $record['expires']).' UTC' : '—'],
            ['workflow_external_until', !empty($record['evidence_until']) ? gmdate('Y-m-d H:i:s', $record['evidence_until']).' UTC' : '—'],
            ['guard_cleanup_state', self::statusLabel($labels, $record['cleanup'] ?? 'NOT_APPLICABLE')],
        ] as [$label, $value]) {
            $table->construct_cell(self::text($labels, $label));
            $table->construct_cell($value);
            $table->construct_row();
        }
        $table->output(self::text($labels, 'security'));
        if (isset($record['cleanup_error'])) {
            AF_AGE_View::notice($labels['guard_CLEANUP_REQUIRED']);
        }

        echo '<details><summary>'.self::text($labels, 'guard_instructions').'</summary><ul>';
        foreach (['apache', 'nginx', 'combined', 'shared', 'panel', 'subdir'] as $example) {
            echo '<li>'.self::text($labels, 'guard_instruction_'.$example).'</li>';
        }
        echo '</ul></details>';

        if (!empty($record['evidence'])) {
            self::routeTable($record, $labels);
        }
        if (!AF_AGE_Acl::allows('engine.configure')) {
            return;
        }
        $revision = $record['revision'] ?? 'new';
        if ($current['status'] === 'INCOMPLETE') {
            self::form($url, $revision);
            echo '<p>'.self::text($labels, 'guard_observation_help').'</p>';
            self::textarea('observations', self::text($labels, 'guard_observations'), 2500);
            self::buttons($labels, ['finish', 'exposure', 'cleanup']);
        } elseif (($record['cleanup'] ?? '') === 'PENDING') {
            self::form($url, $revision);
            self::buttons($labels, ['cleanup', 'exposure']);
        } else {
            if ($record !== null) {
                self::form($url, $revision);
                self::buttons($labels, $record['status'] === 'VERIFIED' ? ['invalidate', 'exposure'] : ['exposure']);
            }
            if ($primary !== null && $instance !== null && in_array($step, ['routes', 'hosting'], true)) {
                self::configuration($url, $revision, $primary, $labels, $record['evidence']['routes'] ?? []);
            }
        }
    }

    private static function routeTable(array $record, array $labels): void
    {
        $table = new Table;
        foreach (['guard_route', 'guard_targets', 'guard_results'] as $label) {
            $table->construct_header(self::text($labels, $label));
        }
        foreach ($record['evidence']['routes'] as $index => $route) {
            $targets = [];
            if ($record['cleanup'] === 'PENDING') {
                foreach (AF_AGE_GuardProbes::targets($route, $record['id']) as $key => $url) {
                    $targets[] = self::escape($key.' · '.$url);
                }
                $targets[] = self::text($labels, 'guard_control_expected').' <code>'
                    .self::escape(trim(AF_AGE_GuardMarkers::bytes($record['id'], 'control'))).'</code>';
            } else {
                $targets[] = self::escape($route['control']);
                $targets[] = self::escape($route['protected']);
            }
            $result = $record['results'][$index] ?? [];
            $checks = [];
            foreach ($result['checks'] ?? [] as $key => $check) {
                $checks[] = is_array($check)
                    ? self::escape($key.' · '.$check['http'].' · ').self::statusLabel($labels, $check['status'])
                    : self::statusLabel($labels, $check);
            }
            if (isset($result['redirect'])) {
                $checks[] = self::text($labels, 'guard_redirect_to').' '.($result['redirect'] + 1);
            }
            if (isset($result['reference'])) {
                $checks[] = self::escape($result['reference']);
            }
            $table->construct_cell(($index + 1).' · '.self::statusLabel($labels, $route['layer'])
                .' · '.self::statusLabel($labels, $route['role']).' · '.self::statusLabel($labels, $result['source'] ?? $route['method']));
            $table->construct_cell(implode('<br>', $targets));
            $table->construct_cell(implode('<br>', $checks));
            $table->construct_row();
        }
        $table->output(self::text($labels, 'guard_routes'));
        echo '<p>'.self::text($labels, 'guard_source').' · '.self::statusLabel($labels, $record['evidence']['source'])
            .' · '.self::escape($record['evidence']['reference']).'</p>';
    }

    private static function configuration(string $url, string $revision, string $primary, array $labels, array $previous): void
    {
        echo '<h3>'.self::text($labels, 'guard_configuration').'</h3><p>'.self::text($labels, 'guard_route_help').'</p>';
        self::form($url, $revision);
        self::select('profile', $labels, ['unknown', 'apache', 'nginx', 'combined']);
        self::select('source', $labels, ['unknown', 'configuration', 'hoster']);
        self::select('apache_rule', $labels, ['', 'directory', 'htaccess']);
        self::select('nginx_rule', $labels, ['', 'exact_prefix']);
        self::select('persistence', $labels, ['unknown', 'persistent', 'reattest']);
        foreach (AF_AGE_SecurityGuard::ROLES as $role) {
            self::select('role_'.$role, $labels, ['unknown', 'present', 'absent']);
        }
        echo '<p><label>'.self::text($labels, 'guard_reference').' <input type="text" name="reference" maxlength="80" required></label></p>';
        $other = str_starts_with($primary, 'https://') ? 'http://'.substr($primary, 8) : 'https://'.substr($primary, 7);
        $routes = "|primary|".$primary.'|'.$primary.AF_AGE_RuntimePaths::EMBEDDED_URL."|manual\n"
            ."|primary|".$other.'|'.$other.AF_AGE_RuntimePaths::EMBEDDED_URL.'|manual';
        if ($previous) {
            $routes = implode("\n", array_map(static fn ($route) => implode('|', [
                $route['layer'], $route['role'], $route['control'], $route['protected'], $route['method'],
            ]), $previous));
        }
        self::textarea('routes', self::text($labels, 'guard_routes'), 4800, $routes);
        echo '<p><label><input type="checkbox" name="coverage" value="1" required> '.self::text($labels, 'guard_coverage').'</label></p>';
        self::buttons($labels, ['start']);
    }

    private static function form(string $url, string $revision): void
    {
        global $mybb;
        echo '<form action="'.self::escape($url).'" method="post"><input type="hidden" name="my_post_key" value="'
            .self::escape($mybb->post_code).'"><input type="hidden" name="guard_revision" value="'.self::escape($revision).'">';
    }

    private static function select(string $name, array $labels, array $options): void
    {
        echo '<p><label>'.self::text($labels, 'guard_'.$name).' <select name="'.self::escape($name).'">';
        foreach ($options as $option) {
            echo '<option value="'.self::escape($option).'">'.self::statusLabel($labels, $option === '' ? 'NOT_APPLICABLE' : $option).'</option>';
        }
        echo '</select></label></p>';
    }

    private static function textarea(string $name, string $label, int $limit, string $value = ''): void
    {
        echo '<p><label>'.$label.'<br><textarea name="'.self::escape($name).'" rows="5" cols="95" maxlength="'.$limit.'">'
            .self::escape($value).'</textarea></label></p>';
    }

    private static function buttons(array $labels, array $actions): void
    {
        echo '<p>';
        foreach ($actions as $action) {
            echo '<button type="submit" class="button" name="guard_action" value="'.self::escape($action).'">'
                .self::text($labels, 'guard_button_'.$action).'</button> ';
        }
        echo '</p></form>';
    }

    private static function statusLabel(array $labels, string $value): string
    {
        $key = match ($value) {
            'primary', 'configuration' => 'guard_'.$value.'_code',
            default => 'guard_'.$value,
        };
        return self::escape($labels[$key] ?? $labels[$value] ?? $value);
    }

    private static function text(array $labels, string $key): string
    {
        return self::escape($labels[$key]);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
