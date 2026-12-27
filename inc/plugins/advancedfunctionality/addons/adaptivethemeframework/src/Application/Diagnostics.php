<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Infrastructure\Audit;
use ATF\Infrastructure\Environment;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\QueueReadiness;
use ATF\Infrastructure\Storage;
use ATF\Infrastructure\StudioSchema;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
require_once dirname(__DIR__).'/Infrastructure/Operations.php';
require_once dirname(__DIR__).'/Infrastructure/Environment.php';
require_once dirname(__DIR__).'/Infrastructure/Audit.php';
require_once __DIR__.'/StudioText.php';

final class Diagnostics
{
    /** Keep request contents and raw exception messages out of both the response and the log. */
    public static function workspaceFault(string $stage,\Throwable $error,array $facts = [],string $id = ''): array
    {
        $id = $id !== '' ? $id : bin2hex(random_bytes(12));
        $reason = match (true) {
            $error instanceof \JsonException => 'atf.workspace_json',
            preg_match('/^atf\.[a-z0-9_]{1,64}$/D',$error->getMessage()) === 1 => $error->getMessage(),
            $error instanceof \TypeError, $error instanceof \ValueError => 'atf.workspace_type',
            default=>'atf.workspace_exception',
        };
        $trace = array_map(static fn(array $frame): string =>
            ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? ''),
            array_slice($error->getTrace(),0,5));
        $facts += ['stage'=>$stage,'reason'=>$reason,'exception'=>$error::class,
            'site'=>basename($error->getFile()).':'.$error->getLine(),'trace'=>$trace];
        error_log('[ATF] '.$id.' studio_workspace '.json_encode($facts,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES));
        return ['diagnosticId'=>$id,'reason'=>$reason,'stage'=>$stage,
            'message'=>StudioText::raw('workspace_fault_'.$stage)];
    }

    public static function workspaceAlert(array $fault): void
    {
        echo '<div role="alert" data-atf-workspace-fault="'.UI::e($fault['stage']).'"><p>'
            .UI::e($fault['message']).'</p><details><summary>'.StudioText::label('catalog_technical').'</summary><p>'
            .UI::e($fault['reason'].' · '.$fault['diagnosticId']).'</p></details></div>';
    }

    private static function message(string $code, bool $technical = true): string
    {
        global $lang;
        $key = str_replace('atf.', 'atf_studio_reason_', $code);
        $label = $lang->{$key} ?? '';
        $canonical = match ($code) {
            'atf.queue_schema','atf.missing_table','atf.worker_schema' => 'ATF_SCHEMA_INVALID',
            'atf.storage_disabled','atf.storage_roots','atf.storage_permissions','atf.storage_functions',
            'atf.storage_space','atf.invalid_root','atf.cross_device','atf.overlap' => 'ATF_STORAGE_UNAVAILABLE',
            'atf.storage_file','atf.storage_digest' => 'ATF_RESOURCE_MISSING',
            'atf.invalid_manifest','atf.invalid_build_hash','atf.invalid_artifact','atf.artifact_identity',
            'atf.artifact_scope','atf.build_inputs_changed','atf.step_failed' => 'ATF_BUILD_FAILED',
            'atf.immutable_or_stale','atf.pointer_conflict' => 'ATF_REVISION_CONFLICT',
            default => '',
        };
        if (!$technical) return UI::e($label !== '' ? $label : StudioText::raw('diag_check_details'));
        return UI::e(($label !== '' ? $label.' ('.$code.')' : $code).($canonical !== '' ? ' · '.$canonical : ''));
    }

    public static function snapshot(object $db): array
    {
        require_once dirname(__DIR__).'/Runtime/Panel.php';
        require_once dirname(__DIR__).'/Runtime/Safety.php';
        require_once dirname(__DIR__).'/Build/Compiler.php';
        require_once __DIR__.'/ScriptTrust.php';
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        $schema = defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true;
        $missing = $schema ? StudioSchema::missing($db) : [];
        $queue = QueueReadiness::inspect($db, $missing);
        $operations = new Operations($db);
        $hadFamily = isset($GLOBALS['af_atf_active_family']);
        $started = hrtime(true);
        af_atf_active_visual_family();
        $resolveMicros = (int)((hrtime(true) - $started) / 1000);
        $cacheReads = $hadFamily ? 1 : 0;
        $cacheReads += isset($GLOBALS['af_atf_active_family']) ? 1 : 0;
        af_atf_active_visual_family();
        $checks = ['schema'=>['enabled'=>$schema,'missing'=>$missing],
            'runtime'=>['safeMode'=>\ATF\Runtime\Safety::mode(), 'production'=>\ATF\Runtime\Panel::configured(),
                'publishedAppearance'=>$schema && !$missing ? \ATF\Runtime\Activation::hasPublishedAppearance($db) : null,
                'deploymentOverride'=>\ATF\Runtime\Activation::override(),
                'resolveMicros'=>$resolveMicros, 'memoHits'=>$cacheReads, 'memoReads'=>2],
            'registry'=>['contracts'=>count(\ATF\Components\VisualContract::catalog())],
            'compiler'=>['version'=>\ATF\Build\Compiler::VERSION],
            'preview'=>['allowed'=>StudioV1::allowed('preview'), 'trustedJs'=>StudioV1::enabled('trusted_js_enabled'),
                'trustedCode'=>ScriptTrust::previewStatus(), 'cssParser'=>function_exists('iconv')],
        ];
        $counts = [];
        $recent = [];
        if ($schema && !$missing) {
            foreach (['publications','migrations','build_artifacts'] as $area) {
                $table = TABLE_PREFIX.'af_atf_'.$area;
                $result = $db->write_query("SELECT 1 FROM {$table} LIMIT 1", true);
                $checks[$area] = $result ? (bool)$db->fetch_array($result) : null;
            }
            $counts = $operations->metrics();
            $recent = $operations->recent();
        }
        $acp = Environment::inspect();
        $uploads = $acp['storage']['verified'] && Storage::usesDatabase() ? Storage::configured()->uploadsStatus() : null;
        return ['checks'=>$checks,'acp'=>$acp,'uploads'=>$uploads,'queue'=>$queue,'operations'=>$counts,'recent'=>$recent,
            'budgets'=>array_combine($keys = ['attempts','seconds','bytes','upload','pixels','entries','archive','ratio'],
                array_map([$operations, 'limit'], $keys))];
    }

    private static function overview(array $snapshot, object $mybb): void
    {
        global $lang;
        $t = [StudioText::class, 'label'];
        $checks = $snapshot['checks'];
        $queue = $snapshot['queue'];
        $storage = $snapshot['acp']['storage'];
        $schema = $checks['schema']['enabled'] && !$checks['schema']['missing'];
        $preview = $checks['preview']['allowed'];
        $trusted = $checks['preview']['trustedCode'];
        $tasks = check_admin_permissions(['module'=>'tools', 'action'=>'tasks'], false)
            ? UI::link('index.php?module=tools-tasks', $lang->atf_studio_tasks) : '';
        $repair = static function (string $action, string $label) use ($mybb, $t, $checks): string {
            if (!$checks['schema']['enabled']) return '';
            return '<form method="post" action="'.UI::e(self::url()).'">'
                .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                .'<button name="studio_action" value="studio.'.$action.'">'.$t($label).'</button></form>';
        };
        $recheck = UI::link(self::url(), StudioText::raw('diag_recheck'));
        $snapshotId = $mybb->get_input('snapshot', \MyBB::INPUT_INT);
        $publication = $snapshotId > 0
            ? UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'publication','snapshot'=>$snapshotId]),
                $lang->atf_studio_workspace_manage_publication)
            : UI::link(Admin::url('studio'), $lang->atf_studio_catalog_families);
        $workerActions = (isset($queue['issues']['file']) || isset($queue['issues']['registration']))
            ? $repair('task', 'diag_task_repair') : $tasks;
        $editorReason = !$schema ? $t('diag_studio_schema')
            : $t($preview ? 'diag_editor_independent' : (StudioV1::granted('preview')
                ? 'diag_preview_configuration' : 'diag_preview_permission'));
        $mediaReason = !Environment::mediaAllowed() ? 'diag_media_off' : (!$storage['verified']
            ? 'diag_media_storage' : ($queue['issues'] ? 'diag_media_worker'
                : (!$snapshot['acp']['mediaTypes'] ? 'diag_media_codecs' : 'diag_media_help')));
        $runtime = $checks['runtime'];
        $production = match (true) {
            !$schema => ['diag_blocked', 'diag_studio_schema', false],
            $runtime['safeMode'] !== 'normal' => ['diag_worker_limited', 'diag_production_safe_mode', false],
            $runtime['deploymentOverride'] === false => ['diag_blocked', 'diag_production_configuration', false],
            $runtime['publishedAppearance'] === null => ['diag_not_checked', 'diag_production_read', false],
            !$runtime['publishedAppearance'] => ['diag_awaiting', 'diag_production_first_publication', false],
            !$runtime['production'] => ['diag_awaiting', 'diag_production_activate', false],
            default => ['diag_available', 'diag_production_help', true],
        };
        $migration = UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'migration',
            'snapshot'=>$snapshotId]), StudioText::raw('diag_open_migration'));
        $items = [
            ['editor', $schema && $preview, $editorReason, $t('diag_editor_continues'),
                !$schema && $checks['schema']['enabled'] ? $repair('upgrade', 'diag_update_schema') : $recheck],
            ['storage', $storage['verified'], $storage['verified']
                ? $t($storage['backend'] === 'database' ? 'diag_database_storage' : 'diag_storage_help')
                : self::message($storage['reason'], false), $t('diag_storage_continues'),
                $repair('storage', 'diag_storage_recheck') ?: $recheck],
            ['worker', !$queue['issues'], $queue['issues'] ? self::message(reset($queue['issues']), false)
                : ($queue['warnings'] ? self::message(reset($queue['warnings']), false) : $t('diag_worker_help')),
                $t('diag_worker_continues'), ($queue['issues'] ? ($workerActions ?: $recheck).' ' : '').$migration],
            ['media', $mediaReason === 'diag_media_help', $t($mediaReason), $t('diag_media_continues'),
                match ($mediaReason) {
                    'diag_media_storage' => $repair('storage', 'diag_storage_recheck') ?: $recheck,
                    'diag_media_worker' => $workerActions ?: $recheck,
                    default => $recheck,
                }],
        ];
        $optional = [
            ['trusted_preview', $trusted['available'], $trusted['available'] ? $t('expert_preview_isolated') : $t('diag_trust_unavailable'),
                $t('diag_trusted_continues'), $schema
                    ? UI::link('#atf-studio-trust-status', StudioText::raw('expert_trust')) : $recheck],
            ['production', $production[2], $t($production[1]), $t('diag_production_continues'),
                $schema ? $publication : $recheck],
        ];
        echo '<h2>'.$t('diag_readiness_title').'</h2>';
        foreach ([$items,$optional] as $index=>$cards) {
            if ($index === 1) echo '<h3>'.$t('diag_optional_features').'</h3>';
            echo '<div class="atf-studio-diagnostics-grid">';
            foreach ($cards as [$id,$ready,$hint,$continues,$action]) {
                $limited = $id === 'worker' && $ready && $queue['warnings'];
                $status = match ($id) {
                    'production' => $production[0],
                    'trusted_preview' => $ready ? 'diag_available' : 'diag_trust_not_configured',
                    default => $limited ? 'diag_worker_limited' : ($ready ? 'diag_available' : 'diag_blocked'),
                };
                echo '<section class="af-acp-panel"><h4>'.$t('diag_overview_'.$id).'</h4>'
                    .UI::badge(StudioText::raw($status), $ready && !$limited ? 'success' : 'pending')
                    .'<p>'.$hint.'</p>';
                if (!$ready) echo '<p>'.$continues.'</p>';
                if ($id === 'production') {
                    echo '<ul><li>'.$t('diag_runtime_state').' · '.$t($runtime['production'] ? 'diag_runtime_on' : 'diag_runtime_off').'</li>'
                        .'<li>'.$t($runtime['publishedAppearance'] === null ? 'diag_production_read'
                            : ($runtime['publishedAppearance'] ? 'diag_has_publications' : 'diag_no_publications')).'</li></ul>'
                        .'<details><summary>'.$t('diag_runtime_steps').'</summary><ol>';
                    foreach (['build','check','publish','visibility','activate'] as $step) {
                        echo '<li>'.$t('diag_runtime_step_'.$step).'</li>';
                    }
                    echo '</ol></details>';
                }
                if (!$ready || in_array($id,['worker','production'],true)) echo '<div class="af-acp-actions">'.$action.'</div>';
                echo '</section>';
            }
            echo '</div>';
        }
        echo '<p>'.$t('diag_safety').' · '.$t('diag_safety_'.$runtime['safeMode']).' · '
            .$t('diag_component_count').' '.(int)$checks['registry']['contracts'].'</p>';
        self::storageDestination($storage,$snapshot['uploads'],$mybb);
    }

    private static function storageDestination(array $storage, ?array $uploads, object $mybb): void
    {
        $t = [StudioText::class, 'label'];
        echo '<section class="af-acp-panel"><h3>'.$t('diag_uploads').'</h3>';
        if ($uploads !== null) {
            $state = $uploads['reason'] === '' ? $t('diag_uploads_ready') : self::message($uploads['reason'],false);
            echo '<p>'.$state.'</p>';
            if ($uploads['path'] !== '') {
                echo '<details><summary>'.$t('diag_uploads_location').'</summary><p>'
                    .UI::e($uploads['path']).'</p></details>';
            }
            if ($uploads['target'] !== '') {
                echo '<form method="post" action="'.UI::e(self::url()).'">'
                    .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                    .'<input type="hidden" name="storageTarget" value="'.UI::e($uploads['target']).'">'
                    .'<label><input type="checkbox" name="storageConfirmed" value="1" required> '
                    .$t('diag_uploads_confirm').'</label> '
                    .'<button name="studio_action" value="studio.prepare_uploads">'.$t('diag_uploads_prepare').'</button></form>';
            }
            echo '<p>'.UI::link(Admin::url('studio',['studio_area'=>'library','library_view'=>'files']),
                StudioText::raw('files_title')).'</p>';
            if ($uploads['ready'] && $uploads['writable'] && StudioV1::allowed('delete')) {
                echo '<details><summary>'.$t('diag_uploads_uninstall').'</summary><p>'.$t('diag_uploads_uninstall_help').'</p>'
                    .'<form method="post" action="'.UI::e(self::url()).'">'
                    .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                    .'<label><input type="checkbox" name="removeCopiesConfirmed" value="1" required> '
                    .$t('diag_uploads_remove_confirm').'</label> '
                    .'<button name="studio_action" value="studio.remove_copies">'.$t('diag_uploads_remove').'</button></form></details>';
            }
        }
        $delivery = !$storage['verified'] ? 'diag_delivery_blocked'
            : ($storage['backend'] === 'database' ? 'diag_delivery_controlled' : 'diag_delivery_direct');
        echo '<p>'.$t($delivery).'</p></section>';
    }

    private static function url(string $section = 'readiness'): string
    {
        global $mybb;
        if ($mybb->get_input('atf_tab') === 'studio') {
            return Admin::url('studio', ['studio_area'=>'manage','manage_view'=>$section,
                'snapshot'=>$mybb->get_input('snapshot', \MyBB::INPUT_INT)]);
        }
        return Admin::url('studio_diagnostics');
    }

    private static function scriptTrust(object $db, object $mybb): void
    {
        require_once __DIR__.'/ScriptTrust.php';
        $t = [StudioText::class, 'label'];
        $status = ScriptTrust::previewStatus();
        $groupId = af_find_gid(Operations::SETTINGS_GROUP);
        $draftId = $mybb->get_input('snapshot', \MyBB::INPUT_INT);
        $conditions = $status['conditions'];
        $hasPermission = StudioV1::allowed('preview') && StudioV1::allowed('javascript') && StudioV1::allowed('edit');
        echo '<details id="atf-studio-trust-status"><summary>'.$t('expert_trust').'</summary>';
        if ($status['available']) {
            echo '<p>'.$t('expert_preview_isolated').'</p>';
        } else {
            $unmet = array_keys(array_filter($conditions, static fn(bool $ok): bool => !$ok));
            echo '<p>'.$t('diag_trust_unavailable').'</p><details><summary>'.$t('catalog_technical').'</summary><p>'
                .UI::e(ScriptTrust::PREVIEW_BLOCKED.' · '.implode(', ', $unmet)).'</p></details>';
        }
        echo '<ul><li>'.$t($conditions['storageVerified'] ? 'script_storage_available' : 'script_storage_unavailable').'</li>'
            .'<li>'.$t($hasPermission ? 'script_permission_available' : 'script_permission_required').'</li>'
            .'<li>'.$t($status['available'] && $hasPermission ? 'script_launch_available' : 'script_launch_unavailable').'</li>'
            .'<li>'.$t(StudioV1::enabled('trusted_js_enabled') ? 'script_public_enabled' : 'script_public_disabled').'</li>'
            .'<li>'.$t('diag_safety').' · '.$t('diag_safety_'.\ATF\Runtime\Safety::mode()).'</li></ul>';
        if (!$conditions['ownerPermission']) echo '<p>'.$t('script_owner_disabled').'</p>';
        if ($groupId > 0 && check_admin_permissions(['module'=>'config','action'=>'settings'], false)) {
            echo UI::link('index.php?module=config-settings&action=change&gid='.$groupId,StudioText::raw('script_settings'));
        }
        if (StudioV1::allowed('javascript')) {
            echo ' '.UI::link(Admin::url('studio',$draftId ? ['snapshot'=>$draftId] : []).($draftId ? '#atf-studio-trusted' : ''),
                StudioText::raw('script_open_editor'));
        }
        if (!StudioV1::allowed('security') || !$db->table_exists('af_atf_script_trust')) {
            echo '</details>';
            return;
        }
        $table = TABLE_PREFIX.'af_atf_script_trust';
        $query = $db->write_query("SELECT revision_id,digest,build_hash,module_version,allowed FROM {$table} ORDER BY id DESC LIMIT 100",true);
        $seen = [];
        while ($query && ($entry = $db->fetch_array($query))) {
            $identity = $entry['revision_id'].':'.$entry['digest'].':'.$entry['build_hash'].':'.$entry['module_version'];
            if (isset($seen[$identity])) continue;
            $seen[$identity] = true;
            if (!(int)$entry['allowed']) continue;
            echo '<form method="post" action="'.UI::e(Admin::url('studio_v1')).'">
                <input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
                <input type="hidden" name="revisionId" value="'.(int)$entry['revision_id'].'">
                <input type="hidden" name="digest" value="'.UI::e($entry['digest']).'">
                <input type="hidden" name="moduleVersion" value="'.UI::e($entry['module_version']).'">
                <input type="hidden" name="buildHash" value="'.UI::e($entry['build_hash']).'">
                <code>#'.(int)$entry['revision_id'].' · '.UI::e($entry['digest']).' · '.UI::e($entry['build_hash']).'</code>
                <button name="studio_action" value="script.revoke">'.$t('expert_revoke').'</button></form>';
        }
        echo '</details>';
    }

    private static function describe(array $environment): void
    {
        $t = [StudioText::class, 'label'];
        echo '<p>'.UI::e($environment['php'].' · '.$environment['sapi']).'</p>';
        if (isset($environment['trigger'])) {
            echo '<p>'.$t($environment['trigger'] === 'acp' ? 'diag_task_source_acp' : 'diag_task_source_scheduler').'</p>';
        }
        echo '<ul>';
        foreach (['extensions','codecs'] as $group) {
            foreach ($environment[$group] as $name=>$available) {
                echo '<li>'.UI::e($name).' · '.$t($available ? 'diag_available' : 'diag_missing').'</li>';
            }
        }
        echo '</ul><p>'.($environment['storage']['verified'] ? $t('diag_confirmed') : self::message('atf.storage_disabled')).'</p>';
        if ($environment['storage']['reason'] !== '') {
            echo '<p role="alert">'.self::message($environment['storage']['reason']).'</p>';
        }
        foreach ($environment['storage']['areas'] as $area=>$size) {
            echo '<p>'.$t('diag_'.$area).' · '.$t('diag_free').' '.UI::e((string)($size['freeBytes'] ?? '—'))
                .' / '.UI::e((string)($size['totalBytes'] ?? '—')).'</p>';
        }
        echo '<p>'.UI::e(implode(' · ', array_map(static fn($name, $value) => $name.'='.$value,
            ['memory_limit','max_execution_time','upload_max_filesize','post_max_size'], $environment['limits']))).'</p>';
    }

    /** Technical values are read-only and appear inside the system details. */
    private static function facts(array $facts): void
    {
        echo '<dl class="atf-studio-job-counts">';
        foreach ($facts as $name=>$value) {
            $key = 'diag_'.$name;
            $label = StudioText::raw($key);
            echo '<dt>'.UI::e($label === $key ? (string)$name : $label).'</dt><dd>';
            if (is_array($value) && $value) {
                self::facts($value);
            } else {
                echo is_bool($value) ? StudioText::label($value ? 'diag_available' : 'diag_missing')
                    : UI::e($value === null || $value === [] ? '—' : (string)$value);
            }
            echo '</dd>';
        }
        echo '</dl>';
    }

    public static function render(object $db, object $mybb, string $section = 'all'): void
    {
        global $lang;
        if (!StudioV1::allowed('security')) return;
        $schemaEnabled = defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true;
        $operations = new Operations($db);
        $actor = (int)$mybb->user['uid'];
        $t = [StudioText::class, 'label'];
        if ($schemaEnabled && $mybb->request_method === 'post') {
            $action = $mybb->get_input('studio_action');
            $target = $mybb->get_input('operationId', \MyBB::INPUT_INT);
            if (in_array($action, ['studio.upgrade','studio.storage','studio.prepare_uploads','studio.remove_copies',
                'studio.task','studio.inspect','studio.verify_build','studio.retry','studio.cancel','studio.safety'], true)) {
                $id = bin2hex(random_bytes(12));
                $outcome = 'failed';
                try {
                    if ($mybb->get_input('my_post_key') === '' || !verify_post_check($mybb->get_input('my_post_key'), true)) {
                        $outcome = 'denied';
                        echo '<p role="alert">'.UI::e($lang->access_denied).'</p>';
                    } elseif ($action === 'studio.safety') {
                        require_once dirname(__DIR__).'/Runtime/Safety.php';
                        \ATF\Runtime\Safety::change($mybb->get_input('mode'), $mybb->get_input('expectedMode'), $actor);
                        $outcome = 'saved';
                        echo '<p role="status">'.$t('diag_safety_saved').'</p>';
                    } elseif ($action === 'studio.prepare_uploads') {
                        if ($mybb->get_input('storageConfirmed') !== '1' || !Storage::usesDatabase()) {
                            throw new \DomainException('atf.files_target_changed');
                        }
                        Storage::configured()->prepareUploads($mybb->get_input('storageTarget'));
                        $outcome = 'saved';
                        echo '<p role="status">'.$t('diag_uploads_prepared').'</p>';
                    } elseif ($action === 'studio.remove_copies') {
                        if (!StudioV1::allowed('delete') || $mybb->get_input('removeCopiesConfirmed') !== '1'
                            || !Storage::usesDatabase()) {
                            $outcome = 'denied';
                            echo '<p role="alert">'.UI::e($lang->access_denied).'</p>';
                        } else {
                            require_once dirname(__DIR__).'/Assets/ManagedFiles.php';
                            $removed = (new \ATF\Assets\ManagedFiles($db))->locked(
                                static fn(): array => Storage::configured()->removeManagedCopies()
                            );
                            $outcome = 'saved';
                            echo '<p role="status">'.UI::e(sprintf(StudioText::raw($removed['more']
                                ? 'diag_uploads_remove_more' : 'diag_uploads_removed'), $removed['removed'])).'</p>';
                        }
                    } elseif ($action === 'studio.storage') {
                        \ATF\Infrastructure\Storage::install($db);
                        if (!\ATF\Infrastructure\Storage::inspect()['verified']) {
                            throw new \DomainException(\ATF\Infrastructure\Storage::inspect()['reason']);
                        }
                        if (Storage::usesDatabase()) Storage::configured()->probeUploads();
                        else Storage::probe();
                        $outcome = 'saved';
                        echo '<p role="status">'.$t('diag_storage_checked').'</p>';
                    } elseif ($action === 'studio.task') {
                        \AF_Task_Manager::requireSync('upgrade', 'adaptivethemeframework', true);
                        $outcome = 'saved';
                        echo '<p role="status">'.$t('diag_task_repaired').'</p>';
                    } elseif ($action === 'studio.upgrade') {
                        if (!af_atf_studio_upgrade()) throw new \DomainException('atf.queue_schema');
                        $outcome = 'saved';
                        echo '<p role="status">'.UI::e($lang->atf_studio_upgrade_done).'</p>';
                    } elseif ($action === 'studio.inspect' || $action === 'studio.verify_build') {
                        $request = $mybb->get_input('request');
                        if (!preg_match('/^[a-f0-9]{32}$/D', $request)) throw new \DomainException('atf.invalid_operation');
                        if ($action === 'studio.inspect') {
                            $target = $operations->enqueue('inspect_schema', $actor, $actor, hash('sha256', 'inspect_schema'), $request);
                        } else {
                            if (!StudioV1::allowed('preview')) throw new \DomainException('atf.invalid_operation');
                            $table = TABLE_PREFIX.'af_atf_';
                            $result = $db->write_query("SELECT a.build_hash FROM {$table}build_artifacts a
                                JOIN {$table}operations o ON o.id=a.operation_id AND o.state='done'
                                WHERE a.operation_id={$target}", true);
                            $artifact = $result ? $db->fetch_array($result) : null;
                            if (!$artifact) throw new \DomainException('atf.invalid_artifact');
                            $target = $operations->enqueue('inspect_build', $actor, $target, $artifact['build_hash'], $request);
                        }
                        $outcome = 'saved';
                        echo '<p role="status">'.UI::e($lang->atf_studio_queued).' #'.$target.'</p>';
                    } else {
                        if (!self::canManage($db, $target, $actor)) {
                            $outcome = 'denied';
                            echo '<p role="alert">'.UI::e($lang->access_denied).'</p>';
                        } else {
                            $changed = $action === 'studio.retry' ? $operations->retry($target, $actor)
                                : $operations->cancel($target, $actor);
                            $outcome = $changed ? 'saved' : 'conflict';
                            echo '<p role="status">'.$t($changed ? 'diag_operation_updated' : 'diag_operation_conflict').'</p>';
                        }
                    }
                } catch (\AF_Task_Sync_Failure $error) {
                    echo '<p role="alert">'.self::message('atf.queue_file', false).'</p><details><summary>'.$t('catalog_technical')
                        .'</summary><p>'.UI::e($error->getMessage()).'</p></details>';
                } catch (\DomainException $error) {
                    echo '<p role="alert">'.self::message($error->getMessage(), false).'</p><details><summary>'.$t('catalog_technical')
                        .'</summary><p>'.self::message($error->getMessage()).' '.$id.'</p></details>';
                } catch (\Throwable $error) {
                    error_log('[ATF] '.$id.' '.$error::class);
                    echo '<p role="alert">'.UI::e($lang->atf_studio_load_error).' '.$id.'</p>';
                } finally {
                    Audit::record($db, $actor, $action, $target, 0, $outcome, $id);
                }
            }
        }
        try {
            $snapshot = self::snapshot($db);
        } catch (\Throwable $error) {
            $id = bin2hex(random_bytes(12));
            error_log('[ATF] '.$id.' diagnostics '.$error::class);
            echo '<p role="alert">'.UI::e($lang->atf_studio_load_error).' '.$id.'</p>';
            return;
        }
        $missing = $snapshot['checks']['schema']['missing'];
        $queue = $snapshot['queue'];
        if ($section !== 'audit') {
            self::overview($snapshot, $mybb);
            echo '<details><summary>'.$t('diag_acp').'</summary>';
            self::describe($snapshot['acp']);
            echo '</details><details><summary>'.$t('diag_task').'</summary>';
            if (is_array($queue['environment'])) self::describe($queue['environment']);
            else echo '<p>'.$t('diag_no_task_probe').'</p>';
            echo '</details><details><summary>'.$t('diag_system').'</summary>';
            self::facts($snapshot['checks']);
            echo '<h3>'.$t('diag_budgets').'</h3>';
            self::facts($snapshot['budgets']);
            echo '<dl class="atf-studio-job-counts">';
            foreach (['registered'=>$queue['registered'],'schedule'=>$queue['enabled'],'worker_allowed'=>$queue['allowed'],
                'task_run'=>$queue['last'] > 0,'heartbeat'=>$queue['heartbeat'],
                'jobs_done'=>!empty($snapshot['operations']['done'])] as $fact=>$yes) {
                echo '<dt>'.$t('diag_fact_'.$fact).'</dt><dd>'.$t($yes ? 'diag_available' : 'diag_missing').'</dd>';
            }
            echo '</dl>';
            $date = static fn(int $time): string => $time ? gmdate('Y-m-d H:i:s', $time).' UTC' : '—';
            echo '<p>'.UI::e($queue['issues'] ? $lang->atf_studio_queue_blocked : $lang->atf_studio_queue_ready).'</p>';
            foreach ($queue['issues'] as $issue) echo '<p role="alert">'.self::message($issue, false).'</p>';
            foreach ($queue['warnings'] as $warning) echo '<p>'.self::message($warning, false).'</p>';
            if ($queue['issues'] || $queue['warnings']) {
                echo '<details><summary>'.$t('catalog_technical').'</summary>';
                foreach ($queue['issues'] + $queue['warnings'] as $code) echo '<p>'.self::message($code).'</p>';
                echo '</details>';
            }
            if ($missing) echo '<p>'.UI::e(implode(', ', $missing)).'</p>';
            echo '<dl><dt>'.UI::e($lang->atf_studio_worker_flag).'</dt><dd>'.UI::e($queue['flag']).'</dd>'
                .'<dt>'.UI::e($lang->atf_studio_worker_read).'</dt><dd>'.$date($queue['read']).'</dd>'
                .'<dt>'.UI::e($lang->atf_studio_worker_last).'</dt><dd>'.$date($queue['last']).'</dd>'
                .'<dt>'.UI::e($lang->atf_studio_worker_next).'</dt><dd>'.$date($queue['next']).'</dd></dl>';
            echo '</details>';
            if ($schemaEnabled && !defined('ATF_SAFE_MODE')) {
                $mode = $snapshot['checks']['runtime']['safeMode'];
                echo '<form class="af-acp-actions" method="post" action="'.UI::e(self::url()).'">'
                    .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                    .'<input type="hidden" name="expectedMode" value="'.UI::e($mode).'">'
                    .'<label>'.$t('diag_safety').' <select name="mode">';
                foreach (\ATF\Runtime\Safety::MODES as $choice) {
                    echo '<option value="'.$choice.'"'.($choice === $mode ? ' selected' : '').'>'
                        .$t('diag_safety_'.$choice).'</option>';
                }
                echo '</select></label> <button name="studio_action" value="studio.safety">'.$t('diag_safety_save').'</button></form>';
            }
            echo '<p>'.$t('diag_modules_help').'</p>';
            self::scriptTrust($db,$mybb);
            echo '<div class="af-acp-actions">'.UI::link(self::url(), StudioText::raw('diag_recheck'));
            if (check_admin_permissions(['module'=>'tools', 'action'=>'tasks'], false)) {
                echo UI::link('index.php?module=tools-tasks', $lang->atf_studio_tasks).' ';
                if ($queue['enabled'] && !array_diff_key($queue['issues'], array_flip(['heartbeat','task_flag']))) {
                    echo UI::link('index.php?module=tools-tasks&action=run&tid='.$queue['taskId'].'&my_post_key='
                        .rawurlencode($mybb->post_code), StudioText::raw('diag_run_task')).' ';
                }
            }
            $groupId = af_find_gid(Operations::SETTINGS_GROUP);
            if ($groupId > 0 && check_admin_permissions(['module'=>'config', 'action'=>'settings'], false)) {
                echo UI::link('index.php?module=config-settings&action=change&gid='.$groupId, $lang->atf_studio_limits_link);
            }
            echo '</div>';
            if (!$schemaEnabled) return;
            echo '<form class="af-acp-actions" method="post" action="'.UI::e(self::url()).'">
                <input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
                <input type="hidden" name="request" value="'.bin2hex(random_bytes(16)).'">
                <button name="studio_action" value="studio.upgrade">'.UI::e($lang->atf_studio_upgrade).'</button>
                <button name="studio_action" value="studio.storage">'.$t('diag_storage_recheck').'</button>
                <button name="studio_action" value="studio.task">'.$t('diag_task_repair').'</button> ';
            if (!$queue['issues']) {
                echo '<button name="studio_action" value="studio.inspect">'.UI::e($lang->atf_studio_inspect).'</button>';
            }
            echo '</form>';
            if ($queue['enabled'] && $queue['allowed'] && isset($queue['issues']['heartbeat'])) echo '<p>'.$t('diag_wait_task').'</p>';
        }
        if ($missing || !$schemaEnabled || $section === 'readiness') return;
        require_once MYBB_ADMIN_DIR.'inc/class_table.php';
        try {
            $counts = $snapshot['operations'];
            $rows = $snapshot['recent'];
            if ($counts) {
                echo '<dl class="atf-studio-job-counts">';
                foreach ($counts as $state=>$count) {
                    echo '<dt>'.UI::e(StudioText::state((string)$state)).'</dt><dd>'.(int)$count.'</dd>';
                }
                echo '</dl>';
            }
            $table = new \Table;
            foreach (['job', 'state', 'progress', 'attempts', 'duration', 'elapsed_ms', 'reason', 'control'] as $column) {
                $label = 'atf_studio_column_'.$column;
                $table->construct_header(UI::e($lang->{$label}));
            }
            foreach ($rows as $row) {
                $table->construct_cell(StudioText::job($row['kind']).' #'.(int)$row['id']);
                $table->construct_cell(UI::e(StudioText::state($row['state'])));
                $table->construct_cell((int)$row['progress'].'%');
                foreach (['attempts', 'duration', 'elapsed_ms'] as $column) {
                    $table->construct_cell(UI::e((string)$row[$column]));
                }
                $code = (string)($row['reason'] ?? '');
                $reason = match (true) {
                    (int)$row['expired'] === 1 => $t('diag_operation_expired'),
                    $row['state'] === 'queued' && $queue['issues'] => self::message(reset($queue['issues']), false),
                    $row['state'] === 'queued' && $code === '' => $t('diag_operation_waiting'),
                    $code !== '' => self::message($code, false),
                    default => '—',
                };
                $table->construct_cell($reason.'<details><summary>'.$t('catalog_technical').'</summary>'
                    .($code !== '' ? self::message($code).' · ' : '').UI::e($row['diagnostic_id']).'</details>');
                $control = '';
                if ((int)$row['actor'] === $actor && self::jobPermission($row['kind'])) {
                    $command = match (true) {
                        $row['state'] === 'queued' || (int)$row['expired'] === 1 => 'cancel',
                        !$queue['issues'] && in_array($row['state'], ['failed','cancelled'], true) => 'retry',
                        default => '',
                    };
                    if ($command !== '') {
                        $control = '<form method="post" action="'.UI::e(self::url('audit')).'">'
                            .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                            .'<input type="hidden" name="operationId" value="'.(int)$row['id'].'">'
                            .'<button name="studio_action" value="studio.'.$command.'">'.$t('diag_'.$command).'</button></form>';
                    }
                }
                if (!$queue['issues'] && StudioV1::allowed('preview') && $row['state'] === 'done'
                    && in_array($row['kind'], ['compile_preview','compile_snapshot'], true)) {
                    $control .= '<form method="post" action="'.UI::e(self::url('audit')).'">'
                        .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                        .'<input type="hidden" name="request" value="'.bin2hex(random_bytes(16)).'">'
                        .'<input type="hidden" name="operationId" value="'.(int)$row['id'].'">'
                        .'<button name="studio_action" value="studio.verify_build">'.$t('diag_verify_build').'</button></form>';
                }
                $table->construct_cell($control);
                $table->construct_row();
            }
            echo '<div id="atf-recent-operations">';
            $table->output(UI::e($lang->atf_studio_recent));
            echo '</div>';
            echo '<details><summary>'.$t('diag_audit').'</summary>';
            self::audit($db);
            echo '</details>';
        } catch (\Throwable $error) {
            $id = bin2hex(random_bytes(12));
            error_log('[ATF] '.$id.' queue_metrics');
            echo '<p role="alert">'.UI::e($lang->atf_studio_load_error).' '.$id.'</p>';
        }
    }

    private static function canManage(object $db, int $id, int $actor): bool
    {
        if ($id < 1 || $actor < 1) return false;
        $result = $db->write_query("SELECT kind FROM ".TABLE_PREFIX."af_atf_operations WHERE id={$id} AND actor={$actor}", true);
        return $result && self::jobPermission($db->fetch_array($result)['kind'] ?? '');
    }

    private static function jobPermission(string $kind): bool
    {
        return match ($kind) {
            'inspect_schema' => true,
            'inspect_build' => StudioV1::allowed('preview'),
            'inspect_cleanup' => StudioV1::allowed('assets') && StudioV1::allowed('delete'),
            'studio_backup' => StudioV1::allowed('export'),
            'compile_snapshot', 'compile_preview' => StudioV1::allowed('edit') && StudioV1::allowed('preview'),
            'raster','svg_inspect' => StudioV1::allowed('assets') && StudioV1::mediaEnabled(),
            default => false,
        };
    }

    private static function audit(object $db): void
    {
        $t = [StudioText::class, 'label'];
        $result = $db->write_query("SELECT actor,action,target,revision,outcome,correlation_id,created_at
            FROM ".TABLE_PREFIX."af_atf_audit_log ORDER BY id DESC LIMIT 50", true);
        if (!$result) throw new \RuntimeException('atf.audit_unavailable');
        $table = new \Table;
        foreach (['actor','action','target','revision','outcome','id','time'] as $key) {
            $table->construct_header($t('diag_audit_'.$key));
        }
        while ($row = $db->fetch_array($result)) {
            foreach (['actor','action','target','revision','outcome','correlation_id'] as $key) {
                $table->construct_cell(UI::e((string)$row[$key]));
            }
            $table->construct_cell(gmdate('Y-m-d H:i:s', (int)$row['created_at']).' UTC');
            $table->construct_row();
        }
        $table->output($t('diag_audit'));
    }
}
