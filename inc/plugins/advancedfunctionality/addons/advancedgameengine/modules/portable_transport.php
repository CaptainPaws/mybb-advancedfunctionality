<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/acl.php';
require_once __DIR__.'/security_guard.php';
require_once __DIR__.'/portable_release.php';
require_once __DIR__.'/portable_protocol.php';
require_once __DIR__.'/portable_process.php';

final class AF_AGE_PortableTransport
{
    use AF_AGE_PortableProcess;

    private const ERRORS = ['PROCESS_UNAVAILABLE', 'ENGINE_NOT_INSTALLED', 'ENGINE_NOT_TRUSTED',
        'SECURITY_ADMISSION_DENIED', 'ABI_INCOMPATIBLE', 'PROCESS_START_FAILED', 'PROCESS_TIMEOUT',
        'OUTPUT_LIMIT_EXCEEDED', 'INVALID_REQUEST', 'INVALID_RESPONSE', 'PROTOCOL_MISMATCH',
        'REQUEST_ID_MISMATCH', 'TRANSPORT_FAILURE', 'UNKNOWN_DELIVERY_OUTCOME', 'MANAGEMENT_MODE_UNAVAILABLE', 'MANAGEMENT_RUN_REQUIRED'];

    public static function version(string $postKey): array
    {
        return self::dispatch('version', $postKey);
    }

    public static function diagnostics(string $postKey): array
    {
        return self::dispatch('diagnostics', $postKey);
    }

    public static function capabilities(string $postKey): array
    {
        return self::dispatch('capabilities', $postKey);
    }

    public static function echo(string $postKey, string $message): array
    {
        return self::dispatch('execute', $postKey, $message);
    }

    private static function dispatch(string $command, string $postKey, ?string $message = null, ?string $expected = null, bool $diagnostic = false, ?string $operation = null): array
    {
        $delivery = 'NOT_STARTED';
        try {
            $instance = self::authorize($postKey);
            $request = $message === null ? null : AF_AGE_PortableProtocol::request($message);
            $storage = new AF_AGE_GuardStorage();
            return $storage->locked(static function () use ($storage, $instance, $command, $request, $postKey, $expected, $diagnostic, $operation, &$delivery): array {
                if (!$diagnostic && AF_AGE_Configuration::requestedMode() !== AF_AGE_Configuration::PORTABLE) {
                    throw new RuntimeException('MANAGEMENT_MODE_UNAVAILABLE');
                }
                [$admission, $release] = self::candidate($storage, true, $operation);
                if (!$diagnostic) {
                    AF_AGE_ReleaseManifest::require(self::diagnosticStatus($storage->readFirstRun(), $instance,
                        self::identity($release), self::context($storage, $admission)) === 'MANAGEMENT_RUN_OK',
                        'MANAGEMENT_RUN_REQUIRED');
                }
                if ($expected !== null && !hash_equals($expected, $release['identity'])) {
                    return self::failure('ENGINE_NOT_TRUSTED', $delivery);
                }

                // Persist the single slot before spawning. A fatal interruption or
                // unconfirmed termination cannot silently open another slot.
                $previousAbort = ignore_user_abort(true);
                try {
                    $storage->savePortableSlot(['state' => 'RESERVED', 'instance' => $instance,
                        'release' => $release['manifest']['release_id'], 'reserved_at' => time()]);
                    try {
                        if (self::authorize($postKey) !== $instance || AF_AGE_SecurityGuard::admission() !== $admission
                            || (!$diagnostic && AF_AGE_Configuration::requestedMode() !== AF_AGE_Configuration::PORTABLE)) {
                            return self::failure('SECURITY_ADMISSION_DENIED', $delivery);
                        }
                        AF_AGE_PortableRelease::recheck($release);
                        if (time() > $release['valid_until'] || !is_executable($release['program'])) {
                            return self::failure('ENGINE_NOT_TRUSTED', $delivery);
                        }
                        $delivery = 'UNKNOWN';
                        $process = self::run($release['program'], $command, $release['directory'], $request['stdin'] ?? '');
                        if (!$process['started']) {
                            $delivery = 'NOT_STARTED';
                        }
                        if ($process['code'] !== 'OK') {
                            return self::failure($process['code'], $delivery);
                        }
                        $result = AF_AGE_PortableProtocol::response($command, $process['stdout'], $release['manifest'], $request);
                        $delivery = 'RESPONSE';
                        return $result;
                    } finally {
                        if ($delivery === 'NOT_STARTED' || !empty($process['stopped'])) {
                            $storage->savePortableSlot(['state' => 'IDLE']);
                        }
                    }
                } finally {
                    ignore_user_abort((bool)$previousAbort);
                }
            });
        } catch (Throwable $error) {
            $code = self::errorCode($error);
            return self::failure($code, $code === 'UNKNOWN_DELIVERY_OUTCOME' ? 'UNKNOWN' : $delivery);
        }
    }

    public static function preflight(): array
    {
        try {
            self::checkAccess();
            $storage = new AF_AGE_GuardStorage();
            return $storage->locked(static function () use ($storage): array {
                [$admission, $release] = self::candidate($storage, false);
                return ['status' => 'READY', 'release' => self::identity($release), 'context' => self::context($storage, $admission)];
            });
        } catch (Throwable $error) {
            $code = self::errorCode($error);
            return self::failure($code, $code === 'UNKNOWN_DELIVERY_OUTCOME' ? 'UNKNOWN' : 'NOT_STARTED');
        }
    }

    public static function firstDiagnostics(string $postKey, ?string $operation = null): array
    {
        try {
            $instance = self::authorize($postKey);
            $storage = new AF_AGE_GuardStorage();
            return $storage->locked(static function () use ($storage, $postKey, $instance, $operation): array {
                [$admission, $release] = self::candidate($storage, true, $operation);
                $start = hrtime(true);
                $steps = [];
                $result = [];
                foreach (['version', 'capabilities', 'diagnostics', 'execute'] as $command) {
                    $before = hrtime(true);
                    $result = self::dispatch($command, $postKey, $command === 'execute' ? 'AFE diagnostic' : null, $release['identity'], true, $operation);
                    if ($command === 'diagnostics' && $result['status'] === 'OK'
                        && (!$result['data']->dispatcher_available || !$result['data']->engine_ready)) {
                        $result['status'] = 'ENGINE_ERROR';
                        $result['code'] = 'first_engine_not_ready';
                    }
                    $result['elapsed_ms'] = intdiv(hrtime(true) - $before, 1000000);
                    $steps[$command] = $result;
                    if ($result['status'] !== 'OK') {
                        break;
                    }
                }
                $record = ['status' => $result['status'], 'code' => $result['code'], 'delivery' => $result['delivery'],
                    'instance' => $instance, 'release' => self::identity($release), 'steps' => $steps,
                    'admission_context' => self::context($storage, $admission),
                    'checked' => time(), 'elapsed_ms' => intdiv(hrtime(true) - $start, 1000000)];
                // The result is historical evidence, never an input to admission.
                try {
                    $storage->saveFirstRun($record);
                } catch (Throwable) {
                    $record['saved'] = false;
                }
                return $record;
            });
        } catch (Throwable $error) {
            $code = self::errorCode($error);
            return self::failure($code, $code === 'UNKNOWN_DELIVERY_OUTCOME' ? 'UNKNOWN' : 'NOT_STARTED');
        }
    }

    public static function readiness(): array
    {
        $ready = self::preflight();
        if ($ready['status'] !== 'READY') {
            return $ready;
        }
        try {
            $run = (new AF_AGE_GuardStorage())->readFirstRun();
            $status = self::diagnosticStatus($run, AF_AGE_Configuration::instanceId(), $ready['release'], $ready['context']);
            return $status === 'MANAGEMENT_RUN_OK' ? $ready
                : self::failure($status, 'NOT_STARTED') + ['release' => $ready['release'], 'context' => $ready['context']];
        } catch (Throwable) {
            return self::failure('MANAGEMENT_RUN_REQUIRED', 'NOT_STARTED');
        }
    }

    public static function diagnosticStatus(?array $run, ?string $instance, ?array $release, ?string $context): string
    {
        if ($run === null || $instance === null || ($run['instance'] ?? null) !== $instance) {
            return 'MANAGEMENT_RUN_REQUIRED';
        }
        if ($release !== null && ($run['release']['release_id'] ?? null) !== $release['release_id']) {
            return 'MANAGEMENT_RUN_PREVIOUS';
        }
        if ($release === null || ($run['release']['fingerprint'] ?? null) !== $release['fingerprint']
            || $context === null || ($run['admission_context'] ?? null) !== $context) {
            return 'MANAGEMENT_RUN_HISTORICAL';
        }
        return ($run['status'] ?? null) === 'OK' ? 'MANAGEMENT_RUN_OK' : 'MANAGEMENT_RUN_FAILED';
    }

    private static function context(AF_AGE_GuardStorage $storage, array $admission): string
    {
        $placement = $storage->readPlacement() ?? [];
        $binding = $placement['prepared'] ?? null;
        $proof = $placement['protection'] ?? [];
        $route = $storage->read() ?? [];
        return hash('sha256', serialize([$admission, $binding, $proof['fingerprint'] ?? null,
            $route['fingerprint'] ?? null, PHP_VERSION_ID, PHP_SAPI]));
    }

    private static function identity(array $release): array
    {
        $manifest = $release['manifest'];
        return ['release_id' => $manifest['release_id'], 'engine_version' => $manifest['engine_version'],
            'protocol_version' => 1, 'target' => $manifest['target'], 'source_revision' => $manifest['source_commit'],
            'max_glibc' => $manifest['abi']['max_glibc'], 'fingerprint' => $release['identity']];
    }

    private static function candidate(AF_AGE_GuardStorage $storage, bool $remember, ?string $operation = null): array
    {
        if (!self::available() || !function_exists('posix_geteuid') || !function_exists('posix_getegid') || !function_exists('php_uname')) {
            throw new RuntimeException('PROCESS_UNAVAILABLE');
        }
        $uid = posix_geteuid();
        $gid = posix_getegid();
        if ($uid <= 0 || $gid < 0) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        clearstatcache(true, AF_AGE_ReleaseManifest::LOADER);
        if (PHP_OS_FAMILY !== 'Linux' || PHP_INT_SIZE !== 8 || !in_array(strtolower(php_uname('m')), ['x86_64', 'amd64'], true)
            || !is_file(AF_AGE_ReleaseManifest::LOADER) || !is_readable(AF_AGE_ReleaseManifest::LOADER)
            || !is_executable(AF_AGE_ReleaseManifest::LOADER)) {
            throw new RuntimeException('ABI_INCOMPATIBLE');
        }
        $transition = null;
        if ($operation !== null) {
            $transition = $storage->readInstallation();
            $right = ($transition['kind'] ?? null) === 'rollback' ? 'engine.rollback' : 'engine.update';
            AF_AGE_ReleaseManifest::require(AF_AGE_Acl::allows($right) && ($transition['id'] ?? null) === $operation
                && ($transition['instance'] ?? null) === AF_AGE_Configuration::instanceId()
                && in_array($transition['kind'] ?? null, ['update', 'rollback'], true)
                && ($transition['stage'] ?? null) === 'DIAGNOSTIC', 'SECURITY_ADMISSION_DENIED');
        }
        if (($transition === null && $storage->installationBlocksLaunch()) || $storage->managementPending()) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        $slot = $storage->readPortableSlot();
        if ($slot !== null && $slot !== ['state' => 'IDLE']) {
            throw new RuntimeException('UNKNOWN_DELIVERY_OUTCOME');
        }
        $admission = AF_AGE_SecurityGuard::admission();
        if (!$admission['launch'] || !is_string($admission['path'])) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        $release = AF_AGE_PortableRelease::open($admission['path'], $uid, $gid, $remember);
        if ($transition !== null) {
            require_once __DIR__.'/managed_releases.php';
            $files = new AF_AGE_InstallerFiles($uid, $gid);
            $root = $admission['path'];
            AF_AGE_ReleaseManifest::require($root === $transition['root']
                && $release['manifest']['release_id'] === $transition['release']
                && AF_AGE_RuntimePaths::identity($files->directory($root)) === $transition['root_identity']
                && AF_AGE_RuntimePaths::identity($files->directory($root.'/state')) === $transition['state_identity']
                && AF_AGE_ManagedReleases::active($files, $root) === $transition['switched']
                && AF_AGE_ManagedReleases::snapshot($files, $root, $transition['release']) === $transition['target_tree'],
                'SECURITY_ADMISSION_DENIED');
        }
        if (!is_executable($release['program']) || time() > $release['valid_until']) {
            throw new RuntimeException('ENGINE_NOT_TRUSTED');
        }
        return [$admission, $release];
    }

    private static function errorCode(Throwable $error): string
    {
        $code = $error->getMessage();
        if ($code === 'GUARD_BUSY') {
            return 'SECURITY_ADMISSION_DENIED';
        }
        return in_array($code, self::ERRORS, true) || AF_AGE_ReleaseTrust::isErrorCode($code) ? $code : 'TRANSPORT_FAILURE';
    }

    private static function authorize(string $postKey): string
    {
        global $mybb;

        if ($mybb->request_method !== 'post' || !verify_post_check($postKey, true)) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        return self::checkAccess();
    }

    private static function checkAccess(): string
    {
        if (!AF_AGE_Acl::allows('engine.view') || !AF_AGE_Acl::allows('engine.diagnostics')
            || !AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')
            || ($instance = AF_AGE_Configuration::instanceId()) === null) {
            throw new RuntimeException('SECURITY_ADMISSION_DENIED');
        }
        return $instance;
    }

    private static function failure(string $code, string $delivery): array
    {
        return ['status' => 'BLOCKED', 'code' => $code, 'delivery' => $delivery];
    }
}
