<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_FirstRunSummary
{
    public static function read(?string $instance): ?array
    {
        if ($instance === null || !AF_AGE_Acl::allows('engine.diagnostics')) {
            return null;
        }
        try {
            $result = (new AF_AGE_GuardStorage())->readFirstRun();
            return ($result['instance'] ?? null) === $instance
                && ($result['steps']['version']['status'] ?? null) === 'OK' ? $result : null;
        } catch (Throwable) {
            return null;
        }
    }
}
