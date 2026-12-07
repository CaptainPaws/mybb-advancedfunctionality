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
            AF_AGE_View::notice($labels['maintenance_registration_failed']);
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
            AF_AGE_Cron::configure($instance);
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
        $table = new Table;
        $table->construct_header(self::label($labels, 'maintenance_heading'));
        $table->construct_header(self::label($labels, 'maintenance_state'));
        foreach ([
            'maintenance_schedule' => self::label($labels, 'maintenance_'.$summary['status']),
            'cron_last_run' => self::date($labels, $record['last_run'] ?? null),
            'maintenance_last_success' => self::date($labels, $record['last_success'] ?? null),
            'maintenance_next' => self::date($labels, $summary['next'] ?? null),
        ] as $key => $value) {
            $table->construct_cell(self::label($labels, $key));
            $table->construct_cell($value);
            $table->construct_row();
        }
        $table->output(self::label($labels, 'maintenance_heading'));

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
            self::cron($url, $summary, $labels);
        }
    }

    private static function cron(string $url, array $summary, array $labels): void
    {
        global $mybb;

        $cli = $summary['cli'] ?? [];
        $config = $summary['cron'] ?? [];
        $tid = $summary['tid'] ?? null;
        $observed = $cli['seen'] ?? null;
        $expectedSince = $observed ?? (($config['tid'] ?? null) === $tid ? ($config['configured'] ?? null) : null);
        $status = match (true) {
            is_int($expectedSince) && time() - $expectedSince > 135 * 60 => 'late',
            !is_int($observed) => 'unverified',
            ($cli['count'] ?? 0) >= 3 => 'regular',
            default => 'observed',
        };
        echo '<details><summary>'.self::label($labels, 'cron_heading').'</summary><p>'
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
        $uid = $config['snapshot']['context']['uid'] ?? null;
        $account = is_int($uid) && function_exists('posix_getpwuid') ? @posix_getpwuid($uid) : null;
        if (is_array($account) && ($account['uid'] ?? null) === $uid && is_string($account['name'] ?? null)) {
            echo '<p>'.self::label($labels, 'cron_account').' · <code>'.htmlspecialchars_uni($account['name']).'</code></p>';
        }

        echo '<form method="post" action="'.htmlspecialchars_uni($url).'"><input type="hidden" name="my_post_key" value="'
            .htmlspecialchars_uni($mybb->post_code).'"><p><button class="button" name="cron_configure" value="1">'
            .self::label($labels, 'cron_configure').'</button></p></form>';
        $command = AF_AGE_Cron::command($tid, $cli['binary'] ?? null);
        if ($command === null) {
            echo '<p>'.self::label($labels, 'AGE_CRON_UNAVAILABLE').'</p></details>';
            return;
        }

        echo '<p>'.self::label($labels, 'cron_requirements').'</p>';
        if (empty($cli['binary'])) {
            echo '<p>'.self::label($labels, 'cron_php_unknown').'</p>';
        }
        echo '<p>'.self::label($labels, 'cron_panel_help').' <code>'.AF_AGE_Cron::SCHEDULE.'</code></p>';
        foreach (['cron_command' => $command, 'cron_crontab' => AF_AGE_Cron::SCHEDULE.' '.$command] as $key => $value) {
            echo '<p><label>'.self::label($labels, $key).' <input type="text" size="72" readonly id="'.$key.'" value="'
                .htmlspecialchars_uni($value).'"></label> <button class="button" type="button" data-age-copy="'.$key.'">'
                .self::label($labels, 'workflow_copy').'</button></p>';
        }
        echo '<p>'.self::label($labels, 'cron_verify').'</p></details>';
        echo '<script>document.querySelectorAll("[data-age-copy]").forEach(function(button){'
            .'button.addEventListener("click",function(){const field=document.getElementById(button.dataset.ageCopy);'
            .'field.select();if(navigator.clipboard){navigator.clipboard.writeText(field.value).catch(function(){field.select();});}});});</script>';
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
