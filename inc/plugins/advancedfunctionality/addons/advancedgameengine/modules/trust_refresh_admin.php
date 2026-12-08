<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/trust_refresh.php';

final class AF_AGE_TrustRefreshAdmin
{
    public static function handle(array $labels): void
    {
        global $mybb;

        $action = $_POST['trust_refresh'] ?? null;
        $csrf = $_POST['my_post_key'] ?? null;
        if ($mybb->request_method !== 'post' || !AF_AGE_Acl::allows('engine.configure')
            || !is_string($csrf) || !verify_post_check($csrf, true) || !in_array($action, ['fetch', 'import'], true)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return;
        }
        try {
            $offline = null;
            if ($action === 'import') {
                $upload = $_FILES['trust_policy'] ?? [];
                $name = $upload['tmp_name'] ?? null;
                AF_AGE_ReleaseManifest::require(($upload['error'] ?? null) === UPLOAD_ERR_OK
                    && is_string($name) && is_uploaded_file($name), 'RELEASE_POLICY_INVALID');
                $offline = file_get_contents($name, false, null, 0, AF_AGE_ProductionPolicy::LIMIT + 1);
                AF_AGE_ReleaseManifest::require(is_string($offline) && strlen($offline) <= AF_AGE_ProductionPolicy::LIMIT,
                    'RELEASE_POLICY_INVALID');
            }
            $code = AF_AGE_TrustRefresh::update(new AF_AGE_GuardStorage(), true, $offline);
        } catch (Throwable $error) {
            $code = in_array($error->getMessage(), ['RELEASE_POLICY_INVALID', 'GUARD_BUSY'], true)
                ? $error->getMessage() : 'RELEASE_UNAVAILABLE';
        }
        AF_AGE_View::notice($labels[$code] ?? $labels['RELEASE_UNAVAILABLE']);
    }

    public static function render(string $url, array $labels): void
    {
        global $mybb;

        AF_AGE_AdminUI::panel($labels, 'trust_heading', 'security');
        $ready = AF_AGE_ProductionPolicy::ready();
        echo '<p>'.AF_AGE_AdminUI::t($labels, $ready ? 'trust_scheduled' : 'TRUST_REFRESH_NOT_READY').'</p>';
        $attempt = [];
        try {
            $storage = new AF_AGE_GuardStorage();
            $now = time();
            $attempt = $storage->readTrustRefresh() ?? [];
            $policy = AF_AGE_ReleaseTrust::currentProductionPolicy($storage, $now);
            $install = min($policy['expires'], $policy['start'] + AF_AGE_ProductionTrust::INSTALL_WINDOW);
            $run = min($policy['expires'], $policy['start'] + AF_AGE_ProductionTrust::INSTALLED_WINDOW);
            $date = static fn ($value): string => is_int($value) ? gmdate('Y-m-d H:i', $value).' UTC' : '—';
            $autonomous = isset($policy['authority_revision']);
            AF_AGE_AdminUI::values($labels, [
                'trust_root' => AF_AGE_AdminUI::t($labels, $ready ? 'trust_root_pinned' : 'NOT_VERIFIED'),
                'trust_delegate' => AF_AGE_AdminUI::t($labels, !$autonomous ? 'NOT_VERIFIED'
                    : ($policy['authority_expires'] < $now ? 'RELEASE_POLICY_STALE' : 'PASS')),
                'trust_registry_current' => AF_AGE_AdminUI::t($labels, !$autonomous ? 'NOT_VERIFIED'
                    : ($now > $install ? 'RELEASE_POLICY_STALE' : 'PASS')),
                'trust_checked' => $date($policy['start']),
                'guard_source' => AF_AGE_AdminUI::t($labels, 'trust_source_'.$policy['source']),
                'trust_last_success' => $date($attempt['success'] ?? null),
                'trust_next' => $date($attempt['next'] ?? null),
                'trust_install_until' => $date($install),
                'trust_run_until' => $date($run),
            ]);
            if ($autonomous) {
                echo '<details><summary>'.AF_AGE_AdminUI::t($labels, 'workflow_advanced').'</summary>';
                AF_AGE_AdminUI::values($labels, [
                    'trust_revision' => (string)$policy['revision'],
                    'trust_authority_revision' => (string)$policy['authority_revision'],
                    'trust_registry_revision' => (string)$policy['registry_revision'],
                    'trust_registry_changed' => $date($policy['registry_changed']),
                ]);
                echo '</details>';
            }
            if ($now >= min($install, $run) - 14 * 86400) {
                echo '<p>'.AF_AGE_AdminUI::t($labels, $now > $run ? 'trust_run_expired'
                    : ($now > $install ? 'trust_install_expired' : 'trust_expiring')).'</p>';
            }
        } catch (Throwable) {
            echo '<p>'.AF_AGE_AdminUI::t($labels, 'RELEASE_POLICY_INVALID').'</p>';
        }
        self::attempt($attempt, $labels);
        if ($ready && AF_AGE_Acl::allows('engine.configure')) {
            echo '<form method="post" enctype="multipart/form-data" action="'.AF_AGE_AdminUI::e($url).'">'
                .'<input type="hidden" name="my_post_key" value="'.AF_AGE_AdminUI::e($mybb->post_code).'">'
                .'<p><button type="submit" class="af-age-button af-age-primary" name="trust_refresh" value="fetch">'
                .AF_AGE_AdminUI::t($labels, 'trust_update').'</button></p>'
                .'<details><summary>'.AF_AGE_AdminUI::t($labels, 'trust_import').'</summary>'
                .'<p><label>'.AF_AGE_AdminUI::t($labels, 'trust_envelope')
                .' <input type="file" name="trust_policy" accept=".json"></label></p>'
                .'<p><button type="submit" class="af-age-button" name="trust_refresh" value="import">'
                .AF_AGE_AdminUI::t($labels, 'trust_import').'</button></p></details></form>';
        }
        echo '</section>';
    }
    private static function attempt(array $attempt, array $labels): void
    {
        $code = is_string($attempt['code'] ?? null) && isset($labels[$attempt['code']])
            ? $attempt['code'] : 'NOT_VERIFIED';
        AF_AGE_AdminUI::values($labels, ['trust_last_result' => AF_AGE_AdminUI::t($labels, $code)]);
        $help = match ($code) {
            'TRUST_HTTP_CURL_MISSING', 'TRUST_HTTP_FUNCTION', 'TRUST_HTTP_CONSTANT', 'TRUST_HTTP_LIBCURL',
            'RELEASE_SODIUM_REQUIRED' => 'trust_help_php',
            'TRUST_HTTP_DNS', 'TRUST_HTTP_NO_ADDRESS', 'TRUST_HTTP_DNS_SECURITY', 'TRUST_HTTP_CONNECT',
            'TRUST_HTTP_TIMEOUT', 'TRUST_HTTP_TRANSFER', 'TRUST_REFRESH_NETWORK' => 'trust_help_network',
            'TRUST_HTTP_TLS' => 'trust_help_tls',
            'TRUST_HTTP_403', 'TRUST_HTTP_404', 'TRUST_HTTP_STATUS', 'TRUST_HTTP_HEADERS',
            'TRUST_HTTP_BODY', 'TRUST_HTTP_CONTENT' => 'trust_help_source',
            'TRUST_REFRESH_SIGNATURE', 'RELEASE_POLICY_ROLLBACK', 'RELEASE_POLICY_STALE',
            'RELEASE_POLICY_INVALID' => 'trust_help_policy',
            default => null,
        };
        if ($help !== null) {
            echo '<p>'.AF_AGE_AdminUI::t($labels, $help).'</p>';
        }
        if ($code === 'NOT_VERIFIED') {
            return;
        }
        $details = ['trust_technical_code' => AF_AGE_AdminUI::e($code)];
        foreach (['errno', 'http'] as $key) {
            if (is_int($attempt[$key] ?? null) && ($key !== 'http' || $attempt[$key] > 0)) {
                $details['trust_technical_'.$key] = (string)$attempt[$key];
            }
        }
        if (is_string($attempt['component'] ?? null)) {
            $details['trust_technical_component'] = AF_AGE_AdminUI::e($attempt['component']);
        }
        echo '<details><summary>'.AF_AGE_AdminUI::t($labels, 'trust_technical_attempt').'</summary>';
        AF_AGE_AdminUI::values($labels, $details);
        echo '</details>';
    }

}
