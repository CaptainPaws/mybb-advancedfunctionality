<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/maintenance.php';

final class AF_AGE_MaintenanceView
{
    public static function register(array $labels): void
    {
        global $mybb;

        $csrf = $_POST['my_post_key'] ?? null;
        if ($mybb->request_method !== 'post' || AF_AGE_Configuration::instanceId() === null
            || !AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')
            || !AF_AGE_Acl::allows('engine.configure')
            || ($_POST['maintenance_register'] ?? null) !== '1' || !is_string($csrf) || !verify_post_check($csrf, true)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return;
        }
        try {
            AF_AGE_MaintenanceTask::register();
        } catch (Throwable) {
            $diagnostic = af_read_addon_lifecycle_diagnostic('advancedgameengine');
            AF_AGE_View::notice($labels['maintenance_registration_failed']
                .(isset($diagnostic['message']) ? ' '.$diagnostic['message'] : ''));
        }
    }

    public static function configureCron(?string $instance, array $labels): void
    {
        global $mybb;

        $csrf = $_POST['my_post_key'] ?? null;
        if ($mybb->request_method !== 'post' || $instance === null || !AF_AGE_State::afActive()
            || !af_is_addon_enabled('advancedgameengine') || !AF_AGE_Acl::allows('engine.configure')
            || ($_POST['cron_configure'] ?? null) !== '1' || !is_string($csrf) || !verify_post_check($csrf, true)) {
            AF_AGE_View::notice($labels['guard_request_denied']);
            return;
        }
        try {
            $path = $_POST['cron_php_path'] ?? null;
            if ($path !== null && (!is_string($path) || strlen($path) > 1024 || trim($path) === '')) {
                throw new RuntimeException('AGE_CRON_PHP_UNTRUSTED');
            }
            AF_AGE_Cron::configure($instance, $path === null ? null : trim($path));
        } catch (Throwable $error) {
            $code = $error->getMessage();
            AF_AGE_View::notice($labels[$code] ?? $labels['AGE_CRON_UNAVAILABLE']);
        }
    }

    public static function render(?string $instance, array $labels, ?string $url = null): void
    {
        global $mybb;

        $summary = AF_AGE_Maintenance::summary($instance);
        $record = $summary['record'] ?? [];
        AF_AGE_AdminUI::panel($labels, 'maintenance_heading', 'maintenance');
        AF_AGE_AdminUI::values($labels, [
            'maintenance_schedule' => AF_AGE_AdminUI::badge($labels, $summary['status'], 'maintenance_'.$summary['status']),
            'ui_cli' => self::label($labels, 'cron_'.self::cliStatus($summary)),
            'cron_last_run' => self::date($labels, $record['last_run'] ?? null),
            'maintenance_last_success' => self::date($labels, $record['last_success'] ?? null),
            'maintenance_next' => self::date($labels, $summary['next'] ?? null),
        ]);
        $notice = $record['notice'] ?? null;
        if (is_string($notice) && isset($labels['maintenance_notice_'.$notice])) {
            echo '<p class="notice">'.self::label($labels, 'maintenance_notice_'.$notice).'</p>';
        }
        if ($url !== null && $summary['status'] === 'UNREGISTERED' && AF_AGE_Acl::allows('engine.configure')) {
            echo '<form method="post" action="'.htmlspecialchars_uni($url).'"><input type="hidden" name="my_post_key" value="'
                .htmlspecialchars_uni($mybb->post_code).'"><p><button class="button" name="maintenance_register" value="1">'
                .self::label($labels, 'maintenance_register').'</button></p></form>';
        }
        if ($url !== null && AF_AGE_Acl::allows('engine.configure')) {
            self::cron($instance, $url, $summary, $labels);
        }
        echo '</section>';
    }

    public static function cliStatus(array $summary): string
    {
        $observed = $summary['cli']['seen'] ?? null;
        $config = $summary['cron'] ?? [];
        $expected = $observed ?? (($config['tid'] ?? null) === ($summary['tid'] ?? null) ? ($config['configured'] ?? null) : null);
        return match (true) {
            is_int($expected) && time() - $expected > 135 * 60 => 'late',
            !is_int($observed) => 'unverified',
            ($summary['cli']['count'] ?? 0) >= 3 => 'regular',
            default => 'observed',
        };
    }

    private static function cron(?string $instance, string $url, array $summary, array $labels): void
    {
        global $mybb;

        $cli = $summary['cli'] ?? [];
        $config = $summary['cron'] ?? [];
        $tid = $summary['tid'] ?? null;
        $observed = $cli['seen'] ?? null;
        $status = self::cliStatus($summary);
        echo '<details'.(isset($_POST['cron_configure']) ? ' open' : '').'><summary>'.self::label($labels, 'cron_heading').'</summary><p>'
            .self::label($labels, 'cron_intro').'</p><p>'.self::label($labels, 'cron_'.$status).' · '
            .self::date($labels, $observed).'</p>';
        $entry = $summary['record'] ?? [];
        $admission = $entry['admission'] ?? null;
        if (is_string($admission) && isset($labels[$admission])) {
            echo '<p>'.self::label($labels, 'guard_admission').' · '.self::label($labels, $admission).'</p>';
        }
        if (is_int($entry['deadlines']['external'] ?? null)) {
            echo '<p>'.self::label($labels, 'workflow_external_until').' · '
                .self::date($labels, $entry['deadlines']['external']).'</p>';
        }
        if ($tid === null) {
            echo '<p>'.self::label($labels, 'AGE_CRON_TASK_CHANGED').'</p></details>';
            return;
        }

        if (($config['tid'] ?? $tid) !== $tid) {
            echo '<p>'.self::label($labels, 'cron_id_changed').'</p>';
        }
        $setup = AF_AGE_Cron::setup($instance, $tid, $config);
        if (isset($setup['account'])) {
            echo '<p>'.self::label($labels, 'cron_account').' · <code>'.htmlspecialchars_uni($setup['account']).'</code></p>';
        }
        if (isset($setup['command'])) {
            echo '<p>'.self::label($labels, 'cron_ready').'</p>';
            self::instructions($setup['command'], $setup['account'], $labels);
        } else {
            echo '<p>'.self::label($labels, $setup['error']).'</p>';
            self::setupForm($url, $labels);
        }
        echo '<p>'.self::label($labels, 'cron_verify').'</p></details>';
    }

    private static function setupForm(string $url, array $labels): void
    {
        global $mybb;

        $start = '<form method="post" action="'.htmlspecialchars_uni($url).'"><input type="hidden" name="my_post_key" value="'
            .htmlspecialchars_uni($mybb->post_code).'">';
        $button = '<button class="button" name="cron_configure" value="1">';
        echo $start.'<p>'.$button.self::label($labels, 'cron_configure').'</button></p></form>'
            .'<details><summary>'.self::label($labels, 'cron_manual').'</summary><p>'.self::label($labels, 'cron_php_unknown').'</p>'
            .$start.'<p><label>'.self::label($labels, 'cron_php_path')
            .' <input type="text" name="cron_php_path" maxlength="1024" required></label> '
            .$button.self::label($labels, 'cron_check_path').'</button></p></form></details>';
    }

    private static function instructions(string $command, string $account, array $labels): void
    {
        echo '<h4>'.self::label($labels, 'cron_classic').'</h4><p>'.self::label($labels, 'cron_classic_help').'</p>';
        self::commandField('cron_crontab', AF_AGE_Cron::SCHEDULE.' '.$command, 'cron_copy_crontab', $labels);
        echo '<h4>'.self::label($labels, 'cron_visual').'</h4><p>'.self::label($labels, 'cron_visual_help').'</p>';
        self::commandField('cron_command', $command, 'cron_copy_command', $labels);

        $schedule = array_combine(['cron_minute', 'cron_hour', 'cron_day', 'cron_month', 'cron_weekday'], explode(' ', AF_AGE_Cron::SCHEDULE));
        $fields = $schedule + ['cron_account' => $account, 'cron_comment_label' => $labels['cron_comment']];
        echo '<dl>';
        foreach ($fields as $key => $value) {
            echo '<dt>'.self::label($labels, $key).'</dt><dd><code>'.htmlspecialchars_uni($value).'</code>'
                .($value === '*' ? ' · '.self::label($labels, 'cron_any') : '').'</dd>';
        }
        echo '</dl><script>document.querySelectorAll("[data-age-copy]").forEach(function(button){'
            .'button.addEventListener("click",function(){const field=document.getElementById(button.dataset.ageCopy);'
            .'field.select();if(navigator.clipboard){navigator.clipboard.writeText(field.value).catch(function(){field.select();});}});});</script>';
    }

    private static function commandField(string $id, string $command, string $copy, array $labels): void
    {
        echo '<p><label for="'.$id.'">'.self::label($labels, $id).'</label></p>'
            .'<textarea id="'.$id.'" rows="3" cols="80" style="max-width:100%" readonly>'.htmlspecialchars_uni($command).'</textarea>'
            .'<p><button class="button" type="button" data-age-copy="'.$id.'">'.self::label($labels, $copy).'</button></p>';
    }

    private static function date(array $labels, mixed $time): string
    {
        return is_int($time) && $time > 0 ? htmlspecialchars_uni(gmdate('Y-m-d H:i', $time).' UTC') : self::label($labels, 'empty_value');
    }

    private static function label(array $labels, string $key): string
    {
        return htmlspecialchars_uni($labels[$key] ?? $key);
    }
}
