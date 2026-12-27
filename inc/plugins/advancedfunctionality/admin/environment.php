<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once __DIR__.'/owner-maintenance.php';

/** Explicit ACP checks. Snapshots contain metadata only and use the existing Core config store. */
final class AF_Admin_Environment
{
    private const RECORD = 'af_core_environment';

    private static function store(): AF_Config_Store
    {
        return new AF_Config_Store($GLOBALS['db'], AF_Owner_Maintenance::ARCHIVE, 1, static fn(array $data): array => $data);
    }

    public static function read(): array
    {
        return self::store()->read(self::RECORD, [], true);
    }

    public static function save(array $record, array $data): array
    {
        if ($record['source'] !== 'current' && $record['reason'] !== 'not_found') {
            throw new RuntimeException('AF_ENVIRONMENT_STATE_UNAVAILABLE');
        }
        $store = self::store();
        $result = $record['revision'] === null
            ? $store->create(self::RECORD, $data)
            : $store->update(self::RECORD, $data, $record['revision']);
        if (!in_array($result['status'], ['saved', 'unchanged'], true)) {
            throw new RuntimeException('AF_ENVIRONMENT_STATE_NOT_SAVED');
        }
        return self::read();
    }

    public static function rememberInstallation(): void
    {
        $record = self::read();
        if ($record['reason'] === 'not_found') self::save($record, ['origin'=>'core_install']);
    }

    private static function restoreSignal(array $record, array $current): bool
    {
        $raw = @file_get_contents(AF_CACHE.'af-environment-witness.txt');
        $witness = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($witness) || $current['db_scope'] === null
            || ($witness['scope'] ?? null) !== $current['db_scope']) return false;
        return in_array($record['reason'], [null, 'not_found'], true)
            && (int)($witness['time'] ?? 0) > ($record['data']['baseline']['time'] ?? 0);
    }

    private static function witness(array $current): void
    {
        if ($current['db_scope'] === null) return;
        $temporary = @tempnam(AF_CACHE, '.af-environment-');
        if ($temporary === false) return;
        $data = json_encode(['scope'=>$current['db_scope'], 'time'=>TIME_NOW], JSON_THROW_ON_ERROR);
        if (@file_put_contents($temporary, $data, LOCK_EX) !== strlen($data)
            || !@rename($temporary, AF_CACHE.'af-environment-witness.txt')) {
            @unlink($temporary);
        }
    }

    public static function current(): array
    {
        global $db, $mybb;
        $writer = ($db->write_link ?? null) instanceof mysqli;
        $database = $writer ? AF_Owner_Maintenance::rows('SELECT VERSION() AS version, @@version_comment AS vendor, DATABASE() AS name')[0] : [];
        $version = $database['version'] ?? null;
        $comment = (string)($database['vendor'] ?? '');
        $vendor = match (true) {
            !$version => null,
            stripos($version.' '.$comment, 'MariaDB') !== false => 'MariaDB',
            stripos($version.' '.$comment, 'Percona') !== false => 'Percona Server',
            str_starts_with($comment, 'MySQL ') => 'MySQL',
            default => 'Unknown MySQL-compatible server',
        };
        $core = [
            'mybb' => (string)($mybb->version ?? ''),
            'mybb_code' => (int)($mybb->version_code ?? 0),
            'core' => advancedfunctionality_info()['version'],
            'php_web' => PHP_VERSION,
            'php_worker' => null,
            'db_vendor' => $vendor,
            'db_version' => $version,
            'db_scope' => $writer ? hash('sha256', $database['name'].':'.TABLE_PREFIX) : null,
        ];

        $required = [
            'settings' => ['sid','name','value','gid'],
            'settinggroups' => ['gid','name'],
            'templates' => ['tid','title','template','sid','version','dateline','status'],
            'templatesets' => ['sid','title'],
            'tasks' => ['tid','file','nextrun','lastrun','enabled','logging','locked','minute','hour','day','month','weekday'],
            'adminoptions' => ['uid','permissions'],
        ];
        $schema = [];
        $issues = [];
        foreach ($required as $table => $columns) {
            if (!$db->table_exists($table)) {
                $issues[] = 'TABLE_MISSING: '.TABLE_PREFIX.$table;
                continue;
            }
            foreach ($db->show_fields_from($table) as $field) {
                $schema[$table][$field['Field']] = [$field['Type'], $field['Null'], $field['Key']];
            }
            foreach (array_diff($columns, array_keys($schema[$table] ?? [])) as $column) {
                $issues[] = 'COLUMN_MISSING: '.TABLE_PREFIX.$table.'.'.$column;
            }
        }
        $core['schema'] = AF_Owner_Maintenance::fingerprint($schema);
        $core['issues'] = $issues;
        $core['target'] = in_array($core['mybb_code'], [1840, 1841], true)
            && $vendor === 'MySQL' && preg_match('/^8\.0\./', (string)$version)
            && PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80600 ? 'TARGET_FAMILY' : 'NOT_VERIFIED';
        return $core;
    }

    public static function transitions(array $record, array $current, array $addons): array
    {
        $baseline = $record['data']['baseline'] ?? null;
        $restore = self::restoreSignal($record, $current);
        if (!$baseline) {
            if ($restore) return ['OLDER_DATABASE_OR_MISSING_BASELINE'];
            if (($record['data']['origin'] ?? '') === 'core_install') return ['FIRST_INSTALL'];
            return [$record['reason'] === 'not_found' ? 'FIRST_OBSERVATION' : 'UNKNOWN'];
        }
        $prior = $baseline['core'];
        $changes = $restore ? ['OLDER_DATABASE_OR_MISSING_BASELINE'] : [];
        if ($current['mybb_code'] === 0 || $prior['mybb_code'] === 0) {
            $changes[] = 'UNKNOWN';
        } elseif ($prior['mybb_code'] !== $current['mybb_code']) {
            $changes[] = $prior['mybb_code'] < $current['mybb_code'] ? 'MYBB_UPGRADE' : 'MYBB_ROLLBACK';
        }
        foreach (['schema'=>'SCHEMA_CHANGED', 'php_web'=>'PHP_CHANGED', 'db_version'=>'DATABASE_CHANGED',
            'db_vendor'=>'DATABASE_CHANGED', 'db_scope'=>'DATABASE_CHANGED', 'core'=>'AF_CHANGED'] as $key => $label) {
            if ($prior[$key] !== $current[$key]) $changes[] = $label;
        }
        foreach ($addons as $id => $owner) {
            $previous = $baseline['addons'][$id] ?? [];
            if (($previous['engines'] ?? null) !== ($owner['engines'] ?? null)) $changes[] = 'ENGINES_CHANGED';
            if (($previous['schema'] ?? null) !== ($owner['schema'] ?? null)) $changes[] = 'OWNER_SCHEMA_CHANGED';
        }
        return array_values(array_unique($changes ?: ['SAME_OBSERVED_ENVIRONMENT']));
    }

    public static function owner(array $meta, array $state): array
    {
        global $db;
        $id = $meta['id'];
        $details = ['installation' => $state['installation'], 'installed' => $state['installed'],
            'schema' => null, 'issues' => [], 'coverage' => 'MANUAL_ACCEPTANCE_REQUIRED'];
        if (!in_array($state['installation'], ['enabled', 'disabled'], true)) return $details;
        if ($id === 'adaptivethemeframework') {
            $bootstrap = $meta['bootstrap'] ?? '';
            if (!is_readable($bootstrap)) {
                $details['issues'][] = 'ATF_BOOTSTRAP_UNAVAILABLE';
                return $details;
            }
            require_once $bootstrap;
            $plan = af_atf_template_storage_plan(false);
            $details['engines'] = $plan['engines'];
            if ($plan['convert']) $details['issues'][] = 'ATF_TEMPLATE_STORAGE_PREPARATION_REQUIRED';
            if ($plan['blocked']) $details['issues'][] = 'ATF_TEMPLATE_STORAGE_NOT_TRANSACTIONAL';
            $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
            if ($db->table_exists($table)) {
                $details['ownership_columns'] = array_column($db->show_fields_from($table), 'Field');
                $indexes = AF_Owner_Maintenance::rows('SHOW INDEX FROM '.AF_Owner_Maintenance::table($table));
                $details['ownership_indexes'] = array_values(array_unique(array_column($indexes, 'Key_name')));
                $columns = array_keys(af_adaptivethemeframework_ownership_columns());
                $lease = array_filter($indexes, static fn(array $index): bool => $index['Key_name'] === 'template_lease'
                    && (int)$index['Non_unique'] === 0);
                usort($lease, static fn(array $a, array $b): int => (int)$a['Seq_in_index'] <=> (int)$b['Seq_in_index']);
                if (array_diff($columns, $details['ownership_columns'])
                    || array_column($lease, 'Column_name') !== ['template_sid','template_name']) {
                    $details['issues'][] = 'ATF_OWNERSHIP_SCHEMA_NOT_READY';
                }
                if (!$details['issues']) {
                    $summary = AF_Owner_Maintenance::rows('SELECT ownership_state,COUNT(*) AS leases FROM '
                        .AF_Owner_Maintenance::table($table).' GROUP BY ownership_state ORDER BY ownership_state');
                    $details['ownership_states'] = $summary;
                }
            }
        } elseif ($id === 'advancedcombatsystem' && is_readable($meta['bootstrap'] ?? '')) {
            require_once $meta['bootstrap'];
            $status = af_advancedcombatsystem_migrations()->status();
            $details['schema'] = $status['schema_version'];
            $details['migration_status'] = $status['status'];
            $details['migration'] = $status['version'];
            $details['migration_object'] = $status['object'];
            if ($status['status'] !== 'READY') $details['issues'][] = $status['error'] ?? 'ACS_SCHEMA_UNKNOWN';
        } elseif ($id === 'advancedinventory' && is_readable($meta['bootstrap'] ?? '')) {
            require_once $meta['bootstrap'];
            if (!af_advancedinventory_is_installed()) $details['issues'][] = 'INV_STORAGE_NOT_READY';
            if (af_advinv_reservation_writers_enabled()) {
                (new AF_ADVINV_OwnerProtocol($db->write_link))->assertStorage();
            }
        } elseif ($id === 'characterworkflow' && is_readable($meta['bootstrap'] ?? '')) {
            require_once $meta['bootstrap'];
            if (!af_cwf_schema_ready() || (method_exists($db, 'index_exists') && !$db->index_exists(AF_CWF_TABLE, 'wanted_id'))) {
                $details['issues'][] = 'AF_CWF_SCHEMA_NOT_READY';
            }
        } elseif ($id === 'advancedshop' && is_readable($meta['bootstrap'] ?? '')) {
            require_once $meta['bootstrap'];
            if (!af_advancedshop_slots_schema_ready()) $details['issues'][] = 'SHOP_SLOTS_SCHEMA_NOT_READY';
        }

        if (!is_readable($meta['bootstrap'] ?? '')) $details['issues'][] = 'BOOTSTRAP_MISSING';
        $routing = af_resolve_frontend_manifest($meta);
        $details['frontend_routes'] = $routing['routes'];
        if (!$routing['valid']) $details['issues'][] = $routing['diagnostic'];
        $details['xmlhttp_api'] = !empty($meta['xmlhttp_addon_api']);
        if (!empty($meta['admin']['slug'])) {
            $details['acp_route'] = $meta['admin']['slug'];
            if (!AF_Admin::findAdminController($meta['admin']['slug'])) $details['issues'][] = 'ACP_CONTROLLER_MISSING';
        }
        $assets = [];
        foreach ((array)($meta['assets'] ?? []) as $section) {
            if (!is_array($section)) continue;
            foreach (['css', 'js'] as $type) {
                foreach ((array)($section[$type] ?? []) as $file) {
                    if (!is_string($file) || $file === '' || str_contains($file, '://')) continue;
                    $assets[] = $file;
                }
            }
        }
        foreach ((array)($meta['theme_stylesheets'] ?? []) as $source) {
            if (!empty($source['file']) && empty($source['exclude_autodiscovery'])) $assets[] = $source['file'];
        }
        foreach (array_unique($assets) as $file) {
            if (!is_readable($meta['path'].ltrim($file, '/'))) $details['missing_declared_assets'][] = $file;
        }
        foreach (['russian','english'] as $locale) {
            $details['language_sections'][$locale] = array_keys((array)($meta['lang'][$locale] ?? []));
        }
        foreach ((array)($meta['tasks'] ?? []) as $id => $task) {
            $file = (string)$id;
            if (!preg_match('/\A[a-z0-9_]+\z/D', $file)) continue;
            $details['scheduler'][$file] = $db->fetch_array($db->simple_select('tasks',
                'tid,file,nextrun,enabled,logging,minute,hour,day,month,weekday',
                "file='".$db->escape_string($file)."'", ['limit'=>1])) ?: null;
        }
        return $details;
    }

    public static function submit(): void
    {
        global $lang;
        try {
            if (!AF_Owner_Maintenance::allowed()) throw new RuntimeException($lang->access_denied);
            AF_Owner_Maintenance::checkPost();
            AF_Owner_Maintenance::lifecycle('af_core', static fn() => self::inspect(true));
        } catch (Throwable $error) {
            flash_message(htmlspecialchars_uni($error->getMessage()), 'error');
        }
        admin_redirect(AF_Admin_Lifecycle::URL.'&af_view=environment');
    }

    public static function render(): void
    {
        global $mybb, $lang;
        if (!AF_Owner_Maintenance::allowed()) {
            echo '<p role="alert">'.htmlspecialchars_uni($lang->access_denied).'</p>';
            return;
        }
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $url = AF_Admin_Lifecycle::URL.'&af_view=environment';
        echo '<h2>'.$esc($lang->af_lc_environment).'</h2><p>'.$esc($lang->af_lc_backup_guide).'</p>'
            .'<p>'.$esc($lang->af_lc_recovery_guide).'</p>';
        try {
            [$record, $current, $owners, $changes] = self::inspect(false);
            if (in_array('MYBB_ROLLBACK', $changes, true)) {
                echo '<p class="error" role="alert">'.$esc($lang->af_lc_mybb_rollback).'</p>';
            }
            $baseline = $record['data']['baseline'] ?? null;
            $table = new Table;
            $table->construct_header($lang->af_tbl_name_desc);
            $table->construct_header($lang->af_tbl_status);
            $table->construct_cell('MyBB · '.$esc(($baseline['core']['mybb'] ?? $lang->af_lc_unknown).' → '.$current['mybb']));
            $table->construct_cell($esc(implode(', ', $changes)));
            $table->construct_row();
            $table->construct_cell('AdvancedFunctionality Core');
            $table->construct_cell($esc(implode(', ', $current['issues'] ?: [$current['target']])));
            $table->construct_row();
            foreach ($owners as $id => $owner) {
                $table->construct_cell($esc($id));
                $table->construct_cell($esc(implode(', ', $owner['issues'] ?: [$owner['coverage'] ?? 'UNKNOWN'])));
                $table->construct_row();
            }
            $table->output($lang->af_lc_environment);
            echo '<details><summary>'.$esc($lang->af_lc_diagnostic).'</summary>'.AF_Owner_Maintenance::preview([
                'transitions' => $changes,
                'last_verified' => $baseline,
                'last_check' => $record['data']['last_check'] ?? null,
                'current' => $current,
                'installed_addons' => $owners,
                'unfinished' => $record['data']['pending'] ?? [],
            ]).'</details>';
            echo '<form method="post" action="'.$esc($url).'"><input type="hidden" name="my_post_key" value="'
                .$esc($mybb->post_code).'">';
            if (array_intersect($changes, ['MYBB_ROLLBACK','OLDER_DATABASE_OR_MISSING_BASELINE'])) {
                echo '<p><label><input type="checkbox" name="reviewed_recovery" value="yes"> '
                    .$esc($lang->af_lc_reviewed_recovery).'</label></p>';
                echo '<input type="hidden" name="recovery_revision" value="'.$esc(self::recoveryToken($record, $current)).'">';
            }
            echo '<button class="submit_button" name="environment_check" value="yes">'
                .$esc($lang->af_lc_check).'</button></form>';
        } catch (Throwable $error) {
            echo '<p role="alert">'.$esc($error->getMessage()).'</p>';
        }
    }

    private static function recoveryToken(array $record, array $current): string
    {
        global $mybb;
        unset($current['issues']);
        return AF_Owner_Maintenance::fingerprint([$record['revision'], $current, $mybb->post_code]);
    }

    private static function inspect(bool $save): array
    {
        global $mybb;
        $record = self::read();
        $current = self::current();
        $owners = [];
        $data = $record['data'];
        $blocked = (bool)$current['issues'] || !empty($data['pending']);
        $scope = AF_Admin_Lifecycle::settings();
        foreach (af_discover_addons() as $meta) {
            $id = $meta['id'];
            $state = AF_Admin_Lifecycle::state($meta, $data, $scope);
            if (!in_array($state['installation'], ['enabled', 'disabled'], true)) continue;
            try {
                $owners[$id] = self::owner($meta, $state);
            } catch (Throwable $error) {
                $owners[$id] = ['installation' => $state['installation'], 'issues' => ['OWNER_CHECK_UNAVAILABLE']];
            }
            $blocked = $blocked || (bool)$owners[$id]['issues'];
        }
        $changes = self::transitions($record, $current, $owners);
        if ($save) {
            $data['last_check'] = ['time' => TIME_NOW, 'transitions' => $changes, 'core' => $current,
                'owners' => array_map(static fn(array $owner): array => array_intersect_key($owner,
                    array_flip(['installation','installed','schema','engines','issues'])), $owners),
                'result' => $blocked ? 'PARTIAL' : 'PREFLIGHT_CHECKED'];
            if (!$blocked && $current['target'] === 'TARGET_FAMILY') {
                // Keep the last known pre-rollback reference until the owner has
                // checked the rollback or restored a matching snapshot.
                $reviewed = $mybb->get_input('reviewed_recovery') === 'yes'
                    && hash_equals(self::recoveryToken($record, $current), $mybb->get_input('recovery_revision'));
                if ($reviewed || !array_intersect($changes, ['MYBB_ROLLBACK','OLDER_DATABASE_OR_MISSING_BASELINE'])) {
                    $data['baseline'] = ['core' => $current, 'addons' => $owners, 'time' => TIME_NOW];
                }
            }
            self::save($record, $data);
            if (($data['baseline']['time'] ?? null) === TIME_NOW) self::witness($current);
            log_admin_action('af_environment_check', $data['last_check']['result']);
        }
        return [$record, $current, $owners, $changes];
    }
}
