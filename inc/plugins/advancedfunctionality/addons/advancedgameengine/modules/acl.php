<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_Acl
{
    private const RIGHTS = [
        'engine.view',
        'engine.diagnostics',
        'engine.install',
        'engine.update',
        'engine.configure',
        'engine.service.manage',
        'engine.rollback',
        'engine.uninstall',
    ];

    public static function allows(string $right): bool
    {
        global $mybb;

        $uid = (int)($mybb->user['uid'] ?? 0);
        // AF only exposes its general permission. It cannot grant an AGE right.
        return in_array($right, self::RIGHTS, true)
            && $uid > 0 && !empty($mybb->usergroup['cancp'])
            && function_exists('is_super_admin') && is_super_admin($uid);
    }
}
