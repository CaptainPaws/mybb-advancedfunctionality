<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/portable_transport.php';
require_once __DIR__.'/updater.php';

final class AF_AGE_EngineManagement
{
    private const ACTIONS = ['disable', 'portable', 'delete_release', 'uninstall', 'recover'];

    private static function context(): array
    {
        $admission = AF_AGE_SecurityGuard::admission();
        AF_AGE_ReleaseManifest::require($admission['install'] && $admission['activate'] && is_string($admission['path'])
            && function_exists('posix_geteuid') && function_exists('posix_getegid') && posix_geteuid() > 0,
            'SECURITY_ADMISSION_DENIED');
        $files = new AF_AGE_InstallerFiles(posix_geteuid(), posix_getegid());
        $root = $admission['path'];
        $identity = AF_AGE_RuntimePaths::identity($files->directory($root));
        return [$files, $root, $identity];
    }

    private static function states(AF_AGE_GuardStorage $storage, string $instance): array
    {
        $state = $storage->readManagement();
        AF_AGE_ReleaseManifest::require($state['journal'] === null || ($state['journal']['instance'] ?? null) === $instance,
            'MANAGEMENT_RECOVERY');
        $installation = $storage->readInstallation();
        $slot = $storage->readPortableSlot();
        $mode = AF_AGE_Configuration::requestedMode();
        $revision = hash('sha256', serialize([$instance, $state, $installation, $slot, $mode]));
        return $state + compact('revision', 'mode', 'slot', 'installation', 'instance');
    }

    public static function inspect(string $instance, int $page = 0): array
    {
        AF_AGE_ReleaseManifest::require(AF_AGE_Acl::allows('engine.view')
            && AF_AGE_Configuration::instanceId() === $instance, 'MANAGEMENT_DENIED');
        $storage = new AF_AGE_GuardStorage();
        $snapshot = self::states($storage, $instance);
        $snapshot['admission'] = AF_AGE_SecurityGuard::admission();
        $snapshot['ready'] = AF_AGE_PortableTransport::readiness();
        $snapshot['diagnostic'] = AF_AGE_PortableTransport::diagnosticStatus(
            AF_AGE_Acl::allows('engine.diagnostics') ? $storage->readFirstRun() : null,
            $instance, $snapshot['ready']['release'] ?? null, $snapshot['ready']['context'] ?? null);
        $snapshot['releases'] = [];
        $snapshot['page'] = 0;
        $snapshot['pages'] = 1;
        $snapshot['active'] = null;
        $snapshot['active_version'] = $snapshot['ready']['release']['engine_version'] ?? null;
        $snapshot['inventory_error'] = null;
        $snapshot['runtime'] = false;
        $snapshot['can_configure'] = !$storage->installationPending() && !$storage->managementPending();
        $snapshot['retained_count'] = 0;
        $snapshot['can_remove'] = $snapshot['can_configure'] && in_array($snapshot['slot'], [null, ['state' => 'IDLE']], true);
        try {
            [$files, $root] = self::context();
            $snapshot['runtime'] = true;
            $snapshot['active'] = AF_AGE_ManagedReleases::active($files, $root);
            if ($snapshot['active_version'] === null && $snapshot['active'] !== null && $snapshot['can_configure']) {
                try {
                    $snapshot['active_version'] = AF_AGE_Updater::incumbentVersion($storage, $files, $root, $snapshot['active']['id']);
                } catch (Throwable) {
                    // Keep the inventory visible when the incumbent cannot be identified.
                }
            }
            $retained = array_filter($snapshot['retained'] ?? [], static fn (array $entry): bool => ($entry['instance'] ?? null) === $instance);
            unset($retained[$snapshot['active']['id'] ?? '']);
            $snapshot['retained_count'] = count($retained);
            $inventory = self::inventory($files, $root, $snapshot, $page);
            $snapshot = array_replace($snapshot, $inventory);
        } catch (Throwable $error) {
            $snapshot['inventory_error'] = self::code($error);
        }
        return $snapshot;
    }

    private static function inventory(AF_AGE_InstallerFiles $files, string $root, array $state, int $page): array
    {
        $base = $root.'/releases';
        if ($files->missing($base)) {
            return [];
        }
        $files->directory($base);
        $directory = @opendir($base);
        AF_AGE_ReleaseManifest::require(is_resource($directory), 'MANAGEMENT_RELEASE_UNSAFE');
        $ids = [];
        try {
            for ($scanned = 0; $scanned < 128 && ($id = readdir($directory)) !== false; ++$scanned) {
                if (!in_array($id, ['.', '..'], true)) {
                    $ids[] = $id;
                }
            }
        } finally {
            closedir($directory);
        }
        sort($ids, SORT_STRING);
        $activeId = $state['active']['id'] ?? null;
        $ids = array_values(array_filter($ids, static fn (string $id): bool => $id !== $activeId));
        $pages = max(1, (int)ceil(count($ids) / 8));
        $page = max(0, min($page, $pages - 1));
        $ids = array_slice($ids, $page * 8, 8);
        if ($activeId !== null) {
            array_unshift($ids, $activeId);
        }
        $releases = [];
        foreach ($ids as $id) {
            $active = $id === ($state['active']['id'] ?? null);
            $journal = $id === ($state['journal']['release'] ?? null);
            $entry = ['id' => $id, 'channel' => null, 'version' => null, 'active' => $active, 'token' => null,
                'files' => 'MANAGEMENT_RELEASE_UNSAFE', 'trust' => $journal ? 'MANAGEMENT_RECOVERY' : 'NOT_VERIFIED'];
            try {
                $entry['channel'] = AF_AGE_ManagedReleases::channel($id);
                if (!$journal) {
                    $tree = AF_AGE_ManagedReleases::snapshot($files, $root, $id);
                    $entry['files'] = 'PASS';
                    if ($state['can_remove'] && (!$active || $entry['channel'] === 'production')) {
                        $entry['token'] = self::target($state, $id, $tree);
                    }
                    try {
                        $trusted = AF_AGE_PortableRelease::verifyDirectory($root, $id, posix_geteuid(),
                            posix_getegid(), remember: false, channel: $entry['channel']);
                        $entry['version'] = $trusted['manifest']['engine_version'];
                        $entry['trust'] = 'RELEASE_VERIFIED';
                        $entry['rollback'] = !$active && $entry['channel'] === 'production' && $state['can_remove']
                            && AF_AGE_Updater::retained($state, $state['instance'], $root, $id, $tree);
                    } catch (Throwable $error) {
                        $entry['trust'] = self::code($error);
                    }
                }
            } catch (Throwable $error) {
                $entry['files'] = self::code($error);
            }
            $releases[] = $entry;
        }
        return compact('releases', 'page', 'pages');
    }

    private static function target(array $state, string $id, array $tree): string
    {
        return hash('sha256', serialize([$state['revision'], $state['active'], $id, $tree]));
    }

    public static function perform(string $instance, string $action, array $input): string
    {
        global $mybb;

        try {
            $csrf = $input['my_post_key'] ?? null;
            $right = in_array($action, ['disable', 'portable'], true) ? 'engine.configure' : 'engine.uninstall';
            AF_AGE_ReleaseManifest::require(in_array($action, self::ACTIONS, true) && AF_AGE_Acl::allows('engine.view')
                && AF_AGE_Acl::allows($right) && AF_AGE_State::afActive() && af_is_addon_enabled('advancedgameengine')
                && AF_AGE_Configuration::instanceId() === $instance && $mybb->request_method === 'post'
                && is_string($csrf) && verify_post_check($csrf, true), 'MANAGEMENT_DENIED');
            $storage = new AF_AGE_GuardStorage();
            $actor = (int)$mybb->user['uid'];
            return $storage->installationLock(static fn (): array => $storage->locked(
                static function () use ($storage, $instance, $action, $input, $actor): array {
                    $state = self::states($storage, $instance);
                    AF_AGE_ReleaseManifest::require(($input['management_revision'] ?? null) === $state['revision'],
                        'MANAGEMENT_CHANGED');
                    if ($action === 'disable' || $action === 'portable') {
                        return ['code' => self::mode($storage, $state, $instance, $actor, $action)];
                    }
                    AF_AGE_ReleaseManifest::require(($input['management_confirm'] ?? null) === '1', 'MANAGEMENT_DENIED');
                    return ['code' => self::remove($storage, $state, $instance, $actor, $action, $input)];
                }
            ))['code'];
        } catch (Throwable $error) {
            return self::code($error);
        }
    }

    private static function mode(AF_AGE_GuardStorage $storage, array $state, string $instance, int $actor, string $action): string
    {
        AF_AGE_ReleaseManifest::require(!$storage->installationPending() && !$storage->managementPending(), 'MANAGEMENT_RECOVERY');
        if ($action === 'portable') {
            $ready = AF_AGE_PortableTransport::readiness();
            AF_AGE_ReleaseManifest::require($ready['status'] === 'READY', $ready['code'] ?? 'MANAGEMENT_MODE_UNAVAILABLE');
        }
        $mode = $action === 'portable' ? AF_AGE_Configuration::PORTABLE : AF_AGE_Configuration::DISABLED;
        AF_AGE_Configuration::saveMode($mode);
        $code = $mode === AF_AGE_Configuration::PORTABLE ? 'MANAGEMENT_PORTABLE'
            : (in_array($state['slot'], [null, ['state' => 'IDLE']], true) ? 'MANAGEMENT_DISABLED' : 'UNKNOWN_DELIVERY_OUTCOME');
        self::event($storage, $state, $instance, $actor, $action, $code);
        return $code;
    }

    private static function remove(AF_AGE_GuardStorage $storage, array $state, string $instance, int $actor,
        string $action, array $input): string
    {
        AF_AGE_ReleaseManifest::require(!$storage->installationPending()
            && in_array($state['slot'], [null, ['state' => 'IDLE']], true), 'UNKNOWN_DELIVERY_OUTCOME');
        [$files, $root, $rootIdentity] = self::context();
        $active = AF_AGE_ManagedReleases::active($files, $root);
        $journal = $state['journal'];
        if ($action === 'recover') {
            AF_AGE_ReleaseManifest::require($journal !== null && ($input['management_operation'] ?? null) === $journal['id']
                && $journal['root'] === $root && $journal['root_identity'] === $rootIdentity
                && in_array($journal['action'] ?? null, ['delete_release', 'uninstall'], true)
                && in_array($journal['phase'] ?? null, ['RESERVED', 'DETACHED'], true)
                && is_string($journal['release'] ?? null) && is_array($journal['tree'] ?? null), 'MANAGEMENT_RECOVERY');
        } else {
            $id = $input['management_release'] ?? null;
            AF_AGE_ReleaseManifest::require($journal === null && is_string($id), 'MANAGEMENT_RECOVERY');
            $uninstall = $action === 'uninstall';
            AF_AGE_ReleaseManifest::require($uninstall
                ? $id === ($active['id'] ?? null) && AF_AGE_ManagedReleases::channel($id) === 'production'
                : $id !== ($active['id'] ?? null), 'MANAGEMENT_ACTIVE_RELEASE');
            $tree = AF_AGE_ManagedReleases::snapshot($files, $root, $id);
            $state['active'] = $active;
            AF_AGE_ReleaseManifest::require(($input['management_target'] ?? null) === self::target($state, $id, $tree),
                'MANAGEMENT_CHANGED');
            $journal = ['id' => bin2hex(random_bytes(16)), 'instance' => $instance, 'actor' => $actor, 'action' => $action,
                'root' => $root, 'root_identity' => $rootIdentity, 'release' => $id, 'expected_active' => $active,
                'tree' => $tree, 'phase' => 'RESERVED', 'started_at' => time(),
                'previous_installation' => $uninstall && is_array($state['installation'])
                    ? array_intersect_key($state['installation'], array_flip(['id', 'source', 'release', 'engine_version']))
                    : null];
            $state['journal'] = $journal;
            // Publishing the journal first makes an interrupted uninstall ineligible for every launch.
            self::event($storage, $state, $instance, $actor, $action, 'MANAGEMENT_PENDING', $id, $journal['id']);
        }

        try {
            if ($journal['action'] === 'uninstall') {
                AF_AGE_Configuration::saveMode(AF_AGE_Configuration::DISABLED);
                if ($active !== null) {
                    AF_AGE_ReleaseManifest::require($journal['phase'] === 'RESERVED' && $active === $journal['expected_active'],
                        'MANAGEMENT_RECOVERY');
                    AF_AGE_ReleaseManifest::require(AF_AGE_ManagedReleases::active($files, $root) === $active
                        && @unlink($root.'/state/active-release'), 'MANAGEMENT_RECOVERY');
                }
            } else {
                AF_AGE_ReleaseManifest::require($active === $journal['expected_active']
                    && $journal['release'] !== ($active['id'] ?? null), 'MANAGEMENT_ACTIVE_RELEASE');
            }
            $journal['phase'] = 'DETACHED';
            $state['journal'] = $journal;
            self::save($storage, $state);
            AF_AGE_ManagedReleases::erase($files, $root, $journal['release'], $journal['tree']);
            if ($journal['action'] === 'uninstall' && is_array($state['installation'])
                && ($state['installation']['stage'] ?? null) === 'INSTALLED') {
                $installation = $state['installation'];
                $installation['stage'] = 'REMOVED';
                $installation['removed_at'] = time();
                $storage->saveInstallation($installation);
            }
            $state['journal'] = null;
            unset($state['retained'][$journal['release']]);
            self::event($storage, $state, $instance, $actor, $action, 'MANAGEMENT_REMOVED', $journal['release'],
                $journal['id'], $journal['previous_installation'] ?? null);
            return 'MANAGEMENT_REMOVED';
        } catch (Throwable $error) {
            $state['journal'] = $journal;
            $state['journal']['error'] = self::code($error);
            self::event($storage, $state, $instance, $actor, $action, 'MANAGEMENT_RECOVERY', $journal['release'], $journal['id']);
            return 'MANAGEMENT_RECOVERY';
        }
    }

    private static function save(AF_AGE_GuardStorage $storage, array $state): void
    {
        $storage->initialize();
        $storage->saveManagement(['journal' => $state['journal'], 'history' => $state['history'], 'retained' => $state['retained'] ?? []]);
    }

    private static function event(AF_AGE_GuardStorage $storage, array $state, string $instance, int $actor, string $action,
        string $code, ?string $release = null, ?string $operation = null, ?array $previousInstallation = null): void
    {
        $state['history'][] = compact('instance', 'actor', 'action', 'code', 'release', 'operation') + ['time' => time(), 'previous_installation' => $previousInstallation];
        $state['history'] = array_slice($state['history'], -40);
        self::save($storage, $state);
    }

    private static function code(Throwable $error): string
    {
        $code = $error->getMessage();
        return AF_AGE_ReleaseTrust::isErrorCode($code) || preg_match('/\AMANAGEMENT_[A-Z_]+\z/D', $code)
            || in_array($code, ['INSTALL_BUSY', 'GUARD_BUSY', 'INSTALL_PATH', 'ENGINE_NOT_INSTALLED',
                'ENGINE_NOT_TRUSTED', 'SECURITY_ADMISSION_DENIED', 'UNKNOWN_DELIVERY_OUTCOME'], true)
            ? $code : 'MANAGEMENT_UNAVAILABLE';
    }
}
