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
        'REQUEST_ID_MISMATCH', 'TRANSPORT_FAILURE', 'UNKNOWN_DELIVERY_OUTCOME'];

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

    private static function dispatch(string $command, string $postKey, ?string $message = null): array
    {
        $delivery = 'NOT_STARTED';
        try {
            $instance = self::authorize($postKey);
            if (!self::available() || !function_exists('posix_geteuid') || !function_exists('posix_getegid') || !function_exists('php_uname')) {
                return self::failure('PROCESS_UNAVAILABLE', $delivery);
            }
            $request = $message === null ? null : AF_AGE_PortableProtocol::request($message);
            $storage = new AF_AGE_GuardStorage();
            return $storage->locked(static function () use ($storage, $instance, $command, $request, $postKey, &$delivery): array {
                $slot = $storage->readPortableSlot();
                if ($slot !== null && $slot !== ['state' => 'IDLE']) {
                    return self::failure('UNKNOWN_DELIVERY_OUTCOME', 'UNKNOWN');
                }
                $admission = AF_AGE_SecurityGuard::admission();
                if (!$admission['launch'] || !is_string($admission['path'])) {
                    return self::failure('SECURITY_ADMISSION_DENIED', $delivery);
                }
                $uid = posix_geteuid();
                $gid = posix_getegid();
                if ($uid <= 0 || $gid < 0) {
                    return self::failure('SECURITY_ADMISSION_DENIED', $delivery);
                }
                clearstatcache(true, AF_AGE_ReleaseManifest::LOADER);
                if (PHP_OS_FAMILY !== 'Linux' || PHP_INT_SIZE !== 8
                    || !in_array(strtolower(php_uname('m')), ['x86_64', 'amd64'], true)
                    || !is_file(AF_AGE_ReleaseManifest::LOADER) || !is_readable(AF_AGE_ReleaseManifest::LOADER)
                    || !is_executable(AF_AGE_ReleaseManifest::LOADER)) {
                    return self::failure('ABI_INCOMPATIBLE', $delivery);
                }
                $release = AF_AGE_PortableRelease::open($admission['path'], $uid, $gid);

                // Persist the single slot before spawning. A fatal interruption or
                // unconfirmed termination cannot silently open another slot.
                $previousAbort = ignore_user_abort(true);
                try {
                    $storage->savePortableSlot(['state' => 'RESERVED', 'instance' => $instance,
                        'release' => $release['manifest']['release_id'], 'reserved_at' => time()]);
                    try {
                        if (self::authorize($postKey) !== $instance || AF_AGE_SecurityGuard::admission() !== $admission) {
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
            $code = $error->getMessage();
            if ($code === 'GUARD_BUSY') {
                $code = 'SECURITY_ADMISSION_DENIED';
            }
            return self::failure(in_array($code, self::ERRORS, true) ? $code : 'TRANSPORT_FAILURE', $delivery);
        }
    }

    private static function authorize(string $postKey): string
    {
        global $mybb;

        if ($mybb->request_method !== 'post' || !AF_AGE_Acl::allows('engine.view') || !AF_AGE_Acl::allows('engine.diagnostics')
            || !verify_post_check($postKey, true) || !AF_AGE_State::afActive() || !af_is_addon_enabled('advancedgameengine')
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
