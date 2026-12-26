<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

final class AF_ACS_CheckLabels
{
    public static function locale(): string
    {
        global $mybb,$lang;
        $language = strtolower((string)(($lang->language ?? $mybb->user['language'] ?? '') ?: ($mybb->settings['bblanguage'] ?? 'english')));
        return str_starts_with($language,'russian') ? 'ru' : 'en';
    }

    public static function text(string $key): string
    {
        global $lang;
        $key = 'af_acs_check_'.strtolower($key);
        if (isset($lang->{$key})) return (string)$lang->{$key};
        static $labels = [];
        $locale = self::locale();
        $file = $locale === 'ru' ? 'russian' : 'english';
        $labels[$locale] ??= require __DIR__.'/../../languages/check_'.$file.'.php';
        return $labels[$locale][$key] ?? $labels[$locale]['af_acs_check_unavailable'];
    }

    public static function diagnostic(string $reason): string
    {
        return match ($reason) {
            'ACS_CHECK_ACCESS_DENIED','ACS_CHECK_CAPABILITY','ACS_CHECK_CONTEXT_UNAVAILABLE','ACS_CHECK_POLICY_UNSUPPORTED',
            'ACS_CHECK_KIND_UNSUPPORTED','ACS_CHECK_ACTION_UNAVAILABLE','ACS_CHECK_DEFINITION_UNAVAILABLE','ACS_CHECK_DEFINITION_STALE',
            'ACS_CHECK_COMPETENCY_UNAVAILABLE','ACS_CHECK_COMPETENCE_INVALID','ACS_CHECK_RANK_TOO_LOW',
            'ACS_CHECK_REQUIREMENT_UNMET','ACS_CHECK_REQUIREMENTS_INVALID','ACS_CHECK_DIFFICULTY_INVALID',
            'ACS_CHECK_DEGREES_INVALID','ACS_CHECK_BANDS_INVALID','ACS_GAMEPLAY_POLICY_UNKNOWN',
            'ACS_GAMEPLAY_POLICY_RUNTIME_UNAVAILABLE','ACS_GAMEPLAY_POLICY_CONFLICT' => $reason,
            'ACS_RULESET_CAPABILITY' => 'ACS_CHECK_CAPABILITY',
            default => 'ACS_CHECK_CONTEXT_UNAVAILABLE',
        };
    }
}
