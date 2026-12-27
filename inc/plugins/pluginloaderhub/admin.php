<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

final class PLHub_Admin
{
    private const TABS = [
        'index' => 'index', 'wizard' => 'index', 'packages' => 'index', 'dependencies' => 'index',
        'history' => 'history', 'backups' => 'history', 'diagnostics' => 'index', 'settings' => 'settings',
    ];
    private const PERMISSIONS = [
        'install' => 'install', 'update' => 'update', 'remove' => 'delete', 'rollback' => 'rollback',
    ];

    public static function dispatch(): void
    {
        global $mybb, $page, $lang;
        pluginloaderhub_load_language();
        $action = $mybb->get_input('action') ?: 'index';
        require_once __DIR__.'/storage-setup.php';
        if ($action === 'storage') {
            PLHub_Storage_Setup::dispatch();
            return;
        }
        self::requirePermission('index');
        $error = '';
        $storageDiagnosis = '';
        $manager = null;
        $state = ['packages' => [], 'uploads' => [], 'history' => [], 'pending' => null];
        try {
            try {
                $storage = new PLHub_Storage();
            } catch (RuntimeException $exception) {
                $storageDiagnosis = $exception->getMessage();
                throw $exception;
            }
            $manager = new PLHub_Packages($storage);
            if ($mybb->request_method === 'post') {
                self::submit($manager, $action);
            }
            $state = $manager->registry();
        } catch (Throwable $exception) {
            $error = self::failure($exception);
            $manager = null;
        }
        if (!isset(self::TABS[$action]) && $action !== 'preview') {
            $action = $error === '' ? 'index' : 'wizard';
        }
        self::requirePermission($action === 'preview' ? 'preview' : self::TABS[$action]);
        if ($storageDiagnosis === 'STORAGE_NOT_CONFIGURED' && $mybb->request_method === 'get'
            && in_array($action, ['index', 'wizard', 'settings'], true) && PLHub_Storage_Setup::allowed()) {
            admin_redirect(PLHub_Storage_Setup::URL);
        }
        $plan = null;
        if ($manager !== null && $action === 'preview') {
            try {
                [$kind, $upload, $package, $operation] = self::inputs();
                if (!isset(self::PERMISSIONS[$kind])) {
                    throw new RuntimeException('INVALID_OPERATION');
                }
                $plan = $manager->plan($kind, $upload, $package, $operation);
            } catch (Throwable $exception) {
                $error = self::failure($exception);
            }
        }
        $page->add_breadcrumb_item('PluginLoaderHub', self::url('index'));
        $page->output_header('PluginLoaderHub '.PLUGINLOADERHUB_VERSION);
        $shared = is_callable(['AF_Admin_UI', 'globalEnabled']) && AF_Admin_UI::globalEnabled();
        echo '<section class="'.($shared ? 'af-acp-root ' : '').'af-plhub">';
        if ($shared) {
            AF_Admin_UI::heading('installation', 'PluginLoaderHub', self::label('description'));
        }
        $tabs = [];
        foreach (self::TABS as $tab => $permission) {
            if (pluginloaderhub_admin_allowed($permission)) {
                $tabs[$tab] = ['title' => self::label($tab), 'link' => self::html(self::url($tab))];
            }
        }
        $page->output_nav_tabs($tabs, $action === 'preview' ? 'wizard' : $action);
        if ($storageDiagnosis === 'STORAGE_NOT_CONFIGURED') {
            echo '<p class="af-acp-alert" role="status">'.self::html(self::label('storage_intro')).' '
                .self::html(self::label(PLHub_Storage_Setup::allowed() ? 'storage_first_run' : 'storage_contact_owner')).'</p>';
        } elseif ($error !== '') {
            $page->output_error(self::html($error));
        }
        if (($manager === null || $action === 'settings' || $action === 'diagnostics') && PLHub_Storage_Setup::allowed()) {
            echo '<p>'.self::link(PLHub_Storage_Setup::URL, self::label('storage_setup'), true).'</p>';
        }
        if ($state['pending'] !== null) {
            $page->output_error(self::html(self::label('RECOVERY_REQUIRED').' '.$state['pending']));
        }

        if ($manager !== null || in_array($action, ['index', 'dependencies', 'diagnostics'], true)) {
            match ($action) {
                'index' => self::catalog($manager, $state),
                'wizard' => self::wizard($manager, $state),
                'packages' => self::packages($manager, $state),
                'dependencies' => self::dependencies(PLHub_Packages::dependencies()),
                'history' => self::history($state, false),
                'backups' => self::history($state, true),
                'diagnostics' => self::diagnostics($manager, $state),
                'settings' => self::settings($manager, $state),
                'preview' => $plan !== null ? self::preview($plan) : null,
            };
        } else {
            echo '<p>'.self::html(self::label('storage_registry_unknown')).'</p>';
        }
        echo '</section>';
        $page->output_footer();
    }

    private static function requirePermission(string $action): void
    {
        global $lang;
        if (!pluginloaderhub_admin_allowed($action)) {
            http_response_code(403);
            exit(self::html($lang->access_denied));
        }
    }

    private static function inputs(): array
    {
        global $mybb;
        return array_map(static fn(string $key): string => $mybb->get_input($key),
            ['operation_kind', 'upload_id', 'package_id', 'operation_id']);
    }

    private static function submit(PLHub_Packages $manager, string $action): void
    {
        global $mybb;
        if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
            throw new RuntimeException('INVALID_POST_KEY');
        }
        [$kind, $upload, $package, $operation] = self::inputs();
        $notice = 'OPERATION_DONE';
        switch ($action) {
            case 'upload':
                self::requirePermission('upload');
                $manager->upload($_FILES['plhub_zip'] ?? []);
                $redirect = self::url('wizard');
                break;
            case 'analyze':
                self::requirePermission('preview');
                $manager->analyze($upload);
                $redirect = self::url('preview', [
                    'operation_kind' => $package === '' ? 'install' : 'update',
                    'upload_id' => $upload, 'package_id' => $package,
                ]);
                break;
            case 'execute':
                self::requirePermission('preview');
                if (!isset(self::PERMISSIONS[$kind]) || $mybb->get_input('confirmed') !== '1') {
                    throw new RuntimeException('INVALID_OPERATION');
                }
                self::requirePermission(self::PERMISSIONS[$kind]);
                $notice = $manager->execute($kind, $upload, $package, $operation, $mybb->get_input('plan_token'));
                $redirect = self::url('packages');
                break;
            case 'recover':
                self::requirePermission('rollback');
                self::confirm();
                $manager->recover($operation);
                $redirect = self::url('diagnostics');
                break;
            case 'discard':
                self::requirePermission('delete');
                self::confirm();
                $manager->discard($upload);
                $redirect = self::url('wizard');
                break;
            case 'save_settings':
                self::requirePermission('settings');
                $manager->saveSettings($mybb->get_input('override') === '1', $mybb->get_input('cleanup') === '1',
                    $mybb->get_input('revision'));
                $redirect = self::url('settings');
                break;
            case 'index_legacy':
                self::requirePermission('settings');
                $manager->indexLegacy();
                $redirect = self::url('diagnostics');
                break;
            default:
                throw new RuntimeException('INVALID_OPERATION');
        }
        flash_message(self::html(self::label($notice)), $notice === 'OPERATION_DONE' ? 'success' : 'error');
        admin_redirect($redirect);
    }

    private static function confirm(): void
    {
        if ($GLOBALS['mybb']->get_input('confirmed') !== '1') {
            throw new RuntimeException('INVALID_OPERATION');
        }
    }

    private static function url(string $action, array $params = []): string
    {
        return 'index.php?'.http_build_query(['module' => 'pluginloaderhub', 'action' => $action] + $params);
    }

    private static function html(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function label(string $key): string
    {
        $name = 'plhub_'.$key;
        return $GLOBALS['lang']->{$name} ?? $key;
    }

    private static function failure(Throwable $error): string
    {
        $code = $error->getMessage();
        if ($error instanceof RuntimeException && preg_match('/\A[A-Z0-9_]+\z/D', $code)) {
            return self::label($code).' ['.$code.']';
        }
        error_log('[PluginLoaderHub] '.$error->getMessage());
        return self::label('OPERATION_FAILED');
    }

    private static function link(string $url, string $label, bool $primary = false): string
    {
        $shared = is_callable(['AF_Admin_UI', 'globalEnabled']) && AF_Admin_UI::globalEnabled();
        if ($shared) {
            return AF_Admin_UI::link($url, $label, $primary);
        }
        return '<a'.($primary ? ' class="submit_button"' : '').' href="'.self::html($url).'">'.self::html($label).'</a>';
    }

    private static function table(string $title, array $headings, array $rows): void
    {
        $table = new Table();
        foreach ($headings as $heading) {
            $table->construct_header(self::html(self::label($heading)));
        }
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $table->construct_cell($cell);
            }
            $table->construct_row();
        }
        if (!$rows) {
            $table->construct_cell(self::html(self::label('empty')), ['colspan' => count($headings)]);
            $table->construct_row();
        }
        $table->output(self::html(self::label($title)));
    }

    private static function form(string $action, string $label, array $data = [], string $controls = '', bool $multipart = false): string
    {
        global $mybb;
        $fields = '<input type="hidden" name="my_post_key" value="'.self::html($mybb->post_code).'" />';
        foreach ($data as $name => $value) {
            $fields .= '<input type="hidden" name="'.self::html($name).'" value="'.self::html($value).'" />';
        }
        return '<form class="af-plhub-operation" method="post" action="'.self::html(self::url($action)).'"'
            .($multipart ? ' enctype="multipart/form-data"' : '').'>'.$fields.$controls
            .'<button type="submit" class="submit_button">'.self::html(self::label($label)).'</button></form>';
    }

    private static function checkbox(string $name, string $label, bool $checked = false, bool $required = false): string
    {
        return '<label><input type="checkbox" value="1" name="'.self::html($name).'"'
            .($checked ? ' checked' : '').($required ? ' required' : '').' /> '
            .self::html(self::label($label)).'</label> ';
    }

    private static function counts(array $counts): void
    {
        echo '<dl style="display:flex; flex-wrap:wrap; gap:8px">';
        foreach ($counts as $key => $count) {
            echo '<div class="border_wrapper" style="min-width:9rem; flex:1; padding:.55rem">'
                .'<dt>'.self::html(self::label($key)).'</dt><dd style="margin:.3rem 0 0;font-size:1.3em">'
                .self::html($count === null ? self::label('storage_registry_unknown') : (string)$count).'</dd></div>';
        }
        echo '</dl>';
    }

    private static function catalog(?PLHub_Packages $manager, array $state): void
    {
        global $cache;
        $owners = $status = [];
        $counts = ['managed' => 0, 'manual' => 0, 'attention' => 0];
        foreach ($state['packages'] as $id => $package) {
            if ($package['status'] === 'deployed') {
                $status[$id] = $manager?->fileStatus($package);
                foreach ($package['plugins'] as $plugin => $metadata) {
                    $owners[$plugin] = $id;
                }
            }
        }
        $active = $cache->read('plugins')['active'] ?? [];
        $rows = [];
        $metadataById = [];
        foreach (glob(MYBB_ROOT.'inc/plugins/*.php') ?: [] as $file) {
            $id = basename($file, '.php');
            if (preg_match('/\A[a-zA-Z0-9_]+\z/D', $id) && !is_link($file)) {
                $metadata = PLHub_Archive::pluginInfo($file, $id);
                if ($metadata !== null) {
                    $metadataById[$id] = $metadata;
                }
            }
        }
        $links = function_exists('plugin_settings_shortcuts_links')
            ? plugin_settings_shortcuts_links(array_keys($metadataById), $metadataById)
            : [];
        foreach ($metadataById as $id => $metadata) {
            $packageId = $owners[strtolower($id)] ?? null;
            $type = match (true) {
                $packageId !== null => 'managed',
                $id === 'advancedfunctionality' => 'af_component',
                $id === 'pluginlibrary' => 'library',
                in_array($id, ['hello', 'hello_pl'], true) => 'demo',
                in_array($id, ['pluginloaderhub', 'plugin_settings_shortcuts'], true) => 'service',
                isset($active[$id]) => 'manual',
                default => 'unmanaged',
            };
            if ($packageId !== null) {
                ++$counts['managed'];
            } elseif (in_array($type, ['manual', 'unmanaged'], true)) {
                ++$counts['manual'];
            }
            $fileStatus = $status[$packageId] ?? '';
            $dependencyIssue = $packageId && array_filter($state['packages'][$packageId]['dependencies'],
                static fn(array $check): bool => in_array($check[3], ['missing', 'incompatible', 'suggested', 'included'], true));
            if ($fileStatus === 'LOCAL_CHANGE' || $dependencyIssue) {
                ++$counts['attention'];
            }
            $settings = self::settingsLink($id, $links[$id] ?? []);
            $rows[] = [
                '<strong>'.self::html($metadata['name'] ?? $id).'</strong><br /><small>'
                    .self::html($id.' · '.($metadata['version'] ?? self::label('unknown'))).'</small>',
                self::html(self::label(isset($active[$id]) ? 'active' : ($id === 'pluginlibrary' ? 'available' : 'inactive'))),
                self::html(self::label($manager === null && in_array($type, ['manual', 'unmanaged'], true) ? 'unknown' : $type)),
                self::html($fileStatus === '' ? '—' : self::label($fileStatus)),
                self::html($dependencyIssue ? self::label('attention') : '—'),
                $settings,
            ];
        }
        self::counts($manager === null ? array_fill_keys(array_keys($counts), null) : $counts);
        if ($manager !== null && pluginloaderhub_admin_allowed('upload')) {
            echo '<p>'.self::link(self::url('wizard'), self::label('install_zip'), true).'</p>';
        }
        self::table('catalog', ['extension', 'status', 'origin', 'files', 'dependencies', 'controls'], $rows);
    }

    private static function settingsLink(string $id, array $links): string
    {
        if ($id === 'pluginloaderhub' && pluginloaderhub_admin_allowed('settings')) {
            return self::link(self::url('settings'), self::label('settings'));
        }
        if ($id === 'advancedfunctionality' && is_file(MYBB_ADMIN_DIR.'modules/advancedfunctionality/module_meta.php')
            && isset($GLOBALS['cache']->read('plugins')['active']['advancedfunctionality'])
            && check_admin_permissions(['module' => 'advancedfunctionality', 'action' => 'index'], false)) {
            return self::link('index.php?module=advancedfunctionality', self::label('settings'));
        }
        return $links ? implode(' · ', array_map(static fn(array $link): string => self::link($link['url'], $link['label']), $links)) : '—';
    }

    private static function wizard(?PLHub_Packages $manager, array $state): void
    {
        if ($manager === null) {
            return;
        }
        echo '<p>'.self::html(self::label('steps')).'</p>';
        if (pluginloaderhub_admin_allowed('upload')) {
            $input = '<label>'.self::html(self::label('archive')).' <input type="file" name="plhub_zip" accept=".zip" required /></label> ';
            echo self::form('upload', 'upload_zip', [], $input, true);
        }
        $packages = '<option value="">'.self::html(self::label('new_package')).'</option>';
        foreach ($state['packages'] as $package) {
            if ($package['status'] === 'deployed') {
                $packages .= '<option value="'.self::html($package['id']).'">'.self::html($package['name']).'</option>';
            }
        }
        $select = '<label>'.self::html(self::label('package')).' <select name="package_id">'.$packages.'</select></label> ';
        $rows = [];
        foreach (array_reverse($state['uploads']) as $upload) {
            if ($upload['status'] === 'discarded') {
                continue;
            }
            $buttons = '';
            if (pluginloaderhub_admin_allowed('preview') && in_array($upload['status'], ['uploaded', 'analyzed'], true)) {
                $buttons .= self::form('analyze', 'analyze', ['upload_id' => $upload['id']], $select);
            }
            if (pluginloaderhub_admin_allowed('delete')) {
                $buttons .= self::form('discard', 'discard', ['upload_id' => $upload['id']],
                    self::checkbox('confirmed', 'confirm_discard', false, true));
            }
            $rows[] = [self::html($upload['name']), self::html(self::label($upload['status'])), $buttons];
        }
        self::table('archives', ['archive', 'status', 'controls'], $rows);
    }

    private static function preview(array $plan): void
    {
        $manifest = $plan['manifest'] ?? null;
        echo '<p>'.self::html(self::label('steps')).'</p>';
        if ($manifest !== null) {
            $version = $manifest['declaration']['version'] ?? null;
            if ($version === null && count($manifest['plugins']) === 1) {
                $version = (reset($manifest['plugins']) ?: [])['version'] ?? null;
            }
            $metadata = [
                'package' => $plan['package'],
                'archive' => $plan['upload'],
                'version' => $version ?? self::label('unknown'),
                'previous_version' => $plan['old']['version'] ?? '—',
                'source_layout' => $manifest['prefix'] ?: '/',
                'components' => implode(', ', array_keys($manifest['plugins'])),
                'digest' => $manifest['digest'],
                'disk_bytes' => get_friendly_size($plan['disk_bytes']),
            ];
            foreach ($metadata as $key => $value) {
                echo '<p><strong>'.self::html(self::label($key)).'</strong> '.self::html($value).'</p>';
            }
            if ($manifest['documents']) {
                echo '<p><strong>'.self::html(self::label('included_documents')).'</strong> '
                    .self::html(implode(', ', array_keys($manifest['documents']))).'</p>';
            }
            self::dependencies($plan['dependencies']);
        }
        foreach (array_unique($plan['issues']) as $issue) {
            echo '<p class="error">'.self::html(self::label($issue)).'</p>';
        }
        foreach (array_unique($plan['notices']) as $notice) {
            echo '<p>'.self::html(self::label($notice)).'</p>';
        }
        $counts = ['create' => 0, 'replace' => 0, 'blocked' => 0, 'unchanged' => 0, 'remove' => 0, 'obsolete_keep' => 0];
        $rows = [];
        foreach ($plan['rows'] as $row) {
            $kind = isset($row['issue']) ? 'blocked' : $row['kind'];
            ++$counts[$kind];
            $rows[] = [self::html($row['path']), self::html(self::label($kind)),
                self::html(isset($row['issue']) ? self::label($row['issue']) : (!empty($row['unusual']) ? self::label('unusual') : '—'))];
        }
        self::counts($counts);
        self::table('file_plan', ['files', 'operation', 'diagnostics'], $rows);
        echo '<p>'.self::html(self::label('backup_notice')).'</p>';
        echo '<p>'.self::html(self::label('trust_notice')).'</p>';
        if (in_array($plan['kind'], ['update', 'rollback', 'remove'], true)) {
            echo '<p>'.self::html(self::label('database_notice')).'</p>';
        }
        echo '<p>'.self::link(self::url('wizard'), $GLOBALS['lang']->cancel).'</p>';
        if (!$plan['issues'] && !$counts['blocked'] && pluginloaderhub_admin_allowed(self::PERMISSIONS[$plan['kind']])) {
            echo self::form('execute', 'confirm_'.$plan['kind'], [
                'operation_kind' => $plan['kind'], 'package_id' => $plan['kind'] === 'install' ? '' : $plan['package'],
                'upload_id' => $plan['upload'], 'operation_id' => $plan['operation'], 'plan_token' => $plan['token'],
            ], self::checkbox('confirmed', 'confirm_plan', false, true));
        }
    }

    private static function dependencies(array $checks): void
    {
        $rows = [];
        foreach ($checks as [$name, $requirement, $value, $status]) {
            $rows[] = [self::html(self::label($name)), self::html(self::label($requirement)),
                self::html($value === '' ? '—' : $value), self::html(self::label($status))];
        }
        self::table('dependencies', ['dependency', 'requirement', 'detected', 'status'], $rows);
        echo '<p>'.self::html(self::label('dependency_notice')).'</p>';
    }

    private static function packages(?PLHub_Packages $manager, array $state): void
    {
        $rows = [];
        foreach ($state['packages'] as $package) {
            $links = [];
            if (pluginloaderhub_admin_allowed('preview')) {
                if ($package['status'] === 'deployed' && pluginloaderhub_admin_allowed('delete')) {
                    $links[] = self::link(self::url('preview', ['operation_kind' => 'remove', 'package_id' => $package['id']]), self::label('preview_remove'));
                }
                $last = $state['history'][$package['last']] ?? [];
                if (pluginloaderhub_admin_allowed('rollback') && in_array($last['kind'] ?? '', ['install', 'update', 'remove'], true)) {
                    $links[] = self::link(self::url('preview', [
                        'operation_kind' => 'rollback', 'package_id' => $package['id'], 'operation_id' => $package['last'],
                    ]), self::label('preview_rollback'));
                }
            }
            $rows[] = [self::html($package['name']).'<br /><small>'.self::html($package['id']).'</small>',
                self::html($package['version'] ?? self::label('unknown')), self::html(self::label($manager?->fileStatus($package) ?? 'unknown')),
                self::html(implode(', ', array_keys($package['plugins']))), implode(' · ', $links)];
        }
        echo '<p>'.self::html(self::label('activation_notice')).' '
            .self::link('index.php?module=config-plugins', self::label('mybb_plugins')).'</p>';
        self::table('packages', ['package', 'version', 'status', 'components', 'controls'], $rows);
    }

    private static function history(array $state, bool $backups): void
    {
        $rows = [];
        foreach (array_reverse($state['history']) as $item) {
            if ($backups && empty($item['backups'])) {
                continue;
            }
            $rows[] = [self::html($item['id']), self::html($item['package']), self::html(self::label('op_'.$item['kind'])),
                self::html(my_date('relative', $item['time'])), self::html(self::label($item['status']))];
            if ($backups) {
                $rows[array_key_last($rows)][] = self::html($item['backups']);
            }
        }
        $headers = ['deployment', 'package', 'operation', 'date', 'status'];
        if ($backups) {
            $headers[] = 'files';
        }
        self::table($backups ? 'backups' : 'history', $headers, $rows);
    }

    private static function diagnostics(?PLHub_Packages $manager, array $state): void
    {
        $legacy = array_unique(array_merge(PLHub_Packages::legacy(), $state['legacy']['entries'] ?? []));
        if ($manager !== null) {
            echo '<p>'.self::html(self::label('storage_ready')).'</p>';
        }
        if ($legacy) {
            echo '<p>'.self::html(self::label('legacy_notice')).'</p>';
            self::table('legacy', ['archive', 'status'], array_map(static fn(string $item): array =>
                [self::html($item), self::html(self::label('legacy_unverified'))], $legacy));
            if ($manager !== null && pluginloaderhub_admin_allowed('settings')) {
                echo self::form('index_legacy', 'index_legacy');
            }
        }
        if ($state['pending'] !== null && pluginloaderhub_admin_allowed('rollback')) {
            echo self::form('recover', 'recover', ['operation_id' => $state['pending']],
                self::checkbox('confirmed', 'confirm_recovery', false, true));
        }
        self::dependencies(PLHub_Packages::dependencies());
    }

    private static function settings(?PLHub_Packages $manager, array $state): void
    {
        if ($manager !== null) {
            $settings = $manager->settings($state);
            echo self::form('save_settings', 'save_settings', [
                'revision' => hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR)),
            ], self::checkbox('override', 'setting_override', $settings['override'])
                .self::checkbox('cleanup', 'setting_cleanup', $settings['cleanup']));
        }
    }
}
