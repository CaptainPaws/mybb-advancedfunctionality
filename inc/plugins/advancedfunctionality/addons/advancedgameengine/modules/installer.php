<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/portable_release.php';
require_once __DIR__.'/installer_source.php';
require_once __DIR__.'/installer_files.php';
require_once __DIR__.'/updater.php';

final class AF_AGE_Installer
{
    private const SPACE = 64 * 1024 * 1024;

    // Inputs identify operations, verified release selections and PHP's upload entry.
    public static function dispatch(string $action, array $input = [], array $upload = []): array
    {
        global $mybb;

        try {
            AF_AGE_ReleaseManifest::require(AF_AGE_Acl::allows('engine.view') && AF_AGE_State::afActive()
                && af_is_addon_enabled('advancedgameengine'), 'INSTALL_DENIED');
            $instance = AF_AGE_Configuration::instanceId();
            AF_AGE_ReleaseManifest::require($instance !== null, 'INSTALL_DENIED');
            $storage = new AF_AGE_GuardStorage();
            if ($action === 'status') {
                $op = $storage->readInstallation() ?? [];
                AF_AGE_ReleaseManifest::require(empty($op) || ($op['instance'] ?? null) === $instance, 'INSTALL_RECOVERY');
                if (isset($input['operation'])) {
                    AF_AGE_ReleaseManifest::require($input['operation'] === ($op['id'] ?? null), 'INSTALL_OPERATION');
                }
                $result = ($op['stage'] ?? null) === 'REMOVED' ? self::status([]) : self::status($op);
                $candidate = AF_AGE_RuntimePlacement::discover($instance)['effective'] ?? [];
                $root = $candidate['canonical'] ?? null;
                $result['active_present'] = is_string($root) && !empty($candidate['prepared'])
                    && AF_AGE_RuntimePaths::stat($root.'/state/active-release') !== false;
                if (($op['kind'] ?? 'install') !== 'install' && in_array($op['stage'], ['SWITCH_PENDING', 'DIAGNOSTIC'], true)
                    && $root === $op['root'] && function_exists('posix_geteuid') && function_exists('posix_getegid')) {
                    try {
                        $files = new AF_AGE_InstallerFiles(posix_geteuid(), posix_getegid());
                        if (AF_AGE_RuntimePaths::identity($files->directory($root)) === $op['root_identity']
                            && AF_AGE_RuntimePaths::identity($files->directory($root.'/state')) === $op['state_identity']) {
                            $result += AF_AGE_Updater::switchActions($op, $files, AF_AGE_ManagedReleases::active($files, $root));
                        }
                    } catch (Throwable) {
                        $result['recovery_required'] = true;
                    }
                }
                if ($result['active_present'] && !in_array($op['stage'] ?? null, ['SWITCH_PENDING', 'DIAGNOSTIC'], true)
                    && AF_AGE_Acl::allows('engine.diagnostics')) {
                    require_once __DIR__.'/portable_transport.php';
                    $run = $storage->readFirstRun();
                    $preflight = AF_AGE_PortableTransport::preflight();
                    $result['diagnostic_status'] = AF_AGE_PortableTransport::diagnosticStatus($run, $instance,
                        $preflight['release'] ?? null, $preflight['context'] ?? null);
                    $result['diagnostic_run'] = $result['diagnostic_status'] === 'MANAGEMENT_RUN_OK';
                    if ($result['diagnostic_run'] && AF_AGE_Configuration::requestedMode() === AF_AGE_Configuration::PORTABLE) {
                        $result['effective_mode'] = AF_AGE_Configuration::PORTABLE;
                    }
                }
                return $result;
            }
            $previous = $storage->readInstallation() ?? [];
            $kind = in_array($action, ['advance', 'cancel', 'activate', 'diagnose', 'restore'], true)
                ? ($previous['kind'] ?? 'install')
                : ($action === 'rollback' ? 'rollback' : ($input['kind'] ?? 'install'));
            AF_AGE_ReleaseManifest::require(!isset($input['scope']) || (($input['scope'] === 'management') === ($kind !== 'install')),
                'INSTALL_OPERATION');
            $right = match ($kind) {
                'update' => 'engine.update',
                'rollback' => 'engine.rollback',
                'install' => 'engine.install',
                default => throw new RuntimeException('INSTALL_DENIED'),
            };
            AF_AGE_ReleaseManifest::require(AF_AGE_Acl::allows($right)
                && ($action !== 'restore' || (AF_AGE_Acl::allows('engine.rollback') && ($input['confirm'] ?? null) === '1'))
                && ($action !== 'diagnose' || AF_AGE_Acl::allows('engine.diagnostics')), 'INSTALL_DENIED');
            $source = $input['source'] ?? null;
            if ($storage->managementPending()) {
                throw new RuntimeException('INSTALL_BUSY');
            }
            if ($action === 'preflight' && $source === null && $kind === 'install') {
                $checks = [];
                $current = 'environment';
                try {
                    AF_AGE_ReleaseManifest::require(!$storage->installationPending(), 'INSTALL_BUSY');
                    self::preflight($instance, null, null, $checks, $current);
                } catch (Throwable $error) {
                    $checks[$current] = self::errorCode($error);
                    return ['code' => $checks[$current], 'checks' => $checks, 'sources' => []];
                }
                return ['code' => 'INSTALL_READY', 'checks' => $checks, 'sources' => [
                    'online' => self::sourceRequirement('online'), 'offline' => self::sourceRequirement('offline'),
                ]];
            }
            if ($action === 'preflight') {
                AF_AGE_ReleaseManifest::require(in_array($source, ['online', 'offline'], true), 'INSTALL_SOURCE');
                AF_AGE_ReleaseManifest::require(!$storage->installationPending(), 'INSTALL_BUSY');
                self::preflight($instance, $source, kind: $kind);
                return ['code' => 'INSTALL_READY'];
            }
            $csrf = $input['csrf'] ?? null;
            AF_AGE_ReleaseManifest::require($mybb->request_method === 'post' && is_string($csrf)
                && verify_post_check($csrf, true), 'INSTALL_DENIED');

            if ($action === 'check' && $kind === 'update') {
                return AF_AGE_Updater::check($storage, $instance, true, (int)$mybb->user['uid']);
            }
            if ($action === 'list' && $kind === 'install') {
                AF_AGE_ReleaseManifest::require(!$storage->installationPending(), 'INSTALL_BUSY');
                self::preflight($instance, 'online');
                $releases = AF_AGE_InstallerSource::releases();
                return ['code' => $releases === [] ? 'INSTALL_NO_RELEASES' : 'INSTALL_READY',
                    'releases' => array_values(array_map(static fn (array $entry): array => [
                        'tag' => $entry['tag'], 'complete' => $entry['assets'] !== [],
                    ], $releases))];
            }

            return $storage->installationLock(static function () use ($storage, $instance, $action, $source, $input, $upload, $kind, $csrf, $mybb): array {
                AF_AGE_ReleaseManifest::require(!$storage->managementPending(), 'INSTALL_BUSY');
                if ($action === 'rollback') {
                    return self::status($storage->locked(static fn (): array => AF_AGE_Updater::rollback(
                        $storage, $instance, $input, (int)$mybb->user['uid'])));
                }
                if ($action === 'begin' && $kind !== 'rollback') {
                    AF_AGE_ReleaseManifest::require(in_array($source, ['online', 'offline'], true), 'INSTALL_SOURCE');
                    if ($storage->installationPending()) {
                        $existing = $storage->readInstallation();
                        AF_AGE_ReleaseManifest::require(($existing['instance'] ?? null) === $instance, 'INSTALL_RECOVERY');
                        return self::status($existing, 'INSTALL_BUSY');
                    }
                    [, $root] = self::preflight($instance, $source, kind: $kind);
                    $assets = [];
                    $tag = null;
                    if ($source === 'online') {
                        $tag = $input['tag'] ?? null;
                        AF_AGE_ReleaseManifest::require(is_string($tag), 'INSTALL_SOURCE');
                        $selected = AF_AGE_InstallerSource::releases()[$tag] ?? null;
                        AF_AGE_ReleaseManifest::require(is_array($selected), 'INSTALL_NO_RELEASES');
                        $assets = $selected['assets'];
                        AF_AGE_ReleaseManifest::require($assets !== [], 'INSTALL_ASSETS');
                    }
                    if ($source === 'offline') {
                        AF_AGE_InstallerSource::uploadPath($upload);
                    }
                    $op = self::reserve($storage, $instance, $source, $root, $tag, $assets, $kind, $input, (int)$mybb->user['uid']);
                    return $source === 'offline' ? self::advance($storage, $op, $upload) : self::status($op);
                }
                $op = $storage->readInstallation() ?? [];
                AF_AGE_ReleaseManifest::require(in_array($action, ['advance', 'cancel', 'activate', 'diagnose', 'restore'], true)
                    && ($op['kind'] ?? 'install') === $kind
                    && ($op['instance'] ?? null) === $instance && is_string($input['operation'] ?? null)
                    && $input['operation'] === ($op['id'] ?? null), 'INSTALL_OPERATION');
                if (in_array($op['stage'], ['INSTALLED', 'CANCELLED', 'REMOVED'], true)) {
                    return self::status($op);
                }
                if ($kind !== 'install' && in_array($action, ['activate', 'diagnose', 'restore'], true)) {
                    return self::status($storage->locked(static fn (): array => AF_AGE_Updater::transition(
                        $storage, $op, $action, $csrf, (int)$mybb->user['uid'])));
                }
                AF_AGE_ReleaseManifest::require(in_array($action, ['advance', 'cancel'], true), 'INSTALL_OPERATION');
                if ($kind !== 'install' && in_array($op['stage'], ['PLACED', 'SWITCH_PENDING', 'DIAGNOSTIC'], true)
                    && $action === 'advance') {
                    return self::status($op);
                }
                return $action === 'cancel' ? self::cancel($storage, $op) : self::advance($storage, $op, $upload);
            });
        } catch (Throwable $error) {
            return ['code' => self::errorCode($error)];
        }
    }

    private static function errorCode(Throwable $error): string
    {
        $code = $error->getMessage();
        return AF_AGE_ReleaseTrust::isErrorCode($code) || preg_match('/\A(?:INSTALL_|TRUST_HTTP_)[A-Z0-9_]+\z/D', $code)
            || in_array($code, ['GUARD_BUSY', 'ENGINE_NOT_TRUSTED', 'SECURITY_ADMISSION_DENIED',
                'RELEASE_ACTIVE_FILES_MISSING'], true) ? $code : 'INSTALL_UNAVAILABLE';
    }

    private static function status(array $op, ?string $code = null): array
    {
        $stage = $op['stage'] ?? 'IDLE';
        $installed = $stage === 'INSTALLED';
        return ['code' => $code ?? ($op['error'] ?? 'INSTALL_'.$stage), 'stage' => $stage,
            'operation' => $op['id'] ?? null, 'kind' => $op['kind'] ?? 'install',
            'restoring' => !empty($op['restoring']), 'previous_release' => $op['previous']['id'] ?? null,
            'previous_version' => $op['previous_version'] ?? null, 'diagnostic_code' => $op['diagnostic_code'] ?? null,
            'source' => $op['source'] ?? null, 'tag' => $op['tag'] ?? null,
            'release_id' => $op['release'] ?? null, 'engine_version' => $op['engine_version'] ?? null, 'received' => count($op['received'] ?? []),
            'binary_placed' => $installed || in_array($stage, ['PLACED', 'ACTIVATION_PENDING', 'SWITCH_PENDING', 'DIAGNOSTIC'], true),
            'active_selected' => $installed || $stage === 'DIAGNOSTIC',
            'trust_confirmed' => $installed || in_array($stage, ['VERIFIED', 'PLACED', 'ACTIVATION_PENDING', 'SWITCH_PENDING', 'DIAGNOSTIC'], true),
            'recovery_required' => $stage === 'RESERVED' || ($op['error'] ?? null) === 'INSTALL_RECOVERY',
            'trust_scope' => 'INSTALLATION_CHECKPOINT', 'diagnostic_run' => false, 'gameplay' => false, 'effective_mode' => AF_AGE_Configuration::DISABLED];
    }

    private static function preflight(string $instance, ?string $source, ?array $op = null,
        ?array &$checks = null, ?string &$current = null, string $kind = 'install'): array
    {
        $kind = $op['kind'] ?? $kind;
        AF_AGE_ReleaseManifest::require(($kind === 'update' || AF_AGE_Configuration::mode()['effective'] === AF_AGE_Configuration::DISABLED)
            && AF_AGE_Configuration::instanceId() === $instance, 'INSTALL_DENIED');
        foreach (['posix_geteuid', 'posix_getegid', 'php_uname', 'disk_free_space', 'fopen', 'fsync', 'link',
            'chmod', 'mkdir', 'lstat', 'realpath', 'inflate_init', 'inflate_add', 'inflate_get_status',
            'inflate_get_read_len', 'hash', 'json_decode', 'proc_open', 'proc_get_status', 'proc_terminate', 'proc_close',
            'stream_select', 'stream_set_blocking', 'feof', 'hrtime', 'usleep', 'ignore_user_abort',
            'fstat', 'stream_get_contents', 'stream_copy_to_stream', 'fwrite', 'unlink', 'rmdir', 'opendir', 'readdir',
            'ftruncate', 'rewind', 'fflush', 'umask', 'hash_equals'] as $function) {
            AF_AGE_ReleaseManifest::require(function_exists($function), 'INSTALL_PHP');
        }
        $uid = posix_geteuid();
        $gid = posix_getegid();
        AF_AGE_ReleaseManifest::require($uid > 0 && $gid >= 0, 'INSTALL_OWNER');
        $loader = AF_AGE_ReleaseManifest::LOADER;
        AF_AGE_ReleaseManifest::require(PHP_OS_FAMILY === 'Linux' && PHP_INT_SIZE === 8
            && in_array(strtolower(php_uname('m')), ['x86_64', 'amd64'], true) && is_file($loader)
            && is_readable($loader) && is_executable($loader), 'INSTALL_PLATFORM');
        $checks['environment'] = 'INSTALL_READY';
        $current = 'crypto';
        AF_AGE_ReleaseManifest::require(AF_AGE_ReleaseTrust::sodiumAvailable(), 'RELEASE_SODIUM_REQUIRED');
        $checks['crypto'] = 'INSTALL_READY';
        $current = 'policy';
        $trust = AF_AGE_ReleaseTrust::productionStatus(false);
        AF_AGE_ReleaseManifest::require($trust === 'RELEASE_PRODUCTION_POLICY_CURRENT', $trust);
        $checks['policy'] = 'INSTALL_READY';
        $current = 'guard';
        $admission = AF_AGE_SecurityGuard::admission();
        $root = $admission['path'];
        AF_AGE_ReleaseManifest::require($admission['install'] && $admission['activate'] && is_string($root),
            'SECURITY_ADMISSION_DENIED');
        $checks['guard'] = 'INSTALL_READY';
        $current = 'runtime';
        $files = new AF_AGE_InstallerFiles($uid, $gid);
        $identity = AF_AGE_RuntimePaths::identity($files->directory($root));
        if ($op !== null) {
            AF_AGE_ReleaseManifest::require($root === $op['root'] && $identity === $op['root_identity'], 'INSTALL_PATH');
        }
        $state = $root.'/state';
        if (!$files->missing($state)) {
            AF_AGE_ReleaseManifest::require($files->directory($state)['dev'] === $identity['dev'], 'INSTALL_PATH');
            AF_AGE_ReleaseManifest::require($files->missing($state.'/update-journal.json'), 'INSTALL_RECOVERY');
            if ($kind === 'install' && ($op['stage'] ?? null) !== 'ACTIVATION_PENDING') {
                AF_AGE_ReleaseManifest::require($files->missing($state.'/active-release'), 'INSTALL_ALREADY_INSTALLED');
            }
        }
        if (!$files->missing($root.'/releases')) {
            AF_AGE_ReleaseManifest::require($files->directory($root.'/releases')['dev'] === $identity['dev'], 'INSTALL_PATH');
        }
        if ($kind === 'update') {
            $active = AF_AGE_ManagedReleases::active($files, $root);
            AF_AGE_ReleaseManifest::require($active !== null && AF_AGE_ManagedReleases::channel($active['id']) === 'production'
                && ($op === null || $active === $op['previous']), 'INSTALL_UPDATE_CHANGED');
        }
        if ($op === null) {
            $space = @disk_free_space($root);
            AF_AGE_ReleaseManifest::require(is_writable($root) && ($files->missing($state) || is_writable($state))
                && ($files->missing($root.'/releases') || is_writable($root.'/releases')), 'INSTALL_IO');
            AF_AGE_ReleaseManifest::require($space !== false && $space >= self::SPACE, 'INSTALL_SPACE');
        }
        $checks['runtime'] = 'INSTALL_READY';
        if ($source !== null) {
            $requirement = self::sourceRequirement($source);
            AF_AGE_ReleaseManifest::require($requirement === 'INSTALL_READY', $requirement);
        }
        return [$files, $root, $identity, $uid, $gid];
    }

    private static function sourceRequirement(string $source): string
    {
        if ($source === 'offline') {
            return class_exists(ZipArchive::class) && method_exists(ZipArchive::class, 'getStream')
                && function_exists('is_uploaded_file') ? 'INSTALL_READY' : 'INSTALL_ZIP_REQUIRED';
        }
        $configuration = AF_AGE_TrustHttp::configuration();
        return isset($configuration['options']) ? 'INSTALL_READY' : ($configuration['code'] ?? 'INSTALL_ONLINE_PHP');
    }

    private static function reserve(AF_AGE_GuardStorage $storage, string $instance, string $source, string $expected,
        ?string $tag, array $assets, string $kind, array $input, int $actor): array
    {
        return $storage->locked(static function () use ($storage, $instance, $source, $expected, $tag, $assets, $kind, $input, $actor): array {
            AF_AGE_ReleaseManifest::require(!$storage->installationPending(), 'INSTALL_BUSY');
            [$files, $root, $identity] = self::preflight($instance, $source, kind: $kind);
            AF_AGE_ReleaseManifest::require($root === $expected
                && ($kind === 'update' || in_array($storage->readPortableSlot(), [null, ['state' => 'IDLE']], true)), 'INSTALL_BUSY');
            $op = ['version' => 1, 'instance' => $instance, 'id' => bin2hex(random_bytes(16)),
                'source' => $source, 'root' => $root, 'root_identity' => $identity, 'tag' => $tag, 'assets' => $assets,
                'stage' => 'RESERVED', 'received' => []];
            $storage->initialize();
            if ($kind === 'update') {
                $op += AF_AGE_Updater::prepare($storage, $root, $input, $actor, $tag);
            }
            $storage->saveInstallation($op);
            if ($kind === 'update') {
                AF_AGE_Updater::event($storage, $op, 'update', 'INSTALL_RESERVED', $actor);
            }
            $op['stage_identity'] = AF_AGE_RuntimePaths::identity($files->directory(self::stagePath($op), true, true));
            $op['stage'] = 'ACQUIRING';
            $storage->saveInstallation($op);
            return $op;
        });
    }

    private static function stagePath(array $op): string
    {
        AF_AGE_ReleaseManifest::require(AF_AGE_ReleaseManifest::matches($op['id'], '[0-9a-f]{32}'), 'INSTALL_RECOVERY');
        return $op['root'].'/.afe-install-'.$op['id'];
    }

    private static function checkStage(AF_AGE_InstallerFiles $files, array $op): string
    {
        $stage = self::stagePath($op);
        AF_AGE_ReleaseManifest::require(isset($op['stage_identity'])
            && AF_AGE_RuntimePaths::identity($files->directory($stage)) === $op['stage_identity'], 'INSTALL_RECOVERY');
        return $stage;
    }

    private static function advance(AF_AGE_GuardStorage $storage, array $op, array $upload): array
    {
        try {
            if ($op['stage'] === 'ACQUIRING') {
                [$files] = $storage->locked(static fn (): array => self::preflight($op['instance'], $op['source'], $op));
                $stage = self::checkStage($files, $op);
                if ($op['source'] === 'offline') {
                    AF_AGE_InstallerSource::import($upload, static function (string $name, $stream, int $size) use ($files, $stage, &$op): void {
                        $path = $stage.'/'.$name;
                        $file = $files->open($path, !$files->missing($path));
                        try {
                            AF_AGE_ReleaseManifest::require(ftruncate($file, 0) && rewind($file)
                                && stream_copy_to_stream($stream, $file, $size + 1) === $size, 'INSTALL_ZIP');
                            AF_AGE_InstallerFiles::sync($file);
                            $op['received'][$name] = $size;
                        } finally {
                            fclose($file);
                        }
                    });
                } else {
                    $name = array_key_first(array_diff_key(AF_AGE_InstallerSource::LIMITS, $op['received']));
                    $path = $stage.'/'.$name;
                    $file = $files->open($path, !$files->missing($path));
                    try {
                        AF_AGE_InstallerSource::download($op['tag'], $name, $file, $op['assets'][$name]);
                        AF_AGE_InstallerFiles::sync($file);
                        $op['received'][$name] = $op['assets'][$name];
                    } finally {
                        fclose($file);
                    }
                }
                $op['stage'] = count($op['received']) === 3 ? 'STAGED' : 'ACQUIRING';
                unset($op['error']);
                $storage->locked(static function () use ($storage, $op): array {
                    $storage->saveInstallation($op);
                    return [];
                });
                return self::status($op);
            }
            return $storage->locked(static function () use ($storage, &$op): array {
                return self::place($storage, $op);
            });
        } catch (Throwable $error) {
            $op['error'] = self::errorCode($error);
            // Never overwrite a more recent committed phase with a stale local copy.
            return $storage->locked(static function () use ($storage, $op): array {
                $saved = $storage->readInstallation();
                AF_AGE_ReleaseManifest::require(($saved['id'] ?? null) === $op['id'], 'INSTALL_OPERATION');
                $saved['error'] = $op['error'];
                $storage->saveInstallation($saved);
                return self::status($saved);
            });
        }
    }

    private static function place(AF_AGE_GuardStorage $storage, array &$op): array
    {
        [$files, $root, , $uid, $gid] = self::preflight($op['instance'], $op['source'], $op);
        if ($op['stage'] === 'ACTIVATION_PENDING') {
            return self::activate($storage, $op, $files, $uid, $gid);
        }
        AF_AGE_ReleaseManifest::require(in_array($op['stage'], ['STAGED', 'VERIFIED', 'PLACING', 'PLACED'], true), 'INSTALL_RECOVERY');
        $stage = self::checkStage($files, $op);
        if ($op['stage'] === 'PLACED') {
            AF_AGE_ReleaseManifest::require(!isset($op['kind']), 'INSTALL_OPERATION');
            self::verifyPlacement($op, $files, $uid, $gid);
            $state = $root.'/state';
            $files->directory($state, true);
            AF_AGE_ReleaseManifest::require($files->missing($state.'/active-release'), 'INSTALL_ALREADY_INSTALLED');
            $temp = $stage.'/pointer';
            $files->write($temp, $op['release']."\n");
            $op['pointer_identity'] = AF_AGE_RuntimePaths::identity($files->node($temp, 0100000, [0600]));
            $op['stage'] = 'ACTIVATION_PENDING';
        } else {
            $package = [];
            foreach (AF_AGE_InstallerSource::LIMITS as $name => $limit) {
                $package[$name] = $files->read($stage.'/'.$name, $limit);
                AF_AGE_ReleaseManifest::require(strlen($package[$name]) === ($op['received'][$name] ?? null), 'INSTALL_RECOVERY');
            }
            $verified = AF_AGE_ReleaseTrust::verify($package, 'production');
            AF_AGE_ReleaseManifest::require($verified['status'] === 'VERIFIED', $verified['code']);
            $manifest = $verified['manifest'];
            $release = $manifest['release_id'];
            if ($op['source'] === 'online') {
                AF_AGE_ReleaseManifest::require($op['tag'] === 'v'.$manifest['engine_version']
                    && $manifest['build']['ref'] === 'refs/tags/'.$op['tag'], 'INSTALL_TAG_MISMATCH');
            }
            if (($op['kind'] ?? null) === 'update') {
                AF_AGE_ReleaseManifest::require(AF_AGE_ReleaseManifest::compareVersions(
                    $manifest['engine_version'], $op['previous_version']) > 0, 'INSTALL_UPDATE_VERSION');
            }
            $digest = hash('sha256', $package['manifest.json']);
            if ($op['stage'] === 'STAGED') {
                $op['release'] = $release;
                $op['engine_version'] = $manifest['engine_version'];
                $op['manifest_sha256'] = $digest;
                $op['stage'] = 'VERIFIED';
            } else {
                AF_AGE_ReleaseManifest::require($op['release'] === $release && $op['manifest_sha256'] === $digest, 'INSTALL_RECOVERY');
                $files->directory($root.'/state', true);
                $base = $root.'/releases';
                $files->directory($base, true);
                $destination = $base.'/'.$release;
                if ($op['stage'] === 'VERIFIED') {
                    if (($op['kind'] ?? null) === 'update' && !$files->missing($destination)) {
                        // Reuse only the exact signed package already placed by an earlier operation.
                        $op['release_identity'] = AF_AGE_RuntimePaths::identity($files->directory($destination));
                        self::verifyPlacement($op, $files, $uid, $gid);
                        unset($op['error']);
                        $op['stage'] = 'PLACED';
                        $storage->saveInstallation($op);
                        return self::status($op);
                    }
                    AF_AGE_ReleaseManifest::require($files->missing($destination), 'INSTALL_RELEASE_EXISTS');
                    $op['stage'] = 'PLACING';
                    $storage->saveInstallation($op);
                }
                if (!isset($op['release_identity'])) {
                    AF_AGE_ReleaseManifest::require($files->missing($destination), 'INSTALL_RECOVERY');
                    $op['release_identity'] = AF_AGE_RuntimePaths::identity($files->directory($destination, true, true));
                    $storage->saveInstallation($op);
                }
                AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($destination))
                    === $op['release_identity'], 'INSTALL_RECOVERY');
                $files->directory($destination.'/bin', true);
                $files->write($destination.'/manifest.json', $package['manifest.json']);
                $files->write($destination.'/manifest.sig', $package['manifest.sig']);
                $files->write($destination.'/bin/af-engine', $verified['binary'], 0500);
                self::verifyPlacement($op, $files, $uid, $gid);
                $op['stage'] = 'PLACED';
            }
        }
        unset($op['error']);
        $storage->saveInstallation($op);
        return self::status($op);
    }

    private static function verifyPlacement(array $op, AF_AGE_InstallerFiles $files, int $uid, int $gid): void
    {
        $destination = $op['root'].'/releases/'.$op['release'];
        AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($destination))
            === $op['release_identity'], 'INSTALL_RECOVERY');
        $checked = AF_AGE_PortableRelease::verifyDirectory($op['root'], $op['release'], $uid, $gid, installation: true);
        $manifest = $files->read($destination.'/manifest.json', AF_AGE_ReleaseManifest::MAX_JSON);
        AF_AGE_ReleaseManifest::require(hash_equals($op['manifest_sha256'], hash('sha256', $manifest))
            && time() <= $checked['valid_until'], 'INSTALL_RECOVERY');
        AF_AGE_PortableRelease::recheck($checked);
    }

    private static function activate(AF_AGE_GuardStorage $storage, array $op, AF_AGE_InstallerFiles $files, int $uid, int $gid): array
    {
        self::verifyPlacement($op, $files, $uid, $gid);
        $root = $op['root'];
        $stage = self::stagePath($op);
        $temp = $stage.'/pointer';
        $active = $root.'/state/active-release';
        $files->directory(dirname($active));
        $expected = $op['release']."\n";
        if ($files->missing($active)) {
            self::checkStage($files, $op);
            self::checkPointer($files, $temp, $op, $expected, [1]);
            // A hard-link of the temporary inode publishes atomically and cannot replace an active pointer.
            AF_AGE_ReleaseManifest::require(@link($temp, $active), 'INSTALL_IO');
        }
        self::checkPointer($files, $active, $op, $expected, [1, 2]);
        if (!$files->missing($stage)) {
            self::checkStage($files, $op);
            if (!$files->missing($temp)) {
                self::checkPointer($files, $temp, $op, $expected, [2]);
                AF_AGE_ReleaseManifest::require(@unlink($temp), 'INSTALL_IO');
            }
            $files->clean($stage);
        }
        self::checkPointer($files, $active, $op, $expected, [1]);
        $op['stage'] = 'INSTALLED';
        unset($op['error']);
        $storage->saveInstallation($op);
        return self::status($op);
    }

    private static function checkPointer(AF_AGE_InstallerFiles $files, string $path, array $op, string $bytes, array $links): void
    {
        AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->node($path, 0100000, [0600], $links))
            === $op['pointer_identity'] && hash_equals($bytes, $files->read($path, 256, [0600], $links)), 'INSTALL_RECOVERY');
    }

    private static function cancel(AF_AGE_GuardStorage $storage, array $op): array
    {
        return $storage->locked(static function () use ($storage, $op): array {
            $allowed = ['RESERVED', 'ACQUIRING', 'STAGED', 'VERIFIED'];
            if (in_array($op['kind'] ?? null, ['update', 'rollback'], true) && empty($op['restoring'])) {
                $allowed = [...$allowed, 'PLACED', 'SWITCH_PENDING'];
            }
            AF_AGE_ReleaseManifest::require(in_array($op['stage'], $allowed, true),
                'INSTALL_RECOVERY');
            $candidate = AF_AGE_RuntimePlacement::discover($op['instance'])['effective'];
            AF_AGE_ReleaseManifest::require(!empty($candidate['prepared']) && $candidate['canonical'] === $op['root']
                && function_exists('posix_geteuid') && function_exists('posix_getegid') && posix_geteuid() > 0, 'INSTALL_PATH');
            $files = new AF_AGE_InstallerFiles(posix_geteuid(), posix_getegid());
            AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($op['root']))
                === $op['root_identity'], 'INSTALL_PATH');
            $stage = self::stagePath($op);
            if ($op['stage'] === 'SWITCH_PENDING') {
                AF_AGE_Updater::cancelSwitch($files, $op);
            }
            if (!$files->missing($stage)) {
                $files->clean(self::checkStage($files, $op));
            }
            $op['stage'] = 'CANCELLED';
            unset($op['error']);
            $storage->saveInstallation($op);
            if (isset($op['kind'])) {
                AF_AGE_Updater::event($storage, $op, 'update_cancel', 'INSTALL_CANCELLED', $op['actor']);
            }
            return self::status($op);
        });
    }
}
