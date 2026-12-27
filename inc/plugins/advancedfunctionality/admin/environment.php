<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once __DIR__.'/owner-maintenance.php';
require_once __DIR__.'/environment-owner.php';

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
            'php_web' => PHP_SAPI === 'cli' ? null : PHP_VERSION,
            'php_web_sapi' => PHP_SAPI === 'cli' ? null : PHP_SAPI,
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
            && $core['php_web'] !== null && PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80600 ? 'TARGET_FAMILY' : 'NOT_VERIFIED';
        $core['status'] = $issues ? 'INCOMPATIBLE' : ($core['target'] === 'TARGET_FAMILY' ? 'COMPATIBLE' : 'UNKNOWN');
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
            if (($prior[$key] ?? null) !== ($current[$key] ?? null)) $changes[] = $label;
        }
        foreach ($addons as $id => $owner) {
            $previous = $baseline['addons'][$id] ?? [];
            if (($previous['engines'] ?? null) !== ($owner['engines'] ?? null)) $changes[] = 'ENGINES_CHANGED';
            if ((isset($previous['schema'], $owner['schema']) && $previous['schema'] !== $owner['schema'])
                || (isset($previous['schema_fingerprint'], $owner['schema_fingerprint'])
                    && $previous['schema_fingerprint'] !== $owner['schema_fingerprint'])) {
                $changes[] = 'OWNER_SCHEMA_CHANGED';
            }
        }
        return array_values(array_unique($changes ?: ['SAME_OBSERVED_ENVIRONMENT']));
    }

    public static function owner(array $meta, array $state, ?array $settings = null): array
    {
        return AF_Environment_Owner::inspect($meta, $state, $settings ?? AF_Admin_Lifecycle::settings());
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
        self::postSyncDiagnostics();
        try {
            [$record, $current, $owners, $changes, $result] = self::inspect(false);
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
            $table->construct_cell($esc(self::summary($current['status'], $current['issues'])));
            $table->construct_row();
            foreach ($owners as $id => $owner) {
                $table->construct_cell($esc($id));
                $table->construct_cell($esc(self::summary($owner['status'], $owner['issues'])));
                $table->construct_row();
            }
            $table->output($lang->af_lc_environment);
            echo '<details><summary>'.$esc($lang->af_lc_diagnostic).'</summary>'.AF_Owner_Maintenance::preview([
                'transitions' => $changes,
                'current_preflight' => $result,
                'last_structural_baseline' => $baseline,
                'functional_compatibility' => 'MANUAL_ACCEPTANCE_REQUIRED',
                'last_check' => $record['data']['last_check'] ?? null,
                'current' => $current,
                'addons' => $owners,
                'workers' => self::workers($owners),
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

    private static function postSyncDiagnostics(): void
    {
        global $mybb;
        $active = af_post_sync_enabled();
        $providers = [];
        foreach (af_post_sync_providers(af_discover_addons()) as $key => $provider) {
            $enabled = $provider['owner'] === 'mybb' || af_is_addon_enabled($provider['owner']);
            $providers[] = $key.' ('.$provider['owner'].') · '.($enabled ? 'CONFIGURED' : 'DISABLED');
        }
        $notes = [];
        if (!empty($mybb->settings['af_forcerefresh_enabled'])) {
            $notes[] = 'FORCE_REFRESH_SUPPRESSED';
        }
        if (!is_writable(MYBB_ROOT.'cache/')) {
            $notes[] = 'RATE_LIMIT_STORAGE_UNAVAILABLE';
        }
        if (!is_file(AF_ASSETS.'af-post-sync.js')) {
            $notes[] = 'ADAPTER_ASSET_MISSING';
        }
        $adapter = (int)($mybb->version_code ?? 0) === 1841 && is_file(AF_ASSETS.'af-post-sync.js')
            ? 'MYBB_1841' : 'CHECK_INSTALLATION';
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $gid = af_find_gid('af_core');
        echo '<details><summary>AF Post Sync · '.($active ? 'ENABLED' : 'DISABLED').'</summary>'
            .'<p>'.$esc(af_post_sync_text('af_post_sync_contract').' '.AF_POST_SYNC_VERSION.' · '.$adapter).'</p>'
            .'<p>'.$esc(af_post_sync_text('af_post_sync_adapter')).'</p>'
            .'<p>'.$esc(implode(', ', $providers)).'</p>';
        if ($notes) {
            echo '<p>'.$esc(implode(', ', $notes)).'</p>';
        }
        echo '<p>'.$esc(af_post_sync_text('af_post_sync_deprecated')).'</p>';
        if ($gid) {
            echo '<p><a href="index.php?module=config-settings&amp;action=change&amp;gid='.(int)$gid.'">'
                .$esc(af_post_sync_text('af_post_sync_core_settings')).'</a></p>';
        }
        echo '</details>';
    }

    private static function recoveryToken(array $record, array $current): string
    {
        global $mybb;
        unset($current['issues']);
        return AF_Owner_Maintenance::fingerprint([$record['revision'], $current, $mybb->post_code]);
    }

    private static function summary(string $status, array $issues): string
    {
        return $issues ? $status.' · '.implode(', ', $issues) : $status;
    }

    private static function workers(array $owners): array
    {
        $workers = [];
        foreach ($owners as $id => $owner) {
            foreach (($owner['checks']['scheduler']['tasks'] ?? []) as $task => $details) {
                $workers[$id][$task] = $details['php'];
            }
        }
        return $workers;
    }

    private static function inspect(bool $save): array
    {
        global $mybb;
        $record = self::read();
        $current = self::current();
        $owners = [];
        $data = $record['data'];
        $scope = AF_Admin_Lifecycle::settings();
        $statuses = [$current['status']];
        if (!empty($data['pending'])) $statuses[] = 'PREPARATION_REQUIRED';
        $declared = [];
        foreach (af_discover_addons() as $meta) {
            $id = $meta['id'];
            $declared[$id] = true;
            $state = AF_Admin_Lifecycle::state($meta, $data, $scope);
            try {
                $owners[$id] = self::owner($meta, $state, $scope);
            } catch (Throwable) {
                $owners[$id] = ['installation'=>$state['installation'], 'status'=>'UNKNOWN', 'preflight'=>'UNKNOWN',
                    'issues'=>['OWNER_CHECK_UNAVAILABLE']];
            }
            // A package with no installation evidence is distinct from an installed
            // owner whose check failed. An invalid setting still prevents a baseline.
            if (!$state['valid'] || in_array($state['installation'], ['enabled','disabled'], true)) {
                $statuses[] = $owners[$id]['preflight'];
            }
        }
        // Settings and lifecycle receipts can outlive a missing or unreadable package.
        foreach (array_unique(array_merge(array_keys($scope), array_keys($data['lifecycle'] ?? []))) as $id) {
            $receipt = $data['lifecycle'][$id] ?? [];
            if (isset($declared[$id]) || ($receipt['state'] ?? '') === 'uninstalled'
                || (!AF_Environment_Schema::knowsOwner($id) && !$receipt)) continue;
            $enabled = in_array('1', array_column($scope[$id] ?? [], 1), true);
            $owners[$id] = ['installation'=>$enabled ? 'enabled' : 'disabled', 'installed'=>$receipt['version'] ?? null,
                'preflight'=>'INCOMPATIBLE', 'status'=>'INCOMPATIBLE', 'issues'=>['ADDON_MANIFEST_UNAVAILABLE']];
            $statuses[] = 'INCOMPATIBLE';
        }
        $changes = self::transitions($record, $current, $owners);
        $result = AF_Environment_Owner::status($statuses);
        if ($save) {
            $fields = array_flip(['installation','installed','schema','schema_fingerprint','engines','issues','preflight','status']);
            $snapshot = array_map(static fn(array $owner): array => array_intersect_key($owner, $fields), $owners);
            $data['last_check'] = [
                'time'=>TIME_NOW, 'transitions'=>$changes, 'core'=>$current, 'owners'=>$snapshot,
                'workers'=>self::workers($owners), 'result'=>$result, 'acceptance'=>'MANUAL_ACCEPTANCE_REQUIRED',
            ];
            $baselineSaved = false;
            if ($result === 'COMPATIBLE') {
                // Keep the last structurally comparable reference on unsafe rollback.
                // A structural observation does not certify functional compatibility.
                $reviewed = $mybb->get_input('reviewed_recovery') === 'yes'
                    && hash_equals(self::recoveryToken($record, $current), $mybb->get_input('recovery_revision'));
                if ($reviewed || !array_intersect($changes, ['MYBB_ROLLBACK','OLDER_DATABASE_OR_MISSING_BASELINE'])) {
                    $data['baseline'] = ['scope'=>'STRUCTURAL_PREFLIGHT', 'core'=>$current, 'addons'=>$snapshot, 'time'=>TIME_NOW];
                    $baselineSaved = true;
                }
            }
            self::save($record, $data);
            if ($baselineSaved) self::witness($current);
            log_admin_action('af_environment_check', $result);
        }
        return [$record, $current, $owners, $changes, $result];
    }
}
