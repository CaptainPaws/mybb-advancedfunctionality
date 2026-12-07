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
        foreach (['action', 'revision', 'profile', 'fingerprint', 'source', 'reference', 'worker', 'separation', 'apache'] as $key) {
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

    public static function render(string $url, ?string $instance, array $placement, array $admission, array $labels): void
    {
        if ($instance === null) {
            return;
        }
        $record = null;
        try {
            $record = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance);
        } catch (Throwable) {
            AF_AGE_View::notice($labels['PLACEMENT_STATE_INVALID']);
            return;
        }
        $current = $placement['effective'];
        echo '<h2>'.self::label($labels, 'protection_heading').'</h2>';
        if ($placement['status'] === 'INCOMPATIBLE') {
            echo '<p>'.self::label($labels, 'placement_incompatible_note').'</p>';
        } elseif ($admission['status'] === 'VERIFIED') {
            echo '<p><strong>'.self::label($labels, 'protection_verified_note').'</strong></p>';
        } else {
            echo '<p>'.self::label($labels, empty($current['available']) ? 'placement_manual_note' : 'protection_pending_note').'</p>';
        }
        echo '<p>'.self::label($labels, 'protection_runtime_absent').'</p>';
        if (!empty($current['prepared'])) {
            echo '<p>'.self::label($labels, 'protection_directory_prepared').'</p>';
        }
        if (isset($record['apache_rule'])) {
            echo '<p>'.self::label($labels, 'protection_rule_pending').'</p>';
        }
        if (isset($record['protection']['isolation'])) {
            echo '<p>'.self::label($labels, 'protection_isolation_'.$record['protection']['isolation']).'</p>';
        }
        if (is_string($current['path'] ?? null)) {
            $reason = $labels[$admission['reason']] ?? $labels['guard_'.$admission['reason']] ?? $labels['protection_pending_note'];
            echo '<p><strong>'.self::label($labels, $current['profile']).'</strong> · <code>'
                .htmlspecialchars_uni($current['path']).'</code> · '.htmlspecialchars_uni($reason).'</p>';
            if ($admission['status'] !== 'VERIFIED') {
                echo '<details><summary>'.self::label($labels, 'protection_hoster_heading').'</summary><p>'
                    .htmlspecialchars_uni(sprintf($labels[$current['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
                        ? 'protection_hoster_private' : 'protection_hoster_embedded'], $current['path'], $reason)).'</p></details>';
            }
        }
        if (!AF_AGE_Acl::allows('engine.configure')) {
            return;
        }
        if (!empty($record['protection_journal'])) {
            AF_AGE_View::notice($labels['PROTECTION_CLEANUP']);
            echo '<p><code>'.htmlspecialchars_uni($record['protection_journal']['path']).'</code></p>';
            self::form($url, 'recover', $record, [], $labels);
            self::end('recover', $labels);
            return;
        }
        if (!empty($record['journal'])) {
            AF_AGE_View::notice($labels['PLACEMENT_CLEANUP_REQUIRED']);
            return;
        }

        $diagnostics = 'index.php?module=advancedfunctionality&af_view=advancedgameengine&do=diagnostics';
        if (empty($current['prepared'])) {
            echo '<p><a href="'.htmlspecialchars_uni($diagnostics).'">'.self::label($labels, 'protection_write_link').'</a></p>';
            foreach ($placement['candidates'] as $candidate) {
                if (empty($candidate['available']) || $candidate['exists'] || $current === null
                    || !AF_AGE_RuntimeProtection::probeValid($record['results'][$candidate['profile']] ?? [], $candidate)) {
                    continue;
                }
                self::form($url, 'prepare', $record ?? [], $candidate, $labels);
                echo '<p>'.self::label($labels, $candidate['profile']).'</p>';
                self::end('prepare', $labels);
            }
            return;
        }
        if ($current['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
            if (AF_AGE_RuntimeProtection::probeValid($record['results'][$current['profile']] ?? [], $current)) {
                self::form($url, 'private_evidence', $record, $current, $labels);
                self::evidence($labels);
                foreach (AF_AGE_RuntimeProtection::SCOPES as $scope) {
                    echo '<p><label><input type="checkbox" value="absent" required name="protection_scope_'.$scope.'"> '
                        .self::label($labels, 'protection_scope_'.$scope).'</label></p>';
                }
                echo '<p><label>'.self::label($labels, 'protection_worker').' <input name="protection_worker" maxlength="10"></label></p>'
                    .'<p><label><input type="checkbox" value="confirmed" name="protection_separation"> '
                    .self::label($labels, 'protection_separation').'</label></p>';
                self::end('private_evidence', $labels);
            } else {
                echo '<p><a href="'.htmlspecialchars_uni($diagnostics).'">'.self::label($labels, 'protection_write_link').'</a></p>';
            }
        } elseif ($admission['status'] !== 'VERIFIED' && empty($record['apache_rule'])) {
            self::form($url, 'apache_rule', $record, $current, $labels);
            self::evidence($labels);
            echo '<p><label><input type="checkbox" name="protection_apache" value="confirmed" required> '
                .self::label($labels, 'protection_apache_confirm').'</label></p>';
            self::end('apache_rule', $labels);
        }
        $actions = $current['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
            ? ['revoke', 'exposure', 'release'] : ['revoke', 'release'];
        foreach ($actions as $action) {
            self::form($url, $action, $record, $current, $labels);
            self::end($action, $labels);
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
        echo '<p><button type="submit" class="button">'.self::label($labels, 'protection_button_'.$action).'</button></p></form>';
    }

    private static function label(array $labels, string $key): string
    {
        return htmlspecialchars_uni($labels[$key] ?? $key);
    }
}
