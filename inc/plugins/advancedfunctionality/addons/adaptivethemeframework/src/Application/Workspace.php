<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Tokens\Resolver;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class Workspace
{
    private static function luminance(string $color): ?float
    {
        if (strlen($color) !== 7) return null;
        $sum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i=>$factor) {
            $x = hexdec(substr($color, 1 + 2 * $i, 2)) / 255;
            $sum += $factor * ($x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4);
        }
        return $sum;
    }

    private static function label(string $key): string
    {
        global $lang;
        $name = 'atf_studio_workspace_'.$key;
        return (string)$lang->{$name};
    }

    private static function defaults(object $db, array $selected, object $data, string $form, string $hidden): void
    {
        $text = static fn(string $key): string => self::label($key);
        if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            $catalog = new \ATF\Assets\Catalog($db);
            $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix((int)$selected['family_id'], true);
            echo $form.'>'.$hidden.'<fieldset><legend>'.$text('defaults').'</legend>';
            foreach (['palette'=>$text('palette'),'background'=>$text('background'),'header'=>$text('header')] as $role=>$label) {
                echo '<label>'.$label.' <select required name="'.$role.'Revision"><option value="">'.$text('resource').'</option>';
                foreach ($matrix as $revision=>$entry) {
                    if (!$entry['selectable'] || $entry['role'] !== $role) continue;
                    $active = ($data->defaults->$role ?? null) === $revision ? ' selected' : '';
                    echo '<option value="'.$revision.'"'.$active.'>'.UI::e($entry['slug']).' · #'.$revision.'</option>';
                }
                echo '</select></label> ';
            }
            echo $selected['origin'] === 'system'
                ? '<button name="studio_action" value="build.system">'.$text('new_snapshot').'</button>'
                : '<button name="studio_action" value="families.defaults">'.$text('save_set').'</button>';
            echo '</fieldset></form>';
        }
    }

    public static function render(object $db, object $mybb): void
    {
        global $lang;
        Admin::asset('studio-workspace.css');
        Admin::asset('studio-workspace.js');
        echo '<div class="atf-studio-workspace" data-atf-workspace data-atf-tech-label="'.UI::e(self::label('tech')).'"';
        foreach (['network', 'http', 'missing', 'json', 'structure', 'iframe', 'unexpected'] as $kind) {
            echo ' data-atf-error-'.$kind.'="'.UI::e((string)$lang->{'atf_studio_transport_'.$kind}).'"';
        }
        foreach ([403=>'denied', 409=>'conflict', 422=>'input', 503=>'unavailable', 404=>'revision'] as $code=>$key) {
            echo ' data-atf-result-'.$code.'="'.UI::e((string)$lang->{'atf_studio_result_'.$key}).'"';
        }
        echo '>';
        try {
            self::workspace($db, $mybb);
        } finally {
            echo '</div>';
        }
    }

    private static function creation(array $catalogRows, string $form, string $hidden, int $requested): void
    {
        if (!StudioV1::allowed('create')) return;
        $text = static fn(string $key): string => self::label($key);
        echo $form.' data-atf-create-family>'.$hidden.'<ol class="atf-create-steps">';
        echo '<li><fieldset><legend>'.$text('create_step_identity').'</legend>
            <label>'.$text('name').' <input name="name" maxlength="191" required></label>
            <label>'.$text('slug').' <input name="slug" required></label>
            <label>'.$text('workspace_description').' <textarea name="description" maxlength="4096"></textarea></label>
            </fieldset></li>';
        echo '<li><fieldset><legend>'.$text('create_step_source').'</legend>
            <select name="studio_action" aria-label="'.$text('source').'"><option value="families.create">'.$text('atf_base').'</option>';
        if ($catalogRows) {
            echo '<option value="families.clone">'.$text('clone').'</option>';
            echo '<option value="families.inherit">'.$text('inherit').'</option>';
        }
        echo '</select><label>'.$text('source').' <select name="creationSource">';
        foreach ($catalogRows as $entry) {
            echo '<option value="'.(int)$entry['id'].':'.(int)$entry['edit_version'].'"'
                .((int)$entry['id'] === $requested ? ' selected' : '').'>'
                .UI::e($entry['name'].' · #'.$entry['revision_no'].' · '.$entry['state']).'</option>';
        }
        echo '</select></label></fieldset></li>';
        if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            echo '<li><fieldset data-atf-creation-defaults="'.UI::e(Admin::url('studio_v1',
                ['studio_action'=>'families.creation_defaults'])).'"><legend>'.$text('create_step_defaults').'</legend>'
                .'<p>'.$text('create_defaults_help').'</p>'
                .'<label>'.$text('source').' <select name="referenceFamily"><option value="">'.$text('resource').'</option>';
            $shown = [];
            foreach ($catalogRows as $entry) {
                $family = (int)$entry['family_id'];
                if (isset($shown[$family])) continue;
                $shown[$family] = true;
                echo '<option value="'.$family.'">'.UI::e($entry['name']).'</option>';
            }
            echo '</select></label>';
            foreach (['palette','background','header'] as $role) {
                echo '<label>'.$text($role).' <select name="'.$role.'Revision" data-atf-default-role="'.$role.'"
                    disabled><option value="">'.$text('resource').'</option></select></label>';
            }
            echo '<label><input type="checkbox" name="confirmDefaults" value="1" disabled> '
                .$text('confirm_creation_defaults').'</label><output data-atf-default-status aria-live="polite"
                data-error="'.$text('save_failed').'"></output></fieldset></li>';
        }
        echo '<li><fieldset><legend>'.$text('create_step_confirm').'</legend>
            <button>'.$text('draft_create').'</button><output data-atf-create-status aria-live="polite" data-error="'
            .$text('save_failed').'"></output></fieldset></li></ol></form>';
    }

    private static function workspace(object $db, object $mybb): void
    {
        global $lang;
        $text = static fn(string $key): string => self::label($key);
        if (!StudioV1::allowed('view')) return;
        $diagnostics = StudioV1::allowed('security')
            ? ' '.UI::link(Admin::url('studio_diagnostics'), $lang->atf_studio_diagnostics) : '';
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true
            || ($missing = \ATF\Infrastructure\StudioSchema::missing($db))) {
            echo '<p role="alert">'.UI::e($lang->atf_studio_schema_blocked).$diagnostics.'</p>';
            return;
        }
        $queue = \ATF\Infrastructure\QueueReadiness::inspect($db, $missing);
        $p = TABLE_PREFIX;
        $requested = max(0, $mybb->get_input('snapshot', \MyBB::INPUT_INT));
        $rows = $db->write_query("SELECT r.id,r.family_id,r.revision_no,r.edit_version,r.state,f.slug,f.name,f.origin
            FROM {$p}af_atf_family_revisions r JOIN {$p}af_atf_families f ON f.id=r.family_id
            ORDER BY (r.id={$requested}) DESC,(r.state='draft') DESC,r.updated_at DESC,r.id DESC LIMIT 200", true);
        if (!$rows) {
            echo '<p role="alert">'.$text('empty_query_error').$diagnostics.'</p>';
            if (StudioV1::allowed('create')) {
                self::creation([], '<form class="af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1')).'"',
                    '<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">', 0);
            } else {
                echo '<p role="note">'.$text(StudioV1::granted('create') ? 'workspace_mode_families' : 'workspace_mode_permission').'</p>';
            }
            return;
        }
        $catalogRows = [];
        $selected = null;
        while ($row = $db->fetch_array($rows)) {
            $catalogRows[] = $row;
            if ((int)$row['id'] === $requested) $selected = $row;
        }
        $hidden = '<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">';
        foreach (['source'=>'slug','revision'=>'revision_no','expectedVersion'=>'edit_version'] as $key=>$field) {
            $hidden .= '<input type="hidden" name="'.$key.'" value="'.UI::e((string)($selected[$field] ?? '')).'">';
        }
        $form = '<form class="af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1', ['snapshot'=>$requested])).'"';
        $view = null;
        if ($selected && (StudioV1::allowed('preview') || StudioV1::allowed('edit'))) {
            require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
            $view = (new \ATF\Infrastructure\FamilyStore($db))->inspect($selected['slug'],
                (int)$selected['revision_no'], (int)$selected['edit_version']);
        }
        $editable = $selected && $selected['state'] === 'draft' && StudioV1::allowed('edit');
        $matrix = [];
        $assetCatalog = null;
        if ($editable && StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            $assetCatalog = new \ATF\Assets\Catalog($db);
            $matrix = (new \ATF\Assets\Compatibility($assetCatalog))->matrix((int)$selected['family_id'], true);
        }
        $advanced = StudioV1::allowed('edit');
        $expert = StudioV1::allowed('templates') || StudioV1::allowed('css');
        echo '<header class="atf-studio-topbar af-acp-panel"><strong>'.$text('workspace_title').'</strong>';
        if ($selected) echo '<span>'.UI::e($selected['name'].' · '.$selected['state'].' · v'.$selected['edit_version']).'</span>';
        echo '<nav aria-label="'.$text('workspace_mode').'"><button type="button" data-atf-mode="easy" aria-pressed="true">Easy</button>'
            .'<button type="button" data-atf-mode="advanced" aria-pressed="false"'.($advanced ? '' : ' disabled').'>Advanced</button>'
            .'<button type="button" data-atf-mode="expert" aria-pressed="false"'.($expert ? '' : ' disabled').'>Expert</button></nav>';
        if ($editable) {
            echo '<button type="button" data-atf-workspace-command="back">'.$text('undo').'</button>'
                .'<button type="button" data-atf-workspace-command="forward">'.$text('redo').'</button>'
                .'<button type="submit" form="atf-studio-global">'.$text('save').'</button>';
        }
        if ($selected) {
            echo '<a href="#atf-studio-builds" data-atf-area-link>'.$text('build').'</a>'
                .'<a href="#atf-studio-history" data-atf-area-link>'.$text('revisions').'</a>';
        }
        echo '</header>';
        echo '<nav class="atf-studio-nav" aria-label="'.$text('workspace_sections').'"><div class="atf-studio-tree">';
        $areas = [];
        if (StudioV1::allowed('preview')) $areas['atf-studio-playground'] = 'workspace_overview';
        if ($editable) {
            $areas['atf-studio-global'] = 'workspace_global';
            $areas['atf-studio-recipes'] = 'workspace_recipes';
            $areas['atf-studio-components'] = 'workspace_components';
        }
        if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            $areas['atf-studio-resources'] = 'workspace_resources';
        }
        if ($editable) {
            $areas['atf-studio-policies'] = 'workspace_policies';
            $areas['atf-studio-visual-diagnostics'] = 'workspace_visual_diagnostics';
        }
        foreach ($areas as $id=>$label) echo '<a href="#'.$id.'" data-atf-area-link>'.$text($label).'</a>';
        echo '</div><div class="atf-studio-tree"><h3>'.$text('workspace_admin_group').'</h3>';
        $admin = [];
        if ($selected) $admin['atf-studio-builds'] = 'build';
        $admin['atf-studio-packages'] = 'portable_title';
        $admin['atf-studio-backups'] = 'backup';
        $admin['atf-studio-imports'] = 'imports';
        if (StudioV1::allowed('security')) $admin['atf-studio-migration'] = 'migration';
        if ($expert) $admin['atf-studio-expert'] = 'workspace_expert_tools';
        if (StudioV1::allowed('create')) $admin['atf-studio-create'] = 'workspace_new_family';
        foreach ($admin as $id=>$label) echo '<a href="#'.$id.'" data-atf-area-link>'.$text($label).'</a>';
        echo '</div>';
        echo '<div class="af-acp-panel atf-studio-catalog">'
            .'<label>'.$text('workspace_search').' <input type="search" data-atf-family-search></label>'
            .'<label>'.$text('workspace_filter').' <select data-atf-family-filter><option value="">'.$text('workspace_all').'</option>'
            .'<option value="system">'.$text('workspace_system').'</option><option value="custom">'.$text('workspace_custom').'</option>'
            .'<option value="draft">'.$text('workspace_drafts').'</option></select></label><ul>';
        foreach ($catalogRows as $row) {
            echo '<li data-atf-family-row data-origin="'.UI::e($row['origin']).'" data-state="'.UI::e($row['state']).'">';
            if ($row['origin'] === 'system') echo af_atf_family_thumbnail($row['slug']);
            echo UI::link(Admin::url('studio', ['snapshot'=>$row['id']]),
                $row['name'].' · '.$row['revision_no'].' · '.$row['state'], (int)$row['id'] === $requested).'</li>';
        }
        echo '</ul></div></nav>';
        echo '<main class="atf-studio-main">';
        echo '<section id="atf-studio-backups" data-atf-area="backups" tabindex="-1"><h2>'.$text('backup').'</h2>';
        if (!StudioV1::allowed('security')) {
            echo '<p role="alert">'.$text('backups_blocked_security').'</p>';
        } elseif (!$db->table_exists('af_atf_backups')) {
            echo '<p role="alert">'.$text('backups_blocked_table').'</p>';
        } else {
            if (StudioV1::allowed('export')) {
                echo $form.'>'.$hidden.'<button name="studio_action" value="backup.create">'.$text('make_backup').'</button></form>';
            } else {
                echo '<p role="note">'.$text('backups_create_blocked').'</p>';
            }
            $copies = $db->write_query("SELECT b.operation_id,b.digest,b.created_at FROM {$p}af_atf_backups b
                JOIN {$p}af_atf_operations o ON o.id=b.operation_id AND o.state='done' ORDER BY b.operation_id DESC LIMIT 20");
            $copyCount = 0;
            while ($copy = $db->fetch_array($copies)) {
                $copyCount++;
                echo '<p>'.gmdate('Y-m-d H:i',(int)$copy['created_at']).' UTC · '.UI::e($copy['digest']).'</p>';
                if (StudioV1::allowed('import') && StudioV1::allowed('assets')) {
                    echo $form.'>'.$hidden.'<input type="hidden" name="legacyBackup" value="'.(int)$copy['operation_id'].'">
                        <button name="studio_action" value="portable.library_plan">'.$text('portable_library_plan').'</button>
                        <button name="studio_action" value="portable.backup_index">'.$text('portable_index_backup').'</button></form>';
                }
            }
            if (!$copyCount) echo '<p role="note">'.$text('backups_empty').'</p>';
            if (StudioV1::allowed('import') && StudioV1::allowed('assets')) {
                $after = $mybb->get_input('backupIndexAfter', \MyBB::INPUT_INT);
                echo $form.'>'.$hidden.'<input type="hidden" name="backupAfter" value="'.max(0,$after).'">
                    <button name="studio_action" value="portable.backup_index_batch">'.$text('portable_index_batch').'</button></form>';
                echo '<details><summary>'.$text('backups_manual').'</summary>'.$form.'>'.$hidden.'<label>'.$text('portable_backup_operation').'
                    <input type="number" min="1" name="legacyBackup" required></label>
                    <button name="studio_action" value="portable.library_plan">'.$text('portable_library_plan').'</button>
                    <button name="studio_action" value="portable.backup_index">'.$text('portable_index_backup').'</button></form></details>';
            } else {
                echo '<p role="note">'.$text('backups_restore_blocked').'</p>';
            }
            if ($editable && StudioV1::allowed('assets')) {
                echo $form.'>'.$hidden.'<label>'.$text('backup_hash').' <input name="digest" required pattern="[a-f0-9]{64}"></label>
                    <button name="studio_action" value="backup.restore">'.$text('restore').'</button></form>';
            } else {
                echo '<p role="note">'.$text('backups_restore_draft').'</p>';
            }
        }
        echo '</section>';
        if (StudioV1::allowed('security')) {
            echo '<section id="atf-studio-migration" data-atf-area="migration" tabindex="-1"><details open><summary>'.$text('migration').'</summary>';
            echo '<div class="atf-migration-wizard" data-atf-migration="'.UI::e(Admin::url('studio_v1',
                ['studio_action'=>'migration.plan'])).'" data-atf-migration-labels="'.UI::e(json_encode([
                    'savedStyles'=>$text('migration_count_styles'), 'savedFamilies'=>$text('migration_count_families'),
                    'perFamily'=>$text('migration_count_per_family'), 'unreviewed'=>$text('migration_count_unreviewed'),
                    'systemFamilies'=>$text('migration_count_system'), 'activePointers'=>$text('migration_count_pointers'),
                ], JSON_UNESCAPED_UNICODE)).'">';
            echo '<p>'.$text('migration_wizard_help').'</p><ol class="atf-migration-steps">';
            echo '<li><fieldset><legend>'.$text('migration_step_plan').'</legend>
                <button type="button" data-atf-migration-run>'.$text('migration_plan').'</button>
                <output data-atf-migration-status aria-live="polite" data-error="'.$text('migration_plan_failed').'"></output>
                <dl data-atf-migration-overview hidden></dl></fieldset></li>';
            echo '<li data-atf-migration-checks hidden><fieldset><legend>'.$text('migration_step_checks').'</legend>
                <p data-atf-migration-ready role="status" data-blocked="'.$text('migration_blocked')
                    .'" data-ready="'.$text('migration_ready').'"></p>
                <ul data-atf-migration-issues></ul>
                <p data-atf-migration-warnings-label hidden>'.$text('migration_warnings').'</p>
                <ul data-atf-migration-warnings></ul></fieldset></li>';
            echo '<li data-atf-migration-confirm hidden><fieldset><legend>'.$text('migration_step_confirm').'</legend>
                <label><input type="checkbox" data-atf-migration-accept> '.$text('migration_confirm_plan').'</label>
                <details><summary>'.$text('migration_technical').'</summary>
                <p>'.$text('source_hash').' <code data-atf-migration-digest></code></p></details></fieldset></li>';
            echo '<li data-atf-migration-stages hidden><fieldset><legend>'.$text('migration_step_stages').'</legend>
                <p>'.$text('migration_resume_help').'</p>';
            if (!StudioV1::allowed('create') || !StudioV1::allowed('assets')) {
                echo '<p role="alert">'.$text('migration_stages_gated').'</p>';
            }
            foreach ([['migration.snapshot','M1','migration_snapshot','security'],
                ['migration.seed','M2','migration_families','create'],
                ['migration.library','M3','migration_resource','assets'],
                ['migration.preferences','M4','migration_users','security']] as [$action,$step,$label,$gate]) {
                if (!StudioV1::allowed($gate)) continue;
                echo $form.' data-atf-migration-stage data-step="'.$step.'">'.$hidden
                    .'<input type="hidden" name="sourceDigest" value="" data-atf-migration-digest-input>
                    <button name="studio_action" value="'.$action.'" disabled>'.$text($label).'</button>
                    <output data-atf-migration-stage-status aria-live="polite" data-done="'.$text('migration_stage_done')
                    .'" data-partial="'.$text('migration_stage_partial').'" data-awaiting="'.$text('migration_stage_awaiting')
                    .'" data-failed="'.$text('migration_stage_failed').'"></output></form>';
            }
            echo '</fieldset></li>';
            echo '<li data-atf-migration-result hidden><p role="status">'.$text('migration_done_help').'</p></li>';
            echo '</ol></div>';
            echo $form.'>'.$hidden.'<details><summary>'.$text('migration_rollback').'</summary><fieldset>
                <label>'.$text('source_hash').' <input name="sourceDigest" required pattern="[a-f0-9]{64}"></label>
                <label>'.$text('migration_current_hash').' <input name="expectedDigest" required pattern="[a-f0-9]{64}"
                    data-atf-migration-expected></label>
                <label><input type="checkbox" name="confirmRestore" value="1" required> '.$text('migration_confirm_restore').'</label>
                <button name="studio_action" value="migration.rollback">'.$text('migration_rollback').'</button></fieldset></details></form>';
            echo '<details><summary>'.$text('migration_technical').'</summary><p>'.$text('migration_manual_help').'</p>';
            echo $form.'>'.$hidden.'<label>'.$text('source_hash').' <input name="sourceDigest" required pattern="[a-f0-9]{64}"></label>
                <button name="studio_action" value="migration.snapshot">'.$text('migration_snapshot').'</button>';
            if (StudioV1::allowed('create')) echo '<button name="studio_action" value="migration.seed">'.$text('migration_families').'</button>';
            if (StudioV1::allowed('assets')) echo '<button name="studio_action" value="migration.library">'.$text('migration_resource').'</button>';
            echo '<button name="studio_action" value="migration.preferences">'.$text('migration_users').'</button></form>';
            if ($db->table_exists('af_atf_migrations')) {
                echo '<p><strong>'.$text('migration_runs').'</strong></p><table class="atf-migration-log"><thead><tr><th>'
                    .$text('migration_col_digest').'</th><th>'.$text('migration_col_step').'</th><th>'
                    .$text('migration_col_state').'</th><th>'.$text('migration_col_position').'</th></tr></thead><tbody>';
                $runs = $db->write_query("SELECT source_digest,step,state,position_id FROM {$p}af_atf_migrations
                    ORDER BY updated_at DESC LIMIT 20", true);
                while ($runs && ($run = $db->fetch_array($runs))) {
                    echo '<tr><td><code>'.UI::e($run['source_digest']).'</code></td><td>'.UI::e($run['step'])
                        .'</td><td>'.UI::e($run['state']).'</td><td>'.UI::e((string)$run['position_id']).'</td></tr>';
                }
                echo '</tbody></table>';
            }
            if ($db->table_exists('af_atf_migration_events')) {
                echo '<details><summary>'.$text('migration_recent').'</summary><table class="atf-migration-log"><thead><tr><th>'
                    .$text('migration_col_attempt').'</th><th>'.$text('migration_col_step').'</th><th>'
                    .$text('migration_col_state').'</th><th>'.$text('migration_col_diagnostic').'</th><th>'
                    .$text('migration_col_position').'</th><th>'.$text('migration_col_digest').'</th></tr></thead><tbody>';
                $events = $db->write_query("SELECT attempt,step,state,diagnostic,position_id,source_digest
                    FROM {$p}af_atf_migration_events ORDER BY id DESC LIMIT 40", true);
                while ($events && ($event = $db->fetch_array($events))) {
                    echo '<tr><td><code>'.UI::e($event['attempt']).'</code></td><td>'.UI::e($event['step'])
                        .'</td><td>'.UI::e($event['state']).'</td><td>'.UI::e((string)$event['diagnostic'])
                        .'</td><td>'.UI::e((string)$event['position_id']).'</td><td><code>'.UI::e($event['source_digest']).'</code></td></tr>';
                }
                echo '</tbody></table></details>';
            }
            echo '</details></section>';
        }
        if (StudioV1::allowed('create')) {
            echo '<section id="atf-studio-create" data-atf-area="create" tabindex="-1">';
            self::creation($catalogRows, $form, $hidden, $requested);
            echo '</section>';
        }
        if (StudioV1::allowed('preview')) {
            require_once __DIR__.'/Playground.php';
            echo '<section id="atf-studio-playground" class="atf-studio-preview" data-atf-area="playground" tabindex="-1">';
            if ($selected && StudioV1::allowed('edit')) {
                require_once __DIR__.'/RecipeEditor.php';
                $labels = RecipeEditor::labels();
                echo '<div data-atf-workspace-mode="advanced">'
                    .'<button type="button" data-atf-inspect aria-pressed="false">'.UI::e($labels['inspector']).'</button>'
                    .'<output data-atf-inspect-selection aria-live="polite"></output>'
                    .'<label>'.UI::e($labels['parent']).' <select data-atf-inspect-parent></select></label>'
                    .'<label>'.UI::e($labels['children']).' <select data-atf-inspect-children></select></label>'
                    .'<details data-atf-style-conflicts data-saved="'.$text('expert_conflict_saved').'"
                        data-effective="'.$text('expert_conflict_effective').'" data-computed="'.$text('expert_conflict_computed').'"
                        data-base="'.$text('expert_conflict_base').'" data-confirmed="'.$text('expert_conflict_confirmed').'"
                        data-candidate="'.$text('expert_conflict_candidate').'"
                        data-override-confirmed="'.$text('expert_conflict_override_confirmed').'"
                        data-override-potential="'.$text('expert_conflict_override_potential').'"><summary>'.$text('expert_conflict').'</summary>
                        <ul aria-live="polite"></ul></details></div>';
            }
            require_once __DIR__.'/PackagePanel.php';
            $provider = $selected ? PackagePanel::providerPreview($db,$mybb,$selected,$form,$hidden) : null;
            Playground::render($mybb, (int)($selected['id'] ?? 0), $provider ?? $view);
            echo '</section>';
        }
        if ($selected) {
            require_once __DIR__.'/BuildPanel.php';
            echo '<section id="atf-studio-builds" class="atf-studio-builds" data-atf-area="builds" tabindex="-1">'
                .'<h2>'.$text('build').'</h2>';
            if ($editable) {
                echo $form.'>'.$hidden.'<button name="studio_action" value="build.checkpoint">'.$text('portable_checkpoint').'</button></form>';
            }
            if (!StudioV1::allowed('publish')) {
                $missing = [];
                if (!StudioV1::granted('publish')) $missing[] = $text('publication_capability');
                foreach (['ATF_STUDIO_PUBLICATION_ENABLED'=>'publication_flag_publication',
                    'ATF_STORAGE_VERIFIED'=>'publication_flag_storage',
                    'ATF_STUDIO_WORKER_ENABLED'=>'publication_flag_worker'] as $constant=>$key) {
                    if (!defined($constant) || constant($constant) !== true) $missing[] = $text($key);
                }
                echo '<div class="af-acp-panel" role="note"><p>'.$text('publication_blocked').'</p><ul>';
                foreach ($missing as $item) echo '<li>'.UI::e($item).'</li>';
                echo '</ul><p>'.$text('publication_available').'</p><p>'.$text('publication_action').'</p></div>';
            }
            BuildPanel::render($db, $mybb, (int)$selected['family_id'], $form);
            echo '</section>';
            echo '<section id="atf-studio-history" data-atf-area="revisions" tabindex="-1">';
            self::history($db, $mybb, $selected, $form, $hidden, $view['config'] ?? null);
            echo '</section>';
        }
        if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once __DIR__.'/AssetManager.php';
            echo '<section id="atf-studio-resources" data-atf-area="resources" tabindex="-1">';
            AssetManager::render($db, $mybb, (int)($selected['family_id'] ?? 0), $form);
            echo '</section>';
        }
        echo '<section id="atf-studio-packages" data-atf-area="packages" tabindex="-1"><h2>'.$text('portable_title').'</h2>';
        if (!$db->table_exists('af_atf_package_results') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) {
            echo '<p role="alert">'.$text('packages_blocked_catalog').'</p>';
        }
        if ($selected && $selected['origin'] === 'system' && (int)$selected['revision_no'] === 1
            && StudioV1::allowed('security') && StudioV1::allowed('preview')) {
            echo $form.'>'.$hidden.'<button name="studio_action" value="build.system_preview">'
                .$text('migration_system_preview').'</button></form>';
        }
        require_once __DIR__.'/PackagePanel.php';
        PackagePanel::render($db,$mybb,$selected,$form,$hidden);
        if ($selected && StudioV1::allowed('export')) {
            echo $form.'>'.$hidden.'<fieldset><legend>'.$text('export').'</legend>
                <select name="packageType" aria-label="'.$text('package').'"><option value="palette">'.$text('palette').'</option>
                <option value="family">'.$text('family_snapshot').'</option></select>
                <label>'.$text('author').' <input name="author" required></label>
                <label>'.$text('license').' <input name="license" required></label>
                <label>'.$text('version').' <input name="version" value="1.0.0" required></label>
                <button name="studio_action" value="package.palette">'.$text('package_create').'</button></fieldset></form>';
        } else {
            echo '<p role="note">'.$text('packages_export_blocked').'</p>';
        }
        echo '</section>';
        if ($expert) {
            echo '<section id="atf-studio-expert" data-atf-area="expert" data-atf-workspace-mode="expert" tabindex="-1">'
                .'<h2>'.$text('workspace_expert_tools').'</h2>';
            if (!$selected) {
                echo '<p role="status">'.$text('workspace_no_selection').'</p>';
            } else {
                require_once __DIR__.'/Expert.php';
                Expert::render($db, $selected, $form, $hidden, $view);
            }
            echo '</section>';
        }
        echo '<section id="atf-studio-imports" data-atf-area="packages" tabindex="-1"><h2>'.$text('imports').'</h2>';
        if (!StudioV1::allowed('import')) echo '<p role="alert">'.$text('imports_blocked_flag').'</p>';
        if (!StudioV1::allowed('edit')) echo '<p role="alert">'.$text('imports_blocked_edit').'</p>';
        if (StudioV1::allowed('import') && StudioV1::allowed('edit')) {
            $paletteTarget = $selected && $selected['state'] === 'draft';
            if ($db->table_exists('af_atf_family_imports') && $db->table_exists('af_atf_palette_imports')) {
                $imports = $db->write_query("SELECT i.*,f.slug FROM (
                    SELECT family_id,manifest,digest,created_at,1 AS revision_no,0 AS edit_version FROM {$p}af_atf_family_imports
                    UNION ALL
                    SELECT family_id,manifest,digest,created_at,revision_no,edit_version FROM {$p}af_atf_palette_imports
                ) i JOIN {$p}af_atf_families f ON f.id=i.family_id
                ORDER BY i.created_at DESC,i.family_id DESC,i.revision_no DESC,i.edit_version DESC LIMIT 100");
                $importCount = 0;
                $importRows = '';
                while ($item = $db->fetch_array($imports)) {
                    $importCount++;
                    $meta = json_decode($item['manifest'], true, 16, JSON_THROW_ON_ERROR);
                    $importRows .= '<tr><td>'.UI::e($meta['name'].' · '.$meta['version'].' · '.$meta['type'].' · '.$meta['mode']).'</td><td>'
                        .UI::e($meta['author'].' · '.$meta['license']).'</td><td>'.count($meta['dependencies']).'</td><td>'
                        .UI::e($item['slug'].' #'.$item['revision_no']).'</td><td>'.gmdate('Y-m-d H:i', (int)$item['created_at']).' UTC</td>'
                        .'<td><code>'.UI::e($meta['id'].' / '.$item['digest']).'</code></td></tr>';
                }
                if ($importCount) {
                    echo '<details><summary>'.$text('imports_history').'</summary><table class="atf-migration-log"><thead><tr><th>'
                        .$text('imports_col_package').'</th><th>'.$text('imports_col_author').'</th><th>'.$text('imports_col_deps')
                        .'</th><th>'.$text('imports_col_target').'</th><th>'.$text('imports_col_date').'</th><th>'.$text('imports_col_digest')
                        .'</th></tr></thead><tbody>'.$importRows.'</tbody></table></details>';
                } else {
                    echo '<p role="note">'.$text('imports_empty').'</p>';
                }
            }
            echo '<p>'.$text('imports_help').'</p>';
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.$text('package_import').'</legend>
                <label>'.$text('new_slug').' <input name="slug"></label>
                <input name="package" type="file" accept=".atftheme" required>
                <button name="studio_action" value="package.inspect">'.$text('package_inspect').'</button>
                <label>'.$text('package_hash').' <input name="digest" maxlength="64"></label>
                <button name="studio_action" value="package.apply">'.($paletteTarget
                    ? $text('apply_palette_or_copy') : $text('copy_family')).'</button></fieldset></form>';
        }
        echo '</section>';
        echo '</main><aside class="atf-studio-inspector" aria-label="'.$text('workspace_inspector').'">';
        if (!$editable) {
            echo '<p role="note">'.$text(!$selected ? 'workspace_no_selection'
                : (!StudioV1::allowed('edit') ? (StudioV1::granted('edit') ? 'workspace_mode_families' : 'workspace_mode_permission')
                    : 'workspace_readonly_revision')).'</p>';
        } else {
        $data = $view['config'];
        $tokens = $view['tokens'];
        $labels = [];
        foreach (['dirty', 'conflict', 'invalid', 'json', 'saving', 'invalid_draft', 'save_failed',
            'save_first', 'server_value', 'local_value', 'merge', 'reload', 'stopped', 'static_sample', 'playing', 'hover', 'focus', 'saved'] as $key) {
            $labels[$key] = $text($key);
        }
        echo $form.' id="atf-studio-global" data-atf-draft="'.UI::e(json_encode($labels, JSON_THROW_ON_ERROR)).'" data-atf-draft-key="'.(int)$mybb->user['uid'].':'.(int)$selected['id'].'" data-atf-version-label="'.$text('confirmed_version').'">'.$hidden.'<input type="hidden" name="studio_action" value="families.edit">
            <label>'.$text('name').' <input name="name" required maxlength="191" value="'.UI::e($data->name).'"></label>
            <button type="button" data-back>'.$text('undo').'</button> <button type="button" data-forward>'.$text('redo').'</button>
            <button>'.$text('save').'</button> <output aria-live="polite">'.$text('saved').'</output><output data-atf-version></output>
            ';
        $parent = (new Resolver(Resolver::core()))->resolve(array_slice($view['lineage'],0,-1));
        require_once __DIR__.'/ForumPreview.php';
        try { $effective = ForumPreview::tokens($view); }
        catch (\DomainException $error) { $effective = $tokens; }
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        $catalog = \ATF\Components\VisualContract::catalog();
        self::tokenManager($data,$view['tokenDefinitions'],$parent,$tokens,$effective,$catalog);
        echo '</form><section class="af-acp-panel" data-atf-draft-conflict hidden aria-live="polite"></section>';
        echo '<details><summary>'.$text('contrast').'</summary>';
        foreach ([['text','surface'], ['text-muted','surface'], ['accent-contrast','accent']] as [$fg,$bg]) {
            $a = self::luminance($tokens['values']['color.'.$fg]);
            $b = self::luminance($tokens['values']['color.'.$bg]);
            echo '<p>'.$fg.' / '.$bg.' · ';
            if ($a === null || $b === null) echo $text('transparent');
            else {
                $ratio = (max($a,$b) + 0.05) / (min($a,$b) + 0.05);
                echo number_format($ratio, 2).' ∶ 1'.($ratio < 4.5 ? ' · '.$text('low_contrast') : '');
            }
            echo '</p>';
        }
        echo '</details>';
        if (StudioV1::allowed('assets')) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            try { $fontListing = \ATF\Assets\EditorFonts::listing(1); }
            catch (\DomainException $error) { $fontListing = ['items'=>[],'total'=>0]; }
            $fontItems = $fontListing['items'];
            echo '<details><summary>'.$text('fonts').'</summary>'
                .UI::link(Admin::url('studio_fonts'), $text('fonts_coverage'));
            if (!$fontItems) echo '<p>'.$text('fonts_empty').'</p>';
            foreach (['body','heading','decorative','mono','game'] as $role) {
                $font = $view['resolved']->defaults->fonts->$role ?? null;
                echo $form.'>'.$hidden.'<input type="hidden" name="role" value="'.$role.'">
                    <label>'.$text('font_role_'.$role).' <select name="fontId" required>
                    <option value="">'.$text('inherit_value').'</option>';
                $known = false;
                foreach ($fontItems as $item) {
                    $pinned = $font && $item['id'] === $font->id;
                    $known = $known || $pinned;
                    echo '<option value="'.UI::e($item['id']).'"'.($pinned ? ' selected' : '').'>'
                        .UI::e($item['family'].' · '.$item['weight'].' · '.$item['style'].' · '.$item['format']).'</option>';
                }
                if ($font && !$known) echo '<option value="'.UI::e($font->id).'" selected>'.UI::e($font->id).'</option>';
                echo '</select></label>
                    <button name="studio_action" value="fonts.assign">'.$text('font_pin').'</button>
                    <button formnovalidate name="studio_action" value="fonts.reset">'.$text('font_reset').'</button>';
                echo '<details data-atf-workspace-mode="advanced"><summary>'.$text('font_technical').'</summary>'
                    .'<label>ID <input data-font-id-input size="66" required pattern="[a-f0-9]{64}" value="'.UI::e($font->id ?? '').'"></label>';
                if ($font) echo '<p>SHA-256 · '.UI::e($font->sha256).'</p>';
                echo '</details></form>';
            }
            if ($fontListing['total'] > count($fontItems)) {
                echo '<p><button type="button" data-atf-fonts-more data-atf-fonts-page="1" data-atf-fonts-total="'.(int)$fontListing['total'].'"
                    data-atf-fonts-url="'.UI::e(Admin::url('studio_v1', ['studio_action'=>'fonts.list'])).'"
                    data-atf-fonts-error="'.$text('fonts_load_failed').'">'.$text('fonts_more').'</button>
                    <span role="status" data-atf-fonts-status></span></p>';
            }
            echo '</details>';
        }
        self::defaults($db, $selected, $data, $form, $hidden);
        }
        if ($selected && !$editable && $selected['origin'] === 'system'
            && StudioV1::allowed('edit') && StudioV1::allowed('security')) {
            self::defaults($db, $selected, $view['config'], $form, $hidden);
        }
        echo '</aside><div class="atf-studio-main-extra">';
        require_once __DIR__.'/RecipeEditor.php';
        if ($editable) {
        echo '<section id="atf-studio-recipes" data-atf-area="recipes" tabindex="-1" data-atf-recipe-labels="'.UI::e(json_encode(
            RecipeEditor::labels(), JSON_THROW_ON_ERROR)).'">';
        RecipeEditor::render($data, $form, $hidden, $matrix, $assetCatalog, $mybb->get_input('width', \MyBB::INPUT_INT));
        echo '</section><section id="atf-studio-components" data-atf-area="components" data-atf-workspace-mode="advanced" tabindex="-1">';
        require_once dirname(__DIR__).'/Components/Layout.php';
        foreach (\ATF\Components\VisualContract::catalog() as $component=>$entry) {
            $contract = $entry['contract'];
            if ($contract['criticality'] === 'protected') {
                echo '<p>'.UI::e($component).' · '.UI::e((string)$entry['route']).' · '.$text('protected_markup')
                    .($entry['active'] ? '' : ' · '.UI::e($lang->atf_studio_component_inactive)).'</p>';
                continue;
            }
            echo '<details id="atf-component-'.UI::e($component).'" data-atf-inspector-component="'.UI::e($component).'"><summary>'.UI::e($component).' · v'.(int)$contract['version'].'</summary>';
            if (!$entry['active']) {
                echo '<p>'.UI::e($lang->atf_studio_component_inactive).'</p></details>';
                continue;
            }
            echo '<dl class="atf-component-contract">';
            foreach ([
                'component_variants'=>$contract['variants'],
                'component_sizes'=>$contract['sizes'],
                'component_states'=>$contract['states'],
                'component_tokens'=>$contract['tokens'] ?? [],
            ] as $label=>$values) {
                echo '<dt>'.$text($label).'</dt><dd>'.UI::e(implode(', ', $values)).'</dd>';
            }
            echo '<dt>'.$text('component_slots').'</dt><dd><ul>';
            foreach ($contract['slots'] as $name=>$slot) {
                echo '<li>'.UI::e($name).' · '.($slot['required'] ? $text('required') : $text('optional')).' · ≤ '.$slot['max']
                    .(!empty($slot['protected']) ? ' · '.$text('protected_markup') : '').'</li>';
            }
            echo '</ul></dd></dl>';
            require_once __DIR__.'/ComponentEditor.php';
            ComponentEditor::render($component,$contract,$view,$form,$hidden);
            if (!empty((array)($view['resolved']->components->$component->layout ?? []))) {
                echo '<details><summary>'.StudioText::label('visual_legacy').'</summary>';
            foreach (\ATF\Components\Layout::WIDTHS as $width) {
                $rule = $view['resolved']->components->$component->layout->$width ?? null;
                $origin = isset($data->components->$component->layout->$width)
                    ? $text('local_rule') : ($rule ? $text('inherited') : $text('no_rule'));
                echo $form.'>'.$hidden.'<fieldset><legend>'.UI::e($width).' · '.$origin.'</legend>
                    <input type="hidden" name="component" value="'.UI::e($component).'">
                    <input type="hidden" name="width" value="'.UI::e($width).'">';
                foreach (['variant'=>$contract['variants'], 'state'=>$contract['states'],
                    'mode'=>array_merge(['reset'], \ATF\Components\Layout::MODES)] as $key=>$options) {
                    echo '<label>'.$key.' <select name="'.$key.'">';
                    foreach ($options as $value) {
                        echo '<option value="'.UI::e($value).'"'.(($rule->$key ?? null) === $value ? ' selected' : '').'>'
                            .UI::e($value === 'reset' ? $text('reset_rule') : $value).'</option>';
                    }
                    echo '</select></label> ';
                }
                echo '<label>'.$text('gap').' <input type="number" min="0" max="64" name="gap" value="'.(int)($rule->gap ?? 0).'"></label>
                    <label>'.$text('columns').' <input type="number" min="1" max="6" name="columns" value="'.(int)($rule->columns ?? 1).'"></label>
                    <button name="studio_action" value="families.layout">'.$text('apply').'</button></fieldset></form>';
            }
                echo '</details>';
            }
            echo '</details>';
        }
        echo '</section>';
        require_once __DIR__.'/PolicyEditor.php';
        echo '<section id="atf-studio-visual-diagnostics" data-atf-area="visual-diagnostics" data-atf-workspace-mode="advanced" tabindex="-1"><h2>'
            .StudioText::label('policy_diagnostics').'</h2><ul data-atf-visual-diagnostics aria-live="polite"></ul>';
        require_once dirname(__DIR__).'/Components/ComponentCoverage.php';
        self::componentCoverage();
        echo '</section>';
        PolicyEditor::render($view,$matrix,$form,$hidden);
        echo '<section data-atf-area="builds" tabindex="-1">';
        if (empty($queue['issues'])) {
            echo $form.'>'.$hidden.'<p>'.$text('build_hint').'</p>
                <button name="studio_action" value="build.compile">'.$text('build').'</button></form>';
        } else echo '<p>'.UI::e($lang->atf_studio_queue_blocked).$diagnostics.'</p>';
        echo '</section>';
        }
        echo '</div>';
        echo '<footer class="atf-studio-statusbar af-acp-panel">';
        echo '<span>'.($selected ? UI::e($selected['name'].' · '.$selected['state'].' · v'.$selected['revision_no'])
            : $text('workspace_no_selection')).'</span>';
        if ($editable) echo '<output data-atf-status-unsaved aria-live="polite">'.$text('saved').'</output>';
        echo '<span>'.(empty($queue['issues']) ? $text('workspace_build_ready')
            : UI::e($lang->atf_studio_queue_blocked).$diagnostics).'</span>';
        if (!$advanced) echo '<span>'.(StudioV1::granted('edit') ? $text('workspace_mode_families')
            : $text('workspace_mode_permission')).'</span>';
        if (!$expert) echo '<span>'.(StudioV1::granted('templates') || StudioV1::granted('css')
            ? $text('workspace_mode_expert') : $text('workspace_mode_permission')).'</span>';
        echo '</footer>';
    }

    private static function tokenManager(object $data,array $schema,array $parent,array $local,array $effective,array $catalog): void
    {
        $text = static fn(string $key): string => self::label($key);
        $usedBy = [];
        foreach ($catalog as $component=>$entry) {
            foreach ($entry['contract']['tokens'] ?? [] as $token) $usedBy[$token][] = $component;
        }
        echo '<fieldset><legend>'.$text('workspace_global').'</legend><label>'.$text('workspace_search')
            .' <input type="search" data-atf-token-search></label> '
            .'<label data-atf-workspace-mode="advanced">'.$text('workspace_filter').' <select data-atf-token-filter>'
            .'<option value="">'.$text('workspace_all').'</option><option value="local">'.$text('local_value').'</option>'
            .'<option value="referenced">'.$text('dependent_tokens').'</option></select></label>'
            .'<p role="alert" data-atf-token-errors hidden></p>';
        foreach (['foundation','semantic','components','context'] as $level) {
            echo '<details open data-atf-token-group><summary>'.$text('token_'.$level).'</summary>';
            foreach ($schema as $key=>$rule) {
                if ($rule['level'] !== $level) continue;
                $value = in_array($level, ['foundation','semantic'], true)
                    ? ($data->tokens->family->$key ?? $data->tokens->$level->$key ?? null)
                    : ($data->tokens->$level->$key ?? null);
                if ($value instanceof \stdClass && in_array($value->{'$op'} ?? null, ['override','replace'], true)) $value = $value->value;
                $display = Resolver::display($value);
                $options = $rule['approvedIds'] ?? [];
                if ($rule['type'] === 'boolean') $options = ['true','false'];
                $options = array_merge($options,$rule['references'],isset($rule['target']) ? ['disable'] : []);
                $attrs = ' name="tokenValues['.UI::e($key).']" data-token="'.UI::e($key).'" data-token-type="'.UI::e($rule['type']).'"';
                $name = $text('label_'.str_replace(['.','-'],'_',$key)) ?: $key;
                echo '<div class="atf-token-row" id="atf-token-'.UI::e($key).'" data-token-row="'.UI::e($key)
                    .'" data-atf-token-field="'.UI::e($key).'" data-atf-token-type="'.UI::e($rule['type']).'"><div>'
                    .'<label><span class="atf-token-name">'.$name.'</span> <small data-atf-workspace-mode="advanced">'
                    .UI::e($key).' · '.UI::e($rule['type']).'</small> ';
                if (isset($rule['approvedIds']) || $rule['type'] === 'boolean') {
                    echo '<select'.$attrs.'><option value="">'.$text('inherit_value').'</option>';
                    foreach ($options as $option) echo '<option'.($option === $display ? ' selected' : '').'>'.UI::e($option).'</option>';
                    echo '</select>';
                } else {
                    $raw = in_array($rule['type'],['color','dimension','number'],true) ? ' data-atf-workspace-mode="advanced"' : '';
                    echo '<input'.$attrs.$raw.' value="'.UI::e($display).'" placeholder="'.$text('inherit_value').'">';
                }
                echo '</label>';
                if ($rule['type'] === 'color') {
                    $swatch = preg_match('/^#[a-f0-9]{6}/i',$display,$match) ? $match[0] : '#000000';
                    echo ' <input type="color" class="atf-token-swatch" data-token-literal aria-label="'.UI::e($name)
                        .'" value="'.$swatch.'">';
                } elseif (in_array($rule['type'],['dimension','number'],true)) {
                    $unit = $rule['units'][0] ?? '';
                    $step = $unit === 'px' ? '1' : '0.05';
                    $numeric = preg_match('/^([0-9]+(?:\.[0-9]+)?)/',$display,$match) ? $match[1] : '';
                    echo ' <input type="range" class="atf-token-slider" data-token-literal data-unit="'.UI::e($unit)
                        .'" aria-label="'.UI::e($name).'" step="'.$step.'" min="'.$rule['min'].'" max="'.$rule['max']
                        .'" value="'.UI::e($numeric !== '' ? $numeric : (string)$rule['min']).'">'
                        .' <input type="number" class="atf-token-number" data-token-literal data-unit="'.UI::e($unit)
                        .'" aria-label="'.UI::e($name).'" step="any" min="'.$rule['min'].'" max="'.$rule['max']
                        .'" value="'.UI::e($numeric).'" placeholder="'.UI::e($unit).'">'
                        .($unit !== '' ? ' <span class="atf-token-unit">'.UI::e($unit).'</span>' : '');
                }
                echo ' <button type="button" data-reset>'.$text('reset').'</button>';
                if (!isset($rule['approvedIds']) && $options) {
                    echo ' <label data-atf-workspace-mode="advanced">'.$text('allowed_refs').' <select data-token-reference><option value="">—</option>';
                    foreach ($options as $option) echo '<option>'.UI::e($option).'</option>';
                    echo '</select></label>';
                }
                echo '<p class="atf-token-override" data-atf-token-override hidden></p>'
                    .'<dl class="atf-token-inherit"><dt>'.$text('token_effective').'</dt><dd data-effective>'
                    .UI::e(Resolver::display($effective['values'][$key])).'</dd><dt>'.$text('source').'</dt><dd data-origin>'
                    .UI::e(Resolver::source($effective['provenance'][$key])).'</dd></dl></div><dl data-atf-workspace-mode="advanced">';
                foreach ([
                    'token_base'=>Resolver::display($rule['default']),
                    'token_parent'=>Resolver::display($parent['values'][$key]).' · '.Resolver::source($parent['provenance'][$key]),
                    'token_family'=>Resolver::display($local['values'][$key]),
                    'dependent_tokens'=>implode(', ',$effective['dependents'][$key] ?? []),
                    'token_usage'=>implode(', ',array_merge($usedBy[$key] ?? [],array_filter([$rule['target'] ?? null,$rule['css'] ?? null]))),
                ] as $label=>$detail) {
                    $output = ['dependent_tokens'=>'dependents','token_family'=>'family'][$label] ?? '';
                    echo '<dt>'.$text($label).'</dt><dd'.($output !== '' ? ' data-'.$output : '').'>'.UI::e($detail).'</dd>';
                }
                echo '</dl></div>';
            }
            echo '</details>';
        }
        echo '</fieldset>';
    }

    private static function history(object $db, object $request, array $selected, string $form, string $hidden, ?object $config): void
    {
        $text = static fn(string $key): string => self::label($key);
        $p = TABLE_PREFIX;
        $family = (int)$selected['family_id'];
        $current = (int)$selected['id'];
        $compare = $request->get_input('compare', \MyBB::INPUT_INT);
        $rows = $db->write_query("SELECT id,revision_no,state,config_json FROM {$p}af_atf_family_revisions
            WHERE family_id={$family} AND state<>'draft' ORDER BY (id={$compare}) DESC,revision_no DESC LIMIT 50", true);
        echo '<h2>'.$text('revisions').'</h2>';
        if (!$rows || $db->num_rows($rows) === 0) {
            echo '<p role="note">'.$text('revisions_empty').'</p>';
            return;
        }
        echo '<details'.($compare ? ' open' : '').'><summary>'.$text('revisions').'</summary>';
        while ($row = $db->fetch_array($rows)) {
            $id = (int)$row['id'];
            echo '<p>'.UI::link(Admin::url('studio', ['snapshot'=>$current,'compare'=>$id]),
                '#'.$row['revision_no'].' · '.$row['state']).'</p>';
            if ($id !== $compare || $config === null) continue;
            $before = json_decode($row['config_json'], false, 64, JSON_THROW_ON_ERROR);
            $keys = ['name','tokens','defaults','materials','frames','components','animations'];
            echo '<ul>';
            foreach ($keys as $key) {
                if (($before->$key ?? null) == ($config->$key ?? null)) continue;
                echo '<li><details><summary>'.UI::e($key).'</summary><pre>'.UI::e(json_encode(
                    [$before->$key ?? null,$config->$key ?? null], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
                    .'</pre></details></li>';
            }
            echo '</ul>';
            if ($selected['state'] === 'draft' && StudioV1::allowed('edit') && StudioV1::allowed('assets')) {
                echo $form.'>'.$hidden.'<input type="hidden" name="restoreRevision" value="'.(int)$row['revision_no'].'">'
                    .'<button name="studio_action" value="families.restore">'.$text('workspace_restore').'</button></form>';
            }
        }
        echo '</details>';
        if (!($selected['state'] === 'draft' && StudioV1::allowed('edit') && StudioV1::allowed('assets'))) {
            echo '<p role="note">'.$text('revisions_restore_blocked').'</p>';
        }
    }

    private static function componentCoverage(): void
    {
        $coverage = \ATF\Components\ComponentCoverage::records();
        echo '<h3>'.StudioText::label('coverage_title').'</h3><p>'.StudioText::label('coverage_intro').'</p>'
            .'<p>'.StudioText::label('coverage_denominator').': '.$coverage['denominator'].'</p>';
        echo '<div style="overflow-x:auto"><table><thead><tr>';
        foreach (['surface','owner','version','route','source','mode','status','reason','acceptance'] as $column) {
            echo '<th>'.StudioText::label('coverage_'.$column).'</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ([$coverage['adapters'], $coverage['exclusions']] as $group) {
            foreach ($group as $row) {
                $status = StudioText::label('coverage_status_'.strtolower($row['status']));
                if (!$row['active']) $status .= ' · '.StudioText::label('coverage_inactive');
                echo '<tr><td>'.UI::e($row['surface']).'</td><td>'.UI::e($row['owner']).'</td>'
                    .'<td>'.(int)$row['version'].'</td><td>'.UI::e($row['route']).'</td>'
                    .'<td>'.UI::e($row['source'] ?? '—').'</td><td>'.UI::e($row['mode']).'</td><td>'.$status.'</td>'
                    .'<td>'.StudioText::label($row['reason']).'</td><td>'.StudioText::label('coverage_acceptance_pending').'</td></tr>';
            }
        }
        echo '</tbody></table></div><p>'.StudioText::label('coverage_visual_api_note').'</p>';
    }
}
