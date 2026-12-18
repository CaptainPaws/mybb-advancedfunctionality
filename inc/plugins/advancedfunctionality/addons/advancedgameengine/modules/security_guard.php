<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/configuration.php';
require_once __DIR__.'/state.php';
require_once __DIR__.'/runtime_protection.php';
require_once __DIR__.'/guard_markers.php';
require_once __DIR__.'/guard_probes.php';

final class AF_AGE_SecurityGuard
{
    public const ROLES = ['alias', 'default', 'backend', 'cdn', 'origin', 'proxy'];
    private const VERSION = 1;
    private const TTL = 86400;
    private const SESSION = 1800;

    public static function primary(): string
    {
        global $mybb;

        return self::base((string)($mybb->settings['bburl'] ?? ''));
    }

    private static function base(string $url): string
    {
        if (strlen($url) > 250 || !preg_match(
            '~\Ahttps?://(?:\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(?::[0-9]{1,5})?(?:/[a-zA-Z0-9._-]+)*/?\z~D',
            $url
        ) || preg_match('~/(?:\.|\.\.)(?:/|$)~', $url)) {
            throw new RuntimeException('ROUTE_INVALID');
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $port = $parts['port'] ?? null;
        $ip = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP);
        $hostname = preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\z/D', $host);
        if (($ip === false && !$hostname) || $port === 0) {
            throw new RuntimeException('ROUTE_INVALID');
        }
        $scheme = $parts['scheme'];
        $standard = $scheme === 'https' ? 443 : 80;
        return $scheme.'://'.$host.($port !== null && $port !== $standard ? ':'.$port : '')
            .rtrim($parts['path'] ?? '', '/');
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url);
        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private static function evidence(array $input, string $primary): array
    {
        $profile = $input['profile'];
        $required = match ($profile) {
            'apache' => ['apache'],
            'nginx' => ['nginx'],
            'combined' => ['nginx', 'apache'],
            default => throw new RuntimeException('TOPOLOGY_UNSUPPORTED'),
        };
        if (!in_array($input['source'], ['configuration', 'hoster'], true)
            || !self::reference($input['reference']) || $input['coverage'] !== '1'
            || !in_array($input['persistence'], ['persistent', 'reattest'], true)
            || ($input['apache_rule'] !== '' && !in_array($input['apache_rule'], ['directory', 'htaccess'], true))
            || (in_array('apache', $required, true) && $input['apache_rule'] === '')
            || (in_array('nginx', $required, true) && $input['nginx_rule'] !== 'exact_prefix')) {
            throw new RuntimeException('EVIDENCE_INCOMPLETE');
        }
        $inventory = $input['inventory'];
        if ($profile === 'combined' && $inventory['backend'] !== 'present') {
            throw new RuntimeException('EVIDENCE_INCOMPLETE');
        }
        $routes = [];
        $seen = [];
        $layers = [];
        $roles = [];
        $principal = [];
        $automatic = false;
        if (strlen($input['routes']) > 4800) {
            throw new RuntimeException('ROUTE_INVALID');
        }
        foreach (preg_split('/\r?\n/', trim($input['routes'])) as $line) {
            $fields = array_map('trim', explode('|', $line));
            if (count($fields) !== 5 || count($routes) >= 12) {
                throw new RuntimeException('ROUTE_INVALID');
            }
            [$layer, $role, $control, $protected, $method] = $fields;
            if (!in_array($layer, [...$required, 'cdn', 'proxy'], true)
                || !in_array($role, ['primary', ...self::ROLES], true)
                || !in_array($method, ['auto', 'manual'], true)) {
                throw new RuntimeException('ROUTE_INVALID');
            }
            $control = self::base($control);
            $protected = self::base($protected);
            $identity = $layer.'|'.$role.'|'.$protected;
            if ($control === $protected || self::origin($control) !== self::origin($protected) || isset($seen[$identity])) {
                throw new RuntimeException('ROUTE_INVALID');
            }
            $seen[$identity] = true;
            $layers[$layer] = true;
            $roles[$role] = true;
            if ($role === 'primary' && $protected === $control.AF_AGE_RuntimePaths::EMBEDDED_URL
                && preg_replace('~\Ahttps?://~', '', $control) === preg_replace('~\Ahttps?://~', '', $primary)) {
                $principal[parse_url($control, PHP_URL_SCHEME)] = true;
            }
            if ($method === 'auto') {
                if ($automatic || $role !== 'primary' || $control !== $primary || $protected !== $primary.AF_AGE_RuntimePaths::EMBEDDED_URL
                    || !str_starts_with($primary, 'https://')) {
                    throw new RuntimeException('PROBE_DESTINATION');
                }
                $automatic = true;
            }
            $routes[] = compact('layer', 'role', 'control', 'protected', 'method');
        }
        foreach ($inventory as $role => $choice) {
            if (!in_array($choice, ['present', 'absent'], true) || (($choice === 'present') !== isset($roles[$role]))) {
                throw new RuntimeException('EVIDENCE_INCOMPLETE');
            }
        }
        if (!isset($principal['http'], $principal['https'])
            || ($inventory['cdn'] === 'present') !== isset($layers['cdn'])
            || ($inventory['proxy'] === 'present') !== isset($layers['proxy'])
            || ($profile === 'combined' && !array_filter($routes, static fn ($route) =>
                $route['layer'] === 'apache' && $route['role'] === 'backend'))
            || array_diff($required, array_keys($layers))) {
            throw new RuntimeException('EVIDENCE_INCOMPLETE');
        }

        // Store only recognized codes and a bounded non-secret evidence reference.
        return [
            'profile' => $profile, 'source' => $input['source'], 'reference' => $input['reference'],
            'apache_rule' => $input['apache_rule'], 'nginx_rule' => $input['nginx_rule'] === 'exact_prefix' ? 'exact_prefix' : '',
            'persistence' => $input['persistence'], 'inventory' => $inventory, 'routes' => $routes,
        ];
    }

    private static function reference(string $reference): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9._#-]{0,79}\z/D', $reference) === 1;
    }

    private static function fingerprint(string $instance, string $primary, array $context, array $evidence): string
    {
        $prepared = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance) ?? [];
        $placement = AF_AGE_RuntimePaths::discover($instance, $prepared['prepared'] ?? null);
        $rule = AF_AGE_RuntimeProtection::ruleFingerprint($prepared, AF_AGE_RuntimePaths::embedded());
        return hash('sha256', serialize([self::VERSION, AF_AGE_RuntimePaths::VERSION, AF_AGE_RuntimeProtection::VERSION, $instance,
            $prepared['prepared'] ?? null, $rule,
            $placement['context'], $placement['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME]['fingerprint'] ?? null,
            AF_AGE_RuntimePaths::EMBEDDED_RUNTIME, AF_AGE_RuntimePaths::embedded(), $primary, $context, $evidence]));
    }

    public static function status(?string $instance): array
    {
        try {
            $record = (new AF_AGE_GuardStorage())->read();
            if ($record === null) {
                return ['status' => 'NOT_VERIFIED', 'reason' => 'NO_ATTESTATION', 'record' => null];
            }
            if ($record['version'] !== self::VERSION) {
                return ['status' => 'STALE', 'reason' => 'ATTESTATION_STALE', 'record' => null];
            }
            $status = $record['status'];
            $reason = $record['reason'];
            if ($record['instance'] !== $instance && $status !== 'VERIFIED') {
                return ['status' => 'BLOCKED', 'reason' => 'STATE_CHANGED', 'record' => null];
            }
            if ($status === 'INCOMPLETE' && $record['started'] + self::SESSION <= time()) {
                $status = 'BLOCKED';
                $reason = 'CHECK_EXPIRED';
            }
            if ($status === 'VERIFIED') {
                $status = 'STALE';
                $reason = 'ATTESTATION_STALE';
                try {
                    if (self::valid($record, $instance)) {
                        $status = 'VERIFIED';
                        $reason = 'HTTP_VERIFIED';
                    }
                } catch (Throwable) {
                    // An unverifiable current path or owner invalidates the previous attestation.
                }
            }
            return compact('status', 'reason', 'record');
        } catch (Throwable) {
            return ['status' => 'BLOCKED', 'reason' => 'STORAGE_OR_CONTEXT', 'record' => $record ?? null];
        }
    }

    public static function placementStatus(?string $instance, array $placement): array
    {
        $candidate = $placement['effective'];
        if ($instance === null || empty($candidate['available'])) {
            return ['status' => 'BLOCKED', 'reason' => 'PLACEMENT_SCOPE', 'record' => null];
        }
        try {
            $record = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance);
            if (($record['journal'] ?? null) !== null || ($record['protection_journal'] ?? null) !== null) {
                return ['status' => 'BLOCKED', 'reason' => 'PLACEMENT_CLEANUP_REQUIRED', 'record' => null];
            }
            $result = $record['results'][$candidate['profile']] ?? null;
            if ($result !== null && empty($candidate['prepared']) && ($result['fingerprint'] ?? null) !== $candidate['fingerprint']) {
                return ['status' => 'STALE', 'reason' => 'PLACEMENT_CHANGED', 'record' => null];
            }
            if ($result !== null && ($result['status'] ?? null) !== 'PASS') {
                return ['status' => 'BLOCKED', 'reason' => 'PLACEMENT_WRITE_FAILED', 'record' => null];
            }
        } catch (Throwable) {
            return ['status' => 'BLOCKED', 'reason' => 'PLACEMENT_STATE_INVALID', 'record' => null];
        }
        if ($candidate['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
            return AF_AGE_AdmissionPolicy::describe(AF_AGE_RuntimeProtection::privateStatus($record ?? [], $candidate),
                $candidate, $record);
        }
        $embedded = self::status($instance);
        if ($embedded['status'] === 'VERIFIED' && empty($candidate['prepared'])) {
            return ['status' => 'NOT_VERIFIED', 'reason' => 'PROTECTION_EXISTING_UNBOUND', 'record' => null];
        }
        return AF_AGE_AdmissionPolicy::describe($embedded, $candidate, $record);
    }

    // Future consumers must also enforce their own ABI, release, identity and transport requirements.
    public static function admission(): array
    {
        $placement = null;
        try {
            $active = AF_AGE_State::afActive() && af_is_addon_enabled('advancedgameengine');
            $instance = $active ? AF_AGE_Configuration::instanceId() : null;
            $placement = $active ? AF_AGE_RuntimePlacement::discover($instance) : null;
            $state = $active ? self::placementStatus($instance, $placement)
                : ['status' => 'BLOCKED', 'reason' => 'ADDON_INACTIVE'];
            if ($state['status'] === 'VERIFIED') {
                require_once __DIR__.'/maintenance_task.php';
                $diagnostic = af_read_addon_lifecycle_diagnostic('advancedgameengine');
                if (($diagnostic['stage'] ?? '') === 'task_sync:'.AF_AGE_MaintenanceTask::FILE
                    || !AF_AGE_MaintenanceTask::shimCurrent() || AF_AGE_MaintenanceTask::task() === null) {
                    $state = ['status' => 'BLOCKED', 'reason' => 'MAINTENANCE_TASK_UNAVAILABLE'];
                }
            }
        } catch (Throwable) {
            $state = ['status' => 'BLOCKED', 'reason' => 'STORAGE_OR_CONTEXT'];
        }
        $allowed = $state['status'] === 'VERIFIED';
        return [
            'guard' => $state['status'], 'reason' => $state['reason'],
            'policy_version' => AF_AGE_AdmissionPolicy::VERSION,
            'evidence_profile' => $allowed ? ($state['evidence_profile'] ?? null) : null,
            'profile' => $placement['effective']['profile'] ?? null,
            'path' => $allowed ? ($placement['effective']['canonical'] ?? null) : null, 'install' => $allowed,
            'activate' => $allowed, 'launch' => $allowed, 'revoke_service_permit' => !$allowed,
        ];
    }

    private static function valid(array $record, ?string $instance): bool
    {
        return $instance !== null && $record['instance'] === $instance && is_string($record['fingerprint'] ?? null)
            && $record['version'] === self::VERSION && $record['expires'] > time()
            && $record['cleanup'] === 'COMPLETE' && $record['objects'] === []
            && hash_equals($record['fingerprint'],
                self::fingerprint($instance, self::primary(), AF_AGE_GuardMarkers::context(), $record['evidence']));
    }

    public static function evidenceReusable(?array $record, string $instance): bool
    {
        $reusable = ($record['status'] ?? null) === 'VERIFIED'
            || (($record['status'] ?? null) === 'BLOCKED'
                && in_array($record['reason'] ?? null, ['CHECK_CANCELLED', 'MARKER_CREATE_FAILED'], true));
        if (!$reusable || ($record['instance'] ?? null) !== $instance
            || ($record['cleanup'] ?? null) !== 'COMPLETE' || !empty($record['objects'])
            || !is_int($record['evidence_since'] ?? null) || $record['evidence_since'] > time()
            || ($record['evidence_until'] ?? 0) !== $record['evidence_since'] + AF_AGE_RuntimeProtection::EVIDENCE_TTL
            || $record['evidence_until'] <= time() || !is_string($record['evidence_fingerprint'] ?? null)) {
            return false;
        }
        try {
            return hash_equals($record['evidence_fingerprint'],
                self::fingerprint($instance, self::primary(), AF_AGE_GuardMarkers::context(), $record['evidence']));
        } catch (Throwable) {
            return false;
        }
    }

    public static function revalidateHttp(string $instance, AF_AGE_MaintenanceActor $actor): string
    {
        if (!$actor->permits($instance)) {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $storage = new AF_AGE_GuardStorage();
        $outcome = $storage->locked(static function (?array $record) use ($storage, $instance, $actor): array {
            $placement = AF_AGE_RuntimePlacement::record($storage, $instance) ?? [];
            $binding = $placement['prepared'] ?? [];
            $effective = AF_AGE_RuntimePaths::discover($instance, $binding)['effective'];
            if (!$actor->permits($instance) || empty($effective['prepared'])
                || $effective['profile'] !== AF_AGE_RuntimePaths::EMBEDDED_RUNTIME
                || !empty($placement['journal']) || !empty($placement['protection_journal'])
                || ($record['status'] ?? null) !== 'VERIFIED' || !self::evidenceReusable($record, $instance)) {
                return ['result' => 'EXTERNAL'];
            }
            $automatic = null;
            $manual = false;
            foreach ($record['evidence']['routes'] as $index => $route) {
                if ($route['method'] !== 'auto') {
                    $manual = true;
                    continue;
                }
                if ($automatic !== null) {
                    return ['result' => 'MANUAL_ROUTES'];
                }
                $automatic = $index;
            }
            if ($automatic === null) {
                return ['result' => 'MANUAL_ROUTES'];
            }
            $now = time();
            $until = $record['results'][$automatic]['until'] ?? $record['expires'];
            if ($until > $now + AF_AGE_Maintenance::LEAD) {
                return ['result' => $manual && $record['expires'] <= $now + AF_AGE_Maintenance::LEAD
                    ? 'MANUAL_ROUTES' : 'CURRENT'];
            }
            if (($record['evidence_until'] ?? 0) <= $now) {
                return ['result' => 'EXTERNAL'];
            }
            return ['result' => self::runHttpMaintenance($record, $automatic, $manual, $storage)];
        });
        return $outcome['result'];
    }

    private static function runHttpMaintenance(array $prior, int $index, bool $manual, AF_AGE_GuardStorage $storage): string
    {
        // Keep the original observations in memory. An interrupted write leaves
        // the persisted marker journal closed until a user reconciles it.
        $session = $prior;
        $session['id'] = bin2hex(random_bytes(16));
        $session['revision'] = bin2hex(random_bytes(16));
        $session['started'] = time();
        $session['status'] = 'INCOMPLETE';
        $session['reason'] = 'MAINTENANCE_HTTP';
        $session['cleanup'] = 'PENDING';
        $session['source'] = 'mybb_task';
        $session['expires'] = 0;
        $session['results'] = [];
        $storage->save($session);

        $checks = [];
        try {
            AF_AGE_GuardMarkers::create($session, $storage);
            AF_AGE_GuardMarkers::assertIntact($session);
            $checks = AF_AGE_GuardProbes::run($session['evidence']['routes'][$index], $session['primary'], $session['id']);
        } catch (Throwable) {
            $checks = [];
        }
        $exposed = false;
        foreach ($checks as $check) {
            if (is_array($check) && in_array($check['status'], ['MARKER_EXPOSED', 'LISTING_EXPOSED', 'CONTENT_EXPOSED'], true)) {
                $exposed = true;
                break;
            }
        }
        if ($exposed) {
            $session['results'][$index] = ['source' => 'mybb_task', 'checks' => $checks];
        }
        $session['reason'] = $exposed ? 'HTTP_EXPOSURE' : 'MAINTENANCE_HTTP';
        self::close($session, $storage);
        if ($exposed || $session['cleanup'] !== 'COMPLETE') {
            return $exposed ? 'EXPOSURE' : 'RECOVERY';
        }
        if (!self::evidenceReusable($prior, $prior['instance'])) {
            return 'EXTERNAL';
        }

        $prior['revision'] = $session['revision'];
        if (!AF_AGE_GuardProbes::confirms($checks)) {
            // Restore only the same evidence with its original deadlines.
            $storage->save($prior);
            return 'TEMPORARY';
        }

        $now = time();
        $prior['results'][$index] = ['source' => 'mybb_task', 'checks' => $checks,
            'until' => min($now + self::TTL, $prior['evidence_until'])];
        $expires = $prior['evidence_until'];
        foreach ($prior['evidence']['routes'] as $routeIndex => $unused) {
            $expires = min($expires, $prior['results'][$routeIndex]['until'] ?? $prior['expires']);
        }
        $prior['expires'] = $expires;
        $prior['maintenance_checked'] = $now;
        $storage->save($prior);
        return $manual ? 'HTTP_PARTIAL' : 'HTTP_RENEWED';
    }

    public static function change(string $action, string $revision, ?string $instance, int $actor, array $input): array
    {
        if ($instance === null || $actor <= 0) {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $storage = new AF_AGE_GuardStorage();
        return $storage->locked(static function (?array $record) use ($storage, $action, $revision, $instance, $actor, $input): array {
            if ($revision !== ($record['revision'] ?? 'new')) {
                throw new RuntimeException('STATE_CHANGED');
            }
            if (in_array($action, ['start', 'refresh'], true)) {
                if (!empty($record['objects']) || ($record['cleanup'] ?? '') === 'PENDING') {
                    throw new RuntimeException('CLEANUP_REQUIRED');
                }
                $placement = AF_AGE_RuntimePlacement::record($storage, $instance);
                if (($placement['journal'] ?? null) !== null || ($placement['protection_journal'] ?? null) !== null) {
                    throw new RuntimeException('PLACEMENT_CLEANUP_REQUIRED');
                }
                $binding = $placement['prepared'] ?? null;
                if ($binding !== null && ($binding['profile'] !== AF_AGE_RuntimePaths::EMBEDDED_RUNTIME
                    || empty(AF_AGE_RuntimePaths::discover($instance, $binding)['effective']['prepared']))) {
                    throw new RuntimeException('PROTECTION_BINDING_CHANGED');
                }
                $primary = self::primary();
                $context = AF_AGE_GuardMarkers::context();
                if ($action === 'refresh' && ($binding === null || !self::evidenceReusable($record, $instance))) {
                    throw new RuntimeException('WORKFLOW_EVIDENCE_EXPIRED');
                }
                $evidence = $action === 'refresh' ? $record['evidence'] : self::evidence($input, $primary);
                $since = $action === 'refresh' ? $record['evidence_since'] : time();
                if (isset($placement['apache_rule']) && $evidence['apache_rule'] !== 'htaccess') {
                    throw new RuntimeException('PROTECTION_APACHE_EVIDENCE');
                }
                $record = [
                    'version' => self::VERSION, 'instance' => $instance, 'actor' => $actor, 'primary' => $primary,
                    'id' => bin2hex(random_bytes(16)), 'revision' => bin2hex(random_bytes(16)),
                    'status' => 'INCOMPLETE', 'reason' => 'CHECK_PENDING', 'started' => time(), 'expires' => 0,
                    'cleanup' => 'PENDING', 'context' => $context,
                    'placement' => ['version' => AF_AGE_RuntimePaths::VERSION,
                        'profile' => AF_AGE_RuntimePaths::EMBEDDED_RUNTIME, 'path' => AF_AGE_RuntimePaths::embedded()],
                    'evidence' => $evidence, 'evidence_since' => $since,
                    'evidence_until' => $since + AF_AGE_RuntimeProtection::EVIDENCE_TTL,
                    'evidence_fingerprint' => self::fingerprint($instance, $primary, $context, $evidence),
                    'objects' => [], 'results' => [],
                ];
                if ($revision === 'new') {
                    $storage->initialize();
                }
                $storage->save($record);
                try {
                    AF_AGE_GuardMarkers::create($record, $storage);
                } catch (Throwable) {
                    $record['reason'] = 'MARKER_CREATE_FAILED';
                    self::close($record, $storage);
                }
                return $record;
            }

            if ($record === null || $record['version'] !== self::VERSION || $record['instance'] !== $instance) {
                throw new RuntimeException('STATE_CHANGED');
            }
            $record['revision'] = bin2hex(random_bytes(16));
            if (in_array($action, ['cleanup', 'invalidate', 'exposure'], true)) {
                $record['reason'] = match ($action) {
                    'invalidate' => 'INVALIDATED',
                    'exposure' => 'HTTP_EXPOSURE',
                    default => in_array($record['reason'], ['HTTP_EXPOSURE', 'INVALIDATED', 'MAINTENANCE_HTTP'], true)
                        ? $record['reason'] : 'CHECK_CANCELLED',
                };
                self::close($record, $storage);
                return $record;
            }
            if (($record['source'] ?? null) === 'mybb_task' || $record['status'] !== 'INCOMPLETE' || $record['actor'] !== $actor
                || $record['started'] + self::SESSION <= time() || $record['primary'] !== self::primary()) {
                throw new RuntimeException('STATE_CHANGED');
            }

            AF_AGE_GuardMarkers::assertIntact($record);
            if ($action === 'probe') {
                foreach ($record['evidence']['routes'] as $index => $route) {
                    if ($route['method'] === 'auto' && !isset($record['results'][$index])) {
                        $record['results'][$index] = ['source' => 'automatic', 'checks' => AF_AGE_GuardProbes::run($route, $record['primary'], $record['id'])];
                        $storage->save($record);
                        foreach ($record['results'][$index]['checks'] as $check) {
                            if (is_array($check) && in_array($check['status'], ['MARKER_EXPOSED', 'LISTING_EXPOSED', 'CONTENT_EXPOSED'], true)) {
                                $record['reason'] = 'HTTP_EXPOSURE';
                                self::close($record, $storage);
                                break;
                            }
                        }
                        return $record;
                    }
                }
                throw new RuntimeException('STATE_CHANGED');
            }

            if ($action !== 'finish' || ($record['evidence_until'] ?? 0) <= time()) {
                throw new RuntimeException('STATE_CHANGED');
            }
            self::manual($record, $input['observations']);
            foreach ($record['evidence']['routes'] as $index => $route) {
                $result = $record['results'][$index] ?? [];
                if (isset($result['redirect'])) {
                    $result = $record['results'][$result['redirect']] ?? [];
                }
                if (!AF_AGE_GuardProbes::confirms($result['checks'] ?? [])) {
                    throw new RuntimeException('COVERAGE_INCOMPLETE');
                }
            }

            $record['reason'] = 'CHECK_CANCELLED';
            self::close($record, $storage);
            if ($record['cleanup'] === 'COMPLETE') {
                $context = AF_AGE_GuardMarkers::context();
                if ($context !== $record['context']) {
                    throw new RuntimeException('STATE_CHANGED');
                }
                $record['status'] = 'VERIFIED';
                $record['reason'] = 'HTTP_VERIFIED';
                $record['verified'] = time();
                $record['expires'] = min($record['verified'] + self::TTL, $record['evidence_until'] ?? 0);
                foreach ($record['results'] as &$result) {
                    $result['until'] = $record['expires'];
                }
                unset($result);
                $record['fingerprint'] = self::fingerprint($instance, $record['primary'], $context, $record['evidence']);
                $storage->save($record);
            }
            return $record;
        });
    }

    private static function close(array &$record, AF_AGE_GuardStorage $storage): void
    {
        $record['status'] = 'BLOCKED';
        $record['expires'] = 0;
        $storage->save($record); // Revoke before starting cleanup, even if the request is interrupted.
        if (AF_AGE_GuardMarkers::cleanup($record, $storage)) {
            $record['cleanup'] = 'COMPLETE';
        } else {
            $record['cleanup'] = 'PENDING';
            $record['cleanup_error'] = 'CLEANUP_REQUIRED';
        }
        if ($record['cleanup'] === 'COMPLETE') {
            unset($record['cleanup_error']);
        }
        $storage->save($record);
    }

    private static function manual(array &$record, string $observations): void
    {
        if (strlen($observations) > 2500) {
            throw new RuntimeException('COVERAGE_INCOMPLETE');
        }
        $seen = [];
        foreach (preg_split('/\r?\n/', trim($observations), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $fields = array_map('trim', explode('|', $line));
            [$number, $reference] = array_pad($fields, 2, '');
            if (!preg_match('/\A(?:[1-9]|1[0-2])\z/D', $number) || !self::reference($reference) || isset($seen[$number])) {
                throw new RuntimeException('COVERAGE_INCOMPLETE');
            }
            $seen[$number] = true;
            $index = (int)$number - 1;
            $route = $record['evidence']['routes'][$index] ?? null;
            if ($route === null || $route['method'] !== 'manual') {
                throw new RuntimeException('COVERAGE_INCOMPLETE');
            }
            $result = ['source' => 'manual', 'reference' => $reference];
            if (count($fields) === 3 && preg_match('/\Aredirect:([1-9]|1[0-2])\z/D', $fields[2], $match)) {
                $target = (int)$match[1] - 1;
                $destination = $record['evidence']['routes'][$target] ?? [];
                if (!str_starts_with($route['control'], 'http://') || ($destination['layer'] ?? '') !== $route['layer']
                    || ($destination['role'] ?? '') !== $route['role']
                    || ($destination['control'] ?? '') !== 'https://'.substr($route['control'], 7)
                    || ($destination['protected'] ?? '') !== 'https://'.substr($route['protected'], 7)) {
                    throw new RuntimeException('COVERAGE_INCOMPLETE');
                }
                $result['redirect'] = $target;
            } else {
                if (count($fields) !== 8 || $fields[2] !== 'MATCH') {
                    throw new RuntimeException('COVERAGE_INCOMPLETE');
                }
                $result['checks']['control'] = ['status' => 'CONTROL_MATCH', 'http' => 200];
                foreach (['root', 'slash', 'flat', 'json', 'binary'] as $position => $key) {
                    $http = $fields[$position + 3];
                    if (!in_array($http, ['403', '404'], true)) {
                        throw new RuntimeException('COVERAGE_INCOMPLETE');
                    }
                    $result['checks'][$key] = ['status' => 'DENIAL_OBSERVED', 'http' => (int)$http];
                }
            }
            $record['results'][$index] = $result;
        }
    }
}
