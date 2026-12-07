<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_GuardWorkflow
{
    public static function inspect(?string $instance, int $actor): array
    {
        $placement = AF_AGE_RuntimePlacement::discover($instance);
        $candidate = $placement['effective'] ?? [];
        $guard = AF_AGE_SecurityGuard::status($instance);
        $admission = AF_AGE_SecurityGuard::placementStatus($instance, $placement);
        $record = null;
        $step = 'hosting';
        try {
            if ($instance !== null) {
                $record = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance);
            }
            $step = self::step($instance, $actor, $placement, $candidate, $record ?? [], $guard, $admission);
        } catch (Throwable) {
            $step = 'hosting';
        }
        $guardRecord = $guard['record'] ?? [];
        $token = hash('sha256', serialize([$instance, $actor, $step, $candidate['profile'] ?? null,
            $candidate['fingerprint'] ?? null, $placement['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME]['fingerprint'] ?? null,
            $record['protection_revision'] ?? null, $record['results'][$candidate['profile'] ?? ''] ?? null,
            $record['journal'] ?? null, $record['protection_journal'] ?? null,
            $guardRecord['revision'] ?? null, $guardRecord['cleanup'] ?? null]));
        return compact('placement', 'candidate', 'guard', 'admission', 'record', 'step', 'token');
    }

    private static function step(?string $instance, int $actor, array $placement, array $candidate, array $record,
        array $guard, array $admission): string
    {
        if (!empty($record['protection_journal'])) {
            return 'recover_protection';
        }
        if (!empty($record['journal'])) {
            return 'recover_write';
        }
        $observations = $guard['record'] ?? [];
        if (($observations['cleanup'] ?? null) === 'PENDING') {
            if (($observations['source'] ?? null) === 'mybb_task' || $guard['status'] !== 'INCOMPLETE' || ($observations['evidence_until'] ?? 0) <= time()
                || ($observations['actor'] ?? null) !== $actor
                || ($candidate['profile'] ?? null) !== AF_AGE_RuntimePaths::EMBEDDED_RUNTIME) {
                return 'recover_http';
            }
            foreach ($observations['evidence']['routes'] ?? [] as $index => $route) {
                if ($route['method'] === 'auto' && !isset($observations['results'][$index])) {
                    return 'probe_http';
                }
            }
            return 'routes';
        }
        if ($placement['status'] === 'INCOMPATIBLE') {
            return 'incompatible';
        }
        if ($instance === null || empty($candidate['available'])) {
            return 'hosting';
        }
        if ($admission['status'] === 'VERIFIED') {
            return 'verified';
        }
        if (empty($candidate['prepared']) && !empty($candidate['exists'])) {
            return 'hosting';
        }
        $write = AF_AGE_RuntimeProtection::probeValid($record['results'][$candidate['profile']] ?? [], $candidate);
        if (empty($candidate['prepared'])) {
            return $write ? 'prepare' : 'write';
        }
        if ($candidate['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
            return $write ? 'private_evidence' : 'write_prepared';
        }
        if (AF_AGE_SecurityGuard::evidenceReusable($observations, $instance)) {
            return 'refresh_http';
        }
        return 'routes';
    }

    public static function advance(string $instance, int $actor, string $token, bool $fallback): string
    {
        $state = self::inspect($instance, $actor);
        if (!hash_equals($state['token'], $token)) {
            throw new RuntimeException('STATE_CHANGED');
        }
        $candidate = $state['candidate'];
        $record = $state['record'] ?? [];
        $guard = $state['guard']['record'] ?? [];
        $step = $state['step'];
        $profile = $candidate['profile'] ?? '';
        $fingerprint = $candidate['fingerprint'] ?? '';
        $input = ['profile' => $profile, 'fingerprint' => $fingerprint, 'revision' => $record['protection_revision'] ?? 'new'];
        if ($fallback) {
            if (!self::canFallback($state)) {
                throw new RuntimeException('STATE_CHANGED');
            }
            if (!empty($candidate['prepared'])) {
                AF_AGE_RuntimeProtection::change($instance, $actor, $input + ['action' => 'release', 'fallback' => true]);
            } else {
                AF_AGE_RuntimePlacement::chooseEmbedded($instance,
                    $state['placement']['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME]['fingerprint']);
            }
            return 'fallback';
        }

        match ($step) {
            'write', 'write_prepared' => AF_AGE_RuntimePlacement::probe($instance, $profile, $fingerprint, 'probe'),
            'prepare' => AF_AGE_RuntimeProtection::change($instance, $actor, $input + ['action' => 'prepare']),
            'recover_protection' => AF_AGE_RuntimeProtection::change($instance, $actor, $input + ['action' => 'recover']),
            'recover_write' => AF_AGE_RuntimePlacement::probe($instance, '', '', 'recover'),
            'recover_http' => AF_AGE_SecurityGuard::change('cleanup', $guard['revision'], $instance, $actor, []),
            'probe_http' => AF_AGE_SecurityGuard::change('probe', $guard['revision'], $instance, $actor, []),
            'refresh_http' => AF_AGE_SecurityGuard::change('refresh', $guard['revision'], $instance, $actor, []),
            default => throw new RuntimeException('STATE_CHANGED'),
        };
        return $step;
    }

    public static function automatic(string $instance, int $actor, string $token): string
    {
        if ($actor <= 0 || !AF_AGE_Acl::allows('engine.configure') || !AF_AGE_State::afActive()
            || !af_is_addon_enabled('advancedgameengine') || AF_AGE_Configuration::instanceId() !== $instance) {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $storage = new AF_AGE_GuardStorage();
        $result = $storage->locked(static function () use ($instance, $actor, $token, $storage): array {
            $state = self::inspect($instance, $actor);
            if (!hash_equals($state['token'], $token)) {
                throw new RuntimeException('STATE_CHANGED');
            }
            if (AF_AGE_RuntimeProtection::observePersistentBoundary($state, $storage)) {
                return ['result' => 'context_changed'];
            }
            if (!self::canCheckAutomatically($state)) {
                throw new RuntimeException('STATE_CHANGED');
            }
            // The same authorized transitions, at most one attempt each.
            foreach (['write', 'prepare', 'write_prepared'] as $localStep) {
                if ($state['step'] === $localStep) {
                    self::advance($instance, $actor, $state['token'], false);
                    $state = self::inspect($instance, $actor);
                }
            }
            if (($state['candidate']['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
                self::refreshPrivate($state, $storage);
            } else {
                if ($state['step'] === 'refresh_http' && self::hasAutomaticRoute($state)) {
                    self::advance($instance, $actor, $state['token'], false);
                    $state = self::inspect($instance, $actor);
                }
                if ($state['step'] === 'probe_http') {
                    self::advance($instance, $actor, $state['token'], false);
                }
            }
            $after = self::inspect($instance, $actor);
            if ($after['admission']['status'] === 'VERIFIED') {
                return ['result' => 'verified'];
            }
            return ['result' => match ($after['admission']['reason']) {
                'HTTP_EXPOSURE' => 'exposure',
                'PERSISTENT_BOUNDARY_CHANGED' => 'context_changed',
                'PROTECTION_PRIVATE_EVIDENCE', 'WORKFLOW_EVIDENCE_EXPIRED' =>
                    $after['step'] === 'private_evidence' ? 'boundary_required' : 'review',
                default => 'review',
            }];
        });
        return $result['result'];
    }

    public static function canCheckAutomatically(array $state): bool
    {
        return !empty($state['candidate']['available'])
            && (!empty($state['candidate']['prepared']) || in_array($state['step'], ['write', 'prepare'], true))
            && $state['admission']['reason'] !== 'HTTP_EXPOSURE'
            && in_array($state['step'], ['write', 'prepare', 'private_evidence', 'write_prepared', 'verified', 'routes',
                'probe_http', 'refresh_http'], true);
    }

    public static function hasAutomaticRoute(array $state): bool
    {
        foreach ($state['guard']['record']['evidence']['routes'] ?? [] as $route) {
            if ($route['method'] === 'auto') {
                return true;
            }
        }
        return false;
    }

    private static function refreshPrivate(array $state, AF_AGE_GuardStorage $storage): void
    {
        $candidate = $state['candidate'];
        if (($candidate['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
            && !empty($candidate['prepared']) && self::canCheckAutomatically($state)
            && ($state['guard']['record']['cleanup'] ?? null) !== 'PENDING') {
            AF_AGE_RuntimeProtection::refreshPrivateEvidence($state['record'] ?? [], $candidate, $storage);
        }
    }

    // Neither branch can prepare a directory or submit administrative evidence.
    public static function recheck(string $instance, int|AF_AGE_MaintenanceActor $actor): string
    {
        $system = $actor instanceof AF_AGE_MaintenanceActor ? $actor : null;
        if (($system !== null ? !$system->permits($instance) : $actor <= 0)
            || !AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')
            || AF_AGE_Configuration::instanceId() !== $instance) {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $state = self::inspect($instance, $system !== null ? 0 : $actor);
        if ($system !== null && ($state['candidate']['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
            && self::canCheckAutomatically($state)) {
            $storage = new AF_AGE_GuardStorage();
            $storage->locked(static function () use ($instance, $system, $storage): array {
                if ($system->permits($instance)) {
                    self::refreshPrivate(self::inspect($instance, 0), $storage);
                }
                return [];
            });
            $state = self::inspect($instance, 0);
        }
        $record = $state['record'] ?? [];
        $candidate = $state['candidate'];
        if (in_array($state['step'], ['write_prepared', 'verified'], true)
            && ($candidate['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
            && AF_AGE_RuntimeProtection::privateEvidenceCurrent($record, $candidate)) {
            $checked = $record['results'][$candidate['profile']]['checked'] ?? 0;
            if ($checked + AF_AGE_RuntimeProtection::TTL <= time() + ($system !== null ? AF_AGE_Maintenance::LEAD : 3600)) {
                AF_AGE_RuntimePlacement::probe($instance, $candidate['profile'], $candidate['fingerprint'], 'probe', $system);
                if ($system !== null) {
                    $result = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance)['results'][$candidate['profile']] ?? [];
                    return ($result['status'] ?? null) === 'PASS' && ($result['checked'] ?? 0) > $checked
                        ? 'LOCAL_RENEWED' : 'TEMPORARY';
                }
                return self::inspect($instance, $actor)['step'];
            }
        }
        if ($system !== null && ($candidate['profile'] ?? null) === AF_AGE_RuntimePaths::EMBEDDED_RUNTIME
            && !empty($candidate['prepared']) && in_array($state['step'], ['verified', 'refresh_http'], true)) {
            return AF_AGE_SecurityGuard::revalidateHttp($instance, $system);
        }
        return $state['step'];
    }

    public static function canFallback(array $state): bool
    {
        $embedded = $state['placement']['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME];
        return ($state['candidate']['profile'] ?? null) === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
            && !empty($state['candidate']['available']) && empty($embedded['exists']) && !empty($embedded['available'])
            && empty($state['record']['journal']) && empty($state['record']['protection_journal'])
            && ($state['guard']['record']['cleanup'] ?? null) !== 'PENDING'
            && (empty($state['candidate']['exists']) || !empty($state['candidate']['prepared']));
    }
}
