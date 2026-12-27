<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Tokens\Resolver;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class Workspace
{
    private static function luminance(mixed $color): ?float
    {
        if (!is_string($color) || !preg_match('/^#[a-f0-9]{6}$/iD', $color)) return null;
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
        return (string)($lang->{$name} ?? $lang->{'atf_studio_panel_'.$key} ?? '');
    }

    private static function defaults(object $db, array $selected, object $data, string $form, string $hidden, array $matrix): void
    {
        $text = static fn(string $key): string => self::label($key);
        if (!StudioV1::allowed('assets') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) return;
        require_once __DIR__.'/AssetManager.php';
        $family = (int)$selected['family_id'];
        $snapshot = (int)$selected['id'];
        $links = ['studio_area'=>'library','snapshot'=>$snapshot,'reviewFamily'=>$family];
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($GLOBALS['mybb']->post_code).'">';
        uasort($matrix, [\ATF\Assets\Compatibility::class,'compareChoices']);
        echo '<section id="atf-family-assignments" data-atf-area="assignments" tabindex="-1"><span id="atf-studio-presets"></span><h2>'.StudioText::label('choice_assignments').'</h2><p>'.StudioText::label('choice_publish_help').'</p>';
        echo $form.' data-atf-defaults>'.$hidden.'<input type="hidden" name="replaceDefaults" value="1"><fieldset><legend>'.$text('defaults').'</legend>';
        foreach (\ATF\Assets\Compatibility::ROLES as $role) {
            $current = $data->defaults->$role ?? 0;
            echo '<label>'.$text($role).' <select name="'.$role.'Revision"><option value="0">'.StudioText::label('choice_base').'</option>';
            if ($current && empty($matrix[$current]['selectable'])) {
                echo '<option selected value="'.$current.'">'.StudioText::label('choice_unavailable').'</option>';
            }
            foreach ($matrix as $revision=>$entry) {
                if (!$entry['selectable'] || $entry['role'] !== $role) continue;
                echo '<option value="'.$revision.'"'.($current === $revision ? ' selected' : '').'>'.UI::e($entry['name']).'</option>';
            }
            echo '</select></label> '.AssetManager::pickerLink($snapshot,$role,$role.'Revision').' ';
        }
        echo '<button name="studio_action" value="families.defaults">'.$text('save_set').'</button></fieldset></form>';
        foreach (\ATF\Assets\Compatibility::ROLES as $role) {
            echo '<h3>'.$text($role).'</h3><span data-atf-workspace-mode="advanced">'.UI::link(Admin::url('studio',$links+[
                'library_view'=>'compatibility','resourceType'=>$role]),StudioText::raw('choice_add')).'</span>';
            echo '<div class="atf-library-results">';
            foreach ($matrix as $revision=>$entry) {
                if ($entry['role'] !== $role || !$entry['technical'] || $entry['artistic'] !== 'compatible') continue;
                echo '<div class="af-acp-panel"><strong>'.UI::e($entry['name']).'</strong>';
                if ($role === 'palette' && af_atf_preset_hex($entry['accent'] ?? '')) {
                    echo ' <span class="atf-asset-swatch" style="background:'.UI::e($entry['accent']).'"></span>';
                } elseif ($role === 'background') {
                    try { $thumbnail = AssetManager::thumbnail($db,$revision); } catch (\Throwable) { $thumbnail = null; }
                    if ($thumbnail) echo '<img width="112" height="65" loading="lazy" alt="" src="'.UI::e($thumbnail).'">';
                }
                if (($data->defaults->$role ?? null) === $revision) echo ' <span>'.StudioText::label('choice_default').'</span>';
                if ($entry['selectable']) {
                    echo ' <button type="button" data-atf-pick-default="'.$role.'" data-atf-default-revision="'.$revision.'">'
                        .$text('workspace_choose_variant').'</button>';
                }
                echo ' <div data-atf-workspace-mode="advanced">'.UI::link(Admin::url('studio',$links+['resource'=>$entry['resourceId'],'inspectRevision'=>$revision]),StudioText::raw('choice_edit_resource'))
                    .'<form method="post" action="'.UI::e(Admin::url('studio_v1',['studio_area'=>'families','snapshot'=>$snapshot])).'">'.$token
                    .'<input type="hidden" name="familyId" value="'.$family.'"><input type="hidden" name="revisionId" value="'.$revision.'">'
                    .'<input type="hidden" name="expectedVersion" value="'.$entry['editVersion'].'">'
                    .AssetManager::choiceFields($entry['enabled'],$entry['choiceOrder'])
                    .'<button name="studio_action" value="compatibility.choice">'.$text('save').'</button></form></div></div>';
            }
            echo '</div>';
        }
        echo '</section>';
    }

    public static function render(object $db, object $mybb): void
    {
        global $lang;
        Admin::asset('studio-workspace.css');
        Admin::asset('studio-workspace.js');
        echo '<div class="atf-studio-hub" data-atf-workspace data-atf-tech-label="'.UI::e(self::label('tech')).'"';
        foreach (['network', 'http', 'missing', 'json', 'structure', 'iframe', 'unexpected'] as $kind) {
            echo ' data-atf-error-'.$kind.'="'.UI::e((string)$lang->{'atf_studio_transport_'.$kind}).'"';
        }
        foreach ([403=>'denied', 409=>'conflict', 422=>'input', 503=>'unavailable', 404=>'revision'] as $code=>$key) {
            echo ' data-atf-result-'.$code.'="'.UI::e((string)$lang->{'atf_studio_result_'.$key}).'"';
        }
        echo '>';
        $feedback = Admin::feedback();
        if (!empty($feedback['retry'])) {
            echo '<div hidden data-atf-retry="'.UI::e(json_encode(
                ['action'=>$feedback['action'],'fields'=>$feedback['retry'],'reason'=>$feedback['reason']],
                JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)).'"></div>';
        }
        try {
            self::workspace($db, $mybb);
        } finally {
            echo '</div>';
        }
    }

    /** A partial editor must not leave half-written forms in the shared shell. */
    private static function editorPanel(string $stage,callable $render,array $facts = []): bool
    {
        require_once __DIR__.'/Diagnostics.php';
        ob_start();
        try {
            $render();
            echo ob_get_clean();
            return true;
        } catch (\Throwable $error) {
            ob_end_clean();
            Diagnostics::workspaceAlert(Diagnostics::workspaceFault($stage,$error,$facts));
            return false;
        }
    }

    private static function workspace(object $db, object $mybb): void
    {
        global $lang;
        if (!StudioV1::allowed('view')) return;
        require_once __DIR__.'/FamilyCatalog.php';
        require_once __DIR__.'/StudioText.php';
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';

        $text = static fn(string $key): string => self::label($key);
        $diagnostics = StudioV1::allowed('security')
            ? ' '.UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'readiness']), $lang->atf_studio_diagnostics) : '';
        $schemaEnabled = defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true;
        $missing = $schemaEnabled ? \ATF\Infrastructure\StudioSchema::missing($db) : [];
        $schemaReady = $schemaEnabled && !$missing;
        $queue = \ATF\Infrastructure\QueueReadiness::inspect($db, $missing);
        $storage = \ATF\Infrastructure\Storage::inspect();
        if ($schemaEnabled && StudioV1::allowed('security') && ($missing
            || ($storage['backend'] === 'database' && in_array($storage['reason'],
                ['atf.storage_database_schema','atf.storage_database_probe'], true))
            || array_intersect_key($queue['issues'], ['file'=>true,'registration'=>true]))) {
            echo '<form method="post" action="'.UI::e(Admin::url('studio_v1')).'" data-atf-setup="'
                .UI::e((string)$mybb->user['uid'].':'.AF_ADAPTIVETHEMEFRAMEWORK_VERSION).'">'
                .'<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                .'<button name="studio_action" value="studio.initialize">'.UI::e($lang->atf_studio_upgrade).'</button> '
                .'<output data-atf-setup-status data-working="'.UI::e($lang->atf_studio_setup_working)
                .'" data-error="'.StudioText::label('setup_unavailable').'" aria-live="polite"></output></form>';
        }
        $requested = max(0, $mybb->get_input('snapshot', \MyBB::INPUT_INT));
        $area = $mybb->get_input('studio_area');
        // Old result, audit and resource URLs still open the relevant section.
        if (!in_array($area, ['families','library','manage'], true)) {
            $area = 'families';
            foreach (['result','compare','packageJob','packageBefore','backupIndexAfter'] as $key) {
                if ($mybb->get_input($key, \MyBB::INPUT_INT) > 0) $area = 'manage';
            }
            foreach (['resource','collectionId','inspectRevision','impact','resourceBefore','historyBefore'] as $key) {
                if ($mybb->get_input($key, \MyBB::INPUT_INT) > 0) $area = 'library';
            }
            if ($mybb->get_input('editSvg', \MyBB::INPUT_INT) > 0) $area = 'families';
        }
        $selected = $schemaReady && $requested ? (FamilyCatalog::rows($db, $requested)[$requested] ?? null) : null;
        $context = $selected ? ['snapshot'=>$requested] : [];
        echo '<nav class="atf-studio-destinations af-acp-panel" aria-label="'.UI::e($lang->atf_studio_title).'">';
        foreach (['families'=>'platform','library'=>'filesystem','manage'=>'process'] as $destination=>$icon) {
            $url = $destination === 'families' ? Admin::url('studio')
                : Admin::url('studio', ['studio_area'=>$destination] + $context);
            echo '<a href="'.UI::e($url).'"'.($area === $destination ? ' aria-current="page"' : '').'>'
                .UI::icon($icon).'<div><strong>'.UI::e((string)$lang->{'atf_studio_catalog_'.$destination}).'</strong>'
                .'<span>'.UI::e((string)$lang->{'atf_studio_catalog_'.$destination.'_hint'}).'</span></div></a>';
        }
        echo '</nav>';
        if ($area === 'families' && !$selected) {
            Admin::asset('family-cards.css');
            if ($requested && $schemaReady) echo '<p role="status">'.UI::e($lang->atf_studio_catalog_revision_unavailable).'</p>';
            FamilyCatalog::render($db, $mybb, $schemaReady);
            return;
        }
        $libraryView = $mybb->get_input('library_view');
        if ($area === 'library' && StudioV1::allowed('assets')) {
            require_once __DIR__.'/AssetManager.php';
            if ($selected) echo '<p>'.UI::link(Admin::url('studio', $context), $lang->atf_studio_catalog_back_to_family).' '
                .UI::e($selected['name']).'</p>';
            echo '<nav class="af-acp-actions atf-library-categories" aria-label="'.UI::e($lang->atf_studio_catalog_library).'">';
            $activeGroup = $mybb->get_input('resource_group');
            $providerGroup = ['presets'=>'palettes','backgrounds'=>'backgrounds','fonts'=>'fonts'][$libraryView] ?? '';
            $activeGroup = $providerGroup ?: ($activeGroup === 'svg' ? 'frames' : $activeGroup);
            if ($libraryView === 'svg_studio') $activeGroup = 'frames';
            $base = ['studio_area'=>'library'] + $context;
            $pick = $mybb->get_input('pickType');
            if ($pick !== '') $base['pickType'] = $pick;
            echo UI::tab(Admin::url('studio', $base), StudioText::raw('asset_all'), 'overview',
                !in_array($libraryView, ['files','svg_studio'], true) && !isset(AssetManager::GROUPS[$activeGroup]));
            if ($pick === '') foreach (AssetManager::GROUPS as $id=>[$label,$icon]) {
                echo UI::tab(Admin::url('studio', $base + ['resource_group'=>$id]), StudioText::raw($label), $icon,
                    $activeGroup === $id);
            }
            if ($pick === '') echo UI::tab(Admin::url('studio', $base+['library_view'=>'files']), StudioText::raw('files_title'),
                'filesystem', $libraryView === 'files');
            echo '</nav>';
            if (in_array($libraryView, ['presets','backgrounds','fonts'], true)) {
                Admin::renderLibraryProvider($libraryView);
                return;
            }
        }
        if (!$schemaReady && $area !== 'manage') {
            echo '<p role="alert">'.UI::e($lang->atf_studio_schema_blocked).$diagnostics.'</p>';
            return;
        }
        $hidden = '<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">';
        foreach (['source'=>'slug','revision'=>'revision_no','expectedVersion'=>'edit_version'] as $key=>$field) {
            $hidden .= '<input type="hidden" name="'.$key.'" value="'.UI::e((string)($selected[$field] ?? '')).'">';
        }
        $manageView = $area === 'manage' ? $mybb->get_input('manage_view') : '';
        if ($area === 'manage' && $manageView === '') {
            $manageView = match (true) {
                $mybb->get_input('result', \MyBB::INPUT_INT) > 0 => 'builds',
                $mybb->get_input('compare', \MyBB::INPUT_INT) > 0 => 'history',
                $mybb->get_input('packageJob', \MyBB::INPUT_INT) > 0 || $mybb->get_input('packageBefore', \MyBB::INPUT_INT) > 0 => 'packages',
                $mybb->get_input('backupIndexAfter', \MyBB::INPUT_INT) > 0 => 'backups',
                default=>'readiness',
            };
        }
        $destination = ['studio_area'=>$area] + $context;
        if ($manageView !== '') $destination['manage_view'] = $manageView;
        $form = '<form class="af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1', $destination)).'"';
        if ($area === 'manage' && $selected) {
            echo '<p>'.UI::link(Admin::url('studio', $context), $lang->atf_studio_catalog_back_to_family).' '
                .UI::e($selected['name']).'</p>';
        }
        if ($area === 'library') {
            echo '<section id="atf-studio-resources" class="atf-studio-screen">';
            if (!in_array($libraryView, ['files','svg_studio'], true)) echo '<h2>'.UI::e($lang->atf_studio_catalog_library).'</h2>';
            if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
                require_once __DIR__.'/AssetManager.php';
                if ($libraryView === 'svg_studio') {
                    require_once __DIR__.'/SvgStudio.php';
                    SvgStudio::render($db,$mybb,$context);
                } elseif ($libraryView === 'files') {
                    require_once __DIR__.'/FileManager.php';
                    FileManager::render($db,$mybb,$context);
                } else {
                    AssetManager::render($db, $mybb, (int)($selected['family_id'] ?? 0));
                }
            } else {
                echo '<p role="note">'.UI::e(StudioV1::allowed('assets')
                    ? $lang->atf_studio_catalog_library_unavailable : $lang->atf_studio_workspace_mode_permission).'</p>';
            }
            echo '</section>';
            return;
        }
        $editor = $area === 'families';
        $editable = $selected && $selected['state'] === 'draft' && $selected['family_status'] !== 'archived'
            && StudioV1::allowed('edit') && ($selected['origin'] === 'custom' || StudioV1::allowed('security'));
        $view = null;
        if ($selected && ($editor || $mybb->get_input('compare', \MyBB::INPUT_INT) > 0)
            && (StudioV1::allowed('preview') || StudioV1::allowed('edit'))) {
            require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
            try {
                $view = (new \ATF\Infrastructure\FamilyStore($db))->inspect($selected['slug'],
                    (int)$selected['revision_no'], (int)$selected['edit_version']);
            } catch (\Throwable $error) {
                require_once __DIR__.'/Diagnostics.php';
                Diagnostics::workspaceAlert(Diagnostics::workspaceFault('snapshot',$error,['snapshot'=>$requested]));
                echo '<p>'.UI::link(Admin::url('studio',$context),StudioText::raw('workspace_reload_draft')).' '
                    .UI::link(Admin::url('studio',$context+['studio_area'=>'manage','manage_view'=>'history']),
                        StudioText::raw('workspace_open_history')).'</p>';
                if ($editor) return;
                $editable = false;
            }
        }
        if (!$editor) {
            self::management($db, $mybb, $selected, $view, $editable, $form, $hidden, $queue, $manageView, $schemaReady);
            return;
        }
        echo '<div class="atf-studio-workspace" data-atf-start-area="playground">';
        try {
            self::editor($db, $mybb, $selected, $view, $editable, $form, $hidden, $queue, $diagnostics);
        } finally {
            echo '</div>';
        }
    }

    private static function editor(object $db, object $mybb, array $selected, ?array $view, bool $editable,
        string $form, string $hidden, array $queue, string $diagnostics): void
    {
        global $lang;
        $text = static fn(string $key): string => self::label($key);
        $matrix = [];
        $assetCatalog = null;
        if ($editable && StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            try {
                $catalogForAssets = new \ATF\Assets\Catalog($db);
                $matrix = (new \ATF\Assets\Compatibility($catalogForAssets))->matrix((int)$selected['family_id'], true);
                $assetCatalog = $catalogForAssets;
            } catch (\Throwable $error) {
                require_once __DIR__.'/Diagnostics.php';
                Diagnostics::workspaceAlert(Diagnostics::workspaceFault('assets',$error,['snapshot'=>(int)$selected['id']]));
            }
        }
        $advanced = (bool)$editable;
        $expert = StudioV1::allowed('templates') || StudioV1::allowed('css');
        $trusted = StudioV1::granted('javascript');
        echo '<header class="atf-studio-topbar af-acp-panel"><div class="atf-studio-toolbar atf-studio-context">'
            .UI::link(Admin::url('studio'), $lang->atf_studio_catalog_families);
        $state = 'atf_studio_catalog_'.$selected['state'];
        echo '<div class="atf-studio-identity"><h2>'.UI::e($selected['name']).'</h2>'
            .UI::badge($lang->{$state} ?? $text('revisions')).' <span>#'.(int)$selected['revision_no'].'</span></div></div>';
        echo '<div class="atf-studio-toolbar"><nav aria-label="'.$text('workspace_mode').'"><button type="button" data-atf-mode="easy" aria-pressed="true">'.$text('mode_easy').'</button>'
            .'<button type="button" data-atf-mode="advanced" aria-pressed="false"'.($advanced ? '' : ' disabled aria-describedby="atf-advanced-reason"').'>'.$text('mode_advanced').'</button>'
            .'<button type="button" data-atf-mode="expert" aria-pressed="false"'.($expert ? '' : ' disabled aria-describedby="atf-expert-reason"').'>'.$text('mode_expert_label').'</button></nav>';
        if ($editable) {
            echo '<button type="button" data-back disabled>'.$text('undo').'</button>'
                .'<button type="button" data-forward disabled>'.$text('redo').'</button>'
                .'<button type="submit" form="atf-studio-global" class="af-acp-primary" data-atf-save>'.$text('save').'</button>'
                .'<output form="atf-studio-global" data-atf-save-status aria-live="polite">'.$text('saved').'</output>';
        }
        $management = ['studio_area'=>'manage', 'snapshot'=>(int)$selected['id']];
        echo '</div><nav class="atf-studio-toolbar" aria-label="'.UI::e($lang->atf_studio_catalog_manage).'">'.UI::link(Admin::url('studio', $management+['manage_view'=>'builds']), $text('build'))
            .UI::link(Admin::url('studio', $management+['manage_view'=>'publication']), $text('manage_publication'))
            .UI::link(Admin::url('studio', $management+['manage_view'=>'history']), $text('revisions')).'</nav>';
        if ($editable && $view) {
            echo '<details class="atf-studio-rename"><summary>'.StudioText::label('family_details').'</summary>'
                .$form.'>'.$hidden.'<label>'.$text('name').' <input name="name" maxlength="191" value="'
                .UI::e($view['config']->name).'" required></label> <label>'.$text('workspace_description')
                .' <textarea name="description" maxlength="4096">'.UI::e($view['config']->compatibility->description ?? '')
                .'</textarea></label> <button name="studio_action" value="families.rename">'.$text('save').'</button></form></details>';
        }
        echo '</header>';
        echo '<nav class="atf-studio-nav" aria-label="'.$text('workspace_sections').'"><div class="atf-studio-tree">';
        $areas = [];
        if (StudioV1::allowed('preview')) {
            require_once __DIR__.'/Playground.php';
            $areas['atf-studio-playground'] = 'workspace_overview';
            Playground::navigation((int)$selected['id']);
        }
        if ($editable) {
            $areas['atf-studio-global'] = 'workspace_global';
            if ($assetCatalog) {
                $areas['atf-family-assignments'] = 'workspace_assignments';
            }
            if (StudioV1::allowed('preview')) $areas['atf-studio-forums'] = 'workspace_forums';
            $areas['atf-studio-recipes'] = 'workspace_recipes';
            $areas['atf-studio-animation'] = 'animation';
            $areas['atf-studio-policies'] = 'workspace_policies';
            $areas['atf-studio-visual-diagnostics'] = 'workspace_visual_diagnostics';
        }
        foreach ($areas as $id=>$label) {
            $advancedArea = in_array($id,['atf-studio-policies','atf-studio-visual-diagnostics'],true);
            echo '<a href="#'.$id.'" data-atf-area-link'.($advancedArea ? ' data-atf-workspace-mode="advanced"' : '')
                .'>'.$text($label).'</a>';
        }
        if ($editable && $view && StudioV1::allowed('css')) {
            echo '<a href="#atf-expert-css-modules" data-atf-area-link data-atf-workspace-mode="expert">'
                .StudioText::label('expert_css_modules').'</a>';
        }
        if ($expert) echo '<a href="#atf-studio-expert" data-atf-area-link data-atf-workspace-mode="expert">'.$text('workspace_expert_tools').'</a>';
        if ($trusted) echo '<a href="#atf-studio-trusted" data-atf-area-link>'.StudioText::label('trusted_tool').'</a>';
        if (StudioV1::allowed('preview')) {
            require_once __DIR__.'/ComponentEditor.php';
            echo '<details data-atf-component-tree hidden><summary>'.$text('workspace_components').'</summary><div></div></details>';
        }
        if (StudioV1::allowed('assets')) {
            $library = ['studio_area'=>'library','snapshot'=>(int)$selected['id']];
            echo UI::link(Admin::url('studio',$library),$lang->atf_studio_catalog_library);
            echo '<details><summary>'.StudioText::label('workspace_library_tools').'</summary><ul>';
            echo '<li>'.UI::link(Admin::url('studio',$library+['library_view'=>'files']),StudioText::raw('files_title')).'</li>';
            foreach (['frames'=>'library_group_frames','materials'=>'catalog_type_material','effects'=>'library_group_effects'] as $key=>$label) {
                echo '<li>'.UI::link(Admin::url('studio',$library+['resource_group'=>$key]),StudioText::raw($label)).'</li>';
            }
            echo '</ul></details>';
        }
        echo '</div></nav>';
        echo '<main class="atf-studio-main">';
        if (StudioV1::allowed('preview')) {
            require_once __DIR__.'/Playground.php';
            echo '<section id="atf-studio-playground" class="atf-studio-preview" data-atf-area="playground" tabindex="-1">';
            require_once __DIR__.'/PackagePanel.php';
            $provider = PackagePanel::providerPreview($db,$mybb,$selected,$form,$hidden);
            Playground::render($mybb, (int)$selected['id'], $provider ?? $view);
            echo '</section>';
        } else {
            echo '<p role="note">'.$text(StudioV1::granted('preview')
                ? 'workspace_preview_disabled' : 'mode_permission').'</p>';
        }
        if ($expert) {
            echo '<section id="atf-studio-expert" data-atf-area="expert" data-atf-workspace-mode="expert" tabindex="-1">'
                .'<h2>'.$text('workspace_expert_tools').'</h2>';
            require_once __DIR__.'/Expert.php';
            self::editorPanel('expert',static fn()=>Expert::render($db,$selected,$form,$hidden,$view,$editable),
                ['snapshot'=>(int)$selected['id']]);
            echo '</section>';
        }
        if ($trusted) {
            echo '<section id="atf-studio-trusted" data-atf-area="trusted" tabindex="-1"><h2>'
                .StudioText::label('trusted_tool').'</h2>';
            require_once __DIR__.'/Expert.php';
            self::editorPanel('trusted',static fn()=>Expert::renderTrusted($form,$hidden,$view,$editable),
                ['snapshot'=>(int)$selected['id']]);
            echo '</section>';
        }
        echo '</main><aside class="atf-studio-inspector" aria-labelledby="atf-studio-inspector-title"><h3 id="atf-studio-inspector-title">'
            .$text('workspace_inspector').'</h3>';
            if (StudioV1::allowed('preview')) {
                require_once __DIR__.'/RecipeEditor.php';
                $labels = RecipeEditor::labels();
                echo '<div class="atf-studio-selection">'
                    .'<button type="button" data-atf-inspect aria-pressed="true" disabled>'.UI::e($labels['inspector']).'</button>'
                    .'<output data-atf-inspect-selection aria-live="polite"></output>'
                    .'<label>'.UI::e($labels['parent']).' <select data-atf-inspect-parent></select></label>'
                    .'<label>'.UI::e($labels['children']).' <select data-atf-inspect-children></select></label>'
                    .'<details data-atf-workspace-mode="expert" data-atf-style-conflicts data-saved="'.$text('expert_conflict_saved').'"
                        data-effective="'.$text('expert_conflict_effective').'" data-computed="'.$text('expert_conflict_computed').'"
                        data-base="'.$text('expert_conflict_base').'" data-confirmed="'.$text('expert_conflict_confirmed').'"
                        data-candidate="'.$text('expert_conflict_candidate').'"
                        data-override-confirmed="'.$text('expert_conflict_override_confirmed').'"
                        data-override-potential="'.$text('expert_conflict_override_potential').'"><summary>'.$text('expert_conflict').'</summary>
                        <ul aria-live="polite"></ul></details></div>';
            }
        if (!$editable) {
            if (StudioV1::allowed('preview')) {
                $readonly = $text('workspace_readonly_revision');
                echo '<p data-atf-inspector-empty data-empty="'.$text('workspace_inspector_empty').'" data-protected="'.$readonly
                    .'" data-unavailable="'.$text('workspace_inspector_unsupported').'" data-channel="'.$text('workspace_inspector_channel').'">'
                    .$readonly.'</p>';
            }
            echo '<p role="note">'.$text(!$selected ? 'workspace_no_selection'
                : (!StudioV1::allowed('edit') ? (StudioV1::granted('edit') ? 'mode_families' : 'mode_permission')
                    : 'workspace_readonly_revision')).'</p>';
        } else {
        echo '<p data-atf-inspector-empty data-empty="'.$text('workspace_inspector_empty')
            .'" data-unavailable="'.$text('workspace_inspector_unsupported')
            .'" data-protected="'.StudioText::label('native_readonly').'" data-channel="'.$text('workspace_inspector_channel').'">'.$text('workspace_inspector_empty')
            .'</p><div data-atf-area="global" hidden>';
        $data = $view['config'];
        $tokens = $view['tokens'];
        $labels = [];
        foreach (['dirty', 'conflict', 'invalid', 'json', 'saving', 'invalid_draft', 'save_failed',
            'save_first', 'partial', 'refresh_failed', 'server_value', 'local_value', 'merge', 'reload', 'stopped', 'static_sample', 'playing', 'hover', 'focus', 'saved'] as $key) {
            $labels[$key] = $text($key);
        }
        echo $form.' id="atf-studio-global" data-atf-draft="'.UI::e(json_encode($labels, JSON_THROW_ON_ERROR)).'" data-atf-draft-key="'.(int)$mybb->user['uid'].':'.(int)$selected['id'].'" data-atf-version-label="'.$text('confirmed_version').'">'.$hidden.'<input type="hidden" name="studio_action" value="families.edit">
            <label>'.$text('name').' <input name="name" required maxlength="191" value="'.UI::e($data->name).'"></label>
            <output data-atf-version></output>
            ';
        $parent = (new Resolver(Resolver::core()))->resolve(array_slice($view['lineage'],0,-1));
        require_once __DIR__.'/ForumPreview.php';
        try { $effective = ForumPreview::tokens($view); }
        catch (\DomainException $error) { $effective = $tokens; }
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        $catalog = \ATF\Components\VisualContract::catalog();
        self::tokenManager($data,$view['tokenDefinitions'],$parent,$tokens,$effective,$catalog);
        echo '</form>';
        echo '<details><summary>'.$text('contrast').'</summary>';
        foreach ([['text','surface'], ['text-muted','surface'], ['accent-contrast','accent']] as [$fg,$bg]) {
            $a = self::luminance($tokens['values']['color.'.$fg] ?? null);
            $b = self::luminance($tokens['values']['color.'.$bg] ?? null);
            echo '<p>'.$text('label_color_'.str_replace('-','_',$fg)).' / '.$text('label_color_'.$bg).' · ';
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
                .UI::link(Admin::libraryProviderUrl('fonts'), $text('fonts_coverage'));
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
                if ($font && !$known) echo '<option value="'.UI::e($font->id).'" selected>'.$text('font_unavailable').'</option>';
                echo '</select></label>
                    <button name="studio_action" value="fonts.assign">'.$text('font_pin').'</button>
                    <button formnovalidate name="studio_action" value="fonts.reset">'.$text('font_reset').'</button>';
                echo '<details data-atf-workspace-mode="expert"><summary>'.$text('font_technical').'</summary>'
                    .'<label>ID <input data-font-id-input size="66" pattern="[a-f0-9]{64}" value="'.UI::e($font->id ?? '').'"></label>';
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
        }
        if ($editable) {
            echo '</div>';
            self::defaults($db, $selected, $view['resolved'], $form, $hidden, $matrix);
            echo '<section class="af-acp-panel" data-atf-draft-conflict hidden aria-live="polite"></section>';
        echo '<section id="atf-studio-components" data-atf-component-panel tabindex="-1">'
            .'<p data-atf-preview-scope-hint hidden>'.StudioText::label('forum_preview_base_scope').'</p>';
        require_once dirname(__DIR__).'/Components/Layout.php';
        foreach (\ATF\Components\VisualContract::catalog() as $component=>$entry) {
            $contract = $entry['contract'];
            if ($contract['criticality'] !== 'presentation' || !$entry['active']) continue;
            echo '<section hidden id="atf-component-'.UI::e($component).'" data-atf-inspector-component="'.UI::e($component).'">'
                .'<h3>'.UI::e(ComponentEditor::name($component,$contract)).'</h3>';
            echo '<details data-atf-workspace-mode="expert"><summary>'.$text('workspace_contract').'</summary><dl class="atf-component-contract">';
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
            echo '</ul></dd></dl></details>';
            if (!self::editorPanel('component',static fn()=>ComponentEditor::render($component,$contract,$view,$form,$hidden),
                ['snapshot'=>(int)$selected['id'],'component'=>$component]) && isset($view['config']->components->$component->visual)) {
                echo $form.' data-atf-component-recovery>'.$hidden.'<input type="hidden" name="visualComponent" value="'.UI::e($component).'">'
                    .'<input type="hidden" name="resetComponent" value="1"><button name="studio_action" value="families.visual">'
                    .$text('reset_component').'</button></form>';
            }
            if (!empty((array)($view['resolved']->components->$component->layout ?? []))) {
                echo '<details data-atf-workspace-mode="expert"><summary>'.StudioText::label('visual_legacy').'</summary>';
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
            echo '</section>';
        }
        echo '</section>';
        }
        echo '</aside><div class="atf-studio-main-extra">';
        require_once __DIR__.'/RecipeEditor.php';
        if ($editable) {
        if (StudioV1::allowed('preview')) {
            echo '<section id="atf-studio-forums" data-atf-area="forums" tabindex="-1"><h2>'.$text('workspace_forums').'</h2>'
                .'<div class="atf-studio-toolbar">';
            foreach (['index-grid','index-full'] as $scenario) {
                echo '<a href="'.UI::e(Admin::url('studio',['snapshot'=>(int)$selected['id'],'scenario'=>$scenario])
                    .'#atf-studio-forums').'" data-atf-preview-page="'.$scenario.'">'
                    .StudioText::label('forum_preview_'.str_replace('-','_',$scenario)).'</a>';
            }
            echo '</div><div class="af-acp-actions">';
            foreach ([\ATF\Components\VisualContract::FORUM_CARD,\ATF\Components\VisualContract::CATEGORY] as $id) {
                $entry = $catalog[$id] ?? null;
                if (!$entry || !$entry['active']) continue;
                echo '<button type="button" data-atf-select-forum="'.UI::e($id).'">'
                    .UI::e(ComponentEditor::name($id,$entry['contract'])).'</button>';
            }
            echo '<a href="#atf-studio-policies" data-atf-area-link data-atf-workspace-mode="advanced">'
                .StudioText::label('policy_forums').'</a></div><p>'.StudioText::label('forum_general_source').' '
                .UI::link(Admin::url('forums'), StudioText::raw('forum_shared_settings')).'</p></section>';
        }
        echo '<section id="atf-studio-recipes" data-atf-area="recipes" tabindex="-1" data-atf-recipe-labels="'.UI::e(json_encode(
            RecipeEditor::labels(), JSON_THROW_ON_ERROR)).'"><h2>'.$text('workspace_recipes').'</h2>';
        self::editorPanel('recipes',static fn()=>RecipeEditor::render($data,$form,$hidden,$matrix,$assetCatalog,
            $mybb->get_input('width',\MyBB::INPUT_INT),(int)$selected['id'],$mybb->get_input('decorateRevision',\MyBB::INPUT_INT)),
            ['snapshot'=>(int)$selected['id']]);
        echo '</section>';
        require_once __DIR__.'/AnimationEditor.php';
        echo '<section id="atf-studio-animation" data-atf-area="animation" tabindex="-1"><h2>'.StudioText::label('policy_animation').'</h2>';
        self::editorPanel('animation',static fn()=>AnimationEditor::render($view,$matrix,$form,$hidden),
            ['snapshot'=>(int)$selected['id']]);
        echo '</section>';
        require_once __DIR__.'/PolicyEditor.php';
        echo '<section id="atf-studio-visual-diagnostics" data-atf-area="visual-diagnostics" data-atf-workspace-mode="advanced" tabindex="-1"><h2>'
            .StudioText::label('policy_diagnostics').'</h2><ul data-atf-visual-diagnostics aria-live="polite"></ul>';
        require_once dirname(__DIR__).'/Components/ComponentCoverage.php';
        self::componentCoverage();
        echo '</section>';
        self::editorPanel('policies',static fn()=>PolicyEditor::render($view,$matrix,$form,$hidden),
            ['snapshot'=>(int)$selected['id']]);
        }
        echo '</div>';
        if (!$queue['issues'] && $advanced && $expert) return;
        echo '<footer class="atf-studio-statusbar af-acp-panel">';
        if ($queue['issues']) {
            echo '<span>'.UI::e($lang->atf_studio_queue_blocked).$diagnostics.'</span>';
        }
        if (!$advanced) echo '<span id="atf-advanced-reason">'.($selected['state'] !== 'draft'
            ? $text('workspace_mode_readonly') : (StudioV1::granted('edit') ? $text('mode_families')
                : $text('mode_permission'))).'</span>';
        if (!$expert) echo '<span id="atf-expert-reason">'.(StudioV1::granted('templates') || StudioV1::granted('css')
            ? $text('mode_expert') : $text('workspace_expert_permissions')).'</span>';
        echo '</footer>';
    }

    private static function management(object $db, object $mybb, ?array $selected, ?array $view, bool $editable,
        string $form, string $hidden, array $queue, string $section, bool $schemaReady): void
    {
        global $lang;
        $text = static fn(string $key): string => self::label($key);
        $p = TABLE_PREFIX;
        $sections = ['readiness'=>'manage_readiness','migration'=>'migration','backups'=>'backup','builds'=>'build',
            'publication'=>'manage_publication','packages'=>'portable_title','imports'=>'imports','history'=>'revisions','audit'=>'manage_audit'];
        $icons = ['readiness'=>'diagnostics','migration'=>'maintenance','backups'=>'copy','builds'=>'process',
            'publication'=>'check','packages'=>'installation','imports'=>'filesystem','history'=>'overview','audit'=>'security'];
        if (!isset($sections[$section])) $section = 'readiness';
        $params = ['studio_area'=>'manage'];
        if ($selected) $params['snapshot'] = (int)$selected['id'];
        echo '<main class="atf-studio-management" data-atf-management="'.$section.'"><nav class="af-acp-actions" aria-label="'
            .UI::e($lang->atf_studio_catalog_manage).'">';
        foreach ($sections as $id=>$label) {
            echo UI::tab(Admin::url('studio', $params+['manage_view'=>$id]), html_entity_decode($text($label), ENT_QUOTES, 'UTF-8'),
                $icons[$id], $section === $id);
        }
        echo '</nav>';
        if (in_array($section,['readiness','audit'],true)) {
            if (StudioV1::allowed('security')) {
                require_once __DIR__.'/Diagnostics.php';
                Diagnostics::render($db,$mybb,$section);
            } else {
                echo '<p role="note">'.$text('mode_permission').'</p>';
            }
            echo '</main>';
            return;
        }
        if (!$schemaReady) {
            echo '<p role="status">'.UI::e($lang->atf_studio_schema_blocked).'</p></main>';
            return;
        }
        if (!$selected && in_array($section,['builds','publication','history'],true)) {
            echo '<p>'.UI::e($lang->atf_studio_catalog_manage_no_selection).'</p>'
                .UI::link(Admin::url('studio'), $lang->atf_studio_catalog_families).'</main>';
            return;
        }
        if ($section === 'backups') {
            echo '<section id="atf-studio-backups" tabindex="-1"><h2>'.$text('backup').'</h2>';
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
        }
        if ($section === 'migration' && !StudioV1::allowed('security')) echo '<p role="note">'.$text('mode_permission').'</p>';
        if ($section === 'migration' && StudioV1::allowed('security')) {
            echo '<section id="atf-studio-migration" tabindex="-1"><details open><summary>'.$text('migration').'</summary>';
            echo '<div class="atf-migration-wizard" data-atf-migration="'.UI::e(Admin::url('studio_v1',
                ['studio_action'=>'migration.plan'])).'" data-atf-migration-labels="'.UI::e(json_encode([
                    'savedStyles'=>$text('migration_count_styles'), 'savedFamilies'=>$text('migration_count_families'),
                    'perFamily'=>$text('migration_count_per_family'), 'unreviewed'=>$text('migration_count_unreviewed'),
                    'systemFamilies'=>$text('migration_count_system'), 'activePointers'=>$text('migration_count_pointers'),
                ], JSON_UNESCAPED_UNICODE)).'">';
            echo '<p>'.$text('migration_wizard_help').'</p><p>'.$text('migration_scope').'</p>'
                .'<p>'.$text('migration_preconditions').'</p><p>'.$text('migration_optional').'</p><ol class="atf-migration-steps">';
            echo '<li><fieldset><legend>'.$text('migration_step_plan').'</legend>
                <button type="button" data-atf-migration-run>'.$text('migration_plan').'</button>
                <output data-atf-migration-status aria-live="polite" data-error="'.$text('migration_plan_failed').'"></output>
                <dl data-atf-migration-overview hidden></dl></fieldset></li>';
            if (check_admin_permissions(['module'=>'tools','action'=>'tasks'], false)) {
                echo $form.' data-atf-migration-queue>'.$hidden
                    .'<button name="studio_action" value="migration.run_queue">'.$text('migration_run_queue').'</button></form>';
            }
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
        if ($selected && in_array($section,['builds','publication'],true)) {
            require_once __DIR__.'/BuildPanel.php';
            echo '<section id="atf-studio-builds" class="atf-studio-builds" tabindex="-1">'
                .'<h2>'.$text($section === 'publication' ? 'manage_publication' : 'build').'</h2>';
            if ($editable && $section === 'builds') {
                echo $form.'>'.$hidden.'<button name="studio_action" value="build.checkpoint">'.$text('portable_checkpoint').'</button></form>';
            }
            if ($section === 'publication') {
                require_once dirname(__DIR__).'/Runtime/Panel.php';
                echo '<dl><dt>'.$text('publication_family_state').'</dt><dd>'
                    .UI::e(StudioText::state($selected['family_status'])).'</dd><dt>'.$text('publication_active_revision').'</dt><dd>'
                    .((int)$selected['active_revision_id'] ?: '—').'</dd><dt>'.$text('publication_runtime').'</dt><dd>'
                    .$text(\ATF\Runtime\Panel::configured() ? 'publication_runtime_configured' : 'publication_runtime_disabled').'</dd></dl>';
                BuildPanel::controls($db,$mybb,(int)$selected['family_id'],(int)$selected['active_revision_id'] > 0,$form);
                $missing = StudioV1::publicationBlockers();
                if (!StudioV1::granted('publish')) array_unshift($missing, 'publication_capability');
                if ($missing) {
                    echo '<div class="af-acp-panel" role="note"><p>'.$text('publication_blocked').'</p><ul>';
                    foreach ($missing as $item) echo '<li>'.$text($item).'</li>';
                    echo '</ul><p>'.$text('publication_available').'</p><p>'.$text('publication_action').'</p></div>';
                }
                echo '<div class="af-acp-actions">'
                    .UI::link(Admin::url('studio', $params+['manage_view'=>'builds']), $text('build'))
                    .UI::link(Admin::url('studio', $params+['manage_view'=>'readiness']), $text('manage_readiness')).'</div>';
            }
            if ($editable && $section === 'builds') {
                echo $form.'>'.$hidden.'<button name="studio_action" value="build.validate">'.$text('build_validate').'</button></form>';
                if (empty($queue['issues'])) {
                    echo $form.'>'.$hidden.'<p>'.$text('build_hint').'</p>
                        <button name="studio_action" value="build.compile">'.$text('build').'</button></form>';
                } else echo '<p>'.UI::e($lang->atf_studio_queue_blocked).' '
                    .UI::link(Admin::url('studio', $params+['manage_view'=>'readiness']), $lang->atf_studio_diagnostics).'</p>';
            }
            BuildPanel::render($db, $mybb, (int)$selected['family_id'], $form, $section === 'publication');
            echo '</section>';
        }
        if ($selected && $section === 'history') {
            echo '<section id="atf-studio-history" tabindex="-1">';
            self::history($db, $mybb, $selected, $form, $hidden, $view['config'] ?? null);
            echo '</section>';
        }
        if ($section === 'packages') {
            echo '<section id="atf-studio-packages" tabindex="-1"><h2>'.$text('portable_title').'</h2>';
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
            if ($selected && StudioV1::allowed('export') && !\ATF\Infrastructure\Storage::usesDatabase()) {
                echo $form.'>'.$hidden.'<fieldset><legend>'.$text('export').'</legend>
                    <select name="packageType" aria-label="'.$text('package').'"><option value="palette">'.$text('palette').'</option>
                    <option value="family">'.$text('family_snapshot').'</option></select>
                    <label>'.$text('author').' <input name="author" required></label>
                    <label>'.$text('license').' <input name="license" required></label>
                    <label>'.$text('version').' <input name="version" value="1.0.0" required></label>
                    <button name="studio_action" value="package.palette">'.$text('package_create').'</button></fieldset></form>';
            } elseif (!$selected || !StudioV1::allowed('export')) {
                echo '<p role="note">'.$text('packages_export_blocked').'</p>';
            }
            echo '</section>';
        }
        if ($section === 'imports') {
            echo '<section id="atf-studio-imports" tabindex="-1"><h2>'.$text('imports').'</h2>';
            if (StudioV1::allowed('import') && StudioV1::allowed('create') && StudioV1::allowed('assets')) {
                echo '<p>'.UI::link(Admin::url('studio', $params+['manage_view'=>'packages']),
                    StudioText::raw('portable_title')).'</p>';
            }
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
                            .UI::e($meta['author'].' · '.$meta['license']).'</td><td>'.(isset($meta['dependencies'])
                                ? (string)count($meta['dependencies']) : '—').'</td><td>'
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
                echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.$text('legacy_package_import').'</legend>
                    <label>'.$text('new_slug').' <input name="slug"></label>
                    <label>'.$text('package_import').' <input name="package" type="file" accept=".atftheme" required></label>
                    <button name="studio_action" value="package.inspect">'.$text('package_inspect').'</button>
                    <label>'.$text('package_hash').' <input name="digest" maxlength="64"></label>
                    <button name="studio_action" value="package.apply">'.($paletteTarget
                        ? $text('apply_palette_or_copy') : $text('copy_family')).'</button></fieldset></form>';
            }
            echo '</section>';
        }
        echo '</main>';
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
        $easy = ['color.page','color.surface','color.surface-raised','color.accent','color.text',
            'space.3','font-size.md','typography.line-height','button.radius','card.radius'];
        foreach (['foundation','semantic','components','context'] as $level) {
            echo '<details open data-atf-token-group'.($level === 'context' ? ' data-atf-workspace-mode="advanced"' : '')
                .'><summary>'.$text('token_'.$level).'</summary>';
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
                echo '<div class="atf-token-row"'.(in_array($key,$easy,true) ? '' : ' data-atf-workspace-mode="advanced"')
                    .' id="atf-token-'.UI::e($key).'" data-token-row="'.UI::e($key)
                    .'" data-atf-token-field="'.UI::e($key).'" data-atf-token-type="'.UI::e($rule['type']).'"><div>'
                    .'<label><span class="atf-token-name">'.$name.'</span> <small data-atf-workspace-mode="expert">'
                    .UI::e($key).' · '.UI::e($rule['type']).'</small> ';
                if (isset($rule['approvedIds']) || $rule['type'] === 'boolean') {
                    echo '<select'.$attrs.'><option value="">'.$text('inherit_value').'</option>';
                    foreach ($options as $option) echo '<option'.($option === $display ? ' selected' : '').'>'.UI::e($option).'</option>';
                    echo '</select>';
                } else {
                    $raw = in_array($rule['type'],['color','dimension','number'],true) ? ' data-atf-workspace-mode="expert"' : '';
                    echo '<input'.$attrs.$raw.' value="'.UI::e($display).'" placeholder="'.$text('inherit_value').'">';
                }
                echo '</label>';
                $effectiveDisplay = Resolver::display($effective['values'][$key]);
                if ($rule['type'] === 'color') {
                    $swatch = preg_match('/^#[a-f0-9]{6}/i',$effectiveDisplay,$match) ? $match[0] : '#000000';
                    echo ' <input type="color" class="atf-token-swatch" data-token-literal aria-label="'.UI::e($name)
                        .'" value="'.$swatch.'">';
                } elseif (in_array($rule['type'],['dimension','number'],true)) {
                    $unit = $rule['units'][0] ?? '';
                    $step = $unit === 'px' ? '1' : '0.05';
                    $numeric = preg_match('/^([0-9]+(?:\.[0-9]+)?)/',$effectiveDisplay,$match) ? $match[1] : '';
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
                    .'</div><details data-atf-workspace-mode="advanced"><summary>'.$text('tech').'</summary>'
                    .'<dl class="atf-token-inherit"><dt>'.$text('token_effective').'</dt><dd data-effective>'
                    .UI::e(Resolver::display($effective['values'][$key])).'</dd><dt>'.$text('source').'</dt><dd data-origin>'
                    .UI::e(Resolver::source($effective['provenance'][$key])).'</dd>';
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
                echo '</dl></details></div>';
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
        global $lang;
        $generationQuery = $db->write_query("SELECT generation FROM {$p}af_atf_publications WHERE family_id={$family}
            ORDER BY generation DESC LIMIT 1",true);
        $generation = $generationQuery ? (int)($db->fetch_array($generationQuery)['generation'] ?? 0) : 0;
        $rows = $db->write_query("SELECT r.id,r.revision_no,r.state,r.config_json,a.operation_id,a.build_hash
            FROM {$p}af_atf_family_revisions r
            LEFT JOIN {$p}af_atf_build_artifacts a ON a.operation_id=(SELECT j.operation_id FROM {$p}af_atf_publications j
                WHERE j.family_id={$family} AND j.snapshot_id=r.id ORDER BY j.generation DESC LIMIT 1)
            WHERE r.family_id={$family} AND r.state<>'draft' ORDER BY (r.id={$compare}) DESC,r.revision_no DESC LIMIT 50", true);
        echo '<h2>'.$text('revisions').'</h2>';
        if (!$rows || $db->num_rows($rows) === 0) {
            echo '<p role="note">'.$text('revisions_empty').'</p>';
            return;
        }
        echo '<details'.($compare ? ' open' : '').'><summary>'.$text('revisions').'</summary>';
        while ($row = $db->fetch_array($rows)) {
            $id = (int)$row['id'];
            $state = 'atf_studio_catalog_'.$row['state'];
            echo '<p>'.UI::link(Admin::url('studio', ['studio_area'=>'manage','manage_view'=>'history','snapshot'=>$current,'compare'=>$id]).'#atf-studio-history',
                '#'.$row['revision_no'].' · '.($lang->{$state} ?? $text('revisions'))).'</p>';
            if ($id !== $compare || $config === null) continue;
            $before = json_decode($row['config_json'], false, 64, JSON_THROW_ON_ERROR);
            $keys = ['name','tokens','defaults','materials','frames','components','animations','templates'];
            echo '<ul>';
            $oldDescription = $before->compatibility->description ?? '';
            $newDescription = $config->compatibility->description ?? '';
            if ($oldDescription !== $newDescription) {
                echo '<li>'.$text('workspace_description').' · '.UI::e($oldDescription ?: '—').' → '.UI::e($newDescription ?: '—').'</li>';
            }
            foreach ($keys as $key) {
                if (($before->$key ?? null) == ($config->$key ?? null)) continue;
                if ($key === 'name') {
                    echo '<li>'.StudioText::label('family_diff_name').' · '.UI::e($before->name).' → '.UI::e($config->name).'</li>';
                    continue;
                }
                if ($key === 'tokens') {
                    require_once dirname(__DIR__).'/Tokens/Resolver.php';
                    $flatten = static function (object $tokens): array {
                        $all = [];
                        foreach ($tokens as $group) {
                            foreach ($group as $id=>$value) $all[$id] = $value;
                        }
                        return $all;
                    };
                    $oldTokens = $flatten($before->tokens);
                    $newTokens = $flatten($config->tokens);
                    echo '<li><details open><summary>'.StudioText::label('family_diff_tokens').'</summary><ul>';
                    foreach (array_unique(array_merge(array_keys($oldTokens),array_keys($newTokens))) as $token) {
                        $oldValue = $oldTokens[$token] ?? null;
                        $newValue = $newTokens[$token] ?? null;
                        if ($oldValue == $newValue) continue;
                        $label = $text('label_'.str_replace(['.','-'],'_',$token)) ?: $token;
                        $display = static function (mixed $value): string {
                            $result = Resolver::display($value);
                            return $result === '' ? '—' : UI::e($result);
                        };
                        echo '<li>'.UI::e($label).' · '.$display($oldValue).' → '.$display($newValue).'</li>';
                    }
                    echo '</ul></details></li>';
                    continue;
                }
                $beforeValues = (array)($before->$key ?? []);
                $afterValues = (array)($config->$key ?? []);
                $changes = 0;
                foreach (array_unique(array_merge(array_keys($beforeValues),array_keys($afterValues))) as $field) {
                    if (($beforeValues[$field] ?? null) != ($afterValues[$field] ?? null)) $changes++;
                }
                echo '<li>'.StudioText::label('family_diff_'.$key).' · '.$changes.'</li>';
            }
            echo '</ul>';
            if ($row['state'] === 'historical' && (int)$row['operation_id'] > 0
                && $selected['family_status'] === 'active' && StudioV1::allowed('rollback')) {
                echo $form.'><input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">'
                    .'<input type="hidden" name="operationId" value="'.(int)$row['operation_id'].'">'
                    .'<input type="hidden" name="buildHash" value="'.UI::e($row['build_hash']).'">'
                    .'<input type="hidden" name="expectedGeneration" value="'.$generation.'">'
                    .'<button name="studio_action" value="build.rollback">'.StudioText::label('build_rollback').'</button></form>';
            }
            if ($selected['state'] === 'draft' && $selected['family_status'] !== 'archived'
                && StudioV1::allowed('edit') && StudioV1::allowed('assets')
                && ($selected['origin'] === 'custom' || StudioV1::allowed('security'))) {
                echo $form.'>'.$hidden.'<input type="hidden" name="restoreRevision" value="'.(int)$row['revision_no'].'">'
                    .'<button name="studio_action" value="families.restore">'.$text('workspace_restore').'</button></form>';
            }
            if ($row['state'] !== 'draft' && $selected['state'] === 'draft' && $selected['family_status'] !== 'archived'
                && StudioV1::allowed('edit') && StudioV1::allowed('javascript')) {
                echo $form.'>'.$hidden.'<input type="hidden" name="restoreRevision" value="'.(int)$row['revision_no'].'">'
                    .'<label><input type="checkbox" name="confirmed" value="1" required> '.StudioText::label('script_restore_confirm').'</label>'
                    .'<button name="studio_action" value="script.restore">'.StudioText::label('script_restore').'</button></form>';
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
