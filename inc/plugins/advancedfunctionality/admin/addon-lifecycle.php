<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once __DIR__.'/addon-purge.php';
require_once __DIR__.'/environment.php';

final class AF_Admin_Lifecycle
{
    public const URL = 'index.php?module=advancedfunctionality';
    private const ATF = 'adaptivethemeframework';
    private const UPGRADE = [
        self::ATF, 'advancedalertsandmentions', 'advancedappearance', 'advancedbuddylist',
        'advancedcharacters', 'advancedcombatsystem', 'advancedelementtheme', 'advancedgallery',
        'advancedmessenger', 'advancedprofileui', 'advancedsignaturebuilder', 'advancedwanted',
        'advancedrules', 'advancedchronology', 'advancedpets', 'advancedshop', 'characterworkflow', 'fastnews', 'knowledgebase',
    ];

    // This owner can reapply only its guarded public route, independently of upgrade.
    private const REPAIR = ['advancedcharacters' => 'af_characters_ensure_page_alias'];
    private const FILTERS = ['enabled', 'disabled', 'uninstalled', 'unknown', 'pending'];

    public static function context(): array
    {
        global $mybb;
        $query = trim($mybb->get_input('af_search'));
        $filter = $mybb->get_input('af_state');
        return array_filter([
            'af_search' => substr($query, 0, 1024),
            'af_state' => in_array($filter, self::FILTERS, true) ? $filter : '',
        ], static fn(string $value): bool => $value !== '');
    }

    public static function catalogUrl(string $id = ''): string
    {
        $params = self::context();
        if (preg_match('/\A[a-z0-9_]+\z/D', $id)) {
            $params['af_return'] = $id;
        }
        return self::withContext(self::URL, $params)
            .(isset($params['af_return']) ? '#af-addon-'.$id : '');
    }

    private static function withContext(string $url, ?array $params = null): string
    {
        $params ??= self::context();
        return $url.($params ? '&'.http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
    }

    public static function ownerCallback(array $meta, array $state, string $action, bool $retry): ?string
    {
        $id = $meta['id'];
        $callback = match ($action) {
            'upgrade' => self::upgradeStateAllowed($state, $retry) ? 'af_'.$id.'_upgrade' : null,
            'repair' => ($state['enabled'] && $state['valid'] && $state['update'] === 'current')
                ? (self::REPAIR[$id] ?? null) : null,
            default => null,
        };
        if ($callback === null || !is_readable($meta['bootstrap'] ?? '')) {
            return null;
        }
        try {
            require_once $meta['bootstrap'];
        } catch (Throwable $error) {
            error_log('[AF lifecycle] '.$id.': '.$error->getMessage());
            return null;
        }
        return function_exists($callback) ? $callback : null;
    }

    private static function upgradeStateAllowed(array $state, bool $retry): bool
    {
        return $state['valid'] && $state['enabled'] && $state['version'] !== null
            && ($state['update'] === 'update_available'
                || ($retry && in_array($state['update'], ['current', 'unknown'], true)));
    }

    // Only owner callbacks reviewed for data retention. Presence of an uninstall function is insufficient.
    private const UNINSTALL = [
        'advancedappearance' => ['advancedshop', 'advancedinventory', 'advancedprofileui', self::ATF, 'charactersheets'],
        'advancedfontawesome' => [],
        'advancedcharacters' => ['advancedappearance', 'knowledgebase'],
        'advancedjsbandle' => [],
        'balance' => ['advancedshop', 'charactersheets', 'advancedprofileui', 'advancedcombatsystem'],
        'advancedgallery' => ['advancedappearance', 'advancedprofilefields', 'advancedcharacters', 'advancededitor'],
        'advancedprofilefields' => ['advancedappearance', 'advancedprofileui', self::ATF, 'advancedmessenger'],
        'advancedprofileui' => [self::ATF],
        'advancedrules' => [],
        'advancedchronology' => [],
        'fakeonline' => [],
    ];

    private const INSTALLATION_TABLE = [
        self::ATF => 'af_adaptivethemeframework_template_ownership',
        'advancedappearance' => 'af_aa_presets',
        'advancedcombatsystem' => 'af_acs_schema_migrations',
        'advancedgallery' => 'af_gallery_albums',
        'advancedinventory' => 'af_advinv_items',
        'advancedprofilefields' => 'af_apf_values',
        'advancedshop' => 'af_shop_shops',
        'advancedrules' => 'af_rules_documents',
        'advancedchronology' => 'af_achron_meta',
        'balance' => 'af_balance',
        'fakeonline' => 'af_fakeonline_state',
    ];

    public static function settings(): array
    {
        $settings = [];
        $table = AF_Owner_Maintenance::table('settings');
        foreach (AF_Owner_Maintenance::rows("SELECT sid,name,value FROM {$table} WHERE name LIKE 'af%enabled' ORDER BY sid") as $row) {
            if (preg_match('/\Aaf_([a-z0-9_]+)_enabled\z/D', $row['name'], $match)) {
                $settings[$match[1]][] = [(int)$row['sid'], (string)$row['value']];
            }
        }
        return $settings;
    }

    public static function state(array $meta, array $data, array $settings): array
    {
        global $db;
        $id = $meta['id'];
        $rows = $settings[$id] ?? [];
        $receipt = $data['lifecycle'][$id] ?? [];
        $table = self::INSTALLATION_TABLE[$id] ?? null;
        $enabled = ($rows[0][1] ?? '0') === '1';
        $valid = count($rows) <= 1 && in_array($rows[0][1] ?? '0', ['0', '1'], true);
        $installation = match (true) {
            !$valid => 'unknown',
            $enabled => 'enabled',
            ($receipt['state'] ?? null) === 'uninstalled' => 'uninstalled',
            isset($receipt['version']) || $rows !== [] || ($table && $db->table_exists($table)) => 'disabled',
            default => 'unknown',
        };
        $version = isset($meta['version']) && $meta['version'] !== '' ? (string)$meta['version'] : null;
        $installed = $installation !== 'uninstalled' && is_string($receipt['version'] ?? null) && $receipt['version'] !== ''
            ? $receipt['version'] : null;
        $update = match (true) {
            $installed !== null && $version !== null && version_compare($installed, $version, '>') => 'older_sources',
            !in_array($id, self::UPGRADE, true) => 'unsupported',
            $installed === null || $version === null => 'unknown',
            version_compare($installed, $version, '<') => 'update_available',
            default => 'current',
        };
        return compact('enabled', 'valid', 'installation', 'version', 'installed', 'update');
    }

    private static function meta(string $id): array
    {
        foreach (af_discover_addons() as $meta) {
            if ($meta['id'] === $id) return $meta;
        }
        throw new RuntimeException('AF_ADDON_NOT_FOUND');
    }

    private static function allowed(): bool
    {
        global $mybb;
        return !empty($mybb->usergroup['cancp'])
            && check_admin_permissions(['module'=>AF_PLUGIN_ID, 'action'=>'index'], false);
    }

    private static function blockers(array $meta, array $state, array $settings, string $action, bool $retry = false): array
    {
        global $lang;
        $id = $meta['id'];
        if (!self::allowed()) return [$lang->access_denied];
        if (!$state['valid']) return [$lang->af_lc_state_unknown];
        if (!is_readable($meta['bootstrap'] ?? '')) return [$lang->af_lc_owner_missing];

        if ($action === 'uninstall') {
            if (!isset(self::UNINSTALL[$id])) return [$lang->af_lc_owner_missing];
            if (!AF_Owner_Maintenance::allowed()) return [$lang->access_denied];
            if (!(($GLOBALS['db']->write_link ?? null) instanceof mysqli)) return [$lang->af_lc_owner_missing];
            if ($id === 'advancedfontawesome') {
                $nativePlugins = $GLOBALS['cache']->read('plugins');
                if (isset($nativePlugins['active']['af_advancedfontawesome_bridge'])) {
                    return [$lang->af_lc_dependencies.' af_advancedfontawesome_bridge'];
                }
            }
            if ($state['enabled']) return [$lang->af_lc_disable_first];
            if ($state['installation'] !== 'disabled') return [$lang->af_lc_state_unknown];
            $active = [];
            foreach (self::UNINSTALL[$id] as $consumer) {
                if (array_filter($settings[$consumer] ?? [], static fn(array $row): bool => $row[1] !== '0')) {
                    $active[] = $consumer;
                }
            }
            return $active ? [$lang->af_lc_dependencies.' '.implode(', ', $active)] : [];
        }

        if ($action === 'upgrade') {
            if (!in_array($id, self::UPGRADE, true)) return [$lang->af_lc_owner_missing];
            if (!$state['enabled']) return [$lang->af_lc_enable_first];
            if (!self::upgradeStateAllowed($state, $retry)) {
                return [$state['update'] === 'unknown' ? $lang->af_lc_version_unknown : $lang->{'af_lc_'.$state['update']}];
            }
            if (self::ownerCallback($meta, $state, $action, $retry) === null) return [$lang->af_lc_owner_missing];
        }
        if ($action === 'repair' && self::ownerCallback($meta, $state, $action, $retry) === null) {
            return [$lang->af_lc_owner_missing];
        }
        if (!$retry && (($action === 'enable' && $state['enabled']) || ($action === 'disable' && !$state['enabled']))) {
            return [$lang->af_lc_plan_changed];
        }
        if (in_array($action, ['enable', 'upgrade'], true) && $state['installed'] !== null && $state['version'] !== null
            && version_compare($state['installed'], $state['version'], '>')) {
            return [$lang->af_lc_older_sources];
        }
        return [];
    }

    private static function plan(array $meta, string $action, array $record, array $settings): array
    {
        $id = $meta['id'];
        $state = self::state($meta, $record['data'], $settings);
        $dependencies = [];
        foreach (self::UNINSTALL[$id] ?? [] as $consumer) $dependencies[$consumer] = $settings[$consumer] ?? [];
        $pending = $record['data']['pending'][$id] ?? null;
        $plan = [
            'addon' => $id,
            'action' => $action,
            'state' => $state,
            'owner_setting' => $settings[$id] ?? [],
            'source_digest' => is_readable($meta['bootstrap'] ?? '') ? hash_file('sha256', $meta['bootstrap']) : null,
            'dependencies' => $dependencies,
            'storage' => null,
            'blocked' => self::blockers($meta, $state, $settings, $action, ($pending['action'] ?? null) === $action),
            'pending' => $pending,
            'revision' => $record['revision'],
        ];
        // Only recovery of the same interrupted operation is implicit. ATF disable
        // remains available after a failed upgrade once storage has been prepared.
        if ($pending && $pending['action'] !== $action && $action !== 'disable') {
            $plan['blocked'][] = $GLOBALS['lang']->af_lc_resume_first.' '.$pending['action'];
        }
        if (!$plan['blocked'] && $id === self::ATF) {
            require_once $meta['bootstrap'];
            $plan['storage'] = af_atf_template_storage_plan($action !== 'disable');
        }
        return $plan;
    }

    private static function token(array $plan): string
    {
        global $mybb;
        $key = (string)($mybb->settings['internal']['encryption_key'] ?? '');
        if ($key === '') throw new RuntimeException('AF_CONFIRMATION_KEY_UNAVAILABLE');
        return hash_hmac('sha256', (string)$mybb->post_code.':'.AF_Owner_Maintenance::fingerprint($plan), $key);
    }

    public static function handle(string $id, string $action): void
    {
        global $mybb, $lang;
        try {
            if (!self::allowed()) throw new RuntimeException($lang->access_denied);
            AF_Owner_Maintenance::checkPost();
            $meta = self::meta($id);
            AF_Owner_Maintenance::lifecycle('af_core', static function () use ($meta, $action, $mybb, $lang): void {
                $id = $meta['id'];
                AF_Owner_Maintenance::lifecycle($id, static function () use ($meta, $action, $mybb, $lang, $id): void {
                    $record = AF_Admin_Environment::read();
                    $settings = self::settings();
                    $plan = self::plan($meta, $action, $record, $settings);
                    if ($plan['blocked']) throw new RuntimeException(implode(' ', $plan['blocked']));
                    $storage = $plan['storage'];
                    $confirmed = $mybb->get_input('plan_token');
                    if ($confirmed !== '' && !hash_equals(self::token($plan), $confirmed)) {
                        throw new RuntimeException($lang->af_lc_plan_changed);
                    }
                    $retry = ($plan['pending']['action'] ?? null) === $action;
                    if ($retry && $confirmed === '') {
                        throw new RuntimeException($lang->af_lc_confirm_required);
                    }
                    if ($action === 'uninstall' && ($confirmed === '' || $mybb->get_input('confirm_uninstall') !== 'yes')) {
                        throw new RuntimeException($lang->af_lc_confirm_required);
                    }
                    if ($storage && $storage['convert']) {
                        if (!AF_Owner_Maintenance::allowed()) throw new RuntimeException($lang->access_denied);
                        if ($confirmed === '') {
                            http_response_code(303);
                            admin_redirect(self::withContext(self::URL.'&af_view=lifecycle_confirm&addon='.rawurlencode($id).'&operation='.$action));
                            return;
                        }
                        if ($mybb->get_input('backup_created') !== 'yes') throw new RuntimeException($lang->af_lc_confirm_required);
                    }

                    $current = AF_Admin_Environment::current();
                    if ($current['issues'] && ($action !== 'disable' || $storage)) {
                        throw new RuntimeException(implode(' ', $current['issues']));
                    }
                    if ($id === 'advancedcombatsystem' && $action === 'upgrade') {
                        $schema = AF_Environment_Owner::acsSchema();
                        if ($schema['status'] !== 'READY' && ($schema['error'] ?? '') !== 'ACS_MIGRATION_INCOMPLETE') {
                            throw new RuntimeException($schema['error'] ?? 'ACS_SCHEMA_UNKNOWN');
                        }
                    }
                    $data = $record['data'];
                    $data['last_observed'] = $current;
                    $data['last_transition'][$id] = AF_Admin_Environment::transitions($record, $current, []);
                    $data['pending'][$id] = [
                        'action'=>$action, 'time'=>TIME_NOW, 'before'=>$storage['engines'] ?? null,
                        'phase'=>'started', 'backup_attested'=>!empty($storage['convert']),
                    ];
                    $record = AF_Admin_Environment::save($record, $data);
                    try {
                        af_clear_addon_lifecycle_diagnostic($id);
                        if ($storage) {
                            if ($storage['convert']) af_atf_convert_template_storage($storage);
                            else af_atf_template_storage_preflight($storage, true);
                        }
                        // ACP settings may have changed since MyBB loaded inc/settings.php.
                        af_reload_settings_runtime();
                        if ($action === 'uninstall') {
                            require_once $meta['bootstrap'];
                            $callback = 'af_'.$id.'_uninstall';
                            $result = function_exists($callback) && $callback() !== false;
                        } else {
                            $result = AF_Admin::runOwnerLifecycle($meta, $action, $plan['state'], $retry);
                        }
                        if (!$result) throw new RuntimeException('AF_OWNER_LIFECYCLE_NOT_CONFIRMED');
                        $after = self::state($meta, $data, self::settings());
                        if (!$after['valid'] || $after['enabled'] !== in_array($action, ['enable','upgrade','repair'], true)) {
                            throw new RuntimeException('AF_OWNER_STATE_NOT_CONFIRMED');
                        }
                        if ($action === 'uninstall') {
                            $data['lifecycle'][$id] = ['state'=>'uninstalled'];
                        } elseif (in_array($action, ['enable', 'upgrade'], true)) {
                            $data['lifecycle'][$id] = ['state'=>'installed', 'version'=>$plan['state']['version']];
                        }
                        unset($data['pending'][$id]);
                        AF_Admin_Environment::save($record, $data);
                        log_admin_action('af_addon_'.$action, $id);
                    } catch (Throwable $error) {
                        $diagnostic = af_read_addon_lifecycle_diagnostic($id);
                        if (!$diagnostic) {
                            $phase = $id === self::ATF ? ($GLOBALS['af_adaptivethemeframework_activation_stage'] ?? $action) : $action;
                            $diagnostic = af_store_addon_lifecycle_diagnostic($id, $action, $phase, $error);
                        }
                        $data['pending'][$id]['phase'] = $diagnostic['stage'];
                        $data['pending'][$id]['result'] = $diagnostic['message'];
                        if ($storage) {
                            try {
                                $data['pending'][$id]['after'] = af_atf_template_storage_engines(array_keys($storage['engines']));
                            } catch (Throwable) {
                                $data['pending'][$id]['after'] = null;
                            }
                        }
                        AF_Admin_Environment::save($record, $data);
                        throw new RuntimeException(af_format_addon_lifecycle_diagnostic($diagnostic));
                    }
                });
            });
            AF_Admin::flashTaskResult((match ($action) {
                'enable' => $lang->af_addon_enabled,
                'disable' => $lang->af_addon_disabled,
                'uninstall' => $lang->af_lc_uninstalled_success,
                'repair' => $lang->af_lc_repaired,
                default => $lang->af_lc_updated,
            }).' '.htmlspecialchars_uni($meta['name']));
        } catch (Throwable $error) {
            flash_message(htmlspecialchars_uni($error->getMessage()), 'error');
        }
        if ($mybb->request_method === 'post') {
            http_response_code(303);
        }
        admin_redirect(self::catalogUrl($id));
    }

    public static function confirmation(string $id, string $action): void
    {
        global $lang;
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        try {
            if (!in_array($action, ['enable', 'disable', 'upgrade', 'uninstall', 'repair'], true)) {
                throw new RuntimeException($lang->af_lc_confirm_required);
            }
            if (!self::allowed() || ($action === 'uninstall' && !AF_Owner_Maintenance::allowed())) {
                throw new RuntimeException($lang->access_denied);
            }
            $meta = self::meta($id);
            $plan = self::plan($meta, $action, AF_Admin_Environment::read(), self::settings());
            if ($action === 'uninstall') {
                echo '<h2>'.$esc($lang->af_lc_uninstall).' · '.$esc($meta['name']).'</h2>'
                    .'<p>'.$esc($lang->{'af_lc_remove_'.$id} ?? $lang->af_lc_owner_missing).'</p>'
                    .'<p>'.$esc($lang->af_lc_retention).'</p>';
                if (!$plan['blocked']) {
                    echo self::form($id, $action, $lang->af_lc_uninstall, self::token($plan),
                        ['confirm_uninstall'=>$lang->af_lc_confirm_uninstall]);
                }
            } elseif ($plan['storage']) {
                $storage = $plan['storage'];
                echo '<h2>'.$esc($lang->af_lc_prepare_storage).' · '.$esc($meta['name']).'</h2>'
                    .'<p>'.$esc($lang->af_lc_storage_reason).'</p>';
                self::engineTable($storage);
                af_atf_template_storage_preflight($storage);
                if ($storage['convert']) {
                    if (!AF_Owner_Maintenance::allowed()) throw new RuntimeException($lang->access_denied);
                    echo '<p>'.$esc($lang->af_lc_storage_backup).'</p>';
                    echo self::form($id, $action, $lang->af_lc_continue, self::token($plan),
                        ['backup_created'=>$lang->af_lc_backup_created]);
                } else {
                    echo self::form($id, $action, $lang->af_lc_continue, self::token($plan));
                }
            } elseif (!$plan['blocked'] && ($plan['pending']['action'] ?? null) === $action) {
                echo '<h2>'.$esc($lang->af_lc_resume).' · '.$esc($meta['name']).'</h2>';
                echo self::form($id, $action, $lang->af_lc_continue, self::token($plan));
            } elseif (!$plan['blocked']) {
                throw new RuntimeException($lang->af_lc_plan_changed);
            }
            foreach ($plan['blocked'] as $block) echo '<p role="alert">'.$esc($block).'</p>';
        } catch (Throwable $error) {
            echo '<p role="alert">'.$esc($error->getMessage()).'</p>';
        }
        echo '<p><a href="'.$esc(self::catalogUrl($id)).'">'.$esc($lang->af_lc_cancel).'</a></p>';
    }

    public static function engineTable(array $plan): void
    {
        global $lang;
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $table = new Table;
        $table->construct_header($lang->af_lc_table);
        $table->construct_header($lang->af_lc_engine);
        foreach ($plan['engines'] as $name => $engine) {
            $table->construct_cell($esc($name));
            $status = $engine ?? (array_key_exists($name, $plan['blocked']) || !$plan['new_ownership']
                ? $lang->af_lc_unknown : $lang->af_lc_create_innodb);
            if (in_array($name, $plan['convert'], true)) $status .= ' → InnoDB';
            $table->construct_cell($esc($status));
            $table->construct_row();
        }
        $table->output($lang->af_lc_prepare_storage);
    }

    private static function form(string $id, string $action, string $label, string $token = '', array $checks = [], string $class = 'submit_button'): string
    {
        global $mybb;
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $html = '<form class="af-lifecycle-form" data-af-lifecycle method="post" action="'.self::URL.'">';
        foreach (['my_post_key'=>$mybb->post_code, 'addon'=>$id, 'af_action'=>$action, 'plan_token'=>$token] + self::context() as $key=>$value) {
            $html .= '<input type="hidden" name="'.$key.'" value="'.$esc($value).'">';
        }
        foreach ($checks as $key=>$value) {
            $html .= '<p><label><input type="checkbox" name="'.$key.'" value="yes" required> '.$esc($value).'</label></p>';
        }
        return $html.'<button type="submit" class="'.$class.'">'.$esc($label).'</button></form>';
    }

    private static function link(string $label, string $url): string
    {
        return '<a href="'.htmlspecialchars_uni($url).'">'.htmlspecialchars_uni($label).'</a>';
    }

    public static function controls(array $meta, array $state, array $settings, ?array $pending): string
    {
        global $lang;
        $id = $meta['id'];
        $view = self::URL.'&addon='.rawurlencode($id).'&af_view=';
        $action = $state['enabled'] ? 'disable' : 'enable';
        $html = '<div class="af-lifecycle-controls">';
        $gid = AF_Admin::findSettingsGroup('af_'.$id);
        if ($gid && check_admin_permissions(['module'=>'config','action'=>'settings'], false)) {
            $html .= '<a class="af-acp-button" aria-label="'.htmlspecialchars_uni($lang->af_open_settings)
                .'" title="'.htmlspecialchars_uni($lang->af_open_settings).'" href="index.php?module=config-settings&amp;action=change&amp;gid='
                .$gid.'">'.AF_Admin_UI::icon('settings').'</a>';
        }
        if ((!$pending || $action === 'disable' && $pending['action'] !== 'disable')
            && !self::blockers($meta, $state, $settings, $action)) {
            $html .= self::form($id, $action, $state['enabled'] ? $lang->af_btn_disable : $lang->af_btn_enable,
                class: 'af-acp-button'.($state['enabled'] ? '' : ' af-acp-primary'));
        }
        $groups = [];
        $items = [];
        if (!empty($meta['admin']['slug']) && ($state['enabled'] || $id === 'advancedcombatsystem')) {
            $items[] = self::link($lang->af_lc_owner_acp, self::URL.'&af_view='.rawurlencode($meta['admin']['slug']));
        }
        $items[] = self::link($lang->af_lc_diagnostic, $view.'lifecycle_diagnostic');
        $groups[] = ['items' => $items];
        $items = [];
        if ($pending && self::allowed()) {
            $items[] = self::link($lang->af_lc_resume,
                self::withContext($view.'lifecycle_confirm&operation='.rawurlencode($pending['action'])));
        }
        if (!$pending && !self::blockers($meta, $state, $settings, 'upgrade')) {
            $items[] = self::form($id, 'upgrade', $lang->af_lc_upgrade, class: 'af-acp-button');
        }
        if (!$pending && isset(self::REPAIR[$id]) && !self::blockers($meta, $state, $settings, 'repair')) {
            $items[] = self::form($id, 'repair', $lang->af_lc_repair, class: 'af-acp-button');
        }
        if ($id === self::ATF && AF_Owner_Maintenance::allowed()) {
            $items[] = self::link($lang->af_lc_prepare_storage, $view.'atf_template_storage');
        } elseif (AF_Owner_Maintenance::allowed() && $id === 'advancedinventory') {
            $items[] = self::link($lang->af_lc_legacy, self::URL.'&af_view=advancedinventory&do=legacy_repair');
        } elseif (AF_Owner_Maintenance::allowed() && $id === 'advancedappearance') {
            $items[] = self::link($lang->af_lc_legacy, self::URL.'&af_view=advancedappearance&section=legacy_repair');
        }
        if ($items) {
            $groups[] = ['title' => $lang->af_lc_maintenance, 'items' => $items];
        }
        $items = [];
        if (!self::blockers($meta, $state, $settings, 'uninstall')) {
            $items[] = self::link($lang->af_lc_uninstall, self::withContext($view.'lifecycle_confirm&operation=uninstall'));
        }
        if ($state['valid'] && !$state['enabled'] && AF_Admin_Addon_Purge::supports($id)
            && AF_Owner_Maintenance::allowed('owner_purge')) {
            $items[] = self::link($lang->af_lc_purge, $view.'owner_purge');
        }
        if ($items) {
            $groups[] = ['title' => $lang->af_lc_danger, 'items' => $items, 'danger' => true];
        }
        return $html.AF_Admin_UI::dropdown('af-actions-'.$id, $lang->af_lc_actions, $groups).'</div>';
    }

    public static function diagnostic(string $id): void
    {
        global $lang;
        if (!self::allowed()) return;
        try {
            $meta = self::meta($id);
            $settings = self::settings();
            $data = AF_Admin_Environment::read()['data'];
            $state = self::state($meta, $data, $settings);
            $details = AF_Admin_Environment::owner($meta, $state, $settings);
            echo '<h2>'.htmlspecialchars_uni($meta['name'].' · '.$lang->af_lc_diagnostic).'</h2>';
            echo AF_Owner_Maintenance::preview([
                'state'=>$state, 'owner'=>$details,
                'upgrade'=>$state['update'] === 'unsupported' ? [$lang->af_lc_owner_missing] : self::blockers($meta, $state, $settings, 'upgrade'),
                'uninstall'=>self::blockers($meta, $state, $settings, 'uninstall'),
                'purge'=>!AF_Admin_Addon_Purge::supports($id) ? $lang->af_lc_owner_missing
                    : ($state['enabled'] ? $lang->af_lc_disable_first
                    : (AF_Owner_Maintenance::allowed('owner_purge') ? $lang->af_lc_purge : $lang->access_denied)),
                'pending'=>$data['pending'][$id] ?? null,
                'last_failure'=>af_read_addon_lifecycle_diagnostic($id),
            ]);
        } catch (Throwable $error) {
            echo '<p role="alert">'.htmlspecialchars_uni($error->getMessage()).'</p>';
        }
    }
}
