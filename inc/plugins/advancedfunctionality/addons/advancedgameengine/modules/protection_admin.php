<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_ProtectionAdmin
{
    public static function handle(?string $instance, array $labels): void
    {
        global $mybb;

        $input = [];
        foreach (['action', 'revision', 'profile', 'fingerprint', 'source', 'reference', 'worker', 'separation', 'apache', 'layers', 'change_control', 'remediated'] as $key) {
            $value = $_POST['protection_'.$key] ?? null;
            $input[$key] = is_string($value) ? $value : '';
        }
        $csrf = $_POST['my_post_key'] ?? null;
        if ($mybb->request_method !== 'post' || $instance === null || !AF_AGE_Acl::allows('engine.configure')
            || !is_string($csrf) || !verify_post_check($csrf, true)
            || !in_array($input['action'], ['prepare', 'private_evidence', 'apache_rule', 'release', 'recover', 'revoke', 'exposure'], true)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return;
        }
        foreach (AF_AGE_RuntimeProtection::SCOPES as $scope) {
            $input['scope'][$scope] = $_POST['protection_scope_'.$scope] ?? null;
        }
        try {
            AF_AGE_RuntimeProtection::change($instance, (int)$mybb->user['uid'], $input);
        } catch (Throwable $error) {
            $code = $error instanceof RuntimeException ? $error->getMessage() : '';
            AF_AGE_View::notice($labels[$code] ?? $labels['guard_'.$code] ?? $labels['PLACEMENT_OPERATION_FAILED']);
        }
    }

    public static function render(string $url, array $state, array $labels): void
    {
        $record = $state['record'] ?? [];
        $current = $state['candidate'];
        if (empty($current['prepared'])) {
            $pending = $record['protection_journal'] ?? [];
            if (is_string($pending['path'] ?? null)) {
                echo '<p><code>'.htmlspecialchars_uni($pending['path']).'</code></p>';
            }
            return;
        }

        $private = $current['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME;
        $change = AF_AGE_Acl::allows('engine.configure') && empty($record['journal'])
            && empty($record['protection_journal']) && ($state['guard']['record']['cleanup'] ?? null) !== 'PENDING';
        if ($private && $change && in_array($state['step'], ['private_evidence', 'verified'], true)) {
            echo '<details><summary>'.self::label($labels, $state['step'] === 'verified'
                ? 'admission_replace' : 'maintenance_private_form').'</summary>';
            self::form($url, 'private_evidence', $record, $current, $labels);
            echo '<p>'.self::label($labels, 'workflow_evidence_help').'</p>';
            self::evidence($labels);
            echo '<p><label>'.self::label($labels, 'admission_layers').'<select name="protection_layers" required>'
                .'<option value="">'.self::label($labels, 'UNKNOWN').'</option>';
            foreach (AF_AGE_AdmissionPolicy::LAYERS as $layer) {
                echo '<option value="'.$layer.'">'.self::label($labels, 'admission_layer_'.$layer).'</option>';
            }
            echo '</select></label></p>';
            foreach (AF_AGE_RuntimeProtection::SCOPES as $scope) {
                echo '<p><label><input type="checkbox" value="absent" required name="protection_scope_'.$scope.'"> '
                    .self::label($labels, 'protection_scope_'.$scope).'</label></p>';
            }
            echo '<p><label><input type="checkbox" name="protection_change_control" value="confirmed" required> '
                .self::label($labels, 'admission_change_control').'</label></p>';
            if (!empty($record['private_exposure'])) {
                echo '<p><label><input type="checkbox" name="protection_remediated" value="confirmed" required> '
                    .self::label($labels, 'admission_remediated').'</label></p>';
            }
            self::end('private_evidence', $labels);
            echo '</details>';
        }
    }

    public static function technical(string $url, array $state, array $labels): void
    {
        $record = $state['record'] ?? [];
        $current = $state['candidate'];
        if (empty($current['prepared'])) {
            return;
        }
        $private = $current['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME;
        $change = AF_AGE_Acl::allows('engine.configure') && empty($record['journal'])
            && empty($record['protection_journal']) && ($state['guard']['record']['cleanup'] ?? null) !== 'PENDING';
        $proof = $record['protection'] ?? [];
        $last = $record['results'][$current['profile']] ?? [];
        foreach ([
            'instance_id' => $record['instance'] ?? null,
            'placement_context_uid' => $current['owner']['uid'] ?? null,
            'placement_context_gid' => $current['owner']['gid'] ?? null,
            'workflow_mode_bits' => isset($record['prepared']['identity']['mode'])
                ? decoct($record['prepared']['identity']['mode'] & 07777) : null,
            'workflow_fingerprint' => $current['fingerprint'],
            'guard_source' => isset($proof['source']) ? ($labels['evidence_source_'.$proof['source']] ?? $proof['source']) : null,
            'admission_layers' => isset($proof['layers']) ? ($labels['admission_layer_'.$proof['layers']] ?? $proof['layers']) : null,
            'guard_reference' => $proof['reference'] ?? null,
            'guard_expires_at' => isset($proof['expires']) ? gmdate('Y-m-d H:i:s', $proof['expires']).' UTC' : null,
            'placement_probe' => isset($last['checked']) ? gmdate('Y-m-d H:i:s', $last['checked']).' UTC' : null,
        ] as $key => $value) {
            if ($value !== null) {
                echo '<p>'.self::label($labels, $key).' · <code>'.htmlspecialchars_uni((string)$value).'</code></p>';
            }
        }
        if ($proof) {
            echo '<ul>';
            foreach ($proof['scope'] ?? [] as $scope) {
                echo '<li>'.self::label($labels, 'protection_scope_'.$scope).'</li>';
            }
            echo '</ul>';
            echo '<p>'.self::label($labels, 'protection_isolation_'.($proof['isolation'] ?? 'NOT_VERIFIED')).'</p>';
        }

        if (!empty($record['admission_history'])) {
            echo '<details><summary>'.self::label($labels, 'admission_history').'</summary><ul class="af-age-history">';
            foreach (array_reverse($record['admission_history']) as $event) {
                echo '<li>'.htmlspecialchars_uni(gmdate('Y-m-d H:i', $event['time']).' UTC').' · '
                    .self::label($labels, 'admission_event_'.$event['event']).' · '
                    .self::label($labels, 'admission_profile_'.($event['profile'] ?? 'UNKNOWN')).'</li>';
            }
            echo '</ul></details>';
        }
        if ($change) {
            if (!$private && $state['step'] === 'routes' && empty($record['apache_rule'])
                && ($state['guard']['record']['evidence']['profile'] ?? null) !== 'nginx'
                && in_array($state['guard']['record']['evidence']['profile'] ?? null, ['apache', 'combined'], true)) {
                self::form($url, 'apache_rule', $record, $current, $labels);
                self::evidence($labels);
                echo '<p><label><input type="checkbox" name="protection_apache" value="confirmed" required> '
                    .self::label($labels, 'protection_apache_confirm').'</label></p>';
                self::end('apache_rule', $labels);
            }
            $actions = ['release'];
            if ($private) {
                $actions[] = 'exposure';
            }
            if ($proof || (!$private && ($state['guard']['record']['status'] ?? null) === 'VERIFIED')) {
                $actions[] = 'revoke';
            }
            foreach ($actions as $action) {
                self::form($url, $action, $record, $current, $labels);
                self::end($action, $labels);
            }
        }
    }

    private static function evidence(array $labels): void
    {
        echo '<p><label>'.self::label($labels, 'guard_source').'<select name="protection_source" required>'
            .'<option value="">'.self::label($labels, 'UNKNOWN').'</option>'
            .'<option value="configuration">'.self::label($labels, 'guard_configuration_code').'</option>'
            .'<option value="hoster">'.self::label($labels, 'guard_hoster').'</option></select></label></p>'
            .'<p><label>'.self::label($labels, 'guard_reference').' <input name="protection_reference" maxlength="80" required></label></p>';
    }

    private static function form(string $url, string $action, array $record, array $candidate, array $labels): void
    {
        global $mybb;

        echo '<form method="post" action="'.htmlspecialchars_uni($url).'">';
        foreach (['my_post_key' => $mybb->post_code, 'protection_action' => $action,
            'protection_revision' => $record['protection_revision'] ?? 'new', 'protection_profile' => $candidate['profile'] ?? '',
            'protection_fingerprint' => $candidate['fingerprint'] ?? ''] as $name => $value) {
            echo '<input type="hidden" name="'.$name.'" value="'.htmlspecialchars_uni($value).'">';
        }
    }

    private static function end(string $action, array $labels): void
    {
        echo '<p><button type="submit" class="af-age-button'
            .(in_array($action, ['revoke', 'exposure', 'release'], true) ? ' af-age-danger' : '').'">'
            .self::label($labels, 'protection_button_'.$action).'</button></p></form>';
    }

    private static function label(array $labels, string $key): string
    {
        return htmlspecialchars_uni($labels[$key] ?? $key);
    }
}
