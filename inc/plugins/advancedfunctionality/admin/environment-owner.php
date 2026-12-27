<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once __DIR__.'/environment-schema.php';

final class AF_Environment_Owner
{
    public static function inspect(array $meta, array $state, array $settings): array
    {
        $details = [
            'installation'=>$state['installation'], 'enabled'=>$state['enabled'], 'installed'=>$state['installed'],
            'runtime_enabled'=>af_is_addon_enabled($meta['id']),
            'source_version'=>$meta['version'] ?? null, 'schema'=>null, 'checks'=>[], 'issues'=>[],
        ];
        $details['checks']['acp'] = self::acp($meta);
        if (!in_array($state['installation'], ['enabled','disabled'], true)) {
            $details['status'] = $state['installation'] === 'uninstalled' ? 'NOT_APPLICABLE' : 'UNKNOWN';
            $details['preflight'] = $details['status'];
            return $details;
        }

        $id = $meta['id'];
        $bootstrap = $meta['bootstrap'] ?? '';
        $readable = self::readable($bootstrap);
        $details['checks']['bootstrap'] = $readable ? ['status'=>'COMPATIBLE'] :
            ['status'=>'INCOMPATIBLE', 'issues'=>['BOOTSTRAP_MISSING']];
        $details['checks']['schema'] = AF_Environment_Schema::inspect($id);
        if ($state['enabled'] !== $details['runtime_enabled']) {
            $details['checks']['lifecycle'] = ['status'=>'PARTIAL', 'issues'=>['LIFECYCLE_RUNTIME_DB_MISMATCH']];
        }
        $details['checks']['routes'] = self::routes($meta, $state['enabled']);
        $details['checks']['xmlhttp'] = self::xmlhttp($meta, $state['enabled']);
        $details['checks']['assets'] = self::assets($meta);
        $details['checks']['languages'] = self::languages($meta);
        $details['checks']['scheduler'] = self::tasks($meta, $state['enabled']);
        $details['checks']['dependencies'] = self::dependencies($id, $state['enabled'], $settings);

        if ($readable) {
            // Call only the named owner readers. No dispatch, task or install hooks.
            try {
                $details = self::ownerChecks($meta, $state, $details);
            } catch (Throwable $error) {
                $code = $error->getMessage();
                $knownSchemaError = in_array($code, ['BALANCE_SCHEMA_NOT_READY','INV_SCHEMA_NOT_READY'], true);
                $details['checks']['owner'] = [
                    'status'=>$knownSchemaError ? 'PREPARATION_REQUIRED' : 'UNKNOWN',
                    'issues'=>[$knownSchemaError ? $code : 'OWNER_CHECK_UNAVAILABLE'],
                ];
            }
        }
        $details['engines'] = array_replace($details['checks']['schema']['engines'] ?? [], $details['engines'] ?? []);
        $details['schema_fingerprint'] = $details['checks']['schema']['fingerprint'] ?? null;
        foreach ($details['checks'] as $check) {
            $details['issues'] = array_merge($details['issues'], $check['issues'] ?? []);
        }
        $facts = array_column($details['checks'], 'status');
        // Runtime acceptance has its own state. It cannot stand in for an incomplete technical check.
        $details['preflight'] = self::status(array_diff($facts, ['MANUAL_ACCEPTANCE_REQUIRED']));
        $details['acceptance'] = 'MANUAL_ACCEPTANCE_REQUIRED';
        $details['status'] = $details['preflight'] === 'COMPATIBLE' ? $details['acceptance'] : $details['preflight'];
        return $details;
    }

    public static function status(array $checks): string
    {
        foreach (['INCOMPATIBLE','PREPARATION_REQUIRED','PARTIAL'] as $status) {
            if (in_array($status, $checks, true)) return $status;
        }
        if (in_array('UNKNOWN', $checks, true)) {
            return in_array('COMPATIBLE', $checks, true) ? 'PARTIAL' : 'UNKNOWN';
        }
        if (in_array('MANUAL_ACCEPTANCE_REQUIRED', $checks, true)) return 'MANUAL_ACCEPTANCE_REQUIRED';
        return in_array('COMPATIBLE', $checks, true) ? 'COMPATIBLE' : 'NOT_APPLICABLE';
    }

    private static function readable(string $file): bool
    {
        return $file !== '' && is_file($file) && is_readable($file);
    }

    private static function declares(string $file, int $kind, string $name): bool
    {
        if (!self::readable($file)) return false;
        $source = @file_get_contents($file);
        if ($source === false) return false;
        $candidate = false;
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
            if ($candidate && is_array($token) && $token[0] === T_STRING && strcasecmp($name, $token[1]) === 0) return true;
            $candidate = is_array($token) && $token[0] === $kind;
        }
        return false;
    }

    private static function acp(array $meta): array
    {
        $controller = AF_Admin::describeAdminController($meta);
        if ($controller === null) return ['status'=>'NOT_APPLICABLE', 'declared'=>false, 'route'=>'NOT_DECLARED'];

        $slug = $meta['admin']['slug'];
        $readable = self::readable($controller['path']);
        $declaration = self::declares($controller['path'], T_CLASS, $controller['class']);
        $allowed = check_admin_permissions(['module'=>AF_PLUGIN_ID, 'action'=>'index'], false);
        $route = match (true) {
            !$allowed => 'ACL_BLOCKED',
            !AF_Admin::adminControllerLifecycleAllows($meta['id'], $slug) => 'LIFECYCLE_BLOCKED',
            !$readable || !$declaration => 'CONTROLLER_UNAVAILABLE',
            !self::readable($controller['bootstrap'] ?? '') => 'BOOTSTRAP_UNAVAILABLE',
            (AF_Admin::findAdminController($slug)['path'] ?? null) !== $controller['path'] => 'ROUTE_CONFLICT',
            default => 'ROUTABLE_FOR_CURRENT_ADMIN',
        };
        $issue = match (true) {
            !$readable => 'ACP_CONTROLLER_FILE_MISSING',
            !$declaration => 'ACP_CONTROLLER_DECLARATION_MISSING',
            $route === 'ROUTE_CONFLICT' => 'ACP_ROUTE_CONFLICT',
            default => null,
        };
        $maintenance = ['advancedinventory'=>['legacy_repair','legacy_item_repair','acs_schema'],
            'advancedappearance'=>['legacy_repair']];
        return [
            'status'=>$issue ? 'INCOMPATIBLE' : 'COMPATIBLE', 'issues'=>$issue ? [$issue] : [],
            'declared'=>true, 'file_readable'=>$readable, 'controller_present'=>$declaration,
            'maintenance_routes'=>$maintenance[$meta['id']] ?? [],
            'slug'=>$slug, 'route'=>$route, 'index_permission'=>$allowed,
            'owner_purge_permission'=>AF_Owner_Maintenance::allowed('owner_purge'),
            'owner_permissions'=>'MANUAL_ACCEPTANCE_REQUIRED',
        ];
    }

    private static function routes(array $meta, bool $enabled): array
    {
        $routing = af_resolve_frontend_manifest($meta);
        if (!$routing['valid']) return ['status'=>'INCOMPATIBLE', 'issues'=>['FRONTEND_DECLARATION_INVALID: '.$routing['diagnostic']]];
        if (!$routing['routes']) return [
            'status'=>'NOT_APPLICABLE', 'mode'=>$routing['mode'], 'scope'=>'NO_EXPLICIT_ROUTES',
        ];

        $scripts = $missing = $broken = [];
        $owned = match ($meta['id']) {
            'advancedappearance' => ['apstudio.php','fittingroom.php'],
            'advancedbuddylist' => ['buddy.php'],
            'advancedcharacters' => ['characters.php'],
            'advancedgallery' => ['gallery.php'],
            'advancedinventory' => ['inventory.php','inventories.php','abilities.php'],
            'advancedpostcounter' => ['postsactivity.php','postsbyuser.php'],
            'advancedshop' => ['shop.php','shop_manage.php'],
            'advancedwanted' => ['wanted.php'],
            'balance' => ['balancemanage.php'],
            'charactersheets' => ['charactersheets.php'],
            'knowledgebase' => ['kb.php'],
            default => [],
        };
        $native = ['editpost.php','forumdisplay.php','index.php','member.php','misc.php','newreply.php',
            'newthread.php','online.php','private.php','showthread.php','usercp.php'];
        foreach ($routing['routes'] as $route) {
            $script = $route['script'] ?? '';
            if ($script === '' || !preg_match('/^[-a-z0-9_.]+[.]php$/D', $script)) continue;
            $ownedAlias = in_array($script, $owned, true);
            $required = in_array($script, $native, true) || $ownedAlias;
            if ($ownedAlias && !self::readable($meta['path'].'assets/'.$script)) {
                $broken[$script] = 'ROUTE_ALIAS_SOURCE_MISSING: '.$script;
            }
            $scripts[$script] = [
                'file_readable'=>self::readable(MYBB_ROOT.$script),
                'required_for_owner'=>$required,
            ];
            if ($required && !$scripts[$script]['file_readable']) $missing[$script] = 'ROUTE_FILE_MISSING: '.$script;
        }
        return [
            'status'=>$broken ? 'INCOMPATIBLE' : ($enabled && $missing ? 'PREPARATION_REQUIRED' : 'COMPATIBLE'),
            'issues'=>array_values($broken + ($enabled ? $missing : [])),
            'mode'=>$routing['mode'], 'rules'=>$routing['routes'], 'scripts'=>$scripts,
            'availability'=>$enabled ? 'MANUAL_ACCEPTANCE_REQUIRED' : 'LIFECYCLE_BLOCKED',
        ];
    }

    private static function xmlhttp(array $meta, bool $enabled): array
    {
        $actions = (array)($meta['xmlhttp_actions'] ?? []);
        $explicit = !empty($meta['xmlhttp_addon_api']);
        if (!$actions && !$explicit) return ['status'=>'NOT_APPLICABLE', 'scope'=>'NO_EXPLICIT_OWNER_DECLARATION'];

        $id = $meta['id'];
        $handler = $id === 'advancedalertsandmentions' ? 'af_aam_xmlhttp' : 'af_'.$id.'_xmlhttp';
        $issues = [];
        if (!function_exists($handler) && !self::declares($meta['bootstrap'] ?? '', T_FUNCTION, $handler)) $issues[] = 'XMLHTTP_HANDLER_MISSING';
        foreach ($actions as $action) {
            if (!is_string($action) || af_xmlhttp_route_owner($action) !== $id) $issues[] = 'XMLHTTP_ACTION_OWNER_CONFLICT';
        }
        if ($explicit && af_xmlhttp_route_owner('af_addon_api', $id) !== $id) $issues[] = 'XMLHTTP_API_OWNER_CONFLICT';
        if (!self::readable(MYBB_ROOT.'xmlhttp.php')) $issues[] = 'MYBB_XMLHTTP_MISSING';
        return [
            'status'=>$issues ? 'INCOMPATIBLE' : 'COMPATIBLE', 'issues'=>$issues, 'actions'=>$actions, 'addon_api'=>$explicit,
            'availability'=>$enabled ? 'MANUAL_ACCEPTANCE_REQUIRED' : 'LIFECYCLE_BLOCKED',
        ];
    }

    private static function assetPath(string $file): string
    {
        $file = str_replace(chr(92), '/', trim($file));
        return str_starts_with($file, '//') ? $file : ltrim($file, '/');
    }

    private static function assets(array $meta): array
    {
        global $mybb;
        $files = [];
        foreach (['front','admin','both'] as $scope) {
            foreach (['css','js'] as $type) {
                foreach ((array)($meta['assets'][$scope][$type] ?? []) as $file) {
                    if (is_string($file) && $file !== '') $files[self::assetPath($file)] = true;
                }
            }
        }
        foreach ((array)($meta['theme_stylesheets'] ?? []) as $stylesheet) {
            $file = $stylesheet['file'] ?? '';
            if (!is_string($file) || $file === '') continue;
            $setting = $stylesheet['enabled_setting'] ?? '';
            $required = empty($stylesheet['conditional']) && empty($stylesheet['optional'])
                && ($setting === '' || ($mybb->settings[$setting] ?? null) === '1' || $setting === 'af_'.$meta['id'].'_enabled');
            $key = self::assetPath($file);
            // A path can be required by another consumer of the same file.
            $files[$key] = ($files[$key] ?? false) || $required;
        }
        if ($meta['id'] === 'advancedfontawesome') {
            $files['assets/font-awesome-6/css/all.min.css'] = true;
            foreach (['fa-solid-900','fa-regular-400','fa-brands-400','fa-v4compatibility'] as $font) {
                $files['assets/font-awesome-6/webfonts/'.$font.'.woff2'] = true;
            }
        }
        if (!$files) return ['status'=>'NOT_APPLICABLE', 'scope'=>'NO_EXPLICIT_FILES'];
        $missing = $optional = $remote = [];
        foreach ($files as $file => $required) {
            if (preg_match('~^(?:https?:)?//~i', $file)) {
                $remote[] = $file;
                continue;
            }
            if (!self::readable($meta['path'].$file)) {
                if ($required) $missing[] = $file;
                else $optional[] = $file;
            }
        }
        return [
            'status'=>$missing ? 'INCOMPATIBLE' : ($remote ? 'PARTIAL' : 'COMPATIBLE'),
            'issues'=>array_map(static fn(string $name): string => 'REQUIRED_ASSET_MISSING: '.$name, $missing),
            'required_missing'=>$missing, 'optional_missing'=>$optional, 'remote_unverified'=>count($remote),
        ];
    }

    private static function languages(array $meta): array
    {
        $issues = $locales = [];
        $roots = ['english'=>['front'=>AF_LANG_EN, 'admin'=>AF_LANG_EN_ADMIN],
            'russian'=>['front'=>AF_LANG_RU, 'admin'=>AF_LANG_RU_ADMIN]];
        $active = false;
        foreach ($roots as $locale => $scopes) {
            foreach ($scopes as $scope => $dir) {
                $pairs = $meta['lang'][$locale][$scope] ?? [];
                if (!$pairs || ($locale !== 'english' && !self::readable($roots[$locale]['front'].'global.lang.php'))) {
                    $locales[$locale][$scope] = 'NOT_APPLICABLE';
                    continue;
                }
                $active = true;
                $file = $dir.'advancedfunctionality_'.$meta['id'].'.lang.php';
                $locales[$locale][$scope] = self::readable($file) ? 'READABLE' : 'MISSING';
                if ($locales[$locale][$scope] === 'MISSING') $issues[] = "LANGUAGE_FILE_MISSING: {$locale}/{$scope}";
            }
        }
        return ['status'=>$issues ? 'PREPARATION_REQUIRED' : ($active ? 'COMPATIBLE' : 'NOT_APPLICABLE'),
            'issues'=>$issues, 'locales'=>$locales];
    }

    private static function tasks(array $meta, bool $enabled): array
    {
        $tasks = (array)($meta['tasks'] ?? []);
        if (!$tasks) return ['status'=>'NOT_APPLICABLE'];
        $issues = $incompatible = $rows = [];
        foreach ($tasks as $id => $task) {
            if (!preg_match('/\Aaf_[a-z0-9_]{1,47}\z/D', $id) ||
                !in_array($task['source'] ?? '', ['tasks/'.$id.'.php','tasks/task_'.$id.'.php'], true)) {
                $incompatible[] = 'TASK_DECLARATION_INVALID';
                continue;
            }
            $source = $meta['path'].$task['source'];
            if (!self::readable($source)) $incompatible[] = 'TASK_SOURCE_MISSING: '.$id;
            $names = array_unique(array_merge([$id], $task['legacy_rows'] ?? [], $task['legacy_files'] ?? []));
            $names = array_filter($names, static fn(string $name): bool => (bool)preg_match('/\A[a-z0-9_]+\z/D', $name));
            $quoted = "'".implode("','", $names)."'";
            $table = AF_Owner_Maintenance::table('tasks');
            $registrations = AF_Owner_Maintenance::rows("SELECT tid,file,enabled,lastrun,nextrun,locked
                FROM {$table} WHERE file IN ({$quoted}) ORDER BY tid LIMIT 3");
            $installed = MYBB_ROOT.'inc/tasks/'.$id.'.php';
            $file = !is_link($installed) && self::readable($installed);
            $digest = self::readable($source) ? hash_file('sha256', $source) : false;
            $current = $file && $digest && $digest === hash_file('sha256', $installed);
            $rows[$id] = [
                'registrations'=>$registrations, 'installed_file'=>$file, 'current_source'=>$current,
                'php'=>['status'=>'UNKNOWN'], 'runtime'=>'MANUAL_ACCEPTANCE_REQUIRED',
            ];
            if ($enabled && !$current) $issues[] = 'TASK_FILE_REQUIRES_RECONCILIATION: '.$id;
            if (count($registrations) > 1) $issues[] = 'TASK_DUPLICATE_REGISTRATION: '.$id;
            if ($enabled && (!$registrations || $registrations[0]['file'] !== $id)) $issues[] = 'TASK_REGISTRATION_REQUIRED: '.$id;
            // A deliberately disabled task is observable and is not re-enabled by diagnosis.
        }
        return ['status'=>$incompatible ? 'INCOMPATIBLE' : ($issues ? 'PREPARATION_REQUIRED' : 'COMPATIBLE'),
            'issues'=>array_merge($incompatible,$issues), 'tasks'=>$rows];
    }

    private static function dependencies(string $owner, bool $enabled, array $settings): array
    {
        $requirements = match ($owner) {
            'advancedshop' => ['paid_checkout'=>['balance'], 'item_delivery'=>['advancedinventory'],
                'appearance_delivery'=>['advancedappearance'], 'kb_catalog'=>['knowledgebase']],
            'advancedcharacters' => ['character_catalog'=>['knowledgebase']],
            'characterworkflow' => ['accept_and_transfer'=>['charactersheets'], 'kb_link'=>['knowledgebase']],
            'advancedcombatsystem' => ['kb_definitions'=>['knowledgebase'], 'character_snapshot'=>['charactersheets'],
                'inventory_costs'=>['advancedinventory'], 'balance_costs'=>['balance'], 'combat_form'=>['advancededitor'],
                'thread_components'=>['adaptivethemeframework']],
            default => [],
        };
        if (!$requirements) return ['status'=>'NOT_APPLICABLE', 'scope'=>'NO_REQUIRED_PROVIDER_DECLARED'];
        $features = [];
        $missing = [];
        $sources = array_column(af_discover_addons(), null, 'id');
        $interfaces = [
            'balance'=>['balance.php','af_balance_get_currency_amount'],
            'advancedinventory'=>['advancedinventory.php','af_inv_add_item'],
            'advancedappearance'=>['slot_entitlements.php','af_aa_slot_grant_order_line'],
            'charactersheets'=>['modules/sheets_crud.php','af_charactersheets_get_sheet_by_id'],
            'knowledgebase'=>['knowledgebase.php','af_kb_render_kb_page'],
            'advancededitor'=>['advancededitor.php','af_advancededitor_init'],
            'adaptivethemeframework'=>['adaptivethemeframework.php','af_adaptivethemeframework_slots'],
        ];
        foreach ($requirements as $feature => $providers) {
            foreach ($providers as $id) {
                [$file, $interface] = $interfaces[$id];
                $package = $sources[$id] ?? [];
                $state = match (true) {
                    !self::readable($package['bootstrap'] ?? '') => 'PACKAGE_MISSING',
                    !self::declares($package['path'].$file, T_FUNCTION, $interface) => 'INTERFACE_MISSING',
                    count($settings[$id] ?? []) > 1 => 'UNKNOWN',
                    !af_is_addon_enabled($id) => 'DISABLED',
                    default => 'SOURCE_AVAILABLE',
                };
                $features[$feature][$id] = $state;
                if ($enabled && $state !== 'SOURCE_AVAILABLE') $missing[] = "FEATURE_PROVIDER_UNAVAILABLE: {$feature}/{$id}";
            }
        }
        return ['status'=>$missing ? 'PARTIAL' : 'COMPATIBLE', 'issues'=>$missing, 'features'=>$features];
    }

    /** Kept an ACS-only preflight for the existing owner upgrade gate. */
    public static function acsSchema(): array
    {
        $bootstrap = AF_Admin::addonBootstrap('advancedcombatsystem');
        if (!self::readable($bootstrap ?? '')) return ['error'=>'ACS_BOOTSTRAP_UNAVAILABLE', 'status'=>'UNKNOWN'];
        require_once $bootstrap;
        return af_advancedcombatsystem_migrations()->status();
    }

    private static function ownerChecks(array $meta, array $state, array $details): array
    {
        global $db;
        $id = $meta['id'];
        if ($id === 'advancedcombatsystem') {
            $status = self::acsSchema();
            $details['schema'] = $status['schema_version'] ?? null;
            require_once $meta['path'].'modules/Application/AuthorizationService.php';
            $acl = new AF_ACS_AuthorizationService();
            $details['checks']['acp']['owner_permissions'] = [
                'diagnostics'=>$acl->decision('admin.diagnostics.view')['allowed'],
                'maintenance'=>$acl->decision('admin.lifecycle')['allowed'],
            ];
            $details['checks']['migrations'] = [
                'status'=>match ($status['status']) {
                    'READY' => 'COMPATIBLE',
                    'UNKNOWN' => 'UNKNOWN',
                    default => ($status['error'] ?? '') === 'ACS_MIGRATION_INCOMPLETE' ? 'PREPARATION_REQUIRED' : 'INCOMPATIBLE',
                },
                'issues'=>$status['status'] === 'READY' ? [] : [$status['error'] ?? 'ACS_SCHEMA_UNKNOWN'],
                'phase'=>$status['status'], 'step'=>$status['version'] ?? null, 'object'=>$status['object'] ?? null,
            ];
        } elseif ($id === 'adaptivethemeframework') {
            require_once $meta['bootstrap'];
            $details = self::atf($meta, $state, $details);
        } elseif ($id === 'advancedinventory') {
            require_once $meta['path'].'modules/WriterBoundary.php';
            $modern = af_advinv_reservation_writers_enabled();
            if ($modern) (new AF_ADVINV_OwnerProtocol($db->write_link))->assertStorage();
            $details['checks']['owner'] = ['status'=>'COMPATIBLE', 'writer'=>$modern ? 'OWNER_PROTOCOL' : 'LEGACY',
                'reservation_support'=>$modern ? 'COMPATIBLE' : 'NOT_APPLICABLE'];
        } elseif ($id === 'balance' && $db->table_exists('af_balance_external_operations')) {
            require_once $meta['path'].'modules/RewardCredit.php';
            (new AF_BALANCE_RewardCredit($db->write_link))->assertStorage();
            $details['checks']['owner'] = ['status'=>'COMPATIBLE', 'writer'=>'REWARD_RECEIPTS'];
        } elseif ($id === 'advancedshop' || $id === 'characterworkflow') {
            require_once $meta['bootstrap'];
            $ready = $id === 'advancedshop'
                ? af_advancedshop_is_installed() && af_advancedshop_slots_schema_ready()
                    && $db->field_exists('code', af_advancedshop_shops_table())
                : af_cwf_schema_ready() && (!method_exists($db, 'index_exists') || $db->index_exists(AF_CWF_TABLE, 'wanted_id'));
            $details['checks']['owner'] = $ready ? ['status'=>'COMPATIBLE'] : [
                'status'=>'PREPARATION_REQUIRED', 'issues'=>[$id === 'advancedshop' ? 'SHOP_STORAGE_NOT_READY' : 'AF_CWF_SCHEMA_NOT_READY'],
            ];
        } elseif ($id === 'advancedprofileui' && ($details['checks']['schema']['status'] ?? '') === 'COMPATIBLE') {
            $backup = AF_Owner_Maintenance::table('af_apui_template_backups');
            $templates = AF_Owner_Maintenance::table('templates');
            $references = AF_Owner_Maintenance::rows("SELECT COUNT(*) AS backups,
                COALESCE(SUM(t.tid IS NULL),0) AS missing
                FROM {$backup} b LEFT JOIN {$templates} t
                ON t.tid=b.template_tid AND t.sid=b.sid AND t.title=b.title")[0];
            $review = $state['enabled'] && (int)$references['missing'] > 0;
            $details['checks']['template_ownership'] = [
                'status'=>$review ? 'PARTIAL' : 'COMPATIBLE',
                'issues'=>$review ? ['APUI_BACKUP_TEMPLATE_REFERENCE_REVIEW'] : [],
                'backups'=>(int)$references['backups'], 'missing_live_references'=>(int)$references['missing'],
                'edited_templates'=>'MANUAL_ACCEPTANCE_REQUIRED',
            ];
        } elseif ($id === 'advancededitor') {
            require_once AF_BASE.'local-fonts.php';
            $checked = $unreadable = 0;
            foreach (AF_LocalFonts::files() as $font) {
                if ($checked === 32) break;
                ++$checked;
                if (!AF_LocalFonts::matchesHeader($font['abs'], $font['ext'])) ++$unreadable;
            }
            $details['checks']['fonts'] = [
                'status'=>$checked ? 'MANUAL_ACCEPTANCE_REQUIRED' : 'NOT_APPLICABLE',
                'sample_checked'=>$checked, 'optional_header_unreadable'=>$unreadable,
            ];
        } elseif ($id === 'advancedgallery') {
            require_once $meta['bootstrap'];
            $details['checks']['media'] = self::galleryMedia();
        }
        return $details;
    }

    private static function galleryMedia(): array
    {
        $root = realpath(af_ag_resolve_upload_path());
        if ($root === false || !is_dir($root) || !is_readable($root)) {
            return ['status'=>'PARTIAL', 'issues'=>['GALLERY_UPLOADS_UNAVAILABLE']];
        }
        $table = AF_Owner_Maintenance::table('af_gallery_media');
        $files = AF_Owner_Maintenance::rows("SELECT storage_path,thumb_path,preview_path FROM {$table}
            WHERE type='local' AND status='approved' ORDER BY id DESC LIMIT 16");
        $unreadable = 0;
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        foreach ($files as $row) {
            foreach (array_unique(array_filter($row, static fn(string $path): bool => $path !== '')) as $path) {
                $absolute = realpath(af_ag_abs_path($path));
                if ($absolute === false || !str_starts_with($absolute, $prefix) || !self::readable($absolute)) ++$unreadable;
            }
        }
        return [
            'status'=>$unreadable ? 'PARTIAL' : 'MANUAL_ACCEPTANCE_REQUIRED',
            'issues'=>$unreadable ? ['GALLERY_LOCAL_MEDIA_REVIEW'] : [],
            'local_sample'=>count($files), 'unreadable_paths'=>$unreadable, 'remote_media'=>'MANUAL_ACCEPTANCE_REQUIRED',
        ];
    }

    private static function atf(array $meta, array $state, array $details): array
    {
        global $db;
        $plan = af_atf_template_storage_plan(false);
        $details['engines'] = $plan['engines'];
        $issues = [];
        if ($plan['convert']) $issues[] = 'ATF_TEMPLATE_STORAGE_PREPARATION_REQUIRED';
        if ($plan['blocked']) $issues[] = 'ATF_TEMPLATE_STORAGE_NOT_TRANSACTIONAL';
        $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
        $leaseStates = [];
        if ($db->table_exists($table)) {
            $columns = array_column($db->show_fields_from($table), 'Field');
            $indexes = AF_Owner_Maintenance::rows('SHOW INDEX FROM '.AF_Owner_Maintenance::table($table));
            $lease = array_filter($indexes, static fn(array $index): bool => $index['Key_name'] === 'template_lease'
                && (int)$index['Non_unique'] === 0 && $index['Sub_part'] === null);
            usort($lease, static fn(array $a, array $b): int => (int)$a['Seq_in_index'] <=> (int)$b['Seq_in_index']);
            $indexNames = array_column($indexes, 'Key_name');
            if (array_diff(array_keys(af_adaptivethemeframework_ownership_columns()), $columns)
                || array_diff(['ownership_state','template_tid'], $indexNames)
                || array_column($lease, 'Column_name') !== ['template_sid','template_name']) {
                $issues[] = 'ATF_OWNERSHIP_SCHEMA_NOT_READY';
            } else {
                $ownership = AF_Owner_Maintenance::table($table);
                $templates = AF_Owner_Maintenance::table('templates');
                $leaseStates = AF_Owner_Maintenance::rows("SELECT o.ownership_state,COUNT(*) AS leases,
                    SUM(o.ownership_state='owned' AND t.tid IS NULL) AS missing_owned
                    FROM {$ownership} o LEFT JOIN {$templates} t
                    ON t.tid=o.template_tid AND t.sid=o.template_sid AND t.title=o.template_name
                    GROUP BY o.ownership_state ORDER BY o.ownership_state");
                foreach ($leaseStates as $leaseState) {
                    if ((int)$leaseState['missing_owned'] > 0) $issues[] = 'ATF_OWNED_TEMPLATE_REFERENCE_MISMATCH';
                }
                if (array_intersect(['restore_conflict','migration_review'], array_column($leaseStates, 'ownership_state'))) {
                    $issues[] = 'ATF_OWNERSHIP_REVIEW_REQUIRED';
                }
            }
        }
        $details['checks']['template_ownership'] = [
            'status'=>$plan['blocked'] ? 'INCOMPATIBLE' : ($issues ? 'PREPARATION_REQUIRED' : 'COMPATIBLE'),
            'issues'=>$issues, 'states'=>$leaseStates,
        ];

        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) return $details;
        require_once $meta['path'].'src/Infrastructure/Storage.php';
        require_once $meta['path'].'src/Infrastructure/QueueReadiness.php';
        require_once $meta['path'].'src/Application/StudioV1.php';
        $details['checks']['acp']['owner_permissions'] = [
            'view'=>\ATF\Application\StudioV1::allowed('view'),
            'preview'=>\ATF\Application\StudioV1::allowed('preview'),
            'security'=>\ATF\Application\StudioV1::allowed('security'),
        ];
        $missing = \ATF\Infrastructure\StudioSchema::missing($db);
        $journal = [];
        if (!$missing) {
            $journal = AF_Owner_Maintenance::rows('SELECT version,state,COUNT(*) AS steps FROM '
                .AF_Owner_Maintenance::table('af_atf_migrations').' GROUP BY version,state ORDER BY version,state');
        }
        $incomplete = array_intersect(['failed','blocked','running'], array_column($journal, 'state'));
        $details['checks']['migrations'] = [
            'status'=>in_array('information_schema', $missing, true) ? 'UNKNOWN'
                : ($missing || $incomplete ? 'PREPARATION_REQUIRED' : 'COMPATIBLE'),
            'missing'=>$missing, 'journal'=>$journal, 'issues'=>$missing ? ['ATF_STUDIO_SCHEMA_NOT_READY']
                : ($incomplete ? ['ATF_MIGRATION_JOURNAL_REVIEW'] : []),
        ];
        if (!$state['enabled']) return $details;

        $proof = \ATF\Infrastructure\QueueReadiness::inspect($db, $missing);
        $runtimeIssues = array_intersect_key($proof['issues'], array_flip(['worker','heartbeat','task_flag','health','disabled']));
        $preparation = array_diff_key($proof['issues'], $runtimeIssues);
        $details['checks']['atf_queue'] = [
            'status'=>$preparation ? 'PARTIAL' : ($runtimeIssues ? 'MANUAL_ACCEPTANCE_REQUIRED' : 'COMPATIBLE'),
            'issues'=>array_values($preparation), 'runtime_issues'=>array_values($runtimeIssues), 'warnings'=>$proof['warnings'],
        ];
        $runtime = $proof['environment'];
        // A manual ACP invocation has the web runtime and cannot establish scheduler PHP.
        if ($proof['heartbeat'] && ($runtime['trigger'] ?? '') === 'scheduler'
            && is_string($runtime['php'] ?? null) && preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+[0-9a-zA-Z+.-]*\z/D', $runtime['php'])) {
            $details['checks']['scheduler']['tasks']['af_atf_operations']['php'] = [
                'status'=>version_compare($runtime['php'], '8.1.0', '>=') ? 'COMPATIBLE' : 'INCOMPATIBLE',
                'version'=>$runtime['php'], 'source'=>'ATF_SCHEDULER_HEARTBEAT',
                'checked_at'=>$proof['read'], 'task_id'=>$proof['taskId'],
            ];
        }
        $uploads = \ATF\Infrastructure\Storage::inspect();
        $details['checks']['media'] = [
            'status'=>$uploads['verified'] ? 'MANUAL_ACCEPTANCE_REQUIRED' : 'PARTIAL',
            'storage_verified'=>$uploads['verified'],
        ];
        return $details;
    }
}
