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
        foreach (['action', 'revision', 'profile', 'fingerprint', 'source', 'reference', 'worker', 'separation', 'apache', 'layers', 'change_control', 'remediated', 'operator'] as $key) {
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
            $documentRoot = $state['placement']['context']['document'] ?? null;
            self::privateForm($url, $record, $current, $labels, true, $state['step'] === 'verified', $documentRoot);
            if ($state['step'] === 'private_evidence') {
                self::privateForm($url, $record, $current, $labels, false, false);
            }
        }
    }

    private static function privateForm(string $url, array $record, array $current, array $labels, bool $persistent, bool $renewal, ?string $documentRoot = null): void
    {
        $title = $persistent ? ($renewal ? 'admission_replace' : 'persistent_confirm_server') : 'persistent_hoster_reply';
        echo '<details'.($persistent ? ' id="afe-confirm-server"' : '').'><summary>'.self::label($labels, $title).'</summary>';
        self::form($url, 'private_evidence', $record, $current, $labels);
        $hint = null;
        if ($persistent) {
            require_once __DIR__.'/diagnostics.php';
            $hint = AF_AGE_Diagnostics::webServerHint($_SERVER);
            echo '<input type="hidden" name="protection_source" value="'.AF_AGE_AdmissionPolicy::PERSISTENT_SOURCE.'">';
            $owner = $current['owner'];
            $proof = $record['protection'] ?? [];
            $currentProof = AF_AGE_RuntimeProtection::privateEvidenceCurrent($record, $current);
            $probe = $record['results'][$current['profile']] ?? [];
            echo '<h4>'.self::label($labels, 'confirmation_automatic').'</h4>';
            AF_AGE_AdminUI::values($labels, [
                'RUNTIME_ROOT' => AF_AGE_AdminUI::path($current['path'], $labels),
                'instance_id' => htmlspecialchars_uni($record['instance']),
                'ui_owner' => htmlspecialchars_uni(sprintf('UID %d / GID %d', $owner['uid'], $owner['gid'])),
                'workflow_mode_bits' => htmlspecialchars_uni(decoct($record['prepared']['identity']['mode'] & 07777)),
                'ui_placement_profile' => self::label($labels, $current['profile']),
                'workflow_stage_write' => self::label($labels, AF_AGE_RuntimeProtection::probeValid($probe, $current)
                    ? 'confirmation_probe_current' : 'confirmation_probe_missing'),
                'confirmation_record_id' => $currentProof && isset($proof['record_id'])
                    ? htmlspecialchars_uni($proof['record_id']) : self::label($labels, 'confirmation_generated_on_save'),
                'confirmation_server_profile' => $hint === null ? self::label($labels, 'confirmation_profile_unknown')
                    : self::label($labels, 'admission_layer_'.$hint).' · '.self::label($labels, 'confirmation_preliminary'),
                'PHP_SAPI' => htmlspecialchars_uni(PHP_SAPI),
            ] + ($documentRoot === null ? [] : [
                'placement_context_document' => AF_AGE_AdminUI::path($documentRoot, $labels),
                'placement_outside_document_root' => self::label($labels, $current['outside_document_root'] === true ? 'VERIFIED' : 'NOT_VERIFIED'),
            ]));
            if ($currentProof && isset($proof['layers'])) {
                echo '<p>'.self::label($labels, 'confirmation_previous_profile').' · '
                    .self::label($labels, 'admission_layer_'.$proof['layers']).'</p>';
            }
            echo '<p>'.self::label($labels, $hint === null ? 'confirmation_profile_choose' : 'confirmation_profile_review').'</p>';
        } else {
            echo '<input type="hidden" name="protection_source" value="hoster"><p>'.self::label($labels, 'workflow_evidence_help').'</p>'
                .'<p><label>'.self::label($labels, 'guard_reference').' <input name="protection_reference" maxlength="80" required></label></p>';
        }
        echo '<p><label>'.self::label($labels, 'admission_layers').'<select name="protection_layers" required>'
            .'<option value="">'.self::label($labels, $persistent ? 'confirmation_select_profile' : 'UNKNOWN').'</option>';
        foreach (AF_AGE_AdmissionPolicy::LAYERS as $layer) {
            echo '<option value="'.$layer.'"'.($hint === $layer ? ' selected' : '').'>'.self::label($labels, 'admission_layer_'.$layer).'</option>';
        }
        echo '</select></label></p>';
        if ($persistent) {
            echo '<h4>'.self::label($labels, 'confirmation_remaining').'</h4>'
                .'<p>'.self::label($labels, 'confirmation_scope_source').'</p>';
            self::inspectionCommands($labels, $hint);
        }
        foreach (AF_AGE_RuntimeProtection::SCOPES as $scope) {
            echo '<p><label><input type="checkbox" value="absent" required name="protection_scope_'.$scope.'"> '
                .self::label($labels, 'protection_scope_'.$scope).'</label></p>';
            if ($persistent) {
                echo '<details><summary>'.self::label($labels, 'confirmation_how').'</summary><p>'
                    .self::label($labels, 'confirmation_check_'.$scope).'</p></details>';
            }
        }
        if ($persistent) {
            echo '<h4>'.self::label($labels, 'confirmation_administrator').'</h4>'
                .'<p><label><input type="checkbox" name="protection_operator" value="confirmed" required> '
                .self::label($labels, 'persistent_operator').'</label></p>';
        }
        echo '<p><label><input type="checkbox" name="protection_change_control" value="confirmed" required> '
            .self::label($labels, 'admission_change_control').'</label></p>';
        if (!empty($record['private_exposure'])) {
            echo '<p><label><input type="checkbox" name="protection_remediated" value="confirmed" required> '
                .self::label($labels, 'admission_remediated').'</label></p>';
        }
        if ($persistent) {
            echo '<p><button type="submit" class="af-age-button af-age-primary">'
                .self::label($labels, 'confirmation_submit').'</button></p></form>';
        } else {
            self::end('private_evidence', $labels);
        }
        echo '</details>';
    }

    private static function inspectionCommands(array $labels, ?string $hint): void
    {
        echo '<details><summary>'.self::label($labels, 'confirmation_commands').'</summary><p>'
            .self::label($labels, 'confirmation_commands_help').'</p>';
        foreach (['nginx' => 'nginx -T', 'apache' => 'apachectl -S', 'combined' => "nginx -T\napachectl -S"] as $layer => $command) {
            echo '<details'.($hint === $layer ? ' open' : '').'><summary>'.self::label($labels, 'admission_layer_'.$layer).'</summary>'
                .'<div class="af-age-code"><pre><code>'.htmlspecialchars_uni($command).'</code></pre>'
                .'<button type="button" class="af-age-button" data-af-age-copy="'.htmlspecialchars_uni($command).'">'
                .self::label($labels, 'cron_copy_command').'</button></div></details>';
        }
        echo '<p>'.self::label($labels, 'confirmation_other_help').'</p></details>';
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
            'confirmation_record_id' => $proof['record_id'] ?? null,
            'guard_reference' => $proof['reference'] ?? null,
            'guard_expires_at' => isset($proof['expires']) ? gmdate('Y-m-d H:i:s', $proof['expires']).' UTC'
                : (AF_AGE_RuntimeProtection::isPersistent($proof) ? $labels['persistent_until_event'] : null),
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
