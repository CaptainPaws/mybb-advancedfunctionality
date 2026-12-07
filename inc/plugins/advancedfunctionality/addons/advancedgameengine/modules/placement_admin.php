<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_PlacementAdmin
{
    public static function handle(?string $instance, array $labels): void
    {
        global $mybb;

        if ($mybb->request_method !== 'post') {
            return;
        }
        $action = $_POST['placement_action'] ?? null;
        $profile = $_POST['placement_profile'] ?? '';
        $fingerprint = $_POST['placement_fingerprint'] ?? '';
        $csrf = $_POST['my_post_key'] ?? null;
        if ($instance === null || !AF_AGE_Acl::allows('engine.configure')
            || !in_array($action, ['probe', 'recover'], true) || !is_string($profile)
            || !is_string($fingerprint) || !is_string($csrf) || !verify_post_check($csrf, true)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return;
        }
        try {
            AF_AGE_RuntimePlacement::probe($instance, $profile, $fingerprint, $action);
        } catch (Throwable $error) {
            $code = $error instanceof RuntimeException ? $error->getMessage() : '';
            AF_AGE_View::notice($labels[$code] ?? $labels['guard_'.$code] ?? $labels['PLACEMENT_OPERATION_FAILED']);
        }
    }

    public static function render(string $url, array $placement, ?string $instance, array $labels): void
    {
        $record = null;
        $storageAvailable = $instance !== null;
        if ($storageAvailable) {
            try {
                $record = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance);
            } catch (Throwable) {
                $storageAvailable = false;
                AF_AGE_View::notice($labels['PLACEMENT_STATE_INVALID']);
            }
        }
        $recommendation = $placement['recommended']['profile'] ?? null;
        echo '<h2>'.self::label($labels, 'placement_title').'</h2><p>'.self::label($labels, 'placement_intro').'</p>';
        echo '<p>'.self::label($labels, 'placement_recommended').' · '
            .self::label($labels, $recommendation ?? 'UNKNOWN').' · '.self::label($labels, $placement['status'])
            .' · '.self::label($labels, $placement['reason']).'</p>';
        if ($placement['status'] === 'INCOMPATIBLE') {
            AF_AGE_View::notice($labels['placement_incompatible_note']);
        } elseif ($recommendation === null) {
            AF_AGE_View::notice($labels['placement_manual_note']);
        }
        $context = $placement['context'];
        echo '<details><summary>'.self::label($labels, 'placement_context').'</summary><dl>';
        foreach (['root', 'af', 'document', 'home', 'uid', 'gid', 'subdirectory'] as $key) {
            echo '<dt>'.self::label($labels, 'placement_context_'.$key).'</dt><dd>'
                .self::value($labels, $context[$key] ?? null).'</dd>';
        }
        echo '</dl></details>';

        $journal = $record['journal'] ?? null;
        if (($record['protection_journal'] ?? null) !== null) {
            $storageAvailable = false;
            AF_AGE_View::notice($labels['PROTECTION_CLEANUP']);
        }
        if ($journal !== null) {
            AF_AGE_View::notice($labels['PLACEMENT_CLEANUP_REQUIRED']);
            if (is_array($journal) && is_string($journal['directory'] ?? null)
                && is_string($journal['token'] ?? null) && preg_match('/\A[0-9a-f]{32}\z/D', $journal['token'])) {
                echo '<p><code>'.htmlspecialchars_uni($journal['directory'].'/.afe-placement-'.$journal['token']).'</code></p>';
            }
            if (AF_AGE_Acl::allows('engine.configure')) {
                echo self::form($url, 'recover', '', '', $labels);
            }
        }
        $table = new Table;
        foreach (['placement_profile_title', 'placement_paths', 'placement_checks', 'placement_probe'] as $header) {
            $table->construct_header(self::label($labels, $header));
        }
        foreach ($placement['candidates'] as $profile => $candidate) {
            $table->construct_cell(self::label($labels, $profile));
            $table->construct_cell(self::value($labels, $candidate['path']).'<br>'
                .self::label($labels, 'placement_canonical').' · '.self::value($labels, $candidate['canonical']));
            $checks = [self::label($labels, $candidate['reason'])];
            if (isset($candidate['owner'])) {
                $checks[] = self::label($labels, 'placement_context_uid').' · '.(int)$candidate['owner']['uid'];
                $checks[] = self::label($labels, 'placement_context_gid').' · '.(int)$candidate['owner']['gid'];
            }
            foreach (['outside_document_root', 'readable', 'writable', 'traversable', 'free'] as $check) {
                $checks[] = self::label($labels, 'placement_'.$check).' · '.self::value($labels, $candidate[$check] ?? null);
            }
            $table->construct_cell(implode('<br>', $checks));
            $result = $record['results'][$profile] ?? null;
            $probe = $result === null ? 'NOT_VERIFIED' : (
                ($result['fingerprint'] ?? null) === ($candidate['fingerprint'] ?? null)
                    ? ($result['status'] ?? 'BLOCKED') : 'guard_STALE'
            );
            $button = '';
            if ($storageAvailable && $journal === null && !empty($candidate['available'])
                && $placement['effective'] !== null
                && (empty($placement['effective']['exists']) || $placement['effective']['profile'] === $profile)
                && AF_AGE_Acl::allows('engine.configure')) {
                $button = self::form($url, 'probe', $profile, $candidate['fingerprint'], $labels);
            }
            $table->construct_cell(self::label($labels, $probe).$button);
            $table->construct_row();
        }
        $table->output(self::label($labels, 'placement_title'));
    }

    private static function label(array $labels, string $key): string
    {
        return htmlspecialchars_uni($labels[$key] ?? $key);
    }

    private static function value(array $labels, mixed $value): string
    {
        if ($value === null || $value === false) {
            return self::label($labels, $value === false ? 'no' : 'UNKNOWN');
        }
        return $value === true ? self::label($labels, 'yes') : htmlspecialchars_uni((string)$value);
    }

    private static function form(string $url, string $action, string $profile, string $fingerprint, array $labels): string
    {
        global $mybb;
        $html = '<form method="post" action="'.htmlspecialchars_uni($url).'">';
        foreach (['my_post_key' => $mybb->post_code, 'placement_action' => $action,
            'placement_profile' => $profile, 'placement_fingerprint' => $fingerprint] as $name => $value) {
            $html .= '<input type="hidden" name="'.$name.'" value="'.htmlspecialchars_uni($value).'">';
        }
        return $html.'<button class="button" type="submit">'.self::label($labels, 'placement_action_'.$action).'</button></form>';
    }
}
