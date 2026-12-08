<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/installer.php';

final class AF_AGE_InstallerAdmin
{
    private const POINTS = ['RESERVED' => 0, 'ACQUIRING' => 1, 'STAGED' => 2, 'VERIFIED' => 3,
        'PLACING' => 3, 'PLACED' => 4, 'ACTIVATION_PENDING' => 4, 'INSTALLED' => 6];
    private const CANCELLABLE = ['RESERVED', 'ACQUIRING', 'STAGED', 'VERIFIED'];

    public static function render(string $url, array $labels, bool $post): array
    {
        $result = $post ? self::handle() : [];
        $state = AF_AGE_Installer::dispatch('status');
        $stage = $state['stage'] ?? null;
        $code = $result['code'] ?? $state['code'];
        $installed = $stage === 'INSTALLED';
        $active = $installed || (!empty($state['active_present']) && in_array($stage, ['IDLE', 'CANCELLED'], true));
        $pending = $stage !== null && !$active && !in_array($stage, ['IDLE', 'CANCELLED'], true);
        $recovery = $code === 'INSTALL_RECOVERY' || !empty($state['recovery_required']);
        $canInstall = AF_AGE_Acl::allows('engine.install');

        echo '<div class="af-age-stack af-age-installer" data-af-age-installer data-url="'.AF_AGE_AdminUI::e($url)
            .'" data-stage="'.AF_AGE_AdminUI::e($stage ?? '').'" data-operation="'.AF_AGE_AdminUI::e($state['operation'] ?? '')
            .'" data-result-operation="'.AF_AGE_AdminUI::e($result['operation'] ?? '')
            .'" data-code="'.AF_AGE_AdminUI::e($code).'" data-received="'.(int)($state['received'] ?? 0).'" data-lost="'
            .self::text($labels, 'installer_connection_lost').'" data-paused="'.self::text($labels, 'installer_paused')
            .'" data-busy="'.self::text($labels, 'installer_working').'" tabindex="-1">';
        AF_AGE_AdminUI::panel($labels, 'installer_heading', 'installation');
        $message = match ($code) {
            'INSTALL_NO_RELEASES' => 'installer_no_published',
            'INSTALL_IDLE' => $active ? 'INSTALL_ALREADY_INSTALLED' : 'ENGINE_NOT_INSTALLED',
            default => $code,
        };
        echo '<p data-installer-feedback role="status" aria-live="polite">'.self::message($labels, $message).'</p>';

        if ($active) {
            self::installed($state, $labels, $installed);
        } elseif ($pending) {
            self::progress($state, $labels);
            if ($recovery) {
                echo '<p class="af-age-alert">'.self::text($labels, 'installer_recovery_help').'</p>';
            }
            if ($canInstall) {
                self::resume($url, $labels, $state, $recovery);
            }
        } elseif ($canInstall && $stage !== null) {
            self::sources($url, $labels, $result);
        }
        if ($stage === null || $pending || $active || $result !== []) {
            echo '<details><summary>'.self::text($labels, 'workflow_advanced').'</summary>';
            AF_AGE_AdminUI::values($labels, array_filter([
                'installer_server_code' => AF_AGE_AdminUI::e($code),
                'installer_operation_label' => isset($state['operation']) ? AF_AGE_AdminUI::e($state['operation']) : null,
                'first_release_id' => isset($state['release_id']) ? AF_AGE_AdminUI::e($state['release_id']) : null,
            ], static fn ($value): bool => $value !== null));
            echo '</details>';
        }
        echo '</section></div>';
        return ['active' => $active];
    }

    private static function handle(): array
    {
        $action = $_POST['installer_action'] ?? null;
        $upload = $_FILES['installer_zip'] ?? null;
        if (!is_string($action) || !in_array($action, ['list', 'begin', 'advance', 'cancel'], true)) {
            return ['code' => 'INSTALL_UPLOAD'];
        }
        return AF_AGE_Installer::dispatch($action, [
            'csrf' => $_POST['my_post_key'] ?? null, 'operation' => $_POST['installer_operation'] ?? null,
            'source' => $_POST['installer_source'] ?? null, 'tag' => $_POST['installer_tag'] ?? null,
        ], is_array($upload) ? $upload : []);
    }

    private static function sources(string $url, array $labels, array $result): void
    {
        $readiness = AF_AGE_Installer::dispatch('preflight');
        echo '<h4>'.self::text($labels, 'installer_requirements').'</h4>';
        $values = [];
        foreach (['environment', 'guard', 'crypto', 'policy', 'runtime'] as $item) {
            $code = $readiness['checks'][$item] ?? 'NOT_VERIFIED';
            $values['installer_check_'.$item] = $code === 'INSTALL_READY' ? AF_AGE_AdminUI::badge($labels, 'PASS')
                : self::message($labels, $code);
        }
        foreach ($readiness['sources'] ?? [] as $source => $code) {
            $values['installer_source_'.$source] = $code === 'INSTALL_READY' ? AF_AGE_AdminUI::badge($labels, 'PASS')
                : self::message($labels, $code);
        }
        AF_AGE_AdminUI::values($labels, $values);
        if (($readiness['code'] ?? null) !== 'INSTALL_READY') {
            echo '<p class="af-age-alert">'.self::message($labels, $readiness['code']).'</p>';
            $section = match ($readiness['code']) {
                'SECURITY_ADMISSION_DENIED', 'RELEASE_POLICY_STALE', 'RELEASE_POLICY_INVALID',
                'RELEASE_POLICY_ROLLBACK', 'INSTALL_PATH' => 'security',
                default => 'diagnostics',
            };
            if (AF_AGE_Acl::allows('engine.diagnostics') && $readiness['code'] !== 'INSTALL_ALREADY_INSTALLED') {
                echo AF_AGE_AdminUI::link(str_replace('do=installation', 'do='.$section, $url),
                    $labels[$section === 'security' ? 'workflow_open_security' : 'env_fix']);
            }
            return;
        }

        $online = ($readiness['sources']['online'] ?? null) === 'INSTALL_READY';
        $offline = ($readiness['sources']['offline'] ?? null) === 'INSTALL_READY';
        if ((!$online || !$offline) && AF_AGE_Acl::allows('engine.diagnostics')) {
            echo AF_AGE_AdminUI::link(str_replace('do=installation', 'do=diagnostics', $url), $labels['env_fix']);
        }
        $releases = array_values(array_filter($result['releases'] ?? [], static fn (array $release): bool => $release['complete']));
        $noRelease = isset($result['releases']) && !$releases;
        if ($online) {
            echo '<h4>'.self::text($labels, 'installer_source_online').'</h4><p>'
                .self::text($labels, 'installer_platform_target').'</p>';
            if ($releases) {
                self::releaseForm($url, $labels, $releases[0]['tag'], true);
                if (count($releases) > 1) {
                    echo '<details><summary>'.self::text($labels, 'installer_other_versions').'</summary>';
                    foreach (array_slice($releases, 1) as $release) {
                        self::releaseForm($url, $labels, $release['tag'], false);
                    }
                    echo '</details>';
                }
            } elseif (!$noRelease) {
                echo self::form($url).self::button($labels, 'list', 'installer_install', true, true).'</form>';
                echo self::form($url).self::button($labels, 'list', 'installer_list').'</form>';
            }
        }
        if ($noRelease && ($result['code'] ?? '') !== 'INSTALL_NO_RELEASES') {
            echo '<p>'.self::text($labels, 'installer_no_published').'</p>';
        }
        if ($offline) {
            echo '<details'.(!$online || $noRelease || (isset($result['code']) && !$releases && $result['code'] !== 'INSTALL_READY') ? ' open' : '')
                .'><summary>'.self::text($labels, 'installer_local').'</summary>'
                .'<p>'.self::text($labels, 'installer_zip_help').'</p>'.self::form($url)
                .'<input type="hidden" name="installer_source" value="offline">';
            self::upload($labels);
            echo self::button($labels, 'begin', 'installer_check_install', true).'</form></details>';
        }
    }

    private static function progress(array $state, array $labels): void
    {
        $done = self::POINTS[$state['stage']] ?? 0;
        echo '<h4>'.self::text($labels, 'installer_progress').'</h4><progress max="6" value="'.$done
            .'" aria-label="'.self::text($labels, 'installer_progress').'"></progress>';
        $version = $state['engine_version'] ?? $state['tag'];
        if (is_string($version)) {
            echo '<p>'.self::text($labels, 'first_engine_version').' · '.AF_AGE_AdminUI::e($version).'</p>';
        }
        echo '<p>'.self::text($labels, $state['source'] === 'offline' ? 'installer_local' : 'installer_source_online').'</p>';
        if ($state['stage'] === 'ACQUIRING') {
            echo '<p>'.AF_AGE_AdminUI::e(sprintf($labels['installer_files_received'], $state['received'])).'</p>';
        }
        echo '<ol class="af-age-stepper af-age-stepper-compact">';
        foreach (['prepare', 'receive', 'verify', 'place', 'activate', 'finish'] as $index => $step) {
            echo '<li'.($index === $done ? ' class="af-age-step-current" aria-current="step"' : '').'><span>'
                .($index + 1).'</span><strong>'.self::text($labels, 'installer_step_'.$step).'</strong>'
                .AF_AGE_AdminUI::badge($labels, $index < $done ? 'PASS' : ($index === $done ? 'PENDING' : 'NOT_VERIFIED')).'</li>';
        }
        echo '</ol>';
    }

    private static function resume(string $url, array $labels, array $state, bool $recovery): void
    {
        $hidden = '<input type="hidden" name="installer_operation" value="'.AF_AGE_AdminUI::e($state['operation']).'">';
        if (!$recovery) {
            echo self::form($url).$hidden;
            if ($state['source'] === 'offline' && $state['stage'] === 'ACQUIRING') {
                echo '<p>'.self::text($labels, 'installer_reselect').'</p>';
                self::upload($labels);
            }
            echo self::button($labels, 'advance', 'installer_continue', true).'</form>';
        }
        if (in_array($state['stage'], self::CANCELLABLE, true)) {
            echo self::form($url).$hidden.self::button($labels, 'cancel', 'installer_cancel').'</form>';
        }
    }

    private static function installed(array $state, array $labels, bool $installed): void
    {
        echo '<h4>'.self::text($labels, $installed ? 'installer_installed_title' : 'INSTALL_ALREADY_INSTALLED').'</h4>';
        if ($installed) {
            $version = $state['engine_version'] ?? $state['tag'];
            if (is_string($version)) {
                echo '<p>'.self::text($labels, 'first_engine_version').' · '.AF_AGE_AdminUI::e($version).'</p>';
            }
            echo '<p>'.self::text($labels, $state['source'] === 'offline' ? 'installer_local' : 'installer_source_online').'</p>'
                .'<p>'.self::text($labels, 'installer_checkpoint').'</p>'
                .'<p>'.self::text($labels, $state['diagnostic_run'] ? 'installer_run_recorded' : 'installer_run_needed').'</p>';
        }
        echo '<p>'.self::text($labels, 'installer_installed_admission').'</p>';
    }

    private static function releaseForm(string $url, array $labels, string $tag, bool $primary): void
    {
        echo self::form($url).'<input type="hidden" name="installer_source" value="online">'
            .'<input type="hidden" name="installer_tag" value="'.AF_AGE_AdminUI::e($tag).'">'
            .self::button($labels, 'begin', 'installer_install', $primary, false, $tag).'</form>';
    }

    private static function form(string $url): string
    {
        global $mybb;

        return '<form data-installer-form method="post" enctype="multipart/form-data" action="'.AF_AGE_AdminUI::e($url).'">'
            .'<input type="hidden" name="my_post_key" value="'.AF_AGE_AdminUI::e($mybb->post_code).'">';
    }

    private static function button(array $labels, string $action, string $label, bool $primary = false,
        bool $automatic = false, string $tag = ''): string
    {
        return '<button class="af-age-button'.($primary ? ' af-age-primary' : '').'" type="submit" name="installer_action" value="'
            .$action.'"'.($automatic ? ' data-installer-auto-list' : '').($primary ? ' data-installer-primary' : '').'>'
            .self::text($labels, $label).($tag === '' ? '' : ' '.AF_AGE_AdminUI::e($tag)).'</button>';
    }

    private static function upload(array $labels): void
    {
        echo '<label>'.self::text($labels, 'installer_zip')
            .' <input type="file" name="installer_zip" accept=".zip,application/zip" data-installer-file required></label>'
            .'<output data-installer-file-info aria-live="polite"></output><p>'
            .AF_AGE_AdminUI::e(sprintf($labels['installer_zip_limit'], AF_AGE_InstallerSource::ZIP_LIMIT)).'</p>';
    }

    private static function message(array $labels, string $code): string
    {
        return self::text($labels, isset($labels[$code]) ? $code : 'INSTALL_UNAVAILABLE');
    }

    private static function text(array $labels, string $key): string
    {
        return AF_AGE_AdminUI::t($labels, $key);
    }
}
