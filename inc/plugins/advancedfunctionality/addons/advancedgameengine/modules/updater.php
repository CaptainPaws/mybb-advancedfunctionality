<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/managed_releases.php';
require_once __DIR__.'/installer_source.php';

final class AF_AGE_Updater
{
    public static function check(AF_AGE_GuardStorage $storage, string $instance, bool $manual = false, int $actor = 0): array
    {
        return $storage->installationLock(static function () use ($storage, $instance, $manual, $actor): array {
            $prior = $storage->readUpdateCheck();
            $admission = AF_AGE_SecurityGuard::admission();
            $root = $admission['path'];
            if (!$admission['launch'] || !is_string($root) || !function_exists('posix_geteuid')
                || !function_exists('posix_getegid') || AF_AGE_Configuration::instanceId() !== $instance) {
                return ['code' => 'SECURITY_ADMISSION_DENIED'];
            }
            $files = new AF_AGE_InstallerFiles(posix_geteuid(), posix_getegid());
            $active = AF_AGE_ManagedReleases::active($files, $root);
            if ($active === null || $storage->installationBlocksLaunch() || $storage->managementPending()) {
                return ['code' => 'INSTALL_OPERATION'];
            }
            if (!$manual && ($prior['instance'] ?? null) === $instance && ($prior['release'] ?? null) === $active['id']
                && time() < ($prior['next'] ?? 0)) {
                return $prior;
            }
            $version = self::incumbentVersion($storage, $files, $root, $active['id']);
            $tags = [];
            try {
                foreach (AF_AGE_InstallerSource::releases() as $tag => $candidate) {
                    if ($candidate['assets'] !== [] && AF_AGE_ReleaseManifest::compareVersions(substr($tag, 1), $version) > 0) {
                        $tags[] = $tag;
                    }
                }
                $code = $tags === [] ? 'INSTALL_UPDATE_NONE' : 'INSTALL_UPDATE_AVAILABLE';
                $interval = 86400;
            } catch (Throwable $error) {
                $code = preg_match('/\A(?:INSTALL_|TRUST_HTTP_)[A-Z0-9_]+\z/D', $error->getMessage())
                    ? $error->getMessage() : 'INSTALL_UNAVAILABLE';
                $interval = 21600;
            }
            $checked = time();
            $result = compact('code', 'instance', 'tags', 'checked') + ['next' => $checked + $interval,
                'release' => $active['id']];
            return $storage->locked(static function () use ($storage, $result, $manual, $actor): array {
                $storage->saveUpdateCheck($result);
                if ($manual) {
                    self::event($storage, $result, 'update_check', $result['code'], $actor);
                }
                return $result;
            });
        });
    }

    public static function revision(string $instance, array $active): string
    {
        return hash('sha256', serialize([$instance, $active]));
    }

    // A stored placement can identify the incumbent even when it is revoked or
    // stale. This identifies the version for comparison, never for execution.
    public static function incumbentVersion(AF_AGE_GuardStorage $storage, AF_AGE_InstallerFiles $files, string $root, string $id): string
    {
        $record = $storage->readInstallation() ?? [];
        if (($record['stage'] ?? null) === 'INSTALLED' && ($record['instance'] ?? null) === AF_AGE_Configuration::instanceId()
            && ($record['release'] ?? null) === $id && ($record['root'] ?? null) === $root
            && ($record['root_identity'] ?? null) === AF_AGE_RuntimePaths::identity($files->directory($root))
            && is_string($record['engine_version'] ?? null) && AF_AGE_ReleaseManifest::engineVersion($record['engine_version'])) {
            $tree = AF_AGE_ManagedReleases::snapshot($files, $root, $id);
            if (isset($record['target_tree']) ? $tree === $record['target_tree']
                : ($record['release_identity'] ?? null) === $tree['tree']
                    && ($record['manifest_sha256'] ?? null) === $tree['files']['manifest.json']['sha256']) {
                return $record['engine_version'];
            }
        }
        return self::verified($root, $id, false)['manifest']['engine_version'];
    }

    public static function prepare(AF_AGE_GuardStorage $storage, AF_AGE_InstallerFiles $files, string $root,
        array $input, int $actor, ?string $tag): array
    {
        $previous = AF_AGE_ManagedReleases::active($files, $root);
        $instance = AF_AGE_Configuration::instanceId();
        AF_AGE_ReleaseManifest::require($previous !== null && $instance !== null
            && ($input['expected'] ?? null) === self::revision($instance, $previous), 'INSTALL_UPDATE_CHANGED');
        $version = self::incumbentVersion($storage, $files, $root, $previous['id']);
        $mode = AF_AGE_Configuration::requestedMode();
        AF_AGE_ReleaseManifest::require(in_array($mode, [AF_AGE_Configuration::DISABLED, AF_AGE_Configuration::PORTABLE], true),
            'INSTALL_UPDATE_CHANGED');
        AF_AGE_ReleaseManifest::require($tag === null || AF_AGE_ReleaseManifest::compareVersions(substr($tag, 1), $version) > 0,
            'INSTALL_UPDATE_VERSION');
        return ['kind' => 'update', 'actor' => $actor, 'previous' => $previous, 'previous_version' => $version,
            'previous_mode' => $mode,
            'state_identity' => AF_AGE_RuntimePaths::identity($files->directory($root.'/state')),
            'previous_tree' => AF_AGE_ManagedReleases::snapshot($files, $root, $previous['id'])];
    }

    public static function retained(array $management, string $instance, string $root, string $id, array $tree): bool
    {
        $retained = $management['retained'][$id] ?? [];
        return ($retained['instance'] ?? null) === $instance
            && ($retained['binding'] ?? null) === self::binding($root, $tree);
    }

    public static function rollback(AF_AGE_GuardStorage $storage, string $instance, array $input, int $actor): array
    {
        AF_AGE_ReleaseManifest::require(!$storage->installationPending() && !$storage->managementPending()
            && ($input['confirm'] ?? null) === '1' && is_string($input['release'] ?? null), 'INSTALL_OPERATION');
        [$files, $root, $identity] = self::runtime();
        $op = self::prepare($storage, $files, $root, $input, $actor, null);
        $id = $input['release'];
        $tree = AF_AGE_ManagedReleases::snapshot($files, $root, $id);
        AF_AGE_ReleaseManifest::require($id !== $op['previous']['id'] && self::retained($storage->readManagement(), $instance, $root, $id, $tree),
            'INSTALL_UPDATE_TARGET');
        $target = self::verified($root, $id, false);
        AF_AGE_ReleaseManifest::require(AF_AGE_ReleaseManifest::compareVersions(
            $target['manifest']['engine_version'], $op['previous_version']) < 0, 'INSTALL_UPDATE_VERSION');
        $op = array_replace($op, ['version' => 1, 'kind' => 'rollback', 'source' => 'retained', 'instance' => $instance,
            'id' => bin2hex(random_bytes(16)), 'root' => $root, 'root_identity' => $identity,
            'release' => $id, 'target_tree' => $tree, 'engine_version' => $target['manifest']['engine_version'],
            'stage' => 'PLACED']);
        $storage->saveInstallation($op);
        self::event($storage, $op, 'rollback', 'INSTALL_PLACED', $actor);
        return $op;
    }

    public static function transition(AF_AGE_GuardStorage $storage, array $op, string $action, string $csrf, int $actor): array
    {
        try {
            [$files, $root, $identity] = self::runtime();
            AF_AGE_ReleaseManifest::require($root === $op['root'] && $identity === $op['root_identity']
                && AF_AGE_RuntimePaths::identity($files->directory($root.'/state')) === $op['state_identity']
                && AF_AGE_Configuration::requestedMode() === $op['previous_mode'], 'INSTALL_UPDATE_CHANGED');
            if ($action === 'restore') {
                $op = self::restore($storage, $files, $op, $actor);
                $action = 'activate';
            }
            if ($action === 'activate') {
                return self::activate($storage, $files, $op, $actor);
            }
            AF_AGE_ReleaseManifest::require($op['stage'] === 'DIAGNOSTIC'
                && AF_AGE_ManagedReleases::active($files, $root) === $op['switched'], 'INSTALL_RECOVERY');
            require_once __DIR__.'/portable_transport.php';
            $run = AF_AGE_PortableTransport::firstDiagnostics($csrf, $op['id']);
            $op['diagnostic_code'] = $run['code'];
            $op['diagnostic_status'] = $run['status'];
            if (($run['status'] ?? null) === 'OK' && ($run['saved'] ?? true)) {
                self::event($storage, $op, 'update_diagnose', 'INSTALL_INSTALLED', $actor, true);
                $op['stage'] = 'INSTALLED';
                unset($op['error']);
            } else {
                $op['error'] = 'INSTALL_UPDATE_DIAGNOSTIC_FAILED';
                self::event($storage, $op, 'update_diagnose', $op['error'], $actor);
            }
            $storage->saveInstallation($op);
            return $op;
        } catch (Throwable $error) {
            $saved = $storage->readInstallation();
            AF_AGE_ReleaseManifest::require(($saved['id'] ?? null) === $op['id'], 'INSTALL_OPERATION');
            $code = $error->getMessage();
            $saved['error'] = AF_AGE_ReleaseTrust::isErrorCode($code)
                || preg_match('/\A(?:INSTALL_|SECURITY_ADMISSION_DENIED|UNKNOWN_DELIVERY_OUTCOME)[A-Z0-9_]*\z/D', $code)
                ? $code : 'INSTALL_RECOVERY';
            $storage->saveInstallation($saved);
            return $saved;
        }
    }

    private static function activate(AF_AGE_GuardStorage $storage, AF_AGE_InstallerFiles $files, array $op, int $actor): array
    {
        AF_AGE_ReleaseManifest::require(in_array($op['stage'], ['PLACED', 'SWITCH_PENDING'], true), 'INSTALL_OPERATION');
        $root = $op['root'];
        $active = AF_AGE_ManagedReleases::active($files, $root);
        $target = self::verified($root, $op['release'], $op['kind'] === 'update');
        $tree = AF_AGE_ManagedReleases::snapshot($files, $root, $op['release']);
        AF_AGE_ReleaseManifest::require($target['manifest']['engine_version'] === $op['engine_version']
            && AF_AGE_ManagedReleases::snapshot($files, $root, $op['previous']['id']) === $op['previous_tree'],
            'INSTALL_UPDATE_CHANGED');
        if ($op['stage'] === 'PLACED') {
            AF_AGE_ReleaseManifest::require($active === $op['previous'], 'INSTALL_UPDATE_CHANGED');
            if ($op['kind'] === 'update') {
                $directory = $root.'/releases/'.$op['release'];
                AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($directory)) === $op['release_identity']
                    && hash_equals($op['manifest_sha256'], hash('sha256', $files->read(
                        $directory.'/manifest.json', AF_AGE_ReleaseManifest::MAX_JSON))), 'INSTALL_RECOVERY');
            } else {
                AF_AGE_ReleaseManifest::require($tree === $op['target_tree'], 'INSTALL_UPDATE_CHANGED');
            }
            $op['target_tree'] = $tree;
            $op['stage'] = 'SWITCH_PENDING';
            $storage->saveInstallation($op);
        }
        AF_AGE_ReleaseManifest::require(in_array($storage->readPortableSlot(), [null, ['state' => 'IDLE']], true),
            'UNKNOWN_DELIVERY_OUTCOME');
        AF_AGE_ReleaseManifest::require($tree === $op['target_tree'], 'INSTALL_UPDATE_CHANGED');
        $temp = $root.'/state/.afe-switch-'.$op['id'];
        AF_AGE_ReleaseManifest::require(AF_AGE_ReleaseManifest::matches($op['id'], '[0-9a-f]{32}'), 'INSTALL_RECOVERY');
        $bytes = $op['release']."\n";
        if ($active === $op['previous']) {
            $files->write($temp, $bytes);
            $inode = AF_AGE_RuntimePaths::identity($files->node($temp, 0100000, [0600]));
            AF_AGE_ReleaseManifest::require(!isset($op['pointer_inode']) || $inode === $op['pointer_inode'], 'INSTALL_RECOVERY');
            $op['pointer_inode'] = $inode;
            $storage->saveInstallation($op);
            AF_AGE_PortableRelease::recheck($target);
            $guard = AF_AGE_SecurityGuard::admission();
            AF_AGE_ReleaseManifest::require($guard['activate'] && $guard['launch'] && $guard['path'] === $root
                && AF_AGE_RuntimePaths::identity($files->directory($root.'/state')) === $op['state_identity']
                && AF_AGE_ManagedReleases::active($files, $root) === $op['previous']
                && time() <= $target['valid_until'] && @rename($temp, $root.'/state/active-release'), 'INSTALL_RECOVERY');
            $active = AF_AGE_ManagedReleases::active($files, $root);
        }
        AF_AGE_ReleaseManifest::require(self::published($files, $op, $active), 'INSTALL_RECOVERY');
        self::cleanStage($files, $op);
        $op['switched'] = $active;
        $op['stage'] = 'DIAGNOSTIC';
        unset($op['error']);
        $storage->saveInstallation($op);
        self::event($storage, $op, 'update_switch', 'INSTALL_DIAGNOSTIC', $actor);
        return $op;
    }

    public static function switchActions(array $op, AF_AGE_InstallerFiles $files, ?array $active): array
    {
        $original = $active === ($op['previous'] ?? null) && $active !== null;
        $switched = match ($op['stage']) {
            'DIAGNOSTIC' => $active === ($op['switched'] ?? null) && $active !== null,
            'SWITCH_PENDING' => self::published($files, $op, $active),
            default => false,
        };
        return ['can_restore' => $switched && empty($op['restoring']),
            'can_cancel_switch' => $original && $op['stage'] === 'SWITCH_PENDING' && empty($op['restoring'])];
    }

    public static function cancelSwitch(AF_AGE_InstallerFiles $files, array $op): void
    {
        $root = $op['root'];
        $path = $root.'/state/.afe-switch-'.$op['id'];
        AF_AGE_ReleaseManifest::require(empty($op['restoring'])
            && AF_AGE_RuntimePaths::identity($files->directory($root.'/state')) === $op['state_identity']
            && AF_AGE_ManagedReleases::active($files, $root) === $op['previous'], 'INSTALL_RECOVERY');
        if (!$files->missing($path)) {
            $inode = AF_AGE_RuntimePaths::identity($files->node($path, 0100000, [0600]));
            AF_AGE_ReleaseManifest::require(($op['pointer_inode'] ?? $inode) === $inode
                && $files->read($path, 256) === $op['release']."\n" && @unlink($path), 'INSTALL_RECOVERY');
        }
    }

    private static function published(AF_AGE_InstallerFiles $files, array $op, ?array $active): bool
    {
        return isset($op['pointer_inode']) && ($active['pointer'] ?? null) === $op['release']."\n"
            && $files->missing($op['root'].'/state/.afe-switch-'.$op['id'])
            && array_intersect_key($active['identity'], $op['pointer_inode']) === $op['pointer_inode'];
    }

    private static function cleanStage(AF_AGE_InstallerFiles $files, array $op): void
    {
        if ($op['kind'] === 'update') {
            $root = $op['root'];
            $stage = $root.'/.afe-install-'.$op['id'];
            if (!$files->missing($stage)) {
                AF_AGE_ReleaseManifest::require(AF_AGE_RuntimePaths::identity($files->directory($stage)) === $op['stage_identity'],
                    'INSTALL_RECOVERY');
                $files->clean($stage);
            }
        }
    }

    private static function restore(AF_AGE_GuardStorage $storage, AF_AGE_InstallerFiles $files, array $op, int $actor): array
    {
        $root = $op['root'];
        $current = AF_AGE_ManagedReleases::active($files, $root);
        AF_AGE_ReleaseManifest::require(empty($op['restoring'])
            && (($op['stage'] === 'DIAGNOSTIC' && $current === $op['switched'])
                || ($op['stage'] === 'SWITCH_PENDING' && self::published($files, $op, $current)))
            && AF_AGE_ManagedReleases::snapshot($files, $root, $op['release']) === $op['target_tree']
            && AF_AGE_ManagedReleases::snapshot($files, $root, $op['previous']['id']) === $op['previous_tree'],
            'INSTALL_RECOVERY');
        self::verified($root, $op['previous']['id'], false);
        self::cleanStage($files, $op);
        $op = array_replace($op, ['kind' => 'rollback', 'source' => 'retained', 'actor' => $actor,
            'stage' => 'PLACED', 'release' => $op['previous']['id'], 'target_tree' => $op['previous_tree'],
            'engine_version' => $op['previous_version'], 'previous_version' => $op['engine_version'],
            'previous' => $current, 'previous_tree' => $op['target_tree'], 'restoring' => true]);
        unset($op['pointer_inode'], $op['switched'], $op['diagnostic_code'], $op['diagnostic_status']);
        // A recovery can only target the originally recorded release, once per operation.
        $storage->saveInstallation($op);
        self::event($storage, $op, 'update_restore', 'INSTALL_PLACED', $actor);
        return $op;
    }

    private static function verified(string $root, string $id, bool $installation): array
    {
        $verified = AF_AGE_PortableRelease::verifyDirectory($root, $id, posix_geteuid(), posix_getegid(),
            remember: false, installation: $installation);
        AF_AGE_PortableRelease::recheck($verified);
        AF_AGE_ReleaseManifest::require(time() <= $verified['valid_until'], 'ENGINE_NOT_TRUSTED');
        return $verified;
    }

    private static function runtime(): array
    {
        $admission = AF_AGE_SecurityGuard::admission();
        $root = $admission['path'];
        AF_AGE_ReleaseManifest::require($admission['install'] && $admission['activate'] && $admission['launch']
            && is_string($root) && function_exists('posix_geteuid') && function_exists('posix_getegid') && posix_geteuid() > 0,
            'SECURITY_ADMISSION_DENIED');
        $files = new AF_AGE_InstallerFiles(posix_geteuid(), posix_getegid());
        return [$files, $root, AF_AGE_RuntimePaths::identity($files->directory($root))];
    }

    private static function binding(string $root, array $tree): string
    {
        return hash('sha256', serialize([$root, $tree]));
    }

    public static function event(AF_AGE_GuardStorage $storage, array $op, string $action, string $code,
        int $actor, bool $retain = false): void
    {
        $state = $storage->readManagement();
        $event = ['instance' => $op['instance'], 'operation' => $op['id'] ?? null, 'action' => $action,
            'code' => $code, 'actor' => $actor, 'release' => $op['release'] ?? null, 'time' => time()];
        if ($retain && empty($op['restoring'])) {
            $id = $op['previous']['id'];
            unset($state['retained'][$id]);
            $state['retained'][$id] = ['instance' => $op['instance'], 'binding' => self::binding($op['root'], $op['previous_tree'])];
            $state['retained'] = array_slice($state['retained'], -128, null, true);
        }
        $state['history'][] = $event;
        $state['history'] = array_slice($state['history'], -40);
        $storage->saveManagement($state);
    }
}
