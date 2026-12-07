<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/portable_transport.php';

final class AF_AGE_FirstRunAdmin
{
    private const COMMANDS = ['version', 'capabilities', 'diagnostics', 'execute'];

    public static function render(string $url, array $state, array $labels): void
    {
        global $mybb;

        if (!AF_AGE_Acl::allows('engine.view') || !AF_AGE_Acl::allows('engine.diagnostics')) {
            return;
        }
        echo '<h3>'.self::label($labels, 'first_heading').'</h3>';
        $result = null;
        if ($mybb->request_method === 'post') {
            $key = $_POST['my_post_key'] ?? null;
            if (($_POST['age_first_run'] ?? null) !== '1' || !is_string($key) || !verify_post_check($key, true)) {
                AF_AGE_View::notice($labels['invalid_request']);
                return;
            }
            $result = AF_AGE_PortableTransport::firstDiagnostics($key);
        }
        $preflight = AF_AGE_PortableTransport::preflight();
        $ready = $preflight['status'] === 'READY';
        $history = null;
        try {
            $saved = (new AF_AGE_GuardStorage())->readFirstRun();
            if ($saved !== null && ($saved['instance'] ?? null) === $state['instance_id']) {
                $history = $saved;
            }
        } catch (Throwable) {
            AF_AGE_View::notice($labels['first_history_unavailable']);
        }

        $run = isset($result['steps']) ? $result : $history;
        $current = $ready && $run !== null
            && ($run['release']['fingerprint'] ?? null) === $preflight['release']['fingerprint'];
        if ($result !== null) {
            if ($result['status'] !== 'OK') {
                AF_AGE_View::notice($labels[$result['code']] ?? $labels['first_engine_error']);
            } else {
                echo '<p role="status">'.self::label($labels, 'first_success').'</p>';
            }
            if (($result['saved'] ?? true) === false) {
                AF_AGE_View::notice($labels['first_history_unavailable']);
            }
        }

        if (!$ready) {
            AF_AGE_View::notice($labels[$preflight['code']] ?? $labels['TRANSPORT_FAILURE']);
            echo '<p>'.self::label($labels, self::nextStep($preflight['code'])).'</p>';
        }

        $display = $preflight['release'] ?? [];
        $compatible = $current && ($run['status'] ?? null) === 'OK';
        $process = $current && ($run['steps']['version']['delivery'] ?? null) === 'RESPONSE';
        $detected = $ready || in_array($preflight['code'] ?? null, ['RELEASE_BINARY_MISMATCH', 'RELEASE_ELF_INCOMPATIBLE',
            'RELEASE_SIGNATURE_INVALID', 'RELEASE_KEY_REVOKED', 'RELEASE_KEY_UNKNOWN', 'RELEASE_ARTIFACT_STALE',
            'RELEASE_POLICY_STALE', 'RELEASE_VERSION_TOO_OLD'], true);
        $rows = [
            'first_detected' => $detected ? 'first_detected_yes'
                : (($preflight['code'] ?? null) === 'ENGINE_NOT_INSTALLED' ? 'NOT_INSTALLED' : 'first_not_verified'),
            'first_release_trust' => $ready ? 'first_verified' : 'first_not_verified',
            'first_process' => $process ? 'first_verified' : 'first_not_verified',
            'first_compatibility' => $compatible ? 'first_infrastructure_ready' : 'first_not_verified',
            'effective_mode' => $state['mode']['effective'],
            'first_gameplay' => 'first_gameplay_closed',
        ];
        $table = new Table;
        foreach ($rows as $label => $value) {
            $table->construct_cell(self::label($labels, $label));
            $table->construct_cell(self::label($labels, $value));
            $table->construct_row();
        }
        foreach (['release_id', 'engine_version', 'protocol_version', 'max_glibc'] as $field) {
            if (is_string($display[$field] ?? null) || is_int($display[$field] ?? null)) {
                $table->construct_cell(self::label($labels, 'first_'.$field));
                $table->construct_cell('<code>'.htmlspecialchars_uni((string)$display[$field]).'</code>');
                $table->construct_row();
            }
        }
        $table->output(self::label($labels, 'first_heading'));

        if ($ready) {
            echo '<form method="post" action="'.htmlspecialchars_uni($url).'"><input type="hidden" name="my_post_key" value="'
                .htmlspecialchars_uni($mybb->post_code).'"><p><button class="button" name="age_first_run" value="1">'
                .self::label($labels, 'first_run').'</button></p></form>';
        }
        if ($run !== null) {
            self::report($run, $current, $labels);
        }
    }

    private static function nextStep(string $code): string
    {
        return match ($code) {
            'SECURITY_ADMISSION_DENIED' => 'first_next_guard',
            'PROCESS_UNAVAILABLE', 'ABI_INCOMPATIBLE', 'RELEASE_SODIUM_REQUIRED' => 'first_next_host',
            'UNKNOWN_DELIVERY_OUTCOME' => 'first_next_reconcile',
            'RELEASE_POLICY_MISSING', 'RELEASE_POLICY_INVALID', 'RELEASE_POLICY_STALE', 'RELEASE_POLICY_ROLLBACK' => 'first_next_policy',
            default => 'first_next_release',
        };
    }

    private static function report(array $run, bool $current, array $labels): void
    {
        if (!is_int($run['checked'] ?? null) || !is_int($run['elapsed_ms'] ?? null) || !is_array($run['steps'] ?? null)) {
            return;
        }
        echo '<h4>'.self::label($labels, $current ? 'first_last_check' : 'first_previous_check').'</h4><p>'
            .htmlspecialchars_uni(gmdate('Y-m-d H:i:s', $run['checked']).' UTC').' · '
            .htmlspecialchars_uni((string)$run['elapsed_ms']).' '.self::label($labels, 'first_ms').'</p><ul>';
        foreach (self::COMMANDS as $command) {
            $step = $run['steps'][$command] ?? [];
            $status = match ($step['status'] ?? null) {
                'OK' => 'first_verified',
                'ENGINE_ERROR', 'BLOCKED' => 'first_failed',
                default => 'first_not_run',
            };
            echo '<li>'.self::label($labels, 'first_command_'.$command).' · '.self::label($labels, $status);
            if ($status === 'first_failed' && is_string($step['code'] ?? null)) {
                echo ' · '.self::label($labels, isset($labels[$step['code']]) ? $step['code'] : 'first_engine_error');
            }
            echo '</li>';
        }
        $technical = json_encode(['release' => $run['release'] ?? null, 'steps' => $run['steps']], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (is_string($technical)) {
            echo '</ul><details><summary>'.self::label($labels, 'workflow_advanced').'</summary><pre>'
                .htmlspecialchars_uni($technical).'</pre></details>';
        } else {
            echo '</ul>';
        }
    }

    private static function label(array $labels, string $name): string
    {
        return htmlspecialchars_uni($labels[$name] ?? $name);
    }
}
