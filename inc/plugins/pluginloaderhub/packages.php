<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

final class PLHub_Packages
{
    public function __construct(public readonly PLHub_Storage $store)
    {
    }

    public function registry(): array
    {
        return $this->store->read('manifests/registry.json')
            ?? ['schema' => 2, 'packages' => [], 'history' => [], 'pending' => null, 'settings' => [], 'uploads' => []];
    }

    private function save(array $state): void
    {
        $this->store->json('manifests/registry.json', $state);
    }

    private function writableRegistry(): array
    {
        $state = $this->registry();
        if ($state['pending'] !== null) {
            throw new RuntimeException('RECOVERY_REQUIRED');
        }
        return $state;
    }

    public function settings(array $state): array
    {
        global $mybb;
        return $state['settings'] + [
            'override' => (string)($mybb->settings['plhub_allow_override'] ?? '0') === '1',
            'cleanup' => (string)($mybb->settings['plhub_cleanup_packages'] ?? '1') === '1',
        ];
    }

    public function saveSettings(bool $override, bool $cleanup, string $revision): void
    {
        $this->store->locked(function () use ($override, $cleanup, $revision): void {
            $state = $this->writableRegistry();
            if (!hash_equals(hash('sha256', json_encode($this->settings($state), JSON_THROW_ON_ERROR)), $revision)) {
                throw new RuntimeException('PLAN_STALE');
            }
            $state['settings'] = ['override' => $override, 'cleanup' => $cleanup];
            $this->save($state);
        });
    }

    public function upload(array $upload): string
    {
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($upload['name'] ?? null)
            || !preg_match('/\A[^\x00-\x1F\x7F\/\\\\]{1,180}\.zip\z/iuD', $upload['name'])) {
            throw new RuntimeException('UPLOAD_REQUIRED');
        }
        $source = $upload['tmp_name'] ?? '';
        if (!is_string($source) || !is_uploaded_file($source)) {
            throw new RuntimeException('UPLOAD_REQUIRED');
        }
        $bytes = filesize($source);
        if ($bytes === false || $bytes < 22 || $bytes > PLHub_Archive::limits()['zip']) {
            throw new RuntimeException('ZIP_SIZE');
        }
        return $this->store->locked(function () use ($upload, $source, $bytes): string {
            $state = $this->writableRegistry();
            if (count(array_filter($state['uploads'], static fn(array $item): bool =>
                in_array($item['status'], ['uploaded', 'analyzed'], true))) >= 20) {
                throw new RuntimeException('UPLOAD_LIMIT');
            }
            $this->store->space($this->store->root, $bytes);
            $id = PLHub_Storage::id();
            $target = $this->store->path('incoming/'.$id.'.zip');
            $digest = PLHub_Storage::digest($source);
            if ($digest === null || !move_uploaded_file($source, $target)) {
                throw new RuntimeException('FILE_WRITE');
            }
            try {
                if (!chmod($target, 0600) || PLHub_Storage::digest($target) !== $digest) {
                    throw new RuntimeException('FILE_WRITE');
                }
                $state['uploads'][$id] = [
                    'id' => $id, 'name' => $upload['name'], 'digest' => $digest, 'bytes' => $bytes,
                    'time' => TIME_NOW, 'status' => 'uploaded',
                ];
                $this->save($state);
            } catch (Throwable $error) {
                self::unlink($target);
                throw $error;
            }
            return $id;
        });
    }

    private function snapshot(array $state, string $id): array
    {
        PLHub_Storage::checkId($id);
        $upload = $state['uploads'][$id] ?? null;
        if (!$upload || !in_array($upload['status'], ['uploaded', 'analyzed'], true)) {
            throw new RuntimeException('UPLOAD_UNKNOWN');
        }
        if (PLHub_Storage::digest($this->store->path('incoming/'.$id.'.zip')) !== $upload['digest']) {
            throw new RuntimeException('PACKAGE_CHANGED');
        }
        return $upload;
    }

    public function analyze(string $id): void
    {
        $this->store->locked(function () use ($id): void {
            $state = $this->writableRegistry();
            $upload = $this->snapshot($state, $id);
            $manifestPath = 'manifests/'.$id.'.json';
            $manifest = $this->store->read($manifestPath);
            if ($manifest === null) {
                if (is_dir($this->store->path('staging/'.$id))) {
                    $this->store->removeTree('staging/'.$id);
                }
                $manifest = PLHub_Archive::stage($this->store, $id, $this->store->path('incoming/'.$id.'.zip'));
                $this->preserveDocuments($id, $manifest['documents']);
                $this->store->json($manifestPath, ['schema' => 2, 'digest' => $upload['digest']] + $manifest);
            } elseif ($manifest['digest'] !== $upload['digest']) {
                throw new RuntimeException('PACKAGE_CHANGED');
            }
            $state['uploads'][$id]['status'] = 'analyzed';
            $this->save($state);
        });
    }

    private function preserveDocuments(string $id, array $documents): void
    {
        $this->store->space($this->store->root, array_sum(array_column($documents, 'size')));
        foreach ($documents as $name => $document) {
            $source = $this->store->path('staging/'.$id.'/'.$name);
            $target = $this->store->path('manifests/'.$id.'-documents/'.$name);
            PLHub_Storage::parents($this->store->root, dirname($target), 0700);
            if (PLHub_Storage::digest($target) !== $document['hash']) {
                PLHub_Storage::copy($source, $target, $document['hash'], 0600);
            }
        }
    }

    private function manifest(array $state, string $id): array
    {
        $upload = $this->snapshot($state, $id);
        $manifest = $this->store->read('manifests/'.$id.'.json');
        if ($upload['status'] !== 'analyzed' || $manifest === null || $manifest['digest'] !== $upload['digest']) {
            throw new RuntimeException('PACKAGE_NOT_ANALYZED');
        }
        return $manifest;
    }

    private static function activePlugins(): array
    {
        return $GLOBALS['cache']->read('plugins')['active'] ?? [];
    }

    public static function dependencies(array $manifest = []): array
    {
        global $mybb;
        $requirements = $manifest['declaration'] ?? [];
        $static = $manifest['plugins'] ?? [];
        $requirements['php'] ??= '8.1';
        $compatibility = array_values(array_unique(array_filter(array_column(array_filter($static), 'compatibility'))));
        if (!$compatibility && !isset($requirements['mybb'])) {
            $compatibility = ['18*'];
        }
        if (isset($requirements['mybb'])) {
            $compatibility[] = $requirements['mybb'];
        }
        $checks = [['PHP', $requirements['php'], PHP_VERSION,
            self::versionStatus(PHP_VERSION, $requirements['php'])]];
        foreach (array_unique($compatibility) as $pattern) {
            $version = (string)$mybb->version;
            if (preg_match('/\A[0-9.*]+\z/D', $pattern)) {
                $candidate = str_contains($pattern, '.') ? $version : (string)$mybb->version_code;
                $match = preg_match('~\A'.str_replace('\*', '[0-9.]*', preg_quote($pattern, '~')).'\z~D', $candidate);
                $status = $match ? 'compatible' : 'incompatible';
            } else {
                $status = 'unknown';
            }
            $checks[] = ['MyBB', $pattern, $version, $status];
        }
        $checks[] = ['ZipArchive', 'required', '', class_exists('ZipArchive') ? 'available' : 'missing'];
        $path = MYBB_ROOT.'inc/plugins/pluginlibrary.php';
        $library = is_file($path) && is_readable($path) && !is_link($path);
        $version = null;
        if ($library) {
            $source = file_get_contents($path, false, null, 0, 16384);
            if (is_string($source)
                && preg_match('/(?m)^\s*(?:public|var)\s+\$version\s*=\s*([0-9]+)\s*;/', $source, $match)) {
                $version = $match[1];
            }
        }
        $libraryHint = (bool)array_filter(array_column(array_filter($static), 'library_hint'));
        $libraryRule = $requirements['pluginlibrary'] ?? null;
        if ($libraryRule !== null) {
            $libraryStatus = !$library ? 'missing' : self::versionStatus($version, $libraryRule);
        } elseif (!$library) {
            $libraryStatus = $libraryHint ? 'suggested' : 'optional_missing';
        } else {
            $libraryStatus = $version === null ? 'unknown' : ($libraryHint ? 'suggested' : 'available');
        }
        $checks[] = ['PluginLibrary', $libraryRule ?? ($libraryHint ? 'suggested' : 'optional'), $version ?? '', $libraryStatus];
        foreach ($requirements['extensions'] ?? [] as $extension) {
            $checks[] = [$extension, 'required', '', extension_loaded($extension) ? 'available' : 'missing'];
        }
        $active = self::activePlugins();
        foreach ($requirements['plugins'] ?? [] as $plugin) {
            $checks[] = [$plugin, 'active_required', '',
                isset($active[$plugin]) ? 'available' : (isset($static[strtolower($plugin)]) ? 'included' : 'missing')];
        }
        if ($manifest) {
            $checks[] = ['additional', '', '', 'unknown'];
        }
        return $checks;
    }

    private static function versionStatus(?string $version, string $minimum): string
    {
        if ($version === null || !preg_match('/\A(?:>=\s*)?([0-9]+(?:\.[0-9]+){0,2})\+?\z/D', $minimum, $match)) {
            return 'unknown';
        }
        return version_compare($version, $match[1], '>=') ? 'compatible' : 'incompatible';
    }

    /** Existing files can only be changed after provenance has been established by a prior deployment. */
    private function destination(string $relative): array
    {
        PLHub_Storage::relative($relative);
        $lower = strtolower($relative);
        $name = basename($lower);
        $extension = pathinfo($lower, PATHINFO_EXTENSION);
        $segments = explode('/', $lower);
        if (preg_match('~\.(?:php[0-9]*|phtml|phar)/~iD', $relative)
            || preg_match('/\.(?:php[0-9]+|phtml|pht|phar|shtml|cgi|pl|sh|exe|ini|conf|config|htaccess|user\.ini)(?:\.|$)/iD', $relative)
            || in_array($name, ['web.config', 'composer.json', 'composer.lock', 'package.json'], true)) {
            throw new RuntimeException('PROTECTED_PATH');
        }
        $root = $this->store->forum;
        $unusual = false;
        if (count($segments) === 1) {
            $core = ['announcements', 'attachment', 'archive', 'calendar', 'captcha', 'editpost', 'forumdisplay',
                'config', 'global', 'index', 'install', 'settings', 'managegroup', 'member', 'memberlist', 'misc', 'modcp', 'moderation', 'newreply',
                'newthread', 'online', 'polls', 'portal', 'printthread', 'private', 'ratethread', 'report',
                'reputation', 'rss', 'search', 'sendthread', 'showteam', 'showthread', 'stats', 'syndication',
                'task', 'usercp', 'usercp2', 'warnings', 'xmlhttp', 'advancedfunctionality_gateway'];
            if ($extension !== 'php' || in_array(pathinfo($lower, PATHINFO_FILENAME), $core, true)) {
                throw new RuntimeException('PROTECTED_PATH');
            }
            $unusual = true;
        } elseif ($segments[0] === 'admin' && str_starts_with($relative, 'admin/')) {
            $root = $this->store->admin;
            $relative = substr($relative, 6);
            if (!in_array($segments[1], ['modules', 'jscripts', 'styles'], true) || count($segments) < 3
                || in_array($segments[2], ['advancedfunctionality', 'pluginloaderhub'], true)
                || ($extension === 'php' && $segments[1] !== 'modules')) {
                throw new RuntimeException('PROTECTED_PATH');
            }
            $unusual = $segments[1] === 'styles';
        } elseif ($segments[0] === 'inc') {
            if (!in_array($segments[1], ['plugins', 'languages'], true) || count($segments) < 3
                || preg_match('~(?:^|/)(?:advancedfunctionality|af_advancedfontawesome_bridge|pluginloaderhub|plugin_settings_shortcuts|pluginlibrary|hello(?:_pl)?)(?:[./_]|$)~', $lower)) {
                throw new RuntimeException('PROTECTED_PATH');
            }
        } elseif (!in_array($segments[0], ['jscripts', 'images', 'uploads'], true)) {
            throw new RuntimeException('PROTECTED_PATH');
        }
        $assets = ['js', 'css', 'json', 'xml', 'txt', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'otf', 'map', 'html'];
        if ($extension === 'php') {
            if (!preg_match('/\A[a-zA-Z0-9_]+\.php\z/D', basename($relative)) && $unusual) {
                throw new RuntimeException('PROTECTED_PATH');
            }
            if (in_array($segments[0], ['jscripts', 'images', 'uploads'], true)
                || preg_match('/(?:^|\.)(?:php|phtml|phar)\./i', $name)) {
                throw new RuntimeException('PROTECTED_PATH');
            }
        } elseif (!in_array($extension, $assets, true) || preg_match('/\.(php[0-9]*|phtml|phar)(?:\.|$)/', $name)) {
            throw new RuntimeException('PROTECTED_PATH');
        }
        if ($segments[0] === 'uploads') {
            if (!in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico'], true)) {
                throw new RuntimeException('PROTECTED_PATH');
            }
            $unusual = true;
        }
        $target = $root.'/'.$relative;
        if ($root === $this->store->forum && PLHub_Storage::within($target, $this->store->admin)) {
            throw new RuntimeException('PROTECTED_PATH');
        }
        $writable = PLHub_Storage::parents($root, dirname($target));
        $ancestor = dirname($target);
        while (!is_dir($ancestor)) {
            $ancestor = dirname($ancestor);
        }
        $destinationStat = stat($ancestor);
        $storageStat = stat($this->store->root);
        return [$root, $target, $unusual, $writable, $destinationStat && $storageStat
            && $destinationStat['dev'] === $storageStat['dev']];
    }

    private function visibleFile(array $row, ?array $record, array $owners, bool $override): array
    {
        try {
            [, $target, $unusual, $writable, $atomic] = $this->destination($row['path']);
            $row['unusual'] = $unusual;
            $row['before'] = PLHub_Storage::digest($target);
            $row['old_size'] = $row['before'] === null ? 0 : filesize($target);
            if ($row['old_size'] === false) {
                throw new RuntimeException('FILE_READ');
            }
            if (isset($owners[strtolower($row['path'])]) && $record === null) {
                $row['issue'] = 'OWNER_CONFLICT';
            } elseif ($record === null && $row['before'] !== null) {
                $row['issue'] = 'UNMANAGED_CONFLICT';
            } elseif ($record !== null && ($row['before'] !== $record['hash'] || $row['path'] !== $record['path'])) {
                $row['issue'] = 'LOCAL_CHANGE';
            } elseif ($row['before'] !== $row['after'] && !$writable) {
                $row['issue'] = 'DIRECTORY_WRITE';
            } elseif ($row['after'] !== null && $row['before'] !== $row['after'] && !$atomic) {
                $row['issue'] = 'ATOMIC_STORAGE_REQUIRED';
            } elseif (!$override && $row['after'] !== null && $row['before'] !== null && $row['before'] !== $row['after']) {
                $row['issue'] = 'OVERRIDE_DISABLED';
            }
            $row['kind'] = match (true) {
                $row['before'] === $row['after'] => 'unchanged',
                $row['before'] === null => 'create',
                $row['after'] === null => 'remove',
                default => 'replace',
            };
        } catch (RuntimeException $error) {
            $row['issue'] = $error->getMessage();
            $row['kind'] = 'blocked';
        }
        return $row;
    }

    public function plan(string $kind, string $uploadId, string $packageId, string $operationId = ''): array
    {
        $state = $this->registry();
        $plan = ['kind' => $kind, 'upload' => $uploadId, 'package' => $packageId, 'operation' => $operationId,
            'rows' => [], 'issues' => [], 'notices' => [], 'dependencies' => [], 'disk_bytes' => 0];
        if ($state['pending'] !== null) {
            $plan['issues'][] = 'RECOVERY_REQUIRED';
        }
        $old = $packageId === '' ? null : ($state['packages'][PLHub_Storage::checkId($packageId)] ?? null);
        $plan['old'] = $old;
        if (in_array($kind, ['update', 'remove', 'rollback'], true) && $old === null) {
            throw new RuntimeException('PACKAGE_UNKNOWN');
        }
        $owners = [];
        foreach ($state['packages'] as $entry) {
            $owners += $entry['files'];
        }
        $owned = $old['files'] ?? [];
        if ($kind === 'install' || $kind === 'update') {
            $manifest = $plan['manifest'] = $this->manifest($state, $uploadId);
            $plan['package'] = $packageId === '' ? $uploadId : $packageId;
            if ($kind === 'install' && isset($state['packages'][$plan['package']])) {
                throw new RuntimeException('PACKAGE_EXISTS');
            }
            $plan['dependencies'] = self::dependencies($manifest);
            foreach ($plan['dependencies'] as $dependency) {
                if (in_array($dependency[3], ['missing', 'incompatible'], true)) {
                    $plan['issues'][] = 'REQUIREMENTS_FAILED';
                    break;
                }
            }
            $incoming = array_filter($manifest['plugins'], static fn(?array $metadata): bool => $metadata !== null);
            if ($old !== null && !array_intersect_key($old['plugins'], $incoming)) {
                $plan['issues'][] = 'PACKAGE_IDENTITY_CHANGED';
            }
            foreach ($manifest['files'] as $file) {
                $key = strtolower($file['path']);
                $plan['rows'][$key] = $this->visibleFile([
                    'path' => $file['path'], 'after' => $file['hash'], 'size' => $file['size'],
                    'source' => 'staging/'.$uploadId.'/'.$file['source'],
                ], $owned[$key] ?? null, $owners, $this->settings($state)['override']);
            }
            foreach (array_diff_key($owned, $plan['rows']) as $key => $file) {
                $row = $this->visibleFile([
                    'path' => $file['path'], 'after' => $file['hash'], 'size' => 0, 'source' => null,
                ], $file, $owners, true);
                $row['kind'] = 'obsolete_keep';
                if (($row['issue'] ?? null) === 'LOCAL_CHANGE') {
                    $plan['notices'][] = 'LOCAL_CHANGE';
                    unset($row['issue']);
                }
                $plan['rows'][$key] = $row;
            }
        } elseif ($kind === 'remove') {
            if (array_intersect_key($old['plugins'], self::activePlugins())) {
                $plan['issues'][] = 'DEACTIVATE_FIRST';
            }
            foreach ($owned as $key => $file) {
                $plan['rows'][$key] = $this->visibleFile([
                    'path' => $file['path'], 'after' => null, 'size' => 0, 'source' => null,
                ], $file, $owners, true);
            }
        } elseif ($kind === 'rollback') {
            $record = $this->store->read('journal/'.PLHub_Storage::checkId($operationId).'.json');
            if ($record === null || $record['package'] !== $packageId || $old['last'] !== $operationId
                || !in_array($record['kind'], ['install', 'update', 'remove'], true)) {
                throw new RuntimeException('ROLLBACK_STALE');
            }
            if (array_intersect_key($old['plugins'], self::activePlugins())) {
                $plan['issues'][] = 'DEACTIVATE_FIRST';
            }
            $plan['restore'] = $record['prior'];
            foreach ($record['rows'] as $key => $previous) {
                $source = $previous['before'] === null ? null : 'backups/'.$operationId.'/'.$previous['path'];
                $row = $this->visibleFile([
                    'path' => $previous['path'], 'after' => $previous['before'], 'size' => $previous['old_size'],
                    'source' => $source, 'restore_mode' => $previous['mode'] ?? 0644,
                ], $owned[$key] ?? null, $owners, true);
                if (($row['before'] ?? null) !== $previous['after']) {
                    $row['issue'] = 'LOCAL_CHANGE';
                } elseif ($source !== null && PLHub_Storage::digest($this->store->path($source)) !== $row['after']) {
                    $row['issue'] = 'BACKUP_CHANGED';
                }
                $plan['rows'][$key] = $row;
            }
        } else {
            throw new RuntimeException('INVALID_OPERATION');
        }
        foreach ($plan['rows'] as $row) {
            if (in_array($row['kind'], ['create', 'remove', 'replace'], true)) {
                $plan['disk_bytes'] += $row['size'] + $row['old_size'];
            }
        }
        $plan['token'] = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
        return $plan;
    }

    public function execute(string $kind, string $upload, string $package, string $operation, string $token): string
    {
        return $this->store->locked(function () use ($kind, $upload, $package, $operation, $token): string {
            $state = $this->writableRegistry();
            $plan = $this->plan($kind, $upload, $package, $operation);
            if (!hash_equals($plan['token'], $token)) {
                throw new RuntimeException('PLAN_STALE');
            }
            if ($plan['issues'] || array_filter($plan['rows'], static fn(array $row): bool => isset($row['issue']))) {
                throw new RuntimeException('PLAN_BLOCKED');
            }
            $rows = array_filter($plan['rows'], static fn(array $row): bool => in_array($row['kind'], ['create', 'remove', 'replace'], true));
            $id = PLHub_Storage::id();
            $this->prepare($id, $rows);
            $record = ['schema' => 2, 'id' => $id, 'package' => $plan['package'], 'kind' => $kind,
                'prior' => $plan['old'], 'rows' => $rows, 'time' => TIME_NOW, 'user' => (int)$GLOBALS['mybb']->user['uid']];
            $this->store->json('journal/'.$id.'.json', $record);
            $state['pending'] = $id;
            $this->save($state);
            try {
                foreach ($rows as $row) {
                    $this->apply($row, $row['before'], $row['after'], $row['source'], $row['restore_mode'] ?? $row['mode'] ?? 0644);
                }
                $committed = $this->commit($state, $plan, $id);
                $this->save($committed);
            } catch (Throwable $error) {
                $this->restore($state, $record);
                throw $error;
            }
            if ($upload !== '' && in_array($kind, ['install', 'update'], true)) {
                try {
                    $this->cleanUpload($upload, $this->settings($state)['cleanup']);
                } catch (Throwable $error) {
                    error_log('[PluginLoaderHub] CLEANUP_FAILED '.$upload.' '.$error->getMessage());
                    return 'CLEANUP_FAILED';
                }
            }
            return 'OPERATION_DONE';
        });
    }

    private function prepare(string $id, array &$rows): void
    {
        $this->store->space($this->store->root, array_sum(array_column($rows, 'old_size')));
        $this->store->space($this->store->forum, array_sum(array_column($rows, 'size')));
        if ($this->store->admin !== $this->store->forum) {
            $this->store->space($this->store->admin, array_sum(array_column($rows, 'size')));
        }
        foreach ($rows as &$row) {
            [, $target] = $this->destination($row['path']);
            if ($row['before'] !== PLHub_Storage::digest($target)
                || ($row['source'] !== null && PLHub_Storage::digest($this->store->path($row['source'])) !== $row['after'])) {
                throw new RuntimeException('PLAN_STALE');
            }
            if ($row['before'] === null) {
                continue;
            }
            $mode = fileperms($target);
            if ($mode === false) {
                throw new RuntimeException('FILE_READ');
            }
            $row['mode'] = $mode & 0777;
            $backup = $this->store->path('backups/'.$id.'/'.$row['path']);
            PLHub_Storage::parents($this->store->root, dirname($backup), 0700);
            PLHub_Storage::copy($target, $backup, $row['before'], 0600);
        }
        unset($row);
    }

    private function apply(array $row, ?string $expected, ?string $result, ?string $source, int $mode): void
    {
        [$root, $target, , , $atomic] = $this->destination($row['path']);
        if (PLHub_Storage::digest($target) !== $expected) {
            throw new RuntimeException('PLAN_STALE');
        }
        if ($result === null) {
            self::unlink($target);
        } else {
            if (!$atomic || $source === null) {
                throw new RuntimeException('ATOMIC_STORAGE_REQUIRED');
            }
            PLHub_Storage::parents($root, dirname($target), 0755);
            PLHub_Storage::copy($this->store->path($source), $target, $result, $mode, $this->store->path('tmp'));
        }
        if (PLHub_Storage::digest($target) !== $result) {
            throw new RuntimeException('FILE_VERIFY');
        }
    }

    private function commit(array $state, array $plan, string $operation): array
    {
        $id = $plan['package'];
        $entry = $plan['old'];
        if (in_array($plan['kind'], ['install', 'update'], true)) {
            $manifest = $plan['manifest'];
            $plugins = array_filter($manifest['plugins'], static fn(?array $metadata): bool => $metadata !== null);
            foreach ($plan['rows'] as $key => $row) {
                if ($row['kind'] !== 'obsolete_keep') {
                    $entry['files'][$key] = ['path' => $row['path'], 'hash' => $row['after']];
                }
            }
            $entry['plugins'] = $plugins + ($entry['plugins'] ?? []);
            $entry['id'] = $id;
            $entry['name'] = $manifest['declaration']['name'] ?? (count($plugins) === 1 ? reset($plugins)['name'] ?? key($plugins) : $state['uploads'][$plan['upload']]['name']);
            $entry['version'] = $manifest['declaration']['version'] ?? (count($plugins) === 1 ? reset($plugins)['version'] ?? null : null);
            $entry['source'] = $manifest['declaration']['source'] ?? null;
            $entry['status'] = 'deployed';
            $entry['manifest'] = $plan['upload'];
            $entry['dependencies'] = $plan['dependencies'];
            $state['uploads'][$plan['upload']]['status'] = 'archived';
        } elseif ($plan['kind'] === 'remove') {
            $entry['files'] = [];
            $entry['status'] = 'removed';
        } elseif ($plan['restore'] === null) {
            $entry['files'] = [];
            $entry['status'] = 'removed';
        } else {
            $entry = $plan['restore'];
        }
        $entry['last'] = $operation;
        $state['packages'][$id] = $entry;
        $state['history'][$operation] = [
            'id' => $operation, 'package' => $id, 'kind' => $plan['kind'], 'time' => TIME_NOW, 'status' => 'completed',
            'backups' => count(array_filter($plan['rows'], static fn(array $row): bool =>
                in_array($row['kind'], ['replace', 'remove'], true) && $row['before'] !== null)),
        ];
        $state['pending'] = null;
        return $state;
    }

    public function recover(string $id): void
    {
        $this->store->locked(function () use ($id): void {
            $state = $this->registry();
            if ($state['pending'] !== PLHub_Storage::checkId($id)) {
                throw new RuntimeException('PLAN_STALE');
            }
            $record = $this->store->read('journal/'.$id.'.json');
            if ($record === null) {
                throw new RuntimeException('RECOVERY_REQUIRED');
            }
            $this->restore($state, $record);
        });
    }

    private function restore(array $state, array $record): void
    {
        try {
            foreach (array_reverse($record['rows'], true) as $row) {
                [, $target] = $this->destination($row['path']);
                $current = PLHub_Storage::digest($target);
                if ($current === $row['before']) {
                    continue;
                }
                $source = $row['before'] === null ? null : 'backups/'.$record['id'].'/'.$row['path'];
                $this->apply($row, $row['after'], $row['before'], $source, $row['mode'] ?? 0644);
            }
            $state['history'][$record['id']] = [
                'id' => $record['id'], 'package' => $record['package'], 'kind' => $record['kind'],
                'time' => TIME_NOW, 'status' => 'recovered',
            ];
            $state['pending'] = null;
            $this->save($state);
        } catch (Throwable $error) {
            error_log('[PluginLoaderHub] RECOVERY_REQUIRED '.$record['id'].' '.$error->getMessage());
            throw new RuntimeException('RECOVERY_REQUIRED', 0, $error);
        }
    }

    private static function unlink(string $path): void
    {
        if (!PLHub_Storage::file($path) || !unlink($path)) {
            throw new RuntimeException('CLEANUP_FAILED');
        }
    }

    private function cleanUpload(string $id, bool $zip): void
    {
        $relative = 'staging/'.$id;
        $incoming = $this->store->path('incoming/'.$id.'.zip');
        if ($zip && PLHub_Storage::file($incoming)) {
            self::unlink($incoming);
        }
        if (is_dir($this->store->path($relative))) {
            $this->store->removeTree($relative);
        }
    }

    public function discard(string $id): void
    {
        $this->store->locked(function () use ($id): void {
            $state = $this->writableRegistry();
            $upload = $state['uploads'][PLHub_Storage::checkId($id)] ?? null;
            if (!$upload) {
                throw new RuntimeException('UPLOAD_UNKNOWN');
            }
            $state['uploads'][$id]['status'] = 'discarded';
            $this->save($state);
            $this->cleanUpload($id, true);
        });
    }

    public function indexLegacy(): void
    {
        $this->store->locked(function (): void {
            $state = $this->writableRegistry();
            $records = self::legacy();
            $state['legacy'] = ['observed' => TIME_NOW, 'status' => 'legacy_unverified', 'entries' => $records];
            $this->save($state);
        });
    }

    public static function legacy(): array
    {
        $base = MYBB_ROOT.'inc/plugins/pluginloaderhub/';
        $files = [];
        foreach (['packages/*.zip', '.deploy.*.json', '.backup', 'tmp'] as $pattern) {
            foreach (glob($base.$pattern) ?: [] as $item) {
                $files[] = substr($item, strlen($base));
            }
        }
        return $files;
    }

    public function fileStatus(array $package): string
    {
        foreach ($package['files'] as $file) {
            try {
                [, $target] = $this->destination($file['path']);
                if (PLHub_Storage::digest($target) !== $file['hash']) {
                    return 'LOCAL_CHANGE';
                }
            } catch (RuntimeException) {
                return 'LOCAL_CHANGE';
            }
        }
        return $package['status'];
    }
}
