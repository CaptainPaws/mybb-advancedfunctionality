<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/guard_workflow.php';

final class AF_AGE_WorkflowAdmin
{
    private const ACTIONS = ['write', 'prepare', 'write_prepared', 'recover_protection', 'recover_write',
        'recover_http', 'probe_http', 'refresh_http'];
    private const CHAIN = ['write', 'prepare', 'write_prepared'];

    public static function handle(?string $instance, int $actor, array $labels): array
    {
        global $mybb;
        $csrf = $_POST['my_post_key'] ?? null;
        $action = $_POST['workflow_action'] ?? null;
        $token = $_POST['workflow_token'] ?? null;
        if ($mybb->request_method !== 'post' || $instance === null || !AF_AGE_Acl::allows('engine.configure')
            || !is_string($csrf) || !verify_post_check($csrf, true) || !in_array($action, ['advance', 'fallback', 'automatic'], true)
            || !is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/D', $token)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return ['left' => 0, 'previous' => null];
        }
        try {
            if ($action === 'automatic') {
                $result = AF_AGE_GuardWorkflow::automatic($instance, $actor, $token);
                return ['left' => 0, 'previous' => null, 'evidence_result' => $result];
            }
            $previous = AF_AGE_GuardWorkflow::advance($instance, $actor, $token, $action === 'fallback');
            $budget = $_POST['workflow_budget'] ?? '';
            $left = in_array($previous, self::CHAIN, true) && in_array($budget, ['1', '2', '3'], true) ? (int)$budget - 1 : 0;
            return compact('left', 'previous');
        } catch (Throwable $error) {
            $key = $error instanceof RuntimeException ? $error->getMessage() : '';
            AF_AGE_View::notice($labels[$key] ?? $labels['guard_'.$key] ?? $labels['PLACEMENT_OPERATION_FAILED']);
            return ['left' => 0, 'previous' => null];
        }
    }

    public static function render(string $url, array $state, array $labels, array $run): void
    {
        $step = $state['step'];
        $candidate = $state['candidate'];
        $record = $state['record'] ?? [];
        $reason = $state['admission']['reason'];
        AF_AGE_AdminUI::panel($labels, 'maintenance_stages', 'security');
        AF_AGE_AdminUI::stepper($state, $labels);
        echo '<div class="af-age-panel af-age-next"><h3>'.self::label($labels, 'ui_next').'</h3><p>'
            .self::label($labels, match (true) {
                $reason === 'HTTP_EXPOSURE' => 'evidence_result_exposure',
                $reason === 'PERSISTENT_BOUNDARY_CHANGED' => 'evidence_result_context_changed',
                $step === 'private_evidence' => 'persistent_needs_operator',
                $step === 'verified' => 'persistent_continue_install',
                default => 'workflow_desc_'.$step,
            }).'</p>';
        if ($reason === 'PLACEMENT_SCOPE' && !empty($record['persistent_invalidated'])) {
            echo '<p>'.self::label($labels, $state['placement']['reason']).'</p>';
        }
        if ($step === 'private_evidence' && AF_AGE_Acl::allows('engine.configure')) {
            echo AF_AGE_AdminUI::link('#afe-confirm-server', $labels['persistent_confirm_server'], true);
            echo ' '.AF_AGE_AdminUI::link('#afe-hosting-help', $labels['persistent_hosting_help']);
        } elseif ($step === 'verified') {
            echo AF_AGE_AdminUI::link('index.php?module=advancedfunctionality&af_view=advancedgameengine&do=installation',
                $labels['installation'], true);
        }
        $automatic = AF_AGE_GuardWorkflow::canCheckAutomatically($state);
        if ($automatic && AF_AGE_Acl::allows('engine.configure')) {
            self::form($url, $state, $labels, 'automatic');
        }
        if (isset($run['evidence_result']) && in_array($run['evidence_result'], ['verified', 'review'], true)) {
            echo '<p role="status">'.self::label($labels, 'evidence_result_'.$run['evidence_result']).'</p>';
        }
        if (AF_AGE_Acl::allows('engine.configure') && in_array($step, self::ACTIONS, true)
            && (!$automatic || !in_array($step, ['write', 'prepare', 'write_prepared', 'probe_http'], true))
            && !($automatic && $step === 'refresh_http' && AF_AGE_GuardWorkflow::hasAutomaticRoute($state))) {
            $autocontinue = $run['left'] > 0 && $run['previous'] !== $step && in_array($step, self::CHAIN, true);
            self::form($url, $state, $labels, 'advance', $autocontinue ? $run['left'] : 3);
            if ($autocontinue) {
                // Each normal POST still recomputes and validates the transition.
                echo '<script>document.getElementById("afe-workflow-advance").requestSubmit();</script>';
            }
            if ($run['previous'] === $step && in_array($step, ['write', 'write_prepared'], true)) {
                AF_AGE_View::notice($labels['workflow_write_retry']);
            }
        }
        echo '</div></section>';
        $admission = $state['admission'];
        AF_AGE_AdminUI::panel($labels, 'admission_basis', 'security');
        AF_AGE_AdminUI::values($labels, [
            'admission_rule_version' => htmlspecialchars_uni((string)AF_AGE_AdmissionPolicy::VERSION),
            'admission_basis' => self::label($labels, 'admission_profile_'.($admission['evidence_profile'] ?? 'UNKNOWN'))
                .' · '.AF_AGE_AdminUI::badge($labels, $admission['status']),
            'admission_isolation' => self::label($labels, 'admission_isolation_additional'),
        ]);
        echo '</section>';
        if (!empty($candidate['prepared'])) {
            self::evidence($state, $labels);
        }
        if ($step !== 'verified' && !empty($candidate['path'])) {
            $reason = $state['admission']['reason'];
            $info = $labels[$reason] ?? $labels['guard_'.$reason] ?? $labels['workflow_desc_'.$step];
            $template = $candidate['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
                ? 'protection_hoster_private' : 'protection_hoster_embedded';
            $request = $labels['workflow_hoster_context'].' '.sprintf($labels[$template], $candidate['path'], $info);
            $challenge = AF_AGE_SecurityEvidence::challenge($record, $candidate);
            if ($challenge !== null) {
                $request .= "\n".$labels['evidence_challenge'].' '.$challenge;
            }
            echo '<details id="afe-hosting-help"><summary>'.self::label($labels, 'persistent_hosting_help').'</summary><p>'
                .self::label($labels, 'workflow_hoster_help').'</p><textarea id="afe-hoster-request" readonly rows="5" cols="72">'
                .htmlspecialchars_uni($request).'</textarea>'
                .'<p><button class="button" type="button" id="afe-hoster-copy">'.self::label($labels, 'workflow_copy').'</button></p></details>';
            echo '<script>document.getElementById("afe-hoster-copy").addEventListener("click",function(){'
                .'const field=document.getElementById("afe-hoster-request");field.select();'
                .'if(navigator.clipboard){navigator.clipboard.writeText(field.value).catch(function(){field.select();});}});</script>';
        }
        if (AF_AGE_Acl::allows('engine.configure') && AF_AGE_GuardWorkflow::canFallback($state)) {
            echo '<details><summary>'.self::label($labels, 'workflow_fallback').'</summary><p>'
                .self::label($labels, 'workflow_fallback_help').'</p>';
            self::form($url, $state, $labels, 'fallback');
            echo '</details>';
        }
    }

    private static function evidence(array $state, array $labels): void
    {
        $evidence = AF_AGE_SecurityEvidence::inventory($state);
        echo '<details><summary>'.self::label($labels, 'evidence_sources').'</summary><ul class="af-age-history">';
        foreach ($evidence as $item) {
            echo '<li>'.self::label($labels, 'evidence_'.$item['condition']).' · '
                .self::label($labels, $item['status'] === 'PASS' ? 'workflow_done' : 'evidence_missing').'</li>';
        }
        echo '</ul><ul class="af-age-history">';
        foreach ($evidence as $item) {
            echo '<li>'.self::label($labels, 'evidence_'.$item['condition']).' · '.self::label($labels, 'evidence_source_'.$item['source']);
            if (is_int($item['obtained'] ?? null)) {
                echo ' · '.self::label($labels, 'ui_obtained').' '.htmlspecialchars_uni(gmdate('Y-m-d H:i', $item['obtained']).' UTC');
            }
            if (is_int($item['until']) && $item['until'] > 0) {
                echo ' · '.htmlspecialchars_uni(gmdate('Y-m-d H:i', $item['until']).' UTC');
            }
            echo ' · '.self::label($labels, 'ui_limit_'.$item['limitation']);
            if ($item['status'] !== 'PASS') {
                echo ' · '.self::label($labels, 'evidence_missing');
            }
            echo '</li>';
        }
        $challenge = AF_AGE_SecurityEvidence::challenge($state['record'] ?? [], $state['candidate']);
        if ($challenge !== null) {
            echo '<li>'.self::label($labels, 'evidence_challenge').' · <code>'.htmlspecialchars_uni($challenge).'</code></li>';
        }
        echo '</ul></details>';
    }

    private static function form(string $url, array $state, array $labels, string $action, int $budget = 0): void
    {
        global $mybb;

        echo '<form id="afe-workflow-'.$action.'" method="post" action="'.htmlspecialchars_uni($url).'">';
        foreach (['my_post_key' => $mybb->post_code, 'workflow_token' => $state['token'],
            'workflow_action' => $action, 'workflow_budget' => (string)$budget] as $name => $value) {
            echo '<input type="hidden" name="'.$name.'" value="'.htmlspecialchars_uni($value).'">';
        }
        echo '<p><button class="af-age-button'.($action === 'fallback' || ($action === 'automatic' && $state['step'] === 'private_evidence') ? '' : ' af-age-primary').'" type="submit">'.self::label($labels,
            match ($action) {
                'fallback' => 'workflow_fallback',
                'automatic' => 'evidence_check',
                default => 'workflow_title_'.$state['step'],
            }).'</button></p></form>';
    }

    private static function label(array $labels, string $key): string
    {
        return htmlspecialchars_uni($labels[$key] ?? $key);
    }
}
