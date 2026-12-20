<?php
declare(strict_types=1);

namespace ATF\Application;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Recovery
{
    /** Each provider must return a verified result or null. Never rewrite the saved choice. */
    public static function resolve(string $scope, array $providers): array
    {
        $order = match ($scope) {
            'resource' => ['requested', 'compatible', 'base'],
            'component' => ['requested', 'base'],
            'extension' => ['requested', 'disabled'],
            'build' => ['active', 'previous', 'system', 'legacy'],
            'family' => ['requested', 'base'],
            default => throw new \DomainException('atf.unknown_scope'),
        };
        require_once dirname(__DIR__).'/Runtime/Safety.php';
        $mode = \ATF\Runtime\Safety::mode();
        if ($mode !== 'normal' && $scope === 'extension') $order = ['disabled'];
        if ($mode === 'previous' && $scope === 'build') $order = ['previous','system','legacy'];
        if ($mode === 'base' && $scope !== 'extension') $order = $scope === 'build' ? ['system','legacy'] : ['base'];
        $id = null;
        foreach ($order as $key) {
            if (!isset($providers[$key])) continue;
            try {
                $value = $providers[$key]();
                if ($value !== null) {
                    return ['value' => $value, 'source' => $key, 'diagnosticId' => $id];
                }
            } catch (\Throwable $error) {
                // Do not expose exception messages, paths or private configuration.
            }
            $id ??= bin2hex(random_bytes(12));
            error_log("[ATF] {$id} unavailable {$scope}.{$key}");
        }
        return ['value' => null, 'source' => 'unavailable', 'diagnosticId' => $id];
    }
}
