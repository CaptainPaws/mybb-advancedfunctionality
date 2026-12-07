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
