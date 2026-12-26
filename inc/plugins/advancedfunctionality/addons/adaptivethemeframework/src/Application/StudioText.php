<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class StudioText
{
    public static function label(string $key): string
    {
        return UI::e(self::raw($key));
    }

    public static function raw(string $key): string
    {
        global $lang;
        $field = str_starts_with($key,'reason_') ? 'atf_studio_'.$key : 'atf_studio_panel_'.$key;
        return (string)($lang->{$field} ?? $key);
    }

    public static function job(string $kind): string
    {
        global $lang;
        return UI::e((string)($lang->{'atf_studio_panel_job_'.$kind} ?? self::raw('job_unknown')));
    }

    public static function state(string $code): string
    {
        global $lang;
        $field = 'atf_studio_state_'.$code;
        return (string)($lang->{$field} ?? $code);
    }
}
